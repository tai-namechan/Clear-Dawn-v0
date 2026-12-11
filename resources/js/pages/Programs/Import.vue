<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleAlert, ClipboardCopy, FileJson, FileUp } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProgramImportController from '@/actions/App/Http/Controllers/ProgramImportController';
import InputError from '@/components/InputError.vue';
import PageSectionCard from '@/components/PageSectionCard.vue';
import PageTitleOrnament from '@/components/PageTitleOrnament.vue';
import { Button } from '@/components/ui/button';
import {
    describePlanError,
    fixRequestForAi,
} from '@/lib/planImportGuidance.mjs';
import { planImportInstructions } from '@/lib/planImportInstructions';
import { index as programsIndex } from '@/routes/programs';
import { create as importCreate } from '@/routes/programs/import';

interface Summary {
    name: string;
    startsOn: string;
    endsOn: string;
    weekCount: number;
    phases: { name: string; intent: string; weeks: string }[];
    days: {
        code: string;
        name: string;
        when: string;
        stepCount: number;
        itemCount: number;
    }[];
    items: { total: number; reused: number; created: number };
    weekPrescriptionCount: number;
    constraintCount: number;
    existingProgram: { id: string; name: string } | null;
    separateName: string | null;
}

const props = defineProps<{
    token: string | null;
    planErrors: string[];
    planWarnings: string[];
    summary: Summary | null;
    /** この画面が見せている登録先の指紋。登録のときに送り返す（ImportPlanService::targetFingerprint） */
    targetFingerprint: string | null;
    expired: boolean;
    example: string;
}>();

const copied = ref(false);
const showExample = ref(false);

async function copyInstructions(): Promise<void> {
    await navigator.clipboard.writeText(planImportInstructions(props.example));
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 2500);
}

const describedErrors = computed(() => props.planErrors.map(describePlanError));
/** 保存されない項目の場所（「プログラム の goal」など）を 1 行にまとめる。 */
const ignoredFields = computed(() =>
    props.planWarnings
        .map(describePlanError)
        .map((warning) => warning.place ?? warning.message)
        .join('、'),
);
const fixRequestCopied = ref(false);

async function copyFixRequest(): Promise<void> {
    await navigator.clipboard.writeText(fixRequestForAi(props.planErrors));
    fixRequestCopied.value = true;
    window.setTimeout(() => (fixRequestCopied.value = false), 2500);
}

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
    loadForm.post(ProgramImportController.preview.url(), {
        forceFormData: true,
    });
}

const storeForm = useForm({
    token: props.token ?? '',
    mode: props.summary?.existingProgram ? 'version' : 'new',
    target: props.targetFingerprint ?? '',
});

// 読み込み → プレビューは同じ画面のまま props だけが変わる（画面の状態は残る）ので、新しいプレビューに合わせ直す。
// 値（文字列）ごとに見張り、変わったときだけ合わせる（エラーで戻っただけなら、選んだ登録方法を変えない）。
watch(
    () => props.token,
    (token) => {
        storeForm.token = token ?? '';
        storeForm.mode = props.summary?.existingProgram ? 'version' : 'new';
        storeForm.clearErrors();
    },
);

// 登録先が変わって表示し直したとき（同じ名前のプログラムが増えた・消えた）は、登録方法を既定に戻す。
watch(
    () => props.summary?.existingProgram?.id ?? null,
    (existingProgramId) => {
        storeForm.mode = existingProgramId ? 'version' : 'new';
    },
);

watch(
    () => props.targetFingerprint,
    (fingerprint) => {
        storeForm.target = fingerprint ?? '';
    },
);

/** 登録を押したあとにサーバーが返したエラー（押した場所のそばにまとめて出す）。 */
const storeErrors = computed(() =>
    Object.values(storeForm.errors).filter(
        (message): message is string => typeof message === 'string',
    ),
);

function store(): void {
    // エラーで戻ったときに、押したボタン（とそばのエラー）が見えている位置のままにする。
    storeForm.post(ProgramImportController.store.url(), {
        preserveScroll: 'errors',
    });
}
</script>

