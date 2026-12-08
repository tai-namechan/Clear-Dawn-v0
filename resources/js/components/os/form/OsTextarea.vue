<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { applyModelModifiers, osControlClass } from '@/lib/osControl.mjs';
import type { OsControlSize, OsControlTone } from '@/lib/osControl.mjs';
import { cn } from '@/lib/utils';

/**
 * OS デザインの複数行入力。v-model（.trim も可）でも、:value と @input でも使える。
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

const [model, modifiers] = defineModel<string | null>({
    set: (value) =>
        typeof value === 'string'
            ? String(applyModelModifiers(value, modifiers))
            : value,
});
</script>

<template>
    <textarea
        :value="model ?? undefined"
        :class="cn(osControlClass(props.size, props.tone), props.class)"
        v-bind="$attrs"
        @input="model = ($event.target as HTMLTextAreaElement).value"
    />
</template>
