import test from 'node:test';
import assert from 'node:assert/strict';

import { calculateSaleProductTotalCents } from '../../resources/js/sale-product-calculation.js';

test('calculates a single product line using decimal-safe cents', () => {
    assert.equal(calculateSaleProductTotalCents([{ price: '300.00', quantity: '2' }]), 60000n);
});

test('calculates multiple product lines and preserves paise', () => {
    assert.equal(calculateSaleProductTotalCents([
        { price: '300.00', quantity: '2' },
        { price: '599.96', quantity: '2' },
    ]), 179992n);
});

test('supports quantities with up to three decimal places', () => {
    assert.equal(calculateSaleProductTotalCents([{ price: '599.96', quantity: '0.125' }]), 7499n);
});

test('ignores empty, malformed, zero, and excessive precision rows', () => {
    assert.equal(calculateSaleProductTotalCents([
        { price: '300.00', quantity: '' },
        { price: '300.00', quantity: '2.0000' },
        { price: '0', quantity: '2' },
        { price: '1.001', quantity: '2' },
        { price: '300.00', quantity: '2' },
    ]), 60000n);
});

test('rounds each product line half up to the nearest paisa', () => {
    assert.equal(calculateSaleProductTotalCents([{ price: '0.01', quantity: '0.500' }]), 1n);
});
