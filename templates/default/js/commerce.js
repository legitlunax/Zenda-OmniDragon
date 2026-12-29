/* Live previews only. The server validates products, pricing, points and delivery. */
(function () {
    'use strict';
    document.querySelectorAll('[data-commerce-form]').forEach(function (form) {
        if (form.dataset.commerceReady) return;
        var config;
        try { config = JSON.parse(form.dataset.config); } catch (_) { return; }
        form.dataset.commerceReady = 'true';
        var copy = config.copy || {}, vote = config.mode === 'vote';
        var cards = Array.from(form.querySelectorAll('[data-commerce-product]'));
        var submit = form.querySelector('[data-commerce-submit]');
        function number(value) { var n = Number(value); return Number.isFinite(n) ? n : 0; }
        function integer(value) { return Math.max(1, Math.floor(number(value))); }
        function fmt(value) { return value.toLocaleString('en-US'); }
        function money(value) { return (config.symbol || '$') + value.toFixed(2) + ' ' + (config.currency || ''); }
        function discount(type, variant) {
            var steps = (config.discounts || {})[type] || [];
            // Match the server's descending threshold order, including non-monotonic discounts.
            for (var i = 0; i < steps.length; i++) if (variant >= number(steps[i].from)) return number(steps[i].percent);
            return 0;
        }
        function cell(key, value) { var el = form.querySelector('[data-summary="' + key + '"]'); if (el) el.textContent = value; }
        function price(card) {
            var radio = card.querySelector('input[name="product"]');
            var select = card.querySelector('[data-commerce-variant]');
            var vip = radio.dataset.type === 'vip', variant = select ? integer(select.value) : integer(form.elements.vip_days.value);
            if (!vip && !select) variant = 1;
            var base = number(radio.dataset.base) * (vip ? variant / integer(radio.dataset.days) : variant);
            var pct = vote ? 0 : discount(radio.dataset.type, variant);
            var total = vote ? Math.ceil(base) : Math.round((base * (1 - pct / 100) + Number.EPSILON) * 100) / 100;
            var receive = vip ? fmt(variant) + ' ' + copy.days : fmt(number(radio.dataset.amount) * variant) + ' ' + radio.dataset.name;
            card.querySelector('[data-commerce-price]').textContent = vote ? fmt(total) + ' ' + config.pointsName : money(total);
            card.querySelector('[data-commerce-receive]').textContent = receive;
            var old = card.querySelector('[data-commerce-old]'), badge = card.querySelector('[data-commerce-discount]');
            old.hidden = badge.hidden = pct <= 0;
            old.textContent = vote ? '' : money(base);
            badge.textContent = '−' + pct + '%';
            var label = card.querySelector('.commerce-select-product span');
            if (label) label.textContent = radio.checked ? copy.selected : copy.select;
            return { radio: radio, variant: variant, total: total, discount: pct, receive: receive };
        }
        function refresh() {
            var selected = null;
            cards.forEach(function (card) { var item = price(card); if (item.radio.checked && !item.radio.disabled) selected = item; });
            var gateway = form.querySelector('input[name="gateway"]:checked');
            var tebex = form.querySelector('[data-tebex-note]');
            if (tebex) tebex.hidden = !gateway || gateway.value !== 'tebex';
            if (!selected) {
                cell('product', vote ? copy.chooseReward : copy.choose);cell('receive', '—');cell('total', '—');
                if (submit) submit.disabled = true;
                return;
            }
            var vip = selected.radio.dataset.type === 'vip';
            form.elements.quantity.value = vip ? 1 : selected.variant;
            form.elements.vip_days.value = vip ? selected.variant : integer(form.elements.vip_days.value);
            cell('product', selected.radio.dataset.name);cell('receive', selected.receive);
            cell('total', vote ? fmt(selected.total) : (config.symbol || '$') + selected.total.toFixed(2));
            if (vote) {
                var balance = Math.max(0, number(config.balance)), needed = Math.max(0, selected.total - balance);
                cell('remaining', needed > 0 ? '—' : fmt(balance - selected.total));
                var progress = form.querySelector('[data-commerce-progress]');
                if (progress) progress.value = selected.total > 0 ? Math.min(100, balance / selected.total * 100) : 100;
                var message = form.querySelector('[data-affordability]');
                if (message) { message.textContent = needed ? copy.needPoints.replace('{points}', fmt(needed)) : copy.enough; message.classList.toggle('is-affordable', needed === 0); }
                if (submit) submit.disabled = needed > 0;
            } else {
                var discountRow = form.querySelector('[data-summary-discount]');
                if (discountRow) discountRow.hidden = selected.discount <= 0;
                cell('discount', '−' + selected.discount + '%');
                if (submit) submit.disabled = !gateway;
            }
        }
        cards.forEach(function (card) {
            var radio = card.querySelector('input[name="product"]');
            var select = card.querySelector('[data-commerce-variant]');
            if (select) {
                select.disabled = radio.disabled;
                select.addEventListener('change', function () { if (!radio.disabled) radio.checked = true; refresh(); });
            }
        });
        form.addEventListener('change', refresh);
        form.addEventListener('submit', function (event) { refresh(); if (submit && submit.disabled) event.preventDefault(); });
        window.addEventListener('pageshow', refresh);
        refresh();
    });
})();
