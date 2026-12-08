<?php

namespace App\Domain\Kioku\Services;

use App\Domain\Kioku\Jobs\EnrichMemoryJob;
use App\Domain\Kioku\Jobs\TranscribeMemoryAudioJob;
use App\Domain\Kioku\MemoryStatus;
use App\Domain\Kioku\MemoryTranscriptionStatus;
use App\Domain\Kioku\Models\Memory;

/**
 * 利用者の操作で、記憶の AI 整理・文字起こしをやり直す。
 *
 * どちらも「今の状態がやり直せる状態のときだけ」書き換える条件付き更新で行い、
 * 処理中の記憶を途中でリセットしない。書き換えた場合だけジョブを1回投入する（有料 AI）。
 * 原文（raw_content・音声）は変更しない。
 */
final class MemoryReprocessService
{
    /** やり直しを開始した。 */
    public const STARTED = 'started';

    /** 処理中など、やり直せる状態ではなかった。 */
    public const NOT_ELIGIBLE = 'not_eligible';

    /** 文字起こしがこの環境で未設定。 */
    public const NOT_CONFIGURED = 'not_configured';

    /**
     * AI 整理をやり直す（整理完了・失敗の記憶だけ）。
     *
     * 分類（memory_type）も消す。ジョブは memory_type が入っていると分類済みとみなして
     * 分類を飛ばすため、残すと再分類されない。
     *
     * @return self::STARTED|self::NOT_ELIGIBLE
     */
    public function reenrich(Memory $memory): string
    {
        $reset = Memory::query()
            ->withoutUserScope()
            ->whereKey($memory->id)
            ->where('user_id', $memory->user_id)
            ->whereIn('status', MemoryStatus::reprocessableValues())
            ->update([
                'memory_type' => null,
                'summary' => null,
                'structured_data' => null,
                'tags' => null,
                'status' => MemoryStatus::Captured->value,
            ]);

        if ($reset !== 1) {
            return self::NOT_ELIGIBLE;
        }

        EnrichMemoryJob::dispatch($memory->id);

        return self::STARTED;
    }

    /**
     * 音声の記憶の文字起こしをやり直す（文字起こしに失敗した記憶だけ）。
     *
     * @return self::STARTED|self::NOT_ELIGIBLE|self::NOT_CONFIGURED
     */
    public function retryTranscription(Memory $memory): string
    {
        if (config('kioku.transcription.provider', 'none') === 'none') {
            return self::NOT_CONFIGURED;
        }

        $reset = Memory::query()
            ->withoutUserScope()
            ->whereKey($memory->id)
            ->where('user_id', $memory->user_id)
            ->where('source_type', 'voice')
            ->where('transcription_status', MemoryTranscriptionStatus::Failed->value)
            ->update([
                'transcription_status' => MemoryTranscriptionStatus::Pending->value,
                'status' => MemoryStatus::Captured->value,
            ]);

        if ($reset !== 1) {
            return self::NOT_ELIGIBLE;
        }

        TranscribeMemoryAudioJob::dispatch($memory->id);

        return self::STARTED;
    }
}
