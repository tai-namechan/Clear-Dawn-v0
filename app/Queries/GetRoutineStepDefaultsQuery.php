<?php

namespace App\Queries;

use App\Enums\TrackingType;
use App\Models\RoutineItem;
use App\Models\RoutineStep;
use App\Models\User;

/**
 * 種目をテンプレートに足すときの値（docs/product/screens/routines.md「活動テンプレートの編集」）。
 *
 * その種目を前に使ったステップ（利用者のどのテンプレートでも、いちばん新しいもの）の値を写す。
 * 使ったことがなければ、記録の仕方ごとの既定。
 */
final class GetRoutineStepDefaultsQuery
{
    /**
     * @param  list<string>|null  $itemIds  null なら利用者の全種目
     * @return array<string, array{from: 'previous'|'default', target_blocks: int, target_amount: float|null, amount_unit: string|null, target_load: float|null, load_unit: string|null, rest_seconds: int|null, purpose: string|null}>
     */
    public function handle(User $user, ?array $itemIds = null): array
    {
        $items = RoutineItem::query()
            ->where('user_id', $user->id)
            ->when($itemIds !== null, fn ($query) => $query->whereKey($itemIds))
            ->get(['id', 'tracking_type', 'default_amount_unit', 'default_load_unit']);

        // 種目ごとにいちばん新しいステップ（削除していないテンプレートのもの）。種目の数だけ問い合わせない。
        $latest = RoutineStep::query()
            ->whereIn('routine_item_id', $items->map(fn (RoutineItem $item): string => $item->id)->all())
            ->whereHas('routine', fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['routine_item_id', 'target_blocks', 'target_amount', 'amount_unit', 'target_load', 'load_unit', 'rest_seconds', 'purpose', 'updated_at'])
            ->unique('routine_item_id')
            ->keyBy('routine_item_id');

        $defaults = [];

        foreach ($items as $item) {
            /** @var RoutineStep|null $step */
            $step = $latest->get($item->id);

            $defaults[$item->id] = $step !== null
                ? [
                    'from' => 'previous',
                    'target_blocks' => (int) ($step->target_blocks ?? 1),
                    'target_amount' => $step->target_amount === null ? null : (float) $step->target_amount,
                    'amount_unit' => $step->amount_unit,
                    'target_load' => $step->target_load === null ? null : (float) $step->target_load,
                    'load_unit' => $step->load_unit,
                    'rest_seconds' => $step->rest_seconds,
                    'purpose' => $step->purpose?->value,
                ]
                : ['from' => 'default', ...self::byTracking($item)];
        }

        return $defaults;
    }

    /**
     * 使ったことのない種目の既定（記録の仕方ごと）。
     *
     * @return array{target_blocks: int, target_amount: float|null, amount_unit: string|null, target_load: float|null, load_unit: string|null, rest_seconds: int|null, purpose: null}
     */
    private static function byTracking(RoutineItem $item): array
    {
        [$blocks, $amount, $unit, $rest] = match ($item->tracking_type) {
            TrackingType::WeightReps, TrackingType::Reps => [3, 10.0, '回', 60],
            TrackingType::Duration => [2, 30.0, '秒', null],
            TrackingType::Distance => [1, 1.0, 'km', null],
            TrackingType::Count => [1, 10.0, '回', null],
            TrackingType::Check, TrackingType::Text => [1, null, null, null],
        };

        return [
            'target_blocks' => $blocks,
            'target_amount' => $amount,
            'amount_unit' => $item->default_amount_unit ?? $unit,
            'target_load' => null,
            'load_unit' => $item->tracking_type === TrackingType::WeightReps ? ($item->default_load_unit ?? 'kg') : null,
            'rest_seconds' => $rest,
            'purpose' => null,
        ];
    }
}
