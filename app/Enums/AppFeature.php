<?php

namespace App\Enums;

/**
 * 利用者が選べる機能（docs/product/feature-selection.md）。ナビの主な行き先と一対一で、並び順もこの順。
 * 値は resources/js/lib/clearDawnNavigation.mjs の key と同じ。
 */
enum AppFeature: string
{
    case Today = 'today';
    case Meals = 'meals';
    case Condition = 'condition';
    case Practice = 'practice';

    public function label(): string
    {
        return match ($this) {
            self::Today => '今日',
            self::Meals => '食事',
            self::Condition => 'コンディション',
            self::Practice => '実行・練習',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Today => '人生のマトリクスと、今やること',
            self::Meals => '食事の記録とカロリー・PFC',
            self::Condition => '睡眠・体重・疲労度・痛みの記録と推移',
            self::Practice => 'ルーティン・トレーニング・練習の実行',
        };
    }

    /** ナビの行き先（ホームから移すときにも使う）。 */
    public function path(): string
    {
        return match ($this) {
            self::Today => '/dashboard',
            self::Meals => '/meals',
            self::Condition => '/records',
            self::Practice => '/routines',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $feature): array => [
                'value' => $feature->value,
                'label' => $feature->label(),
                'description' => $feature->description(),
            ],
            self::cases(),
        );
    }
}
