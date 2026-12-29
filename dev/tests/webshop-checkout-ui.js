'use strict';
// DOM simulation: run with Node.js. Does not send requests to the website.
//
// The webshop checkout forms are rendered once and reused: the modal is filled
// in with an item and its options by script, and the custom maker carries
// whatever the player builds. These checks drive the real inline page script
// out of the real template and prove that the key each form posts belongs to
// the intent the player settled on, that a resubmission of an unchanged intent
// keeps it, and that neither a browser without randomness nor a source that
// repeats itself can make the page post a key it already spent.
const fs = require('fs'), vm = require('vm'), assert = require('assert'), path = require('path');

const template = fs.readFileSync(path.join(__dirname, '../../templates/default/inc/webshop.php'), 'utf8');
const blocks = Array.from(template.matchAll(/<script>([\s\S]*?)<\/script>/g));
assert(blocks.length === 1, 'The webshop template carries exactly one inline script');
const script = blocks[0][1];
const KEY_SHAPE = /^webshop-[a-f0-9]{32}$/;
const RENDERED_KEY = 'webshop-0123456789abcdef0123456789abcdef';
let checks = 0;
function check(value, label) { assert(value, label); checks++; console.log('OK: ' + label); }

function blank(values) {
  const handlers = {};
  return Object.assign({
    value: '', textContent: '', innerHTML: '', disabled: false, checked: false, style: {},
    dataset: {}, children: [],
    hasAttribute: () => false, contains: () => false, focus() {},
    setAttribute() {}, removeAttribute() {}, appendChild(child) { this.children.push(child); },
    querySelector: () => null, querySelectorAll: () => [],
    addEventListener(name, fn) { handlers[name] = fn; },
    fire(name) { if (handlers[name]) handlers[name]({ target: this }); }
  }, values || {});
}

// 'fresh' varies per call like a real generator, 'stuck' always answers the
// same bytes, and null means the browser exposes no randomness at all.
function load(randomness, previewEnabled = false) {
  const requests = [];
  const els = {
    wsCustomBuilderForm: blank({ fields: { item_id: '31', group: '1', index: '2', level: '0', sockets: '0', harmony_type: '0' } }),
    wsCustomIdempotencyKey: blank({ value: RENDERED_KEY }),
    wsCustomBuyBtn: blank({ disabled: true }), wsLiveValidStatus: blank(),
    wsConfigModal: blank(), wsModalForm: blank(), wsModalItemId: blank({ value: '' }),
    wsModalIdempotencyKey: blank({ value: RENDERED_KEY }),
    wsModalItemTitle: blank(), wsModalCurrencyCode: blank(),
    wsModalLevel: blank(), wsModalOption: blank(), wsModalExcSection: blank(),
    wsModalMaxExc: blank(), wsModalSkill: blank(), wsModalLuck: blank(),
    wsModalStack: blank(), wsModalStackWrap: blank()
  };
  if (previewEnabled) els.wsModalTooltipContainer = blank();
  els.wsCustomBuilderForm.querySelectorAll = () => [];
  els.wsModalForm.querySelectorAll = () => [];
  els.wsConfigModal.querySelectorAll = () => [];

  // Two catalog items, and a click target that opens the second one again.
  const buttons = [5, 6, 6].map(function (id) {
    return blank({ dataset: { itemId: String(id), group: '1', index: String(id), title: 'Kris ' + id,
      currency: 'WCOIN', basePrice: '1000', calculatedPrice: '1000', minLevel: '0', maxLevel: '15',
      maxAdd: '7', allowSkill: '1', allowLuck: '1', maxExc: '6', excMask: '63', allowAncient: '1',
      allowHarmony: '1', allow380: '1', maxSockets: '5' } });
  });
  const docHandlers = {};
  const document = {
    body: blank(),
    createElement: () => blank(),
    getElementById: id => (id in els ? els[id] : null),
    querySelector: sel => (sel === '[data-webshop-root]' ? root : null),
    addEventListener: (name, fn) => { docHandlers[name] = fn; }
  };
  const root = blank({ attributes: { 'data-api-base': '/api/v1/webshop', 'data-csrf': 'csrf-token' } });
  root.getAttribute = name => (name in root.attributes ? root.attributes[name] : null);
  const window = {};
  let call = 0;
  if (randomness === 'fresh' || randomness === 'stuck') {
    window.crypto = { getRandomValues: bytes => {
      call++;
      const seed = randomness === 'stuck' ? 1 : call;
      for (let i = 0; i < bytes.length; i++) bytes[i] = (i * 11 + seed * 5) % 256;
      return bytes;
    } };
  }
  vm.runInNewContext(script, {
    window, document, console, Uint8Array,
    // The preview is a transport detail here; nothing is sent anywhere.
    fetch: (url, options) => previewEnabled ? new Promise(resolve => { requests.push({url, options, resolve}); })
      : Promise.resolve({ ok: true, json: () => Promise.resolve({ data: { valid: true, pricing: { total_price: 100, currency_code: 'WCOIN' } } }) }),
    FormData: class { constructor(form) { this.form = form; } get(name) { const v = this.form.fields[name]; return v === undefined ? null : v; } },
    setTimeout: () => 0, clearTimeout: () => {}
  });
  const openItem = btn => docHandlers.click({ target: { closest: sel => (sel === '.ws-open-modal-btn' ? btn : null) }, preventDefault() {} });
  return { custom: els.wsCustomBuilderForm, customKey: els.wsCustomIdempotencyKey,
           customBuy: els.wsCustomBuyBtn, customStatus: els.wsLiveValidStatus,
           modal: els.wsModalForm, modalKey: els.wsModalIdempotencyKey,
           itemId: els.wsModalItemId, openItem, buttons, requests, tooltip: els.wsModalTooltipContainer,
            stack: els.wsModalStack, stackWrap: els.wsModalStackWrap,
            packageClick: target => docHandlers.click({target}) };
}

