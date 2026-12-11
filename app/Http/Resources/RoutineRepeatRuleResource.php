<?php

namespace App\Http\Resources;

use App\Models\RoutineRepeatRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 繰り返し設定の表示用の形（テンプレートの編集・一覧、今日の実行の印）。
 *
 * @mixin RoutineRepeatRule
 */
class RoutineRepeatRuleResource extends JsonResource
{
    /**
     * @return array{weekdays: list<int>, starts_on: string, ends_on: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'weekdays' => $this->weekdays,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
