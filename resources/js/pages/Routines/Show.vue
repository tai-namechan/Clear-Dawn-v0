<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Pencil, Plus } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import RoutineBasicsForm from '@/components/forms/RoutineBasicsForm.vue';
import PageSectionCard from '@/components/PageSectionCard.vue';
import PageTitleOrnament from '@/components/PageTitleOrnament.vue';
import ReorderableList from '@/components/ReorderableList.vue';
import AddItemsPanel from '@/components/routine/AddItemsPanel.vue';
import type { StepDefaults } from '@/components/routine/AddItemsPanel.vue';
import RoutineEditorSidebar from '@/components/routine/RoutineEditorSidebar.vue';
import RoutineRepeatCard from '@/components/routine/RoutineRepeatCard.vue';
import StepEditorDialog from '@/components/routine/StepEditorDialog.vue';
import type { StepEditorPayload } from '@/components/routine/StepEditorDialog.vue';
import StepQuickEditor from '@/components/routine/StepQuickEditor.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { apiFetch, ApiError } from '@/lib/apiFetch';
import { ensureArray } from '@/lib/array';
import { todayKey } from '@/lib/date';
import { fetchRoutineItemsFromPage } from '@/lib/fetchRoutineItems';
import {
    estimateStepDurationSeconds,
    formatDurationSeconds,
    resolveStepPurpose,
    routineItemCategoryLabels,
    stepPurposeLabels,
    trackingTypeLabels,
} from '@/lib/routineConstants';
import { purposeChipClasses } from '@/lib/stepPurposeColors';
import { stepSummary } from '@/lib/stepQuickEdit.mjs';
import type { LifeArea } from '@/types/matrix';
import type {
    Routine,
    RoutineEditor,
    RoutineItem,
    RoutineItemCategory,
    RoutineStep,
    Video,
} from '@/types/routine';

interface Props {
    routine: RoutineEditor;
    lifeAreas: LifeArea[];
    otherRoutines: Routine[];
    routineItems?: RoutineItem[];
    /** 種目を足すときの値（GetRoutineStepDefaultsQuery） */
    itemDefaults?: Record<string, StepDefaults>;
    videos?: Video[];
    isCreating?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    routineItems: () => [],
    itemDefaults: () => ({}),
    videos: () => [],
    isCreating: false,
});

const formName = ref(props.routine.name);
const formDescription = ref(props.routine.description ?? '');
const formLifeAreaId = ref<string | null>(props.routine.life_area_id);
const savingRoutine = ref(false);
const savingStep = ref(false);
const applyingToToday = ref(false);
const showAddStepModal = ref(false);
const editingStep = ref<RoutineStep | null>(null);
const formError = ref<string | null>(null);
const routineItems = ref<RoutineItem[]>([...props.routineItems]);
const stepEditorRef = ref<{
    applyApiErrors: (error: unknown) => void;
    clearFieldErrors: () => void;
} | null>(null);

watch(
    () => props.routineItems,
    (items) => {
        routineItems.value = [...items];
    },
);

const steps = computed(() => ensureArray(props.routine.steps));
const isCreateMode = computed(
    () => props.isCreating || props.routine.id === null,
);

/** ①名前 → ②ステップ → ③今日/作戦 */
const flowPhase = computed<'name' | 'steps' | 'ready'>(() => {
    if (isCreateMode.value) {
        return 'name';
    }

    if (steps.value.length === 0) {
        return 'steps';
    }

    return 'ready';
});

// 作るときは名前の欄を開いておき、編集では閉じておく（3 段階の案内はやめた。routines.md「活動テンプレートの編集」）。
const showBasics = ref(isCreateMode.value);

const pageHeading = computed(() =>
    isCreateMode.value ? '活動テンプレートを作成' : '活動テンプレートを編集',
);

const pageSubtitle = computed(() =>
    isCreateMode.value
        ? '名前を入れて作ると、ステップと繰り返しを設定できます。'
        : 'ステップは「調整」で数を変えられます。繰り返しを設定すると、今日の実行に自動で並びます。',
);

