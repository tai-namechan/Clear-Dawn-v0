<?php

namespace App\Queries;

use App\Models\Issue;
use App\Models\User;
use App\Support\IssueGanttPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * ガントの行（issues-proposal.md §7.5）。検索条件に合い、期間に重なる課題を親子の形で返す。
 *
 * - 開始日と期日の両方がある課題は、その範囲が期間に重なれば出す。片方だけの課題は、その日が期間に入れば出す。
 * - 親は「自分が条件に合って期間に重なる」か「そういう子を持つ」ときに出す（前者だけ matched = true）。
 * - 子の範囲から親の期間を計算しない。
 * - 開始日も期日もない課題は、別に「日付未指定」として返す。
 * - 読む量に上限を置く（親 100 件、親ごとの子 20 件、日付未指定 50 件）。超えた分は件数だけ返す。
 */
final class GetIssueGanttQuery
{
    /** 期間に重なる親の上限（全件は読まない） */
    public const MAX_PARENTS = 100;

    /** 親 1 件の下に並べる子の上限（超えた分は件数だけ返し、親の詳細で見てもらう） */
    public const MAX_CHILDREN_PER_PARENT = 20;

    /** 日付未指定として並べる上限 */
    public const MAX_UNDATED = 50;

    /**
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     * @return array{parents: Collection<int, Issue>, parentTotal: int, undated: Collection<int, Issue>, undatedTotal: int}
     */
    public function handle(User $user, array $filters, IssueGanttPeriod $period, CarbonImmutable $today): array
    {
        $inPeriod = function (Builder $query) use ($filters, $period, $today): void {
            IssueFilterScope::apply($query, $filters, $today);
            $this->overlaps($query, $period);
        };

        $parentsQuery = Issue::query()
            ->ownedBy($user)
            ->whereNull('parent_issue_id')
            ->where(fn (Builder $query) => $query
                ->where($inPeriod)
                ->orWhereHas('children', $inPeriod));

        $parentTotal = (clone $parentsQuery)->count();

        $parents = $parentsQuery
            ->with([
                'lifeArea:id,name,color',
                'goal:id,name',
                'children' => function (Relation $query) use ($inPeriod): void {
                    $query->where($inPeriod)
                        ->with(['lifeArea:id,name,color', 'goal:id,name'])
                        ->orderBy('issue_key')
                        ->limit(self::MAX_CHILDREN_PER_PARENT);
                },
            ])
            ->withCount(['children as children_in_period_count' => $inPeriod])
            ->orderBy('issue_key')
            ->limit(self::MAX_PARENTS)
            ->get();

        $matchedIds = Issue::query()
            ->whereKey($parents->map(fn (Issue $issue): string => $issue->id)->all())
            ->where($inPeriod)
            ->pluck('id')
            ->all();

        $parents->each(fn (Issue $issue) => $issue->setAttribute('matched', in_array($issue->id, $matchedIds, true)));

        $undatedQuery = Issue::query()
            ->ownedBy($user)
            ->where(fn (Builder $query) => IssueFilterScope::apply($query, $filters, $today))
            ->whereNull('starts_on')
            ->whereNull('due_on');

        return [
            'parents' => $parents,
            'parentTotal' => $parentTotal,
            'undatedTotal' => (clone $undatedQuery)->count(),
            'undated' => $undatedQuery
                ->with(['lifeArea:id,name,color', 'goal:id,name'])
                ->orderBy('issue_key')
                ->limit(self::MAX_UNDATED)
                ->get(),
        ];
    }

    /**
     * 期間に重なる課題だけにする（両方の日付があれば範囲、片方だけならその日で判定する）。
     *
     * @param  Builder<Issue>  $query
     */
    private function overlaps(Builder $query, IssueGanttPeriod $period): void
    {
        $start = $period->start->toDateString();
        $end = $period->end->toDateString();

        $query->where(fn (Builder $dated) => $dated
            ->where(fn (Builder $range) => $range
                ->whereNotNull('starts_on')
                ->whereNotNull('due_on')
                ->whereDate('starts_on', '<=', $end)
                ->whereDate('due_on', '>=', $start))
            ->orWhere(fn (Builder $startOnly) => $startOnly
                ->whereNull('due_on')
                ->whereDate('starts_on', '>=', $start)
                ->whereDate('starts_on', '<=', $end))
            ->orWhere(fn (Builder $dueOnly) => $dueOnly
                ->whereNull('starts_on')
                ->whereDate('due_on', '>=', $start)
                ->whereDate('due_on', '<=', $end)));
    }
}
