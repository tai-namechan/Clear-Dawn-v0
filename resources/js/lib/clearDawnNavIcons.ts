import {
    CircleCheck,
    ClipboardList,
    Grid2x2,
    HeartPulse,
    Settings,
    Utensils,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { ClearDawnNavItem } from '@/lib/clearDawnNavigation.mjs';

/** サイドバーと下部ナビで共通のアイコン。 */
export const clearDawnNavIcons: Record<ClearDawnNavItem['key'], Component> = {
    today: Grid2x2,
    issues: ClipboardList,
    meals: Utensils,
    condition: HeartPulse,
    practice: CircleCheck,
    settings: Settings,
};
