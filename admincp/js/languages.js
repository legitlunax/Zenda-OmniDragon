(function () {
    'use strict';
    const form = document.querySelector('[data-language-form]');
    if (!form) return;
    const entries = Array.from(form.querySelectorAll('[data-language-entry]'));
    entries.forEach(entry => { const field = entry.querySelector('[data-language-value]'); field.dataset.initialValue = field.value; });
    function changed() {
        let count = 0;
        entries.forEach(entry => {
            const field = entry.querySelector('[data-language-value]'), reset = entry.querySelector('input[type="checkbox"]');
            const dirty = field.value !== field.dataset.initialValue || Boolean(reset && reset.checked);
            entry.classList.toggle('is-dirty', dirty); if (dirty) count++;
        });
        form.dataset.dirty = count ? '1' : '0';
        const status = form.querySelector('[data-language-dirty]');
        if (status) status.textContent = count ? count + ' unsaved translation' + (count === 1 ? '' : 's') : 'Your changes apply to this page of phrases.';
    }
    form.addEventListener('input', changed); form.addEventListener('change', changed);
    form.addEventListener('submit', () => { form.dataset.dirty = '0'; });
    window.addEventListener('beforeunload', event => { if (form.dataset.dirty === '1') { event.preventDefault(); event.returnValue = ''; } });
    changed();
})();