const documentTitle = computed(() =>
    isCreateMode.value
        ? pageHeading.value
        : `${props.routine.name} · ${pageHeading.value}`,
);

const dominantCategory = computed(() => {
    const counts = new Map<string, number>();

    for (const step of steps.value) {
        const category = step.routine_item?.category;

        if (!category) {
            continue;
        }

        counts.set(category, (counts.get(category) ?? 0) + 1);
    }

    const top = [...counts.entries()].sort((a, b) => b[1] - a[1])[0];

    return top
        ? routineItemCategoryLabels[
              top[0] as keyof typeof routineItemCategoryLabels
          ]
        : '—';
});

const totalDurationSeconds = computed(() =>
    steps.value.reduce(
        (sum, step) =>
            sum +
            estimateStepDurationSeconds({
                target_blocks: step.target_blocks,
                target_amount: step.target_amount,
                amount_unit: step.amount_unit,
                rest_seconds: step.rest_seconds,
                tracking_type: step.routine_item?.tracking_type,
            }),
        0,
    ),
);

watch(
    () => props.routine,
    (routine) => {
        formName.value = routine.name;
        formDescription.value = routine.description ?? '';
        formLifeAreaId.value = routine.life_area_id;
    },
);

async function loadRoutineItems(): Promise<void> {
    try {
        routineItems.value = await fetchRoutineItemsFromPage();
    } catch {
        // Keep current list if auxiliary fetch fails (e.g. temporary 409).
    }
}

async function openEditStep(step: RoutineStep): Promise<void> {
    if (isCreateMode.value || !props.routine.id) {
        return;
    }

    editingStep.value = step;

    if (routineItems.value.length === 0) {
        await loadRoutineItems();
    } else {
        void loadRoutineItems();
    }

    showAddStepModal.value = true;
}

function onStepDialogOpen(open: boolean): void {
    showAddStepModal.value = open;

    if (!open) {
        editingStep.value = null;
    }
}

/**
 * 今日のプランを作成してから /routines 今日タブへ進む。
 * 遷移だけの Link だと登録されず空の今日画面になる。
 */
async function applyToToday(): Promise<void> {
    if (!props.routine.id || steps.value.length < 1 || applyingToToday.value) {
        return;
    }

    applyingToToday.value = true;

    try {
        await apiFetch('/plans', {
            method: 'POST',
            body: JSON.stringify({
                title: formName.value.trim() || props.routine.name,
                scheduled_on: todayKey(),
                routine_id: props.routine.id,
            }),
        });

        router.visit('/routines');
    } catch {
        formError.value =
            '今日への登録に失敗しました。もう一度お試しください。';
    } finally {
        applyingToToday.value = false;
    }
}

