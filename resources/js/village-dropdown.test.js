import assert from 'node:assert/strict';
import test from 'node:test';

import { attachVillageDropdown } from './village-dropdown.js';

function createHarness(rect, viewportHeight = 800) {
    const listeners = new Map();
    const parent = {
        children: [],
        insertBefore(node, reference) {
            const index = this.children.indexOf(reference);
            this.children.splice(index < 0 ? this.children.length : index, 0, node);
            node.parentNode = this;
        },
    };
    const body = {
        append(node) {
            if (node.parentNode?.children) {
                node.parentNode.children = node.parentNode.children.filter((child) => child !== node);
            }
            node.parentNode = this;
        },
    };
    const input = {
        isConnected: true,
        attributes: {},
        getBoundingClientRect: () => rect,
        setAttribute(name, value) { this.attributes[name] = value; },
    };
    const menu = {
        parentNode: parent,
        dataset: {},
        style: {},
        hidden: false,
        scrollHeight: 96,
        classList: { remove() {} },
        setAttribute(name, value) { this.attributes ??= {}; this.attributes[name] = value; },
        removeAttribute(name) { delete this.dataset[name.replace(/^data-/, '').replace(/-([a-z])/g, (_, letter) => letter.toUpperCase())]; },
        remove() { this.parentNode = null; },
    };
    parent.children.push(menu);

    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    globalThis.document = {
        createComment: (value) => ({ value, parentNode: null }),
        body,
    };
    globalThis.window = {
        innerWidth: 1200,
        innerHeight: viewportHeight,
        addEventListener(name, callback) { listeners.set(name, callback); },
        removeEventListener(name, callback) {
            if (listeners.get(name) === callback) listeners.delete(name);
        },
    };

    return {
        input,
        menu,
        parent,
        listeners,
        restore() {
            globalThis.document = previousDocument;
            globalThis.window = previousWindow;
        },
    };
}

test('village suggestions open below the input and expose expanded state', () => {
    const harness = createHarness({ left: 100, top: 100, right: 400, bottom: 144, width: 300 });

    try {
        const setOpen = attachVillageDropdown(harness.input, harness.menu);
        setOpen(true);

        assert.equal(harness.menu.hidden, false);
        assert.equal(harness.menu.style.display, 'block');
        assert.equal(harness.menu.style.left, '100px');
        assert.equal(harness.menu.style.width, '300px');
        assert.equal(harness.menu.style.top, '149px');
        assert.equal(harness.input.attributes['aria-expanded'], 'true');
    } finally {
        harness.restore();
    }
});

test('village suggestions open above the input when viewport space below is insufficient', () => {
    const harness = createHarness({ left: 80, top: 700, right: 380, bottom: 744, width: 300 });

    try {
        const setOpen = attachVillageDropdown(harness.input, harness.menu);
        setOpen(true);

        assert.equal(harness.menu.style.top, '599px');
        assert.equal(harness.menu.style.maxHeight, '96px');
    } finally {
        harness.restore();
    }
});

test('closing and destroying the village menu restores its original location and listeners', () => {
    const harness = createHarness({ left: 100, top: 100, right: 400, bottom: 144, width: 300 });

    try {
        const setOpen = attachVillageDropdown(harness.input, harness.menu);
        setOpen(true);
        setOpen(false);

        assert.equal(harness.menu.hidden, true);
        assert.equal(harness.input.attributes['aria-expanded'], 'false');

        setOpen.destroy();

        assert.equal(harness.menu.parentNode, harness.parent);
        assert.equal(harness.parent.children.includes(harness.menu), true);
        assert.equal(harness.listeners.size, 0);
    } finally {
        harness.restore();
    }
});
