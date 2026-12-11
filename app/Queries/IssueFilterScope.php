<?php

namespace App\Queries;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * 課題の検索条件（IssueIndexRequest::filters()）をクエリに当てる。一覧・ガントで同じ条件を使う（issues-proposal.md I10）。
 */
final class IssueFilterScope
{
    /**
     * @param  Builder<Issue>  $query
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     * @param  CarbonImmutable  $today  利用者のタイムゾーンでの今日（期日の超過に使う）
     */
    public static function apply(Builder $query, array $filters, CarbonImmutable $today): void
    {
        $filters['archived'] ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');

        if ($filters['q'] !== null) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner
                ->where('issue_key', 'like', $like)
                ->orWhere('title', 'like', $like)
                ->orWhere('description', 'like', $like));
        }

        if ($filters['status'] !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if ($filters['life_area'] !== null) {
            $filters['life_area'] === 'none'
                ? $query->whereNull('life_area_id')
                : $query->where('life_area_id', $filters['life_area']);
        }

        if ($filters['goal'] !== null) {
            $filters['goal'] === 'none'
                ? $query->whereNull('goal_id')
                : $query->where('goal_id', $filters['goal']);
        }

        if ($filters['due'] === 'none') {
            $query->whereNull('due_on');
        } elseif ($filters['due'] === 'overdue') {
            // 期日当日は超過ではない。完了は除く（保留・構想なども含めて「過ぎている」を出し、画面で状態を見せる）。
            $query->whereDate('due_on', '<', $today->toDateString())
                ->where('status', '!=', IssueStatus::Completed->value);
        }

        if ($filters['priority'] === 'none') {
            $query->whereNull('priority');
        }
    }
}
