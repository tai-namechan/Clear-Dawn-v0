<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Prove performance chart colours follow the standard theme and meal gaps use null.
 */
class ChartThemeContractTest extends TestCase
{
    public function test_chart_theme_mirrors_the_standard_theme_tokens_without_black(): void
    {
        $source = $this->themeSource();
        $themeCss = strtolower($this->pageSource('resources/css/clear-dawn-theme.css'));

        foreach ([
            'primary' => '#0878DA',
            'secondary' => '#4D8FCB',
            'tertiary' => '#7FA8D6',
            'light' => '#B9CDE4',
            'grid' => '#EEF0F3',
            'axis' => '#D5DBE2',
            'label' => '#5F6672',
        ] as $role => $hex) {
            $this->assertStringContainsString("'{$hex}'", $source, "chartTheme.ts {$role}");
            $this->assertStringContainsString(
                '--cd-theme-chart-'.$role.': '.strtolower($hex).';',
                $themeCss,
                "ECharts colours must match the standard theme's --cd-theme-chart-{$role}",
            );
        }

        $this->assertStringContainsString("primaryArea: 'rgba(8, 120, 218, 0.07)'", $source);
        $this->assertStringContainsString('--cd-theme-chart-area: rgba(8, 120, 218, 0.07);', $themeCss);

        $this->assertStringNotContainsString("'#000000'", $source);
        $this->assertStringNotContainsString("'black'", $source);
    }

    /**
     * ECharts は CSS 変数を読めないため、テーマで変わる色は描画のたびに <html> のトークンから読む。
     * スタンダードの値は読めないときの予備。
     */
    public function test_chart_colours_follow_the_active_theme(): void
    {
        $source = $this->themeSource();

        $this->assertStringContainsString('getComputedStyle(document.documentElement)', $source);

        foreach (['primary', 'secondary', 'tertiary', 'light', 'grid', 'axis', 'label', 'area'] as $role) {
            $this->assertStringContainsString("'--cd-theme-chart-{$role}'", $source);
        }

        foreach (['primary', 'secondary', 'tertiary', 'light', 'grid', 'axis', 'label', 'primaryArea'] as $role) {
            $this->assertStringContainsString("get {$role}(): string", $source);
        }
    }

    public function test_nutrition_series_maps_missing_days_to_null(): void
    {
        $source = $this->themeSource();

        $this->assertStringContainsString('nutritionSeriesByDate', $source);
        $this->assertStringContainsString('return point ? Number(point[key]) : null', $source);
        $this->assertStringContainsString('connectNulls: true', $source);
        $this->assertStringNotContainsString(
            'connectNulls: false',
            $source,
            'Recorded points must stay connected so kcal trends remain visible across gaps',
        );
    }

    public function test_pfc_hex_matches_semantic_tokens(): void
    {
        $source = $this->pageSource('resources/js/lib/pfcColors.ts');

        $this->assertStringContainsString("'#3F9A70'", $source);
        $this->assertStringContainsString("'#D58A38'", $source);
        $this->assertStringContainsString("'#3B82C4'", $source);
    }

    public function test_css_defines_performance_icon_and_chart_tokens(): void
    {
        $source = $this->pageSource('resources/css/app.css');

        foreach ([
            '--cd-icon-primary',
            '--cd-icon-bg',
            '--cd-chart-primary',
            '--cd-chart-grid',
            '--cd-chart-axis',
            '--cd-protein',
            '--cd-fat',
            '--cd-carbs',
        ] as $token) {
            $this->assertStringContainsString($token, $source);
        }
    }

    private function themeSource(): string
    {
        return $this->pageSource('resources/js/lib/chartTheme.ts');
    }

    private function pageSource(string $relative): string
    {
        $absolute = base_path($relative);
        $this->assertFileExists($absolute);

        $contents = file_get_contents($absolute);
        $this->assertNotFalse($contents);

        return $contents;
    }
}
