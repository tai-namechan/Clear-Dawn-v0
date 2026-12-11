<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import IssueFilterBar from '@/components/issues/IssueFilterBar.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import IssueWorkspaceTabs from '@/components/issues/IssueWorkspaceTabs.vue';
import { issueFilterQuery } from '@/lib/issueFilterQuery.mjs';
import type { IssueFilterOptions, IssueFilters } from '@/types/issue';

/**
 * 課題の状況（issues-proposal.md §7.7）。今の件数だけを出す（完了率・進捗の % は作らない）。
 * 件数を押すと、その条件で絞った一覧へ移る。
 */
type Scope = 'all' | 'parents' | 'children';

const props = defineProps<{
    scope: Scope;
    total: number;
    byStatus: { status: string; label: string; count: number }[];
    byLifeArea: { id: string | null; name: string; count: number }[];
    overdue: number;
    noDue: number;
    parents: {
        id: string;
        key: string;
        title: string;
        status: string;
        statusLabel: string;
        childTotal: number;
        childByStatus: Record<string, number>;
    }[];
    parentTotal: number;
    maxParents: number;
    filters: IssueFilters;
    options: IssueFilterOptions;
}>();

const scopes: { value: Scope; label: string; description: string }[] = [
    {
        value: 'all',
        label: '全課題',
        description: '親と子を 1 件ずつ数えています',
    },
    {
        value: 'parents',
        label: '親だけ',
        description: '親（親のない課題）だけを数えています',
    },
    { value: 'children', label: '子だけ', description: '子だけを数えています' },
];

const scopeDescription = computed(
    () => scopes.find((scope) => scope.value === props.scope)?.description,
);

const statusLabels = computed(
    () =>
        new Map(
            props.options.statuses.map((status) => [
                status.value,
                status.label,
            ]),
        ),
);

