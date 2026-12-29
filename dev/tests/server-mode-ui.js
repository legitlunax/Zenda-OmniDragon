'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../admincp/js/server-mode.js'), 'utf8');
let checks = 0;
function check(condition, label) { assert.ok(condition, label); checks++; }
function fixture() {
    const handlers = {}, editorHandlers = {}, searchHandlers = {}, byId = {};
    const checkButton = {disabled: false}, activateButton = {disabled: false};
    const note = {textContent: ''}, count = {textContent: ''}, empty = {hidden: true};
    const search = {value: '', addEventListener: (type, callback) => { searchHandlers[type] = callback; }};
    const fields = [], columns = [], tables = [];
    function field(id, label, defaultValue, value) {
        const indicator = {hidden: true}, classes = new Set();
        const box = {hidden: false, textContent: label + ' ' + id,
            classList: {toggle(name, enabled) { enabled ? classes.add(name) : classes.delete(name); }},
            querySelector(selector) { return selector === 'input' ? input : indicator; }};
        const input = {id, value, getAttribute: () => defaultValue, closest: () => box,
            dispatchEvent(event) { editorHandlers[event.type]({target: input}); }};
        box.input = input; box.indicator = indicator; box.classes = classes; byId[id] = input; fields.push(box); return box;
    }
    tables.push(field('account-table', 'Table name', 'MEMB_INFO', 'MEMB_INFO'));
    columns.push(field('username', 'Username', 'memb___id', 'account_name'), field('password', 'Password column', 'memb__pwd', 'memb__pwd'));
    tables.push(field('guild-table', 'Table name', 'Guild', 'Guild'));
    columns.push(field('guild-name', 'Guild name', 'G_Name', 'G_Name'));
    const groups = [
        {hidden: false, open: true, title: 'Accounts _TBL_MI_', table: tables[0], fields: columns.slice(0,2)},
        {hidden: false, open: false, title: 'Guilds _TBL_GUILD_', table: tables[1], fields: columns.slice(2)}
    ];
    groups.forEach(group => {
        group.querySelector = selector => selector === 'summary' ? {textContent: group.title} : group.table;
        group.querySelectorAll = () => group.fields;
    });
    const editor = {
        querySelectorAll: () => fields.map(box => box.input),
        addEventListener: (type, callback) => { editorHandlers[type] = callback; }
    };
    const workspace = {
        querySelector: selector => ({'#server-mode-editor': editor, '#server-mode-search': search, '[data-server-match-count]': count, '[data-server-no-results]': empty, '.server-mode-save > span': note}[selector]),
        querySelectorAll: selector => selector === '[data-server-map-group]' ? groups : [checkButton, activateButton],
        addEventListener: (type, callback) => { handlers[type] = callback; }
    };
    vm.runInNewContext(source, {document: {getElementById: id => id === 'server-mode' ? workspace : byId[id]}, Event: function(type) { this.type = type; }});
    function typeSearch(value) { search.value = value; searchHandlers.input({target: search}); }
    function resetInput(id) { handlers.click({target: {closest(selector) { return selector === '[data-server-reset]' ? {getAttribute: () => id} : null; }}}); }
    function resetAll() { handlers.click({target: {closest(selector) { return selector === '[data-server-reset-all]' ? {} : null; }}}); }
    function submit(target) { let prevented = false; handlers.submit({target, preventDefault() { prevented = true; }}); return prevented; }
    return {groups, fields, columns, tables, byId, checkButton, activateButton, count, empty, note, search, editorHandlers, editor, typeSearch, resetInput, resetAll, submit};
}
const f = fixture();
check(f.fields[1].classes.has('is-customized') && !f.fields[1].indicator.hidden, 'Initial overridden column is visually identified.');
check(f.fields[0].indicator.hidden && f.count.textContent === '2 / 2 groups', 'Base mappings and group count render correctly at initialization.');
f.typeSearch('guild');
check(f.groups[0].hidden && !f.groups[1].hidden && f.groups[1].open, 'Table search hides unrelated groups and expands the result.');
check(!f.checkButton.disabled && !f.activateButton.disabled, 'Searching mappings does not mark the draft dirty.');
f.typeSearch('account_name');
check(!f.groups[0].hidden && f.groups[1].hidden && !f.columns[0].hidden && f.columns[1].hidden, 'Searching a custom column value shows its table and matching column.');
f.typeSearch('nonexistent-schema-field');
check(f.groups.every(group => group.hidden) && !f.empty.hidden && f.count.textContent === '0 / 2 groups', 'No matches display a clear empty state.');
f.typeSearch('');
check(f.groups.every(group => !group.hidden) && f.columns.every(column => !column.hidden) && f.empty.hidden, 'Clearing the search restores all mappings.');
f.byId.username.value = 'player_name'; f.editorHandlers.input({target: f.byId.username});
check(f.checkButton.disabled && f.activateButton.disabled && f.note.textContent.includes('Unsaved edits'), 'Editing blocks checking and activating stale saved data.');
check(f.submit({querySelector: () => f.checkButton}), 'Unsaved drafts block metadata-check submissions even if controls are reenabled.');
check(!f.submit(f.editor), 'Saving the edited draft remains available.');
check(!f.submit({querySelector: () => null}), 'Unrelated profile-creation forms remain available.');
f.resetInput('username');
check(f.byId.username.value === 'memb___id' && f.fields[1].indicator.hidden, 'Individual reset restores the base column and clears its override indicator.');
f.byId['account-table'].value = 'CustomAccounts'; f.editorHandlers.input({target: f.byId['account-table']});
f.resetAll();
check(f.fields.every(field => field.input.value === field.input.getAttribute('data-server-default')), 'Reset all restores both table and column defaults.');
check(f.fields.every(field => field.indicator.hidden) && f.checkButton.disabled, 'Resetting clears customized indicators and still requires saving the changed draft.');
vm.runInNewContext(source, {document: {getElementById: () => null}});
check(true, 'The script exits safely on AdminCP pages without Server Mode.');
console.log('PASS: ' + checks + ' Server Mode UI interaction checks.');
