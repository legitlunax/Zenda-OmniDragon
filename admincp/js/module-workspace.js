(function () {
    'use strict';
    var directory = document.querySelector('[data-module-directory]');
    if (directory) {
        var search = directory.querySelector('[data-module-search]'), group = 'all';
        var cards = Array.from(directory.querySelectorAll('[data-module-card]'));
        var filters = Array.from(directory.querySelectorAll('[data-module-group]'));
        function filterDirectory() {
            var term = search.value.trim().toLowerCase(), count = 0;
            cards.forEach(function (card) {
                card.hidden = (group !== 'all' && card.dataset.group !== group) || card.textContent.toLowerCase().indexOf(term) === -1;
                if (!card.hidden) count++;
            });
            directory.querySelector('[data-module-empty]').hidden = count !== 0;
        }
        search.addEventListener('input', filterDirectory);
        filters.forEach(function (button) { button.addEventListener('click', function () {
            group = button.dataset.moduleGroup;
            filters.forEach(function (item) { item.setAttribute('aria-pressed', item === button ? 'true' : 'false'); });
            filterDirectory();
        }); });
    }
    var workspace = document.querySelector('[data-module-workspace]');
    if (!workspace) return;
    var navigationSearch = workspace.querySelector('[data-module-navigation-search]');
    navigationSearch.addEventListener('input', function () {
        var term = navigationSearch.value.trim().toLowerCase(), count = 0;
        workspace.querySelectorAll('.module-navigation-group').forEach(function (group) {
            var visible = false;
            group.querySelectorAll('[data-module-link]').forEach(function (link) {
                link.hidden = link.textContent.toLowerCase().indexOf(term) === -1;
                if (!link.hidden) { visible = true; count++; }
            });
            group.hidden = !visible;
        });
        workspace.querySelector('[data-module-navigation-empty]').hidden = count !== 0;
    });
    var content = workspace.querySelector('[data-module-content]');
    // Keep controls inside their original forms, with names, values and submit actions intact.
    content.querySelectorAll('table').forEach(function (table, index) {
        var rows = Array.from(table.rows);
        var settings = rows.filter(function (row) {
            return row.cells.length === 2 && row.cells[0].tagName === 'TH' && row.cells[1].tagName === 'TD';
        });
        var fieldTable = !table.tHead && settings.length > 0 && rows.every(function (row) {
            return settings.indexOf(row) !== -1 || (row.cells.length === 1 && row.cells[0].colSpan === 2);
        });
        if (fieldTable) {
            table.classList.add('module-field-table');
            table.setAttribute('role', 'presentation');
            settings.forEach(function (row, rowIndex) {
                row.classList.add('module-setting-card');
                var heading = row.cells[0];
                if (!heading.id) heading.id = 'module-setting-' + index + '-' + rowIndex;
                row.cells[1].querySelectorAll('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]),select,textarea').forEach(function (control) {
                    if (!control.labels.length && !control.hasAttribute('aria-label') && !control.hasAttribute('aria-labelledby')) control.setAttribute('aria-labelledby', heading.id);
                });
            });
            rows.filter(function (row) { return settings.indexOf(row) === -1; }).forEach(function (row) { row.classList.add('module-form-actions'); });
        } else {
            table.classList.add('module-data-table');
            if (!table.parentElement.classList.contains('table-responsive')) {
                var scroll = document.createElement('div'); scroll.className = 'module-table-scroll';
                table.before(scroll); scroll.appendChild(table);
            }
        }
    });
    // Native anchors keep long sections accessible without hiding any required fields.
    var contents = workspace.querySelector('[data-module-contents]');
    content.querySelectorAll(':scope > h3,:scope > h1:not(:first-child),:scope > form > h3').forEach(function (heading, index) {
        if (!heading.id) heading.id = 'module-section-' + index;
        var link = document.createElement('a'); link.href = '#' + heading.id; link.textContent = heading.textContent;
        contents.appendChild(link); contents.hidden = false;
    });
    content.querySelectorAll('form').forEach(function (form) {
        var controls = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]),select,textarea');
        if (controls.length < 2) return;
        var buttons = Array.from(form.children).filter(function (child) { return child.type === 'submit'; });
        if (buttons.length) {
            var footer = document.createElement('footer'); footer.className = 'module-save-bar';
            var note = document.createElement('span'); note.textContent = 'Changes apply after saving.'; footer.appendChild(note);
            buttons.forEach(function (button) { footer.appendChild(button); }); form.appendChild(footer);
        }
        function markChanged(event) {
            if (event.target.classList.contains('admin-config-option-filter')) return;
            var state = workspace.querySelector('[data-module-save-state]');
            state.textContent = 'Unsaved changes'; state.classList.add('is-dirty');
        }
        form.addEventListener('input', markChanged); form.addEventListener('change', markChanged);
    });
}());
