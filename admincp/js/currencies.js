(function () {
    'use strict';
    var workspace = document.querySelector('.admin-currencies');
    if (!workspace) return;
    var search = workspace.querySelector('[data-currency-search]');
    var filter = workspace.querySelector('[data-currency-filter]');
    var cards = Array.from(workspace.querySelectorAll('[data-currency-card]'));
    var empty = workspace.querySelector('[data-currency-empty]');
    function filterCurrencies() {
        var term = search.value.trim().toLowerCase();
        var count = 0;
        cards.forEach(function (card) {
            var text = card.querySelector('.currency-card-heading').textContent + ' ' + card.querySelector('.currency-mapping').textContent;
            card.hidden = (term !== '' && text.toLowerCase().indexOf(term) === -1) ||
                (filter.value !== 'all' && card.dataset.currencyDisplay !== filter.value);
            if (!card.hidden) count++;
        });
        empty.hidden = count > 0;
    }
    if (search && filter) {
        search.addEventListener('input', filterCurrencies);
        filter.addEventListener('change', filterCurrencies);
    }
    var form = workspace.querySelector('[data-credit-config]');
    var advanced = form.querySelector('.currency-advanced');
    var prefix = form.dataset.creditPrefix;
    function showAdvanced() {
        if (['table', 'credits_column', 'user_column'].some(function (name) {
            return form.elements[prefix + '_' + name].value === '__custom__';
        })) advanced.open = true;
    }
    form.addEventListener('change', showAdvanced);
    showAdvanced();
}());
