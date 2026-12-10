<?php

namespace App\Queries;

use App\Models\Issue;

/**
 * 一覧と詳細で共通の、課題 1 件の表示用の形。
 */
final class IssuePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function row(Issue $issue): array
    {
        return [
            'id' => $issue->id,
            'key' => $issue->issue_key,
            'title' => $issue->title,
            'status' => $issue->status->value,
            'statusLabel' => $issue->status->label(),
            'parentId' => $issue->parent_issue_id,
            'lifeArea' => $issue->lifeArea === null ? null : [
                'id' => $issue->lifeArea->id,
                'name' => $issue->lifeArea->name,
            ],
            'goal' => $issue->goal === null ? null : ['id' => $issue->goal->id, 'name' => $issue->goal->name],
            'startsOn' => $issue->starts_on?->toDateString(),
            'dueOn' => $issue->due_on?->toDateString(),
            'priority' => $issue->priority,
            'estimateMinutes' => $issue->estimate_minutes,
            'archived' => $issue->isArchived(),
            'updatedAt' => $issue->updated_at?->toIso8601String(),
        ];
    }
}
