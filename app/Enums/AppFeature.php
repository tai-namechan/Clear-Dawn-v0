<?php

namespace App\Enums;

/**
 * 利用者が選べる機能（docs/product/feature-selection.md）。ナビの主な行き先と一対一で、並び順もこの順。
 * 値は resources/js/lib/clearDawnNavigation.mjs の key と同じ。
 */
enum AppFeature: string
{
    /** マトリクス（値は以前の「今日」のまま。保存済みの選択を変えないため） */
    case Today = 'today';
    case Issues = 'issues';
    case Practice = 'practice';
    case Meals = 'meals';
    case Condition = 'condition';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'マトリクス',
            self::Issues => '課題管理',
            self::Practice => '実行・練習',
            self::Meals => '食事',
            self::Condition => 'コンディション',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Today => '人生のマトリクスで、方向性と今やることを整理',
            self::Issues => '課題を親子でまとめ、状態と期日で進み具合を見る',
            self::Practice => '活動テンプレート・プログラム・練習の実行',
            self::Meals => '食事の記録とカロリー・PFC',
            self::Condition => '睡眠・体重・疲労度・痛みの記録と推移',
        };
    }

    /** ナビの行き先（ホームから移すときにも使う）。 */
    public function path(): string
    {
        return match ($this) {
            self::Today => '/dashboard',
            self::Issues => '/issues',
            self::Practice => '/routines',
            self::Meals => '/meals',
            self::Condition => '/records',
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
