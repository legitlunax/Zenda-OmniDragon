'use strict';
(() => {
    const scope = document.currentScript.dataset.scope || '/';
    const key = `mu.preferences:${scope}`;
    const pendingKey = `${key}:pending-account`;
    const colors = JSON.parse(document.currentScript.dataset.colors || '["blue","red","purple","green","teal","gold","pink","silver","navy"]');
    const defaultColor = colors.includes(document.documentElement.dataset.themeColor) ? document.documentElement.dataset.themeColor : 'blue';
    const paletteBase = document.currentScript.dataset.paletteBase || '';
    const paletteVersion = document.currentScript.dataset.paletteVersion || '';
    const paletteLink = document.getElementById('mu-palette-stylesheet');
    // The page loads the color scheme it displays. A visitor who picked another
    // scheme loads that one instead of the whole catalog of schemes.
    const applyPaletteStylesheet = color => {
        if (!paletteLink || !paletteBase || !colors.includes(color)) return;
        const href = `${paletteBase}${color}.css?v=${paletteVersion}`;
        if (paletteLink.getAttribute('href') !== href) paletteLink.setAttribute('href', href);
    };
    const validAccount = value => typeof value === 'string' && /^[a-z0-9]{1,10}$/i.test(value);
    let storageAvailable = true;
    function read() {
        try {
            const value = JSON.parse(localStorage.getItem(key) || '{}');
            const source = value && typeof value === 'object' ? value : {};
            const accounts = [];
            (Array.isArray(source.accounts) ? source.accounts : []).forEach(account => {
                if (validAccount(account) && !accounts.some(saved => saved.toLowerCase() === account.toLowerCase()) && accounts.length < 8) accounts.push(account);
            });
            return { color: colors.includes(source.color) ? source.color : defaultColor, accounts };
        } catch (error) { storageAvailable = false; return { color: defaultColor, accounts: [] }; }
    }
    let preferences = read();
    document.documentElement.dataset.themeColor = preferences.color;
    applyPaletteStylesheet(preferences.color);
    // Color changes from another tab must also load the matching split stylesheet,
    // including pages without the saved-account form.
    window.addEventListener('storage', event => {
        if (event.key !== key && event.key !== null) return;
        preferences = read();
        document.documentElement.dataset.themeColor = preferences.color;
        applyPaletteStylesheet(preferences.color);
        const picker = document.getElementById('mu-template-color');
        if (picker) picker.value = preferences.color;
    });
    function write() {
        try { localStorage.setItem(key, JSON.stringify(preferences)); return true; }
        catch (error) { storageAvailable = false; return false; }
    }
    function start() {
        const picker = document.getElementById('mu-template-color');
        if (picker) {
            picker.value = preferences.color;
            picker.addEventListener('change', () => {
                if (!colors.includes(picker.value)) return;
                preferences = read(); preferences.color = picker.value;
                document.documentElement.dataset.themeColor = preferences.color;
                applyPaletteStylesheet(preferences.color);
                write();
            });
        }
        // Remember only verified account names, after the ordinary server login succeeds.
        try {
            const pending = sessionStorage.getItem(pendingKey);
            sessionStorage.removeItem(pendingKey);
            const signedIn = document.body.dataset.signedInAccount;
            if (validAccount(signedIn) && validAccount(pending) && signedIn.toLowerCase() === pending.toLowerCase()) {
                preferences = read();
                preferences.accounts = [signedIn, ...preferences.accounts.filter(account => account.toLowerCase() !== signedIn.toLowerCase())].slice(0, 8);
                write();
            }
        } catch (error) { storageAvailable = false; }
        const form = document.getElementById('mu-login-form');
        if (!form) return;
        const section = document.getElementById('mu-saved-accounts');
        const select = document.getElementById('mu-saved-account');
        const forget = document.getElementById('mu-forget-account');
        const remember = document.getElementById('mu-remember-account');
        const user = document.getElementById('webengineLogin1');
        const password = document.getElementById('webengineLogin2');
        const help = document.getElementById('mu-account-storage-help');
        function unavailable() {
            remember.disabled = true; remember.checked = false;
            help.textContent = help.dataset.unavailable;
        }
        function render() {
            select.replaceChildren(new Option(select.dataset.placeholder, ''));
            preferences.accounts.forEach(account => select.add(new Option(account, account)));
            section.hidden = preferences.accounts.length === 0;
            forget.disabled = true;
        }
        render();
        if (!storageAvailable) unavailable();
        select.addEventListener('change', () => {
            forget.disabled = !select.value;
            if (!select.value) return;
            user.value = select.value; password.value = '';
            user.dispatchEvent(new Event('input', { bubbles: true }));
            user.dispatchEvent(new Event('change', { bubbles: true }));
            password.focus();
        });
        forget.addEventListener('click', () => {
            const selected = select.value;
            preferences = read();
            preferences.accounts = preferences.accounts.filter(account => account !== selected);
            if (!write()) unavailable();
            if (user.value === selected) { user.value = ''; password.value = ''; }
            render();
        });
        form.addEventListener('submit', () => {
            try {
                sessionStorage.removeItem(pendingKey);
                if (remember.checked && validAccount(user.value.trim())) sessionStorage.setItem(pendingKey, user.value.trim());
            } catch (error) { unavailable(); }
        });
        window.addEventListener('storage', event => {
            if (event.key !== key && event.key !== null) return;
            preferences = read(); render();
            document.documentElement.dataset.themeColor = preferences.color;
            if (picker) picker.value = preferences.color;
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
})();
