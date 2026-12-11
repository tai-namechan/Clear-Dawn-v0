<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert } from '@lucide/vue';
import { ref } from 'vue';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import IssueFilterBar from '@/components/issues/IssueFilterBar.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import IssueWorkspaceTabs from '@/components/issues/IssueWorkspaceTabs.vue';
import { issueFilterQuery } from '@/lib/issueFilterQuery.mjs';
import { shortDate } from '@/lib/issueGantt.mjs';
import type { IssueFilterOptions, IssueFilters, IssueRow } from '@/types/issue';

/**
 * 課題のボード（issues-proposal.md §7.6）。8 状態の列に、検索条件に合う課題（親も子も）を並べる。
 * 状態はカードの「状態」から選んで変える（ドラッグでは変えない）。読んだ revision を添えて送る。
 */
interface BoardCard extends IssueRow {
    revision: number;
    parent: { id: string; key: string; title: string } | null;
}

const props = defineProps<{
    columns: {
        status: string;
        label: string;
        total: number;
        issues: BoardCard[];
    }[];
    maxCards: number;
    today: string;
    filters: IssueFilters;
    options: IssueFilterOptions;
}>();

const saving = ref<string | null>(null);
const actionError = ref<string | null>(null);

function applyFilters(filters: IssueFilters): void {
    router.get(IssueController.board.url(), issueFilterQuery(filters), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function changeStatus(card: BoardCard, event: Event): void {
    const select = event.target as HTMLSelectElement;
    actionError.value = null;
    saving.value = card.id;

    router.patch(
        IssueController.updateStatus.url(card.id),
        { status: select.value, revision: card.revision },
        {
            preserveScroll: true,
            onError: (errors) => {
                // 保存できなかったときは、選んだ表示を元の状態に戻す（画面と保存の中身をずらさない）。
                select.value = card.status;
                actionError.value =
                    errors.revision ??
                    errors.status ??
                    '状態を変えられませんでした。';
            },
            onFinish: () => (saving.value = null),
        },
    );
}

function isOverdue(card: BoardCard): boolean {
    return (
        card.dueOn !== null &&
        card.dueOn < props.today &&
        card.status !== 'completed'
    );
}

function listUrlFor(status: string): string {
    return IssueController.index.url({
        query: { ...issueFilterQuery(props.filters), status: [status] },
    });
}
</script>

<template>
    <Head title="課題管理 ボード" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4">
            <header>
                <h1 class="text-2xl font-bold">課題管理</h1>
                <p class="text-sm text-[var(--cd-issue-sub)]">
                    いま、どの課題がどの状態にあるか。
                </p>
            </header>

            <IssueWorkspaceTabs current="board" :filters="filters" />

            <IssueFilterBar
                :filters="filters"
                :options="options"
                @apply="applyFilters"
            />

            <p
                v-if="actionError"
                role="alert"
                class="flex items-start gap-2 rounded-md border border-[var(--cd-sem-over)] bg-[var(--cd-issue-surface)] p-3 text-sm text-[var(--cd-sem-over)]"
                data-test="board-error"
            >
                <CircleAlert
                    :size="16"
                    class="mt-0.5 shrink-0"
                    aria-hidden="true"
                />
                {{ actionError }}
            </p>

            <!-- PC は高さに上限を付け、列の中で縦に、ボード全体で横にスクロールする（横のスクロールバーを画面の中に保つ） -->
            <section
                class="cd-issue-scroll -mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 md:mx-0 md:max-h-[calc(100dvh-15rem)] md:min-h-80 md:px-0"
                aria-label="ボード"
                data-test="board"
            >
                <section
                    v-for="column in columns"
                    :key="column.status"
                    class="flex w-[80vw] shrink-0 snap-start flex-col rounded-lg border border-[var(--cd-issue-border)] bg-[var(--cd-issue-canvas)] md:min-h-0 md:w-72"
                    :aria-label="`${column.label}（${column.total} 件）`"
                    :data-test="`board-column-${column.status}`"
                >
                    <h2
                        class="flex items-center justify-between gap-2 border-b border-[var(--cd-issue-border)] px-3 py-2"
                    >
                        <IssueStatusBadge
                            :status="column.status"
                            :label="column.label"
                        />
                        <span
                            class="text-sm font-semibold text-[var(--cd-issue-sub)]"
                            >{{ column.total }} 件</span
                        >
                    </h2>

                    <p
                        v-if="column.issues.length === 0"
                        class="px-3 py-6 text-center text-xs text-[var(--cd-issue-sub)]"
                    >
                        ありません
                    </p>

                    <ul
                        v-else
                        class="cd-issue-scroll space-y-2 p-2 md:min-h-0 md:flex-1 md:overflow-y-auto"
                    >
                        <li
                            v-for="card in column.issues"
                            :key="`${card.id}-${card.revision}`"
                            class="cd-issue-panel space-y-1.5 p-3"
                            :data-test="`board-card-${card.key}`"
                        >
                            <p
                                v-if="card.parent"
                                class="truncate text-xs text-[var(--cd-issue-sub)]"
                            >
                                {{ card.parent.key }}
                                {{ card.parent.title }} の子
                            </p>
                            <Link
                                :href="IssueController.show.url(card.id)"
                                class="cd-issue-link block text-sm font-semibold hover:underline"
                            >
                                {{ card.title }}
                            </Link>
                            <p
                                class="flex flex-wrap gap-x-2 text-xs text-[var(--cd-issue-sub)]"
                            >
                                <span>{{ card.key }}</span>
                                <span
                                    v-if="card.dueOn"
                                    :class="{
                                        'font-semibold text-[var(--cd-sem-over)]':
                                            isOverdue(card),
                                    }"
                                    >期日 {{ shortDate(card.dueOn)
                                    }}{{
                                        isOverdue(card)
                                            ? '（過ぎています）'
                                            : ''
                                    }}</span
                                >
                                <span v-if="card.lifeArea">{{
                                    card.lifeArea.name
                                }}</span>
                            </p>
                            <label
                                class="flex items-center gap-2 pt-1 text-xs text-[var(--cd-issue-sub)]"
                            >
                                状態
                                <select
                                    :value="card.status"
                                    class="cd-issue-field flex-1 px-2 py-1 text-sm"
                                    :disabled="saving === card.id"
                                    :aria-label="`${card.key} ${card.title} の状態`"
                                    :data-test="`board-status-${card.key}`"
                                    @change="changeStatus(card, $event)"
                                >
                                    <option
                                        v-for="status in options.statuses"
                                        :key="status.value"
                                        :value="status.value"
                                    >
                                        {{ status.label }}
                                    </option>
                                </select>
                            </label>
                        </li>
                    </ul>

                    <Link
                        v-if="column.total > column.issues.length"
                        :href="listUrlFor(column.status)"
                        class="cd-issue-link border-t border-[var(--cd-issue-border)] px-3 py-2 text-xs hover:underline"
                    >
                        ほか {{ column.total - column.issues.length }}
                        件（一覧で見る）
                    </Link>
                </section>
            </section>
        </div>
    </div>
</template>
