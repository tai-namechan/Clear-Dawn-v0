<?php

namespace Tests\Feature\Ai;

use App\Domain\Shared\AI\AiGateway;
use App\Domain\Shared\AI\AiMoney;
use App\Domain\Shared\AI\AiRefusalException;
use App\Domain\Shared\AI\PromptTemplate;
use App\Domain\Shared\Models\AiUsageRequest;
use App\Enums\AiUsageRequestStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Claude 5.5 世代へ切り替えたときの AiGateway の約束（docs: config/ai.php の request_options）。
 */
class AiGatewayModelOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 手元の .env がモデルを固定していても、この約束は既定のモデルで確かめる。
        config([
            'ai.anthropic.api_key' => 'test-key',
            'ai.models.cheap' => 'claude-haiku-5-5',
            'ai.models.strong' => 'claude-sonnet-5-5',
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  list<array<string, mixed>>  $tools
     * @return array{text: string, model: string, input_tokens: int, output_tokens: int, usage_request_id: string}
     */
    private function completeVia(string $tier, array $response, array $tools = []): array
    {
        Http::fake([$this->anthropicFakePattern() => Http::response($response)]);

        return app(AiGateway::class)->complete(
            userId: User::factory()->create()->id,
            feature: 'test.feature',
            prompt: PromptTemplate::make('t', 'prefix', 'suffix'),
            tier: $tier,
            maxTokens: 200,
            tools: $tools,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function ok(array $usage = ['input_tokens' => 10, 'output_tokens' => 5]): array
    {
        return ['content' => [['type' => 'text', 'text' => 'ok']], 'usage' => $usage, 'stop_reason' => 'end_turn'];
    }

    public function test_haiku_5_5_requests_turn_thinking_off(): void
    {
        $this->completeVia('cheap', $this->ok());

        Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-haiku-5-5'
            && $request['thinking'] === ['type' => 'disabled']);
    }

    public function test_sonnet_5_5_requests_use_between_tools_instead_of_disabled(): void
    {
        $this->completeVia('strong', $this->ok());

        Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-sonnet-5-5'
            && $request['thinking'] === ['type' => 'between_tools']);
    }

    public function test_models_without_options_send_no_thinking_field(): void
    {
        config(['ai.models.cheap' => 'claude-haiku-4-5-20251001']);

        $this->completeVia('cheap', $this->ok());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('thinking', $request->data()));
    }

    public function test_text_is_read_from_text_blocks_even_after_a_thinking_block(): void
    {
        $result = $this->completeVia('cheap', [
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 's'], ['type' => 'text', 'text' => '答え']],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            'stop_reason' => 'end_turn',
        ]);

        $this->assertSame('答え', $result['text']);
    }

    public function test_a_refusal_is_charged_and_raised_as_an_exception(): void
    {
        try {
            $this->completeVia('strong', [
                'content' => [],
                'usage' => ['input_tokens' => 1000, 'output_tokens' => 0],
                'stop_reason' => 'refusal',
                'stop_details' => ['type' => 'refusal', 'category' => 'cyber'],
            ]);
            $this->fail('A refusal must raise AiRefusalException.');
        } catch (AiRefusalException $e) {
            $this->assertSame('cyber', $e->category);
        }

        $request = AiUsageRequest::query()->withoutUserScope()->sole();
        $this->assertSame(AiUsageRequestStatus::Settled, $request->status);
        // 1,000 input tokens at Sonnet 5.5 ($2/MTok) => $0.002
        $this->assertSame('0.002000', AiMoney::of((string) $request->actual_usd)->toString());
    }

    public function test_web_searches_reported_in_usage_are_added_to_the_cost(): void
    {
        $this->completeVia('cheap', $this->ok([
            'input_tokens' => 10_000,
            'output_tokens' => 0,
            'server_tool_use' => ['web_search_requests' => 2],
        ]), [['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => 3]]);

        $request = AiUsageRequest::query()->withoutUserScope()->sole();
        // 10K input at Haiku 5.5 ($0.10/MTok) = $0.001, plus 2 searches at $0.01
        $this->assertSame('0.021000', AiMoney::of((string) $request->actual_usd)->toString());
        $this->assertFalse(AiMoney::of((string) $request->actual_usd)->greaterThan(AiMoney::of((string) $request->estimated_usd)));
    }

    public function test_any_web_search_tool_version_reserves_its_search_fees(): void
    {
        $this->completeVia('cheap', $this->ok(), [['type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 4]]);

        $request = AiUsageRequest::query()->withoutUserScope()->sole();
        $this->assertTrue(AiMoney::of((string) $request->estimated_usd)->greaterThanOrEqual(AiMoney::of('0.04')));
    }
}
