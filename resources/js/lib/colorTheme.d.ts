export const DEFAULT_COLOR_THEME: 'standard';

export function resolveColorTheme(theme: string | null | undefined): string;

export function applyColorTheme(
    root: { dataset: DOMStringMap },
    theme: string | null | undefined,
): string;

export function colorThemeKey(
    selection: { theme: string; season: string; sport: string },
    currentSeason: string,
): string;
