<?php

namespace App\Domain\Kioku;

/**
 * キオクの記憶（memories.status）の処理状態。モデルの属性は string のまま。
 *
 * 保存 → AI 整理 → 完了 の順に進む。検索・手紙・ベクトル生成の対象は Ready だけ。
 */
enum MemoryStatus: string
{
    /** 保存済み。AI 整理を待っている（新規作成時の既定値）。 */
    case Captured = 'captured';

    /** AI 整理の実行中。 */
    case Enriching = 'enriching';

    /** AI 整理まで完了。検索・手紙・ベクトル生成の対象になる。 */
    case Ready = 'ready';

    /** AI 整理（または文字起こし）に失敗した。原文は残っている。 */
    case Failed = 'failed';

    /** アーカイブ済み。一覧と検索に出さない。 */
    case Archived = 'archived';

    /**
     * もう AI 整理を走らせない状態（完了・失敗・アーカイブ）の値。
     *
     * @return list<string>
     */
    public static function settledValues(): array
    {
        return [self::Ready->value, self::Failed->value, self::Archived->value];
    }

    /**
     * 利用者が「もう一度整理」をやり直せる状態の値。処理中の記憶は途中でリセットしない。
     *
     * @return list<string>
     */
    public static function reprocessableValues(): array
    {
        return [self::Ready->value, self::Failed->value];
    }

    /**
     * AI 整理のジョブが受け持てる（処理待ち・処理中の）状態の値。
     *
     * @return list<string>
     */
    public static function inFlightValues(): array
    {
        return [self::Captured->value, self::Enriching->value];
    }
}
