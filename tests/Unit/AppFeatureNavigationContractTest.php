<?php

namespace Tests\Unit;

use App\Enums\AppFeature;
use Tests\TestCase;

/**
 * 選べる機能とナビの主な行き先が一対一で、順番と行き先も同じであることを確かめる（docs/product/feature-selection.md）。
 */
class AppFeatureNavigationContractTest extends TestCase
{
    public function test_features_match_the_navigation_items(): void
    {
        $source = (string) file_get_contents(resource_path('js/lib/clearDawnNavigation.mjs'));
        $mainItems = substr($source, 0, (int) strpos($source, 'clearDawnSettingsNavItem'));

        preg_match_all("/key: '([a-z]+)',\\s*label: '[^']+',\\s*(?:mobileLabel: '[^']+',\\s*)?href: '([^']+)'/", $mainItems, $matches, PREG_SET_ORDER);

        $this->assertSame(
            array_map(fn (AppFeature $feature): array => [$feature->value, $feature->path()], AppFeature::cases()),
            array_map(fn (array $match): array => [$match[1], $match[2]], $matches),
        );
    }
}
