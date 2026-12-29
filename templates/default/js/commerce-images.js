(function () {
    'use strict';
    if (window.CommerceImages) return;

    function apply(image, asset) {
        if (!image || !asset) return;
        image.setAttribute('data-commerce-image', '');
        image.setAttribute('data-commerce-category', asset.category_url || '');
        image.setAttribute('data-commerce-placeholder', asset.placeholder_url || '');
        image.removeAttribute('data-commerce-attempted');
        image.hidden = false;
        image.style.objectFit = 'contain';
        if (asset.url) image.src = asset.url;
        else { image.removeAttribute('src'); image.hidden = true; }
    }

    function attributes(asset) {
        function escape(value) { return String(value || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
        return ' data-commerce-image data-commerce-category="' + escape(asset.category_url) + '" data-commerce-placeholder="' + escape(asset.placeholder_url) + '"';
    }

    function failed(event) {
        var image = event.target;
        if (!image || image.tagName !== 'IMG' || !image.hasAttribute('data-commerce-image')) return;
        var current = image.getAttribute('src') || '';
        var attempted;
        try { attempted = JSON.parse(image.getAttribute('data-commerce-attempted') || '[]'); } catch (error) { attempted = []; }
        if (attempted.indexOf(current) === -1) attempted.push(current);
        var candidates = [image.getAttribute('data-commerce-category'), image.getAttribute('data-commerce-placeholder')];
        for (var i = 0; i < candidates.length; i++) {
            if (candidates[i] && attempted.indexOf(candidates[i]) === -1) {
                image.setAttribute('data-commerce-attempted', JSON.stringify(attempted));
                image.src = candidates[i];
                return;
            }
        }
        image.removeAttribute('src');
        image.hidden = true;
        image.setAttribute('data-commerce-attempted', JSON.stringify(attempted));
    }

    window.CommerceImages = {apply: apply, attributes: attributes};
    document.addEventListener('error', failed, true);
    function ready() {
        // Deferred scripts can load after a server-rendered image has failed.
        document.querySelectorAll('img[data-commerce-image]').forEach(function (image) {
            image.style.objectFit = 'contain';
            if (image.complete && image.naturalWidth === 0 && image.getAttribute('src')) failed({target: image});
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
}());