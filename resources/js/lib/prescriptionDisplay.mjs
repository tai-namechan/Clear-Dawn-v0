import { formatQuantityDisplay } from './quantityFormat.mjs';

/**
 * ロードマップの処方の 1 行を、計測方式によらず読める文字にする（docs/product/screens/programs.md「ロードマップの処方の表示」）。
 * わかっている値だけを出し、0 や kg で埋めない。値の解決はサーバー（ProgramPrescriptionResolver）が済ませている。
 */

/** サーバーが回数の量に付ける単位を、表示用の言葉にする。 */
const AMOUNT_UNIT_LABELS = { reps: '回' };

/**
 * @param {string | number | null | undefined} ratio 0.7 のような比
 * @returns {string}
 */
function percentText(ratio) {
    return `${formatQuantityDisplay(Math.round(Number(ratio) * 1000) / 10)}%`;
}

/**
 * 英字の単位（kg・bpm・m）は数値と空けて、日本語の単位（分・回）は続けて書く。
 *
 * @param {string} text
 * @param {string | null | undefined} unit
 * @returns {string}
 */
function withUnit(text, unit) {
    if (!unit) {
        return text;
    }

    return /^[A-Za-z]/.test(unit) ? `${text} ${unit}` : `${text}${unit}`;
}

/**
 * 負荷の列。
 *
 * @param {import('./prescriptionDisplay').RoadmapRowInput} row
 * @returns {{ kind: 'test' | 'value' | 'none', text: string, detail: string | null }}
 */
export function formatRoadmapLoad(row) {
    if (row.is_test) {
        return { kind: 'test', text: '1RM測定', detail: null };
    }

    const load = formatQuantityDisplay(row.target_load);
    const hasPercent =
        row.percent_of_reference !== null &&
        row.percent_of_reference !== undefined;

    if (load !== null) {
        return {
            kind: 'value',
            text: withUnit(load, row.load_unit),
            detail: hasPercent ? percentText(row.percent_of_reference) : null,
        };
    }

    if (hasPercent) {
        return {
            kind: 'value',
            text: `1RM比 ${percentText(row.percent_of_reference)}`,
            detail: row.reference_missing ? '1RM未登録' : null,
        };
    }

    return { kind: 'none', text: '—', detail: null };
}

/**
 * 量の列（セット・回数・時間など）。
 *
 * @param {import('./prescriptionDisplay').RoadmapRowInput} row
 * @returns {string}
 */
export function formatRoadmapVolume(row) {
    const sets = row.target_blocks ?? null;
    const amountNumber = formatQuantityDisplay(row.target_amount);
    const isReps = row.amount_unit === 'reps';
    const unit = row.amount_unit
        ? (AMOUNT_UNIT_LABELS[row.amount_unit] ?? row.amount_unit)
        : null;
    const amount = amountNumber === null ? null : withUnit(amountNumber, unit);

    if (sets !== null && amount !== null) {
        return isReps ? `${sets} × ${amount}` : `${sets}セット × ${amount}`;
    }

    if (amount !== null) {
        return amount;
    }

    if (sets !== null) {
        return `${sets}セット`;
    }

    return '—';
}

/**
 * 補足の列（その週の指示・RPE・テンポ・種目のメモ）。
 *
 * @param {import('./prescriptionDisplay').RoadmapRowInput} row
 * @returns {string[]}
 */
export function formatRoadmapNotes(row) {
    const weekly = [row.intent, row.note].filter(Boolean).join('：');
    const rpe = formatQuantityDisplay(row.rpe_target);

    return [
        weekly || null,
        rpe !== null ? `RPE ${rpe}` : null,
        row.tempo ? `テンポ ${row.tempo}` : null,
        row.item_note || null,
    ].filter((part) => part !== null);
}
