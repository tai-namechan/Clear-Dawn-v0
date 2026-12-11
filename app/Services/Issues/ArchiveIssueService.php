<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 課題をアーカイブする・戻す。物理削除はしない。コメント・履歴・子の課題はそのまま
 * （親をアーカイブしても子を暗黙にアーカイブしない）。
 */
final class ArchiveIssueService
{
    public function __construct(private readonly IssueChangeRecorder $recorder) {}

    public function archive(User $actor, Issue $issue, int $expectedRevision): Issue
    {
        return $this->change($actor, $issue, $expectedRevision, archived: true);
    }

    public function restore(User $actor, Issue $issue, int $expectedRevision): Issue
    {
        return $this->change($actor, $issue, $expectedRevision, archived: false);
    }

    private function change(User $actor, Issue $issue, int $expectedRevision, bool $archived): Issue
    {
        return DB::transaction(function () use ($actor, $issue, $expectedRevision, $archived): Issue {
            $locked = Issue::query()->whereKey($issue->id)->lockForUpdate()->sole();
            UpdateIssueService::assertRevision($locked, $expectedRevision);

            if ($locked->isArchived() === $archived) {
                return $locked;
            }

            $locked->archived_at = $archived ? now() : null;
            $locked->revision++;
            $locked->save();
            $this->recorder->record(
                $locked,
                $archived ? IssueChangeLog::ACTION_ARCHIVED : IssueChangeLog::ACTION_RESTORED,
                [],
                $actor,
            );

            return $locked;
        });
    }
}
