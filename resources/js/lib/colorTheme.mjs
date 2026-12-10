/**
 * 見た目のテーマを <html data-cd-theme="…"> に当てる（docs/design/theme-system.md）。
 *
 * 選べる値の正は App\Enums\AppTheme。知らない値でも CSS に該当するブロックがなければ
 * :root のスタンダードになるため、ここでは空のときだけスタンダードにする。
 */

export const DEFAULT_COLOR_THEME = 'standard';

/**
 * @param {string | null | undefined} theme
 * @returns {string}
 */
export function resolveColorTheme(theme) {
    return typeof theme === 'string' && theme !== ''
        ? theme
        : DEFAULT_COLOR_THEME;
}

/**
 * 属性が変わるときだけ書き換える（同じ値の代入でもスタイルの再計算が走るため）。
 *
 * @param {{ dataset: Record<string, string | undefined> }} root
 * @param {string | null | undefined} theme
 * @returns {string} 当てたテーマ
 */
export function applyColorTheme(root, theme) {
    const resolved = resolveColorTheme(theme);

    if (root.dataset.cdTheme !== resolved) {
        root.dataset.cdTheme = resolved;
    }

    return resolved;
}
