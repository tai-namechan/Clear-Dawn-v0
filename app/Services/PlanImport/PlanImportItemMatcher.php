<?php

namespace App\Services\PlanImport;

use App\Models\RoutineItem;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * ファイルの種目を、利用者の既存の実施項目と結びつける（docs/product/plan-import.md「重複・更新か追加か」）。
 *
 * 利用者には聞かない（実施項目は普段の画面に出ない内部の項目のため。docs/product/screens/routines.md）。
 * 名前だけでは結びつけず、分類・記録の仕方も同じで使用中の項目があるときだけ使う（R02。時間で記録する「音階」に
 * 回数の指示を付けない）。条件に合う項目が複数あれば、いちばん古いものを使う。
 */
final class PlanImportItemMatcher
{
    /**
     * @param  list<array<string, mixed>>  $fileItems  検証を通った items
     * @return array<string, RoutineItem> key => 使う既存の実施項目（なければ含めない＝新しく作る）
     */
    public function match(User $user, array $fileItems): array
    {
        $existingByName = RoutineItem::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (RoutineItem $item): string => PlanImportNames::normalize($item->name));

        $matched = [];

        foreach ($fileItems as $fileItem) {
            /** @var Collection<int, RoutineItem>|null $sameName */
            $sameName = $existingByName->get(PlanImportNames::normalize($fileItem['name']));

            $compatible = $sameName?->first(
                fn (RoutineItem $item): bool => $item->tracking_type->value === $fileItem['tracking']
                    && $item->category->value === $fileItem['category'],
            );

            if ($compatible !== null) {
                $matched[$fileItem['key']] = $compatible;
            }
        }

        return $matched;
    }
}
