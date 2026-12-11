export const WEEKDAY_LABELS: string[];

export const REPEAT_PRESETS: { everyday: number[]; weekdays: number[] };

export function normalizeWeekdays(weekdays: number[]): number[];

export function repeatLabel(
    weekdays: number[] | null | undefined,
): string | null;

export function toggleWeekday(weekdays: number[], day: number): number[];
