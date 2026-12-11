import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    formatRoadmapLoad,
    formatRoadmapNotes,
    formatRoadmapVolume,
} from '../../resources/js/lib/prescriptionDisplay.mjs';

/** 何も決まっていない処方の 1 行（各ケースで必要な値だけ上書きする）。 */
function row(overrides = {}) {
    return {
        is_test: false,
        target_load: null,
        load_unit: null,
        percent_of_reference: null,
        reference_missing: false,
        target_blocks: null,
        target_amount: null,
        amount_unit: null,
        rpe_target: null,
        tempo: null,
        intent: null,
        note: null,
        item_note: null,
        ...overrides,
    };
}

describe('roadmap load column', () => {
    it('shows a fixed BPM in its own unit, never as kg', () => {
        assert.deepEqual(
            formatRoadmapLoad(row({ target_load: 66, load_unit: 'bpm' })),
            { kind: 'value', text: '66 bpm', detail: null },
        );
    });

    it('shows a unitless fixed value as the number only', () => {
        assert.equal(
            formatRoadmapLoad(row({ target_load: '60.00' })).text,
            '60',
        );
    });

    it('shows the converted weight with its ratio', () => {
        assert.deepEqual(
            formatRoadmapLoad(
                row({
                    target_load: 52.5,
                    load_unit: 'kg',
                    percent_of_reference: '0.7000',
                }),
            ),
            { kind: 'value', text: '52.5 kg', detail: '70%' },
        );
    });

    it('says the 1RM is missing instead of showing 0 kg', () => {
        assert.deepEqual(
            formatRoadmapLoad(
                row({ percent_of_reference: '0.825', reference_missing: true }),
            ),
            { kind: 'value', text: '1RM比 82.5%', detail: '1RM未登録' },
        );
    });

    it('marks test weeks and leaves empty loads as a dash', () => {
        assert.equal(formatRoadmapLoad(row({ is_test: true })).kind, 'test');
        assert.deepEqual(formatRoadmapLoad(row()), {
            kind: 'none',
            text: '—',
            detail: null,
        });
    });
});

describe('roadmap volume column', () => {
    it('shows sets × time for duration items', () => {
        assert.equal(
            formatRoadmapVolume(
                row({
                    target_blocks: 2,
                    target_amount: '5.00',
                    amount_unit: '分',
                }),
            ),
            '2セット × 5分',
        );
    });

    it('shows sets × reps for strength items', () => {
        assert.equal(
            formatRoadmapVolume(
                row({
                    target_blocks: 3,
                    target_amount: 8,
                    amount_unit: 'reps',
                }),
            ),
            '3 × 8回',
        );
    });

    it('shows only the values that are known', () => {
        assert.equal(
            formatRoadmapVolume(
                row({ target_amount: 12, amount_unit: 'reps' }),
            ),
            '12回',
        );
        assert.equal(
            formatRoadmapVolume(row({ target_amount: 400, amount_unit: 'm' })),
            '400 m',
        );
        assert.equal(formatRoadmapVolume(row({ target_blocks: 3 })), '3セット');
        assert.equal(formatRoadmapVolume(row()), '—');
    });
});

describe('roadmap notes column', () => {
    it('joins the weekly intent and note, then RPE, tempo and the item memo', () => {
        assert.deepEqual(
            formatRoadmapNotes(
                row({
                    intent: 'G dur',
                    note: '弓を最後まで',
                    rpe_target: '7.5',
                    tempo: '3-1-1',
                    item_note: '痛みが出たら中止',
                }),
            ),
            [
                'G dur：弓を最後まで',
                'RPE 7.5',
                'テンポ 3-1-1',
                '痛みが出たら中止',
            ],
        );
    });

    it('is empty when nothing is written', () => {
        assert.deepEqual(formatRoadmapNotes(row()), []);
    });
});
