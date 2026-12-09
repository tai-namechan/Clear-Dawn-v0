<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Activity,
    ArrowRight,
    Check,
    ChevronDown,
    Gauge,
    HeartPulse,
    Minus,
    Moon,
    Plus,
    Scale,
    Upload,
} from '@lucide/vue';
import type { EChartsCoreOption } from 'echarts/core';
import { computed, ref, watch } from 'vue';
import type { Component } from 'vue';
import ConditionSettingsPanel from '@/components/condition/ConditionSettingsPanel.vue';
import ConditionTodayStatus from '@/components/condition/ConditionTodayStatus.vue';
import ConditionTrendsPanel from '@/components/condition/ConditionTrendsPanel.vue';
import DateNavigator from '@/components/DateNavigator.vue';
import PageSectionCard from '@/components/PageSectionCard.vue';
import PageTabShell from '@/components/PageTabShell.vue';
import PageViewTabs from '@/components/PageViewTabs.vue';
import BodyStoryExportButton from '@/components/records/BodyStoryExportButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { apiFetch } from '@/lib/apiFetch';
import {
    CHART_COLORS,
    chartAxisLabel,
    chartAxisLine,
    chartLegend,
    chartLineSeriesStyle,
    chartSplitLine,
} from '@/lib/chartTheme';
import { toFormValue } from '@/lib/conditionForm.mjs';
import {
    formatSleepDelta,
    formatSleepMinutes,
    metricLabel,
} from '@/lib/metricLabels';
import { hapticSuccess } from '@/lib/native/haptics';
import type { ChartPoint, DailyMetricEntry } from '@/types/routine';

type BodyMeasurementSummary = {
    parse_status?: string | null;
    measured_on: string;
    weight_kg: number | null;
    lean_body_mass_kg: number | null;
    skeletal_muscle_mass_kg: number | null;
    body_fat_percentage: number | null;
    total_body_water_kg?: number | null;
    abdominal_circumference_cm: number | null;
};

interface Props {
    date: string;
    metrics: DailyMetricEntry[];
    previousMetrics: DailyMetricEntry[];
    chartSeries: Record<string, ChartPoint[]>;
    bodyMeasurement?: BodyMeasurementSummary | null;
}

const props = withDefaults(defineProps<Props>(), {
    bodyMeasurement: null,
});

const importForm = useForm({
    date: props.date,
    pdf: null as File | null,
});

type DeltaTone = 'good' | 'bad' | 'neutral';

interface DeltaInfo {
    text: string;
    tone: DeltaTone;
}

const PRIMARY_KEYS = new Set([
    'weight',
    'sleep_minutes',
    'pain_level',
    'fatigue_level',
]);

const viewTabs = [
    { id: 'today', label: '今日' },
    { id: 'trends', label: '推移' },
    { id: 'settings', label: '設定' },
];

const activeTab = ref('today');
const showAdvanced = ref(false);

const metricIcons: Record<string, Component> = {
    weight: Scale,
    sleep_minutes: Moon,
    pitch_speed_max: Gauge,
    pitch_count: Activity,
    pain_level: HeartPulse,
    fatigue_level: HeartPulse,
    lean_body_mass: Scale,
};

/**
 * 各指標の「良い方向」。
 * true = 高いほど良い / false = 低いほど良い / null = 中立（体重・投球数など）。
 * 前日比の色分け（改善=緑・悪化=赤）にのみ使う表示上の判定。
 */
const higherIsBetter: Record<string, boolean | null> = {
    weight: null,
    sleep_minutes: true,
    pitch_speed_max: true,
    pitch_count: null,
    pain_level: false,
    fatigue_level: false,
    lean_body_mass: true,
};

/** Always keep form values as strings to avoid Vue number-input trim bugs. */
const values = ref<Record<string, string>>(
    Object.fromEntries(
        props.metrics.map((entry) => [
            entry.metric.key,
            toFormValue(entry.record?.value),
        ]),
    ),
);

const notes = ref<Record<string, string>>(
    Object.fromEntries(
        props.metrics.map((entry) => [
            entry.metric.key,
            entry.record?.note ?? '',
        ]),
    ),
);

