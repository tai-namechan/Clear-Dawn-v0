export const REST_OPTIONS: (number | null)[];

export function stepSummary(step: {
    target_blocks?: number | null;
    target_amount?: number | string | null;
    amount_unit?: string | null;
    target_load?: number | string | null;
    load_unit?: string | null;
}): string;

export function stepValue(
    value: number | null,
    delta: number,
    min: number,
    max: number,
): number;

export function restLabel(seconds: number | null): string;

export function filterItems<T extends { name: string; category: string }>(
    items: T[],
    query: string,
    category: string | null,
): T[];
