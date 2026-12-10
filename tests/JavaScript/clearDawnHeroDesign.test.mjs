import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = resolve(fileURLToPath(new URL('../../', import.meta.url)));
const source = (path) => readFileSync(resolve(root, path), 'utf8');

test('hero artwork and design tokens are available', () => {
    for (const file of [
        'public/images/decorations/cd-hero-dawn.svg',
        'public/images/decorations/cd-hero-halo.svg',
        'public/images/decorations/cd-hero-stars.svg',
        'docs/clear-dawn-hero-design-guidelines.md',
    ]) {
        assert.equal(existsSync(resolve(root, file)), true, file);
    }

    assert.match(source('resources/css/app.css'), /clear-dawn-hero\.css/);
    assert.match(source('resources/css/clear-dawn-hero.css'), /\.cd-clear-app/);
});

test('Clear Dawn layout scopes its style and navigation to its own shell', () => {
    const app = source('resources/js/layouts/app/AppSidebarLayout.vue');
    assert.match(app, /cd-clear-app/);
    assert.match(app, /CdMobileNav/);
    const resolver = source('resources/js/app.ts');
    assert.match(
        resolver,
        /name\.startsWith\('Yoyu\/'\) \|\| name\.startsWith\('Kioku\/'\)/,
    );
    assert.match(resolver, /return OsShellLayout/);
});

test('primary Clear Dawn pages use the hero design', () => {
    const directHero = [
        'Goals/Index',
        'Goals/Show',
        'History/Index',
        'LifeAreas/Index',
        'Meals/Foods',
        'Plans/Show',
        'Programs/Index',
        'Programs/Roadmap',
        'Programs/Show',
        'Records/Show',
        'Records/Strength',
        'RoutineItems/Index',
        'RoutineItems/Show',
        'Routines/Show',
        'Sessions/Show',
        'Videos/Index',
    ];

    for (const page of directHero) {
        assert.match(
            source('resources/js/pages/' + page + '.vue'),
            /<PageSectionCard hero>/,
            page,
        );
    }

    for (const page of [
        'Records/Index',
        'Records/Condition',
        'Meals/Index',
        'Routines/Index',
    ]) {
        assert.match(
            source('resources/js/pages/' + page + '.vue'),
            /<PageTabShell/,
            page,
        );
    }

    assert.match(
        source('resources/js/pages/Dashboard.vue'),
        /class="cd-hero-banner cd-home-hero/,
    );
});

test('the standard theme is the default and the wa-modern theme keeps the washi look', () => {
    const theme = source('resources/css/clear-dawn-theme.css');
    // スタンダード（白・青）は :root の既定値。設定のプレビュー用に属性でも選べる。
    const standard = /:root,\s*\[data-cd-theme='standard'\] \{[^}]*/;
    assert.match(
        theme,
        new RegExp(`${standard.source}--cd-theme-accent: #0878da;`),
    );
    assert.match(
        theme,
        new RegExp(`${standard.source}--cd-theme-bg: #f5f6f8;`),
    );
    assert.match(
        theme,
        new RegExp(`${standard.source}--cd-theme-card: #ffffff;`),
    );
    assert.match(
        theme,
        new RegExp(`${standard.source}--cd-theme-ink: #20242b;`),
    );
    // 和モダンは同じトークンを上書きする（以前の Clear Dawn の見た目）。
    // :root に限らないので、プレビューの要素に付けてもその中だけ和モダンになる。
    assert.match(
        theme,
        /\n\[data-cd-theme='wa'\] \{[^}]*--cd-theme-accent: #6f68ad;/,
    );
    // 意味を持つ色はテーマで変えない。
    assert.doesNotMatch(
        theme.slice(theme.indexOf("\n[data-cd-theme='wa']")),
        /--cd-sem-/,
    );

    const app = source('resources/css/app.css');
    assert.match(app, /@import '\.\/clear-dawn-theme\.css';/);
    assert.match(app, /--primary: var\(--cd-theme-accent\);/);
    assert.match(app, /--background: var\(--cd-theme-bg\);/);
});

