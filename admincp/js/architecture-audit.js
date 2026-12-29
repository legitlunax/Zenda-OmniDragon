'use strict';
(() => {
    const root = document.getElementById('od-audit');
    if (!root) return;
    const meters = Array.from(root.querySelectorAll('[data-pillar]'));
    const upgrades = Array.from(root.querySelectorAll('[data-upgrade]'));
    const average = document.getElementById('audit-average');
    const announcement = document.getElementById('audit-selection-status');
    let scores = [];
    const selected = () => upgrades.filter(input => input.checked);
    const render = () => {
        const active = selected();
        scores = meters.map((meter, index) => {
            const baseline = Number(meter.dataset.baseline);
            const gain = active.reduce((sum, input) => sum + Number(input.dataset.gains.split(',')[index]), 0);
            const score = Math.min(100, Math.max(0, baseline + gain));
            meter.querySelector('[data-score]').textContent = String(score);
            meter.querySelector('.oda-ring-value').setAttribute('stroke-dashoffset', String(100 - score));
            meter.querySelector('progress').value = score;
            meter.querySelector('progress').textContent = score + '%';
            meter.querySelector('[data-gain]').textContent = '+' + (score - baseline) + ' projected';
            return score;
        });
        average.firstChild.textContent = (scores.reduce((sum, score) => sum + score, 0) / scores.length).toFixed(1);
        announcement.textContent = active.length
            ? active.length + ' hypothetical upgrade' + (active.length === 1 ? '' : 's') + ' selected. Projected scores: ' + scores.join(', ') + '. No features are enabled.'
            : 'Baseline model · no upgrades selected.';
    };
    root.querySelector('fieldset').disabled = false;
    upgrades.forEach(input => input.addEventListener('change', render));
    const reset = document.getElementById('audit-reset');
    reset.hidden = false;
    reset.addEventListener('click', () => { upgrades.forEach(input => { input.checked = false; }); render(); });
    const print = document.getElementById('audit-print');
    print.hidden = false;
    let closedDetails = [];
    window.addEventListener('beforeprint', () => {
        closedDetails = Array.from(root.querySelectorAll('details')).filter(detail => !detail.open);
        closedDetails.forEach(detail => { detail.open = true; });
    });
    window.addEventListener('afterprint', () => { closedDetails.forEach(detail => { detail.open = false; }); closedDetails = []; });
    print.addEventListener('click', () => window.print());
    const exportButton = document.getElementById('audit-export');
    exportButton.hidden = false;
    exportButton.addEventListener('click', () => {
        const report = ['OMNIDRAGON ARCHITECTURE & CODE QUALITY AUDIT', 'ILLUSTRATIVE PLANNING MODEL — NOT A MEASURED AUDIT',
            'Generated: ' + new Date().toISOString(), '', 'Enterprise reference: 100/100 (not a certification)',
            ...meters.map((meter, index) => meter.querySelector('h3').textContent + ': ' + scores[index] + '/100; illustrative baseline ' + meter.dataset.baseline),
            '', 'Selected hypothetical upgrades:', ...selected().map(input => '- ' + input.closest('label').querySelector('strong').textContent),
            ...(selected().length ? [] : ['- None']), '', 'MODEL: additive supplied upgrade deltas; scores capped at 100. No configuration changes or persistence.',
            '', 'SELECTED DELIVERY BRIEFS — PLANNED, NOT VERIFIED COMPLETE',
            ...Array.from(root.querySelectorAll('[data-roadmap]')).filter(brief => selected().some(input => input.value === brief.dataset.roadmap))
                .map(brief => brief.textContent.replace(/\s+/g, ' ').trim()),
            'Proposed ownership is not assignment. Follow the reviewed project queue; this report does not authorize implementation or deployment.',
            '', 'QUALITATIVE COMPARISON', ...Array.from(root.querySelectorAll('.oda-matrix tbody tr')).map(row => row.textContent.replace(/\s+/g, ' ').trim()),
            '', 'DEEP-DIVE / INVESTIGATION NOTES', ...Array.from(root.querySelectorAll('.oda-swot-card')).map(card => card.textContent.replace(/\s+/g, ' ').trim()),
            '', 'Coverage, performance, compliance and concurrency are not measured by this dashboard. No live scan is performed.'];
        const url = URL.createObjectURL(new Blob([report.join('\n')], { type: 'text/plain;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url; link.download = 'omnidragon-audit-summary.txt';
        document.body.appendChild(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    render();
})();