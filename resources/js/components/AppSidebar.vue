<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CdSidebarNavLink from '@/components/CdSidebarNavLink.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import {
    clearDawnSettingsNavItem as settingsItem,
    navItemsFor,
} from '@/lib/clearDawnNavigation.mjs';
import { dashboard } from '@/routes';

const page = usePage();
const navItems = computed(() => navItemsFor(page.props.auth.user?.features));
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="cd-sidebar">
        <!--
            cd-sidebar-panel: mobile SheetContent is teleported outside .cd-sidebar,
            so app.css matches the drawer via :has(.cd-sidebar-panel).
        -->
        <div
            class="cd-sidebar-panel relative flex h-full min-h-0 w-full flex-1 flex-col"
        >
            <div
                aria-hidden="true"
                class="cd-sidebar-decor pointer-events-none absolute inset-0 overflow-hidden group-data-[collapsible=icon]:hidden"
            >
                <img
                    src="/images/decorations/stars-soft.png"
                    alt=""
                    class="absolute inset-x-0 top-0 w-full opacity-45"
                />
                <img
                    src="/images/decorations/stars-soft.png"
                    alt=""
                    class="absolute inset-x-0 top-64 w-full rotate-180 opacity-25"
                />
                <img
                    src="/images/decorations/moon-glow.png"
                    alt=""
                    class="absolute top-28 right-4 w-20 -scale-x-100 opacity-90 landscape-compact:top-16 landscape-compact:w-12"
                />
            </div>

            <SidebarHeader class="relative z-10 items-center">
                <Link
                    :href="dashboard()"
                    aria-label="Clear Dawn ダッシュボード"
                    class="cd-sidebar-brand mx-auto mt-8 flex items-baseline font-wordmark group-data-[collapsible=icon]:mt-1 landscape-compact:mt-4"
                >
                    <span
                        class="text-6xl leading-none group-data-[collapsible=icon]:text-2xl landscape-compact:text-4xl"
                        >C</span
                    >
                    <span
                        class="-ml-3 translate-y-3 text-5xl leading-none group-data-[collapsible=icon]:hidden landscape-compact:-ml-2 landscape-compact:translate-y-2 landscape-compact:text-3xl"
                        >D</span
                    >
                </Link>
                <span
                    class="cd-sidebar-wordmark mt-3 font-wordmark text-[0.7rem] tracking-[0.32em] group-data-[collapsible=icon]:hidden landscape-compact:mt-2 landscape-compact:tracking-[0.24em]"
                >
                    Clear Dawn
                </span>
            </SidebarHeader>

            <SidebarContent
                class="relative z-10 justify-center overflow-visible landscape-compact:justify-start landscape-compact:overflow-y-auto"
            >
                <nav
                    aria-label="メインメニュー"
                    class="mt-8 flex flex-col items-center gap-5 group-data-[collapsible=icon]:mt-8 group-data-[collapsible=icon]:gap-5 landscape-compact:mt-10 landscape-compact:gap-2"
                >
                    <CdSidebarNavLink
                        v-for="item in navItems"
                        :key="item.key"
                        :item="item"
                    />
                </nav>
            </SidebarContent>

            <SidebarFooter
                class="relative z-10 items-center pb-6 landscape-compact:pb-2"
            >
                <nav aria-label="設定" class="flex flex-col items-center">
                    <CdSidebarNavLink :item="settingsItem" />
                </nav>
            </SidebarFooter>
        </div>
    </Sidebar>
    <slot />
</template>
