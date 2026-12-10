<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * 親子の決まり（2 階層まで・自分自身や別の利用者の課題は親にしない・子を持つ課題は子にしない）を確かめる。
 * 同時に親子を付け替えても崩れないよう、呼び出し側のトランザクションの中で親の行をロックして確かめる。
 */
final class IssueHierarchyGuard
{
    /**
     * @param  Issue|null  $issue  新しく作るときは null
     */
    public function assertParentAllowed(User $user, ?Issue $issue, ?string $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        if ($issue !== null && $issue->id === $parentId) {
            $this->fail('自分自身を親にはできません。');
        }

        $parent = Issue::query()->ownedBy($user)->whereKey($parentId)->lockForUpdate()->first();

        if ($parent === null) {
            $this->fail('親にする課題が見つかりません。');
        }

        if ($parent->parent_issue_id !== null) {
            $this->fail('子の課題の下には、さらに子を作れません（親子は 2 階層までです）。');
        }

        if ($issue !== null && $issue->children()->exists()) {
            $this->fail('子の課題を持つ課題は、ほかの課題の子にできません（親子は 2 階層までです）。');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['parent_issue_id' => $message]);
    }
}
