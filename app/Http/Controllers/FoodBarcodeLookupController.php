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

/**
 * 食品のバーコード・成分表の写真から栄養を調べる。
 *
 * 調べるのに時間がかかる処理はジョブで行い、画面は lookup_id で結果を問い合わせる
 * （応答の形は Concerns\RespondsWithFoodLookup）。
 */
class FoodBarcodeLookupController extends Controller
{
    use RespondsWithFoodLookup;

    /**
     * バーコードから食品を探す。保存済みならすぐ返し、無ければ外部の食品データベースで調べ始める。
     */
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

    /**
     * 調べている途中の結果を返す（画面が定期的に問い合わせる）。本人の lookup だけ。
     */
    public function show(Request $request, string $lookupId): JsonResponse
    {
        $lookup = FoodLookupRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($lookupId)
            ->firstOrFail();

        $data = [
            'status' => $lookup->status->value,
            // 途中の段階（null はジョブがまだ始まっていない = 順番待ち）と、何回目の試行か。
            'stage' => $lookup->stage?->value,
            'attempt' => $lookup->attempt,
            // 順番待ちの秒数（受け付けた、または撮り直して送り直したときから）。ジョブが始まったら null。
            // 長いときに「処理が始まっていない」と画面で知らせるために使う。
            'queued_seconds' => $lookup->stage === null && $lookup->updated_at !== null
                ? (int) max(0, $lookup->updated_at->diffInSeconds(now()))
                : null,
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

    /**
     * 調べた結果を利用者が確認して確定する。食事の記録まで一度に作る指定があれば、それも作る。
     */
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
