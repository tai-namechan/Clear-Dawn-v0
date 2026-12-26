<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Camera, Download, Plus, ScanBarcode, Search, Star } from '@lucide/vue';
import type { EChartsCoreOption } from 'echarts/core';
import { computed, ref, watch } from 'vue';
import BarcodeLookupModal from '@/components/BarcodeLookupModal.vue';
import DateNavigator from '@/components/DateNavigator.vue';
import MealAddPanel from '@/components/meals/MealAddPanel.vue';
import MealSectionCard from '@/components/meals/MealSectionCard.vue';
import MealsSettingsPanel from '@/components/meals/MealsSettingsPanel.vue';
import MealsSummaryStrip from '@/components/meals/MealsSummaryStrip.vue';
import MealsTrendsPanel from '@/components/meals/MealsTrendsPanel.vue';
import PageTabShell from '@/components/PageTabShell.vue';
import PageViewTabs from '@/components/PageViewTabs.vue';
import BodyStoryExportButton from '@/components/records/BodyStoryExportButton.vue';
import RestaurantLookupModal from '@/components/RestaurantLookupModal.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { apiFetch } from '@/lib/apiFetch';
import {
    CHART_COLORS,
    chartAxisLabel,
    chartAxisLine,
    chartLegend,
    chartLineSeriesStyle,
    chartSplitLine,
    nutritionSeriesByDate,
} from '@/lib/chartTheme';
import {
    MEAL_QUANTITY_MAX,
    MEAL_QUANTITY_MIN,
    mealNutritionTotals,
    perUnitNutrition,
    servingUnit,
    stepMealQuantity,
} from '@/lib/mealCart.mjs';
import { hapticSuccess } from '@/lib/native/haptics';
import { PFC_COLORS } from '@/lib/pfcColors';
import type {
    FoodItem,
    MealEntry,
    MealSection,
    NutritionChartPoint,
    NutritionGoal,
    NutritionTotals,
} from '@/types/routine';

interface Props {
    date: string;
    from: string;
    to: string;
    sections: MealSection[];
    totals: NutritionTotals;
    goal: NutritionGoal | null;
    chartPoints: NutritionChartPoint[];
}

const props = defineProps<Props>();

type EntryTab = 'food' | 'direct';

const viewTabs = [
    { id: 'today', label: '今日' },
    { id: 'trends', label: '推移' },
    { id: 'settings', label: '設定' },
];

const activeTab = ref('today');
const showGoalModal = ref(false);
const showEntryModal = ref(false);
const editingEntry = ref<MealEntry | null>(null);
const entryMealType = ref<MealSection['meal_type']>('breakfast');
const entryTab = ref<EntryTab>('food');
const saving = ref(false);
const message = ref<string | null>(null);

const goalForm = ref({
    kcal: props.goal?.kcal ?? '2200',
    protein_g: props.goal?.protein_g ?? '120',
    fat_g: props.goal?.fat_g ?? '70',
    carb_g: props.goal?.carb_g ?? '250',
});

const foodQuery = ref('');
const foodResults = ref<FoodItem[]>([]);
const usualFavorites = ref<FoodItem[]>([]);
const usualRecent = ref<FoodItem[]>([]);
const usualFrequent = ref<FoodItem[]>([]);
const showUsualSections = ref(false);
const selectedFood = ref<FoodItem | null>(null);
const entryForm = ref({
    name: '',
    quantity: '1',
    kcal: '',
    protein_g: '',
    fat_g: '',
    carb_g: '',
    note: '',
    register_as_food: false,
});
const showCopyModal = ref(false);
const copyingEntry = ref<MealEntry | null>(null);
const previewingEntry = ref<MealEntry | null>(null);
const copyForm = ref({
    eaten_on: '',
    meal_type: 'breakfast' as MealSection['meal_type'],
    quantity: '1',
});

const showBarcodeModal = ref(false);
const showRestaurantModal = ref(false);
const restaurantInitialStep = ref<'photo_capture' | 'menu_input' | undefined>(
    undefined,
);

/** 追加パネル（スマホはシート、パソコンは右側）で選んでいる区分。 */
const addMealType = ref<MealSection['meal_type']>(nextMealType());
const addSheetOpen = ref(false);
/**
 * バーコード・写真・外食のモーダルで使う区分。開くときに決める
 * （追加パネルから開いたらパネルで選んでいる区分、それ以外は空いている区分）。
 */
const lookupMealType = ref<MealSection['meal_type']>(nextMealType());
const addPanelAside = ref<HTMLElement | null>(null);

/**
 * 追加パネルを開く。パソコンでは右側のパネルの区分を切り替えて検索欄へ移り、
 * スマホでは下からシートを出す。
 */
function openAddPanel(mealType?: MealSection['meal_type']): void {
    addMealType.value = mealType ?? nextMealType();

    if (window.matchMedia('(min-width: 1024px)').matches) {
        addPanelAside.value
            ?.querySelector<HTMLInputElement>('input[type="search"]')
            ?.focus();

        return;
    }

    addSheetOpen.value = true;
}

/**
 * シートの中から別の画面（モーダル）を開くときは、先にシートを閉じる（重ねて開かない）。
 */
function fromSheet(open: () => void | Promise<void>): void {
    addSheetOpen.value = false;
    void open();
}

/** 手入力（食品を登録せずに栄養を直接入れる）。 */
function openManualEntry(): void {
    openAddEntry(addMealType.value);
    entryTab.value = 'direct';
}

/** 外食・料理写真の推定が始まらず、待つのをやめたとき。推定の画面を閉じて手入力を開く。 */
function enterManuallyFromLookup(): void {
    showRestaurantModal.value = false;
    openAddEntry(lookupMealType.value);
    entryTab.value = 'direct';
}

