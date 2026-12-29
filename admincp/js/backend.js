(function () {
    'use strict';

    function initBackendTabs() {
        var workspace = document.querySelector('.admin-backend-workspace');
        if (!workspace) return;

        var tabButtons = workspace.querySelectorAll('.admin-backend-tab-btn[data-tab-target]');
        var panes = workspace.querySelectorAll('.admin-backend-pane');
        if (!tabButtons.length || !panes.length) return;

        tabButtons.forEach(function (btn) {
            var key = btn.getAttribute('data-tab-key');
            var pane = document.getElementById(btn.getAttribute('data-tab-target'));
            btn.id = 'backend-tab-' + key;
            btn.setAttribute('aria-controls', btn.getAttribute('data-tab-target'));
            if (pane) pane.setAttribute('aria-labelledby', btn.id);
        });

        function activateTab(tabKey, updateHash) {
            var targetPaneId = 'pane-' + tabKey;
            var targetPane = document.getElementById(targetPaneId);
            if (!targetPane) return false;

            tabButtons.forEach(function (btn) {
                var isMatch = btn.getAttribute('data-tab-key') === tabKey;
                btn.classList.toggle('is-active', isMatch);
                btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                btn.setAttribute('tabindex', isMatch ? '0' : '-1');
            });

            panes.forEach(function (pane) {
                pane.classList.toggle('is-active', pane.id === targetPaneId);
            });

            if (updateHash && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', tabKey);
                url.hash = '';
                window.history.replaceState(null, '', url.toString());
            }
            return true;
        }

        tabButtons.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (e.button && e.button !== 0)) return;
                var tabKey = btn.getAttribute('data-tab-key');
                if (tabKey) {
                    e.preventDefault();
                    activateTab(tabKey, true);
                }
            });
            btn.addEventListener('keydown', function (e) {
                var buttons = Array.prototype.slice.call(tabButtons);
                var index = buttons.indexOf(btn);
                if (e.key === 'ArrowRight') index = (index + 1) % buttons.length;
                else if (e.key === 'ArrowLeft') index = (index + buttons.length - 1) % buttons.length;
                else if (e.key === 'Home') index = 0;
                else if (e.key === 'End') index = buttons.length - 1;
                else return;
                e.preventDefault();
                activateTab(buttons[index].getAttribute('data-tab-key'), true);
                buttons[index].focus();
            });
        });

        // Keep native validation usable when an invalid control is collapsed.
        workspace.addEventListener('invalid', function (e) {
            var control = e.target;
            var pane = control.closest('.admin-backend-pane');
            if (pane) activateTab(pane.id.replace(/^pane-/, ''), false);
            var details = control.closest('details');
            while (details) {
                details.open = true;
                details = details.parentElement.closest('details');
            }
        }, true);

        var selected = workspace.querySelector('.admin-backend-tab-btn.is-active');
        if (selected) activateTab(selected.getAttribute('data-tab-key'), false);

        // Initialize from URL hash or deep link anchors
        var initialHash = (window.location.hash || '').replace(/^#/, '');
        if (initialHash) {
            if (initialHash.indexOf('server-mode') === 0) {
                activateTab('server-mode', false);
                var anchor = document.getElementById(initialHash);
                if (anchor) {
                    setTimeout(function () {
                        anchor.scrollIntoView({ behavior: 'smooth' });
                    }, 50);
                }
            } else if (activateTab(initialHash, false)) {
                // Tab matched and activated
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBackendTabs);
    } else {
        initBackendTabs();
    }
})();

