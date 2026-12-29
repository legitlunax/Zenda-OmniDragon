(function () {
    'use strict';
    if (window.characterPanelReady) return;
    window.characterPanelReady = true;
    var busy = false;
    function panel() { return document.getElementById('character-panel'); }
    function updatePoints(form) {
        var inputs = Array.from(form.querySelectorAll('[data-cp-stat-input]'));
        var available = Math.max(0, Number(form.dataset.cpStatPoints) || 0);
        var used = inputs.reduce(function (total, input) { return total + Math.max(0, Math.floor(Number(input.value) || 0)); }, 0);
        var over = used > available;
        var locale = form.dataset.cpPointsLocale || 'en';
        form.querySelector('[data-cp-points-remaining]').textContent = Math.max(0, available - used).toLocaleString(locale);
        form.querySelector('[data-cp-points-used]').textContent = used.toLocaleString(locale);
        form.querySelector('[data-cp-points-budget]').classList.toggle('cp-points-over', over);
        var error = form.querySelector('[data-cp-points-error]');
        error.hidden = !over;
        if (inputs.length) inputs[0].setCustomValidity(over ? error.textContent : '');
    }
    function syncPoints(root) { if (root) root.querySelectorAll('[data-cp-stat-form]').forEach(updatePoints); }
    syncPoints(panel());
    document.addEventListener('input', function (event) {
        var form = event.target.closest('#character-panel [data-cp-stat-form]');
        if (form) updatePoints(form);
    });
    function selectMarketTab(root, tab, changeUrl) {
        var market = root && root.querySelector('[data-cp-market]');
        if (!market) return;
        var selectedLink;
        market.querySelectorAll('[data-cp-market-tab]').forEach(function (link) {
            var active = link.dataset.cpMarketTab === tab;
            link.classList.toggle('active', active);
            link.setAttribute('aria-selected', active ? 'true' : 'false');
            link.tabIndex = active ? 0 : -1;
            if (active) selectedLink = link;
        });
        if (!selectedLink) return;
        market.querySelectorAll('[data-cp-market-panel]').forEach(function (section) { section.hidden = section.dataset.cpMarketPanel !== tab; });
        market.dataset.marketTab = tab;
        root.querySelectorAll('[data-character-picker] input[name="market_tab"]').forEach(function (input) { input.value = tab; });
        if (changeUrl) {
            try { history.replaceState(history.state, '', selectedLink.href); } catch (error) { /* Tab links retain their ordinary GET fallback. */ }
        }
    }
    var initialPanel = panel();
    if (initialPanel && initialPanel.dataset.selectedService === 'market') {
        var initialMarket = initialPanel.querySelector('[data-cp-market]');
        if (initialMarket) selectMarketTab(initialPanel, initialMarket.dataset.marketTab, false);
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('#character-panel [data-cp-market-tab]');
        if (!link || !link.dataset.cpMarketTab || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target) return;
        event.preventDefault();
        if (!busy) selectMarketTab(panel(), link.dataset.cpMarketTab, true);
    });
    document.addEventListener('keydown', function (event) {
        var link = event.target.closest('#character-panel [data-cp-market-tab]');
        if (!link || !link.dataset.cpMarketTab || busy || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        var tabs = Array.from(link.closest('[role="tablist"]').querySelectorAll('[data-cp-market-tab]'));
        var index = tabs.indexOf(link);
        index = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        event.preventDefault();
        selectMarketTab(panel(), tabs[index].dataset.cpMarketTab, true);
        tabs[index].focus({ preventScroll: true });
    });
    // The point counter also works when enhanced panel navigation is unavailable.
    if (!window.fetch || !window.DOMParser) return;
    function selectService(root, action, changeUrl) {
        var cards = Array.from(root.querySelectorAll('[data-cp-service-panel]'));
        var selected = cards.find(function (card) { return card.dataset.cpServicePanel === action; });
        if (!selected) return;
        var selectedLink;
        cards.forEach(function (card) { card.hidden = card !== selected; });
        root.querySelectorAll('.cp-service-link').forEach(function (link) {
            var active = (link.dataset.cpServiceName || link.dataset.cpService) === action;
            link.classList.toggle('active', active);
            if (active) { link.setAttribute('aria-current', 'true'); selectedLink = link; }
            else link.removeAttribute('aria-current');
        });
        root.dataset.selectedService = action;
        root.querySelectorAll('[data-character-picker] input[name="service"]').forEach(function (input) { input.value = action; });
        if (changeUrl && selectedLink) {
            try { history.replaceState(history.state, '', selectedLink.href); } catch (error) { /* Ordinary menu links still work. */ }
        }
    }
    async function update(form, get) {
        if (busy) return;
        var root = panel();
        if (!root) return;
        busy = true;
        var y = window.scrollY, x = window.scrollX;
        var selectedService = root.dataset.selectedService;
        var data = new FormData(form), url = new URL(form.action, window.location.href);
        var buttons = Array.from(root.querySelectorAll('button,select')).map(function (button) { return [button, button.disabled]; });
        root.setAttribute('aria-busy', 'true');
        buttons.forEach(function (pair) { pair[0].disabled = true; });
        var current = root;
        try {
            if (get) data.forEach(function (value, key) { url.searchParams.set(key, value); });
            var response = await fetch(url.href, {method: get ? 'GET' : 'POST', body: get ? undefined : data, credentials: 'same-origin', cache: 'no-store'});
            var doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            var replacement = doc.getElementById('character-panel');
            if (!replacement && response.url) { window.location.assign(response.url); return; }
            if (!response.ok || !replacement) throw new Error('Unable to refresh');
            root.replaceWith(replacement); current = replacement;
            syncPoints(replacement);
            selectService(replacement, selectedService, false);
            if (response.url) {
                try { history.replaceState(history.state, '', response.url); } catch (error) { /* Panel refresh remains usable. */ }
            }
            var focus = replacement.querySelector(get ? '.cp-character.active' : selectedService === 'market' ? '.cp-market-tab[aria-selected="true"]' : '.cp-service-link[aria-current]');
            if (focus) focus.focus({ preventScroll: true });
            window.scrollTo(x, y);
        } catch (error) {
            // Never replay a POST after a transport error: it may have succeeded.
            window.location.assign(form.action);
        } finally {
            busy = false;
            current.removeAttribute('aria-busy');
            buttons.forEach(function (pair) { if (pair[0].isConnected) pair[0].disabled = pair[1]; });
        }
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('#character-panel [data-cp-service]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target) return;
        event.preventDefault();
        if (!busy && panel()) selectService(panel(), link.dataset.cpService, true);
    });
    document.addEventListener('submit', function (event) {
        if (event.defaultPrevented || !event.target.closest('#character-panel')) return;
        event.preventDefault();
        if (!busy && event.target.reportValidity()) update(event.target, event.target.method.toLowerCase() === 'get');
    });
}());
