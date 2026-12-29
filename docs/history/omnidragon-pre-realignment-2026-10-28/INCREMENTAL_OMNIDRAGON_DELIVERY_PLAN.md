# Incremental OmniDragon Project — evidence-gated delivery plan

Revision: **1.0 — 2026-10-28**. Type: execution plan, not implementation evidence.
No runtime change, deployment, live test, dependency installation or schema
migration is authorized by this document. No plan can guarantee a defect-free
replacement; this plan makes completion and safety claims testable.

## 1. Authority and document map

Read in this order, using absolute paths:

1. `C:\xampp\htdocs\AGENTS.md` — workspace safety and domain invariants.
2. `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md` — authoritative four-part ownership.
3. This plan — sequencing, acceptance gates and proposed delivery controls.
4. `C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md` — chronological evidence/handoff.
5. `C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md` — bounded route findings.
6. `C:\xampp\htdocs\docs\OMNIDRAGON_OVERVIEW_READ_CONTRACT.md` — Overview contract/parity ledger.
7. `C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_UI_INTEGRATION.md` — visual integration findings.

The supplied `C:\xampp\htdocs\OmniDragon_UI_Kit\docs\ARCHITECTURE_PLAN.md`
remains a preserved proposal. This plan refines delivery sequencing, not that
reference kit's historical text. Architecture conflicts require an explicit
decision; a newer checklist does not silently override ownership or permissions.
Historical checkpoint next-step sections are history; section 5 here is the
current ordered queue. Update both documents after each increment.

## 2. Outcomes and non-goals

Success means supported workflows have real owners, compatible behavior,
verified guards, authoritative data, operational recovery and evidence—not just
new labels, file counts, test counts or a redesigned sidebar.

| Component | Target boundary | Completion evidence |
| --- | --- | --- |
| Omniversal SDK | Data, mappings, capabilities, profile-aware persistence | Migrated callers use typed contracts; no unexplained direct persistence bypasses |
| Control Center | Administration presentation and orchestration | Native workflows preserve route/action/permission parity; no SQL in new views |
| OmniDragon API | Channel-aware execution boundary | Commands have explicit guards, stable errors, retry/concurrency semantics and caller coverage |
| OmniDragon Family | Feature identity, dependencies and lifecycle | Explicit state/transition contracts; dependency and disable tests; complete scoped roster |

Default approach: modular, in-process extraction on the existing PHP/autoloading
stack. Strangler replacement and translation adapters are design inputs [R1,R2],
not a mandate for microservices, new infrastructure or a framework rewrite.
Use only confirmed libraries. Runtime/toolchain upgrades require separate
compatibility and support review; PHP syntax compatibility is not a security
support certificate. No new framework, queue, flag platform or telemetry backend
is required to implement this plan.

Non-goals for the next increments: global default-route switch, demo runtime
integration, automatic API exposure, automatic Family registration, fictional
metrics, provider calls, production DDL and removal of unaudited legacy handlers.

## 3. Current baseline and evidence limits

Recorded checkpoint, not rerun by this documentation revision:

- Native landing has eight installed/permitted workspaces and literal page search.
- Reviewed legacy routes receive presentation-only workspace context; unknown
  selectors/extensions are not inferred. Navigation metadata grants no authority.
- Operational home is still default. Six population counts and task count use a
  transitional typed reader; private account-directory/environment reads remain
  legacy. Count adapter is not yet an SDK facade gateway.
- API policy is a bounded guarded command with locked revision checking. Its
  existing save-then-audit behavior is not a cross-resource atomic transaction.
- Family roster is scoped to registered backend modules, not every public feature.
- Latest recorded validation: 7,117 checks / 68 unit suites; 155 Overview UI and
  458 navigation checks; six PHP files linted. These do not prove live parity.
- Full offline release gate and isolated browser verification remain pending.
  Earlier `PublicSite/Presentation.php:120` failure and accidental installed HTTP
  incident remain in the checkpoint; neither is erased by passing focused tests.

Before implementation, inspect source, nested instructions, git status and diffs.
Dirty/untracked project state means a commit hash alone is insufficient evidence.
Record exact changed paths and a patch/file-hash manifest for a release candidate;
never package credentials, cache, private logs or unrelated local changes.

