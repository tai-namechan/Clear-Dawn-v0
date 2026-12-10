<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import Heading from '@/components/Heading.vue';
import ThemePreview from '@/components/settings/ThemePreview.vue';
import { setColorTheme } from '@/composables/useColorTheme';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: '外観',
                href: edit(),
            },
        ],
    },
});

interface ThemeOption {
    value: string;
    label: string;
    description: string;
}

defineProps<{
    themes: ThemeOption[];
}>();

const page = usePage();
const savedTheme = computed(() => page.props.auth.user?.theme ?? 'standard');
const selectedTheme = ref(savedTheme.value);
const saveFailed = ref(false);

watch(savedTheme, (theme) => {
    selectedTheme.value = theme;
});

/**
 * 選んだテーマを保存を待たずに全画面へ当て、裏で保存する。
 * 保存できなかったとき（入力エラー・サーバーのエラー・通信の失敗）は、保存済みのテーマに戻す。
 */
function selectTheme(theme: string): void {
    if (theme === selectedTheme.value) {
        return;
    }

    const previousTheme = savedTheme.value;
    selectedTheme.value = theme;
    saveFailed.value = false;
    setColorTheme(theme);

    const rollback = (): void => {
        selectedTheme.value = previousTheme;
        saveFailed.value = true;
        setColorTheme(previousTheme);
    };

    router.patch(
        AppearanceController.update.url(),
        { theme },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                // 先読みしたページには保存前のテーマが入っているので捨てる。
                router.flushAll();
            },
            onError: rollback,
            onNetworkError: () => {
                rollback();

                return false;
            },
            onHttpException: () => {
                rollback();

                return false;
            },
        },
    );
}
</script>

<template>
    <Head title="外観" />

    <h1 class="sr-only">外観</h1>

    <div class="cd-panel p-6 md:p-8">
        <Heading
            variant="small"
            title="テーマ"
            description="色と背景を選べます。画面の並びとボタンの位置はどのテーマでも同じです。"
            class="mb-6"
        />

        <fieldset>
            <legend class="sr-only">テーマ</legend>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <label
                    v-for="theme in themes"
                    :key="theme.value"
                    class="group relative flex cursor-pointer flex-col gap-2 rounded-2xl border-2 p-2 transition-colors focus-within:ring-2 focus-within:ring-[var(--cd-theme-focus-ring)]"
                    :class="
                        selectedTheme === theme.value
                            ? 'border-[var(--cd-theme-accent)]'
                            : 'border-transparent hover:border-[var(--cd-theme-line)]'
                    "
                    :data-test="`theme-option-${theme.value}`"
                >
                    <input
                        type="radio"
                        name="theme"
                        class="sr-only"
                        :value="theme.value"
                        :checked="selectedTheme === theme.value"
                        @change="selectTheme(theme.value)"
                    />
                    <ThemePreview :theme="theme.value" />
                    <span class="flex items-center gap-1.5 px-1">
                        <span
                            class="text-sm font-semibold text-[var(--cd-theme-ink)]"
                        >
                            {{ theme.label }}
                        </span>
                        <Check
                            v-if="selectedTheme === theme.value"
                            :size="16"
                            :stroke-width="2.4"
                            class="text-[var(--cd-theme-accent)]"
                            aria-hidden="true"
                        />
                    </span>
                    <span
                        class="px-1 text-xs leading-relaxed text-[var(--cd-theme-sub)]"
                    >
                        {{ theme.description }}
                    </span>
                </label>
            </div>
        </fieldset>

        <p
            v-if="saveFailed"
            role="alert"
            class="mt-4 text-sm text-[var(--cd-sem-over)]"
        >
            テーマを保存できませんでした。時間をおいてもう一度お試しください。
        </p>
    </div>
</template>
