<?php

namespace App\Http\Controllers;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Http\Requests\Issues\IssueGanttRequest;
use App\Http\Requests\Issues\IssueIndexRequest;
use App\Http\Requests\Issues\IssueOverviewRequest;
use App\Http\Requests\Issues\IssueRevisionRequest;
use App\Http\Requests\Issues\StoreIssueRequest;
use App\Http\Requests\Issues\UpdateIssueRequest;
use App\Http\Requests\Issues\UpdateIssueStatusRequest;
use App\Models\Issue;
use App\Queries\GetIssueBoardQuery;
use App\Queries\GetIssueDetailQuery;
use App\Queries\GetIssueGanttQuery;
use App\Queries\GetIssueOverviewQuery;
use App\Queries\GetIssuesQuery;
use App\Queries\IssuePresenter;
use App\Services\Issues\ArchiveIssueService;
use App\Services\Issues\CreateIssueService;
use App\Services\Issues\UpdateIssueService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 課題管理（ADR-0014 Stage 3、docs/product/screens/issues-proposal.md）の一覧・詳細・作成・編集・アーカイブ。
 */
class IssueController extends Controller
{
    /**
     * 課題の一覧（親子の形）。検索条件は URL の query。
     */
    public function index(IssueIndexRequest $request, GetIssuesQuery $query, GetIssueDetailQuery $detail): Response
    {
        $filters = $request->filters();
        $paginator = $query->handle($request->user(), $filters);

        return Inertia::render('Issues/Index', [
            'issues' => $paginator->getCollection()->map(fn (Issue $issue): array => [
                ...IssuePresenter::row($issue),
                'matched' => (bool) $issue->getAttribute('matched'),
                'childCount' => (int) $issue->getAttribute('children_count'),
                'children' => $issue->children->map(fn (Issue $child): array => IssuePresenter::row($child))->all(),
            ])->all(),
            'pagination' => [
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'previousUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'filters' => $filters,
            'options' => $detail->options($request->user()),
        ]);
    }

    /**
     * ガント（issues-proposal.md §7.5）。一覧と同じ検索条件で、期間に重なる課題を出す。読み取りのみ。
     */
    public function gantt(
        IssueGanttRequest $request,
        GetIssueGanttQuery $query,
        GetIssueDetailQuery $detail,
        UserTimezoneResolver $timezones,
    ): Response {
        $user = $request->user();
        $today = CarbonImmutable::parse($timezones->todayDateString($user));
        $filters = $request->filters();
        $period = $request->period($today);
        $result = $query->handle($user, $filters, $period, $today);

        return Inertia::render('Issues/Gantt', [
            'rows' => $result['parents']->map(fn (Issue $issue): array => [
                ...IssuePresenter::row($issue),
                'matched' => (bool) $issue->getAttribute('matched'),
                'children' => $issue->children->map(fn (Issue $child): array => IssuePresenter::row($child))->all(),
                'childrenInPeriod' => (int) $issue->getAttribute('children_in_period_count'),
            ])->all(),
            'parentTotal' => $result['parentTotal'],
            'maxParents' => GetIssueGanttQuery::MAX_PARENTS,
            'maxChildren' => GetIssueGanttQuery::MAX_CHILDREN_PER_PARENT,
            'undated' => $result['undated']->map(fn (Issue $issue): array => IssuePresenter::row($issue))->all(),
            'undatedTotal' => $result['undatedTotal'],
            'period' => [
                'view' => $period->view,
                'start' => $period->start->toDateString(),
                'end' => $period->end->toDateString(),
                'previous' => $period->previous()->toDateString(),
                'next' => $period->next()->toDateString(),
                'today' => $today->toDateString(),
            ],
            'filters' => $filters,
            'options' => $detail->filterOptions($user),
        ]);
    }

    /**
     * ボード（issues-proposal.md §7.6）。一覧と同じ検索条件で、状態ごとの列に分ける。
     */
    public function board(
        IssueIndexRequest $request,
        GetIssueBoardQuery $query,
        GetIssueDetailQuery $detail,
        UserTimezoneResolver $timezones,
    ): Response {
        $user = $request->user();
        $today = CarbonImmutable::parse($timezones->todayDateString($user));
        $filters = $request->filters();

        return Inertia::render('Issues/Board', [
            'columns' => array_map(fn (array $column): array => [
                'status' => $column['status']->value,
                'label' => $column['status']->label(),
                'total' => $column['total'],
                'issues' => $column['issues']->map(fn (Issue $issue): array => [
                    ...IssuePresenter::row($issue),
                    'revision' => $issue->revision,
                    'parent' => $issue->parent === null ? null : [
                        'id' => $issue->parent->id,
                        'key' => $issue->parent->issue_key,
                        'title' => $issue->parent->title,
                    ],
                ])->all(),
            ], $query->handle($user, $filters, $today)),
            'maxCards' => GetIssueBoardQuery::MAX_CARDS,
            'today' => $today->toDateString(),
            'filters' => $filters,
            'options' => $detail->filterOptions($user),
        ]);
    }

    /**
     * ボードから状態だけを変える。読んだ revision が今と違えば保存しない。変更は履歴に残る。
     */
    public function updateStatus(UpdateIssueStatusRequest $request, Issue $issue, UpdateIssueService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $status = $request->status();
        $service->handle($request->user(), $issue, ['status' => $status], $request->revision());

        Inertia::flash('toast', ['type' => 'success', 'message' => "「{$issue->title}」を{$status->label()}にしました。"]);

        return back();
    }

    /**
     * 課題の状況（issues-proposal.md §7.7）。今の件数だけを数える。
     */
    public function overview(
        IssueOverviewRequest $request,
        GetIssueOverviewQuery $query,
        GetIssueDetailQuery $detail,
        UserTimezoneResolver $timezones,
    ): Response {
        $user = $request->user();
        $today = CarbonImmutable::parse($timezones->todayDateString($user));
        $filters = $request->filters();
        $scope = $request->scope();
        $result = $query->handle($user, $filters, $scope, $today);

        return Inertia::render('Issues/Overview', [
            'scope' => $scope,
            'total' => $result['total'],
            'byStatus' => array_map(fn (array $row): array => [
                'status' => $row['status']->value,
                'label' => $row['status']->label(),
                'count' => $row['count'],
            ], $result['byStatus']),
            'byLifeArea' => $result['byLifeArea'],
            'overdue' => $result['overdue'],
            'noDue' => $result['noDue'],
            'parents' => array_map(fn (array $row): array => [
                'id' => $row['issue']->id,
                'key' => $row['issue']->issue_key,
                'title' => $row['issue']->title,
                'status' => $row['issue']->status->value,
                'statusLabel' => $row['issue']->status->label(),
                'childTotal' => $row['childTotal'],
                'childByStatus' => $row['childByStatus'],
            ], $result['parents']),
            'parentTotal' => $result['parentTotal'],
            'maxParents' => GetIssueOverviewQuery::MAX_PARENTS,
            'filters' => $filters,
            'options' => $detail->filterOptions($user),
        ]);
    }

    /**
     * 課題を作り、詳細へ移る。
     */
    public function store(StoreIssueRequest $request, CreateIssueService $service): RedirectResponse
    {
        $issue = $service->handle($request->user(), $request->issueAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$issue->issue_key} を作りました。"]);

        return to_route('issues.show', $issue);
    }

    /**
     * 課題の詳細（項目・親子・コメント・変更履歴）。
     */
    public function show(Issue $issue, GetIssueDetailQuery $query): Response
    {
        Gate::authorize('view', $issue);

        return Inertia::render('Issues/Show', $query->handle(request()->user(), $issue));
    }

    /**
     * 課題を編集する。
     */
    public function update(UpdateIssueRequest $request, Issue $issue, UpdateIssueService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->handle($request->user(), $issue, $request->issueAttributes(), (int) $request->validated('revision'));

        Inertia::flash('toast', ['type' => 'success', 'message' => '保存しました。']);

        return to_route('issues.show', $issue);
    }

    public function archive(IssueRevisionRequest $request, Issue $issue, ArchiveIssueService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->archive($request->user(), $issue, $request->revision());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$issue->issue_key} をアーカイブしました。"]);

        return to_route('issues.show', $issue);
    }

    public function restore(IssueRevisionRequest $request, Issue $issue, ArchiveIssueService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->restore($request->user(), $issue, $request->revision());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$issue->issue_key} をアーカイブから戻しました。"]);

        return to_route('issues.show', $issue);
    }
}
