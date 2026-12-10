import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import { mergeButtonClasses } from '../../resources/js/lib/buttonClasses.mjs';

const root = resolve(fileURLToPath(new URL('../../', import.meta.url)));
const source = (path) => readFileSync(resolve(root, path), 'utf8');

const themedDefault =
    'bg-primary bg-(image:--cd-theme-accent-image) text-primary-foreground hover:bg-(color:--cd-theme-accent-hover) hover:bg-(image:--cd-theme-accent-image-hover)';

describe('mergeButtonClasses', () => {
    it('keeps the theme gradient on a default button', () => {
        const classes = mergeButtonClasses(themedDefault, 'w-full').split(' ');

        assert.ok(classes.includes('bg-primary'));
        assert.ok(classes.includes('bg-(image:--cd-theme-accent-image)'));
        assert.ok(
            classes.includes('hover:bg-(image:--cd-theme-accent-image-hover)'),
        );
        assert.ok(classes.includes('w-full'));
    });

    it('drops the theme gradient when the caller sets its own background colour', () => {
        // Kioku / Yoyu のボタンは自分の色を持つ。和モダンのグラデーションで覆わない。
        const classes = mergeButtonClasses(
            themedDefault,
            'bg-os-kioku hover:bg-os-kioku/90',
        ).split(' ');

        assert.ok(classes.includes('bg-os-kioku'));
        assert.ok(!classes.includes('bg-(image:--cd-theme-accent-image)'));
        assert.ok(!classes.includes('bg-primary'));
        assert.ok(
            !classes.includes('hover:bg-(image:--cd-theme-accent-image-hover)'),
        );
    });
});

describe('default button follows the theme', () => {
    it('layers the theme gradient over the accent colour', () => {
        const variants = source('resources/js/components/ui/button/index.ts');
        const defaultVariant = variants.match(/default:\s*"([^"]*)"/)[1];
        assert.match(
            defaultVariant,
            /^bg-primary bg-\(image:--cd-theme-accent-image\) text-primary-foreground /,
        );
        // 押した時は塗りを濃くし、文字は白のまま（塗りと同じ色の文字にして読めなくならないように）。
        assert.match(
            defaultVariant,
            /hover:bg-\(color:--cd-theme-accent-hover\) hover:bg-\(image:--cd-theme-accent-image-hover\)/,
        );
        assert.doesNotMatch(defaultVariant, /hover:text-/);
        assert.match(
            source('resources/js/components/ui/button/Button.vue'),
            /mergeButtonClasses\(buttonVariants\(\{ variant, size \}\), props\.class\)/,
        );

        const theme = source('resources/css/clear-dawn-theme.css');
        // スタンダードは単色、和モダンはグラデーション（大きなボタンと同じ塗り）。
        assert.match(theme, /--cd-theme-accent-image: none;/);
        assert.match(theme, /--cd-theme-accent-image-hover: none;/);
        assert.match(
            theme,
            /\[data-cd-theme='wa'\] \{[^}]*--cd-theme-accent-image: linear-gradient\(135deg, #7a73b8 0%, #565090 100%\);\s*--cd-theme-accent-fill: var\(--cd-theme-accent-image\);/,
        );
    });
});