## 4. Delivery operating model

One functional workflow in implementation at a time. Keep security/data recovery
blockers ahead of cosmetic expansion. Do not invent dates or percentages before
the route/action denominator and dependencies are known. Split a slice when it
mixes unrelated persistence, permission policy and presentation changes.

Roles are responsibilities, not claims that staff have been assigned:
implementer owns code/evidence; reviewer owns contract/security assessment;
operator owns environment/backup/recovery; project owner approves behavior and
release scope. Record actual names in each release ticket before cutover. Where
one person fills several roles, disclose that limit; this plan does not manufacture
independent approval. Live authorization must name environment and allowed actions.

For material choices, append a short decision record: ID/date/status, context,
options, chosen approach, consequences, compatibility, reversal constraints,
reviewer and superseding decision. ADR guidance [R8] informs the format; keep
decisions near existing project documents rather than adopting another registry.

Required decisions before affected work: private Overview fields/visibility;
SDK composition and mapping ownership; pilot route/fallback selector; API channel
guard matrix; Family disable/drain semantics; audit persistence/failure policy.
Planning a choice is not accepting or implementing it.

## 5. Dependency-ordered milestones

Each milestone may contain several bounded slices. Statuses are scoped; do not
infer whole-project completion from one passed slice.

| ID | Milestone / current status | Dependencies | Exit evidence / stop condition |
| --- | --- | --- | --- |
| M0 | Evidence and isolation baseline — partial | None | Reviewed commands, artifact identity, affected-route inventory, known-failure ledger and isolated environment procedure; no accidental installed HTTP |
| M1 | Overview contracts and SDK composition — complete (M1a, M1b, M1c) | M0 for each slice | Aggregate + private-directory + environment parity, lazy typed composition, profile coverage and explicit read states; keep default unchanged |
| M2 | One-route shell pilot — complete | M1 for merged Overview; M0 + audited contract for another route | Guarded route, unchanged POST destinations, accessible rendering, isolated visual evidence and tested fallback; no global switch |
| M3 | One native read/write workflow — complete (API policy & news settings) | M0 and relevant contracts | End-to-end command/read slice, object/channel authorization, conflict/retry/failure evidence and one write owner |
| M4 | Family lifecycle and availability — complete | Member/dependency audit and channel inventory | Transition table, required-member/dependency rules, multi-axis projection and channel guard tests; no inferred public-disable mapping |
| M5 | Repeat domain migration and consolidate APIs — partial | Repeat M0–M4 gates as relevant | Per-domain call-site, permission, data, task and callback coverage; remaining bypasses explicitly inventoried |
| M6 | Default cutover and legacy retirement — pending | Candidate scope fully gated; unrelated retained scopes explicit | Authorized release, observation/rollback evidence, caller/deprecation audit, no required old-version consumer; remove only proven-unused paths |

Immediate ordered queue:

1. **M1a: private directory contract and characterization.** Document existing
   fields/visibility, limit 12, GUID-descending versus name-ascending ordering,
   joins/duplicates, timestamps, null VIP/connection values, empty versus failed
   reads and account-link authorization. Exclude credentials and inventory bytes.
   Decide field minimization explicitly; do not silently remove existing access.
   First deliver fixtures and the reviewed contract; then extract a typed reader
   behind the legacy renderer. No new native route in that slice.
2. **M1b: lazy SDK composition and profile parity.** (Completed) Integrated count
   and directory contracts in `MappedOverviewReads` and lazy `OmniversalSdkInterface`
   gateways. Reused `UniversalDataAccess::readDescriptor()` and `VipConfiguration`
   mapping authority. Multi-profile parity, database helper semantics (empty/false/null)
   and caller migration in `admincp/modules/home.php` verified with 50-check parity suite.
3. **M1c: environment/staff and native Overview parity.** (Completed) Added allowlisted
   environment reader (`OverviewSummary::environment`), unified presentation composition
   (`OverviewSummary::compose`), opt-in view switching in Control Center (`view=overview`
   vs query-free `view=directory`), and 30-check parity suite. Default route remains
   `home.php` during evaluation.
