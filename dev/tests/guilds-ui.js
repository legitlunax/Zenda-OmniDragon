'use strict';
// Interaction unit tests; no browser, server or external dependencies required.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
let root, requests = [], responseMode = 'ok', resolvePending, focused, checks = 0;
const handlers = {}, windows = {}, scrolls = [];
const control = { disabled: false, isConnected: true };
function makeRoot() {
    return {
        dataset: { base: 'http://localhost/usercp/guilds/', loading: 'Loading', error: 'Connection error', uncertain: 'Refresh before repeating' },
        status: null,
        querySelectorAll: selector => selector === '[data-module-tabs]' ? [] : [control],
        querySelector(selector) {
            if (selector === '.wg-chat-window' || selector === '#wg-message') return null;
            if (selector === '.wg-feedback') return this.status;
            if (selector === '.wg-alert,.wg-success') return null;
            return { focus: options => { focused = options; } };
        },
        prepend(node) { this.status = node; },
        replaceWith(next) { root = next; },
        setAttribute() {}, removeAttribute() {}
    };
}
root = makeRoot();
const location = { href: 'http://localhost/usercp/guilds/?tab=home', assign(url) { this.href = url; }, reload() { throw new Error('Unexpected page reload'); } };
const history = { state: null, replaceState(state, unused, url) { this.state = state; location.href = url; }, pushState(state, unused, url) { this.state = state; location.href = url; } };
const fetch = async (url, options) => {
    requests.push({ url, options });
    if (responseMode === 'fail') throw new Error('Offline');
    if (responseMode === 'pending') await new Promise(resolve => { resolvePending = resolve; });
    return { ok: true, url, text: async () => '<div id="wg-panel"></div>' };
};
const document = {
    getElementById: () => root,
    createElement: () => ({ setAttribute() {} }),
    addEventListener: (name, fn) => { handlers[name] = fn; }
};
const window = { fetch, DOMParser: true, scrollX: 0, scrollY: 850, setInterval() {}, scrollTo(x, y) { scrolls.push([x, y]); }, addEventListener: (name, fn) => { windows[name] = fn; } };
const context = { window, document, location, history, fetch, URL, requestAnimationFrame: fn => fn(),
    Map, Set,
    FormData: class { constructor(form) { this.values = form.values; } get(key) { return this.values[key]; } forEach(fn) { Object.entries(this.values).forEach(([key, value]) => fn(value, key)); } },
    DOMParser: class { parseFromString() { return { getElementById: () => makeRoot() }; } }
};
vm.runInNewContext(fs.readFileSync(require('path').join(__dirname, '../../templates/default/js/guilds.js'), 'utf8'), context);
const tick = () => new Promise(resolve => setImmediate(resolve));
function check(value, label) { assert(value, label); checks++; console.log('OK: ' + label); }
function form(method, values) { return { method, values, action: { name: 'action' }, getAttribute: () => 'http://localhost/usercp/guilds/', closest: () => root, reportValidity: () => true, hasAttribute: () => method === 'get' && !!values.character, querySelector: () => true }; }
function submit(target) { let prevented = false; handlers.submit({ target, preventDefault() { prevented = true; } }); return prevented; }
function click(url, extra = {}) { let prevented = false; handlers.click(Object.assign({ button: 0, target: { closest: selector => selector === '#wg-panel a[href]' ? { href: url, target: '' } : null }, preventDefault() { prevented = true; } }, extra)); return prevented; }
(async function () {
    const selector = form('get', { tab: 'home', character: 'NewHero' });
    submit(selector);
    await tick();
    check(requests.length === 1 && requests[0].url.includes('character=NewHero'), 'Choosing a character fetches immediately');
    check(scrolls[0][1] === 850 && focused.preventScroll, 'Partial refresh preserves scrolling and focuses without jumping');
    check(location.href.includes('character=NewHero'), 'Navigation updates the address bar');
    check(!click('http://localhost/profile/guild/req/testeGG/'), 'Public profile links retain normal browser navigation');
    check(!click('http://localhost/usercp/guilds/?tab=chat', { ctrlKey: true }), 'Modified clicks retain new-tab behavior');
    responseMode = 'pending';
    const post = form('post', { action: 'chat', csrf_token: 'token', character: 'NewHero', body: 'Hello' });
    submit(post); submit(post);
    check(requests.length === 2 && requests[1].options.body.values.csrf_token === 'token', 'POST carries CSRF and double submission is blocked');
    resolvePending(); await tick();
    check(!control.disabled, 'Controls become available after completion');
    responseMode = 'fail'; submit(post); await tick();
    check(requests.length === 3 && root.status.textContent === 'Refresh before repeating', 'Failed POST is not replayed and reports uncertain outcome');
    check(!control.disabled, 'Network failure restores controls');
    responseMode = 'ok'; windows.popstate(); await tick();
    check(requests.length === 4 && scrolls.at(-1)[1] === 850, 'Back/forward refreshes the panel without returning to page top');
    console.log(checks + ' interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
