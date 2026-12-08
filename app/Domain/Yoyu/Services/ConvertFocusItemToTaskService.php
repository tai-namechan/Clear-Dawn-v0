<?php

namespace App\Domain\Yoyu\Services;

use App\Domain\Yoyu\Enums\YoyuFocusStatus;
use App\Domain\Yoyu\Models\YoyuFocusItem;
use App\Domain\Yoyu\Models\YoyuTask;
use Illuminate\Support\Facades\DB;

/**
 * ヨユウ「頭の中」の項目をタスクに変換する。
 *
 * 同じ項目から作るタスクは常に1件にする。ボタンの連打・再送・別タブからの
 * 同時操作があっても、2回目以降は1回目に作ったタスクを返す。
 */
final class ConvertFocusItemToTaskService
{
    /** タスク名に使う原文の最大文字数。 */
    public const TITLE_MAX_LENGTH = 40;

    /** 原文が見つからないときのタスク名。 */
    public const FALLBACK_TITLE = 'タスク';

    /**
     * 項目をタスクに変換し、変換先のタスクを返す。
     *
     * 項目の行をロックしてから変換済みかを確かめるため、同時に2回呼ばれても
     * 後の呼び出しは先の変換の完了を待ち、同じタスクを受け取る。
     * タスクの作成と項目の更新は同じトランザクションで行う（片方だけ残らない）。
     *
     * @return array{task: YoyuTask, created: bool} created は今回新しく作ったか
     */
    public function convert(YoyuFocusItem $focus): array
    {
        return DB::transaction(function () use ($focus): array {
            /** @var YoyuFocusItem $locked */
            $locked = YoyuFocusItem::query()
                ->withoutUserScope()
                ->whereKey($focus->getKey())
                ->where('user_id', $focus->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = $this->existingTask($locked);
            if ($existing !== null) {
                return ['task' => $existing, 'created' => false];
            }

            $memory = $locked->memory()->withoutGlobalScopes()->first();
            $task = YoyuTask::query()->create([
                'user_id' => $locked->user_id,
                'title' => mb_substr($memory !== null ? (string) $memory->raw_content : self::FALLBACK_TITLE, 0, self::TITLE_MAX_LENGTH),
            ]);

            $locked->update([
                'status' => YoyuFocusStatus::Tasked->value,
                'converted_task_id' => $task->id,
                'snoozed_until' => null,
            ]);

            return ['task' => $task, 'created' => true];
        });
    }

    /**
     * すでに変換済みなら、そのタスクを返す。変換先が削除されていれば null（作り直す）。
     */
    private function existingTask(YoyuFocusItem $focus): ?YoyuTask
    {
        if ($focus->converted_task_id === null) {
            return null;
        }

        return YoyuTask::query()
            ->withoutUserScope()
            ->where('user_id', $focus->user_id)
            ->whereKey($focus->converted_task_id)
            ->first();
    }
}
