<?php

namespace App\Http\Controllers;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Http\Requests\ProgramPlans\SelectProgramChoiceRequest;
use App\Http\Requests\ProgramPlans\TodayAdjustRequest;
use App\Http\Resources\RoutinePlanResource;
use App\Models\RoutinePlan;
use App\Services\ApplyTodayPlanAdjustmentService;
use App\Services\GenerateProgramDayPlansService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * プログラムから作った当日のプランへの操作（選択肢の選択・今日だけの調整）。
 */
class ProgramPlanController extends Controller
{
    /**
     * 当日の選択肢を選び、その内容で当日のプランを作り直す。
     */
    public function selectChoice(
        SelectProgramChoiceRequest $request,
        GenerateProgramDayPlansService $service,
        UserTimezoneResolver $timezoneResolver,
    ): JsonResponse {
        $user = $request->user();
        $date = Carbon::parse(
            $request->validated('date') ?? $timezoneResolver->todayDateString($user),
        );
        $plans = $service->handle($user, $date, $request->validated('choice_option_id'));

        return response()->json([
            'plans' => RoutinePlanResource::collection($plans)->resolve(),
        ]);
    }

    /**
     * 当日のプランを今日だけ調整する（プログラム本体は変えない）。
     */
    public function todayAdjust(
        TodayAdjustRequest $request,
        RoutinePlan $p,
        ApplyTodayPlanAdjustmentService $service,
    ): JsonResponse {
        Gate::authorize('update', $p);

        $plan = $service->handle($p, $request->validated());

        return response()->json([
            'plan' => RoutinePlanResource::make($plan->load(['steps', 'sessions']))->resolve(),
        ]);
    }
}