/** スマホの食事画面で、合計の下に出す3つの登録方法（iOS 版の標準デザイン）。 */
const quickMethods = [
    {
        key: 'barcode',
        label: 'バーコード',
        icon: ScanBarcode,
        run: () => openBarcodeScanner(),
    },
    {
        key: 'search',
        label: '食品検索',
        icon: Search,
        run: () => openAddPanel(),
    },
    {
        key: 'photo',
        label: '写真で記録',
        icon: Camera,
        run: () => openPhotoEstimate(),
    },
] as const;

function onPanelSaved(count: number): void {
    addSheetOpen.value = false;
    message.value = `${count}品を記録しました。`;
    router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
}

/** 一部だけ記録できたとき。合計は更新し、残りを選び直せるようパネルは開いたままにする。 */
function onPanelPartiallySaved(): void {
    router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
}

/**
 * 編集中の「マイ食品から」の記録の 1 個あたり（記録の合計 ÷ 個数）。食品を選び直さずに
 * 個数だけ変えたとき、合計に個数を掛け直さないために使う。
 */
const editingFoodPerUnit = ref<ReturnType<typeof perUnitNutrition> | null>(
    null,
);

/** いま選んでいる（または編集中の）1 個あたりの栄養。直接入力は入力欄の値が 1 個あたり。 */
const entryPerUnit = computed(() => {
    if (entryTab.value === 'direct') {
        return entryForm.value;
    }

    return selectedFood.value ?? editingFoodPerUnit.value;
});

/** 個数の単位（「1個」→ 個）。読み取れない基準量（100g など）は「× 100g」と出す。 */
const entryUnit = computed(() => {
    if (entryTab.value === 'direct') {
        return '個';
    }

    return (
        servingUnit(selectedFood.value?.serving_label) ??
        (selectedFood.value?.serving_label
            ? `× ${selectedFood.value.serving_label}`
            : '個')
    );
});

const entryQuantityValid = computed(() => {
    const quantity = Number(entryForm.value.quantity);

    return quantity >= MEAL_QUANTITY_MIN && quantity <= MEAL_QUANTITY_MAX;
});

/** 記録する合計（1 個あたり × 個数）。 */
const entryPreview = computed(() => {
    if (!entryPerUnit.value || !entryQuantityValid.value) {
        return null;
    }

    return mealNutritionTotals(
        entryPerUnit.value,
        Number(entryForm.value.quantity),
    );
});

function stepEntryQuantity(direction: 1 | -1): void {
    entryForm.value.quantity = String(
        stepMealQuantity(entryForm.value.quantity, direction),
    );
}

const filterFrom = ref(props.from);
const filterTo = ref(props.to);

watch(
    () => props.goal,
    (goal) => {
        goalForm.value = {
            kcal: goal?.kcal ?? '2200',
            protein_g: goal?.protein_g ?? '120',
            fat_g: goal?.fat_g ?? '70',
            carb_g: goal?.carb_g ?? '250',
        };
    },
);

const kcalChartOption = computed<EChartsCoreOption>(() => {
    const { dates, values } = nutritionSeriesByDate(
        props.chartPoints,
        filterFrom.value,
        filterTo.value,
        'kcal',
    );

    return {
        grid: { left: 48, right: 24, top: 24, bottom: 32 },
        tooltip: { trigger: 'axis' },
        xAxis: {
            type: 'category',
            data: dates,
            axisLabel: chartAxisLabel(11),
            axisLine: chartAxisLine(),
        },
        yAxis: {
            type: 'value',
            axisLabel: chartAxisLabel(11),
            splitLine: chartSplitLine(),
        },
        series: [
            {
                name: 'kcal',
                type: 'line',
                smooth: true,
                ...chartLineSeriesStyle(CHART_COLORS.primary),
                data: values,
                areaStyle: { color: CHART_COLORS.primaryArea },
            },
        ],
    };
});

const pfcChartOption = computed<EChartsCoreOption>(() => {
    const protein = nutritionSeriesByDate(
        props.chartPoints,
        filterFrom.value,
        filterTo.value,
        'protein_g',
    );
    const fat = nutritionSeriesByDate(
        props.chartPoints,
        filterFrom.value,
        filterTo.value,
        'fat_g',
    );
    const carb = nutritionSeriesByDate(
        props.chartPoints,
        filterFrom.value,
        filterTo.value,
        'carb_g',
    );

    return {
        grid: { left: 48, right: 24, top: 40, bottom: 32 },
        tooltip: { trigger: 'axis' },
        legend: chartLegend(11),
        xAxis: {
            type: 'category',
            data: protein.dates,
            axisLabel: chartAxisLabel(11),
            axisLine: chartAxisLine(),
        },
        yAxis: {
            type: 'value',
            axisLabel: chartAxisLabel(11),
            splitLine: chartSplitLine(),
        },
        series: [
            {
                name: 'P',
                type: 'bar',
                stack: 'pfc',
                barMaxWidth: 36,
                data: protein.values,
                itemStyle: { color: PFC_COLORS.p.hex },
            },
            {
                name: 'F',
                type: 'bar',
                stack: 'pfc',
                barMaxWidth: 36,
                data: fat.values,
                itemStyle: { color: PFC_COLORS.f.hex },
            },
            {
                name: 'C',
                type: 'bar',
                stack: 'pfc',
                barMaxWidth: 36,
                data: carb.values,
                itemStyle: {
                    color: PFC_COLORS.c.hex,
                    borderRadius: [4, 4, 0, 0],
                },
            },
        ],
    };
});

const hasChartData = computed(() =>
    props.chartPoints.some(
        (point) =>
            point.kcal > 0 ||
            point.protein_g > 0 ||
            point.fat_g > 0 ||
            point.carb_g > 0,
    ),
);

function formatNum(value: string | number): string {
    return Number(value).toLocaleString('ja-JP', {
        maximumFractionDigits: 1,
    });
}

function openGoalModal(): void {
    showGoalModal.value = true;
}

