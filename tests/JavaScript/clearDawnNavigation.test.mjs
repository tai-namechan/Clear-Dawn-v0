import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import {
    clearDawnNavItems,
    clearDawnSettingsNavItem,
    isNavPathActive,
    navItemsFor,
} from '../../resources/js/lib/clearDawnNavigation.mjs';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

function activeKey(path) {
    return (
        clearDawnNavItems.find((item) => isNavPathActive(item.paths, path))
            ?.key ?? null
    );
}

describe('clearDawnNavItems', () => {
    it('lists the five main destinations in a fixed order', () => {
        assert.deepEqual(
            clearDawnNavItems.map((item) => item.label),
            ['マトリクス', '課題管理', '実行・練習', '食事', 'コンディション'],
        );
        // 下部ナビは幅が狭いので短い名前にする。
        assert.deepEqual(
            clearDawnNavItems.map((item) => item.mobileLabel ?? item.label),
            ['マトリクス', '課題', '実行・練習', '食事', '体調'],
        );
        assert.deepEqual(
            clearDawnNavItems.map((item) => item.href),
            ['/dashboard', '/issues', '/routines', '/meals', '/records'],
        );
        // マトリクスの key は以前の「今日」のまま（保存済みの選択を変えない）。
        assert.equal(clearDawnNavItems[0].key, 'today');
    });

    it('keeps settings out of the main destinations', () => {
        assert.ok(!clearDawnNavItems.some((item) => item.key === 'settings'));
        assert.equal(clearDawnSettingsNavItem.href, '/settings/profile');
        assert.ok(
            isNavPathActive(
                clearDawnSettingsNavItem.paths,
                '/settings/appearance',
            ),
        );
    });

    it('does not put goals or videos in the navigation itself', () => {
        const hrefs = clearDawnNavItems.map((item) => item.href);

        assert.ok(!hrefs.includes('/goals'));
        assert.ok(!hrefs.includes('/videos'));
    });

    it('marks practice active on routines, history, goals and videos pages', () => {
        assert.equal(activeKey('/goals'), 'practice');
        assert.equal(activeKey('/goals/01J000/edit'), 'practice');
        assert.equal(activeKey('/videos?page=2'), 'practice');
        assert.equal(activeKey('/programs/1'), 'practice');
        assert.equal(activeKey('/history'), 'practice');
    });

    it('matches each destination by path prefix only', () => {
        assert.equal(activeKey('/dashboard'), 'today');
        assert.equal(activeKey('/life-areas'), 'today');
        assert.equal(activeKey('/records/weight'), 'condition');
        assert.equal(activeKey('/meals?date=2026-11-22'), 'meals');
        assert.equal(activeKey('/issues/01J000'), 'issues');
        assert.equal(activeKey('/settings/password'), null);
        assert.equal(activeKey('/mealsx'), null);
    });
});

describe('navItemsFor', () => {
    it('keeps only the chosen features in the fixed order', () => {
        assert.deepEqual(
            navItemsFor(['practice', 'today']).map((item) => item.key),
            ['today', 'practice'],
        );
    });

    it('shows every destination when nothing is chosen yet', () => {
        assert.equal(navItemsFor(undefined).length, 5);
        assert.equal(navItemsFor([]).length, 5);
    });
});

describe('navigation wiring', () => {
    it('sidebar and mobile nav both read the shared definition', () => {
        const sidebar = read('resources/js/components/AppSidebar.vue');
        assert.match(sidebar, /clearDawnNavigation/);
        // 設定はサイドバーの下に分けて置き、下部ナビには置かない。
        assert.match(
            sidebar,
            /<SidebarFooter[\s\S]*<CdSidebarNavLink :item="settingsItem" \/>[\s\S]*<\/SidebarFooter>/,
        );
        assert.match(
            sidebar,
            /navItemsFor\(page\.props\.auth\.user\?\.features\)/,
        );
        const mobile = read('resources/js/components/CdMobileNav.vue');
        assert.match(mobile, /clearDawnNavigation/);
        assert.match(
            mobile,
            /navItemsFor\(page\.props\.auth\.user\?\.features\)/,
        );
        assert.doesNotMatch(mobile, /settings/i);
    });

    it('the condition hub is titled like its navigation item', () => {
        const hub = read('resources/js/pages/Records/Index.vue');
        const condition = clearDawnNavItems.find(
            (item) => item.key === 'condition',
        );

        assert.match(hub, new RegExp(`<Head title="${condition.label}" />`));
        assert.match(hub, new RegExp(`title="${condition.label}"`));
        assert.doesNotMatch(hub, /パフォーマンス管理/);
    });

    it('routines page links to goals and videos', () => {
        const page = read('resources/js/pages/Routines/Index.vue');

        assert.match(page, /href="\/goals"/);
        assert.match(page, /href="\/videos"/);
    });
});
