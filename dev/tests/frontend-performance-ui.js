'use strict';
// Exercise the production timers with a virtual clock, including long background suspensions.
const fs = require('fs'), vm = require('vm'), assert = require('assert'), path = require('path');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/main.js'), 'utf8');
let checks = 0;
function check(ok, label) { assert(ok, label); checks++; console.log('OK: ' + label); }
function fixture({ widgets = true, countdown = true, seconds = 120 } = {}) {
    let now = new Date(2026, 9, 4, 23, 59, 30).getTime(), nextId = 0;
    const elements = {}, timers = new Map(), listeners = {}, ready = [], requests = [];
    function element() {
        let text = '';
        return { writes: 0, get textContent() { return text; }, set textContent(value) { text = value; this.writes++; },
            get innerHTML() { return text; }, set innerHTML(value) { text = value; this.writes++; } };
    }
    if (widgets) ['tServerTime', 'tLocalTime', 'tServerDate', 'tLocalDate'].forEach(id => { elements[id] = element(); });
    if (countdown) elements.cscountdown = element();
    function listen(name, fn) { if (!listeners[name]) listeners[name] = []; listeners[name].push(fn); }
    function timer(fn, delay, repeating) { const id = ++nextId; timers.set(id, { fn, delay, repeating, due: now + delay }); return id; }
    const window = { setTimeout: (fn, delay) => timer(fn, delay, false), clearTimeout: id => timers.delete(id),
        setInterval: (fn, delay) => timer(fn, delay, true), clearInterval: id => timers.delete(id), addEventListener: listen };
    const document = { hidden: false, getElementById: id => elements[id] || null, addEventListener: listen };
    class VirtualDate extends Date { constructor(...args) { super(...(args.length ? args : [now])); } static now() { return now; } }
    function $(value) { if (typeof value === 'function') ready.push(value); else return { length: value === '#cscountdown' && !!elements.cscountdown ? 1 : 0 }; }
    $.fn = {};
    $.getJSON = (url, callback) => { requests.push(url); callback(url.includes('castlesiege') ? { TimeLeft: seconds } : { ServerTime: new Date(now + 7200000).toISOString() }); };
    const context = { $, window, document, Date: VirtualDate, baseUrl: '/fixture/' };
    vm.runInNewContext(source, context); ready.forEach(fn => fn());
    return { elements, timers, requests, context, document,
        emit(name) { (listeners[name] || []).forEach(fn => fn()); },
        suspend(ms) { now += ms; },
        advance(ms) {
            const end = now + ms;
            while (true) {
                const job = [...timers.entries()].filter(([, t]) => t.due <= end).sort((a, b) => a[1].due - b[1].due)[0];
                if (!job) break;
                const [id, t] = job; now = t.due;
                if (t.repeating) t.due += t.delay; else timers.delete(id);
                t.fn();
            }
            now = end;
        }
    };
}
const f = fixture();
check(f.requests.length === 2 && f.timers.size === 2, 'Clock and countdown initialize with one API request and timer each');
check(f.elements.tLocalTime.textContent === '23:59' && f.elements.tServerTime.textContent === '01:59', 'Server and local clocks preserve their independent times');
const clockWrites = f.elements.tLocalTime.writes;
f.advance(29000);
check(f.elements.tLocalTime.writes === clockWrites, 'Minute-only clocks perform no redundant one-second DOM updates');
check(f.elements.cscountdown.innerHTML.includes('01<span>m</span> 31<span>s</span>'), 'Castle countdown still updates every visible second');
f.advance(1000);
check(f.elements.tLocalTime.textContent === '00:00' && f.elements.tServerTime.textContent === '02:00', 'Clocks update at the next minute boundary');
check(f.elements.tLocalDate.textContent === f.context.serverTime.dateFormat(new Date(2026, 9, 5)), 'Date labels update at midnight without a reload');
f.document.hidden = true; f.emit('visibilitychange');
check(f.timers.size === 0, 'Background tabs release all clock and countdown timers');
const pausedWrites = f.elements.cscountdown.writes;
f.suspend(65000);
check(f.elements.cscountdown.writes === pausedWrites, 'A suspended tab does not render hidden countdowns');
f.document.hidden = false; f.emit('visibilitychange');
check(f.elements.cscountdown.innerHTML === '25<span>s</span>', 'Returning to a tab subtracts elapsed background time immediately');
check(f.elements.tLocalTime.textContent === '00:01' && f.timers.size === 2 && f.requests.length === 2, 'Resuming synchronizes clocks without duplicate timers or API calls');
f.advance(25000);
check(f.elements.cscountdown.innerHTML === '0<span>s</span>' && f.timers.size === 1, 'An expired countdown stops its one-second timer');
f.emit('pagehide');check(f.timers.size === 0, 'Page navigation stops timers before a cached page is suspended');
f.emit('pageshow');check(f.timers.size === 1, 'Restoring the page restarts only the active minute clock');
const absent = fixture({ widgets: false, countdown: false });
check(absent.requests.length === 0 && absent.timers.size === 0, 'Pages without clock widgets incur no clock requests or timers');
const invalid = fixture({ widgets: false, seconds: 'invalid' });
check(invalid.timers.size === 0, 'Malformed countdown data never starts an endless timer');
console.log(checks + ' frontend clock performance checks passed.');
