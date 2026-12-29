/** Progressive enhancement. Inspect links and search work without JavaScript. */
(function () {
    'use strict';
    var previousFocus = null;
    var inspectionRequest = 0;
    function openDialog(dialog) {
        if (!dialog || typeof dialog.showModal !== 'function') return false;
        previousFocus = document.activeElement;
        dialog.showModal();
        return true;
    }
    function tabs(root) {
        root.querySelectorAll('[data-inspection-tab]').forEach(function (button) {
            button.addEventListener('click', function () {
                root.querySelectorAll('[data-inspection-tab]').forEach(function (tab) {
                    var selected = tab === button;
                    tab.setAttribute('aria-selected', String(selected));
                    tab.tabIndex = selected ? 0 : -1;
                    var panel = root.querySelector('#' + tab.dataset.inspectionTab);
                    if (panel) panel.hidden = !selected;
                });
            });
            button.addEventListener('keydown', function (event) {
                if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(event.key) === -1) return;
                event.preventDefault();
                var buttons = Array.from(root.querySelectorAll('[data-inspection-tab]'));
                var index = buttons.indexOf(button);
                index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
                buttons[index].click(); buttons[index].focus();
            });
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        tabs(document);
        document.querySelectorAll('dialog.exchange-dialog').forEach(function (dialog) {
            dialog.addEventListener('close', function () {
                if (previousFocus && previousFocus.isConnected) previousFocus.focus();
            });
        });
        document.addEventListener('click', function (event) {
            var close = event.target.closest('[data-close-dialog]');
            if (close) { close.closest('dialog').close(); return; }
            var buy = event.target.closest('[data-open-purchase]');
            if (buy) { openDialog(document.getElementById(buy.dataset.openPurchase)); return; }
            var link = event.target.closest('[data-inspect-armory]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            var dialog = document.getElementById('exchange-inspection-dialog');
            if (!dialog || typeof dialog.showModal !== 'function') return;
            event.preventDefault();
            var content = dialog.querySelector('[data-inspection-content]');
            content.textContent = 'Loading sale snapshot…';
            var request = ++inspectionRequest;
            openDialog(dialog);
            fetch(link.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (response) { if (!response.ok) throw new Error('Inspection unavailable'); return response.text(); })
                .then(function (html) {
                    if (!dialog.open || request !== inspectionRequest) return;
                    var parsed = new DOMParser().parseFromString(html, 'text/html');
                    var inspection = parsed.querySelector('[data-exchange-inspection]');
                    if (!inspection) throw new Error('Snapshot unavailable. Refresh the listing or contact support.');
                    content.replaceChildren(document.importNode(inspection, true)); tabs(content);
                })
                .catch(function () { if (request === inspectionRequest) content.textContent = 'Snapshot unavailable. Close this dialog and refresh the listing.'; });
        });
        var filter = document.querySelector('[data-exchange-filter]');
        if (filter) {
            filter.addEventListener('change', function (event) { if (event.target.matches('select, input[type="radio"]')) filter.requestSubmit(); });
            var timer;
            filter.addEventListener('input', function (event) {
                if (event.target.name !== 'q') return;
                clearTimeout(timer); timer = setTimeout(function () { if (filter.checkValidity()) filter.requestSubmit(); }, 650);
            });
        }
    });
}());