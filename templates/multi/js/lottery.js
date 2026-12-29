(function () {
    'use strict';
    var panel = document.querySelector('[data-lottery-clock]');
    if (!panel) return;
    var started = performance.now(), base = Number(panel.dataset.lotteryClock), timer;
    function tick() {
        if (document.hidden) return;
        var now = base + (performance.now() - started) / 1000;
        panel.querySelectorAll('[data-lottery-until]').forEach(function (node) {
            var left = Math.max(0, Math.ceil(Number(node.dataset.lotteryUntil) - now));
            node.textContent = left ? Math.floor(left / 86400) + 'd ' + Math.floor(left % 86400 / 3600) + 'h ' + Math.floor(left % 3600 / 60) + 'm ' + left % 60 + 's' : (node.dataset.lotteryEnded || panel.dataset.lotteryEnded);
            if (!left) {
                var card = node.closest('.lottery-card');
                if (card) card.querySelectorAll('button[type="submit"]').forEach(function (button) { button.disabled = true; });
            }
        });
    }
    function schedule() { clearInterval(timer); tick(); if (!document.hidden) timer = setInterval(tick, 1000); }
    document.addEventListener('visibilitychange', schedule);
    panel.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () { form.querySelectorAll('button[type="submit"]').forEach(function (button) { button.disabled = true; }); });
    });
    schedule();
}());
