<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, Pencil, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import IssueCommentController from '@/actions/App/Http/Controllers/IssueCommentController';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import InputError from '@/components/InputError.vue';
import IssueForm from '@/components/issues/IssueForm.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { IssueDetail, IssueFormOptions } from '@/types/issue';

/**
 * 課題の詳細（ADR-0014 Stage 3）。項目・親子・コメント・変更履歴を見て、編集・アーカイブする。
 */
const props = defineProps<{
    issue: IssueDetail;
    options: IssueFormOptions;
}>();

const editing = ref(false);
const addingChild = ref(false);
const actionError = ref<string | null>(null);

function setArchived(archived: boolean): void {
    actionError.value = null;
    router.post(
        archived
            ? IssueController.archive.url(props.issue.id)
            : IssueController.restore.url(props.issue.id),
        { revision: props.issue.revision },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.revision ?? null),
        },
    );
}

const commentForm = useForm({ body: '' });

function addComment(): void {
    commentForm.post(IssueCommentController.store.url(props.issue.id), {
        preserveScroll: true,
        onSuccess: () => commentForm.reset(),
    });
}

const editingCommentId = ref<string | null>(null);
const editCommentForm = useForm({ body: '', revision: 0 });
// 本文の入力エラーか、サーバーが返す「ほかの画面で変更された／削除された」（comment）を出す。
const editCommentError = computed(
    () =>
        editCommentForm.errors.body ??
        (editCommentForm.errors as Record<string, string | undefined>).comment,
);

function startEditComment(comment: IssueDetail['comments'][number]): void {
    editingCommentId.value = comment.id;
    editCommentForm.body = comment.body ?? '';
    editCommentForm.revision = comment.revision;
    editCommentForm.clearErrors();
}

function saveComment(commentId: string): void {
    editCommentForm.patch(
        IssueCommentController.update.url({
            issue: props.issue.id,
            comment: commentId,
        }),
        {
            preserveScroll: true,
            onSuccess: () => (editingCommentId.value = null),
        },
    );
}

function deleteComment(comment: IssueDetail['comments'][number]): void {
    if (
        !window.confirm(
            'このコメントを削除しますか？（削除した記録は履歴に残ります）',
        )
    ) {
        return;
    }

    router.delete(
        IssueCommentController.destroy.url({
            issue: props.issue.id,
            comment: comment.id,
        }),
        { data: { revision: comment.revision }, preserveScroll: true },
    );
}

