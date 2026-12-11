import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

describe('plan import screen', () => {
    it('hands the bundled example to the AI instructions', () => {
        // 例はサーバーが resources/plan-import/example.json を渡し、説明文にそのまま入れる（仕様と食い違わない）。
        const instructions = read('resources/js/lib/planImportInstructions.ts');
        assert.match(instructions, /example\.trim\(\)/);
        assert.match(instructions, /"format": "clear-dawn-plan"/);
    });

    it('re-syncs the register form when a new preview arrives', () => {
        // 読み込み → プレビューは同じ画面で props だけが変わる。古い token で登録しないように合わせ直す。
        const page = read('resources/js/pages/Programs/Import.vue');
        assert.match(page, /watch\(\s*\(\) => props\.token,/);
        assert.match(page, /storeForm\.token = token \?\? ''/);
        // 種目の選択と「保存されない項目」の確認も、新しいプレビューの既定に戻す。
        assert.match(
            page,
            /storeForm\.items = initialItemChoices\(props\.summary\)/,
        );
        assert.match(page, /storeForm\.accept_ignored = false/);
    });

    it('sends only the input used last (file or pasted text)', () => {
        const page = read('resources/js/pages/Programs/Import.vue');
        assert.match(page, /loadForm\.content = '';/);
        assert.match(page, /loadForm\.file = null;/);
    });

    it('lists problems above the form so they are seen first', () => {
        const page = read('resources/js/pages/Programs/Import.vue');
        assert.ok(
            page.indexOf('planErrors.length > 0') <
                page.indexOf('1. AI に計画を作ってもらう'),
        );
    });
});
