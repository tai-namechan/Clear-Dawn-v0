<?php

namespace App\Models;

use App\Enums\RoutineRepeatOccurrenceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 繰り返しで、ある日にテンプレートのプランを作った記録（テンプレートと日付の組で 1 つ）。
 *
 * @property string $id
 * @property int $user_id
 * @property string $routine_id
 * @property Carbon $scheduled_on
 * @property string|null $routine_plan_id プランを消したら null（作り直さない）
 * @property RoutineRepeatOccurrenceStatus $status
 */
#[Fillable(['user_id', 'routine_id', 'scheduled_on', 'routine_plan_id', 'status'])]
class RoutineRepeatOccurrence extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_on' => 'date',
            'status' => RoutineRepeatOccurrenceStatus::class,
        ];
    }

    /**
     * @return BelongsTo<RoutinePlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(RoutinePlan::class, 'routine_plan_id');
    }

    /**
     * @return BelongsTo<Routine, $this>
     */
    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class)->withTrashed();
    }
}
