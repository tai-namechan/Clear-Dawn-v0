<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueChangeLog;
use App\Models\IssueComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 課題のコメント。追加・訂正・削除（論理）を、課題の変更履歴と同じトランザクションで行う。
 * 訂正と削除は、前の本文を履歴に残す。コメントの変更では課題の revision を進めない（課題の項目の編集とぶつからない）。
 */
final class IssueCommentService
{
    public function __construct(private readonly IssueChangeRecorder $recorder) {}

    public function add(User $actor, Issue $issue, string $body): IssueComment
    {
        return DB::transaction(function () use ($actor, $issue, $body): IssueComment {
            $comment = $issue->comments()->create([
                'user_id' => $issue->user_id,
                'body' => $body,
                'revision' => 1,
            ]);
            $this->recorder->record($issue, IssueChangeLog::ACTION_COMMENTED, ['comment_id' => $comment->id], $actor);

            return $comment;
        });
    }

    public function edit(User $actor, IssueComment $comment, string $body, int $expectedRevision): IssueComment
    {
        return DB::transaction(function () use ($actor, $comment, $body, $expectedRevision): IssueComment {
            $locked = $this->lockEditable($comment, $expectedRevision);

            if ($locked->body === $body) {
                return $locked;
            }

            $before = $locked->body;
            $locked->update(['body' => $body, 'revision' => $locked->revision + 1]);
            $this->recorder->record($locked->issue, IssueChangeLog::ACTION_COMMENT_EDITED, [
                'comment_id' => $locked->id,
                'body' => ['from' => $before, 'to' => $body],
            ], $actor);

            return $locked;
        });
    }

    public function delete(User $actor, IssueComment $comment, int $expectedRevision): IssueComment
    {
        return DB::transaction(function () use ($actor, $comment, $expectedRevision): IssueComment {
            $locked = $this->lockEditable($comment, $expectedRevision);

            $locked->update(['deleted_at' => now(), 'revision' => $locked->revision + 1]);
            $this->recorder->record($locked->issue, IssueChangeLog::ACTION_COMMENT_DELETED, [
                'comment_id' => $locked->id,
                'body' => ['from' => $locked->body, 'to' => null],
            ], $actor);

            return $locked;
        });
    }

    private function lockEditable(IssueComment $comment, int $expectedRevision): IssueComment
    {
        $locked = IssueComment::query()->whereKey($comment->id)->lockForUpdate()->sole();

        if ($locked->deleted_at !== null) {
            throw ValidationException::withMessages(['comment' => 'このコメントは削除されています。']);
        }

        if ($locked->revision !== $expectedRevision) {
            throw ValidationException::withMessages([
                'comment' => 'ほかの画面でこのコメントが変更されています。画面を読み込み直してください。',
            ]);
        }

        return $locked;
    }
}
