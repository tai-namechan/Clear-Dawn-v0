<?php

namespace App\Services\RoutineRepeat;

use App\Enums\RoutinePlanStatus;
use App\Enums\RoutineRepeatOccurrenceStatus;
use App\Models\RoutinePlan;
use App\Models\RoutineRepeatOccurrence;
use App\Models\RoutineRepeatRule;
use App\Models\User;
use App\Services\CreateRoutinePlanService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 繰り返し設定から、ある日のプランを作る（docs/product/screens/routines.md「繰り返し設定」）。
 *
 * - 呼ぶのは実行・練習を開いたとき、表示している日が今日のときだけ（過去・未来は作らない）。
 * - テンプレートと日付の組で 1 回だけ作る。作ったあとで消したり、スキップしたりしても作り直さない。
 * - その日に同じテンプレートのプランを手で足してあれば、新しく作らずにそれを今日の分として扱う。
 * - 使っていない・削除したテンプレートは作らない。
 */
final class GenerateRepeatPlansService
{
    public function __construct(private readonly CreateRoutinePlanService $plans) {}

    public function handle(User $user, Carbon $date): void
    {
        $rules = RoutineRepeatRule::query()
            ->where('user_id', $user->id)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->toDateString()))
            ->whereHas('routine', fn ($query) => $query->where('is_active', true))
            ->with('routine')
            ->get()
            ->filter(fn (RoutineRepeatRule $rule): bool => $rule->appliesOn($date));

        if ($rules->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($user, $date, $rules): void {
            // 同じ利用者が画面を続けて開いても、同じ日に二重に作らない（作る処理は利用者ごとに 1 つずつ）。
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');

            $done = RoutineRepeatOccurrence::query()
                ->where('user_id', $user->id)
                ->whereDate('scheduled_on', $date->toDateString())
                ->pluck('routine_id')
                ->all();

            foreach ($rules as $rule) {
                if (in_array($rule->routine_id, $done, true) || $rule->routine === null) {
                    continue;
                }

                $plan = RoutinePlan::query()
                    ->where('user_id', $user->id)
                    ->where('routine_id', $rule->routine_id)
                    ->whereDate('scheduled_on', $date->toDateString())
                    ->where('status', '!=', RoutinePlanStatus::Archived->value)
                    ->oldest()
                    ->first()
                    ?? $this->plans->handle($user, ['title' => $rule->routine->name, 'scheduled_on' => $date->toDateString()], $rule->routine);

                RoutineRepeatOccurrence::query()->create([
                    'user_id' => $user->id,
                    'routine_id' => $rule->routine_id,
                    'scheduled_on' => $date->toDateString(),
                    'routine_plan_id' => $plan->id,
                    'status' => RoutineRepeatOccurrenceStatus::Active,
                ]);
            }
        });
    }
}
