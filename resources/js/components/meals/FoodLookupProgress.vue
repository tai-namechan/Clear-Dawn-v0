<script setup lang="ts">
import { Check, Circle, Loader2, TriangleAlert } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { FoodLookupProgress } from '@/composables/useFoodLookupPoll';
import {
    describeFoodLookup,
    formatElapsed,
    isFoodLookupStalled,
} from '@/lib/foodLookupStages.mjs';
import type { FoodLookupKind } from '@/lib/foodLookupStages.mjs';

/**
 * 食事の取込で、調べている途中の手順を出す（バーコード・成分表・料理写真・外食メニューで共通）。
 *
 * 見出し（撮った写真があれば小さな画像つき）・進み具合のバーと経過時間・手順の一覧を出す。
 * 順番待ちのまま処理が始まらないときは、待つか手入力へ進むかを選べるようにする。
 */
const props = defineProps<{
    kind: FoodLookupKind;
    progress: FoodLookupProgress | null;
    /** 送った写真のプレビュー（成分表・料理写真）。無ければ出さない。 */
    imageUrl?: string | null;
}>();

const emit = defineEmits<{
    /** 待つのをやめて、手入力で登録する。 */
    manual: [];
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

const view = computed(() =>
    describeFoodLookup(props.kind, props.progress?.stage ?? null),
);

/** 「このまま待つ」を押したら、その待ちのあいだは知らせを閉じておく。 */
const keepWaiting = ref(false);

const stalled = computed(
    () =>
        !keepWaiting.value &&
        isFoodLookupStalled(
            props.progress?.stage ?? null,
            props.progress?.queuedSeconds ?? null,
        ),
);

const attempt = computed(() => props.progress?.attempt ?? 0);
</script>

<template>
    <div class="flex flex-col gap-4" data-test="food-lookup-progress">
        <div class="flex items-center gap-3">
            <img
                v-if="imageUrl"
                :src="imageUrl"
                alt="送った写真"
                class="size-14 shrink-0 rounded-xl object-cover"
                data-test="lookup-image"
            />
            <div class="min-w-0">
                <p
                    class="font-sans text-base font-bold text-cd-ink"
                    data-test="lookup-title"
                >
                    {{ view.title }}
                </p>
                <p
                    class="font-sans text-xs text-cd-ink-muted"
                    aria-live="polite"
                >
                    {{ view.subtitle }}
                </p>
            </div>
        </div>

        <div>
            <div
                class="h-1.5 overflow-hidden rounded-full bg-cd-ink-muted/15"
                role="progressbar"
                :aria-valuenow="view.position"
                :aria-valuemin="1"
                :aria-valuemax="view.total"
                :aria-label="`${view.total} 手順のうち ${view.position} 番目`"
            >
                <div
                    class="h-full rounded-full bg-primary transition-[width] duration-500"
                    :style="{ width: `${view.percent}%` }"
                />
            </div>
            <div
                class="mt-1.5 flex justify-between font-sans text-xs text-cd-ink-muted"
            >
                <span data-test="lookup-position"
                    >{{ view.position }} / {{ view.total }}</span
                >
                <span data-test="lookup-elapsed">{{
                    formatElapsed(elapsedSeconds)
                }}</span>
            </div>
        </div>

        <div
            v-if="stalled"
            class="flex flex-col gap-2.5 rounded-xl border border-cd-warning/40 bg-cd-warning/10 p-3"
            role="status"
            data-test="lookup-stalled"
        >
            <p class="flex items-start gap-2 font-sans text-sm text-cd-ink">
                <TriangleAlert
                    :size="16"
                    class="mt-0.5 shrink-0 text-cd-warning"
                />
                <span>
                    <span class="font-bold">まだ始まっていません。</span
                    >混み合っているか、止まっている可能性があります。
                </span>
            </p>
            <div class="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    data-test="lookup-keep-waiting"
                    @click="keepWaiting = true"
                >
                    このまま待つ
                </Button>
                <Button
                    type="button"
                    size="sm"
                    data-test="lookup-manual"
                    @click="emit('manual')"
                >
                    手入力で登録
                </Button>
            </div>
        </div>

        <ol class="flex flex-col gap-2.5">
            <li
                v-for="step in view.steps"
                :key="step.key"
                class="flex items-center gap-2.5 font-sans text-sm"
                :data-state="step.state"
                :data-test="`lookup-step-${step.key}`"
            >
                <span
                    v-if="step.state === 'done'"
                    class="flex size-[18px] shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
                >
                    <Check :size="12" :stroke-width="3" />
                </span>
                <Loader2
                    v-else-if="step.state === 'current'"
                    :size="18"
                    class="shrink-0 animate-spin text-primary"
                />
                <Circle
                    v-else
                    :size="18"
                    class="shrink-0 text-cd-ink-muted/40"
                />
                <span
                    :class="
                        step.state === 'current'
                            ? 'font-bold text-cd-ink'
                            : step.state === 'done'
                              ? 'text-cd-ink-muted'
                              : 'text-cd-ink-muted/60'
                    "
                >
                    {{ step.label }}
                </span>
                <span
                    v-if="step.state === 'current' && attempt >= 2"
                    class="shrink-0 rounded-full bg-cd-warning/15 px-2 py-0.5 font-sans text-[11px] font-semibold whitespace-nowrap text-cd-ink"
                    data-test="lookup-retrying"
                >
                    再試行 {{ attempt }} 回目
                </span>
            </li>
        </ol>
    </div>
</template>
