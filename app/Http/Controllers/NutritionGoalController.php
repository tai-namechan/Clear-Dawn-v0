<?php

namespace App\Http\Controllers;

use App\Http\Requests\NutritionGoals\UpsertNutritionGoalsRequest;
use App\Http\Resources\NutritionGoalResource;
use App\Services\UpsertNutritionGoalsService;
use Illuminate\Http\JsonResponse;

/**
 * 栄養の目標（PFC・カロリー）の保存。
 */
class NutritionGoalController extends Controller
{
    /**
     * 栄養の目標を保存する。
     */
    public function upsert(
        UpsertNutritionGoalsRequest $request,
        UpsertNutritionGoalsService $service,
    ): JsonResponse {
        /** @var array{kcal: float|int|string, protein_g: float|int|string, fat_g: float|int|string, carb_g: float|int|string} $validated */
        $validated = $request->validated();

        $goal = $service->handle($request->user(), $validated);

        return response()->json([
            'goal' => NutritionGoalResource::make($goal)->resolve(),
        ]);
    }
}
