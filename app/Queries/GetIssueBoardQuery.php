<?php

namespace App\Queries;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * ボードの列（issues-proposal.md §7.6）。検索条件に合う課題（親も子も）を状態ごとに分ける。
 *
 * 列の件数は条件に合う全件を数え、カードは列ごとに先頭の MAX_CARDS 枚だけ読む（全件は読まない）。
 */
final class GetIssueBoardQuery
{
    public const MAX_CARDS = 50;

    /**
     * @param  array{q: string|null, status: list<string>, life_area: string|null, goal: string|null, due: string|null, priority: string|null, archived: bool}  $filters
     * @return list<array{status: IssueStatus, total: int, issues: Collection<int, Issue>}>
     */
    public function handle(User $user, array $filters, CarbonImmutable $today): array
    {
        $base = fn (): Builder => Issue::query()
            ->ownedBy($user)
            ->where(fn (Builder $query) => IssueFilterScope::apply($query, $filters, $today));

        /** @var array<string, int> $totals */
        $totals = $base()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        $statuses = $filters['status'] === []
            ? IssueStatus::cases()
            : array_values(array_filter(IssueStatus::cases(), fn (IssueStatus $status): bool => in_array($status->value, $filters['status'], true)));

        return array_map(fn (IssueStatus $status): array => [
            'status' => $status,
            'total' => $totals[$status->value] ?? 0,
            'issues' => ($totals[$status->value] ?? 0) === 0
                ? new Collection
                : $base()
                    ->where('status', $status->value)
                    ->with(['lifeArea:id,name,color', 'goal:id,name', 'parent:id,issue_key,title'])
                    ->orderBy('issue_key')
                    ->limit(self::MAX_CARDS)
                    ->get(),
        ], $statuses);
    }
}
