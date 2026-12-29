/** Commerce Core Workshop: visual editor for generic recipe rules, live preview, item picker, template importer & table actions. */
(function () {
    'use strict';
    var GROUPS = ['Swords', 'Axes', 'Maces & Scepters', 'Spears', 'Bows & Crossbows', 'Staffs', 'Shields', 'Helms', 'Armors', 'Pants', 'Gloves', 'Boots', 'Wings, Orbs & Seeds', 'Pets, Rings & Pendants', 'Jewels & Consumables', 'Scrolls & Others'];
    var FAILURES = [['', 'Recipe default'], ['BURN', 'Destroy ingredients'], ['KEEP', 'Keep ingredients'], ['DOWNGRADE_ZERO', 'Reset level to +0'], ['DOWNGRADE_STEP', 'Drop configured levels'], ['DOWNGRADE_RANDOM', 'Random downgrade']];
    var TYPES = {
        upgrade: 'Improve a selected item with configured options, levels, materials and coin costs.',
        exchange: 'Consume configured items and deliver configured replacements.',
        crafting: 'Combine materials with configured rewards, success chances and failure rules.',
        recycling: 'Match a configured item range and return fixed item or currency rewards.',
        fusion: 'Copy one ingredient and combine explicitly selected stats from donor ingredients.',
        evolution: 'Copy an ingredient, change its item group or index and preserve its remaining stats.'
    };
    var NUMBERS = {group: 15, index: 511, level: 15, durability: 255, additional: 7, excellent: 63, ancient: 255, harmony: 255};
    var FLAGS = ['skill', 'luck', 'option380'];
    var MERGES = {level: 'max', durability: 'max', additional: 'max', skill: 'or', luck: 'or', excellent: 'or', option380: 'or', ancient: 'compatible', harmony: 'compatible', sockets: 'compatible'};
    
    var container, jsonTextarea, recipeState, jsonDirty = false;
    var catalogItems = {}, imageAssets = {items: {}, categories: {}, placeholder: ''};
    var pickerTarget = null; // { role: 'INGREDIENT'|'REWARD', index: number }

    function escape(value) { return String(value === undefined || value === null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function own(value, key) { return Object.prototype.hasOwnProperty.call(value, key); }
    function object(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
    function percent(value) { return ((parseInt(value, 10) || 0) / 100).toFixed(2) + '%'; }
    function title(field) { return field === 'option380' ? '380 option' : field.charAt(0).toUpperCase() + field.slice(1); }
    function defaultItem() { return {group: 0, index: 0, level: 0, durability: 1, serial: '0', skill: false, luck: false, additional: 0, excellent: 0, ancient: 0}; }
    function defaultRecipe() { return {code: '', name: '', base_success_rate: 5000, max_success_rate: 8000, failure_behavior: 'BURN', is_enabled: false, active_from: null, active_until: null, restrictions: {}, components: []}; }

    function getItemName(group, index) {
        var key = group + ':' + index;
        if (catalogItems && catalogItems[key]) return catalogItems[key];
        return (GROUPS[group] || ('Group ' + group)) + ' Item #' + index;
    }

    function getItemImageUrl(group, index) {
        var asset = imageAssets.items[group + ':' + index];
        return asset ? asset.url : getItemCategoryFallbackUrl(group);
    }

    function getItemCategoryFallbackUrl(group) {
        return imageAssets.categories[group] || imageAssets.placeholder;
    }

    function imageAttributes(category) {
        return ' data-commerce-image data-commerce-category="' + escape(category) + '" data-commerce-placeholder="' + escape(imageAssets.placeholder) + '"';
    }

    // Modal helpers
    function showModal(id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.display = 'block';
            document.body.classList.add('commerce-modal-open');
        }
    }

    function hideModal(id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.display = 'none';
            if (!document.querySelector('.commerce-modal[style*="display: block"]')) {
                document.body.classList.remove('commerce-modal-open');
            }
        }
    }

    function ruleObject(value, label) {
        if (Array.isArray(value) && value.length === 0) return {};
        if (!object(value)) throw new Error(label + ' must be a JSON object.');
        return value;
    }

    function parseJson() {
        var parsed;
        try { parsed = JSON.parse(jsonTextarea.value); }
        catch (error) { throw new Error('Recipe JSON is invalid. Correct it before saving or re-syncing.'); }
        if (!object(parsed) || !Array.isArray(parsed.components)) throw new Error('Recipe JSON must contain an object and a components array.');
        parsed.restrictions = parsed.restrictions === undefined ? {} : ruleObject(parsed.restrictions, 'Recipe restrictions');
        parsed.components.forEach(function (component) {
            if (!object(component) || ['INGREDIENT', 'CURRENCY', 'REWARD'].indexOf(component.role) === -1) throw new Error('Every component must have an ingredient, currency or reward role and a rules object.');
            component.rules = ruleObject(component.rules, 'Component rules');
            ['item', 'set', 'increment', 'add_options', 'currency', 'generation', 'merge'].forEach(function (field) {
                if (own(component.rules, field)) component.rules[field] = ruleObject(component.rules[field], 'Output ' + field + ' rules');
            });
            ['item', 'set'].forEach(function (field) {
                var properties = component.rules[field];
                if (properties && own(properties, 'sockets') && !Array.isArray(properties.sockets)) throw new Error('Socket properties must be a JSON array.');
            });
            if (component.rules.merge) {
                if (!Array.isArray(component.rules.merge.sources)) throw new Error('Fusion requires a donor sources array.');
                component.rules.merge.fields = ruleObject(component.rules.merge.fields, 'Fusion fields');
            }
            if (component.rules.generation) Object.keys(component.rules.generation).forEach(function (field) { component.rules.generation[field] = ruleObject(component.rules.generation[field], 'Generation range'); });
        });
        return parsed;
    }

    function notice(message, isError) {
        var target = document.getElementById('recipe-editor-status');
        if (target) { target.hidden = !message; target.textContent = message || ''; target.className = 'commerce-recipe-notice' + (isError ? ' is-error' : ''); }
        if (jsonTextarea && jsonTextarea.setCustomValidity) jsonTextarea.setCustomValidity(isError ? message : '');
    }

    function syncJson() {
        if (jsonDirty) return;
        var output = JSON.parse(JSON.stringify(recipeState));
        output.components.forEach(function (component) { if (component.role === 'REWARD' && object(component.rules.item)) component.rules.item.serial = '0'; });
        if (!output.active_from) output.active_from = null;
        if (!output.active_until) output.active_until = null;
        jsonTextarea.value = JSON.stringify(output, null, 2);
        renderLivePreview();
    }

    function currencies(current) {
        var result = [];
        try { result = JSON.parse(container.getAttribute('data-currencies') || '[]'); } catch (error) {}
        if (!Array.isArray(result)) result = [];
        if (current && result.indexOf(current) === -1) result.push(current);
        return [['', 'Choose a configured currency']].concat(result.map(function (code) { return [code, code]; }));
    }

    function ingredientOptions(current) {
        var options = [['', 'Choose an ingredient ID']];
        recipeState.components.forEach(function (component) { var r = component.rules; if (component.role === 'INGREDIENT' && r.id) options.push([r.id, r.id + ((r.quantity === undefined || r.quantity === 1) ? '' : ' (requires quantity 1)')]); });
        if (current && !options.some(function (entry) { return entry[0] === current; })) options.push([current, current + ' (missing ingredient)']);
        return options;
    }

    function control(role, index, field, label, value, settings) {
        settings = settings || {};
        var id = 'recipe-' + role.toLowerCase() + '-' + index + '-' + field.replace(/[^A-Za-z0-9_-]/g, '-');
        var attrs = ' id="' + id + '" class="form-control form-control-sm recipe-input" data-role="' + role + '" data-index="' + index + '" data-field="' + field + '"';
        var html = '<div class="commerce-recipe-field"><label for="' + id + '">' + escape(label) + '</label>';
        if (settings.options) {
            html += '<select' + attrs + '>';
            settings.options.forEach(function (option) { html += '<option value="' + escape(option[0]) + '"' + (String(value) === String(option[0]) ? ' selected' : '') + '>' + escape(option[1]) + '</option>'; });
            html += '</select>';
        } else {
            html += '<input' + attrs + ' type="' + (settings.type || 'number') + '" value="' + escape(value) + '"';
            ['min', 'max', 'maxlength', 'pattern', 'placeholder'].forEach(function (key) { if (settings[key] !== undefined) html += ' ' + key + '="' + escape(settings[key]) + '"'; });
            if (settings.readonly) html += ' readonly';
            html += '>';
        }
        if (settings.help) html += '<small>' + escape(settings.help) + '</small>';
        return html + '</div>';
    }

    function grid(contents) { return '<div class="commerce-recipe-fields">' + contents + '</div>'; }

    function cardHeader(label, role, index, group, itemIdx) {
        var lower = role.toLowerCase();
        var hasPicker = role === 'INGREDIENT' || (role === 'REWARD' && typeof group === 'number');
        var thumbHtml = '';
        if (hasPicker && typeof group === 'number' && typeof itemIdx === 'number') {
            var imgUrl = itemIdx < 0 ? getItemCategoryFallbackUrl(group) : getItemImageUrl(group, itemIdx);
            var fbUrl = getItemCategoryFallbackUrl(group);
            thumbHtml = '<div class="commerce-recipe-thumb-container mr-2" title="' + escape(getItemName(group, itemIdx)) + '"><img src="' + escape(imgUrl) + '" alt="' + escape(label) + '"' + imageAttributes(fbUrl) + '></div>';
        }

        return '<div class="commerce-recipe-card" data-global-index="' + index + '">' +
            '<div class="commerce-recipe-card-header">' +
            '<div class="d-flex align-items-center">' + thumbHtml + '<div class="commerce-recipe-card-title">' + escape(label) + '</div></div>' +
            '<div class="btn-group btn-group-sm">' +
            (hasPicker ? '<button type="button" class="btn btn-outline-info btn-xs mr-1" data-recipe-action="pick-item" data-role="' + role + '" data-index="' + index + '" title="Select item from Catalog / Gallery"><i class="fas fa-images mr-1"></i> Pick Item</button>' : '') +
            (role === 'CURRENCY' ? '' : '<button type="button" class="btn btn-outline-secondary btn-xs mr-1" data-recipe-action="clone-' + lower + '" data-index="' + index + '" aria-label="Duplicate ' + escape(label) + '" title="Duplicate"><i class="fas fa-copy"></i></button>') +
            '<button type="button" class="btn btn-outline-danger btn-xs" data-recipe-action="remove-' + lower + '" data-index="' + index + '" aria-label="Remove ' + escape(label) + '" title="Remove"><i class="fas fa-trash"></i></button>' +
            '</div></div>';
    }

    function empty(message) { return '<div class="commerce-recipe-empty-box">' + escape(message) + '</div>'; }
    function groupOptions() { return GROUPS.map(function (name, index) { return [index, index + ' - ' + name]; }); }
    function flagOptions(optional) { return (optional ? [['', 'Preserve source value']] : []).concat([['0', 'No'], ['1', 'Yes']]); }

    function renderIngredients() {
        var html = '', count = 0;
        recipeState.components.forEach(function (component, index) {
            if (component.role !== 'INGREDIENT') return;
            var r = component.rules, ranged = own(r, 'min_index') || own(r, 'max_index');
            var grp = typeof r.group === 'number' ? r.group : 0;
            var idx = typeof r.index === 'number' ? r.index : (ranged ? (r.min_index || 0) : 0);
            var itemName = ranged ? (GROUPS[grp] || 'Group ' + grp) + ' (' + (r.min_index || 0) + '–' + (r.max_index || 0) + ')' : getItemName(grp, idx);
            var headerTitle = 'Ingredient #' + (++count) + ' · ' + itemName + (r.id ? ' [' + r.id + ']' : '');

            html += cardHeader(headerTitle, 'INGREDIENT', index, grp, ranged ? -1 : idx);
            html += grid(control('INGREDIENT', index, 'id', 'Ingredient ID', r.id || '', {type: 'text', maxlength: 30, pattern: '[A-Za-z][A-Za-z0-9_-]{0,29}', help: 'Stable name used by copied outputs and fusion donors.'}) +
                control('INGREDIENT', index, 'group', 'Item group', grp, {options: groupOptions()}) +
                control('INGREDIENT', index, 'match_mode', 'Item selection', ranged ? 'range' : 'exact', {options: [['exact', 'One item index'], ['range', 'Inclusive index range']]}) +
                (ranged ? control('INGREDIENT', index, 'min_index', 'Minimum item index', r.min_index, {min: 0, max: 511}) + control('INGREDIENT', index, 'max_index', 'Maximum item index', r.max_index, {min: 0, max: 511}) : control('INGREDIENT', index, 'index', 'Item index', idx, {min: 0, max: 511})) +
                control('INGREDIENT', index, 'quantity', 'Required quantity', r.quantity === undefined ? 1 : r.quantity, {min: 1, max: 240}) +
                control('INGREDIENT', index, 'min_level', 'Minimum level', r.min_level === undefined ? 0 : r.min_level, {min: 0, max: 15}) +
                control('INGREDIENT', index, 'max_level', 'Maximum level', r.max_level === undefined ? '' : r.max_level, {min: 0, max: 15, placeholder: 'Profile maximum'}) +
                control('INGREDIENT', index, 'skill', 'Required skill', r.skill === undefined ? 'any' : (r.skill ? '1' : '0'), {options: [['any', 'Any'], ['0', 'Without skill'], ['1', 'With skill']]}) +
                control('INGREDIENT', index, 'luck', 'Required luck', r.luck === undefined ? 'any' : (r.luck ? '1' : '0'), {options: [['any', 'Any'], ['0', 'Without luck'], ['1', 'With luck']]}) +
                control('INGREDIENT', index, 'min_additional', 'Minimum additional option', r.min_additional === undefined ? '' : r.min_additional, {min: 0, max: 7, placeholder: 'Any'}) +
                control('INGREDIENT', index, 'max_additional', 'Maximum additional option', r.max_additional === undefined ? '' : r.max_additional, {min: 0, max: 7, placeholder: 'Any'}) +
                control('INGREDIENT', index, 'excellent_mask', 'Required excellent bits', r.excellent_mask === undefined ? '' : r.excellent_mask, {min: 0, max: 63, help: 'Bit mask: all specified options must be present.'}) +
                control('INGREDIENT', index, 'excellent', 'Exact excellent mask (optional)', r.excellent === undefined ? '' : r.excellent, {min: 0, max: 63, placeholder: 'Any', help: '0 requires no excellent options. Leave blank to accept any mask.'}) +
                control('INGREDIENT', index, 'bonus_bps', 'Success bonus (basis points)', r.bonus_bps || '', {min: 0, max: 10000, placeholder: 'None'}) +
                control('INGREDIENT', index, 'failure_behavior', 'Failure rule override', r.failure_behavior || '', {options: FAILURES}) +
                control('INGREDIENT', index, 'downgrade_levels', 'Downgrade levels override', r.downgrade_levels === undefined ? '' : r.downgrade_levels, {min: 1, max: 15, placeholder: 'Recipe default'}));
            html += '</div>';
        });
        document.getElementById('recipe-ingredients-list').innerHTML = html || empty('Add item requirements. Use exact items or a configured range for recycling.');
        document.getElementById('recipe-ingredient-count').textContent = count;
        var stepBadge = document.getElementById('step-badge-ingredients');
        if (stepBadge) stepBadge.textContent = count;
    }

    function renderCurrencies() {
        var html = '', count = 0;
        recipeState.components.forEach(function (component, index) {
            if (component.role !== 'CURRENCY') return;
            var r = component.rules;
            html += cardHeader('Currency cost #' + (++count) + (r.code ? ' · ' + r.code : ''), 'CURRENCY', index) + grid(control('CURRENCY', index, 'code', 'Configured currency', r.code || '', {options: currencies(r.code)}) + control('CURRENCY', index, 'amount', 'Amount charged per attempt', r.amount, {min: 1, max: 2000000000})) + '</div>';
        });
        document.getElementById('recipe-currencies-list').innerHTML = html || empty('Add optional coin costs. Materials are defined in item ingredients.');
        document.getElementById('recipe-currency-count').textContent = count;
        var stepBadge = document.getElementById('step-badge-currencies');
        if (stepBadge) stepBadge.textContent = count;
    }

    function renderSet(index, values, source) {
        var html = '';
        Object.keys(NUMBERS).forEach(function (field) {
            var attributes = {min: 0, max: NUMBERS[field], placeholder: source ? 'Preserve' : ''};
            // The raw byte bound stays, but the operator is told which values
            // are the ancient types a GameServer reads.
            if (field === 'ancient') attributes.help = 'The ancient option is a type: an ancient item carries type 5 or type 6.';
            html += control('REWARD', index, (source ? 'set:' : 'item:') + field, (source ? 'Set ' : '') + title(field), values[field] === undefined ? '' : values[field], attributes);
        });
        FLAGS.forEach(function (field) { html += control('REWARD', index, (source ? 'set:' : 'item:') + field, (source ? 'Set ' : '') + title(field), values[field] === undefined && source ? '' : (values[field] ? '1' : '0'), {options: flagOptions(source)}); });
        html += control('REWARD', index, (source ? 'set:' : 'item:') + 'sockets', (source ? 'Set ' : '') + 'Sockets', values.sockets === undefined ? '' : (Array.isArray(values.sockets) ? (values.sockets.length ? values.sockets.join(',') : '[]') : values.sockets), {type: 'text', maxlength: 19, placeholder: source ? 'Preserve' : '[]', help: '[] clears sockets; otherwise enter five bytes, e.g. 255,255,255,255,255.'});
        return grid(html);
    }

    function renderSource(index, rules) {
        var html = grid(control('REWARD', index, 'source', 'Source ingredient ID', rules.source || '', {options: ingredientOptions(rules.source)}));
        html += '<p class="commerce-recipe-help">Copies every source stat. Only configured changes below are applied; delivery allocates a fresh server serial. Source and donor ingredients each require quantity 1.</p>';
        var additions = rules.add_options || {};
        html += grid(control('REWARD', index, 'add_options:excellent', 'Excellent bits to add', additions.excellent === undefined ? '' : additions.excellent, {min: 0, max: 63, placeholder: 'No added options', help: 'Adds these bits while preserving every existing excellent option.'}));
        html += '<details class="commerce-recipe-detail"' + (rules.set && Object.keys(rules.set).length ? ' open' : '') + '><summary>Set selected item properties</summary>' + renderSet(index, rules.set || {}, true) + '</details>';
        var increment = rules.increment || {}, fields = '';
        ['level', 'durability', 'additional'].forEach(function (field) { fields += control('REWARD', index, 'increment:' + field, 'Add to ' + title(field), increment[field] === undefined ? '' : increment[field], {min: 1, max: NUMBERS[field], placeholder: 'No change'}); });
        html += '<details class="commerce-recipe-detail"' + (Object.keys(increment).length ? ' open' : '') + '><summary>Increase selected values</summary>' + grid(fields) + '<p class="commerce-recipe-help">Increases must fit the emulator limits. Values above the limit reject the attempt.</p></details>';
        var merge = rules.merge;
        html += '<details class="commerce-recipe-detail"' + (merge ? ' open' : '') + '><summary>Optional fusion from donor ingredients</summary>';
        html += grid(control('REWARD', index, 'merge_enabled', 'Donor fusion', merge ? '1' : '0', {options: [['0', 'Disabled'], ['1', 'Enabled']]}));
        if (merge) {
            var options = ingredientOptions(''), donors = Array.isArray(merge.sources) ? merge.sources : [];
            donors.forEach(function (id) { if (!options.some(function (entry) { return entry[0] === id; })) options.push([id, id + ' (missing ingredient)']); });
            html += '<fieldset class="commerce-recipe-donors"><legend>Donor ingredient IDs</legend>';
            options.forEach(function (option, donorIndex) {
                if (!option[0] || option[0] === rules.source) return;
                var id = 'recipe-donor-' + index + '-' + donorIndex;
                html += '<label for="' + id + '"><input id="' + id + '" type="checkbox" class="recipe-input" data-role="REWARD" data-index="' + index + '" data-field="merge_source" value="' + escape(option[0]) + '"' + (donors.indexOf(option[0]) !== -1 ? ' checked' : '') + '> ' + escape(option[1]) + '</label>';
            });
            html += '</fieldset>' + grid(control('REWARD', index, 'merge_same_item', 'Donor item identity', merge.same_item === false ? '0' : '1', {options: [['1', 'Require the same group and index'], ['0', 'Allow different configured items']]}));
            var mergeFields = merge.fields || {}, controls = '';
            Object.keys(MERGES).forEach(function (field) {
                var strategy = MERGES[field], label = strategy === 'max' ? 'Use highest value' : (strategy === 'or' ? 'Combine enabled options' : 'Combine only compatible values');
                controls += control('REWARD', index, 'merge:' + field, title(field), mergeFields[field] || '', {options: [['', 'Preserve source value'], [strategy, label]]});
            });
            html += grid(controls) + '<p class="commerce-recipe-help">Select each stat to combine. Ancient, harmony and sockets reject conflicting nonempty values. Unselected stats stay as on the source item.</p>';
        }
        return html + '</details>';
    }

    function renderGeneration(index, rules) {
        var gen = rules.generation || {}, html = '';
        ['level', 'durability', 'additional', 'excellent'].forEach(function (field) {
            var range = gen[field] || {};
            html += control('REWARD', index, 'generation:' + field + ':min', 'Random ' + title(field) + ' minimum', range.min === undefined ? '' : range.min, {min: 0, max: NUMBERS[field], placeholder: 'Set both bounds'});
            html += control('REWARD', index, 'generation:' + field + ':max', 'Random ' + title(field) + ' maximum', range.max === undefined ? '' : range.max, {min: 0, max: NUMBERS[field], placeholder: 'Set both bounds'});
        });
        return '<details class="commerce-recipe-detail"' + (Object.keys(gen).length ? ' open' : '') + '><summary>Optional random property ranges</summary>' + grid(html) + '</details>';
    }

    function renderRewards() {
        var html = '', count = 0;
        recipeState.components.forEach(function (component, index) {
            if (component.role !== 'REWARD') return;
            var r = component.rules, mode = r.currency ? 'currency' : (own(r, 'source') ? 'source' : 'item');
            var grp = (mode === 'item' && r.item) ? (typeof r.item.group === 'number' ? r.item.group : 0) : null;
            var idx = (mode === 'item' && r.item) ? (typeof r.item.index === 'number' ? r.item.index : 0) : null;
            var itemName = (mode === 'item' && grp !== null && idx !== null) ? getItemName(grp, idx) : (mode === 'source' ? 'Copied from ' + (r.source || 'ingredient') : (mode === 'currency' ? (r.currency.code || 'Currency') : 'Reward'));
            var headerTitle = 'Output #' + (++count) + ' · ' + itemName;

            html += cardHeader(headerTitle, 'REWARD', index, grp, idx) + grid(control('REWARD', index, 'mode', 'Output type', mode, {options: [['item', 'New configured item'], ['source', 'Copy / modify an ingredient'], ['currency', 'Configured currency reward']]}) +
                control('REWARD', index, 'quantity', 'Output quantity', r.quantity === undefined ? 1 : r.quantity, {min: 1, max: mode === 'source' ? 1 : 100, readonly: mode === 'source'}) +
                control('REWARD', index, 'pool', 'Reward pool', r.pool || 'default', {type: 'text', maxlength: 30, pattern: '[A-Za-z0-9_]{1,30}', help: 'One weighted output is selected from each pool.'}) +
                control('REWARD', index, 'weight', 'Weight within pool', component.weight === undefined ? 1 : component.weight, {min: 1, max: 1000000}));
            if (mode === 'currency') {
                html += grid(control('REWARD', index, 'currency:code', 'Reward currency', r.currency.code || '', {options: currencies(r.currency.code)}) + control('REWARD', index, 'currency:amount', 'Amount per output', r.currency.amount, {min: 1, max: 2000000000}));
                html += '<p class="commerce-recipe-help">Fixed reward per successful attempt: amount × output quantity. Separate recipes can price different recyclable ranges.</p>';
            } else if (mode === 'source') html += renderSource(index, r);
            else html += renderSet(index, r.item || {}, false) + renderGeneration(index, r);
            html += '</div>';
        });
        document.getElementById('recipe-rewards-list').innerHTML = html || empty('Add a configured item, copied ingredient or currency output.');
        document.getElementById('recipe-reward-count').textContent = count;
        var stepBadge = document.getElementById('step-badge-rewards');
        if (stepBadge) stepBadge.textContent = count;
    }

    function renderLivePreview() {
        var box = document.getElementById('recipe-live-preview-box');
        if (!box) return;

        var name = recipeState.name || 'Untitled Workshop Recipe';
        var catKey = recipeState.restrictions.workshop_type || 'crafting';
        var catLabel = TYPES[catKey] ? catKey.toUpperCase() : 'RECIPE';
        var baseRate = recipeState.base_success_rate || 5000;
        var maxRate = recipeState.max_success_rate || 8000;
        var failRule = recipeState.failure_behavior || 'BURN';

        // Gather materials
        var materials = [];
        var costs = [];
        var rewards = [];

        recipeState.components.forEach(function (c) {
            var r = c.rules;
            if (c.role === 'INGREDIENT') {
                var grp = typeof r.group === 'number' ? r.group : 0;
                var idx = typeof r.index === 'number' ? r.index : (r.min_index || 0);
                var itemName = own(r, 'min_index') ? (GROUPS[grp] + ' (' + (r.min_index || 0) + '–' + (r.max_index || 0) + ')') : getItemName(grp, idx);
                materials.push({
                    name: itemName,
                    thumb: own(r, 'min_index') ? getItemCategoryFallbackUrl(grp) : getItemImageUrl(grp, idx),
                    fb: getItemCategoryFallbackUrl(grp),
                    qty: r.quantity || 1,
                    minLvl: r.min_level || 0,
                    luck: !!r.luck,
                    skill: !!r.skill,
                    opt: r.min_additional || 0
                });
            } else if (c.role === 'CURRENCY') {
                if (r.code && r.amount) costs.push(Number(r.amount).toLocaleString() + ' ' + r.code);
            } else if (c.role === 'REWARD') {
                if (r.currency) {
                    rewards.push({
                        name: Number(r.currency.amount || 0).toLocaleString() + ' ' + (r.currency.code || ''),
                        thumb: '',
                        isCurrency: true
                    });
                } else if (r.source) {
                    rewards.push({
                        name: 'Evolved / Fusion Item (from ' + r.source + ')',
                        thumb: '',
                        isSource: true
                    });
                } else if (r.item) {
                    var rg = typeof r.item.group === 'number' ? r.item.group : 0;
                    var ri = typeof r.item.index === 'number' ? r.item.index : 0;
                    rewards.push({
                        name: getItemName(rg, ri) + ((r.item.level || 0) > 0 ? ' +' + r.item.level : ''),
                        thumb: getItemImageUrl(rg, ri),
                        fb: getItemCategoryFallbackUrl(rg),
                        qty: r.quantity || 1
                    });
                }
            }
        });

        var html = '<div class="commerce-recipe-preview-grid">';
        
        // Left Column: Recipe Rules & Cost
        html += '<div class="commerce-preview-card">';
        html += '<div class="commerce-preview-header"><div class="commerce-preview-title"><i class="fas fa-hammer text-info"></i> ' + escape(name) + '</div><span class="badge badge-info">' + escape(catLabel) + '</span></div>';
        
        html += '<div class="mb-2"><small class="text-muted font-weight-bold">Success Rate Chance</small>';
        html += '<div class="commerce-preview-rate-bar"><div class="commerce-preview-rate-fill" style="width:' + (baseRate / 100) + '%;"></div></div>';
        html += '<div class="d-flex justify-content-between small text-muted"><span>Base: <strong class="text-info">' + percent(baseRate) + '</strong></span><span>Max Cap: <strong class="text-white">' + percent(maxRate) + '</strong></span></div>';
        html += '</div>';

        html += '<div class="mb-2"><small class="text-muted font-weight-bold">Failure Behavior</small><div class="small text-danger"><i class="fas fa-exclamation-triangle mr-1"></i> ' + escape(failRule === 'BURN' ? 'Destroy ingredients' : (failRule === 'KEEP' ? 'Preserve ingredients' : failRule)) + '</div></div>';

        if (costs.length) {
            html += '<div class="mb-2"><small class="text-muted font-weight-bold">Required Currency Cost</small><div class="commerce-preview-costs">';
            costs.forEach(function (cost) { html += '<span class="commerce-preview-cost-chip"><i class="fas fa-coins text-warning"></i> ' + escape(cost) + '</span>'; });
            html += '</div></div>';
        }

        html += '</div>'; // End Left Card

        // Right Column: Materials & Rewards
        html += '<div class="commerce-preview-card">';
        html += '<div class="commerce-preview-header"><div class="commerce-preview-title"><i class="fas fa-boxes text-info"></i> Required Materials (' + materials.length + ')</div></div>';
        
        if (!materials.length) {
            html += '<p class="text-muted small">No ingredient items specified yet.</p>';
        } else {
            html += '<div class="commerce-preview-slots">';
            materials.forEach(function (mat) {
                html += '<div class="commerce-preview-slot">' +
                '<div class="commerce-preview-slot-thumb"><img src="' + escape(mat.thumb) + '" alt="' + escape(mat.name) + '"' + imageAttributes(mat.fb) + '></div>' +
                    '<div class="commerce-preview-slot-name" title="' + escape(mat.name) + '">' + escape(mat.name) + '</div>' +
                    '<div class="commerce-preview-slot-qty">x' + mat.qty + (mat.minLvl > 0 ? ' (+' + mat.minLvl + ')' : '') + '</div>' +
                    '</div>';
            });
            html += '</div>';
        }

        html += '<div class="commerce-preview-header mt-3"><div class="commerce-preview-title"><i class="fas fa-gift text-success"></i> Crafted Outcome Preview (' + rewards.length + ')</div></div>';
        if (!rewards.length) {
            html += '<p class="text-muted small">No reward outputs specified yet.</p>';
        } else {
            html += '<div class="commerce-preview-slots">';
            rewards.forEach(function (rew) {
            var thumb = rew.thumb ? '<img src="' + escape(rew.thumb) + '" alt="' + escape(rew.name) + '"' + imageAttributes(rew.fb) + '>' : '<i class="fas fa-gift text-success fa-2x mt-2"></i>';
                html += '<div class="commerce-preview-slot is-reward">' +
                    '<div class="commerce-preview-slot-thumb">' + thumb + '</div>' +
                    '<div class="commerce-preview-slot-name" title="' + escape(rew.name) + '">' + escape(rew.name) + '</div>' +
                    '<div class="commerce-preview-slot-qty text-success">' + (rew.qty ? 'x' + rew.qty : 'Output') + '</div>' +
                    '</div>';
            });
            html += '</div>';
        }

        html += '</div>'; // End Right Card

        html += '</div>'; // End Grid
        box.innerHTML = html;
    }

    function updateRates() {
        var base = document.getElementById('recipe-field-base-rate'), maximum = document.getElementById('recipe-field-max-rate');
        var badge = document.getElementById('recipe-badge-base-rate'), maxBadge = document.getElementById('recipe-badge-max-rate'), header = document.getElementById('recipe-header-rate-pill');
        if (badge) badge.textContent = percent(base ? base.value : recipeState.base_success_rate);
        if (maxBadge) maxBadge.textContent = percent(maximum ? maximum.value : recipeState.max_success_rate);
        if (header) header.textContent = 'Base: ' + percent(recipeState.base_success_rate) + ' / Max: ' + percent(recipeState.max_success_rate);
    }

    function updateType() { var target = document.getElementById('recipe-workshop-description'); if (target) target.textContent = TYPES[recipeState.restrictions.workshop_type] || 'Choose an optional category. Item requirements, costs and output rules define every operation.'; }

    function populateGeneral() {
        var values = {name: recipeState.name || '', code: recipeState.code || '', status: recipeState.is_enabled ? '1' : '0', failure: recipeState.failure_behavior || 'BURN', 'base-rate': recipeState.base_success_rate, 'max-rate': recipeState.max_success_rate, 'active-from': recipeState.active_from || '', 'active-until': recipeState.active_until || ''};
        var r = recipeState.restrictions, restrictions = {'workshop-type': 'workshop_type', 'limit-account': 'account_limit', 'limit-character': 'character_limit', 'min-level': 'min_level', 'max-level': 'max_level', 'luck-bonus': 'luck_bonus', 'talisman-bonus': 'talisman_bonus', 'downgrade-levels': 'downgrade_levels'};
        Object.keys(restrictions).forEach(function (key) { values[key] = r[restrictions[key]] === undefined ? (key === 'downgrade-levels' ? 1 : '') : r[restrictions[key]]; });
        Object.keys(values).forEach(function (key) { var input = document.getElementById('recipe-field-' + key); if (input) input.value = values[key]; });
        var extra = document.getElementById('recipe-field-allow-extra'); if (extra) extra.checked = !!r.allow_extra_ingredients;
        container.querySelectorAll('.recipe-class-checkbox').forEach(function (checkbox) { checkbox.checked = Array.isArray(r.classes) && r.classes.indexOf(parseInt(checkbox.value, 10)) !== -1; });
        var downgrade = document.getElementById('recipe-downgrade-levels-wrap'); if (downgrade) downgrade.hidden = recipeState.failure_behavior !== 'DOWNGRADE_STEP';
        updateRates(); updateType();
    }

    function renderComponents() { renderIngredients(); renderCurrencies(); renderRewards(); renderLivePreview(); }
    function renderAll() { populateGeneral(); renderComponents(); }

    function nextIngredientId() {
        var ids = recipeState.components.filter(function (c) { return c.role === 'INGREDIENT'; }).map(function (c) { return c.rules.id; }), number = 1;
        while (ids.indexOf('ingredient_' + number) !== -1) number++;
        return 'ingredient_' + number;
    }

    function optionalNumber(target, key, value) { if (value === '') delete target[key]; else target[key] = Number(value); }
    function sockets(value) { if (value.trim() === '[]') return []; if (!/^\s*\d{1,3}(?:\s*,\s*\d{1,3}){4}\s*$/.test(value)) return value; return value.split(',').map(function (entry) { return Number(entry.trim()); }); }

    function componentChange(input, eventType) {
        var index = Number(input.getAttribute('data-index')), component = recipeState.components[index];
        if (!component) return;
        var field = input.getAttribute('data-field'), r = component.rules, value = input.value.trim(), parts = field.split(':'), refresh = false;
        if (component.role === 'INGREDIENT') {
            if (field === 'match_mode') {
                if ((value === 'range') === (own(r, 'min_index') || own(r, 'max_index'))) return;
                if (value === 'range') { r.min_index = r.index === undefined ? 0 : r.index; r.max_index = r.min_index; delete r.index; }
                else { r.index = r.min_index === undefined ? 0 : r.min_index; delete r.min_index; delete r.max_index; }
                refresh = true;
            } else if (field === 'id' || field === 'failure_behavior') { if (value) r[field] = value; else delete r[field]; }
            else if (field === 'skill' || field === 'luck') { if (value === 'any') delete r[field]; else r[field] = value === '1'; }
            else {
                optionalNumber(r, field, value);
                if (field === 'group' || field === 'index') refresh = true;
            }
            if ((field === 'id' || field === 'quantity') && eventType === 'change') renderRewards();
        } else if (component.role === 'CURRENCY') { if (field === 'code') r.code = value; else optionalNumber(r, 'amount', value); }
        else if (field === 'mode') {
            var oldMode = r.currency ? 'currency' : (own(r, 'source') ? 'source' : 'item');
            if (oldMode === value) return;
            delete r.item; delete r.source; delete r.currency; delete r.set; delete r.increment; delete r.merge; delete r.generation; delete r.add_options;
            if (value === 'currency') r.currency = {code: '', amount: 1};
            else if (value === 'source') { r.source = ''; r.quantity = 1; }
            else r.item = defaultItem();
            refresh = true;
        } else if (field === 'source') { r.source = value; refresh = true; }
        else if (field === 'merge_enabled') { if (value === '1' && !r.merge) r.merge = {sources: [], same_item: true, fields: {}}; else if (value === '0') delete r.merge; refresh = true; }
        else if (field === 'merge_source') {
            if (!r.merge) return;
            var at = r.merge.sources.indexOf(value);
            if (input.checked && at === -1) r.merge.sources.push(value); else if (!input.checked && at !== -1) r.merge.sources.splice(at, 1);
        } else if (field === 'merge_same_item') r.merge.same_item = value === '1';
        else if (parts[0] === 'merge') { if (value) r.merge.fields[parts[1]] = value; else delete r.merge.fields[parts[1]]; }
        else if (parts[0] === 'set' || parts[0] === 'item') {
            var key = parts[1]; if (!r[parts[0]]) r[parts[0]] = {};
            var properties = r[parts[0]];
            if (value === '' && parts[0] === 'set') delete properties[key];
            else if (FLAGS.indexOf(key) !== -1) properties[key] = value === '1';
            else if (key === 'sockets') properties[key] = sockets(value || '[]');
            else {
                optionalNumber(properties, key, value);
                if (key === 'group' || key === 'index') refresh = true;
            }
            if (parts[0] === 'set' && !Object.keys(properties).length) delete r.set;
        } else if (parts[0] === 'increment' || parts[0] === 'add_options') { if (!r[parts[0]]) r[parts[0]] = {}; optionalNumber(r[parts[0]], parts[1], value); if (!Object.keys(r[parts[0]]).length) delete r[parts[0]]; }
        else if (parts[0] === 'currency') { if (parts[1] === 'code') r.currency.code = value; else optionalNumber(r.currency, 'amount', value); }
        else if (parts[0] === 'generation') {
            if (!r.generation) r.generation = {};
            var range = r.generation[parts[1]] || {};
            optionalNumber(range, parts[2], value);
            if (!own(range, 'min') && !own(range, 'max')) delete r.generation[parts[1]]; else r.generation[parts[1]] = range;
            if (!Object.keys(r.generation).length) delete r.generation;
        } else if (field === 'weight') component.weight = Number(value);
        else if (field === 'pool') r.pool = value;
        else if (field === 'quantity') r.quantity = own(r, 'source') ? 1 : Number(value);
        if (refresh) renderComponents();
        syncJson();
    }

    function generalChange(input) {
        var field = input.id.replace('recipe-field-', ''), value = input.value.trim(), r = recipeState.restrictions;
        var restricted = {'limit-account': 'account_limit', 'limit-character': 'character_limit', 'min-level': 'min_level', 'max-level': 'max_level', 'luck-bonus': 'luck_bonus', 'talisman-bonus': 'talisman_bonus', 'downgrade-levels': 'downgrade_levels'};
        if (field === 'name' || field === 'code') recipeState[field] = value;
        else if (field === 'status') recipeState.is_enabled = value === '1';
        else if (field === 'workshop-type') { if (value) r.workshop_type = value; else delete r.workshop_type; updateType(); }
        else if (field === 'failure') {
            recipeState.failure_behavior = value;
            var downgrade = document.getElementById('recipe-downgrade-levels-wrap'); if (downgrade) downgrade.hidden = value !== 'DOWNGRADE_STEP';
            if (value === 'DOWNGRADE_STEP' && !r.downgrade_levels) r.downgrade_levels = 1;
        } else if (field === 'base-rate' || field === 'max-rate') { recipeState[field === 'base-rate' ? 'base_success_rate' : 'max_success_rate'] = Number(value); updateRates(); }
        else if (field === 'active-from' || field === 'active-until') recipeState[field === 'active-from' ? 'active_from' : 'active_until'] = value || null;
        else if (restricted[field]) optionalNumber(r, restricted[field], value);
        else if (field === 'allow-extra') { if (input.checked) r.allow_extra_ingredients = true; else delete r.allow_extra_ingredients; }
        else if (input.classList.contains('recipe-class-checkbox')) {
            var classes = []; container.querySelectorAll('.recipe-class-checkbox:checked').forEach(function (checkbox) { classes.push(Number(checkbox.value)); });
            if (classes.length) r.classes = classes; else delete r.classes;
        }
        syncJson();
    }

    function applyJson() {
        try { recipeState = parseJson(); jsonDirty = false; renderAll(); syncJson(); notice('Recipe JSON applied to the Workshop editor.', false); return true; }
        catch (error) { notice(error.message, true); return false; }
    }

    function change(event) {
        var input = event.target;
        if (input === jsonTextarea) { jsonDirty = true; notice('JSON changes are pending. Re-sync to continue editing visually, or save the JSON directly.', false); return; }
        if (!input || !input.classList) return;
        if (jsonDirty) { notice('Re-sync the pending JSON before changing visual controls. Your JSON has been preserved.', true); renderAll(); return; }
        notice('', false);
        if (input.classList.contains('recipe-input')) componentChange(input, event.type); else generalChange(input);
    }

    // Item Picker Logic
    function openItemPicker(role, index) {
        pickerTarget = { role: role, index: index };
        var targetDesc = (role === 'INGREDIENT' ? 'Ingredient #' : 'Reward Output #') + (index + 1);
        var titleEl = document.getElementById('recipe-picker-target-title');
        if (titleEl) titleEl.textContent = targetDesc;
        showModal('modal-recipe-item-picker');
        filterPickerItems();
    }

    function filterPickerItems() {
        var gridEl = document.getElementById('recipe-picker-grid');
        if (!gridEl) return;

        var q = (document.getElementById('recipe-picker-search') ? document.getElementById('recipe-picker-search').value.toLowerCase().trim() : '');
        var cat = (document.getElementById('recipe-picker-category') ? parseInt(document.getElementById('recipe-picker-category').value, 10) : -1);

        var keys = Object.keys(catalogItems || {});
        var matches = [];

        // Check if query is group:index format e.g. "12:15"
        var directGi = null;
        if (/^\d{1,2}:\d{1,3}$/.test(q)) {
            directGi = q;
        }

        keys.forEach(function (key) {
            var parts = key.split(':');
            var g = parseInt(parts[0], 10);
            var i = parseInt(parts[1], 10);
            var name = catalogItems[key] || '';

            if (cat !== -1 && g !== cat) return;
            if (directGi && key !== directGi) return;
            if (q && !directGi && name.toLowerCase().indexOf(q) === -1 && key.indexOf(q) === -1) return;

            matches.push({ g: g, i: i, name: name });
        });

        // Limit results to 120 for fast responsiveness
        var displayMatches = matches.slice(0, 120);
        var countEl = document.getElementById('recipe-picker-count');
        if (countEl) countEl.textContent = 'Showing ' + displayMatches.length + ' of ' + matches.length + ' matching item(s)';

        if (!displayMatches.length) {
            gridEl.innerHTML = '<div class="text-center py-5 text-muted col-12"><i class="fas fa-search fa-2x mb-2 d-block"></i>No items matched your search filter. Try broadening your query or selecting "All Item Groups".</div>';
            return;
        }

        var html = '';
        displayMatches.forEach(function (item) {
            var imgUrl = getItemImageUrl(item.g, item.i);
            var fbUrl = getItemCategoryFallbackUrl(item.g);
            html += '<div class="commerce-picker-card" data-pick-group="' + item.g + '" data-pick-index="' + item.i + '" data-pick-name="' + escape(item.name) + '">' +
                '<div class="commerce-picker-thumb"><img src="' + escape(imgUrl) + '" alt="' + escape(item.name) + '"' + imageAttributes(fbUrl) + '></div>' +
                '<div class="commerce-picker-name" title="' + escape(item.name) + '">' + escape(item.name) + '</div>' +
                '<div class="commerce-picker-code">' + item.g + ' : ' + item.i + '</div>' +
                '</div>';
        });
        gridEl.innerHTML = html;
    }

    function handlePickerCardClick(card) {
        if (!pickerTarget) return;
        var group = parseInt(card.getAttribute('data-pick-group'), 10);
        var index = parseInt(card.getAttribute('data-pick-index'), 10);

        var comp = recipeState.components[pickerTarget.index];
        if (!comp) return;

        if (pickerTarget.role === 'INGREDIENT') {
            comp.rules.group = group;
            comp.rules.index = index;
            delete comp.rules.min_index;
            delete comp.rules.max_index;
        } else if (pickerTarget.role === 'REWARD') {
            if (!comp.rules.item) comp.rules.item = defaultItem();
            comp.rules.item.group = group;
            comp.rules.item.index = index;
        }

        hideModal('modal-recipe-item-picker');
        pickerTarget = null;
        renderComponents();
        syncJson();
    }

    function action(event) {
        var button = event.target.closest('[data-recipe-action]'); if (!button) return;
        event.preventDefault();
        var command = button.getAttribute('data-recipe-action');
        if (command === 'sync-from-json') { applyJson(); return; }
        if (command === 'pick-item') {
            var role = button.getAttribute('data-role');
            var idx = Number(button.getAttribute('data-index'));
            openItemPicker(role, idx);
            return;
        }
        if (jsonDirty) { notice('Re-sync the pending JSON before changing visual controls. Your JSON has been preserved.', true); return; }
        var index = Number(button.getAttribute('data-index')), component = recipeState.components[index];
        if (command === 'add-ingredient') recipeState.components.push({role: 'INGREDIENT', rules: {id: nextIngredientId(), group: 0, index: 0, quantity: 1, min_level: 0}, weight: 1});
        else if (command === 'add-currency') recipeState.components.push({role: 'CURRENCY', rules: {code: '', amount: 1}, weight: 1});
        else if (command === 'add-reward') recipeState.components.push({role: 'REWARD', rules: {item: defaultItem(), quantity: 1, pool: 'default'}, weight: 1});
        else if (command.indexOf('remove-') === 0 && component) recipeState.components.splice(index, 1);
        else if (command.indexOf('clone-') === 0 && component) { var clone = JSON.parse(JSON.stringify(component)); if (clone.role === 'INGREDIENT') clone.rules.id = nextIngredientId(); recipeState.components.splice(index + 1, 0, clone); }
        renderComponents(); syncJson(); notice('', false);
    }

    function submit(event) {
        try {
            var pending = jsonDirty, candidate = pending ? parseJson() : recipeState;
            if (typeof candidate.name !== 'string' || !candidate.name.trim() || typeof candidate.code !== 'string' || !/^[A-Za-z0-9_-]+$/.test(candidate.code)) throw new Error('Enter a recipe name and a valid recipe code.');
            var ingredient = false, reward = false;
            candidate.components.forEach(function (component) { if (component.role === 'INGREDIENT') ingredient = true; if (component.role === 'REWARD') reward = true; });
            if (!ingredient || !reward) throw new Error('Every recipe requires at least one item ingredient and one output.');
            recipeState = candidate; jsonDirty = false; if (pending) renderAll();
            syncJson(); notice('', false);
        } catch (error) {
            event.preventDefault(); notice(error.message, true);
            var details = jsonTextarea.closest('details'); if (details) details.open = true;
            jsonTextarea.focus();
        }
    }

    // Step Wizard navigation
    function setupWizardSteps() {
        var buttons = document.querySelectorAll('.commerce-recipe-step-btn');
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-step-target');
                buttons.forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                var targetEl = document.getElementById(targetId);
                if (targetEl) {
                    targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
    }

    // Table search and filters
    function setupTableFilters() {
        var searchInput = document.getElementById('recipe-search-input');
        var catFilter = document.getElementById('recipe-category-filter');
        var statusFilter = document.getElementById('recipe-status-filter');

        function applyFilter() {
            var q = searchInput ? searchInput.value.toLowerCase().trim() : '';
            var cat = catFilter ? catFilter.value.toLowerCase() : '';
            var status = statusFilter ? statusFilter.value.toLowerCase() : '';

            var rows = document.querySelectorAll('.recipe-table-row');
            rows.forEach(function (row) {
                var name = (row.getAttribute('data-name') || '').toLowerCase();
                var code = (row.getAttribute('data-code') || '').toLowerCase();
                var rCat = (row.getAttribute('data-category') || '').toLowerCase();
                var rStatus = (row.getAttribute('data-status') || '').toLowerCase();

                var matchQ = !q || name.indexOf(q) !== -1 || code.indexOf(q) !== -1;
                var matchCat = !cat || rCat === cat;
                var matchStatus = !status || rStatus === status;

                var nextDisplay = (matchQ && matchCat && matchStatus) ? '' : 'none';
                if (row.style.display !== nextDisplay) {
                    row.style.display = nextDisplay;
                }
            });
            updateBulkBar();
        }

        var filterTimer = null;
        function debounceFilter() {
            if (typeof clearTimeout !== 'undefined') clearTimeout(filterTimer);
            if (typeof setTimeout !== 'undefined') {
                filterTimer = setTimeout(applyFilter, 60);
            } else {
                applyFilter();
            }
        }

        if (searchInput) searchInput.addEventListener('input', debounceFilter, { passive: true });
        if (catFilter) catFilter.addEventListener('change', applyFilter, { passive: true });
        if (statusFilter) statusFilter.addEventListener('change', applyFilter, { passive: true });
    }

    // Bulk selection & Quick Delete handling
    function updateBulkBar() {
        var checkedBoxes = document.querySelectorAll('.recipe-row-checkbox:checked');
        var count = checkedBoxes.length;
        var bulkBar = document.getElementById('recipe-bulk-bar');
        var countBadge = document.getElementById('recipe-bulk-count');
        var btnCount = document.getElementById('bulk-btn-count');
        var bulkBtn = document.getElementById('btn-bulk-delete');

        if (bulkBar) bulkBar.style.display = count > 0 ? 'flex' : 'none';
        if (countBadge) countBadge.textContent = count + ' selected';
        if (btnCount) btnCount.textContent = count;
        if (bulkBtn) bulkBtn.disabled = count === 0;
    }

    function setupTableActions() {
        // Select all checkboxes
        var selectAllMain = document.getElementById('recipe-select-all');
        var selectAllBulk = document.getElementById('recipe-select-all-bulk');

        function toggleAll(checked) {
            var rows = document.querySelectorAll('.recipe-table-row');
            rows.forEach(function (row) {
                if (row.style.display !== 'none') {
                    var cb = row.querySelector('.recipe-row-checkbox');
                    if (cb) cb.checked = checked;
                }
            });
            if (selectAllMain) selectAllMain.checked = checked;
            if (selectAllBulk) selectAllBulk.checked = checked;
            updateBulkBar();
        }

        if (selectAllMain) selectAllMain.addEventListener('change', function () { toggleAll(selectAllMain.checked); });
        if (selectAllBulk) selectAllBulk.addEventListener('change', function () { toggleAll(selectAllBulk.checked); });

        document.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('recipe-row-checkbox')) {
                updateBulkBar();
            }
        });

        // Quick Delete button
        document.addEventListener('click', function (e) {
            var delBtn = e.target.closest('.btn-recipe-delete');
            if (delBtn) {
                e.preventDefault();
                var id = delBtn.getAttribute('data-id');
                var name = delBtn.getAttribute('data-name');
                var targetIdEl = document.getElementById('delete-recipe-id-target');
                var targetNameEl = document.getElementById('delete-recipe-title-target');
                var formInput = document.getElementById('form-delete-recipe-id');

                if (targetIdEl) targetIdEl.textContent = id;
                if (targetNameEl) targetNameEl.textContent = name;
                if (formInput) formInput.value = id;
                showModal('modal-recipe-delete');
                return;
            }

            // Quick Toggle button
            var toggleBtn = e.target.closest('.btn-recipe-toggle');
            if (toggleBtn) {
                e.preventDefault();
                var tId = toggleBtn.getAttribute('data-id');
                var tEnable = toggleBtn.getAttribute('data-enable');
                var idInput = document.getElementById('form-toggle-recipe-id');
                var enableInput = document.getElementById('form-toggle-recipe-enable');
                var form = document.getElementById('form-toggle-recipe-id') ? document.getElementById('form-toggle-recipe-id').closest('form') : null;
                if (idInput && enableInput && form) {
                    idInput.value = tId;
                    enableInput.value = tEnable;
                    form.submit();
                }
                return;
            }

            // Duplicate button
            var dupBtn = e.target.closest('.btn-recipe-duplicate');
            if (dupBtn) {
                e.preventDefault();
                var dId = dupBtn.getAttribute('data-id');
                var dupInput = document.getElementById('form-duplicate-recipe-id');
                var dupForm = dupInput ? dupInput.closest('form') : null;
                if (dupInput && dupForm) {
                    dupInput.value = dId;
                    dupForm.submit();
                }
                return;
            }
        });

        // Confirm Single Delete
        var confirmDelBtn = document.getElementById('btn-confirm-delete-recipe');
        if (confirmDelBtn) {
            confirmDelBtn.addEventListener('click', function () {
                var formInput = document.getElementById('form-delete-recipe-id');
                var form = formInput ? formInput.closest('form') : null;
                // The operator's confirmation is the act that sets it. The
                // server refuses a deletion whose request carries no
                // confirmation, so a request that never came through this
                // dialog cannot delete a recipe.
                if (form) {
                    var confirmField = form.elements['confirm'];
                    if (confirmField) confirmField.value = '1';
                    form.submit();
                }
            });
        }

        // Bulk Delete Button -> Open Modal
        var bulkBtn = document.getElementById('btn-bulk-delete');
        if (bulkBtn) {
            bulkBtn.addEventListener('click', function () {
                var checked = document.querySelectorAll('.recipe-row-checkbox:checked');
                if (!checked.length) return;
                var countEl = document.getElementById('bulk-delete-count-target');
                if (countEl) countEl.textContent = checked.length;
                showModal('modal-recipe-bulk-delete');
            });
        }

        // Confirm Bulk Delete
        var confirmBulkDelBtn = document.getElementById('btn-confirm-bulk-delete');
        if (confirmBulkDelBtn) {
            confirmBulkDelBtn.addEventListener('click', function () {
                var checked = document.querySelectorAll('.recipe-row-checkbox:checked');
                var ids = [];
                checked.forEach(function (cb) { ids.push(parseInt(cb.value, 10)); });
                var formInput = document.getElementById('form-bulk-delete-ids');
                var form = formInput ? formInput.closest('form') : null;
                if (formInput && form) {
                    formInput.value = JSON.stringify(ids);
                    var bulkConfirm = form.elements['confirm'];
                    if (bulkConfirm) bulkConfirm.value = '1';
                    form.submit();
                }
            });
        }
    }

    // Season 6 Default Recipe Importer handling
    function setupTemplateImporter() {
        var openBtn = document.getElementById('btn-open-import-modal');
        if (openBtn) {
            openBtn.addEventListener('click', function () {
                showModal('modal-import-recipes');
                updateTemplateSelectedCount();
            });
        }

        // Category filter buttons
        var catButtons = document.querySelectorAll('.tpl-cat-btn');
        catButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                catButtons.forEach(function (b) { b.classList.remove('active', 'btn-info'); b.classList.add('btn-outline-secondary'); });
                btn.classList.add('active', 'btn-info');
                btn.classList.remove('btn-outline-secondary');

                var cat = btn.getAttribute('data-cat');
                var cards = document.querySelectorAll('.commerce-template-card');
                cards.forEach(function (card) {
                    var cCat = card.getAttribute('data-category');
                    card.style.display = (!cat || cCat === cat) ? '' : 'none';
                });
            });
        });

        // Select All Compatible
        var selectCompBtn = document.getElementById('btn-tpl-select-compatible');
        if (selectCompBtn) {
            selectCompBtn.addEventListener('click', function () {
                var cards = document.querySelectorAll('.commerce-template-card');
                cards.forEach(function (card) {
                    if (card.style.display !== 'none' && card.getAttribute('data-valid') === '1') {
                        var cb = card.querySelector('.tpl-checkbox');
                        if (cb && !cb.disabled) cb.checked = true;
                    }
                });
                updateTemplateSelectedCount();
            });
        }

        // Deselect All
        var deselectBtn = document.getElementById('btn-tpl-deselect-all');
        if (deselectBtn) {
            deselectBtn.addEventListener('click', function () {
                var checkboxes = document.querySelectorAll('.tpl-checkbox');
                checkboxes.forEach(function (cb) { cb.checked = false; });
                updateTemplateSelectedCount();
            });
        }

        document.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('tpl-checkbox')) {
                updateTemplateSelectedCount();
            }
        });

        function updateTemplateSelectedCount() {
            var checked = document.querySelectorAll('.tpl-checkbox:checked');
            var count = checked.length;
            var badge = document.getElementById('tpl-selected-badge');
            var btnCount = document.getElementById('import-btn-count');
            var submitBtn = document.getElementById('btn-submit-import-templates');

            if (badge) badge.textContent = count + ' selected';
            if (btnCount) btnCount.textContent = count;
            if (submitBtn) submitBtn.disabled = count === 0;
        }

        // Submit Import Templates
        var submitBtn = document.getElementById('btn-submit-import-templates');
        if (submitBtn) {
            submitBtn.addEventListener('click', function () {
                var checked = document.querySelectorAll('.tpl-checkbox:checked');
                var codes = [];
                checked.forEach(function (cb) { codes.push(cb.value); });
                var formInput = document.getElementById('form-import-template-codes');
                var form = formInput ? formInput.closest('form') : null;
                if (formInput && form) {
                    formInput.value = JSON.stringify(codes);
                    form.submit();
                }
            });
        }
    }

    // Modal close delegator
    function setupModalClose() {
        document.addEventListener('click', function (e) {
            var closeTrigger = e.target.closest('[data-close-modal]');
            if (closeTrigger) {
                e.preventDefault();
                var targetModalId = closeTrigger.getAttribute('data-close-modal');
                hideModal(targetModalId);
            }
        });

        // Search & category filters in item picker
        var searchInput = document.getElementById('recipe-picker-search');
        var catSelect = document.getElementById('recipe-picker-category');
        var filterBtn = document.getElementById('recipe-picker-filter-btn');

        var pickerFilterTimer = null;
        function debouncePickerFilter() {
            if (typeof clearTimeout !== 'undefined') clearTimeout(pickerFilterTimer);
            if (typeof setTimeout !== 'undefined') {
                pickerFilterTimer = setTimeout(filterPickerItems, 60);
            } else {
                filterPickerItems();
            }
        }

        if (searchInput) searchInput.addEventListener('input', debouncePickerFilter, { passive: true });
        if (catSelect) catSelect.addEventListener('change', filterPickerItems, { passive: true });
        if (filterBtn) filterBtn.addEventListener('click', filterPickerItems);

        // Click on item card in picker
        document.addEventListener('click', function (e) {
            var card = e.target.closest('.commerce-picker-card');
            if (card) {
                e.preventDefault();
                handlePickerCardClick(card);
            }
        });
    }

    function init() {
        container = document.getElementById('commerce-recipe-builder');
        if (container) {
            try {
                catalogItems = JSON.parse(container.getAttribute('data-catalog-items') || '{}');
            } catch (e) { catalogItems = {}; }
            try {
                var assets = JSON.parse(container.getAttribute('data-image-assets') || '{}');
                imageAssets = {items: assets.items || {}, categories: assets.categories || {}, placeholder: assets.placeholder || ''};
            } catch (error) { imageAssets = {items: {}, categories: {}, placeholder: ''}; }

            jsonTextarea = document.getElementById('recipe_json_textarea');
            if (jsonTextarea) {
                try { recipeState = parseJson(); }
                catch (error) { recipeState = defaultRecipe(); jsonDirty = true; notice(error.message, true); }
                renderAll();
                container.addEventListener('input', change);
                container.addEventListener('change', change);
                container.addEventListener('click', action);
                var form = container.closest('form');
                if (form) { form.noValidate = true; form.addEventListener('submit', submit); }
            }
        }

        setupWizardSteps();
        setupTableFilters();
        setupTableActions();
        setupTemplateImporter();
        setupModalClose();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
