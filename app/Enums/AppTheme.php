<?php

namespace App\Enums;

/**
 * 利用者が選べる見た目のテーマ（docs/design/theme-system.md）。
 *
 * 値は <html data-cd-theme="…"> にそのまま入り、resources/css/clear-dawn-theme.css の同名のブロックが
 * トークンを上書きする。画面の構成と操作の位置はテーマで変えない。
 */
enum AppTheme: string
{
    case Standard = 'standard';
    case Elegant = 'elegant';
    case Wa = 'wa';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'スタンダード',
            self::Elegant => 'エレガント',
            self::Wa => '和モダン',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Standard => '白と青のすっきりした見た目。いちばん読みやすい標準のテーマ',
            self::Elegant => '白い大理石と青紫のボタン。明朝の見出しで上品に',
            self::Wa => '和紙・水墨画・生成り。紫の操作色と明朝の見出し',
        };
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
