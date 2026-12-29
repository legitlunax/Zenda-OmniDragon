'use strict';
/** Source-only Workshop interactions in an inert DOM/vm. No CMS bootstrap, network, database or file writes. */
const fs = require('fs'), path = require('path'), vm = require('vm');
const theme = process.argv.includes('--globalmu') ? 'GlobalMu' : 'default';
const source = fs.readFileSync(path.join(__dirname, '../../templates', theme, 'js/workshop.js'), 'utf8');
let checks = 0;
function check(condition, label) { if (!condition) throw new Error('FAIL: ' + label); checks++; }
function node(extra = {}) {
    const events = {}, attrs = extra.attributes || {}, classes = new Set(); let text = '';
    const result = Object.assign({value: '', checked: false, disabled: false, hidden: false, open: false, innerHTML: '', style: {}, children: [],
        classList: {add(...names) { names.forEach(name => classes.add(name)); }, remove(...names) { names.forEach(name => classes.delete(name)); }, contains: name => classes.has(name), toggle(name, enabled) { const state = enabled === undefined ? !classes.has(name) : enabled; if (state) classes.add(name); else classes.delete(name); return state; }},
        addEventListener(name, fn) { (events[name] = events[name] || []).push(fn); },
        fire(name, options = {}) { const event = Object.assign({type: name, target: result, preventDefault() { this.defaultPrevented = true; }}, options); (events[name] || []).forEach(fn => fn(event)); return event; },
        getAttribute: name => Object.prototype.hasOwnProperty.call(attrs, name) ? String(attrs[name]) : null,
        setAttribute(name, value) { attrs[name] = String(value); }, removeAttribute(name) { delete attrs[name]; },
        querySelector: () => null, querySelectorAll: () => [], closest: () => null, matches: () => false,
        contains(other) { return result === other || result.children.includes(other); },
        appendChild(child) { result.children.push(child); return child; },
        getBoundingClientRect: () => ({left: 20, top: 20, width: 280, height: 440}),
        setCustomValidity(message) { result.validity = message; }, reportValidity() { result.reported = true; }
    }, extra);
    Object.defineProperty(result, 'textContent', {get() { return text; }, set(value) { text = String(value); result.children = []; result.innerHTML = ''; }});
    return result;
}
function setup(withForm = true) {
    const root = node(), form = node(), staged = node(), stageEmpty = node(), count = node(), error = node(), button = node({innerHTML: 'Begin mix <span>✧</span>'});
    const boxes = [node(), node(), node()];
    const items = ['4', '9', '14'].map((slot, index) => node({value: slot, disabled: slot === '14',
        closest: selector => selector === '[data-workshop-slot]' ? boxes[index] : null,
        matches: selector => selector === 'input[name="slots[]"]'}));
    const roles = [node({matches: selector => selector === '[data-workshop-binding]'}), node({matches: selector => selector === '[data-workshop-binding]'})];
    const templates = {};
    ['4', '9', '14'].forEach(slot => { templates[slot] = {content: {cloneNode(deep) { if (!deep) throw new Error('Expected deep clone'); return node({clonedSlot: slot}); }}}; });
    form.querySelector = selector => selector === '[data-workshop-submit]' ? button : templates[(selector.match(/data-workshop-stage-template="(\d+)"/) || [])[1]] || null;
    form.querySelectorAll = selector => selector === 'input[name="slots[]"]' ? items : selector === '[data-workshop-binding]' ? roles : [];
    const search = node(), category = node(), recipeCount = node(), noRecipes = node();
    let mixLoads = 0;
    const mixSelector = node({form: {requestSubmit() { mixLoads++; }}});
    const recipes = [node({attributes: {'data-workshop-search': 'dragon fusion excellent blade', 'data-workshop-category': 'Item fusion', 'data-workshop-href': '/usercp/workshop/?tab=workbench&recipe=7'}}), node({attributes: {'data-workshop-search': 'material recycling coins', 'data-workshop-category': 'Item recycling', 'data-workshop-href': '/usercp/workshop/?tab=workbench&recipe=8'}})];
    const one = {'[data-workshop-form]': withForm ? form : null, '[data-workshop-staged]': withForm ? staged : null, '[data-workshop-stage-empty]': withForm ? stageEmpty : null, '[data-workshop-count]': count, '[data-workshop-selection-error]': error, '[data-workshop-recipe-filter]': search, '[data-workshop-category-filter]': category, '[data-workshop-recipe-count]': recipeCount, '[data-workshop-filter-empty]': noRecipes};
    one['[data-workshop-mix-selector]'] = mixSelector;
    root.querySelector = selector => one[selector] || null;
    root.querySelectorAll = selector => selector === '[data-workshop-recipe]' ? recipes : [];
    const body = node(), document = node({readyState: 'complete', body, documentElement: {clientWidth: 375, clientHeight: 667}});
    document.querySelector = selector => selector === '[data-workshop]' ? root : null;
    document.createElement = () => node();
    const navigation = [], frames = [], window = node({innerWidth: 375, innerHeight: 667, location: {assign: href => navigation.push(href)}, requestAnimationFrame: callback => { frames.push(callback); return frames.length; }});
    vm.runInNewContext(source, {document, window});
    function itemCard() {
        const summary = node(), tooltip = node({innerHTML: '<strong>Excellent blade</strong><dl><dt>Harmony</dt><dd>5</dd><dt>Sockets</dt><dd>1, 255, 2, 255, 255</dd></dl>'});
        const card = node({matches: selector => selector === '[data-workshop-card]'});
        const target = node({closest: selector => selector.split(',').map(s => s.trim()).includes('[data-workshop-card]') ? card : selector.split(',').map(s => s.trim()).includes('summary') ? summary : null});
        card.querySelector = selector => selector === 'summary' ? summary : selector === '.workshop-item-tooltip' ? tooltip : null;
        card.contains = element => [card, summary, target].includes(element);
        summary.closest = selector => selector.split(',').map(s => s.trim()).includes('[data-workshop-card]') ? card : selector.split(',').map(s => s.trim()).includes('summary') ? summary : null;
        return {card, summary, target, tooltip};
    }
    return {root, form, staged, stageEmpty, count, error, button, items, roles, boxes, search, category, recipes, recipeCount, noRecipes, document, window, navigation, floating: body.children[0], itemCard, mixSelector, mixLoads: () => mixLoads,
        frames() { while (frames.length) frames.shift()(); },
        change(target) { form.fire('change', {target}); }, submit: () => form.fire('submit'),
        remove(slot) { const target = node({attributes: {'data-workshop-remove': slot}}); target.closest = () => target; form.fire('click', {target}); }
    };
}
let ui = setup();
ui.mixSelector.fire('change');
check(ui.mixLoads() === 0, 'The empty mix placeholder does not navigate or submit a craft.');
ui.mixSelector.value = '7'; ui.mixSelector.fire('change');
check(ui.mixLoads() === 1 && !ui.button.disabled && ui.form.getAttribute('aria-busy') === null,
    'Changing the mix loads its separate navigation form without submitting the crafting form.');
