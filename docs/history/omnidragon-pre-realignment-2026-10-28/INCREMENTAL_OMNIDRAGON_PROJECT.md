# Incremental OmniDragon Project

Canonical project name: **Incremental OmniDragon Project**.
Last saved: **2026-10-28**.
Status: active, incremental migration; all four architecture replacements remain partial.

## Start here / AI handoff

When asked to continue the Incremental OmniDragon Project, read this checkpoint,
`C:\xampp\htdocs\AGENTS.md`, and the authoritative architecture contract at
`C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md` before editing. Inspect git status
and current diffs: this workspace has extensive pre-existing local changes.
This checkpoint records progress, not a claim that changes are committed.

Current delivery sequencing and acceptance gates:
`C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`.
Read it after the architecture contract. Its section 5 is the current ordered
queue; older next-step paragraphs below are historical increment records, not
competing plans. Architecture ownership and workspace safety remain authoritative.

The project name identifies the overall migration, not a new SDK service,
namespace, endpoint, component rename or competing architecture. "OmniSDK" is
shorthand for the existing **Omniversal SDK**.

## Four-part scope

### Continuation: M5c Email delivery domain migration & API consolidation (2026-10-28)

- Created `C:\xampp\htdocs\includes\backend\src\Omniversal\EmailSettingsInterface.php` and `EmailSettings.php`, exposed via lazy `OmniversalSdkInterface::emailSettings()`. Provides typed allowlisted snapshot projection (`active`, `send_from`, `send_name`, `smtp_active`, `smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass_configured`, and 64-character sha256 `revision` conflict token) with credential protection (raw password never leaks in snapshots).
- Enforces single write ownership under file lock with optimistic compare-and-swap concurrency checking (`Repository::assertRevision`), domain validation (port bounds 1-65535, sender email format), preservation of `<email_templates>` child nodes and custom XML elements, credential lifecycle handling (preserving saved password when empty string supplied, updating when provided, clearing when flagged), durable atomic file replacement with copy+unlink fallback for Windows handle contention, cache invalidation (`$config->forget('email')`), and audit logging via `Logger::audit('email.settings', ...)` enforcing OWASP password minimization (passwords are never logged). Stale concurrent submissions fail closed with 422 `DomainException` rather than corrupting settings.
- Registered owner-only versioned API commands in `SystemModule.php`: `GET /admin/email-settings` (read snapshot) and `PUT /admin/email-settings` (atomic replace with schema and elevation guards).
- Migrated legacy configuration caller `admincp/modules/mconfig/email.php` to render from the typed snapshot with the hidden `email_settings_revision` token, and updated `saveChanges()` to delegate through the registered PUT command in-process via `backend()->omniversalSdk()->commands()->dispatch(...)`, with graceful fallback for minimal offline test fixtures.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonEmailSettingsWorkflowTest.php`: 62 checks covering lazy SDK gateway memoization, allowlisted snapshot projection without credential leaks, anonymous/moderator/expired-elevation/IP-mismatch access denials (401/403), CSRF validation (419), domain bounds rejection (422), stale revision conflict detection (422), password preservation and explicit update/clear lifecycle, template XML preservation, audit trail password minimization, simulated concurrent race conditions (Admin A succeeds, Admin B rejected), and legacy caller delegation.
- Validation: **7,743 checks / 78 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **1,271 checks / 16 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. `dev/fast.php changed` passed **13 targeted suites (809 checks)**. Scoped diff whitespace check (`git -c core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol diff --check`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M5b Rankings configuration domain migration & API consolidation (2026-10-28)

- Created `C:\xampp\htdocs\includes\backend\src\Omniversal\RankingSettingsInterface.php` and `RankingSettings.php`, exposed via lazy `OmniversalSdkInterface::rankingSettings()`. Provides typed allowlisted snapshot projection (`active`, `default_ranking`, and 64-character sha256 `revision` conflict token computed over file contents).
- Enforces single write ownership under file lock with optimistic compare-and-swap concurrency checking (`hash_equals`), domain validation (slug format, available choices validation), preservation of custom/unrelated XML nodes (`<extension>`, etc.), repair of duplicate legacy XML elements, durable atomic file replacement with copy+unlink fallback for Windows handle contention, cache invalidation (`$config->forget('newrankings')`), and audit logging via `Logger::audit('rankings.settings', ...)`. Stale concurrent submissions fail closed with 422 `DomainException` rather than corrupting settings.
- Registered owner-only versioned API commands in `SystemModule.php`: `GET /admin/ranking-settings` (read snapshot) and `PUT /admin/ranking-settings` (atomic replace with schema and elevation guards).
- Migrated legacy configuration caller `admincp/modules/mconfig/newrankings.php` to render from the typed snapshot, and updated `admincp/inc/ranking-settings.php` (`admincp_save_ranking_settings`) to delegate through the registered PUT command in-process via `backend()->omniversalSdk()->commands()->dispatch(...)`, with graceful fallback for minimal offline test fixtures.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonRankingSettingsWorkflowTest.php`: 49 checks covering lazy SDK gateway memoization, allowlisted snapshot projection, anonymous/moderator/expired-elevation/IP-mismatch access denials (401/403), CSRF validation (419), domain bounds rejection (422), stale revision conflict detection (422), custom XML node preservation, duplicate node repair, atomic file mutation, audit trail recording, simulated concurrent race conditions (Admin A succeeds, Admin B rejected), and legacy caller delegation.
- Validation: **7,680 checks / 77 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **1,209 checks / 15 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. Rankings fixtures passed **96 checks** (`dev/tests/ranking-default-settings.php` and `dev/tests/ranking-visibility-controller.php`). `dev/fast.php changed` passed **13 targeted suites (809 checks)**. Scoped diff whitespace check (`git -c core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol diff --check`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M5a Downloads domain migration & API consolidation (2026-10-28)

- Created `C:\xampp\htdocs\includes\backend\src\Omniversal\DownloadSettingsInterface.php` and `DownloadSettings.php`, exposed via lazy `OmniversalSdkInterface::downloadSettings()`. Provides typed allowlisted snapshot projection (`active`, `show_client_downloads`, `show_patch_downloads`, `show_tool_downloads`, `show_apk_downloads`, and 64-character sha256 `revision` conflict token).
- Enforces single write ownership under file lock with optimistic compare-and-swap concurrency checking (`Repository::assertRevision`), domain validation (boolean types, required fields), durable atomic file replacement with copy+unlink fallback for Windows handle contention, cache invalidation (`$config->forget('downloads')`), and audit logging via `Logger::audit('downloads.settings', ...)`. Stale concurrent submissions fail closed with 422 `DomainException` rather than silently corrupting settings.
- Registered owner-only versioned API commands in `SystemModule.php`: `GET /admin/download-settings` (read snapshot) and `PUT /admin/download-settings` (atomic replace with schema and elevation guards).
- Migrated legacy configuration caller `admincp/modules/mconfig/downloads.php` to render from the typed snapshot, include the hidden `download_settings_revision` token, and delegate `saveChanges()` through the registered PUT command in-process (or transitional SDK instance). Form re-renders fresh values upon conflict without lost updates.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDownloadSettingsWorkflowTest.php`: 57 checks covering lazy SDK gateway memoization, allowlisted snapshot projection, anonymous/moderator/expired-elevation/IP-mismatch access denials (401/403), CSRF validation (419), domain bounds rejection (422), stale revision conflict detection (422), atomic file mutation, audit trail recording, simulated concurrent race conditions (Admin A succeeds, Admin B rejected), and legacy caller delegation.
- Validation: **7,630 checks / 76 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **1,160 checks / 14 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. Overview UI and unit suites passed **189 UI checks** and **327 unit checks**. `dev/fast.php changed` passed **13 targeted suites (809 checks)**. Scoped diff whitespace check (`git -c core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol diff --check`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M4 Family lifecycle & multi-axis availability model (2026-10-28)

- Created `C:\xampp\htdocs\includes\backend\src\Modules\FamilyChannelGuard.php` enforcing channel-specific execution policies across 6 distinct channels: `public_web`, `public_api`, `admin_html`, `admin_api`, `callbacks`, and `jobs`. Administrative configuration and inspection remain available across all states (`active`, `draining`, `disabled`). Callbacks and background jobs execute during active and draining states to finish delivery obligations, with reconciliation options preserved even if disabled to prevent stranding economic obligations.
- Updated `C:\xampp\htdocs\includes\backend\defaults.php` and `C:\xampp\htdocs\includes\backend\src\Modules\Registry.php` with:
  - Multi-state lifecycle vocabulary: `['active', 'draining', 'disabled']`.
  - `lifecycleState(string $id): string`: reports typed lifecycle state, guaranteeing required modules always report `'active'`.
  - `enabled(string $id): bool`: returns true strictly when `lifecycleState === 'active'`.
  - Multi-axis projection in `familyMembers()`: exposes `id`, `name`, `role`, `required`, `enabled`, `registered`, `depends`, `lifecycle_state`, `dependencies_ready`, and per-channel availability matrix (`public`, `admin`, `callbacks`, `jobs`) with field minimization.
  - Authoritative lifecycle transition engine: `transition(string $id, string $targetState, string $actor, bool $force = false): array`. Enforces valid state transitions (`active` -> `draining` -> `disabled`, `disabled` -> `active`, rejecting illegal `disabled` -> `draining`), required module protection (cannot drain or disable required modules like `system` or `core`), dependency hierarchy protection (cannot disable parent while child is active; cannot activate child while dependency is disabled or draining), durable configuration persistence under atomic `config()->update('backend', ...)`, and audit logging (`modules.transition` alongside backward-compatible `modules.toggle`).
- Registered owner-guarded versioned API command routes in `SystemModule.php`:
  - `GET /admin/modules/family`: returns `members` array containing all modules projected via `familyMembers()`.
  - `GET /admin/modules/{id}/lifecycle`: returns individual module lifecycle status (`{id, lifecycle_state, enabled}`).
  - `PUT /admin/modules/{id}/lifecycle`: transitions module lifecycle state with actor audit logging, session elevation, bound-IP, and CSRF protection.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonFamilyLifecycleTest.php`: 130 checks covering lazy/read-only projection, field minimization, lifecycle state transition rules, idempotent no-ops, required module invariants, dependency tree and cascading guards, `FamilyChannelGuard` evaluation and exception throwing across all 6 channels, API route authorization (anonymous/moderator/CSRF denials), and audit logging.
- Validation: **7,572 checks / 75 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **1,103 checks / 13 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. Overview UI and unit suites passed **189 UI checks** and **327 unit checks**. `dev/fast.php changed` passed **13 targeted suites (809 checks)**. Scoped diff whitespace check (`git -c core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol diff --check`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M3 native read/write workflow & optimistic concurrency (2026-10-28)

- Added `C:\xampp\htdocs\includes\backend\src\Omniversal\NewsSettingsInterface.php` and `NewsSettings.php`, exposed via lazy `OmniversalSdkInterface::newsSettings()`. Provides typed allowlisted snapshot projection (`active`, `news_expanded`, `news_list_limit`, `news_short`, `news_short_char_limit`, and 64-character sha256 `revision` conflict token).
- Enforces single write ownership under file lock with optimistic compare-and-swap concurrency checking (`Repository::assertRevision`), domain validation (limits, bounds, types), durable atomic file replacement with copy+unlink fallback for Windows handle contention, cache invalidation (`$config->forget('news')`), and audit logging via `Logger::audit('news.settings', ...)`. Stale concurrent submissions fail closed with 422 `DomainException` rather than corrupting settings.
- Registered owner-only versioned API commands in `SystemModule.php`: `GET /admin/news-settings` (read snapshot) and `PUT /admin/news-settings` (atomic replace with schema and elevation guards).
- Migrated legacy configuration caller `admincp/modules/mconfig/news.php` to render from the typed snapshot, include the hidden `news_settings_revision` token, and delegate `saveChanges()` through the registered PUT command in-process (or transitional SDK instance). Form re-renders fresh values upon conflict without lost updates.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonNewsSettingsWorkflowTest.php`: 63 checks covering lazy SDK gateway memoization, allowlisted snapshot projection, anonymous/moderator/expired-elevation/IP-mismatch access denials (401/403), CSRF validation (419), domain bounds rejection (422), stale revision conflict detection (422), atomic file mutation, audit trail recording, simulated concurrent race conditions (Admin A succeeds, Admin B rejected), and legacy caller delegation.
- Validation: **7,442 checks / 74 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **973 checks / 12 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. Overview UI and unit suites passed **189 UI checks** and **327 unit checks**. Git diff whitespace check with `core.whitespace=cr-at-eol` and PHP lint (`php -l`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M2 one-route shell pilot on audited route (2026-10-28)

- Added `C:\xampp\htdocs\includes\backend\src\ControlCenter\ShellPilot.php` to govern the presentation boundary for the native shell pilot. Enforces strict fail-closed opt-in (`shell=control_center`, `shell=od`, `shell=pilot` or session `od_shell_pilot`), explicit immediate fallback to classic layout (`shell=legacy`), and restricts shell pilot eligibility strictly to the audited candidate route `website.news` (`managenews`). Unaudited routes never activate the pilot shell (no global switch).
- Enhanced `C:\xampp\htdocs\admincp\inc\control-center-navigation.php` to resolve active workspace and page context for non-landing modules via `WorkspaceCatalog::active()`. Renders the owning workspace group open (`<details open><summary>Website</summary>`), marks the canonical news page with `aria-current="page"`, displays eyebrow and title, includes `<span class="od-pilot-tag">Pilot shell</span>` indicator, provides an immediate `<a class="od-fallback-link">Classic view</a>` escape hatch, and points the accessible skip link to `#main-content`.
- Wired `ShellPilot` in `admincp/index.php` (body class `ShellPilot::bodyClass(...)` and main container `id="main-content" tabindex="-1"`), `admincp/inc/stylesheets.php` (scoped `control-center-shell.css` inclusion), and `admincp/inc/navigation.php` (delegation to native navigation when active, and non-intrusive opt-in link in breadcrumb).
- Action forms and POST destinations (`admincp/?module=managenews`) are completely unchanged; deleting articles, managing translations, and caching remain guarded by host session, elevation, bound-IP, and CSRF tokens without query rewriting.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonShellPilotTest.php`: 75 checks covering pilot route filtering, opt-in/fallback invariants, unaudited route fail-closed isolation (no global switch), body class generation, action form targets and payload preservation, dispatch security gates (elevation, IP binding, CSRF), and installed asset checks.
- Expanded `C:\xampp\htdocs\dev\tests\admin-navigation.php` with 17 new assertions (475 total checks) verifying default legacy rendering, opt-in sidebar presentation, topbar pilot tags and fallback links, skip links, role-filtered workspaces for moderators vs owners, and fail-closed isolation.
- Validation: **7,378 checks / 73 unit suites passed** via `dev/fast.php unit`. Targeted OmniDragon suites passed **910 checks / 11 unit suites**. `dev/tests/admin-navigation.php` passed **475 navigation checks**. Overview suites passed **189 UI checks** and **327 unit checks**. Scoped diff whitespace check (`git -c core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol diff --check`) passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or destructive git commands. Default routes remain unchanged during evaluation.

### Continuation: M1c native Overview parity & environment reader (2026-10-28)

- Added `OverviewSummary::environment()` to supply allowlisted system details (`webengine_version`,
  `php_version`, `operating_system`, `plugins_enabled`, `install_folder`, `administrators`, `snapshot`)
  behind existing `home` GET staff authorization. Credentials and private diagnostics fail closed.
- Added `OverviewSummary::compose()` unifying counts, directory rows, environment data, role-filtered
  shortcuts (`players`, `addnews`, `supporttickets`, `cronmanager`), and account inspection authority
  (`accountinfo`). Separate-query collection time is explicitly documented as non-atomic.
- Extended `WorkspaceCatalog::selection()` and `ControlCenter::dispatch()` to support opt-in view
  selection via `?module=control_center&view=overview` alongside the default directory (`view=directory`).
  The operational overview lazily resolves the SDK gateway, while default directory access remains
  100% query-free. `admincp/` default route remains `home.php` during evaluation.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewParityTest.php`:
  30 checks covering environment security, role denial before factory resolution, shortcut role filtering,
  lazy SDK resolution for overview vs zero SDK resolution for directory, invalid parameter handling (400),
  and native rendering parity across all cards and panels.
- Updated the Overview read contract and delivery plan. M1 (Overview contracts and SDK composition)
  is now complete across M1a, M1b, and M1c. Next milestone: **M2 isolated shell pilot on an audited route**,
  testing fallback, assets, keyboard/focus/zoom accessibility, query preservation, and POST destinations.
- Validation: **7,303 checks / 72 unit suites** passed via `dev/fast.php unit`.
  Targeted runs passed **835 OmniDragon checks / 10 unit suites**, **189 Overview UI checks** in
  `overview-downloads-ui.php`, and **13 targeted suites (809 checks)** via `dev/fast.php changed`.
  Syntax lint (`php -l`) and tracked diff whitespace checks (`git -c core.whitespace=cr-at-eol diff --check`)
  passed with 0 errors across all touched files.
- Invariants preserved: no live SQL Server queries, HTTP calls, payment/SMTP interactions, or
  configuration writes occurred. All unrelated working copy files remain preserved.

### Continuation: M1b caller migration and profile parity (2026-10-28)

- Migrated `admincp/modules/home.php` to delegate to `backend()->omniversalSdk()->overviewCounts()`
  and `backend()->omniversalSdk()->overviewDirectory()`, falling back safely to transitional
  adapters if `backend()` is not booted or throws. When the SDK delivers directory results,
  capability evidence (`$vipSupported`, `$hasGuid`, `$hasConnection`) syncs from typed result
  metadata (`order === 'guid_desc'`, `vip === 'available'`).
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewProfileParityTest.php`:
  50 checks covering multi-profile parity across classic GUID-less profiles (Kayito97k, DarksTeam 97d)
  and contemporary GUID profiles (MuDevS21, modern S6/SPK/IGCN), helper semantics (empty array vs
  null vs false vs outage), VIP XML/JSON configuration precedence (`vip.json` > `vipshop.xml`),
  qualification across 1/2/3 database setups, and caller gatekeeper equivalence.
- Updated the Overview read contract. M1b is now complete across foundation, caller migration,
  and profile parity. Next milestone: **M1c environment/staff and native Overview parity**,
  reviewing privacy, time/refresh semantics, role visibility, and composing an opt-in
  Overview summary before any shell rollout.
- Validation: **7,273 checks / 71 unit suites** passed via `dev/fast.php unit`.
  Targeted runs passed **805 OmniDragon checks / 9 unit suites**, **189 Overview UI checks**
  in `overview-downloads-ui.php`, and **12 targeted suites (779 checks)** via `dev/fast.php changed`.
  Direct syntax lint (`php -l`) passed for `admincp/modules/home.php` and the new test.
  Tracked diff whitespace check with `core.whitespace=cr-at-eol` passed with 0 errors.
- No installed HTTP/live SQL/provider calls, installed configuration writes, default-route
  changes, browser verification or commit. Unrelated local changes remain preserved.

### Continuation: M1b mapped SDK gateway foundation (2026-10-28)

- Added lazy typed `overviewCounts()` / `overviewDirectory()` SDK gateways and
  configured them in Kernel using one `MappedOverviewReads` service. Old SDK
  constructor calls and historical aliases remain compatible. Metadata resolves
  no factories; mapped reader construction performs no mapping/config/SQL work.
- Added `UniversalDataAccess::readDescriptor()` to reuse existing resolution and
  qualification authority. Explicit mapping gaps fail closed. VIP uses existing
  repository/VipConfiguration authority; no host globals, parallel registry, new
  route, provider or schema domain was introduced. Task mapping compatibility
  key remains; task execution is never invoked by these reads.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewCompositionTest.php`:
  73 checks for lazy composition, guards before resolution, actual Kernel factories,
  renamed schemas/columns, separate handles, numeric/username VIP owner, missing
  GUID/capability fallback, probe/error states, bounds/privacy inherited through
  the existing directory adapter, zero/invalid counts and database qualification.
- Updated the read contract and fast map. Legacy home intentionally remains on
  its transitional adapters; this is **M1b foundation, not completed caller
  migration/profile parity**. Next: review real helper empty/null semantics,
  configuration precedence, identifier-qualification edge cases and per-profile
  capability evidence; add offline parity fixtures before switching the caller.
- Validation: **7,223 checks / 70 unit suites** passed in the full-gate unit phase.
  Full `dev/fast.php all` then passed 132 backend checks but stopped at the known
  `account-dashboard.php` failure: `PublicSite/Presentation.php:120`,
  `Invalid presentation account action: password`. **Full offline gate remains
  failed; later suites are not claimed passed by that invocation.** No attempt
  was made to repair unrelated public-site behavior. Final scoped runs passed
  **290 Overview/SDK checks / 4 unit suites**, **189 UI checks**, and **439
  Control Center/navigation checks / 2 unit suites**. Explicit six-file PHP lint
  and CRLF-aware tracked diff / direct untracked whitespace reviews passed.
- No installed HTTP/live SQL/provider calls, installed configuration writes,
  default-route changes, browser verification or commit. Unrelated local changes
  remain preserved. The project is still partial; no shell pilot is authorized.

### Continuation: M1a typed directory extraction (2026-10-28)

- Added `C:\xampp\htdocs\includes\backend\src\Omniversal\OverviewDirectoryInterface.php`
  and `LegacyOverviewDirectory.php`: lazy, bounded, seven-field transitional
  projection with explicit read/order/optional evidence and redacted failure state.
- `OverviewSummary::directory()` enforces home GET role policy before resolving
  the reader. Legacy home now consumes prepared rows; existing probes, mappings,
  timestamps, action permission, routes and default rendering remain unchanged.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewDirectoryTest.php`
  and separate account/game-handle coverage in the existing UI fixture. Updated
  the Overview read contract with scope, failure behavior and rollback guidance.
- M1a extraction is implemented; M1b lazy facade/mapping composition remains next.
  This is not native Overview parity, global SDK isolation or a shell pilot.
  Environment/staff review, full release gate and authorized browser checks remain
  pending. No live HTTP/SQL/provider/configuration actions or commit are claimed.
- Validation: all **7,148 checks / 69 unit suites** passed via `dev/fast.php unit`;
  targeted Overview passed **174 unit checks / 2 suites** and **189 UI checks**.
  Explicit syntax lint passed for all six affected PHP files. Scoped whitespace
  review uses Git `core.whitespace=blank-at-eol,blank-at-eof,space-before-tab,cr-at-eol`
  to recognize the existing Windows CRLF endings; no global reformat was applied.
  The full offline release gate was not run; its historical failure remains open.

### Continuation: M1a characterization baseline (2026-10-28)

- Completed the fixture/contract portion of delivery-plan section 5 M1a before
  extraction. Expanded `C:\xampp\htdocs\dev\tests\overview-downloads-ui.php`
  against the actual legacy renderer; documented observed directory semantics in
  `C:\xampp\htdocs\docs\OMNIDRAGON_OVERVIEW_READ_CONTRACT.md`.
- Coverage pins TOP 12 joined-row SQL, GUID/name ordering, joins/collation and
  duplicates, null optional columns, escaped private fields, encoded account
  links and denied action column, nonzero block labels, supported-null VIP,
  unknown positive VIP levels, past expiry, timestamp parsing/future clamping,
  empty reads and exception redaction. Existing false-read tests remain.
- Validation: `C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php test overview`
  passed **143 checks / 1 unit suite** and **187 Overview/downloads/market UI
  checks**. Explicit PHP lint passed for the modified fixture. Synthetic handles
  only: no installed bootstrap, live SQL, HTTP, provider or configuration writes.
- Production code, routes and default home are unchanged. Typed directory
  extraction is **still pending**; M1a is not complete. Next: implement the typed
  reader behind legacy rendering using this baseline, with mapped-owner/connection
  and failure-state unit coverage, then M1b lazy SDK composition. No shell pilot.
- No full offline release gate or browser verification was run in this slice.
  Existing known full-gate failure remains unresolved. Unrelated local changes
  were preserved; no commit is claimed.

| Component | Target responsibility |
| --- | --- |
| Omniversal SDK | Data, databases, schemas, mappings, capabilities and profile-aware persistence |
| OmniDragon Control Center | Entire administration interface replacing AdminCP |
| OmniDragon API | Unified execution boundary replacing separate APIs |
| OmniDragon Family | Registered feature members replacing modules, with explicit lifecycle and dependencies |

Commerce is one domain, not the architecture's central authority. Historical
Backend API filenames, namespaces, service IDs, routes and AdminCP sentinels
remain compatibility identifiers. Branding and navigation do not prove exclusive
SDK ownership. Remaining direct persistence and legacy paths must be migrated.

## Completed progress

1. Established the four-part architecture contract and truthful partial-migration
   metadata through query-free `architecture()['components']`.
2. Named the administration shell OmniDragon Control Center and module
   configuration navigation OmniDragon Family. The actual Family roster still
   covers registered backend modules only, not every legacy feature editor.
3. Integrated Commerce administration through canonical `backend_commerce`,
   reusing guarded controllers/editors and preserving legacy routes.
4. Added SDK-owned API-policy administration:
   - Lazy `OmniversalSdkInterface::apiPolicy()` and typed `ApiPolicyInterface`.
   - File-backed availability, request limits, connection reuse and proxy policy.
   - Owner-only `GET` / `PUT /admin/api-policy` through the existing guard.
   - Native Control Center save delegates through the same command in-process;
     it can re-enable a disabled HTTP API without a live HTTP call.
   - Values and revision originate from one snapshot; revision is checked under
     the configuration lock. Unrelated configuration keys are preserved.
   - Owner, elevation, bound-IP and CSRF checks remain. Existing SDK aliases and
     the `backend.settings` audit label remain compatible.
   - Save-then-audit behavior is unchanged: an audit failure can follow a saved
     policy. Do not describe configuration and logging as one atomic transaction.

5. Added the Control Center foundation:
   - Lazy `Kernel::controlCenter()` service owns ordinary shell page dispatch.
   - Native `?module=control_center` landing and prepared template render a
     curated, role-filtered installed workspace catalog without legacy loader,
     database connections or SDK gateway resolution.
   - Existing role/session/elevation/IP/request/CSRF checks remain. Shell lock
     and unlock still work; landing mutations are rejected.
   - Existing overview remains the default. Legacy controllers delegate with
     unchanged IDs and scope; gallery/bootstrap/security flows remain legacy.
   - Navigation exposes the new landing; native vs legacy coverage is explicit.

## Latest validation checkpoint

### Research-backed delivery-plan refinement (2026-10-28)

Documentation-only revision: added
`C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md` with primary-source
research on incremental replacement/adapters, OWASP verification/authorization/
logging, WCAG 2.2, release canaries, decision records, webhook handling and
compatible schema evolution. References and local adoption decisions are recorded
in the plan; external recommendations are not implementation/compliance evidence.

The plan preserves all four components, existing stack and live-side-effect
restrictions. It defines dependency-ordered milestones, per-workflow contracts,
security/channel matrices, profile/economic invariants, accessibility/performance
acceptance, evidence gates, staged recovery, risk ownership and retirement criteria.
Immediate priority remains private Overview projection characterization, then
lazy SDK composition, native parity and an explicitly authorized isolated pilot.
No default route, runtime behavior, authorization policy or reference-kit files
were changed. No tests/deployments/migrations are claimed by this revision.
Historical test totals below were not rerun for this documentation-only task.

### Operational Overview aggregate read contract (2026-10-28)

Audited legacy home outputs and extracted its six population counts plus the
scheduled-task count into `Omniversal\OverviewCountsInterface` and the transitional
`LegacyOverviewCounts` adapter. Existing qualified tables, account/game/site
connections and SQL predicates are retained. Results contain only fixed IDs,
state and integer/null values; real zero is distinct from unsupported optional
mapping or unavailable reads. Each query failure is isolated without exposing
driver messages. No writes, scheduler execution, connection discovery or cache
are introduced. Legacy page cards now consume prepared counts rather than issue
SQL while rendering. Count-read ordering moves before the account-directory
read; neither old nor new implementation guarantees an atomic snapshot.

`ControlCenter\OverviewSummary` checks existing `home` GET staff policy before
resolving its reader factory. Session/elevation/IP/request enforcement remains
with existing dispatch. Native landing remains query-free; legacy home/default,
private directory, optional probes, shortcuts and system/staff details remain.
The adapter is SDK-owned code but is **not yet an OmniversalSdkInterface gateway**;
SDK facade composition and private projection migration are separate next steps.
Do not mistake this extraction for complete Overview parity or SDK isolation.

Source audit, contract and remaining parity gates:
`C:\xampp\htdocs\docs\OMNIDRAGON_OVERVIEW_READ_CONTRACT.md`.
Existing VIP probe failures still collapse into an absent optional mapping;
the adapter cannot distinguish missing schema from outage without further work.

Validation: **7,117 checks across 68 unit suites passed**; **155 synthetic
Overview/downloads/market UI checks** and **458 offline navigation checks passed**
(613 targeted offline total). All **six edited/added PHP files** passed syntax
lint. Scoped tracked diff whitespace checks passed. An initial new DOM assertion
hit libxml's HTML5-tag warnings; the fixture was corrected to collect/restore
libxml errors locally and reran successfully. No installed HTTP, live database,
provider or migration operations occurred. Full offline gate and explicitly
authorized isolated browser verification remain pending; no commit is claimed.

Next: define and migrate the private account-directory projection with GUID-less
ordering, optional VIP/connection states, escaping and read-failure parity; design
SDK facade composition without host globals. Review environment/staff visibility
and native parity before enabling any merged Overview or broader shell rollout.

### Configuration and Commerce compatibility ownership (2026-10-28)

Extended the source-reviewed presentation resolver for News settings,
Email Delivery, VIP Store, legacy Commerce operations and the rankings-manager
alias. Configuration wrappers check incoming permission, selected-handler
permission, required installed files and prepared destination visibility.
News/Email wrappers remain owner-only. `accountservices&config=commerce_core`
does not take the Commerce wrapper branch and stays unmapped. Unknown/malformed
or unreviewed Account Services selectors no longer inherit generic policy-page
context. Rankings configuration (`rankings` / `newrankings`) remains deliberately
unmapped rather than being confused with the distinct rankings manager.

Legacy handlers, request globals, POST destinations, persistence, transaction
guards, provider behavior and permission policy are unchanged. The new mapping
is presentation metadata only; it does not execute, redirect or authorize routes.
The landing-only sidebar pilot and default legacy home remain unchanged.
Source/action boundaries and exclusions are recorded in
`C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md`.

Validation: **6,974 checks across 67 unit suites passed**; **458 offline navigation
checks** and **14 synthetic Commerce route/authorization checks passed** (472
targeted offline total). All **three edited PHP files** passed direct syntax
lint. Scoped tracked diff whitespace checking passed, and edited files were
reviewed directly. No installed HTTP endpoints, live databases, payment/SMTP
providers or migrations were accessed. Full offline gate, operational summary
parity, broader shell rollout and authorized isolated browser verification remain
pending. No commit is claimed.

Next: define authorized operational Overview read contracts and parity evidence;
review account-policy detail/configuration ownership separately where needed.
Do not treat these route mappings as completion of the full action/dependency
inventory, SDK ownership migration or Family lifecycle implementation.

### Reviewed route ownership and legacy workspace breadcrumbs (2026-10-28)

Continued the same Incremental OmniDragon Project workstream, preserving the
four-part architecture and landing-only sidebar pilot. `WorkspaceCatalog::active()`
now resolves exact permitted catalog URLs and source-reviewed player/News aliases
to canonical task pages. It checks incoming GET permission/installed handlers as
well as prepared destination visibility. Malformed/unknown selectors, missing
handlers, denied routes and unknown extensions receive no context. SDK default
tab matches the existing `omniversal` controller default. Native workspace
selection reuses existing validation.

The existing horizontal shell renders a workspace breadcrumb for mapped routes.
It links back to the native task workspace without copying account/character
names, article IDs or arbitrary query data. No requests, handlers, POST actions,
write permissions, persistence or legacy editor implementations were changed.
This is presentation ownership, not new route execution or Family registration.

Bounded audit and explicit exclusions:
`C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md`.
This is not completion of the full action/dependency inventory: special config
aliases, player service compatibility views, Commerce aliases and extensions
still need review. All-page sidebar cutover and summary parity remain pending.

Validation: **6,932 checks across 67 unit suites**, **448 offline navigation
checks**, **1,331 asset checks** (1,779 targeted offline total) passed. All **four
edited PHP files** passed direct PHP syntax lint; scoped tracked diffs passed
Windows-aware whitespace checking. Tests cover catalog round-trips across roles,
alias access, missing files, query non-mutation and breadcrumb rendering without
installed bootstrap/controller execution. No installed HTTP, live databases,
providers or migrations were accessed. Full offline gate and authorized isolated
browser verification remain pending; no commit is claimed.

Next bounded increments: audit remaining alias/action ownership; define authorized
operational Overview data contracts and parity checks; only then pilot the wider
shell on an audited legacy route. Continue treating Family lifecycle/availability
as a separate contract rather than inferring it from installed navigation.

### Integrated Control Center workstream (2026-10-28)

All UI-kit evaluation, inventory, navigation and staged AdminCP replacement work
belongs to the **Incremental OmniDragon Project**; it is not a separate rewrite.
The four-part architecture contract remains authoritative. The reference kit's
plan is a proposal, not runtime coverage, a second Family registry or permission
authority. No kit runtime, demo database, API, SQL adapter or permission store is
installed by this integration.

Project work ledger:

| Work package | Evidence / current status | Remaining gate |
| --- | --- | --- |
| Architecture and API policy | Four-part contract, SDK policy operations, guarded GET/PUT and revision checking implemented | Other data and command migrations remain partial |
| Controller foundation | Lazy Control Center dispatcher and unchanged legacy adapters implemented | Bootstrap/auth/gallery remain legacy |
| Source inventory | `C:\xampp\htdocs\docs\ADMINCP_TREE.txt`: saved snapshot of 1,229 files, 209 directories and 521 UI entries | Snapshot is not a completed action/owner/dependency audit |
| Phase 1 shell | Eight-workspace native landing with protected lock, role/installed/editor filtering and extension shortcuts | Other routes retain old shell; default remains legacy home |
| Native directory interaction | GET workspace selection, active sidebar/topbar, literal permitted-page search and escaped empty results implemented | Legacy detail routes/aliases and cross-domain search not migrated |
| Operational Overview | Existing summary stays linked | Define authorized current-data contracts and prove parity before merging |
| Family availability | Installed/permitted destination filtering only | Lifecycle semantics, dependencies and disable behavior need separate contracts |
| Wider kit proposal | Kit remains unchanged design reference | Notifications, News extraction and remaining component/workflow phases are not implemented |

Latest increment: `?module=control_center&workspace=commerce` selects the native
Commerce directory. Optional `q` searches only already-authorized catalog pages,
case-insensitively by workspace/page label, stable ID or legacy module ID. Search
does not execute commands, controllers, database reads or configuration writes.
It is not a player search, global command launcher or completeness claim.
Invalid types, control characters, overlong inputs and unavailable workspace IDs
are rejected; templates escape reflected search text. Legacy destinations and
POST bodies/actions are not rewritten. Dispatcher query input is explicit and
optional for backward-compatible callers.

This increment's in-process validation: **6,822 checks / 67 suites passed**.
Targeted offline verification: **441 navigation checks** and **1,331 asset
checks** passed (1,772 total). All **nine edited PHP files** passed direct PHP
syntax lint. The fast lint command with absolute file arguments selected zero
files, so its output was not treated as validation; explicit `php -l` verified
each file instead. Scoped tracked diff checking reports only the preserved
pre-existing `admincp/index.php:63` whitespace. Full offline
gate and isolated authorized browser checks remain pending. No installed HTTP,
database, provider or migration actions were performed in this increment.

Prioritize next: (1) audit aliases/detail routes, actions, owners, permissions and
dependencies; (2) establish operational summary contracts/parity; (3) extend
detail-route selection and pilot the shell on one audited legacy route without
altering persistence/POST behavior; (4) handle lifecycle semantics separately;
(5) run reviewed isolated compatibility/security fixtures and update coverage.
Do not turn the whole shell on solely because the catalog renders successfully.

UI-kit / workspace pilot (2026-10-28):

- Reference kit: `C:\xampp\htdocs\OmniDragon_UI_Kit`. Its architecture plan and
  guides are proposed design inputs; existing four-part contracts still govern.
- Added eight task workspace definitions and canonical page IDs to the existing
  WorkspaceCatalog, preserving installed-file/role/editor filtering and fixed
  legacy module/config/tab destinations.
- Native landing uses a kit-inspired, scoped sidebar/topbar and workspace cards;
  protected lock, identity and owner extension shortcuts remain. Other routes
  retain the existing shell. No kit demo runtime/data/API/SQL adapter is loaded.
- Operational Overview is linked, not merged. All-page shell cutover, global
  search, lifecycle-aware navigation and source-grounded metric composition are
  pending. See `C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_UI_INTEGRATION.md`.
- **6,809 checks across 67 unit suites passed** in the implementation run.
  **2,075 targeted offline checks passed**: navigation (437), assets (1,331),
  extra configuration (44), module workspace (101), Commerce adapter (14),
  backend (132), synthetic backend UI (16). Ten changed PHP files passed lint.
  Scoped Windows-aware diff checking passed excluding the previously recorded
  unrelated whitespace in `admincp/index.php`.
  no installed HTTP/database/provider execution or visual verification occurred.

Control Center foundation increment (2026-10-28):

- **6,584 checks across 66 unit suites passed**, including 49 new Control Center
  checks for native rendering, authorization and adapter success/failure.
- **1,956 targeted offline checks passed**: navigation (430), assets (1,219),
  extra configuration (44), module workspace (101), Commerce adapter (14),
  backend (132), synthetic backend UI (16).
- **11 changed PHP files** passed syntax lint. Scoped git diff checking reports
  existing whitespace on the blank line at `admincp/index.php:63` even with
  Windows CRLF handling; it was left intact to preserve unrelated local changes.
- No installed HTTP endpoints, live databases or providers were accessed for
  this increment. Browser visual verification and the full gate remain pending.

Earlier API-policy checkpoint (retained as history):

- **6,535 checks across 65 unit suites passed**, including the new policy suite.
- **957 targeted offline checks passed**: backend (132), extra configuration (44),
  admin navigation (429), module workspace (101), Commerce API adapter (14),
  server-mode administration (221), synthetic backend UI navigation (16).
- **8 changed PHP files** passed syntax checks; scoped git diff checks passed.
- The full offline gate was not rerun. An earlier reported blocker remains
  `C:\xampp\htdocs\includes\backend\src\PublicSite\Presentation.php:120`:
  `Invalid presentation account action: password`. Investigate separately.
- Browser visual verification remains outstanding. The browser-only module
  workspace JS fixture fails when invoked directly in Node (`document` absent).
- Validation incident: `backend-http.php` was accidentally invoked against the
  installed localhost site. It requested homepage, login and API health, then
  failed a cache-header assertion. Live testing stopped. Do not claim those
  requests had no side effects, or claim the HTTP gate passed. No explicit live
  database migration or provider test was performed.

## Next bounded increments

No unfinished patch was recorded at this save point. Before choosing the next
workflow, verify the actual repository state rather than relying only on this file.

Current queue: section 5 of
`C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`.
The following standing constraints apply to every selected slice:

1. Inventory mapping/configuration sources and introduce typed Omniversal
   operations preserving profiles, revisions, draft/activation and rollback; or
   design Family lifecycle contracts/adapters preserving IDs, dependencies,
   required members, registration order and disable semantics.
   For the Control Center, migrate one legacy administration workflow to a native
   controller/application service behind its dispatcher; do not merely relabel
   catalog entries. Bootstrap/auth/gallery replacement remains a separate step.
2. Migrate one API/admin command at a time with channel-specific authorization.
   Preserve webhook signatures, idempotency, response formats and failure behavior;
   never expose internal SDK services automatically or apply session-only guards
   to provider callbacks.
3. Add isolated success/failure/compatibility tests; use
   `C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit` and selected offline
   fixtures, plus PHP lint and scoped diff review. Inspect test scripts before
   executing them: do not run installed HTTP fixtures without explicit authorization.
4. Preserve account-offline checks inside transactions, item bytes/serials,
   multi-profile compatibility, prices/currencies, refunds and rollback semantics.
5. Update architecture coverage honestly. Retire legacy paths only after call-site
   audit and regression coverage. Keep unrelated presentation/HTTP failures separate.

## Primary files

- Contract: `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`
- Navigation map: `C:\xampp\htdocs\docs\AI_FAST_MAP.md`
- SDK documentation: `C:\xampp\htdocs\docs\OMNIVERSAL_SDK.md`
- SDK contracts/services: `C:\xampp\htdocs\includes\backend\src\Omniversal\`
- Composition: `C:\xampp\htdocs\includes\backend\src\Kernel.php`
- Policy API routes: `C:\xampp\htdocs\includes\backend\src\Modules\SystemModule.php`
- Native Control Center: `C:\xampp\htdocs\admincp\modules\backend.php`
- Policy tests: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonApiPolicyTest.php`
- Control Center service/catalog: `C:\xampp\htdocs\includes\backend\src\ControlCenter\`
- Native template: `C:\xampp\htdocs\admincp\views\control-center.php`
- Compatibility entry: `C:\xampp\htdocs\admincp\modules\control_center.php`
- Foundation tests: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonControlCenterTest.php`
- Commerce migration history: `C:\xampp\htdocs\docs\BACKEND_API_MIGRATION.md`

## Reusable continuation request

> Continue the Incremental OmniDragon Project. Read
> C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md and the authoritative
> architecture contract first. Inspect instructions, git status and current diffs;
> preserve existing local changes and migrate one bounded functional workflow.
> Use isolated tests only unless I explicitly authorize installed/live testing.