const reflection = ref('');
const saving = ref(false);
const saveMessage = ref<string | null>(null);
watch(
    () => props.metrics,
    (metrics) => {
        values.value = Object.fromEntries(
            metrics.map((entry) => [
                entry.metric.key,
                toFormValue(entry.record?.value),
            ]),
        );
        notes.value = Object.fromEntries(
            metrics.map((entry) => [
                entry.metric.key,
                entry.record?.note ?? '',
            ]),
        );
    },
);

watch(
    () => props.date,
    (date) => {
        importForm.date = date;
        importForm.pdf = null;
        importForm.clearErrors();
    },
);

function onBodyPdfChange(event: Event): void {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.files === null) {
        return;
    }

    importForm.pdf = input.files[0] ?? null;
}

function importBodyPdf(): void {
    importForm.post('/records/body-measurements/import', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            importForm.reset('pdf');
        },
    });
}

function formatBodyNumber(
    value: number | null,
    digits: number,
    suffix: string,
): string {
    if (value === null) {
        return '--';
    }

    return `${value.toLocaleString('ja-JP', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    })}${suffix}`;
}

function metricValue(list: DailyMetricEntry[], key: string): number | null {
    const entry = list.find((item) => item.metric.key === key);

    if (!entry?.record?.value) {
        return null;
    }

    return Number(entry.record.value);
}

function formatDisplay(key: string, value: number | null): string {
    if (value === null || Number.isNaN(value)) {
        return '—';
    }

    if (key === 'sleep_minutes') {
        return formatSleepMinutes(value);
    }

    if (key === 'pain_level' || key === 'fatigue_level') {
        return `${Math.round(value)} / 5`;
    }

    return value.toLocaleString('ja-JP', { maximumFractionDigits: 1 });
}

function toneForDelta(key: string, diff: number): DeltaTone {
    const direction = higherIsBetter[key];

    if (direction === null || direction === undefined) {
        return 'neutral';
    }

    const improved = direction ? diff > 0 : diff < 0;

    return improved ? 'good' : 'bad';
}

function deltaInfo(key: string): DeltaInfo | null {
    const today = metricValue(props.metrics, key);
    const prev = metricValue(props.previousMetrics, key);

    if (today === null || prev === null) {
        return null;
    }

    const diff = today - prev;

    if (Math.abs(diff) < 0.05) {
        return { text: '変化なし（前日比）', tone: 'neutral' };
    }

    if (key === 'sleep_minutes') {
        return {
            text: `${formatSleepDelta(diff)}（前日比）`,
            tone: toneForDelta(key, diff),
        };
    }

    const sign = diff > 0 ? '▲' : '▼';
    const abs = Math.abs(diff).toLocaleString('ja-JP', {
        maximumFractionDigits: 1,
    });

    return {
        text: `${sign} ${abs}（前日比）`,
        tone: toneForDelta(key, diff),
    };
}

const clamp = (value: number, min: number, max: number): number =>
    Math.min(max, Math.max(min, value));

/**
 * 総合コンディション（0-100）。
 * 回復・体調のシグナル（痛み・疲労・睡眠）を 0-100 に正規化して平均する。
 * 痛み/疲労は低いほど良い（1→100, 5→0）、睡眠は 8 時間=100 を上限とする。
 * 入力が 1 つも無ければ null（未算出）。
 */
function conditionScore(list: DailyMetricEntry[]): number | null {
    const pain = metricValue(list, 'pain_level');
    const fatigue = metricValue(list, 'fatigue_level');
    const sleep = metricValue(list, 'sleep_minutes');

    const parts: number[] = [];

    if (pain !== null) {
        parts.push(((5 - clamp(pain, 1, 5)) / 4) * 100);
    }

    if (fatigue !== null) {
        parts.push(((5 - clamp(fatigue, 1, 5)) / 4) * 100);
    }

    if (sleep !== null) {
        parts.push(clamp(sleep / 480, 0, 1) * 100);
    }

    if (parts.length === 0) {
        return null;
    }

    return Math.round(
        parts.reduce((sum, part) => sum + part, 0) / parts.length,
    );
}

