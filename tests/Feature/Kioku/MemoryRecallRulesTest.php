<?php

namespace Tests\Feature\Kioku;

use App\Domain\Kioku\Jobs\EnrichMemoryJob;
use App\Domain\Kioku\MemoryStatus;
use App\Domain\Kioku\Models\Memory;
use App\Domain\Kioku\Services\MemoryReprocessService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 「思い出す対象にしてよい記憶」の判定（Memory::recallable / isRecallable）と、
 * やり直しの条件（MemoryReprocessService）。
 */
class MemoryRecallRulesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function memoryCases(): array
    {
        return [
            '整理完了の普通の記憶' => [['status' => 'ready', 'sensitive' => false, 'source_type' => 'manual'], true],
            '整理中' => [['status' => 'enriching', 'sensitive' => false, 'source_type' => 'manual'], false],
            '失敗' => [['status' => 'failed', 'sensitive' => false, 'source_type' => 'manual'], false],
            '機密' => [['status' => 'ready', 'sensitive' => true, 'source_type' => 'manual'], false],
            '手紙由来' => [['status' => 'ready', 'sensitive' => false, 'source_type' => 'kioku_letter'], false],
            'ヨユウ由来' => [['status' => 'ready', 'sensitive' => false, 'source_type' => 'yoyu'], true],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('memoryCases')]
    public function test_scope_and_model_check_agree(array $attributes, bool $expected): void
    {
        $memory = Memory::factory()->create($attributes);

        $this->assertSame($expected, $memory->isRecallable());
        $this->assertSame($expected, Memory::query()->withoutUserScope()->recallable()->whereKey($memory->id)->exists());
    }

    public function test_visible_hides_archived_memories(): void
    {
        $user = User::factory()->create();
        $kept = Memory::factory()->create(['user_id' => $user->id, 'status' => 'ready']);
        Memory::factory()->create(['user_id' => $user->id, 'status' => 'archived']);

        $ids = Memory::query()->withoutUserScope()->where('user_id', $user->id)->visible()->pluck('id')->all();

        $this->assertSame([$kept->id], $ids);
    }

    public function test_reenrich_resets_a_finished_memory_and_queues_one_job(): void
    {
        Bus::fake([EnrichMemoryJob::class]);
        $memory = Memory::factory()->create(['status' => 'ready', 'memory_type' => 'idea', 'summary' => '古い要約']);

        $result = app(MemoryReprocessService::class)->reenrich($memory);

        $this->assertSame(MemoryReprocessService::STARTED, $result);
        $memory->refresh();
        $this->assertSame(MemoryStatus::Captured->value, $memory->status);
        $this->assertNull($memory->memory_type);
        $this->assertNull($memory->summary);
        Bus::assertDispatchedTimes(EnrichMemoryJob::class, 1);
    }

    public function test_reenrich_does_not_reset_a_memory_that_is_being_enriched(): void
    {
        Bus::fake([EnrichMemoryJob::class]);
        $memory = Memory::factory()->create(['status' => 'enriching', 'summary' => '途中']);

        $result = app(MemoryReprocessService::class)->reenrich($memory);

        $this->assertSame(MemoryReprocessService::NOT_ELIGIBLE, $result);
        $this->assertSame('enriching', $memory->fresh()->status);
        Bus::assertNotDispatched(EnrichMemoryJob::class);
    }

    public function test_retry_transcription_reports_when_transcription_is_not_configured(): void
    {
        config()->set('kioku.transcription.provider', 'none');
        $memory = Memory::factory()->create(['source_type' => 'voice', 'transcription_status' => 'failed']);

        $this->assertSame(MemoryReprocessService::NOT_CONFIGURED, app(MemoryReprocessService::class)->retryTranscription($memory));
        $this->assertSame('failed', $memory->fresh()->transcription_status);
    }
}
