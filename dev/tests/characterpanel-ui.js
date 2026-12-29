'use strict';
// Production interaction code with an isolated DOM simulation; no server calls.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const actions = ['addstats', 'resetstats', 'reset', 'grandreset', 'clearpk', 'unstick', 'rename', 'classchange'];
const handlers = {}, requests = [], scrolls = [], navigations = [];
function listen(collection, name, fn) { const previous = collection[name]; collection[name] = previous ? event => { previous(event); fn(event); } : fn; }
let root, mode = 'ok', responseState, release, focused, checks = 0;
const location = { href: 'http://localhost/usercp/character/?service=reset', assign(url) { navigations.push(url); } };
const history = { state: null, replaceState(state, unused, url) { this.state = state; location.href = url; } };
function makeStats(available, leadership) {
    const inputs = ['Strength', 'Dexterity', 'Vitality', 'Energy'].concat(leadership ? ['Leadership'] : []).map(name => ({ name, value: '0', error: '', setCustomValidity(message) { this.error = message; } }));
    const remaining = { textContent: '' }, used = { textContent: '' }, error = { textContent: 'Not enough available points.', hidden: true };
    const budget = { classList: { toggle(name, active) { this[name] = active; } } };
    return { inputs, remaining, used, error, budget, dataset: { cpStatPoints: String(available), cpPointsLocale: 'en' },
        querySelectorAll(selector) { if (selector === '[data-cp-stat-input]') return inputs; throw new Error('Unexpected stat selector: ' + selector); },
        querySelector(selector) { return { '[data-cp-points-remaining]': remaining, '[data-cp-points-used]': used, '[data-cp-points-error]': error, '[data-cp-points-budget]': budget }[selector]; }
    };
}
function makeRoot(selected = 'reset', allowed = actions, available = 2000, leadership = false) {
    const cards = allowed.map(action => ({ dataset: { cpServicePanel: action }, hidden: action !== selected, draft: '' }));
    const links = allowed.map(action => ({
        dataset: action === 'market' ? { cpServiceName: action } : { cpService: action, cpServiceName: action }, href: 'http://localhost/usercp/character/?char=Alpha&service=' + action, target: '', attributes: {},
        classList: { toggle(name, active) { this[name] = active; } },
        setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
        focus(options) { focused = { service: action, options }; }
    }));
    const controls = [{ disabled: false, isConnected: true }, { disabled: true, isConnected: true }];
    const inputs = [{ value: selected }, { value: selected }];
    const stats = makeStats(available, leadership);
    const result = {
        cards, links, controls, inputs, stats, dataset: { selectedService: selected }, attributes: {},
        querySelectorAll(selector) {
            if (selector === '[data-cp-stat-form]') return allowed.includes('addstats') ? [stats] : [];
            if (selector === '[data-cp-service-panel]') return cards;
            if (selector === '[data-cp-service]' || selector === '.cp-service-link') return links;
            if (selector === '[data-character-picker] input[name="service"]') return inputs;
            if (selector === 'button,select') return controls;
            throw new Error('Unexpected selector: ' + selector);
        },
        querySelector(selector) {
            if (selector === '.cp-character.active') return { focus(options) { focused = { character: true, options }; } };
            if (selector === '.cp-service-link[aria-current]') return links.find(link => link.attributes['aria-current']);
            throw new Error('Unexpected selector: ' + selector);
        },
        setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
        replaceWith(next) { controls.forEach(control => { control.isConnected = false; }); root = next; }
    };
    links.find(link => link.dataset.cpServiceName === selected).setAttribute('aria-current', 'true');
    return result;
}
root = makeRoot();
const fetch = async (url, options) => {
    requests.push({ url, options });
    if (mode === 'fail') throw new Error('Offline');
    if (mode === 'pending') await new Promise(resolve => { release = resolve; });
    const service = options.method === 'POST' ? options.body.values.character_action : new URL(url).searchParams.get('service');
    responseState = { service, disabled: mode === 'disabled', missing: mode === 'login', points: new URL(url).searchParams.get('char') === 'Beta' ? 750 : 2000 };
    return { ok: true, url: mode === 'login' ? 'http://localhost/login/' : url, text: async () => 'fixture' };
};
const document = { getElementById: () => root, addEventListener(name, fn) { listen(handlers, name, fn); } };
const window = { location, fetch, DOMParser: true, scrollX: 0, scrollY: 520, scrollTo(x, y) { scrolls.push([x, y]); } };
const context = { window, document, history, fetch, URL,
    FormData: class { constructor(form) { this.values = Object.assign({}, form.values); } forEach(fn) { Object.entries(this.values).forEach(([key, value]) => fn(value, key)); } },
    DOMParser: class { parseFromString() { return { getElementById() { if (responseState.missing) return null;return makeRoot(responseState.disabled ? 'reset' : responseState.service, responseState.disabled ? actions.filter(action => action !== 'clearpk') : actions, responseState.points); } }; } }
};
const source = fs.readFileSync(require('path').join(__dirname, '../../templates/default/js/characterpanel.js'), 'utf8');
vm.runInNewContext(source, context);
function check(ok, label) { assert(ok, label); checks++; console.log('OK: ' + label); }
const tick = () => new Promise(resolve => setImmediate(resolve));
function choose(action, extra = {}) {
    let prevented = false;
    const link = root.links.find(item => item.dataset.cpService === action);
    handlers.click(Object.assign({ button: 0, target: { closest: () => link }, preventDefault() { prevented = true; } }, extra));
    return prevented;
}
function form(method, values, valid = true) { return { method, values, action: 'http://localhost/usercp/character/?service=' + root.dataset.selectedService, closest: () => root, reportValidity: () => valid }; }
function submit(target, cancelled = false) { handlers.submit({ target, defaultPrevented: cancelled, preventDefault() {} }); }
function input(stats, index, value, targetHandlers = handlers) { stats.inputs[index].value = value; targetHandlers.input({ target: { closest: () => stats } }); }
(async function () {
    check(root.stats.remaining.textContent === '2,000' && root.stats.used.textContent === '0', 'Point counter starts with this character’s available points');
    input(root.stats, 0, '100');input(root.stats, 1, '250');
    check(root.stats.remaining.textContent === '1,650' && root.stats.used.textContent === '350', 'Typing in multiple stat fields updates remaining and planned points immediately');
    input(root.stats, 0, '');input(root.stats, 1, '0');
    check(root.stats.remaining.textContent === '2,000' && root.stats.used.textContent === '0', 'Clearing or reducing fields returns points to the preview');
    input(root.stats, 2, '2000');
    check(root.stats.remaining.textContent === '0' && root.stats.error.hidden && !root.stats.inputs[0].error, 'Exactly the available total is valid');
    input(root.stats, 3, '1');
    check(root.stats.remaining.textContent === '0' && root.stats.used.textContent === '2,001' && !root.stats.error.hidden && root.stats.inputs[0].error && root.stats.budget.classList['cp-points-over'], 'Overspending shows a warning and makes the form invalid');
    const overBudget = form('post', { character_action: 'addstats' });overBudget.reportValidity = () => root.stats.inputs.every(field => !field.error);submit(overBudget);
    check(requests.length === 0, 'Over-budget allocation sends no action request');
    input(root.stats, 2, '0');input(root.stats, 3, '0');
    check(root.stats.error.hidden && !root.stats.inputs[0].error && !root.stats.budget.classList['cp-points-over'], 'Correcting the total clears the warning and validation state');
    input(root.stats, 0, '120');choose('addstats');choose('reset');choose('addstats');
    check(root.stats.remaining.textContent === '1,880' && root.stats.inputs[0].value === '120', 'Menu changes retain both the allocation draft and remaining-points preview');
    choose('grandreset');
    check(root.cards.filter(card => !card.hidden).length === 1 && root.cards.find(card => !card.hidden).dataset.cpServicePanel === 'grandreset', 'Menu displays exactly the chosen service');
    check(root.links.filter(link => link.attributes['aria-current']).length === 1 && root.links.find(link => link.attributes['aria-current']).dataset.cpService === 'grandreset', 'Menu selection is accessible and unambiguous');
    check(requests.length === 0, 'Choosing a menu option sends no action or game request');
    check(root.inputs.every(input => input.value === 'grandreset') && location.href.includes('service=grandreset'), 'Character picker fields and reload URL preserve the service');
    root.cards.find(card => card.dataset.cpServicePanel === 'rename').draft = 'NewName';
    choose('rename');choose('reset');choose('rename');
    check(root.cards.find(card => card.dataset.cpServicePanel === 'rename').draft === 'NewName', 'Changing services retains unfinished form values');
    check(!choose('reset', { ctrlKey: true }) && root.dataset.selectedService === 'rename', 'Modified clicks keep normal new-tab behavior');
    submit(form('get', { char: 'Beta', service: root.inputs[0].value }));await tick();
    check(requests[0].url.includes('char=Beta') && requests[0].url.includes('service=rename') && root.dataset.selectedService === 'rename' && root.cards.filter(card => !card.hidden).length === 1, 'Character changes retain one selected service after replacement');
    check(root.stats.remaining.textContent === '750' && root.stats.used.textContent === '0', 'Character replacement initializes the newly selected character’s point balance');
    check(focused.character && focused.options.preventScroll && scrolls[0][1] === 520, 'Character replacement restores focus and scrolling');
    choose('clearpk');mode = 'pending';
    const post = form('post', { character_action: 'clearpk', character: 'Beta', csrf_token: 'fixture-csrf', request_id: 'fixture-request' });
    submit(post);submit(post);choose('reset');
    check(requests.length === 2 && root.dataset.selectedService === 'clearpk' && root.attributes['aria-busy'] === 'true', 'Busy state prevents duplicate submissions and service changes');
    check(requests[1].options.method === 'POST' && requests[1].options.body.values.csrf_token === 'fixture-csrf' && requests[1].options.body.values.request_id === 'fixture-request' && requests[1].options.body.values.character === 'Beta', 'Submitting the selected form preserves action, character, CSRF and request nonce');
    release();await tick();mode = 'ok';
    check(root.dataset.selectedService === 'clearpk' && focused.service === 'clearpk' && !root.attributes['aria-busy'], 'Completion retains the selected service and restores its menu focus');
    check(!root.controls[0].disabled && root.controls[1].disabled, 'Previously disabled controls remain disabled');
    submit(form('post', { character_action: 'clearpk' }, false));submit(post, true);
    check(requests.length === 2, 'Invalid or already cancelled forms are not submitted');
    mode = 'fail';submit(post);await tick();
    check(requests.length === 3 && navigations.length === 1 && navigations[0].includes('service=clearpk') && !root.controls[0].disabled && root.controls[1].disabled, 'Transport failure reloads safely without repeating the POST or losing service choice');
    mode = 'disabled';submit(form('get', { char: 'Alpha', service: 'clearpk' }));await tick();
    check(root.dataset.selectedService === 'reset' && root.cards.filter(card => !card.hidden).length === 1 && !root.links.some(link => link.dataset.cpService === 'clearpk'), 'A service disabled during refresh falls back to the server selection');
    mode = 'login';submit(form('get', { char: 'Alpha', service: 'reset' }));await tick();
    check(navigations.at(-1) === 'http://localhost/login/', 'Expired authentication follows the server login redirect');
    root = makeRoot('market', actions.concat('market'));choose('reset');
    check(root.links.filter(link => link.attributes['aria-current']).length === 1 && !root.links.find(link => link.dataset.cpServiceName === 'market').attributes['aria-current'], 'Leaving the market clears its selection and preserves one active service');
    const fallbackHandlers = {};
    root = makeRoot('addstats', actions, 1000, true);
    vm.runInNewContext(source, Object.assign({}, context, { window: { fetch: null, DOMParser: null }, document: { getElementById: () => root, addEventListener(name, fn) { fallbackHandlers[name] = fn; } } }));
    input(root.stats, 0, '100', fallbackHandlers);input(root.stats, 4, '300', fallbackHandlers);
    check(root.stats.remaining.textContent === '600' && root.stats.used.textContent === '400', 'Command points are included for Dark Lord characters');
    check(typeof fallbackHandlers.input === 'function' && typeof fallbackHandlers.click === 'function' && !fallbackHandlers.submit, 'Browsers without fetch keep point counting and market tabs while forms use server navigation');
    root = makeRoot('addstats', actions, 0);vm.runInNewContext(source, Object.assign({}, context, { window: {} }));
    check(root.stats.remaining.textContent === '0', 'A character with no available points starts at zero');
    console.log(checks + ' character menu interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
