(function () {
    'use strict';
    var currency = document.getElementById('currency');
    var amount = document.getElementById('currency_amount');
    if (!currency || !amount) return;
    function syncCurrency() {
        var selected = currency.value !== '';
        amount.disabled = !selected;
        amount.required = selected;
        amount.min = selected ? '1' : '0';
    }
    currency.addEventListener('change', syncCurrency);
    syncCurrency();
}());
