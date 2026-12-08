<script setup lang="ts">
import { computed } from 'vue';
import type { HTMLAttributes } from 'vue';
import { applyModelModifiers, osControlClass } from '@/lib/osControl.mjs';
import type { OsControlSize, OsControlTone } from '@/lib/osControl.mjs';
import { cn } from '@/lib/utils';

/**
 * OS デザインの選択欄（ネイティブの <select>。スマホでは端末の選択画面が開く）。
 *
 * 選択肢は <option> を中に書く。
 *
 * v-model（.number / .trim も可）でも、:value と @change の組み合わせ（送信時にフォームの値を読む画面）でも使える。
 * 値を結び付けるのは v-model を使ったときだけで、部品の中には値を持たない。
 * 中に値を持つと、:value だけを渡した画面で入力のたびに描き直され、初期値に戻ってしまうため。
 * それ以外の属性・イベントは中の <select> にそのまま渡る。
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modelValue?: string | number | null;
        modelModifiers?: Partial<Record<'number' | 'trim', true>>;
        size?: OsControlSize;
        tone?: OsControlTone;
        class?: HTMLAttributes['class'];
    }>(),
    {
        modelValue: undefined,
        modelModifiers: () => ({}),
        size: 'md',
        tone: 'yoyu',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string | number];
}>();

/** v-model のときだけ value を渡す（それ以外は親の :value がそのまま効く）。 */
const valueBinding = computed(() =>
    props.modelValue === undefined ? {} : { value: props.modelValue ?? '' },
);

function onChange(event: Event): void {
    emit(
        'update:modelValue',
        applyModelModifiers(
            (event.target as HTMLSelectElement).value,
            props.modelModifiers,
        ),
    );
}
</script>

<template>
    <select
        v-bind="{ ...valueBinding, ...$attrs }"
        :class="cn(osControlClass(props.size, props.tone), props.class)"
        @change="onChange"
    >
        <slot />
    </select>
</template>
