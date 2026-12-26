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

/** 直接入力は食べた分の合計。登録食品だけ基準量に食べた量を掛ける。 */
export function mealNutritionTotals(nutrition, quantity = 1) {
    const total = (value) => Math.round(Number(value) * quantity * 10) / 10;

    return {
        kcal: total(nutrition.kcal),
        protein_g: total(nutrition.protein_g),
        fat_g: total(nutrition.fat_g),
        carb_g: total(nutrition.carb_g),
    };
}
