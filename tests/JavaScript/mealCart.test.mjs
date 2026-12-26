import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    addToCart,
    cartToMealEntries,
    cartTotals,
    changeQuantity,
    MAX_QUANTITY,
    mealNutritionTotals,
    perUnitNutrition,
    servingUnit,
    stepMealQuantity,
    quantityOf,
} from '../../resources/js/lib/mealCart.mjs';

const chicken = {
    id: 'f1',
    name: 'サラダチキン',
    serving_label: '1個',
    kcal: '120',
    protein_g: '25',
    fat_g: '1.5',
    carb_g: '0.5',
};
const onigiri = {
    id: 'f2',
    name: 'おにぎり 鮭',
    serving_label: '1個',
    kcal: '180',
    protein_g: '4.5',
    fat_g: '1.8',
    carb_g: '38',
};

describe('mealCart', () => {
    it('adds a food once and counts repeats as quantity', () => {
        const cart = addToCart(addToCart([], chicken), chicken);

        assert.equal(cart.length, 1);
        assert.equal(quantityOf(cart, 'f1'), 2);
        assert.equal(quantityOf(cart, 'f2'), 0);
    });

    it('removes a food when its quantity reaches zero', () => {
        const cart = changeQuantity(addToCart([], chicken), 'f1', -1);

        assert.deepEqual(cart, []);
    });

    it('never goes above the maximum quantity', () => {
        const cart = changeQuantity(addToCart([], chicken), 'f1', 100);

        assert.equal(quantityOf(cart, 'f1'), MAX_QUANTITY);
    });

    it('sums nutrition by quantity and rounds to one decimal', () => {
        let cart = addToCart([], chicken);
        cart = addToCart(cart, onigiri);
        cart = changeQuantity(cart, 'f2', 1);

        assert.deepEqual(cartTotals(cart), {
            items: 2,
            kcal: 480,
            protein_g: 34,
            fat_g: 5.1,
            carb_g: 76.5,
        });
        assert.deepEqual(cartTotals([]), {
            items: 0,
            kcal: 0,
            protein_g: 0,
            fat_g: 0,
            carb_g: 0,
        });
    });

    it('turns the selection into one meal entry per food', () => {
        const cart = changeQuantity(
            addToCart(addToCart([], chicken), onigiri),
            'f2',
            1,
        );

        assert.deepEqual(cartToMealEntries(cart, '2026-12-09', 'lunch'), [
            {
                eaten_on: '2026-12-09',
                meal_type: 'lunch',
                food_item_id: 'f1',
                name: 'サラダチキン',
                quantity: 1,
            },
            {
                eaten_on: '2026-12-09',
                meal_type: 'lunch',
                food_item_id: 'f2',
                name: 'おにぎり 鮭',
                quantity: 2,
            },
        ]);
    });
});

it('multiplies the per-piece nutrition by the number eaten', () => {
    assert.deepEqual(mealNutritionTotals(chicken), {
        kcal: 120,
        protein_g: 25,
        fat_g: 1.5,
        carb_g: 0.5,
    });
    assert.deepEqual(mealNutritionTotals(chicken, 0.5), {
        kcal: 60,
        protein_g: 12.5,
        fat_g: 0.75,
        carb_g: 0.25,
    });
    // パッケージに「1個 40kcal・たんぱく質 3g」と書いてあるプロテイン餃子を 6 個食べた。
    assert.deepEqual(
        mealNutritionTotals(
            { kcal: '40', protein_g: '3', fat_g: '2', carb_g: '3.1' },
            6,
        ),
        { kcal: 240, protein_g: 18, fat_g: 12, carb_g: 18.6 },
    );
});

it('turns a recorded total back into per-piece values for editing', () => {
    const perPiece = perUnitNutrition({
        quantity: '6',
        kcal: '240',
        protein_g: '18',
        fat_g: '12',
        carb_g: '18.6',
    });
    assert.deepEqual(perPiece, {
        kcal: 40,
        protein_g: 3,
        fat_g: 2,
        carb_g: 3.1,
    });
    // 6 個を 4 個に直すと、合計は 4 個分になる（合計に個数を掛け直さない）。
    assert.deepEqual(mealNutritionTotals(perPiece, 4), {
        kcal: 160,
        protein_g: 12,
        fat_g: 8,
        carb_g: 12.4,
    });
});

it('reads the counting unit from the serving label', () => {
    assert.equal(servingUnit('1個'), '個');
    assert.equal(servingUnit('1本(500ml)'), '本');
    assert.equal(servingUnit('1杯'), '杯');
    assert.equal(servingUnit('100g'), null);
    assert.equal(servingUnit(''), null);
    assert.equal(servingUnit(null), null);
});

it('steps the count by whole pieces within the allowed range', () => {
    assert.equal(stepMealQuantity('6', 1), 7);
    assert.equal(stepMealQuantity('6', -1), 5);
    assert.equal(stepMealQuantity('0.5', 1), 1);
    assert.equal(stepMealQuantity('1.5', -1), 1);
    assert.equal(stepMealQuantity('1', -1), 0.5);
    assert.equal(stepMealQuantity('100', 1), 100);
});
