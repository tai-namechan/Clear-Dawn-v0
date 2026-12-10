import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    applyColorTheme,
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
