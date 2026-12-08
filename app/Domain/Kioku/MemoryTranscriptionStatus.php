<?php

namespace App\Domain\Kioku;

/**
 * 音声の記憶の文字起こしの状態（memories.transcription_status）。
 * 音声でない記憶は null。モデルの属性は string|null のまま。
 */
enum MemoryTranscriptionStatus: string
{
    /** 文字起こし待ち（文字起こしが未設定の環境ではこのまま留まる）。 */
    case Pending = 'pending';

    /** 文字起こしの実行中。 */
    case Processing = 'processing';

    /** 文字起こし完了。 */
    case Ready = 'ready';

    /** 失敗。利用者が再試行できる。 */
    case Failed = 'failed';

    /**
     * ジョブが受け持てる（待ち・実行中の）状態の値。
     *
     * @return list<string>
     */
    public static function inFlightValues(): array
    {
        return [self::Pending->value, self::Processing->value];
    }
}
