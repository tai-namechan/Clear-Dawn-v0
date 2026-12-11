<?php

namespace App\Queries;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\LifeArea;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * 課題の状況（issues-proposal.md §7.7）。今の件数だけを数える（完了率や過去との比較は作らない）。
 *
 * - scope で数える対象を分ける（all 全課題 / parents 親だけ / children 子だけ）。親と子を混ぜるのは all だけ。
 * - 親ごとの子の状態は、子の件数をそのまま数える（親の状態は親に付けたもので、ここから計算しない）。
 */
final class GetIssueOverviewQuery
{
    public const SCOPE_ALL = 'all';

    public const SCOPE_PARENTS = 'parents';

    public const SCOPE_CHILDREN = 'children';

    /** @var list<string> */
    public const SCOPES = [self::SCOPE_ALL, self::SCOPE_PARENTS, self::SCOPE_CHILDREN];

    /** 親ごとの子の状態を並べる親の上限 */
    public const MAX_PARENTS = 30;

    /**
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     * @param  self::SCOPE_*  $scope
     * @return array{
     *     total: int,
     *     byStatus: list<array{status: IssueStatus, count: int}>,
     *     byLifeArea: list<array{id: string|null, name: string, count: int}>,
     *     overdue: int,
     *     noDue: int,
     *     parents: list<array{issue: Issue, childTotal: int, childByStatus: array<string, int>}>,
     *     parentTotal: int,
     * }
     */
    public function handle(User $user, array $filters, string $scope, CarbonImmutable $today): array
    {
        $matching = fn (): Builder => Issue::query()
            ->ownedBy($user)
            ->where(fn (Builder $query) => IssueFilterScope::apply($query, $filters, $today));
        $base = fn (): Builder => $matching()
            ->when($scope === self::SCOPE_PARENTS, fn (Builder $query) => $query->whereNull('parent_issue_id'))
            ->when($scope === self::SCOPE_CHILDREN, fn (Builder $query) => $query->whereNotNull('parent_issue_id'));

        $statusCounts = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $areaCounts = $base()->selectRaw('life_area_id, count(*) as total')->groupBy('life_area_id')->pluck('total', 'life_area_id');

        return [
            'total' => (int) $statusCounts->sum(),
            'byStatus' => array_map(fn (IssueStatus $status): array => [
                'status' => $status,
                'count' => (int) ($statusCounts[$status->value] ?? 0),
            ], IssueStatus::cases()),
            'byLifeArea' => $this->byLifeArea($user, $areaCounts->all()),
            'overdue' => $base()
                ->whereDate('due_on', '<', $today->toDateString())
                ->where('status', '!=', IssueStatus::Completed->value)
                ->count(),
            'noDue' => $base()->whereNull('due_on')->count(),
            ...$this->parentsWithChildren($user, $matching),
        ];
    }

    /**
     * カテゴリーの並び順で件数を並べ、未分類を最後に置く。件数 0 のカテゴリーは出さない。
     *
     * @param  array<array-key, mixed>  $counts  life_area_id（未分類は空）=> 件数
     * @return list<array{id: string|null, name: string, count: int}>
     */
    private function byLifeArea(User $user, array $counts): array
    {
        $areas = LifeArea::withTrashed()
            ->where('user_id', $user->id)
            ->whereIn('id', array_filter(array_keys($counts), fn (mixed $id): bool => is_string($id) && $id !== ''))
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        $rows = array_values($areas->map(fn (LifeArea $area): array => [
            'id' => $area->id,
            'name' => $area->name,
            'count' => (int) $counts[$area->id],
        ])->all());

        $unclassified = (int) ($counts[''] ?? 0);

        if ($unclassified > 0) {
            $rows[] = ['id' => null, 'name' => '未分類', 'count' => $unclassified];
        }

        return $rows;
    }

    /**
     * 条件に合う子を持つ親と、その子の状態別の件数（親は MAX_PARENTS 件まで）。
     *
     * @param  callable(): Builder<Issue>  $matching  条件に合う課題
     * @return array{parents: list<array{issue: Issue, childTotal: int, childByStatus: array<string, int>}>, parentTotal: int}
     */
    private function parentsWithChildren(User $user, callable $matching): array
    {
        $parentIds = $matching()->whereNotNull('parent_issue_id')->select('parent_issue_id');

        $parentsQuery = Issue::query()->ownedBy($user)->whereIn('id', $parentIds);
        $parentTotal = (clone $parentsQuery)->count();
        $parents = $parentsQuery->orderBy('issue_key')->limit(self::MAX_PARENTS)->get();

        $counts = $matching()
            ->whereIn('parent_issue_id', $parents->map(fn (Issue $parent): string => $parent->id)->all())
            ->selectRaw('parent_issue_id, status, count(*) as total')
            ->groupBy('parent_issue_id', 'status')
            ->get();

        return [
            'parentTotal' => $parentTotal,
            'parents' => array_values($parents->map(function (Issue $parent) use ($counts): array {
                $byStatus = $counts
                    ->filter(fn (Issue $row): bool => $row->parent_issue_id === $parent->id)
                    ->mapWithKeys(fn (Issue $row): array => [$row->status->value => (int) $row->getAttribute('total')])
                    ->all();

                return ['issue' => $parent, 'childTotal' => array_sum($byStatus), 'childByStatus' => $byStatus];
            })->all()),
        ];
    }
}
