<script setup lang="ts">
import { Camera, PencilLine, ScanBarcode, Search, Store } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import MealFoodPickRow from '@/components/meals/MealFoodPickRow.vue';
import { apiFetch } from '@/lib/apiFetch';
import {
    addToCart,
    cartToMealEntries,
    cartTotals,
    changeQuantity,
    quantityOf,
} from '@/lib/mealCart.mjs';
import type { CartLine } from '@/lib/mealCart.mjs';
import { hapticSuccess } from '@/lib/native/haptics';
import type { FoodItem, MealSection } from '@/types/routine';

type MealType = MealSection['meal_type'];

/**
 * 食事を記録するパネル（スマホでは下から出すシート、パソコンでは右側に常に出す）。
 *
 * 区分を選び、検索・いつもの・最近から食品を「＋」で選んで、まとめて記録する（POST /meals を1品ずつ）。
 * バーコード・料理の写真・外食・手入力は、それぞれのモーダルを開くよう親に知らせる。
 */
const props = defineProps<{
    /** 記録する日（YYYY-MM-DD）。 */
    date: string;
}>();

const mealType = defineModel<MealType>('mealType', { required: true });

const emit = defineEmits<{
    barcode: [];
    photo: [];
    menu: [];
    manual: [];
    'copy-previous-day': [];
    /** 選んだ分をすべて記録した（count 品）。親は一覧を読み直して閉じてよい。 */
    saved: [count: number];
    /**
     * 一部だけ記録できた（count 品）。残りは選んだまま、失敗のお知らせを出しているので、
     * 親は一覧と合計だけ読み直し、パネル（シート）は閉じない。
     */
    'partially-saved': [count: number];
}>();

const mealTypes: { value: MealType; label: string }[] = [
    { value: 'breakfast', label: '朝食' },
    { value: 'lunch', label: '昼食' },
    { value: 'dinner', label: '夕食' },
    { value: 'snack', label: '間食' },
];

const query = ref('');
const searchResults = ref<FoodItem[]>([]);
const usual = ref<FoodItem[]>([]);
const recent = ref<FoodItem[]>([]);
const cart = ref<CartLine[]>([]);
const saving = ref(false);
const error = ref<string | null>(null);

const totals = computed(() => cartTotals(cart.value));
const mealLabel = computed(
    () => mealTypes.find((type) => type.value === mealType.value)?.label ?? '',
);
const searching = computed(() => query.value.trim() !== '');

/** 一覧に出す食品のまとまり（検索中は検索結果だけ。最近は無ければ出さない）。 */
const groups = computed(() =>
    searching.value
        ? [
              {
                  key: 'search',
                  title: '検索結果',
                  foods: searchResults.value,
                  empty: '見つかりません。手入力やバーコードで登録できます。',
              },
          ]
        : [
              {
                  key: 'usual',
                  title: 'いつもの',
                  foods: usual.value,
                  empty: 'よく使う食品や、お気に入りにした食品がここに並びます。',
              },
              ...(recent.value.length > 0
                  ? [
                        {
                            key: 'recent',
                            title: '最近',
                            foods: recent.value,
                            empty: '',
                        },
                    ]
                  : []),
          ],
);

