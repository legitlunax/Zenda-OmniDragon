'use strict';
(() => {
    const byId = id => document.getElementById(id);
    const fields = ['active', 'show_client_downloads', 'show_patch_downloads', 'show_tool_downloads', 'show_apk_downloads'];
    let csrf = '', revision = '', busy = false;
    let recoveryEnabled = false, recovering = false, recoveryLink = null, invalidRecoveryLink = false;
    // Links use fragments, never query parameters. Remove credentials before any API request.
    const readRecoveryLink = () => {
        if (!location.hash) return false;
        const fragment = new URLSearchParams(location.hash.slice(1));
        if (fragment.has('recover') || fragment.has('token')) {
            recoveryLink = null;
            invalidRecoveryLink = false;
            const user = fragment.get('recover'), token = fragment.get('token');
            if (fragment.getAll('recover').length === 1 && fragment.getAll('token').length === 1
                && /^[0-9]{1,20}$/.test(user || '') && !/\D/.test(user || '')
                && /^R[a-f0-9]{32}$/.test(token || '') && token.length === 33) {
                recoveryLink = { user_id: user, token };
            } else invalidRecoveryLink = true;
            history.replaceState(null, '', location.pathname + location.search);
            return true;
        }
        return false;
    };
    readRecoveryLink();
    const status = (message, error = false) => {
        byId('status').textContent = message;
        byId('status').dataset.error = String(error);
        if (error) byId('status').focus();
    };
    const api = async (path, method = 'GET', data) => {
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch('/api/v1' + path, {
                method, credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { ...(data === undefined ? {} : { 'Content-Type': 'application/json' }), 'X-CSRF-Token': csrf },
                body: data === undefined ? undefined : JSON.stringify(data)
            });
            const payload = await response.json();
            if (!response.ok) {
                const error = new Error(payload.error?.message || 'Could not complete the request. Reload to check the latest settings.');
                error.status = response.status;
                throw error;
            }
            return payload.data;
        } catch (error) {
            if (error.status) throw error;
            throw new Error('Connection interrupted. Reload to check the latest settings before trying again.');
        } finally { clearTimeout(deadline); }
    };
    const showIdentity = user => {
        recovering = false;
        byId('recovery-panel').hidden = true;
        byId('login-panel').hidden = !!user;
        byId('account-panel').hidden = !user;
        byId('settings-form').hidden = true;
        byId('reauthenticate').hidden = true;
        byId('account-name').textContent = user?.username || '';
        byId('connection').textContent = user ? 'Signed in' : 'Ready';
        revision = '';
    };
    const clearRecoveryFields = () => {
        ['recovery-email', 'recovery-password', 'recovery-confirmation'].forEach(id => { byId(id).value = ''; });
    };
    const showRecovery = () => {
        if (!recoveryEnabled || !csrf) return;
        recovering = true;
        revision = '';
        byId('login-panel').hidden = true;
        byId('account-panel').hidden = true;
        byId('settings-form').hidden = true;
        byId('recovery-panel').hidden = false;
        byId('recovery-request-form').hidden = !!recoveryLink;
        byId('recovery-complete-form').hidden = !recoveryLink;
        status(recoveryLink ? 'Choose your new password. No change is made until you submit.' : 'Enter your account email to request a recovery link.');
        byId(recoveryLink ? 'recovery-password' : 'recovery-email').focus();
    };
    const loadSettings = async () => {
        const saved = await api('/admin/download-settings');
        fields.forEach(key => { byId('settings-form').elements.namedItem(key).checked = saved[key]; });
        revision = saved.revision;
        byId('settings-form').hidden = false;
        byId('settings-fields').disabled = false;
    };
    const showError = async error => {
        const denied = error.status === 403 && !recovering && !byId('account-panel').hidden;
        status(denied ? 'Owner access requires a recent password login. Sign in again to continue.' : error.message, true);
        if (error.status === 401 || error.status === 419) {
            // Refresh identity/token, never retry the rejected mutation automatically.
            try {
                const session = await api('/session');
                csrf = session.csrf_token;
                if (!session.user && !recovering) showIdentity(null);
                else if (session.user && !recovering) byId('reauthenticate').hidden = false;
            } catch (_) { byId('reconnect').hidden = false; }
        } else if (denied) {
            revision = '';
            byId('settings-form').hidden = true;
            byId('reauthenticate').hidden = false;
        }
    };
    const perform = async work => {
        if (busy) return;
        busy = true;
        const buttons = Array.from(document.querySelectorAll('button'));
        buttons.forEach(button => { button.disabled = true; });
        byId('settings-fields').disabled = true;
        try { await work(); } catch (error) { await showError(error); }
        finally {
            busy = false;
            buttons.forEach(button => { button.disabled = false; });
            byId('sign-in').disabled = !csrf;
            if (!csrf || !recoveryEnabled) {
                byId('recovery-panel').querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
            }
            byId('settings-fields').disabled = !revision;
        }
    };
    const connect = async () => {
        byId('reconnect').hidden = true;
        const session = await api('/session');
        csrf = session.csrf_token;
        showIdentity(session.user);
        const recovery = await api('/recovery/options');
        recoveryEnabled = recovery.enabled === true;
        byId('open-recovery').hidden = !recoveryEnabled;
        if (invalidRecoveryLink) {
            invalidRecoveryLink = false;
            status('Recovery link is invalid. Request a new recovery link.', true);
            return;
        }
        if (recoveryLink) {
            if (recoveryEnabled) showRecovery();
            else { recoveryLink = null; status('Account recovery is unavailable. Contact the website operator.', true); }
            return;
        }
        if (session.user) { await loadSettings(); status('Your current download settings are ready.'); }
        else status('Sign in to manage your download library.');
    };
    byId('login-form').addEventListener('submit', event => {
        event.preventDefault();
        perform(async () => {
            const password = byId('password').value;
            byId('password').value = '';
            const session = await api('/login', 'POST', { username: byId('username').value, password });
            csrf = session.csrf_token;
            showIdentity(session.user);
            await loadSettings();
            status('Signed in. Your download settings are ready.');
        });
    });
    byId('settings-form').addEventListener('submit', event => {
        event.preventDefault();
        if (!revision) return;
        perform(async () => {
            const data = { revision };
            fields.forEach(key => { data[key] = byId('settings-form').elements.namedItem(key).checked; });
            const saved = await api('/admin/download-settings', 'PUT', data);
            revision = saved.revision;
            status('Download settings saved.');
        });
    });
    byId('reload').addEventListener('click', () => perform(async () => { await loadSettings(); status('Latest saved settings loaded.'); }));
    byId('sign-out').addEventListener('click', () => perform(async () => { await api('/logout', 'POST', {}); csrf = ''; showIdentity(null); await connect(); }));
    byId('reauthenticate').addEventListener('click', () => {
        byId('login-panel').hidden = false;
        byId('account-panel').hidden = true;
        byId('password').focus();
    });
    byId('reconnect').addEventListener('click', () => perform(connect));
    byId('open-recovery').addEventListener('click', showRecovery);
    byId('cancel-recovery').addEventListener('click', () => {
        recoveryLink = null;
        clearRecoveryFields();
        perform(connect);
    });
    byId('recovery-request-form').addEventListener('submit', event => {
        event.preventDefault();
        if (!recovering || !recoveryEnabled || !csrf) return;
        perform(async () => {
            const email = byId('recovery-email').value;
            byId('recovery-email').value = '';
            const result = await api('/recovery/request', 'POST', { email });
            status(result.message);
        });
    });
    byId('recovery-complete-form').addEventListener('submit', event => {
        event.preventDefault();
        if (!recovering || !recoveryEnabled || !csrf || !recoveryLink) return;
        perform(async () => {
            const data = { ...recoveryLink, password: byId('recovery-password').value, confirmation: byId('recovery-confirmation').value };
            byId('recovery-password').value = '';
            byId('recovery-confirmation').value = '';
            const result = await api('/recovery/complete', 'POST', data);
            recoveryLink = null;
            clearRecoveryFields();
            csrf = result.csrf_token;
            showIdentity(null);
            status(result.message);
            byId('username').focus();
        });
    });
    window.addEventListener('hashchange', () => {
        if (!readRecoveryLink()) return;
        clearRecoveryFields();
        if (busy) {
            recoveryLink = null;
            invalidRecoveryLink = false;
            status('Finish the current request, then reopen your recovery link.', true);
            return;
        }
        perform(connect);
    });
    perform(async () => {
        try { await connect(); }
        catch (error) { byId('connection').textContent = 'Unavailable'; byId('reconnect').hidden = false; throw error; }
    });
})();