function visit(changes: { filters?: IssueFilters; scope?: Scope }): void {
    const scope = changes.scope ?? props.scope;

    router.get(
        IssueController.overview.url(),
        {
            ...issueFilterQuery(changes.filters ?? props.filters),
            scope: scope === 'all' ? undefined : scope,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

/** 今の条件に 1 つ足した一覧の URL。 */
function listUrl(changes: Partial<IssueFilters>): string {
    return IssueController.index.url({
        query: issueFilterQuery({ ...props.filters, ...changes }),
    });
}
</script>

<template>
    <Head title="課題管理 状況" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4">
            <header>
                <h1 class="text-2xl font-bold">課題管理</h1>
                <p class="text-sm text-[var(--cd-issue-sub)]">
                    いま、課題がどれだけあって、どこに偏っているか。
                </p>
            </header>

            <IssueWorkspaceTabs current="overview" :filters="filters" />

            <IssueFilterBar
                :filters="filters"
                :options="options"
                @apply="(next) => visit({ filters: next })"
            />

            <div class="flex flex-wrap items-center gap-3">
                <div
                    class="inline-flex overflow-hidden rounded-md border border-[var(--cd-issue-border)] text-sm"
                    role="group"
                    aria-label="数える課題"
                >
                    <button
                        v-for="option in scopes"
                        :key="option.value"
                        type="button"
                        class="px-3 py-1.5"
                        :class="
                            scope === option.value
                                ? 'bg-[var(--cd-issue-primary)] font-semibold text-white'
                                : 'bg-[var(--cd-issue-surface)] text-[var(--cd-issue-ink)]'
                        "
                        :aria-pressed="scope === option.value"
                        :data-test="`overview-scope-${option.value}`"
                        @click="visit({ scope: option.value })"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <p class="text-sm" role="status" data-test="overview-total">
                    <span class="text-2xl font-bold">{{ total }}</span>
                    件
                    <span class="text-[var(--cd-issue-sub)]"
                        >（{{ scopeDescription }}）</span
                    >
                </p>
            </div>

            <section class="cd-issue-panel p-4" aria-labelledby="by-status">
                <h2 id="by-status" class="text-sm font-semibold">状態別</h2>
                <ul
                    class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4"
                    data-test="overview-status"
                >
                    <li v-for="row in byStatus" :key="row.status">
                        <Link
                            :href="listUrl({ status: [row.status] })"
                            class="flex items-center justify-between gap-2 rounded-md border border-[var(--cd-issue-border)] px-3 py-2 hover:bg-[var(--cd-issue-selected)]"
                        >
                            <IssueStatusBadge
                                :status="row.status"
                                :label="row.label"
                            />
                            <span class="text-lg font-bold">{{
                                row.count
                            }}</span>
                        </Link>
                    </li>
                </ul>
            </section>

            <div class="grid gap-4 md:grid-cols-2">
                <section class="cd-issue-panel p-4" aria-labelledby="by-area">
                    <h2 id="by-area" class="text-sm font-semibold">
                        カテゴリー別
                    </h2>
                    <p
                        v-if="byLifeArea.length === 0"
                        class="mt-3 text-sm text-[var(--cd-issue-sub)]"
                    >
                        課題はありません。
                    </p>
                    <ul
                        v-else
                        class="mt-2 divide-y divide-[var(--cd-issue-border)]"
                        data-test="overview-area"
                    >
                        <li v-for="row in byLifeArea" :key="row.id ?? 'none'">
                            <Link
                                :href="listUrl({ life_area: row.id ?? 'none' })"
                                class="flex items-center justify-between py-2 text-sm hover:underline"
                            >
                                <span>{{ row.name }}</span>
                                <span class="font-semibold">{{
                                    row.count
                                }}</span>
                            </Link>
                        </li>
                    </ul>
                </section>

                <section class="cd-issue-panel p-4" aria-labelledby="by-due">
                    <h2 id="by-due" class="text-sm font-semibold">期日</h2>
                    <ul
                        class="mt-2 divide-y divide-[var(--cd-issue-border)]"
                        data-test="overview-due"
                    >
                        <li>
                            <Link
                                :href="listUrl({ due: 'overdue' })"
                                class="flex items-center justify-between py-2 text-sm hover:underline"
                            >
                                <span>期日を過ぎた（完了を除く）</span>
                                <span
                                    class="font-semibold"
                                    :class="{
                                        'text-[var(--cd-sem-over)]':
                                            overdue > 0,
                                    }"
                                    >{{ overdue }}</span
                                >
                            </Link>
                        </li>
                        <li>
                            <Link
                                :href="listUrl({ due: 'none' })"
                                class="flex items-center justify-between py-2 text-sm hover:underline"
                            >
                                <span>期日が未指定</span>
                                <span class="font-semibold">{{ noDue }}</span>
                            </Link>
                        </li>
                    </ul>
                    <p
                        v-if="scope !== 'all'"
                        class="mt-2 text-xs text-[var(--cd-issue-sub)]"
                    >
                        一覧は親ごとにまとめて出すので、親と子の両方が並びます。
                    </p>
                </section>
            </div>

            <section class="cd-issue-panel p-4" aria-labelledby="by-parent">
                <h2 id="by-parent" class="text-sm font-semibold">
                    親ごとの子の状態
                </h2>
                <p class="mt-1 text-xs text-[var(--cd-issue-sub)]">
                    子の件数をそのまま数えています。親の状態は親に付けたもので、子から計算していません。
                </p>
                <p
                    v-if="parents.length === 0"
                    class="mt-3 text-sm text-[var(--cd-issue-sub)]"
                >
                    条件に合う子を持つ課題はありません。
                </p>
                <ul
                    v-else
                    class="mt-2 divide-y divide-[var(--cd-issue-border)]"
                    data-test="overview-parents"
                >
                    <li
                        v-for="parent in parents"
                        :key="parent.id"
                        class="space-y-1.5 py-2.5"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs text-[var(--cd-issue-sub)]">{{
                                parent.key
                            }}</span>
                            <Link
                                :href="IssueController.show.url(parent.id)"
                                class="cd-issue-link min-w-0 flex-1 truncate text-sm font-semibold hover:underline"
                            >
                                {{ parent.title }}
                            </Link>
                            <IssueStatusBadge
                                :status="parent.status"
                                :label="parent.statusLabel"
                            />
                        </div>
                        <p class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="text-[var(--cd-issue-sub)]"
                                >子 {{ parent.childTotal }} 件:</span
                            >
                            <template
                                v-for="status in options.statuses"
                                :key="status.value"
                            >
                                <span
                                    v-if="parent.childByStatus[status.value]"
                                    :class="[
                                        'cd-issue-status',
                                        `cd-issue-status--${status.value}`,
                                    ]"
                                    >{{ statusLabels.get(status.value) }}
                                    {{
                                        parent.childByStatus[status.value]
                                    }}</span
                                >
                            </template>
                        </p>
                    </li>
                </ul>
                <p
                    v-if="parentTotal > parents.length"
                    class="mt-2 text-xs text-[var(--cd-issue-sub)]"
                >
                    ほか {{ parentTotal - parents.length }}
                    件。条件で絞り込んでください。
                </p>
            </section>
        </div>
    </div>
</template>
