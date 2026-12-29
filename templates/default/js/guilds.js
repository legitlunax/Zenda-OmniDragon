/* Progressive enhancement: the server remains responsible for permissions and CSRF. */
(function () {
    'use strict';
    if (window.guildPanelReady || !window.fetch || !window.DOMParser) return;
    window.guildPanelReady = true;
    let busy = false;
    let polling = false;
    let chatTimer = null, suspended = false;
    const drafts = new Map(), tabs = new Map(), chatStates = new Map();
    const observedLogs = new WeakSet();
    const panel = () => document.getElementById('wg-panel');
    function chatSnapshot(root) {
        const chat = root.querySelector('.wg-chat-window');
        if (!chat) return null;
        const log = chat.querySelector('#wg-chat-log');
        return { key: chat.dataset.chatKey, top: log.scrollTop,
            bottom: log.scrollHeight - log.scrollTop - log.clientHeight < 60,
            minimized: chat.classList.contains('is-minimized'), maximized: chat.classList.contains('is-maximized') };
    }
    function initialize(root, previous) {
        root.querySelectorAll('[data-module-tabs]').forEach(group => {
            const buttons = Array.from(group.querySelectorAll('[data-module-tab]'));
            const selected = tabs.get(group.dataset.moduleTabs) || buttons[0].dataset.moduleTab;
            group.hidden = false;
            buttons.forEach(button => {
                const active = button.dataset.moduleTab === selected;
                button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
                const section = root.querySelector('#' + button.getAttribute('aria-controls'));
                section.hidden = !active; section.setAttribute('role', 'tabpanel');
                section.setAttribute('aria-labelledby', button.id);
            });
        });
        const chat = root.querySelector('.wg-chat-window');
        if (!chat) { synchronizeChatPolling(false); return; }
        chat.querySelectorAll('.wg-window-controls,[data-chat-hint],.wg-chat-status').forEach(el => { el.hidden = false; });
        const input = chat.querySelector('#wg-message'), log = chat.querySelector('#wg-chat-log');
        if (drafts.has(chat.dataset.chatKey)) input.value = drafts.get(chat.dataset.chatKey);
        const state = previous && previous.key === chat.dataset.chatKey ? previous : chatStates.get(chat.dataset.chatKey);
        if (state) {
            chat.classList.toggle('is-minimized', state.minimized); chat.classList.toggle('is-maximized', state.maximized);
            chat.querySelector('[data-chat-control="minimize"]').setAttribute('aria-expanded', String(!state.minimized));
            chat.querySelector('[data-chat-control="maximize"]').setAttribute('aria-pressed', String(state.maximized));
        }
        requestAnimationFrame(() => { log.scrollTop = state && !state.bottom ? state.top : log.scrollHeight; });
        if (!observedLogs.has(log)) {
            observedLogs.add(log);
            log.addEventListener('scroll', () => {
                if (log.scrollHeight - log.scrollTop - log.clientHeight < 60) chat.querySelector('.wg-chat-jump').hidden = true;
            }, { passive: true });
        }
        const status = chat.querySelector('.wg-chat-status');
        status.hidden = chat.dataset.history === 'true'; status.textContent = status.dataset.live;
        synchronizeChatPolling(false);
    }
    function localLink(value) {
        const root = panel();
        if (!root) return false;
        const url = new URL(value, location.href), base = new URL(root.dataset.base);
        return url.origin === base.origin && url.pathname.replace(/\/$/, '') === base.pathname.replace(/\/$/, '');
    }
    function notify(root, text, error) {
        let status = root.querySelector('.wg-feedback');
        if (!status) { status = document.createElement('div'); status.className = 'wg-feedback'; root.prepend(status); }
        status.setAttribute('role', error ? 'alert' : 'status');
        status.textContent = text;
    }
    async function navigate(url, options, focusId, pop) {
        if (busy) return;
        const root = panel();
        if (!root) return;
        busy = true;
        const scroll = { x: window.scrollX, y: window.scrollY };
        const controls = Array.from(root.querySelectorAll('button,input,select,textarea')).map(el => [el, el.disabled]);
        root.setAttribute('aria-busy', 'true');
        notify(root, root.dataset.loading, false);
        controls.forEach(pair => { pair[0].disabled = true; });
        let current = root;
        const previousChat = chatSnapshot(root);
        if (previousChat) chatStates.set(previousChat.key, previousChat);
        try {
            const response = await fetch(url, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, options));
            if (!localLink(response.url)) { location.assign(response.url); return; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = doc.getElementById('wg-panel');
            if (!next) throw new Error('Missing guild panel');
            // Replace only this module. The page shell and its scroll position stay intact.
            const chatInput = root.querySelector('#wg-message');
            if (previousChat && chatInput) drafts.set(previousChat.key, chatInput.value);
            const postedChat = options && options.method === 'POST' && options.body.get('action') === 'chat';
            if (postedChat && previousChat && !next.querySelector('.wg-alert')) drafts.delete(previousChat.key);
            root.replaceWith(next); current = next;
            initialize(next, postedChat && !next.querySelector('.wg-alert') && previousChat ? Object.assign({}, previousChat, { bottom: true }) : previousChat);
            if (!pop) {
                history.replaceState(Object.assign({}, history.state, { guildScroll: scroll }), '', location.href);
                history.pushState({ guildScroll: scroll }, '', response.url);
            }
            const flash = next.querySelector('.wg-alert,.wg-success');
            if (flash) notify(next, flash.textContent, flash.classList.contains('wg-alert'));
            const focus = (focusId && next.querySelector('#' + focusId)) || next.querySelector('.wg-module-tabs [aria-selected="true"]') || next.querySelector('.wg-tabs [aria-current]');
            if (focus) focus.focus({ preventScroll: true });
            requestAnimationFrame(() => window.scrollTo(scroll.x, scroll.y));
        } catch (error) {
            // A failed POST may already have committed. Never replay it automatically.
            notify(current, options && options.method === 'POST' ? current.dataset.uncertain : current.dataset.error, true);
        } finally {
            busy = false;
            current.removeAttribute('aria-busy');
            controls.forEach(pair => { if (pair[0].isConnected) pair[0].disabled = pair[1]; });
            synchronizeChatPolling(false);
        }
    }
    document.addEventListener('submit', function (event) {
        const form = event.target;
        // The hidden command field named "action" shadows HTMLFormElement.action.
        const actionUrl = form.getAttribute('action') || location.href;
        if (!form.closest('#wg-panel') || !localLink(actionUrl)) return;
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        const data = new FormData(form), method = form.method.toUpperCase();
        const url = new URL(actionUrl, location.href);
        if (method === 'GET') {
            data.forEach((value, key) => url.searchParams.set(key, value));
            navigate(url.href, {}, form.hasAttribute('data-guild-character-picker') ? 'wg-character-active' : 'wg-search');
        } else navigate(url.href, { method: 'POST', body: data }, data.get('action') === 'chat' ? 'wg-message' : null);
    });
    document.addEventListener('click', function (event) {
        const moduleTab = event.target.closest('[data-module-tab]');
        if (moduleTab && moduleTab.closest('#wg-panel')) {
            const group = moduleTab.closest('[data-module-tabs]');
            tabs.set(group.dataset.moduleTabs, moduleTab.dataset.moduleTab); initialize(panel()); return;
        }
        const control = event.target.closest('[data-chat-control]');
        if (control && control.closest('#wg-panel')) {
            const chat = control.closest('.wg-chat-window');
            if (control.dataset.chatControl === 'minimize') {
                const minimized = chat.classList.toggle('is-minimized');
                if (minimized) chat.classList.remove('is-maximized');
                control.setAttribute('aria-expanded', String(!minimized));
            } else {
                chat.classList.remove('is-minimized');
                chat.classList.toggle('is-maximized');
            }
            chat.querySelector('[data-chat-control="minimize"]').setAttribute('aria-expanded', String(!chat.classList.contains('is-minimized')));
            chat.querySelector('[data-chat-control="maximize"]').setAttribute('aria-pressed', String(chat.classList.contains('is-maximized')));
            chatStates.set(chat.dataset.chatKey, chatSnapshot(panel()));
            synchronizeChatPolling(!chat.classList.contains('is-minimized')); return;
        }
        const jump = event.target.closest('.wg-chat-jump');
        if (jump && jump.closest('#wg-panel')) {
            const log = panel().querySelector('#wg-chat-log'); log.scrollTop = log.scrollHeight; jump.hidden = true; return;
        }
        const link = event.target.closest('#wg-panel a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target || !localLink(link.href)) return;
        event.preventDefault(); navigate(link.href, {});
    });
    document.addEventListener('input', function (event) {
        if (event.target.id !== 'wg-message') return;
        const chat = event.target.closest('.wg-chat-window');
        if (chat) drafts.set(chat.dataset.chatKey, event.target.value);
    });
    document.addEventListener('keydown', function (event) {
        if (event.target.id === 'wg-message' && event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            if (!busy && event.target.value.trim()) event.target.form.requestSubmit();
        }
        const tab = event.target.closest('[data-module-tab]');
        if (!tab || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
        event.preventDefault();
        const buttons = Array.from(tab.parentElement.querySelectorAll('[data-module-tab]'));
        const index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 :
            (buttons.indexOf(tab) + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
        buttons[index].click(); buttons[index].focus();
    });
    function synchronizeChatPolling(refreshImmediately) {
        const root = panel(), chat = root && root.querySelector('.wg-chat-window');
        const active = !suspended && !document.hidden && chat && chat.dataset.history !== 'true' && !chat.classList.contains('is-minimized');
        if (!active) {
            if (chatTimer !== null) window.clearInterval(chatTimer);
            chatTimer = null;
            return;
        }
        if (chatTimer === null) chatTimer = window.setInterval(refreshChat, 5000);
        if (refreshImmediately) refreshChat();
    }
    async function refreshChat() {
        const root = panel(), chat = root && root.querySelector('.wg-chat-window');
        if (busy || polling || suspended || document.hidden || !chat || chat.dataset.history === 'true' || chat.classList.contains('is-minimized')) return;
        polling = true;
        const status = chat.querySelector('.wg-chat-status');
        const controller = new AbortController(), timeout = window.setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(chat.dataset.chatUrl, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if (!response.ok) throw new Error('Chat unavailable');
            if (!localLink(response.url)) { location.assign(response.url); return; }
            const html = await response.text();
            if (busy || document.hidden || suspended || panel() !== root) return;
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const next = doc.querySelector('.wg-chat-window');
            if (!next || next.dataset.chatKey !== chat.dataset.chatKey) { navigate(response.url, {}, null, true); return; }
            const log = chat.querySelector('#wg-chat-log'), nextLog = next.querySelector('#wg-chat-log');
            const bottom = log.scrollHeight - log.scrollTop - log.clientHeight < 60, top = log.scrollTop;
            const anchor = Array.from(log.querySelectorAll('[data-message-id]')).find(el => el.offsetTop + el.offsetHeight > log.offsetTop + top);
            const anchorTop = anchor && anchor.getBoundingClientRect().top;
            const ids = new Set(Array.from(log.querySelectorAll('[data-message-id]')).map(el => el.dataset.messageId));
            const incoming = Array.from(nextLog.querySelectorAll('[data-message-id]'));
            const newMessages = incoming.some(el => !ids.has(el.dataset.messageId));
            // Retain existing message nodes so the live region announces additions only.
            const nextIds = new Set(incoming.map(el => el.dataset.messageId));
            const oldest = incoming.length ? Number(incoming[0].dataset.messageId) : 0;
            log.querySelectorAll('[data-message-id]').forEach(el => {
                // Preserve the reader's older messages; following live chat stays bounded to one server page.
                if ((bottom || !oldest || Number(el.dataset.messageId) >= oldest) && !nextIds.has(el.dataset.messageId)) el.remove();
            });
            if (incoming.length) { const empty = log.querySelector('.wg-empty'); if (empty) empty.remove(); }
            incoming.forEach(el => { if (!ids.has(el.dataset.messageId)) log.append(el); });
            if (!incoming.length && !log.querySelector('.wg-empty')) log.append(nextLog.querySelector('.wg-empty'));
            const oldHistory = chat.querySelector('#wg-chat-history'), newHistory = next.querySelector('#wg-chat-history');
            if (oldHistory.innerHTML !== newHistory.innerHTML) oldHistory.replaceChildren(...newHistory.childNodes);
            log.scrollTop = bottom ? log.scrollHeight : top + (anchor && anchor.isConnected ? anchor.getBoundingClientRect().top - anchorTop : 0);
            if (newMessages && !bottom) chat.querySelector('.wg-chat-jump').hidden = false;
            status.textContent = status.dataset.live;
        } catch (error) {
            if (panel() === root) status.textContent = status.dataset.paused;
        } finally { window.clearTimeout(timeout); polling = false; }
    }
    if (panel()) initialize(panel());
    document.addEventListener('visibilitychange', function () { synchronizeChatPolling(!document.hidden); });
    window.addEventListener('pagehide', function () { suspended = true; synchronizeChatPolling(false); });
    window.addEventListener('pageshow', function (event) { if (event.persisted) { suspended = false; synchronizeChatPolling(true); } });
    window.addEventListener('popstate', function () {
        if (panel() && localLink(location.href)) {
            if (busy) { location.reload(); return; }
            navigate(location.href, {}, null, true);
        }
    });
})();
