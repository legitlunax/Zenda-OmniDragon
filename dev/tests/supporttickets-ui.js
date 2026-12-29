'use strict';
// DOM simulation: run with Node.js. Does not send requests to the website.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
let root, requests = [], mode = 'ok', resolvePending, focused, checks = 0, confirmationAccepted = true;
const handlers = {}, windows = {}, scrolls = [], anchorScrolls = [], control = { disabled: false, isConnected: true };
function makeRoot() {
    return {
        dataset: { base: 'http://localhost/usercp/supporttickets' }, status: null,
        querySelectorAll: () => [control],
        querySelector(selector) { return selector === '.st-feedback' ? this.status : null; },
        prepend(node) { this.status = node; }, replaceWith(next) { root = next; },
        setAttribute() {}, removeAttribute() {}, focus(options) { focused = options; }
    };
}
root = makeRoot();
const location = { href: 'http://localhost/usercp/supporttickets', assign(url) { this.href = url; }, reload() { throw new Error('Unexpected reload'); } };
const history = { state: null, replaceState(state, unused, url) { this.state = state; location.href = url; }, pushState(state, unused, url) { this.state = state; location.href = url; } };
const fetch = async (url, options) => {
    requests.push({ url, options });
    if (mode === 'fail') throw new Error('Offline');
    if (mode === 'pending') await new Promise(resolve => { resolvePending = resolve; });
    return { ok: true, url: options.method === 'POST' ? 'http://localhost/usercp/supporttickets/action/view/ticket/7/' : url, text: async () => 'panel' };
};
const document = { getElementById: id => id === 'admin' ? { scrollIntoView(options) { anchorScrolls.push(options); } } : root, createElement: () => ({ setAttribute() {} }), addEventListener: (name, fn) => { handlers[name] = fn; } };
const window = { fetch, DOMParser: true, scrollX: 0, scrollY: 900, confirm() { return confirmationAccepted; }, scrollTo(x, y) { scrolls.push([x, y]); }, addEventListener: (name, fn) => { windows[name] = fn; } };
const context = { window, document, location, history, fetch, URL, requestAnimationFrame: fn => fn(),
    FormData: class { constructor(form) { this.values = Object.assign({}, form.values); } append(key, value) { this.values[key] = value; } forEach(fn) { Object.entries(this.values).forEach(([key, value]) => fn(value, key)); } },
    DOMParser: class { parseFromString() { return { getElementById: () => makeRoot() }; } }
};
vm.runInNewContext(fs.readFileSync(require('path').join(__dirname, '../../templates/default/js/supporttickets.js'), 'utf8'), context);
const tick = () => new Promise(resolve => setImmediate(resolve));
function check(value, label) { assert(value, label); checks++; console.log('OK: ' + label); }
function submit(name, cancelled = false, confirmation = null) {
    const button = { name, value: '1' };
    const target = { method: 'post', values: { csrf_token: 'token', ticket: '7', reply: 'Hello' }, action: 'http://localhost/usercp/supporttickets', closest: () => root, reportValidity: () => true, querySelector: () => button, getAttribute: name => name === 'data-support-confirm' ? confirmation : null };
    handlers.submit({ target, submitter: button, defaultPrevented: cancelled, preventDefault() {} });
}
function click(url, extra = {}, anchor = null) { let prevented = false; handlers.click(Object.assign({ button: 0, target: { closest: () => ({ href: url, target: '', hasAttribute: () => false, getAttribute: name => name === 'data-support-anchor' ? anchor : null }) }, preventDefault() { prevented = true; } }, extra)); return prevented; }
(async function () {
    check(click('http://localhost/usercp/supporttickets/action/new/'), 'Create-ticket link uses partial navigation'); await tick();
    check(scrolls[0][1] === 900 && focused.preventScroll, 'Scroll preserved and focus does not jump');
    check(click('http://localhost/usercp/supporttickets?status=open#admin'), 'Admin filters use partial navigation'); await tick();
    check(location.href.endsWith('#admin') && scrolls.at(-1)[1] === 900, 'Admin filter hash does not move the viewport');
    check(click('http://localhost/usercp/supporttickets?m=admin#admin', {}, 'admin'), 'Team inbox shortcut uses partial navigation'); await tick();
    check(anchorScrolls.length === 1 && anchorScrolls[0].block === 'start', 'Explicit team inbox shortcut reveals the staff inbox');
    check(!click('http://localhost/usercp/myaccount'), 'Other modules retain normal navigation');
    check(!click('http://localhost/usercp/supporttickets/action/new/', { ctrlKey: true }), 'New-tab clicks work normally');
    const beforeCancel = requests.length;
    submit('submit_admin_delete', true); await tick();
    check(requests.length === beforeCancel, 'Cancelled deletion never sends a request');
    confirmationAccepted = false; submit('submit_admin_delete', false, 'Delete ticket?'); await tick();
    check(requests.length === beforeCancel, 'Declining the external delete confirmation never sends a request');
    confirmationAccepted = true; submit('submit_admin_delete', false, 'Delete ticket?'); await tick();
    check(requests.length === beforeCancel + 1, 'Accepting the external delete confirmation sends one protected request');
    for (const name of ['submit_ticket','submit_reply','submit_admin_reply','submit_admin_status','submit_admin_delete']) {
        submit(name); await tick(); const sent = requests.at(-1);
        check(sent.options.body.values[name] === '1' && sent.options.body.values.csrf_token === 'token', 'POST preserves clicked button and CSRF: ' + name);
    }
    check(location.href.endsWith('/ticket/7/'), 'POST follows the server GET destination');
    mode = 'pending'; const beforeDouble = requests.length; submit('submit_reply'); submit('submit_reply');
    check(requests.length === beforeDouble + 1, 'Double submission prevented'); resolvePending(); await tick();
    mode = 'fail'; const beforeFailure = requests.length; submit('submit_reply'); await tick();
    check(requests.length === beforeFailure + 1 && root.status.textContent.includes('Refresh before submitting again'), 'Uncertain POST is reported without retry');
    check(!control.disabled, 'Failed request restores controls');
    mode = 'ok'; windows.popstate({ state: { supportScroll: { x: 0, y: 650 } } }); await tick();
    check(scrolls.at(-1)[1] === 650, 'Back/forward restores saved scroll');
    console.log(checks + ' support interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
