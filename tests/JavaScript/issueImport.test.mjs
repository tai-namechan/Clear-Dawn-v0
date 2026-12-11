import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

describe('issue import screen', () => {
    it('hands the bundled example and the issue format to the AI instructions', () => {
        const instructions = read(
            'resources/js/lib/issueImportInstructions.ts',
        );

        assert.match(instructions, /example\.trim\(\)/);
        assert.match(instructions, /"format": "clear-dawn-issues"/);
        // 推測で埋めない・カテゴリーを足さない（docs/product/issue-import.md）。
        assert.match(instructions, /推測で埋めない/);
    });

    it('sends only the input used last and asks the AI about the issue file', () => {
        const page = read('resources/js/pages/Issues/Import.vue');

        assert.match(page, /loadForm\.content = '';/);
        assert.match(page, /loadForm\.file = null;/);
        assert.match(
            page,
            /fixRequestForAi\(props\.importErrors, '課題のファイル'\)/,
        );
    });
});
