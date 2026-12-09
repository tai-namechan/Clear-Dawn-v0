<script setup lang="ts">
import { computed } from 'vue';
import { kcalAchievement } from '@/lib/kcalAchievement.mjs';
import { nutrientProgress } from '@/lib/pfcShare.mjs';
import type { NutritionGoal, NutritionTotals } from '@/types/routine';

/**
 * 食事画面の「今日の合計」の帯（カロリーの進み具合と PFC）。
 *
 * 目標が無いときは「目標を設定」を出し、押すと edit-goal を送る。
 */
const props = defineProps<{
    totals: NutritionTotals;
    goal: NutritionGoal | null;
}>();

defineEmits<{ 'edit-goal': [] }>();

const achievement = computed(() =>
    kcalAchievement(props.totals.kcal, props.goal?.kcal),
);

const pfc = computed(() =>
    [
        {
            key: 'p',
            label: 'P たんぱく質',
            grams: props.totals.protein_g,
            goal: props.goal?.protein_g,
        },
        {
            key: 'f',
            label: 'F 脂質',
            grams: props.totals.fat_g,
            goal: props.goal?.fat_g,
        },
        {
            key: 'c',
            label: 'C 炭水化物',
            grams: props.totals.carb_g,
            goal: props.goal?.carb_g,
        },
    ].map((row) => {
        const goal = row.goal !== undefined ? Number(row.goal) : null;

        return {
            ...row,
            goal,
            progress: nutrientProgress(row.grams, goal) ?? 0,
        };
    }),
);

function format(value: number | string): string {
    return Number(value).toLocaleString('ja-JP', { maximumFractionDigits: 1 });
}
</script>

<template>
    <section
        aria-label="今日の合計"
        class="cd-meals-soft flex flex-col gap-2.5 px-4 py-3.5 font-sans"
    >
        <div class="flex items-baseline justify-between gap-3">
            <p class="cd-meals-ink">
                <span class="text-[26px] font-bold tabular-nums">{{
                    format(totals.kcal)
                }}</span>
                <span v-if="goal" class="cd-meals-sub text-[13px]">
                    / {{ format(goal.kcal) }} kcal</span
                >
                <span v-else class="cd-meals-sub text-[13px]"> kcal</span>
            </p>
            <p
                v-if="achievement.status === 'over'"
                class="cd-meals-over text-xs font-bold"
            >
                {{ format(achievement.difference ?? 0) }} kcal 超過
            </p>
            <p
                v-else-if="achievement.status !== 'unset'"
                class="cd-meals-sub text-xs"
            >
                残り {{ format(Math.abs(achievement.difference ?? 0)) }} kcal
            </p>
            <button
                v-else
                type="button"
                class="cd-meals-link min-h-11 px-2 text-xs font-bold"
                @click="$emit('edit-goal')"
            >
                目標を設定
            </button>
        </div>
        <div
            class="cd-meals-track h-2 overflow-hidden rounded-full"
            role="progressbar"
            aria-label="目標カロリーに対する摂取"
            :aria-valuenow="achievement.ringPercent"
            aria-valuemin="0"
            aria-valuemax="100"
        >
            <div
                class="cd-meals-action h-full rounded-full"
                :style="{ width: `${achievement.ringPercent}%` }"
            />
        </div>
        <ul class="grid grid-cols-3 gap-2.5" aria-label="PFC">
            <li v-for="row in pfc" :key="row.key" class="flex flex-col gap-1">
                <span
                    class="text-[11px] font-bold"
                    :class="`cd-pfc-text--${row.key}`"
                    >{{ row.label }}</span
                >
                <span class="cd-meals-ink text-[13px] tabular-nums">
                    <b>{{ format(row.grams) }}</b
                    ><template v-if="row.goal !== null">
                        / {{ format(row.goal) }}</template
                    >g
                </span>
                <span class="cd-pfc-bar">
                    <span
                        :class="`cd-pfc-bar-fill cd-pfc-bar-fill--${row.key}`"
                        :style="{ width: `${row.progress}%` }"
                    />
                </span>
            </li>
        </ul>
    </section>
</template>
