'use strict';
// Offline DOM contract: never opens the installed site or contacts the API.
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const path = require('path');
const keys = ['database', 'api', 'server-mode', 'modules', 'compatibility', 'overview', 'omniversal'];
function element(id, attributes = {}) {
    const classes = new Set();
    return { id, attributes, listeners: {}, focused: false,
        classList: { toggle(name, active) { if (active) classes.add(name); else classes.delete(name); } },
        getAttribute(name) { return this.attributes[name]; },
        setAttribute(name, value) { this.attributes[name] = value; },
        addEventListener(name, callback) { this.listeners[name] = callback; },
        focus() { this.focused = true; },
        scrollIntoView() { this.scrolled = true; }
    };
}
function fixture(hash = '') {
    const tabs = keys.map(key => element('', { 'data-tab-key': key, 'data-tab-target': 'pane-' + key }));
    const panes = keys.map(key => element('pane-' + key));
    const workspace = element('workspace');
    workspace.querySelectorAll = selector => selector.includes('tab-btn') ? tabs : panes;
    workspace.querySelector = () => tabs[1];
    const location = { href: 'https://fixture.invalid/admincp/?module=backend&tab=api&keep=1' + hash, hash };
    const history = { replaceState(state, title, url) { location.href = url; location.hash = new URL(url).hash; } };
    const document = { readyState: 'complete',
        querySelector: () => workspace,
        getElementById: id => panes.find(pane => pane.id === id)
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../admincp/js/backend.js'), 'utf8'), {
        document, window: { location, history }, URL, setTimeout: callback => callback()
    });
    return { tabs, panes, workspace, location };
}
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
let f = fixture();
check(f.tabs[1].attributes['aria-selected'] === 'true', 'Server-selected API tab stays active');
check(f.tabs[0].attributes.tabindex === '-1' && f.tabs[1].attributes.tabindex === '0', 'Roving tab focus');
check(f.tabs.every((tab, index) => tab.attributes['aria-controls'] === f.panes[index].id && f.panes[index].attributes['aria-labelledby'] === tab.id), 'Tabs and panels are associated');
let prevented = false;
f.tabs[3].listeners.click({ preventDefault() { prevented = true; } });
check(prevented && f.tabs[3].attributes['aria-selected'] === 'true', 'Click switches tabs');
check(new URL(f.location.href).searchParams.get('tab') === 'modules' && new URL(f.location.href).searchParams.get('keep') === '1', 'URL persists tab and retains other parameters');
prevented = false;
f.tabs[0].listeners.click({ ctrlKey: true, preventDefault() { prevented = true; } });
check(!prevented && f.tabs[3].attributes['aria-selected'] === 'true', 'Modified clicks retain normal link behavior');
for (const [index, key, expected] of [[3, 'ArrowRight', 4], [6, 'ArrowRight', 0], [0, 'ArrowLeft', 6], [4, 'Home', 0], [0, 'End', 6]]) {
    f.tabs[index].listeners.keydown({ key, preventDefault() {} });
    check(f.tabs[expected].attributes['aria-selected'] === 'true' && f.tabs[expected].focused, key + ' navigates tabs');
}
f = fixture('#server-mode-settings');
check(f.tabs[2].attributes['aria-selected'] === 'true', 'Existing Server Mode deep links work');
f = fixture('#compatibility');
check(f.tabs[4].attributes['aria-selected'] === 'true', 'Legacy tab hashes work');
f = fixture('#overview');
check(f.tabs[5].attributes['aria-selected'] === 'true', 'SDK overview deep link works');
f = fixture('#omniversal');
check(f.tabs[6].attributes['aria-selected'] === 'true', 'Omniversal landing deep link works');
const details = { open: false, parentElement: { closest() { return null; } } };
f.workspace.listeners.invalid({ target: { closest(selector) { return selector === 'details' ? details : f.panes[1]; } } });
check(details.open && f.tabs[1].attributes['aria-selected'] === 'true', 'Invalid advanced controls expand and reveal their pane');
console.log('PASS: ' + checks + ' Backend API navigation checks. Offline synthetic DOM only.');