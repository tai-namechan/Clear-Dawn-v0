<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { applyModelModifiers, osControlClass } from '@/lib/osControl.mjs';
import type { OsControlSize, OsControlTone } from '@/lib/osControl.mjs';
import { cn } from '@/lib/utils';

/**
 * OS デザインの1行入力（テキスト・数値・日付など。type はそのまま渡す）。
 *
 * v-model（.number / .trim も可）でも、:value と @input の組み合わせでも使える。
 * それ以外の属性・イベントは中の <input> にそのまま渡る。
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        size?: OsControlSize;
        tone?: OsControlTone;
        class?: HTMLAttributes['class'];
    }>(),
    { size: 'md', tone: 'yoyu' },
);

const [model, modifiers] = defineModel<string | number | null>({
    set: (value) =>
        typeof value === 'string'
            ? applyModelModifiers(value, modifiers)
            : value,
});
</script>

<template>
    <input
        :value="model"
        :class="cn(osControlClass(props.size, props.tone), props.class)"
        v-bind="$attrs"
        @input="model = ($event.target as HTMLInputElement).value"
    />
</template>
