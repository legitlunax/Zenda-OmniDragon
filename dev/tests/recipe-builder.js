'use strict';
/** Isolated production-editor interaction fixture. Only source reads and fake DOM/vm; no HTTP, SQL, files written or CMS bootstrap. */
const fs = require('fs'), path = require('path'), vm = require('vm');
const source = fs.readFileSync(path.join(__dirname, '../../admincp/js/commerce-recipes.js'), 'utf8');
let checks = 0;
function check(condition, label) { if (!condition) throw new Error('FAIL: ' + label); checks++; }
function node(properties = {}) {
    const listeners = {}, attributes = properties.attributes || {}, classes = new Set(properties.classes || []);
    return Object.assign({id: '', value: '', checked: false, innerHTML: '', textContent: '', hidden: false,
        classList: {contains: name => classes.has(name)},
        addEventListener: (name, fn) => { listeners[name] = fn; },
        getAttribute: name => Object.prototype.hasOwnProperty.call(attributes, name) ? String(attributes[name]) : null,
        querySelectorAll: () => [], closest: () => null, focus() { this.focused = true; },
        setCustomValidity(message) { this.validityMessage = message; },
        fire(name, event = {}) { const supplied = Object.assign({type: name, target: this, preventDefault() { this.defaultPrevented = true; }}, event); if (listeners[name]) listeners[name](supplied); return supplied; }
    }, properties);
}
function draft() { return {code: '', name: '', base_success_rate: 5000, max_success_rate: 8000, failure_behavior: 'BURN', is_enabled: false, restrictions: {}, components: []}; }
function recipe() {
    return {id: 8, code: 'synthetic', name: 'Synthetic Recipe', base_success_rate: 5000, max_success_rate: 9000, failure_behavior: 'KEEP', is_enabled: false, restrictions: {workshop_type: 'fusion'}, components: [
        {role: 'INGREDIENT', rules: {id: 'base', group: 0, index: 1, quantity: 1, max_level: 11}, weight: 1},
        {role: 'CURRENCY', rules: {code: 'COINS', amount: 30}, weight: 1},
        {role: 'INGREDIENT', rules: {id: 'donor', group: 0, min_index: 1, max_index: 10, quantity: 1}, weight: 1},
        {role: 'REWARD', rules: {source: 'base', quantity: 1, pool: 'result', set: {harmony: 7}, add_options: {excellent: 1}, merge: {sources: ['donor'], same_item: true, fields: {excellent: 'or', harmony: 'compatible'}}}, weight: 1}
    ]};
}
function setup(initial = draft(), raw) {
    const form = node(), details = node({open: false}), ids = {};
    const names = ['name', 'code', 'status', 'failure', 'base-rate', 'max-rate', 'active-from', 'active-until', 'workshop-type', 'limit-account', 'limit-character', 'min-level', 'max-level', 'luck-bonus', 'talisman-bonus', 'downgrade-levels', 'allow-extra'];
    names.forEach(name => { ids['recipe-field-' + name] = node({id: 'recipe-field-' + name}); });
    ['recipe-ingredients-list', 'recipe-currencies-list', 'recipe-rewards-list', 'recipe-ingredient-count', 'recipe-currency-count', 'recipe-reward-count', 'recipe-editor-status', 'recipe-workshop-description', 'recipe-header-rate-pill', 'recipe-badge-base-rate', 'recipe-badge-max-rate', 'recipe-downgrade-levels-wrap'].forEach(id => { ids[id] = node({id}); });
    const textarea = ids.recipe_json_textarea = node({id: 'recipe_json_textarea', value: raw === undefined ? JSON.stringify(initial) : raw, closest: selector => selector === 'details' ? details : null});
    const container = ids['commerce-recipe-builder'] = node({attributes: {'data-currencies': '["ZEN","COINS"]', 'data-image-assets': JSON.stringify({items: {'0:1': {url: '/sub/items/0_1.webp?v=abc', exact: true}}, categories: {0: '/sub/categories/0.svg'}, placeholder: '/sub/default.svg'})}, closest: selector => selector === 'form' ? form : null});
    // The editor walks the document for its own step buttons when it loads.
    // The fake needs that query too, or the harness fails before it tests
    // anything at all.
    // The document is already complete, so the editor must run immediately
    // rather than waiting for DOMContentLoaded. It may still register the
    // delegated change and click handlers it needs once it has started.
    const document = {readyState: 'complete', getElementById: id => ids[id] || null, querySelectorAll: () => [], querySelector: () => null,
        addEventListener(name) { if (name === 'DOMContentLoaded') throw new Error('Unexpected deferred ready handler'); }};
    vm.runInNewContext(source, {document});
    return {ids, form, details, textarea,
        state: () => JSON.parse(textarea.value),
        action(command, index = 0) { const button = node({attributes: {'data-recipe-action': command, 'data-index': index}}); button.closest = () => button; return container.fire('click', {target: button}); },
        input(role, index, field, value, options = {}) { const target = node(Object.assign({classes: ['recipe-input'], value: String(value), attributes: {'data-role': role, 'data-index': index, 'data-field': field}}, options)); return container.fire(options.eventType || 'input', {target}); },
        general(field, value, options = {}) { const target = ids['recipe-field-' + field]; target.value = String(value); Object.assign(target, options); return container.fire('input', {target}); },
        raw(value) { textarea.value = value; container.fire('input', {target: textarea}); },
        submit: () => form.fire('submit')
    };
}
let ui = setup();
check(ui.state().components.length === 0 && !ui.state().is_enabled, 'An empty disabled draft has no seeded gameplay recipe.');
check(ui.ids['recipe-ingredient-count'].textContent === 0 && ui.ids['recipe-reward-count'].textContent === 0, 'Empty component counters reflect the draft.');
check(ui.form.noValidate === true, 'Raw JSON can be submitted without stale visual controls blocking the form.');
ui.general('workshop-type', 'evolution');
check(ui.state().restrictions.workshop_type === 'evolution' && !ui.state().components.length, 'Choosing a category adds metadata without creating operations or prices.');
check(ui.ids['recipe-workshop-description'].textContent.includes('remaining stats'), 'Category guidance describes preserving item stats.');
ui.action('add-ingredient'); ui.action('add-ingredient');
check(ui.state().components[0].rules.id === 'ingredient_1' && ui.state().components[1].rules.id === 'ingredient_2', 'New ingredient IDs are stable and unique.');
ui.action('clone-ingredient', 0);
check(ui.state().components[1].rules.id === 'ingredient_3', 'Cloned ingredients receive a new ID.');
ui.action('add-currency'); ui.action('add-reward');
ui.action('remove-ingredient', 0);
check(ui.ids['recipe-currencies-list'].innerHTML.includes('data-index="2"') && ui.ids['recipe-rewards-list'].innerHTML.includes('data-index="3"'), 'Removing an ingredient refreshes positions in every component list.');
ui.input('CURRENCY', 2, 'amount', 75);
check(ui.state().components[2].rules.amount === 75 && ui.state().components[3].role === 'REWARD', 'Currency edits after removal target the correct component.');
ui.input('INGREDIENT', 0, 'index', 9); ui.input('INGREDIENT', 0, 'match_mode', 'range');
ui.input('INGREDIENT', 0, 'match_mode', 'range', {eventType: 'change'});
check(ui.state().components[0].rules.min_index === 9 && ui.state().components[0].rules.max_index === 9 && !('index' in ui.state().components[0].rules), 'Range selection is exclusive and repeated input/change events preserve its starting index.');
ui.input('INGREDIENT', 0, 'max_index', 12); ui.input('INGREDIENT', 0, 'max_additional', 3); ui.input('INGREDIENT', 0, 'excellent_mask', 5);
check(ui.state().components[0].rules.max_index === 12 && ui.state().components[0].rules.max_additional === 3 && ui.state().components[0].rules.excellent_mask === 5, 'Recycling ranges and option requirements serialize numerically.');
ui.input('INGREDIENT', 0, 'excellent', 0);
check(ui.state().components[0].rules.excellent === 0, 'Exact zero excellent mask can exclude excellent items from recycling.');
ui.input('INGREDIENT', 0, 'excellent', '');
check(!('excellent' in ui.state().components[0].rules), 'Clearing exact excellent mask accepts any mask without deleting required bits.');
ui.input('REWARD', 3, 'mode', 'currency'); ui.input('REWARD', 3, 'currency:code', 'COINS'); ui.input('REWARD', 3, 'currency:amount', 40); ui.input('REWARD', 3, 'quantity', 2);
check(ui.state().components[3].rules.currency.amount === 40 && ui.state().components[3].rules.quantity === 2 && !ui.state().components[3].rules.item, 'Currency rewards contain fixed amount and quantity without a hidden item.');
ui.input('REWARD', 3, 'mode', 'source'); ui.input('REWARD', 3, 'source', 'ingredient_3');
ui.input('REWARD', 3, 'set:luck', '1'); ui.input('REWARD', 3, 'set:group', '0'); ui.input('REWARD', 3, 'set:index', '8');
ui.input('REWARD', 3, 'increment:level', 1); ui.input('REWARD', 3, 'add_options:excellent', 16);
let output = ui.state().components[3].rules;
check(output.source === 'ingredient_3' && output.quantity === 1 && !output.currency && !output.item, 'Copying an ingredient uses exactly one output and no conflicting output kind.');
check(output.set.luck === true && output.set.group === 0 && output.set.index === 8 && output.increment.level === 1 && output.add_options.excellent === 16, 'Upgrade/evolution changes and additive excellent options use generic rules.');
check(!Object.prototype.hasOwnProperty.call(output, 'serial'), 'Source outputs leave serial allocation to the backend.');
ui.input('REWARD', 3, 'merge_enabled', '1'); ui.input('REWARD', 3, 'merge_source', 'ingredient_2', {checked: true});
ui.input('REWARD', 3, 'merge:excellent', 'or'); ui.input('REWARD', 3, 'merge:harmony', 'compatible'); ui.input('REWARD', 3, 'merge_same_item', '0');
output = ui.state().components[3].rules;
check(output.merge.sources[0] === 'ingredient_2' && output.merge.fields.excellent === 'or' && output.merge.fields.harmony === 'compatible' && output.merge.same_item === false, 'Fusion serializes explicit donor, identity and per-stat strategies.');
ui.input('REWARD', 3, 'set:group', ''); ui.input('REWARD', 3, 'merge:excellent', '');
output = ui.state().components[3].rules;
check(!('group' in output.set) && output.set.index === 8 && !('excellent' in output.merge.fields) && output.merge.fields.harmony === 'compatible', 'Clearing one change preserves other source and fusion rules.');
ui.input('REWARD', 3, 'increment:level', 99);
check(ui.state().components[3].rules.increment.level === 99, 'Out-of-range input is preserved for backend rejection, never silently clamped.');
ui = setup(recipe());
ui.input('REWARD', 3, 'set:luck', '0');
check(ui.state().components[3].rules.set.harmony === 7 && ui.state().components[3].rules.set.luck === false && ui.state().components[3].rules.merge.sources[0] === 'donor', 'Editing one loaded property preserves advanced rules.');
ui.input('REWARD', 3, 'set:sockets', '1,2,3,4,255');
check(JSON.stringify(ui.state().components[3].rules.set.sockets) === '[1,2,3,4,255]', 'Socket controls produce the canonical five-byte array.');
ui.input('REWARD', 3, 'set:sockets', '1,,3,4,5');
check(typeof ui.state().components[3].rules.set.sockets === 'string', 'Malformed socket entries are never silently turned into valid zero bytes.');
const dangerous = recipe(); dangerous.components[0].rules.id = '"><svg onload=bad()>';
ui = setup(dangerous);
check(!ui.ids['recipe-ingredients-list'].innerHTML.includes('<svg') && ui.ids['recipe-ingredients-list'].innerHTML.includes('&lt;svg'), 'Ingredient names are HTML escaped in generated markup.');
ui = setup(recipe());
const original = ui.textarea.value, invalid = '{"code": "unfinished"';
ui.raw(invalid); ui.action('add-reward');
check(ui.textarea.value === invalid && ui.ids['recipe-editor-status'].textContent.includes('preserved'), 'Visual actions preserve pending raw JSON.');
ui.action('sync-from-json');
check(ui.textarea.value === invalid && ui.ids['recipe-editor-status'].className.includes('is-error'), 'Invalid JSON re-sync reports an error without replacing the definition.');
check(ui.submit().defaultPrevented && ui.textarea.value === invalid && ui.details.open && ui.textarea.focused, 'Invalid JSON blocks submission and reveals the preserved raw editor.');
ui.raw(original); ui.action('sync-from-json');
check(!ui.ids['recipe-editor-status'].className.includes('is-error'), 'Corrected JSON can be re-synced into the editor.');
let revised = recipe(); revised.name = 'Raw updated'; revised.restrictions.workshop_type = 'recycling'; revised.components[3].rules = {currency: {code: 'COINS', amount: 17}, quantity: 1, pool: 'reward'};
ui.raw(JSON.stringify(revised));
check(!ui.submit().defaultPrevented && ui.state().name === 'Raw updated' && ui.state().components[3].rules.currency.amount === 17, 'Valid raw JSON submits directly with the entered changes.');
check(ui.ids['recipe-field-workshop-type'].value === 'recycling' && ui.ids['recipe-rewards-list'].innerHTML.includes('Configured currency reward'), 'Submitting valid raw JSON also updates visible controls.');
ui = setup(recipe()); revised = recipe(); revised.name = ''; const missingName = JSON.stringify(revised);
ui.raw(missingName); check(ui.submit().defaultPrevented, 'A raw recipe without a name cannot submit.'); ui.action('add-currency');
check(ui.textarea.value === missingName, 'A failed direct JSON submission keeps pending raw changes authoritative.');
ui = setup(draft(), '[]');
check(ui.textarea.value === '[]' && ui.ids['recipe-editor-status'].className.includes('is-error'), 'Invalid initial JSON is shown unchanged instead of loading a seeded fallback recipe.');
ui = setup(recipe()); ui.action('remove-currency', 1);
check(ui.ids['recipe-rewards-list'].innerHTML.includes('data-index="2"'), 'Removing a currency also refreshes output positions.');
ui = setup(recipe()); ui.input('REWARD', 3, 'mode', 'item'); ui.input('REWARD', 3, 'generation:level:min', 2); ui.input('REWARD', 3, 'generation:level:max', 5);
output = ui.state().components[3].rules;
check(output.item.serial === '0' && output.generation.level.min === 2 && output.generation.level.max === 5 && !output.source && !output.merge && !output.add_options, 'New-item generation remains available and switching kind removes incompatible transform rules.');
check(ui.ids['recipe-rewards-list'].innerHTML.includes('for="recipe-reward-3-item-level"'), 'Generated controls have associated labels.');
const phpNormalized = recipe();
phpNormalized.restrictions = [];
phpNormalized.components[3].rules.set = [];
phpNormalized.components[3].rules.increment = [];
phpNormalized.components[3].rules.add_options = [];
phpNormalized.components[3].rules.merge.fields = [];
ui = setup(phpNormalized);
ui.general('workshop-type', 'upgrade'); ui.input('REWARD', 3, 'set:luck', '1'); ui.input('REWARD', 3, 'increment:level', 1); ui.input('REWARD', 3, 'add_options:excellent', 8); ui.input('REWARD', 3, 'merge:excellent', 'or');
output = ui.state().components[3].rules;
check(ui.state().restrictions.workshop_type === 'upgrade' && output.set.luck && output.increment.level === 1 && output.add_options.excellent === 8 && output.merge.fields.excellent === 'or', 'PHP empty associative arrays become editable object rules without losing new properties.');
check(Array.isArray(output.merge.sources) && output.merge.sources[0] === 'donor', 'Object normalization preserves true donor lists.');
const phpItem = recipe(); phpItem.restrictions = []; phpItem.components[3].rules = {item: {group: 0, index: 0, serial: '0', sockets: []}, generation: [], quantity: 1};
ui = setup(phpItem); ui.input('REWARD', 3, 'generation:level:min', 1); ui.input('REWARD', 3, 'generation:level:max', 2);
check(ui.state().components[3].rules.generation.level.max === 2 && Array.isArray(ui.state().components[3].rules.item.sockets), 'Empty PHP generation maps accept ranges while sockets stay a list.');
ui = setup(recipe());
check(ui.ids['recipe-ingredients-list'].innerHTML.includes('/sub/items/0_1.webp?v=abc'), 'Exact ingredient cards consume server-resolved WebP URLs, including subdirectory and revision.');
check(ui.ids['recipe-ingredients-list'].innerHTML.includes('/sub/categories/0.svg'), 'Range ingredients use category representation.');
check(!ui.ids['recipe-ingredients-list'].innerHTML.includes('onerror='), 'Dynamic recipe images have no inline error handlers.');
console.log('PASS: ' + checks + ' isolated Workshop recipe editor checks. No browser requests, CMS bootstrap, SQL or writes.');
