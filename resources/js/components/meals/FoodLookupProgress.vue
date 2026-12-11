<script setup lang="ts">
import { Check, Circle, Loader2, TriangleAlert } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { FoodLookupProgress } from '@/composables/useFoodLookupPoll';
import {
    buildFoodLookupSteps,
    formatElapsed,
    isFoodLookupStalled,
} from '@/lib/foodLookupStages.mjs';
import type { FoodLookupKind } from '@/lib/foodLookupStages.mjs';

/**
 * 食事の取込で、調べている途中の手順を出す（バーコード・成分表・料理写真・外食メニューで共通）。
 *
 * どの手順まで進んだか、経過時間、やり直し中かを出す。順番待ちのまま処理が始まらないときは、
 * 待ち続けずに別の方法へ進めるようにする。
 */
const props = defineProps<{
    kind: FoodLookupKind;
    progress: FoodLookupProgress | null;
}>();

const emit = defineEmits<{
    /** 待つのをやめて、手入力などほかの方法へ進む。 */
    giveUp: [];
}>();

const startedAt = Date.now();
const elapsedSeconds = ref(0);
let timer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    timer = setInterval(() => {
        elapsedSeconds.value = (Date.now() - startedAt) / 1000;
    }, 1000);
});

onUnmounted(() => {
    if (timer !== null) {
        clearInterval(timer);
    }
});

const steps = computed(() =>
    buildFoodLookupSteps(props.kind, props.progress?.stage ?? null),
);

const stalled = computed(() =>
    isFoodLookupStalled(
        props.progress?.stage ?? null,
        props.progress?.queuedSeconds ?? null,
    ),
);

const retrying = computed(() => (props.progress?.attempt ?? 0) >= 2);
</script>

<template>
    <div class="flex flex-col gap-4 py-2" data-test="food-lookup-progress">
        <ol class="flex flex-col gap-2.5" aria-live="polite">
            <li
                v-for="step in steps"
                :key="step.key"
                class="flex items-start gap-2.5 font-sans text-sm"
                :data-state="step.state"
                :data-test="`lookup-step-${step.key}`"
            >
                <span class="mt-0.5 shrink-0">
                    <Check
                        v-if="step.state === 'done'"
                        :size="16"
                        class="text-primary"
                    />
                    <Loader2
                        v-else-if="step.state === 'current'"
                        :size="16"
                        class="animate-spin text-primary"
                    />
                    <Circle v-else :size="16" class="text-cd-ink-muted/40" />
                </span>
                <span
                    :class="
                        step.state === 'current'
                            ? 'font-medium text-cd-ink'
                            : step.state === 'done'
                              ? 'text-cd-ink-muted'
                              : 'text-cd-ink-muted/60'
                    "
                >
                    {{ step.label }}
                    <span v-if="step.optional" class="text-xs">
                        （店名が分かったときだけ）</span
                    >
                    <span
                        v-if="step.state === 'current' && retrying"
                        class="text-xs text-cd-ink-muted"
                        data-test="lookup-retrying"
                    >
                        （うまくいかなかったので、もう一度試しています・{{
                            progress?.attempt
                        }}
                        回目）</span
                    >
                </span>
            </li>
        </ol>

        <p
            class="font-sans text-xs text-cd-ink-muted"
            data-test="lookup-elapsed"
        >
            経過 {{ formatElapsed(elapsedSeconds) }}
        </p>

        <div
            v-if="stalled"
            class="flex flex-col gap-2 rounded-lg border border-cd-warning/40 bg-cd-warning/10 p-3"
            role="status"
            data-test="lookup-stalled"
        >
            <p class="flex items-start gap-2 font-sans text-sm text-cd-ink">
                <TriangleAlert
                    :size="16"
                    class="mt-0.5 shrink-0 text-cd-warning"
                />
                <span>
                    処理がまだ始まっていません。サーバーで調べる処理が混み合っているか、止まっている可能性があります。
                    このまま待つか、手入力で登録してください。
                </span>
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="self-end"
                data-test="lookup-give-up"
                @click="emit('giveUp')"
            >
                待つのをやめる
            </Button>
        </div>
    </div>
</template>
