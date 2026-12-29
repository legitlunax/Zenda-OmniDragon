(function () {
    'use strict';
    function parse(value) { try { return JSON.parse(value || '{}'); } catch (_) { return {}; } }
    function changed() { document.dispatchEvent(new CustomEvent('admin:controls-changed')); }
    function options(select, values, current, custom) {
        select.replaceChildren();
        Object.keys(values).forEach(function (value) {
            var option = document.createElement('option'); option.value = value; option.textContent = values[value]; select.appendChild(option);
        });
        if (custom) { var option = document.createElement('option'); option.value = '__custom__'; option.textContent = custom; select.appendChild(option); }
        select.value = Object.prototype.hasOwnProperty.call(values, current) || current === '__custom__' ? current : '';
    }

    var catalogNode = document.getElementById('credit-config-catalog');
    var creditForm = document.querySelector('form[data-credit-config]');
    if (catalogNode && creditForm) {
        var catalog = parse(catalogNode.dataset.catalog), prefix = creditForm.dataset.creditPrefix;
        var database = creditForm.elements[prefix + '_database'], table = creditForm.elements[prefix + '_table'];
        function columns() {
            var values = {'': 'Choose a column'}, available = (catalog[database.value] || {})[table.value] || {};
            Object.keys(available).forEach(function (name) { values[name] = available[name]; });
            ['credits_column', 'user_column'].forEach(function (name) { var select = creditForm.elements[prefix + '_' + name]; options(select, values, select.value, 'Advanced: custom column'); }); changed();
        }
        database.addEventListener('change', function () {
            var values = {'': 'Choose a table'}; Object.keys(catalog[database.value] || {}).forEach(function (name) { values[name] = name; });
            options(table, values, table.value, 'Advanced: custom table'); columns();
        });
        table.addEventListener('change', columns);
    }
    var marketForm = document.querySelector('form[data-market-config]');
    if (marketForm) {
        var marketCatalog = parse(marketForm.dataset.catalog);
        marketForm.elements.setting_6.addEventListener('change', function () {
            var select = marketForm.elements.setting_4, values = {'': 'Choose a currency column'};
            Object.assign(values, marketCatalog[marketForm.elements.setting_6.value] || {}); options(select, values, select.value); changed();
        });
    }

    var eventTable = document.getElementById('event-config-table'), eventTemplate = document.getElementById('event-config-row-template');
    var addEvent = document.getElementById('add-event-row'), eventIndex = Date.now();
    if (eventTable && eventTemplate && addEvent) {
        addEvent.addEventListener('click', function () {
            var row = eventTemplate.content.querySelector('tr').cloneNode(true), index = String(eventIndex++);
            row.querySelectorAll('[name],[id]').forEach(function (field) { ['name', 'id'].forEach(function (attribute) { var value = field.getAttribute(attribute); if (value) field.setAttribute(attribute, value.replace(/__INDEX__/g, index)); }); });
            eventTable.querySelector('tbody').appendChild(row); changed(); row.querySelector('input[name^="event_name"]').focus();
        });
        eventTable.addEventListener('click', function (event) {
            var add = event.target.closest('[data-event-time-add]'), remove = event.target.closest('[data-event-time-remove]');
            if (add) {
                var list = add.closest('td').querySelector('[data-event-time-list]'), row = list.firstElementChild.cloneNode(true);
                row.querySelector('input').value = ''; list.appendChild(row); row.querySelector('input').focus();
            }
            if (remove) { var row = remove.closest('.input-group'), list = row.parentElement; if (list.children.length > 1) row.remove(); else row.querySelector('input').value = ''; }
        });
    }

    var rankingType = document.getElementById('ranking_type'), general = document.getElementById('general_options');
    if (rankingType && general) {
        function toggleGeneral() { general.hidden = rankingType.value !== 'general'; }
        rankingType.addEventListener('change', toggleGeneral); toggleGeneral();
    }

    var mappings = document.getElementById('vipshop-tebex-mappings'), addMapping = document.getElementById('vipshop-tebex-add');
    if (mappings && addMapping) {
        var body = mappings.querySelector('tbody'), definition = parse(mappings.dataset.variants);
        var mappingTemplate = body.rows[body.rows.length - 1].cloneNode(true), nextMapping = body.rows.length;
        function variants(row) {
            var selects = row.querySelectorAll('select'), product = selects[0], variant = selects[1], info = definition[product.value] || {}, values = {'': 'Choose duration or quantity'};
            if (Array.isArray(info.days)) info.days.forEach(function (days) { values[String(days)] = days + ' days'; });
            else for (var quantity = 1; quantity <= Math.min(10000, info.max || 1); quantity++) values[String(quantity)] = '×' + quantity + ' base packs';
            options(variant, values, variant.value); changed();
        }
        addMapping.addEventListener('click', function () {
            var row = mappingTemplate.cloneNode(true), index = String(nextMapping++);
            row.querySelectorAll('[name],[id]').forEach(function (field) { ['name', 'id'].forEach(function (attribute) { var value = field.getAttribute(attribute); if (value) field.setAttribute(attribute, value.replace(/\[\d+\]/g, '[' + index + ']')); }); });
            row.querySelectorAll('input').forEach(function (input) { input.value = ''; }); row.querySelectorAll('select').forEach(function (select) { select.selectedIndex = 0; });
            body.appendChild(row); variants(row);
        });
        mappings.addEventListener('change', function (event) { if (event.target.matches('select[name$="[code]"]')) variants(event.target.closest('tr')); });
        mappings.addEventListener('click', function (event) { var button = event.target.closest('[data-tebex-remove]'); if (button) button.closest('tr').remove(); });
        mappings.closest('form').addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            var rows = Array.from(body.rows).map(function (row) { var fields = row.querySelectorAll('[name]'); return {code: fields[0].value, variant: fields[1].value, package: fields[2].value}; });
            var field = this.querySelector('input[name="tebex_mapping_json"]'); if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = 'tebex_mapping_json'; this.appendChild(field); }
            field.value = JSON.stringify(rows);
            var submittedFields = Array.from(body.querySelectorAll('[name]')).filter(function (input) { return !input.disabled; });
            submittedFields.forEach(function (input) { input.disabled = true; });
            window.setTimeout(function () { submittedFields.forEach(function (input) { input.disabled = false; }); }, 0);
        });
    }
}());
