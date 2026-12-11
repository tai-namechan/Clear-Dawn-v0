<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { apiFetch } from '@/lib/apiFetch';
import { REST_OPTIONS, restLabel, stepValue } from '@/lib/stepQuickEdit.mjs';
import type { RoutineStep } from '@/types/routine';

/**
 * ステップを手早く調整する（docs/product/screens/routines.md「活動テンプレートの編集」）。
 * よく変えるセット数・1 セットの量・休憩・負荷だけを出し、ほかは「詳しい設定」（StepEditorDialog）に任せる。
 * 保存は変えた項目だけを送る（PATCH は項目ごとに受け付ける）。
 */
const props = defineProps<{
    routineId: string;
    step: RoutineStep;
}>();

const emit = defineEmits<{
    saved: [];
    details: [];
    delete: [];
    close: [];
}>();

const tracking = computed(
    () => props.step.routine_item?.tracking_type ?? 'reps',
);
const hasAmount = computed(() => !['check', 'text'].includes(tracking.value));
const hasLoad = computed(() => tracking.value === 'weight_reps');

const amountLabel = computed(
    () =>
        ({
            duration: '1 セットの時間',
            distance: '1 セットの距離',
        })[tracking.value as string] ?? '1 セットの回数',
);
const amountUnit = computed(() =>
    props.step.amount_unit === 'reps' ? '回' : (props.step.amount_unit ?? ''),
);
/** 秒は 5 ずつ、ほかは 1 ずつ変える。 */
const amountStep = computed(() => (amountUnit.value === '秒' ? 5 : 1));

const blocks = ref(props.step.target_blocks ?? 1);
const amount = ref<number | null>(
    props.step.target_amount === null ? null : Number(props.step.target_amount),
);
const rest = ref<number | null>(props.step.rest_seconds);
const load = ref<string | number>(
    props.step.target_load === null
        ? ''
        : String(Number(props.step.target_load)),
);
const saving = ref(false);
const error = ref<string | null>(null);

watch(
    () => props.step,
    (step) => {
        blocks.value = step.target_blocks ?? 1;
        amount.value =
            step.target_amount === null ? null : Number(step.target_amount);
        rest.value = step.rest_seconds;
        load.value =
            step.target_load === null ? '' : String(Number(step.target_load));
    },
);

/** 変えた項目だけ（何も変えていなければ空）。 */
const changes = computed(() => {
    const next: Record<string, number | null> = {};

    if (blocks.value !== (props.step.target_blocks ?? 1)) {
        next.target_blocks = blocks.value;
    }

    if (
        hasAmount.value &&
        amount.value !==
            (props.step.target_amount === null
                ? null
                : Number(props.step.target_amount))
    ) {
        next.target_amount = amount.value;
    }

    if (rest.value !== props.step.rest_seconds) {
        next.rest_seconds = rest.value;
    }

    // type="number" の入力は v-model で数値になるため、文字列にそろえてから空かどうかを見る。
    const loadText = String(load.value ?? '').trim();
    const loadValue = loadText === '' ? null : Number(loadText);

    if (
        hasLoad.value &&
        loadValue !==
            (props.step.target_load === null
                ? null
                : Number(props.step.target_load))
    ) {
        next.target_load = loadValue;
    }

    return next;
});

