<?php

namespace App\Http\Controllers;

use App\Domain\Shared\AI\QuotaExceededException;
use App\Enums\FoodLookupStatus;
use App\Http\Controllers\Concerns\RespondsWithFoodLookup;
use App\Http\Requests\FoodLookups\StoreFoodMenuEstimateRequest;
use App\Http\Requests\FoodLookups\StoreFoodPhotoRequest;
use App\Services\StartFoodMenuEstimateService;
use App\Services\StartFoodPhotoEstimateService;
use Illuminate\Http\JsonResponse;

class RestaurantLookupController extends Controller
{
    use RespondsWithFoodLookup;

    public function storePhotoEstimate(
        StoreFoodPhotoRequest $request,
        StartFoodPhotoEstimateService $service,
    ): JsonResponse {
        try {
            $lookup = $service->start($request->user(), $request->validated('image'));
        } catch (QuotaExceededException $exception) {
            return $this->quotaExceededResponse($exception);
        }

        return $this->lookupStartedResponse($lookup, FoodLookupStatus::AiPending);
    }

    public function storeMenuEstimate(
        StoreFoodMenuEstimateRequest $request,
        StartFoodMenuEstimateService $service,
    ): JsonResponse {
        try {
            $result = $service->start(
                $request->user(),
                $request->validated('store_name'),
                $request->validated('menu_name'),
            );
        } catch (QuotaExceededException $exception) {
            return $this->quotaExceededResponse($exception);
        }

        if (isset($result['food'])) {
            return $this->foundFoodResponse($result['food']);
        }

        return $this->lookupStartedResponse($result['lookup'], FoodLookupStatus::AiPending);
    }
}
