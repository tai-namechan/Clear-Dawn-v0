<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CircleAlert, ClipboardCopy, FileJson, FileUp } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProgramImportController from '@/actions/App/Http/Controllers/ProgramImportController';
import InputError from '@/components/InputError.vue';
import PageSectionCard from '@/components/PageSectionCard.vue';
import PageTitleOrnament from '@/components/PageTitleOrnament.vue';
import { Button } from '@/components/ui/button';
import { planImportInstructions } from '@/lib/planImportInstructions';
import {
    routineItemCategoryLabels,
    trackingTypeLabels,
} from '@/lib/routineConstants';
import { index as programsIndex } from '@/routes/programs';
import { create as importCreate } from '@/routes/programs/import';
import type { RoutineItemCategory, TrackingType } from '@/types/routine';

/** 新しく作るときの選択値（PlanImportItemMatcher::CHOICE_NEW） */
const CHOICE_NEW = 'new';

interface ItemCandidate {
    id: string;
    name: string;
    category: RoutineItemCategory;
    tracking: TrackingType;
    compatible: boolean;
    reason: string | null;
}

interface ItemMatch {
    key: string;
    name: string;
    category: RoutineItemCategory;
    tracking: TrackingType;
    defaultChoice: string | null;
    candidates: ItemCandidate[];
}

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
    items: {
        total: number;
        newNames: string[];
        newCount: number;
        matches: ItemMatch[];
    };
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

/** 既存の種目に候補がある種目の、最初の選択（使える候補が 1 つならそれ、使える候補がなければ新しく作る、複数なら未選択）。 */
function initialItemChoices(summary: Summary | null): Record<string, string> {
    const choices: Record<string, string> = {};

    for (const match of summary?.items.matches ?? []) {
        if (match.defaultChoice !== null) {
            choices[match.key] = match.defaultChoice;
        }
    }

    return choices;
}

const storeForm = useForm({
    token: props.token ?? '',
    mode: props.summary?.existingProgram ? 'version' : 'new',
    items: initialItemChoices(props.summary),
    accept_ignored: false,
});

// 読み込み → プレビューは同じ画面のまま props だけが変わる（画面の状態は残る）ので、新しいプレビューに合わせ直す。
watch(
    () => props.token,
    (token) => {
        storeForm.token = token ?? '';
        storeForm.mode = props.summary?.existingProgram ? 'version' : 'new';
        storeForm.items = initialItemChoices(props.summary);
        storeForm.accept_ignored = false;
        storeForm.clearErrors();
    },
);

/** 選び終わっていない種目（使える候補が複数あって、まだどれも選んでいない）。 */
const unchosenItems = computed(() =>
    (props.summary?.items.matches ?? []).filter(
        (match) => storeForm.items[match.key] === undefined,
    ),
);

/** 既存の種目を使う数 / 新しく作る数（選択に合わせて変わる）。 */
const itemCounts = computed(() => {
    const matches = props.summary?.items.matches ?? [];
    const reused = matches.filter((match) => {
        const choice = storeForm.items[match.key];

        return choice !== undefined && choice !== CHOICE_NEW;
    }).length;

    return {
        reused,
        created: (props.summary?.items.total ?? 0) - reused,
    };
});

const canStore = computed(
    () =>
        !storeForm.processing &&
        unchosenItems.value.length === 0 &&
        (props.planWarnings.length === 0 || storeForm.accept_ignored),
);

function itemDescription(item: {
    category: RoutineItemCategory;
    tracking: TrackingType;
}): string {
    return `${routineItemCategoryLabels[item.category]}・${trackingTypeLabels[item.tracking]}`;
}