async function saveGoal(): Promise<void> {
    saving.value = true;
    message.value = null;

    try {
        await apiFetch('/meals/goals', {
            method: 'PUT',
            body: JSON.stringify({
                kcal: Number(goalForm.value.kcal),
                protein_g: Number(goalForm.value.protein_g),
                fat_g: Number(goalForm.value.fat_g),
                carb_g: Number(goalForm.value.carb_g),
            }),
        });
        showGoalModal.value = false;
        message.value = '目標を保存しました。';
        router.reload({
            only: ['goal', 'totals', 'sections', 'chartPoints'],
        });
    } catch {
        message.value = '目標の保存に失敗しました。';
    } finally {
        saving.value = false;
    }
}

function resetEntryForm(): void {
    selectedFood.value = null;
    editingFoodPerUnit.value = null;
    foodQuery.value = '';
    foodResults.value = [];
    usualFavorites.value = [];
    usualRecent.value = [];
    usualFrequent.value = [];
    showUsualSections.value = false;
    entryTab.value = 'food';
    entryForm.value = {
        name: '',
        quantity: '1',
        kcal: '',
        protein_g: '',
        fat_g: '',
        carb_g: '',
        note: '',
        register_as_food: false,
    };
}

function nextMealType(): MealSection['meal_type'] {
    const empty = props.sections.find(
        (section) => section.entries.length === 0,
    );

    return empty?.meal_type ?? 'breakfast';
}

function openAddEntry(mealType?: MealSection['meal_type']): void {
    editingEntry.value = null;
    entryMealType.value = mealType ?? nextMealType();
    resetEntryForm();
    showEntryModal.value = true;
    void searchFoods('');
}

function openBarcodeScanner(mealType?: MealSection['meal_type']): void {
    lookupMealType.value = mealType ?? nextMealType();
    showBarcodeModal.value = true;
}

function openPhotoEstimate(mealType?: MealSection['meal_type']): void {
    lookupMealType.value = mealType ?? nextMealType();
    restaurantInitialStep.value = 'photo_capture';
    showRestaurantModal.value = true;
}

function openMenuEstimate(mealType?: MealSection['meal_type']): void {
    lookupMealType.value = mealType ?? nextMealType();
    restaurantInitialStep.value = 'menu_input';
    showRestaurantModal.value = true;
}

function onRestaurantRegistered(food: FoodItem): void {
    message.value = `「${food.name}」をマイ食品に登録しました。`;
    router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
}

function onBarcodeRegistered(food: FoodItem): void {
    message.value = `「${food.name}」をマイ食品に登録しました。`;
    router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
}

function onMealAdded(payload: {
    food: FoodItem | null;
    entry: MealEntry;
}): void {
    const name = payload.entry.name;
    message.value = `「${name}」を食事に追加しました。`;
    router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
}

function onBarcodeHit(food: FoodItem): void {
    selectFood(food);
    entryMealType.value = lookupMealType.value;
    showUsualSections.value = false;
    showEntryModal.value = true;
}

async function copyPreviousDay(): Promise<void> {
    saving.value = true;
    message.value = null;

    try {
        const data = await apiFetch<{ copied: number; reason?: string }>(
            '/meals/copy-previous-day',
            {
                method: 'POST',
                body: JSON.stringify({ date: props.date }),
            },
        );

        if (data.copied === 0) {
            message.value =
                data.reason === 'target_not_empty'
                    ? 'この日には既に食事記録があるためコピーしませんでした。'
                    : '前日の食事記録がありません。';
        } else {
            message.value = `前日の食事を ${data.copied} 件コピーしました。`;
            router.reload({
                only: ['sections', 'totals', 'chartPoints', 'goal'],
            });
        }
    } catch {
        message.value = '前日コピーに失敗しました。';
    } finally {
        saving.value = false;
    }
}

function openEditEntry(entry: MealEntry): void {
    editingEntry.value = entry;
    entryMealType.value = entry.meal_type;
    entryTab.value = entry.food_item_id ? 'food' : 'direct';
    selectedFood.value = null;
    // 記録は合計で残っているので、1 個あたりに戻してから開く（個数を変えても合計に掛け直さない）。
    const perUnit = perUnitNutrition(entry);
    editingFoodPerUnit.value = entry.food_item_id ? perUnit : null;
    entryForm.value = {
        name: entry.name,
        quantity: String(Number(entry.quantity)),
        kcal: String(perUnit.kcal),
        protein_g: String(perUnit.protein_g),
        fat_g: String(perUnit.fat_g),
        carb_g: String(perUnit.carb_g),
        note: entry.note ?? '',
        register_as_food: false,
    };
    showEntryModal.value = true;
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function onFoodQueryInput(value: string | number): void {
    foodQuery.value = String(value);

    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        void searchFoods(foodQuery.value);
    }, 250);
}

async function searchFoods(query: string): Promise<void> {
    try {
        const params = new URLSearchParams();
        params.set('query', query);
        const data = await apiFetch<{ foods: FoodItem[] }>(
            `/meals/foods?${params.toString()}`,
        );
        foodResults.value = data.foods;

        if (query.trim() !== '') {
            showUsualSections.value = false;
        }
    } catch {
        foodResults.value = [];
    }
}

async function loadUsualFoods(): Promise<void> {
    try {
        const data = await apiFetch<{
            favorites: FoodItem[];
            recent: FoodItem[];
            frequent: FoodItem[];
        }>('/meals/foods?group=usual');
        usualFavorites.value = data.favorites;
        usualRecent.value = data.recent;
        usualFrequent.value = data.frequent;
    } catch {
        usualFavorites.value = [];
        usualRecent.value = [];
        usualFrequent.value = [];
    }
}

function selectFood(food: FoodItem): void {
    selectedFood.value = food;
    entryForm.value.name = food.name;
    entryForm.value.kcal = food.kcal;
    entryForm.value.protein_g = food.protein_g;
    entryForm.value.fat_g = food.fat_g;
    entryForm.value.carb_g = food.carb_g;
}

