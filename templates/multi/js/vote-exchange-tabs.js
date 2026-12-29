/* Community Rewards navigation only; points and rewards are validated by the server. */
(function () {
    'use strict';
    var root = document.querySelector('[data-vote-tabs]');
    if (!root) return;
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-vote-tab]'));
    var panels = Array.prototype.slice.call(root.querySelectorAll('[data-vote-panel]'));
    if (!tabs.length || !panels.length) return;
    var historyLink = root.querySelector('[data-vote-history-link]');

    function valid(key) {
        return tabs.some(function (tab) { return tab.getAttribute('data-vote-tab') === key; });
    }
    function locationTab() {
        var match = String(window.location.search || '').match(/(?:^\?|&)tab=(voting|sharing|exchanging|discord)(?:&|$)/);
        return match && valid(match[1]) ? match[1] : null;
    }
    function activate(key, focus, updateAddress) {
        if (!valid(key)) key = 'voting';
        var active;
        tabs.forEach(function (tab) {
            var selected = tab.getAttribute('data-vote-tab') === key;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.setAttribute('tabindex', selected ? '0' : '-1');
            if (selected) active = tab;
        });
        panels.forEach(function (panel) { panel.hidden = panel.getAttribute('data-vote-panel') !== key; });
        root.setAttribute('data-active-tab', key);
        if (historyLink) historyLink.setAttribute('href', key === 'discord' ? '#commerce-discord-link' : key === 'exchanging' ? '#commerce-exchange-history' : key === 'sharing' ? '#commerce-social-shares' : '#commerce-history');
        if (focus && active) active.focus();
        if (updateAddress && active && window.history && window.history.pushState) {
            window.history.pushState({ voteTab: key }, '', active.getAttribute('href'));
        }
    }
    function revealHash() {
        var id;
        try { id = decodeURIComponent(String(window.location.hash || '').slice(1)); } catch (_) { return false; }
        if (!id) return false;
        var target = document.getElementById(id);
        if (!target || !root.contains(target)) return false;
        var panel = target.closest('[data-vote-panel]');
        if (!panel) return false;
        activate(panel.getAttribute('data-vote-panel'), false, false);
        var details = target.closest('details');
        if (details) details.open = true;
        if (target.scrollIntoView) target.scrollIntoView({ block: 'nearest' });
        return true;
    }
    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function (event) {
            if (event.button > 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            activate(tab.getAttribute('data-vote-tab'), false, true);
        });
        tab.addEventListener('keydown', function (event) {
            var next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = tabs.length - 1;
            else if (event.key === ' ' || event.key === 'Spacebar') next = index;
            else return;
            event.preventDefault();
            activate(tabs[next].getAttribute('data-vote-tab'), true, true);
        });
    });
    window.addEventListener('popstate', function () {
        activate(locationTab() || 'voting', false, false);
        revealHash();
    });
    window.addEventListener('hashchange', function () { revealHash(); });
    activate(root.getAttribute('data-active-tab') || locationTab() || 'voting', false, false);
    revealHash();
}());
