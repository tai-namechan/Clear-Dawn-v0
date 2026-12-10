<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * 季節のテーマで使う季節（docs/design/theme-system.md）。Auto は日付から季節を決める。
 */
enum ThemeSeason: string
{
    case Auto = 'auto';
    case Spring = 'spring';
    case Summer = 'summer';
    case Autumn = 'autumn';
    case Winter = 'winter';

    public function label(): string
    {
        return match ($this) {
            self::Auto => '季節に合わせる',
            self::Spring => '春',
            self::Summer => '夏',
            self::Autumn => '秋',
            self::Winter => '冬',
        };
    }

    /**
     * 日付の季節。春 3〜5 月・夏 6〜8 月・秋 9〜11 月・冬 12〜2 月。
     */
    public static function forDate(CarbonInterface $date): self
    {
        return match (true) {
            $date->month >= 3 && $date->month <= 5 => self::Spring,
            $date->month >= 6 && $date->month <= 8 => self::Summer,
            $date->month >= 9 && $date->month <= 11 => self::Autumn,
            default => self::Winter,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $season): array => ['value' => $season->value, 'label' => $season->label()],
            self::cases(),
        );
    }
}
