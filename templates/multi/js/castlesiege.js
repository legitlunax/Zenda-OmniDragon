/* Server-relative clocks and read-only refresh of the current public siege page. */
(function () {
    'use strict';
    let clocks = Array.from(document.querySelectorAll('[data-siege-deadline]'));
    if (!clocks.length) return;
    const dashboard = document.querySelector('[data-siege-refresh]');
    const canRefresh = dashboard && /^https?:$/.test(window.location.protocol) && typeof window.fetch === 'function';
    let loadedAt = Date.now(), timer = null, poll = null, controller = null, inFlight = false, suspended = false;
    let retry = 60000, lastDeadlineRefresh = null;
    function queue(delay) {
        if (poll !== null) clearTimeout(poll);
        poll = null;
        if (canRefresh && !suspended && !document.hidden) poll = setTimeout(refresh, delay);
    }
    async function refresh() {
        poll = null;
        if (suspended || document.hidden) return;
        // Preserve keyboard focus in links or selectable content while the player interacts.
        if (inFlight || dashboard.contains(document.activeElement)) { queue(60000); return; }
        inFlight = true;
        const request = new AbortController(); controller = request;
        const timeout = setTimeout(() => request.abort(), 10000);
        try {
            const response = await window.fetch(window.location.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', signal: request.signal });
            if (!response.ok || response.redirected) throw new Error('Siege page unavailable');
            const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
            const matches = parsed.querySelectorAll('[data-castle-siege][data-siege-refresh]');
            if (matches.length !== 1 || !matches[0].querySelector('[data-siege-deadline]')) throw new Error('Siege data unavailable');
            if (request.signal.aborted || suspended || document.hidden || dashboard.contains(document.activeElement)) return;
            dashboard.replaceChildren(...Array.from(matches[0].childNodes));
            clocks = Array.from(dashboard.querySelectorAll('[data-siege-deadline]'));
            loadedAt = Date.now(); retry = 60000; schedule();
        } catch (error) {
            if (!request.signal.aborted) retry = Math.min(300000, retry * 2);
        } finally {
            clearTimeout(timeout); controller = null; inFlight = false; queue(retry);
        }
    }
    function render() {
        let active = false;
        clocks.forEach(clock => {
            const deadline = Number(clock.dataset.siegeDeadline), now = Number(clock.dataset.siegeNow);
            if (!Number.isFinite(deadline) || !Number.isFinite(now) || deadline <= 0) {
                clock.textContent = clock.dataset.siegeFinished || 'Awaiting next update'; return;
            }
            const remaining = Math.max(0, Math.ceil(deadline - now - (Date.now() - loadedAt) / 1000));
            if (!remaining) {
                clock.textContent = clock.dataset.siegeFinished || 'Awaiting next update';
                if (lastDeadlineRefresh !== deadline) { lastDeadlineRefresh = deadline; queue(0); }
                return;
            }
            active = true;
            clock.textContent = [Math.floor(remaining / 86400), Math.floor(remaining % 86400 / 3600), Math.floor(remaining % 3600 / 60), remaining % 60].map(value => String(value).padStart(2, '0')).join(':');
        });
        if (!active && timer !== null) { clearInterval(timer); timer = null; }
        return active;
    }
    function schedule() {
        if (timer !== null) { clearInterval(timer); timer = null; }
        if (!document.hidden && !suspended && render()) timer = setInterval(render, 1000);
    }
    function pause() {
        if (poll !== null) clearTimeout(poll); poll = null;
        if (controller) controller.abort();
        schedule();
    }
    document.addEventListener('visibilitychange', () => { if (document.hidden) pause(); else { schedule(); queue(0); } });
    window.addEventListener('pagehide', () => { suspended = true; pause(); });
    window.addEventListener('pageshow', () => { const restored = suspended; suspended = false; schedule(); if (restored) queue(0); });
    queue(60000); schedule();
})();
