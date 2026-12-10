<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, Plus, Search } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import IssueForm from '@/components/issues/IssueForm.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type {
    IssueFilters,
    IssueFormOptions,
    IssueListItem,
    IssueRow,
} from '@/types/issue';

/**
 * 課題の一覧（ADR-0014 Stage 3）。親（親のない課題）ごとにまとめ、子をその下に開く。
 * 検索条件は URL の query が正（ほかの画面と共有する）。
 */
const props = defineProps<{
    issues: IssueListItem[];
    pagination: {
        total: number;
        currentPage: number;
        lastPage: number;
        previousUrl: string | null;
        nextUrl: string | null;
    };
    filters: IssueFilters;
    options: IssueFormOptions;
}>();

const creating = ref(false);
const query = ref(props.filters.q ?? '');

// PC では子を開いた状態、スマホでは閉じた状態から始める（親の行だけで全体を見渡せるように）。
const expanded = ref<Set<string>>(new Set());
onMounted(() => {
    if (window.matchMedia('(min-width: 768px)').matches) {
        expanded.value = new Set(props.issues.map((issue) => issue.id));
    }
});

function toggle(id: string): void {
    const next = new Set(expanded.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    expanded.value = next;
}

function applyFilters(changes: Partial<IssueFilters>): void {
    const next = { ...props.filters, q: query.value || null, ...changes };

    router.get(
        IssueController.index.url(),
        {
            q: next.q || undefined,
            status: next.status.length > 0 ? next.status : undefined,
            life_area: next.life_area || undefined,
            goal: next.goal || undefined,
            due: next.due || undefined,
            priority: next.priority || undefined,
            archived: next.archived ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function toggleStatus(value: string): void {
    const status = props.filters.status.includes(value)
        ? props.filters.status.filter((item) => item !== value)
        : [...props.filters.status, value];

    applyFilters({ status });
}

function formatMinutes(minutes: number | null): string {
    if (minutes === null) {
        return '—';
    }

    return minutes >= 60
        ? `${Math.floor(minutes / 60)}時間${minutes % 60 > 0 ? `${minutes % 60}分` : ''}`
        : `${minutes}分`;
}

function meta(issue: IssueRow): string {
    return [
        issue.lifeArea?.name,
        issue.dueOn ? `期日 ${issue.dueOn}` : null,
        issue.priority ? `優先度 ${issue.priority}` : null,
    ]
        .filter(Boolean)
        .join(' ・ ');
}
</script>

<template>
    <Head title="課題管理" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">課題管理</h1>
                    <p class="text-sm text-[var(--cd-issue-sub)]">
                        何を解決し、どこまで進んだか。
                    </p>
                </div>
                <button
                    type="button"
                    class="cd-issue-button inline-flex items-center gap-1.5 rounded-md px-4 py-2 text-sm font-semibold"
                    data-test="issue-create"
                    @click="creating = true"
                >
                    <Plus :size="16" aria-hidden="true" />
                    課題を追加
                </button>
            </header>

            <section class="cd-issue-panel space-y-3 p-3" aria-label="絞り込み">
                <form
                    class="flex gap-2"
                    role="search"
                    @submit.prevent="applyFilters({})"
                >
                    <label class="relative flex-1">
                        <span class="sr-only">キー・タイトル・説明で探す</span>
                        <Search
                            :size="16"
                            class="absolute top-1/2 left-2.5 -translate-y-1/2 text-[var(--cd-issue-sub)]"
                            aria-hidden="true"
                        />
                        <input
                            v-model="query"
                            type="search"
                            placeholder="キー・タイトル・説明で探す"
                            class="cd-issue-field w-full py-2 pr-3 pl-8 text-sm"
                            data-test="issue-search"
                        />
                    </label>
                    <button
                        type="submit"
                        class="cd-issue-chip rounded-md px-3 text-sm"
                    >
                        探す
                    </button>
                </form>

                <div
                    class="flex flex-wrap gap-1.5"
                    role="group"
                    aria-label="状態"
                >
                    <button
                        v-for="status in options.statuses"
                        :key="status.value"
                        type="button"
                        class="cd-issue-chip rounded-full px-3 py-1 text-xs"
                        :aria-pressed="filters.status.includes(status.value)"
                        :data-test="`issue-filter-status-${status.value}`"
                        @click="toggleStatus(status.value)"
                    >
                        {{ status.label }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <select
                        :value="filters.life_area ?? ''"
                        aria-label="カテゴリー"
                        class="cd-issue-field px-2 py-1.5"
                        @change="
                            applyFilters({
                                life_area:
                                    ($event.target as HTMLSelectElement)
                                        .value || null,
                            })
                        "
                    >
                        <option value="">すべてのカテゴリー</option>
                        <option value="none">未分類</option>
                        <option
                            v-for="area in options.lifeAreas"
                            :key="area.id"
                            :value="area.id"
                        >
                            {{ area.name }}
                        </option>
                    </select>
                    <select
                        :value="filters.due ?? ''"
                        aria-label="期日"
                        class="cd-issue-field px-2 py-1.5"
                        @change="
                            applyFilters({
                                due: (($event.target as HTMLSelectElement)
                                    .value || null) as IssueFilters['due'],
                            })
                        "
                    >
                        <option value="">期日: すべて</option>
                        <option value="overdue">
                            期日を過ぎた（完了を除く）
                        </option>
                        <option value="none">期日が未指定</option>
                    </select>
                    <label class="inline-flex items-center gap-1.5">
                        <input
                            type="checkbox"
                            :checked="filters.archived"
                            data-test="issue-filter-archived"
                            @change="
                                applyFilters({
                                    archived: (
                                        $event.target as HTMLInputElement
                                    ).checked,
                                })
                            "
                        />
                        アーカイブしたものを見る
                    </label>
                </div>
            </section>

            <p class="text-sm text-[var(--cd-issue-sub)]" role="status">
                {{ pagination.total }} 件（親の課題の数）
            </p>

            <section
                class="cd-issue-panel overflow-hidden"
                aria-label="課題の一覧"
            >
                <p
                    v-if="issues.length === 0"
                    class="px-4 py-10 text-center text-sm text-[var(--cd-issue-sub)]"
                >
                    条件に合う課題はありません。
                </p>

                <div
                    v-else
                    class="hidden grid-cols-[7rem_minmax(0,1fr)_6.5rem_8rem_7rem_5.5rem] gap-3 border-b border-[var(--cd-issue-border)] px-4 py-2 text-xs text-[var(--cd-issue-sub)] md:grid"
                    aria-hidden="true"
                >
                    <span>キー</span><span>タイトル</span><span>状態</span
                    ><span>カテゴリー</span><span>期日</span><span>見積</span>
                </div>

                <ul class="divide-y divide-[var(--cd-issue-border)]">
                    <li
                        v-for="issue in issues"
                        :key="issue.id"
                        :data-test="`issue-row-${issue.key}`"
                    >
                        <div
                            class="cd-issue-parent-row flex items-start gap-2 px-3 py-3 md:grid md:grid-cols-[7rem_minmax(0,1fr)_6.5rem_8rem_7rem_5.5rem] md:items-center md:gap-3 md:px-4"
                            :class="{ 'opacity-60': !issue.matched }"
                        >
                            <span
                                class="flex items-center gap-1 text-xs text-[var(--cd-issue-sub)]"
                            >
                                <button
                                    v-if="issue.children.length > 0"
                                    type="button"
                                    class="rounded p-0.5 hover:bg-[var(--cd-issue-wash)]"
                                    :aria-expanded="expanded.has(issue.id)"
                                    :aria-label="`${issue.key} の子を${expanded.has(issue.id) ? '閉じる' : '開く'}`"
                                    @click="toggle(issue.id)"
                                >
                                    <component
                                        :is="
                                            expanded.has(issue.id)
                                                ? ChevronDown
                                                : ChevronRight
                                        "
                                        :size="16"
                                        aria-hidden="true"
                                    />
                                </button>
                                <span v-else class="inline-block w-5" />
                                {{ issue.key }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <Link
                                    :href="IssueController.show.url(issue.id)"
                                    class="cd-issue-link font-semibold hover:underline"
                                >
                                    {{ issue.title }}
                                </Link>
                                <span
                                    v-if="issue.childCount > 0"
                                    class="ml-2 rounded-full bg-[var(--cd-issue-surface)] px-2 py-0.5 text-xs text-[var(--cd-issue-sub)]"
                                    >子 {{ issue.childCount }}</span
                                >
                                <span
                                    class="mt-1 block text-xs text-[var(--cd-issue-sub)] md:hidden"
                                    >{{ meta(issue) }}</span
                                >
                            </span>
                            <span>
                                <IssueStatusBadge
                                    :status="issue.status"
                                    :label="issue.statusLabel"
                                />
                            </span>
                            <span class="hidden truncate text-sm md:block">{{
                                issue.lifeArea?.name ?? '未分類'
                            }}</span>
                            <span class="hidden text-sm md:block">{{
                                issue.dueOn ?? '未指定'
                            }}</span>
                            <span class="hidden text-sm md:block">{{
                                formatMinutes(issue.estimateMinutes)
                            }}</span>
                        </div>

                        <ul
                            v-if="
                                expanded.has(issue.id) &&
                                issue.children.length > 0
                            "
                            class="divide-y divide-[var(--cd-issue-border)] border-t border-[var(--cd-issue-border)]"
                        >
                            <li
                                v-for="child in issue.children"
                                :key="child.id"
                                class="flex items-start gap-2 px-3 py-2.5 pl-10 md:grid md:grid-cols-[7rem_minmax(0,1fr)_6.5rem_8rem_7rem_5.5rem] md:items-center md:gap-3 md:px-4"
                                :data-test="`issue-row-${child.key}`"
                            >
                                <span
                                    class="text-xs text-[var(--cd-issue-sub)] md:pl-6"
                                    >{{ child.key }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <Link
                                        :href="
                                            IssueController.show.url(child.id)
                                        "
                                        class="cd-issue-link hover:underline"
                                    >
                                        {{ child.title }}
                                    </Link>
                                    <span
                                        class="mt-1 block text-xs text-[var(--cd-issue-sub)] md:hidden"
                                        >{{ meta(child) }}</span
                                    >
                                </span>
                                <span>
                                    <IssueStatusBadge
                                        :status="child.status"
                                        :label="child.statusLabel"
                                    />
                                </span>
                                <span
                                    class="hidden truncate text-sm md:block"
                                    >{{
                                        child.lifeArea?.name ?? '未分類'
                                    }}</span
                                >
                                <span class="hidden text-sm md:block">{{
                                    child.dueOn ?? '未指定'
                                }}</span>
                                <span class="hidden text-sm md:block">{{
                                    formatMinutes(child.estimateMinutes)
                                }}</span>
                            </li>
                        </ul>
                    </li>
                </ul>
            </section>

            <nav
                v-if="pagination.lastPage > 1"
                class="flex items-center justify-between text-sm"
                aria-label="ページ"
            >
                <Link
                    v-if="pagination.previousUrl"
                    :href="pagination.previousUrl"
                    class="cd-issue-link"
                    preserve-scroll
                    >← 前へ</Link
                >
                <span v-else />
                <span class="text-[var(--cd-issue-sub)]"
                    >{{ pagination.currentPage }} /
                    {{ pagination.lastPage }}</span
                >
                <Link
                    v-if="pagination.nextUrl"
                    :href="pagination.nextUrl"
                    class="cd-issue-link"
                    preserve-scroll
                    >次へ →</Link
                >
                <span v-else />
            </nav>
        </div>

        <Dialog :open="creating" @update:open="(value) => (creating = value)">
            <DialogContent
                class="cd-issue-workspace max-h-[92vh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-xl bg-[var(--cd-issue-canvas)]"
            >
                <DialogHeader>
                    <DialogTitle class="text-lg font-semibold"
                        >課題を追加</DialogTitle
                    >
                </DialogHeader>
                <IssueForm
                    :options="options"
                    @saved="creating = false"
                    @cancel="creating = false"
                />
            </DialogContent>
        </Dialog>
    </div>
</template>
