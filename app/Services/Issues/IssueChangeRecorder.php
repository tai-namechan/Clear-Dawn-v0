<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;

/**
 * 課題の変更履歴を残す（追記のみ）。項目の変更は { 項目: { from, to } } の形にそろえる。
 */
final class IssueChangeRecorder
{
    /** 履歴に残す項目と、その並び。 */
    private const FIELD_ORDER = [
        'title', 'status', 'description', 'parent_issue_id', 'life_area_id', 'goal_id',
        'starts_on', 'due_on', 'priority', 'estimate_minutes',
    ];

    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(Issue $issue, string $action, array $changes, ?User $actor): IssueChangeLog
    {
        return IssueChangeLog::query()->create([
            'user_id' => $issue->user_id,
            'issue_id' => $issue->id,
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'changes' => $changes,
            'recorded_at' => now(),
        ]);
    }

    /**
     * 保存前の Issue の変更点（getDirty）を { 項目: { from, to } } にする。revision などの管理用の列は含めない。
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function diff(Issue $issue): array
    {
        $changes = [];
        $dirty = array_keys($issue->getDirty());

        // 履歴は画面のフォームと同じ順に並べる（変わった順ではない）。
        foreach (self::FIELD_ORDER as $field) {
            if (! in_array($field, $dirty, true)) {
                continue;
            }

            $changes[$field] = [
                'from' => self::plain($issue->getOriginal($field)),
                'to' => self::plain($issue->getAttribute($field)),
            ];
        }

        return $changes;
    }

    /**
     * 履歴に入れる値（Enum は値、日付は Y-m-d）。
     */
    public static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
