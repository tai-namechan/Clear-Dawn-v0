<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * OS デザインのフォームの1項目（見出し＋入力部品）。<label> で囲むので、見出しを押すと入力に移る。
 *
 * 見出しは label（文字列）か #label スロット。入力部品は既定のスロットに置く。
 * error を渡すと入力の下に赤字で出す（role="alert" で読み上げる）。
 */
const props = withDefaults(
    defineProps<{
        label?: string;
        hint?: string;
        error?: string | null;
        /** 横に並べるとき（ブロックにしない）。 */
        inline?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    { inline: false },
);
</script>

<template>
    <label
        :class="
            cn(
                props.inline ? '' : 'block',
                'text-[12px] text-os-sub',
                props.class,
            )
        "
    >
        <slot name="label">{{ props.label }}</slot>
        <span class="mt-1 block">
            <slot />
        </span>
        <span v-if="props.hint" class="mt-1 block text-[11px] text-os-faint">
            {{ props.hint }}
        </span>
        <span
            v-if="props.error"
            class="mt-1 block text-[11.5px] text-os-danger"
            role="alert"
        >
            {{ props.error }}
        </span>
    </label>
</template>
