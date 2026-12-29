(function () {
    'use strict';
    var form = document.querySelector('[data-vip-config]');
    if (!form) return;
    var catalog = JSON.parse(form.dataset.catalog), database = form.elements.vip_database, table = form.elements.vip_table;
    function options(select, values, label) {
        var saved = select.value;
        select.replaceChildren(new Option('Choose an option', ''));
        Object.keys(values).forEach(function (key) { select.add(new Option(values[key], key)); });
        select.add(new Option(label, '__custom__'));
        select.value = Object.prototype.hasOwnProperty.call(values, saved) ? saved : '';
    }
    function columns() {
        var values = (catalog[database.value] || {})[table.value] || {};
        ['vip_id_col', 'vip_level_col', 'vip_expire_col'].forEach(function (key) {
            options(form.elements[key], values, 'Advanced: custom column');
        });
    }
    database.addEventListener('change', function () {
        var values = {};
        Object.keys(catalog[database.value] || {}).forEach(function (key) { values[key] = key; });
        options(table, values, 'Advanced: custom table');
        columns();
    });
    table.addEventListener('change', columns);
    form.addEventListener('change', function () {
        if (['vip_table', 'vip_id_col', 'vip_level_col', 'vip_expire_col'].some(function (key) { return form.elements[key].value === '__custom__'; })) form.querySelector('details').open = true;
        document.dispatchEvent(new CustomEvent('admin:controls-changed'));
    });
}());
