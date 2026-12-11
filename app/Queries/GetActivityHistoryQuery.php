<?php

namespace App\Queries;

use App\Enums\ActivityLogEventType;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class GetActivityHistoryQuery
{
    /**
     * @param  array{
     *     event_type?: ActivityLogEventType|null,
     *     from?: Carbon|string|null,
     *     to?: Carbon|string|null
     * }  $filters
     * @return LengthAwarePaginator<int, ActivityLog>
     */
    public function handle(User $user, array $filters = [], int $perPage = 30): LengthAwarePaginator
    {
        $eventType = $filters['event_type'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return ActivityLog::query()
            ->where('user_id', $user->id)
            ->when(
                $eventType !== null,
                fn ($query) => $query->where('event_type', $eventType),
            )
            ->when(
                $from !== null,
                fn ($query) => $query->where('occurred_at', '>=', Carbon::parse($from)->startOfDay()),
            )
            ->when(
                $to !== null,
                fn ($query) => $query->where('occurred_at', '<=', Carbon::parse($to)->endOfDay()),
            )
            ->with(['subject'])
            ->orderByDesc('occurred_at')
            ->paginate($perPage);
    }
}
