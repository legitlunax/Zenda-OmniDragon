(function () {
    'use strict';
    var editor = document.querySelector('[data-lottery-editor]');
    if (!editor) return;
    function refresh() {
        editor.querySelectorAll('[data-lottery-prize]').forEach(function (prize, pi) {
            prize.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/^prizes\[\d+\]/, 'prizes[' + pi + ']');
                field.removeAttribute('id');
            });
            prize.querySelectorAll('[data-lottery-reward]').forEach(function (row, ri) {
                row.querySelectorAll('[name]').forEach(function (field) { field.name = field.name.replace(/\[rewards\]\[\d+\]/, '[rewards][' + ri + ']'); });
                var vip = row.querySelector('select[name$="[kind]"]').value === 'vip';
                row.querySelectorAll('[data-vip-field]').forEach(function (field) { field.hidden = !vip; field.querySelectorAll('input,select').forEach(function (input) { input.disabled = !vip; }); });
                row.querySelectorAll('[data-currency-field]').forEach(function (field) { field.hidden = vip; field.querySelectorAll('input,select').forEach(function (input) { input.disabled = vip; }); });
            });
        });
    }
    editor.addEventListener('change', refresh);
    editor.addEventListener('click', function (event) {
        var button = event.target.closest('button[type="button"]');
        if (!button || button.disabled || button.closest('fieldset[disabled]')) return;
        var prize = button.closest('[data-lottery-prize]');
        if (button.hasAttribute('data-add-prize')) {
            if (editor.querySelectorAll('[data-lottery-prize]').length >= 10) return;
            editor.querySelector('[data-prizes]').appendChild(document.getElementById('lottery-prize-template').content.cloneNode(true));
        } else if (button.hasAttribute('data-remove-prize')) {
            if (editor.querySelectorAll('[data-lottery-prize]').length > 1) prize.remove();
        } else if (button.hasAttribute('data-add-reward')) {
            if (prize.querySelectorAll('[data-lottery-reward]').length >= 10) return;
            prize.querySelector('[data-rewards]').appendChild(document.getElementById('lottery-reward-template').content.cloneNode(true));
        } else if (button.hasAttribute('data-remove-reward')) {
            if (prize.querySelectorAll('[data-lottery-reward]').length > 1) button.closest('[data-lottery-reward]').remove();
        }
        refresh();
    });
    editor.addEventListener('submit', function () { editor.querySelector('button[type="submit"]').disabled = true; });
    refresh();
}());