(async function () {
  const page = load('fresh');
  const packageA = {slides: [{hidden: false}, {hidden: true}, {hidden: true}], counter: {},
    querySelectorAll() { return this.slides; }, querySelector() { return this.counter; }};
  const packageB = {slides: [{hidden: false}, {hidden: true}], counter: {},
    querySelectorAll() { return this.slides; }, querySelector() { return this.counter; }};
  function step(module, direction) {
    const button = {closest: () => module, getAttribute: () => String(direction)};
    page.packageClick({closest: selector => selector === '[data-ws-package-step]' ? button : null});
  }
  step(packageA, 1);
  check(packageA.slides[0].hidden && !packageA.slides[1].hidden && packageA.counter.textContent === 'Item 2 of 3', 'Next shows the next package item and updates its number');
  check(!packageB.slides[0].hidden, 'Package navigation leaves other modules unchanged');
  step(packageA, -1);
  check(!packageA.slides[0].hidden, 'Previous returns to the preceding item');
  step(packageA, -1);
  check(!packageA.slides[2].hidden && packageA.counter.textContent === 'Item 3 of 3', 'Previous wraps from first to last item');
  step(packageA, 1);
  check(!packageA.slides[0].hidden && packageA.counter.textContent === 'Item 1 of 3', 'Next wraps from last to first item');
  // The broken-picture fallback is shared now, and dev/tests/commerce-images.js
  // proves what it does. What this page owes it is the wiring: the shared
  // script is loaded and the shared attributes are on the markup, so a broken
  // catalogue picture falls back the same way it does everywhere else.
  check(template.includes('ItemImageResolver::scriptTag()'),
    'The webshop template loads the shared image script, so a broken picture falls back the way it does everywhere.');
  check(template.includes('ItemImageResolver::attributes(['),
    'The webshop template renders the shared image attributes, so the fallback is carried by the markup and not by a private script.');
  check(page.customKey.value === RENDERED_KEY, 'The maker keeps the rendered key until the player changes what they are building');
  check(page.modalKey.value === RENDERED_KEY, 'The modal keeps the rendered key until the player opens an item');

  page.openItem(page.buttons[0]);
  const first = page.modalKey.value;
  check(first !== RENDERED_KEY, 'Opening an item replaces the key of the render');
  check(KEY_SHAPE.test(first), 'A minted key is in the shape the ledger accepts');
  check(String(page.itemId.value) === '5', 'The modal posts the item the player opened');

  page.openItem(page.buttons[0]);
  check(page.modalKey.value === first, 'Reopening the same item keeps the key, so a resubmission replays one order');

  page.openItem(page.buttons[1]);
  const second = page.modalKey.value;
  check(second !== first, 'A different item gets its own key, so it cannot replay the first receipt');
  check(String(page.itemId.value) === '6', 'The modal posts the item the player opened last');

  page.modal.fire('change');
  check(page.modalKey.value !== second, 'Changing the configuration is another order and mints another key');
  const configured = page.modalKey.value;
  page.modal.fire('input');
  check(page.modalKey.value !== configured, 'Editing the configuration again mints yet another order key');

  page.custom.fire('change');
  const built = page.customKey.value;
  check(built !== RENDERED_KEY && KEY_SHAPE.test(built), 'Changing the item being built mints a key for the maker');
  page.custom.fire('input');
  check(page.customKey.value !== built, 'Editing the item being built again mints yet another key');

  const stuck = load('stuck');
  stuck.openItem(stuck.buttons[0]);
  const stuckFirst = stuck.modalKey.value;
  check(KEY_SHAPE.test(stuckFirst) && stuckFirst !== RENDERED_KEY, 'A source that repeats itself still mints a key rather than keeping the rendered one');
  stuck.openItem(stuck.buttons[1]);
  check(stuck.modalKey.value !== stuckFirst, 'Two items never share a key even when the source of randomness repeats itself');

  const none = load(null);
  none.openItem(none.buttons[0]);
  check(none.modalKey.value === '', 'Without browser randomness the field is emptied so the server keys the attempt');
  check(none.modalKey.value !== RENDERED_KEY, 'Without browser randomness no spent key is reused for another order');
  const previews = load('fresh', true);
  const fixedBox = load('fresh', true);
  Object.assign(fixedBox.buttons[0].dataset, {group:'14',index:'11',title:'Box of Kundun +5',minLevel:'12',maxLevel:'12',saleLevel:'12',saleExcellent:'0',maxExc:'0',excMask:'0',maxAdd:'0'});
  fixedBox.openItem(fixedBox.buttons[0]);
  check(JSON.parse(fixedBox.requests[fixedBox.requests.length-1].options.body).level === 12, 'Fixed Kundun box sends raw level +12 from the checkout selector to the preview API');
  const jewels = load('fresh', true);
  Object.assign(jewels.buttons[0].dataset, {group:'14',index:'13',minLevel:'0',maxLevel:'0',saleLevel:'0',maxExc:'0',excMask:'0',maxAdd:'0',stackSizes:'[1,10,20,30]',saleStack:'10'});
  jewels.openItem(jewels.buttons[0]);
  check(!jewels.stack.disabled && !jewels.stackWrap.hidden && Number(jewels.stack.value) === 10, 'Jewel checkout offers explicitly configured stack quantities and selects the sale default');
  check(JSON.parse(jewels.requests[jewels.requests.length-1].options.body).stack_size === 10, 'Jewel preview carries the same stack quantity as checkout');
  jewels.openItem(jewels.buttons[1]);
  check(jewels.stack.disabled && jewels.stackWrap.hidden, 'Opening ordinary equipment removes stale jewel stack choices');
  const plainPage = load('fresh', true);
  plainPage.requests.length = 0;
  Object.assign(plainPage.buttons[0].dataset, {group:'14', index:'13', minLevel:'0', maxLevel:'0',
    saleLevel:'0', saleExcellent:'0', maxAdd:'0', maxExc:'0', excMask:'0', allowSkill:'0',
    allowLuck:'0', allowAncient:'0', allowHarmony:'0', allow380:'0', maxSockets:'0'});
  plainPage.openItem(plainPage.buttons[0]);
  let plainPayload = JSON.parse(plainPage.requests[0].options.body);
  check(plainPayload.level === 0 && plainPayload.option === 0 && plainPayload.excellent === 0,
    'Explicit zero limits stay zero instead of falling back to equipment upgrades');
  Object.assign(plainPage.buttons[0].dataset, {index:'11', minLevel:'12', maxLevel:'12', saleLevel:'12'});
  plainPage.openItem(plainPage.buttons[0]);
  plainPayload = JSON.parse(plainPage.requests[1].options.body);
  check(plainPayload.level === 12 && plainPayload.excellent === 0 && plainPayload.skill === 0 && plainPayload.luck === 0,
    'Box checkout preview keeps its encoded level without adding Excellent, skill or luck');
  // The custom maker also requests its initial preview on page load.
  previews.requests.length = 0;
  previews.openItem(previews.buttons[0]);
  previews.openItem(previews.buttons[1]);
  check(previews.requests.length === 2, 'Each selected item requests its own tooltip preview');
  check(JSON.parse(previews.requests[1].options.body).index === 6, 'Preview requests carry the newly selected item index');
  const answer = html => ({ok: true, json: () => Promise.resolve({data: {valid: true, tooltip_html: html}})});
  previews.requests[1].resolve(answer('<div>Category icon for latest item</div>'));
  await new Promise(resolve => setImmediate(resolve));
  check(previews.tooltip.innerHTML.includes('latest item'), 'The current item tooltip is displayed');
  previews.requests[0].resolve(answer('<div>Old Bone Blade image</div>'));
  await new Promise(resolve => setImmediate(resolve));
  check(!previews.tooltip.innerHTML.includes('Bone Blade'), 'A late response cannot restore a previously selected item image');
  const maker = load('fresh', true);
  check(maker.customBuy.disabled, 'Custom maker purchase is disabled pending validation');
  maker.requests[0].resolve({ok: true, json: () => Promise.resolve({data: {
    valid: false, errors: ['This item is not supported in the loaded item catalog.']
  }})});
  await new Promise(resolve => setImmediate(resolve));
  check(maker.customBuy.disabled && maker.customStatus.textContent.includes('loaded item catalog'), 'Unsupported maker items display the catalog error and cannot be purchased');
  const validMaker = load('fresh', true);
  validMaker.requests[0].resolve(answer('<div>Supported item</div>'));
  await new Promise(resolve => setImmediate(resolve));
  check(!validMaker.customBuy.disabled, 'A supported valid item enables custom purchase');
  validMaker.custom.fire('input');
  check(validMaker.customBuy.disabled, 'Editing the item immediately invalidates its previous purchase approval');
  console.log(checks + ' webshop checkout interaction checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