test('every theme has a phone and a desktop background', () => {
    for (const name of ['standard']) {
        for (const size of ['sp', 'pc']) {
            const file = `public/images/backgrounds/themes/cd-theme-${name}-${size}.webp`;
            assert.equal(existsSync(resolve(root, file)), true, file);
        }
    }

    const theme = source('resources/css/clear-dawn-theme.css');
    assert.match(
        theme,
        /--cd-theme-bg-image-sp: url\('\/images\/backgrounds\/themes\/cd-theme-standard-sp\.webp'\);/,
    );

    // アプリの地はスマホでは縦長、768px 以上では横長の画像を敷く。
    const css = source('resources/css/clear-dawn-hero.css');
    assert.match(
        css,
        /\.cd-clear-app\.cd-wa-bg \{[^}]*background-image: var\(--cd-theme-bg-image-sp\);/,
    );
    assert.match(
        css,
        /@media \(min-width: 768px\) \{\s*\.cd-clear-app\.cd-wa-bg \{\s*background-image: var\(--cd-theme-bg-image-pc\);/,
    );
    // 食事は記録が主役なので、どのテーマでも無地（画像の規則より後ろで打ち消す）。
    assert.ok(
        css.indexOf('.cd-clear-app.cd-wa-plain {') >
            css.indexOf('background-image: var(--cd-theme-bg-image-pc);'),
    );
});

test('every theme paints one background on every screen except meals', () => {
    const app = source('resources/js/layouts/app/AppSidebarLayout.vue');
    assert.match(app, /backgroundScene\(page\.component\)/);
    assert.match(app, /cd-wa-bg cd-wa-\$\{scene\.value\}/);

    // 和モダンも画面ごとの絵ではなく、テーマの背景（cd-theme-japanese-modern）を全画面に敷く。
    const css = source('resources/css/clear-dawn-hero.css');
    assert.doesNotMatch(
        css,
        /:root\[data-cd-theme='wa'\] \.cd-clear-app\.cd-wa-/,
    );
    assert.doesNotMatch(
        css,
        /cd-wa-(today|food|condition|practice|settings)-(sp|pc)\.webp/,
    );
    assert.match(
        source('resources/css/clear-dawn-theme.css'),
        /\[data-cd-theme='wa'\] \{[^}]*--cd-theme-bg-image-sp: url\(\s*'\/images\/backgrounds\/themes\/cd-theme-japanese-modern-sp\.webp'\s*\);/,
    );
    assert.match(
        css,
        /\.cd-hero-heading h1,\s*\.cd-clear-app \.cd-hero-banner h1 \{\s*color: var\(--cd-theme-ink\);\s*font-family: var\(--cd-theme-title-font\)/,
    );
});

test('screen styles take every themed colour from tokens', () => {
    // Apple のボタンは Apple の決まり（黒）なので、テーマに関係なく固定。
    const css = source('resources/css/clear-dawn-hero.css')
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/\.cd-apple-button \{[^}]*\}/, '');
    const literals = css.match(/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/g) ?? [];

    assert.deepEqual(
        literals,
        [],
        'clear-dawn-hero.css must use --cd-theme-* tokens',
    );
});

test('tab-shell pages put hero figures in a white summary card', () => {
    const shell = source('resources/js/components/PageTabShell.vue');
    assert.match(
        shell,
        /class="cd-panel cd-hero-summary">\s*<slot name="hero" \/>/,
    );
    assert.match(shell, /class="cd-hero-stage"/);
});

test('the running-session controls sit above the mobile navigation', () => {
    assert.match(
        source('resources/js/pages/Sessions/Show.vue'),
        /class="cd-session-actionbar/,
    );
    assert.match(
        source('resources/css/clear-dawn-hero.css'),
        /\.cd-session-actionbar \{[^}]*bottom: calc\(4\.6rem \+ env\(safe-area-inset-bottom\)\)/,
    );
});

test('long pages can scroll their last part above the mobile navigation', () => {
    // ページの一番外の h-full は高さが画面に固定され、はみ出した中身には下部ナビ分の余白が付かない。
    // 中身の長さまで伸ばして、いちばん下までスクロールしたときに最後の部分が下部ナビに隠れないようにする。
    const css = source('resources/css/clear-dawn-hero.css');
    assert.match(
        css,
        /\.cd-clear-app > \.h-full \{\s*min-height: min-content;/,
    );
    assert.match(
        css,
        /@media \(max-width: 767px\) \{\s*\.cd-clear-app \{\s*padding-bottom: calc\(4\.5rem \+ env\(safe-area-inset-bottom\)\);/,
    );
});
