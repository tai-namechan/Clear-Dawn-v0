<script setup lang="ts">
/**
 * テーマの見本（設定 > 外観）。data-cd-theme を付けた中だけ、そのテーマのトークンで描く。
 * 中では --cd-theme-* を直接使う（shadcn/ui の --primary などは <html> のテーマで決まるため）。
 */
defineProps<{
    theme: string;
}>();
</script>

<template>
    <div :data-cd-theme="theme" class="cd-theme-preview" aria-hidden="true">
        <p class="cd-theme-preview-title">今日</p>
        <div class="cd-theme-preview-card">
            <span class="cd-theme-preview-line" />
            <span class="cd-theme-preview-line cd-theme-preview-line-short" />
            <span class="cd-theme-preview-track">
                <span class="cd-theme-preview-fill" />
            </span>
        </div>
        <span class="cd-theme-preview-button">記録する</span>
        <span class="cd-theme-preview-nav">
            <span class="cd-theme-preview-tab cd-theme-preview-tab-active" />
            <span class="cd-theme-preview-tab" />
            <span class="cd-theme-preview-tab" />
            <span class="cd-theme-preview-tab" />
        </span>
    </div>
</template>
