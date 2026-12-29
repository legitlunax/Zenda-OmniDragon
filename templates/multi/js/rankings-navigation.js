(function () {
    'use strict';
    var nav = document.querySelector('.nr-page');
    if (!nav || nav.dataset.scrollReady) return;
    nav.dataset.scrollReady = 'true';
    var key = 'webengine.rankings.navigation-scroll';
    var pending = null;
    try {
        pending = JSON.parse(window.sessionStorage.getItem(key));
        window.sessionStorage.removeItem(key);
    } catch (error) { /* Navigation also works when session storage is unavailable. */ }

    function matchesDestination(url) {
        if (url === window.location.href) return true;
        // The Players link redirects from the rankings index to its configured default.
        try {
            var target = new URL(url, window.location.href);
            var base = target.pathname.replace(/newrankings\/?$/, 'rankings/');
            return target.origin === window.location.origin && !target.search && !target.hash &&
                /\/rankings\/$/.test(base) && window.location.pathname.indexOf(base) === 0;
        } catch (error) { return false; }
    }
    if (pending && matchesDestination(pending.url) && !window.location.hash &&
        Number.isFinite(pending.x) && Number.isFinite(pending.y) && pending.x >= 0 && pending.y >= 0 &&
        Number.isFinite(pending.time) && Date.now() - pending.time >= 0 && Date.now() - pending.time < 30000) {
        var cancelled = false;
        function cancel() { cancelled = true; }
        function restore() {
            if (!cancelled) window.scrollTo({ left: pending.x, top: pending.y, behavior: 'instant' });
        }
        // Wait for layout, then correct once images/fonts have finished loading.
        // User interaction cancels the correction so it cannot pull them back.
        window.addEventListener('wheel', cancel, { passive: true, once: true });
        window.addEventListener('touchstart', cancel, { passive: true, once: true });
        window.addEventListener('pointerdown', cancel, { once: true });
        window.addEventListener('keydown', cancel, { once: true });
        window.requestAnimationFrame(restore);
        if (document.readyState !== 'complete') window.addEventListener('load', restore, { once: true });
    }

    nav.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        var link = event.target.closest('.nr-nav a, .nr-index-card, .nr-honor-pagination a');
        if (!link || !nav.contains(link) || link.hasAttribute('download') ||
            (link.target && link.target !== '_self')) return;
        var url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.hash) return;
        try {
            window.sessionStorage.setItem(key, JSON.stringify({
                url: url.href, x: window.scrollX, y: window.scrollY, time: Date.now()
            }));
        } catch (error) { /* Keep ordinary link navigation if storage is blocked. */ }
    });
})();
