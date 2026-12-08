<?php

namespace App\Domain\Yoyu\Services;

use App\Domain\Yoyu\Enums\YoyuTaskStatus;
use App\Domain\Yoyu\Models\YoyuTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * ヨユウの画面・AI 秘書に渡すタスクを取得する。
 *
 * タスクは使うほど増え続けるため、どの用途でも取得件数の上限を決めて取る。
 * 取りやめ（cancelled）のタスクは画面に出さないので取得しない。
 */
final class YoyuTaskListQuery
{
    /** タスクタブに出す未完了タスクの最大件数（新しい順）。 */
    public const OPEN_LIMIT = 200;

    /** タスクタブに出す完了タスクの最大件数（最近完了した順）。 */
    public const DONE_LIMIT = 50;

    /** AI 秘書の文脈に入れる未完了タスクの最大件数（新しい順）。 */
    public const CHAT_CONTEXT_LIMIT = 30;

    /**
     * タスクタブの一覧。未完了（新しい順）のあとに完了（最近完了した順）を並べる。
     *
     * @return array<int, array{id: string, title: string, status: string, estimate_minutes: int}>
     */
    public function forTasksTab(User $user): array
    {
        $open = $this->baseQuery($user)
            ->whereIn('status', YoyuTaskStatus::openValues())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::OPEN_LIMIT)
            ->get();

        $done = $this->baseQuery($user)
            ->where('status', YoyuTaskStatus::Done->value)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::DONE_LIMIT)
            ->get();

        return $open->concat($done)
            ->map(fn (YoyuTask $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
                'estimate_minutes' => $task->estimate_minutes,
            ])
            ->values()
            ->all();
    }

    /**
     * AI 秘書の文脈に入れる未完了タスク（新しい順、上限あり）。
     *
     * @return Collection<int, YoyuTask>
     */
    public function openForChat(User $user): Collection
    {
        return $this->baseQuery($user)
            ->whereIn('status', YoyuTaskStatus::openValues())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::CHAT_CONTEXT_LIMIT)
            ->get(['id', 'title', 'status']);
    }

    /**
     * 本人のタスクだけを対象にする。認証の無い実行（ジョブ等）でも他人のタスクが
     * 混ざらないよう、全体スコープに頼らず user_id を明示する。
     *
     * @return Builder<YoyuTask>
     */
    private function baseQuery(User $user): Builder
    {
        return YoyuTask::query()
            ->withoutUserScope()
            ->where('user_id', $user->id);
    }
}
