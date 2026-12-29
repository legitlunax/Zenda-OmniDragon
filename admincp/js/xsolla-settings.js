'use strict';
(() => {
    const form = document.querySelector('[data-xsolla-settings]');
    if (!form) return;
    const table = form.querySelector('[data-xsolla-mappings]');
    const tbody = table.querySelector('tbody');
    const definitions = JSON.parse(table.dataset.variants);
    const add = form.querySelector('[data-xsolla-add]');
    const status = form.querySelector('[data-xsolla-row-status]');
    let nextIndex = tbody.rows.length;
    const blankRow = tbody.rows[tbody.rows.length - 1].cloneNode(true);
    function rowLimit() {
        add.disabled = tbody.rows.length >= 200;
    }
    function clear(row) {
        row.querySelectorAll('input, select').forEach(field => { field.value = ''; });
        variants(row);
    }
    function variants(row) {
        const product = row.querySelector('[data-xsolla-product]');
        const variant = row.querySelector('[data-xsolla-variant]');
        const definition = definitions[product.value] || {};
        variant.replaceChildren(new Option('Choose duration or quantity', ''));
        if (Array.isArray(definition.days)) {
            definition.days.forEach(days => variant.add(new Option(`${days} days`, String(days))));
        } else if (definition.max) {
            for (let quantity = 1; quantity <= Math.min(10000, definition.max); quantity++) {
                variant.add(new Option(`x${quantity} base packs`, String(quantity)));
            }
        }
    }
    add.addEventListener('click', () => {
        if (tbody.rows.length >= 200) return;
        const row = blankRow.cloneNode(true);
        row.querySelectorAll('[name]').forEach(field => {
            field.name = field.name.replace(/xsolla_rows\[\d+\]/, `xsolla_rows[${nextIndex}]`);
        });
        clear(row);
        nextIndex++;
        tbody.append(row);
        rowLimit();
        row.querySelector('[data-xsolla-product]').focus();
        status.textContent = 'New mapping row added. Save Xsolla settings to apply your changes.';
    });
    tbody.addEventListener('click', event => {
        const button = event.target.closest('[data-xsolla-remove]');
        if (!button || !tbody.contains(button)) return;
        const row = button.closest('[data-xsolla-row]');
        if (tbody.rows.length === 1) clear(row);
        else row.remove();
        rowLimit();
        status.textContent = 'Mapping removed from this form. Save Xsolla settings to apply your changes.';
    });
    tbody.addEventListener('change', event => {
        if (event.target.matches('[data-xsolla-product]')) variants(event.target.closest('[data-xsolla-row]'));
    });
    function selectedRows() {
        return Array.from(tbody.rows).map(row => {
            const fields = Array.from(row.querySelectorAll('[name]'));
            const result = {};
            fields.forEach(field => { result[field.name.match(/\[([^\]]+)\]$/)[1]] = field.value; });
            return result;
        });
    }
    form.addEventListener('submit', () => {
        let payload = form.querySelector('[name="xsolla_mapping_json"]');
        if (!payload) {
            payload = document.createElement('input');
            payload.type = 'hidden';
            payload.name = 'xsolla_mapping_json';
            form.append(payload);
        }
        payload.value = JSON.stringify(selectedRows());
    });
    form.addEventListener('formdata', event => {
        // Five fields per row exceed PHP's default input limit at 200 mappings.
        // Keep controls intact for repeated submissions and browser Back.
        Array.from(event.formData.keys()).forEach(name => {
            if (name.startsWith('xsolla_rows[')) event.formData.delete(name);
        });
        event.formData.set('xsolla_mapping_json', JSON.stringify(selectedRows()));
    });
    rowLimit();
})();
