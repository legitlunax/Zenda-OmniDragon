'use strict';
// Isolated DOM/event fixture for the Commerce Core catalogue editor.
// No browser, HTTP, installed configuration or player data.
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const path = require('path');

const source = fs.readFileSync(path.join(__dirname, '../../admincp/js/commerce-catalog.js'), 'utf8');

function element(attributes = {}) {
    return {
        innerHTML: '', textContent: '', value: '', hidden: false,
        style: {}, src: '', alt: '', attributes,
        listeners: {},
        getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attributes, name) ? String(this.attributes[name]) : null; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; if (name === 'src') this.src = ''; },
        addEventListener(type, callback) { (this.listeners[type] = this.listeners[type] || []).push(callback); },
        dispatchEvent() {},
        closest() { return null; },
        querySelector() { return null; },
        querySelectorAll() { return []; }
    };
}

/**
 * The editor in a fake document, with a fetch the fixture controls.
 */
function setup() {
    const ids = {};
    const timers = [];
    const requests = [];
    let timerId = 0;

    const form = element({'data-catalog-preview': 'https://fixture.invalid/admincp/?catalog_preview=1', 'data-catalog-preview-kind': 'product'});
    ids['commerce-catalog-product-form'] = form;
    ids['commerce-catalog-preview-tooltip'] = element();
    ids['commerce-catalog-preview-image'] = element();
    ids['commerce-catalog-preview-state'] = element();
    ids['commerce-catalog-preview-errors'] = element();
    ids['commerce-catalog-preview-name'] = element();
    ids['commerce-catalog-preview-item'] = element();
    ids['commerce-catalog-preview-options'] = element();
    ids['commerce-catalog-preview-size'] = element();

    const document = {
        getElementById(id) { return ids[id] || null; },
        querySelector(selector) {
            if (selector === '.commerce-catalog') return form;
            if (selector === '[data-catalog-item-picker]') return null;
            return null;
        },
        querySelectorAll(selector) {
            if (selector === '.commerce-catalog') return [form];
            if (selector === '.commerce-catalog-form') return [form];
            return [];
        },
        addEventListener() {}
    };

    const window = {location: {href: 'https://fixture.invalid/admincp/'}, addEventListener() {}};

    class FormDataStub {
        constructor() { this.values = {}; }
        set(name, value) { this.values[name] = value; }
    }

    const context = {
        document,
        window,
        FormData: FormDataStub,
        Event: class { constructor(type) { this.type = type; } },
        setTimeout(callback) { const id = ++timerId; timers.push({id, callback}); return id; },
        clearTimeout(id) { const index = timers.findIndex(timer => timer.id === id); if (index >= 0) timers.splice(index, 1); },
        fetch(url, options) {
            const request = {url, options, resolve: null};
            request.promise = new Promise(resolve => { request.resolve = resolve; });
            requests.push(request);
            return request.promise;
        }
    };
    vm.runInNewContext(source, context);

    return {
        ids,
        requests,
        fire(type, event = {}) {
            const supplied = Object.assign({type, target: form, preventDefault() { this.defaultPrevented = true; }}, event);
            (form.listeners[type] || []).forEach(callback => callback(supplied));
            return supplied;
        },
        // The debounce is deterministic here: the fixture runs the pending
        // timer itself instead of waiting for the wall clock.
        runTimer() {
            const timer = timers.shift();
            if (!timer) throw new Error('No pending timer.');
            timer.callback();
        },
        pending() { return timers.length; }
    };
}

function answer(preview) {
    return {ok: true, text: () => Promise.resolve(JSON.stringify({ok: true, preview}))};
}

/**
 * The package editor in a fake document: member rows, the counter and the
 * hidden field the form uses to declare how many rows it carries.
 *
 * The fake is deliberately narrow. It answers only what the editor asks a
 * package form, and it never reads a table or reaches a server.
 */
