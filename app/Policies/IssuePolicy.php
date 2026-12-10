<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\User;

/**
 * 課題は持ち主だけが見て・変えられる（ADR-0002）。
 */
class IssuePolicy
{
    public function view(User $user, Issue $issue): bool
    {
        return $issue->user_id === $user->id;
    }

    public function update(User $user, Issue $issue): bool
    {
        return $issue->user_id === $user->id;
    }
}
