<?php

namespace App\Enums;

/**
 * 利用者が選べる見た目のテーマ（docs/design/theme-system.md）。
 *
 * <html data-cd-theme="…"> には colorThemeKey() の値が入り、resources/css/clear-dawn-theme.css の
 * 同名のブロックがトークンを上書きする。季節とスポーツは、選んだ季節・競技ごとに別のブロックを持つ。
 * 画面の構成と操作の位置はテーマで変えない。
 */
enum AppTheme: string
{
    case Standard = 'standard';
    case Elegant = 'elegant';
    case Seasonal = 'seasonal';
    case Sports = 'sports';
    case Wa = 'wa';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'スタンダード',
            self::Elegant => 'エレガント',
            self::Seasonal => '季節',
            self::Sports => 'スポーツ',
            self::Wa => '和モダン',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Standard => '白と青のすっきりした見た目。いちばん読みやすい標準のテーマ',
            self::Elegant => '白い大理石と青紫のボタン。明朝の見出しで上品に',
            self::Seasonal => '春は桜・夏は青葉・秋は紅葉・冬は雪。季節に合わせて変わる',
            self::Sports => '野球・サッカー・バスケットボールから選べる。競技の背景と配色',
            self::Wa => '和紙・水墨画・生成り。紫の操作色と明朝の見出し',
        };
    }

    /**
     * <html data-cd-theme> に入れる値（CSS のブロック名）。
     * 季節は決まった季節（季節に合わせるときは今の季節）、スポーツは選んだ競技ごとに分かれる。
     */
    public function colorThemeKey(ThemeSeason $season, ThemeSport $sport): string
    {
        return match ($this) {
            self::Seasonal => 'season-'.$season->value,
            self::Sports => 'sports-'.$sport->value,
            default => $this->value,
        };
    }

    /**
     * <html data-cd-theme> に入りうる値のすべて（CSS にブロックがあるべきもの）。
     *
     * @return list<string>
     */
    public static function colorThemeKeys(): array
    {
        $keys = [];

        foreach (self::cases() as $theme) {
            $keys = [...$keys, ...match ($theme) {
                self::Seasonal => array_map(
                    fn (ThemeSeason $season): string => $theme->colorThemeKey($season, ThemeSport::Baseball),
                    array_values(array_filter(ThemeSeason::cases(), fn (ThemeSeason $season): bool => $season !== ThemeSeason::Auto)),
                ),
                self::Sports => array_map(
                    fn (ThemeSport $sport): string => $theme->colorThemeKey(ThemeSeason::Spring, $sport),
                    ThemeSport::cases(),
                ),
                default => [$theme->value],
            }];
        }

        return $keys;
    }

    /**
     * 設定画面で並べる選択肢。
     *
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $theme): array => [
                'value' => $theme->value,
                'label' => $theme->label(),
                'description' => $theme->description(),
            ],
            self::cases(),
        );
    }
}
