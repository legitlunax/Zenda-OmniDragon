'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/ranking-ticker.js'), 'utf8');
let checks = 0;
function check(condition, label) { assert.ok(condition, label); checks++; }
let width = 1300;
let resize;
let clock = 5000;
const documentEvents = {};
const windowEvents = {};
const pointerEvents = {};
const savedOffsets = new Map();
const savedPlayback = new Map();
const toggleEvents = {};
const toggleAttributes = {};
const toggleIcon = {};
const toggle = {dataset: {pauseLabel: 'Pause ranking ticker', playLabel: 'Resume ranking ticker'}, hidden: true,
    addEventListener(name, handler) { toggleEvents[name] = handler; },
    setAttribute(name, value) { toggleAttributes[name] = value; }, querySelector() { return toggleIcon; }};
const viewport = {addEventListener(name, handler) { pointerEvents[name] = handler; }, classList: {add() {}, remove() {}}};
class Clock extends Date { static now() { return clock; } }
const animations = [];
const group = {getBoundingClientRect() { return {width}; }};
const track = {
    animate(frames, options) {
        const animation = {frames, options, currentTime: 0, state: 'running',
            cancel() { this.state = 'canceled'; }, pause() { this.state = 'paused'; }, play() { this.state = 'running'; }};
        animations.push(animation); return animation;
    }
};
const ticker = {
    querySelector(selector) { return {'.ranking-ticker-track': track, '.ranking-ticker-group': group, '.ranking-ticker-viewport': viewport}[selector]; }
};
class Observer { constructor(handler) { resize = handler; } observe() {} }
const context = {document: {querySelector(selector) { return selector === '[data-ranking-ticker-toggle]' ? toggle : ticker; }, addEventListener(name, handler) { documentEvents[name] = handler; }, hidden: false}, window: {ResizeObserver: Observer, sessionStorage: {getItem(key) { return savedOffsets.get(key) || null; }, setItem(key, value) { savedOffsets.set(key, value); }}, localStorage: {getItem(key) { return savedPlayback.get(key) || null; }, setItem(key, value) { savedPlayback.set(key, value); }}, addEventListener(name, handler) { windowEvents[name] = handler; }}, ResizeObserver: Observer, Date: Clock};
vm.runInNewContext(source, context);
check(animations.length === 1 && animations[0].state === 'running', 'Ticker starts automatically without clicks or scrolling.');
check(animations[0].options.iterations === Infinity && animations[0].options.easing === 'linear', 'Ticker loops continuously at constant speed.');
check(animations[0].frames[1].transform === 'translateX(-1300px)' && Math.abs(animations[0].options.duration - 20000 / 0.7) < 0.01, 'One full group scrolls right to left at 30 percent lower speed.');
resize();check(animations.length === 1, 'Unchanged layout does not restart the animation.');
check(animations[0].currentTime === 5000, 'Initial position uses the shared clock rather than starting at zero.');
width = 2600; resize();
check(animations[0].state === 'canceled' && animations[1].currentTime === 5000 && animations[1].state === 'running', 'Responsive layout stays on the shared timeline without resetting.');
clock = 8000;
vm.runInNewContext(source, context);
check(animations[2].currentTime === 8000, 'A new page or refresh continues at the elapsed timeline position.');
clock = 12000; documentEvents.visibilitychange();
check(animations[2].currentTime === 12000, 'Returning from a background tab resynchronizes the ticker.');
clock = 15000; windowEvents.pageshow();
check(animations[2].currentTime === 15000, 'Restoring a page through Back/Forward retains shared timing.');
clock = animations[2].options.duration + 2300; windowEvents.pageshow();
check(Math.abs(animations[2].currentTime - 2300) < 0.01, 'The shared timeline wraps seamlessly through repeated loops.');
const current = animations[2];
pointerEvents.pointerdown({button: 0, pointerId: 1, clientX: 200});
check(current.state === 'paused', 'Holding the pointer pauses automatic motion for dragging.');
let prevented = false;
windowEvents.pointermove({pointerId: 1, clientX: 100, preventDefault() { prevented = true; }});
const leftTime = current.currentTime;
check(prevented && leftTime > 2300, 'Dragging left moves the entries left.');
windowEvents.pointermove({pointerId: 1, clientX: 300, preventDefault() {}});
check(current.currentTime < 2300, 'Dragging right moves the entries right.');
const releasedTime = current.currentTime;
windowEvents.pointerup({pointerId: 1});
check(current.state === 'running' && Math.abs(current.currentTime - releasedTime) < 0.01, 'Release resumes from the dragged position without snapping back.');
let blocked = false;
pointerEvents.click({detail: 1, preventDefault() { blocked = true; }, stopPropagation() {}});
check(blocked, 'A drag does not accidentally open a ranking link.');
pointerEvents.pointerdown({button: 0, pointerId: 2, clientX: 200});
windowEvents.pointerup({pointerId: 2});blocked = false;
pointerEvents.click({detail: 1, preventDefault() { blocked = true; }, stopPropagation() {}});
check(!blocked, 'A normal click still opens its ranking.');
clock += 1000;vm.runInNewContext(source, context);
check(Math.abs(animations[3].currentTime - (releasedTime + 1000)) < 0.01, 'Dragged position stays synchronized after navigation or refresh.');
check(!toggle.hidden && toggleIcon.className === 'fa-solid fa-pause', 'Navbar control appears when the ticker is available.');
const beforePause = animations[3].currentTime;
toggleEvents.click();
check(animations[3].state === 'paused' && toggleAttributes['aria-pressed'] === 'true' && toggleIcon.className === 'fa-solid fa-play', 'Navbar button pauses motion and changes to the resume action.');
check(JSON.parse(savedPlayback.values().next().value).paused === true, 'Paused preference is saved in persistent browser storage.');
clock += 4000;vm.runInNewContext(source, context);
check(animations[4].state === 'paused' && Math.abs(animations[4].currentTime - beforePause) < 0.01, 'Refreshing or visiting another page restores the exact frozen position.');
clock += 4000; documentEvents.visibilitychange();
check(Math.abs(animations[4].currentTime - beforePause) < 0.01, 'Returning to a paused page does not advance its position.');
pointerEvents.pointerdown({button: 0, pointerId: 3, clientX: 200});
windowEvents.pointermove({pointerId: 3, clientX: 150, preventDefault() {}});
const draggedWhilePaused = animations[4].currentTime;
windowEvents.pointerup({pointerId: 3});
check(animations[4].state === 'paused' && Math.abs(animations[4].currentTime - draggedWhilePaused) < 0.01, 'Manual dragging works while paused and does not silently resume playback.');
toggleEvents.click();
check(animations[4].state === 'running' && Math.abs(animations[4].currentTime - draggedWhilePaused) < 0.01 && toggleAttributes['aria-label'] === 'Pause ranking ticker', 'Play resumes smoothly from the frozen or manually dragged position.');
check(JSON.parse(savedPlayback.values().next().value).paused === false, 'Playing preference is saved too.');
clock += 1000;vm.runInNewContext(source, context);
check(animations[5].state === 'running' && Math.abs(animations[5].currentTime - (draggedWhilePaused + 1000)) < 0.01, 'Navigation after resuming preserves continuous timing.');
console.log(`PASS: ${checks} automatic ticker motion checks. Isolated animation fixtures.`);