const overall = computed(() => {
    const today = conditionScore(props.metrics);
    const prev = conditionScore(props.previousMetrics);

    let delta: DeltaInfo | null = null;

    if (today !== null && prev !== null) {
        const diff = today - prev;

        if (Math.abs(diff) < 1) {
            delta = { text: '変化なし（前日比）', tone: 'neutral' };
        } else {
            const sign = diff > 0 ? '▲' : '▼';
            delta = {
                text: `${sign} ${Math.abs(diff)}（前日比）`,
                tone: diff > 0 ? 'good' : 'bad',
            };
        }
    }

    return {
        score: today,
        display: today === null ? '—' : String(today),
        percent: today ?? 0,
        delta,
    };
});

const primaryMetrics = computed(() =>
    props.metrics.filter((entry) => PRIMARY_KEYS.has(entry.metric.key)),
);

const advancedMetrics = computed(() =>
    props.metrics.filter((entry) => !PRIMARY_KEYS.has(entry.metric.key)),
);

const statusCards = computed(() =>
    primaryMetrics.value.map((entry) => {
        const today = metricValue(props.metrics, entry.metric.key);

        return {
            key: entry.metric.key,
            label: metricLabel(entry.metric.key, entry.metric.label),
            unit: entry.metric.unit,
            display: formatDisplay(entry.metric.key, today),
            delta: deltaInfo(entry.metric.key),
            icon: metricIcons[entry.metric.key] ?? Activity,
            showUnit:
                today !== null &&
                entry.metric.key !== 'sleep_minutes' &&
                entry.metric.key !== 'pain_level' &&
                entry.metric.key !== 'fatigue_level',
            filled: today !== null,
        };
    }),
);

const hasAnyPrimaryInput = computed(() =>
    statusCards.value.some((card) => card.filled),
);

const hasChartData = computed(() =>
    Object.values(props.chartSeries).some((points) => points.length > 0),
);

const sleepHours = computed({
    get(): string {
        const minutes = Number(values.value.sleep_minutes || 0);

        if (!values.value.sleep_minutes) {
            return '';
        }

        return String(Math.floor(minutes / 60));
    },
    set(hours: string): void {
        const h = Number(hours || 0);
        const m = Number(sleepMinutesPart.value || 0);
        values.value.sleep_minutes = String(h * 60 + m);
    },
});

const sleepMinutesPart = computed({
    get(): string {
        const minutes = Number(values.value.sleep_minutes || 0);

        if (!values.value.sleep_minutes) {
            return '';
        }

        return String(minutes % 60);
    },
    set(mins: string): void {
        const h = Number(sleepHours.value || 0);
        const m = Number(mins || 0);
        values.value.sleep_minutes = String(h * 60 + m);
    },
});

/** What 1 and 5 mean on the 1–5 scales, shown under the buttons. */
const scaleHints: Record<string, [string, string]> = {
    pain_level: ['なし', '強い'],
    fatigue_level: ['元気', 'とても疲れている'],
};

const openNotes = ref<string[]>([]);

function openNote(key: string): void {
    if (!openNotes.value.includes(key)) {
        openNotes.value = [...openNotes.value, key];
    }
}

/** Yesterday's value as a hint next to each field ("昨日 62.6 kg"). */
function yesterdayLabel(key: string): string | null {
    const value = metricValue(props.previousMetrics, key);

    if (value === null) {
        return null;
    }

    const unit =
        props.metrics.find((entry) => entry.metric.key === key)?.metric.unit ??
        '';
    const showUnit = !['sleep_minutes', 'pain_level', 'fatigue_level'].includes(
        key,
    );

    return showUnit && unit
        ? `${formatDisplay(key, value)} ${unit}`
        : formatDisplay(key, value);
}

function stepValue(key: string, delta: number, step = 1): void {
    const current = Number(values.value[key] || 0);
    const next = Math.max(0, current + delta * step);
    values.value[key] = String(
        Number.isInteger(step) ? Math.round(next) : Math.round(next * 10) / 10,
    );
}

function setScale(key: string, value: number): void {
    values.value[key] = String(value);
}