function formatDateTime(value: string | null): string {
    if (value === null) {
        return '';
    }

    return new Date(value).toLocaleString('ja-JP', {
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatMinutes(minutes: number | null): string {
    if (minutes === null) {
        return '未指定';
    }

    return minutes >= 60
        ? `${Math.floor(minutes / 60)}時間${minutes % 60 > 0 ? `${minutes % 60}分` : ''}`
        : `${minutes}分`;
}
</script>

<template>
    <Head :title="`${issue.key} ${issue.title}`" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4">
            <Link
                :href="IssueController.index.url()"
                class="cd-issue-link text-sm hover:underline"
                >← 課題管理</Link
            >

            <header class="cd-issue-panel space-y-3 p-4 md:p-5">
                <p class="text-sm text-[var(--cd-issue-sub)]">
                    {{ issue.key }}
                    <template v-if="issue.parent">
                        ・親:
                        <Link
                            :href="IssueController.show.url(issue.parent.id)"
                            class="cd-issue-link hover:underline"
                            >{{ issue.parent.key }}
                            {{ issue.parent.title }}</Link
                        >
                    </template>
                </p>
                <h1 class="text-xl font-bold md:text-2xl">{{ issue.title }}</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <IssueStatusBadge
                        :status="issue.status"
                        :label="issue.statusLabel"
                    />
                    <span
                        v-if="issue.archived"
                        class="rounded-full bg-[var(--cd-issue-canvas)] px-2 py-0.5 text-xs text-[var(--cd-issue-sub)]"
                        >アーカイブ済み</span
                    >
                </div>
                <div class="flex flex-wrap gap-2 pt-1">
                    <button
                        type="button"
                        class="cd-issue-button inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold"
                        data-test="issue-edit"
                        @click="editing = true"
                    >
                        <Pencil :size="14" aria-hidden="true" />
                        編集
                    </button>
                    <button
                        type="button"
                        class="cd-issue-chip inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm"
                        :data-test="
                            issue.archived ? 'issue-restore' : 'issue-archive'
                        "
                        @click="setArchived(!issue.archived)"
                    >
                        <component
                            :is="issue.archived ? ArchiveRestore : Archive"
                            :size="14"
                            aria-hidden="true"
                        />
                        {{
                            issue.archived ? 'アーカイブから戻す' : 'アーカイブ'
                        }}
                    </button>
                </div>
                <p
                    v-if="actionError"
                    role="alert"
                    class="text-sm text-[var(--cd-sem-over)]"
                >
                    {{ actionError }}
                </p>
            </header>

            <section class="cd-issue-panel p-4 md:p-5" aria-label="項目">
                <dl
                    class="grid grid-cols-[6rem_1fr] gap-x-3 gap-y-2 text-sm md:grid-cols-[6rem_1fr_6rem_1fr]"
                >
                    <dt class="text-[var(--cd-issue-sub)]">カテゴリー</dt>
                    <dd>{{ issue.lifeArea?.name ?? '未分類' }}</dd>
                    <dt class="text-[var(--cd-issue-sub)]">目標</dt>
                    <dd>{{ issue.goal?.name ?? 'なし' }}</dd>
                    <dt class="text-[var(--cd-issue-sub)]">開始日</dt>
                    <dd>{{ issue.startsOn ?? '未指定' }}</dd>
                    <dt class="text-[var(--cd-issue-sub)]">期日</dt>
                    <dd>{{ issue.dueOn ?? '未指定' }}</dd>
                    <dt class="text-[var(--cd-issue-sub)]">優先度</dt>
                    <dd>{{ issue.priority ?? '未指定' }}</dd>
                    <dt class="text-[var(--cd-issue-sub)]">見積</dt>
                    <dd>{{ formatMinutes(issue.estimateMinutes) }}</dd>
                </dl>
                <div class="mt-4 border-t border-[var(--cd-issue-border)] pt-4">
                    <h2 class="text-sm font-semibold">説明</h2>
                    <p
                        class="mt-1 text-sm whitespace-pre-wrap"
                        :class="{
                            'text-[var(--cd-issue-sub)]': !issue.description,
                        }"
                    >
                        {{ issue.description || 'まだ説明はありません。' }}
                    </p>
                </div>
            </section>

            <section
                v-if="!issue.parent"
                class="cd-issue-panel p-4 md:p-5"
                aria-label="子の課題"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">
                        子の課題（{{ issue.children.length }}）
                    </h2>
                    <button
                        type="button"
                        class="cd-issue-chip inline-flex items-center gap-1 rounded-md px-3 py-1.5 text-sm"
                        data-test="issue-add-child"
                        @click="addingChild = true"
                    >
                        <Plus :size="14" aria-hidden="true" />
                        子を追加
                    </button>
                </div>
                <ul
                    v-if="issue.children.length > 0"
                    class="mt-3 divide-y divide-[var(--cd-issue-border)] text-sm"
                >
                    <li
                        v-for="child in issue.children"
                        :key="child.id"
                        class="flex flex-wrap items-center gap-2 py-2"
                        :class="{ 'opacity-60': child.archived }"
                    >
                        <span class="text-xs text-[var(--cd-issue-sub)]">{{
                            child.key
                        }}</span>
                        <Link
                            :href="IssueController.show.url(child.id)"
                            class="cd-issue-link min-w-0 flex-1 hover:underline"
                            >{{ child.title }}</Link
                        >
                        <IssueStatusBadge
                            :status="child.status"
                            :label="child.statusLabel"
                        />
                    </li>
                </ul>
            </section>

            <section class="cd-issue-panel p-4 md:p-5" aria-label="コメント">
                <h2 class="text-base font-semibold">コメント</h2>
                <ul class="mt-3 space-y-3">
                    <li
                        v-for="comment in issue.comments"
                        :key="comment.id"
                        class="rounded-md bg-[var(--cd-issue-canvas)] p-3 text-sm"
                    >
                        <p class="text-xs text-[var(--cd-issue-sub)]">
                            {{ formatDateTime(comment.createdAt) }}
                            <span v-if="comment.edited">（訂正あり）</span>
                        </p>
                        <p
                            v-if="comment.deleted"
                            class="mt-1 text-[var(--cd-issue-sub)] italic"
                        >
                            削除されたコメント（前の本文は履歴に残っています）
                        </p>
                        <template v-else-if="editingCommentId === comment.id">
                            <textarea
                                v-model="editCommentForm.body"
                                rows="3"
                                class="cd-issue-field mt-1 block w-full px-3 py-2"
                            />
                            <InputError
                                class="mt-1"
                                :message="editCommentError"
                            />
                            <div class="mt-2 flex gap-3">
                                <button
                                    type="button"
                                    class="cd-issue-button rounded-md px-3 py-1 text-sm"
                                    :disabled="editCommentForm.processing"
                                    @click="saveComment(comment.id)"
                                >
                                    保存
                                </button>
                                <button
                                    type="button"
                                    class="text-sm text-[var(--cd-issue-sub)] hover:underline"
                                    @click="editingCommentId = null"
                                >
                                    やめる
                                </button>
                            </div>
                        </template>
                        <template v-else>
                            <p class="mt-1 whitespace-pre-wrap">
                                {{ comment.body }}
                            </p>
                            <div class="mt-2 flex gap-3 text-xs">
                                <button
                                    type="button"
                                    class="cd-issue-link hover:underline"
                                    @click="startEditComment(comment)"
                                >
                                    訂正
                                </button>
                                <button
                                    type="button"
                                    class="text-[var(--cd-issue-sub)] hover:underline"
                                    @click="deleteComment(comment)"
                                >
                                    削除
                                </button>
                            </div>
                        </template>
                    </li>
                </ul>
                <form class="mt-3 space-y-2" @submit.prevent="addComment">
                    <label class="block">
                        <span class="sr-only">コメント</span>
                        <textarea
                            v-model="commentForm.body"
                            rows="3"
                            placeholder="コメントを書く"
                            class="cd-issue-field block w-full px-3 py-2 text-sm"
                            data-test="issue-comment-body"
                        />
                    </label>
                    <InputError :message="commentForm.errors.body" />
                    <button
                        type="submit"
                        class="cd-issue-button rounded-md px-3 py-1.5 text-sm font-semibold disabled:opacity-60"
                        :disabled="
                            commentForm.processing ||
                            commentForm.body.trim() === ''
                        "
                        data-test="issue-comment-submit"
                    >
                        コメントする
                    </button>
                </form>
            </section>

            <section class="cd-issue-panel p-4 md:p-5" aria-label="変更履歴">
                <h2 class="text-base font-semibold">変更履歴</h2>
                <ol class="mt-3 space-y-3 text-sm">
                    <li
                        v-for="entry in issue.history"
                        :key="entry.id"
                        class="border-l-2 border-[var(--cd-issue-border)] pl-3"
                    >
                        <p>
                            <span class="font-semibold">{{
                                entry.actionLabel
                            }}</span>
                            <span
                                class="ml-2 text-xs text-[var(--cd-issue-sub)]"
                                >{{ formatDateTime(entry.recordedAt) }}</span
                            >
                        </p>
                        <ul
                            v-if="
                                entry.action !== 'created' &&
                                entry.changes.length > 0
                            "
                            class="mt-1 space-y-0.5 text-xs text-[var(--cd-issue-sub)]"
                        >
                            <li
                                v-for="(change, index) in entry.changes"
                                :key="index"
                            >
                                {{ change.field }}:
                                {{ change.from ?? '（なし）' }} →
                                {{ change.to ?? '（なし）' }}
                            </li>
                        </ul>
                    </li>
                </ol>
            </section>
        </div>

        <Dialog :open="editing" @update:open="(value) => (editing = value)">
            <DialogContent
                class="cd-issue-workspace max-h-[92vh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-xl bg-[var(--cd-issue-canvas)]"
            >
                <DialogHeader>
                    <DialogTitle class="text-lg font-semibold"
                        >{{ issue.key }} を編集</DialogTitle
                    >
                </DialogHeader>
                <IssueForm
                    :options="options"
                    :issue="issue"
                    @saved="editing = false"
                    @cancel="editing = false"
                />
            </DialogContent>
        </Dialog>

        <Dialog
            :open="addingChild"
            @update:open="(value) => (addingChild = value)"
        >
            <DialogContent
                class="cd-issue-workspace max-h-[92vh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-xl bg-[var(--cd-issue-canvas)]"
            >
                <DialogHeader>
                    <DialogTitle class="text-lg font-semibold"
                        >{{ issue.key }} の子を追加</DialogTitle
                    >
                </DialogHeader>
                <IssueForm
                    :options="{
                        ...options,
                        canHaveParent: true,
                        parents: [
                            {
                                id: issue.id,
                                label: `${issue.key} ${issue.title}`,
                            },
                        ],
                    }"
                    :default-parent-id="issue.id"
                    @saved="addingChild = false"
                    @cancel="addingChild = false"
                />
            </DialogContent>
        </Dialog>
    </div>
</template>
