<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { clearDawnNavIcons } from '@/lib/clearDawnNavIcons';
import type { ClearDawnNavItem } from '@/lib/clearDawnNavigation.mjs';
import { isNavPathActive } from '@/lib/clearDawnNavigation.mjs';

/** サイドバーの 1 項目（主な行き先と、下に分けて置く設定で共通）。 */
const props = defineProps<{
    item: ClearDawnNavItem;
}>();

const page = usePage();
const isActive = computed(() => isNavPathActive(props.item.paths, page.url));
</script>

<template>
    <Link
        :href="item.href"
        :aria-current="isActive ? 'page' : undefined"
        class="cd-sidebar-nav-link flex w-24 flex-col items-center justify-center gap-2 rounded-2xl px-3 py-3 transition-colors group-data-[collapsible=icon]:w-auto group-data-[collapsible=icon]:border-transparent group-data-[collapsible=icon]:bg-transparent group-data-[collapsible=icon]:p-2 landscape-compact:w-20 landscape-compact:gap-1 landscape-compact:rounded-xl landscape-compact:px-2 landscape-compact:py-1.5"
        :class="{ 'is-active': isActive }"
    >
        <component
            :is="clearDawnNavIcons[item.key]"
            :size="26"
            :stroke-width="2.2"
            class="landscape-compact:size-5"
        />
        <span
            class="font-title text-xs font-semibold tracking-[0.06em] whitespace-nowrap group-data-[collapsible=icon]:hidden landscape-compact:text-[0.65rem] landscape-compact:tracking-[0.12em]"
        >
            {{ item.label }}
        </span>
    </Link>
</template>
