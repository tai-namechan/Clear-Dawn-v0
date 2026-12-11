import { formatQuantityDisplay } from './quantityFormat.mjs';

/**
 * 活動テンプレートのステップを手早く調整するための小さな関数（docs/product/screens/routines.md「活動テンプレートの編集」）。
 */

/** 休憩の選択肢（秒。null はなし） */
export const REST_OPTIONS = [null, 30, 45, 60, 90, 120, 180];

/** サーバーが回数の量に付ける単位を、表示の言葉にする。 */
function unitLabel(unit) {
    return unit === 'reps' ? '回' : (unit ?? '');
}

/**
 * ステップの一行の要約（3セット × 10回、2セット × 30秒、10分、3セット）。負荷があれば添える。
 *
 * @param {{ target_blocks?: number | null, target_amount?: number | string | null, amount_unit?: string | null, target_load?: number | string | null, load_unit?: string | null }} step
 * @returns {string}
 */
export function stepSummary(step) {
    const blocks = step.target_blocks ?? null;
    const amount = formatQuantityDisplay(step.target_amount);
    const load = formatQuantityDisplay(step.target_load);
    let main = '';

    if (amount !== null) {
        const value = `${amount}${unitLabel(step.amount_unit)}`;
        main =
            blocks !== null && blocks > 1
                ? `${blocks}セット × ${value}`
                : value;
    } else if (blocks !== null) {
        main = `${blocks}セット`;
    }

    const parts = [
        main,
        load !== null ? `${load}${step.load_unit ?? ''}` : '',
    ].filter((part) => part !== '');

    return parts.length > 0 ? parts.join(' ・ ') : '—';
}

/**
 * − / ＋ で数を変える（範囲に収める。小数の量は 1 ずつ）。
 *
 * @param {number | null} value
 * @param {number} delta
 * @param {number} min
 * @param {number} max
 * @returns {number}
 */
export function stepValue(value, delta, min, max) {
    const next = Math.round(((value ?? min) + delta) * 100) / 100;

    return Math.min(max, Math.max(min, next));
}

/**
 * 休憩の表示（なし・60秒・1分30秒）。
 *
 * @param {number | null} seconds
 * @returns {string}
 */
export function restLabel(seconds) {
    if (seconds === null || seconds === 0) {
        return 'なし';
    }

    if (seconds < 60 || seconds % 60 === 0) {
        return seconds < 60 ? `${seconds}秒` : `${seconds / 60}分`;
    }

    return `${Math.floor(seconds / 60)}分${seconds % 60}秒`;
}

/**
 * 種目を探す（名前に含まれるか。大文字小文字・前後の空白を無視）。
 *
 * @template {{ name: string, category: string }} T
 * @param {T[]} items
 * @param {string} query
 * @param {string | null} category null ならすべて
 * @returns {T[]}
 */
export function filterItems(items, query, category) {
    const needle = query.trim().toLowerCase();

    return items.filter(
        (item) =>
            (category === null || item.category === category) &&
            (needle === '' || item.name.toLowerCase().includes(needle)),
    );
}
