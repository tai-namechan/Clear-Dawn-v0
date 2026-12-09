import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    applyModelModifiers,
    osControlClass,
} from '../../resources/js/lib/osControl.mjs';

const root = fileURLToPath(new URL('../../resources/js', import.meta.url));

describe('osControlClass', () => {
    it('shares the frame and text look across sizes and tones', () => {
        for (const size of ['md', 'sm']) {
            for (const tone of ['yoyu', 'kioku']) {
                const cls = osControlClass(size, tone);
                assert.match(cls, /\bborder-os-line\b/);
                assert.match(cls, /\btext-os-ink\b/);
                assert.match(cls, /\bfocus-visible:ring-2\b/);
            }
        }
    });

    it('picks padding by size and the focus ring by product', () => {
        assert.match(osControlClass('md', 'yoyu'), /\bpx-3 py-2\b/);
        assert.match(osControlClass('sm', 'yoyu'), /\bpx-2 py-1\.5\b/);
        assert.match(osControlClass('md', 'kioku'), /ring-os-kioku\/35/);
        assert.match(osControlClass('md', 'yoyu'), /ring-os-yoyu\/40/);
    });
});

describe('applyModelModifiers', () => {
    it('keeps the raw string without modifiers', () => {
        assert.equal(applyModelModifiers(' 12 ', {}), ' 12 ');
    });

    it('converts numbers like a native v-model.number and keeps non-numbers', () => {
        assert.equal(applyModelModifiers('12.5', { number: true }), 12.5);
        assert.equal(applyModelModifiers('', { number: true }), '');
        assert.equal(applyModelModifiers('abc', { number: true }), 'abc');
    });

    it('trims before converting', () => {
        assert.equal(applyModelModifiers('  x  ', { trim: true }), 'x');
        assert.equal(
            applyModelModifiers(' 7 ', { trim: true, number: true }),
            7,
        );
    });
});

/**
 * OS の見た目（border-os-line）を素の入力要素にコピーせず、components/os/form を使う。
 */
describe('OS form controls are not re-implemented on pages', () => {
    const vueFiles = [];
    const walk = (dir) => {
        for (const name of readdirSync(dir)) {
            const path = join(dir, name);

            if (statSync(path).isDirectory()) {
                if (name !== 'ui' && name !== 'form') {
                    walk(path);
                }
            } else if (name.endsWith('.vue')) {
                vueFiles.push(path);
            }
        }
    };
    walk(root);

    it('has no raw <input>/<select>/<textarea> styled with border-os-line', () => {
        const offenders = [];

        for (const file of vueFiles) {
            const source = readFileSync(file, 'utf8');

            for (const match of source.matchAll(
                /<(input|select|textarea)\b([^>]*?)\/?>/gs,
            )) {
                if (/\bborder-os-line\b/.test(match[2])) {
                    offenders.push(file.slice(root.length + 1));
                }
            }
        }

        assert.deepEqual(offenders, []);
    });
});

/**
 * :value だけを渡して送信時にフォームの値を読む画面（例: ヨユウの設定）で、
 * 入力のたびに初期値へ戻らないよう、部品は自分の中に値を持たない。
 */
describe('OS form controls keep no internal value', () => {
    for (const name of ['OsInput', 'OsSelect', 'OsTextarea']) {
        it(`${name} binds value only when v-model is used`, () => {
            const source = readFileSync(
                join(root, 'components/os/form', `${name}.vue`),
                'utf8',
            );
            assert.doesNotMatch(source, /defineModel/);
            assert.match(source, /props\.modelValue === undefined \? \{\}/);
        });
    }
});
