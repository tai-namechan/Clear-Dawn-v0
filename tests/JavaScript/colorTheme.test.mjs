import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    applyColorTheme,
    colorThemeKey,
    resolveColorTheme,
} from '../../resources/js/lib/colorTheme.mjs';

describe('resolveColorTheme', () => {
    it('keeps a chosen theme and falls back to standard when empty', () => {
        assert.equal(resolveColorTheme('wa'), 'wa');
        assert.equal(resolveColorTheme('standard'), 'standard');
        assert.equal(resolveColorTheme(''), 'standard');
        assert.equal(resolveColorTheme(null), 'standard');
        assert.equal(resolveColorTheme(undefined), 'standard');
    });
});

describe('applyColorTheme', () => {
    it('sets data-cd-theme on the root and returns the applied theme', () => {
        const root = { dataset: {} };

        assert.equal(applyColorTheme(root, 'wa'), 'wa');
        assert.equal(root.dataset.cdTheme, 'wa');

        // ログアウトなどで利用者がいなくなったらスタンダードに戻す。
        assert.equal(applyColorTheme(root, undefined), 'standard');
        assert.equal(root.dataset.cdTheme, 'standard');
    });

    it('does not rewrite the attribute when the theme is unchanged', () => {
        let writes = 0;
        const dataset = {};
        Object.defineProperty(dataset, 'cdTheme', {
            get: () => 'wa',
            set: () => {
                writes += 1;
            },
        });

        applyColorTheme({ dataset }, 'wa');
        assert.equal(writes, 0);
    });
});

describe('colorThemeKey', () => {
    // App\Enums\AppTheme::colorThemeKey() と同じ決め方（保存を待たずに当てるため）。
    it('splits seasonal by season and sports by sport', () => {
        const base = { season: 'auto', sport: 'baseball' };

        assert.equal(
            colorThemeKey({ ...base, theme: 'standard' }, 'winter'),
            'standard',
        );
        assert.equal(
            colorThemeKey({ ...base, theme: 'elegant' }, 'winter'),
            'elegant',
        );
        assert.equal(
            colorThemeKey({ ...base, theme: 'seasonal' }, 'winter'),
            'season-winter',
        );
        assert.equal(
            colorThemeKey(
                { ...base, theme: 'seasonal', season: 'spring' },
                'winter',
            ),
            'season-spring',
        );
        assert.equal(
            colorThemeKey({ ...base, theme: 'sports' }, 'winter'),
            'sports-baseball',
        );
        assert.equal(
            colorThemeKey(
                { ...base, theme: 'sports', sport: 'soccer' },
                'winter',
            ),
            'sports-soccer',
        );
    });
});

describe('theme wiring', () => {
    const root = resolve(fileURLToPath(new URL('../../', import.meta.url)));
    const source = (path) => readFileSync(resolve(root, path), 'utf8');

    it('follows fresh server pages but not history restores', () => {
        // 戻る・進むで復元したページの props は保存前の古いテーマのことがある。
        // Inertia の success は履歴の復元では発火しない。
        const wiring = source('resources/js/composables/useColorTheme.ts');
        assert.match(wiring, /router\.on\('success'/);
        assert.match(wiring, /auth\?\.user\?\.colorTheme/);
        assert.doesNotMatch(wiring, /router\.on\('navigate'/);
    });

    it('rolls the selection back on every kind of failed save', () => {
        const page = source('resources/js/pages/settings/Appearance.vue');
        assert.match(page, /onError: rollback/);
        assert.match(
            page,
            /onNetworkError: \(\) => \{\s*rollback\(\);\s*return false;/,
        );
        assert.match(
            page,
            /onHttpException: \(\) => \{\s*rollback\(\);\s*return false;/,
        );
        // 選択はまとめて送る（打ち切られた前の保存の季節・競技を落とさない）。
        assert.match(
            page,
            /router\.patch\(\s*AppearanceController\.update\.url\(\),\s*\{ \.\.\.next \},/,
        );
        // 保存できたら、保存前のテーマが入った先読みのページを捨てる。
        assert.match(page, /onSuccess: \(\) => \{[^}]*router\.flushAll\(\);/);
    });
});
