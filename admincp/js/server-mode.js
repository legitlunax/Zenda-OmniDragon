(function () {
    'use strict';
    var workspace = document.getElementById('server-mode');
    if (!workspace) return;
    var editor = workspace.querySelector('#server-mode-editor');
    var search = workspace.querySelector('#server-mode-search');
    var groups = Array.from(workspace.querySelectorAll('[data-server-map-group]'));
    var modified = false;

    function refreshField(input) {
        var field = input.closest('[data-server-mode-field]');
        if (!field) return;
        var different = input.value !== input.getAttribute('data-server-default');
        field.classList.toggle('is-customized', different);
        var indicator = field.querySelector('.server-mode-custom-indicator');
        if (indicator) indicator.hidden = !different;
    }

    function markModified() {
        modified = true;
        workspace.querySelectorAll('button[name="server_mode_action"][value="check"], button[name="server_mode_action"][value="activate"]').forEach(function (button) {
            button.disabled = true;
            button.title = 'Save the edited draft before checking or activating it.';
        });
        var note = workspace.querySelector('.server-mode-save > span');
        if (note) note.textContent = 'Unsaved edits. Save the draft before checking the database.';
    }

    function filterMappings() {
        var term = search ? search.value.trim().toLowerCase() : '';
        var matches = 0;
        groups.forEach(function (group) {
            var title = group.querySelector('summary');
            var table = group.querySelector('.server-mode-table-field');
            var tableInput = table && table.querySelector('input');
            var groupText = (title ? title.textContent : '') + ' ' + (tableInput ? tableInput.value : '');
            var groupMatch = term === '' || groupText.toLowerCase().indexOf(term) !== -1;
            var columnMatch = false;
            group.querySelectorAll('.server-mode-column-grid [data-server-mode-field]').forEach(function (field) {
                var input = field.querySelector('input');
                var text = field.textContent + ' ' + (input ? input.value : '');
                var match = groupMatch || text.toLowerCase().indexOf(term) !== -1;
                field.hidden = !match;
                if (match) columnMatch = true;
            });
            group.hidden = !groupMatch && !columnMatch;
            if (!group.hidden) {
                matches++;
                if (term !== '') group.open = true;
            }
        });
        var count = workspace.querySelector('[data-server-match-count]');
        if (count) count.textContent = matches + ' / ' + groups.length + ' groups';
        var empty = workspace.querySelector('[data-server-no-results]');
        if (empty) empty.hidden = matches !== 0;
    }

    if (editor) {
        editor.querySelectorAll('input[data-server-default]').forEach(refreshField);
        editor.addEventListener('input', function (event) {
            if (event.target === search) return;
            refreshField(event.target);
            markModified();
        });
        editor.addEventListener('change', function (event) {
            if (event.target !== search) markModified();
        });
    }
    if (search) search.addEventListener('input', filterMappings);
    workspace.addEventListener('click', function (event) {
        var reset = event.target.closest('[data-server-reset]');
        if (reset) {
            var input = document.getElementById(reset.getAttribute('data-server-reset'));
            if (input) {
                input.value = input.getAttribute('data-server-default');
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            filterMappings();
            return;
        }
        if (event.target.closest('[data-server-reset-all]') && editor) {
            editor.querySelectorAll('input[data-server-default]').forEach(function (input) {
                input.value = input.getAttribute('data-server-default');
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
            filterMappings();
        }
    });
    workspace.addEventListener('submit', function (event) {
        if (event.target === editor || !modified) return;
        if (event.target.querySelector('button[name="server_mode_action"][value="check"], button[name="server_mode_action"][value="activate"]')) event.preventDefault();
    });
    filterMappings();
}());
