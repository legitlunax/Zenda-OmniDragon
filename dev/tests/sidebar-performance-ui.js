'use strict';
// Run the production embedded sidebar script against a small DOM and virtual clock.
const fs = require('fs'), vm = require('vm'), assert = require('assert'), path = require('path');
const template = fs.readFileSync(path.join(__dirname, '../../templates/default/inc/modules/sidebar-d.php'), 'utf8');
const events = [{ nombre: 'Subscribed fixture', horas: ['12:06', '13:00'] }, { nombre: 'Audio fixture', horas: ['12:02', '13:00'] }];
const source = template.match(/<script>\s*([\s\S]*?)<\/script>/)[1]
    .replace("<?php echo json_encode($sidebarEventConfig['timezone']); ?>", JSON.stringify('America/Argentina/Buenos_Aires'))
    .replace("<?php echo json_encode($sidebarEvents,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>", JSON.stringify(events));
assert(!source.includes('<?php'), 'All synthetic PHP inputs were supplied');
let now = Date.parse('2026-10-04T15:00:00Z'), checks = 0, parseCalls = 0, formats = 0, formatterCount = 0, wholeDocumentQueries = 0, audioCalls = 0;
const timers = [], intervals = [], notifications = [], handlers = {};
function check(ok, label) { assert(ok, label); checks++; console.log('OK: ' + label); }
function node() {
    let text = '', html = '';
    const result = { style: {}, attributes: {}, children: [], textWrites: 0, attributeWrites: 0,
        get textContent() { return text; }, set textContent(value) { text = value; this.textWrites++; },
        get innerHTML() { return html; }, set innerHTML(value) {
            html = value; this.children = [];
            if (!value.includes('class="tiempo"')) return;
            const el = node(), icon = node(), container = node(), schedule = node(), tag = node();
            el.attributes['data-time'] = value.match(/data-time="([^"]+)"/)[1];
            el.attributes['data-nombre'] = value.match(/data-nombre="([^"]+)"/)[1];
            el.attributes['data-horas'] = value.match(/data-horas='([^']+)'/)[1];
            el.parentElement = container;
            container.querySelector = selector => selector === '.mensaje-activo' ? container.active || null : selector === '.tag-proximo' ? tag : selector === '.hora-inicio' ? schedule : null;
            container.querySelectorAll = () => [schedule];
            container.insertBefore = msg => { container.active = msg; msg.parentElement = container; };
            container.contains = msg => container.active === msg;
            container.removeChild = msg => { if (container.active === msg) container.active = null; };
            this.counter = el; this.container = container; this.schedule = schedule;
            this.querySelector = selector => selector === '.tiempo' ? el : selector === '.icono' ? icon : selector === '.tiempo-container' ? container : null;
        },
        setAttribute(key, value) { this.attributes[key] = String(value); this.attributeWrites++; }, getAttribute(key) { return this.attributes[key]; },
        appendChild(child) { this.children.push(child); }, remove() { if (this.parentElement) this.parentElement.removeChild(this); }
    };
    return result;
}
const list = node(), pagination = node(), audio = { play() { audioCalls++; return Promise.resolve(); } };
const document = { hidden: false, readyState: 'complete', getElementById(id) { return { 'lista-eventos': list, 'paginacao-eventos': pagination, alertaSonido: audio }[id] || null; },
    createElement: node, querySelectorAll() { wholeDocumentQueries++; return list.children.map(card => card.counter); }, addEventListener(name, fn) { handlers[name] = fn; } };
class VirtualDate extends Date { constructor(...args) { super(...(args.length ? args : [now])); } static now() { return now; } }
class Notification { constructor(title, options) { notifications.push({ title, options }); } static get permission() { return 'granted'; } }
function CachedFormatter(...args) { formatterCount++; const formatter = new Intl.DateTimeFormat(...args); this.format = date => { formats++; return formatter.format(date); }; }
const context = vm.createContext({ document, window: { addEventListener() {} }, Date: VirtualDate, Notification, console,
    Intl: { DateTimeFormat: CachedFormatter }, JSON: { stringify: JSON.stringify, parse(...args) { parseCalls++; return JSON.parse(...args); } },
    localStorage: { getItem() { return JSON.stringify(['Subscribed fixture']); }, setItem() {} },
    setInterval(fn, ms) { intervals.push({ fn, ms }); return intervals.length; }, setTimeout(fn, ms) { timers.push({ fn, ms }); return timers.length; } });
vm.runInContext(source, context);
function tick(count = 1) { for (let i = 0; i < count; i++) { now += 1000; intervals[0].fn(); } }
const subscribed = list.children.find(card => card.counter.getAttribute('data-nombre') === 'Subscribed fixture');
const audible = list.children.find(card => card.counter.getAttribute('data-nombre') === 'Audio fixture');
check(intervals.length === 1 && intervals[0].ms === 1000, 'Sidebar uses one shared timer instead of a second timer for a missing clock');
check(list.children.length === 2 && audible.counter.getAttribute('data-time') === '120' && subscribed.counter.getAttribute('data-time') === '360', 'Cached timezone conversion preserves sorted event start times');
const initialParses = parseCalls, initialFormats = formats;
tick();check(audible.counter.textContent === '00:01:59' && subscribed.counter.textContent === '00:05:59', 'Visible event counters still update each second');
check(parseCalls === initialParses && formats === initialFormats && formatterCount === 3 && wholeDocumentQueries === 0, 'Counter ticks reuse parsed schedules and DOM references without rebuilding timezone formatters');
document.hidden = true;
const writes = list.children.reduce((sum, card) => sum + card.counter.textWrites + card.counter.attributeWrites, 0);
tick(59);
check(list.children.reduce((sum, card) => sum + card.counter.textWrites + card.counter.attributeWrites, 0) === writes && formats === initialFormats, 'Background ticks skip countdown DOM writes and time formatting');
check(notifications.length === 1 && notifications[0].options.body.includes('Subscribed fixture'), 'Subscribed five-minute notifications still fire in background tabs');
check(audioCalls === 1, 'Near-start audio still plays in background tabs');
tick();check(notifications.length === 1 && audioCalls === 1, 'Notifications and audio remain deduplicated across following ticks');
document.hidden = false; handlers.visibilitychange();
check(subscribed.counter.textContent === '00:04:59' && audible.counter.textContent === '00:00:59', 'Returning to the page immediately renders current countdowns');
document.hidden = true; tick(60);
check(!!audible.container.active, 'Scheduled starts retain their existing active message behavior');
now += 10000; timers.find(timer => timer.ms === 10000).fn();
check(!audible.container.active, 'Active message expiry advances to the next scheduled event');
document.hidden = false; handlers.visibilitychange();
check(audible.schedule.textContent.endsWith('1:00 PM') && Number(audible.counter.getAttribute('data-time')) > 3000, 'Schedules advanced in the background render their new start time on return');
console.log(checks + ' sidebar performance and alert checks passed.');
