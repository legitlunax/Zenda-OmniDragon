(function () {
    'use strict';
    if (!window.fetch || !window.AbortController) return;
    document.querySelectorAll('form[data-auth-session-url]').forEach(function (form) {
        var token = form.querySelector('input[name="csrf_token"]');
        if (!token || !form.requestSubmit || form.dataset.authSessionReady) return;
        var endpoint = new URL(form.dataset.authSessionUrl, window.location.href);
        if (endpoint.origin !== window.location.origin) return;
        form.dataset.authSessionReady = 'true';
        var pending = false, resubmitting = false, status;
        form.addEventListener('submit', async function (event) {
            if (resubmitting) return;
            event.preventDefault();
            if (pending) return;
            pending = true;
            var submitter = event.submitter || form.querySelector('button[type="submit"][name]');
            var buttons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
            var disabled = buttons.map(function (button) { return button.disabled; });
            buttons.forEach(function (button) { button.disabled = true; });
            form.setAttribute('aria-busy', 'true');
            if (status) status.hidden = true;
            var controller = new AbortController();
            var timeout = window.setTimeout(function () { controller.abort(); }, 10000);
            var refreshed = false;
            try {
                // A same-origin GET recovers expired cookies and forms restored from browser history.
                // Credentials stay in the form and are sent only by the normal protected POST.
                var response = await fetch(endpoint.href, {credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal});
                if (!response.ok) throw new Error('Session refresh failed');
                var payload = await response.json();
                var current = payload && payload.data && payload.data.csrf_token;
                if (typeof current !== 'string' || !/^[a-f0-9]{64}$/.test(current)) throw new Error('Invalid session response');
                token.value = current;
                refreshed = true;
            } catch (error) {
                if (!status) {
                    status = document.createElement('p');
                    status.className = 'zauth-help';
                    status.setAttribute('role', 'alert');
                    form.appendChild(status);
                }
                status.textContent = form.dataset.authSessionError;
                status.hidden = false;
            } finally {
                window.clearTimeout(timeout);
                buttons.forEach(function (button, index) { button.disabled = disabled[index]; });
                form.removeAttribute('aria-busy');
                pending = false;
            }
            if (refreshed) {
                resubmitting = true;
                try { form.requestSubmit(submitter && submitter.form === form && !submitter.disabled ? submitter : undefined); }
                finally { resubmitting = false; }
            }
        });
    });
}());
