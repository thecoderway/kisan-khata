import test from 'node:test';
import assert from 'node:assert/strict';
import { financialDateRange } from '../../resources/js/financial-date-range.js';

const decemberThird = new Date(2026, 11, 3, 12);

test('today range contains only the current local date', () => {
    assert.deepEqual(financialDateRange('today', decemberThird), {
        from: '2026-12-03',
        to: '2026-12-03',
    });
});

test('this month includes the complete current calendar month', () => {
    assert.deepEqual(financialDateRange('this_month', decemberThird), {
        from: '2026-12-01',
        to: '2026-12-31',
    });
});

test('three and six month ranges include the current month and complete prior months', () => {
    assert.deepEqual(financialDateRange('last_3_months', decemberThird), {
        from: '2026-10-01',
        to: '2026-12-31',
    });
    assert.deepEqual(financialDateRange('last_6_months', decemberThird), {
        from: '2026-07-01',
        to: '2026-12-31',
    });
});

test('year ranges include complete calendar years', () => {
    assert.deepEqual(financialDateRange('this_year', decemberThird), {
        from: '2026-01-01',
        to: '2026-12-31',
    });
    assert.deepEqual(financialDateRange('last_2_years', decemberThird), {
        from: '2025-01-01',
        to: '2026-12-31',
    });
});

test('month ranges correctly cross a calendar year boundary', () => {
    const january = new Date(2027, 0, 15, 12);
    assert.deepEqual(financialDateRange('last_3_months', january), {
        from: '2026-11-01',
        to: '2027-01-31',
    });
    assert.deepEqual(financialDateRange('last_6_months', january), {
        from: '2026-08-01',
        to: '2027-01-31',
    });
});

test('custom and unknown periods do not generate an automatic date range', () => {
    assert.equal(financialDateRange('custom', decemberThird), null);
    assert.equal(financialDateRange('unknown', decemberThird), null);
});