/** いつもの = お気に入り＋よく使う（重複なし）。最近 = それ以外で最近使ったもの。 */
async function loadUsual(): Promise<void> {
    try {
        const data = await apiFetch<{
            favorites: FoodItem[];
            recent: FoodItem[];
            frequent: FoodItem[];
        }>('/meals/foods?group=usual');
        usual.value = [...data.favorites, ...data.frequent];
        recent.value = data.recent;
    } catch {
        usual.value = [];
        recent.value = [];
    }
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(query, (value) => {
    if (searchTimer) {
        clearTimeout(searchTimer);
    }

    if (value.trim() === '') {
        searchResults.value = [];

        return;
    }

    searchTimer = setTimeout(async () => {
        try {
            const data = await apiFetch<{ foods: FoodItem[] }>(
                `/meals/foods?query=${encodeURIComponent(value.trim())}`,
            );
            searchResults.value = data.foods;
        } catch {
            searchResults.value = [];
        }
    }, 250);
});

onMounted(() => {
    void loadUsual();
});

function pick(food: FoodItem): void {
    cart.value = addToCart(cart.value, food);
}

function change(food: FoodItem, delta: number): void {
    cart.value = changeQuantity(cart.value, food.id, delta);
}

function quantity(food: FoodItem): number {
    return quantityOf(cart.value, food.id);
}

function format(value: number | string): string {
    return Number(value).toLocaleString('ja-JP', { maximumFractionDigits: 1 });
}

/**
 * 選んだ分を記録する。途中で失敗したら、記録できなかった分を選んだまま残す。
 */
async function save(): Promise<void> {
    if (cart.value.length === 0 || saving.value) {
        return;
    }

    saving.value = true;
    error.value = null;
    let saved = 0;

    try {
        for (const entry of cartToMealEntries(
            cart.value,
            props.date,
            mealType.value,
        )) {
            await apiFetch('/meals', {
                method: 'POST',
                body: JSON.stringify(entry),
            });
            cart.value = cart.value.filter(
                (line) => line.food.id !== entry.food_item_id,
            );
            saved++;
        }

        void hapticSuccess();
        emit('saved', saved);
        void loadUsual();
    } catch {
        error.value =
            saved > 0
                ? `${saved}品は記録しました。残りは記録できませんでした。もう一度お試しください。`
                : '記録できませんでした。もう一度お試しください。';

        if (saved > 0) {
            emit('partially-saved', saved);
        }
    } finally {
        saving.value = false;
    }
}

const methods = [
    {
        key: 'barcode',
        label: 'バーコード',
        icon: ScanBarcode,
        run: () => emit('barcode'),
    },
    {
        key: 'photo',
        label: '料理の写真',
        icon: Camera,
        run: () => emit('photo'),
    },
    { key: 'menu', label: '外食', icon: Store, run: () => emit('menu') },
    {
        key: 'manual',
        label: '手入力',
        icon: PencilLine,
        run: () => emit('manual'),
    },
] as const;
</script>

<template>
    <div
        class="flex h-full min-h-0 flex-col font-sans text-[var(--cd-theme-ink)]"
    >
        <div class="flex flex-col gap-3">
            <div
                role="radiogroup"
                aria-label="食事の区分"
                class="grid grid-cols-4 gap-1.5"
            >
                <button
                    v-for="type in mealTypes"
                    :key="type.value"
                    type="button"
                    role="radio"
                    :aria-checked="mealType === type.value"
                    class="cd-meals-chip h-10 rounded-full text-[13px]"
                    @click="mealType = type.value"
                >
                    {{ type.label }}
                </button>
            </div>
            <label
                class="flex h-11 items-center gap-2 rounded-xl border border-[var(--cd-theme-line)] bg-[var(--cd-theme-card)] px-3.5"
            >
                <Search
                    :size="18"
                    :stroke-width="2"
                    class="cd-meals-sub"
                    aria-hidden="true"
                />
                <span class="sr-only">食品・メニューを検索</span>
                <input
                    v-model="query"
                    type="search"
                    placeholder="食品・メニューを検索"
                    class="min-w-0 flex-1 border-0 bg-transparent text-[15px] outline-none"
                />
            </label>
            <div class="grid grid-cols-4 gap-2">
                <button
                    v-for="method in methods"
                    :key="method.key"
                    type="button"
                    class="cd-meals-soft flex h-16 flex-col items-center justify-center gap-1 rounded-xl text-xs"
                    @click="method.run()"
                >
                    <component
                        :is="method.icon"
                        :size="20"
                        :stroke-width="1.8"
                        class="cd-meals-link"
                        aria-hidden="true"
                    />
                    {{ method.label }}
                </button>
            </div>
        </div>

        <div class="mt-3.5 flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto">
            <div v-if="!searching" class="flex items-baseline justify-end">
                <button
                    type="button"
                    class="cd-meals-link min-h-11 text-xs font-bold"
                    @click="$emit('copy-previous-day')"
                >
                    前日の食事をまとめてコピー
                </button>
            </div>
            <template v-for="group in groups" :key="group.key">
                <h3 class="cd-meals-sub text-[13px] font-bold">
                    {{ group.title }}
                </h3>
                <p v-if="group.foods.length === 0" class="cd-meals-sub text-sm">
                    {{ group.empty }}
                </p>
                <ul v-else class="cd-meals-card">
                    <MealFoodPickRow
                        v-for="food in group.foods"
                        :key="food.id"
                        :food="food"
                        :quantity="quantity(food)"
                        @pick="pick(food)"
                        @change="(delta) => change(food, delta)"
                    />
                </ul>
            </template>
        </div>

        <div
            class="mt-3 flex items-center gap-3 border-t border-[var(--cd-theme-line)] pt-3"
        >
            <div class="min-w-0 flex-1">
                <p class="cd-meals-sub text-xs">追加する分</p>
                <p class="text-[15px] font-bold tabular-nums">
                    {{ totals.items }}品 · {{ format(totals.kcal) }} kcal
                </p>
            </div>
            <button
                type="button"
                class="cd-meals-action h-12 shrink-0 rounded-full px-6 text-[15px] font-bold"
                :disabled="totals.items === 0 || saving"
                @click="save"
            >
                {{ saving ? '記録しています…' : `${mealLabel}に記録する` }}
            </button>
        </div>
        <p v-if="error" class="mt-2 text-sm text-destructive" role="alert">
            {{ error }}
        </p>
    </div>
</template>
