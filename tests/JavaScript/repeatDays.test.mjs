import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    normalizeWeekdays,
    repeatLabel,
    toggleWeekday,
} from '../../resources/js/lib/repeatDays.mjs';

describe('repeat labels', () => {
    it('names common sets and lists the rest in order', () => {
        assert.equal(repeatLabel([7, 1, 2, 3, 4, 5, 6]), '毎日');
        assert.equal(repeatLabel([1, 2, 3, 4, 5]), '平日');
        assert.equal(repeatLabel([7, 6]), '土日');
        assert.equal(repeatLabel([5, 1, 3]), '月・水・金');
        assert.equal(repeatLabel([]), null);
        assert.equal(repeatLabel(null), null);
    });

    it('toggles days and keeps them sorted without duplicates', () => {
        assert.deepEqual(toggleWeekday([1, 5], 3), [1, 3, 5]);
        assert.deepEqual(toggleWeekday([1, 3, 5], 3), [1, 5]);
        assert.deepEqual(normalizeWeekdays([3, 3, 9, 1]), [1, 3]);
    });
});
