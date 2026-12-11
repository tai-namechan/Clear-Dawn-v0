<?php

namespace App\Services\RoutineRepeat;

use App\Enums\RoutinePlanStatus;
use App\Enums\RoutineRepeatOccurrenceStatus;
use App\Models\RoutinePlan;
use App\Models\RoutineRepeatOccurrence;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 繰り返しで入った日の「今日はやらない」と「戻す」。
 *
 * スキップすると、その日のプランを隠し（アーカイブ）、記録はスキップとして残す（作り直さない）。
 * 本日の実行のリング・予定時間にはアーカイブしたプランを数えない。始めたプランはスキップできない。
 */
final class SkipRepeatOccurrenceService
{
    public function skip(RoutineRepeatOccurrence $occurrence): void
    {
        DB::transaction(function () use ($occurrence): void {
            $plan = $this->lockedPlan($occurrence);

            if ($plan !== null && $plan->sessions()->exists()) {
                throw ValidationException::withMessages(['occurrence' => '始めた活動はスキップできません。']);
            }

            $occurrence->update(['status' => RoutineRepeatOccurrenceStatus::Skipped]);
            $plan?->update(['status' => RoutinePlanStatus::Archived]);
        });
    }

    public function restore(RoutineRepeatOccurrence $occurrence): void
    {
        DB::transaction(function () use ($occurrence): void {
            $plan = $this->lockedPlan($occurrence);

            if ($plan === null) {
                throw ValidationException::withMessages(['occurrence' => 'この日の活動は削除されています。テンプレートから追加してください。']);
            }

            $occurrence->update(['status' => RoutineRepeatOccurrenceStatus::Active]);
            // スキップする前の状態に戻す（ステップがあれば実行できる状態、なければ下書き。CreateRoutinePlanService と同じ決め方）。
            $plan->update(['status' => $plan->steps()->exists() ? RoutinePlanStatus::Ready : RoutinePlanStatus::Draft]);
        });
    }

    private function lockedPlan(RoutineRepeatOccurrence $occurrence): ?RoutinePlan
    {
        return $occurrence->routine_plan_id === null
            ? null
            : RoutinePlan::query()->whereKey($occurrence->routine_plan_id)->lockForUpdate()->first();
    }
}
