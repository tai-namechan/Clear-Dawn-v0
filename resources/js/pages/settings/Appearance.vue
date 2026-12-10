<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import Heading from '@/components/Heading.vue';
import ThemePreview from '@/components/settings/ThemePreview.vue';
import { setColorTheme } from '@/composables/useColorTheme';
import { colorThemeKey } from '@/lib/colorTheme.mjs';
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

interface ChoiceOption {
    value: string;
    label: string;
}

interface Selection {
    theme: string;
    season: string;
    sport: string;
}

const props = defineProps<{
    themes: ThemeOption[];
    seasons: ChoiceOption[];
    sports: ChoiceOption[];
    selection: Selection;
    currentSeason: string;
}>();

const selected = reactive<Selection>({ ...props.selection });
const saveFailed = ref(false);

watch(
    () => props.selection,
    (saved) => {
        Object.assign(selected, saved);
    },
);

const currentSeasonLabel = computed(
    () =>
        props.seasons.find((season) => season.value === props.currentSeason)
            ?.label ?? '',
);

/** テーマの見本に使う値（季節・スポーツは、いま選んでいる季節・競技で描く）。 */
function previewKey(theme: string): string {
    return colorThemeKey({ ...selected, theme }, props.currentSeason);
}

/**
 * 選んだものを保存を待たずに全画面へ当て、裏で保存する。
 * 保存できなかったとき（入力エラー・サーバーのエラー・通信の失敗）は、保存済みの選択に戻す。
 */
function save(change: Partial<Selection>): void {
    const next = { ...selected, ...change };

    if (
        next.theme === selected.theme &&
        next.season === selected.season &&
        next.sport === selected.sport
    ) {
        return;
    }

    const saved = { ...props.selection };
    Object.assign(selected, next);
    saveFailed.value = false;
    setColorTheme(colorThemeKey(next, props.currentSeason));

    const rollback = (): void => {
        Object.assign(selected, saved);
        saveFailed.value = true;
        setColorTheme(colorThemeKey(saved, props.currentSeason));
    };

    // 選択はまとめて送る。前の保存が終わる前に次を選ぶと前の通信は打ち切られるので、
    // 変えた項目だけを送ると、打ち切られた側の季節・競技が保存されないまま消える。
    router.patch(
        AppearanceController.update.url(),
        { ...next },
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

function choiceClass(isSelected: boolean): string {
    return isSelected
        ? 'border-transparent bg-[var(--cd-theme-accent)] text-[var(--cd-theme-on-accent)]'
        : 'border-[var(--cd-theme-line)] bg-[var(--cd-theme-card)] text-[var(--cd-theme-ink)] hover:border-[var(--cd-theme-accent)]';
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
                        selected.theme === theme.value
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
                        :checked="selected.theme === theme.value"
                        @change="save({ theme: theme.value })"
                    />
                    <ThemePreview :theme="previewKey(theme.value)" />
                    <span class="flex items-center gap-1.5 px-1">
                        <span
                            class="text-sm font-semibold text-[var(--cd-theme-ink)]"
                        >
                            {{ theme.label }}
                        </span>
                        <Check
                            v-if="selected.theme === theme.value"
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

        <fieldset v-if="selected.theme === 'seasonal'" class="mt-6">
            <legend
                class="mb-3 text-sm font-semibold text-[var(--cd-theme-ink)]"
            >
                季節
            </legend>
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="season in seasons"
                    :key="season.value"
                    class="cursor-pointer rounded-full border px-4 py-2 text-sm font-medium transition-colors focus-within:ring-2 focus-within:ring-[var(--cd-theme-focus-ring)]"
                    :class="choiceClass(selected.season === season.value)"
                    :data-test="`season-option-${season.value}`"
                >
                    <input
                        type="radio"
                        name="season"
                        class="sr-only"
                        :value="season.value"
                        :checked="selected.season === season.value"
                        @change="save({ season: season.value })"
                    />
                    {{ season.label }}
                    <template v-if="season.value === 'auto'">
                        （今は{{ currentSeasonLabel }}）
                    </template>
                </label>
            </div>
            <p class="mt-2 text-xs text-[var(--cd-theme-sub)]">
                季節に合わせると、春は 3〜5 月・夏は 6〜8 月・秋は 9〜11
                月・冬は 12〜2 月で切り替わります。
            </p>
        </fieldset>

        <fieldset v-if="selected.theme === 'sports'" class="mt-6">
            <legend
                class="mb-3 text-sm font-semibold text-[var(--cd-theme-ink)]"
            >
                競技
            </legend>
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="sport in sports"
                    :key="sport.value"
                    class="cursor-pointer rounded-full border px-4 py-2 text-sm font-medium transition-colors focus-within:ring-2 focus-within:ring-[var(--cd-theme-focus-ring)]"
                    :class="choiceClass(selected.sport === sport.value)"
                    :data-test="`sport-option-${sport.value}`"
                >
                    <input
                        type="radio"
                        name="sport"
                        class="sr-only"
                        :value="sport.value"
                        :checked="selected.sport === sport.value"
                        @change="save({ sport: sport.value })"
                    />
                    {{ sport.label }}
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
