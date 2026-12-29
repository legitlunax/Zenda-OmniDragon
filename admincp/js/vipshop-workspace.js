'use strict';
(() => {
    const workspace = document.querySelector('[data-vipshop-workspace]');
    if (!workspace) return;
    const tabs = [...workspace.querySelectorAll('[data-vipshop-tab]')];
    const panels = [...workspace.querySelectorAll('[data-vipshop-panel]')];
    const form = workspace.querySelector('#vipshop-settings');
    const current = workspace.querySelector('[data-vipshop-current]');
    function controlsChanged() {
        form.dispatchEvent(new Event('change', {bubbles: true}));
        document.dispatchEvent(new CustomEvent('admin:controls-changed'));
    }
    function markRemoval(row) {
        const remove = row.querySelector('[data-shop-remove]');
        row.classList.toggle('vipshop-product--removed', remove.checked);
        row.querySelectorAll('[name]').forEach(field => {
            if (field === remove || field.name.endsWith('[original_code]')) return;
            field.disabled = remove.checked;
        });
    }
    workspace.querySelectorAll('[data-shop-product-add]').forEach(button => {
        const category = button.dataset.shopProductAdd;
        const list = workspace.querySelector('[data-shop-product-list="' + category + '"]');
        const template = workspace.querySelector('[data-shop-product-template="' + category + '"]');
        let index = list.querySelectorAll('[data-shop-product]').length;
        button.addEventListener('click', () => {
            if (form.querySelectorAll('[data-shop-product]').length >= 200) {
                window.alert('Use at most 200 products. Remove unused new rows before adding more.');
                return;
            }
            const row = template.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name],[id],[for]').forEach(field => {
                ['name', 'id', 'for'].forEach(attribute => {
                    const value = field.getAttribute(attribute);
                    if (value) field.setAttribute(attribute, value.replace(/__INDEX__/g, String(index)));
                });
            });
            ++index;
            list.appendChild(row);
            controlsChanged();
            row.querySelector('[name$="[code]"]').focus();
        });
    });
    form.addEventListener('change', event => {
        if (event.target.matches('[data-shop-remove]')) markRemoval(event.target.closest('[data-shop-product]'));
    });
    // A single payload avoids PHP's max_input_vars truncating a large catalog.
    // Keep native names intact so canceled submissions and browser Back still work.
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const products = {vips: [], coins: []};
        form.querySelectorAll('[data-shop-product]').forEach(row => {
            const product = {};
            row.querySelectorAll('[name]').forEach(field => {
                if (field.disabled || ((field.type === 'radio' || field.type === 'checkbox') && !field.checked)) return;
                const key = field.name.match(/\[([^\]]+)\]$/)[1];
                product[key] = field.value;
            });
            products[row.dataset.shopProduct].push(product);
        });
        let payload = form.querySelector('[name="products_json"]');
        if (!payload) {
            payload = document.createElement('input');
            payload.type = 'hidden';
            payload.name = 'products_json';
            // Place it first so it survives max_input_vars even on large forms.
            form.prepend(payload);
        }
        payload.value = JSON.stringify(products);
        // Marker and provider fields must also survive: disable duplicate rows
        // only while the browser captures this successful submission.
        const fields = [...form.querySelectorAll('[data-shop-product] [name]')].filter(field => !field.disabled);
        fields.forEach(field => { field.disabled = true; });
        setTimeout(() => { fields.forEach(field => { field.disabled = false; }); }, 0);
    });
    function activate(id, updateUrl = true) {
        if (!tabs.some(tab => tab.dataset.vipshopTab === id)) id = 'general';
        tabs.forEach(tab => {
            const selected = tab.dataset.vipshopTab === id;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.vipshopPanel !== id; });
        form.hidden = id === 'orders' || id === 'xsolla';
        current.value = id;
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('vipshop_tab', id);
            window.history.replaceState(null, '', url);
        }
        if (id === 'orders' && window.jQuery && jQuery.fn.dataTable && jQuery.fn.dataTable.isDataTable('#zero_config')) {
            jQuery('#zero_config').DataTable().columns.adjust();
        }
    }
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            activate(tab.dataset.vipshopTab);
        });
        tab.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next === undefined) return;
            event.preventDefault();
            activate(tabs[next].dataset.vipshopTab);
            tabs[next].focus();
        });
    });
    // Reveal the first invalid field before browser validation tries to focus it.
    let validationInProgress = false;
    form.addEventListener('invalid', event => {
        if (validationInProgress) return;
        const panel = event.target.closest('[data-vipshop-panel]');
        if (!panel) return;
        validationInProgress = true;
        activate(panel.dataset.vipshopPanel);
        setTimeout(() => { validationInProgress = false; }, 0);
    }, true);
    window.addEventListener('popstate', () => activate(new URL(location.href).searchParams.get('vipshop_tab') || 'general', false));
})();
