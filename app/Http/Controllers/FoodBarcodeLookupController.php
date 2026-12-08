<?php

namespace App\Http\Controllers;

use App\Domain\Shared\AI\QuotaExceededException;
use App\Enums\FoodLookupStatus;
use App\Http\Controllers\Concerns\RespondsWithFoodLookup;
use App\Http\Requests\FoodLookups\ConfirmFoodLookupRequest;
use App\Http\Requests\FoodLookups\StoreFoodBarcodeLookupRequest;
use App\Http\Requests\FoodLookups\StoreFoodLabelImageRequest;
use App\Http\Resources\FoodItemResource;
use App\Http\Resources\MealEntryResource;
use App\Models\FoodLookupRequest;
use App\Services\ConfirmFoodLookupAndCreateMealService;
use App\Services\ConfirmFoodLookupService;
use App\Services\StartFoodBarcodeLookupService;
use App\Services\StartFoodLabelOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodBarcodeLookupController extends Controller
{
    use RespondsWithFoodLookup;

    public function store(
        StoreFoodBarcodeLookupRequest $request,
        StartFoodBarcodeLookupService $service,
    ): JsonResponse {
        $result = $service->handle($request->user(), $request->validated('barcode'));

        if (isset($result['food'])) {
            return $this->foundFoodResponse($result['food']);
        }

        return $this->lookupStartedResponse($result['lookup'], FoodLookupStatus::Pending);
    }

    /**
     * 入口1（PR-F2）: F1 miss の lookup へ成分表画像を添付して OCR を開始する。
     */
    public function storeLabelImage(
        StoreFoodLabelImageRequest $request,
        string $lookupId,
        StartFoodLabelOcrService $service,
    ): JsonResponse {
        try {
            $lookup = $service->attachToLookup($request->user(), $lookupId, $request->validated('image'));
        } catch (QuotaExceededException $exception) {
            return $this->quotaExceededResponse($exception);
        }

        return $this->lookupStartedResponse($lookup, FoodLookupStatus::OcrPending);
    }

    /**
     * 入口2（PR-F2）: バーコードなしで成分表画像から新規 lookup を作成する。
     */
    public function storeLabelOcr(
        StoreFoodLabelImageRequest $request,
        StartFoodLabelOcrService $service,
    ): JsonResponse {
        try {
            $lookup = $service->startWithoutBarcode($request->user(), $request->validated('image'));
        } catch (QuotaExceededException $exception) {
            return $this->quotaExceededResponse($exception);
        }

        return $this->lookupStartedResponse($lookup, FoodLookupStatus::OcrPending);
    }

    public function show(Request $request, string $lookupId): JsonResponse
    {
        $lookup = FoodLookupRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($lookupId)
            ->firstOrFail();

        $data = [
            'status' => $lookup->status->value,
        ];

        if ($lookup->status === FoodLookupStatus::Found) {
            $data['result'] = $lookup->result;
            $data['source'] = $lookup->source;
        }

        if ($lookup->status === FoodLookupStatus::Failed) {
            $data['error_code'] = $lookup->error_code;
        }

        return response()->json($data);
    }

    public function confirm(
        ConfirmFoodLookupRequest $request,
        string $lookupId,
        ConfirmFoodLookupService $confirmService,
        ConfirmFoodLookupAndCreateMealService $confirmAndCreateMealService,
    ): JsonResponse {
        $lookup = FoodLookupRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($lookupId)
            ->where('status', FoodLookupStatus::Found)
            ->firstOrFail();

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        if ($request->boolean('add_to_meal')) {
            $result = $confirmAndCreateMealService->handle($request->user(), $lookup, $validated);

            return response()->json([
                'food' => FoodItemResource::make($result['food'])->resolve(),
                'entry' => MealEntryResource::make($result['entry'])->resolve(),
                'created' => $result['created'],
            ], $result['created'] ? 201 : 200);
        }

        $food = $confirmService->handle($request->user(), $lookup, $validated);

        return response()->json([
            'food' => FoodItemResource::make($food)->resolve(),
        ], 201);
    }
}
