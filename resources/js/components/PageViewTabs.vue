<script setup lang="ts">
export type PageViewTab = {
    id: string;
    label: string;
    /** 幅の狭い画面（スマホ）で使う短い名前。省くと label のまま（例: 活動テンプレート → テンプレート） */
    shortLabel?: string;
};

interface Props {
    tabs: PageViewTab[];
    modelValue: string;
    ariaLabel?: string;
    /** segment: 塗りの丸いタブ（既定）。underline: 下線だけの控えめなタブ（食事画面など）。 */
    variant?: 'segment' | 'underline';
}

withDefaults(defineProps<Props>(), {
    ariaLabel: undefined,
    variant: 'segment',
});

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();
</script>

<template>
    <!-- segment: same pill as the home and records tabs. underline: quiet tabs. -->
    <div
        :class="[
            variant === 'underline' ? 'cd-view-tabs-underline' : 'cd-segment',
            'w-full font-sans',
        ]"
        role="tablist"
        :aria-label="ariaLabel ?? '表示切替'"
    >
        <button
            v-for="tab in tabs"
            :id="`tab-${tab.id}`"
            :key="tab.id"
            type="button"
            role="tab"
            :aria-selected="modelValue === tab.id"
            :aria-controls="`panel-${tab.id}`"
            @click="emit('update:modelValue', tab.id)"
        >
            <template v-if="tab.shortLabel">
                <span class="sm:hidden">{{ tab.shortLabel }}</span>
                <span class="hidden sm:inline">{{ tab.label }}</span>
            </template>
            <template v-else>{{ tab.label }}</template>
        </button>
    </div>
</template>
