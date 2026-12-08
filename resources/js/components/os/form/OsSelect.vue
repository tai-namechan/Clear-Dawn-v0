<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { applyModelModifiers, osControlClass } from '@/lib/osControl.mjs';
import type { OsControlSize, OsControlTone } from '@/lib/osControl.mjs';
import { cn } from '@/lib/utils';

/**
 * OS デザインの選択欄（ネイティブの <select>。スマホでは端末の選択画面が開く）。
 *
 * 選択肢は <option> を中に書く。v-model（.number も可）でも、:value と @change でも使える。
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
    <select
        :value="model"
        :class="cn(osControlClass(props.size, props.tone), props.class)"
        v-bind="$attrs"
        @change="model = ($event.target as HTMLSelectElement).value"
    >
        <slot />
    </select>
</template>