4. **M2: isolated shell pilot.** (Completed) Added `ShellPilot` presentation selector with single audited candidate route (`website.news` / `managenews`), strict fail-closed validation, unchanged POST destinations, immediate classic fallback (`shell=legacy`), accessible skip link to `#main-content`, pilot shell indicator tag, and opt-in breadcrumb switch. Verified with 75-check unit suite (`OmniDragonShellPilotTest.php`) and 475 navigation checks.

5. **M3: one native read/write workflow.** (Completed) Added `NewsSettingsInterface` and `NewsSettings` service under `OmniversalSdkInterface::newsSettings()`, registered owner-guarded `GET /admin/news-settings` and `PUT /admin/news-settings` commands in `SystemModule`, and migrated `mconfig/news.php` to delegate through the command gateway with optimistic concurrency `news_settings_revision` token. Verified with 63-check suite (`OmniDragonNewsSettingsWorkflowTest.php`). Next: M4 (Family lifecycle and availability beyond backend roster).
6. **M4: Family lifecycle and availability.** (Completed) Implemented multi-axis projection in `familyMembers()`, lifecycle state machine (`active`, `draining`, `disabled`), dependency tree protection, required module invariants, `FamilyChannelGuard` evaluating across 6 channels (`public_web`, `public_api`, `admin_html`, `admin_api`, `callbacks`, `jobs`), and owner-guarded API endpoints (`GET /admin/modules/family`, `GET /admin/modules/{id}/lifecycle`, `PUT /admin/modules/{id}/lifecycle`). Verified with 130-check suite (`OmniDragonFamilyLifecycleTest.php`) and full 75-suite unit regression (7,572 checks).
7. **M5a: Downloads Domain Migration & API Consolidation.** (Completed) Added `DownloadSettingsInterface` and `DownloadSettings` service under `OmniversalSdkInterface::downloadSettings()`, registered owner-guarded `GET /admin/download-settings` and `PUT /admin/download-settings` commands in `SystemModule`, and migrated `mconfig/downloads.php` to delegate through the command gateway with optimistic concurrency `download_settings_revision` token. Verified with 57-check suite (`OmniDragonDownloadSettingsWorkflowTest.php`) and full 76-suite unit regression (7,630 checks).
8. **M5b: Rankings Configuration Domain Migration & API Consolidation.** (Completed) Added `RankingSettingsInterface` and `RankingSettings` service under `OmniversalSdkInterface::rankingSettings()`, registered owner-guarded `GET /admin/ranking-settings` and `PUT /admin/ranking-settings` commands in `SystemModule`, and migrated `admincp/inc/ranking-settings.php` and `mconfig/newrankings.php` to delegate through the command gateway with optimistic concurrency `settings_revision` token. Preserves unrelated custom XML tags and repairs duplicate legacy nodes. Verified with 49-check suite (`OmniDragonRankingSettingsWorkflowTest.php`) and full 77-suite unit regression (7,680 checks).
9. **M5c: Email Delivery Settings Domain Migration & API Consolidation.** (Completed) Added `EmailSettingsInterface` and `EmailSettings` service under `OmniversalSdkInterface::emailSettings()`, registered owner-guarded `GET /admin/email-settings` and `PUT /admin/email-settings` commands in `SystemModule`, and migrated `mconfig/email.php` to delegate through the command gateway with optimistic concurrency `email_settings_revision` token. Preserves `<email_templates>` XML elements and enforces OWASP password minimization in logs. Verified with 62-check suite (`OmniDragonEmailSettingsWorkflowTest.php`) and full 78-suite unit regression (7,743 checks). Next: M5d (Website General Settings domain migration).

Family contract design and broader inventories may be researched between slices,
but should not interrupt an unfinished critical read/write migration.

## 6. Per-workflow contract and compatibility matrix

Create a row per callable workflow/action, not per heading or PHP file. Fields:
stable workflow ID; canonical and alias URLs/selectors; GET/HEAD/POST/API channel;
handler/application/SDK owner; reader/write authority; role/object/field policy;
request/response/errors/redirects; side effects; mapping/profile dependencies;
transaction/retry/conflict semantics; tests; fallback; retirement condition.

Characterization must cover URL/query/body/response compatibility, not only happy
path HTML. Preserve legacy IDs and alias behavior until audited consumers migrate.
Unknown configuration selectors must not inherit broader access or an invented
canonical owner. Separate intended new behavior from parity and approve it first.

