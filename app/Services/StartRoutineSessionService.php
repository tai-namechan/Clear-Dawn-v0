<?php

namespace App\Services;

use App\Enums\RoutinePlanStatus;
use App\Enums\RoutineSessionStatus;
use App\Enums\RoutineSessionStepStatus;
use App\Models\RoutinePlan;
use App\Models\RoutinePlanStep;
use App\Models\RoutineSession;
use App\Models\User;
use App\Support\RoutineStepDisplay;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StartRoutineSessionService
{
    /**
     * プランをスナップショットして実行セッションを開始する。
     *
     * item_name = plan_step.title ?? routine_item.name
     * video_id = plan_step.video_id ?? routine_item.default_video_id
     * note = plan_step.note（キュー・今週の処方。実行画面で読む文言を実行時点で固定する）
     */
    public function handle(User $user, RoutinePlan $plan): RoutineSession
    {
        return DB::transaction(function () use ($user, $plan): RoutineSession {
            if ($plan->user_id !== $user->id) {
                throw new RuntimeException('Routine plan does not belong to user.');
            }

            // 「今日はやらない」（SkipRepeatOccurrenceService）と同じプランの行をロックし、開始してよい状態かを確かめ直す。
            // 同時に押されても、隠したプランに実行中のセッションが残らないようにする。
            $locked = RoutinePlan::query()->whereKey($plan->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== RoutinePlanStatus::Ready) {
                throw ValidationException::withMessages(['plan' => 'このプランは今は開始できません（スキップしたか、まだ準備中です）。画面を読み込み直してください。']);
            }

            $plan->load(['steps' => fn ($query) => $query->orderBy('sort_order'), 'steps.routineItem']);

            $session = $user->routineSessions()->create([
                'routine_plan_id' => $plan->id,
                'status' => RoutineSessionStatus::InProgress,
                'started_at' => now(),
            ]);

            /** @var RoutinePlanStep $planStep */
            foreach ($plan->steps as $planStep) {
                $resolved = RoutineStepDisplay::fromPlanStep($planStep);

                $session->steps()->create([
                    'routine_item_id' => $planStep->routine_item_id,
                    'item_name' => $resolved['display_name'],
                    'video_id' => $resolved['video_id'],
                    'purpose' => $planStep->purpose,
                    'note' => $planStep->note,
                    'sort_order' => $planStep->sort_order,
                    'target_load' => $planStep->target_load,
                    'load_unit' => $planStep->load_unit,
                    'target_amount' => $planStep->target_amount,
                    'amount_unit' => $planStep->amount_unit,
                    'target_blocks' => $planStep->target_blocks,
                    'rest_seconds' => $planStep->rest_seconds,
                    'status' => RoutineSessionStepStatus::Pending,
                ]);
            }

            return $session->load(['steps.blockLogs', 'routinePlan']);
        });
    }
}
