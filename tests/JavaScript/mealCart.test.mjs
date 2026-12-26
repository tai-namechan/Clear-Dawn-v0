import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    addToCart,
    cartToMealEntries,
    cartTotals,
    changeQuantity,
    MAX_QUANTITY,
    mealNutritionTotals,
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

it('previews the entered totals directly and scales a registered portion', () => {
    assert.deepEqual(mealNutritionTotals(chicken), {
        kcal: 120,
        protein_g: 25,
        fat_g: 1.5,
        carb_g: 0.5,
    });
    assert.deepEqual(mealNutritionTotals(chicken, 0.5), {
        kcal: 60,
        protein_g: 12.5,
        fat_g: 0.8,
        carb_g: 0.3,
    });
});
