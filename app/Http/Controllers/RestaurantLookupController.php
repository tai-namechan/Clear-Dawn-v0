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

/**
 * 料理写真・外食メニューから栄養を AI で推定する（応答の形は Concerns\RespondsWithFoodLookup）。
 */
class RestaurantLookupController extends Controller
{
    use RespondsWithFoodLookup;

    /**
     * 料理の写真から栄養の推定を始める（有料 AI。結果は lookup_id で問い合わせる）。
     */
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

    /**
     * 店名とメニュー名から栄養を推定する。保存済みの推定があればすぐ返し、無ければ AI で推定を始める。
     */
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
