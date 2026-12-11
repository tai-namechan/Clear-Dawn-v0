/**
 * 活動テンプレートの繰り返しの曜日（ISO: 1=月〜7=日）の扱い（docs/product/screens/routines.md「繰り返し設定」）。
 */

export const WEEKDAY_LABELS = ['月', '火', '水', '木', '金', '土', '日'];

/** 「毎日」「平日」でまとめて選ぶ曜日 */
export const REPEAT_PRESETS = {
    everyday: [1, 2, 3, 4, 5, 6, 7],
    weekdays: [1, 2, 3, 4, 5],
};

/**
 * 曜日を小さい順・重複なしにそろえる。
 *
 * @param {number[]} weekdays
 * @returns {number[]}
 */
export function normalizeWeekdays(weekdays) {
    return [...new Set(weekdays)]
        .filter((day) => day >= 1 && day <= 7)
        .sort((a, b) => a - b);
}

/**
 * 印に出す言葉（毎日・平日・土日・月・水・金）。曜日がなければ null。
 *
 * @param {number[] | null | undefined} weekdays
 * @returns {string | null}
 */
export function repeatLabel(weekdays) {
    if (!weekdays || weekdays.length === 0) {
        return null;
    }

    const days = normalizeWeekdays(weekdays).join(',');

    if (days === '1,2,3,4,5,6,7') {
        return '毎日';
    }

    if (days === '1,2,3,4,5') {
        return '平日';
    }

    if (days === '6,7') {
        return '土日';
    }

    return normalizeWeekdays(weekdays)
        .map((day) => WEEKDAY_LABELS[day - 1])
        .join('・');
}

/**
 * 曜日をひとつ入れたり外したりする。
 *
 * @param {number[]} weekdays
 * @param {number} day
 * @returns {number[]}
 */
export function toggleWeekday(weekdays, day) {
    return weekdays.includes(day)
        ? weekdays.filter((value) => value !== day)
        : normalizeWeekdays([...weekdays, day]);
}
