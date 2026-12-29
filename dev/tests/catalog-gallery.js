'use strict';
// Isolated DOM/event fixture; no browser, HTTP, installed configuration or player data.
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(require('path').join(__dirname, '../../admincp/js/commerce-catalog.js'), 'utf8');

async function verify(endpoint, currentPage) {
    const handlers = {};
    const nodes = {};
    function node(id, attributes = {}) {
        return nodes[id] = {
            innerHTML: '', value: '', style: {}, listeners: {},
            classList: {add() {}, remove() {}},
            getAttribute(key) { return attributes[key] || null; },
            addEventListener(type, callback) { this.listeners[type] = callback; },
            removeAttribute() {}
        };
    }
    node('modal-gallery', {'data-gallery-url': endpoint});
    const grid = node('gallery-grid');
    const preview = node('gallery-selected-preview');
    node('gallery-search-btn');
    node('gallery_apply_path');
    const filename = 'Collection & specials/items/0/sword #1+50% é.gif';
    let requested;
    vm.runInNewContext(source, {
        URL, window: {location: {href: currentPage}},
        document: {
            getElementById(id) { return nodes[id] || null; },
            querySelectorAll() { return []; },
            addEventListener(type, callback) { handlers[type] = callback; }
        },
        fetch(url) {
            requested = new URL(url);
            return Promise.resolve({ok: true, text: () => Promise.resolve(JSON.stringify({
                total: 1, items: [{p: filename, n: 'sword', c: 'Collection'}]
            }))});
        }
    });
    handlers.DOMContentLoaded();
    nodes['gallery-search-btn'].listeners.click();
    await new Promise(resolve => setImmediate(resolve));
    const expected = new URL(endpoint, currentPage);
    assert.strictEqual(requested.pathname, expected.pathname);
    assert.strictEqual(requested.searchParams.get('config'), 'commerce_core');
    assert.strictEqual(requested.searchParams.get('gallery_api'), '1');
    const card = node('card', {'data-path': filename, 'data-name': 'sword', 'data-coll': 'Collection'});
    grid.listeners.click({target: {closest() { return card; }}});
    for (const html of [grid.innerHTML, preview.innerHTML]) {
        const src = html.match(/<img src="([^"]+)"/)[1].replace(/&amp;/g, '&');
        const url = new URL(src);
        assert.strictEqual(url.pathname, expected.pathname);
        assert.strictEqual(url.searchParams.get('gallery_thumb'), '1');
        assert.strictEqual(url.searchParams.get('file'), filename);
        assert.strictEqual(url.searchParams.get('gallery_api'), null);
    }
    assert.strictEqual(nodes.gallery_apply_path.value, filename);
}

(async () => {
    await verify('https://fixture.invalid/admincp/?module=modules_manager&config=commerce_core&tab=catalog', 'https://fixture.invalid/admincp/index.php');
    await verify('/mu/site/admincp/?module=modules_manager&config=commerce_core&tab=catalog', 'https://fixture.invalid/mu/site/admincp/index.php?tab=catalog');
    console.log('PASS: Gallery search, thumbnails and selected preview preserve routes and special-character paths at root and subfolder URLs.');
})().catch(error => { console.error(error); process.exitCode = 1; });
