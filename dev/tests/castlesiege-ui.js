'use strict';
// No browser, CMS bootstrap, SQL or network: the production clock runs on synthetic DOM/timers.
const fs = require('fs'), path = require('path'), vm = require('vm');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/castlesiege.js'), 'utf8');
let checks = 0;
function check(value, label) { if (!value) throw new Error(label); ++checks; }
function fixture(seconds = 120) {
    let now = 0, serial = 0;
    const timers = new Map(), listeners = {};
    const clock = { dataset: { siegeDeadline: String(1000 + seconds), siegeNow: '1000', siegeFinished: 'Waiting' }, textContent: '' };
    const document = { hidden: false, querySelector: () => null, querySelectorAll: () => [clock], addEventListener: (name, fn) => { (listeners[name] ||= []).push(fn); } };
    const window = { addEventListener: (name, fn) => { (listeners[name] ||= []).push(fn); } };
    vm.runInNewContext(source, { document, window, Date: { now: () => now }, Number, String, Math, Array,
        setInterval: fn => { const id = ++serial; timers.set(id, fn); return id; }, clearInterval: id => timers.delete(id) });
    return { clock, timers, document, elapse: ms => { now += ms; Array.from(timers.values()).forEach(fn => fn()); }, emit: name => (listeners[name] || []).forEach(fn => fn()) };
}
const f = fixture();
check(f.clock.textContent === '00:00:02:00' && f.timers.size === 1, 'Server-relative countdown initializes once');
f.elapse(30000);check(f.clock.textContent === '00:00:01:30', 'Countdown subtracts elapsed real time');
f.document.hidden = true;f.emit('visibilitychange');check(f.timers.size === 0, 'Hidden tab releases the timer');
f.elapse(50000);f.document.hidden = false;f.emit('visibilitychange');check(f.clock.textContent === '00:00:00:40' && f.timers.size === 1, 'Resume accounts for background time without duplicate intervals');
f.emit('pagehide');check(f.timers.size === 0, 'Page cache suspension stops countdown');f.emit('pageshow');check(f.timers.size === 1, 'Restoring a page starts one active clock');
f.elapse(40000);check(f.clock.textContent === 'Waiting' && f.timers.size === 0, 'Expired clock stops and waits for actual event update');
const malformed = fixture(NaN);check(malformed.clock.textContent === 'Waiting' && malformed.timers.size === 0, 'Invalid server timestamps never create an endless clock');


