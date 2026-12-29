'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../admincp/js/vipshop-orders.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function fixture(dataTables) {
    const events = {};
    const fields = [];
    const categories = ['all', 'paid', 'pending', 'refunded'];
    const links = categories.map(category => ({
        dataset: {orderFilter: category}, attributes: {}, handlers: {},
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        addEventListener(name, handler) { this.handlers[name] = handler; }
    }));
    const rows = ['paid', 'pending', 'all'].map(category => {
        const field = {value: 'pending'}; fields.push(field);
        return {dataset: {orderCategory: category}, hidden: category !== 'pending', querySelectorAll: () => [field]};
    });
    const table = {querySelectorAll: () => rows};
    const navigation = {dataset: {orderCategory: 'pending'}, querySelectorAll: () => links};
    const wrapper = {hidden: false};
    const label = {textContent: ''};
    const empty = {hidden: true, querySelector: () => label};
    const descriptions = categories.map(category => ({dataset: {orderDescription: category}, hidden: category !== 'pending'}));
    const panel = {
        querySelector: selector => ({'[data-order-categories]': navigation, '#zero_config': table, '[data-order-table]': wrapper, '[data-order-empty]': empty}[selector]),
        querySelectorAll: () => descriptions
    };
    const api = {pages: [], draws: 0, adjustments: 0, search: 'Fixture',
        page(value) { this.pages.push(value); return this; },
        draw() { this.draws++; return this; },
        columns: {adjust() { api.adjustments++; return api; }}
    };
    let initialized = false;
    const jq = () => ({DataTable: () => api});
    jq.fn = {dataTable: {ext: {search: []}, isDataTable: () => initialized}};
    const window = {
        location: {href: 'https://fixture.invalid/admincp/?module=vipshop&vipshop_tab=orders&order_category=pending'},
        history: {calls: 0, pushState(state, title, url) { this.calls++; window.location.href = String(url); }},
        addEventListener(name, handler) { events[name] = handler; },
        jQuery: dataTables ? jq : undefined
    };
    vm.runInNewContext(source, {document: {querySelector: () => panel}, window, URL});
    const click = (category, extra = {}) => {
        const event = {button: 0, prevented: false, preventDefault() { this.prevented = true; }, ...extra};
        links.find(link => link.dataset.orderFilter === category).handlers.click(event);
        return event;
    };
    return {links, rows, table, fields, wrapper, empty, label, descriptions, api, jq, window, events, click, initialize: () => { initialized = true; }};
}
const f = fixture(true);
check(f.jq.fn.dataTable.ext.search.length === 1, 'Category predicate registers before shared DataTables initialization.');
check(f.rows.every(row => !row.hidden), 'Native row hiding is cleared before DataTables controls pagination.');
const predicate = f.jq.fn.dataTable.ext.search[0];
const settings = {nTable: f.table, aoData: f.rows.map(row => ({nTr: row}))};
check(!predicate(settings, [], 0) && predicate(settings, [], 1), 'Initial URL category filters the first DataTables draw.');
check(predicate({nTable: {}}, [], 0), 'Unrelated AdminCP tables are never filtered.');
f.initialize();
check(f.click('paid').prevented, 'Normal category clicks prevent page navigation.');
check(predicate(settings, [], 0) && !predicate(settings, [], 1), 'Paid switches the active DataTables predicate.');
check(f.api.pages[0] === 'first' && f.api.draws === 1 && f.api.adjustments === 1, 'Switching resets pagination, redraws and adjusts columns.');
check(f.api.search === 'Fixture', 'Category switching preserves the existing text search.');
check(f.fields.every(field => field.value === 'paid'), 'All retained action forms use the current category, including detached page rows.');
check(f.window.location.href.includes('order_category=paid') && f.window.history.calls === 1, 'Selected category updates the URL without requesting a page.');
check(f.links.filter(link => link.attributes['aria-current'] === 'page').length === 1, 'Exactly one category is announced as selected.');
check(f.descriptions.filter(description => !description.hidden)[0].dataset.orderDescription === 'paid', 'Visible category description follows selection.');
f.click('refunded');
check(!f.empty.hidden && f.wrapper.hidden && f.label.textContent === 'No refunded orders', 'Empty categories show their empty state.');
f.click('all');
check(f.empty.hidden && !f.wrapper.hidden && f.rows.every((row, index) => predicate(settings, [], index)), 'All restores every status and the table after an empty category.');
const draws = f.api.draws;
check(!f.click('pending', {ctrlKey: true}).prevented && f.api.draws === draws, 'Modified clicks preserve normal open-in-new-tab behavior.');
f.window.location.href = 'https://fixture.invalid/admincp/?module=vipshop&vipshop_tab=orders&order_category=pending';
const pushes = f.window.history.calls;
f.events.popstate();
check(predicate(settings, [], 1) && !predicate(settings, [], 0) && f.window.history.calls === pushes, 'Back/forward restores categories without adding history entries.');
f.window.location.href = 'https://fixture.invalid/admincp/?order_category=invalid'; f.events.popstate();
check(f.rows.every((row, index) => predicate(settings, [], index)), 'Invalid history categories fall back to All.');
const plain = fixture(false);
check(plain.click('paid').prevented && !plain.rows[0].hidden && plain.rows[1].hidden && plain.rows[2].hidden, 'Switching also works if DataTables is unavailable.');
plain.click('all');
check(plain.rows.every(row => !row.hidden), 'Plain-table fallback restores all rows.');
console.log(`PASS: ${checks} instant VIP Store category checks. Isolated DOM and DataTables fixtures.`);
