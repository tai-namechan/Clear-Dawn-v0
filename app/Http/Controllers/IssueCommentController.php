<?php

namespace App\Http\Controllers;

use App\Http\Requests\Issues\IssueCommentRequest;
use App\Http\Requests\Issues\IssueRevisionRequest;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Services\Issues\IssueCommentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * 課題のコメントの追加・訂正・削除（論理）。コメントは URL の課題に属するものだけ扱う（scopeBindings）。
 */
class IssueCommentController extends Controller
{
    public function store(IssueCommentRequest $request, Issue $issue, IssueCommentService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->add($request->user(), $issue, $request->validated('body'));

        return to_route('issues.show', $issue);
    }

    public function update(IssueCommentRequest $request, Issue $issue, IssueComment $comment, IssueCommentService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->edit($request->user(), $comment, $request->validated('body'), (int) $request->validated('revision'));

        return to_route('issues.show', $issue);
    }

    public function destroy(IssueRevisionRequest $request, Issue $issue, IssueComment $comment, IssueCommentService $service): RedirectResponse
    {
        Gate::authorize('update', $issue);

        $service->delete($request->user(), $comment, $request->revision());

        return to_route('issues.show', $issue);
    }
}