async function saveRoutine(): Promise<void> {
    const name = formName.value.trim();

    if (!name) {
        formError.value = 'テンプレート名を入力してください。';

        return;
    }

    formError.value = null;
    savingRoutine.value = true;

    try {
        if (isCreateMode.value || !props.routine.id) {
            const result = await apiFetch<{ routine: { id: string } }>(
                '/routines',
                {
                    method: 'POST',
                    body: JSON.stringify({
                        name,
                        description: formDescription.value.trim() || null,
                        life_area_id: formLifeAreaId.value,
                    }),
                },
            );

            router.visit(`/routines/${result.routine.id}`);

            return;
        }

        await apiFetch(`/routines/${props.routine.id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                name,
                description: formDescription.value.trim() || null,
                life_area_id: formLifeAreaId.value,
            }),
        });

        router.reload({ only: ['routine'] });
    } catch (error) {
        formError.value =
            error instanceof ApiError
                ? '保存に失敗しました。入力内容を確認してください。'
                : '保存に失敗しました。もう一度お試しください。';
    } finally {
        savingRoutine.value = false;
    }
}

async function addStep(payload: StepEditorPayload): Promise<void> {
    if (!props.routine.id) {
        return;
    }

    savingStep.value = true;
    stepEditorRef.value?.clearFieldErrors();

    try {
        if (editingStep.value) {
            await apiFetch(
                `/routines/${props.routine.id}/steps/${editingStep.value.id}`,
                {
                    method: 'PATCH',
                    body: JSON.stringify(payload),
                },
            );
        } else {
            await apiFetch(`/routines/${props.routine.id}/steps`, {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        }

        showAddStepModal.value = false;
        editingStep.value = null;
        router.reload({ only: ['routine', 'routineItems'] });
    } catch (error) {
        stepEditorRef.value?.applyApiErrors(error);

        if (!(error instanceof ApiError) || error.status >= 500) {
            // Keep dialog open; field/general errors already shown.
            console.error(error);
        }
    } finally {
        savingStep.value = false;
    }
}

async function deleteStep(step: RoutineStep): Promise<void> {
    if (!props.routine.id) {
        return;
    }

    await apiFetch(`/routines/${props.routine.id}/steps/${step.id}`, {
        method: 'DELETE',
    });
    showAddStepModal.value = false;
    editingStep.value = null;
    router.reload({ only: ['routine'] });
}

async function deleteEditingStep(): Promise<void> {
    if (!editingStep.value) {
        return;
    }

    await deleteStep(editingStep.value);
}

async function deleteRoutine(): Promise<void> {
    if (!props.routine.id) {
        return;
    }

    if (
        !confirm(`「${formName.value || props.routine.name}」を削除しますか？`)
    ) {
        return;
    }

    await apiFetch(`/routines/${props.routine.id}`, { method: 'DELETE' });
    router.visit('/routines');
}

function stepPurpose(step: RoutineStep): string {
    return stepPurposeLabels[
        resolveStepPurpose(step.purpose, step.routine_item?.category ?? null)
    ];
}

function stepPurposeKey(step: RoutineStep) {
    return resolveStepPurpose(
        step.purpose,
        step.routine_item?.category ?? null,
    );
}

/** 新しい種目の分類（テンプレートで多い分類。なければ「その他」）。 */
const dominantCategoryKey = computed<RoutineItemCategory>(() => {
    const counts = new Map<RoutineItemCategory, number>();

    for (const step of steps.value) {
        const category = step.routine_item?.category;

        if (category) {
            counts.set(category, (counts.get(category) ?? 0) + 1);
        }
    }

    return [...counts.entries()].sort((a, b) => b[1] - a[1])[0]?.[0] ?? 'other';
});

const isDesktop = useMediaQuery('(min-width: 768px)');
const showAddItems = ref(false);
/** 「調整」で開いているステップ（PC は行の中、スマホは下からのパネル）。 */
const quickStep = ref<RoutineStep | null>(null);

function openAddItems(): void {
    if (props.routine.id) {
        showAddItems.value = true;
    }
}

function toggleQuick(step: RoutineStep): void {
    quickStep.value = quickStep.value?.id === step.id ? null : step;
}

function reloadEditor(): void {
    router.reload({ only: ['routine', 'routineItems', 'itemDefaults'] });
}

function onQuickSaved(): void {
    quickStep.value = null;
    reloadEditor();
}

function onQuickDetails(): void {
    const step = quickStep.value;
    quickStep.value = null;

    if (step) {
        void openEditStep(step);
    }
}

async function onQuickDelete(): Promise<void> {
    const step = quickStep.value;

    if (
        !step ||
        !confirm(
            `「${step.display_name || step.routine_item?.name || 'ステップ'}」を削除しますか？`,
        )
    ) {
        return;
    }

    quickStep.value = null;
    await deleteStep(step);
}
</script>

<template>
    <Head :title="documentTitle" />

    <div class="flex min-h-0 flex-1 flex-col rounded-xl p-4 md:px-6 md:pb-6">
        <div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5">
            <PageSectionCard hero>
                <div class="flex flex-col gap-4">
                    <Link
                        href="/routines"
                        class="inline-flex items-center gap-2 font-sans text-sm font-medium text-cd-ink-muted transition-colors hover:text-primary"
                    >
                        <ArrowLeft :size="16" :stroke-width="1.6" />
                        活動テンプレート一覧
                    </Link>

                    <div
                        class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
                    >
                        <div class="min-w-0">
                            <PageTitleOrnament
                                :title="isCreateMode ? pageHeading : formName"
                                :subtitle="pageSubtitle"
                                align="left"
                            />
                            <div
                                v-if="!isCreateMode"
                                class="mt-3 flex flex-wrap gap-2"
                            >
                                <span
                                    class="rounded-full bg-primary/8 px-3 py-1 font-sans text-xs font-medium text-primary"
                                >
                                    {{ steps.length }} STEP
                                </span>
                                <span
                                    class="rounded-full bg-white px-3 py-1 font-sans text-xs text-cd-ink-muted"
                                >
                                    {{
                                        formatDurationSeconds(
                                            totalDurationSeconds,
                                        )
                                    }}
                                </span>
                                <span
                                    class="rounded-full bg-white px-3 py-1 font-sans text-xs text-cd-ink-muted"
                                >
                                    {{ dominantCategory }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="flowPhase === 'ready'"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                @click="showBasics = !showBasics"
                            >
                                <Pencil :size="15" :stroke-width="1.6" />
                                {{
                                    showBasics
                                        ? '基本情報を閉じる'
                                        : '基本情報を編集'
                                }}
                            </Button>
                            <Button
                                type="button"
                                :disabled="applyingToToday"
                                @click="applyToToday"
                            >
                                <CalendarDays :size="16" :stroke-width="1.6" />
                                {{ applyingToToday ? '登録中…' : '今日に追加' }}
                            </Button>
                        </div>
                    </div>
                </div>
            </PageSectionCard>
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_260px]">
                <div class="flex min-w-0 flex-col gap-5">
                    <section
                        v-if="showBasics"
                        aria-label="基本情報"
                        class="cd-panel px-5 py-5"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h2
                                class="font-sans text-base font-semibold text-cd-ink"
                            >
                                基本情報
                            </h2>
                            <button
                                v-if="!isCreateMode && flowPhase === 'ready'"
                                type="button"
                                class="font-sans text-xs text-cd-ink-muted hover:text-primary"
                                @click="showBasics = false"
                            >
                                閉じる
                            </button>
                        </div>

                        <div class="mt-4">
                            <RoutineBasicsForm
                                v-model:name="formName"
                                v-model:description="formDescription"
                                v-model:life-area-id="formLifeAreaId"
                                :life-areas="lifeAreas"
                                :disabled="savingRoutine"
                                :category-label="dominantCategory"
                                :total-duration-label="
                                    formatDurationSeconds(totalDurationSeconds)
                                "
                                :step-count-label="`${steps.length} 件`"
                                :show-summary="!isCreateMode"
                            />
                        </div>

                        <p
                            v-if="formError"
                            class="mt-3 font-sans text-sm text-destructive"
                            role="alert"
                        >
                            {{ formError }}
                        </p>

                        <div
                            class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-cd-line pt-4"
                        >
                            <Button
                                v-if="isCreateMode"
                                type="button"
                                variant="ghost"
                                as-child
                            >
                                <Link href="/routines">キャンセル</Link>
                            </Button>
                            <Button
                                type="button"
                                :disabled="savingRoutine || !formName.trim()"
                                @click="saveRoutine"
                            >
                                {{
                                    isCreateMode
                                        ? '名前を保存して次へ'
                                        : '変更を保存'
                                }}
                            </Button>
                        </div>
                    </section>

                    <RoutineRepeatCard
                        v-if="!isCreateMode && routine.id"
                        :routine-id="routine.id"
                        :repeat="routine.repeat ?? null"
                    />

                    <section
                        v-if="!isCreateMode"
                        aria-label="ステップ一覧"
                        class="cd-panel overflow-hidden"
                    >
                        <div
                            class="flex flex-col gap-2 border-b border-cd-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0">
                                <h2
                                    class="font-sans text-base font-semibold text-cd-ink"
                                >
                                    セッション構成
                                    <span
                                        class="ml-1 font-normal text-cd-ink-muted"
                                        >({{ steps.length }})</span
                                    >
                                </h2>
                                <p
                                    class="mt-1 font-sans text-xs text-cd-ink-muted"
                                >
                                    DAY内で行う順番です。ドラッグまたは上下ボタンで並べ替えられます。
                                </p>
                            </div>
                            <Button
                                type="button"
                                class="rounded-full"
                                data-test="open-add-items"
                                @click="openAddItems"
                            >
                                <Plus :size="14" :stroke-width="1.8" />
                                種目を追加
                            </Button>
                        </div>

                        <ReorderableList
                            v-if="steps.length"
                            :items="steps"
                            :reorder-url="`/routines/${routine.id}/steps/reorder`"
                            :item-label="
                                (step) =>
                                    step.display_name || step.routine_item?.name
                            "
                        >
                            <template #row="{ item: step, index }">
                                <div
                                    class="flex flex-wrap items-start gap-x-3 gap-y-2"
                                >
                                    <span class="cd-step-index">
                                        {{ index + 1 }}
                                    </span>
                                    <div class="min-w-[12rem] flex-1">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <p
                                                class="font-sans text-sm font-semibold text-cd-ink sm:text-base"
                                            >
                                                {{
                                                    step.display_name ||
                                                    step.routine_item?.name ||
                                                    '—'
                                                }}
                                            </p>
                                            <span
                                                class="inline-flex rounded-full border px-2 py-0.5 font-sans text-[11px]"
                                                :class="
                                                    purposeChipClasses(
                                                        stepPurposeKey(step),
                                                    )
                                                "
                                            >
                                                {{ stepPurpose(step) }}
                                            </span>
                                        </div>
                                        <p
                                            v-if="
                                                step.title &&
                                                step.routine_item?.name
                                            "
                                            class="mt-0.5 font-sans text-xs text-cd-ink-muted"
                                        >
                                            実施項目:
                                            {{ step.routine_item.name }}
                                        </p>
                                        <p
                                            class="mt-1 font-sans text-xs text-cd-ink-muted"
                                        >
                                            {{ stepSummary(step) }}
                                            <span
                                                v-if="step.routine_item"
                                                class="before:mx-1.5 before:content-['·']"
                                            >
                                                {{
                                                    trackingTypeLabels[
                                                        step.routine_item
                                                            .tracking_type
                                                    ]
                                                }}
                                            </span>
                                            <span
                                                class="before:mx-1.5 before:content-['·']"
                                            >
                                                {{
                                                    formatDurationSeconds(
                                                        estimateStepDurationSeconds(
                                                            {
                                                                target_blocks:
                                                                    step.target_blocks,
                                                                target_amount:
                                                                    step.target_amount,
                                                                amount_unit:
                                                                    step.amount_unit,
                                                                rest_seconds:
                                                                    step.rest_seconds,
                                                                tracking_type:
                                                                    step
                                                                        .routine_item
                                                                        ?.tracking_type,
                                                            },
                                                        ),
                                                    )
                                                }}
                                            </span>
                                        </p>
                                        <p
                                            v-if="step.note || step.video"
                                            class="mt-1 line-clamp-1 font-sans text-xs text-cd-ink-muted"
                                        >
                                            <span v-if="step.note">{{
                                                step.note
                                            }}</span>
                                            <span
                                                v-if="step.video"
                                                class="before:mx-1.5 before:content-['·']"
                                            >
                                                動画: {{ step.video.title }}
                                            </span>
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-if="
                                        isDesktop && quickStep?.id === step.id
                                    "
                                    class="mt-3 rounded-xl border border-cd-line bg-[var(--cd-theme-tile)] px-4 py-2"
                                >
                                    <StepQuickEditor
                                        v-if="routine.id"
                                        :routine-id="routine.id"
                                        :step="step"
                                        @saved="onQuickSaved"
                                        @details="onQuickDetails"
                                        @delete="onQuickDelete"
                                        @close="quickStep = null"
                                    />
                                </div>
                            </template>
                            <template #actions="{ item: step }">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="h-8 rounded-full px-3 text-xs"
                                    :aria-expanded="quickStep?.id === step.id"
                                    :aria-label="`${step.display_name || step.routine_item?.name} を調整`"
                                    :data-test="`adjust-step-${step.id}`"
                                    @click="toggleQuick(step)"
                                >
                                    <Pencil :size="13" :stroke-width="1.8" />
                                    {{
                                        isDesktop && quickStep?.id === step.id
                                            ? '閉じる'
                                            : '調整'
                                    }}
                                </Button>
                            </template>
                        </ReorderableList>

                        <div
                            v-else
                            class="px-5 py-12 text-center font-sans text-sm text-cd-ink-muted"
                        >
                            <template v-if="isCreateMode">
                                <p>
                                    基本情報を保存すると、ステップを追加できます。
                                </p>
                            </template>
                            <template v-else>
                                <p>ステップがまだありません。</p>
                                <Button
                                    type="button"
                                    size="sm"
                                    class="mt-4"
                                    @click="openAddItems"
                                >
                                    <Plus :size="14" :stroke-width="1.8" />
                                    種目を追加
                                </Button>
                            </template>
                        </div>
                    </section>
                </div>

                <RoutineEditorSidebar
                    v-if="!isCreateMode"
                    :routine="routine"
                    :flow-phase="flowPhase"
                    :applying-to-today="applyingToToday"
                    :category-label="dominantCategory"
                    :duration-label="
                        formatDurationSeconds(totalDurationSeconds)
                    "
                    @apply-to-today="applyToToday"
                    @edit-basics="showBasics = true"
                    @delete="deleteRoutine"
                />
            </div>
        </div>
    </div>

    <AddItemsPanel
        v-if="!isCreateMode && routine.id"
        v-model:open="showAddItems"
        :routine-id="routine.id"
        :items="routineItems"
        :defaults="itemDefaults"
        :new-item-category="dominantCategoryKey"
        @added="reloadEditor"
    />

    <!-- スマホ: 「調整」は下からのパネルで開く（PC は行の中で開く） -->
    <Sheet
        :open="!isDesktop && quickStep !== null"
        @update:open="(open) => !open && (quickStep = null)"
    >
        <SheetContent
            side="bottom"
            class="rounded-t-[20px] px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))]"
        >
            <SheetHeader class="p-0">
                <SheetTitle class="font-sans text-lg font-bold">{{
                    quickStep?.display_name || quickStep?.routine_item?.name
                }}</SheetTitle>
                <SheetDescription class="font-sans text-xs text-cd-ink-muted"
                    >よく変える数だけをここで変えられます</SheetDescription
                >
            </SheetHeader>
            <StepQuickEditor
                v-if="quickStep && routine.id"
                :routine-id="routine.id"
                :step="quickStep"
                @saved="onQuickSaved"
                @details="onQuickDetails"
                @delete="onQuickDelete"
                @close="quickStep = null"
            />
        </SheetContent>
    </Sheet>

    <StepEditorDialog
        v-if="!isCreateMode"
        ref="stepEditorRef"
        :open="showAddStepModal"
        :routine-items="routineItems"
        :videos="videos"
        :saving="savingStep"
        :editing-step="editingStep"
        @update:open="onStepDialogOpen"
        @submit="addStep"
        @delete="deleteEditingStep"
        @items-changed="loadRoutineItems"
    />
</template>
