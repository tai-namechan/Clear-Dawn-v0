<?php

namespace App\Enums;

/**
 * スポーツのテーマで選ぶ競技（docs/design/theme-system.md）。
 */
enum ThemeSport: string
{
    case Baseball = 'baseball';
    case Soccer = 'soccer';
    case Basketball = 'basketball';

    public function label(): string
    {
        return match ($this) {
            self::Baseball => '野球',
            self::Soccer => 'サッカー',
            self::Basketball => 'バスケットボール',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $sport): array => ['value' => $sport->value, 'label' => $sport->label()],
            self::cases(),
        );
    }
}
