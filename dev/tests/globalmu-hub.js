'use strict';
// Deterministic local DOM/clock fixture. No browser, network, storage or installed settings.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const source = fs.readFileSync(path.join(__dirname, '../../templates/GlobalMu/js/globalmu-hub.js'), 'utf8');
let checks = 0;
function check(ok, label) { assert.ok(ok, label); checks++; }
function setup(zone = 'UTC') {
    const events = {}, pageEvents = {}, intervals = new Map(), frames = [];
    const positions = [250, 500, 800];
    const links = positions.map((_, index) => ({hash: '#section-' + index, attrs: {},
        setAttribute(key, value) { this.attrs[key] = value; }, removeAttribute(key) { delete this.attrs[key]; }}));
    const navigation = {querySelectorAll() { return links; }, getBoundingClientRect() { return {bottom: 100}; }};
    const epoch = Date.UTC(2026, 9, 16, 23, 59, 59);
    const clock = {dataset: {epoch: String(epoch), zone}, textContent: 'static fallback', dateTime: ''};
    let time = 1000000, timerId = 0;
    class FixtureDate extends Date { static now() { return time; } }
    const document = {
        hidden: false,
        querySelector(selector) { return selector === '[data-gm-hub-nav]' ? navigation : clock; },
        getElementById(id) { const index = Number(id.slice(8)); return {getBoundingClientRect() { return {top: positions[index]}; }}; },
        addEventListener(event, callback) { events[event] = callback; }
    };
    const window = {
        addEventListener(event, callback) { pageEvents[event] = callback; },
        requestAnimationFrame(callback) { frames.push(callback); },
        setInterval(callback) { const id = ++timerId; intervals.set(id, callback); return id; },
        clearInterval(id) { intervals.delete(id); }
    };
    vm.runInNewContext(source, {document, window, Date: FixtureDate, Intl, Number, Array});
    return {document, events, pageEvents, intervals, frames, positions, links, clock, advance(ms) { time += ms; }};
}
const fixture = setup();
check(fixture.links.every(link => !link.attrs['aria-current']), 'No section is announced as current before reaching the home dock.');
check(fixture.clock.textContent === '23:59:59' && fixture.intervals.size === 1, 'Clock starts from server-provided time rather than the visitor clock.');
fixture.advance(2000);
fixture.intervals.values().next().value();
check(fixture.clock.textContent === '00:00:01' && fixture.clock.dateTime === '2026-10-17T00:00:01.000Z', 'Realm clock and semantic datetime cross midnight together.');
fixture.positions[0] = 150;
fixture.pageEvents.scroll(); fixture.pageEvents.scroll(); fixture.pageEvents.resize();
check(fixture.frames.length === 1, 'Multiple scroll and resize events share one animation-frame update.');
fixture.frames.shift()();
check(fixture.links[0].attrs['aria-current'] === 'location' && !fixture.links[1].attrs['aria-current'], 'The currently reached section is the only marked local destination.');
fixture.positions[1] = 100; fixture.positions[2] = 125;
fixture.pageEvents.scroll(); fixture.frames.shift()();
check(fixture.links[2].attrs['aria-current'] === 'location' && !fixture.links[0].attrs['aria-current'], 'Later reached sections replace earlier navigation state.');
fixture.document.hidden = true; fixture.events.visibilitychange();
check(fixture.intervals.size === 0, 'Background tabs stop clock timers.');
fixture.advance(300000); fixture.document.hidden = false; fixture.events.visibilitychange();
check(fixture.clock.textContent === '00:05:01' && fixture.intervals.size === 1, 'Visibility resume catches up elapsed server time and starts one timer.');
fixture.pageEvents.pageshow(); fixture.pageEvents.pageshow();
check(fixture.intervals.size === 1, 'Repeated page restoration cannot accumulate timers.');
fixture.pageEvents.pagehide();
check(fixture.intervals.size === 0, 'Page departure cleans up its clock.');
const invalid = setup('Invalid/Timezone');
check(invalid.clock.textContent === 'static fallback' && invalid.intervals.size === 0, 'An unsupported timezone keeps the server-rendered clock without throwing or retrying.');
const argentina = setup('America/Argentina/Buenos_Aires');
check(argentina.clock.textContent === '20:59:59', 'Configured event timezone determines the displayed time.');
console.log('PASS: ' + checks + ' GlobalMu hub navigation and clock checks. No network or installed data.');