async function save(): Promise<void> {
    if (Object.keys(changes.value).length === 0) {
        emit('close');

        return;
    }

    saving.value = true;
    error.value = null;

    try {
        await apiFetch(`/routines/${props.routineId}/steps/${props.step.id}`, {
            method: 'PATCH',
            body: JSON.stringify(changes.value),
        });
        emit('saved');
    } catch {
        error.value = '保存できませんでした。数を確かめてください。';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="font-sans" data-test="step-quick-editor">
        <div class="divide-y divide-cd-line">
            <div class="flex items-center justify-between gap-3 py-2.5">
                <span class="text-sm text-cd-ink">セット数</span>
                <span
                    class="flex items-center overflow-hidden rounded-xl border border-cd-line"
                >
                    <button
                        type="button"
                        class="flex size-10 items-center justify-center bg-[var(--cd-theme-tile)]"
                        aria-label="セット数を減らす"
                        @click="blocks = stepValue(blocks, -1, 1, 99)"
                    >
                        <Minus :size="16" />
                    </button>
                    <span
                        class="w-12 text-center text-base font-bold"
                        data-test="quick-blocks"
                        >{{ blocks }}</span
                    >
                    <button
                        type="button"
                        class="flex size-10 items-center justify-center bg-[var(--cd-theme-tile)]"
                        aria-label="セット数を増やす"
                        @click="blocks = stepValue(blocks, 1, 1, 99)"
                    >
                        <Plus :size="16" />
                    </button>
                </span>
            </div>

            <div
                v-if="hasAmount"
                class="flex items-center justify-between gap-3 py-2.5"
            >
                <span class="text-sm text-cd-ink">{{ amountLabel }}</span>
                <span class="flex items-center gap-1.5">
                    <span
                        class="flex items-center overflow-hidden rounded-xl border border-cd-line"
                    >
                        <button
                            type="button"
                            class="flex size-10 items-center justify-center bg-[var(--cd-theme-tile)]"
                            :aria-label="`${amountLabel}を減らす`"
                            @click="
                                amount = stepValue(
                                    amount,
                                    -amountStep,
                                    0,
                                    99999,
                                )
                            "
                        >
                            <Minus :size="16" />
                        </button>
                        <span
                            class="w-14 text-center text-base font-bold"
                            data-test="quick-amount"
                            >{{ amount ?? '—' }}</span
                        >
                        <button
                            type="button"
                            class="flex size-10 items-center justify-center bg-[var(--cd-theme-tile)]"
                            :aria-label="`${amountLabel}を増やす`"
                            @click="
                                amount = stepValue(amount, amountStep, 0, 99999)
                            "
                        >
                            <Plus :size="16" />
                        </button>
                    </span>
                    <span class="w-6 text-sm text-cd-ink-muted">{{
                        amountUnit
                    }}</span>
                </span>
            </div>

            <label class="flex items-center justify-between gap-3 py-2.5">
                <span class="text-sm text-cd-ink">休憩</span>
                <select
                    v-model="rest"
                    class="rounded-xl border border-cd-line px-3 py-2 text-sm"
                    data-test="quick-rest"
                >
                    <option
                        v-for="option in REST_OPTIONS"
                        :key="option ?? 'none'"
                        :value="option"
                    >
                        {{ restLabel(option) }}
                    </option>
                </select>
            </label>

            <label
                v-if="hasLoad"
                class="flex items-center justify-between gap-3 py-2.5"
            >
                <span class="text-sm text-cd-ink">負荷（任意）</span>
                <span class="flex items-center gap-1.5">
                    <input
                        v-model="load"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.5"
                        placeholder="なし"
                        class="w-24 rounded-xl border border-cd-line px-3 py-2 text-right text-sm"
                        data-test="quick-load"
                    />
                    <span class="w-6 text-sm text-cd-ink-muted">{{
                        step.load_unit ?? 'kg'
                    }}</span>
                </span>
            </label>

            <button
                type="button"
                class="flex w-full items-center justify-between py-2.5 text-left text-sm text-cd-ink"
                data-test="quick-details"
                @click="emit('details')"
            >
                詳しい設定
                <span class="text-xs text-cd-ink-muted"
                    >セットごとの目標・動画・メモ ›</span
                >
            </button>
        </div>

        <p
            v-if="error"
            role="alert"
            class="mt-2 text-sm text-[var(--cd-sem-over)]"
        >
            {{ error }}
        </p>

        <div class="mt-3 flex items-center gap-2">
            <button
                type="button"
                class="px-2 py-2 text-sm text-[var(--cd-sem-over)] hover:underline"
                data-test="quick-delete"
                @click="emit('delete')"
            >
                削除
            </button>
            <span class="flex-1" />
            <Button type="button" variant="outline" @click="emit('close')">
                閉じる
            </Button>
            <Button
                type="button"
                :disabled="saving"
                data-test="quick-save"
                @click="save"
            >
                {{ saving ? '保存中…' : '決定' }}
            </Button>
        </div>
    </div>
</template>
