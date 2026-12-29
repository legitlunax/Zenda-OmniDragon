(function () {
    'use strict';
    var nav = document.getElementById('muex-navbar');
    if (!nav || nav.dataset.navigationReady) return;
    nav.dataset.navigationReady = 'true';
    var extras = document.getElementById('muexExtrasDrop');
    var extrasToggle = document.getElementById('muexExtrasToggle');
    var extrasMenu = document.getElementById('muex-extras-menu');
    var language = document.getElementById('muexLangDrop');
    var languageToggle = language && language.querySelector('button');
    if (!extras || !extrasToggle) return;
    function setLanguage(open) {
        if (!languageToggle) return;
        language.classList.toggle('open', open);
        languageToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        var languageMenu = language.querySelector('#muex-language-menu');
        if (languageMenu) languageMenu.inert = !open;
    }
    function setExtras(open) {
        extras.classList.toggle('open', open);
        extrasToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (extrasMenu) extrasMenu.inert = !open;
        if (!open) setLanguage(false);
    }
    // A closed panel stays in the layout for the transition but never reaches the accessibility tree.
    if (extrasMenu) extrasMenu.inert = true;
    if (language) {
        var languageMenu = language.querySelector('#muex-language-menu');
        if (languageMenu) languageMenu.inert = true;
    }
    if (languageToggle) {
        languageToggle.addEventListener('click', function () {
            setExtras(true);
            setLanguage(!language.classList.contains('open'));
        });
        language.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            setLanguage(true);
            var choices = Array.from(language.querySelectorAll('a'));
            var current = choices.indexOf(document.activeElement);
            var next = event.key === 'ArrowDown' ? current + 1 : (current < 0 ? choices.length - 1 : current - 1);
            if (choices.length) choices[(next + choices.length) % choices.length].focus();
        });
    }
    document.addEventListener('click', function (event) {
        if (language && !language.contains(event.target)) setLanguage(false);
        if (extras && !extras.contains(event.target)) setExtras(false);
    });
    document.addEventListener('focusin', function (event) {
        if (language && !language.contains(event.target)) setLanguage(false);
        if (extras && !extras.contains(event.target)) setExtras(false);
    });
    nav.addEventListener('click', function (event) {
        if (event.target.closest('#muex-language-menu a')) setLanguage(false);
        if (event.target.closest('#muex-extras-menu a')) setExtras(false);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (language && language.classList.contains('open')) {
            setLanguage(false);
            languageToggle.focus();
        } else if (extras && extras.classList.contains('open')) {
            setExtras(false);
            extrasToggle.focus();
        }
    });
    if (extrasToggle) extrasToggle.addEventListener('click', function () {
        var open = !extras.classList.contains('open');
        setLanguage(false);
        setExtras(open);
    });
    function updateScroll() { nav.classList.toggle('scrolled', window.scrollY > 30); }
    window.addEventListener('scroll', updateScroll, { passive: true });
    updateScroll();
})();
