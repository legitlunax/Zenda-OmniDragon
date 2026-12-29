'use strict';
// Production calendar code with a virtual clock and read-only fake API.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync(require('path').join(__dirname, '../../templates/default/js/event-calendar.js'), 'utf8');
const origin = Date.parse('2026-10-02T15:00:00Z');
let elapsed = 0, requests = [], intervals = [], handlers = {}, mode = 'ok', release, responseData, checks = 0;
function makeCard(name, category, last, next, times = ['12:00', '13:00']) {
    const badge = { hidden: true }, label = { textContent: '' }, countdown = { textContent: '' };
    return { name, category, times, badge, label, countdown,
        dataset: { eventKey: JSON.stringify([name, category, times]), eventCategory: category, eventLast: String(last), eventAt: String(next) },
        classList: { toggle(key, active) { this[key] = active; } },
        querySelector(selector) { return { '[data-event-active]': badge, '[data-event-label]': label, '[data-event-countdown]': countdown }[selector]; }
    };
}
const cards = ['event', 'invasion', 'boss'].map(category => makeCard('Fixture ' + category, category, origin - 86400000, origin + 60000));
cards.push(makeCard('Older start', 'boss', origin - 301000, origin + 3600000));
const clock = { textContent: '' };
const filters = ['all', 'event', 'invasion', 'boss'].map(category => ({ dataset: { eventFilter: category }, href: 'http://fixture.invalid/events/?category=' + category, target: '', attributes: {},
    classList: { toggle(key, active) { this[key] = active; } }, setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; }
}));
const empty = { hidden: true }, urls = [];
const root = { dataset: { serverNow: String(origin), eventZone: 'America/Argentina/Buenos_Aires', eventEndpoint: 'http://fixture.invalid/api/v1/events?limit=100', eventActiveSeconds: '300', eventStartLabel: 'Starts in', eventEndLabel: 'Ends in' },
    querySelectorAll(selector) { return selector === 'a[data-event-filter]' ? filters : cards; }, querySelector() { return empty; }, addEventListener(name, fn) { handlers['root-' + name] = fn; }
};
const document = { hidden: false, querySelector() { return root; }, getElementById() { return clock; }, addEventListener(name, fn) { handlers[name] = fn; } };
const window = { performance: { now() { return elapsed; } }, history: { state: null, replaceState(state, unused, url) { urls.push(url); } }, setInterval(fn, ms) { intervals.push({ fn, ms, active: true }); return intervals.length; }, clearInterval(id) { intervals[id - 1].active = false; },
    fetch: async function (url, options) {
        requests.push({ url, options });
        if (mode === 'offline') throw new Error('Offline');
        if (mode === 'pending') await new Promise(resolve => { release = resolve; });
        return { ok: true, json: async () => mode === 'malformed' ? { data: {} } : { data: responseData } };
    }
};
class SkewedDate extends Date { static now() { return origin + 172800000; } }
vm.runInNewContext(source, { window, document, Date: SkewedDate, Intl });
const tick = () => intervals.find(timer => timer.ms === 1000).fn();
const poll = () => intervals.find(timer => timer.ms === 30000).fn();
const flush = () => new Promise(resolve => setImmediate(resolve));
function check(ok, label) { assert(ok, label); checks++; console.log('OK: ' + label); }
function choose(category, extra = {}) {
    let prevented = false;const link = filters.find(filter => filter.dataset.eventFilter === category);
    handlers['root-click'](Object.assign({ button: 0, target: { closest() { return link; } }, preventDefault() { prevented = true; } }, extra));return prevented;
}
function apiSnapshot(last, next) {
    responseData = { server_now: new Date(origin + elapsed).toISOString(), events: cards.map(card => ({ name: card.name, category: card.category, times: card.times, last_at: new Date(last).toISOString(), next_at: new Date(next).toISOString() })) };
}
(async function () {
    check(cards.every(card => !card.classList['ev-active']) && cards[0].countdown.textContent === '00:01:00', 'Starts older than five minutes are inactive while upcoming timers continue');
    check(clock.textContent === '12:00:00', 'Server timezone and server clock take precedence over a device clock two days ahead');
    check(cards.every(card => !card.hidden) && filters[0].attributes['aria-current'] === 'true', 'All shows every category by default');
    choose('event');check(!cards[0].hidden && cards.slice(1).every(card => card.hidden), 'Event shows only ordinary events');
    choose('invasion');check(!cards[1].hidden && cards.filter((card, i) => i !== 1).every(card => card.hidden), 'Invasion shows only invasions');
    choose('boss');check(cards[0].hidden && cards[1].hidden && !cards[2].hidden && !cards[3].hidden, 'Boss shows only bosses');
    check(root.dataset.eventFilter === 'boss' && filters[3].attributes['aria-current'] === 'true' && !filters[0].attributes['aria-current'] && urls.at(-1).includes('category=boss'), 'Filter selection is accessible and survives reload through the URL');
    check(requests.length === 0 && !choose('all', { ctrlKey: true }) && root.dataset.eventFilter === 'boss', 'Category changes make no API calls and modified clicks retain normal navigation');
    mode = 'offline';elapsed = 60000;tick();await flush();
    check(cards.slice(0, 3).every(card => card.classList['ev-active'] && !card.badge.hidden && card.label.textContent === 'Ends in' && card.countdown.textContent === '00:05:00'), 'All categories become active exactly at their scheduled start');
    check(cards[0].hidden && cards[1].hidden && !cards[2].hidden, 'Hidden categories keep updating without changing the selected filter');
    check(requests.length === 1, 'Simultaneous starts share one refresh request');
    elapsed = 359000;tick();await flush();
    check(cards.slice(0, 3).every(card => card.classList['ev-active'] && card.countdown.textContent === '00:00:01'), 'Activity lasts through the last second of the five-minute window');
    check(requests.length === 1, 'An unavailable API is not retried on every one-second tick');
    elapsed = 360000;tick();
    check(cards.slice(0, 3).every(card => !card.classList['ev-active'] && card.badge.hidden && card.label.textContent === 'Starts in'), 'Active badges disappear exactly five minutes after the start');
    check(cards[0].countdown.textContent === '--:--:--', 'An unknown future start is not presented as a false zero countdown');
    mode = 'ok';apiSnapshot(origin + 60000, origin + 3600000);poll();await flush();
    check(cards[0].countdown.textContent === '00:54:00' && !cards[0].classList['ev-active'], 'API recovery restores the next countdown without reloading the page');
    check(root.dataset.eventFilter === 'boss' && cards[0].hidden && cards[1].hidden, 'API updates preserve the category selection');
    check(requests[1].options.cache === 'no-store' && requests[1].options.credentials === 'same-origin', 'Refreshes use the installed public API and bypass stale caches');
    elapsed = 3600000;apiSnapshot(origin + 3600000, origin + 7200000);tick();await flush();
    check(cards.every(card => card.classList['ev-active'] && card.countdown.textContent === '00:05:00'), 'A later scheduled start opens a new active window while the same page remains open');
    document.hidden = true;handlers.visibilitychange();poll();await flush();
    check(requests.length === 3, 'Hidden tabs do not poll the API');
    check(intervals.every(timer => !timer.active), 'Hidden tabs release their countdown and refresh timers');
    elapsed = 3900000;document.hidden = false;apiSnapshot(origin + 3600000, origin + 7200000);handlers.visibilitychange();await flush();
    check(cards.every(card => !card.classList['ev-active']) && cards[0].countdown.textContent === '00:55:00', 'Returning to a backgrounded tab immediately corrects expired activity');
    check(intervals.filter(timer => timer.active).length === 2, 'Returning to the calendar starts one countdown and one refresh timer');
    mode = 'pending';poll();poll();
    check(requests.length === 5, 'Concurrent refreshes are deduplicated');
    release();await flush();mode = 'malformed';poll();await flush();
    check(cards[0].countdown.textContent === '00:55:00', 'Malformed API data preserves the last reliable snapshot');
    const fallbackCard = makeCard('Midnight', 'event', Date.parse('2026-10-03T02:58:00Z'), Date.parse('2026-10-04T02:58:00Z'));
    const fallbackRoot = { dataset: Object.assign({}, root.dataset, { serverNow: String(Date.parse('2026-10-03T03:01:00Z')), eventEndLabel: 'Finaliza en', eventFilter: 'all' }), querySelectorAll(selector) { return selector === 'a[data-event-filter]' ? [] : [fallbackCard]; }, querySelector() { return null; }, addEventListener() {} };
    const fallbackTimers = [];let fallbackElapsed = 0;
    vm.runInNewContext(source, { window: { performance: { now() { return fallbackElapsed; } }, setInterval(fn, ms) { fallbackTimers.push({ fn, ms }); } }, document: { hidden: false, querySelector() { return fallbackRoot; }, getElementById() { return null; }, addEventListener() {} }, Date, Intl });
    check(fallbackCard.classList['ev-active'] && fallbackCard.countdown.textContent === '00:02:00' && fallbackCard.label.textContent === 'Finaliza en', 'A previous-day start remains active after midnight, with translated labels');
    fallbackElapsed = 120000;fallbackTimers[0].fn();
    check(!fallbackCard.classList['ev-active'] && fallbackCard.badge.hidden && fallbackTimers.length === 1, 'Local expiry and counting still work without fetch');
    vm.runInNewContext(source, { window: {}, document: { querySelector() { return null; } }, Date, Intl });
    check(true, 'Other pages with no calendar remain unaffected');
    console.log(checks + ' event calendar interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
