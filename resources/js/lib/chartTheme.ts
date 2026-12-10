import type { NutritionChartPoint } from '@/types/routine';

/**
 * ECharts 向け hex（CSS 変数は ECharts が解決できないため）。
 * スタンダードのテーマの --cd-theme-chart-* と同じ値（resources/css/clear-dawn-theme.css）。
 * PFC の色は意味を持つ色なので、テーマで変えない。
 */
export const CHART_COLORS = {
    primary: '#0878DA',
    secondary: '#4D8FCB',
    tertiary: '#7FA8D6',
    light: '#B9CDE4',
    protein: '#3F9A70',
    fat: '#D58A38',
    carbs: '#3B82C4',
    grid: '#EEF0F3',
    axis: '#D5DBE2',
    label: '#5F6672',
    primaryArea: 'rgba(8, 120, 218, 0.07)',
} as const;

/** 筋力チャート系列（主な色の系統のみ・黒禁止） */
export const STRENGTH_SERIES_COLORS = [
    CHART_COLORS.primary,
    CHART_COLORS.tertiary,
    CHART_COLORS.light,
    CHART_COLORS.secondary,
] as const;

export function eachDateInclusive(from: string, to: string): string[] {
    if (!from || !to || from > to) {
        return [];
    }

    const dates: string[] = [];
    let cursor = from;

    while (cursor <= to) {
        dates.push(cursor);
        const [year, month, day] = cursor.split('-').map(Number);
        const next = new Date(Date.UTC(year, month - 1, day + 1));
        cursor = next.toISOString().slice(0, 10);
    }

    return dates;
}

export function chartAxisLabel(fontSize = 10): {
    color: string;
    fontSize: number;
} {
    return {
        color: CHART_COLORS.label,
        fontSize,
    };
}

export function chartAxisLine(): { lineStyle: { color: string } } {
    return {
        lineStyle: { color: CHART_COLORS.axis },
    };
}

export function chartSplitLine(): {
    lineStyle: { color: string };
} {
    return {
        lineStyle: { color: CHART_COLORS.grid },
    };
}

export function chartLegend(
    fontSize = 10,
    options: {
        top?: number | string;
        bottom?: number | string;
        left?: number | string;
        right?: number | string;
    } = {},
): Record<string, unknown> {
    const { top = 0, bottom, left, right = 0 } = options;

    return {
        ...(bottom !== undefined ? { bottom } : { top }),
        ...(left !== undefined ? { left } : { right }),
        icon: 'circle',
        itemWidth: 8,
        itemHeight: 8,
        itemGap: 12,
        textStyle: {
            color: CHART_COLORS.label,
            fontSize,
        },
    };
}

export function chartLineSeriesStyle(color: string): {
    symbol: 'circle';
    symbolSize: number;
    showSymbol: boolean;
    connectNulls: true;
    lineStyle: { color: string; width: number };
    itemStyle: { color: string };
    emphasis: { scale: number };
} {
    return {
        symbol: 'circle',
        symbolSize: 6,
        showSymbol: true,
        // 未記録日は null のまま軸に残し、記録点同士は線で結んで推移を見せる
        connectNulls: true,
        lineStyle: { color, width: 2 },
        itemStyle: { color },
        emphasis: { scale: 10 / 6 },
    };
}

type NutritionValueKey = 'kcal' | 'protein_g' | 'fat_g' | 'carb_g';

/**
 * 期間内の全日を軸にし、未記録日は null（0 で谷を作らない）。
 * 線グラフ側は connectNulls で記録点同士をつなぐ。
 */
export function nutritionSeriesByDate(
    points: NutritionChartPoint[],
    from: string,
    to: string,
    key: NutritionValueKey,
): { dates: string[]; values: Array<number | null> } {
    const byDate = new Map(points.map((point) => [point.date, point]));
    const dates = eachDateInclusive(from, to);

    return {
        dates,
        values: dates.map((date) => {
            const point = byDate.get(date);

            return point ? Number(point[key]) : null;
        }),
    };
}
