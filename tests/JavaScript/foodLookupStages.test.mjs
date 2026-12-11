import assert from 'node:assert/strict';
import { describe, test } from 'node:test';
import {
    describeFoodLookup,
    formatElapsed,
    isFoodLookupStalled,
    FOOD_LOOKUP_STALL_SECONDS,
} from '../../resources/js/lib/foodLookupStages.mjs';

const states = (view) => view.steps.map((step) => `${step.key}:${step.state}`);

describe('describeFoodLookup', () => {
    test('stage が無いあいだは順番待ちが「いま」で、1 / 4', () => {
        const view = describeFoodLookup('label', null);
        assert.deepEqual(states(view), [
            'queued:current',
            'reading_image:todo',
            'asking_ai:todo',
            'checking:todo',
        ]);
        assert.equal(view.title, '成分表を読み取っています');
        assert.equal(view.subtitle, '順番を待っています');
        assert.deepEqual([view.position, view.total], [1, 4]);
    });

    test('済みは「〜ました」、いまは「〜ています」、これからは短い名前', () => {
        const view = describeFoodLookup('photo', 'asking_ai');
        assert.deepEqual(
            view.steps.map((step) => step.label),
            [
                '受け付けました',
                '写真を読み込みました',
                'AI が料理と量を推定しています',
                '数値を確かめる',
            ],
        );
        assert.deepEqual([view.position, view.total, view.percent], [3, 4, 63]);
    });

    test('写真のお店の照合は、その段階になったときだけ行を足す', () => {
        assert.equal(describeFoodLookup('photo', 'checking').steps.length, 4);
        const reached = describeFoodLookup('photo', 'searching_database');
        assert.deepEqual(states(reached), [
            'queued:done',
            'reading_image:done',
            'asking_ai:done',
            'checking:done',
            'searching_database:current',
        ]);
        assert.deepEqual([reached.position, reached.total], [5, 5]);
    });

    test('外食メニューは栄養成分表を先に調べる', () => {
        assert.deepEqual(
            states(describeFoodLookup('menu', 'searching_database')),
            [
                'queued:done',
                'searching_database:current',
                'asking_ai:todo',
                'checking:todo',
            ],
        );
    });

    test('知らない段階は、処理が始まったものとして扱う', () => {
        assert.deepEqual(states(describeFoodLookup('barcode', 'unknown')), [
            'queued:done',
            'searching_database:current',
        ]);
    });
});

describe('isFoodLookupStalled', () => {
    test('順番待ちが長いときだけ止まっている疑い', () => {
        assert.equal(
            isFoodLookupStalled(null, FOOD_LOOKUP_STALL_SECONDS),
            true,
        );
        assert.equal(
            isFoodLookupStalled(null, FOOD_LOOKUP_STALL_SECONDS - 1),
            false,
        );
        assert.equal(isFoodLookupStalled('asking_ai', 999), false);
        assert.equal(isFoodLookupStalled(null, null), false);
    });
});

describe('formatElapsed', () => {
    test('秒と分', () => {
        assert.equal(formatElapsed(8.7), '8 秒');
        assert.equal(formatElapsed(60), '1 分');
        assert.equal(formatElapsed(65), '1 分 5 秒');
    });
});
