/**
 * 食事の追加パネルで「選んだ食品と数量」を扱う純粋な処理（MealAddPanel が使う）。
 *
 * 選んだ分は一度に記録する。数量は 1 から始め、0 にしたら選択から外す。
 * 栄養は食品の1回分の値 × 数量で、表示用に小数1桁へ丸める。
 */

/**
 * @typedef {{ id: string, name: string, serving_label: string, kcal: string | number,
 *   protein_g: string | number, fat_g: string | number, carb_g: string | number }} CartFood
 * @typedef {{ food: CartFood, quantity: number }} CartLine
 */

/** 1品あたりの数量の上限（入力の打ち間違いで極端な値にしないため）。 */
export const MAX_QUANTITY = 20;

/**
 * 食品を選ぶ。すでに選んでいれば数量を1つ増やす。
 *
 * @param {CartLine[]} cart
 * @param {CartFood} food
 * @returns {CartLine[]}
 */
export function addToCart(cart, food) {
    if (cart.some((line) => line.food.id === food.id)) {
        return changeQuantity(cart, food.id, 1);
    }

    return [...cart, { food, quantity: 1 }];
}

/**
 * 数量を増減する。0 以下になったら選択から外し、上限を超えない。
 *
 * @param {CartLine[]} cart
 * @param {string} foodId
 * @param {number} delta
 * @returns {CartLine[]}
 */
export function changeQuantity(cart, foodId, delta) {
    return cart
        .map((line) =>
            line.food.id === foodId
                ? {
                      ...line,
                      quantity: Math.min(MAX_QUANTITY, line.quantity + delta),
                  }
                : line,
        )
        .filter((line) => line.quantity > 0);
}

/**
 * 選んだ食品の数量（選んでいなければ 0）。
 *
 * @param {CartLine[]} cart
 * @param {string} foodId
 */
export function quantityOf(cart, foodId) {
    return cart.find((line) => line.food.id === foodId)?.quantity ?? 0;
}

/**
 * 選んだ分の品数と栄養の合計。
 *
 * @param {CartLine[]} cart
 * @returns {{ items: number, kcal: number, protein_g: number, fat_g: number, carb_g: number }}
 */
export function cartTotals(cart) {
    const sum = (key) =>
        Math.round(
            cart.reduce(
                (total, line) =>
                    total + Number(line.food[key] ?? 0) * line.quantity,
                0,
            ) * 10,
        ) / 10;

    return {
        items: cart.length,
        kcal: sum('kcal'),
        protein_g: sum('protein_g'),
        fat_g: sum('fat_g'),
        carb_g: sum('carb_g'),
    };
}

/**
 * 選んだ分を、食事の記録 API（POST /meals）に送る形にする。1品につき1件。
 *
 * @param {CartLine[]} cart
 * @param {string} eatenOn YYYY-MM-DD
 * @param {'breakfast' | 'lunch' | 'dinner' | 'snack'} mealType
 * @returns {{ eaten_on: string, meal_type: string, food_item_id: string, name: string, quantity: number }[]}
 */
export function cartToMealEntries(cart, eatenOn, mealType) {
    return cart.map((line) => ({
        eaten_on: eatenOn,
        meal_type: mealType,
        food_item_id: line.food.id,
        name: line.food.name,
        quantity: line.quantity,
    }));
}

/**
 * 1 個（登録した基準量）あたりの栄養に、食べた個数を掛けた合計。
 * 直接入力もマイ食品も、パッケージに書いてある「1 個あたり」と個数で記録する。
 * 小数第 2 位で丸める（サーバーに保存する桁と同じ）。
 *
 * @param {{ kcal: string | number, protein_g: string | number, fat_g: string | number, carb_g: string | number }} nutrition
 * @param {number} [quantity]
 * @returns {{ kcal: number, protein_g: number, fat_g: number, carb_g: number }}
 */
export function mealNutritionTotals(nutrition, quantity = 1) {
    const count = Number.isFinite(quantity) ? quantity : 0;
    const total = (value) =>
        Math.round((Number(value) || 0) * count * 100) / 100;

    return {
        kcal: total(nutrition.kcal),
        protein_g: total(nutrition.protein_g),
        fat_g: total(nutrition.fat_g),
        carb_g: total(nutrition.carb_g),
    };
}

/**
 * 記録済みの食事（合計と個数）から、1 個あたりの栄養に戻す（編集画面で個数を変えたときに使う）。
 *
 * @param {{ quantity: string | number, kcal: string | number, protein_g: string | number, fat_g: string | number, carb_g: string | number }} entry
 * @returns {{ kcal: number, protein_g: number, fat_g: number, carb_g: number }}
 */
export function perUnitNutrition(entry) {
    const quantity = Number(entry.quantity);
    const perUnit = (value) =>
        quantity > 0
            ? Math.round(((Number(value) || 0) / quantity) * 100) / 100
            : Number(value) || 0;

    return {
        kcal: perUnit(entry.kcal),
        protein_g: perUnit(entry.protein_g),
        fat_g: perUnit(entry.fat_g),
        carb_g: perUnit(entry.carb_g),
    };
}

/**
 * 基準量の文言から、個数の単位を取り出す（「1個」→「個」、「1本(500ml)」→「本」）。
 * 「100g」のように 1 ではない量や、読み取れない文言は null（「× 100g」のように基準量ごと出す）。
 *
 * @param {string | null | undefined} servingLabel
 * @returns {string | null}
 */
export function servingUnit(servingLabel) {
    const match = /^\s*1\s*([^\d\s(（]+)/u.exec(String(servingLabel ?? ''));

    return match ? match[1] : null;
}

/** 個数の範囲（サーバーの検証と同じ）。 */
export const MEAL_QUANTITY_MIN = 0.1;
export const MEAL_QUANTITY_MAX = 100;

/**
 * − / ＋ で個数を 1 ずつ変える。半端（0.5 など）からは整数にそろえ、範囲に収める。
 *
 * @param {string | number} current
 * @param {1 | -1} direction
 * @returns {number}
 */
export function stepMealQuantity(current, direction) {
    const value = Number(current) || 0;
    const next = direction > 0 ? Math.floor(value) + 1 : Math.ceil(value) - 1;

    return Math.min(MEAL_QUANTITY_MAX, Math.max(0.5, next));
}
