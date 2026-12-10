<?php

namespace Tests\Unit;

use App\Enums\AppTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 選べるテーマごとに、トークンのブロックと背景画像が揃っていることを確かめる（docs/design/theme-system.md）。
 */
class ThemeTokensContractTest extends TestCase
{
    /**
     * @return array<string, array{AppTheme}>
     */
    public static function selectableThemes(): array
    {
        $themes = [];

        foreach (AppTheme::cases() as $theme) {
            if ($theme !== AppTheme::Standard) {
                $themes[$theme->value] = [$theme];
            }
        }

        return $themes;
    }

    #[DataProvider('selectableThemes')]
    public function test_each_theme_overrides_the_tokens_in_its_own_block(AppTheme $theme): void
    {
        $block = $this->themeBlock($theme->value);

        foreach (['--cd-theme-bg', '--cd-theme-card', '--cd-theme-ink', '--cd-theme-accent'] as $token) {
            $this->assertMatchesRegularExpression("/{$token}:/", $block, "{$theme->value} の {$token}");
        }

        // 意味を持つ色（PFC・エラー・超過）はテーマで変えない。
        $this->assertStringNotContainsString('--cd-sem-', $block);
        $this->assertStringNotContainsString('--cd-pfc-', $block);
    }

    /**
     * スタンダードで他のトークンを指しているもの（var(--cd-theme-…)）は、各テーマでも自分の値を持つ。
     * 持たないと、設定のプレビュー（要素に data-cd-theme を付けた中）で <html> のテーマの値が混ざる。
     */
    #[DataProvider('selectableThemes')]
    public function test_each_theme_defines_every_token_that_standard_derives(AppTheme $theme): void
    {
        preg_match_all('/(--cd-theme-[a-z-]+):\s*var\(\s*--cd-theme-/', $this->standardBlock(), $matches);
        $derived = array_unique($matches[1]);
        $this->assertNotEmpty($derived);

        $block = $this->themeBlock($theme->value);

        foreach ($derived as $token) {
            $this->assertMatchesRegularExpression('/'.preg_quote($token, '/').':/', $block, "{$theme->value} の {$token}");
        }
    }

    #[DataProvider('selectableThemes')]
    public function test_each_theme_has_phone_and_desktop_backgrounds(AppTheme $theme): void
    {
        $block = $this->themeBlock($theme->value);

        foreach (['sp', 'pc'] as $size) {
            $this->assertMatchesRegularExpression(
                "/--cd-theme-bg-image-{$size}: url\\('([^']+)'\\);/",
                $block,
                "{$theme->value} の {$size} の背景",
            );
            preg_match("/--cd-theme-bg-image-{$size}: url\\('([^']+)'\\);/", $block, $image);
            $this->assertFileExists(public_path(ltrim($image[1], '/')));
        }
    }

    /**
     * 従来のサイドバー（夜明けのグラデーションと星・月の飾り）はエレガントだけ。
     */
    public function test_moon_and_stars_only_decorate_the_elegant_sidebar(): void
    {
        $this->assertStringContainsString('--cd-theme-sidebar-decor: none;', $this->standardBlock());

        foreach (AppTheme::cases() as $theme) {
            if ($theme === AppTheme::Standard) {
                continue;
            }

            $expected = $theme === AppTheme::Elegant ? 'block' : 'none';
            $this->assertStringContainsString(
                "--cd-theme-sidebar-decor: {$expected};",
                $this->themeBlock($theme->value),
                "{$theme->value} のサイドバーの飾り",
            );
        }

        $this->assertStringContainsString('hsl(255 24% 76%) 100%', $this->themeBlock(AppTheme::Elegant->value));
    }

    private function css(): string
    {
        return (string) file_get_contents(resource_path('css/clear-dawn-theme.css'));
    }

    private function standardBlock(): string
    {
        $this->assertSame(1, preg_match("/:root,\\s*\\[data-cd-theme='standard'\\] \\{(.*?)\\n\\}/s", $this->css(), $match));

        return $match[1];
    }

    private function themeBlock(string $theme): string
    {
        $this->assertSame(
            1,
            preg_match("/\\n\\[data-cd-theme='".preg_quote($theme, '/')."'\\] \\{(.*?)\\n\\}/s", $this->css(), $match),
            "clear-dawn-theme.css に [data-cd-theme='{$theme}'] のブロックがない",
        );

        return $match[1];
    }
}
