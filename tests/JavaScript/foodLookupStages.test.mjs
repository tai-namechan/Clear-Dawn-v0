import assert from 'node:assert/strict';
import { describe, test } from 'node:test';
import {
    buildFoodLookupSteps,
    formatElapsed,
    isFoodLookupStalled,
    FOOD_LOOKUP_STALL_SECONDS,
} from '../../resources/js/lib/foodLookupStages.mjs';

const states = (steps) => steps.map((step) => `${step.key}:${step.state}`);

describe('buildFoodLookupSteps', () => {
    test('stage が無いあいだは順番待ちが「いま」', () => {
        assert.deepEqual(states(buildFoodLookupSteps('label', null)), [
            'queued:current',
            'reading_image:todo',
            'asking_ai:todo',
            'checking:todo',
        ]);
    });

    test('AI の段階なら、それより前は済み', () => {
        assert.deepEqual(states(buildFoodLookupSteps('photo', 'asking_ai')), [
            'queued:done',
            'reading_image:done',
            'asking_ai:current',
            'checking:todo',
            'searching_database:todo',
        ]);
    });

    test('外食メニューは栄養成分表を先に調べる', () => {
        assert.deepEqual(
            states(buildFoodLookupSteps('menu', 'searching_database')),
            [
                'queued:done',
                'searching_database:current',
                'asking_ai:todo',
                'checking:todo',
            ],
        );
    });

    test('写真のお店の照合は、あるときだけの手順', () => {
        const last = buildFoodLookupSteps('photo', null).at(-1);
        assert.equal(last.key, 'searching_database');
        assert.equal(last.optional, true);
    });

    test('知らない段階は、処理が始まったものとして扱う', () => {
        assert.deepEqual(states(buildFoodLookupSteps('barcode', 'unknown')), [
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
