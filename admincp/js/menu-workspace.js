(function () {
    'use strict';
    var workspace = document.querySelector('.admin-menu-workspace');
    if (!workspace) return;
    var entries = Array.from(workspace.querySelectorAll('[data-menu-entry]'));
    var search = workspace.querySelector('[data-menu-search]');
    var status = workspace.querySelector('[data-menu-status]');
    var empty = workspace.querySelector('[data-menu-empty]');
    var expand = workspace.querySelector('[data-menu-expand]');
    function filterEntries() {
        var term = search.value.trim().toLowerCase();
        var count = 0;
        entries.forEach(function (entry) {
            entry.hidden = (status.value !== 'all' && entry.dataset.menuState !== status.value) ||
                (term !== '' && entry.querySelector('.menu-entry-summary').textContent.toLowerCase().indexOf(term) === -1);
            if (!entry.hidden) count++;
        });
        empty.hidden = count > 0 || entries.length === 0;
        updateExpandLabel();
    }
    function updateExpandLabel() {
        var visible = entries.filter(function (entry) { return !entry.hidden; });
        expand.disabled = visible.length === 0;
        expand.textContent = visible.length && visible.every(function (entry) { return entry.open; }) ? 'Collapse all' : 'Expand all';
    }
    search.addEventListener('input', filterEntries);
    status.addEventListener('change', filterEntries);
    expand.addEventListener('click', function () {
        var visible = entries.filter(function (entry) { return !entry.hidden; });
        var open = !visible.every(function (entry) { return entry.open; });
        visible.forEach(function (entry) { entry.open = open; });
        updateExpandLabel();
    });
    entries.forEach(function (entry) { entry.addEventListener('toggle', updateExpandLabel); });
    function updateCustomPath(form) {
        var page = form.querySelector('[name="page"]');
        var custom = form.querySelector('[data-menu-custom-path]');
        if (page && custom) custom.hidden = page.value !== '__custom__';
    }
    workspace.querySelectorAll('form').forEach(function (form) {
        updateCustomPath(form);
        form.addEventListener('change', function () { updateCustomPath(form); });
    });
    workspace.addEventListener('click', function (event) {
        var remove = event.target.closest('button[data-admin-confirm]');
        if (remove && !window.confirm(remove.getAttribute('data-admin-confirm'))) event.preventDefault();
    });
    var add = workspace.querySelector('.menu-workspace-heading a');
    var newEntry = workspace.querySelector('.menu-entry-new');
    add.addEventListener('click', function () { newEntry.open = true; });
    updateExpandLabel();
}());
