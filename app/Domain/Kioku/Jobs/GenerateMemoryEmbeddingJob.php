<?php

namespace App\Domain\Kioku\Jobs;

use App\Domain\Kioku\Embedding\EmbeddingFailedException;
use App\Domain\Kioku\Embedding\EmbeddingGateway;
use App\Domain\Kioku\Embedding\EmbeddingRequest;
use App\Domain\Kioku\Embedding\SearchDocumentBuilder;
use App\Domain\Kioku\Embedding\VectorStore;
use App\Domain\Kioku\MemoryEmbeddingStatus;
use App\Domain\Kioku\Models\Memory;
use App\Domain\Kioku\Models\MemoryEmbedding;
use App\Support\QueueLimits;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateMemoryEmbeddingJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = QueueLimits::JOB_TIMEOUT_SECONDS;

    /** @var list<int> */
    public array $backoff = [10, 30, 90];

    public int $uniqueFor = 3600;

    public function __construct(
        public string $memoryId,
        public ?string $modelOverride = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->modelOverride === null || $this->modelOverride === ''
            ? $this->memoryId
            : $this->memoryId.':'.$this->modelOverride;
    }

    public function handle(
        EmbeddingGateway $gateway,
        SearchDocumentBuilder $builder,
        VectorStore $store,
    ): void {
        if (! config('kioku.embedding.enabled', false)) {
            return;
        }

        if (config('kioku.embedding.provider', 'none') === 'none') {
            return;
        }

        $memory = Memory::query()->withoutUserScope()->find($this->memoryId);
        if ($memory === null) {
            return;
        }

        if ($memory->sensitive || $memory->source_type === Memory::SOURCE_KIOKU_LETTER) {
            $store->deleteForMemory($memory->id, (int) $memory->user_id);

            return;
        }

        $built = $builder->build($memory, $this->modelOverride);
        if ($built === null) {
            return;
        }

        $provider = (string) config('kioku.embedding.provider');
        $embedding = MemoryEmbedding::query()
            ->withoutUserScope()
            ->firstOrNew([
                'memory_id' => $memory->id,
                'provider' => $provider === 'fake' ? 'fake' : 'openai',
                'model' => $built['model'],
                'schema_version' => $built['schema_version'],
            ], [
                'user_id' => $memory->user_id,
                'status' => MemoryEmbeddingStatus::Pending->value,
                'content_hash' => $built['content_hash'],
            ]);

        if (! $embedding->exists) {
            $embedding->user_id = $memory->user_id;
            $embedding->content_hash = $built['content_hash'];
            $embedding->status = MemoryEmbeddingStatus::Pending->value;
            $embedding->save();
        }

        // Same hash already ready → zero API calls.
        if (
            $embedding->status === MemoryEmbeddingStatus::Ready->value
            && $embedding->content_hash === $built['content_hash']
            && $embedding->vector !== null
        ) {
            return;
        }

        if (! $this->claim($embedding, $built['content_hash'])) {
            return;
        }

        try {
            $result = $gateway->embed(new EmbeddingRequest(
                userId: (int) $memory->user_id,
                memoryId: $memory->id,
                text: $built['document'],
                model: $built['model'],
                dimensions: (int) config('kioku.embedding.dimensions', 1536),
            ));

            // Stale write guard: re-read Memory and recompute hash before publish.
            // Tag/title edits during the API call must not leave an outdated vector ready.
            $fresh = Memory::query()->withoutUserScope()->find($this->memoryId);
            if ($fresh === null) {
                return;
            }

            $rebuilt = $builder->build($fresh, $this->modelOverride);
            if ($rebuilt === null || $rebuilt['content_hash'] !== $built['content_hash']) {
                MemoryEmbedding::query()
                    ->withoutUserScope()
                    ->whereKey($embedding->id)
                    ->where('status', MemoryEmbeddingStatus::Processing->value)
                    ->update([
                        'status' => MemoryEmbeddingStatus::Pending->value,
                        'content_hash' => $rebuilt['content_hash'] ?? $built['content_hash'],
                        'error_code' => null,
                    ]);

                Log::info('GenerateMemoryEmbeddingJob stale content rejected before publish', [
                    'memory_id' => $this->memoryId,
                ]);

                if ($rebuilt !== null && ! $fresh->sensitive) {
                    self::dispatch($this->memoryId, $this->modelOverride);
                }

                return;
            }

            $updated = MemoryEmbedding::query()
                ->withoutUserScope()
                ->whereKey($embedding->id)
                ->where('status', MemoryEmbeddingStatus::Processing->value)
                ->where('content_hash', $rebuilt['content_hash'])
                ->update([
                    'vector' => json_encode($result->vector, JSON_THROW_ON_ERROR),
                    'dimensions' => $result->dimensions,
                    'status' => MemoryEmbeddingStatus::Ready->value,
                    'input_tokens' => $result->inputTokens,
                    'actual_usd' => $result->actualUsd,
                    'embedded_at' => now(),
                    'error_code' => null,
                    'provider' => $result->provider,
                    'model' => $result->model,
                ]);

            if ($updated === 1) {
                // Evict only after the new vector is ready so a failed generation
                // cannot shrink semantic coverage.
                $this->enforceUserCap((int) $memory->user_id, $embedding->id);
            } else {
                Log::info('GenerateMemoryEmbeddingJob stale write rejected', [
                    'memory_id' => $this->memoryId,
                ]);
            }
        } catch (EmbeddingFailedException $e) {
            Log::warning('GenerateMemoryEmbeddingJob failed', [
                'memory_id' => $this->memoryId,
                'error_code' => $e->errorCode,
                'permanent' => $e->permanent,
            ]);

            if ($e->permanent || $this->attempts() >= $this->tries) {
                $this->markFailed($embedding->id, $e->errorCode);

                return;
            }

            MemoryEmbedding::query()
                ->withoutUserScope()
                ->whereKey($embedding->id)
                ->where('status', MemoryEmbeddingStatus::Processing->value)
                ->update(['status' => MemoryEmbeddingStatus::Pending->value, 'error_code' => $e->errorCode]);

            throw $e;
        } catch (Throwable $e) {
            Log::warning('GenerateMemoryEmbeddingJob unexpected failure', [
                'memory_id' => $this->memoryId,
            ]);

            if ($this->attempts() >= $this->tries) {
                $this->markFailed($embedding->id, 'unexpected_error');

                return;
            }

            MemoryEmbedding::query()
                ->withoutUserScope()
                ->whereKey($embedding->id)
                ->where('status', MemoryEmbeddingStatus::Processing->value)
                ->update(['status' => MemoryEmbeddingStatus::Pending->value]);

            throw $e;
        }
    }

    private function claim(MemoryEmbedding $embedding, string $contentHash): bool
    {
        $claimable = $this->attempts() > 1
            ? [MemoryEmbeddingStatus::Pending->value, MemoryEmbeddingStatus::Processing->value, MemoryEmbeddingStatus::Failed->value]
            : [MemoryEmbeddingStatus::Pending->value, MemoryEmbeddingStatus::Failed->value, MemoryEmbeddingStatus::Ready->value];

        $claimed = MemoryEmbedding::query()
            ->withoutUserScope()
            ->whereKey($embedding->id)
            ->whereIn('status', $claimable)
            ->update([
                'status' => MemoryEmbeddingStatus::Processing->value,
                'content_hash' => $contentHash,
                'claimed_at' => now(),
                'error_code' => null,
            ]);

        return $claimed === 1;
    }

    private function markFailed(string $embeddingId, string $errorCode): void
    {
        MemoryEmbedding::query()
            ->withoutUserScope()
            ->whereKey($embeddingId)
            ->whereIn('status', [MemoryEmbeddingStatus::Pending->value, MemoryEmbeddingStatus::Processing->value])
            ->update([
                'status' => MemoryEmbeddingStatus::Failed->value,
                'error_code' => $errorCode,
            ]);
    }

    private function enforceUserCap(int $userId, string $keepId): void
    {
        $cap = (int) config('kioku.embedding.max_memories_per_user', 1000);
        $readyCount = MemoryEmbedding::query()
            ->withoutUserScope()
            ->where('user_id', $userId)
            ->where('status', MemoryEmbeddingStatus::Ready->value)
            ->count();

        if ($readyCount <= $cap) {
            return;
        }

        $overflow = $readyCount - $cap;
        if ($overflow <= 0) {
            return;
        }

        $ids = MemoryEmbedding::query()
            ->withoutUserScope()
            ->where('user_id', $userId)
            ->where('status', MemoryEmbeddingStatus::Ready->value)
            ->where('id', '!=', $keepId)
            ->orderBy('embedded_at')
            ->limit($overflow)
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            MemoryEmbedding::query()->withoutUserScope()->whereIn('id', $ids)->delete();
        }
    }
}
