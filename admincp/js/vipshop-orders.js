'use strict';
(() => {
    const panel = document.querySelector('#vipshop-panel-orders');
    const navigation = panel && panel.querySelector('[data-order-categories]');
    if (!navigation) return;
    const links = [...navigation.querySelectorAll('[data-order-filter]')];
    const table = panel.querySelector('#zero_config');
    const rows = table ? [...table.querySelectorAll('tbody tr[data-order-category]')] : [];
    const fields = rows.flatMap(row => [...row.querySelectorAll('input[name="order_category"]')]);
    const wrapper = panel.querySelector('[data-order-table]');
    const empty = panel.querySelector('[data-order-empty]');
    const descriptions = [...panel.querySelectorAll('[data-order-description]')];
    let category = navigation.dataset.orderCategory;
    const jq = window.jQuery;
    const usesDataTables = !!(table && jq && jq.fn.dataTable);
    if (usesDataTables) {
        // Register before the shared initializer; never filter another AdminCP table.
        jq.fn.dataTable.ext.search.push((settings, data, index) => {
            if (settings.nTable !== table || category === 'all') return true;
            return settings.aoData[index].nTr.dataset.orderCategory === category;
        });
        rows.forEach(row => { row.hidden = false; });
    }
    function select(value, updateUrl = true) {
        const selected = links.find(link => link.dataset.orderFilter === value) || links[0];
        category = selected.dataset.orderFilter;
        navigation.dataset.orderCategory = category;
        links.forEach(link => {
            if (link === selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        descriptions.forEach(description => { description.hidden = description.dataset.orderDescription !== category; });
        fields.forEach(field => { field.value = category; });
        if (empty) {
            const noOrders = !rows.some(row => category === 'all' || row.dataset.orderCategory === category);
            empty.hidden = !noOrders;
            wrapper.hidden = noOrders;
            empty.querySelector('[data-order-empty-label]').textContent = `No ${category} orders`;
        }
        if (usesDataTables && jq.fn.dataTable.isDataTable(table)) {
            jq(table).DataTable().page('first').draw().columns.adjust();
        } else if (!usesDataTables) {
            rows.forEach(row => { row.hidden = category !== 'all' && row.dataset.orderCategory !== category; });
        }
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('vipshop_tab', 'orders');
            url.searchParams.set('order_category', category);
            window.history.pushState(null, '', url);
        }
    }
    links.forEach(link => link.addEventListener('click', event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        select(link.dataset.orderFilter);
    }));
    window.addEventListener('popstate', () => select(new URL(window.location.href).searchParams.get('order_category') || 'all', false));
    select(category, false);
})();
