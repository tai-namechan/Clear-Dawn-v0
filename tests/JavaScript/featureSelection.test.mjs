import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import { clearDawnNavItems } from '../../resources/js/lib/clearDawnNavigation.mjs';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const exists = (path) => existsSync(new URL(`../../${path}`, import.meta.url));

describe('feature selection screens', () => {
    it('has a screen preview for every feature', () => {
        // 初回の選択画面は、各機能の画面の縮小を見て選ぶ（docs/product/feature-selection.md）。
        for (const item of clearDawnNavItems) {
            const image = `public/images/onboarding/feature-${item.key}.webp`;
            assert.ok(exists(image), image);
        }
    });

    it('shows previews on the first run and the plain list in settings', () => {
        assert.match(
            read('resources/js/pages/onboarding/Features.vue'),
            /<FeatureChecklist[^>]*variant="preview"/,
        );
        assert.doesNotMatch(
            read('resources/js/pages/settings/Features.vue'),
            /<FeatureChecklist[^>]*variant=/,
        );
        assert.match(
            read('resources/js/components/FeatureChecklist.vue'),
            /\/images\/onboarding\/feature-\$\{feature\.value\}\.webp/,
        );
    });
});
