'use strict';
// DOM simulation: run with Node.js. Does not send requests to the website.
//
// The buy form is rendered once and posted for whichever listing the player
// opened, so the key it posts has to belong to that listing. These checks
// drive the real page script and prove the key follows the intent, that a
// resubmission of an unchanged intent keeps it, and that neither a browser
// without randomness nor a broken source of randomness can make the page post
// a key it already spent.
const fs = require('fs'), vm = require('vm'), assert = require('assert'), path = require('path');
const script = fs.readFileSync(path.join(__dirname, '../../templates/default/js/item-market.js'), 'utf8');
const KEY_SHAPE = /^market-[a-f0-9]{32}$/;
const RENDERED_KEY = 'market-0123456789abcdef0123456789abcdef';
let checks = 0;
function check(value, label) { assert(value, label); checks++; console.log('OK: ' + label); }

function blank() {
  return { value: '', textContent: '', style: {}, dataset: {}, classList: { add() {}, remove() {} },
    setAttribute() {}, removeAttribute() {}, appendChild() {}, addEventListener() {}, focus() {},
    getBoundingClientRect: () => ({ top: 0, left: 0, width: 10, height: 10 }) };
}

// 'fresh' varies per call like a real generator, 'stuck' always answers the
// same bytes, and null means the browser exposes no randomness at all.
function load(randomness) {
  const handlers = {};
  let floating;
  const els = {};
  els['mu-buy-modal'] = blank();
  els['mu-buy-modal'].showModal = function () {};
  els['mu-buy-modal'].close = function () {};
  ['modalListingId', 'modalItemName', 'modalItemPrice', 'modalSeller', 'modalPinGroup',
   'modalPinInput', 'muBuyModalClose', 'muBuyModalCancel', 'muBuyIdempotencyKey'].forEach(function (id) { els[id] = blank(); });
  els.muBuyIdempotencyKey.value = RENDERED_KEY;
  // Two listings, plus a button that opens the second one a second time.
  const buttons = [7, 9, 9].map(function (id) {
    const btn = blank();
    btn.dataset = { listingId: String(id), itemName: 'Kris ' + id, price: '1000', seller: 'Tester', isPrivate: '0' };
    btn.onclick = null;
    btn.addEventListener = function (name, fn) { if (name === 'click') btn.onclick = fn; };
    return btn;
  });
  const document = {
    body: blank(), createElement: () => {
      floating = blank();
      const classes = new Set();
      floating.classList = {add: name => classes.add(name), remove: name => classes.delete(name), contains: name => classes.has(name)};
      return floating;
    },
    getElementById: id => (id in els ? els[id] : null),
    querySelector: () => null,
    querySelectorAll: selector => (selector === '.mu-open-buy-modal' ? buttons : []),
    addEventListener: (name, fn) => { if (name === 'DOMContentLoaded') document.ready = fn; else handlers[name] = fn; }
  };
  const window = { innerWidth: 1280, innerHeight: 800, addEventListener() {} };
  let call = 0;
  if (randomness === 'fresh' || randomness === 'stuck') {
    window.crypto = { getRandomValues: bytes => {
      call++;
      const seed = randomness === 'stuck' ? 1 : call;
      for (let i = 0; i < bytes.length; i++) bytes[i] = (i * 7 + seed * 13) % 256;
      return bytes;
    } };
  }
  vm.runInNewContext(script, { window, document, console, Uint8Array });
  document.ready();
  return { field: els.muBuyIdempotencyKey, listing: els.modalListingId, buttons, handlers, floating };
}

(async function () {
  const page = load('fresh');
  const inline = {closest: () => ({}), querySelector: () => ({innerHTML: 'Duplicate inline preview'})};
  page.handlers.mouseover({target: {closest: () => inline}});
  check(!page.floating.classList.contains('visible'), 'An inline preview does not spawn a duplicate floating tooltip');
  const tile = Object.assign(blank(), {closest: () => null, querySelector: () => ({innerHTML: 'Package item'}), contains: () => false});
  page.handlers.mouseover({target: {closest: () => tile}});
  check(page.floating.classList.contains('visible') && page.floating.innerHTML === 'Package item', 'Package items still show their floating tooltip');
  tile.contains = () => false;
  page.handlers.mouseout({target: {closest: () => tile}, relatedTarget: {}});
  check(!page.floating.classList.contains('visible'), 'Leaving a trigger dismisses its tooltip rather than leaving a stale copy');
  page.handlers.mouseover({target: {closest: () => tile}});
  page.handlers.keydown({key: 'Escape'});
  check(!page.floating.classList.contains('visible'), 'Escape dismisses the floating tooltip');
  const css = fs.readFileSync(path.join(__dirname, '../../templates/default/css/item-market.css'), 'utf8');
  check(css.includes('body:not(.mu-floating-tooltips-enabled) .ws-bundle-item-tile:hover .mu-item-tooltip') &&
    !/^\.ws-bundle-item-tile:(hover|focus) \.mu-item-tooltip/m.test(css), 'Package CSS fallback cannot show a second tooltip while floating tooltips are enabled');
  check(page.field.value === RENDERED_KEY, 'The rendered key is posted until the player picks a listing');
  page.buttons[0].onclick();
  const first = page.field.value;
  check(first !== RENDERED_KEY, 'Opening a listing replaces the key of the render');
  check(KEY_SHAPE.test(first), 'A minted key is in the shape the ledger accepts');
  check(page.listing.value === '7', 'The listing the player opened is the one the form posts');
  page.buttons[1].onclick();
  const second = page.field.value;
  check(second !== first, 'A second listing gets its own key, so it cannot replay the first receipt');
  check(page.listing.value === '9', 'The form posts the listing the player opened last');
  page.buttons[2].onclick();
  check(page.field.value === second, 'Reopening the same listing keeps the key, so a resubmission replays one purchase');

  // A source that always answers the same bytes must not make two listings
  // share one key, and must not leave a spent key in the form either.
  const stuck = load('stuck');
  stuck.buttons[0].onclick();
  const stuckFirst = stuck.field.value;
  check(KEY_SHAPE.test(stuckFirst) && stuckFirst !== RENDERED_KEY, 'A source that repeats itself still mints a key rather than keeping the rendered one');
  stuck.buttons[1].onclick();
  check(stuck.field.value !== stuckFirst, 'Two listings never share a key even when the source of randomness repeats itself');

  const none = load(null);
  none.buttons[0].onclick();
  check(none.field.value === '', 'Without browser randomness the field is emptied so the server keys the attempt');
  check(none.field.value !== RENDERED_KEY, 'Without browser randomness no spent key is reused for another listing');
  console.log(checks + ' item market interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
