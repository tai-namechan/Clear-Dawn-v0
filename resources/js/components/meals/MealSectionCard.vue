<script setup lang="ts">
import { MoreVertical, Plus } from '@lucide/vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { MealEntry, MealSection } from '@/types/routine';

/**
 * 食事画面の1食分（朝食・昼食・夕食・間食）のカード。
 *
 * 食べたものを常に開いて見せる（たたまない）。各行は押すと編集、… から編集・コピー・削除。
 * 下の「＋ ○○に追加」で、その区分を選んだ状態の追加パネルを開く（add を送る）。
 */
defineProps<{ section: MealSection }>();

defineEmits<{
    add: [mealType: MealSection['meal_type']];
    edit: [entry: MealEntry];
    copy: [entry: MealEntry];
    remove: [entry: MealEntry];
    'preview-photo': [entry: MealEntry];
}>();

function format(value: number | string): string {
    return Number(value).toLocaleString('ja-JP', { maximumFractionDigits: 1 });
}
</script>

<template>
    <section :aria-label="section.label" class="cd-meals-card font-sans">
        <div class="flex items-center justify-between px-3.5 pt-2.5 pb-1.5">
            <h2 class="cd-meals-ink text-[15px] font-bold">
                {{ section.label }}
            </h2>
            <span class="cd-meals-sub text-xs tabular-nums">{{
                section.entries.length > 0
                    ? `${format(section.subtotal.kcal)} kcal`
                    : 'まだ記録なし'
            }}</span>
        </div>
        <ul v-if="section.entries.length > 0">
            <li
                v-for="entry in section.entries"
                :key="entry.id"
                class="flex items-center gap-2 border-t border-[var(--cd-theme-line-faint)] py-1 pr-1 pl-3.5"
            >
                <button
                    v-if="entry.has_photo && entry.photo_url"
                    type="button"
                    class="size-10 shrink-0 overflow-hidden rounded-lg border border-[var(--cd-theme-line)]"
                    :aria-label="`${entry.name} の写真を見る`"
                    @click="$emit('preview-photo', entry)"
                >
                    <img
                        :src="entry.photo_url"
                        :alt="entry.name"
                        class="size-full object-cover"
                    />
                </button>
                <button
                    type="button"
                    class="flex min-h-11 min-w-0 flex-1 items-center justify-between gap-3 text-left"
                    :aria-label="`${entry.name} を編集`"
                    @click="$emit('edit', entry)"
                >
                    <span class="min-w-0">
                        <span class="cd-meals-ink block truncate text-sm">
                            {{ entry.name }}
                            <span
                                v-if="Number(entry.quantity) !== 1"
                                class="cd-meals-sub"
                                >× {{ format(entry.quantity) }}</span
                            >
                        </span>
                        <span
                            class="cd-meals-sub block text-[11px] tabular-nums"
                            >P {{ format(entry.protein_g) }} · F
                            {{ format(entry.fat_g) }} · C
                            {{ format(entry.carb_g) }}</span
                        >
                    </span>
                    <span class="cd-meals-sub shrink-0 text-sm tabular-nums">{{
                        format(entry.kcal)
                    }}</span>
                </button>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="cd-meals-sub inline-flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-[var(--cd-theme-selected)]"
                            :aria-label="`${entry.name} の操作`"
                        >
                            <MoreVertical :size="18" :stroke-width="1.8" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem @select="$emit('edit', entry)"
                            >編集</DropdownMenuItem
                        >
                        <DropdownMenuItem @select="$emit('copy', entry)"
                            >コピー</DropdownMenuItem
                        >
                        <DropdownMenuItem
                            class="text-destructive"
                            @select="$emit('remove', entry)"
                            >削除</DropdownMenuItem
                        >
                    </DropdownMenuContent>
                </DropdownMenu>
            </li>
        </ul>
        <button
            type="button"
            class="cd-meals-link flex min-h-11 w-full items-center gap-1.5 border-t border-[var(--cd-theme-line-faint)] px-3.5 text-[13px] font-bold"
            @click="$emit('add', section.meal_type)"
        >
            <Plus :size="15" :stroke-width="2" aria-hidden="true" />
            {{ section.label }}に追加
        </button>
    </section>
</template>
