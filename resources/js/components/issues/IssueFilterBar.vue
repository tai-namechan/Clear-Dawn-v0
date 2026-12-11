<script setup lang="ts">
import { Search } from '@lucide/vue';
import { ref, watch } from 'vue';
import type { IssueFilters, IssueFormOptions } from '@/types/issue';

/**
 * 課題の絞り込み（一覧・ガントで共通。検索条件は URL の query が正で、変えたら親の画面が読み直す）。
 */
const props = defineProps<{
    filters: IssueFilters;
    options: Pick<IssueFormOptions, 'statuses' | 'lifeAreas'>;
}>();

const emit = defineEmits<{
    apply: [filters: IssueFilters];
}>();

const query = ref(props.filters.q ?? '');

watch(
    () => props.filters.q,
    (q) => {
        query.value = q ?? '';
    },
);

function apply(changes: Partial<IssueFilters>): void {
    emit('apply', { ...props.filters, q: query.value || null, ...changes });
}

function toggleStatus(value: string): void {
    const status = props.filters.status.includes(value)
        ? props.filters.status.filter((item) => item !== value)
        : [...props.filters.status, value];

    apply({ status });
}
</script>

<template>
    <section class="cd-issue-panel space-y-3 p-3" aria-label="絞り込み">
        <form class="flex gap-2" role="search" @submit.prevent="apply({})">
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
            <button type="submit" class="cd-issue-chip rounded-md px-3 text-sm">
                探す
            </button>
        </form>

        <div class="flex flex-wrap gap-1.5" role="group" aria-label="状態">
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
                    apply({
                        life_area:
                            ($event.target as HTMLSelectElement).value || null,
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
                    apply({
                        due: (($event.target as HTMLSelectElement).value ||
                            null) as IssueFilters['due'],
                    })
                "
            >
                <option value="">期日: すべて</option>
                <option value="overdue">期日を過ぎた（完了を除く）</option>
                <option value="none">期日が未指定</option>
            </select>
            <label class="inline-flex items-center gap-1.5">
                <input
                    type="checkbox"
                    :checked="filters.archived"
                    data-test="issue-filter-archived"
                    @change="
                        apply({
                            archived: ($event.target as HTMLInputElement)
                                .checked,
                        })
                    "
                />
                アーカイブしたものを見る
            </label>
        </div>
    </section>
</template>
