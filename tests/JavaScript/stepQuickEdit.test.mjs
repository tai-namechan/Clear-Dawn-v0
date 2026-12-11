import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    filterItems,
    restLabel,
    stepSummary,
    stepValue,
} from '../../resources/js/lib/stepQuickEdit.mjs';

describe('step summaries', () => {
    it('writes sets × amount, a single amount, or sets only', () => {
        assert.equal(
            stepSummary({
                target_blocks: 3,
                target_amount: '10.00',
                amount_unit: '回',
            }),
            '3セット × 10回',
        );
        assert.equal(
            stepSummary({
                target_blocks: 2,
                target_amount: 30,
                amount_unit: '秒',
            }),
            '2セット × 30秒',
        );
        assert.equal(
            stepSummary({
                target_blocks: 1,
                target_amount: 10,
                amount_unit: '分',
            }),
            '10分',
        );
        assert.equal(
            stepSummary({
                target_blocks: 3,
                target_amount: 8,
                amount_unit: 'reps',
            }),
            '3セット × 8回',
        );
        assert.equal(
            stepSummary({ target_blocks: 3, target_amount: null }),
            '3セット',
        );
        assert.equal(stepSummary({}), '—');
    });

    it('adds the load when there is one', () => {
        assert.equal(
            stepSummary({
                target_blocks: 3,
                target_amount: 10,
                amount_unit: '回',
                target_load: '40.00',
                load_unit: 'kg',
            }),
            '3セット × 10回 ・ 40kg',
        );
    });
});

describe('quick edit controls', () => {
    it('keeps numbers within range', () => {
        assert.equal(stepValue(3, 1, 1, 99), 4);
        assert.equal(stepValue(1, -1, 1, 99), 1);
        assert.equal(stepValue(99, 1, 1, 99), 99);
        assert.equal(stepValue(null, 1, 1, 99), 2);
        assert.equal(stepValue(2.5, 1, 0, 100), 3.5);
    });

    it('labels rests', () => {
        assert.equal(restLabel(null), 'なし');
        assert.equal(restLabel(45), '45秒');
        assert.equal(restLabel(120), '2分');
        assert.equal(restLabel(90), '1分30秒');
    });

    it('finds items by name and category', () => {
        const items = [
            { name: '膝の曲げ伸ばし', category: 'care' },
            { name: 'Squat', category: 'strength' },
        ];

        assert.deepEqual(
            filterItems(items, ' 膝 ', null).map((item) => item.name),
            ['膝の曲げ伸ばし'],
        );
        assert.deepEqual(
            filterItems(items, 'squ', null).map((item) => item.name),
            ['Squat'],
        );
        assert.deepEqual(
            filterItems(items, '', 'care').map((item) => item.name),
            ['膝の曲げ伸ばし'],
        );
    });
});
