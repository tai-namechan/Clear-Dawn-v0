<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Prove OS / Clear Dawn sidebar spacing contracts that prevent
 * background-art text overlap and header cramping regressions.
 */
class SidebarSpacingContractTest extends TestCase
{
    public function test_os_sidebar_reserves_space_above_nav_and_keeps_scroll(): void
    {
        $source = $this->componentSource('resources/js/components/os/OsSidebar.vue');

        $this->assertStringContainsString(
            'min-h-48',
            $source,
            'OS sidebar header must reserve brand/tagline space in the background art',
        );
        $this->assertStringContainsString(
            'mt-14',
            $source,
            'OS sidebar nav must sit below the brand band without using the pre-regression mt-8',
        );
        $this->assertStringNotContainsString(
            'mt-8 flex flex-col items-center gap-3',
            $source,
            'Regression guard: mt-8 re-collides with baked-in sidebar art text',
        );
        $this->assertStringContainsString(
            'overflow-y-auto',
            $source,
            'OS sidebar content must remain scrollable so the last nav item stays reachable',
        );
        $this->assertStringContainsString(
            'min-h-12',
            $source,
            'OS sidebar footer should stay compact to avoid pushing お金 off-screen',
        );
    }

    public function test_clear_dawn_header_keeps_breathing_room_beside_title(): void
    {
        $source = $this->componentSource('resources/js/components/AppSidebarHeader.vue');

        $this->assertStringContainsString(
            'flex min-w-0 flex-1 items-center gap-2 md:gap-4',
            $source,
            'Mobile header keeps trigger+switcher tight; desktop restores title breathing room',
        );
        $this->assertStringNotContainsString(
            'SidebarTrigger class="-ml-1',
            $source,
            'Negative trigger margin pulls Clear Dawn title too close to the toggle',
        );
        $this->assertStringContainsString(
            'cd-app-header',
            $source,
            'Clear Dawn header must use the shared chrome class',
        );
        $this->assertStringContainsString(
            'sticky top-0 z-30',
            $source,
            'Mobile header stays pinned while AppContent scrolls',
        );
        $this->assertStringContainsString(
            'md:static',
            $source,
            'Desktop header returns to normal document flow',
        );
        $this->assertStringContainsString(
            'cd-app-header-title hidden',
            $source,
            'System name is hidden on mobile so only the product switcher sits beside the sidebar trigger',
        );
        $this->assertStringContainsString(
            'md:block',
            $source,
            'System name returns on md+ beside the product switcher',
        );
        $this->assertStringNotContainsString(
            'max-md:bg-primary',
            $source,
            'Mobile header no longer uses solid primary purple chrome',
        );
        $this->assertStringNotContainsString(
            'max-md:text-primary-foreground',
            $source,
            'Mobile Clear Dawn header title/trigger stay on shared chrome tokens',
        );
    }

    public function test_clear_dawn_sidebar_keeps_top_breathing_room(): void
    {
        // 項目の見た目は CdSidebarNavLink（主な行き先と設定で共通）にある。
        $source = $this->componentSource('resources/js/components/AppSidebar.vue')
            .$this->componentSource('resources/js/components/CdSidebarNavLink.vue');

        $this->assertStringContainsString(
            'cd-sidebar-nav-link',
            $source,
            'Nav links use shared active/hover chrome classes',
        );
        $this->assertStringContainsString(
            ':stroke-width="2.2"',
            $source,
            'Nav icons use a heavier stroke for readability on the dawn sidebar',
        );
        $this->assertStringContainsString(
            'font-title text-xs font-semibold',
            $source,
            'Nav labels use the theme title font with semibold weight for clarity',
        );
        $this->assertStringContainsString(
            'cd-sidebar-decor',
            $source,
            'Sidebar decorations stay but are toned via shared opacity',
        );
        $this->assertStringContainsString(
            'mx-auto mt-8 flex items-baseline',
            $source,
            'CD logo needs top margin so the brand is not flush to the viewport edge',
        );
        $this->assertStringContainsString(
            'mt-3 font-wordmark text-[0.7rem]',
            $source,
            'Clear Dawn wordmark needs space under the CD monogram',
        );
        $this->assertStringContainsString(
            'justify-center overflow-visible landscape-compact:justify-start',
            $source,
            'Tall desktops should vertically center the nav block instead of packing it under the logo',
        );
        $this->assertStringContainsString(
            'gap-5 group-data-[collapsible=icon]:mt-8',
            $source,
            'Desktop nav item gaps need room so the cluster does not look crushed',
        );
        $this->assertStringContainsString(
            'landscape-compact:mt-10 landscape-compact:gap-2',
            $source,
            'iPad landscape compact mode must keep usable brand-to-nav breathing room',
        );
        $this->assertStringNotContainsString(
            'cd-mask-violin',
            $source,
            'Sidebar violin decoration is retired',
        );
        $this->assertStringNotContainsString(
            'mt-24 flex flex-col items-center gap-3',
            $source,
            'Regression guard: previous desktop top pack felt cramped on tall laptops',
        );
        $this->assertStringNotContainsString(
            'landscape-compact:mt-6 landscape-compact:gap-1.5',
            $source,
            'Regression guard: previous iPad compact packing crushed the top of the sidebar',
        );
    }

