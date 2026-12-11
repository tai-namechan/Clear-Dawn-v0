<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleAlert, ClipboardCopy, FileUp, FileText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import IssueImportController from '@/actions/App/Http/Controllers/IssueImportController';
import InputError from '@/components/InputError.vue';
import IssueStatusBadge from '@/components/issues/IssueStatusBadge.vue';
import IssueWorkspaceTabs from '@/components/issues/IssueWorkspaceTabs.vue';
import { issueDateText } from '@/lib/issueGantt.mjs';
import { issueImportInstructions } from '@/lib/issueImportInstructions';
import {
    describePlanError,
    fixRequestForAi,
} from '@/lib/planImportGuidance.mjs';
import { create as importCreate } from '@/routes/issues/import';

/**
 * 課題の取り込み（docs/product/issue-import.md）。AI に作業を分解してもらった課題を、JSON か CSV でまとめて登録する。
 * 流れは計画の取り込みと同じ（説明をコピー → 貼るかファイルを選ぶ → 確かめて登録）。
 */
interface PreviewRow {
    title: string;
    status: string;
    statusLabel: string;
    startsOn: string | null;
    dueOn: string | null;
}

const props = defineProps<{
    token: string | null;
    importErrors: string[];
    importWarnings: string[];
    summary: {
        total: number;
        parentCount: number;
        childCount: number;
        tree: (PreviewRow & { children: PreviewRow[] })[];
    } | null;
    expired: boolean;
    example: string;
}>();

const copied = ref(false);
const showExample = ref(false);
const fixRequestCopied = ref(false);

async function copyInstructions(): Promise<void> {
    await navigator.clipboard.writeText(issueImportInstructions(props.example));
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 2500);
}

const describedErrors = computed(() =>
    props.importErrors.map(describePlanError),
);

async function copyFixRequest(): Promise<void> {
    await navigator.clipboard.writeText(
        fixRequestForAi(props.importErrors, '課題のファイル'),
    );
    fixRequestCopied.value = true;
    window.setTimeout(() => (fixRequestCopied.value = false), 2500);
}

/** 保存されない項目の場所を 1 行にまとめる。 */
const ignoredFields = computed(() =>
    props.importWarnings
        .map(describePlanError)
        .map((warning) => warning.place ?? warning.message)
        .join('、'),
);

const loadForm = useForm<{ file: File | null; content: string }>({
    file: null,
    content: '',
});
const fileInput = ref<HTMLInputElement | null>(null);

// ファイルと貼り付けは、あとから使った方だけを送る（直した中身を貼っても、前に選んだファイルが読まれないように）。
function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    loadForm.file = input.files?.[0] ?? null;

    if (loadForm.file !== null) {
        loadForm.content = '';
    }
}

watch(
    () => loadForm.content,
    (content) => {
        if (content.trim() !== '' && loadForm.file !== null) {
            loadForm.file = null;

            if (fileInput.value !== null) {
                fileInput.value.value = '';
            }
        }
    },
);

function load(): void {
    loadForm.post(IssueImportController.preview.url(), { forceFormData: true });
}

const storeForm = useForm({ token: props.token ?? '' });

watch(
    () => props.token,
    (token) => {
        storeForm.token = token ?? '';
        storeForm.clearErrors();
    },
);

function store(): void {
    storeForm.post(IssueImportController.store.url(), {
        preserveScroll: 'errors',
    });
}
</script>

