/* Native Castle Siege settings retain server authorization, CSRF and complete-submit checks. */
(function () {
    'use strict';
    const editor = document.querySelector('[data-castle-siege-editor]');
    if (!editor || editor.dataset.siegeRewardsReady) return;
    editor.dataset.siegeRewardsReady = 'true';
    function refreshGroup(group) {
        const role = group.dataset.siegeRewardGroup;
        const rows = Array.from(group.querySelector('[data-siege-reward-list]').children);
        rows.forEach((row, index) => {
            row.querySelector('[data-reward-number]').textContent = String(index + 1);
            row.querySelectorAll('[data-siege-field]').forEach(field => {
                const key = field.dataset.siegeField;
                field.name = role + '[' + index + '][' + key + ']';
                field.id = 'siege-' + role + '-' + index + '-' + key;
                const label = row.querySelector('[data-siege-label="' + key + '"]');
                if (label) label.htmlFor = field.id;
            });
            const kind = row.querySelector('[data-siege-field="kind"]').value;
            row.querySelectorAll('[data-siege-currency-field]').forEach(group => {
                group.hidden = !kind || kind === 'vip';
                group.querySelectorAll('input,select').forEach(field => { field.disabled = group.hidden; field.required = !group.hidden; });
            });
            row.querySelectorAll('[data-siege-vip-field]').forEach(group => {
                group.hidden = kind !== 'vip';
                group.querySelectorAll('input,select').forEach(field => { field.disabled = group.hidden; field.required = !group.hidden; });
            });
            const remove = row.querySelector('[data-siege-remove-reward]');
            remove.textContent = rows.length === 1 ? 'Clear reward' : 'Remove reward';
            remove.setAttribute('aria-label', (rows.length === 1 ? 'Clear ' : 'Remove ') + group.dataset.siegeRoleLabel + ' reward ' + (index + 1));
        });
        editor.querySelector('[data-siege-expected-count="' + role + '"]').value = String(rows.length);
    }
    function refresh() { editor.querySelectorAll('[data-siege-reward-group]').forEach(refreshGroup); }
    function announce(group, text) { group.querySelector('[data-siege-reward-feedback]').textContent = text; }
    editor.addEventListener('change', event => { if (event.target.closest('[data-siege-reward]')) refresh(); });
    editor.addEventListener('click', event => {
        const button = event.target.closest('button[type="button"]');
        if (!button || button.disabled || !editor.contains(button)) return;
        const group = button.closest('[data-siege-reward-group]');
        if (!group) return;
        const list = group.querySelector('[data-siege-reward-list]');
        if (button.hasAttribute('data-siege-add-reward')) {
            list.appendChild(group.querySelector('[data-siege-reward-template]').content.cloneNode(true));
            refresh();
            list.lastElementChild.querySelector('[data-siege-field="kind"]').focus();
            announce(group, 'Reward added. ' + list.children.length + ' reward rows.');
        } else if (button.hasAttribute('data-siege-remove-reward')) {
            const row = button.closest('[data-siege-reward]');
            if (list.children.length > 1) row.remove();
            else {
                row.querySelector('[data-siege-field="kind"]').value = '';
                row.querySelector('[data-siege-field="amount"]').value = '100';
                row.querySelector('[data-siege-field="level"]').value = '';
                row.querySelector('[data-siege-field="days"]').value = '30';
            }
            refresh();
            list.lastElementChild.querySelector('[data-siege-field="kind"]').focus();
            announce(group, 'Reward removed. ' + list.children.length + ' reward rows.');
        } else return;
        editor.dispatchEvent(new Event('change', { bubbles: true }));
        document.dispatchEvent(new CustomEvent('admin:controls-changed'));
    });
    editor.addEventListener('submit', refresh);
    refresh();
}());