const chartOption = computed<EChartsCoreOption>(() => {
    const dates = Array.from(
        new Set(
            Object.values(props.chartSeries)
                .flat()
                .map((point) => point.date),
        ),
    ).sort();

    const mapFor = (key: string) =>
        new Map(
            (props.chartSeries[key] ?? []).map((point) => [
                point.date,
                Number(point.value),
            ]),
        );

    const weightMap = mapFor('weight');
    const pitchMap = mapFor('pitch_speed_max');
    const sleepHoursMap = new Map(
        [...mapFor('sleep_minutes').entries()].map(([date, minutes]) => [
            date,
            Math.round((minutes / 60) * 10) / 10,
        ]),
    );

    return {
        grid: { left: 52, right: 52, top: 20, bottom: 56 },
        tooltip: { trigger: 'axis' },
        legend: chartLegend(11, { bottom: 0, left: 'center' }),
        xAxis: {
            type: 'category',
            data: dates,
            axisLabel: chartAxisLabel(11),
            axisLine: chartAxisLine(),
        },
        yAxis: [
            {
                type: 'value',
                name: 'kg / km/h',
                nameLocation: 'end',
                nameGap: 12,
                nameTextStyle: chartAxisLabel(11),
                axisLabel: chartAxisLabel(11),
                splitLine: chartSplitLine(),
                scale: true,
            },
            {
                type: 'value',
                name: '睡眠 時間',
                nameLocation: 'end',
                nameGap: 12,
                nameTextStyle: chartAxisLabel(11),
                axisLabel: chartAxisLabel(11),
                splitLine: { show: false },
                min: 0,
                max: (extent: { max: number }) =>
                    Math.max(10, Math.ceil((extent.max || 0) + 1)),
            },
        ],
        series: [
            {
                name: '体重',
                type: 'line' as const,
                smooth: true,
                yAxisIndex: 0,
                ...chartLineSeriesStyle(CHART_COLORS.primary),
                data: dates.map((date) => weightMap.get(date) ?? null),
                tooltip: {
                    valueFormatter: (value: unknown) =>
                        value == null || value === '' ? '—' : `${value} kg`,
                },
            },
            {
                name: '睡眠時間',
                type: 'line' as const,
                smooth: true,
                yAxisIndex: 1,
                ...chartLineSeriesStyle(CHART_COLORS.secondary),
                data: dates.map((date) => sleepHoursMap.get(date) ?? null),
                tooltip: {
                    valueFormatter: (value: unknown) =>
                        value == null || value === '' ? '—' : `${value} 時間`,
                },
            },
            {
                name: '最高球速',
                type: 'line' as const,
                smooth: true,
                yAxisIndex: 0,
                ...chartLineSeriesStyle(CHART_COLORS.tertiary),
                data: dates.map((date) => pitchMap.get(date) ?? null),
                tooltip: {
                    valueFormatter: (value: unknown) =>
                        value == null || value === '' ? '—' : `${value} km/h`,
                },
            },
        ],
    };
});

