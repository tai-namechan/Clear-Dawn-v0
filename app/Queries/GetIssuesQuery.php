<?php

namespace App\Queries;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 課題の一覧（親子の形）。親（親のない課題）でページを分け、条件に合う子をその下に並べる。
 *
 * 親は「自分が条件に合う」か「条件に合う子を持つ」ときに出す。前者だけ matched = true
 * （子のために出した親は、画面で薄く見せる）。並びは課題キーの順で安定させる。
 */
final class GetIssuesQuery
{
    public const PER_PAGE = 30;

    public function __construct(private readonly UserTimezoneResolver $timezones) {}

    /**
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     * @return LengthAwarePaginator<int, Issue>
     */
    public function handle(User $user, array $filters): LengthAwarePaginator
    {
        $today = CarbonImmutable::parse($this->timezones->todayDateString($user));
        $match = fn (Builder $query) => $this->applyFilters($query, $filters, $today);

        $paginator = Issue::query()
            ->ownedBy($user)
            ->whereNull('parent_issue_id')
            ->where(fn (Builder $query) => $query
                ->where($match)
                ->orWhereHas('children', $match))
            ->with([
                'lifeArea:id,name,color',
                'goal:id,name',
                'children' => function (Relation $query) use ($match): void {
                    $query->where($match)->with(['lifeArea:id,name,color', 'goal:id,name']);
                },
            ])
            ->withCount('children')
            ->orderBy('issue_key')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // 親が自分で条件に合うか（子のために出しただけか）を 1 回のクエリで調べる。
        $matchedIds = Issue::query()
            ->whereKey($paginator->getCollection()->map(fn (Issue $issue): string => $issue->id)->all())
            ->where($match)
            ->pluck('id')
            ->all();

        $paginator->getCollection()->each(
            fn (Issue $issue) => $issue->setAttribute('matched', in_array($issue->id, $matchedIds, true)),
        );

        return $paginator;
    }

    /**
     * @param  Builder<Issue>  $query
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     */
    private function applyFilters(Builder $query, array $filters, CarbonImmutable $today): void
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
