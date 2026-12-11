<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoutineSteps\BulkStoreRoutineStepsRequest;
use App\Http\Requests\RoutineSteps\ReorderRoutineStepsRequest;
use App\Http\Requests\RoutineSteps\StoreRoutineStepRequest;
use App\Http\Requests\RoutineSteps\UpdateRoutineStepRequest;
use App\Http\Resources\RoutineStepResource;
use App\Models\Routine;
use App\Models\RoutineStep;
use App\Services\BulkAddRoutineStepsService;
use App\Services\CreateRoutineStepService;
use App\Services\DeleteRoutineStepService;
use App\Services\ReorderRoutineStepsService;
use App\Services\UpdateRoutineStepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * 活動テンプレート（DB では Routine）のステップの追加・編集・削除・並べ替え。
 */
class RoutineStepController extends Controller
{
    /**
     * 活動テンプレートにステップを追加する。
     */
    public function store(
        StoreRoutineStepRequest $request,
        Routine $routine,
        CreateRoutineStepService $service,
    ): JsonResponse {
        Gate::authorize('update', $routine);

        // Keep validated scalars as-is; Eloquent enum cast handles purpose.
        $step = $service->handle($routine, $request->validated());

        return response()->json([
            'step' => RoutineStepResource::make($step->load(['routineItem', 'video']))->resolve(),
        ]);
    }

    /**
     * 種目をまとめて活動テンプレートに足す（docs/product/screens/routines.md「活動テンプレートの編集」）。
     */
    public function bulkStore(
        BulkStoreRoutineStepsRequest $request,
        Routine $routine,
        BulkAddRoutineStepsService $service,
    ): JsonResponse {
        Gate::authorize('update', $routine);

        $steps = $service->handle($request->user(), $routine, $request->itemIds());

        return response()->json([
            'steps' => array_map(
                fn (RoutineStep $step): array => RoutineStepResource::make($step->load(['routineItem', 'video']))->resolve(),
                $steps,
            ),
        ]);
    }

    /**
     * 活動テンプレートのステップを編集する。
     */
    public function update(
        UpdateRoutineStepRequest $request,
        Routine $routine,
        RoutineStep $routineStep,
        UpdateRoutineStepService $service,
    ): JsonResponse {
        Gate::authorize('update', $routineStep);

        $updated = $service->handle($routineStep, $request->validated());

        return response()->json([
            'step' => RoutineStepResource::make($updated->load(['routineItem', 'video']))->resolve(),
        ]);
    }

    /**
     * 活動テンプレートのステップを削除する。
     */
    public function destroy(
        Routine $routine,
        RoutineStep $routineStep,
        DeleteRoutineStepService $service,
    ): JsonResponse {
        Gate::authorize('delete', $routineStep);

        $service->handle($routineStep);

        return response()->json(['deleted' => true]);
    }

    /**
     * 活動テンプレートのステップを並べ替える。
     */
    public function reorder(
        ReorderRoutineStepsRequest $request,
        Routine $routine,
        ReorderRoutineStepsService $service,
    ): RedirectResponse {
        Gate::authorize('update', $routine);

        $service->handle($routine, $request->validated()['ordered_ids']);

        return back();
    }
}
