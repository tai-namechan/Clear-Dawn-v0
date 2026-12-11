<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import { issueFilterQuery } from '@/lib/issueFilterQuery.mjs';
import type { IssueFilters } from '@/types/issue';

/**
 * 課題管理の画面の切り替え（一覧・ボード・ガント・状況）。検索条件はそのまま引き継ぐ。
 */
const props = defineProps<{
    current: 'list' | 'board' | 'gantt' | 'overview';
    filters: IssueFilters;
}>();

const tabs = computed(() => {
    const query = issueFilterQuery(props.filters);

    return [
        {
            key: 'list',
            label: '一覧',
            href: IssueController.index.url({ query }),
        },
        {
            key: 'board',
            label: 'ボード',
            href: IssueController.board.url({ query }),
        },
        {
            key: 'gantt',
            label: 'ガント',
            href: IssueController.gantt.url({ query }),
        },
        {
            key: 'overview',
            label: '状況',
            href: IssueController.overview.url({ query }),
        },
    ] as const;
});
</script>

<template>
    <nav
        class="flex gap-1 overflow-x-auto overflow-y-hidden border-b border-[var(--cd-issue-border)]"
        aria-label="課題管理の表示"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            class="-mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-semibold"
            :class="
                tab.key === current
                    ? 'border-[var(--cd-issue-primary)] text-[var(--cd-issue-primary-hover)]'
                    : 'border-transparent text-[var(--cd-issue-sub)] hover:text-[var(--cd-issue-ink)]'
            "
            :aria-current="tab.key === current ? 'page' : undefined"
            :data-test="`issue-tab-${tab.key}`"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
