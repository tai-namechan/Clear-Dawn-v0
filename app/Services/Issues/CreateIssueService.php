<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 課題を作る。キーの採番・親子の確認・作成・履歴を 1 つのトランザクションで行う。
 * 指定のない日付・優先度・見積は NULL のまま（既定値で埋めない）。
 */
final class CreateIssueService
{
    public function __construct(
        private readonly IssueKeyAllocator $keys,
        private readonly IssueHierarchyGuard $hierarchy,
        private readonly IssueChangeRecorder $recorder,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  検証済み（title・status は必須）
     */
    public function handle(User $user, array $attributes): Issue
    {
        return DB::transaction(function () use ($user, $attributes): Issue {
            $this->hierarchy->assertParentAllowed($user, null, $attributes['parent_issue_id'] ?? null);

            $issue = $user->issues()->create([
                ...$attributes,
                'issue_key' => $this->keys->next($user),
                'revision' => 1,
            ]);

            $this->recorder->record($issue, IssueChangeLog::ACTION_CREATED, array_map(
                fn (mixed $value): array => ['from' => null, 'to' => IssueChangeRecorder::plain($value)],
                $issue->only(array_keys($attributes)),
            ), $user);

            return $issue;
        });
    }
}
