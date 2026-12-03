import test from 'node:test';
import assert from 'node:assert/strict';
import { groupCustomerLedgerRows } from '../../resources/js/customer-payment-settlement-history.js';

const row = (overrides = {}) => ({
    entry_kind: 'SALE',
    payment_type: null,
    total_balance: '100.00',
    ...overrides,
});

test('each normal customer payment closes a section and carries its closing balance forward', () => {
    const sections = groupCustomerLedgerRows([
        row({ id: 1, total_balance: '2000.00' }),
        row({ id: 2, total_balance: '4000.00' }),
        row({ id: 3, entry_kind: 'INTEREST', total_balance: '4200.00' }),
        row({ id: 4, entry_kind: 'PAYMENT', payment_type: 'NORMAL', total_balance: '2200.00' }),
        row({ id: 5, total_balance: '7200.00' }),
        row({ id: 6, entry_kind: 'PAYMENT', payment_type: 'NORMAL', total_balance: '5200.00' }),
    ], '0.00');

    assert.equal(sections.length, 3);
    assert.deepEqual(sections[0].rows.map((item) => item.id), [1, 2, 3, 4]);
    assert.equal(sections[0].closingBalance, '2200.00');
    assert.equal(sections[1].openingBalance, '2200.00');
    assert.deepEqual(sections[1].rows.map((item) => item.id), [5, 6]);
    assert.equal(sections[1].closingBalance, '5200.00');
    assert.equal(sections[2].openingBalance, '5200.00');
    assert.deepEqual(sections[2].rows, []);
});

test('sale-day auto payment does not close a customer payment settlement section', () => {
    const sections = groupCustomerLedgerRows([
        row({ id: 1, total_balance: '100.00' }),
        row({ id: 2, entry_kind: 'PAYMENT', payment_type: 'SALE_DAY_AUTO', total_balance: '0.00' }),
        row({ id: 3, total_balance: '250.00' }),
    ]);

    assert.equal(sections.length, 1);
    assert.deepEqual(sections[0].rows.map((item) => item.id), [1, 2, 3]);
    assert.equal(sections[0].closingBalance, '250.00');
});

test('payment reversal does not create a settlement boundary', () => {
    const sections = groupCustomerLedgerRows([
        row({ id: 1, total_balance: '100.00' }),
        row({ id: 2, entry_kind: 'PAYMENT_REVERSAL', payment_type: 'REVERSAL', total_balance: '200.00' }),
    ]);

    assert.equal(sections.length, 1);
    assert.deepEqual(sections[0].rows.map((item) => item.id), [1, 2]);
});

test('a customer without payments gets one open section with all historical entries', () => {
    const sections = groupCustomerLedgerRows([
        row({ id: 1, total_balance: '100.00' }),
        row({ id: 2, total_balance: '300.00' }),
    ], '0.00');

    assert.equal(sections.length, 1);
    assert.equal(sections[0].payment, null);
    assert.equal(sections[0].closingBalance, '300.00');
});

test('empty ledger still renders one open section with its opening balance', () => {
    const sections = groupCustomerLedgerRows([], '125.00');

    assert.equal(sections.length, 1);
    assert.equal(sections[0].openingBalance, '125.00');
    assert.equal(sections[0].closingBalance, '125.00');
});
