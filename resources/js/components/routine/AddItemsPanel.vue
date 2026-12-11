<script setup lang="ts">
import { Check, Plus, Search } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { apiFetch, ApiError } from '@/lib/apiFetch';
import {
    routineItemCategoryLabels,
    trackingTypeTabLabels,
} from '@/lib/routineConstants';
import { filterItems, stepSummary } from '@/lib/stepQuickEdit.mjs';
import type {
    RoutineItem,
    RoutineItemCategory,
    TrackingType,
} from '@/types/routine';

/**
 * 活動テンプレートに種目をまとめて足すパネル（docs/product/screens/routines.md「活動テンプレートの編集」）。
 * 検索・分類で絞り込み、チェックした順に足す。値は前に使った値か、記録の仕方ごとの既定（サーバーが決める）。
 * スマホは下から、PC は右から出す。
 */
export interface StepDefaults {
    from: 'previous' | 'default';
    target_blocks: number;
    target_amount: number | null;
    amount_unit: string | null;
    target_load: number | null;
    load_unit: string | null;
    rest_seconds: number | null;
}

const props = defineProps<{
    open: boolean;
    routineId: string;
    items: RoutineItem[];
    defaults: Record<string, StepDefaults>;
    /** 新しい種目の分類（テンプレートで多い分類。なければ「その他」） */
    newItemCategory: RoutineItemCategory;
}>();

const emit = defineEmits<{
    'update:open': [open: boolean];
    added: [];
}>();

const isDesktop = useMediaQuery('(min-width: 768px)');
const query = ref('');
const category = ref<RoutineItemCategory | null>(null);
const selected = ref<string[]>([]);
const createdItems = ref<RoutineItem[]>([]);
const newTracking = ref<TrackingType>('reps');
const creating = ref(false);
const adding = ref(false);
const error = ref<string | null>(null);

watch(
    () => props.open,
    (open) => {
        if (open) {
            query.value = '';
            category.value = null;
            selected.value = [];
            error.value = null;
        }
    },
);

const allItems = computed(() => [
    ...createdItems.value.filter(
        (created) => !props.items.some((item) => item.id === created.id),
    ),
    ...props.items.filter((item) => item.is_active),
]);

const categories = computed(
    () =>
        [
            ...new Set(allItems.value.map((item) => item.category)),
        ] as RoutineItemCategory[],
);

const visibleItems = computed(() =>
    filterItems(allItems.value, query.value, category.value),
);

/** 検索した言葉と同じ名前の種目がなければ、その名前で新しく作れる。 */
const canCreate = computed(() => {
    const name = query.value.trim();

    return (
        name !== '' &&
        !allItems.value.some(
            (item) => item.name.trim().toLowerCase() === name.toLowerCase(),
        )
    );
});

function toggle(id: string): void {
    selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id];
}

function detail(item: RoutineItem): string {
    const values = props.defaults[item.id];
    const tracking = trackingTypeTabLabels[item.tracking_type];

    return values?.from === 'previous'
        ? `${tracking} ・ 前回 ${stepSummary(values)}`
        : tracking;
}

async function createItem(): Promise<void> {
    creating.value = true;
    error.value = null;

    try {
        const result = await apiFetch<{ routine_item: RoutineItem }>(
            '/routine-items',
            {
                method: 'POST',
                body: JSON.stringify({
                    name: query.value.trim(),
                    category: props.newItemCategory,
                    tracking_type: newTracking.value,
                }),
            },
        );

        createdItems.value = [result.routine_item, ...createdItems.value];
        selected.value = [...selected.value, result.routine_item.id];
        query.value = '';
    } catch (caught) {
        error.value =
            caught instanceof ApiError
                ? '種目を作れませんでした。名前を確かめてください。'
                : '種目を作れませんでした。もう一度お試しください。';
    } finally {
        creating.value = false;
    }
}

