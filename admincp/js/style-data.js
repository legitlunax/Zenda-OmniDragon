'use strict';
// Bind changing game data to variables defined by template stylesheets.
// Layout, colors and rules stay in CSS; values are validated before assignment.
(() => {
    const bindings = {
        width: '--mu-width', rate: '--mu-rate', color: '--mu-color',
        background: '--mu-background', 'background-color': '--mu-background-color', 'border-color': '--mu-border-color', image: '--mu-image'
    };
    const selector = Object.keys(bindings).map(key => `[data-css-${key}]`).join(',');
    function apply(element) {
        for (const [key, variable] of Object.entries(bindings)) {
            const value = element.getAttribute(`data-css-${key}`);
            if (value === null) continue;
            if (key === 'width' || key === 'rate') {
                if (/^-?\d+(?:\.\d+)?%$/.test(value.trim())) element.style.setProperty(variable, value.trim());
            } else if (key === 'image') {
                try {
                    const url = new URL(value, document.baseURI);
                    if (['https:', 'http:'].includes(url.protocol) && !url.username && !url.password)
                        element.style.setProperty(variable, `url(${JSON.stringify(url.href)})`);
                } catch (ignored) {}
            } else if (window.CSS && CSS.supports('color', value)) element.style.setProperty(variable, value);
        }
    }
    function scan(node) {
        if (node.nodeType !== 1) return;
        if (node.matches(selector)) apply(node);
        node.querySelectorAll(selector).forEach(apply);
    }
    function start() {
        scan(document.documentElement);
        new MutationObserver(records => {
            records.forEach(record => {
                if (record.type === 'attributes') apply(record.target);
                else record.addedNodes.forEach(scan);
            });
        }).observe(document.documentElement, { subtree: true, childList: true, attributes: true,
            attributeFilter: Object.keys(bindings).map(key => `data-css-${key}`) });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
