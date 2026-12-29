// AdminCP character service navigation and validation.
(() => {
    const workspace = document.querySelector('.admin-character-services');
    if (!workspace) return;
    function reveal(hash) {
        const target = document.getElementById(hash.slice(1));
        if (!target || !workspace.contains(target)) return;
        if (target.tagName === 'DETAILS') target.open = true;
        workspace.querySelectorAll('.character-services-sidebar a').forEach(link => {
            if (link.hash === hash) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
    }
    workspace.querySelectorAll('.character-services-sidebar a').forEach(link => {
        link.addEventListener('click', () => reveal(link.hash));
    });
    window.addEventListener('hashchange', () => reveal(window.location.hash));
    if (window.location.hash) {
        reveal(window.location.hash);
        const target = document.getElementById(window.location.hash.slice(1));
        if (target && workspace.contains(target)) target.scrollIntoView();
    }
    workspace.querySelectorAll('input, select').forEach(control => {
        control.addEventListener('invalid', () => {
            const section = control.closest('details');
            if (section) section.open = true;
        });
    });
})();
