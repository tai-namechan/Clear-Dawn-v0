<?php

namespace App\Http\Controllers;

use App\Http\Requests\FoodItems\StoreFoodItemRequest;
use App\Http\Requests\FoodItems\StoreManualFoodItemRequest;
use App\Http\Requests\FoodItems\ToggleFoodItemFavoriteRequest;
use App\Http\Requests\FoodItems\UpdateFoodItemRequest;
use App\Http\Resources\FoodItemResource;
use App\Http\Resources\MealEntryResource;
use App\Models\FoodItem;
use App\Queries\GetUsualFoodItemsQuery;
use App\Queries\SearchFoodItemsQuery;
use App\Services\CreateFoodItemService;
use App\Services\CreateManualFoodAndMealService;
use App\Services\DeleteFoodItemService;
use App\Services\ToggleFoodItemFavoriteService;
use App\Services\UpdateFoodItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 食品（自分の食品マスタ）の一覧・登録・編集・お気に入り。
 */
class FoodItemController extends Controller
{
    /**
     * 食品の一覧。JSON で求められたら食事登録の検索用（いつもの食品・検索結果）を返し、
     * それ以外は食品の管理画面を表示する。
     */
    public function index(
        Request $request,
        SearchFoodItemsQuery $query,
        GetUsualFoodItemsQuery $usualQuery,
    ): Response|JsonResponse {
        $search = $request->string('query')->toString();
        $group = $request->string('group')->toString();

        // JSON list for meal entry modal search (avoids Inertia asset-version 409)
        if ($request->wantsJson() && ! $request->headers->has('X-Inertia')) {
            if ($group === 'usual') {
                $usual = $usualQuery->handle($request->user());

                return response()->json([
                    'favorites' => FoodItemResource::collection($usual['favorites'])->resolve(),
                    'recent' => FoodItemResource::collection($usual['recent'])->resolve(),
                    'frequent' => FoodItemResource::collection($usual['frequent'])->resolve(),
                ]);
            }

            $items = $query->handle($request->user(), $search !== '' ? $search : null);

            return response()->json([
                'foods' => FoodItemResource::collection($items)->resolve(),
            ]);
        }

        $items = $query->handle($request->user(), $search !== '' ? $search : null);

        return Inertia::render('Meals/Foods', [
            'foods' => FoodItemResource::collection($items)->resolve(),
            'query' => $search,
        ]);
    }

    /**
     * 食品を手入力で登録し、同時に食事の記録も作る。
     */
    public function storeManual(
        StoreManualFoodItemRequest $request,
        CreateManualFoodAndMealService $service,
    ): JsonResponse {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $result = $service->handle($request->user(), $validated);

        return response()->json([
            'food' => $result['food'] !== null
                ? FoodItemResource::make($result['food'])->resolve()
                : null,
            'entry' => $result['entry'] !== null
                ? MealEntryResource::make($result['entry'])->resolve()
                : null,
        ], 201);
    }

    /**
     * 食品のお気に入りを切り替える。
     */
    public function toggleFavorite(
        ToggleFoodItemFavoriteRequest $request,
        FoodItem $foodItem,
        ToggleFoodItemFavoriteService $service,
    ): JsonResponse {
        Gate::authorize('update', $foodItem);

        $food = $service->handle($foodItem, $request->boolean('is_favorite'));

        return response()->json([
            'food' => FoodItemResource::make($food)->resolve(),
        ]);
    }

    /**
     * 食品を1件登録する。
     */
    public function store(StoreFoodItemRequest $request, CreateFoodItemService $service): JsonResponse
    {
        /** @var array{name: string, serving_label: string, kcal: float|int|string, protein_g: float|int|string, fat_g: float|int|string, carb_g: float|int|string} $validated */
        $validated = $request->validated();

        $food = $service->handle($request->user(), $validated);

        return response()->json([
            'food' => FoodItemResource::make($food)->resolve(),
        ], 201);
    }

    /**
     * 食品を編集する。
     */
    public function update(
        UpdateFoodItemRequest $request,
        FoodItem $foodItem,
        UpdateFoodItemService $service,
    ): JsonResponse {
        Gate::authorize('update', $foodItem);

        /** @var array{name: string, serving_label: string, kcal: float|int|string, protein_g: float|int|string, fat_g: float|int|string, carb_g: float|int|string} $validated */
        $validated = $request->validated();

        $food = $service->handle($foodItem, $validated);

        return response()->json([
            'food' => FoodItemResource::make($food)->resolve(),
        ]);
    }

    /**
     * 食品を削除する。
     */
    public function destroy(FoodItem $foodItem, DeleteFoodItemService $service): JsonResponse
    {
        Gate::authorize('delete', $foodItem);

        $service->handle($foodItem);

        return response()->json(['deleted' => true]);
    }
}
