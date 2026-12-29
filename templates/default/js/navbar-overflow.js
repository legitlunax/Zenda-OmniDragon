(function () {
    'use strict';
    var nav = document.getElementById('muex-navbar');
    var links = document.getElementById('muex-nav-links');
    var panel = document.getElementById('muex-extras-links');
    if (!nav || !links || !panel) return;
    var list = links.querySelector('ul');
    if (!list) return;
    var section = document.querySelector('[data-muex-extras-links]');
    var inner = nav.querySelector('.muex-navbar-inner') || nav;
    var actions = nav.querySelector('.muex-nav-actions');
    var drop = document.getElementById('muexExtrasDrop');
    var entries = Array.prototype.slice.call(list.children);
    var frame = 0;

    function gapOf(node) {
        var style = window.getComputedStyle(node);
        var gap = parseFloat(style.columnGap || style.gap || '0');
        return isFinite(gap) ? gap : 0;
    }

    // How many entries still fit in the bar once the extras button and the account actions are reserved.
    function plan() {
        var gap = gapOf(list);
        var widths = [];
        var total = 0;
        var index;
        for (index = 0; index < entries.length; index++) {
            var width = entries[index].getBoundingClientRect().width;
            widths.push(width);
            total += width;
        }
        total += gap * Math.max(0, entries.length - 1);
        var reserved = (actions ? actions.offsetWidth : 0) + (drop ? drop.offsetWidth : 0) + gapOf(inner) * 2;
        var available = inner.clientWidth - reserved;
        if (available <= 0) return 0;
        if (total <= available) return entries.length;
        var used = 0;
        for (index = 0; index < entries.length; index++) {
            var next = used + (index ? gap : 0) + widths[index];
            if (next > available) return index;
            used = next;
        }
        return entries.length;
    }

    function layout() {
        frame = 0;
        // Every entry returns to the bar first, so the real bar width is measured instead of a clipped one.
        var index;
        for (index = 0; index < entries.length; index++) {
            if (entries[index].parentNode !== list) list.appendChild(entries[index]);
        }
        var kept = plan();
        // The entries that no longer fit move into the extras panel and keep their original order.
        for (index = entries.length - 1; index >= kept; index--) {
            panel.insertBefore(entries[index], panel.firstChild);
        }
        if (section) section.hidden = panel.children.length === 0;
        nav.dataset.overflowCount = String(entries.length - kept);
    }

    function schedule() {
        if (frame) return;
        frame = window.requestAnimationFrame(layout);
    }

    nav.dataset.overflowReady = 'true';
    layout();
    if (window.ResizeObserver) {
        var observer = new ResizeObserver(schedule);
        observer.observe(inner);
        observer.observe(links);
    } else {
        window.addEventListener('resize', schedule);
    }
    window.addEventListener('resize', schedule, { passive: true });
    window.addEventListener('load', schedule);
    if (document.fonts && document.fonts.ready && document.fonts.ready.then) {
        document.fonts.ready.then(schedule);
    }
}());
