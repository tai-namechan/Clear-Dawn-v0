<?php

namespace App\Http\Controllers;

use App\Enums\RoutineItemCategory;
use App\Enums\TrackingType;
use App\Http\Requests\RoutineItems\StoreRoutineItemRequest;
use App\Http\Requests\RoutineItems\UpdateRoutineItemRequest;
use App\Http\Resources\RoutineItemResource;
use App\Models\RoutineItem;
use App\Queries\GetRoutineItemQuery;
use App\Queries\GetRoutineItemsQuery;
use App\Services\CreateRoutineItemService;
use App\Services\DeleteRoutineItemService;
use App\Services\UpdateRoutineItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * メニュー（ルーティンに入れる種目・項目）の一覧・詳細・作成・編集・削除。
 */
class RoutineItemController extends Controller
{
    /**
     * メニューの一覧。JSON で求められたら選択用の一覧を返し、それ以外は管理画面を表示する。
     */
    public function index(Request $request, GetRoutineItemsQuery $query): Response|JsonResponse
    {
        $routineItems = $query->handle($request->user());

        // JSON list for pickers (avoids Inertia asset-version 409)
        if ($this->wantsPlainJson($request)) {
            return response()->json([
                'routine_items' => RoutineItemResource::collection($routineItems)->resolve(),
            ]);
        }

        return Inertia::render('RoutineItems/Index', [
            'routineItems' => RoutineItemResource::collection($routineItems)->resolve(),
        ]);
    }

    private function wantsPlainJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->headers->has('X-Inertia');
    }

    /**
     * メニュー1件の詳細を表示する。
     */
    public function show(Request $request, RoutineItem $item, GetRoutineItemQuery $query): Response
    {
        Gate::authorize('view', $item);

        $routineItem = $query->handle($request->user(), $item->id);

        return Inertia::render('RoutineItems/Show', [
            'routineItem' => RoutineItemResource::make($routineItem)->resolve(),
        ]);
    }

    /**
     * メニューを作成する。
     */
    public function store(StoreRoutineItemRequest $request, CreateRoutineItemService $service): JsonResponse
    {
        $validated = $request->validated();

        $routineItem = $service->handle($request->user(), [
            'name' => $validated['name'],
            'life_area_id' => $validated['life_area_id'] ?? null,
            'category' => RoutineItemCategory::from($validated['category']),
            'tracking_type' => TrackingType::from($validated['tracking_type']),
            'default_load_unit' => $validated['default_load_unit'] ?? null,
            'default_amount_unit' => $validated['default_amount_unit'] ?? null,
            'note' => $validated['note'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'routine_item' => RoutineItemResource::make($routineItem)->resolve(),
        ]);
    }

    /**
     * メニューを編集する。
     */
    public function update(
        UpdateRoutineItemRequest $request,
        RoutineItem $item,
        UpdateRoutineItemService $service,
    ): JsonResponse {
        Gate::authorize('update', $item);

        $validated = $request->validated();
        $attributes = $validated;

        if (isset($validated['category'])) {
            $attributes['category'] = RoutineItemCategory::from($validated['category']);
        }

        if (isset($validated['tracking_type'])) {
            $attributes['tracking_type'] = TrackingType::from($validated['tracking_type']);
        }

        $updated = $service->handle($item, $attributes);

        return response()->json([
            'routine_item' => RoutineItemResource::make($updated)->resolve(),
        ]);
    }

    /**
     * メニューを削除する。
     */
    public function destroy(RoutineItem $item, DeleteRoutineItemService $service): JsonResponse
    {
        Gate::authorize('delete', $item);

        $service->handle($item);

        return response()->json(['deleted' => true]);
    }
}
