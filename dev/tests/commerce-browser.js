/* Browser checks use synthetic accounts and production template markup only. */
(async function () {
    'use strict';
    var data = JSON.parse(document.getElementById('fixtures').textContent), checks = 0, frames = [];
    function check(ok, label) { if (!ok) throw new Error(label); checks++; }
    function change(frame, el) { el.dispatchEvent(new frame.contentWindow.Event('change', { bubbles: true })); }
    function form(frame) { return frame.contentDocument.querySelector('[data-commerce-form]'); }
    function product(frame, value) { return Array.from(form(frame).querySelectorAll('input[name="product"]')).find(function (el) { return el.value === value; }); }
    function text(frame, key) { return form(frame).querySelector('[data-summary="' + key + '"]').textContent; }
    async function render(mode, width) {
        var frame = document.createElement('iframe');frame.width = width;frame.height = 900;frames.push(frame);document.body.append(frame);
        var doc = frame.contentDocument;
        doc.open();doc.write('<!doctype html><html><head><meta charset="utf-8"></head><body class="muex-body">' + data.views[mode] + '</body></html>');doc.close();
        doc.addEventListener('submit', function (event) { event.preventDefault(); });
        await Promise.all(data.assets.concat(data.routes[mode] || []).map(function (url) { return new Promise(function (resolve, reject) { var link = doc.createElement('link');link.rel = 'stylesheet';link.href = url;link.onload = resolve;link.onerror = reject;doc.head.append(link); }); }));
        await new Promise(function (resolve, reject) { var script = doc.createElement('script');script.src = data.script;script.onload = resolve;script.onerror = reject;doc.body.append(script); });
        await doc.fonts.ready;
        await new Promise(function(resolve){setTimeout(resolve,100);});
        return frame;
    }
    function luminance(rgb) { var c = rgb.match(/[\d.]+/g).slice(0, 3).map(function (n) { n /= 255;return n <= .04045 ? n / 12.92 : Math.pow((n + .055) / 1.055, 2.4); });return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; }
    try {
        var store = await render('store', 1280), storeForm = form(store);
        check(text(store, 'product') === 'VIP Silver' && text(store, 'total') === '$3.60', 'Initial selection and discount preview');
        check(storeForm.elements.quantity.value === '1' && storeForm.elements.vip_days.value === '30', 'Initial posted variants match summary');
        check(product(store, 'bronze').disabled, 'Higher VIP cannot select lower tier');
        var gold = product(store, 'gold'), goldSelect = gold.closest('article').querySelector('select');
        goldSelect.value = '90';change(store, goldSelect);
        check(gold.checked && storeForm.elements.vip_days.value === '90', 'Changing a duration selects and posts that package');
        check(text(store, 'total') === '$17.46', 'Threshold discount matches server even when higher threshold has smaller percent');
        var coin = product(store, 'coin:pack'), coinSelect = coin.closest('article').querySelector('select');
        coinSelect.value = '5';change(store, coinSelect);
        check(coin.checked && storeForm.elements.quantity.value === '5', 'Coin variant posts exact package count for punctuation-containing product codes');
        check(text(store, 'total') === '$4.25' && text(store, 'receive') === '5,000 WCoinC', 'Coin totals, discount and received amount agree');
        var tebex = storeForm.querySelector('input[name="gateway"][value="tebex"]');tebex.checked = true;change(store, tebex);
        check(!storeForm.querySelector('[data-tebex-note]').hidden, 'Tebex final-price note appears when selected');
        storeForm.querySelector('input[name="gateway"][value="test"]').checked = true;change(store, storeForm.querySelector('input[name="gateway"][value="test"]'));
        check(storeForm.querySelector('[data-tebex-note]').hidden && !storeForm.querySelector('[data-commerce-submit]').disabled, 'Admin Test remains selectable');
        var vote = await render('vote', 1280), voteForm = form(vote);
        check(text(vote, 'total') === '201' && voteForm.querySelector('[data-commerce-submit]').disabled, 'Insufficient points disables redemption');
        check(voteForm.querySelector('[data-affordability]').textContent === 'Points still needed: 1.', 'Exact point shortfall is displayed');
        var silver = product(vote, 'silver'), silverSelect = silver.closest('article').querySelector('select');silverSelect.value = '7';change(vote, silverSelect);
        check(text(vote, 'total') === '47' && text(vote, 'remaining') === '153', 'VIP reward uses server ceiling rule and correct remaining balance');
        check(!voteForm.querySelector('[data-commerce-submit]').disabled && voteForm.elements.vip_days.value === '7', 'Affordable VIP redemption posts selected duration');
        var voteCoin = product(vote, 'coin:pack'), voteCoinSelect = voteCoin.closest('article').querySelector('select');voteCoinSelect.value = '8';change(vote, voteCoinSelect);
        check(text(vote, 'total') === '40' && text(vote, 'remaining') === '160' && voteForm.elements.quantity.value === '8', 'Coin reward summary matches the posted multiplier');
        voteCoinSelect.value = '100';change(vote, voteCoinSelect);
        check(text(vote, 'total') === '500' && voteForm.querySelector('[data-commerce-submit]').disabled, 'Increasing quantity cannot redeem beyond point balance');
        check(vote.contentDocument.querySelectorAll('button[name="submit_vote"]').length === 1 && vote.contentDocument.querySelector('.commerce-site-wait button').disabled, 'Vote site ready/cooldown states remain separate from redemption');
        var colors = ['blue','red','purple','green','teal','gold','pink','silver','navy'];
        for (var color of colors) {
            store.contentDocument.documentElement.dataset.themeColor = color;
            var style = store.contentWindow.getComputedStyle(storeForm.querySelector('[data-commerce-submit]'));
            var fg = luminance(style.color), bg = luminance(style.backgroundColor);
            check((Math.max(fg, bg) + .05) / (Math.min(fg, bg) + .05) >= 4.5, color + ' checkout button contrast');
        }
        for (var mode of ['store','vote','checkout']) {
            var mobile = await render(mode, 375), doc = mobile.contentDocument;
            var overflow=Array.from(doc.querySelectorAll('body *')).filter(function(el){if(el.getBoundingClientRect().right<=doc.documentElement.clientWidth+1)return false;for(var parent=el.parentElement;parent&&parent!==doc.body;parent=parent.parentElement){if(['auto','hidden','scroll'].indexOf(mobile.contentWindow.getComputedStyle(parent).overflowX)!==-1)return false;}return true;});
            check(doc.body.scrollWidth <= doc.documentElement.clientWidth + 1 && overflow.length === 0, mode + ' fits mobile width with tables scrolling inside their containers');
            var grid = doc.querySelector('.commerce-layout') || doc.querySelector('.commerce-checkout-grid');
            check(mobile.contentWindow.getComputedStyle(grid).gridTemplateColumns.split(' ').length === 1, mode + ' stacks on mobile');
        }
        document.title = 'PASS: ' + checks + ' commerce browser checks';
    } catch (error) { document.title = 'FAIL: ' + (error.message || error); }
    finally { document.getElementById('results').textContent = document.title;frames.forEach(function (frame) { frame.remove(); }); }
})();