<template>
    <Head title="計画を取り込む" />

    <div class="flex h-full flex-1 flex-col rounded-xl p-4 md:px-6 md:pb-6">
        <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4">
            <PageSectionCard hero>
                <Link
                    :href="programsIndex()"
                    class="mb-3 inline-flex items-center gap-2 font-sans text-sm font-medium text-cd-ink-muted transition-colors hover:text-primary"
                >
                    ← プログラム
                </Link>
                <PageTitleOrnament
                    title="計画を取り込む"
                    subtitle="ChatGPT や Claude に作ってもらった計画（JSON）を、プログラムとして登録します。"
                    align="left"
                />
            </PageSectionCard>

            <template v-if="summary === null">
                <PageSectionCard v-if="planErrors.length > 0">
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
                                    planErrors.length
                                }}
                                件）
                            </h2>
                            <p class="mt-1 text-sm text-cd-ink">
                                何も登録していません。下のボタンで直してほしいことをコピーし、計画を作った
                                ChatGPT / Claude の会話に貼り付けると、直した
                                JSON を返してもらえます。それを下の「2.
                                取り込む」でもう一度読み込んでください。
                            </p>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            data-test="copy-fix-request"
                            @click="copyFixRequest"
                        >
                            <ClipboardCopy aria-hidden="true" />
                            AI に直してもらう文をコピー
                        </Button>
                        <span
                            v-if="fixRequestCopied"
                            role="status"
                            class="text-sm text-cd-ink-muted"
                        >
                            コピーしました
                        </span>
                    </div>
                    <ul
                        class="mt-4 divide-y divide-cd-line text-sm"
                        data-test="plan-errors"
                    >
                        <li
                            v-for="(error, index) in describedErrors"
                            :key="index"
                            class="py-2"
                        >
                            <span
                                v-if="error.place"
                                class="block text-xs font-semibold break-all text-cd-ink-muted"
                                >{{ error.place }}</span
                            >
                            <span class="break-all text-cd-ink">{{
                                error.message
                            }}</span>
                        </li>
                    </ul>
                </PageSectionCard>

                <PageSectionCard>
                    <h2 class="text-base font-semibold text-cd-ink">
                        1. AI に計画を作ってもらう
                    </h2>
                    <p class="mt-1 text-sm leading-relaxed text-cd-ink-muted">
                        説明をコピーして ChatGPT / Claude
                        に貼り付け、最後に希望（期間・目標・曜日・使える時間など）を書き足して送ってください。返ってきた
                        JSON を下で取り込みます。
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            data-test="copy-instructions"
                            @click="copyInstructions"
                        >
                            <ClipboardCopy aria-hidden="true" />
                            AI への説明をコピー
                        </Button>
                        <span
                            v-if="copied"
                            role="status"
                            class="text-sm text-cd-ink-muted"
                        >
                            コピーしました
                        </span>
                        <button
                            type="button"
                            class="text-sm text-primary underline-offset-4 hover:underline"
                            :aria-expanded="showExample"
                            @click="showExample = !showExample"
                        >
                            {{ showExample ? '例を隠す' : '例を見る' }}
                        </button>
                    </div>
                    <pre
                        v-if="showExample"
                        class="mt-3 max-h-80 overflow-auto rounded-xl bg-[var(--cd-theme-tile)] p-3 text-xs leading-relaxed text-cd-ink"
                        >{{ example }}</pre>
                </PageSectionCard>

                <PageSectionCard>
                    <h2 class="text-base font-semibold text-cd-ink">
                        2. 取り込む
                    </h2>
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
                            <span class="text-sm font-medium text-cd-ink"
                                >ファイルを選ぶ（.json）</span
                            >
                            <div class="mt-1 flex flex-wrap items-center gap-3">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-[var(--cd-theme-accent-soft)] px-3 py-2 text-sm font-medium text-[var(--cd-theme-accent)] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[var(--cd-theme-focus-ring)]"
                                >
                                    <FileJson :size="16" aria-hidden="true" />
                                    ファイルを選ぶ
                                    <input
                                        type="file"
                                        accept=".json,application/json"
                                        ref="fileInput"
                                        class="sr-only"
                                        data-test="plan-file"
                                        @change="onFileChange"
                                    />
                                </label>
                                <span class="text-sm text-cd-ink-muted">{{
                                    loadForm.file?.name ?? '選んでいません'
                                }}</span>
                            </div>
                            <InputError
                                class="mt-1"
                                :message="loadForm.errors.file"
                            />
                        </div>
                        <label class="block">
                            <span class="text-sm font-medium text-cd-ink"
                                >または、中身を貼り付ける</span
                            >
                            <textarea
                                v-model="loadForm.content"
                                rows="8"
                                class="mt-1 block w-full rounded-xl border border-cd-line bg-[var(--cd-theme-field)] p-3 font-mono text-xs text-cd-ink"
                                placeholder='{ "format": "clear-dawn-plan", "version": 1, … }'
                                data-test="plan-content"
                            />
                            <InputError
                                class="mt-1"
                                :message="loadForm.errors.content"
                            />
                        </label>
                        <Button
                            type="submit"
                            :disabled="
                                loadForm.processing ||
                                (loadForm.file === null &&
                                    loadForm.content.trim() === '')
                            "
                            data-test="load-plan"
                        >
                            <FileUp aria-hidden="true" />
                            読み込む
                        </Button>
                    </form>
                </PageSectionCard>
            </template>

            <PageSectionCard v-else data-test="plan-summary">
                <h2 class="text-base font-semibold text-cd-ink">
                    3. 中身を確かめる
                </h2>
                <dl
                    class="mt-3 grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm"
                >
                    <dt class="text-cd-ink-muted">名前</dt>
                    <dd class="font-semibold text-cd-ink">
                        {{ summary.name }}
                    </dd>
                    <dt class="text-cd-ink-muted">期間</dt>
                    <dd class="text-cd-ink">
                        {{ summary.startsOn }} 〜 {{ summary.endsOn }}（{{
                            summary.weekCount
                        }}
                        週）
                    </dd>
                    <dt class="text-cd-ink-muted">フェーズ</dt>
                    <dd class="text-cd-ink">
                        <span
                            v-for="(phase, index) in summary.phases"
                            :key="index"
                            class="mr-3 inline-block"
                        >
                            {{ phase.name }}（{{ phase.intent }}・{{
                                phase.weeks
                            }}）
                        </span>
                    </dd>
                    <dt class="text-cd-ink-muted">種目</dt>
                    <dd class="text-cd-ink" data-test="item-counts">
                        {{ summary.items.total }} 個
                    </dd>
                    <dt class="text-cd-ink-muted">週ごとの指示</dt>
                    <dd class="text-cd-ink">
                        {{ summary.weekPrescriptionCount }} 件
                    </dd>
                    <dt class="text-cd-ink-muted">ルール</dt>
                    <dd class="text-cd-ink">
                        {{ summary.constraintCount }} 件
                    </dd>
                </dl>

                <h3 class="mt-5 text-sm font-semibold text-cd-ink">DAY</h3>
                <ul class="mt-2 divide-y divide-cd-line text-sm">
                    <li
                        v-for="day in summary.days"
                        :key="day.code"
                        class="flex flex-wrap items-baseline gap-x-3 py-2"
                    >
                        <span class="font-semibold text-cd-ink">{{
                            day.code
                        }}</span>
                        <span class="text-cd-ink">{{ day.name }}</span>
                        <span class="text-xs text-cd-ink-muted"
                            >{{ day.when }}・STEP {{ day.stepCount }}・種目
                            {{ day.itemCount }}</span
                        >
                    </li>
                </ul>

                <form class="mt-5 space-y-4" @submit.prevent="store">
                    <p
                        v-if="planWarnings.length > 0"
                        class="text-xs leading-relaxed text-cd-ink-muted"
                        data-test="plan-warnings"
                    >
                        この形式にない項目は保存されません（{{
                            ignoredFields
                        }}）。
                    </p>

                    <fieldset
                        v-if="summary.existingProgram"
                        class="rounded-xl border border-cd-line p-3"
                    >
                        <legend class="px-1 text-sm font-semibold text-cd-ink">
                            「{{
                                summary.existingProgram.name
                            }}」がすでにあります
                        </legend>
                        <label class="flex items-start gap-2 py-1 text-sm">
                            <input
                                v-model="storeForm.mode"
                                type="radio"
                                value="version"
                                class="mt-1"
                                data-test="mode-version"
                            />
                            <span
                                >新しい版として取り込む（前の版と、実行済みの記録は残ります）</span
                            >
                        </label>
                        <label class="flex items-start gap-2 py-1 text-sm">
                            <input
                                v-model="storeForm.mode"
                                type="radio"
                                value="new"
                                class="mt-1"
                                data-test="mode-new"
                            />
                            <span
                                >別のプログラムとして追加する（「{{
                                    summary.separateName
                                }}」になります）</span
                            >
                        </label>
                    </fieldset>
                    <div
                        v-if="storeErrors.length > 0"
                        role="alert"
                        class="rounded-xl border border-[var(--cd-sem-over)] p-3 text-sm text-[var(--cd-sem-over)]"
                        data-test="store-errors"
                    >
                        <p class="font-semibold">登録できませんでした</p>
                        <ul class="mt-1 space-y-1 text-cd-ink">
                            <li v-for="message in storeErrors" :key="message">
                                {{ message }}
                            </li>
                        </ul>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            :disabled="storeForm.processing"
                            data-test="store-plan"
                        >
                            登録する
                        </Button>
                        <Link
                            :href="importCreate()"
                            class="text-sm text-cd-ink-muted underline-offset-4 hover:underline"
                        >
                            やり直す
                        </Link>
                    </div>
                </form>
            </PageSectionCard>
        </div>
    </div>
</template>
