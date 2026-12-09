/**
 * ヨユウ・キオク・お金の画面（OS デザイン）の入力部品（components/os/form）で共通の処理。
 *
 * 枠線・文字・フォーカス時の輪の見た目をここで1つに揃える。幅・背景・外側の余白など
 * 配置に関わる指定は、使う側が class で渡す（部品の中で cn により後勝ちに合成する）。
 */

/** @typedef {'md' | 'sm'} OsControlSize 入力欄の大きさ。md は通常のフォーム、sm は一覧の行の中などの小さい入力。 */

/** @typedef {'yoyu' | 'kioku'} OsControlTone フォーカス時の輪の色。画面の製品（ヨユウ / キオク）に合わせる。 */

const BASE =
    'rounded-lg border border-os-line text-[13px] text-os-ink outline-none focus-visible:ring-2';

const SIZES = {
    md: 'px-3 py-2',
    sm: 'px-2 py-1.5',
};

const TONES = {
    yoyu: 'focus-visible:ring-os-yoyu/40',
    kioku: 'focus-visible:ring-os-kioku/35',
};

/**
 * 入力欄・選択欄・複数行入力に共通の class。
 *
 * @param {OsControlSize} size
 * @param {OsControlTone} tone
 */
export function osControlClass(size, tone) {
    return `${BASE} ${SIZES[size] ?? SIZES.md} ${TONES[tone] ?? TONES.yoyu}`;
}

/**
 * v-model の修飾子（.number / .trim）を、ネイティブの入力と同じ規則で値に適用する。
 * .number は数値にできないときは元の文字列のまま返す（Vue の looseToNumber と同じ）。
 *
 * @param {string} value 入力された文字列
 * @param {{ number?: true, trim?: true }} modifiers
 * @returns {string | number}
 */
export function applyModelModifiers(value, modifiers) {
    const trimmed = modifiers.trim ? value.trim() : value;

    if (!modifiers.number) {
        return trimmed;
    }

    const parsed = Number.parseFloat(trimmed);

    return Number.isNaN(parsed) ? trimmed : parsed;
}
