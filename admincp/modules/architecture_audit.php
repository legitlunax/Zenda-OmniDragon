<?php
/** Read-only planning dashboard. Scores are illustrative, never live audit evidence. */
if (!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
if (!admincp_allowed('architecture_audit')) { http_response_code(403); exit; }
$auditPillars = [
    ['quality', 'Code quality', 78, 'Modularity · DRY · type safety', 'Maintainable by design.', 'Maintainability and lint/type-safety scores have not been measured.'],
    ['power', 'Functionality & power', 88, 'Feature depth · state · extensibility', 'Purpose-built. Not overbuilt.', 'Feature depth is domain-specific; performance needs representative load tests.'],
    ['readiness', 'Enterprise readiness', 62, 'Availability · delivery · observability', 'From capable to operational.', 'HA, CI/CD, recovery and compliance require deployment-specific evidence.'],
    ['security', 'Security & resilience', 70, 'Identity · boundaries · recovery', 'Trust nothing. Verify everything.', 'Existing guards do not constitute a penetration test or zero-trust certification.'],
];
$auditUpgrades = [
    ['types', '01', 'Add TypeScript strict mode', 'For a reviewed frontend migration; PHP typing remains a separate concern.', [8, 1, 2, 2]],
    ['cache', '02', 'Implement Redis caching', 'Model cache invalidation, privacy and failure behavior before adoption.', [2, 7, 8, 1]],
    ['e2e', '03', 'Expand Playwright E2E coverage', 'Build on the existing bounded browser suite; add negative paths and CI.', [7, 3, 12, 5]],
    ['waf', '04', 'Enable WAF & extend rate limiting', 'Validate an edge policy; preserve existing application rate limits.', [1, 1, 7, 14]],
];
$auditRoadmaps = [
    'types' => [
        'Review required · frontend migration', 'Frontend maintainer + release reviewer',
        'Inventory the audit script DOM contracts and select one isolated frontend pilot. Do not convert the whole AdminCP at once.',
        'Approve a compiler/build dependency and browser support policy first. Keep PHP typing, runtime validation and authorization as separate work.',
        ['Record DOM/API shapes and nullable elements before conversion.', 'Migrate the pilot with strict checking; preserve route-only loading and existing interactions.', 'Produce reproducible browser-ready assets and review the generated diff.'],
        ['Strict checks pass without blanket suppressions or unreviewed any escapes.', 'Existing simulator, keyboard, export and print tests pass against shipped assets.', 'A clean package can reproduce the asset without a compiler on the production host.'],
        'Required: reviewed build configuration, compiler output and pilot parity report. This planner supplies no TypeScript adoption evidence.',
        'Restore the previous shipped JavaScript asset if parity or packaging fails; do not require Node on the serving host.',
    ],
    'cache' => [
        'Design gate · infrastructure approval', 'Backend maintainer + operations reviewer',
        'Choose one non-sensitive read with a measured latency problem. Redis is a candidate, not a prerequisite for a modular platform.',
        'Inventory the existing cache owner and its consumers; approve hosting, credentials and client dependency separately. Define TTL, invalidation and contract-revision keys.',
        ['Measure the uncached read with representative synthetic data.', 'Extend the owning cache contract rather than create a second data authority.', 'Test miss, stale revision, invalidation, timeout and recovery before an opt-in rollout.'],
        ['No credentials, private account data or authorization decisions enter shared keys.', 'Stale contracts cannot reuse another draft revision; writes retain transaction and offline-account checks.', 'Failure behavior and a measured latency budget are documented; an outage does not invent successful data.'],
        'Required: before/after measurements, key/privacy review, invalidation fixtures and outage evidence. No Redis service is installed or benchmarked by this page.',
        'Disable the reviewed adapter and return to the existing owning read/cache path. Never bypass authorization or serve foreign-revision data on failure.',
    ],
    'e2e' => [
        'Bounded extension · browser suite running', 'QA maintainer + workflow owner',
        'The audit page and the OmniDragon Editor are in the bounded browser suite; the next native workflow to review is one commerce surface.',
        'Use owned temporary state and intercepted requests. CI adoption needs a reviewed runner, browser availability and an artifact privacy policy.',
        ['Cover no-JavaScript readability, roadmap disclosures and simulation/export parity.', 'Add keyboard, reset, print restoration and narrow-screen negative/regression cases.', 'Review a CI gate that runs the bounded suite without installed-site or provider traffic.'],
        ['Tests exercise production markup and scripts; a reproduced failure precedes each regression fix.', 'Deterministic fixtures clean up owned state and report browser errors.', 'CI failures block the scoped change and retain sanitized evidence without secrets.'],
        'Existing evidence: isolated audit and native recovery fixtures, plus a bounded Playwright suite that renders the pages offline and proves them in Chromium - for the audit page: no-JavaScript readability, disclosures, simulation/export parity, keyboard, reset, print restoration, narrow screen; for the OmniDragon Editor: the capability read, search, the character inventory with its paperdoll and bag, the vault control, a refused read, keyboard use and narrow screen. Required next: a reviewed CI run on the shared runners and an artifact privacy review; platform-wide E2E coverage is not established.',
        'Revert a faulty test/fixture change only after review; keep safety assertions. Do not hide failures with blanket retries or contact the installed site.',
    ],
    'waf' => [
        'Deployment gate · explicit authorization', 'Security reviewer + edge operator',
        'Define an edge threat policy and extend a single reviewed application rate-limit boundary only where evidence identifies a gap.',
        'Inventory existing application budgets, trusted proxies and callback contracts. Edge access, provider traffic and deployment require separate authorization.',
        ['Replay sanitized synthetic allowed/denied requests against a policy fixture.', 'Review detection-only findings, false positives, bypass paths and trusted client identity.', 'Approve staged enforcement, alert routing and rollback before any edge change.'],
        ['Legitimate login/recovery flows and signed callbacks retain their channel-specific checks.', 'IP spoofing, oversized requests and repeat attempts have explicit outcomes without removing existing budgets.', 'An operator can restore the reviewed policy; application guards still work when the edge is unavailable.'],
        'Existing foundations: session/elevation, request guards and scoped application rate limits. Required: threat review, policy fixtures and approved deployment evidence; no WAF certification is implied.',
        'Restore the prior edge policy if legitimate traffic is blocked; preserve application rate limits, signature verification and idempotency.',
    ],
];
$auditMatrix = [
    ['01', 'Architecture & scalability', 'Modular PHP foundation', 'Typed services and gateways alongside legacy entry points; independence migration is partial.', 'Proven scale, not a prescribed topology', 'Horizontal scale, edge caching and distributed services where justified by measured load and operational cost.', 'Load / failover evidence needed'],
    ['02', 'Testing & QA', 'Automated tests already exist', 'Offline PHP/Node contracts and bounded Chromium workflows. Line coverage and mutation scores are not established.', 'Measured, risk-based automation', 'Example target: >85% automated coverage, integration/E2E gates and mutation testing. A percentage alone does not prove safety.', 'Coverage not measured'],
    ['03', 'Observability & telemetry', 'Structured diagnostic foundations', 'Safe logging and request references exist; full traces, SLOs and alert routing need review.', 'Actionable production signals', 'OpenTelemetry-compatible traces, metrics and alerting; Datadog or Sentry are optional implementations, not prerequisites.', 'Operational review needed'],
    ['04', 'Accessibility & compliance', 'Accessible patterns, bounded checks', 'Labels, keyboard controls and reduced-motion support are present in scoped UI work. No platform-wide certification.', 'Audited accessibility & governance', 'WCAG 2.1 AA evaluation, localization, retention and privacy controls; SOC 2 assurance and GDPR obligations are separate assessments.', 'Independent assessment needed'],
];
$auditCards = [
    ['strength', '01 / CORE POWER', 'Strengths', 'A focused engine. A sharper edge.', ['Lightweight PHP deployment model with limited infrastructure requirements.', 'Direct control over application behavior and extension boundaries.', 'Domain-specific item, account and transaction rules.', 'Typed gateways and shared operations provide incremental consolidation points.'], 'Design advantages, not benchmark results. Execution speed and development velocity still require measurement.'],
    ['weakness', '02 / STRUCTURAL GAPS', 'Weaknesses', 'The seams still need attention.', ['Legacy bootstrap and module coupling remain migration subjects.', 'Independent installation and operational recovery gates remain open.', 'Single-instance deployments need explicit failover and backup plans.', 'Documentation and caller inventories must stay aligned with changing contracts.'], 'Known migration boundaries are not evidence that every deployment has the same failure modes.'],
    ['pro', '03 / WHY OMNIDRAGON', 'Pros', 'Control without the overhead.', ['A familiar PHP/XAMPP starting stack.', 'Highly customizable presentation and feature behavior.', 'Incremental adoption instead of a mandatory wholesale rewrite.', 'Close alignment with MU Online workflows and server-specific semantics.'], 'Deployment speed and infrastructure cost depend on the environment; these are qualitative benefits.'],
    ['debt', '04 / INVESTIGATION QUEUE', 'Cons / defects to validate', 'Turn unknowns into evidence.', ['Audit remaining input/schema boundaries; typed validation already exists in scoped paths.', 'Test edge-case races under real SQL Server concurrency; offline rollback tests are not locking proof.', 'Review deployment automation, rollback and recovery procedures.', 'Inventory missing/disabled/error states across remaining legacy consumers.'], 'Investigation hypotheses, not confirmed exploitable bugs. Do not infer an incident or defect count from this list.'],
];
?>
<section class="od-audit" id="od-audit" aria-labelledby="audit-title">
  <header class="oda-hero">
    <div class="oda-hero-copy"><p class="oda-kicker"><span class="oda-signal" aria-hidden="true"></span> PLATFORM INTELLIGENCE <span>/</span> ENGINEERING REVIEW</p>
      <h1 id="audit-title">OmniDragon<span>Architecture &amp;<br>Code Quality Audit<span class="oda-period">.</span></span></h1>
      <p class="oda-lead">A clear view of the foundation.<br>A deliberate path to what comes next.</p>
      <div class="oda-hero-actions"><a href="#audit-simulator" class="oda-button">Explore the upgrade path <span aria-hidden="true">↗</span></a><button class="oda-button oda-button-secondary" id="audit-print" type="button" hidden>Print / save PDF <span aria-hidden="true">↓</span></button></div>
    </div>
    <div class="oda-emblem"><div class="oda-orbit" aria-hidden="true"></div><img src="<?php echo admincp_e(__BASE_URL__.'admincp/img/omnidragon-audit.svg'); ?>" width="240" height="240" alt="OmniDragon geometric circuit dragon emblem"><span class="oda-emblem-caption">OMNIDRAGON <b>//</b> SYSTEM DNA</span></div>
  </header>
  <div class="oda-disclosure"><strong>ILLUSTRATIVE MODEL</strong><p>Planning scores supplied for this dashboard—not scanner output, measured coverage or a security certification. Benchmark 100 is a reference target. Upgrade gains are hypothetical and do not enable features.</p><span class="oda-local">LOCAL ONLY · NO TELEMETRY</span></div>
  <noscript><p class="oda-notice">Baseline scores and analysis remain available. Enable JavaScript for the simulator and export controls; your browser's Print command also works.</p></noscript>
  <div class="oda-section-head"><div><p class="oda-kicker">01 / CORE TELEMETRY</p><h2>The foundation, at a glance.</h2></div><span class="oda-benchmark"><i aria-hidden="true"></i> Enterprise reference <b>100%</b></span></div>
  <div class="oda-meters">
  <?php foreach ($auditPillars as $pillar): [$key,$label,$score,$criteria,$tagline,$caveat]=$pillar; ?>
    <article class="oda-meter" data-pillar="<?php echo $key; ?>" data-baseline="<?php echo $score; ?>">
      <div class="oda-meter-top"><h3><?php echo admincp_e($label); ?></h3><span class="oda-meter-index"><?php echo array_search($pillar,$auditPillars,true)+1; ?> / 4</span></div>
      <div class="oda-dial"><svg viewBox="0 0 120 120" aria-hidden="true"><circle class="oda-ring-track" cx="60" cy="60" r="50"/><circle class="oda-ring-reference" cx="60" cy="60" r="56"/><circle class="oda-ring-value" cx="60" cy="60" r="50" pathLength="100" stroke-dasharray="100" stroke-dashoffset="<?php echo 100-$score; ?>"/></svg><div><strong data-score><?php echo $score; ?></strong><span>/ 100</span></div></div>
      <p class="oda-meter-tagline"><?php echo admincp_e($tagline); ?></p><p class="oda-criteria"><?php echo admincp_e($criteria); ?></p>
      <progress max="100" value="<?php echo $score; ?>" aria-label="<?php echo admincp_e($label.' illustrative score'); ?>"><?php echo $score; ?>%</progress>
      <div class="oda-meter-bottom"><span>BASE <b><?php echo $score; ?></b></span><span data-gain>+0 projected</span></div>
      <details class="oda-meter-details"><summary>Score context</summary><p><?php echo admincp_e($caveat); ?></p></details>
    </article>
  <?php endforeach; ?>
  </div>
  <div class="oda-section-head"><div><p class="oda-kicker">02 / THE ENTERPRISE GAP</p><h2>Ambition meets architecture.</h2></div><span class="oda-section-note">CONTEXT OVER CHECKBOXES</span></div>
  <div class="oda-matrix-wrap" role="region" aria-label="Enterprise comparison matrix" tabindex="0"><table class="oda-matrix"><caption>Qualitative comparison, not a certified maturity assessment. Enterprise requirements depend on risk and scale.</caption><thead><tr><th scope="col">Evaluation area</th><th scope="col"><span class="oda-table-dot" aria-hidden="true"></span> OmniDragon <small>CURRENT FOUNDATIONS</small></th><th scope="col">Enterprise tier <small>REFERENCE CAPABILITIES</small></th><th scope="col">Evidence status</th></tr></thead><tbody>
  <?php foreach ($auditMatrix as [$number,$area,$current,$description,$target,$targetDescription,$state]): ?><tr><th scope="row"><span><?php echo $number; ?></span><?php echo admincp_e($area); ?></th><td><strong><?php echo admincp_e($current); ?></strong><p><?php echo admincp_e($description); ?></p></td><td><strong><?php echo admincp_e($target); ?></strong><p><?php echo admincp_e($targetDescription); ?></p></td><td><span class="oda-state"><?php echo admincp_e($state); ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="oda-section-head"><div><p class="oda-kicker">03 / DEEP-DIVE ANALYSIS</p><h2>Know the strengths. Own the gaps.</h2></div><span class="oda-section-note">EXPAND TO INVESTIGATE ↙</span></div>
  <div class="oda-swot">
  <?php foreach ($auditCards as [$tone,$eyebrow,$title,$subtitle,$items,$note]): ?><details class="oda-swot-card oda-<?php echo $tone; ?>" open><summary><span class="oda-kicker"><?php echo admincp_e($eyebrow); ?></span><span class="oda-swot-title"><?php echo admincp_e($title); ?><span class="oda-expand" aria-hidden="true">+</span></span><span class="oda-swot-subtitle"><?php echo admincp_e($subtitle); ?></span></summary><div class="oda-swot-body"><ul><?php foreach ($items as $item): ?><li><?php echo admincp_e($item); ?></li><?php endforeach; ?></ul><p><?php echo admincp_e($note); ?></p></div></details><?php endforeach; ?>
  </div>
  <section class="oda-simulator" id="audit-simulator" aria-labelledby="audit-simulator-title"><div class="oda-simulator-intro"><p class="oda-kicker">04 / WHAT IF?</p><h2 id="audit-simulator-title">Engineer the<br><span>next level.</span></h2><p>Explore a possible roadmap. Toggle an upgrade to see its assumed impact across all four pillars.</p><div class="oda-projection"><span>MODEL AVERAGE</span><strong id="audit-average">74.5<span>/ 100</span></strong><p id="audit-selection-status" role="status" aria-live="polite" aria-atomic="true">Baseline model · no upgrades selected.</p></div><button id="audit-reset" class="oda-button oda-button-secondary" type="button" hidden>Reset simulation ↺</button></div>
  <div class="oda-upgrade-planner">
  <p class="oda-plan-disclosure">PLAN ≠ PROOF · All four upgrades remain planned, not verified complete. Selecting one changes projections only. Proposed roles are not assignments; implementation follows the reviewed project queue.</p>
  <fieldset class="oda-upgrades" disabled><legend>Planned upgrades <span>HYPOTHETICAL IMPACT</span></legend><?php foreach ($auditUpgrades as [$id,$number,$label,$description,$gains]): ?><label class="oda-upgrade"><input type="checkbox" value="<?php echo $id; ?>" aria-describedby="audit-plan-state-<?php echo $id; ?>" data-upgrade data-gains="<?php echo implode(',',$gains); ?>"><span class="oda-check" aria-hidden="true"></span><span class="oda-upgrade-content"><span class="oda-upgrade-number"><?php echo $number; ?> / PLANNED UPGRADE</span><strong><?php echo admincp_e($label); ?></strong><span><?php echo admincp_e($description); ?></span><small>Quality +<?php echo $gains[0]; ?> · Power +<?php echo $gains[1]; ?> · Readiness +<?php echo $gains[2]; ?> · Security +<?php echo $gains[3]; ?></small></span><span class="oda-upgrade-arrow" aria-hidden="true">↗</span></label><?php endforeach; ?></fieldset>
  <h3 class="oda-plan-heading">From projection to a reviewed delivery</h3>
  <p class="oda-plan-disclosure">Suggested review sequence: browser evidence → frontend pilot → measured cache need → edge policy. This is not an approved execution order. No measured score increase is awarded by this page.</p>
  <div class="oda-roadmaps">
  <?php foreach ($auditUpgrades as [$id,$number,$label]):
      [$state,$owner,$scope,$prerequisites,$steps,$criteria,$evidence,$rollback] = $auditRoadmaps[$id]; ?>
    <details class="oda-roadmap" data-roadmap="<?php echo $id; ?>">
      <summary><span class="oda-upgrade-number"><?php echo $number; ?> / DELIVERY BRIEF</span><strong><?php echo admincp_e($label); ?></strong><span id="audit-plan-state-<?php echo $id; ?>" class="oda-plan-state"><?php echo admincp_e($state); ?></span><span class="oda-expand" aria-hidden="true">+</span></summary>
      <div class="oda-roadmap-body">
        <h4>Proposed ownership</h4><p><?php echo admincp_e($owner); ?></p>
        <h4>First bounded scope</h4><p><?php echo admincp_e($scope); ?></p>
        <h4>Prerequisites &amp; review gates</h4><p><?php echo admincp_e($prerequisites); ?></p>
        <h4>Delivery steps</h4><ol><?php foreach ($steps as $step): ?><li><?php echo admincp_e($step); ?></li><?php endforeach; ?></ol>
        <h4>Acceptance criteria</h4><ul><?php foreach ($criteria as $criterion): ?><li><?php echo admincp_e($criterion); ?></li><?php endforeach; ?></ul>
        <h4>Evidence required / current boundary</h4><p><?php echo admincp_e($evidence); ?></p>
        <h4>Rollback / stop condition</h4><p><?php echo admincp_e($rollback); ?></p>
      </div>
    </details>
  <?php endforeach; ?>
  </div></div></section>
  <footer class="oda-footer"><div><strong>OMNIDRAGON <span>// ENGINEERING INTELLIGENCE</span></strong><p>Illustrative baselines + additive planning deltas, capped at 100. No configuration is changed or persisted.</p><p>Evidence context: project checkpoint, first-delivery register and scoped offline/browser fixtures. No live scan is performed.</p></div><button id="audit-export" class="oda-button oda-button-secondary" type="button" hidden>Export summary .txt ↓</button></footer>
</section>