<?php

namespace App\Domain\Shared\AI;

use App\Domain\Shared\Models\AiUsageRequest;
use App\Enums\AiUsageRequestStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Claude（Anthropic Messages API）を呼ぶ唯一の入口。
 *
 * 呼び出しごとに、利用者の月次上限の範囲で料金を予約 → HTTP → 実際の使用量で確定（失敗なら解放）する。
 * モデルごとの追加の指定（思考の設定など）は config/ai.php の request_options から body に合わせる。
 */
final class AiGateway
{
    // Anthropic vision charges ~1,600 tokens per image (up to 1568×1568 px).
    // 10,000 bytes ≈ 2,500 tokens at the estimation's 4:1 byte/token ratio — a ~1.5× safety margin.
    private const IMAGE_BYTES_ESTIMATE = 10_000;

    // Web 検索の結果は入力トークンとして戻ってくる。予約ではその分を多めに見込む（バイト数）。
    private const WEB_SEARCH_INPUT_BUFFER = 30_000;

    // max_uses を指定しない Web 検索ツールで、予約のために仮定する検索回数。
    private const WEB_SEARCH_ASSUMED_USES = 5;

    public function __construct(
        private AiUsageLedger $ledger,
        private AiCostCalculator $costs,
    ) {}

    /**
     * content は文字列に加え、vision 等の content blocks
     * （例: [['type' => 'image', ...], ['type' => 'text', ...]]）をそのまま渡せる。
     * ボディへはパススルーされ、課金ライフサイクル（reserve→settle/release）は共通。
     *
     * @param  list<array{role: string, content: string|list<array<string, mixed>>}>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{text: string, model: string, input_tokens: int, output_tokens: int, usage_request_id: string}
     */
    public function complete(
        int $userId,
        string $feature,
        PromptTemplate $prompt,
        string $tier = 'cheap',
        int $maxTokens = 1024,
        array $messages = [],
        array $tools = [],
    ): array {
        $apiKey = config('ai.anthropic.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('AI API key is not configured.');
        }

        if ($maxTokens < 1) {
            throw new RuntimeException('max_tokens must be a positive integer before AI reservation.');
        }

        $model = (string) config("ai.models.{$tier}", config('ai.models.cheap'));
        $payloadMessages = $messages !== []
            ? $messages
            : [['role' => 'user', 'content' => $prompt->render()]];

        $body = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'messages' => $payloadMessages,
        ];

        if ($messages !== [] && $prompt->fixedPrefix !== '') {
            $body['system'] = $prompt->fixedPrefix;
        }

        if ($tools !== []) {
            $body['tools'] = $tools;
        }

        $body = array_replace($body, $this->requestOptionsFor($model));

        [$estimationBody, $imageCount] = $this->stripImagesForEstimation($body);
        $maxWebSearches = $this->maxWebSearches($tools);
        $inputBuffer = ($maxWebSearches > 0 ? self::WEB_SEARCH_INPUT_BUFFER : 0) + $imageCount * self::IMAGE_BYTES_ESTIMATE;
        $estimated = $this->costs->estimateReservation($model, $estimationBody, $maxTokens, $inputBuffer, $maxWebSearches);
        $usageRequest = $this->ledger->reserve($userId, $feature, $model, $estimated);
        $httpAttempted = false;

