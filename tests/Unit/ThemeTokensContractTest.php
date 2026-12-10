<?php

namespace Tests\Unit;

use App\Enums\AppTheme;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 選べるテーマ（季節・競技ごとの値を含む）ごとに、トークンと背景画像が揃っていることを確かめる
 * （docs/design/theme-system.md）。
 */
class ThemeTokensContractTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function colorThemeKeys(): array
    {
        $keys = [];

        foreach (AppTheme::colorThemeKeys() as $key) {
            if ($key !== AppTheme::Standard->value) {
                $keys[$key] = [$key];
            }
        }

        return $keys;
    }

    public function test_every_theme_value_is_listed(): void
    {
        $this->assertSame(
            [
                'standard', 'elegant',
                'season-spring', 'season-summer', 'season-autumn', 'season-winter',
                'sports-baseball', 'sports-soccer', 'sports-basketball',
                'wa',
            ],
            AppTheme::colorThemeKeys(),
        );
    }

    #[DataProvider('colorThemeKeys')]
    public function test_each_theme_overrides_the_tokens_in_its_own_block(string $key): void
    {
        $declarations = $this->declarationsFor($key);

        foreach (['--cd-theme-bg', '--cd-theme-card', '--cd-theme-ink', '--cd-theme-accent'] as $token) {
            $this->assertArrayHasKey($token, $declarations, "{$key} の {$token}");
        }

        // 意味を持つ色（PFC・エラー・超過）はテーマで変えない。
        foreach (array_keys($declarations) as $token) {
            $this->assertStringStartsNotWith('--cd-sem-', $token, $key);
            $this->assertStringStartsNotWith('--cd-pfc-', $token, $key);
        }
    }

    /**
     * スタンダードで他のトークンを指しているもの（var(--cd-theme-…)）は、各テーマでも自分の値を持つ。
     * 持たないと、設定のプレビュー（要素に data-cd-theme を付けた中）で <html> のテーマの値が混ざる。
     */
    #[DataProvider('colorThemeKeys')]
    public function test_each_theme_defines_every_token_that_standard_derives(string $key): void
    {
        preg_match_all('/(--cd-theme-[a-z-]+):\s*var\(\s*--cd-theme-/', $this->rules()[0]['body'], $matches);
        $derived = array_unique($matches[1]);
        $this->assertNotEmpty($derived);

        $declarations = $this->declarationsFor($key);

        foreach ($derived as $token) {
            $this->assertArrayHasKey($token, $declarations, "{$key} の {$token}");
        }
    }

    #[DataProvider('colorThemeKeys')]
    public function test_each_theme_has_phone_and_desktop_backgrounds(string $key): void
    {
        $declarations = $this->declarationsFor($key);

        foreach (['sp', 'pc'] as $size) {
            $token = "--cd-theme-bg-image-{$size}";
            $this->assertArrayHasKey($token, $declarations, "{$key} の {$size} の背景");
            $this->assertSame(1, preg_match("/^url\\('([^']+)'\\)$/", $declarations[$token], $image));
            $this->assertFileExists(public_path(ltrim($image[1], '/')));
        }
    }

    /**
     * 従来のサイドバー（夜明けのグラデーションと星・月の飾り）はエレガントだけ。
     */
    public function test_moon_and_stars_only_decorate_the_elegant_sidebar(): void
    {
        foreach (AppTheme::colorThemeKeys() as $key) {
            $declarations = $key === AppTheme::Standard->value
                ? $this->declarationsOf($this->rules()[0]['body'])
                : $this->declarationsFor($key);

            $this->assertSame(
                $key === AppTheme::Elegant->value ? 'block' : 'none',
                $declarations['--cd-theme-sidebar-decor'] ?? null,
                "{$key} のサイドバーの飾り",
            );
        }

        $this->assertStringContainsString('hsl(255 24% 76%) 100%', $this->declarationsFor('elegant')['--cd-theme-sidebar-bg']);
    }

    /**
     * マトリクスの表の文字は、どのテーマでも手書きの書体（従来どおり）。
     */
    public function test_matrix_text_is_handwritten_in_every_theme(): void
    {
        foreach (AppTheme::colorThemeKeys() as $key) {
            $declarations = $key === AppTheme::Standard->value
                ? $this->declarationsOf($this->rules()[0]['body'])
                : $this->declarationsFor($key);

            $this->assertSame('var(--cd-font-handwriting)', $declarations['--cd-theme-matrix-font'] ?? null, "{$key} のマトリクスの書体");
            $this->assertSame('0.45px', $declarations['--cd-theme-matrix-stroke'] ?? null, "{$key} のマトリクスの文字の太さ");
        }
    }

    /**
     * エレガントのマトリクスは和モダンと同じ配色。
     */
    public function test_elegant_matrix_matches_wa_modern(): void
    {
        $elegant = $this->declarationsFor(AppTheme::Elegant->value);
        $wa = $this->declarationsFor(AppTheme::Wa->value);

        foreach (['header', 'line', 'row-header', 'surface', 'cell-hover', 'font', 'stroke'] as $part) {
            $token = "--cd-theme-matrix-{$part}";
            $this->assertSame($wa[$token], $elegant[$token], $token);
        }
    }

    /**
     * ヘッダーとサイドバーはテーマの色で塗り、上の文字の色も各テーマで持つ。
     * スマホのヘッダーはサイドバーと同じ濃い色、PC のヘッダーはそれより薄い色（-pc）。
     */
    public function test_header_and_sidebar_are_painted_in_every_theme(): void
    {
        foreach (AppTheme::colorThemeKeys() as $key) {
            $declarations = $key === AppTheme::Standard->value
                ? $this->declarationsOf($this->rules()[0]['body'])
                : $this->declarationsFor($key);

            foreach (['--cd-theme-header-bg', '--cd-theme-header-ink', '--cd-theme-header-sub', '--cd-theme-header-bg-pc', '--cd-theme-header-ink-pc', '--cd-theme-header-sub-pc', '--cd-theme-sidebar-bg', '--cd-theme-sidebar-ink'] as $token) {
                $this->assertArrayHasKey($token, $declarations, "{$key} の {$token}");
                $this->assertNotSame('transparent', $declarations[$token], "{$key} の {$token}");
            }
        }

        // 色で塗ったサイドバーの上では、選んでいる項目も白の文字で読めるよう、白を薄く重ねる。
        foreach (AppTheme::colorThemeKeys() as $key) {
            if (in_array($key, [AppTheme::Standard->value, AppTheme::Elegant->value], true)) {
                continue;
            }

            $declarations = $this->declarationsFor($key);
            $this->assertSame('#ffffff', $declarations['--cd-theme-sidebar-active-ink'], "{$key} の選んでいる項目の文字");
            $this->assertStringStartsWith('rgba(255, 255, 255,', $declarations['--cd-theme-sidebar-active-bg'], "{$key} の選んでいる項目の地");
        }

        // 季節・スポーツは主な色で塗る。
        $this->assertSame('var(--cd-theme-accent)', $this->declarationsFor('season-spring')['--cd-theme-header-bg']);
        $this->assertSame('var(--cd-theme-accent)', $this->declarationsFor('sports-soccer')['--cd-theme-sidebar-bg']);
    }

    /**
     * clear-dawn-theme.css の規則（セレクタと中身）。最初の規則がスタンダード。
     *
     * @return list<array{selectors: list<string>, body: string}>
     */
    private function rules(): array
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(resource_path('css/clear-dawn-theme.css')));
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);

        return array_map(fn (array $match): array => [
            'selectors' => array_map('trim', explode(',', trim($match[1]))),
            'body' => $match[2],
        ], $matches);
    }

    /**
     * その値の data-cd-theme を付けた要素に当たる規則の宣言（後の規則が勝つ）。:root だけの規則は含めない。
     *
     * @return array<string, string>
     */
    private function declarationsFor(string $key): array
    {
        $declarations = [];
        $matched = false;

        foreach ($this->rules() as $rule) {
            foreach ($rule['selectors'] as $selector) {
                if ($selector === "[data-cd-theme='{$key}']") {
                    $matched = true;
                }

                if ($selector === "[data-cd-theme='{$key}']"
                    || (preg_match("/^\\[data-cd-theme\\^='([^']+)'\\]$/", $selector, $prefix) === 1 && str_starts_with($key, $prefix[1]))) {
                    $declarations = [...$declarations, ...$this->declarationsOf($rule['body'])];
                    break;
                }
            }
        }

        $this->assertTrue($matched, "clear-dawn-theme.css に [data-cd-theme='{$key}'] のブロックがない");

        return $declarations;
    }

    /**
     * @return array<string, string>
     */
    private function declarationsOf(string $body): array
    {
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/s', $body, $matches, PREG_SET_ORDER);
        $declarations = [];

        foreach ($matches as $match) {
            $declarations[$match[1]] = (string) preg_replace('/\s+/', ' ', trim($match[2]));
        }

        return $declarations;
    }
}
