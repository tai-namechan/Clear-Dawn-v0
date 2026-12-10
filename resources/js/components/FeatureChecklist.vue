<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { clearDawnNavIcons } from '@/lib/clearDawnNavIcons';
import type { ClearDawnNavKey } from '@/lib/clearDawnNavigation.mjs';

/**
 * 使う機能を選ぶチェックリスト（初回の選択画面と設定 > 機能で共通。docs/product/feature-selection.md）。
 * 選んだ値は決まった順番（ナビの順）で返す。
 *
 * - list: アイコンと説明の一覧（設定。中身を知っている人がすばやく選ぶ）
 * - preview: 各機能の画面の縮小を並べる（初回。使ったことがない人が見て選ぶ）。
 *   縮小画像は public/images/onboarding/feature-<key>.webp（docs/design/assets.md）。
 */
interface FeatureOption {
    value: ClearDawnNavKey;
    label: string;
    description: string;
}

const props = withDefaults(
    defineProps<{
        features: FeatureOption[];
        error?: string;
        variant?: 'list' | 'preview';
    }>(),
    { error: undefined, variant: 'list' },
);

const selected = defineModel<string[]>({ required: true });

function toggle(value: string, checked: boolean): void {
    const next = new Set(selected.value);

    if (checked) {
        next.add(value);
    } else {
        next.delete(value);
    }

    selected.value = props.features
        .map((feature) => feature.value)
        .filter((featureValue) => next.has(featureValue));
}
</script>

<template>
    <fieldset v-if="variant === 'preview'" class="space-y-3">
        <legend class="sr-only">使う機能</legend>
        <div class="grid grid-cols-2 gap-3">
            <label
                v-for="feature in features"
                :key="feature.value"
                :for="`feature-${feature.value}`"
                class="relative flex cursor-pointer flex-col rounded-2xl border-2 p-2 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[var(--cd-theme-focus-ring)]"
                :class="
                    selected.includes(feature.value)
                        ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-selected)]'
                        : 'border-[var(--cd-theme-line)] bg-[var(--cd-theme-card)]'
                "
                :data-test="`feature-option-${feature.value}`"
            >
                <span
                    class="block aspect-[4/5] overflow-hidden rounded-xl border border-[var(--cd-theme-line)] bg-[var(--cd-theme-bg)]"
                >
                    <img
                        :src="`/images/onboarding/feature-${feature.value}.webp`"
                        :alt="`${feature.label}の画面`"
                        class="h-full w-full object-cover object-top transition-[filter,opacity]"
                        :class="
                            selected.includes(feature.value)
                                ? ''
                                : 'opacity-55 grayscale'
                        "
                        loading="lazy"
                    />
                </span>
                <Checkbox
                    :id="`feature-${feature.value}`"
                    :model-value="selected.includes(feature.value)"
                    class="absolute top-3.5 right-3.5 size-6 rounded-full bg-[var(--cd-theme-card)] shadow-sm"
                    @update:model-value="toggle(feature.value, $event === true)"
                />
                <span
                    class="mt-2 px-1 text-sm font-semibold text-[var(--cd-theme-ink)]"
                >
                    {{ feature.label }}
                </span>
                <span
                    class="px-1 pb-1 text-[0.7rem] leading-snug text-[var(--cd-theme-sub)]"
                >
                    {{ feature.description }}
                </span>
            </label>
        </div>
        <InputError :message="error" />
    </fieldset>

    <fieldset v-else class="space-y-3">
        <legend class="sr-only">使う機能</legend>
        <label
            v-for="feature in features"
            :key="feature.value"
            :for="`feature-${feature.value}`"
            class="flex cursor-pointer items-center gap-3 rounded-2xl border p-4 transition-colors"
            :class="
                selected.includes(feature.value)
                    ? 'border-[var(--cd-theme-accent)] bg-[var(--cd-theme-selected)]'
                    : 'border-[var(--cd-theme-line)] bg-[var(--cd-theme-card)]'
            "
            :data-test="`feature-option-${feature.value}`"
        >
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--cd-theme-accent-soft)] text-[var(--cd-theme-accent)]"
                aria-hidden="true"
            >
                <component
                    :is="clearDawnNavIcons[feature.value]"
                    :size="20"
                    :stroke-width="2"
                />
            </span>
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-sm font-semibold text-[var(--cd-theme-ink)]">
                    {{ feature.label }}
                </span>
                <span class="text-xs text-[var(--cd-theme-sub)]">
                    {{ feature.description }}
                </span>
            </span>
            <Checkbox
                :id="`feature-${feature.value}`"
                :model-value="selected.includes(feature.value)"
                @update:model-value="toggle(feature.value, $event === true)"
            />
        </label>
        <InputError :message="error" />
    </fieldset>
</template>