// Refresh tests inject all fetch responses; nothing can access HTTP or CMS bootstrap.
function refreshFixture(seconds = 120) {
    let now = 0, serial = 0, owner = 'Original', clock = { dataset: { siegeDeadline: String(1000 + seconds), siegeNow: '1000' }, textContent: '' };
    const timers = new Map(), listeners = {}, calls = [];
    let response = { ok: true, redirected: false, text: async () => 'valid' }, deferred = null;
    const nextClock = () => ({ dataset: { siegeDeadline: '10000', siegeNow: String(1000 + now / 1000) }, textContent: '' });
    const dashboard = { contains: element => element === 'focused', querySelectorAll: () => [clock], replaceChildren: replacement => { clock = replacement; owner = 'Updated'; } };
    const document = { hidden: false, activeElement: null, querySelectorAll: () => [clock], querySelector: () => dashboard,
        addEventListener: (name, fn) => { (listeners[name] ||= []).push(fn); } };
    const window = { location: { href: 'https://fixture.invalid/rankings/castlesiege/?siege_page=2', protocol: 'https:' },
        addEventListener: (name, fn) => { (listeners[name] ||= []).push(fn); },
        fetch: (url, options) => { calls.push({ url, options }); return deferred ? new Promise(resolve => { deferred.resolve = resolve; }) : Promise.resolve(response); } };
    class DOMParser { parseFromString(body) { return { querySelectorAll: () => body === 'valid' ? [{ childNodes: [nextClock()], querySelector: () => true }] : [] }; } }
    function addTimer(fn, delay, repeat) { const id = ++serial; timers.set(id, { fn, delay, at: now + delay, repeat }); return id; }
    vm.runInNewContext(source, { document, window, Date: { now: () => now }, Number, String, Math, Array, Error, AbortController, DOMParser,
        setTimeout: (fn, delay) => addTimer(fn, delay, false), clearTimeout: id => timers.delete(id),
        setInterval: (fn, delay) => addTimer(fn, delay, true), clearInterval: id => timers.delete(id) });
    return { document, timers, calls, clock: () => clock, owner: () => owner,
        tick: ms => { now += ms; for (const [id, timer] of Array.from(timers)) { if (!timers.has(id) || timer.at > now) continue; if (timer.repeat) timer.at = now + timer.delay; else timers.delete(id); timer.fn(); } },
        emit: name => (listeners[name] || []).forEach(fn => fn()), response: value => { response = value; },
        defer: () => { deferred = {}; }, resolve: () => { deferred.resolve(response); deferred = null; } };
}
async function settle() { for (let step = 0; step < 8; ++step) await Promise.resolve(); }
(async () => {
    const r = refreshFixture();
    check(r.calls.length === 0, 'Page load reuses rendered native data until the polling interval');
    r.emit('pageshow');r.tick(0);await settle();check(r.calls.length === 0,'Initial pageshow does not duplicate the already rendered server request');
    r.tick(60000); await settle();
    check(r.calls.length === 1 && r.owner() === 'Updated', 'Minute refresh replaces the public dashboard using a synthetic response');
    check(r.calls[0].url.endsWith('?siege_page=2') && r.calls[0].options.method === 'GET' && r.calls[0].options.credentials === 'same-origin' && r.calls[0].options.cache === 'no-store', 'Read-only refresh preserves route, history page and session with no cached result');
    check(r.clock().textContent === '00:02:29:00', 'Refreshed countdown uses the new native server clock');
    r.document.activeElement = 'focused';r.tick(60000);await settle();check(r.calls.length === 1, 'Refresh preserves keyboard focus within the dashboard');
    r.document.activeElement = null;r.response({ ok: false, redirected: false });r.tick(60000);await settle();
    check(r.owner() === 'Updated' && Array.from(r.timers.values()).some(timer => !timer.repeat && timer.delay === 120000), 'Backend failure retains last good data and backs off polling');
    r.response({ ok: true, redirected: false, text: async () => 'unexpected' });r.tick(120000);await settle();
    check(r.owner() === 'Updated' && Array.from(r.timers.values()).some(timer => !timer.repeat && timer.delay === 240000), 'Unexpected HTML cannot replace the existing dashboard');
    r.response({ ok: true, redirected: true });r.tick(240000);await settle();
    check(Array.from(r.timers.values()).some(timer => !timer.repeat && timer.delay === 300000), 'Redirected responses are rejected and retry delay is bounded');
    r.response({ ok: true, redirected: false, text: async () => 'valid' });r.defer();r.tick(300000);await settle();
    const pending = r.calls[r.calls.length - 1].options.signal;r.document.hidden = true;r.emit('visibilitychange');
    check(pending.aborted && r.timers.size === 1, 'Hidden page aborts the in-flight request and releases polling/countdown timers');
    r.resolve();await settle();check(r.timers.size === 0, 'Aborted background response cannot restart hidden timers');
    const hiddenCalls = r.calls.length;r.tick(500000);await settle();check(r.calls.length === hiddenCalls, 'Hidden tabs do not poll');
    r.document.hidden = false;r.emit('visibilitychange');r.tick(0);await settle();
    check(r.calls.length === hiddenCalls + 1, 'Visible tab resumes with fresh server evidence');
    r.emit('pagehide');check(r.timers.size === 0, 'Page cache suspension releases every clock and refresh timer');
    r.emit('pageshow');r.tick(0);await settle();check(r.timers.size <= 2, 'Page restoration creates one poll and at most one countdown');
    const boundary = refreshFixture(1);boundary.tick(1000);boundary.tick(0);await settle();
    check(boundary.calls.length === 1, 'Countdown boundary requests actual new page data immediately');
    boundary.emit('pagehide');r.emit('pagehide');
    console.log('PASS: ' + checks + ' Castle Siege countdown and read-only refresh contracts. Synthetic DOM/fetch only.');
})().catch(error => { console.error(error); process.exitCode = 1; });
