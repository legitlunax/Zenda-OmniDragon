'use strict';
// Socket-free production-script interaction checks. No installed configuration or providers.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'native/public/assets/cms.js'), 'utf8');
const html = fs.readFileSync(path.join(root, 'native/views/control-center.php'), 'utf8');
let checks = 0;
const check = (value, message) => { assert.ok(value, message); checks++; };
const settle = async () => { for (let i = 0; i < 20; i++) await new Promise(resolve => setImmediate(resolve)); };
async function fixture(hash = '', enabled = true, failures = []) {
    const elements = new Map();
    for (const match of html.matchAll(/id="([^"]+)"/g)) {
        elements.set(match[1], { hidden: false, disabled: false, value: '', textContent: '', dataset: {},
            listeners: {}, focus() { this.focused = true; },
            addEventListener(type, callback) { this.listeners[type] = callback; },
            querySelectorAll() { return []; }, elements: { namedItem() { return {}; } } });
    }
    const requests = [], replacements = [], windowListeners = [];
    const context = { URLSearchParams, AbortController, setTimeout, clearTimeout,
        window: { addEventListener(type, callback) { windowListeners[type] = callback; } },
        location: { hash, pathname: '/', search: '' }, history: { replaceState(...args) { replacements.push(args[2]); context.location.hash = ''; } },
        document: { getElementById(id) { assert.ok(elements.has(id), id); return elements.get(id); }, querySelectorAll() { return []; } },
        fetch: async (url, options) => {
            requests.push({ url, ...options, data: options.body ? JSON.parse(options.body) : undefined });
            if (url.endsWith('/session')) return { ok: true, json: async () => ({ data: { csrf_token: 'initial', user: null } }) };
            if (url.endsWith('/recovery/options')) return { ok: true, json: async () => ({ data: { enabled } }) };
            const failure = failures.shift();
            if (failure) return { ok: false, status: failure, json: async () => ({ error: { message: 'Recovery refused.' } }) };
            return { ok: true, json: async () => ({ data: { message: url.endsWith('/request') ? 'If the address matches an account, a recovery link will be sent.' : 'Password updated. Sign in with your new password.', csrf_token: 'rotated' } }) };
        } };
    vm.runInNewContext(source, context);
    await settle();
    return { elements, requests, replacements, async navigate(fragment) {
        context.location.hash = fragment; windowListeners.hashchange(); await settle();
    }, async event(id, type = 'click') {
        elements.get(id).listeners[type]({ preventDefault() {} }); await settle();
    } };
}
(async () => {
    const token = 'R' + 'a'.repeat(32);
    let f = await fixture();
    check(!f.elements.get('open-recovery').hidden, 'Enabled recovery is discoverable.');
    await f.event('open-recovery');
    check(!f.elements.get('recovery-panel').hidden && f.elements.get('login-panel').hidden, 'Request form replaces login.');
    f.elements.get('recovery-email').value = 'owner@example.test';
    await f.event('recovery-request-form', 'submit');
    check(f.requests.at(-1).data.email === 'owner@example.test' && f.requests.at(-1).headers['X-CSRF-Token'] === 'initial', 'Request uses existing CSRF API.');
    check(f.elements.get('recovery-email').value === '' && f.elements.get('status').textContent.startsWith('If the address'), 'Email clears and response stays generic.');
    await f.event('cancel-recovery');
    check(f.elements.get('recovery-panel').hidden && !f.elements.get('login-panel').hidden, 'Cancel restores session-aware login.');
    await f.navigate('#recover=7&token=' + token);
    check(!f.elements.get('recovery-complete-form').hidden && f.replacements.at(-1) === '/', 'Same-document recovery navigation opens reset and scrubs the fragment.');
    f = await fixture('#recover=7&token=' + token);
    check(f.replacements[0] === '/', 'Secret fragment is removed from browser history.');
    check(!f.elements.get('recovery-complete-form').hidden && f.elements.get('recovery-request-form').hidden, 'Valid link shows password form.');
    check(f.requests.length === 2 && f.requests.every(r => !r.url.includes(token)), 'Opening a link never submits a reset or sends credentials in URLs.');
    f.elements.get('recovery-password').value = 'Updated9';
    f.elements.get('recovery-confirmation').value = 'Updated9';
    await f.event('recovery-complete-form', 'submit');
    check(f.requests.at(-1).data.token === token && f.requests.at(-1).data.user_id === '7', 'Explicit submit passes exact link credentials.');
    check(f.elements.get('recovery-password').value === '' && f.elements.get('recovery-confirmation').value === '', 'Password fields clear after submission.');
    check(f.elements.get('recovery-panel').hidden && !f.elements.get('login-panel').hidden && f.elements.get('username').focused, 'Success returns to login without authentication.');
    await f.event('open-recovery');
    f.elements.get('recovery-email').value = 'owner@example.test';
    await f.event('recovery-request-form', 'submit');
    check(f.requests.at(-1).headers['X-CSRF-Token'] === 'rotated', 'Next mutation uses rotated CSRF.');
    for (const hash of ['#recover=7&token=bad', '#recover=7&recover=8&token=' + token, '#recover=7&token=' + token + '%0A']) {
        f = await fixture(hash);
        check(f.replacements.length === 1 && f.elements.get('recovery-panel').hidden && f.elements.get('status').dataset.error === 'true', 'Malformed/duplicate link is removed and refused.');
    }
    f = await fixture('#recover=7&token=' + token, false);
    check(f.elements.get('open-recovery').hidden && f.elements.get('recovery-panel').hidden && f.requests.length === 2, 'Disabled recovery never exposes reset or mutates.');
    for (const failure of [400, 419, 429, 503]) {
        f = await fixture('#recover=7&token=' + token, true, [failure]);
        f.elements.get('recovery-password').value = 'Updated9';
        f.elements.get('recovery-confirmation').value = 'Updated9';
        await f.event('recovery-complete-form', 'submit');
        check(f.requests.filter(r => r.url.endsWith('/complete')).length === 1 && f.elements.get('status').dataset.error === 'true', 'Rejected reset is visible and never automatically retried.');
        check(f.elements.get('recovery-password').value === '' && !f.elements.get('recovery-panel').hidden, 'Failure clears password and preserves explicit retry form.');
    }
    console.log(`PASS: ${checks} native recovery UI checks (socket-free).`);
})().catch(error => { console.error(error); process.exitCode = 1; });