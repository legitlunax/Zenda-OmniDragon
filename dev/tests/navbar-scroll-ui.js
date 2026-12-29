'use strict';
// Production script in memory only: no browser requests, account data or storage writes.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'templates/default/js/navbar-scroll.js'), 'utf8');
let checks = 0;
function check(ok, message) { if (!ok) throw new Error(message); checks++; }
function fixture(pending, options = {}) {
    const handlers = {}, frames = [], scrolls = [], storage = new Map();
    const href = options.href || 'https://fixture.invalid/site/rankings/top-level/';
    if (pending !== undefined) storage.set('webengine.navbar.navigation-scroll', typeof pending === 'string' ? pending : JSON.stringify(pending));
    const nav = {dataset: {}, contains() { return true; }, addEventListener(name, fn) { handlers['nav-' + name] = fn; }};
    const document = {readyState: 'interactive', getElementById() { return options.noNav ? null : nav; }};
    const window = {
        location: new URL(href), scrollX: 4, scrollY: 720,
        sessionStorage: {
            getItem(key) { if (options.blocked) throw new Error('blocked'); return storage.get(key) || null; },
            removeItem(key) { storage.delete(key); },
            setItem(key, value) { if (options.blocked) throw new Error('blocked'); storage.set(key, value); }
        },
        addEventListener(name, fn) { handlers[name] = fn; },
        requestAnimationFrame(fn) { frames.push(fn); },
        scrollTo(position) { scrolls.push(position); }
    };
    const context = {window, document, URL, Date: {now() { return 100000; }}, Number, JSON};
    vm.runInNewContext(source, context);
    function click(overrides = {}, linkOptions = {}) {
        const link = Object.assign({href: 'https://fixture.invalid/site/rankings/hall-of-honor/', target: '', hasAttribute() { return false; }}, linkOptions);
        const event = Object.assign({button: 0, target: {closest() { return link; }}}, overrides);
        handlers['nav-click'](event);
        return storage.get('webengine.navbar.navigation-scroll');
    }
    return {window, document, handlers, frames, scrolls, storage, nav, context, click};
}
const f = fixture();
const saved = JSON.parse(f.click());
check(saved.url.endsWith('/hall-of-honor/') && saved.x === 4 && saved.y === 720 && saved.time === 100000, 'Rankings click saves position for the chosen page only');
const destination = fixture(saved, {href: saved.url});
check(destination.storage.size === 0 && destination.frames.length === 1, 'Destination consumes its one-use position');
destination.frames[0](); destination.handlers.load();
check(destination.scrolls.length === 2 && destination.scrolls.every(p => p.top === 720 && p.left === 4 && p.behavior === 'instant'), 'Position restores after layout and after asset load without smooth scrolling');
for (const event of ['wheel', 'touchstart', 'pointerdown', 'keydown']) {
    const moved = fixture(saved, {href: saved.url});
    moved.frames[0](); moved.handlers[event](); moved.handlers.load();
    check(moved.scrolls.length === 1, event + ' cancels the later correction');
}
for (const override of [{ctrlKey: true}, {metaKey: true}, {shiftKey: true}, {altKey: true}, {button: 1}, {defaultPrevented: true}]) {
    const other = fixture(); check(other.click(override) === undefined, 'Modified or handled click keeps normal navigation');
}
for (const link of [{target: '_blank'}, {href: 'https://outside.invalid/rankings/hall-of-fame/'}, {href: 'https://fixture.invalid/site/rankings/hall-of-fame/#details'}, {hasAttribute() { return true; }}]) {
    check(fixture().click({}, link) === undefined, 'New tab, external, anchor and download links do not save positions');
}
check(fixture().click({}, {href: f.window.location.href}) !== undefined, 'Clicking the current ranking page also retains position during reload');
check(fixture().click({target: {closest() { return null; }}}) === undefined, 'Profile and non-ranking links are untouched');
check(fixture(saved).frames.length === 0, 'Unrelated destination does not restore another page position');
for (const invalid of [{...saved, time: 1}, {...saved, y: -1}, {...saved, x: '4'}, {...saved, time: 100001}, 'not-json']) {
    const state = fixture(invalid, {href: saved.url});
    check(state.frames.length === 0 && state.scrolls.length === 0, 'Unrelated, stale or malformed state cannot change page position');
}
const cancelled = fixture(saved, {href: saved.url});
for (const index of ['rankings/', 'newrankings/']) {
    const redirect = fixture({...saved, url: 'https://fixture.invalid/site/' + index}, {href: 'https://fixture.invalid/site/rankings/top-level/'});
    check(redirect.frames.length === 1, 'Players/default redirect retains position for ' + index);
}
check(fixture({...saved, url: 'https://fixture.invalid/site/rankings/'}, {href: 'https://fixture.invalid/site/profile/player/'}).frames.length === 0, 'Index redirect cannot restore positions outside rankings');
check(fixture({...saved, url: 'https://fixture.invalid/site/rankings'}, {href: 'https://fixture.invalid/site/rankings/top-level/'}).frames.length === 1, 'Navbar rankings entry without a trailing slash retains position through redirect');
check(fixture({...saved, url: 'https://fixture.invalid/site/usercp'}, {href: 'https://fixture.invalid/site/usercp/myaccount'}).frames.length === 1, 'Navbar account entry retains position through MyAccount redirect');
check(fixture({...saved, url: 'https://fixture.invalid/site/usercp'}, {href: 'https://fixture.invalid/site/login'}).frames.length === 0, 'Account authentication redirect does not force a scroll on sign in');
check(fixture({...saved, url: 'https://fixture.invalid/site/events'}, {href: 'https://fixture.invalid/site/events/'}).frames.length === 1, 'Equivalent trailing-slash destinations retain position');
check(fixture({...saved, url: 'https://fixture.invalid/site/events?type=event'}, {href: 'https://fixture.invalid/site/events?type=boss'}).frames.length === 0, 'Different query destinations do not consume each other position');
cancelled.handlers.pointerdown(); cancelled.frames[0]();
check(cancelled.scrolls.length === 0, 'Interaction before the first frame also wins');
const blocked = fixture(undefined, {blocked: true});
check(blocked.click() === undefined, 'Blocked session storage falls back to ordinary navigation');
const absent = fixture(undefined, {noNav: true});
check(Object.keys(absent.handlers).length === 0, 'Pages without the hub remain untouched');
vm.runInNewContext(source, f.context);
check(f.nav.dataset.scrollReady === 'true', 'Repeated initialization does not install handlers again');
check(source === fs.readFileSync(path.join(root, 'templates/backup/js/navbar-scroll.js'), 'utf8'), 'Backup uses the same navigation behavior');
console.log(`PASS: ${checks} navbar scroll checks. Memory fixtures only.`);