async function saveAll(): Promise<void> {
    saving.value = true;
    saveMessage.value = null;

    const records = props.metrics
        .filter(
            (entry) =>
                String(values.value[entry.metric.key] ?? '').trim() !== '',
        )
        .map((entry) => ({
            metric_key: entry.metric.key,
            value: Number(String(values.value[entry.metric.key]).trim()),
            note: String(notes.value[entry.metric.key] ?? '').trim() || null,
        }));

    if (records.length === 0) {
        saveMessage.value = '入力された項目がありません。';
        saving.value = false;

        return;
    }

    if (reflection.value.trim() !== '') {
        const first = records[0];
        first.note = [first.note, `振り返り: ${reflection.value.trim()}`]
            .filter(Boolean)
            .join(' / ');
    }

    try {
        await apiFetch('/records/daily', {
            method: 'PUT',
            body: JSON.stringify({
                recorded_on: props.date,
                records,
            }),
        });

        saveMessage.value = '保存しました。';
        void hapticSuccess();
        router.reload({
            only: ['metrics', 'previousMetrics', 'chartSeries', 'date'],
        });
    } catch {
        saveMessage.value = '保存に失敗しました。';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Head title="コンディション" />

    <div class="flex h-full flex-1 flex-col rounded-xl p-4 md:px-6 md:pb-6">
        <div
            class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 md:gap-5"
        >
            <PageTabShell
                title="コンディション"
                subtitle="今日の入力と、過去の推移を分けて見ます"
                :back-href="`/records?date=${date}`"
                back-label="パフォーマンス管理"
            >
                <template #calendar>
                    <DateNavigator
                        compact
                        :date="date"
                        route-url="/records/condition"
                        :reload-only="[
                            'metrics',
                            'previousMetrics',
                            'chartSeries',
                            'date',
                        ]"
                    />
                </template>
                <template #tabs>
                    <PageViewTabs
                        v-model="activeTab"
                        :tabs="viewTabs"
                        aria-label="コンディション表示切替"
                    />
                </template>

                <ConditionTodayStatus
                    v-show="activeTab === 'today'"
                    id="panel-today"
                    role="tabpanel"
                    :overall="overall"
                    :status-cards="statusCards"
                />
                <ConditionTrendsPanel
                    v-show="activeTab === 'trends'"
                    id="panel-trends"
                    role="tabpanel"
                    :has-chart-data="hasChartData"
                    :chart-option="chartOption"
                    :status-cards="statusCards"
                />
                <ConditionSettingsPanel
                    v-show="activeTab === 'settings'"
                    id="panel-settings"
                    role="tabpanel"
                />
            </PageTabShell>

            <!-- 今日（二次ブロック） -->
            <div v-show="activeTab === 'today'" class="flex flex-col gap-4">
                <PageSectionCard
                    padding="none"
                    aria-label="今日のコンディションを記録"
                >
                    <div
                        class="flex flex-col gap-3 border-b border-cd-line px-5 py-4 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div>
                            <h2
                                class="font-sans text-base font-semibold text-cd-ink"
                            >
                                基本の測定を記録
                            </h2>
                            <p class="mt-1 font-sans text-xs text-cd-ink-muted">
                                体重・睡眠・痛み・疲労を先に入力します
                            </p>
                        </div>
                        <BodyStoryExportButton
                            kind="weight"
                            :date="date"
                            label="今日の体重を画像にする"
                        />
                    </div>

                    <ul class="flex flex-col">
                        <li
                            v-for="entry in primaryMetrics"
                            :key="entry.metric.key"
                            class="border-t border-[var(--cd-theme-line-faint)] px-4 py-4 first:border-t-0 sm:px-5"
                        >
                            <div class="flex items-center gap-3">
                                <span
                                    class="cd-condition-icon"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="
                                            metricIcons[entry.metric.key] ??
                                            Activity
                                        "
                                        :size="18"
                                        :stroke-width="1.7"
                                    />
                                </span>
                                <Label
                                    :for="`metric-${entry.metric.key}`"
                                    class="flex-1 font-sans text-[15px] font-bold text-cd-ink"
                                >
                                    {{
                                        metricLabel(
                                            entry.metric.key,
                                            entry.metric.label,
                                        )
                                    }}
                                </Label>
                                <span
                                    v-if="yesterdayLabel(entry.metric.key)"
                                    class="font-sans text-xs text-cd-ink-muted tabular-nums"
                                    >昨日
                                    {{ yesterdayLabel(entry.metric.key) }}</span
                                >
                            </div>

                            <div class="mt-3">
                                <div
                                    v-if="entry.metric.key === 'sleep_minutes'"
                                    class="grid grid-cols-2 gap-3"
                                >
                                    <label class="cd-measure-field">
                                        <Input
                                            :id="`metric-${entry.metric.key}`"
                                            v-model="sleepHours"
                                            type="text"
                                            inputmode="numeric"
                                            placeholder="7"
                                            class="cd-measure-input"
                                        />
                                        <span>時間</span>
                                    </label>
                                    <label class="cd-measure-field">
                                        <Input
                                            v-model="sleepMinutesPart"
                                            type="text"
                                            inputmode="numeric"
                                            placeholder="30"
                                            class="cd-measure-input"
                                            aria-label="睡眠時間（分）"
                                        />
                                        <span>分</span>
                                    </label>
                                </div>

                                <template
                                    v-else-if="
                                        entry.metric.value_type === 'scale_1_5'
                                    "
                                >
                                    <div
                                        class="cd-scale"
                                        role="radiogroup"
                                        :aria-label="
                                            metricLabel(
                                                entry.metric.key,
                                                entry.metric.label,
                                            )
                                        "
                                    >
                                        <button
                                            v-for="n in 5"
                                            :id="
                                                n === 1
                                                    ? `metric-${entry.metric.key}`
                                                    : undefined
                                            "
                                            :key="n"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                values[entry.metric.key] ===
                                                String(n)
                                            "
                                            @click="
                                                setScale(entry.metric.key, n)
                                            "
                                        >
                                            {{ n }}
                                        </button>
                                    </div>
                                    <div
                                        v-if="scaleHints[entry.metric.key]"
                                        class="mt-1.5 flex justify-between px-1 font-sans text-[11px] text-cd-ink-muted"
                                    >
                                        <span
                                            >1
                                            {{
                                                scaleHints[entry.metric.key][0]
                                            }}</span
                                        >
                                        <span
                                            >{{
                                                scaleHints[entry.metric.key][1]
                                            }}
                                            5</span
                                        >
                                    </div>
                                </template>

                                <div v-else class="flex items-center gap-3">
                                    <button
                                        type="button"
                                        class="cd-step-button"
                                        :aria-label="`${metricLabel(entry.metric.key, entry.metric.label)} を減らす`"
                                        @click="
                                            stepValue(
                                                entry.metric.key,
                                                -1,
                                                entry.metric.value_type ===
                                                    'decimal'
                                                    ? 0.1
                                                    : 1,
                                            )
                                        "
                                    >
                                        <Minus :size="18" :stroke-width="2" />
                                    </button>
                                    <label class="cd-measure-field flex-1">
                                        <Input
                                            :id="`metric-${entry.metric.key}`"
                                            v-model="values[entry.metric.key]"
                                            type="text"
                                            :inputmode="
                                                entry.metric.value_type ===
                                                'decimal'
                                                    ? 'decimal'
                                                    : 'numeric'
                                            "
                                            class="cd-measure-input"
                                            placeholder="—"
                                        />
                                        <span>{{ entry.metric.unit }}</span>
                                    </label>
                                    <button
                                        type="button"
                                        class="cd-step-button"
                                        :aria-label="`${metricLabel(entry.metric.key, entry.metric.label)} を増やす`"
                                        @click="
                                            stepValue(
                                                entry.metric.key,
                                                1,
                                                entry.metric.value_type ===
                                                    'decimal'
                                                    ? 0.1
                                                    : 1,
                                            )
                                        "
                                    >
                                        <Plus :size="18" :stroke-width="2" />
                                    </button>
                                </div>
                            </div>

                            <div class="mt-2.5">
                                <Input
                                    v-if="
                                        openNotes.includes(entry.metric.key) ||
                                        notes[entry.metric.key]
                                    "
                                    v-model="notes[entry.metric.key]"
                                    type="text"
                                    placeholder="メモ（任意）"
                                    class="text-sm"
                                    :aria-label="`${metricLabel(entry.metric.key, entry.metric.label)} のメモ`"
                                />
                                <button
                                    v-else
                                    type="button"
                                    class="inline-flex items-center gap-1 font-sans text-xs font-semibold text-[var(--cd-theme-accent)]"
                                    @click="openNote(entry.metric.key)"
                                >
                                    <Plus :size="13" :stroke-width="2" />
                                    メモを追加
                                </button>
                            </div>
                        </li>
                    </ul>

                    <div class="border-t border-cd-line px-4 py-3">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2 py-2 text-left font-sans text-sm font-medium text-cd-ink transition-colors hover:bg-muted/50"
                            @click="showAdvanced = !showAdvanced"
                        >
                            <span>高度な測定（投球・専門）</span>
                            <ChevronDown
                                :size="16"
                                :stroke-width="1.6"
                                class="text-cd-ink-muted transition-transform"
                                :class="{ 'rotate-180': showAdvanced }"
                            />
                        </button>

                        <ul
                            v-if="showAdvanced"
                            class="mt-2 grid gap-3 sm:grid-cols-2"
                        >
                            <li
                                v-for="entry in advancedMetrics"
                                :key="entry.metric.key"
                                class="rounded-xl border border-cd-line bg-cd-surface p-4"
                            >
                                <Label
                                    :for="`metric-${entry.metric.key}`"
                                    class="font-sans text-sm font-semibold text-cd-ink"
                                >
                                    {{
                                        metricLabel(
                                            entry.metric.key,
                                            entry.metric.label,
                                        )
                                    }}
                                    <span
                                        class="ml-1 text-xs font-normal text-cd-ink-muted"
                                        >({{ entry.metric.unit }})</span
                                    >
                                </Label>
                                <div class="mt-3 flex items-center gap-2">
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="outline"
                                        @click="
                                            stepValue(
                                                entry.metric.key,
                                                -1,
                                                entry.metric.value_type ===
                                                    'decimal'
                                                    ? 0.1
                                                    : 1,
                                            )
                                        "
                                    >
                                        <Minus :size="14" :stroke-width="1.6" />
                                    </Button>
                                    <Input
                                        :id="`metric-${entry.metric.key}`"
                                        v-model="values[entry.metric.key]"
                                        type="text"
                                        class="text-center"
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="outline"
                                        @click="
                                            stepValue(
                                                entry.metric.key,
                                                1,
                                                entry.metric.value_type ===
                                                    'decimal'
                                                    ? 0.1
                                                    : 1,
                                            )
                                        "
                                    >
                                        <Plus :size="14" :stroke-width="1.6" />
                                    </Button>
                                </div>
                            </li>
                            <li
                                v-if="advancedMetrics.length === 0"
                                class="rounded-xl border border-dashed border-cd-line px-4 py-6 font-sans text-sm text-cd-ink-muted sm:col-span-2"
                            >
                                投球データや専門測定は、指標が追加されるとここに表示されます。
                            </li>
                        </ul>
                        <p
                            v-else
                            class="mt-1 px-2 pb-1 font-sans text-xs text-cd-ink-muted"
                        >
                            投球データや専門測定は折りたたんでいます
                        </p>
                    </div>

                    <div class="border-t border-cd-line px-5 py-4">
                        <Label
                            for="reflection-note"
                            class="font-sans text-sm font-semibold text-cd-ink"
                            >今日の振り返りメモ</Label
                        >
                        <textarea
                            id="reflection-note"
                            v-model="reflection"
                            rows="2"
                            maxlength="500"
                            class="mt-3 min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 font-sans text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            placeholder="気づきや体調のメモ（任意）"
                        />
                    </div>

                    <div class="border-t border-cd-line px-4 py-4 sm:px-5">
                        <Button
                            type="button"
                            class="h-12 w-full rounded-full font-sans text-base font-bold"
                            :disabled="saving"
                            @click="saveAll"
                        >
                            記録を保存
                            <ArrowRight :size="16" :stroke-width="1.8" />
                        </Button>
                        <p
                            v-if="saveMessage"
                            class="mt-2 text-center font-sans text-sm"
                            :class="
                                saveMessage.includes('失敗')
                                    ? 'text-destructive'
                                    : 'text-cd-moss'
                            "
                        >
                            {{ saveMessage }}
                        </p>
                    </div>
                </PageSectionCard>

                <PageSectionCard aria-label="体組成PDFの取り込み">
                    <div
                        class="flex items-start justify-between gap-3 border-b border-cd-line px-5 py-4"
                    >
                        <div>
                            <h2
                                class="font-sans text-base font-semibold text-cd-ink"
                            >
                                体組成
                            </h2>
                            <p class="mt-1 font-sans text-xs text-cd-ink-muted">
                                EVOLT 360 のPDFを取り込むと、Body Story
                                と徐脂肪体重の推移に使います
                            </p>
                        </div>
                        <BodyStoryExportButton
                            kind="body"
                            :date="date"
                            label="体組成を画像にする"
                        />
                    </div>

                    <div class="flex flex-col gap-4 p-5">
                        <div
                            v-if="bodyMeasurement"
                            class="grid gap-2 font-sans text-sm text-cd-ink sm:grid-cols-2"
                        >
                            <p
                                v-if="
                                    bodyMeasurement.parse_status ===
                                    'needs_review'
                                "
                                class="text-destructive sm:col-span-2"
                            >
                                読み取り結果が不自然なため要確認です。グラフと
                                Body Story には使っていません。
                            </p>
                            <p>
                                体重
                                {{
                                    formatBodyNumber(
                                        bodyMeasurement.weight_kg,
                                        1,
                                        ' kg',
                                    )
                                }}
                            </p>
                            <p>
                                徐脂肪体重
                                {{
                                    formatBodyNumber(
                                        bodyMeasurement.lean_body_mass_kg,
                                        1,
                                        ' kg',
                                    )
                                }}
                            </p>
                            <p>
                                骨格筋量
                                {{
                                    formatBodyNumber(
                                        bodyMeasurement.skeletal_muscle_mass_kg,
                                        1,
                                        ' kg',
                                    )
                                }}
                            </p>
                            <p>
                                体脂肪率
                                {{
                                    formatBodyNumber(
                                        bodyMeasurement.body_fat_percentage,
                                        1,
                                        '%',
                                    )
                                }}
                            </p>
                            <p>
                                体水分量
                                {{
                                    formatBodyNumber(
                                        bodyMeasurement.total_body_water_kg ??
                                            null,
                                        1,
                                        ' kg',
                                    )
                                }}
                            </p>
                        </div>
                        <p v-else class="font-sans text-sm text-cd-ink-muted">
                            この日の体組成はまだ取り込まれていません
                        </p>

                        <div class="flex flex-col gap-2">
                            <Label
                                for="body-composition-pdf"
                                class="font-sans text-sm font-semibold text-cd-ink"
                            >
                                体組成PDF
                            </Label>
                            <label
                                for="body-composition-pdf"
                                class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border border-dashed border-cd-line bg-cd-surface/80 px-4 py-6 font-sans text-sm text-cd-ink-muted transition-colors hover:bg-white/40"
                            >
                                <Upload
                                    :size="20"
                                    :stroke-width="1.6"
                                    class="text-cd-ink"
                                />
                                <span
                                    class="font-sans text-sm font-medium text-cd-ink"
                                >
                                    {{ importForm.pdf?.name ?? 'PDFを選択' }}
                                </span>
                                <span
                                    class="font-sans text-xs text-cd-ink-muted"
                                >
                                    {{
                                        importForm.pdf
                                            ? '別のPDFに変える'
                                            : 'クリックしてファイルを選ぶ'
                                    }}
                                </span>
                                <input
                                    id="body-composition-pdf"
                                    type="file"
                                    accept="application/pdf"
                                    class="sr-only"
                                    @change="onBodyPdfChange"
                                />
                            </label>
                            <p
                                v-if="importForm.errors.pdf"
                                class="font-sans text-sm text-destructive"
                            >
                                {{ importForm.errors.pdf }}
                            </p>
                        </div>

                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                class="font-sans"
                                :disabled="
                                    importForm.processing ||
                                    importForm.pdf === null
                                "
                                @click="importBodyPdf"
                            >
                                PDFを取り込む
                            </Button>
                        </div>
                    </div>
                </PageSectionCard>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-cd-line bg-cd-surface/80 px-4 py-3"
                >
                    <p
                        class="inline-flex items-center gap-2 font-sans text-sm"
                        :class="
                            hasAnyPrimaryInput
                                ? 'text-cd-moss'
                                : 'text-cd-ink-muted'
                        "
                    >
                        <Check
                            v-if="hasAnyPrimaryInput"
                            :size="16"
                            :stroke-width="2"
                        />
                        {{
                            hasAnyPrimaryInput
                                ? '今日のコンディションは入力済み'
                                : 'まだ今日の入力がありません'
                        }}
                    </p>
                    <Link
                        href="/today"
                        class="font-sans text-sm font-medium text-primary underline-offset-2 hover:underline"
                    >
                        → 作戦へ
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
