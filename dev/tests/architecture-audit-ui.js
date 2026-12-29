'use strict';
// Socket-free execution of the production simulator. No installed bootstrap or HTTP.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const rootPath = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(rootPath, 'admincp/js/architecture-audit.js'), 'utf8');
const element = extra => Object.assign({ hidden: true, listeners: {}, textContent: '', addEventListener(name, fn) { this.listeners[name] = fn; } }, extra);
let checks = 0;
const check = (ok, label) => { assert.ok(ok, label); checks++; };
const meters = [78, 88, 62, 70].map((baseline, index) => {
    const parts = { '[data-score]': element(), '.oda-ring-value': { setAttribute(name, value) { this[name] = value; } },
        progress: element(), '[data-gain]': element(), h3: { textContent: ['Quality', 'Power', 'Readiness', 'Security'][index] } };
    return { dataset: { baseline: String(baseline) }, parts, querySelector(selector) { return parts[selector]; } };
});
const upgrades = ['8,1,2,2', '2,7,8,1', '7,3,12,5', '1,1,7,14'].map((gains, index) => element({ value: String(index), checked: false, dataset: { gains }, closest() { return { querySelector() { return { textContent: 'Upgrade ' + index }; } }; } }));
const detail = { open: false }, fieldset = { disabled: true };
const root = { querySelector() { return fieldset; }, querySelectorAll(selector) {
    if (selector === '[data-pillar]') return meters;
    if (selector === '[data-upgrade]') return upgrades;
    if (selector === 'details') return [detail];
    if (selector === '[data-roadmap]') return upgrades.map(input => ({ dataset: { roadmap: input.value }, textContent: 'Delivery brief ' + input.value + ': acceptance and rollback' }));
    return [];
} };
const ids = { 'od-audit': root, 'audit-average': { firstChild: { textContent: '' } }, 'audit-selection-status': element(), 'audit-reset': element(), 'audit-print': element(), 'audit-export': element() };
const events = {}, downloads = []; let blob, revoked = false, printed = false;
vm.runInNewContext(source, { document: { getElementById(id) { return ids[id]; }, body: { appendChild() {} }, createElement() { return { click() { downloads.push(this.download); }, remove() {} }; } },
    window: { addEventListener(name, fn) { events[name] = fn; }, print() { printed = true; } },
    Blob, URL: { createObjectURL(value) { blob = value; return 'blob:owned'; }, revokeObjectURL() { revoked = true; } }, setTimeout(fn) { fn(); }, Date });
check(!fieldset.disabled && !ids['audit-export'].hidden, 'Progressive enhancement enables controls.');
check(meters.map(m => m.parts['[data-score]'].textContent).join(',') === '78,88,62,70', 'Baseline scores match the disclosed model.');
check(ids['audit-average'].firstChild.textContent === '74.5', 'Baseline average is correct.');
for (let mask = 0; mask < 16; mask++) {
    upgrades.forEach((input, index) => { input.checked = Boolean(mask & (1 << index)); });
    upgrades[0].listeners.change();
    meters.forEach((meter, index) => {
        const expected = Math.min(100, Number(meter.dataset.baseline) + upgrades.reduce((sum, input) => sum + (input.checked ? Number(input.dataset.gains.split(',')[index]) : 0), 0));
        check(Number(meter.parts['[data-score]'].textContent) === expected && meter.parts.progress.value === expected && meter.parts['.oda-ring-value']['stroke-dashoffset'] === String(100 - expected), 'Combination ' + mask + ' keeps numeric, radial and progress scores synchronized.');
    });
}
ids['audit-export'].listeners.click();
check(downloads[0] === 'omnidragon-audit-summary.txt' && revoked, 'Export downloads a local file and releases its object URL.');
events.beforeprint(); check(detail.open, 'Printing expands collapsed context.');
events.afterprint(); check(!detail.open, 'Printing restores collapsed context.');
ids['audit-print'].listeners.click(); check(printed, 'Print control invokes browser printing.');
ids['audit-reset'].listeners.click();
check(upgrades.every(input => !input.checked) && ids['audit-average'].firstChild.textContent === '74.5', 'Reset restores the baseline and clears all selections.');
blob.text().then(text => {
    check(text.includes('NOT A MEASURED AUDIT') && text.includes('100/100') && text.includes('Upgrade 3'), 'Export preserves the disclaimer, simulated score and selected upgrades.');
    check(text.includes('Delivery brief 3: acceptance and rollback') && text.includes('PLANNED, NOT VERIFIED COMPLETE'), 'Export includes selected delivery briefs without awarding completion.');
    console.log(`PASS: ${checks} architecture audit UI checks. All simulator combinations; no HTTP or installed state.`);
}).catch(error => { console.error(error); process.exitCode = 1; });