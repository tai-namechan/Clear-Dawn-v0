<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 課題を更新する。画面が読んだ revision と今の revision が違えば保存しない（ほかの画面での変更を上書きしない）。
 * 変わった項目だけを履歴に残し、revision を 1 つ進める。
 */
final class UpdateIssueService
{
    public function __construct(
        private readonly IssueHierarchyGuard $hierarchy,
        private readonly IssueChangeRecorder $recorder,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  検証済み
     */
    public function handle(User $actor, Issue $issue, array $attributes, int $expectedRevision): Issue
    {
        return DB::transaction(function () use ($actor, $issue, $attributes, $expectedRevision): Issue {
            $locked = Issue::query()->whereKey($issue->id)->lockForUpdate()->sole();
            self::assertRevision($locked, $expectedRevision);

            if (array_key_exists('parent_issue_id', $attributes) && $attributes['parent_issue_id'] !== $locked->parent_issue_id) {
                $this->hierarchy->assertParentAllowed($actor, $locked, $attributes['parent_issue_id']);
            }

            $locked->fill($attributes);
            $changes = $this->recorder->diff($locked);

            if ($changes === []) {
                return $locked;
            }

            $locked->revision++;
            $locked->save();
            $this->recorder->record($locked, IssueChangeLog::ACTION_UPDATED, $changes, $actor);

            return $locked;
        });
    }

    /**
     * 読んだ revision が今のものと違えば止める。
     */
    public static function assertRevision(Issue $issue, int $expectedRevision): void
    {
        if ($issue->revision !== $expectedRevision) {
            throw ValidationException::withMessages([
                'revision' => 'ほかの画面でこの課題が更新されています。画面を読み込み直してから、もう一度変更してください。',
            ]);
        }
    }
}
