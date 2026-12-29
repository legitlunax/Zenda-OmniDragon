'use strict';
// Production editor behavior with a synthetic DOM. No browser, HTTP or installed data.
const fs = require('fs'), vm = require('vm'), path = require('path'), assert = require('assert');
const script = fs.readFileSync(path.join(__dirname, '../../admincp/js/languages.js'), 'utf8');
let checks = 0;
function check(ok) { assert.ok(ok); checks++; }
const events = {}, windowEvents = {}, status = {textContent: ''};
function entry(value, reset) {
    const field = {value, dataset: {}}, row = {field, reset, dirty: false};
    row.querySelector = selector => selector === '[data-language-value]' ? field : reset;
    row.classList = {toggle(name, dirty) { row.dirty = dirty; }};
    return row;
}
const rows = [entry('こんにちは', {checked: false}), entry('नमस्ते', null)];
const form = {dataset: {}, querySelectorAll: () => rows, querySelector: () => status, addEventListener: (name, fn) => {events[name] = fn;}};
const sandbox = {document: {querySelector: () => form}, window: {addEventListener: (name, fn) => {windowEvents[name] = fn;}}};
vm.runInNewContext(script, sandbox);
check(form.dataset.dirty === '0' && rows.every(row => !row.dirty));
rows[0].field.value = 'こんばんは'; events.input();
check(form.dataset.dirty === '1' && rows[0].dirty && !rows[1].dirty);
check(status.textContent === '1 unsaved translation');
let warned = false; const warning = {preventDefault() {warned = true;}}; windowEvents.beforeunload(warning);
check(warned && warning.returnValue === '');
rows[1].field.value = 'स्वागत है'; events.input(); check(status.textContent === '2 unsaved translations');
rows[0].field.value = 'こんにちは'; rows[1].field.value = 'नमस्ते'; events.input();
check(form.dataset.dirty === '0' && rows.every(row => !row.dirty));
rows[0].reset.checked = true; events.change(); check(form.dataset.dirty === '1' && rows[0].dirty);
events.submit(); check(form.dataset.dirty === '0');
warned = false; windowEvents.beforeunload({preventDefault() {warned = true;}}); check(!warned);
vm.runInNewContext(script, {document: {querySelector: () => null}}); check(true);
console.log('PASS: ' + checks + ' language editor draft/reset/navigation checks. Synthetic DOM only.');