check(ui.count.textContent === '0' && !ui.stageEmpty.hidden && ui.staged.children.length === 0, 'The empty Workbench starts with an empty stage and zero selected items.');
ui.items[0].checked = true; ui.change(ui.items[0]);
check(ui.count.textContent === '1' && ui.stageEmpty.hidden && ui.boxes[0].classList.contains('is-selected'), 'Selecting a warehouse item updates the stage count and visual selection.');
check(ui.staged.children.length === 1 && ui.staged.children[0].clonedSlot === '4', 'The selected item card is cloned from its inert server-rendered template.');
ui.roles[0].value = '9'; ui.change(ui.roles[0]);
check(ui.items[1].checked && ui.count.textContent === '2' && ui.staged.children.length === 2, 'Assigning a source or donor role also stages the corresponding warehouse item once.');
ui.items[2].checked = true; ui.change(ui.items[2]);
check(ui.count.textContent === '2' && !ui.boxes[2].classList.contains('is-selected'), 'Ineligible warehouse items never count as staged ingredients.');
ui.items[1].checked = false; ui.change(ui.items[1]);
check(ui.roles[0].value === '' && ui.count.textContent === '1', 'Unchecking a bound ingredient clears its role to prevent a hidden selected source.');
ui.roles[0].value = '4'; ui.roles[1].value = '4'; ui.change(ui.roles[1]);
check(ui.submit().defaultPrevented && ui.error.textContent.includes('different warehouse item') && ui.roles[0].reported && !ui.button.disabled, 'Duplicate preserved-item and donor roles block submission with a useful error.');
ui.roles[1].value = '9'; ui.change(ui.roles[1]);
check(ui.roles[0].validity === '' && ui.roles[1].validity === '' && ui.error.hidden, 'Changing a selection clears duplicate-role validation errors.');
ui.remove('4');
check(!ui.items[0].checked && ui.roles[0].value === '' && ui.count.textContent === '1' && ui.staged.children[0].clonedSlot === '9', 'Removing a staged item clears its checkbox and role while preserving other materials.');
check(!ui.submit().defaultPrevented && ui.button.disabled && ui.button.textContent === 'Mixing…' && ui.form.getAttribute('aria-busy') === 'true', 'A valid mix disables its button only after selection validation.');
ui.window.fire('pageshow');
check(!ui.button.disabled && ui.button.innerHTML.includes('Begin mix') && ui.form.getAttribute('aria-busy') === null, 'Returning through browser history restores the submit controls.');
ui = setup();
check(ui.submit().defaultPrevented && ui.error.textContent.includes('Select ingredients') && !ui.button.disabled, 'An empty mix cannot submit.');
ui.items[0].checked = true; ui.change(ui.items[0]);
ui.form.fire('submit', {defaultPrevented: true});
check(!ui.button.disabled && ui.form.getAttribute('aria-busy') === null, 'A submission cancelled by another handler never freezes the form.');
ui = setup(false);
check(ui.floating.getAttribute('role') === 'tooltip' && ui.floating.getAttribute('aria-hidden') === 'true', 'Recipe browsing initializes tooltips even without a mix form.');
ui.search.value = 'EXCELLENT'; ui.search.fire('input');
check(!ui.recipes[0].hidden && ui.recipes[1].hidden && ui.recipeCount.textContent === '1', 'Recipe search finds item names and ignores letter case.');
ui.category.value = 'Item recycling'; ui.category.fire('change');
check(ui.recipes.every(card => card.hidden) && !ui.noRecipes.hidden && ui.recipeCount.textContent === '0', 'Category and text filters combine and expose a clear empty state.');
ui.search.value = ''; ui.search.fire('input');
check(ui.recipes[0].hidden && !ui.recipes[1].hidden && ui.noRecipes.hidden, 'Clearing search restores recipes matching the category.');
ui.category.value = ''; ui.category.fire('change');
check(ui.recipes.every(card => !card.hidden) && ui.recipeCount.textContent === '2', 'Clearing all filters restores the recipe library.');
const blankTarget = node({closest: selector => selector === '[data-workshop-recipe]' ? ui.recipes[0] : null});
ui.root.fire('click', {target: blankTarget, button: 0});
check(ui.navigation[0] === '/usercp/workshop/?tab=workbench&recipe=7', 'Clicking the recipe card surface opens that recipe directly at the Workbench.');
ui.root.fire('click', {target: blankTarget, ctrlKey: true});
check(ui.navigation.length === 1, 'Modified recipe clicks preserve normal browser behavior.');
const interactiveTarget = node({closest: selector => selector === '[data-workshop-recipe]' ? ui.recipes[0] : selector === 'a,button,summary,details,input,select,label' ? node() : null});
ui.root.fire('click', {target: interactiveTarget});
check(ui.navigation.length === 1, 'Inspecting a recipe item does not accidentally navigate away.');
let item = ui.itemCard();
ui.root.fire('mouseover', {target: item.target, clientX: 360, clientY: 650});
check(ui.floating.classList.contains('is-visible') && ui.floating.innerHTML.includes('Harmony') && ui.floating.innerHTML.includes('Sockets'), 'Hovering an item shows the complete prepared stat tooltip.');
check(parseFloat(ui.floating.style.left) >= 12 && parseFloat(ui.floating.style.left) + 280 <= 363 && parseFloat(ui.floating.style.top) >= 12, 'Stat tooltips are clamped within the viewport.');
check(item.summary.getAttribute('aria-describedby') === 'workshop-floating-tooltip' && ui.floating.getAttribute('aria-hidden') === 'false', 'The visible tooltip is associated with its keyboard-accessible summary.');
ui.root.fire('mouseout', {target: item.target, relatedTarget: null});
check(!ui.floating.classList.contains('is-visible') && item.summary.getAttribute('aria-describedby') === null, 'Leaving an unpinned item hides its tooltip and clears the association.');
ui.root.fire('focusin', {target: item.summary});
check(ui.floating.classList.contains('is-visible'), 'Keyboard focus shows the same item stats as hovering.');
item.card.open = true; ui.root.fire('toggle', {target: item.card});
check(ui.floating.classList.contains('is-pinned') && ui.floating.classList.contains('is-visible'), 'Opening native item details pins a scrollable tooltip for touch inspection.');
ui.root.fire('mouseout', {target: item.target, relatedTarget: null});
check(ui.floating.classList.contains('is-visible'), 'A pinned touch tooltip stays open while the pointer leaves the image.');
ui.document.fire('keydown', {key: 'Escape'});
check(!item.card.open && !ui.floating.classList.contains('is-visible'), 'Escape closes both the native details state and floating tooltip.');
item.card.open = true; ui.root.fire('toggle', {target: item.card}); ui.document.fire('click', {target: node()});
check(!item.card.open && ui.floating.getAttribute('aria-hidden') === 'true', 'Tapping outside closes a pinned item inspection.');
ui.root.fire('focusin', {target: item.summary}); ui.window.fire('scroll');
check(!ui.floating.classList.contains('is-visible'), 'Scrolling clears detached tooltip positions.');
ui.root.fire('mousemove', {target: item.target, clientX: 140, clientY: 250});
check(ui.floating.classList.contains('is-visible') && ui.floating.innerHTML.includes('Sockets'), 'Pointer movement reacquires a hover tooltip dismissed by a queued scroll without requiring a mouse leave.');
ui.document.activeElement = item.summary; ui.root.fire('focusin', {target: item.summary});
ui.window.fire('scroll');
check(!ui.floating.classList.contains('is-visible'), 'Focused inspection clears its stale position immediately while the viewport scrolls.');
ui.frames();
check(ui.floating.classList.contains('is-visible') && !ui.floating.classList.contains('is-pinned') && item.summary.getAttribute('aria-describedby') === 'workshop-floating-tooltip', 'The same focused summary regains a correctly associated keyboard tooltip after scroll layout settles.');
ui.window.fire('scroll'); ui.document.fire('keydown', {key: 'Escape'}); ui.frames();
check(!ui.floating.classList.contains('is-visible'), 'Escape cancels a pending focused-tooltip reposition.');
ui.window.fire('scroll'); ui.frames();
check(!ui.floating.classList.contains('is-visible'), 'A later scroll does not reopen an inspection explicitly closed with Escape.');
ui.root.fire('focusin', {target: item.summary}); ui.window.fire('scroll'); ui.document.fire('click', {target: node()}); ui.frames();
check(!ui.floating.classList.contains('is-visible'), 'An outside click cancels a pending focused-tooltip reposition even if browser focus stays on the summary.');
ui.root.fire('focusin', {target: item.summary}); ui.window.fire('scroll'); ui.document.activeElement = node(); ui.frames();
check(!ui.floating.classList.contains('is-visible'), 'A scroll callback never reopens a tooltip after keyboard focus moves elsewhere.');
ui.document.activeElement = item.summary; item.card.open = true; ui.root.fire('toggle', {target: item.card}); ui.window.fire('scroll'); ui.frames();
check(!item.card.open && !ui.floating.classList.contains('is-visible'), 'Scrolling dismisses a pinned mobile inspection without reopening it from its still-focused summary.');
ui.root.fire('focusin', {target: item.summary}); ui.window.fire('scroll'); ui.window.fire('resize'); ui.frames();
check(!ui.floating.classList.contains('is-visible'), 'Resizing cancels any pending tooltip placement from an earlier scroll.');
console.log('PASS: ' + checks + ' Workshop UI checks. Source-only fake DOM; no CMS bootstrap, requests, SQL or writes.');