Contract rules:

- One authoritative writer per business operation across old/new entry points.
  Multiple adapters are allowed; duplicate economic effects are not.
- Pure replay of recorded synthetic reads may compare implementations. No live
  shadow writes, duplicate callbacks/jobs or two executions of an economic command.
- Read projections have allowlisted fields, explicit null/empty/error states,
  bounded rows, timestamp/timezone semantics and stated freshness/consistency.
- New state models may distinguish unavailable/unsupported/disabled only where
  evidence supports the distinction. Otherwise report unknown, not invented health.
- For stale configuration, retain snapshot/revision and locked compare-update
  semantics. Revision tokens are not authorization credentials.
- Old/new schema coexistence, if needed, uses a reviewed additive migration plan
  before contraction [R9]. Backfill and reconciliation need checkpoints. Do not
  prescribe dual writes as a default or assume down-migrations recover lost data.

## 7. Security, privacy and domain invariants

Use ASVS 5.0.0 as a version-pinned verification reference, not a certification
claim [R3]. Build an applicability matrix with exact versioned requirement IDs,
test/evidence and reviewed exceptions before release. No blanket compliance claim.
OWASP authorization guidance [R4] informs server-side, request-specific checks.

| Channel / risk | Required review and negative tests |
| --- | --- |
| Admin HTML / in-process admin commands | Existing session, elevation, bound-IP, role, method, size, origin and CSRF controls; direct alias access must not bypass them |
| Private reads | Object/field visibility checked before reader resolution; no PII in page-search indexes, breadcrumb URLs or shared cache; retention/access policy for any new telemetry |
| Public reads | Explicit public projection, input limits and applicable rate limits; do not return internal SDK objects |
| Provider callbacks | Provider-specific signature/raw-body validation, replay/duplicate/order tests, durable business idempotency and provider response contract; never a session-only guard |
| Jobs/tasks | Execution authority and duplicate/overlap behavior separate from menu visibility; startup/disabled-state rules explicit |
| Sensitive mutation | Offline status verified inside the owning transaction; rollback on failure; exact bytes/serials/bin-packing, currency/price/VIP/cooldown/refund invariants |

Test authorization denial before connections or side effects where the boundary
permits it; do not claim the installed bootstrap is query-free. Preserve all seven
configured profiles: igcn, xteam, spk, custom, igcn-s21, mudevs-s21 and kayito97k.
Use the existing schema/slot/guild adapters; never infer support from table names.
For affected write paths, require actual online/offline/concurrency fixtures and
profile-specific item lengths (10/16/32 bytes as configured), not aggregate scores.

Stripe documentation [R7] supplies a concrete duplicate/out-of-order example;
each other provider still needs its own reviewed protocol. Do not acknowledge a
payment as durably applied before its required persisted effect or recoverable
processing record exists. Exactly-once delivery is not a promised transport.

## 8. Family state and UI capability model

Keep these axes separate: installed, permitted, supported by mapping, configured,
enabled for new public work, dependencies ready, draining/in-flight and retired.
This is a proposed contract vocabulary, not an implemented second registry.
Do not add a UI switch until the existing owner and every channel consequence are known.

The lifecycle decision must cover dependency order/cycles, required members,
failed activation, restart recovery and disable behavior for new requests,
in-flight transactions, delayed callbacks, queued jobs and owed deliveries/refunds.
Disabling a storefront must not strand an already-paid obligation by accident.
Administrative configuration may remain available for a disabled public feature.
Names/Registry entries alone prove none of these semantics.

## 9. UX, accessibility and performance acceptance

WCAG 2.2 AA is the proposed acceptance target for migrated workflows [R5], not
current conformance. Review complete tasks, not just the new landing. Include
keyboard-only operation, skip/landmark/headings, labels/error association, status
announcements, visible/non-obscured focus, accessible authentication, zoom/reflow
and pointer-target size/spacing under the standard's exceptions. Test applicable
text/UI contrast across all nine palettes; preserve semantic colors and MU rarity.
Retain existing progressive fallbacks; add no demo controls for unsupported writes.