function packageSetup(memberCount = 3) {
    const cards = [];

    function node(extra = {}) {
        return Object.assign({
            innerHTML: '', textContent: '', value: '', hidden: false, name: '', id: '', type: '',
            style: {}, src: '', alt: '', attributes: {}, listeners: {},
            getAttribute(name) {
                return Object.prototype.hasOwnProperty.call(this.attributes, name) ? String(this.attributes[name]) : null;
            },
            setAttribute(name, value) { this.attributes[name] = value; },
            removeAttribute(name) { delete this.attributes[name]; },
            hasAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attributes, name); },
            addEventListener(type, callback) { (this.listeners[type] = this.listeners[type] || []).push(callback); },
            dispatchEvent() {},
            closest() { return null; },
            querySelector() { return null; },
            querySelectorAll() { return []; }
        }, extra);
    }

    function memberCard(index) {
        const fields = [];
        const field = (name, value, type) => {
            const control = node({
                name: 'members[' + index + '][' + name + ']',
                id: 'cf_member_' + name + '_' + index,
                value: value,
                type: type
            });
            fields.push(control);
            return control;
        };
        const include = field('include', '1', 'hidden');
        const source = field('source', 'custom', 'select');
        const quantity = field('quantity', '1', 'number');
        const card = node({
            fields: fields,
            include: include,
            source: source,
            quantity: quantity,
            querySelector(selector) {
                if (selector === 'input[type="hidden"][name$="[include]"]') return include;
                if (selector === 'input[type="checkbox"][name$="[include]"]') return null;
                if (selector === '[data-catalog-member-quantity]') return quantity;
                if (selector === '[data-catalog-member-source]') return source;
                return null;
            },
            querySelectorAll(selector) {
                if (selector === 'input, select, textarea') return fields.slice();
                return [];
            }
        });
        const removeButton = node({attributes: {'data-catalog-member': 'remove'}});
        removeButton.closest = function (selector) {
            if (selector === 'button') return removeButton;
            if (selector === '[data-catalog-member]') return card;
            return null;
        };
        card.closest = function (selector) {
            return selector === '[data-catalog-member]' ? card : null;
        };
        card.removeButton = removeButton;
        card.parentNode = {
            removeChild(child) {
                const at = cards.indexOf(child);
                if (at >= 0) cards.splice(at, 1);
                return child;
            }
        };
        return card;
    }

    for (let index = 0; index < memberCount; index++) cards.push(memberCard(index));

    const membersBox = node({
        querySelectorAll(selector) {
            if (selector === '[data-catalog-member]') return cards.slice();
            return [];
        }
    });
    const counter = node();
    const rowsField = node();
    const summary = node();
    const errors = node();
    const previewMembers = node();

    const packageForm = node({
        querySelector(selector) {
            if (selector === '[data-catalog-members]') return membersBox;
            if (selector === '[data-catalog-member-count]') return counter;
            if (selector === '[data-catalog-member-rows]') return rowsField;
            return null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-catalog-member]') return cards.slice();
            return [];
        }
    });

    const ids = {
        'commerce-catalog-package-form': packageForm,
        'commerce-catalog-package-summary': summary,
        'commerce-catalog-package-errors': errors,
        'commerce-catalog-package-members': previewMembers
    };
    const document = {
        getElementById(id) { return ids[id] || null; },
        querySelector() { return null; },
        querySelectorAll(selector) { return selector === '.commerce-catalog' ? [packageForm] : []; },
        addEventListener() {}
    };
    const context = {
        document,
        window: {location: {href: 'https://fixture.invalid/admincp/'}, addEventListener() {}},
        FormData: class { constructor() { this.values = {}; } set(name, value) { this.values[name] = value; } },
        Event: class { constructor(type) { this.type = type; } },
        setTimeout() { return 1; },
        clearTimeout() {},
        fetch() { return {then() { return this; }}; }
    };
    vm.runInNewContext(source, context);

    return {
        cards: cards,
        counter: counter,
        rowsField: rowsField,
        fireMembers(type, event = {}) {
            const supplied = Object.assign({type, target: membersBox, preventDefault() { this.defaultPrevented = true; }}, event);
            (membersBox.listeners[type] || []).forEach(callback => callback(supplied));
            return supplied;
        }
    };
}

