(function () {
    'use strict';
    var root = document.querySelector('[data-social-shares]');
    if (!root) return;
    root.addEventListener('click', function (event) {
        var button = event.target.closest('[data-social-copy]');
        if (!button || !root.contains(button)) return;
        var card = button.closest('[data-social-card]');
        var caption = card.querySelector('[data-social-caption]');
        var feedback = card.querySelector('[data-social-feedback]');
        function fallback() {
            caption.focus(); caption.select();
            var copied = false;
            try { copied = !!document.execCommand('copy'); } catch (ignored) {}
            feedback.textContent = copied ? root.dataset.copyOk : root.dataset.copyError;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(caption.value).then(function () {
                feedback.textContent = root.dataset.copyOk;
            }).catch(fallback);
        } else fallback();
    });
    root.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.matches('[data-social-claim]')) return;
        if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
        form.dataset.submitting = 'true';
        // Keep the named submit button enabled so its value is included in the POST.
        form.querySelector('button[type="submit"]').setAttribute('aria-disabled', 'true');
    });
    window.addEventListener('pageshow', function () {
        root.querySelectorAll('[data-social-claim]').forEach(function (form) {
            delete form.dataset.submitting;
            form.querySelector('button[type="submit"]').removeAttribute('aria-disabled');
        });
    });
}());
