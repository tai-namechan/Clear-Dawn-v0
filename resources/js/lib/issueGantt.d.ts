export interface GanttPeriodRange {
    start: string;
    end: string;
}

export interface GanttDates {
    startsOn: string | null;
    dueOn: string | null;
}

export function shortDate(date: string): string;

export function ganttPosition(
    issue: GanttDates,
    period: GanttPeriodRange,
): {
    kind: 'range' | 'start' | 'due';
    leftPct: number;
    widthPct: number;
    cutStart: boolean;
    cutEnd: boolean;
} | null;

export function todayPosition(
    today: string,
    period: GanttPeriodRange,
): number | null;

export function ganttColumns(
    view: 'week' | 'month',
    period: GanttPeriodRange,
): {
    key: string;
    label: string;
    sub: string | null;
    leftPct: number;
    widthPct: number;
    weekend: boolean;
}[];

export function issueDateText(issue: GanttDates): string;

export function issueSortKey(issue: GanttDates & { key: string }): string;

export interface GanttWidthRange {
    min: number;
    max: number;
    initial: number;
}

export const GANTT_WIDTHS: {
    issueColumn: GanttWidthRange;
    day: { week: GanttWidthRange; month: GanttWidthRange };
};

export function periodDays(period: GanttPeriodRange): number;

export function clampWidth(value: unknown, range: GanttWidthRange): number;
