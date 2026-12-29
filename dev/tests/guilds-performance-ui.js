'use strict';
// Live chat uses bounded DOM retention while preserving older messages during reading.
const fs = require('fs'), vm = require('vm'), assert = require('assert'), path = require('path');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/guilds.js'), 'utf8');
let checks = 0;
function check(ok, label) { assert(ok, label); checks++; console.log('OK: ' + label); }
function classes() {
    const values = new Set();
    return { contains: key => values.has(key), remove: key => values.delete(key), toggle(key, force) {
        const active = force === undefined ? !values.has(key) : force;
        if (active) values.add(key); else values.delete(key); return active;
    } };
}
function control() { return { hidden: true, setAttribute() {}, focus() {} }; }
function makeChat(first = 1, last = 30, historical = false) {
    const input = { value: '' }, status = { dataset: { live: 'Live', paused: 'Paused' }, textContent: '' };
    const minimize = control(), maximize = control(), jump = control();
    const history = { innerHTML: '<a>Earlier messages</a>', childNodes: [], replacements: 0, replaceChildren(...nodes) { this.childNodes = nodes; this.replacements++; } };
    let scroll = 0;
    const log = { nodes: [], listeners: [], clientHeight: 100, offsetTop: 0,
        get scrollHeight() { return this.nodes.length * 20; }, get scrollTop() { return scroll; },
        set scrollTop(value) { scroll = Math.max(0, Math.min(value, this.scrollHeight - this.clientHeight)); },
        addEventListener(name, fn) { this.listeners.push({ name, fn }); },
        querySelectorAll() { return this.nodes.slice(); }, querySelector() { return null; },
        append(node) { if (node.owner) node.remove(); node.owner = this; node.isConnected = true; this.nodes.push(node); }
    };
    for (let id = first; id <= last; id++) {
        log.append({ dataset: { messageId: String(id) }, offsetHeight: 20, isConnected: true,
            get offsetTop() { return this.owner.nodes.indexOf(this) * 20; },
            getBoundingClientRect() { return { top: this.offsetTop - this.owner.scrollTop }; },
            remove() { const i = this.owner.nodes.indexOf(this); if (i >= 0) this.owner.nodes.splice(i, 1); this.isConnected = false; this.owner = null; }
        });
    }
    const selectors = { '#wg-message': input, '#wg-chat-log': log, '.wg-chat-status': status, '.wg-chat-jump': jump,
        '[data-chat-control="minimize"]': minimize, '[data-chat-control="maximize"]': maximize, '#wg-chat-history': history };
    return { log, input, status, history, minimize, maximize, jump,
        dataset: { chatKey: 'fixture-guild:Hero', chatUrl: 'http://localhost/usercp/guilds/?tab=chat', history: String(historical) },
        classList: classes(), querySelector: selector => selectors[selector], querySelectorAll: () => [minimize, maximize, status] };
}
function fixture({ historical = false, chatPresent = true } = {}) {
    const chat = chatPresent ? makeChat(1, 30, historical) : null, handlers = {}, windows = {}, intervals = [], timeouts = new Map();
    let nextChat = makeChat(2, 31), requests = 0, parsed = 0, release, pending = false;
    const root = { dataset: { base: 'http://localhost/usercp/guilds/' }, querySelectorAll: () => [],
        querySelector: selector => selector === '.wg-chat-window' ? chat : null };
    const document = { hidden: false, getElementById: () => root, addEventListener(name, fn) { handlers[name] = fn; } };
    const fetch = async url => { requests++; if (pending) await new Promise(resolve => { release = resolve; }); return { ok: true, url, text: async () => '<chat>' }; };
    const window = { fetch, DOMParser: true, setInterval(fn, ms) { intervals.push({ fn, ms, active: true }); return intervals.length; },
        clearInterval(id) { intervals[id - 1].active = false; }, setTimeout(fn, ms) { const id = timeouts.size + 1; timeouts.set(id, { fn, ms }); return id; }, clearTimeout(id) { timeouts.delete(id); },
        addEventListener(name, fn) { windows[name] = fn; } };
    vm.runInNewContext(source, { window, document, fetch, URL, AbortController, requestAnimationFrame: fn => fn(),
        location: { href: 'http://localhost/usercp/guilds/?tab=chat' },
        DOMParser: class { parseFromString() { parsed++; return { querySelector: () => nextChat }; } } });
    return { chat, root, document, handlers, windows, intervals,
        get requests() { return requests; }, get parsed() { return parsed; },
        poll() { return intervals.findLast(timer => timer.active).fn(); },
        next(first, last) { nextChat = makeChat(first, last); },
        active() { return intervals.filter(timer => timer.active).length; },
        pending(value) { pending = value; }, release() { release(); },
        clickControl(key) { const button = { dataset: { chatControl: key }, closest: selector => selector === '#wg-panel' ? root : chat, setAttribute() {} };
            handlers.click({ target: { closest: selector => selector === '[data-chat-control]' ? button : null } }); },
        reinitialize() { const group = { dataset: { moduleTabs: 'fixture' } }, tab = { dataset: { moduleTab: 'chat' }, closest: selector => selector === '#wg-panel' ? root : group };
            handlers.click({ target: { closest: selector => selector === '[data-module-tab]' ? tab : null } }); }
    };
}
const flush = () => new Promise(resolve => setImmediate(resolve));
(async function () {
    const f = fixture();
    check(f.active() === 1 && f.requests === 0, 'Live chat starts one polling timer without an extra initial request');
    await f.poll();
    check(f.chat.log.nodes.length === 30 && f.chat.log.nodes[0].dataset.messageId === '2' && f.chat.log.nodes.at(-1).dataset.messageId === '31', 'Following live chat keeps only the latest server page of message nodes');
    check(f.chat.history.replacements === 0, 'Unchanged history navigation is not rebuilt during each poll');
    f.chat.log.scrollTop = 0; f.next(3, 32); await f.poll();
    check(f.chat.log.nodes.length === 31 && f.chat.log.nodes[0].dataset.messageId === '2' && f.chat.log.scrollTop === 0, 'Reading earlier messages preserves their nodes and scroll position');
    f.chat.log.scrollTop = f.chat.log.scrollHeight; f.next(4, 33); await f.poll();
    check(f.chat.log.nodes.length === 30 && f.chat.log.nodes[0].dataset.messageId === '4', 'Returning to the bottom releases previously retained messages');
    f.reinitialize(); f.reinitialize();
    check(f.chat.log.listeners.length === 1 && f.active() === 1, 'Repeated panel initialization does not accumulate scroll listeners or timers');
    f.document.hidden = true; f.handlers.visibilitychange();
    check(f.active() === 0, 'A hidden guild tab releases its polling interval');
    const beforeResume = f.requests; f.document.hidden = false; f.handlers.visibilitychange(); await flush();
    check(f.active() === 1 && f.requests === beforeResume + 1, 'Returning to a guild tab refreshes chat immediately with one timer');
    f.clickControl('minimize'); check(f.active() === 0, 'Minimized chat releases its polling interval');
    const beforeOpen = f.requests; f.clickControl('minimize'); await flush();
    check(f.active() === 1 && f.requests === beforeOpen + 1, 'Restoring minimized chat refreshes messages immediately');
    f.pending(true); const outstanding = f.poll(); f.document.hidden = true; f.handlers.visibilitychange();
    const parsed = f.parsed; f.release(); await outstanding;
    check(f.parsed === parsed && f.active() === 0, 'Responses arriving after backgrounding do not parse or mutate hidden chat');
    f.pending(false); f.document.hidden = false; f.handlers.visibilitychange(); await flush();
    f.windows.pagehide(); check(f.active() === 0, 'Navigating away stops live chat timers');
    f.windows.pageshow({ persisted: true }); await flush();check(f.active() === 1, 'Restoring a cached page resumes one live chat timer');
    check(fixture({ historical: true }).active() === 0 && fixture({ chatPresent: false }).active() === 0, 'History pages and guild pages without chat start no polling timer');
    console.log(checks + ' live chat performance checks passed.');
}()).catch(error => { console.error(error); process.exitCode = 1; });
