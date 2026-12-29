'use strict';
(() => {
    const directory = document.getElementById('admin-workspace-directory');
    const search = document.getElementById('admin-workspace-search');
    if (!directory || !search) return;
    const groups = Array.from(directory.querySelectorAll('[data-admin-workspace]'));
    const empty = document.getElementById('admin-workspace-empty');
    const filter = () => {
        const term = search.value.trim().toLocaleLowerCase();
        let count = 0;
        groups.forEach(group => {
            const items = Array.from(group.querySelectorAll('[data-admin-page]'));
            items.forEach(item => {
                item.hidden = !(group.querySelector('h2').textContent + ' ' + item.textContent).toLocaleLowerCase().includes(term);
            });
            const visible = items.filter(item => !item.hidden).length;
            group.hidden = visible === 0;
            count += visible;
        });
        empty.hidden = count !== 0;
    };
    search.hidden = false;
    document.getElementById('admin-workspace-search-label').hidden = false;
    search.addEventListener('input', filter);
    document.querySelectorAll('[data-admin-directory-link]').forEach(link => {
        link.addEventListener('click', event => {
            const target = document.getElementById(link.getAttribute('href').slice(1));
            if (!target || !directory.contains(target)) return;
            event.preventDefault();
            directory.open = true;
            search.value = '';
            filter();
            target.focus();
        });
    });
})();