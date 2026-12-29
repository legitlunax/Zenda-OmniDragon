(function () {
    'use strict';
    document.querySelectorAll('[data-public-card-order] .public-card-order-buttons').forEach(function (buttons) { buttons.hidden = false; });
    document.querySelectorAll('.public-row-order').forEach(function (buttons) { buttons.hidden = false; });
    function renumber(body) {
        Array.from(body.children).forEach(function (row, index) {
            row.querySelectorAll('input,select,label').forEach(function (field) {
                ['name', 'id', 'for'].forEach(function (attribute) {
                    if (field.hasAttribute(attribute)) field.setAttribute(attribute, field.getAttribute(attribute).replace(/\[\d+\]/, '[' + index + ']'));
                });
            });
        });
    }
    document.addEventListener('click', function (event) {
        var rowMove = event.target.closest('[data-public-row-move]');
        if (rowMove) {
            var current = rowMove.closest('tr'), rows = current.parentElement;
            var sibling = Number(rowMove.dataset.publicRowMove) < 0 ? current.previousElementSibling : current.nextElementSibling;
            if (!sibling) return;
            if (Number(rowMove.dataset.publicRowMove) < 0) rows.insertBefore(current, sibling);
            else rows.insertBefore(sibling, current);
            renumber(rows);
            rowMove.focus();
            return;
        }
        var move = event.target.closest('[data-public-card-move]');
        if (move) {
            var group = move.closest('[data-public-card-order]');
            if (!group || move.disabled) return;
            var choices = Array.from(group.querySelectorAll('select'));
            var selected = move.closest('.admin-config-field').querySelector('select');
            var index = choices.indexOf(selected), next = index + Number(move.dataset.publicCardMove);
            if (index < 0 || next < 0 || next >= choices.length) return;
            var value = selected.value; selected.value = choices[next].value; choices[next].value = value;
            selected.dispatchEvent(new Event('change', { bubbles: true }));
            choices[next].dispatchEvent(new Event('change', { bubbles: true })); choices[next].focus();
            return;
        }
        var button = event.target.closest('[data-public-add]');
        if (!button) return;
        var body = button.parentElement.querySelector('[data-public-rows]');
        if (!body || body.children.length >= 101) return;
        var row = body.lastElementChild.cloneNode(true), index = body.children.length;
        row.querySelectorAll('input,select,label').forEach(function (field) {
            ['name', 'id', 'for'].forEach(function (attribute) {
                if (field.hasAttribute(attribute)) field.setAttribute(attribute, field.getAttribute(attribute).replace(/\[\d+\]/, '[' + index + ']'));
            });
            if (field.tagName === 'INPUT') { field.value = field.type === 'checkbox' ? '1' : ''; field.checked = false; }
            if (field.tagName === 'SELECT') field.selectedIndex = 0;
        });
        body.appendChild(row);
        row.querySelector('input,select').focus();
    });
}());
