<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import IssueFilterBar from '@/components/issues/IssueFilterBar.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import IssueWorkspaceTabs from '@/components/issues/IssueWorkspaceTabs.vue';
import { issueFilterQuery } from '@/lib/issueFilterQuery.mjs';
import {
    ganttColumns,
    ganttPosition,
    issueDateText,
    issueSortKey,
    shortDate,
    todayPosition,
} from '@/lib/issueGantt.mjs';
import type {
    IssueFilters,
    IssueFormOptions,
    IssueListItem,
    IssueRow,
} from '@/types/issue';

/**
 * 課題のガント（issues-proposal.md §7.5）。一覧と同じ検索条件で、期間に重なる課題を出す。読み取りのみ。
 * PC は日付の表、スマホは日付の順のカード。
 */
const props = defineProps<{
    rows: Omit<IssueListItem, 'childCount'>[];
    parentTotal: number;
    maxParents: number;
    undated: IssueRow[];
    undatedTotal: number;
    period: {
        view: 'week' | 'month';
        start: string;
        end: string;
        previous: string;
        next: string;
        today: string;
    };
    filters: IssueFilters;
    options: IssueFormOptions;
}>();

const range = computed(() => ({
    start: props.period.start,
    end: props.period.end,
}));
const columns = computed(() => ganttColumns(props.period.view, range.value));
const today = computed(() => todayPosition(props.period.today, range.value));

/** これより細いバーは、日付をバーの右に出す（%）。 */
const NARROW_BAR_PCT = 12;

/** PC の表の行（親のあとに、その子を字下げして並べる）。 */
const tableRows = computed(() =>
    props.rows.flatMap((parent) => [
        {
            issue: parent,
            depth: 0,
            dimmed: !parent.matched,
            position: ganttPosition(parent, range.value),
            dates: issueDateText(parent),
        },
        ...parent.children.map((child) => ({
            issue: child,
            depth: 1,
            dimmed: false,
            position: ganttPosition(child, range.value),
            dates: issueDateText(child),
        })),
    ]),
);

/** スマホのカード（期間に入る課題だけを、日付の早い順に）。 */
const cards = computed(() =>
    props.rows
        .flatMap((parent): { issue: IssueRow; parent: IssueRow | null }[] => [
            ...(parent.matched ? [{ issue: parent, parent: null }] : []),
            ...parent.children.map((child) => ({ issue: child, parent })),
        ])
        .map((card) => ({
            ...card,
            position: ganttPosition(card.issue, range.value),
            dates: issueDateText(card.issue),
        }))
        .sort((a, b) =>
            issueSortKey(a.issue).localeCompare(issueSortKey(b.issue)),
        ),
);

