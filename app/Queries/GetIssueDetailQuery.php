<?php

namespace App\Queries;

use App\Enums\IssueStatus;
use App\Models\Goal;
use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\LifeArea;
use App\Models\User;

/**
 * 課題の詳細（項目・親子・コメント・変更履歴）と、編集フォームの選択肢。
 */
final class GetIssueDetailQuery
{
    /** 一度に見せる履歴の件数 */
    public const HISTORY_LIMIT = 200;

    private const FIELD_LABELS = [
        'title' => 'タイトル',
        'description' => '説明',
        'status' => '状態',
        'parent_issue_id' => '親の課題',
        'life_area_id' => 'カテゴリー',
        'goal_id' => '目標',
        'starts_on' => '開始日',
        'due_on' => '期日',
        'priority' => '優先度',
        'estimate_minutes' => '見積（分）',
        'body' => 'コメント',
    ];

    private const ACTION_LABELS = [
        IssueChangeLog::ACTION_CREATED => '作成',
        IssueChangeLog::ACTION_UPDATED => '編集',
        IssueChangeLog::ACTION_ARCHIVED => 'アーカイブ',
        IssueChangeLog::ACTION_RESTORED => 'アーカイブから戻す',
        IssueChangeLog::ACTION_COMMENTED => 'コメント',
        IssueChangeLog::ACTION_COMMENT_EDITED => 'コメントの訂正',
        IssueChangeLog::ACTION_COMMENT_DELETED => 'コメントの削除',
    ];

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, Issue $issue): array
    {
        $issue->load([
            'parent:id,issue_key,title',
            'children' => fn ($query) => $query->select(['id', 'parent_issue_id', 'issue_key', 'title', 'status', 'due_on', 'archived_at']),
            'lifeArea:id,name,color',
            'goal:id,name',
            'comments',
        ]);
        $logs = $issue->changeLogs()->limit(self::HISTORY_LIMIT)->get();

        return [
            'issue' => [
                ...IssuePresenter::row($issue),
                'description' => $issue->description,
                'revision' => $issue->revision,
                'createdAt' => $issue->created_at?->toIso8601String(),
                'parent' => $issue->parent === null ? null : [
                    'id' => $issue->parent->id,
                    'key' => $issue->parent->issue_key,
                    'title' => $issue->parent->title,
                ],
                'children' => $issue->children->map(fn (Issue $child): array => [
                    'id' => $child->id,
                    'key' => $child->issue_key,
                    'title' => $child->title,
                    'status' => $child->status->value,
                    'statusLabel' => $child->status->label(),
                    'dueOn' => $child->due_on?->toDateString(),
                    'archived' => $child->isArchived(),
                ])->all(),
                'comments' => $issue->comments->map(fn ($comment): array => [
                    'id' => $comment->id,
                    'body' => $comment->deleted_at === null ? $comment->body : null,
                    'deleted' => $comment->deleted_at !== null,
                    'revision' => $comment->revision,
                    'edited' => $comment->revision > 1 && $comment->deleted_at === null,
                    'createdAt' => $comment->created_at?->toIso8601String(),
                ])->all(),
                'history' => $this->history($user, $logs),
            ],
            'options' => $this->options($user, $issue),
        ];
    }

    /**
     * 絞り込みに使う選択肢だけ（一覧以外の画面用。親の候補などは読まない）。
     *
     * @return array{statuses: list<array{value: string, label: string}>, lifeAreas: list<array{id: string, name: string}>}
     */
    public function filterOptions(User $user): array
    {
        return [
            'statuses' => IssueStatus::options(),
            'lifeAreas' => array_values(LifeArea::query()->where('user_id', $user->id)->where('is_active', true)->orderBy('sort_order')
                ->get(['id', 'name'])->map(fn (LifeArea $area): array => ['id' => $area->id, 'name' => $area->name])->all()),
        ];
    }

    /**
     * フォームの選択肢（自分のカテゴリー・目標・親にできる課題）。
     *
     * @return array<string, mixed>
     */
    public function options(User $user, ?Issue $issue = null): array
    {
        $parentCandidates = Issue::query()
            ->ownedBy($user)
            ->whereNull('parent_issue_id')
            ->whereNull('archived_at')
            ->when($issue !== null, fn ($query) => $query->whereKeyNot($issue->id))
            ->orderBy('issue_key')
            ->get(['id', 'issue_key', 'title']);

        $lifeAreas = LifeArea::query()->where('user_id', $user->id)->where('is_active', true)->orderBy('sort_order')
            ->get(['id', 'name'])->map(fn (LifeArea $area): array => ['id' => $area->id, 'name' => $area->name])->all();
        $goals = Goal::query()->where('user_id', $user->id)->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name'])->map(fn (Goal $goal): array => ['id' => $goal->id, 'name' => $goal->name])->all();

        // いま付いているカテゴリー・目標が削除済み・非表示でも、選択肢に残して編集で外れないようにする。
        if ($issue?->lifeArea !== null && ! in_array($issue->lifeArea->id, array_column($lifeAreas, 'id'), true)) {
            $lifeAreas[] = ['id' => $issue->lifeArea->id, 'name' => $issue->lifeArea->name.'（使っていない）'];
        }

        if ($issue?->goal !== null && ! in_array($issue->goal->id, array_column($goals, 'id'), true)) {
            $goals[] = ['id' => $issue->goal->id, 'name' => $issue->goal->name.'（削除済み）'];
        }

        return [
            'statuses' => IssueStatus::options(),
            'lifeAreas' => $lifeAreas,
            'goals' => $goals,
            'parents' => $parentCandidates->map(fn (Issue $candidate): array => [
                'id' => $candidate->id,
                'label' => "{$candidate->issue_key} {$candidate->title}",
            ])->all(),
            // 子を持つ課題は、ほかの課題の子にできない（2 階層まで）。
            'canHaveParent' => $issue === null || ! $issue->children()->exists(),
        ];
    }

    /**
     * @param  iterable<IssueChangeLog>  $logs
     * @return list<array<string, mixed>>
     */
    private function history(User $user, iterable $logs): array
    {
        $names = $this->referencedNames($user, $logs);
        $entries = [];

        foreach ($logs as $log) {
            $changes = [];

            foreach ($log->changes as $field => $change) {
                if (! is_array($change) || ! array_key_exists('to', $change)) {
                    continue;
                }

                $changes[] = [
                    'field' => self::FIELD_LABELS[$field] ?? $field,
                    'from' => $this->display($field, $change['from'] ?? null, $names),
                    'to' => $this->display($field, $change['to'], $names),
                ];
            }

            $entries[] = [
                'id' => $log->id,
                'action' => $log->action,
                'actionLabel' => self::ACTION_LABELS[$log->action] ?? $log->action,
                'changes' => $changes,
                'recordedAt' => $log->recorded_at->toIso8601String(),
            ];
        }

        return $entries;
    }

    /**
     * 履歴の中の ID を名前にする（自分のものだけ）。
     *
     * @param  iterable<IssueChangeLog>  $logs
     * @return array<string, string>
     */
    private function referencedNames(User $user, iterable $logs): array
    {
        $ids = ['life_area_id' => [], 'goal_id' => [], 'parent_issue_id' => []];

        foreach ($logs as $log) {
            foreach (array_keys($ids) as $field) {
                foreach (['from', 'to'] as $side) {
                    $value = $log->changes[$field][$side] ?? null;

                    if (is_string($value)) {
                        $ids[$field][] = $value;
                    }
                }
            }
        }

        return [
            ...LifeArea::withTrashed()->where('user_id', $user->id)->whereKey($ids['life_area_id'])->pluck('name', 'id')->all(),
            ...Goal::withTrashed()->where('user_id', $user->id)->whereKey($ids['goal_id'])->pluck('name', 'id')->all(),
            ...Issue::query()->ownedBy($user)->whereKey($ids['parent_issue_id'])->get(['id', 'issue_key', 'title'])
                ->mapWithKeys(fn (Issue $parent): array => [$parent->id => "{$parent->issue_key} {$parent->title}"])->all(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     */
    private function display(string $field, mixed $value, array $names): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($field === 'status') {
            return IssueStatus::tryFrom((string) $value)?->label() ?? (string) $value;
        }

        if (in_array($field, ['life_area_id', 'goal_id', 'parent_issue_id'], true)) {
            return $names[(string) $value] ?? '（見つかりません）';
        }

        return is_scalar($value) ? (string) $value : null;
    }
}