<template>
    <Head title="課題管理 取り込み" />

    <div
        class="cd-issue-workspace flex h-full flex-1 flex-col p-4 md:px-6 md:pb-6"
    >
        <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4">
            <header>
                <h1 class="text-2xl font-bold">課題管理</h1>
                <p class="text-sm text-[var(--cd-issue-sub)]">
                    ChatGPT や Claude
                    に作業を分解してもらった課題を、まとめて登録します。
                </p>
            </header>

            <IssueWorkspaceTabs current="import" />

            <template v-if="summary === null">
                <section
                    v-if="importErrors.length > 0"
                    class="cd-issue-panel p-4"
                    aria-label="直すところ"
                >
                    <div
                        role="alert"
                        class="flex items-start gap-2 text-[var(--cd-sem-over)]"
                    >
                        <CircleAlert
                            :size="18"
                            class="mt-0.5 shrink-0"
                            aria-hidden="true"
                        />
                        <div>
                            <h2 class="text-base font-semibold">
                                ファイルに直すところがあります（{{
                                    importErrors.length
                                }}
                                件）
                            </h2>
                            <p class="mt-1 text-sm text-[var(--cd-issue-ink)]">
                                何も登録していません。下のボタンで直してほしいことをコピーし、課題を作った
                                ChatGPT / Claude
                                の会話に貼り付けると、直したものを返してもらえます。それを下の「2.
                                取り込む」でもう一度読み込んでください。
                            </p>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            class="cd-issue-button inline-flex items-center gap-1.5 rounded-md px-4 py-2 text-sm font-semibold"
                            data-test="copy-fix-request"
                            @click="copyFixRequest"
                        >
                            <ClipboardCopy :size="16" aria-hidden="true" />
                            AI に直してもらう文をコピー
                        </button>
                        <span
                            v-if="fixRequestCopied"
                            role="status"
                            class="text-sm text-[var(--cd-issue-sub)]"
                            >コピーしました</span
                        >
                    </div>
                    <ul
                        class="mt-4 divide-y divide-[var(--cd-issue-border)] text-sm"
                        data-test="import-errors"
                    >
                        <li
                            v-for="(error, index) in describedErrors"
                            :key="index"
                            class="py-2"
                        >
                            <span
                                v-if="error.place"
                                class="block text-xs font-semibold break-all text-[var(--cd-issue-sub)]"
                                >{{ error.place }}</span
                            >
                            <span class="break-all">{{ error.message }}</span>
                        </li>
                    </ul>
                </section>

                <section class="cd-issue-panel p-4">
                    <h2 class="text-base font-semibold">
                        1. AI に作業を分解してもらう
                    </h2>
                    <p
                        class="mt-1 text-sm leading-relaxed text-[var(--cd-issue-sub)]"
                    >
                        説明をコピーして ChatGPT / Claude
                        に貼り付け、最後に分解したい作業（目的・期限・わかっていることなど）を書き足して送ってください。カテゴリーは登録したあとに画面から付けます。
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            class="cd-issue-button inline-flex items-center gap-1.5 rounded-md px-4 py-2 text-sm font-semibold"
                            data-test="copy-instructions"
                            @click="copyInstructions"
                        >
                            <ClipboardCopy :size="16" aria-hidden="true" />
                            AI への説明をコピー
                        </button>
                        <span
                            v-if="copied"
                            role="status"
                            class="text-sm text-[var(--cd-issue-sub)]"
                            >コピーしました</span
                        >
                        <button
                            type="button"
                            class="cd-issue-link text-sm hover:underline"
                            :aria-expanded="showExample"
                            @click="showExample = !showExample"
                        >
                            {{ showExample ? '例を隠す' : '例を見る' }}
                        </button>
                    </div>
                    <pre
                        v-if="showExample"
                        class="mt-3 max-h-80 overflow-auto rounded-md bg-[var(--cd-issue-canvas)] p-3 text-xs leading-relaxed"
                        >{{ example }}</pre>
                </section>

                <section class="cd-issue-panel p-4">
                    <h2 class="text-base font-semibold">2. 取り込む</h2>
                    <p
                        v-if="expired"
                        role="alert"
                        class="mt-3 text-sm text-[var(--cd-sem-over)]"
                    >
                        プレビューの有効期限（30
                        分）が切れました。もう一度読み込んでください。
                    </p>
                    <form class="mt-3 space-y-4" @submit.prevent="load">
                        <div>
                            <span class="text-sm font-medium"
                                >ファイルを選ぶ（.json / .csv）</span
                            >
                            <div class="mt-1 flex flex-wrap items-center gap-3">
                                <label
                                    class="cd-issue-chip inline-flex cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-sm has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[var(--cd-issue-primary)]"
                                >
                                    <FileText :size="16" aria-hidden="true" />
                                    ファイルを選ぶ
                                    <input
                                        ref="fileInput"
                                        type="file"
                                        accept=".json,.csv,application/json,text/csv"
                                        class="sr-only"
                                        data-test="import-file"
                                        @change="onFileChange"
                                    />
                                </label>
                                <span
                                    class="text-sm text-[var(--cd-issue-sub)]"
                                    >{{
                                        loadForm.file?.name ?? '選んでいません'
                                    }}</span
                                >
                            </div>
                            <InputError
                                class="mt-1"
                                :message="loadForm.errors.file"
                            />
                        </div>
                        <label class="block">
                            <span class="text-sm font-medium"
                                >または、中身を貼り付ける（JSON か CSV）</span
                            >
                            <textarea
                                v-model="loadForm.content"
                                rows="8"
                                class="cd-issue-field mt-1 block w-full p-3 font-mono text-xs"
                                placeholder='{ "format": "clear-dawn-issues", "version": 1, "issues": [ … ] }'
                                data-test="import-content"
                            />
                            <InputError
                                class="mt-1"
                                :message="loadForm.errors.content"
                            />
                        </label>
                        <button
                            type="submit"
                            class="cd-issue-button inline-flex items-center gap-1.5 rounded-md px-4 py-2 text-sm font-semibold disabled:opacity-50"
                            :disabled="
                                loadForm.processing ||
                                (loadForm.file === null &&
                                    loadForm.content.trim() === '')
                            "
                            data-test="load-import"
                        >
                            <FileUp :size="16" aria-hidden="true" />
                            読み込む
                        </button>
                    </form>
                </section>
            </template>

            <section
                v-else
                class="cd-issue-panel p-4"
                data-test="import-summary"
            >
                <h2 class="text-base font-semibold">3. 中身を確かめる</h2>
                <p class="mt-2 text-sm">
                    <span class="text-xl font-bold">{{ summary.total }}</span>
                    件（親 {{ summary.parentCount }}・子
                    {{
                        summary.childCount
                    }}）を新しく登録します。カテゴリーは未分類になります。
                </p>

                <ul
                    class="mt-3 divide-y divide-[var(--cd-issue-border)] rounded-md border border-[var(--cd-issue-border)]"
                    data-test="import-tree"
                >
                    <li
                        v-for="(parent, index) in summary.tree"
                        :key="index"
                        class="py-2"
                    >
                        <div class="flex flex-wrap items-center gap-2 px-3">
                            <span
                                class="min-w-0 flex-1 text-sm font-semibold"
                                >{{ parent.title }}</span
                            >
                            <span
                                v-if="parent.startsOn || parent.dueOn"
                                class="text-xs text-[var(--cd-issue-sub)]"
                                >{{ issueDateText(parent) }}</span
                            >
                            <IssueStatusBadge
                                :status="parent.status"
                                :label="parent.statusLabel"
                            />
                        </div>
                        <ul v-if="parent.children.length > 0" class="mt-1">
                            <li
                                v-for="(child, childIndex) in parent.children"
                                :key="childIndex"
                                class="flex flex-wrap items-center gap-2 py-1 pr-3 pl-8"
                            >
                                <span class="min-w-0 flex-1 text-sm">{{
                                    child.title
                                }}</span>
                                <span
                                    v-if="child.startsOn || child.dueOn"
                                    class="text-xs text-[var(--cd-issue-sub)]"
                                    >{{ issueDateText(child) }}</span
                                >
                                <IssueStatusBadge
                                    :status="child.status"
                                    :label="child.statusLabel"
                                />
                            </li>
                        </ul>
                    </li>
                </ul>

                <form class="mt-4 space-y-3" @submit.prevent="store">
                    <p
                        v-if="importWarnings.length > 0"
                        class="text-xs leading-relaxed text-[var(--cd-issue-sub)]"
                        data-test="import-warnings"
                    >
                        この形式にない項目は保存されません（{{
                            ignoredFields
                        }}）。
                    </p>
                    <p
                        v-if="storeForm.errors.token"
                        role="alert"
                        class="rounded-md border border-[var(--cd-sem-over)] p-3 text-sm text-[var(--cd-sem-over)]"
                        data-test="store-errors"
                    >
                        {{ storeForm.errors.token }}
                    </p>
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            class="cd-issue-button rounded-md px-4 py-2 text-sm font-semibold disabled:opacity-50"
                            :disabled="storeForm.processing"
                            data-test="store-import"
                        >
                            登録する
                        </button>
                        <Link
                            :href="importCreate()"
                            class="text-sm text-[var(--cd-issue-sub)] hover:underline"
                        >
                            やり直す
                        </Link>
                    </div>
                </form>
            </section>
        </div>
    </div>
</template>
