import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const workspace = readFileSync(new URL('./financial-workspace.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../css/app.css', import.meta.url), 'utf8');

test('late fee history loads its customer directory before requesting history', () => {
    assert.match(
        workspace,
        /if \(\['sales', 'payments', 'ledger', 'reconciliation', 'interest', 'interest-history'\]\.includes\(section\)\) await loadCustomers\(\);/
    );
});

test('date picker hides only its original hidden date input, not the calendar SVG', () => {
    assert.match(
        css,
        /\.kk-datepicker\s*>\s*input\[type="hidden"\]\[data-kk-datepicker-ready="true"\]\s*\{\s*display:\s*none\s*!important;\s*\}/
    );
    assert.doesNotMatch(css, /\.kk-datepicker\s+\[aria-hidden="true"\]/);
});

test('late fee history offers supported page sizes and distinguishes checked sales from charged sales', () => {
    assert.match(workspace, /interestHistoryPageSize = 20/);
    assert.match(workspace, /data-interest-page-size/);
    assert.match(workspace, /charged_items_count/);
    assert.match(workspace, /बिक्री जाँची/);
    assert.match(workspace, /बिक्री पर लेट फीस लगी/);
});

test('late fee history explains capitalization as policy permission, not a posted amount', () => {
    assert.match(workspace, /नीति में अनुमति थी/);
    assert.match(workspace, /नीति में अनुमति नहीं थी/);
    assert.match(workspace, /मूलधन में जोड़ने की नीति/);
});
