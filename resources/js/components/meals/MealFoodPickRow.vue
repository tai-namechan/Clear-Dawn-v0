<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import type { FoodItem } from '@/types/routine';

/**
 * 追加パネルの食品1行。選ぶ前は「＋」、選んだ後は数量の増減を出す。
 */
defineProps<{
    food: FoodItem;
    /** 選んだ数量（0 なら未選択）。 */
    quantity: number;
}>();

defineEmits<{
    pick: [];
    change: [delta: number];
}>();

function format(value: number | string): string {
    return Number(value).toLocaleString('ja-JP', { maximumFractionDigits: 1 });
}
</script>

<template>
    <li
        class="border-t border-[var(--cd-theme-line-faint)] first:border-t-0"
        :class="quantity > 0 ? 'bg-[var(--cd-theme-selected)]' : ''"
    >
        <div class="flex items-center gap-2.5 py-1.5 pr-1.5 pl-3.5">
            <div class="min-w-0 flex-1">
                <p
                    class="truncate text-sm"
                    :class="quantity > 0 ? 'font-bold' : ''"
                >
                    {{ food.name }}
                </p>
                <p class="cd-meals-sub text-[11px] tabular-nums">
                    {{ food.serving_label }} {{ format(food.kcal) }} kcal · P{{
                        format(food.protein_g)
                    }}
                </p>
            </div>
            <div v-if="quantity > 0" class="flex items-center">
                <button
                    type="button"
                    class="cd-meals-link inline-flex size-11 items-center justify-center"
                    :aria-label="`${food.name} を減らす`"
                    @click="$emit('change', -1)"
                >
                    <Minus :size="18" />
                </button>
                <span
                    class="w-6 text-center font-bold tabular-nums"
                    aria-live="polite"
                    >{{ quantity }}</span
                >
                <button
                    type="button"
                    class="cd-meals-link inline-flex size-11 items-center justify-center"
                    :aria-label="`${food.name} を増やす`"
                    @click="$emit('change', 1)"
                >
                    <Plus :size="18" />
                </button>
            </div>
            <button
                v-else
                type="button"
                class="cd-meals-link inline-flex size-11 items-center justify-center rounded-full border border-[var(--cd-theme-accent)] bg-[var(--cd-theme-card)]"
                :aria-label="`${food.name} を追加`"
                @click="$emit('pick')"
            >
                <Plus :size="20" />
            </button>
        </div>
    </li>
</template>