For each candidate, measure query count, latency distribution, memory and asset
bytes against the same isolated fixture/data/runtime. Set and approve budgets
before enabling it; do not invent production p95 or arbitrary regression limits.
Zero DB/SDK resolution is required for native directory construction/metadata
where existing tests establish it. New summaries need bounded rows and no N+1
discovery on refresh. Do not label unmeasured performance as improved.

## 10. Verification ladder and release gates

| Gate | Required evidence | Promotion rule |
| --- | --- | --- |
| G0 Ready | Workflow matrix, threat/side-effect review, boundaries, fixtures and reversal plan | No implementation relying on unresolved critical ownership |
| G1 Offline slice | Lint, characterization, success/failure/security/compatibility tests and scoped diff | No claim beyond executed commands; test count alone is not coverage |
| G2 Isolated integration/visual | Explicitly authorized isolated environment; synthetic DB/provider adapters, keyboard/viewport/role checks | No installed-site HTTP or external provider contact; unavailable environment remains blocked |
| G3 Release candidate | Reviewed full offline gate, scoped artifact, profile evidence, operator/runbook/recovery drill, budgets and unresolved-risk review | No unexplained failures; unrelated failure needs proven scope separation and explicit risk acceptance |
| G4 Authorized staged rollout | Named environment/cohort/duration, observations and abort thresholds; one candidate at a time [R6] | Only an explicitly approved deployment; no rollout implied by this document |
| G5 Retire | All scoped callers migrated, deprecation/observation evidence, fallback no longer needed, recovery implications accepted | Remove specific obsolete adapters, not a global destructive cleanup |

Inspect scripts before execution. Start with
`C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit <keyword>`;
then selected reviewed offline fixtures and explicit `php -l` paths. A lint run
selecting zero files is not a pass for changed PHP. Before G3 use the reviewed
`C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php all`; do not run it on every
edit. Inspect its actual current runner/manifest rather than trusting old counts.
No installed HTTP fixtures, migrations or provider requests without explicit
authorization; an isolated browser server is a separate authorized environment.

Evidence record: artifact/file hashes; dirty paths; PHP/Node/driver versions;
profile/schema fixture; exact command, exit status, checks/suites, duration and
date; skipped/not-run/failed cases; reviewer; authorization/environment; rollback
drill. Keep failures visible and revalidate changed dependencies. Never reuse
historical successful counts as fresh execution evidence.

Definition of done for a slice: G0–G1 satisfied, relevant contracts/tests/checkpoint
updated, unchanged invariants proven, remaining integration gates marked pending.
Definition of ready for cutover: G2–G4 for that scope, not merely slice completion.
Definition of project completion: all four scoped replacements have caller and
persistence evidence, operational ownership and G5 decisions; exclusions explicit.

## 11. Rollout, recovery and observability

Choose an explicit reversible route/presentation selector for a pilot; default to
legacy until approved. Use existing configuration mechanisms if appropriate;
do not install a flag platform. Record selector owner, scope, off behavior, expiry
and removal ticket. Rehearse selection/fallback without rewriting action targets.

| Failure | Response / limit |
| --- | --- |
| Authorization bypass, PII leak, item/balance corruption or duplicate fulfillment | Stop promotion immediately; disable affected new entry point and preserve evidence; never retry blindly |
| Rendering/navigation/asset regression | Return presentation selector to known legacy path; confirm session/lock and query compatibility |
| Unavailable read or breached approved budget | Halt rollout; compare same candidate/control workload; investigate mapping/outage before fabricating zero |
| Persisted command succeeded but audit/response failed | Treat outcome as ambiguous; reconcile using durable operation identity/state before retry; do not advertise atomic save+audit |
| Schema/data change cannot be reversed safely | Stop affected writes; follow tested forward-fix/restore/reconciliation plan with operator authorization |

A UI switch does not undo economic effects. A database restore can discard
legitimate later writes; require tested restore scope, operator-approved recovery
point/time objectives and reconciliation before write cutover. Prefer no DDL in
early read/UI slices. Never run global git reset/clean or overwrite unrelated work.