    public function test_clear_dawn_sidebar_css_covers_teleported_mobile_sheet(): void
    {
        $source = $this->componentSource('resources/css/app.css');

        $this->assertStringContainsString(
            "[data-sidebar='sidebar'][data-mobile='true']:has(.cd-sidebar-panel)",
            $source,
            'CD sidebar chrome must target the teleported mobile SheetContent',
        );
        $this->assertStringContainsString(
            'background: var(--cd-theme-sidebar-bg);',
            $source,
            'Sidebar surface comes from the theme tokens',
        );
        $this->assertStringContainsString(
            '--cd-header-bg: var(--cd-theme-header-bg);',
            $source,
            'Header surface comes from the theme tokens',
        );

        // スマホの引き出しは body 直下に描かれるので、サイドバーの部品は .cd-sidebar の中に限らない。
        $this->assertStringNotContainsString('.cd-sidebar .cd-sidebar-decor', $source);
        $this->assertStringNotContainsString('.cd-sidebar .cd-sidebar-nav-link', $source);
        $this->assertStringContainsString('.cd-sidebar-decor {', $source);

        // PC（768px 以上）のヘッダーは薄い色に切り替える。
        $this->assertMatchesRegularExpression('/@media \(min-width: 768px\) \{\s*\.cd-app-header \{\s*--cd-header-bg: var\(--cd-theme-header-bg-pc\);/', $source);

        // サイドバーとヘッダーは主な色で塗るので、キーボードの選択枠は主な色にしない（地と同じ色になって見えない）。
        $this->assertMatchesRegularExpression('/\.cd-sidebar-nav-link:focus-visible \{\s*outline: 2px solid var\(--cd-theme-sidebar-ink\);/', $source);
        $this->assertMatchesRegularExpression("/\[data-test='header-user-menu-button'\]:focus-visible \{\s*outline: 2px solid var\(--cd-header-text\);/", $source);
        $this->assertMatchesRegularExpression("/\[data-sidebar='trigger'\]:focus-visible \{\s*outline: 2px solid var\(--cd-header-text\);/", $source);

        $theme = $this->componentSource('resources/css/clear-dawn-theme.css');
        $this->assertStringContainsString(
            '--cd-theme-sidebar-bg: #0878da;',
            $theme,
            'Standard theme paints the sidebar in its blue',
        );
        $this->assertStringContainsString(
            '--cd-theme-header-bg: #0878da;',
            $theme,
            'Standard theme paints the header in the same blue as the sidebar',
        );
        $this->assertStringContainsString(
            'hsl(255 24% 76%) 100%',
            $theme,
            'Elegant theme keeps the original dawn gradient ending in pale lavender',
        );
        $this->assertStringNotContainsString(
            '--cd-header-text: var(--cd-sidebar-text)',
            $source,
            'The header takes its own header tokens on phones and desktop alike',
        );
        $this->assertStringContainsString(
            '.cd-app-header',
            $source,
            'Header chrome must live in shared CSS',
        );
        $this->assertStringContainsString(
            'background-color: var(--cd-theme-card)',
            $source,
            'Shared cd-panel cards use the theme card colour',
        );
    }

    #[DataProvider('requiredComponentPaths')]
    public function test_spacing_contract_targets_exist(string $relativePath): void
    {
        $absolute = base_path($relativePath);

        $this->assertFileExists($absolute);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function requiredComponentPaths(): array
    {
        return [
            'os sidebar' => ['resources/js/components/os/OsSidebar.vue'],
            'clear dawn header' => ['resources/js/components/AppSidebarHeader.vue'],
            'clear dawn sidebar' => ['resources/js/components/AppSidebar.vue'],
            'clear dawn sidebar css' => ['resources/css/app.css'],
        ];
    }

    private function componentSource(string $relativePath): string
    {
        $absolute = base_path($relativePath);
        $this->assertFileExists($absolute);

        $contents = file_get_contents($absolute);
        $this->assertNotFalse($contents);

        return $contents;
    }
}
