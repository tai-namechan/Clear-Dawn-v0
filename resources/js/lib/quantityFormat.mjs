/**
 * 量・重量の表示（ルーティンの実行画面とロードマップで共通）。
 */

/**
 * Decimal cast 由来の "6.00" を "6" に整え、表示用の末尾ゼロを落とす。
 *
 * @param {string | number | null | undefined} value
 * @returns {string | null}
 */
export function formatQuantityDisplay(value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const numeric = Number(value);

    if (!Number.isFinite(numeric)) {
        return String(value);
    }

    return String(numeric);
}

/**
 * @param {string | number | null | undefined} load
 * @param {string | null | undefined} unit
 * @returns {string | null}
 */
export function formatLoadTarget(load, unit) {
    const text = formatQuantityDisplay(load);

    if (text === null) {
        return null;
    }

    return unit ? `${text}${unit}` : text;
}

/**
 * @param {string | number | null | undefined} amount
 * @param {string | null | undefined} unit
 * @returns {string | null}
 */
export function formatAmountTarget(amount, unit) {
    return formatLoadTarget(amount, unit);
}