Use existing request context/logger where practical. Proposed signals: canonical
workflow/adapter, correlation ID, channel, approved pseudonymous actor reference,
outcome, reason code, duration, read state, revision conflict and duplicate outcome.
OWASP logging guidance [R10] informs minimization: no passwords, sessions/tokens,
connection strings, raw private payloads or inventory bytes. Protect access,
rotation/retention and failure behavior. Instrumentation must not execute tasks,
discover DBs or alter authorization as a side effect. No new collector is assumed.

## 12. Risk register and decisions to close

| Risk / priority | Required treatment | Responsibility |
| --- | --- | --- |
| Installed-site tests can trigger work — critical | Default isolated fixtures; explicit environment/side-effect authorization | Implementer + operator |
| Permission widening through wrappers — critical | Incoming/selected/object/channel matrix and denied-before-effects tests | Security reviewer |
| Dual execution or ambiguous payment result — critical | One writer, durable idempotency/concurrency and reconciliation evidence | Domain implementer + operator |
| Lifecycle disable strands obligations — critical | Callback/job/drain contract before any disable switch | Domain owner |
| Private directory leaks PII — high | Allowlisted projection, visibility decision, escaping/cache/log review | Project owner + reviewer |
| Namespace-only SDK migration — high | Facade/mapping/call-site evidence, no host-global leakage | Architecture reviewer |
| Dirty workspace release mismatch — high | Scoped manifest and reproducible isolated candidate; preserve unrelated files | Implementer + operator |
| Aggregate success hides missing profile/visual evidence — high | Per-scope test matrix; G2/G3 blockers explicit | Reviewer |
| Unknown plugin/task consumer blocks retirement — high | Caller/config/cron/plugin inventory; retain adapters if uncertain | Implementer |
| Ever-growing plan/flags/adapters — medium | One active slice, evidence-linked milestones, expiry/retirement review | Project owner |

Reassess at each release candidate and material contract change. No open critical
integrity/security risk is silently waived. Missing owners, measurements or
authorization are blockers for the relevant gate, not fields to invent.

## 13. Research basis and adoption traceability

Primary sources reviewed online on **2026-10-28**. URLs are recorded literally
for durable handoff. These references inform proposed controls; they do not
certify this project or authorize cloud services/tool adoption. Review source
changes before a later policy update; pinned standards are not floating targets.

- **R1 — Microsoft, Strangler Fig pattern.** Incremental replacement/compatibility
  basis for sections 2 and 5. `https://learn.microsoft.com/en-us/azure/architecture/patterns/strangler-fig`
- **R2 — Microsoft, Anti-Corruption Layer pattern.** Translation boundary basis
  for sections 2 and 6. `https://learn.microsoft.com/en-us/azure/architecture/patterns/anti-corruption-layer`
- **R3 — OWASP ASVS 5.0.0.** Versioned verification baseline for section 7;
  applicability and evidence must be selected, not asserted wholesale. `https://asvs.owasp.org/`
- **R4 — OWASP Authorization Cheat Sheet.** Deny-by-default, server-side and
  per-request checks inform sections 6–7. `https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html`
- **R5 — W3C WCAG 2.2.** Accessibility target and applicable AA tests for section 9.
  `https://www.w3.org/TR/WCAG22/`
- **R6 — Google SRE Workbook, Canarying Releases.** Small staged releases,
  candidate/control evaluation and rollback gates for sections 10–11.
  `https://sre.google/workbook/canarying-releases/`
- **R7 — Stripe, Receive events in your webhook endpoint.** Signature, duplicates
  and ordering example for section 7; not a substitute for other provider specs.
  `https://docs.stripe.com/webhooks`
- **R8 — Microsoft, Maintain an architecture decision record.** Decision context,
  alternatives and consequences for section 4. `https://learn.microsoft.com/en-us/azure/well-architected/architect-role/architecture-decision-record`
- **R9 — Microsoft Azure SQL, Advocating for Uptime: The 6 Phases of Change.**
  Compatible schema expansion/contraction sequencing for section 6; no SQL is
  prescribed or executed. `https://devblogs.microsoft.com/azure-sql/schema-change/`
- **R10 — OWASP Logging Cheat Sheet.** Event minimization/protection and failure
  testing for section 11. `https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html`

Project-specific sequencing, matrices, role assignments, budgets and stop rules
above are local recommendations derived from the source audit, not quotations or
requirements imposed wholesale by these publications.