import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const read = (path) => readFile(new URL(path, import.meta.url), 'utf8');

test('admin layout loads its interactions from a Vite asset, not inline JavaScript', async () => {
    const layout = await read('../resources/views/admin/layout.blade.php');

    assert.match(layout, /@vite\(\['resources\/css\/admin\.css',\s*'resources\/js\/admin\.js'\]\)/);
    assert.doesNotMatch(layout, /<script(?:\s|>)/i);
});

test('admin JavaScript entry is registered with Vite', async () => {
    const vite = await read('../vite.config.js');

    assert.match(vite, /'resources\/js\/admin\.js'/);
});

test('admin interactions support drawer controls and debounced searchable filters', async () => {
    const script = await read('../resources/js/admin.js');

    for (const required of [
        'adminMenuToggle',
        'adminSidebarBackdrop',
        "event.key === 'Escape'",
        "'(max-width: 767px)'",
        "input[name=" + "'search'" + "]",
        "select[name=" + "'status'" + "]",
        "event.key === 'Enter'",
        "event.type",
        'compositionstart',
        'compositionend',
        'requestSubmit',
    ]) {
        assert.ok(script.includes(required), 'Missing admin interaction behavior: ' + required);
    }
});