async function toggleFavorite(food: FoodItem, event: Event): Promise<void> {
    event.stopPropagation();
    const next = !(food.is_favorite ?? false);

    try {
        const data = await apiFetch<{ food: FoodItem }>(
            `/meals/foods/${food.id}/favorite`,
            {
                method: 'PATCH',
                body: JSON.stringify({ is_favorite: next }),
            },
        );

        const apply = (list: FoodItem[]): FoodItem[] =>
            list.map((item) =>
                item.id === data.food.id
                    ? { ...item, is_favorite: data.food.is_favorite }
                    : item,
            );

        foodResults.value = apply(foodResults.value);
        usualFavorites.value = apply(usualFavorites.value);
        usualRecent.value = apply(usualRecent.value);
        usualFrequent.value = apply(usualFrequent.value);

        if (selectedFood.value?.id === data.food.id) {
            selectedFood.value = {
                ...selectedFood.value,
                is_favorite: data.food.is_favorite,
            };
        }

        if (showUsualSections.value) {
            void loadUsualFoods();
        }
    } catch {
        message.value = 'お気に入りの更新に失敗しました。';
    }
}

function openPhotoPreview(entry: MealEntry): void {
    if (!entry.has_photo || !entry.photo_url) {
        return;
    }

    previewingEntry.value = entry;
}

function photoDownloadUrl(entry: MealEntry | null): string {
    if (!entry?.photo_url) {
        return '#';
    }

    return `${entry.photo_url}?download=1`;
}

function openCopyEntry(entry: MealEntry): void {
    copyingEntry.value = entry;
    copyForm.value = {
        eaten_on: props.date,
        meal_type: entry.meal_type,
        quantity: entry.quantity,
    };
    showCopyModal.value = true;
}

async function copyEntry(): Promise<void> {
    if (!copyingEntry.value) {
        return;
    }

    saving.value = true;
    message.value = null;

    try {
        await apiFetch(`/meals/${copyingEntry.value.id}/copy`, {
            method: 'POST',
            body: JSON.stringify({
                eaten_on: copyForm.value.eaten_on,
                meal_type: copyForm.value.meal_type,
                quantity: Number(copyForm.value.quantity),
            }),
        });
        showCopyModal.value = false;
        message.value = `「${copyingEntry.value.name}」をコピーしました。`;
        router.reload({ only: ['sections', 'totals', 'chartPoints', 'goal'] });
    } catch {
        message.value = 'コピーに失敗しました。';
    } finally {
        saving.value = false;
    }
}

