(function () {
    'use strict';
    // Loop through enabled homepage rankings, keeping manual navigation available.
    var root = document.querySelector('[data-home-rankings]');
    if (!root) return;
    var groups = Array.from(root.querySelectorAll('[data-ranking-group]'));
    var previous = root.querySelector('[data-ranking-prev]');
    var next = root.querySelector('[data-ranking-next]');
    var label = root.querySelector('[data-ranking-page]');
    if (groups.length < 2) { root.dataset.homeRankings = 'single'; return; }
    var index = 0;
    var timer = null;
    function restartRotation() {
        if (timer !== null) window.clearInterval(timer);
        timer = null;
        if (!document.hidden) timer = window.setInterval(function () {
            // Do not hide a profile link or list while someone is using the keyboard.
            if (!root.contains(document.activeElement)) show(index + 1);
        }, 3000);
    }
    function show(target) {
        index = ((target % groups.length) + groups.length) % groups.length;
        groups.forEach(function (group, position) { group.hidden = position !== index; });
        if (label) label.textContent = String(index + 1);
        if (previous) previous.disabled = false;
        if (next) next.disabled = false;
    }
    if (previous) previous.addEventListener('click', function () { show(index - 1); restartRotation(); });
    if (next) next.addEventListener('click', function () { show(index + 1); restartRotation(); });
    root.addEventListener('keydown', function (event) {
        if (event.target !== previous && event.target !== next) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        show(index + (event.key === 'ArrowRight' ? 1 : -1));
        restartRotation();
    });
    document.addEventListener('visibilitychange', restartRotation);
    show(0);
    restartRotation();
}());
