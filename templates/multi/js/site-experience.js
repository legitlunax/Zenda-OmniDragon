(function () {
    'use strict';
    var topButton = document.getElementById('backToTop');
    if (topButton) {
        var queued = false;
        function updateTop() {
            queued = false;
            var visible = window.scrollY > 300;
            topButton.hidden = !visible;
            topButton.classList.toggle('visible', visible);
        }
        window.addEventListener('scroll', function () {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(updateTop);
        }, {passive: true});
        topButton.addEventListener('click', function () {
            var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({top: 0, behavior: reduced ? 'auto' : 'smooth'});
            var skip = document.querySelector('.mu-skip-link');
            if (skip) skip.focus({preventScroll: true});
        });
        updateTop();
    }
    var chat = document.querySelector('[data-community-chat]');
    if (!chat || !/^[0-9]{15,22}$/.test(chat.dataset.chatServer || '') || !/^[0-9]{15,22}$/.test(chat.dataset.chatChannel || '')) return;
    var launch = chat.querySelector('[data-chat-launch]');
    launch.hidden = false;
    var status = chat.querySelector('[data-chat-status]');
    var label = launch.querySelector('span'), original = label.textContent, loading = false, widget = null;
    launch.setAttribute('aria-expanded', 'false');
    function ready() {
        loading = false;launch.disabled = false;launch.removeAttribute('aria-busy');
        label.textContent = original;
    }
    function openChat() {
        if (widget.node) widget.node.hidden = false;
        widget.toggle(true);
        widget.show();
    }
    launch.addEventListener('click', function () {
        if (loading) return;
        if (widget) { openChat();return; }
        loading = true;launch.disabled = true;launch.setAttribute('aria-busy', 'true');
        label.textContent = launch.dataset.loadingLabel;status.textContent = '';
        var script = document.createElement('script'), finished = false, timeout, unsubscribe;
        function fail() {
            if (finished) return;
            finished = true;window.clearTimeout(timeout);script.remove();
            if (unsubscribe) unsubscribe();
            if (widget) {
                if (widget.node) widget.node.hidden = true;
                if (typeof widget.hide === 'function') widget.hide();
                widget = null;
            }
            chat.hidden = false;ready();status.textContent = launch.dataset.errorLabel;
        }
        script.src = 'https://cdn.jsdelivr.net/npm/@widgetbot/crate@3';
        script.async = true;script.onerror = fail;
        script.onload = function () {
            if (finished) return;
            try {
                if (typeof window.Crate !== 'function') throw new Error('Chat unavailable');
                widget = new window.Crate({server: chat.dataset.chatServer, channel: chat.dataset.chatChannel});
                // Crate's own close button changes its store directly, bypassing toggle().
                var wasOpen = false;
                unsubscribe = widget.store.subscribe(function () {
                    var open = widget.store.getState().open === true;
                    if (open === wasOpen) return;
                    wasOpen = open;
                    chat.hidden = open;launch.setAttribute('aria-expanded', String(open));
                    if (!open) {
                        widget.hide();
                        if (widget.node) widget.node.hidden = true;
                        launch.focus({preventScroll: true});
                    }
                });
                openChat();
                finished = true;window.clearTimeout(timeout);ready();
            } catch (error) { fail(); }
        };
        timeout = window.setTimeout(fail, 15000);
        document.head.appendChild(script);
    });
}());
