<script setup lang="ts">
/** 課題の状態のラベル。8 値それぞれの色と文字（色だけに頼らない）。色は clear-dawn-issues.css。 */
defineProps<{
    status: string;
    label: string;
}>();
</script>

<template>
    <span :class="['cd-issue-status', `cd-issue-status--${status}`]">
        {{ label }}
    </span>
</template>
