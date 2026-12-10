<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { clearDawnNavIcons } from '@/lib/clearDawnNavIcons';
import type { ClearDawnNavKey } from '@/lib/clearDawnNavigation.mjs';

/**
 * 使う機能を選ぶチェックリスト（初回の選択画面と設定 > 機能で共通。docs/product/feature-selection.md）。
 * 選んだ値は決まった順番（ナビの順）で返す。
 */
interface FeatureOption {
    value: ClearDawnNavKey;
    label: string;
    description: string;
}

const props = defineProps<{
    features: FeatureOption[];
    error?: string;
}>();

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
    <fieldset class="space-y-3">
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
