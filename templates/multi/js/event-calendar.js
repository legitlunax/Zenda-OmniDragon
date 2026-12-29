(function () {
    'use strict';
    var root = document.querySelector('[data-event-calendar], [data-home-events]');
    if (!root || window.eventCalendarReady) return;
    window.eventCalendarReady = true;
    var elapsed = function () { return window.performance && window.performance.now ? window.performance.now() : Date.now(); };
    var reference = elapsed(), serverNow = Number(root.dataset.serverNow) || Date.now();
    var duration = (Number(root.dataset.eventActiveSeconds) || 300) * 1000;
    var clock = document.getElementById('ev-server-clock'), clockFormat, timeFormat, busy = false;
    var home = root.dataset.homeEvents !== undefined;
    try { clockFormat = new Intl.DateTimeFormat('en-GB', {timeZone: root.dataset.eventZone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'}); } catch (error) { /* Server-rendered clock remains available. */ }
    try { timeFormat = new Intl.DateTimeFormat('en-GB', {timeZone: root.dataset.eventZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}); } catch (error) { /* Server-rendered time remains available. */ }
    var cards = Array.from(root.querySelectorAll('[data-event-key][data-event-at]')).map(function (card) {
        var key;
        try { key = JSON.stringify(JSON.parse(card.dataset.eventKey)); } catch (error) { return null; }
        return {element: card, key: key, last: Number(card.dataset.eventLast), next: Number(card.dataset.eventAt), seen: null,
            badge: card.querySelector('[data-event-active]'), label: card.querySelector('[data-event-label]'), countdown: card.querySelector('[data-event-countdown]'), time: card.querySelector('[data-event-time]')};
    }).filter(Boolean);
    if (home && cards.length === 0) return;
    var page = 0, size = Math.max(1, Number(root.dataset.pageSize) || 6), order = '', orderDirty = true;
    var tickTimer = null, refreshTimer = null;
    var grid = home && root.querySelector('#gb-home-events');
    var pager = home && root.querySelector('.gb-events-pager');
    var previous = home && root.querySelector('[data-event-prev]'), next = home && root.querySelector('[data-event-next]');
    var pageLabel = home && root.querySelector('[data-event-page]');
    function paginate() {
        if (!home) return;
        cards.forEach(function (card, index) { card.element.hidden = index < page * size || index >= (page + 1) * size; });
        if (pageLabel) pageLabel.textContent = String(page + 1);
        if (previous) previous.disabled = page === 0;
        if (next) next.disabled = (page + 1) * size >= cards.length;
        if (pager) pager.hidden = cards.length <= size;
    }
    if (previous) previous.addEventListener('click', function () { if (page > 0) { page--;paginate(); } });
    if (next) next.addEventListener('click', function () { if ((page + 1) * size < cards.length) { page++;paginate(); } });
    var filters = Array.from(root.querySelectorAll('a[data-event-filter]'));
    var empty = root.querySelector('[data-event-empty]');
    function selectFilter(category, changeUrl) {
        if (['all', 'event', 'invasion', 'boss'].indexOf(category) === -1) category = 'all';
        var visible = 0, selected;
        cards.forEach(function (card) { card.element.hidden = category !== 'all' && card.element.dataset.eventCategory !== category; if (!card.element.hidden) visible++; });
        filters.forEach(function (link) {
            var active = link.dataset.eventFilter === category;
            link.classList.toggle('is-selected', active);
            if (active) { link.setAttribute('aria-current', 'true'); selected = link; } else link.removeAttribute('aria-current');
        });
        root.dataset.eventFilter = category;
        if (empty) empty.hidden = visible > 0;
        if (changeUrl && selected && window.history) {
            try { window.history.replaceState(window.history.state, '', selected.href); } catch (error) { /* Ordinary category links still work. */ }
        }
    }
    if (!home) selectFilter(root.dataset.eventFilter || 'all', false);
    root.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-event-filter]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target) return;
        event.preventDefault();selectFilter(link.dataset.eventFilter, true);
    });
    function pad(value) { return String(value).padStart(2, '0'); }
    function write(element, value) { if (element && element.textContent !== value) element.textContent = value; }
    function render() {
        var now = serverNow + elapsed() - reference, refreshNeeded = false;
        if (clock && clockFormat) write(clock, clockFormat.format(new Date(now)));
        cards.forEach(function (card) {
            if (card.next <= now && card.next > 0) {
                card.last = Math.max(card.last, card.next);
                if (card.seen !== card.next) { card.seen = card.next; refreshNeeded = true; }
            }
            var running = now >= card.last && now < card.last + duration;
            if (card.running !== running) {
                card.running = running;
                orderDirty = true;
                card.element.classList.toggle('ev-active', running);
                card.badge.hidden = !running;
                write(card.label, running ? root.dataset.eventEndLabel : root.dataset.eventStartLabel);
            }
            var displayAt = running ? card.last : card.next;
            if (card.time && timeFormat && card.displayAt !== displayAt) {
                card.displayAt = displayAt;
                write(card.time, timeFormat.format(new Date(displayAt)));
            }
            var target = running ? card.last + duration : card.next;
            if (!running && target <= now) { write(card.countdown, '--:--:--'); return; }
            var seconds = Math.max(0, Math.ceil((target - now) / 1000));
            write(card.countdown, pad(Math.floor(seconds / 3600)) + ':' + pad(Math.floor(seconds % 3600 / 60)) + ':' + pad(seconds % 60));
        });
        if (home && orderDirty) {
            orderDirty = false;
            cards.sort(function (a, b) { return Number(b.running) - Number(a.running) || a.next - b.next || a.key.localeCompare(b.key); });
            var currentOrder = JSON.stringify(cards.map(function (card) { return card.key; }));
            if (currentOrder !== order) {
                order = currentOrder;
                if (grid) cards.forEach(function (card) { grid.appendChild(card.element); });
                paginate();
            }
        }
        return refreshNeeded;
    }
    async function refresh() {
        if (busy || !window.fetch || !root.dataset.eventEndpoint || document.hidden) return;
        busy = true;
        var requestedAt = elapsed();
        var controller = window.AbortController ? new window.AbortController() : null;
        var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 10000) : null;
        try {
            var options = {credentials: 'same-origin', cache: 'no-store'};
            if (controller) options.signal = controller.signal;
            var response = await window.fetch(root.dataset.eventEndpoint, options);
            if (!response.ok) throw new Error('Calendar unavailable');
            var payload = await response.json(), data = payload.data;
            if (!data || !Array.isArray(data.events) || !Number.isFinite(Date.parse(data.server_now))) throw new Error('Invalid calendar response');
            var receivedAt = elapsed();
            serverNow = Date.parse(data.server_now) + (receivedAt - requestedAt) / 2; reference = receivedAt;
            var activeSeconds = Number(data.active_window_seconds);
            if (Number.isFinite(activeSeconds) && activeSeconds > 0) duration = activeSeconds * 1000;
            var updates = new Map();
            data.events.forEach(function (event) {
                if (!Array.isArray(event.times)) return;
                var last = Date.parse(event.last_at), next = Date.parse(event.next_at);
                if (!Number.isFinite(last) || !Number.isFinite(next)) return;
                updates.set(JSON.stringify([event.name, event.category, event.times]), {last: last, next: next});
            });
            cards.forEach(function (card) {
                var update = updates.get(card.key);
                if (update) {
                    if (card.next !== update.next) orderDirty = true;
                    card.last = update.last; card.next = update.next;
                }
            });
            if (!document.hidden) render();
        } catch (error) {
            // Keep the last known start and its five-minute window; polling retries later.
        } finally { if (timeout !== null) window.clearTimeout(timeout);busy = false; }
    }
    function tick() { if (!document.hidden && render()) refresh(); }
    function stop() {
        if (tickTimer !== null) window.clearInterval(tickTimer);
        if (refreshTimer !== null) window.clearInterval(refreshTimer);
        tickTimer = null; refreshTimer = null;
    }
    function start(resync) {
        stop();
        if (document.hidden) return;
        tick();
        tickTimer = window.setInterval(tick, 1000);
        if (window.fetch) {
            refreshTimer = window.setInterval(refresh, 30000);
            if (resync) refresh();
        }
    }
    start(false);
    document.addEventListener('visibilitychange', function () { start(true); });
    if (window.addEventListener) {
        window.addEventListener('pagehide', stop);
        window.addEventListener('pageshow', function (event) { if (event.persisted) start(true); });
    }
}());
