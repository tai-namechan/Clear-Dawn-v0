<?php

namespace App\Domain\Shared\AI;

use Illuminate\Support\Facades\Log;

/**
 * AI 呼び出しの料金を計算する（config/ai.php の pricing / tool_pricing が正）。
 *
 * 予約（呼び出し前）は多めに、確定（呼び出し後）は実際の使用量で計算する。
 * 利用者ごとの月次上限はこの金額で管理するため、単価は実請求と揃えておく。
 */
final class AiCostCalculator
{
    /**
     * 呼び出し前に予約する金額（多めの見積もり）。
     *
     * 入力は送る JSON のバイト数をトークン数とみなす（日本語ではトークン数より多くなるので安全側）。
     *
     * @param  array<string, mixed>  $payload  送る body（画像のデータは除いたもの）
     * @param  int  $inputBuffer  バイト数に足す入力の見込み（Web 検索の結果・画像など）
     * @param  int  $maxWebSearches  Web 検索の最大回数（その回数分の利用料も予約する）
     */
    public function estimateReservation(
        string $model,
        array $payload,
        int $maxTokens,
        int $inputBuffer = 0,
        int $maxWebSearches = 0,
    ): AiMoney {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode AI payload for cost estimation.');
        }

        $estimatedInput = strlen($json) + $inputBuffer;
        $rates = $this->ratesFor($model, $estimatedInput);

        return AiMoney::estimateFromTokensAndRates(
            $estimatedInput,
            $maxTokens,
            $rates['input'],
            $rates['output'],
        )->add($this->webSearchFee($maxWebSearches));
    }

    /**
     * 呼び出し後の実際の金額（トークン代＋Web 検索の利用料）。
     */
    public function actualCost(string $model, int $inputTokens, int $outputTokens, int $webSearchRequests = 0): AiMoney
    {
        $rates = $this->ratesFor($model, $inputTokens);

        return AiMoney::estimateFromTokensAndRates(
            $inputTokens,
            $outputTokens,
            $rates['input'],
            $rates['output'],
        )->add($this->webSearchFee($webSearchRequests));
    }

    /**
     * Web 検索 $requests 回分の利用料。
     */
    public function webSearchFee(int $requests): AiMoney
    {
        if ($requests <= 0) {
            return AiMoney::zero();
        }

        return AiMoney::of((string) config('ai.tool_pricing.web_search_per_request', '0.01'))->times($requests);
    }

    /**
     * 音声の長さで課金するモデル（pricing に per_audio_minute があるもの）か。
     */
    public function isPricedPerAudioMinute(string $model): bool
    {
        $pricing = config('ai.pricing')[$model] ?? null;

        return is_array($pricing) && isset($pricing['per_audio_minute']);
    }

    /**
     * 音声 $seconds 秒分の料金（1分あたりの単価を秒割り。端数は切り上げ）。
     * 音声の長さで課金しないモデルは null。
     */
    public function audioDurationCost(string $model, int $seconds): ?AiMoney
    {
        if (! $this->isPricedPerAudioMinute($model)) {
            return null;
        }

        $perMinute = $this->rateToString(config('ai.pricing')[$model]['per_audio_minute']);

        return AiMoney::of($perMinute)->times(max(0, $seconds))->divideCeil(60);
    }

    public function monthlyLimit(): AiMoney
    {
        $limit = config('ai.limits.monthly_usd_per_user', '10');

        if (is_int($limit)) {
            return AiMoney::of($limit);
        }

        if (is_float($limit)) {
            return AiMoney::of(rtrim(rtrim(sprintf('%.10F', $limit), '0'), '.') ?: '0');
        }

        if (is_string($limit) && is_numeric($limit)) {
            return AiMoney::of($limit);
        }

        return AiMoney::of('10');
    }

    /**
     * 価格表に無いモデルは default（$3/$15）へフォールバックする。
     *
     * フォールバック自体は必要だが、無言で行うと「月次上限 $10」が実際の
     * 金額を意味しなくなったことに誰も気づけない。モデルを差し替えて
     * config/ai.php の pricing 更新を忘れた場合を検知できるよう警告を残す
     * （docs/audit/2026-07-26-pre-release-audit.md H-5）。
     *
     * 課金経路はホットパスなので、同一モデルにつき1プロセス1回だけ出す。
     *
     * 入力が長いと高い単価になるモデル（long_context）は、$inputTokens が閾値を超えたときに
     * その単価を返す（閾値ちょうどは通常の単価）。
     *
     * @return array{input: string, output: string}
     */
    public function ratesFor(string $model, ?int $inputTokens = null): array
    {
        $pricing = config("ai.pricing.{$model}");

        if (! is_array($pricing)) {
            $this->warnOnceAboutMissingPricing($model);

            $pricing = config('ai.pricing.default');
        }

        $longContext = is_array($pricing) ? ($pricing['long_context'] ?? null) : null;
        if (
            $inputTokens !== null
            && is_array($longContext)
            && $inputTokens > (int) ($longContext['above_input_tokens'] ?? PHP_INT_MAX)
        ) {
            $pricing = $longContext;
        }

        $input = is_array($pricing) ? ($pricing['input'] ?? 3.0) : 3.0;
        $output = is_array($pricing) ? ($pricing['output'] ?? 15.0) : 15.0;

        return [
            'input' => $this->rateToString($input),
            'output' => $this->rateToString($output),
        ];
    }

    /**
     * @var array<string, true>
     */
    private array $warnedModels = [];

    private function warnOnceAboutMissingPricing(string $model): void
    {
        if (isset($this->warnedModels[$model])) {
            return;
        }

        $this->warnedModels[$model] = true;

        Log::warning('AI pricing table has no entry for model; falling back to default rates.', [
            'model' => $model,
            'hint' => 'config/ai.php の pricing に該当モデルを追加してください。'
                .'未追加のままだと月次上限が実際の金額とずれます。',
        ]);
    }

    private function rateToString(mixed $rate): string
    {
        if (is_int($rate)) {
            return (string) $rate;
        }

        if (is_float($rate)) {
            return rtrim(rtrim(sprintf('%.10F', $rate), '0'), '.') ?: '0';
        }

        if (is_string($rate) && is_numeric($rate)) {
            return $rate;
        }

        return '0';
    }
}
