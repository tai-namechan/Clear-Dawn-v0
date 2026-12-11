/**
 * 課題のガントの位置と文字（issues-proposal.md §7.5）。日付は 'YYYY-MM-DD' の文字列で受け取り、
 * タイムゾーンの影響を受けないよう UTC の日付として数える。
 */

const DAY_MS = 24 * 60 * 60 * 1000;
const WEEKDAYS = ['日', '月', '火', '水', '木', '金', '土'];

/**
 * @param {string} date
 * @returns {number} 1970-01-01 からの日数
 */
function dayNumber(date) {
    const [year, month, day] = date.split('-').map(Number);

    return Math.round(Date.UTC(year, month - 1, day) / DAY_MS);
}

/**
 * @param {number} days
 * @returns {string}
 */
function dateFromDayNumber(days) {
    return new Date(days * DAY_MS).toISOString().slice(0, 10);
}

/**
 * @param {string} date
 * @returns {string} 12/10 の形
 */
export function shortDate(date) {
    const [, month, day] = date.split('-').map(Number);

    return `${month}/${day}`;
}

/**
 * 期間の中での課題の位置。期間に入らなければ null。
 * 両方の日付があればバー（range）、片方だけならその日の印（start / due）。
 *
 * @param {{ startsOn: string | null, dueOn: string | null }} issue
 * @param {{ start: string, end: string }} period
 * @returns {{ kind: 'range' | 'start' | 'due', leftPct: number, widthPct: number, cutStart: boolean, cutEnd: boolean } | null}
 */
export function ganttPosition(issue, period) {
    const first = dayNumber(period.start);
    const last = dayNumber(period.end);
    const span = last - first + 1;

    if (issue.startsOn !== null && issue.dueOn !== null) {
        const from = dayNumber(issue.startsOn);
        const to = dayNumber(issue.dueOn);

        if (to < first || from > last) {
            return null;
        }

        const left = Math.max(from, first);
        const right = Math.min(to, last);

        return {
            kind: 'range',
            leftPct: ((left - first) / span) * 100,
            widthPct: ((right - left + 1) / span) * 100,
            cutStart: from < first,
            cutEnd: to > last,
        };
    }

    const single = issue.startsOn ?? issue.dueOn;

    if (single === null) {
        return null;
    }

    const day = dayNumber(single);

    if (day < first || day > last) {
        return null;
    }

    return {
        kind: issue.startsOn !== null ? 'start' : 'due',
        leftPct: ((day - first) / span) * 100,
        widthPct: (1 / span) * 100,
        cutStart: false,
        cutEnd: false,
    };
}

/**
 * 今日の縦線の位置（期間の外なら null）。日の真ん中に引く。
 *
 * @param {string} today
 * @param {{ start: string, end: string }} period
 * @returns {number | null}
 */
export function todayPosition(today, period) {
    const first = dayNumber(period.start);
    const span = dayNumber(period.end) - first + 1;
    const offset = dayNumber(today) - first;

    return offset < 0 || offset >= span ? null : ((offset + 0.5) / span) * 100;
}

/**
 * 見出しの列。週の表示は 1 日ずつ、月の表示は 1 か月ずつ。
 *
 * @param {'week' | 'month'} view
 * @param {{ start: string, end: string }} period
 * @returns {{ key: string, label: string, sub: string | null, leftPct: number, widthPct: number, weekend: boolean }[]}
 */
export function ganttColumns(view, period) {
    const first = dayNumber(period.start);
    const last = dayNumber(period.end);
    const span = last - first + 1;
    const columns = [];

    if (view === 'week') {
        for (let day = first; day <= last; day++) {
            const date = dateFromDayNumber(day);
            const weekday = new Date(day * DAY_MS).getUTCDay();

            columns.push({
                key: date,
                label: String(Number(date.slice(8, 10))),
                sub: WEEKDAYS[weekday],
                leftPct: ((day - first) / span) * 100,
                widthPct: (1 / span) * 100,
                weekend: weekday === 0 || weekday === 6,
            });
        }

        return columns;
    }

    let monthStart = first;

    while (monthStart <= last) {
        const date = dateFromDayNumber(monthStart);
        const [year, month] = date.split('-').map(Number);
        const nextMonth = Math.round(Date.UTC(year, month, 1) / DAY_MS);
        const monthEnd = Math.min(nextMonth - 1, last);

        columns.push({
            key: date,
            label: `${month}月`,
            sub: month === 1 || monthStart === first ? `${year}年` : null,
            leftPct: ((monthStart - first) / span) * 100,
            widthPct: ((monthEnd - monthStart + 1) / span) * 100,
            weekend: false,
        });

        monthStart = nextMonth;
    }

    return columns;
}

/**
 * 課題の日付を文字で（スマホのカード・バーの説明）。
 *
 * @param {{ startsOn: string | null, dueOn: string | null }} issue
 * @returns {string}
 */
export function issueDateText(issue) {
    if (issue.startsOn !== null && issue.dueOn !== null) {
        return issue.startsOn === issue.dueOn
            ? shortDate(issue.startsOn)
            : `${shortDate(issue.startsOn)} → ${shortDate(issue.dueOn)}`;
    }

    if (issue.startsOn !== null) {
        return `開始 ${shortDate(issue.startsOn)}`;
    }

    return issue.dueOn !== null ? `期日 ${shortDate(issue.dueOn)}` : '日付なし';
}

/**
 * スマホのカードの並び順（早い日付から。日付のない親は最後）。
 *
 * @param {{ startsOn: string | null, dueOn: string | null, key: string }} issue
 * @returns {string}
 */
export function issueSortKey(issue) {
    return `${issue.startsOn ?? issue.dueOn ?? '9999-12-31'}|${issue.key}`;
}

/** 列の幅（px）の範囲と既定。課題の列はドラッグ、日の幅はスライダーで変える。 */
export const GANTT_WIDTHS = {
    issueColumn: { min: 192, max: 560, initial: 288 },
    day: {
        week: { min: 24, max: 96, initial: 40 },
        month: { min: 3, max: 24, initial: 6 },
    },
};

/**
 * 期間の日数。
 *
 * @param {{ start: string, end: string }} period
 * @returns {number}
 */
export function periodDays(period) {
    return dayNumber(period.end) - dayNumber(period.start) + 1;
}

/**
 * 幅を範囲に収める（保存されていない・壊れている値は既定に戻す）。
 *
 * @param {unknown} value
 * @param {{ min: number, max: number, initial: number }} range
 * @returns {number}
 */
export function clampWidth(value, range) {
    const number = Number(value);

    if (
        value === null ||
        value === undefined ||
        value === '' ||
        !Number.isFinite(number)
    ) {
        return range.initial;
    }

    return Math.min(range.max, Math.max(range.min, Math.round(number)));
}