(async () => {
    // -- A slow answer for an older draft never wins ------------------------
    const ui = setup();
    ui.fire('input');
    assert.strictEqual(ui.pending(), 1, 'The preview is debounced rather than sent on every keystroke.');
    ui.runTimer();
    assert.strictEqual(ui.requests.length, 1, 'One draft asks the server once.');
    assert.strictEqual(ui.requests[0].url, 'https://fixture.invalid/admincp/?catalog_preview=1', 'The preview asks the narrow preview endpoint.');
    assert.strictEqual(ui.requests[0].options.method, 'POST', 'The preview is asked with the page form, so the security token travels with it.');

    ui.fire('input');
    ui.runTimer();
    assert.strictEqual(ui.requests.length, 2, 'A second draft asks the server again.');

    ui.requests[1].resolve(answer({kind: 'product', valid: true, name: 'Newest blade', group_index: '(0, 15)', options: ['Level +7'], dimensions: '2x3', image: '', image_missing: true, tooltip_html: '<div class="mu-item-tooltip">newest</div>', errors: [], warnings: []}));
    await new Promise(resolve => setImmediate(resolve));
    await new Promise(resolve => setImmediate(resolve));
    assert.strictEqual(ui.ids['commerce-catalog-preview-name'].textContent, 'Newest blade', 'The newest answer is shown.');

    ui.requests[0].resolve(answer({kind: 'product', valid: true, name: 'Stale blade', group_index: '(0, 15)', options: [], dimensions: '2x3', image: '', image_missing: true, tooltip_html: '<div class="mu-item-tooltip">stale</div>', errors: [], warnings: []}));
    await new Promise(resolve => setImmediate(resolve));
    await new Promise(resolve => setImmediate(resolve));
    assert.strictEqual(ui.ids['commerce-catalog-preview-name'].textContent, 'Newest blade', 'A slow answer for an older draft never overwrites the answer for the draft on screen.');
    assert.ok(!ui.ids['commerce-catalog-preview-tooltip'].innerHTML.includes('stale'), 'The stale answer never reaches the panel.');

    // -- The server decides what the panel says -----------------------------
    const reported = setup();
    reported.fire('input');
    reported.runTimer();
    reported.requests[0].resolve(answer({
        kind: 'product', valid: false, name: 'Blade', group_index: '(0, 15)', options: [], dimensions: '2x3',
        image: '', image_missing: true, tooltip_html: '', errors: ['The selected emulator does not support this item option.'], warnings: []
    }));
    await new Promise(resolve => setImmediate(resolve));
    await new Promise(resolve => setImmediate(resolve));
    assert.ok(reported.ids['commerce-catalog-preview-errors'].innerHTML.includes('does not support this item option'),
        'The panel reports what the server refused.');
    assert.ok(reported.ids['commerce-catalog-preview-state'].innerHTML.includes('Needs attention'),
        'The panel says the draft is not ready.');

    // -- A failed preview says so instead of pretending -------------------
    const failed = setup();
    failed.fire('input');
    failed.runTimer();
    failed.requests[0].promise = null;
    failed.requests[0].resolve({ok: false, text: () => Promise.resolve(JSON.stringify({ok: false, error: 'The preview could not be read.'}))});
    await new Promise(resolve => setImmediate(resolve));
    await new Promise(resolve => setImmediate(resolve));
    assert.ok(failed.ids['commerce-catalog-preview-state'].innerHTML.includes('Preview unavailable'),
        'A preview that could not be read says so.');
    assert.ok(failed.ids['commerce-catalog-preview-errors'].innerHTML.includes('could not be read'),
        'A preview that could not be read says why.');

    // -- One form is not submitted twice ------------------------------------
    const guarded = setup();
    const first = guarded.fire('submit');
    const second = guarded.fire('submit');
    assert.ok(!first.defaultPrevented, 'The first submission is allowed.');
    assert.ok(second.defaultPrevented, 'A second submission of the same form is refused.');

    // -- The package form declares the rows it carries ----------------------
    const pack = packageSetup(3);
    assert.strictEqual(pack.rowsField.value, '3', 'The package form declares the member rows it renders.');
    assert.strictEqual(pack.counter.textContent, '3 members, 3 items', 'The package editor counts the members it carries.');

    pack.cards[2].include.value = '0';
    pack.fireMembers('change');
    assert.strictEqual(pack.counter.textContent, '2 members, 2 items', 'A row the operator did not include is not a member.');
    assert.strictEqual(pack.rowsField.value, '3', 'A row the operator left out is still a row the form carries.');

    pack.fireMembers('click', {target: pack.cards[1].removeButton});
    assert.strictEqual(pack.cards.length, 2, 'The removed member is gone from the form.');
    assert.strictEqual(pack.rowsField.value, '2', 'The count the form carries follows the rows it renders.');

    console.log('PASS: The catalogue editor previews the newest draft, reports what the server said, says when a preview fails, refuses a duplicate submission and declares the member rows its package form carries.');
})().catch(error => { console.error(error); process.exitCode = 1; });