async function saveEntry(): Promise<void> {
    saving.value = true;
    message.value = null;

    const quantity = Number(entryForm.value.quantity);
    const payload: Record<string, unknown> = {
        eaten_on: props.date,
        meal_type: entryMealType.value,
        quantity,
        note: String(entryForm.value.note ?? '').trim() || null,
    };

    if (entryTab.value === 'food' && selectedFood.value) {
        payload.food_item_id = selectedFood.value.id;
        payload.name = selectedFood.value.name;
    } else if (editingEntry.value?.food_item_id && entryTab.value === 'food') {
        payload.food_item_id = editingEntry.value.food_item_id;
        payload.name = entryForm.value.name;
    } else {
        // 入力は 1 個あたり。サーバーには食べた分の合計を送る（マイ食品に登録するときは
        // サーバーが個数で割って 1 個あたりに戻す）。
        const totals = mealNutritionTotals(entryForm.value, quantity);
        payload.name = String(entryForm.value.name ?? '').trim();
        payload.kcal = totals.kcal;
        payload.protein_g = totals.protein_g;
        payload.fat_g = totals.fat_g;
        payload.carb_g = totals.carb_g;
        payload.register_as_food = entryForm.value.register_as_food;
    }

    try {
        if (editingEntry.value) {
            await apiFetch(`/meals/${editingEntry.value.id}`, {
                method: 'PATCH',
                body: JSON.stringify(payload),
            });
        } else {
            await apiFetch('/meals', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
        }

        showEntryModal.value = false;
        message.value = '保存しました。';
        void hapticSuccess();
        router.reload({
            only: ['sections', 'totals', 'chartPoints', 'goal'],
        });
    } catch {
        message.value = '保存に失敗しました。';
    } finally {
        saving.value = false;
    }
}

async function deleteEntry(entry: MealEntry): Promise<void> {
    if (!confirm(`${entry.name} を削除しますか？`)) {
        return;
    }

    await apiFetch(`/meals/${entry.id}`, { method: 'DELETE' });
    router.reload({ only: ['sections', 'totals', 'chartPoints'] });
}

function applyChartFilter(): void {
    router.get(
        '/meals',
        {
            date: props.date,
            from: filterFrom.value,
            to: filterTo.value,
        },
        { preserveState: true, preserveScroll: true },
    );
}
</script>

<template>
    <Head title="食事記録" />

    <div class="flex h-full flex-1 flex-col rounded-xl p-4 md:px-6 md:pb-6">
        <div
            class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4 md:gap-5"
        >
            <PageTabShell
                title="食事"
                compact
                :back-href="`/records?date=${date}`"
                back-label="コンディション"
            >
                <template #calendar>
                    <DateNavigator
                        compact
                        :date="date"
                        route-url="/meals"
                        :reload-only="[
                            'sections',
                            'totals',
                            'goal',
                            'date',
                            'chartPoints',
                        ]"
                    />
                </template>
                <template #tabs>
                    <PageViewTabs
                        v-model="activeTab"
                        :tabs="viewTabs"
                        variant="underline"
                        aria-label="食事記録表示切替"
                    />
                </template>
                <template #hero>
                    <MealsSummaryStrip
                        v-show="activeTab === 'today'"
                        :totals="totals"
                        :goal="goal"
                        @edit-goal="openGoalModal"
                    />
                </template>
            </PageTabShell>

            <p
                v-if="message"
                class="font-sans text-sm"
                :class="
                    message.includes('失敗') || message.includes('準備中')
                        ? message.includes('失敗')
                            ? 'text-destructive'
                            : 'text-cd-ink-muted'
                        : 'text-cd-moss'
                "
            >
                {{ message }}
            </p>

            <section
                v-show="activeTab === 'trends'"
                class="cd-panel p-4 md:p-5"
            >
                <MealsTrendsPanel
                    v-show="activeTab === 'trends'"
                    id="panel-trends"
                    role="tabpanel"
                    v-model:filter-from="filterFrom"
                    v-model:filter-to="filterTo"
                    :has-chart-data="hasChartData"
                    :kcal-chart-option="kcalChartOption"
                    :pfc-chart-option="pfcChartOption"
                    @apply="applyChartFilter"
                />
            </section>
            <section
                v-show="activeTab === 'settings'"
                class="cd-panel p-4 md:p-5"
            >
                <MealsSettingsPanel
                    v-show="activeTab === 'settings'"
                    id="panel-settings"
                    role="tabpanel"
                    :goal="goal"
                    @edit-goal="openGoalModal"
                />
            </section>

            <!-- 今日: 食べたものを最初に見せ、追加はパネル（スマホはシート、パソコンは右側）にまとめる -->
            <div
                v-show="activeTab === 'today'"
                class="flex flex-col gap-3 lg:flex-row lg:items-start lg:gap-5"
            >
                <nav
                    aria-label="よく使う登録方法"
                    class="grid grid-cols-3 gap-2.5 lg:hidden"
                >
                    <button
                        v-for="method in quickMethods"
                        :key="method.key"
                        type="button"
                        class="cd-meals-card flex h-[76px] flex-col items-center justify-center gap-1.5 font-sans text-[13px] font-bold"
                        @click="method.run()"
                    >
                        <component
                            :is="method.icon"
                            :size="24"
                            :stroke-width="1.8"
                            class="cd-meals-link"
                            aria-hidden="true"
                        />
                        <span class="cd-meals-ink">{{ method.label }}</span>
                    </button>
                </nav>
                <section
                    aria-label="今日の食事記録"
                    class="flex min-w-0 flex-col gap-3 lg:flex-[3]"
                >
                    <div class="grid gap-3 lg:grid-cols-2 lg:items-start">
                        <MealSectionCard
                            v-for="section in sections"
                            :key="section.meal_type"
                            :section="section"
                            @add="openAddPanel"
                            @edit="openEditEntry"
                            @copy="openCopyEntry"
                            @remove="deleteEntry"
                            @preview-photo="openPhotoPreview"
                        />
                    </div>
                    <div class="flex justify-end pb-16 lg:pb-0">
                        <BodyStoryExportButton
                            kind="nutrition"
                            :date="date"
                            label="今日の食事を画像にする"
                        />
                    </div>
                </section>
                <aside
                    ref="addPanelAside"
                    aria-label="食事を記録"
                    class="cd-meals-soft sticky top-4 hidden max-h-[calc(100vh-6rem)] flex-col gap-3 p-4 lg:flex lg:flex-[2]"
                >
                    <h2 class="cd-meals-ink font-sans text-base font-bold">
                        食事を記録
                    </h2>
                    <MealAddPanel
                        v-model:meal-type="addMealType"
                        :date="date"
                        @barcode="openBarcodeScanner(addMealType)"
                        @photo="openPhotoEstimate(addMealType)"
                        @menu="openMenuEstimate(addMealType)"
                        @manual="openManualEntry"
                        @copy-previous-day="copyPreviousDay"
                        @saved="onPanelSaved"
                        @partially-saved="onPanelPartiallySaved"
                    />
                </aside>
            </div>
        </div>
    </div>

    <!-- スマホ: 右下の「記録する」と、下から出す追加シート -->
    <button
        v-show="activeTab === 'today'"
        type="button"
        class="cd-meals-action fixed right-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-30 flex h-[52px] items-center gap-1.5 rounded-full px-5 font-sans text-[15px] font-bold shadow-[0_6px_16px_rgba(41,39,53,0.22)] lg:hidden"
        @click="openAddPanel()"
    >
        <Plus :size="18" :stroke-width="2.2" aria-hidden="true" />
        記録する
    </button>
    <Sheet v-model:open="addSheetOpen">
        <SheetContent
            side="bottom"
            class="h-[88dvh] rounded-t-[20px] bg-[var(--cd-theme-bg)] px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))]"
        >
            <SheetHeader class="p-0">
                <SheetTitle class="cd-meals-ink font-sans text-lg font-bold"
                    >食事を記録</SheetTitle
                >
                <SheetDescription class="sr-only"
                    >区分を選び、食品を選んでまとめて記録します。</SheetDescription
                >
            </SheetHeader>
            <MealAddPanel
                v-model:meal-type="addMealType"
                :date="date"
                class="min-h-0 flex-1"
                @barcode="fromSheet(() => openBarcodeScanner(addMealType))"
                @photo="fromSheet(() => openPhotoEstimate(addMealType))"
                @menu="fromSheet(() => openMenuEstimate(addMealType))"
                @manual="fromSheet(openManualEntry)"
                @copy-previous-day="fromSheet(copyPreviousDay)"
                @saved="onPanelSaved"
                @partially-saved="onPanelPartiallySaved"
            />
        </SheetContent>
    </Sheet>

    <Dialog :open="showGoalModal" @update:open="(v) => (showGoalModal = v)">
        <DialogContent class="bg-cd-surface sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="font-sans">栄養目標</DialogTitle>
                <DialogDescription class="font-sans text-sm text-cd-ink-muted">
                    1 日あたりの目標値を設定します。
                </DialogDescription>
            </DialogHeader>
            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">kcal</Label>
                    <Input
                        v-model="goalForm.kcal"
                        type="number"
                        min="0"
                        step="1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">P (g)</Label>
                    <Input
                        v-model="goalForm.protein_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">F (g)</Label>
                    <Input
                        v-model="goalForm.fat_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">C (g)</Label>
                    <Input
                        v-model="goalForm.carb_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
            </div>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="font-sans"
                    @click="showGoalModal = false"
                >
                    キャンセル
                </Button>
                <Button
                    type="button"
                    class="font-sans"
                    :disabled="saving"
                    @click="saveGoal"
                >
                    保存
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <BarcodeLookupModal
        v-model:open="showBarcodeModal"
        :date="date"
        :default-meal-type="lookupMealType"
        @food-registered="onBarcodeRegistered"
        @food-hit="onBarcodeHit"
        @meal-added="onMealAdded"
    />

    <RestaurantLookupModal
        v-model:open="showRestaurantModal"
        :date="date"
        :default-meal-type="lookupMealType"
        :initial-step="restaurantInitialStep"
        @manual="enterManuallyFromLookup"
        @food-registered="onRestaurantRegistered"
        @food-hit="onBarcodeHit"
        @meal-added="onMealAdded"
    />

    <Dialog :open="showEntryModal" @update:open="(v) => (showEntryModal = v)">
        <DialogContent
            class="max-h-[90dvh] overflow-y-auto bg-cd-surface sm:max-w-lg"
        >
            <DialogHeader>
                <DialogTitle class="font-sans">
                    {{ editingEntry ? '食事を編集' : '食事を追加' }}
                </DialogTitle>
                <DialogDescription class="font-sans text-sm text-cd-ink-muted">
                    {{
                        entryTab === 'direct'
                            ? 'パッケージに書いてある 1 個あたりの栄養と、食べた個数を入れてください。'
                            : 'マイ食品を選んで、食べた個数を入れてください。'
                    }}
                </DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-1">
                <Label for="meal-entry-type" class="font-sans text-xs"
                    >食事のタイミング</Label
                >
                <select
                    id="meal-entry-type"
                    v-model="entryMealType"
                    class="rounded-md border border-input bg-transparent px-3 py-2 font-sans text-sm"
                >
                    <option
                        v-for="section in sections"
                        :key="section.meal_type"
                        :value="section.meal_type"
                    >
                        {{ section.label }}
                    </option>
                </select>
            </div>

            <div class="flex gap-2">
                <Button
                    type="button"
                    size="sm"
                    :variant="entryTab === 'food' ? 'default' : 'outline'"
                    class="font-sans"
                    :aria-pressed="entryTab === 'food'"
                    @click="entryTab = 'food'"
                >
                    マイ食品から
                </Button>
                <Button
                    type="button"
                    size="sm"
                    :variant="entryTab === 'direct' ? 'default' : 'outline'"
                    class="font-sans"
                    :aria-pressed="entryTab === 'direct'"
                    @click="entryTab = 'direct'"
                >
                    直接入力
                </Button>
            </div>

            <div v-if="entryTab === 'food'" class="flex flex-col gap-3">
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">マイ食品を検索</Label>
                    <Input
                        :model-value="foodQuery"
                        type="text"
                        placeholder="登録済みの食品から探す"
                        @update:model-value="onFoodQueryInput"
                    />
                </div>

                <div
                    v-if="showUsualSections && foodQuery.trim() === ''"
                    class="max-h-56 space-y-3 overflow-y-auto"
                >
                    <div v-if="usualFavorites.length > 0">
                        <p
                            class="mb-1 font-sans text-xs font-semibold text-cd-ink-muted"
                        >
                            お気に入り
                        </p>
                        <ul class="rounded-lg border border-cd-line">
                            <li
                                v-for="food in usualFavorites"
                                :key="`fav-${food.id}`"
                                class="flex cursor-pointer items-center gap-2 border-b border-cd-line px-3 py-2 last:border-b-0 hover:bg-muted/40"
                                :class="
                                    selectedFood?.id === food.id
                                        ? 'bg-primary/5'
                                        : ''
                                "
                                @click="selectFood(food)"
                            >
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="font-sans text-sm font-medium text-cd-ink"
                                    >
                                        {{ food.name }}
                                    </p>
                                    <p
                                        class="font-sans text-xs text-cd-ink-muted"
                                    >
                                        {{ food.serving_label }} ·
                                        {{ formatNum(food.kcal) }} kcal ·
                                        たんぱく質
                                        {{ formatNum(food.protein_g) }}g · 脂質
                                        {{ formatNum(food.fat_g) }}g · 炭水化物
                                        {{ formatNum(food.carb_g) }}g
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="shrink-0 text-primary"
                                    :aria-label="`${food.name} のお気に入りを切替`"
                                    @click="toggleFavorite(food, $event)"
                                >
                                    <Star
                                        :size="16"
                                        :fill="
                                            food.is_favorite
                                                ? 'currentColor'
                                                : 'none'
                                        "
                                    />
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div v-if="usualRecent.length > 0">
                        <p
                            class="mb-1 font-sans text-xs font-semibold text-cd-ink-muted"
                        >
                            最近使った
                        </p>
                        <ul class="rounded-lg border border-cd-line">
                            <li
                                v-for="food in usualRecent"
                                :key="`recent-${food.id}`"
                                class="flex cursor-pointer items-center gap-2 border-b border-cd-line px-3 py-2 last:border-b-0 hover:bg-muted/40"
                                :class="
                                    selectedFood?.id === food.id
                                        ? 'bg-primary/5'
                                        : ''
                                "
                                @click="selectFood(food)"
                            >
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="font-sans text-sm font-medium text-cd-ink"
                                    >
                                        {{ food.name }}
                                    </p>
                                    <p
                                        class="font-sans text-xs text-cd-ink-muted"
                                    >
                                        {{ food.serving_label }} ·
                                        {{ formatNum(food.kcal) }} kcal
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="shrink-0 text-primary"
                                    :aria-label="`${food.name} のお気に入りを切替`"
                                    @click="toggleFavorite(food, $event)"
                                >
                                    <Star
                                        :size="16"
                                        :fill="
                                            food.is_favorite
                                                ? 'currentColor'
                                                : 'none'
                                        "
                                    />
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div v-if="usualFrequent.length > 0">
                        <p
                            class="mb-1 font-sans text-xs font-semibold text-cd-ink-muted"
                        >
                            よく使う
                        </p>
                        <ul class="rounded-lg border border-cd-line">
                            <li
                                v-for="food in usualFrequent"
                                :key="`freq-${food.id}`"
                                class="flex cursor-pointer items-center gap-2 border-b border-cd-line px-3 py-2 last:border-b-0 hover:bg-muted/40"
                                :class="
                                    selectedFood?.id === food.id
                                        ? 'bg-primary/5'
                                        : ''
                                "
                                @click="selectFood(food)"
                            >
                                <div class="min-w-0 flex-1">
                                    <p
                                        class="font-sans text-sm font-medium text-cd-ink"
                                    >
                                        {{ food.name }}
                                    </p>
                                    <p
                                        class="font-sans text-xs text-cd-ink-muted"
                                    >
                                        {{ food.serving_label }} ·
                                        {{ formatNum(food.kcal) }} kcal
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="shrink-0 text-primary"
                                    :aria-label="`${food.name} のお気に入りを切替`"
                                    @click="toggleFavorite(food, $event)"
                                >
                                    <Star
                                        :size="16"
                                        :fill="
                                            food.is_favorite
                                                ? 'currentColor'
                                                : 'none'
                                        "
                                    />
                                </button>
                            </li>
                        </ul>
                    </div>
                    <p
                        v-if="
                            usualFavorites.length === 0 &&
                            usualRecent.length === 0 &&
                            usualFrequent.length === 0
                        "
                        class="px-1 py-3 font-sans text-sm text-cd-ink-muted"
                    >
                        まだいつもの食事がありません。バーコードや検索から追加してください。
                    </p>
                </div>

                <ul
                    v-else
                    class="max-h-40 overflow-y-auto rounded-lg border border-cd-line"
                >
                    <li
                        v-for="food in foodResults"
                        :key="food.id"
                        class="flex cursor-pointer items-center gap-2 border-b border-cd-line px-3 py-2 last:border-b-0 hover:bg-muted/40"
                        :class="
                            selectedFood?.id === food.id ? 'bg-primary/5' : ''
                        "
                        @click="selectFood(food)"
                    >
                        <div class="min-w-0 flex-1">
                            <p
                                class="font-sans text-sm font-medium text-cd-ink"
                            >
                                {{ food.name }}
                            </p>
                            <p class="font-sans text-xs text-cd-ink-muted">
                                {{ food.serving_label }} ·
                                {{ formatNum(food.kcal) }} kcal · たんぱく質
                                {{ formatNum(food.protein_g) }}g · 脂質
                                {{ formatNum(food.fat_g) }}g · 炭水化物
                                {{ formatNum(food.carb_g) }}g
                            </p>
                        </div>
                        <button
                            type="button"
                            class="shrink-0 text-primary"
                            :aria-label="`${food.name} のお気に入りを切替`"
                            @click="toggleFavorite(food, $event)"
                        >
                            <Star
                                :size="16"
                                :fill="
                                    food.is_favorite ? 'currentColor' : 'none'
                                "
                            />
                        </button>
                    </li>
                    <li
                        v-if="foodResults.length === 0"
                        class="px-3 py-4 font-sans text-sm text-cd-ink-muted"
                    >
                        該当するマイ食品がありません。
                    </li>
                </ul>
            </div>

            <div v-else class="grid grid-cols-2 gap-3">
                <div class="col-span-2 flex flex-col gap-1">
                    <Label for="meal-entry-name" class="font-sans text-xs"
                        >食品・料理名</Label
                    >
                    <Input
                        placeholder="例：鮭のおにぎり"
                        id="meal-entry-name"
                        v-model="entryForm.name"
                        type="text"
                        maxlength="100"
                    />
                </div>
                <p
                    class="col-span-2 font-sans text-xs font-semibold text-cd-ink"
                >
                    1 個あたりの栄養
                    <span class="font-normal text-cd-ink-muted"
                        >（パッケージの表示のまま。1 杯・1 人前なども 1
                        個として入れます）</span
                    >
                </p>
                <div class="flex flex-col gap-1">
                    <Label for="meal-entry-kcal" class="font-sans text-xs"
                        >エネルギー（kcal）</Label
                    >
                    <Input
                        id="meal-entry-kcal"
                        v-model="entryForm.kcal"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label for="meal-entry-protein_g" class="font-sans text-xs"
                        >たんぱく質（g）</Label
                    >
                    <Input
                        id="meal-entry-protein_g"
                        v-model="entryForm.protein_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label for="meal-entry-fat_g" class="font-sans text-xs"
                        >脂質（g）</Label
                    >
                    <Input
                        id="meal-entry-fat_g"
                        v-model="entryForm.fat_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <div class="flex flex-col gap-1">
                    <Label for="meal-entry-carb_g" class="font-sans text-xs"
                        >炭水化物（g）</Label
                    >
                    <Input
                        id="meal-entry-carb_g"
                        v-model="entryForm.carb_g"
                        type="number"
                        min="0"
                        step="0.1"
                    />
                </div>
                <label
                    v-if="!editingEntry"
                    class="col-span-2 flex items-center gap-2 font-sans text-sm text-cd-ink"
                >
                    <input
                        v-model="entryForm.register_as_food"
                        type="checkbox"
                        class="rounded border-cd-line"
                    />
                    次回も使えるようにマイ食品に登録する（1 個あたりで登録）
                </label>
            </div>

            <div class="grid gap-3">
                <div
                    v-if="entryTab === 'direct' || entryPerUnit"
                    class="grid gap-2"
                    data-test="meal-entry-quantity-field"
                >
                    <Label for="meal-entry-quantity" class="font-sans text-xs"
                        >いくつ食べた？</Label
                    >
                    <p
                        v-if="entryTab === 'food' && entryPerUnit"
                        id="meal-entry-base"
                        class="font-sans text-xs text-cd-ink-muted"
                    >
                        {{
                            selectedFood?.serving_label
                                ? `${selectedFood.serving_label}あたり`
                                : '1 個あたり'
                        }}
                        {{ formatNum(entryPerUnit.kcal) }} kcal・たんぱく質
                        {{ formatNum(entryPerUnit.protein_g) }}g
                    </p>
                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="1 つ減らす"
                            data-test="meal-entry-quantity-minus"
                            @click="stepEntryQuantity(-1)"
                        >
                            −
                        </Button>
                        <Input
                            id="meal-entry-quantity"
                            v-model="entryForm.quantity"
                            type="number"
                            inputmode="decimal"
                            :min="MEAL_QUANTITY_MIN"
                            :max="MEAL_QUANTITY_MAX"
                            step="0.5"
                            class="w-20 text-center"
                            :aria-describedby="
                                entryTab === 'food'
                                    ? 'meal-entry-base'
                                    : undefined
                            "
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="1 つ増やす"
                            data-test="meal-entry-quantity-plus"
                            @click="stepEntryQuantity(1)"
                        >
                            ＋
                        </Button>
                        <span class="font-sans text-sm text-cd-ink">{{
                            entryUnit
                        }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="ml-auto"
                            data-test="meal-entry-quantity-half"
                            @click="entryForm.quantity = '0.5'"
                        >
                            半分
                        </Button>
                    </div>
                </div>
                <div class="flex flex-col gap-1">
                    <Label for="meal-entry-note" class="font-sans text-xs"
                        >メモ（任意）</Label
                    >
                    <Input
                        id="meal-entry-note"
                        v-model="entryForm.note"
                        type="text"
                        maxlength="500"
                    />
                </div>
                <div
                    v-if="entryPreview"
                    aria-live="polite"
                    class="rounded-lg bg-muted/40 px-3 py-2 font-sans text-xs text-cd-ink-muted"
                >
                    記録する合計
                    {{ formatNum(entryPreview.kcal) }} kcal · たんぱく質
                    {{ formatNum(entryPreview.protein_g) }}g · 脂質
                    {{ formatNum(entryPreview.fat_g) }}g · 炭水化物
                    {{ formatNum(entryPreview.carb_g) }}g
                </div>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="font-sans"
                    @click="showEntryModal = false"
                >
                    キャンセル
                </Button>
                <Button
                    type="button"
                    class="font-sans"
                    :disabled="
                        saving ||
                        (entryTab === 'direct' &&
                            !String(entryForm.name).trim()) ||
                        !entryQuantityValid ||
                        (entryTab === 'food' &&
                            !selectedFood &&
                            !editingEntry?.food_item_id)
                    "
                    @click="saveEntry"
                >
                    {{ editingEntry ? '変更を保存' : '食事を記録' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog :open="showCopyModal" @update:open="(v) => (showCopyModal = v)">
        <DialogContent class="bg-cd-surface sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="font-sans">食事をコピー</DialogTitle>
                <DialogDescription class="font-sans text-sm text-cd-ink-muted">
                    「{{
                        copyingEntry?.name
                    }}」を指定日・区分へコピーします。元の記録は変更されません。
                </DialogDescription>
            </DialogHeader>
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2 flex flex-col gap-1">
                    <Label class="font-sans text-xs">コピー先の日付</Label>
                    <Input v-model="copyForm.eaten_on" type="date" />
                </div>
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">食事区分</Label>
                    <select
                        v-model="copyForm.meal_type"
                        class="rounded-md border border-input bg-transparent px-3 py-2 font-sans text-sm"
                    >
                        <option
                            v-for="section in sections"
                            :key="section.meal_type"
                            :value="section.meal_type"
                        >
                            {{ section.label }}
                        </option>
                    </select>
                </div>
                <div class="flex flex-col gap-1">
                    <Label class="font-sans text-xs">数量</Label>
                    <Input
                        v-model="copyForm.quantity"
                        type="number"
                        min="0.1"
                        max="100"
                        step="0.1"
                    />
                </div>
            </div>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="font-sans"
                    @click="showCopyModal = false"
                >
                    キャンセル
                </Button>
                <Button
                    type="button"
                    class="font-sans"
                    :disabled="saving || !copyingEntry"
                    @click="copyEntry"
                >
                    コピー
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="previewingEntry !== null"
        @update:open="(open) => !open && (previewingEntry = null)"
    >
        <DialogContent class="bg-cd-surface sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="font-sans">
                    {{ previewingEntry?.name }}
                </DialogTitle>
                <DialogDescription class="font-sans text-sm text-cd-ink-muted">
                    AI解析で使った写真
                </DialogDescription>
            </DialogHeader>
            <div
                v-if="previewingEntry?.photo_url"
                class="overflow-hidden rounded-xl border border-cd-line bg-[var(--cd-theme-bg)]"
            >
                <img
                    :src="previewingEntry.photo_url"
                    :alt="previewingEntry.name"
                    class="max-h-[70vh] w-full object-contain"
                />
            </div>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="font-sans"
                    @click="previewingEntry = null"
                >
                    閉じる
                </Button>
                <Button
                    v-if="previewingEntry?.photo_url"
                    as="a"
                    :href="photoDownloadUrl(previewingEntry)"
                    class="font-sans"
                >
                    <Download :size="14" :stroke-width="1.6" />
                    ダウンロード
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