function visit(changes: {
    filters?: IssueFilters;
    view?: 'week' | 'month';
    start?: string;
}): void {
    router.get(
        IssueController.gantt.url(),
        {
            ...issueFilterQuery(changes.filters ?? props.filters),
            view: changes.view ?? props.period.view,
            start: changes.start ?? props.period.start,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

/** 期間に入らない親の行に出す文（子のために出している親）。 */
function outsideText(issue: IssueRow): string {
    return issue.startsOn === null && issue.dueOn === null
        ? '日付なし'
        : `この期間の外（${issueDateText(issue)}）`;
}

const periodLabel = computed(
    () =>
        `${props.period.start.slice(0, 4)}/${shortDate(props.period.start)} 〜 ${props.period.end.slice(0, 4)}/${shortDate(props.period.end)}`,
);
</script>

<template>
    <Head title="課題管理 ガント" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4">
            <header>
                <h1 class="text-2xl font-bold">課題管理</h1>
                <p class="text-sm text-[var(--cd-issue-sub)]">
                    いつからいつまで、何に取り組むか。
                </p>
            </header>

            <IssueWorkspaceTabs current="gantt" :filters="filters" />

            <IssueFilterBar
                :filters="filters"
                :options="options"
                @apply="(next) => visit({ filters: next })"
            />

            <div class="flex flex-wrap items-center gap-2 text-sm">
                <div
                    class="inline-flex overflow-hidden rounded-md border border-[var(--cd-issue-border)]"
                    role="group"
                    aria-label="表示の単位"
                >
                    <button
                        v-for="option in [
                            { value: 'week', label: '週' },
                            { value: 'month', label: '月' },
                        ] as const"
                        :key="option.value"
                        type="button"
                        class="px-3 py-1.5"
                        :class="
                            period.view === option.value
                                ? 'bg-[var(--cd-issue-primary)] font-semibold text-white'
                                : 'bg-[var(--cd-issue-surface)] text-[var(--cd-issue-ink)]'
                        "
                        :aria-pressed="period.view === option.value"
                        :data-test="`gantt-view-${option.value}`"
                        @click="visit({ view: option.value })"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <button
                    type="button"
                    class="cd-issue-chip rounded-md p-1.5"
                    aria-label="前の期間"
                    data-test="gantt-previous"
                    @click="visit({ start: period.previous })"
                >
                    <ChevronLeft :size="16" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="cd-issue-chip rounded-md px-3 py-1.5"
                    data-test="gantt-today"
                    @click="visit({ start: period.today })"
                >
                    今日
                </button>
                <button
                    type="button"
                    class="cd-issue-chip rounded-md p-1.5"
                    aria-label="次の期間"
                    data-test="gantt-next"
                    @click="visit({ start: period.next })"
                >
                    <ChevronRight :size="16" aria-hidden="true" />
                </button>
                <span class="font-semibold" data-test="gantt-period">{{
                    periodLabel
                }}</span>
            </div>

            <p class="text-sm text-[var(--cd-issue-sub)]" role="status">
                この期間の課題 {{ parentTotal }} 件（親の課題の数）
                <template v-if="parentTotal > rows.length">
                    ・多いため先頭の {{ rows.length }}
                    件だけ出しています。条件で絞り込んでください。
                </template>
            </p>

            <!-- PC: 日付の表 -->
            <section
                class="cd-issue-panel hidden overflow-hidden md:block"
                aria-label="ガント"
                data-test="gantt-table"
            >
                <div
                    class="grid grid-cols-[18rem_minmax(0,1fr)] border-b border-[var(--cd-issue-border)] text-xs text-[var(--cd-issue-sub)]"
                >
                    <div class="px-4 py-2">課題</div>
                    <div class="relative h-10" aria-hidden="true">
                        <div
                            v-for="column in columns"
                            :key="column.key"
                            class="absolute top-0 bottom-0 flex flex-col items-center justify-center border-l border-[var(--cd-issue-border)] leading-tight"
                            :class="{
                                'bg-[#f1f3f4]': column.weekend,
                                'items-start pl-2': period.view === 'month',
                            }"
                            :style="{
                                left: `${column.leftPct}%`,
                                width: `${column.widthPct}%`,
                            }"
                        >
                            <span
                                class="font-semibold text-[var(--cd-issue-ink)]"
                                >{{ column.label }}</span
                            >
                            <span v-if="column.sub">{{ column.sub }}</span>
                        </div>
                        <div
                            v-if="today !== null"
                            class="cd-issue-gantt-today"
                            :style="{ left: `${today}%` }"
                        />
                    </div>
                </div>

                <p
                    v-if="tableRows.length === 0"
                    class="px-4 py-10 text-center text-sm text-[var(--cd-issue-sub)]"
                >
                    この期間に、開始日か期日がある課題はありません。
                </p>

                <div
                    v-for="row in tableRows"
                    :key="row.issue.id"
                    class="grid grid-cols-[18rem_minmax(0,1fr)] border-b border-[var(--cd-issue-border)] last:border-b-0"
                    :class="{ 'opacity-60': row.dimmed }"
                    :data-test="`gantt-row-${row.issue.key}`"
                >
                    <div
                        class="flex min-w-0 items-center gap-2 px-4 py-1.5"
                        :class="{ 'pl-10': row.depth === 1 }"
                    >
                        <span
                            class="shrink-0 text-xs text-[var(--cd-issue-sub)]"
                            >{{ row.issue.key }}</span
                        >
                        <Link
                            :href="IssueController.show.url(row.issue.id)"
                            class="cd-issue-link min-w-0 truncate text-sm hover:underline"
                            :class="{ 'font-semibold': row.depth === 0 }"
                            :title="row.issue.title"
                        >
                            {{ row.issue.title }}
                        </Link>
                        <IssueStatusBadge
                            class="ml-auto shrink-0"
                            :status="row.issue.status"
                            :label="row.issue.statusLabel"
                        />
                    </div>
                    <div class="relative min-h-9">
                        <template v-if="period.view === 'week'">
                            <div
                                v-for="column in columns.filter(
                                    (item) => item.weekend,
                                )"
                                :key="column.key"
                                class="cd-issue-gantt-weekend"
                                :style="{
                                    left: `${column.leftPct}%`,
                                    width: `${column.widthPct}%`,
                                }"
                            />
                        </template>
                        <div
                            v-if="today !== null"
                            class="cd-issue-gantt-today"
                            :style="{ left: `${today}%` }"
                        />
                        <template v-if="row.position">
                            <div
                                v-if="row.position.kind === 'range'"
                                class="cd-issue-gantt-bar"
                                :class="`cd-issue-status--${row.issue.status}`"
                                :style="{
                                    left: `${row.position?.leftPct}%`,
                                    width: `${row.position?.widthPct}%`,
                                }"
                                :data-cut-start="row.position?.cutStart"
                                :data-cut-end="row.position?.cutEnd"
                                :title="`${row.issue.title}（${row.dates}）`"
                                data-test="gantt-bar"
                            >
                                <template
                                    v-if="
                                        row.position.widthPct >= NARROW_BAR_PCT
                                    "
                                    >{{ row.dates }}</template
                                >
                            </div>
                            <span
                                v-if="
                                    row.position.kind === 'range' &&
                                    row.position.widthPct < NARROW_BAR_PCT
                                "
                                class="cd-issue-gantt-label"
                                :class="`cd-issue-status--${row.issue.status}`"
                                :style="{
                                    left: `${row.position.leftPct + row.position.widthPct}%`,
                                    background: 'transparent',
                                    border: 0,
                                }"
                                data-test="gantt-bar-label"
                                >{{ row.dates }}</span
                            >
                            <div
                                v-if="row.position.kind !== 'range'"
                                class="cd-issue-gantt-marker"
                                :class="`cd-issue-status--${row.issue.status}`"
                                :style="{
                                    left: `calc(${row.position?.leftPct}% + ${row.position?.widthPct}% / 2 - 0.3125rem)`,
                                    background: 'transparent',
                                }"
                                :title="`${row.issue.title}（${row.dates}）`"
                                data-test="gantt-marker"
                            >
                                {{ row.dates }}
                            </div>
                        </template>
                        <span
                            v-else
                            class="absolute inset-y-0 left-3 flex items-center text-xs text-[var(--cd-issue-sub)]"
                        >
                            {{ outsideText(row.issue) }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- スマホ: 日付の順のカード -->
            <section
                class="space-y-2 md:hidden"
                aria-label="ガント（日付の順）"
            >
                <p
                    v-if="cards.length === 0"
                    class="cd-issue-panel px-4 py-8 text-center text-sm text-[var(--cd-issue-sub)]"
                >
                    この期間に、開始日か期日がある課題はありません。
                </p>
                <article
                    v-for="card in cards"
                    :key="card.issue.id"
                    class="cd-issue-panel p-3"
                    :data-test="`gantt-card-${card.issue.key}`"
                >
                    <p
                        v-if="card.parent"
                        class="truncate text-xs text-[var(--cd-issue-sub)]"
                    >
                        {{ card.parent.key }} {{ card.parent.title }} の子
                    </p>
                    <div class="flex items-start gap-2">
                        <Link
                            :href="IssueController.show.url(card.issue.id)"
                            class="cd-issue-link min-w-0 flex-1 font-semibold hover:underline"
                        >
                            {{ card.issue.title }}
                        </Link>
                        <IssueStatusBadge
                            class="shrink-0"
                            :status="card.issue.status"
                            :label="card.issue.statusLabel"
                        />
                    </div>
                    <p class="mt-1 text-sm">
                        <span class="text-xs text-[var(--cd-issue-sub)]">{{
                            card.issue.key
                        }}</span>
                        {{ card.dates }}
                    </p>
                    <div
                        class="relative mt-2 h-1.5 rounded-full bg-[var(--cd-issue-canvas)]"
                        aria-hidden="true"
                    >
                        <div
                            v-if="card.position"
                            class="absolute top-0 bottom-0 min-w-1.5 rounded-full"
                            :class="`cd-issue-status--${card.issue.status}`"
                            :style="{
                                left: `${card.position?.leftPct}%`,
                                width: `${card.position?.widthPct}%`,
                                background: 'currentColor',
                            }"
                        />
                        <div
                            v-if="today !== null"
                            class="cd-issue-gantt-today"
                            :style="{ left: `${today}%` }"
                        />
                    </div>
                </article>
            </section>

            <section
                class="cd-issue-panel"
                aria-label="日付未指定"
                data-test="gantt-undated"
            >
                <h2
                    class="border-b border-[var(--cd-issue-border)] px-4 py-2 text-sm font-semibold"
                >
                    日付未指定（{{ undatedTotal }} 件）
                </h2>
                <p
                    v-if="undated.length === 0"
                    class="px-4 py-4 text-sm text-[var(--cd-issue-sub)]"
                >
                    開始日も期日もない課題はありません。
                </p>
                <ul v-else class="divide-y divide-[var(--cd-issue-border)]">
                    <li
                        v-for="issue in undated"
                        :key="issue.id"
                        class="flex items-center gap-2 px-4 py-2"
                    >
                        <span
                            class="shrink-0 text-xs text-[var(--cd-issue-sub)]"
                            >{{ issue.key }}</span
                        >
                        <Link
                            :href="IssueController.show.url(issue.id)"
                            class="cd-issue-link min-w-0 flex-1 truncate text-sm hover:underline"
                        >
                            {{ issue.title }}
                        </Link>
                        <IssueStatusBadge
                            class="shrink-0"
                            :status="issue.status"
                            :label="issue.statusLabel"
                        />
                    </li>
                </ul>
                <p
                    v-if="undatedTotal > undated.length"
                    class="border-t border-[var(--cd-issue-border)] px-4 py-2 text-xs text-[var(--cd-issue-sub)]"
                >
                    ほか
                    {{ undatedTotal - undated.length }}
                    件。条件で絞り込むか、一覧で確かめてください。
                </p>
            </section>
        </div>
    </div>
</template>
