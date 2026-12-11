<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 活動テンプレートの繰り返し設定（テンプレートごとに 1 つ）。
 *
 * @property string $id
 * @property int $user_id
 * @property string $routine_id
 * @property list<int> $weekdays ISO の曜日（1=月〜7=日）
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 */
#[Fillable(['user_id', 'routine_id', 'weekdays', 'starts_on', 'ends_on'])]
class RoutineRepeatRule extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Routine, $this>
     */
    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class);
    }

    /**
     * この日に行うか（期間の中で、曜日が合う）。
     */
    public function appliesOn(Carbon $date): bool
    {
        return $date->greaterThanOrEqualTo($this->starts_on->copy()->startOfDay())
            && ($this->ends_on === null || $date->lessThanOrEqualTo($this->ends_on->copy()->startOfDay()))
            && in_array($date->dayOfWeekIso, $this->weekdays, true);
    }
}
