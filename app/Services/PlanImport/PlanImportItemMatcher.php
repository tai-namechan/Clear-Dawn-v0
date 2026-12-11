<?php

namespace App\Services\PlanImport;

use App\Models\RoutineItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ファイルの種目を、利用者の既存の種目と結びつける（docs/product/plan-import.md「重複・更新か追加か」）。
 *
 * 名前が一致するだけでは結びつけない（R02）。分類・記録の仕方が同じで使用中の種目だけを「使える候補」にし、
 * どれを使うか（または新しく作るか）は利用者がプレビューで選ぶ。選択は登録のときに今の候補と照らし直す。
 */
final class PlanImportItemMatcher
{
    /** 新しく作るときの選択値 */
    public const CHOICE_NEW = 'new';

    /**
     * ファイルの種目ごとの候補（同じ名前の既存の種目）。候補のない種目は含めない。
     *
     * @param  list<array<string, mixed>>  $fileItems  検証を通った items
     * @return array<string, list<array{item: RoutineItem, compatible: bool, reason: string|null}>> key => 候補
     */
    public function candidates(User $user, array $fileItems): array
    {
        $existingByName = RoutineItem::query()
            ->where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (RoutineItem $item): string => PlanImportNames::normalize($item->name));

        $candidates = [];

        foreach ($fileItems as $fileItem) {
            /** @var Collection<int, RoutineItem>|null $sameName */
            $sameName = $existingByName->get(PlanImportNames::normalize($fileItem['name']));

            if ($sameName === null) {
                continue;
            }

            $candidates[$fileItem['key']] = array_values($sameName
                ->map(function (RoutineItem $item) use ($fileItem): array {
                    $reason = $this->incompatibility($item, $fileItem);

                    return ['item' => $item, 'compatible' => $reason === null, 'reason' => $reason];
                })
                ->all());
        }

        return $candidates;
    }

    /**
     * 使える候補が 1 つだけなら、その種目を最初から選んでおく。それ以外（候補が複数・使える候補なし）は既定なし。
     *
     * @param  list<array{item: RoutineItem, compatible: bool, reason: string|null}>  $candidates
     */
    public function defaultChoice(array $candidates): ?string
    {
        $compatible = array_values(array_filter($candidates, fn (array $candidate): bool => $candidate['compatible']));

        return match (true) {
            count($compatible) === 1 => $compatible[0]['item']->id,
            $compatible === [] => self::CHOICE_NEW,
            default => null,
        };
    }

    /**
     * 利用者の選択を、今の候補と照らして確定する。
     *
     * @param  list<array<string, mixed>>  $fileItems
     * @param  array<array-key, string>  $choices  key => 既存の種目の ID か self::CHOICE_NEW（数字だけの key は整数の key になる）
     * @return array<string, RoutineItem|null> key => 使う既存の種目（新しく作るなら null）
     *
     * @throws ValidationException 選択がない・選んだ種目が今は使えない（プレビューのあとで変わった）とき
     */
    public function resolve(User $user, array $fileItems, array $choices): array
    {
        $candidates = $this->candidates($user, $fileItems);
        $resolved = [];

        foreach ($fileItems as $fileItem) {
            $key = $fileItem['key'];
            $compatible = array_values(array_filter($candidates[$key] ?? [], fn (array $candidate): bool => $candidate['compatible']));
            $choice = $choices[$key] ?? null;

            if ($choice === self::CHOICE_NEW || ($choice === null && $compatible === [])) {
                // 新しく作ると選んだ種目と、使える候補がない種目は作る（使えない候補には結びつけない）。
                $resolved[$key] = null;

                continue;
            }

            $chosen = array_values(array_filter($compatible, fn (array $candidate): bool => $candidate['item']->id === $choice));

            if ($chosen === []) {
                throw ValidationException::withMessages([
                    'items' => $choice === null
                        ? "「{$fileItem['name']}」に、使えるいまの種目が見つかりました。使うか新しく作るかを選んでから登録してください。"
                        : "「{$fileItem['name']}」で選んだ種目が、いまは使えません（プレビューのあとで変わりました）。もう一度読み込んでください。",
                ]);
            }

            $resolved[$key] = $chosen[0]['item'];
        }

        return $resolved;
    }

    /**
     * 結びつけられない理由（使えるなら null）。
     *
     * @param  array<string, mixed>  $fileItem
     */
    private function incompatibility(RoutineItem $item, array $fileItem): ?string
    {
        return match (true) {
            ! $item->is_active => '使っていない種目のため',
            $item->tracking_type->value !== $fileItem['tracking'] => '記録の仕方が違うため',
            $item->category->value !== $fileItem['category'] => '分類が違うため',
            default => null,
        };
    }
}
