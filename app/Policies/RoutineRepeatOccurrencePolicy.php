<?php

namespace App\Policies;

use App\Models\RoutineRepeatOccurrence;
use App\Models\User;

class RoutineRepeatOccurrencePolicy
{
    public function update(User $user, RoutineRepeatOccurrence $occurrence): bool
    {
        return $occurrence->user_id === $user->id;
    }
}
