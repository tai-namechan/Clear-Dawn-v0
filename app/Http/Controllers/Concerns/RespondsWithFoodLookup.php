<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Shared\AI\QuotaExceededException;
use App\Enums\FoodLookupStatus;
use App\Http\Resources\FoodItemResource;
use App\Models\FoodItem;
use App\Models\FoodLookupRequest;
use Illuminate\Http\JsonResponse;

/**
 * 食事の取込（バーコード・成分表・料理写真・外食）を始めたときの JSON 応答の形。
 *
 * 画面（BarcodeLookupModal / RestaurantLookupModal）はこの形を前提にしている:
 * - すぐ見つかった: 200 {status: "hit", food}
 * - 調べている途中: 202 {status: <FoodLookupStatus の待ち状態>, lookup_id}（画面は lookup_id で結果を問い合わせる）
 * - AI 利用枠切れ: 422 {message}
 */
trait RespondsWithFoodLookup
{
    /** 調べる前に保存済みの食品が見つかったときの status（FoodLookupStatus には無い、応答だけの値）。 */
    public const RESPONSE_HIT = 'hit';

    /** AI 利用枠を使い切ったときに画面へ出す文言。 */
    public const QUOTA_EXCEEDED_MESSAGE = '今月のAI利用枠を使い切りました。来月また利用できます。';

    /**
     * 保存済みの食品がすぐ見つかった。
     */
    protected function foundFoodResponse(FoodItem $food): JsonResponse
    {
        return response()->json([
            'status' => self::RESPONSE_HIT,
            'food' => FoodItemResource::make($food)->resolve(),
        ]);
    }

    /**
     * 調べ始めた（結果は lookup_id で後から問い合わせる）。
     */
    protected function lookupStartedResponse(FoodLookupRequest $lookup, FoodLookupStatus $status): JsonResponse
    {
        return response()->json([
            'status' => $status->value,
            'lookup_id' => $lookup->id,
        ], 202);
    }

    /**
     * AI 利用枠を使い切っていて調べられない。
     */
    protected function quotaExceededResponse(QuotaExceededException $exception): JsonResponse
    {
        return response()->json([
            'message' => self::QUOTA_EXCEEDED_MESSAGE,
            'code' => $exception->failureCode,
        ], 422);
    }
}
