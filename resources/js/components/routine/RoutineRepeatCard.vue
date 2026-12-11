<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Repeat } from '@lucide/vue';
import { computed } from 'vue';
import RoutineRepeatController from '@/actions/App/Http/Controllers/RoutineRepeatController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { todayKey } from '@/lib/date';
import {
    REPEAT_PRESETS,
    repeatLabel,
    toggleWeekday,
    WEEKDAY_LABELS,
} from '@/lib/repeatDays.mjs';
import type { RoutineRepeat } from '@/types/routine';

/**
 * 活動テンプレートの繰り返し設定（docs/product/screens/routines.md「繰り返し設定」）。
 * 曜日を選んで保存すると、該当する日の「今日の実行」に自動で並ぶ。「しない」で保存すると設定を消す。
 */
const props = defineProps<{
    routineId: string;
    repeat: RoutineRepeat | null;
}>();

const form = useForm<{
    weekdays: number[];
    starts_on: string;
    ends_on: string | null;
}>({
    weekdays: props.repeat?.weekdays ?? [],
    starts_on: props.repeat?.starts_on ?? todayKey(),
    ends_on: props.repeat?.ends_on ?? null,
});

const label = computed(() => repeatLabel(form.weekdays));

const preset = computed(() => {
    const days = form.weekdays.join(',');

    if (days === REPEAT_PRESETS.everyday.join(',')) {
        return 'everyday';
    }

    if (days === REPEAT_PRESETS.weekdays.join(',')) {
        return 'weekdays';
    }

    return form.weekdays.length === 0 ? 'none' : 'custom';
});

function choosePreset(value: 'everyday' | 'weekdays' | 'none'): void {
    form.weekdays = value === 'none' ? [] : [...REPEAT_PRESETS[value]];
}

function save(): void {
    form.put(RoutineRepeatController.update.url(props.routineId), {
        preserveScroll: true,
        // 保存した内容を「変更なし」の基準にする（保存ボタンを押せない状態に戻す）。
        onSuccess: () => form.defaults(),
    });
}
</script>

<template>
    <section
        aria-labelledby="routine-repeat-heading"
        class="cd-panel px-5 py-5"
        data-test="routine-repeat"
    >
        <div class="flex items-center gap-2">
            <Repeat
                :size="18"
                :stroke-width="1.7"
                class="text-[var(--cd-theme-accent)]"
                aria-hidden="true"
            />
            <h2
                id="routine-repeat-heading"
                class="font-sans text-base font-semibold text-cd-ink"
            >
                繰り返し
            </h2>
            <span
                v-if="label"
                class="rounded-full bg-[var(--cd-theme-accent-soft)] px-2 py-0.5 font-sans text-xs font-semibold text-[var(--cd-theme-accent)]"
                >{{ label }}</span
            >
        </div>
        <p class="mt-1 font-sans text-xs text-cd-ink-muted">
            選んだ曜日は、「今日の実行」を開いたときに自動で並びます。
        </p>

        <div
            class="mt-3 flex flex-wrap gap-2"
            role="group"
            aria-label="まとめて選ぶ"
        >
            <button
                v-for="option in [
                    { value: 'everyday', label: '毎日' },
                    { value: 'weekdays', label: '平日' },
                    { value: 'none', label: 'しない' },
                ] as const"
                :key="option.value"
                type="button"
                class="rounded-full border px-3 py-1.5 font-sans text-sm"
                :class="
                    preset === option.value
                        ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-accent-soft)] font-semibold text-[var(--cd-theme-accent)]'
                        : 'border-cd-line bg-white text-cd-ink'
                "
                :aria-pressed="preset === option.value"
                :data-test="`repeat-preset-${option.value}`"
                @click="choosePreset(option.value)"
            >
                {{ option.label }}
            </button>
        </div>

        <div class="mt-3 flex flex-wrap gap-1.5" role="group" aria-label="曜日">
            <button
                v-for="(dayLabel, index) in WEEKDAY_LABELS"
                :key="dayLabel"
                type="button"
                class="flex size-9 items-center justify-center rounded-full border font-sans text-sm font-semibold"
                :class="
                    form.weekdays.includes(index + 1)
                        ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-accent)] text-white'
                        : 'border-cd-line bg-white text-cd-ink'
                "
                :aria-pressed="form.weekdays.includes(index + 1)"
                :data-test="`repeat-day-${index + 1}`"
                @click="form.weekdays = toggleWeekday(form.weekdays, index + 1)"
            >
                {{ dayLabel }}
            </button>
        </div>

        <div
            v-if="form.weekdays.length > 0"
            class="mt-3 grid gap-3 font-sans text-sm sm:grid-cols-2"
        >
            <label class="block">
                <span class="text-xs text-cd-ink-muted">開始</span>
                <input
                    v-model="form.starts_on"
                    type="date"
                    class="mt-1 block w-full rounded-lg border border-cd-line px-3 py-2"
                    data-test="repeat-starts-on"
                />
                <InputError class="mt-1" :message="form.errors.starts_on" />
            </label>
            <label class="block">
                <span class="text-xs text-cd-ink-muted"
                    >終了（なければ空のまま）</span
                >
                <input
                    v-model="form.ends_on"
                    type="date"
                    class="mt-1 block w-full rounded-lg border border-cd-line px-3 py-2"
                    data-test="repeat-ends-on"
                />
                <InputError class="mt-1" :message="form.errors.ends_on" />
            </label>
        </div>

        <InputError class="mt-2" :message="form.errors.weekdays" />

        <div class="mt-4 flex items-center justify-end gap-3">
            <Button
                type="button"
                :disabled="form.processing || !form.isDirty"
                data-test="repeat-save"
                @click="save"
            >
                繰り返しを保存
            </Button>
        </div>
    </section>
</template>