        try {
            $inFlight = $this->ledger->markInFlight($usageRequest->id);
            if ($inFlight->status !== AiUsageRequestStatus::InFlight) {
                throw new RuntimeException(
                    "AI usage request [{$usageRequest->id}] is not in_flight; refusing provider HTTP."
                );
            }
            // Only after a confirmed in_flight reservation may HTTP begin.
            $httpAttempted = true;

            $response = Http::baseUrl((string) config('ai.anthropic.base_url'))
                ->timeout((int) config('ai.timeout', 60))
                ->connectTimeout((int) config('ai.connect_timeout', 10))
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => (string) config('ai.anthropic.version'),
                    'content-type' => 'application/json',
                ])
                ->post('/messages', $body);

            if ($response->failed()) {
                $this->ledger->release($usageRequest->id, 'provider_http_error');

                throw new RuntimeException('AI API request failed: '.$response->status());
            }

            $data = $response->json();
            if (! is_array($data)) {
                Log::warning('AI provider response body was not a JSON object.', [
                    'usage_request_id' => $usageRequest->id,
                    'user_id' => $userId,
                    'feature' => $feature,
                    'http_status' => $response->status(),
                ]);

                throw new RuntimeException('AI API response is missing valid usage.');
            }

            /** @var mixed $usage */
            $usage = $data['usage'] ?? null;
            $tokens = $this->parseUsageTokens($usage);
            if ($tokens === null) {
                Log::warning('AI provider response missing valid usage tokens.', [
                    'usage_request_id' => $usageRequest->id,
                    'user_id' => $userId,
                    'feature' => $feature,
                    'http_status' => $response->status(),
                ]);

                // Billing outcome unknown: leave in_flight for the reaper to expire.
                throw new RuntimeException('AI API response is missing valid usage.');
            }

            [$inputTokens, $outputTokens] = $tokens;
            $webSearches = $this->parseWebSearchRequests($usage);
            $actual = $this->costs->actualCost($model, $inputTokens, $outputTokens, $webSearches);

            $this->ledger->settle($usageRequest->id, $actual, $inputTokens, $outputTokens);

            if ($actual->greaterThan($estimated)) {
                Log::critical('AI actual cost exceeded reserved estimate.', [
                    'usage_request_id' => $usageRequest->id,
                    'user_id' => $userId,
                    'feature' => $feature,
                    'model' => $model,
                    'estimated_usd' => $estimated->toString(),
                    'actual_usd' => $actual->toString(),
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ]);
            }

            $stopReason = $data['stop_reason'] ?? null;
            if ($stopReason === 'refusal') {
                // 断られた呼び出しも課金済み（上で確定させた）。本文は使わずに失敗として返す。
                $category = $data['stop_details']['category'] ?? null;
                Log::warning('AI declined the request.', [
                    'usage_request_id' => $usageRequest->id,
                    'feature' => $feature,
                    'model' => $model,
                    'category' => $category,
                ]);

                throw new AiRefusalException(is_string($category) ? $category : null);
            }

            if ($stopReason === 'max_tokens') {
                // 出力が上限で切れた（JSON が途中で終わる等）。呼び出し側の検証で失敗になるが、原因を残す。
                Log::warning('AI response hit max_tokens.', [
                    'usage_request_id' => $usageRequest->id,
                    'feature' => $feature,
                    'model' => $model,
                    'max_tokens' => $maxTokens,
                    'output_tokens' => $outputTokens,
                ]);
            }

            // 応答の先頭に thinking ブロックが来ることがあるため、種類が text のブロックだけを読む。
            $content = $data['content'] ?? [];
            $text = '';
            if (is_array($content)) {
                foreach ($content as $block) {
                    if (! is_array($block)) {
                        continue;
                    }
                    if (($block['type'] ?? null) !== 'text') {
                        continue;
                    }
                    $text .= (string) ($block['text'] ?? '');
                }
            }

            return [
                'text' => $text,
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'usage_request_id' => $usageRequest->id,
            ];
        } catch (QuotaExceededException|AiRefusalException $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($this->shouldReleaseReservation($httpAttempted, $e)) {
                $this->safeRelease($usageRequest, $this->failureCodeFor($e, $httpAttempted));
            }

            if ($e instanceof ConnectionException) {
                throw new RuntimeException('AI API connection failed.', 0, $e);
            }

            if ($e instanceof RequestException) {
                throw new RuntimeException('AI API request failed.', 0, $e);
            }

            throw $e;
        }
    }

    /**
     * Snapshot check against the monthly ledger (no SUM of logs).
     */
    public function assertWithinQuota(int $userId): void
    {
        $period = app(AiUsagePeriodResolver::class)->periodFor();
        $monthly = $this->ledger->ensureMonthly($userId, $period);
        $used = AiMoney::of((string) $monthly->spent_usd)
            ->add(AiMoney::of((string) $monthly->reserved_usd));
        $limit = $this->costs->monthlyLimit();

        if ($used->greaterThanOrEqual($limit)) {
            throw new QuotaExceededException;
        }
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function parseUsageTokens(mixed $usage): ?array
    {
        if (! is_array($usage)) {
            return null;
        }

        if (! array_key_exists('input_tokens', $usage) || ! array_key_exists('output_tokens', $usage)) {
            return null;
        }

        $input = $usage['input_tokens'];
        $output = $usage['output_tokens'];

        if (! $this->isNonNegativeIntToken($input) || ! $this->isNonNegativeIntToken($output)) {
            return null;
        }

        return [(int) $input, (int) $output];
    }

    private function isNonNegativeIntToken(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0;
        }

        return is_string($value) && preg_match('/^\d+$/', $value) === 1;
    }

    /**
     * Release only when billing did not occur / request clearly never reached an ambiguous send.
     *
     * Classification uses exception type and HTTP lifecycle flags — not message substrings.
     */
    private function shouldReleaseReservation(bool $httpAttempted, Throwable $e): bool
    {
        if (! $httpAttempted) {
            return true;
        }

        if ($e instanceof RequestException && $e->response !== null) {
            return true;
        }

        return false;
    }

    private function failureCodeFor(Throwable $e, bool $httpAttempted): string
    {
        if (! $httpAttempted) {
            return 'pre_http_failure';
        }

        if ($e instanceof RequestException) {
            return 'provider_http_error';
        }

        if ($e instanceof ConnectionException) {
            return 'connect_failure';
        }

        return 'pre_http_failure';
    }

    /**
     * Strip base64 image data from the body so json_encode length reflects text tokens only.
     *
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function stripImagesForEstimation(array $body): array
    {
        $imageCount = 0;

        foreach ($body['messages'] ?? [] as $mi => $message) {
            if (! is_array($message['content'] ?? null)) {
                continue;
            }

            foreach ($message['content'] as $ci => $block) {
                if (! is_array($block) || ($block['type'] ?? '') !== 'image') {
                    continue;
                }

                $imageCount++;
                $body['messages'][$mi]['content'][$ci]['source']['data'] = '';
            }
        }

        return [$body, $imageCount];
    }

    /**
     * このモデルで body に足す値（config/ai.php の request_options。無ければ空）。
     *
     * @return array<string, mixed>
     */
    private function requestOptionsFor(string $model): array
    {
        $options = config('ai.request_options')[$model] ?? [];

        return is_array($options) ? $options : [];
    }

    /**
     * Web 検索ツールで行われうる検索の最大回数（予約する利用料の回数）。
     * ツールの版（web_search_YYYYMMDD）に関わらず数える。max_uses が無ければ安全側の回数を仮定する。
     *
     * @param  list<array<string, mixed>>  $tools
     */
    private function maxWebSearches(array $tools): int
    {
        $total = 0;
        foreach ($tools as $tool) {
            $type = $tool['type'] ?? '';
            if (! is_string($type) || ! str_starts_with($type, 'web_search_')) {
                continue;
            }

            $maxUses = $tool['max_uses'] ?? null;
            $total += is_int($maxUses) && $maxUses > 0 ? $maxUses : self::WEB_SEARCH_ASSUMED_USES;
        }

        return $total;
    }

    /**
     * 応答で実際に行われた Web 検索の回数（usage.server_tool_use.web_search_requests。無ければ 0）。
     */
    private function parseWebSearchRequests(mixed $usage): int
    {
        $count = is_array($usage) ? ($usage['server_tool_use']['web_search_requests'] ?? 0) : 0;

        return $this->isNonNegativeIntToken($count) ? (int) $count : 0;
    }

    private function safeRelease(AiUsageRequest $usageRequest, string $failureCode): void
    {
        try {
            $this->ledger->release($usageRequest->id, $failureCode);
        } catch (Throwable $e) {
            Log::warning('Failed to release AI usage reservation.', [
                'usage_request_id' => $usageRequest->id,
                'failure_code' => $failureCode,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
