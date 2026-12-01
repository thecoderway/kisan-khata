import test from 'node:test';
import assert from 'node:assert/strict';
import { dispatchFinancialAction } from '../../resources/js/financial-action-dispatch.js';

test('sale description revision action opens the revision drawer with current description', () => {
    const calls = [];
    const handled = dispatchFinancialAction('revise-sale', {
        id: 'sale-42',
        description: 'पुराना विवरण',
    }, {
        reviseSale: (data) => calls.push(data),
    });

    assert.equal(handled, true);
    assert.deepEqual(calls, [{ id: 'sale-42', description: 'पुराना विवरण' }]);
});

test('sale description revision action defaults an empty description safely', () => {
    let received;
    dispatchFinancialAction('revise-sale', { id: 'sale-43' }, {
        reviseSale: (data) => { received = data; },
    });

    assert.deepEqual(received, { id: 'sale-43', description: '' });
});

test('financial workspace dispatch keeps existing sale and payment actions wired', () => {
    const calls = [];
    const handlers = {
        viewSale: (id) => calls.push(['view-sale', id]),
        viewPayment: (id) => calls.push(['view-payment', id]),
        reviseSale: (data) => calls.push(['revise-sale', data.id]),
        correctPayment: (data) => calls.push(['correct-payment', data.id]),
    };

    assert.equal(dispatchFinancialAction('view-sale', { id: 's1' }, handlers), true);
    assert.equal(dispatchFinancialAction('view-payment', { id: 'p1' }, handlers), true);
    assert.equal(dispatchFinancialAction('correct-payment', { id: 'p2' }, handlers), true);
    assert.deepEqual(calls, [
        ['view-sale', 's1'],
        ['view-payment', 'p1'],
        ['correct-payment', 'p2'],
    ]);
});

test('unknown financial workspace actions are ignored', () => {
    assert.equal(dispatchFinancialAction('unknown', {}, {}), false);
});
