<?php

namespace App\Domain\Kioku\Services;

use App\Domain\Kioku\KiokuLetterMode;
use App\Domain\Kioku\Models\KiokuConciergeSchedule;
use App\Domain\Kioku\Models\KiokuLetter;
use App\Domain\Kioku\Models\KiokuLetterItem;

/**
 * コンシェルジュ手紙の一覧と配信スケジュールの状態を、画面向けの形で取得する。
 *
 * キオクのホーム（最新の数通）と手紙一覧（多め）で同じ形を使う。
 * 本番（live）とテストの手紙は混ぜない（docs/product/kioku-concierge-daily-pilot.md）。
 * 生成中の手紙は一覧に出さない。
 */
final class KiokuLetterSummaryQuery
{
    /**
     * 新しい順に最大 $limit 通。判定済み・当たりの件数を添える。
     *
     * @return array<int, array{id: string, week_start: string, delivery_date: string, mode: string, cadence: string, status: string, character_variant: string|null, intro: string|null, item_count: int, judged_count: int, hit_count: int, opened: bool}>
     */
    public function letters(int $userId, KiokuLetterMode $mode, int $limit): array
    {
        return KiokuLetter::query()
            ->withoutUserScope()
            ->where('user_id', $userId)
            ->where('mode', $mode->value)
            ->where('status', '!=', KiokuLetter::STATUS_GENERATING)
            ->withCount([
                'items as judged_count' => fn ($query) => $query->whereNotNull('verdict'),
                'items as hit_count' => fn ($query) => $query->where('verdict', KiokuLetterItem::VERDICT_HIT),
            ])
            ->orderByDesc('delivery_date')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (KiokuLetter $letter): array => [
                'id' => $letter->id,
                'week_start' => $letter->week_start->toDateString(),
                'delivery_date' => $letter->delivery_date->toDateString(),
                'mode' => $letter->mode,
                'cadence' => $letter->cadence,
                'status' => $letter->status,
                'character_variant' => $letter->character_variant,
                'intro' => $letter->intro,
                'item_count' => $letter->item_count,
                'judged_count' => (int) $letter->getAttribute('judged_count'),
                'hit_count' => (int) $letter->getAttribute('hit_count'),
                'opened' => $letter->opened_at !== null,
            ])
            ->values()
            ->all();
    }

    /**
     * 日次配信スケジュールの状態。スケジュールが無ければ null（パイロット未開始）。
     *
     * @return array{state: string, pause_reason: string|null, consecutive_unopened: int}|null
     */
    public function schedule(int $userId): ?array
    {
        $schedule = KiokuConciergeSchedule::query()
            ->withoutUserScope()
            ->where('user_id', $userId)
            ->first(['state', 'pause_reason', 'consecutive_unopened']);

        if ($schedule === null) {
            return null;
        }

        return [
            'state' => $schedule->state,
            'pause_reason' => $schedule->pause_reason,
            'consecutive_unopened' => (int) $schedule->consecutive_unopened,
        ];
    }
}
