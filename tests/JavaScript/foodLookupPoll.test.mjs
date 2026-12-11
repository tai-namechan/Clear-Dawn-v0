import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    classifyFoodLookupPoll,
    FOOD_LOOKUP_MAX_WAIT_MS,
    FOOD_LOOKUP_POLL_INTERVAL_MS,
} from '../../resources/js/lib/foodLookupPoll.mjs';

const result = {
    name: 'カレー',
    serving_label: '1人前',
    per: 'serving',
    kcal: 700,
    protein_g: 20,
    fat_g: 25,
    carb_g: 90,
};

describe('classifyFoodLookupPoll', () => {
    it('returns the result and source when found', () => {
        assert.deepEqual(
            classifyFoodLookupPoll({ status: 'found', result, source: 'ai' }),
            { kind: 'found', result, source: 'ai' },
        );
    });

    it('keeps waiting when found arrives without a result', () => {
        assert.deepEqual(classifyFoodLookupPoll({ status: 'found' }), {
            kind: 'pending',
            stage: null,
            attempt: 0,
            queuedSeconds: null,
        });
    });

    it('separates not found from failure and keeps the error code', () => {
        assert.deepEqual(classifyFoodLookupPoll({ status: 'not_found' }), {
            kind: 'not_found',
        });
        assert.deepEqual(
            classifyFoodLookupPoll({
                status: 'failed',
                error_code: 'ocr_unreadable',
            }),
            { kind: 'failed', errorCode: 'ocr_unreadable' },
        );
        assert.deepEqual(classifyFoodLookupPoll({ status: 'failed' }), {
            kind: 'failed',
            errorCode: null,
        });
    });

    it('treats in-progress statuses as pending', () => {
        for (const status of [
            'pending',
            'ocr_pending',
            'ai_pending',
            undefined,
        ]) {
            assert.deepEqual(classifyFoodLookupPoll({ status }), {
                kind: 'pending',
                stage: null,
                attempt: 0,
                queuedSeconds: null,
            });
        }
    });

    it('passes the current stage along while pending', () => {
        assert.deepEqual(
            classifyFoodLookupPoll({
                status: 'ai_pending',
                stage: 'asking_ai',
                attempt: 2,
                queued_seconds: null,
            }),
            {
                kind: 'pending',
                stage: 'asking_ai',
                attempt: 2,
                queuedSeconds: null,
            },
        );
        assert.deepEqual(
            classifyFoodLookupPoll({
                status: 'pending',
                stage: null,
                queued_seconds: 31,
            }),
            { kind: 'pending', stage: null, attempt: 0, queuedSeconds: 31 },
        );
    });
});

describe('food lookup wait limits', () => {
    it('polls every second and stops after five minutes', () => {
        assert.equal(FOOD_LOOKUP_POLL_INTERVAL_MS, 1000);
        assert.equal(FOOD_LOOKUP_MAX_WAIT_MS, 5 * 60 * 1000);
    });

    it('lookup modals use the shared poller instead of hand-written timers', () => {
        for (const name of ['BarcodeLookupModal', 'RestaurantLookupModal']) {
            const source = readFileSync(
                fileURLToPath(
                    new URL(
                        `../../resources/js/components/${name}.vue`,
                        import.meta.url,
                    ),
                ),
                'utf8',
            );
            assert.match(source, /useFoodLookupPoll\(/, name);
            assert.doesNotMatch(source, /pollTimer|pollLookup/, name);
        }
    });
});
