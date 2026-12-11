<?php

namespace App\Http\Controllers;

use App\Domain\Yoyu\Support\UserTimezoneResolver;
use App\Enums\VideoStatus;
use App\Http\Requests\Routines\StoreRoutineRequest;
use App\Http\Requests\Routines\UpdateRoutineRequest;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\LifeAreaResource;
use App\Http\Resources\RoutineEditorResource;
use App\Http\Resources\RoutineItemResource;
use App\Http\Resources\RoutinePlanResource;
use App\Http\Resources\RoutineResource;
use App\Http\Resources\VideoResource;
use App\Models\Routine;
use App\Models\Video;
use App\Queries\GetActivityHistoryQuery;
use App\Queries\GetRoutineEditorQuery;
use App\Queries\GetRoutineItemsQuery;
use App\Queries\GetRoutinesQuery;
use App\Queries\GetRoutineStepDefaultsQuery;
use App\Queries\GetTodayOpsQuery;
use App\Queries\GetTodayQuery;
use App\Services\CreateRoutineService;
use App\Services\DeleteRoutineService;
use App\Services\EvaluateRulesForDayService;
use App\Services\GenerateProgramDayPlansService;
use App\Services\RoutineRepeat\GenerateRepeatPlansService;
use App\Services\UpdateRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 実行・練習の画面（今日の実行・活動テンプレート・実行履歴の各タブ）と、活動テンプレート（DB では Routine）の作成・編集・削除。
 */
class RoutineController extends Controller
{
    /**
     * 実行・練習の画面を表示する。
     * 表示する日の当日プランの生成とルール評価もここで行う（旧 /today からの転送先）。
     */
    public function index(
        Request $request,
        GetRoutinesQuery $query,
        GetTodayQuery $todayQuery,
        GetTodayOpsQuery $opsQuery,
        GetActivityHistoryQuery $historyQuery,
        GenerateProgramDayPlansService $generateProgramDayPlans,
        GenerateRepeatPlansService $generateRepeatPlans,
        EvaluateRulesForDayService $evaluateRules,
        UserTimezoneResolver $timezoneResolver,
    ): Response {
        $user = $request->user();
        $today = $timezoneResolver->todayDateString($user);
        $requestedDate = $request->query('date');
        $date = Carbon::parse(
            is_string($requestedDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate) === 1
                ? $requestedDate
                : $today,
        );

        $generateProgramDayPlans->handle($user, $date);

        // 繰り返しの分は、今日を開いたときだけ作る（過去・未来の日を見ても作らない）。
        if ($date->toDateString() === $today) {
            $generateRepeatPlans->handle($user, $date);
        }

        $evaluateRules->handle($user, $date);

        $routines = $query->handle($user);
        $plans = $todayQuery->handle($user, $date);
        $ops = $opsQuery->handle($user, $date);
        $history = $historyQuery->handle($user, [], 8);

        $tab = match ($request->query('tab')) {
            'menu', 'routines' => 'routines',
            'history' => 'history',
            default => 'today',
        };

        return Inertia::render('Routines/Index', [
            'date' => $date->toDateString(),
            'tab' => $tab,
            'plans' => RoutinePlanResource::collection($plans)->resolve(),
            'routines' => RoutineResource::collection($routines)->resolve(),
            'ops' => $ops,
            'history' => ActivityLogResource::collection($history->items())->resolve(),
        ]);
    }

    /**
     * 活動テンプレートの新規作成画面を表示する。
     */
    public function create(Request $request, GetRoutinesQuery $routinesQuery): Response
    {
        $user = $request->user();
        $lifeAreas = $user->lifeAreas()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
        $otherRoutines = $routinesQuery->handle($user)->take(5)->values();

        return Inertia::render('Routines/Show', [
            'routine' => [
                'id' => null,
                'name' => '',
                'description' => null,
                'is_active' => true,
                'sort_order' => 0,
                'life_area_id' => null,
                'life_area' => null,
                'steps' => [],
                'steps_count' => 0,
                'created_at' => null,
            ],
            'lifeAreas' => LifeAreaResource::collection($lifeAreas)->resolve(),
            'otherRoutines' => RoutineResource::collection($otherRoutines)->resolve(),
            'routineItems' => [],
            'videos' => [],
            'isCreating' => true,
        ]);
    }

    /**
     * 活動テンプレートの編集画面を表示する。
     */
    public function show(
        Request $request,
        Routine $routine,
        GetRoutineEditorQuery $query,
        GetRoutinesQuery $routinesQuery,
        GetRoutineItemsQuery $routineItemsQuery,
        GetRoutineStepDefaultsQuery $stepDefaults,
    ): Response {
        Gate::authorize('view', $routine);

        $user = $request->user();
        $editor = $query->handle($user, $routine->id);
        $lifeAreas = $user->lifeAreas()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
        $otherRoutines = $routinesQuery->handle($user)
            ->where('id', '!=', $routine->id)
            ->take(5)
            ->values();
        $routineItems = $routineItemsQuery->handle($user);
        $videos = Video::query()
            ->where('user_id', $user->id)
            ->where('status', VideoStatus::Ready)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return Inertia::render('Routines/Show', [
            'routine' => RoutineEditorResource::make($editor)->resolve(),
            'lifeAreas' => LifeAreaResource::collection($lifeAreas)->resolve(),
            'otherRoutines' => RoutineResource::collection($otherRoutines)->resolve(),
            'routineItems' => RoutineItemResource::collection($routineItems)->resolve(),
            // 種目を足すときの値（前に使った値か既定）。種目を選ぶパネルで「前回 3セット × 15回」と見せる。
            'itemDefaults' => $stepDefaults->handle($user),
            'videos' => VideoResource::collection($videos)->resolve(),
            'isCreating' => false,
        ]);
    }

    /**
     * 活動テンプレートを作成する。
     */
    public function store(StoreRoutineRequest $request, CreateRoutineService $service): JsonResponse
    {
        /** @var array{name: string, life_area_id?: string|null, description?: string|null, is_active?: bool} $validated */
        $validated = $request->validated();

        $routine = $service->handle($request->user(), $validated);

        return response()->json([
            'routine' => RoutineResource::make($routine)->resolve(),
        ]);
    }

    /**
     * 活動テンプレートを編集する。
     */
    public function update(
        UpdateRoutineRequest $request,
        Routine $routine,
        UpdateRoutineService $service,
    ): JsonResponse {
        Gate::authorize('update', $routine);

        $updated = $service->handle($routine, $request->validated());

        return response()->json([
            'routine' => RoutineResource::make($updated)->resolve(),
        ]);
    }

    /**
     * 活動テンプレートを削除する。
     */
    public function destroy(Routine $routine, DeleteRoutineService $service): JsonResponse
    {
        Gate::authorize('delete', $routine);

        $service->handle($routine);

        return response()->json(['deleted' => true]);
    }
}
