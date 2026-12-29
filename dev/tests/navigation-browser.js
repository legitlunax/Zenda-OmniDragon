/* Public navigation markup and production assets; no account or API requests. */
(async function () {
    'use strict';
    var data = JSON.parse(document.getElementById('fixtures').textContent), checks = 0, frames = [];
    function check(ok, message) { if (!ok) throw new Error(message); checks++; }
    async function render(width) {
        var frame = document.createElement('iframe'); frame.width = width; frame.height = 700;
        frames.push(frame); document.body.append(frame);
        var doc = frame.contentDocument;
        doc.open(); doc.write('<!doctype html><html><head><meta charset="utf-8"></head><body class="muex-body">' + data.markup + '<button id="outside">Outside navigation</button></body></html>'); doc.close();
        doc.addEventListener('click', function (event) { if (event.target.closest('a')) event.preventDefault(); });
        await Promise.all(data.assets.map(function (url) { return new Promise(function (resolve, reject) { var link = doc.createElement('link'); link.rel = 'stylesheet'; link.href = url; link.onload = resolve; link.onerror = reject; doc.head.append(link); }); }));
        var scripts = data.scripts || [data.script];
        for (var index = 0; index < scripts.length; index++) {
            await new Promise(function (resolve, reject) { var script = doc.createElement('script'); script.src = scripts[index]; script.onload = resolve; script.onerror = reject; doc.body.append(script); });
        }
        await doc.fonts.ready;
        await new Promise(function (resolve) { setTimeout(resolve, 150); });
        return frame;
    }
    try {
        for (var width of [1440, 1180, 1100, 768, 375, 320]) {
            var frame = await render(width), doc = frame.contentDocument, win = frame.contentWindow;
            var nav = doc.getElementById('muex-navbar'), toggle = doc.getElementById('muexExtrasToggle'), links = doc.getElementById('muex-nav-links');
            var panel = doc.getElementById('muex-extras-menu'), extrasList = doc.getElementById('muex-extras-links');
            var language = doc.getElementById('muexLangDrop'), languageToggle = language.querySelector('button');
            var controls = Array.from(doc.querySelectorAll('.muex-nav-actions > *')).filter(function (el) { return win.getComputedStyle(el).display !== 'none'; });
            check(controls.every(function (el) { var rect = el.getBoundingClientRect(); return rect.left >= 0 && rect.right <= width + 1 && rect.height >= 34; }), width + 'px keeps account controls within the viewport');
            check(controls.every(function (el, index) { return index === 0 || el.getBoundingClientRect().left >= controls[index - 1].getBoundingClientRect().right; }), width + 'px controls do not overlap');
            check(win.getComputedStyle(doc.querySelector('.muex-btn-login span')).display !== 'none', width + 'px account action keeps its label');
            check(doc.getElementById('mu-template-color').options.length === 9, 'Palette menu contains the nine retained schemes');
            /* The extras button is the hamburger of the navigation and is never hidden. */
            check(win.getComputedStyle(toggle).display !== 'none' && toggle.getBoundingClientRect().width > 0, width + 'px keeps the extras toggle visible');
            check(toggle.getAttribute('aria-controls') === 'muex-extras-menu' && toggle.getAttribute('aria-expanded') === 'false', width + 'px extras toggle starts closed and points at its panel');
            check(win.getComputedStyle(panel).visibility === 'hidden', width + 'px extras panel starts closed');
            /* Every entry that does not fit is absorbed by the extras panel instead of being clipped. */
            var barEntries = links.querySelectorAll('li').length, absorbed = extrasList.querySelectorAll('li').length;
            check(barEntries + absorbed >= 6, width + 'px keeps every navigation entry reachable');
            var linksBox = links.getBoundingClientRect();
            var lastEntry = links.querySelector('li:last-child');
            if (lastEntry) check(lastEntry.getBoundingClientRect().right <= linksBox.right + 1, width + 'px bar entries are never clipped');
            check(nav.dataset.overflowReady === 'true', width + 'px overflow controller is active');
            /* The extras panel opens, closes and restores the focus. */
            toggle.click();
            check(win.getComputedStyle(panel).visibility === 'visible' && toggle.getAttribute('aria-expanded') === 'true', width + 'px extras panel opens');
            var panelBox = panel.getBoundingClientRect();
            check(panelBox.left >= 0 && panelBox.right <= width + 1 && panelBox.height > 40, width + 'px extras panel stays inside the viewport');
            doc.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            check(win.getComputedStyle(panel).visibility === 'hidden' && toggle.getAttribute('aria-expanded') === 'false' && doc.activeElement === toggle, 'Escape closes the extras panel and restores the focus');
            toggle.click(); doc.getElementById('outside').click();
            check(toggle.getAttribute('aria-expanded') === 'false', 'Clicking outside closes the extras panel');
            toggle.click();
            check(extrasList.querySelector('a') !== null, width + 'px extras panel lists the navigation entries');
            extrasList.querySelector('a').click();
            check(toggle.getAttribute('aria-expanded') === 'false', 'Choosing a navigation entry closes the extras panel');
            /* The language menu lives inside the extras panel. */
            toggle.click(); languageToggle.click();
            check(language.classList.contains('open'), 'Language menu opens inside the extras panel');
            var languageMenu = doc.getElementById('muex-language-menu').getBoundingClientRect();
            check(languageToggle.getAttribute('aria-expanded') === 'true' && languageMenu.height > 0 && languageMenu.left >= 0 && languageMenu.right <= width + 1, width + 'px language menu opens within the viewport');
            languageToggle.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
            check(doc.activeElement === language.querySelector('a'), 'Arrow key focuses the first language choice');
            doc.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            check(!language.classList.contains('open') && doc.activeElement === languageToggle, 'Escape closes language choices and restores focus');
            doc.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            check(toggle.getAttribute('aria-expanded') === 'false', 'Escape closes the extras panel after the language menu');
        }
        document.title = 'PASS: ' + checks + ' navigation browser checks';
    } catch (error) { document.title = 'FAIL: ' + (error.message || error); }
    finally { document.getElementById('results').textContent = document.title; frames.forEach(function (frame) { frame.remove(); }); }
})();
