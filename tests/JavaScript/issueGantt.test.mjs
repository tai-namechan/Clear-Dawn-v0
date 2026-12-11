import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { issueFilterQuery } from '../../resources/js/lib/issueFilterQuery.mjs';
import {
    clampWidth,
    GANTT_WIDTHS,
    ganttColumns,
    ganttPosition,
    issueDateText,
    issueSortKey,
    periodDays,
    todayPosition,
} from '../../resources/js/lib/issueGantt.mjs';

/** 4 週（28 日）の週表示。1 日 = 100/28 %。 */
const fourWeeks = { start: '2026-12-07', end: '2027-01-03' };
const day = 100 / 28;

/** 割り算の誤差を無視して比べる（小数 6 桁まで）。 */
function near(actual, expected) {
    assert.equal(actual.toFixed(6), expected.toFixed(6));
}

describe('gantt positions', () => {
    it('draws a bar only when both dates are set', () => {
        const bar = ganttPosition(
            { startsOn: '2026-12-08', dueOn: '2026-12-10' },
            fourWeeks,
        );

        assert.equal(bar.kind, 'range');
        near(bar.leftPct, day);
        near(bar.widthPct, 3 * day);
        assert.equal(bar.cutStart || bar.cutEnd, false);
    });

    it('cuts bars at the edges and says so', () => {
        const bar = ganttPosition(
            { startsOn: '2026-11-30', dueOn: '2027-02-01' },
            fourWeeks,
        );

        assert.equal(bar.leftPct, 0);
        assert.equal(Math.round(bar.widthPct), 100);
        assert.equal(bar.cutStart, true);
        assert.equal(bar.cutEnd, true);
    });

    it('marks a single day for one-sided dates', () => {
        assert.equal(
            ganttPosition({ startsOn: '2026-12-07', dueOn: null }, fourWeeks)
                .kind,
            'start',
        );
        const due = ganttPosition(
            { startsOn: null, dueOn: '2027-01-03' },
            fourWeeks,
        );
        assert.equal(due.kind, 'due');
        near(due.leftPct, 27 * day);
        near(due.widthPct, day);
    });

    it('returns nothing outside the period or without dates', () => {
        assert.equal(
            ganttPosition(
                { startsOn: '2026-11-01', dueOn: '2026-12-06' },
                fourWeeks,
            ),
            null,
        );
        assert.equal(
            ganttPosition({ startsOn: null, dueOn: '2027-01-04' }, fourWeeks),
            null,
        );
        assert.equal(
            ganttPosition({ startsOn: null, dueOn: null }, fourWeeks),
            null,
        );
    });

    it('puts today in the middle of its day, or nowhere outside the period', () => {
        near(todayPosition('2026-12-07', fourWeeks), day / 2);
        assert.equal(todayPosition('2027-01-04', fourWeeks), null);
    });
});

describe('gantt columns', () => {
    it('lists each day with its weekday in the week view', () => {
        const columns = ganttColumns('week', fourWeeks);

        assert.equal(columns.length, 28);
        assert.deepEqual(
            [columns[0].label, columns[0].sub, columns[0].weekend],
            ['7', '月', false],
        );
        assert.equal(columns[5].weekend, true);
    });

    it('splits the month view by month, sized by days', () => {
        const columns = ganttColumns('month', {
            start: '2026-12-01',
            end: '2027-05-31',
        });

        assert.deepEqual(
            columns.map((column) => [column.label, column.sub]),
            [
                ['12月', '2026年'],
                ['1月', '2027年'],
                ['2月', null],
                ['3月', null],
                ['4月', null],
                ['5月', null],
            ],
        );
        assert.equal(
            Math.round(columns.reduce((sum, c) => sum + c.widthPct, 0)),
            100,
        );
        assert.ok(columns[2].widthPct < columns[0].widthPct);
    });
});

describe('gantt texts', () => {
    it('writes dates for people, not only bars', () => {
        assert.equal(
            issueDateText({ startsOn: '2026-12-10', dueOn: '2026-12-20' }),
            '12/10 → 12/20',
        );
        assert.equal(
            issueDateText({ startsOn: '2026-12-10', dueOn: null }),
            '開始 12/10',
        );
        assert.equal(
            issueDateText({ startsOn: null, dueOn: '2026-12-20' }),
            '期日 12/20',
        );
        assert.equal(
            issueDateText({ startsOn: null, dueOn: null }),
            '日付なし',
        );
    });

    it('sorts cards by their first date and puts undated parents last', () => {
        const keys = [
            { key: 'CD-3', startsOn: null, dueOn: null },
            { key: 'CD-2', startsOn: null, dueOn: '2026-12-09' },
            { key: 'CD-1', startsOn: '2026-12-08', dueOn: '2026-12-20' },
        ]
            .sort((a, b) => issueSortKey(a).localeCompare(issueSortKey(b)))
            .map((issue) => issue.key);

        assert.deepEqual(keys, ['CD-1', 'CD-2', 'CD-3']);
    });
});

describe('shared filter query', () => {
    it('keeps only the filters that are set', () => {
        assert.deepEqual(
            issueFilterQuery({
                q: '通信',
                status: ['in_progress'],
                life_area: null,
                goal: 'none',
                due: null,
                priority: null,
                archived: true,
            }),
            { q: '通信', status: ['in_progress'], goal: 'none', archived: 1 },
        );
    });
});

describe('gantt widths', () => {
    it('counts the days in the period', () => {
        assert.equal(periodDays(fourWeeks), 28);
        assert.equal(
            periodDays({ start: '2026-12-01', end: '2027-05-31' }),
            182,
        );
    });

    it('keeps widths within range and falls back on broken saved values', () => {
        const range = GANTT_WIDTHS.issueColumn;

        assert.equal(clampWidth(100, range), range.min);
        assert.equal(clampWidth(9999, range), range.max);
        assert.equal(clampWidth('300.4', range), 300);
        assert.equal(clampWidth('abc', range), range.initial);
        assert.equal(clampWidth(null, GANTT_WIDTHS.day.week), 40);
    });
});
