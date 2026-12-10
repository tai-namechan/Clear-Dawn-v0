<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import FeatureController from '@/actions/App/Http/Controllers/Settings/FeatureController';
import FeatureChecklist from '@/components/FeatureChecklist.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import type { ClearDawnNavKey } from '@/lib/clearDawnNavigation.mjs';
import { edit } from '@/routes/features';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: '機能',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{
    features: { value: ClearDawnNavKey; label: string; description: string }[];
    selected: string[];
}>();

const form = useForm({ features: [...props.selected] });

function submit(): void {
    form.patch(FeatureController.update.url(), { preserveScroll: true });
}
</script>

<template>
    <Head title="機能" />

    <h1 class="sr-only">機能</h1>

    <div class="cd-panel p-6 md:p-8">
        <Heading
            variant="small"
            title="使う機能"
            description="選んだ機能だけがメニューに並びます。外した機能の記録は消えません。"
            class="mb-6"
        />

        <form class="space-y-6" @submit.prevent="submit">
            <FeatureChecklist
                v-model="form.features"
                :features="features"
                :error="form.errors.features"
            />
            <Button
                type="submit"
                :disabled="form.processing || form.features.length === 0"
                data-test="save-features-button"
            >
                保存する
            </Button>
        </form>
    </div>
</template>
