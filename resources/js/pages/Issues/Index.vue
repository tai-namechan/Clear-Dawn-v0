<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, Plus } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import IssueFilterBar from '@/components/issues/IssueFilterBar.vue';
import IssueForm from '@/components/issues/IssueForm.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import IssueWorkspaceTabs from '@/components/issues/IssueWorkspaceTabs.vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { issueFilterQuery } from '@/lib/issueFilterQuery.mjs';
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

function applyFilters(filters: IssueFilters): void {
    router.get(IssueController.index.url(), issueFilterQuery(filters), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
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

            <IssueWorkspaceTabs current="list" :filters="filters" />

            <IssueFilterBar
                :filters="filters"
                :options="options"
                @apply="applyFilters"
            />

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
