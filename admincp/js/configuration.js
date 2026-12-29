(function () {
    'use strict';
    var dirty = false, submitting = false;
    var helpToggle = document.getElementById('admin-help-toggle');
    if (helpToggle && document.body) {
        document.querySelectorAll('.container-fluid > .row > .col-12 > h1 + p, .container-fluid > .row > .col-12 > h3 + p, .admin-config-card > p, .admin-config-card > .card-body > p, .container-fluid form > h3 + p, .container-fluid form > p').forEach(function (note) {
            if (!note.classList.contains('alert') && !note.querySelector('input,select,textarea,button')) note.classList.add('admin-page-help');
        });
        helpToggle.addEventListener('click', function () {
            var showing = document.body.classList.toggle('admin-show-help');
            helpToggle.setAttribute('aria-pressed', showing ? 'true' : 'false');
            helpToggle.textContent = showing ? 'Hide help' : 'Show help';
        });
    }
    var filter = document.getElementById('admin-config-filter');
    if (filter) filter.addEventListener('input', function () {
        var term = filter.value.trim().toLowerCase();
        document.querySelectorAll('.container-fluid form table tbody tr, .container-fluid form table > tr, .admin-config-field').forEach(function (row) {
            if (row.classList.contains('module-form-actions')) return;
            if (!row.querySelector('input:not([type="hidden"]), select, textarea')) return;
            var labels = row.textContent + ' ' + Array.from(row.querySelectorAll('input,select,textarea')).map(function (control) { return control.name + ' ' + (control.type === 'password' ? '' : control.value); }).join(' ');
            row.hidden = term !== '' && labels.toLowerCase().indexOf(term) === -1;
        });
    });
    function linkFields(form) {
        var type = form.querySelector('[data-admin-link-type]');
        if (type) {
            form.querySelectorAll('[data-admin-link-internal]').forEach(function (group) { group.hidden = type.value !== 'internal'; });
            form.querySelectorAll('[data-admin-link-external]').forEach(function (group) { group.hidden = type.value !== 'external'; });
        }
        form.querySelectorAll('[data-depends-on-field]').forEach(function (dependent) {
            var depName = dependent.getAttribute('data-depends-on-field');
            var op = dependent.getAttribute('data-depends-on-operator') || '==';
            var expected = dependent.getAttribute('data-depends-on-value') || '1';
            var source = form.querySelector('[name="' + depName + '"]');
            if (!source) return;
            var actual = source.type === 'checkbox' ? (source.checked ? '1' : '0') : String(source.value || '');
            var met = op === '!=' ? (actual !== expected) : (actual === expected);
            dependent.hidden = !met;
        });
        form.querySelectorAll('[data-bitmask-group]').forEach(function (group) {
            var id = group.getAttribute('data-bitmask-group');
            var boxes = group.querySelectorAll('[data-bitmask-bit]');
            var mask = 0, active = 0;
            boxes.forEach(function (box) {
                if (box.checked) {
                    mask |= parseInt(box.getAttribute('data-bitmask-bit') || '0', 10);
                    active++;
                }
            });
            var output = group.querySelector('[data-bitmask-output="' + id + '"]');
            if (output) output.textContent = 'Bitmask = ' + mask;
            var countNode = group.querySelector('[data-bitmask-count="' + id + '"]');
            if (countNode) countNode.textContent = active + ' / ' + boxes.length;
        });
    }
    document.querySelectorAll('form').forEach(function (form) {
        linkFields(form);
        form.querySelectorAll('[data-range-sync]').forEach(function (syncWrap) {
            var slider = syncWrap.querySelector('[data-range-slider]');
            var number = syncWrap.querySelector('[data-range-number]');
            if (!slider || !number) return;
            slider.addEventListener('input', function () { number.value = slider.value; dirty = true; });
            number.addEventListener('input', function () { slider.value = number.value; dirty = true; });
        });
        form.querySelectorAll('[data-search-select-filter]').forEach(function (search) {
            var targetId = search.getAttribute('data-search-select-filter');
            var select = form.querySelector('[name="' + targetId + '"]');
            if (!select || !select.options) return;
            select.setAttribute('data-admin-search-ready', '1');
            search.addEventListener('input', function () {
                var term = search.value.trim().toLowerCase();
                Array.from(select.options).forEach(function (option) {
                    option.hidden = !option.selected && term !== '' && option.textContent.toLowerCase().indexOf(term) === -1;
                });
            });
        });
        form.addEventListener('change', function (event) { linkFields(form); if (!form.classList.contains('admin-config-lock') && !event.target.classList.contains('admin-config-option-filter')) dirty = true; });
        form.addEventListener('input', function (event) { if (!form.classList.contains('admin-config-lock') && !event.target.classList.contains('admin-config-option-filter')) dirty = true; });
        form.addEventListener('submit', function (event) {
            var confirmation = form.getAttribute('data-confirm') || form.getAttribute('data-admin-confirm');
            if (confirmation && !window.confirm(confirmation)) { event.preventDefault(); return; }
            if (submitting) { event.preventDefault(); return; }
            submitting = true; dirty = false;
            // Preserve the clicked submit button's name/value in the submitted form.
            window.setTimeout(function () { if(event.defaultPrevented){submitting=false;dirty=true;return;}form.setAttribute('aria-busy', 'true'); form.querySelectorAll('button[type="submit"]').forEach(function (button) { button.disabled = true; }); }, 0);
        });
    });
    document.querySelectorAll('[data-schema-workspace]').forEach(function (workspace) {
        if (!workspace.hasAttribute || !workspace.hasAttribute('data-schema-workspace')) return;
        var presetsRaw = workspace.getAttribute('data-config-presets') || '{}';
        var presets = {};
        try { presets = JSON.parse(presetsRaw) || {}; } catch (e) { presets = {}; }
        var selectEl = workspace.querySelector('[data-config-preset-select]');
        var applyBtn = workspace.querySelector('[data-config-preset-apply]');
        var statusEl = workspace.querySelector('[data-config-preset-status]');
        var form = workspace.querySelector('form');
        if (applyBtn && selectEl && form) {
            applyBtn.addEventListener('click', function () {
                var key = selectEl.value;
                var preset = presets[key];
                if (!preset || !preset.values) return;
                Object.keys(preset.values).forEach(function (fieldId) {
                    var val = preset.values[fieldId];
                    var bitmaskGroup = form.querySelector('[data-bitmask-group="' + fieldId + '"]');
                    if (bitmaskGroup) {
                        var maskInt = parseInt(val, 10) || 0;
                        bitmaskGroup.querySelectorAll('[data-bitmask-bit]').forEach(function (box) {
                            var bit = parseInt(box.getAttribute('data-bitmask-bit') || '0', 10);
                            box.checked = bit > 0 && ((maskInt & bit) === bit);
                        });
                        return;
                    }
                    var multiGroup = form.querySelector('[data-multiselect-group="' + fieldId + '"]');
                    if (multiGroup && Array.isArray(val)) {
                        var strList = val.map(String);
                        multiGroup.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
                            box.checked = strList.indexOf(String(box.value)) !== -1;
                        });
                        return;
                    }
                    var control = form.querySelector('[name="' + fieldId + '"]');
                    if (control) {
                        control.value = typeof val === 'boolean' ? (val ? '1' : '0') : (Array.isArray(val) ? val.join(', ') : String(val));
                        var slider = form.querySelector('[data-range-slider="' + fieldId + '"]');
                        if (slider) slider.value = control.value;
                    }
                });
                linkFields(form);
                dirty = true;
                if (statusEl) statusEl.textContent = 'Loaded preset: ' + preset.label;
            });
        }
        var tabs = workspace.querySelectorAll('[data-schema-tab]');
        var sections = workspace.querySelectorAll('[data-schema-category]');
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function (event) {
                if (event && event.preventDefault) event.preventDefault();
                var targetCat = tab.getAttribute('data-schema-tab') || 'all';
                tabs.forEach(function (t) {
                    var active = t === tab;
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                    if (active) t.setAttribute('aria-current', 'page'); else t.removeAttribute('aria-current');
                });
                sections.forEach(function (sec) {
                    sec.hidden = targetCat !== 'all' && sec.getAttribute('data-schema-category') !== targetCat;
                });
            });
        });
    });
    function enhanceChoices() { document.querySelectorAll('select').forEach(function (select) {
        if(select.hasAttribute('data-admin-search-ready'))return;
        if (select.options.length < 18 || select.multiple) return;
        select.setAttribute('data-admin-search-ready','1');
        var search = document.createElement('input');
        search.type = 'search'; search.className = 'form-control admin-config-option-filter';
        search.placeholder = 'Filter available options'; search.autocomplete = 'off';
        search.setAttribute('aria-label', 'Filter options for ' + (select.getAttribute('aria-label') || select.name || 'this setting'));
        search.addEventListener('input', function () {
            var term = search.value.trim().toLowerCase();
            Array.from(select.options).forEach(function (option) { option.hidden = !option.selected && term !== '' && option.textContent.toLowerCase().indexOf(term) === -1; });
        });
        select.parentNode.insertBefore(search, select);
    }); }
    enhanceChoices();
    document.addEventListener('admin:controls-changed',enhanceChoices);
    document.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-admin-remove-row]');
        if (remove) { var row = remove.closest('tr'); if (row) { row.remove(); dirty = true; } }
    });
    window.addEventListener('beforeunload', function (event) { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('pageshow', function () { submitting = false; document.querySelectorAll('form[aria-busy]').forEach(function (form) { form.removeAttribute('aria-busy'); form.querySelectorAll('button[type="submit"]').forEach(function (button) { button.disabled = false; }); }); });
}());
