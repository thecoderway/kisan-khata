import test from 'node:test';
import assert from 'node:assert/strict';
import { customerDisplayLabels, fetchFinancialCustomers } from '../../resources/js/financial-customer-directory.js';

test('transaction selector fetches only the first active customer page', async () => {
    let called = '';
    const customers = await fetchFinancialCustomers(async (path) => {
        called = path;
        return { data: [{ id: 1, name_original: 'Asha', status: 'active' }], meta: { last_page: 9 } };
    }, 'transaction');

    const params = new URLSearchParams(called.split('?')[1]);
    assert.equal(params.get('status'), 'active');
    assert.equal(params.get('page'), '1');
    assert.equal(params.get('pageSize'), '20');
    assert.deepEqual(customers.map((customer) => customer.id), [1]);
});

test('all-pages mode preserves complete customer lists for financial forms', async () => {
    const calls = [];
    const customers = await fetchFinancialCustomers(async (path) => {
        calls.push(path);
        const page = Number(new URLSearchParams(path.split('?')[1]).get('page'));
        return {
            data: [{ id: page }],
            meta: { last_page: 3 },
        };
    }, 'transaction', { pageSize: 100, allPages: true });

    assert.equal(calls.length, 3);
    assert.deepEqual(customers.map((customer) => customer.id), [1, 2, 3]);
});

test('search mode never paginates beyond the matching result page', async () => {
    let calls = 0;
    const customers = await fetchFinancialCustomers(async (path) => {
        calls += 1;
        assert.match(path, /q=ram/);
        return { data: [{ id: 9 }], meta: { last_page: 8 } };
    }, 'history', { query: 'ram', allPages: true });

    assert.equal(calls, 1);
    assert.deepEqual(customers.map((customer) => customer.id), [9]);
});

test('historical customer search sends q and does not download subsequent pages', async () => {
    const calls = [];
    const customers = await fetchFinancialCustomers(async (path) => {
        calls.push(path);
        const params = new URLSearchParams(path.split('?')[1]);
        assert.equal(params.get('status'), 'financial-history');
        assert.equal(params.get('q'), 'राम');
        assert.equal(params.get('pageSize'), '20');
        return { data: [{ id: 2, name_original: 'Ramlal', status: 'inactive' }], meta: { last_page: 12 } };
    }, 'history', { query: 'राम', pageSize: 20 });

    assert.deepEqual(customers.map((customer) => customer.id), [2]);
    assert.equal(calls.length, 1);
});

test('policy selector includes inactive and active customers in its first page', async () => {
    let called = '';
    const customers = await fetchFinancialCustomers(async (path) => {
        called = path;
        return { data: [{ id: 1, status: 'active' }, { id: 2, status: 'inactive' }], meta: { last_page: 4 } };
    }, 'policy');

    assert.match(called, /status=all/);
    assert.deepEqual(customers.map((customer) => customer.id), [1, 2]);
});

test('passes abort signal to the request helper', async () => {
    const controller = new AbortController();
    let receivedOptions;
    await fetchFinancialCustomers(async (_path, options) => {
        receivedOptions = options;
        return { data: [] };
    }, 'history', { signal: controller.signal });

    assert.equal(receivedOptions.signal, controller.signal);
});

test('rejects unknown selector modes instead of silently broadening visibility', async () => {
    await assert.rejects(
        () => fetchFinancialCustomers(async () => ({ data: [] }), 'deleted'),
        /Unsupported financial customer directory mode/
    );
});

test('disambiguates duplicate customer names and labels historical lifecycle state', () => {
    const customers = [
        { id: 1, name_original: 'Ramlal', mobile: '9000000001', status: 'active' },
        { id: 2, name_original: 'Ramlal', mobile: '9000000002', status: 'inactive' },
        { id: 3, name_original: 'Sita', mobile: null, status: 'active' },
        { id: 4, name_original: 'Mohan', mobile: '', status: 'inactive' },
        { id: 5, name_original: 'Mohan', mobile: '', status: 'inactive', deleted_at: '2026-01-01T00:00:00Z' },
    ];

    assert.deepEqual(customerDisplayLabels(customers), [
        'Ramlal · 9000000001',
        'Ramlal · 9000000002',
        'Sita',
        'Mohan · #4',
        'Mohan · #5',
    ]);
    assert.deepEqual(customerDisplayLabels(customers, { includeStatus: true }), [
        'Ramlal · 9000000001',
        'Ramlal · 9000000002 (निष्क्रिय)',
        'Sita',
        'Mohan · #4 (निष्क्रिय)',
        'Mohan · #5 (हटाया गया)',
    ]);
});