function store(): void {
    storeForm.post(ProgramImportController.store.url());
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
                                取り込めませんでした（{{ planErrors.length }}
                                件）
                            </h2>
                            <p class="mt-1 text-sm">
                                次のところを直して（または AI
                                に直してもらって）、もう一度読み込んでください。何も登録していません。
                            </p>
                        </div>
                    </div>
                    <ul
                        class="mt-3 space-y-1 text-xs leading-relaxed break-all text-cd-ink"
                        data-test="plan-errors"
                    >
                        <li v-for="error in planErrors" :key="error">
                            {{ error }}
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
                        {{ summary.items.total }} 個（新しく作る
                        {{ itemCounts.created }}・いまの種目を使う
                        {{ itemCounts.reused }}）
                        <span
                            v-if="summary.items.newNames.length > 0"
                            class="mt-1 block text-xs text-cd-ink-muted"
                        >
                            同じ名前がなく新しく作る:
                            {{ summary.items.newNames.join('、')
                            }}{{
                                summary.items.newCount >
                                summary.items.newNames.length
                                    ? ' ほか'
                                    : ''
                            }}
                        </span>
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
                    <section
                        v-if="summary.items.matches.length > 0"
                        class="space-y-3"
                        data-test="item-matches"
                    >
                        <h3 class="text-sm font-semibold text-cd-ink">
                            同じ名前の種目があります
                        </h3>
                        <p class="text-xs leading-relaxed text-cd-ink-muted">
                            いまの種目を使うと、これまでの記録と同じ種目として並びます。分類や記録の仕方が違う種目は使えません。
                        </p>
                        <fieldset
                            v-for="match in summary.items.matches"
                            :key="match.key"
                            class="rounded-xl border border-cd-line p-3"
                            :data-test="`item-match-${match.key}`"
                        >
                            <legend
                                class="px-1 text-sm font-semibold text-cd-ink"
                            >
                                {{ match.name }}
                                <span
                                    class="ml-1 text-xs font-normal text-cd-ink-muted"
                                    >（ファイル:
                                    {{ itemDescription(match) }}）</span
                                >
                            </legend>
                            <template
                                v-for="candidate in match.candidates"
                                :key="candidate.id"
                            >
                                <label
                                    v-if="candidate.compatible"
                                    class="flex items-start gap-2 py-1 text-sm"
                                >
                                    <input
                                        v-model="storeForm.items[match.key]"
                                        type="radio"
                                        :value="candidate.id"
                                        class="mt-1"
                                    />
                                    <span
                                        >いまの「{{ candidate.name }}」を使う
                                        <span class="text-xs text-cd-ink-muted"
                                            >（{{
                                                itemDescription(candidate)
                                            }}）</span
                                        ></span
                                    >
                                </label>
                                <p
                                    v-else
                                    class="py-1 text-xs text-cd-ink-muted"
                                >
                                    いまの「{{ candidate.name }}」（{{
                                        itemDescription(candidate)
                                    }}）は{{ candidate.reason }}使えません
                                </p>
                            </template>
                            <label class="flex items-start gap-2 py-1 text-sm">
                                <input
                                    v-model="storeForm.items[match.key]"
                                    type="radio"
                                    :value="CHOICE_NEW"
                                    class="mt-1"
                                />
                                <span>新しい種目として作る</span>
                            </label>
                        </fieldset>
                        <p
                            v-if="unchosenItems.length > 0"
                            role="status"
                            class="text-sm text-[var(--cd-sem-over)]"
                        >
                            {{
                                unchosenItems
                                    .map((item) => item.name)
                                    .join('、')
                            }}
                            は、使う種目を選んでください。
                        </p>
                        <InputError :message="storeForm.errors.items" />
                    </section>

                    <section
                        v-if="planWarnings.length > 0"
                        class="rounded-xl border border-cd-line p-3"
                        data-test="plan-warnings"
                    >
                        <h3 class="text-sm font-semibold text-cd-ink">
                            保存されない項目があります（{{
                                planWarnings.length
                            }}
                            件）
                        </h3>
                        <ul
                            class="mt-2 space-y-1 text-xs leading-relaxed break-all text-cd-ink-muted"
                        >
                            <li v-for="warning in planWarnings" :key="warning">
                                {{ warning }}
                            </li>
                        </ul>
                        <label class="mt-3 flex items-start gap-2 text-sm">
                            <input
                                v-model="storeForm.accept_ignored"
                                type="checkbox"
                                class="mt-1"
                                data-test="accept-ignored"
                            />
                            <span
                                >これらの項目が保存されないことを確かめました</span
                            >
                        </label>
                        <InputError
                            :message="storeForm.errors.accept_ignored"
                        />
                    </section>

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
                    <InputError :message="storeForm.errors.token" />
                    <div class="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            :disabled="!canStore"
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
