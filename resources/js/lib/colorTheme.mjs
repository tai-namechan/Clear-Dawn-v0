/**
 * 見た目のテーマを <html data-cd-theme="…"> に当てる（docs/design/theme-system.md）。
 *
 * 選べる値の正は App\Enums\AppTheme。属性に入れる値はサーバーが決めた auth.user.colorTheme
 * （季節・競技まで決めたもの）。知らない値でも CSS に該当するブロックがなければ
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

/**
 * 設定 > 外観で選んだ組み合わせから、属性に入れる値を決める（保存を待たずに当てるため）。
 * App\Enums\AppTheme::colorThemeKey() と同じ決め方。
 *
 * @param {{ theme: string, season: string, sport: string }} selection
 * @param {string} currentSeason 「季節に合わせる」ときの今日の季節（サーバーが利用者のタイムゾーンで決める）
 * @returns {string}
 */
export function colorThemeKey(selection, currentSeason) {
    if (selection.theme === 'seasonal') {
        return `season-${selection.season === 'auto' ? currentSeason : selection.season}`;
    }

    if (selection.theme === 'sports') {
        return `sports-${selection.sport}`;
    }

    return resolveColorTheme(selection.theme);
}
