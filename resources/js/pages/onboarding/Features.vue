<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import FeatureSelectionController from '@/actions/App/Http/Controllers/FeatureSelectionController';
import FeatureChecklist from '@/components/FeatureChecklist.vue';
import { Button } from '@/components/ui/button';
import type { ClearDawnNavKey } from '@/lib/clearDawnNavigation.mjs';

defineOptions({
    layout: {
        title: '使う機能を選ぶ',
        description:
            '選んだ機能だけがメニューに並びます。あとから設定でいつでも変えられます。',
    },
});

const props = defineProps<{
    features: { value: ClearDawnNavKey; label: string; description: string }[];
    selected: string[];
}>();

const form = useForm({ features: [...props.selected] });

function submit(): void {
    form.post(FeatureSelectionController.store.url());
}
</script>

<template>
    <Head title="使う機能を選ぶ" />

    <form class="space-y-6" @submit.prevent="submit">
        <FeatureChecklist
            v-model="form.features"
            :features="features"
            :error="form.errors.features"
            variant="preview"
        />
        <Button
            type="submit"
            class="w-full"
            :disabled="form.processing || form.features.length === 0"
            data-test="start-button"
        >
            始める
        </Button>
    </form>
</template>
