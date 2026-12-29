'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const source = fs.readFileSync(path.join(__dirname, '../../templates/default/js/vote-exchange-tabs.js'), 'utf8');
let checks = 0;
function check(condition, label) { if (!condition) throw new Error('FAIL: ' + label); checks++; }
function node(attributes) {
    const events = {};
    return {attributes: Object.assign({}, attributes), hidden: false, open: false, focused: false,
        getAttribute: function (name) { return this.attributes[name] || null; },
        setAttribute: function (name, value) { this.attributes[name] = value; },
        addEventListener: function (name, handler) { events[name] = handler; },
        fire: function (name, event) { let prevented = false; const data = Object.assign({button: 0, preventDefault: function () { prevented = true; }}, event); if (events[name]) events[name](data); return prevented; },
        focus: function () { this.focused = true; },
        scrollIntoView: function () { this.scrolled = true; }};
}
function setup(active, location) {
    const keys = ['voting', 'sharing', 'exchanging', 'discord'];
    const tabs = keys.map(key => node({'data-vote-tab': key, href: '/usercp/voteshop/?tab=' + key + '#commerce-vote-tabs'}));
    const panels = keys.map(key => node({'data-vote-panel': key}));
    const historyLink = node({href: '#commerce-history'}), root = node({'data-active-tab': active || 'voting'});
    const targets = {};
    keys.forEach((key, index) => { panels[index].closest = () => panels[index]; targets['commerce-tab-' + key] = panels[index]; });
    [['commerce-history', 0, true], ['commerce-vote-sites', 0, false], ['commerce-social-shares', 1, false], ['commerce-packages', 2, false], ['commerce-exchange-history', 2, true], ['commerce-discord-link', 3, false]].forEach(item => {
        const target = node({id: item[0]}); target.closest = selector => selector === '[data-vote-panel]' ? panels[item[1]] : item[2] ? target : null; targets[item[0]] = target;
    });
    root.querySelectorAll = selector => selector === '[data-vote-tab]' ? tabs : selector === '[data-vote-panel]' ? panels : [];
    root.querySelector = selector => selector === '[data-vote-history-link]' ? historyLink : null;
    root.contains = target => panels.includes(target) || Object.keys(targets).some(id => targets[id] === target);
    const windowEvents = {}, addresses = [];
    const window = {location: Object.assign({search: '', hash: ''}, location), addEventListener: (name, handler) => { windowEvents[name] = handler; },
        history: {pushState: (state, title, url) => { addresses.push(url); window.location.search = url.slice(url.indexOf('?'), url.indexOf('#')); window.location.hash = url.slice(url.indexOf('#')); }}};
    const document = {querySelector: selector => selector === '[data-vote-tabs]' ? root : null, getElementById: id => targets[id] || null};
    vm.runInNewContext(source, {document, window});
    return {tabs, panels, targets, root, historyLink, window, windowEvents, addresses};
}
let ui = setup();
check(!ui.panels[0].hidden && ui.panels[1].hidden && ui.panels[2].hidden, 'Voting alone is visible by default.');
check(ui.tabs[0].getAttribute('aria-selected') === 'true' && ui.tabs[0].getAttribute('tabindex') === '0' && ui.tabs[1].getAttribute('tabindex') === '-1', 'Only the selected tab is in the keyboard tab order.');
check(ui.tabs[1].fire('click'), 'Normal tab clicks use local navigation.');
check(ui.panels[0].hidden && !ui.panels[1].hidden && ui.root.getAttribute('data-active-tab') === 'sharing', 'Sharing replaces the visible panel.');
check(ui.addresses[0].includes('?tab=sharing') && ui.historyLink.getAttribute('href') === '#commerce-social-shares', 'Tab addresses and history links follow Sharing.');
check(!ui.tabs[2].fire('click', {ctrlKey: true}) && ui.addresses.length === 1 && !ui.panels[1].hidden, 'Modified clicks preserve normal link behavior.');
check(ui.tabs[1].fire('keydown', {key: 'ArrowRight'}) && !ui.panels[2].hidden && ui.tabs[2].focused, 'Right arrow activates and focuses the next tab.');
check(ui.historyLink.getAttribute('href') === '#commerce-exchange-history', 'Exchanging links to its own history.');
ui.tabs[2].fire('keydown', {key: 'ArrowRight'}); check(!ui.panels[3].hidden && ui.historyLink.getAttribute('href') === '#commerce-discord-link', 'Right arrow opens Discord and its linked identity section.');
ui.tabs[3].fire('keydown', {key: 'ArrowRight'}); check(!ui.panels[0].hidden, 'Right arrow wraps to Voting.');
ui.tabs[0].fire('keydown', {key: 'ArrowLeft'}); check(!ui.panels[3].hidden, 'Left arrow wraps to Discord.');
ui.tabs[3].fire('keydown', {key: 'Home'}); check(!ui.panels[0].hidden, 'Home selects the first tab.');
ui.tabs[0].fire('keydown', {key: 'End'}); check(!ui.panels[3].hidden, 'End selects the last tab.');
check(ui.tabs[1].fire('keydown', {key: ' '}) && !ui.panels[1].hidden, 'Space activates a focused tab.');
check(!ui.tabs[1].fire('keydown', {key: 'Tab'}), 'Tab keeps native keyboard navigation.');
ui.window.location.search = '?tab=exchanging'; ui.window.location.hash = ''; ui.windowEvents.popstate();
check(!ui.panels[2].hidden && ui.panels[1].hidden, 'Browser back and forward restore the address-selected tab.');
ui.window.location.search = ''; ui.windowEvents.popstate(); check(!ui.panels[0].hidden, 'An address without a tab returns to Voting.');
ui.window.location.search = '?tab=discord'; ui.windowEvents.popstate(); check(!ui.panels[3].hidden, 'The address-selected Discord tab is restored.');
ui.window.location.hash = '#commerce-exchange-history'; ui.windowEvents.hashchange();
check(!ui.panels[2].hidden && ui.targets['commerce-exchange-history'].open, 'A history anchor reveals its tab and expands history.');
ui.window.location.hash = '#commerce-vote-sites'; ui.windowEvents.hashchange(); check(!ui.panels[0].hidden, 'Voting anchors reopen Voting.');
ui.window.location.hash = '#commerce-social-shares'; ui.windowEvents.hashchange(); check(!ui.panels[1].hidden, 'Sharing anchors reopen Sharing.');
ui.window.location.hash = '#commerce-packages'; ui.windowEvents.hashchange(); check(!ui.panels[2].hidden, 'Package anchors reopen Exchanging.');
ui.window.location.hash = '#commerce-discord-link'; ui.windowEvents.hashchange(); check(!ui.panels[3].hidden, 'Discord anchors reveal the linked identity panel.');
ui = setup('sharing', {search: '?tab=exchanging'}); check(!ui.panels[1].hidden, 'Server-selected validation errors remain on their action tab.');
ui = setup('voting', {hash: '#commerce-packages'}); check(!ui.panels[2].hidden, 'Existing deep package links reveal Exchanging on initial load.');
ui = setup('unknown', {search: '?tab=invalid', hash: '#%broken'}); check(!ui.panels[0].hidden, 'Unknown tabs and malformed fragments safely fall back to Voting.');
vm.runInNewContext(source, {document: {querySelector: () => null}, window: {}}); checks++;
console.log('PASS: ' + checks + ' Community Rewards tab behavior checks. No requests or account changes.');
