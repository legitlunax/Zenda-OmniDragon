/* Open the generated checks.html in Chrome. All forms and accounts are synthetic. */
(async function () {
    'use strict';
    var checks = 0, frames = document.getElementById('frames'), result = document.getElementById('result');
    function check(ok, label) { if (!ok) throw new Error(label); checks++; }
    function change(frame, input) { input.dispatchEvent(new frame.contentWindow.Event('input', {bubbles:true})); }
    async function render(id, width) {
        var frame = document.createElement('iframe'); frame.width = width; frame.height = 1050;
        var ready = new Promise(function (resolve, reject) { frame.onload = resolve; frame.onerror = reject; });
        frame.src = id + '.html'; frames.appendChild(frame); await ready;
        return frame;
    }
    try {
        for (var id of ['downloads','profiles','rankings','castlesiege','guilds','marketchar','events','voteshop','socialshares','discordlink']) {
            var frame = await render(id, 1280), doc = frame.contentDocument, win = frame.contentWindow;
            check(JSON.stringify(win.moduleOriginalForms) === JSON.stringify(win.moduleFormSnapshot()), id + ': layout enhancement preserves native field values and form ownership');
            check(doc.documentElement.scrollWidth <= doc.documentElement.clientWidth + 1, id + ': desktop has no page overflow');
            var tables = doc.querySelectorAll('.module-field-table');
            if (tables.length) check(win.getComputedStyle(tables[0]).display === 'grid', id + ': settings appear as control cards');
            doc.querySelector('[data-module-navigation-search]').value = 'Downloads'; change(frame, doc.querySelector('[data-module-navigation-search]'));
            check(Array.from(doc.querySelectorAll('[data-module-link]')).filter(function (link) { return !link.hidden; }).length === 1, id + ': module navigation filters correctly');
            check(doc.querySelector('[data-module-save-state]').textContent === 'Saved settings', id + ': navigation search does not mark settings dirty');
            doc.getElementById('admin-help-toggle').click();
            check(doc.body.classList.contains('admin-show-help'), id + ': field help is accessible');
            var control = doc.querySelector('[data-module-content] form select');
            if (control) { control.dispatchEvent(new win.Event('change', {bubbles:true})); check(doc.querySelector('[data-module-save-state]').textContent === 'Unsaved changes', id + ': editing indicates unsaved changes'); }
            if (id === 'events') {
                var rows = doc.querySelectorAll('#event-config-table tbody tr').length;
                doc.getElementById('add-event-row').click();
                check(doc.querySelectorAll('#event-config-table tbody tr').length === rows + 1, 'Event row can be added in the redesigned table');
                var row = doc.querySelector('#event-config-table tbody tr:last-child'); row.querySelector('[data-event-time-add]').click();
                check(row.querySelectorAll('input[type=time]').length === 2, 'Multiple event times can still be added');
                row.querySelector('[data-admin-remove-row]').click(); check(doc.querySelectorAll('#event-config-table tbody tr').length === rows, 'Event row can be removed');
            }
            if (id === 'rankings') {
                doc.getElementById('admin-config-filter').value = 'Default ranking'; change(frame, doc.getElementById('admin-config-filter'));
                check(!doc.querySelector('.module-form-actions').hidden, 'Searching settings keeps the save action available');
            }
            frame.width = 390;
            await new Promise(function (resolve) { win.requestAnimationFrame(resolve); });
            check(doc.documentElement.scrollWidth <= doc.documentElement.clientWidth + 1, id + ': mobile has no page overflow');
            if (tables.length) check(win.getComputedStyle(tables[0]).gridTemplateColumns.split(' ').length === 1, id + ': mobile control cards use one column');
        }
        var directory = await render('directory',1280), catalog = directory.contentDocument;
        check(catalog.querySelectorAll('[data-module-card]').length === 11, 'Directory includes every module');
        catalog.querySelector('[data-module-group="Community"]').click();
        check(Array.from(catalog.querySelectorAll('[data-module-card]')).filter(function (card) { return !card.hidden; }).length === 3, 'Directory category filter shows community modules');
        var search = catalog.querySelector('[data-module-search]'); search.value = 'Discord'; change(directory,search);
        check(Array.from(catalog.querySelectorAll('[data-module-card]')).filter(function (card) { return !card.hidden; }).length === 1, 'Directory search combines with the selected category');
        search.value = 'missing module'; change(directory,search); check(!catalog.querySelector('[data-module-empty]').hidden, 'Empty search has a clear result message');
        directory.width = 390;await new Promise(function (resolve) { directory.contentWindow.requestAnimationFrame(resolve); });
        check(catalog.documentElement.scrollWidth <= catalog.documentElement.clientWidth + 1, 'Module directory has no mobile overflow');
        result.textContent = 'PASS: ' + checks + ' browser layout, responsive, form preservation, filtering, help and dynamic event checks.';
    } catch (error) { result.textContent = 'FAIL: ' + error.message; }
}());
