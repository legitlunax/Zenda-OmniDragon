'use strict';
// Source-only DOM/transport fixtures. No browser, installed bootstrap or account request.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/auth-session.js'), 'utf8');
let checks = 0;
function check(value, message) { assert.ok(value, message); checks++; }
const fresh = 'b'.repeat(64);
function fixture(options = {}) {
    const handlers = {}, attributes = {}, token = { value: 'a'.repeat(64) }, alerts = [], timers = new Map(), requests = [], posts = [];
    let calls = 0;
    const form = {
        dataset: { authSessionUrl: options.url || '/api/v1/session', authSessionError: 'Reload your secure session.' },
        querySelector(selector) { return selector.includes('csrf_token') ? token : button; },
        querySelectorAll() { return [button, disabledButton]; },
        addEventListener(name, fn) { handlers[name] = fn; },
        setAttribute(name, value) { attributes[name] = value; }, removeAttribute(name) { delete attributes[name]; },
        appendChild(node) { alerts.push(node); },
        requestSubmit(submitter) { submit(submitter); posts.push({ token: token.value, submitter }); }
    };
    const button = { disabled: false, form }, disabledButton = { disabled: true, form };
    const document = { querySelectorAll() { return [form]; }, createElement() { return { hidden: false, setAttribute(name, value) { this[name] = value; } }; } };
    const fetch = async (url, init) => {
        requests.push({ url, init }); calls++;
        if (options.fetch) return options.fetch(url, init, calls);
        return { ok: options.ok !== false, json: async () => options.payload || { data: { csrf_token: fresh } } };
    };
    const window = { fetch: options.noFetch ? null : fetch, AbortController,
        location: { href: 'https://fixture.test/login/', origin: 'https://fixture.test' },
        setTimeout(fn) { timers.set(1, fn); return 1; }, clearTimeout(id) { timers.delete(id); } };
    if (options.noRequestSubmit) delete form.requestSubmit;
    vm.runInNewContext(source, { window, document, fetch, AbortController, URL });
    function submit(submitter = button) { const event = { submitter, prevented: false, preventDefault() { this.prevented = true; } }; const result = handlers.submit ? handlers.submit(event) : undefined; return { event, result }; }
    return { form, token, button, disabledButton, requests, posts, alerts, timers, attributes, submit };
}
(async function () {
    const normal = fixture(); const action = normal.submit();
    check(action.event.prevented && normal.button.disabled && normal.attributes['aria-busy'] === 'true', 'Native POST waits while the current token is retrieved.');
    await action.result;
    check(normal.posts.length === 1 && normal.posts[0].token === fresh && normal.posts[0].submitter === normal.button, 'Refresh sends exactly one native POST with the named login/registration submitter.');
    const request = normal.requests[0];
    check(request.url === 'https://fixture.test/api/v1/session' && request.init.credentials === 'same-origin' && request.init.cache === 'no-store' && request.init.redirect === 'error', 'Token retrieval stays on the current host and bypasses cached responses.');
    check(!('body' in request.init) && !request.url.includes('password'), 'Token retrieval sends no credentials from the form.');
    check(!normal.button.disabled && normal.disabledButton.disabled && !normal.attributes['aria-busy'] && normal.timers.size === 0, 'The original button states and busy/timeout state are restored.');
    normal.token.value = 'c'.repeat(64); await normal.submit(null).result;
    check(normal.posts.length === 2 && normal.posts[1].token === fresh && normal.posts[1].submitter === normal.button, 'A history-restored form refreshes again and preserves Enter-key submission.');
    const nested = fixture({ url: '/realm/api/v1/session' }); await nested.submit().result;
    check(nested.requests[0].url === 'https://fixture.test/realm/api/v1/session', 'Subfolder installations retain their endpoint path.');
    let release; const double = fixture({ fetch: () => new Promise(resolve => { release = resolve; }) });
    const first = double.submit(); const second = double.submit(); await second.result;
    check(double.requests.length === 1 && double.posts.length === 0 && second.event.prevented, 'Repeated clicks cannot launch duplicate refreshes or account submissions.');
    release({ ok: true, json: async () => ({ data: { csrf_token: fresh } }) }); await first.result;
    check(double.posts.length === 1, 'A pending double-click ends in only one protected POST.');
    for (const options of [{ ok: false }, { payload: { data: { csrf_token: 'wrong' } } }, { payload: { data: { csrf_token: [fresh] } } }, { fetch: async () => { throw new Error('offline'); } }]) {
        const bad = fixture(options); await bad.submit().result;
        check(bad.posts.length === 0 && bad.alerts.length === 1 && bad.alerts[0].role === 'alert' && bad.alerts[0].textContent === bad.form.dataset.authSessionError && !bad.button.disabled, 'Failed or malformed refresh prevents submission and shows a recoverable message.');
    }
    let attempt = 0; const retry = fixture({ fetch: async () => (++attempt === 1 ? { ok: false } : { ok: true, json: async () => ({ data: { csrf_token: fresh } }) }) });
    await retry.submit().result; await retry.submit().result;
    check(retry.posts.length === 1 && retry.alerts[0].hidden, 'A successful retry clears the earlier error without reloading or resending passwords.');
    const timeout = fixture({ fetch: (url, init) => new Promise((resolve, reject) => init.signal.addEventListener('abort', () => reject(new Error('timeout')))) });
    const waiting = timeout.submit(); timeout.timers.get(1)(); await waiting.result;
    check(timeout.posts.length === 0 && !timeout.button.disabled && timeout.alerts.length === 1, 'A stuck refresh times out and returns control to the user.');
    const external = fixture({ url: 'https://other.test/api/v1/session' }); await external.submit().result;
    check(external.requests.length === 0, 'A cross-origin endpoint cannot receive the session refresh.');
    for (const options of [{ noFetch: true }, { noRequestSubmit: true }]) {
        const legacy = fixture(options); const event = legacy.submit();
        check(!event.event.prevented && legacy.requests.length === 0, 'Unsupported browsers keep native server-validated form submission.');
    }
    console.log(`PASS: ${checks} isolated authentication token-refresh checks.`);
}()).catch(error => { console.error(error); process.exitCode = 1; });
