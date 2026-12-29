(function () {
    'use strict';
    if (window.supportTicketsReady || !window.fetch || !window.DOMParser) return;
    window.supportTicketsReady = true;
    let busy = false;
    const panel = () => document.getElementById('supporttickets-panel');
    function localLink(value) {
        const root = panel();
        if (!root) return false;
        const url = new URL(value, location.href), base = new URL(root.dataset.base);
        const path = url.pathname.replace(/\/$/, ''), prefix = base.pathname.replace(/\/$/, '');
        return url.origin === base.origin && (path === prefix || path.startsWith(prefix + '/'));
    }
    function notify(root, text, error) {
        let status = root.querySelector('.st-feedback');
        if (!status) { status = document.createElement('div'); status.className = 'st-feedback'; root.prepend(status); }
        status.setAttribute('role', error ? 'alert' : 'status');
        status.textContent = text;
    }
    async function navigate(url, options, pop, restoredScroll, anchor) {
        if (busy) return;
        const root = panel();
        if (!root) return;
        busy = true;
        const scroll = restoredScroll || { x: window.scrollX, y: window.scrollY };
        const controls = Array.from(root.querySelectorAll('button,input,select,textarea')).map(el => [el, el.disabled]);
        root.setAttribute('aria-busy', 'true');
        controls.forEach(pair => { pair[0].disabled = true; });
        let current = root;
        try {
            const response = await fetch(url, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, options));
            if (!localLink(response.url)) { location.assign(response.url); return; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = doc.getElementById('supporttickets-panel');
            if (!next) throw new Error('Missing support panel');
            root.replaceWith(next); current = next;
            // Use only GET destinations in history, including after a successful POST/303.
            if (!pop) {
                history.replaceState(Object.assign({}, history.state, { supportScroll: scroll }), '', location.href);
                const destination = new URL(response.url);
                if (!(options && options.method === 'POST')) destination.hash = new URL(url).hash;
                if (destination.href === location.href) history.replaceState({ supportScroll: scroll }, '', destination.href);
                else history.pushState({ supportScroll: scroll }, '', destination.href);
            }
            const flash = next.querySelector('.alert-success,.alert-danger');
            if (flash) notify(next, flash.textContent, flash.classList.contains('alert-danger'));
            next.focus({ preventScroll: true });
            requestAnimationFrame(() => {
                const target = anchor && document.getElementById(anchor);
                if (target && target.scrollIntoView) target.scrollIntoView({ block: 'start' });
                else window.scrollTo(scroll.x, scroll.y);
            });
        } catch (error) {
            // A request may have committed before the connection failed: never retry a POST.
            notify(current, options && options.method === 'POST'
                ? 'The result could not be confirmed. Refresh before submitting again.'
                : 'Could not load the tickets. Check your connection and try again.', true);
        } finally {
            busy = false;
            current.removeAttribute('aria-busy');
            controls.forEach(pair => { if (pair[0].isConnected) pair[0].disabled = pair[1]; });
        }
    }
    document.addEventListener('submit', function (event) {
        const form = event.target;
        // Native checkbox validation and the optional destructive-action confirmation.
        if (event.defaultPrevented || !form.closest('#supporttickets-panel') || !localLink(form.action)) return;
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        const confirmation = form.getAttribute && form.getAttribute('data-support-confirm');
        if (confirmation && !window.confirm(confirmation)) return;
        const data = new FormData(form), method = form.method.toUpperCase();
        // FormData(form) excludes the clicked button; PHP uses its name to select the action.
        const submitter = event.submitter || form.querySelector('button[type="submit"][name]');
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        const url = new URL(form.action);
        if (method === 'GET') {
            data.forEach((value, key) => url.searchParams.set(key, value));
            navigate(url.href, {});
        } else navigate(url.href, { method: 'POST', body: data });
    });
    document.addEventListener('click', function (event) {
        const link = event.target.closest('#supporttickets-panel a[href]');
        if (event.defaultPrevented || !link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download') || !localLink(link.href)) return;
        event.preventDefault(); navigate(link.href, {}, false, null, link.getAttribute && link.getAttribute('data-support-anchor'));
    });
    window.addEventListener('popstate', function (event) {
        if (panel() && localLink(location.href)) {
            if (busy) { location.reload(); return; }
            navigate(location.href, {}, true, event.state && event.state.supportScroll);
        }
    });
})();
