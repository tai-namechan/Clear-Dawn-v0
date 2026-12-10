import type { NutritionChartPoint } from '@/types/routine';

/** スタンダードのテーマのグラフの色（--cd-theme-chart-* と同じ値であることをテストで確かめる）。 */
const STANDARD_CHART_COLORS = {
    primary: '#0878DA',
    secondary: '#4D8FCB',
    tertiary: '#7FA8D6',
    light: '#B9CDE4',
    grid: '#EEF0F3',
    axis: '#D5DBE2',
    label: '#5F6672',
    primaryArea: 'rgba(8, 120, 218, 0.07)',
} as const;

type ThemeChartRole = keyof typeof STANDARD_CHART_COLORS;

const THEME_CHART_TOKENS: Record<ThemeChartRole, string> = {
    primary: '--cd-theme-chart-primary',
    secondary: '--cd-theme-chart-secondary',
    tertiary: '--cd-theme-chart-tertiary',
    light: '--cd-theme-chart-light',
    grid: '--cd-theme-chart-grid',
    axis: '--cd-theme-chart-axis',
    label: '--cd-theme-chart-label',
    primaryArea: '--cd-theme-chart-area',
};

/**
 * いまのテーマのグラフの色を <html> のトークンから読む。
 * 読めないとき（CSS の読み込み前・テスト環境）はスタンダードの値を使う。
 */
function themeChartColor(role: ThemeChartRole): string {
    if (typeof document === 'undefined') {
        return STANDARD_CHART_COLORS[role];
    }

    const value = getComputedStyle(document.documentElement)
        .getPropertyValue(THEME_CHART_TOKENS[role])
        .trim();

    return value !== '' ? value : STANDARD_CHART_COLORS[role];
}

/**
 * ECharts 向けの色。ECharts は CSS 変数を解決できないため値で渡す。
 * テーマで変わる色は読むたびにトークンから取るので、テーマを変えたあとに描いたグラフは新しい色になる。
 * PFC の色は意味を持つ色なので、テーマで変えない（pfcColors.ts と同じ値）。
 */
export const CHART_COLORS = {
    get primary(): string {
        return themeChartColor('primary');
    },
    get secondary(): string {
        return themeChartColor('secondary');
    },
    get tertiary(): string {
        return themeChartColor('tertiary');
    },
    get light(): string {
        return themeChartColor('light');
    },
    protein: '#3F9A70',
    fat: '#D58A38',
    carbs: '#3B82C4',
    get grid(): string {
        return themeChartColor('grid');
    },
    get axis(): string {
        return themeChartColor('axis');
    },
    get label(): string {
        return themeChartColor('label');
    },
    get primaryArea(): string {
        return themeChartColor('primaryArea');
    },
};

/** 筋力チャートの系列の色（主な色の系統のみ・黒禁止）。 */
export function strengthSeriesColors(): string[] {
    return [
        CHART_COLORS.primary,
        CHART_COLORS.tertiary,
        CHART_COLORS.light,
        CHART_COLORS.secondary,
    ];
}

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