async function addSelected(): Promise<void> {
    adding.value = true;
    error.value = null;

    try {
        await apiFetch(`/routines/${props.routineId}/steps/bulk`, {
            method: 'POST',
            body: JSON.stringify({ routine_item_ids: selected.value }),
        });
        emit('added');
        emit('update:open', false);
    } catch {
        error.value = '追加できませんでした。もう一度お試しください。';
    } finally {
        adding.value = false;
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent
            :side="isDesktop ? 'right' : 'bottom'"
            :class="
                isDesktop
                    ? 'flex w-[440px] flex-col gap-3 p-5 sm:max-w-[440px]'
                    : 'flex h-[85dvh] flex-col gap-3 rounded-t-[20px] px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))]'
            "
            data-test="add-items-panel"
        >
            <SheetHeader class="p-0">
                <SheetTitle class="font-sans text-lg font-bold"
                    >種目を追加</SheetTitle
                >
                <SheetDescription class="font-sans text-xs text-cd-ink-muted"
                    >選んだ種目は、いつもの単位・セット数で入ります（あとで変えられます）</SheetDescription
                >
            </SheetHeader>

            <label class="relative block">
                <span class="sr-only">種目を探す</span>
                <Search
                    :size="16"
                    class="absolute top-1/2 left-3 -translate-y-1/2 text-cd-ink-muted"
                    aria-hidden="true"
                />
                <input
                    v-model="query"
                    type="search"
                    placeholder="種目を探す・新しい種目の名前"
                    class="w-full rounded-xl border border-cd-line py-2.5 pr-3 pl-9 font-sans text-sm"
                    data-test="add-items-search"
                />
            </label>

            <div
                v-if="categories.length > 1"
                class="flex flex-wrap gap-1.5"
                role="group"
                aria-label="分類"
            >
                <button
                    type="button"
                    class="rounded-full border px-3 py-1 font-sans text-xs"
                    :class="
                        category === null
                            ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-accent-soft)] font-semibold text-[var(--cd-theme-accent)]'
                            : 'border-cd-line'
                    "
                    :aria-pressed="category === null"
                    @click="category = null"
                >
                    すべて
                </button>
                <button
                    v-for="value in categories"
                    :key="value"
                    type="button"
                    class="rounded-full border px-3 py-1 font-sans text-xs"
                    :class="
                        category === value
                            ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-accent-soft)] font-semibold text-[var(--cd-theme-accent)]'
                            : 'border-cd-line'
                    "
                    :aria-pressed="category === value"
                    @click="category = value"
                >
                    {{ routineItemCategoryLabels[value] }}
                </button>
            </div>

            <ul
                class="min-h-0 flex-1 divide-y divide-cd-line overflow-y-auto"
                data-test="add-items-list"
            >
                <li v-for="item in visibleItems" :key="item.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 py-2.5 text-left"
                        :aria-pressed="selected.includes(item.id)"
                        :data-test="`add-item-${item.id}`"
                        @click="toggle(item.id)"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-md border-2"
                            :class="
                                selected.includes(item.id)
                                    ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-accent)] text-white'
                                    : 'border-cd-line'
                            "
                            aria-hidden="true"
                        >
                            <Check
                                v-if="selected.includes(item.id)"
                                :size="14"
                                :stroke-width="3"
                            />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate font-sans text-sm font-semibold text-cd-ink"
                                >{{ item.name }}</span
                            >
                            <span
                                class="block font-sans text-xs text-cd-ink-muted"
                                >{{ detail(item) }}</span
                            >
                        </span>
                    </button>
                </li>
                <li v-if="canCreate" class="py-3" data-test="add-items-create">
                    <p
                        class="font-sans text-sm font-semibold text-[var(--cd-theme-accent)]"
                    >
                        ＋「{{ query.trim() }}」で新しい種目を作る
                    </p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <label class="font-sans text-xs text-cd-ink-muted">
                            記録の仕方
                            <select
                                v-model="newTracking"
                                class="ml-1 rounded-lg border border-cd-line px-2 py-1.5 text-sm text-cd-ink"
                                data-test="add-items-tracking"
                            >
                                <option
                                    v-for="(
                                        label, value
                                    ) in trackingTypeTabLabels"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </label>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="creating"
                            data-test="add-items-create-button"
                            @click="createItem"
                        >
                            <Plus :size="14" :stroke-width="1.8" />
                            {{ creating ? '作成中…' : '作る' }}
                        </Button>
                    </div>
                </li>
                <li
                    v-if="visibleItems.length === 0 && !canCreate"
                    class="py-6 text-center font-sans text-sm text-cd-ink-muted"
                >
                    種目がありません。名前を入れると新しく作れます。
                </li>
            </ul>

            <p
                v-if="error"
                role="alert"
                class="font-sans text-sm text-[var(--cd-sem-over)]"
            >
                {{ error }}
            </p>
            <Button
                type="button"
                class="h-12 rounded-xl font-sans font-bold"
                :disabled="selected.length === 0 || adding"
                data-test="add-items-submit"
                @click="addSelected"
            >
                {{
                    adding
                        ? '追加中…'
                        : selected.length > 0
                          ? `${selected.length} 件を追加`
                          : '種目を選んでください'
                }}
            </Button>
        </SheetContent>
    </Sheet>
</template>
