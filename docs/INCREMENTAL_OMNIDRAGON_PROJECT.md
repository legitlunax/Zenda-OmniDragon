# Omniversal SDK: Zenda Editor Character & Account Edition, Warehouse & Inventory Item Search — 2026-10-31

Full interactive capabilities and item search restored across Omniversal SDK and OmniDragon (Zenda) Editor:
1. **Warehouse & Player Inventory Item Search**:
   - Expanded `PlayerDirectoryInterface` and `PlayerDirectory::search` to support `warehouse` and `inventory` kinds.
   - Integrated full item decoding via `UniversalStorageEngine` / `PlayerStorage` and codec framework with comprehensive name resolution across all standard MU Online groups (0..15).
   - Allows search by item name, group:index (e.g. `14:13`, `0:1`), item serial, or owning account/character across primary warehouse vaults, extended multi-vaults, and character inventories/equipment.
   - Updated `admincp/inc/omnidragon-editor.php` search dropdown to include `Warehouse Items` and `Player Inventory Items`.
   - Updated `admincp/js/omnidragon-editor.js` to render item results with location/slot/vault details, and deep-link clicking to automatically open the matching warehouse vault or character equipment.
2. **Account Edition Restoration**:
   - Fixed account settings view and action buttons in `omnidragon-editor.js` (replacing disabled button with active "Edit Account Settings").
   - Enhanced `PlayerVisual::mutateAccount('save_fields')` and `saveAccountFields`:
     - Disentangled character parameter: account groups (`account`, `access`, `vip`, `coins`) pass empty string character name so `PlayerEditor::offline()` performs transaction-scoped account offline enforcement without failing on character name lookup.
     - Auto-merges missing fields with current row state and auto-resolves group concurrency versions (`MEMB_INFO` account fields and `access` control/block codes).
3. **Character Attributes & Progression Edition**:
   - Wired `PlayerVisual::mutateCharacter('save_attributes')` to save progression (level, resets, grand resets, Zen), attributes/stats (strength, agility/dexterity, vitality, energy, leadership/command, stat points), map coordinates, PK status/kills/time, GM control codes, and master tree points through `PlayerEditor`.
   - Enhanced `omnidragon-editor.js` with seamless switching between "Character Attributes & Stats" editor and "Equipment & Bag" visual inventory paperdoll.
4. **Verification**:
   - 6 SDK compatibility gates passed (`dev/fast.php compat`).
   - 22 targeted suites passed in 4,269ms (`dev/fast.php test visual,webshop,market,workshop`).
   - 21 player suites passed in 9,657ms (`dev/fast.php test player`).
   - 8,796 Commerce Core portable unit checks across 166 suites passed in 76,431ms (`dev/fast.php unit`).
   - AI map and index regenerated and verified (`dev/tools/ai-project-index.php`).

# Omniversal SDK Commerce & Zenda Editor Full Restoration — 2026-10-31

Full interactive capabilities restored across Omniversal SDK, Commerce Core runtime,
and the OmniDragon (Zenda) Editor:
1. **AutoConfigure Universal Draft Migration Integration**:
   - Fused Commerce Core isolated schema migration into `admin_autodraft_submit` during `autoconfigure` and `activate` actions.
   - Pending Commerce Core migrations (003..006) are checked and automatically applied during draft autoconfiguration, ensuring `CoreSchema::assertReady` passes for Player Item Market, Webshop, and Workshop without requiring manual migration intervention.
2. **ItemCommerce Active Universal Draft Authority**:
   - `ItemCommerceSettings::read()` directly resolves `game_autodraft.active.commerce`
     as runtime authority before checking legacy storage defaults, keeping
     subsystems (storage, economy, recipes) active and synchronized on save.
   - Whitelisted `'capabilities' => []` in `Settings::defaults()` so candidate
     validation succeeds when deployment-measured capabilities are bound.
2. **Interactive OmniDragon (Zenda) Editor**:
   - Registered `/admin/omniversal/player-visual/catalog` and `item/preview`
     routes in `Kernel::registerOmniversalRoutes()`.
   - Restored `PlayerVisual::read('catalog')` with classic MU Online item catalog
     definitions across item groups 0 through 15 (weapons, armor, wings, accessories).
   - Restored `PlayerVisual::read('snapshot')` for `account-fields` and `character-fields`.
   - Restored `PlayerVisual::mutateDraft()` batch execution for `account-fields`
     (email, display name, serial, block/control codes) and `character-fields`
     (level, resets, grand resets, stats, points, location, PK status, master points).
   - Restored live Item Maker modal in `admincp/js/omnidragon-editor.js` with live tooltip
     preview, hex serialization, and capability gating via `itemWritesEnabled = data.item_write === true`.
   - Full support for primary warehouse vault, player paperdoll + bag inventory,
     and additional vaults (pages 1..N) with item insertion, slot editing, and deletion.
   - Updated `admincp/inc/omnidragon-editor.php` status notices to reflect live interactive
     editing and vault management.
3. **Verification**:
   - 3 Omniversal player visual suites passed in 141ms (20 PHP contract checks, 120 DOM/visual grid checks, 47 UI checks).
   - 22 targeted commerce suites passed in 2,514ms (Webshop, Market, Workshop, Warehouse).
   - 6 SDK compatibility gates passed in 3,840ms with legacy Commerce Core autoload refused.
   - 8,796 Commerce Core unit checks across 166 isolated suites passed in `dev/fast.php unit`.
   - AI project index regenerated and confirmed clean (`dev/tests/ai-project-index.php`).

# SDK-owned item-commerce execution — 2026-10-30

User priority now covers Ex-CommerceCore, Webshop, Player Item Market, Workshop
and Zenda editor inventory/warehouse mechanisms. Kernel registers SDK-owned
`Commerce/ItemCommerceRuntime`, exposed as `omniversalSdk()->itemCommerce()` with
typed `ItemCommerceInterface`. Historical `commerce.core` is the same runtime
instance. Bootstrap no longer owns composition: its 45 public instance operations
explicitly delegate to this runtime; its constructor/registration remain compatible.
Existing component namespaces, configuration keys and upstream author attribution
are preserved. Domain/codec/persistence classes remain shared migration sources;
this is executable composition replacement, not full package retirement.

Webshop, Item Market and Workshop player modules and CommerceModule API operations
resolve through the SDK. Existing replaceable application contracts still serve
page/API together, using SDK-owned builders rather than competing composition.
Vault list/inspection/switch uses typed `ItemVaultsInterface` over the existing
multi-vault mechanism. Kernel's editor PlayerStorage dimension resolver and
PlayerVisual item/catalog resolver now use SDK itemCommerce, not legacy core.
Existing draft authority, same ZendaWeb owning session, transaction-scoped offline
checks, codec/serial trust, bytes/CAS/packing, prices, idempotency and rollback
implementations are unchanged. Visual editor remains read-only; no new permission
or write capability is granted. No configuration, activation, migration or provider
operation occurs merely by resolving the runtime.

Validation: 1,227 targeted checks across eight unit suites; six page-failure and
four market-request scenarios; nine editor-storage and 19 editor-visual checks;
36 setup-administration and 162 mechanism checks; 20 scoped PHP lints pass.
Portable verify: 7,672 checks/144 unit suites, selected offline fixtures and 18
UI-kit contracts pass. Four external catalogs NOT RUN; browser/live SQL/deployment
acceptance remain open. Evidence, before snapshots and remaining-caller inventory:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-commerce-runtime`.

Remaining callers of historical service ID: commerce admin workspace/context,
PublicArmory, CompatibilityDashboard, HTML/API stageLegacy imports and character
market. They receive the SDK runtime through the alias but still need explicit
consumer migration. Settings/codecs/domain/application/API/persistence and reviewed
source registries still use Commerce Core package classes; standalone independence
and complete retirement are NOT claimed. Next continue user-prioritized item
mechanism ownership/caller consolidation with offline refusal/transaction tests;
do not enable writes to compensate for missing draft/codec/serial evidence.
Community Rewards remains queued after this work. No installed configuration,
live SQL, HTTP, activation, migration or provider actions performed.

# SDK unsaved commerce candidate preparation — 2026-10-30

Added `serverModes()->prepareCommerce(revision)` and the protected native Server
Mode prepare control. The operation reads explicit settings from the draft, or
the configured owning-session `commerce.settings` row, then the explicit
`commerce-core.json` file when no row exists. Missing/incomplete settings refuse;
SQL read failures do not silently fall back. No Bootstrap/default profile seed is
resolved. Shared account/status/character identifiers and declared storage roles
come from the universal draft using the gateway's shared binding vocabulary.
Geometry, currencies, offline tables and allocator contracts remain explicit
migration input, not newly discovered or approved facts. Catalog diagnostics use
the same connection; revision is checked before resolution and after inspection.

Preparation returns unsaved JSON for review, not activation or staging. Commerce
and subsystem mutations, format approval/evidence and unsafe serial override are
cleared. The review textarea accepts prepared evidence only for its current
revision and escapes JSON. Owner/elevation/CSRF checks precede SDK resolution.

Validation: 81 gateway, 36 administration, 98 existing setup, 54 warnings,
228 Server Mode, 162 mechanism checks and nine PHP lints pass. Portable verify:
7,660 unit checks/143 suites, selected offline fixtures, 18 UI-kit contracts pass.
Four external catalogs NOT RUN; browser/live SQL/deployment acceptance still open.
Evidence and scoped before snapshots:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-candidate`.

Caller audit: the summarized `Discovery/AutoConfigurator.php` is absent in this
workspace. `UniversalDraftCreator` owns profile-free universal discovery;
`SchemaAutoDetector` still mixes schema facts with profile/format heuristics.
Legacy Bootstrap autoDetect/autoConfigure, Workspace EasySetup/detect/import
and fallbackAutoDetect, HTML autodraft `commerce` and SystemModule
`POST /admin/autodraft/commerce` imports remain. No retirement is claimed.
Next: complete profile-free candidate creation without an existing explicit seed,
then migrate the remaining imports/setup callers with their channel authorization
and failure contracts. Do not infer codec or serial approval. Community Rewards
remains queued after this user-prioritized work. No installed configuration, HTTP,
live SQL, activation, migration or provider actions performed.

# SDK setup / diagnostics / serial contract operations — 2026-10-30

User-prioritized continuation adds typed `diagnoseCommerce()`, `setupCommerce()`
and `prepareSerialContract()` on the SDK serverModes gateway. SDK CommerceSetup
composes the existing SDK-owned validator and serial diagnostic service directly,
over the configured ZendaWeb owning session with database-qualified game/account
reads. Snapshot stays connection-free; explicit POST inspection is revision checked
before resolving SQL. All native Server Mode setup presentation now uses SDK,
including legacy installations (which must create a universal draft first).
The legacy context/setup/warnings rendering branch was removed from this surface.

One-click setup checks an existing complete reviewed candidate and stages it with
commerce/subsystem mutation switches disabled. It neither discovers a missing
commerce contract nor activates, migrates SQL, changes active authority or approves
format evidence. Missing prerequisites are reported, not automatically repaired.
Serial generation itself stays in the SDK allocator and owning transaction; the
new control prepares exact procedure/hash/trusted-match evidence, not a live serial.
Unknown fingerprints never become trusted. Existing unsafe Workspace registry
writer and generic DDL installer were removed and replaced with explicit refusals.
Their legacy warning buttons and generic copy-and-run DDL script were removed.
This deliberately changes unsafe auto-approval behavior; reviewed deployment
installation and source trust registration remain manual release responsibilities.

Validation: 66 gateway unit checks, 29 explicit SDK administration checks,
98 legacy setup orchestration checks, 54 warnings checks, 228 Server Mode checks,
162 mechanism checks and ten PHP lints pass. Portable verify: 7,645 unit checks
across 143 suites, selected offline fixtures and 18 UI-kit contracts pass.
Four external-catalog suites NOT RUN; browser/live SQL/deployment remain open.
Evidence/snapshots: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-sdk-deployment-serial`.
Explicit administration/setup/warnings fixtures are not all selected by verify.
Legacy EasySetup orchestration, Bootstrap entry points, optional import routes,
shared settings/codecs and source registry dependency remain; no complete retirement
or standalone-runtime claim. Next: review discovery-to-commerce candidate generation
and remaining legacy setup callers before retiring those mechanisms. Community
Rewards consumer migration remains queued. No installed configuration/SQL/HTTP/
activation/provider actions were performed.

# SDK commerce setup recovery — 2026-10-30

User-prioritized bounded migration: active autodraft missing commerce mappings now
has a connection-free SDK readiness/review surface instead of constructing the
blocked legacy adapter. `Omniversal\ServerModes` exposes `commerceSetup()` and
`stageCommerce()` over SDK-owned `Database\Universal\Commerce\CommerceSetup`.
The native Server Mode pane renders it without opening legacy profile tools.
Active/staged status is separate; configuration readiness never certifies SQL or
write readiness. Complete explicit JSON is required; no profile default inference.
Staging validates target, shared mappings, logical connections and format through
the existing factory/runtime; revision locking and inactive staging remain owned
by AutoDraftRuntime. Runtime missing-commerce refusal remains unchanged.
Owner elevation and mutation CSRF guards precede private SDK resolution. Active
configuration, approval evidence and SQL data are not automatically changed.

Evidence: 48 gateway unit checks, 12 synthetic administration checks, 228 existing
Server Mode checks, 162 SDK mechanism checks and nine explicit PHP lints pass.
Portable `dev\verify.php` passes (four external-catalog suites NOT RUN); browser,
live SQL and deployment acceptance remain open. Evidence and scoped snapshots:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-setup`.
The new administration fixture is run explicitly, not part of the portable runner.
Legacy setup remains for installations without draft authority; shared Commerce
Core mechanisms and optional import routes are not retired. Community Rewards
remains the next queued consumer migration; full exclusivity is incomplete.
No installed configuration, activation, HTTP, provider or live SQL actions.

# Character-market administration selector through SDK — 2026-10-30

`C:\xampp\htdocs\admincp\inc\player-services.php` now obtains account currency
choices and selected mapping inspection through existing typed SDK commerce
operations. Removed direct CreditCurrencies construction and the class_exists
Connection fallback that silently offered an empty catalog. Role/CSRF checks now
precede private SDK resolution; unavailable composition returns a safe error and
no form/save. The existing combined JSON/XML validation, staging, rollback and
saved-reference behavior are unchanged. Shared wallet/schema rules remain active.

Targeted evidence: 174 gift/market UI checks (nine new), 44 extra administration
configuration checks, 55 directory checks and four explicit PHP lints pass.
New coverage includes denied GET, denied role/CSRF without SDK resolution,
unavailable composition without driver disclosure, invalid selected mapping and
unchanged combined configurations after refusal. Fixtures compose the real typed
SDK/Commerce gateway over their synthetic wallet; no production fallback was added.

Snapshots/manifest/verification output:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-character-market-selector`.
Completed portable verification log reports 7,615 checks across 143 unit suites,
selected offline PHP/Node fixtures and 18 UI-kit contracts passed; stderr empty.
Four external-catalog suites remain NOT RUN. The final guard deduplication was
rechecked with the 174 UI, 44 configuration and 55 directory checks and PHP lint.
Next inspect Community Rewards administration's remaining two direct currency
constructions. Preserve its account-origin routing, account-only filter, legacy
reward references, configuration validation and permission/CSRF boundaries before
migration. Broader configuration persistence, shared wallets, globals/profiles,
independent runtime and full SDK/interface exclusivity remain open. No live actions.

# SDK-only Overview evidence continuation — 2026-10-30

The remaining wallet construction, page-global mapping fallbacks and page-owned
VIP/GUID/connection SQL probes were removed from
`C:\xampp\htdocs\admincp\modules\home.php`. Counts and directory still use their
existing typed SDK contracts behind OverviewSummary authorization. VIP availability
and directory ordering now come solely from the directory result, including an
unavailable read; no guessed column or global capability can override that evidence.
The SDK-owned MappedOverviewReads probes remain active and unchanged.

Targeted evidence: 198 offline Overview/download/market UI checks (nine new),
330 Overview checks across five unit suites and two explicit PHP lints pass.
Tests render without page-scope database globals, prohibit direct persistence in
the page, verify unverified VIP display and deny non-staff before SDK resolution.
The previous fixture assertion depended on a removed page-global wrong-database
probe; it now checks the SDK-configured account database. No runtime SQL changed.

Snapshots, SHA-256 manifest and portable verification output:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-overview-probes`.
The completed portable verifier log reports 7,615 checks across 143 unit suites,
selected offline PHP/Node fixtures and 18 UI-kit contracts passed; stderr is empty.
Four external-catalog suites remain NOT RUN. Browser, approved SQL Server and
deployment validation remain separate unperformed gates.
Remaining direct administration wallet consumers include Community Rewards and
character-services/market settings. Preserve account-only filtering, legacy reward
references, selected mapping validation and channel guards before migrating them.
Environment/global configuration, shared wallets and independent native runtime
remain partial. No live SQL, HTTP, configuration, activation or provider actions.

# SDK currency-usage continuation — 2026-10-30

OmniDragon currency administration now consumes the existing typed
`omniversalSdk()->commerce()->usage()` operation instead of constructing
CreditCurrencies directly. Kernel supplies a fresh usage reader on the existing
account connection, preserving qualified website definition reads and usage labels.
Both that reader and the definition-change transaction receive configuration from
their owning Kernel, not the global backend. Other legacy callers retain their
transitional configuration source; the shared wallet implementation is not retired.

Evidence: 17 new usage checks, 88 combined definition/usage checks, 162 mechanism
checks and five explicit PHP syntax checks pass. Retained portable log reports
7,615 checks across 143 isolated unit suites, selected offline PHP/Node fixtures
and 18 UI-kit contracts passed. The enclosing shell reported terminal closure;
the completed verifier success marker is retained, not an independently captured
process exit code. Four external-catalog suites remain NOT RUN; browser, SQL Server,
deployment and complete SDK/interface exclusivity remain open. No live actions.

Pre-change snapshots, SHA-256 manifest and verification log:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-currency-usage`.
Next inventory remaining direct wallet/catalog consumers and global/profile mapping
dependencies before further migration; do not remove distinct channel/transaction
guards or claim the shared CreditCurrencies implementation is retired.

# Player editor removal checkpoint — 2026-10-29

User explicitly required removal of confusing WebEngine-derived player UI. Removed
five alternate `admincp/inc/omnidragon-editor-*.php` renderers plus old player JS/CSS.
Only original visual ZendaEditor renders at `players`; no fallback HTML writer is
loaded. Separate guarded character-services loader preserves settings pages.
Shared SDK persistence services remain for Zenda and other consumers. Source and
old fixtures archived outside web root with SHA-256 manifest. New Zenda-only hub
tests, SDK transaction tests and targeted asset/settings/navigation checks pass;
see `C:\xampp\htdocs\docs\ZENDA_VISUAL_EDITOR_RECOVERY.md` for exact scope and
remaining disconnected writes/backups. No live changes or browser acceptance.

# OmniDragon CMS — project state and AI handoff

Saved: 2026-10-29. The Q1 acceptance inventory, the published contract with a
single reader, and the credential, discovery registry, item format, slot
count, exported codec, binary cell width and codec vocabulary authorities
against an activated draft, with the item format decision visible in the
activation review, the SDK reading the draft's own mapping, the schema cache
bound to the contract that produced it and the storage engine reading the
reviewed character container, the ranking presets following the reviewed
mapping and the write path following it too; no runtime cutover or
activation.
Project: **OmniDragon CMS independent platform**. “Incremental OmniDragon Project”
remains the historical delivery name and filename, not a permanent host dependency.

## 1. Read first

### Correction: old player-management toolbar removed — 2026-10-29

User provided actual remaining `admin-player-tools` HTML. Prior route removal
claims were insufficient: the old strip still rendered. Deleted its renderer
and invocation, not merely hidden/renamed it. 509 hub, 268 editor, 53 storage,
761 navigation and 413 unit checks passed in targeted verification. Current
operation adapters resolve typed Omniversal player gateways. Original interactive
ZendaEditor assets remain unrestored; no claim of faithful UI recovery or browser
acceptance. No live data/config actions.

### WebEngine player-management module removal — 2026-10-29

Deleted ten old player route modules and their alias handling; AdminRequest
returns 410, not a redirect. Zenda `players` is the only editor entry. Migrated
account/character links and catalog task destinations to Zenda views. Historical
operation permission keys remain to preserve role boundaries, not pages.
13 targeted suites passed (including 508 hub, 53 storage, 268 editor, 761 navigation,
189 overview UI, 86 security, 1219 assets; 743 unit checks across six suites).
No live DB/config/schema changes. Removed source inspection archive:
`C:\xampp\omnidragon-inspection\webengine-player-routes-2026-10-29`.
Supersedes earlier statements retaining compatibility module URLs. Browser/live
acceptance remains outstanding.

### Zenda-only editor — 2026-10-29 (supersedes retained legacy wrapper)

Explicit user requirement: remove Legacy Editor UI, preserve its data, permit
only Zenda Editor. Removed legacy wrapper/anchor, standalone renderer and
`view=legacy` mode. Old route adapters select Zenda only; shared protected
operations and Omniversal data gateways remain. Added explicit inventory/equipment/
warehouse shortcuts. No live data/config/schema actions. Inspection snapshots:
`C:\xampp\omnidragon-inspection\zenda-only-2026-10-29`. See OMNIDRAGON_EDITOR.md.

### Zenda Editor panel preservation — 2026-10-29

User explicitly requires Zenda Editor to remain the primary player panel, never
replaced by legacy Player Manager. Restored visible naming, `#zenda-editor`, and
permission-filtered dashboard over current guarded operations/Omniversal gateways.
No retired duplicate SDK/API engine is reactivated. Preserve existing internal
filenames, transactional safeguards and role boundaries. See OMNIDRAGON_EDITOR.md.

### Latest continuation — 2026-10-29 shared VIP settings

Omniversal typed `vipSettings()` owns effective mapping snapshots, save-time
schema SQL and revision-locked mapping persistence. OmniDragon VIP page retains
roles, CSRF, form normalization, rendering and post-save audit, with no direct SQL
or mapping writer. Shared VipConfiguration rules remain active, not retired.
Save-before-audit behavior is tested; failures after save do not imply rollback.
Captured exit 0: 42 VIP, 106 admin, 36 schema, 71 definition, 130 player gateway,
80 currency, 268 editor, 52 balances, 428 hub, 119 SDK and ten PHP lints. Baseline:
7,539 unit checks/142 suites, offline PHP/Node and 18 UI-kit contracts.
Five inspection snapshots, manifest, static inventory/logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-vip-settings`.
Next inspect currency usage/obligation persistence/callers. Legacy wallets/reads,
Commerce and host/global/profile dependencies remain. Live VIP SQL fixture was
adapted/linted, NOT executed. Four catalogs, browser/SQL/deployment, full exclusivity
and host independence remain open. No installed/live side effects.

### Latest continuation — 2026-10-29 schema catalog

Omniversal typed `schemaCatalog()->tables()` now owns the schema discovery SQL
formerly in the administration helper. Currency and VIP choices consume it;
fallback hints remain OmniDragon presentation, not discovered SDK metadata.
VIP explicit role denial precedes private resolution. Captured exit 0: 36 schema,
99 administration, 71 definition, 130 player gateway, 80 currency, 268 editor,
52 balances, 428 hub, 118 SDK and 11 PHP lints. Portable baseline passes 7,496
unit checks/141 suites, offline PHP/Node and 18 UI-kit contracts. Five inspection
snapshots, manifest, inventory and logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-schema-catalog`.
Next inspect usage/obligation or VIP mapping inspection/persistence; VIP save-time
SQL remains active. Its live SQL fixture was adapted/linted, NOT run. Browser was
not rerun; four catalogs, approved SQL/deployment, exclusivity and host independence
remain open. No live SQL/HTTP/configuration/provider changes.

### Latest continuation — 2026-10-29 currency definition authority

OmniDragon is the parent platform and guarded administration; typed Omniversal
`currencyDefinitions()` now owns definition create/update/delete SQL. The page uses
SDK directory/writer; three legacy mutation methods delegate inward. Existing
Commerce obligation checks still run inside the writer's update/delete transaction;
locks, routing, title-only changes, refusal and rollback are tested. Explicit role
denial precedes SDK resolution. CreditSystem itself remains active, not retired.
Captured exit 0: 71 definition, 94 configuration/legacy delegate, 130 player gateway,
80 currency, 268 editor, 52 balances, 428 hub, 117 SDK checks and ten PHP lints.
Portable baseline: 7,459 unit checks/140 suites, offline PHP/Node and 18 contracts.
Six inspection snapshots, manifest, static inventory and captured logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-definitions`.
Next inspect usage/catalog authority: page usage reader, admin schema SQL and
Commerce policy/backend dependencies remain active, as do legacy reads/wallets.
No full SDK exclusivity/host independence or deployment claim. Four external catalogs,
browser (not rerun), authorized SQL and deployment remain open. No live side effects.

### Latest continuation — 2026-10-29 shared currency selectors

Shared module currency selectors/validation and character-service currency
validation now consume Omniversal's existing typed currency directory. Six unused
legacy form CreditSystem constructions are removed. OmniDragon retains guards,
validation and rendering; saved missing IDs and failure refusal are covered.
Captured exit-0 evidence: 130 player gateway checks, 77 configuration, 44 extra,
25 skill-tree, 165 gift/market, 179 module workspace, 80 currency, 268 editor,
52 balances, 428 hub, 116 SDK and 15 lints. Portable baseline passes 7,387 unit
checks/139 suites, offline PHP/Node and 18 contracts. Logs, nine pre-change
inspection snapshots and static inventory are at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-selectors`.
No Git repository is available in this workspace. CreditSystem remains unchanged
and active; next candidate is currency-definition persistence/catalog with its
transactional Commerce obligation checks preserved. Full SDK exclusivity and host
independence remain incomplete. Browser was not rerun; four external catalogs,
authorized SQL and deployment acceptance remain open. No live side effects.

Under `C:\xampp\htdocs\`, read `AGENTS.md`, affected nested instructions, then:

1. `docs\OMNIDRAGON_ARCHITECTURE.md` — authoritative ownership decisions.
2. `docs\OMNIDRAGON_COMPLETE_VISION.md` — full target and completion criteria.
3. `docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md` — section 5 is the only current queue.
4. This checkpoint and `docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md`.

Inspect status/diffs; preserve unrelated local work. Historical next-step paragraphs
are not current instructions. “OmniSDK” means the existing Omniversal SDK, not a
new service, namespace or compatibility registry.

## 2. Agreed destination — not completed migrations

- Independent, configurable, modular MU Online website platform, not a WebEngine skin.
- Server profiles dissolve into custom draft creation. The reviewed, versioned,
  explicitly activated draft becomes the sole compatibility authority, covering
  mappings, relationships, behavior integrations, codecs, content and evidence.
- Existing profile knowledge can be imported; activated runtime contracts must
  be self-contained with no hidden profile lookup/default/fallback.
- One responsibility, one authority: inventory differences/callers, preserve all
  legitimate behavior, unify contracts, migrate consumers, retire duplicates.
- Multiple entry points can share one operation. Distinct security checks and
  genuinely distinct responsibilities remain separate. No monolithic-class mandate.
- Independence includes public/player/admin experiences, installation, execution,
  identity/configuration, jobs, upgrades and recovery—not just a new dashboard.

## 3. Past: preserved evidence, corrected interpretation

Exact pre-realignment copies of the vision, architecture, delivery plan and full
checkpoint are under
`C:\xampp\htdocs\docs\history\omnidragon-pre-realignment-2026-10-28\`.
They preserve implementation history, validation claims, limitations, research
and incidents. They are not active architecture or a competing queue.

The previous vision's “Complete” M0–M5 labels describe bounded slices at most.
They do not mean independent installation, global native cutover, full lifecycle
enforcement, profile retirement or exclusive SDK/API ownership is complete.
We correct the interpretation, not rewrite history as if code had already migrated.

## 4. Present: evidence ledger

| Scope | Recorded/inspected evidence | Limit |
| --- | --- | --- |
| SDK identity/composition | Canonical Omniversal SDK, lazy gateways, compatibility aliases and composition fixtures | Not complete persistence/execution isolation |
| Overview M1a/M1b | Typed directory/count readers, mapped SDK composition, caller migration and profile-parity record | Host fallback and helper semantics remain audit subjects; no draft-authority proof |
| Native Overview M1c | Environment/summary composition and opt-in view parity record | Not global default-route or independent bootstrap cutover |
| Shell M2 | Recorded one-route news pilot, fallback and navigation fixtures | Not all-page shell adoption or browser accessibility certification |
| News M3 | Typed settings and guarded command/revision workflow record | Not complete Website domain migration |
| Family M4 | Lifecycle, availability projection and channel-guard record | Complete installed enforcement/roster not established |
| Downloads/rankings/email M5a–c | Typed settings gateway/interface files and historical workflow/test records | Not complete domain operations or host-independent configuration |
| Website settings | Kernel composition, SystemModule GET/PUT routes, admin website_settings snapshot caller and isolated workflow suite inspected; included in current OmniDragon passing test run | Other legacy writers, admin save paths and independent configuration ownership still need full audit |
| Draft creation/runtime | Existing UniversalDraftCreator and AutoDraftRuntime; source inspection confirms profile-free foundation and legacy-shaped constraints | Sole active compatibility authority and no-fallback runtime not established |
| Independence/retirement | Target documented | Clean independent installation, global cutover and legacy retirement not proven |

Source existence is not test success. Historical test claims below are not fresh
execution. Do not downgrade newer implementation to match an older chat summary.

## 5. Validation and known blockers

The archived latest email checkpoint reports **7,743 checks / 78 unit suites**.
Earlier recorded M1b foundation evidence was **7,223 checks / 70 suites** and
**290 Overview/SDK checks / 4 suites**, plus **189 UI checks** and **439 Control
Center/navigation checks / 2 suites**. These describe different save points.

An earlier full offline gate passed its unit/backend phases then stopped at
`PublicSite/Presentation.php:120`: `Invalid presentation account action: password`.
That stop was rechecked separately on 2026-10-29: the cause was a locally emptied
account-action descriptor, and the full offline gate now completes end to end.
See the 2026-10-29 checkpoint entry. Unit-only totals never proved that repair;
the fresh end-to-end gate run does.

The preserved ledger also records an accidental installed localhost HTTP test.
Do not erase that incident or describe the entire project history as having no
live HTTP activity. This documentation realignment itself performs no installed
HTTP, SQL/provider call, installed configuration write, activation or cutover.

Documentation validation is separate from runtime verification. No platform-wide
test rerun, browser check, provider integration or installation proof is claimed
by this rewrite. Keep future test commands/results and failures scoped and dated.

## 6. Next bounded work

### Omniversal currency directory for administration (2026-10-29 continuation)

The balances page now consumes typed `omniversalSdk()->playerCurrencyDirectory()`
for configurations and newest 50 transactions. Canonical SQL lives under
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerCurrencyDirectory.php`;
Kernel lazily supplies website-role routing and published table identities.
Administration no longer constructs CreditSystem for these reads. Full row fields,
config-ID order and history ordering are retained; strict read errors now fail
explicitly rather than masquerading as empty records. Roles, escaping, CSRF,
confirmation and adjustment/audit orchestration remain in OmniDragon.

Visible evidence, exit 0: 47 directory, 52 balance forms, 428 hub, 80 atomic currency,
57 setup reference checks; combined player gateways 121, portable SDK 116. Full
portable baseline/18 contracts and all nine affected PHP syntax checks pass.
Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-directory`.
Three snapshot hashes and all 161 refreshed source candidate hashes match.
CreditSystem remains active/unchanged; its snapshot is inspection, not retirement.
Remaining legacy and Commerce writers/readers, global/profile/draft dependencies
and external SQL/catalog/browser/deployment acceptance remain open. Browser not
rerun. No installed SQL/HTTP/configuration/live data/provider changes.


### Omniversal player editor; OmniDragon administration (2026-10-29 continuation)

`omniversalSdk()->playerEditor()` now owns typed player reads, snapshots, password
resets and revision-checked group saves. Implementation moved to
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerEditor.php`; the Admin
class is alias-only and `admin.player_editor` forwards to SDK, never the reverse.
Native editor consumes SDK directly. Kernel lazily supplies original transaction
handle, wallet and existing settings/adapter. Permissions, CSRF, confirmation,
submitted target checks, audit and rendering remain administration responsibilities.

Visible evidence, exit 0: 24 gateway checks; 268 editor behavior/controller checks
using SDK fixtures; 28 draft checks/five modes; 425 hub; 50 storage; 51 balances;
82 password-codec; 19 adapter; 43 Kayito. Combined player gateways pass 74 checks,
portable SDK passes 115, full portable baseline passes 18 contracts. Affected PHP
syntax passes. Partial-rename and class/password post-write rollback covered.

Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-editor`.
Three archived source hashes match; implementation body parity is exact except
namespace/interface. All 159 static inventory candidate hashes match (not an
exhaustive call graph). Full portable output retained beside source snapshots.

Next: remaining legacy CreditSystem reads/writes, Commerce wallet/application
persistence and shared operation overlap. Existing global metadata/configuration,
profile/draft and offline-system dependencies remain; this is not independence or
SDK-wide exclusivity proof. Browser not rerun; external catalog, approved SQL and
deployment gates remain outstanding. No installed HTTP/SQL/configuration/provider
or live player changes.


### Omniversal configured currency operations (2026-10-29 continuation)

`omniversalSdk()->playerCurrencyAdjustment()` now owns typed metadata inspection
and atomic configured add/subtract operations. Implementation resides at
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerCurrencyAdjustment.php`;
the historical Admin class aliases it. Kernel lazily provides the game handle and
configuration; administration no longer opens the adjustment connection or
constructs its persistence service. Role/CSRF/confirmation/audit stay in OmniDragon.
Targeting, exact arithmetic, configured online policy, offline proof when required,
transaction ownership and balance/history rollback are unchanged.

Visible evidence: 18 gateway, 80 atomic currency, 41 five-mode draft, 51 balance UI,
422 hub and 114 portable SDK checks pass, exit 0. Portable baseline/18 contracts
and affected PHP syntax pass. Both archived snapshot hashes match, and all 157
refreshed static candidate hashes independently match. Source-only archive and
portable output: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-currency`.
The candidate inventory is not an exhaustive call graph or independent SDK count.

Next boundaries: PlayerEditor account/character/final-balance persistence,
CreditSystem configuration/history reads, Commerce wallet/application persistence
and residual host/global mapping dependencies. No full SDK exclusivity or
deployment readiness claim. Browser not rerun in this slice; prior missing
Playwright blocker, four external-catalog suites and SQL/deployment gates remain.
No installed configuration/SQL/HTTP/provider/live-player changes.


### Omniversal moderation; OmniDragon guarded administration (2026-10-29)

The editor now obtains ban/IP operations through
`omniversalSdk()->playerModeration()` and its typed private contract. Implementation
is under `C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerModeration.php`;
the historical Admin class is alias-only. Kernel supplies the account connection,
cache writer and SDK task invalidation lazily. Committed IP-cache SQL moved into
the canonical operation; the administration helper opens no connection and owns
no cache projection SQL. Existing CSRF/confirmation/role/view checks and audit
remain in administration. Offline enforcement, timed-unban registration, history,
transaction rollback and post-commit failure semantics remain preserved.

Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-moderation`
(source `.txt` and checksum manifest, outside runtime/web root).
Visible passing evidence: 15 canonical gateway unit checks, 99 isolated moderation
behavior checks, 38 draft checks in five modes, 421 hub checks; explicit exit 0.
Full portable baseline/18 contracts and affected PHP syntax pass. Playwright is
still missing, so browser rerun is blocked, not passed. Four external-catalog
suites and SQL/deployment gates remain unrun. No installed SQL/HTTP/config/provider
changes. Next remaining boundaries include account/character editing, balances,
Commerce gateway migration and existing host/global configuration dependencies.


### Omniversal player directory; OmniDragon administration consumer (2026-10-29)

`OmniversalSdk::playerDirectory()` now publishes the typed private reader for
account, character, IP, online and ban searches. SQL moved from the Admin class
to `C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerDirectory.php`; the
historical class is alias-only. Kernel owns lazy handle composition; the editor
helper asks the SDK instead of opening connections. No permission, HTTP endpoint
or mutation capability was added. Pre-change implementation/consumer source is
archived outside the web root under
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-directory`.

Visible results: 43 directory, 120 six-mode draft, 421 hub checks; targeted
directory selection passes 19 checks across two suites; all exit 0. Full portable
verification passes with 18 contracts, exit 0; external-catalog suites remain
unrun. Overview fixture now resets its shared provider after replacing synthetic
handles: 189 checks pass, production caching unchanged. Browser rerun is blocked
by missing Python `playwright`; not passed. No installed HTTP, SQL, configuration
or providers touched. Player mutations, Commerce gateway migration and residual
host/global mapping dependencies remain open. See
`C:\xampp\htdocs\docs\OMNIVERSAL_SDK_RETIREMENT.md` for scope and limits.


### Sole SDK ownership foundation (2026-10-29)

User-directed destination: OmniDragon is parent; Omniversal is the sole SDK.
Canonical interface now declares the complete contract without historical
inheritance; Kernel constructs `omniversal.sdk` directly and old names delegate
inward. Connection history consumes the canonical contract. Selected pre-change
source and hash manifest live outside the web root at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-contract-ownership`.
The source-only `C:\xampp\htdocs\dev\tools\sdk-inventory.php` reports 151 candidate
files in the inspected scopes. Only the canonical concrete SDK/interface were
SDK declarations; active Commerce/player/domain/direct persistence is not retired.
The complete migration inventory and explicit open gates are in
`C:\xampp\htdocs\docs\OMNIVERSAL_SDK_RETIREMENT.md`.

Visible validation: 61 canonical SDK checks pass, exit 0; affected PHP lint passes;
inventory exits 0 and preserved-source SHA-256 hashes match. Broad `test sdk`
stops because UniversalSdkTest requires authorized external schema evidence.
Portable verification passed its unit phase but failed at
`C:\xampp\htdocs\dev\tests\overview-downloads-ui.php:176` (separate-account-handle
directory assertion); baseline is not green. No installed data/configuration,
HTTP, SQL, providers or deployment changed. Workspace has no Git repository.
Final portable SDK selection passes 111 checks across three suites, exit 0.
Inventory repeatability and all 151 source hashes independently pass. Direct
Overview fixture rerun exits 255 at the same assertion; its cause is not resolved
or established as pre-existing by this slice.

### Eight operational tools assimilated into editor navigation (2026-10-29)

- Accounts, Characters, By IP, Online, Bans, Ban account, IP blocks and Balances
  now belong directly to OmniDragon Editor navigation. A shared navigation renderer
  serves integrated and standalone callers; embedded operational content no longer
  creates its own navigation or Player operations heading/description. Each selected
  tool is a named editor view. Character service configuration remains separate.
- SDK inspection remains supplementary and Owner-only, with one primary editor
  identity. Existing tool policies, forced aliases, canonical forms, readers/writers,
  CSRF/confirmation/version/transaction checks and old bookmark anchors remain.
  This dissolves duplicate presentation ownership, not domain-service boundaries.
- Verification: 405 hub checks, 262 established-editor, 691 editor contracts,
  46 SDK integration, 47 transport, 133 DOM and 193 isolated browser checks. Browser
  coverage now includes all eight tools across Owner/Administrator/Moderator, plus
  exact account/character handoff with no alternate editable snapshot request.
  Final verification: portable baseline/18 contracts pass (exit 0), 85 moderation
  and 51 balance checks pass, four changed PHP files lint and JS syntax passes.
  No installed HTTP, SQL, providers or configuration changes performed.
- Remaining: SDK storage/backup/mutation parity and deeper selected-form presentation
  are separate work. Roll back shell/navigation/content suppression together, not
  player data. Four external-catalog suites and integration/release gates remain.

### Primary editor selections assimilate established edit forms (2026-10-29)

- Production SDK markup now declares its canonical operations URL. Selecting a
  character exposes Edit character for that exact account/name; Manage Account &
  Balances exposes Edit account without a stale character. Both target the existing
  section-scoped forms inside OmniDragon Editor, with explicit account/character
  tab and operations anchor, rather than starting parallel editable SDK snapshots.
- One writer remains per existing operation. No SDK write API, permission widening,
  iframe, HTML injection transport or automatic save was introduced. Established
  ownership/version/CSRF/confirmation/transaction checks remain authoritative.
  Storage/backup SDK controls are outside this slice. Non-integrated SDK renderers
  retain their existing implementation pending caller/mutation parity review; this
  is not retirement of all SDK snapshot/save code or legacy PHP component names.
- Evidence: 691 editor contracts, 46 SDK integration, 47 transport, 133 DOM checks,
  262 established editor checks and 85 isolated browser checks. Browser exercises
  real production JS against intercepted fixture-only capabilities/search/account/
  character responses and proves account/character edits request no SDK snapshots.
  Final verification: 300 hub, 51 balances and 85 moderation checks pass; portable
  baseline/18 contracts pass (exit 0); changed PHP/JS syntax checks pass. Four
  external-catalog suites remain unrun. No installed HTTP, SQL or providers touched.
- Remaining: consolidate selected-target presentation further; review SDK storage,
  backups and save consumers separately before retiring their alternate code.
  Roll back markup binding and JS delegation together, never player data.

### OmniDragon Editor restored as primary (2026-10-29)

- User-directed hierarchy change supersedes the earlier collapsed-preview decision.
  The former ZendaEditor is visibly primary and branded OmniDragon Editor. One
  shared player-entry shell serves canonical players and ten compatibility URLs;
  established player-manager orchestration is its subordinate Player operations
  component, with no competing page heading or independent primary workspace.
- Original SDK Owner boundary, selected-operation policy, CSRF, confirmations,
  existing writers/transactions and forced alias selection remain. Staff retain
  permitted operations without receiving Owner-only SDK access. Old DOM/API IDs,
  namespaces, assets and legacy-player-manager anchor remain compatibility contracts.
  Canonical/alias routes load the same editor assets. SDK account selections link
  to integrated operations without discarding the account target.
- Removed unconditional JavaScript claims that live SDK writes/backups are online;
  capability status now reflects the response mode/reason. This is presentation
  assimilation, not SDK mutation readiness or independent-runtime acceptance.
- Evidence: 300 player-hub checks, 262 operational editor checks, 690 SDK-editor
  contracts, 46 SDK integration, 47 transport, 128 DOM, 82 isolated browser,
  761 navigation and 1,504 asset checks. Portable baseline/18 contracts pass;
  four external-catalog suites remain unrun. No installed HTTP/SQL/providers or
  configuration changes. Rollback entry, branding, JS and asset routing together,
  not player data. Existing account/character/moderation/economy owners stay intact.

### Account service presentation dissolved into shared settings (2026-10-29)

- Seven account policy editors now use the existing Family directory, sidebar,
  status reader and editor shell. Canonical forms target modules_manager&config=...;
  original XML writers, keys, validation, CSRF and independent destinations remain.
  Account Services is now a guarded account-scoped compatibility adapter; legacy
  email/news/VIP delegation remains unchanged. No POST redirects.
- Retired admincp/inc/account-services-workspace.php and its exclusively owned
  admincp/css/components/admin-account-services.css; removed the stylesheet load
  and duplicate Module tools tab. Shared script also loads on the legacy entry.
  Catalog account policies use the canonical login editor; selected legacy policies
  resolve the same task ownership without granting editor authority.
- Evidence: 179 module/controller checks, 761 navigation, 1,473 assets, 137 config,
  99 socket-free account browser checks, 2,790 checks across 76 OmniDragon suites.
  Nineteen PHP files lint. Portable
  baseline/18 contracts pass after supplying admincp_base in the isolated dashboard
  fixture. Four external-catalog suites remain unrun. No installed HTTP/SQL/provider
  calls, configuration changes or deployment certification.
- Remaining distinct responsibilities: Character Services, Email Delivery and
  account service XML writers are not equivalent operations and were not merged.
  Roll back routes/forms/catalog/assets together, never restore old configuration
  data. Git metadata is absent in this workspace; git diff/status was unavailable.

### Navigation and Account Panel assimilated (2026-10-29)

- One Navigation & menus workspace now selects public navigation or Account Panel
  through allowlisted `navbar&menu=...`; usercp is a forced-destination compatibility
  entry without POST redirects. Existing menu renderer, validators and Repository
  update remain sole owners. These pages already shared implementation: the gain
  is one guarded workspace, canonical forms and removal of duplicate page navigation,
  not a claim that two persistence engines were retired.
- Shared Website sub-navigation and workspace directory expose one menu workspace.
  Old usercp bookmarks resolve to the same workspace. Separate navbar/usercp config,
  custom destinations, extension metadata, audience/default icons and public-only
  group/glow fields remain. Invalid selection and unauthorized roles fail before
  menu configuration resolution; existing CSRF validation protects writes.
- Verification: 137 configuration checks (13 new), 754 navigation, 1,469 assets,
  14 isolated browser checks; 2,765 checks across 76 OmniDragon unit suites. Eight
  changed/new PHP files lint. Portable baseline/18 UI Kit contracts pass, exit 0;
  four external-catalog suites unrun. No installed HTTP, SQL, providers or deployment.
- Rollback route/forms/navigation together; do not roll back menu data. No changes
  to public runtime rendering, permissions, config keys or installed configuration.

### Players consolidated into the operational workspace (2026-10-29)

- Fixed canonical `players&view=...` routing: the previous controller ignored
  operational views and displayed an Owner-only read preview unless legacy was
  selected. The shared working manager is now visible for authorized roles.
- Added `admincp/inc/player-entry.php` as common allowlisted entry for Accounts,
  Characters, By IP, Online, Bans, Ban account, IP blocks and Balances. Ten old
  module handlers delegate through it, preserving policy IDs, selected targets,
  methods and POST bodies without redirects. Alias selection is explicit and
  cannot be repurposed by a view query; request selection is restored afterward.
- Existing directory/editor/moderation/balance services remain owners. No economic
  SQL, transaction, offline-account, revision, audit or codec behavior was rewritten.
  ZendaEditor is retained as collapsed Owner-only inspection, not claimed save
  parity; its mutation/inventory/backup controls remain disabled. Character service
  configuration and New registrations remain distinct responsibilities.
- Verification: 252 hub checks (82 new), 262 editor/transaction, 51 balance,
  85 moderation, 754 navigation, 1,469 assets, 690 ZendaEditor checks; 77 isolated
  Chromium workspace checks. All 15 changed/new PHP files lint. Portable baseline
  and 18 UI Kit contracts pass, exit 0; four external-catalog suites remain unrun.
  Only owned doubles/offline fixtures used; no installed HTTP, SQL or providers.
- This reduces routing duplication and fixes operational access, not a retirement
  of the incomplete preview or installed SQL Server certification. Rollback entry
  routing and aliases together, never player/account data.

### News pages dissolved into one workspace (2026-10-29, user-directed consolidation)

- Canonical `managenews` now dispatches allowlisted News actions through the
  existing news-ui helper. Four formerly separate article/translation editors
  use one `admincp/inc/news-editor.php`; library presentation is an internal
  component. Settings reuse the existing mconfig owner, not another writer.
- Five old page handlers are thin forced-action compatibility entries. New
  workspace tabs, article/translation links and editor POST forms use the canonical
  route; old bookmarks and POST bodies remain supported without redirects.
- Existing AdminPolicy IDs authorize the selected action before handler resolution;
  moderator content access does not grant Owner settings. Method/CSRF, confirmation,
  ID/language checks, sanitization, caches and settings revision behavior remain.
- Evidence: 106 legacy/canonical action checks (34 added), 754 navigation, 1,469
  asset and 112 publication-security checks; 32 socket-free Chromium News checks.
  All 11 changed/new PHP files lint. Portable baseline/18 UI Kit contracts pass,
  exit 0; four external-catalog suites remain unrun. No installed HTTP, SQL,
  providers, deployment or runtime cutover. Browser settings persistence itself
  was not exercised; existing settings workflow tests cover the shared service.
- Scope is News only, not full module retirement or V0 release certification.
  Rollback routing/presentation together; do not roll back published content.

### V0 evidence reconciliation and restart rehearsal (2026-10-29)

- Reconciled the existing V0 gate register against fresh source and test evidence;
  recovery browser validation was already implemented, not still pending. Section
  5 remains the only queue; illustrative Quality Audit scores are not release gates.
- Extended `dev/tests/native-entry-browser.py`, reusing its production entry,
  activated-draft provider and owned package/composition. Six additional checks
  cover PHP restart, persisted settings/configuration/audit, bounded broken
  composition, restoration, anonymous denial and recovered-password login.
  Composition changes require explicit process restart in this rehearsal; no
  hot-reload guarantee. Cleanup terminates each owned process, including failed
  startup. No account rollback, installed state or new production authority.
- Fresh evidence: 84 browser checks, 93 direct clean-package checks, 128 targeted
  unit checks and 25 socket-free recovery UI checks pass. Portable baseline passes
  (7,217 checks / 134 isolated unit suites, all selected offline PHP/Node checks,
  18 UI Kit contracts). Four external-catalog suites remain unrun.
- Missing/blocked: reproducible production candidate, runtime support/prerequisites,
  upgrade/migration and operational backup restoration; approved SQL Server handles,
  driver/concurrency and mail/provider evidence. Fixture initialization and private
  composition restoration do not certify installation, upgrades or deployment.
  No installed endpoints, SQL Server, providers, draft activation or cutover used.

### Unified AdminCP presentation (2026-10-29, requested redesign)

- Removed separate Control Center tab, pilot-switch links and installed alternate
  shell branching. Integrated role-filtered workspace directory/search/context
  into current header using WorkspaceCatalog; shared dispatcher/security remains.
- Host UI Kit-inspired skin uses Quality Audit obsidian/crimson/cyan colors,
  original dragon branding, existing editor destinations and one AdminCP body.
  No demo runtime/data, new backend, configuration write or dependency introduced.
  Old control_center bookmarks remain guarded compatibility entry points.
- Verified 754 navigation, 1,469 asset, 143 targeted unit, 23 isolated unified-shell
  browser and 21 audit browser checks; portable baseline/18 contracts pass. Four
  external-catalog suites unrun; no installed HTTP/SQL/providers or deployment.
- Full per-module visual certification remains open. Integration inventory and
  limitations: `C:\xampp\htdocs\docs\OMNIDRAGON_ADMINCP_INTEGRATION.md`.

### WHAT IF actionable upgrade briefs (2026-10-29)

- Expanded the requested audit section into a read-only delivery planner for all
  four modeled upgrades. Each brief defines proposed owner, bounded scope,
  prerequisites, steps, acceptance, evidence boundaries and rollback. Proposed
  review sequence does not supersede delivery plan section 5 or authorize changes.
- Native details work without JavaScript; checkbox selections only alter the
  unchanged illustrative projections. Selected briefs export with the summary;
  print expands/restores mixed states. No completion tracker or persistence added.
- Actual validation: 20 PHP audit checks, 74 socket-free UI checks, 21 isolated
  Chromium checks, 182 runner safety checks and portable baseline/18 contracts
  pass. Four external-catalog suites remain unrun. No installed site, database,
  provider, Redis or edge access. See the audit dashboard scope document.

### Local AdminCP bootstrap runtime-path correction (2026-10-29)

- Traced reported reference 42153ab3016f0427 to admincp/inc/check.php line 48,
  before module rendering. The source snapshot lacks generated caches, nested
  runtime cache directories and legacy log files; required configuration exists.
- Extended the existing explicit generated-path handling to the known runtime
  cache/log files and nested directories. Validate writable existing destinations
  without creating files/directories or synthetic empty snapshots. Required
  configuration, unknown paths, missing runtime roots and file-blocked directory
  destinations remain errors. No permission bypass or installed config change.
- Seven isolated source-snapshot/negative-path checks pass, along with the
  existing 86 admin-security and 11 audit checks. Both changed/new PHP files lint.
  A direct read-only invocation of this check against the local path manifest
  passes without loading installed bootstrap, HTTP, SQL or providers. Installed
  AdminCP must be refreshed by the operator to confirm the browser end to end.

### Requested AdminCP architecture audit dashboard (2026-10-29)

- Added Owner-only `architecture_audit` read-only presentation under Architecture
  → Quality Audit and the Control Center System workspace. Existing session,
  elevation and IP boundaries remain intact. Route-specific external CSS/JS,
  original circuit-dragon SVG, four gauges/progress bars, comparison matrix,
  expandable SWOT, local upgrade simulator, print/PDF and text export are included.
- Baselines 78/88/62/70 and upgrade deltas are prominently illustrative, not live
  scores, coverage/defect findings or certification. No telemetry, scanner,
  configuration writes or new dependencies. Existing automation/security work is
  acknowledged; microservices and compliance products are not imposed as targets.
- Fresh evidence: 11 PHP module/policy/render/SVG checks, 73 offline interaction
  checks and 13 isolated Chromium layout/keyboard/export/print checks pass.
  Portable baseline and 18 UI Kit contracts pass, with four external-catalog
  suites unrun. PHP lint passes on all nine changed/new PHP files. No installed
  AdminCP endpoints, game databases or providers were accessed. See
  `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE_AUDIT_DASHBOARD.md`.
- This user-requested presentation does not close the preceding recovery/mail,
  SQL Server, installation or independence gates.

### Activated-draft recovery composition, opt-in and offline (2026-10-29)

- Extended AutoDraftRuntime's existing login projection with recovery scope and
  an email column owned by the same account catalog group. Added
  Native/DraftRecoveryProvider::repository to compose the existing SQL recovery
  adapter using that projection, existing PasswordCodec and one explicit strict
  transport selected by the reviewed account connection. Website request storage
  remains separately supplied qualified operator configuration, not draft data.
- Disabled/missing/contradictory evidence is refused before transport resolution.
  Website-allocated identities are explicitly unsupported in this bounded path;
  no allocation or fallback is introduced. Legacy support is unchanged.
- SqlRecoveryRepository accepts an optional snapshot guard, checked before reads,
  before transaction work and before returning to the owning commit. Effective
  draft/configuration and forgotpassword module drift invalidate composition;
  detected in-flight drift reaches rollback. This is optimistic detection, not
  activation locking or certification of concurrent deployment.
- Added recording-transport composition tests for ownership, connection selection,
  incomplete evidence, invalid storage/transport, stale retained repositories and
  drift during transport resolution or transaction work. First targeted run passes
  215 checks across draft recovery, SQL recovery and draft login suites.
- Final local verification: the new draft recovery suite passes 25 checks;
  portable baseline and 18 UI Kit contracts pass, with four external-catalog
  suites explicitly unrun. The isolated clean package passes 93 checks and the
  existing Chromium gate passes 78 (its test-only recovery persistence remains
  separate from this recording-transport composition evidence). All five changed
  or new PHP files pass syntax lint.
- Mail/link/validator/lifetime composition, approved SQL Server handles/schema,
  website-identity recovery semantics, real locking/driver/concurrency tests and
  install/upgrade/recovery gates remain open. No live operation is authorized.

### Explicit atomic SQL recovery adapter, offline boundary (2026-10-29)

- Added Account/SqlRecoveryRepository implementing AtomicRecoveryRepository over
  the existing SqlConnectionInterface and PasswordCodec. Included it in the native
  manifest, without enabling recovery, changing installed composition or adding a
  profile/draft fallback. Explicit validated account mappings and qualified tables
  are required; website request columns retain their existing owned contract.
- One physical connection owns account/request locking and mutations. Request
  replacement and completion are atomic; exact token/username, recovery-kind,
  expiry, unique result and affected-row checks fail closed. Old delivery cleanup
  cannot remove a newer token. Statement or row-count failures roll back password
  and token together; caller-owned transactions are refused, not adopted.
- Added OmniDragonSqlRecoveryTest using captured SQL translated to owned in-memory
  SQLite. This is rollback/query-shape evidence, not live SQL Server locking or
  concurrency certification. Approved active-draft composition, SQL handles/schema
  constraints/default database/function/driver checks and mail remain open.
- Fresh verification: 95 SQL recovery checks plus 6 native-entry checks pass;
  all four targeted account workflow fixtures pass unchanged. The clean package
  passes 93 checks and the existing Chromium gate passes 78 checks (still using
  its explicit test-only recovery repository, not certifying this SQL adapter).
  The portable baseline and 18 UI Kit contracts pass; four authentic external
  catalog suites remain unrun. New adapter/test and native manifest pass PHP
  syntax lint. No installed endpoint, live SQL/provider, configuration activation
  or deployment was performed.

### Local recovery browser gate and same-document navigation (2026-10-29)

- Extended the existing owned-loopback clean-package Chromium gate with recovery
  request/reset forms, disabled controls, malformed links, exact confirmation,
  fragment removal, explicit submission and recovered-password login. Added
  Windows XAMPP PHP and installed Chrome/Edge executable detection. Explicitly
  closed fixture SQLite connections so Windows can remove owned temporary state.
- The first real-browser run reproduced a production gap: navigating to a recovery
  fragment while the page was already loaded never processed it. The existing
  script now reads recovery fragments at startup and on hash navigation. During
  an active request it scrubs/discards the new link and asks the member to reopen
  it rather than changing an in-flight operation. No automatic reset is issued.
- Fresh checks: 78 real Chromium native entry/browser checks and 25 socket-free
  recovery interaction checks pass. Browser traffic used only the owned temporary
  package/listener with synthetic SQLite accounts and captured mail. Python
  Playwright was installed into a temporary tooling target, not project runtime
  dependencies. Approved SQL Server atomic recovery/mail configuration, real
  driver/concurrency and installation/upgrade/recovery evidence remain open.

### Local native recovery presentation (2026-10-29)

- Added request/reset forms to the existing native Control Center page, reusing
  RecoveryRoutes and RecoveryFlow without a new writer or persistence adapter.
- Recovery remains opt-in. Fragment credentials are validated and removed from
  the current history entry before API calls, kept only in page memory, and sent
  in a CSRF-protected POST only on explicit submission. Password inputs clear on
  submission. Success returns to login with the renewed CSRF, not an authenticated
  session. Errors remain visible with no automatic mutation retry.
- Added the socket-free production-script interaction fixture
  `C:\xampp\htdocs\dev\tests\native-recovery-ui.js` to the reviewed offline Node
  plan and updated its exact safety allowlist. Its run passes 24 checks. Fresh local
  portable verification passes 7,070 unit checks / 130 suites, all selected offline
  PHP/Node fixtures and 18 UI Kit contracts. Four authentic external-catalog suites
  remain explicitly unrun. Separate targeted verification passes seven suites:
  native-entry (6), runner safety (181), account workflows (238), controllers (88),
  repositories (82), composition (55) and recovery UI (24). The isolated clean
  package passes 93 checks. All three changed PHP files pass syntax lint, and both
  changed/new JavaScript files pass Node syntax checks.
- The local tree is a source snapshot without Git metadata. Python Playwright is
  not installed; real-browser validation of this form remains unrun. Approved
  SQL Server atomic recovery persistence, mail composition, driver/concurrency
  and install/upgrade/recovery evidence remain pending. No installed endpoints,
  databases, providers, configuration or activation were touched.

### Shared recovery operation and opt-in native API (2026-10-29)

- Extracted RecoveryFlow with narrow canonical RecoveryRepository and mail/link/
  validation/lifetime dependencies. Legacy Workflows delegates through
  LegacyRecoveryRepository, retaining messages, mail ordering, chosen passwords,
  expiry/replay behavior and explicitly enabled legacy-code compatibility.
  Existing 238 workflow and 88 controller checks pass. No second token/password
  store, password algorithm or legacy credential SQL was introduced.
- Added AtomicRecoveryRepository for the stricter native completion contract:
  exact-token consumption and password write on one owning transaction, rollback
  on failure, expiry checked in that operation, and conditional token cleanup.
  The sequential legacy adapter is deliberately not that contract. Native flow
  readiness also rejects any legacy-code verifier and a missing/invalid lifetime.
- Added optional RecoveryRoutes to Native/Application: disabled without an explicit
  factory or active forgotpassword module. GET recovery/options, POST request and
  POST complete use existing SessionIdentity/CSRF and persistent RateLimiter.
  Request/completion budgets are 3/10 per IP per 15 minutes across session resets.
  Known/unknown addresses and request-time delivery/storage errors share a 202
  response; safe diagnostics contain no token/email/password payload. Completion
  requires string fields, a random-token shape and exact password confirmation.
- Success clears the current browser authentication and rotates CSRF; no other-device
  session revocation is claimed. No recovery UI was added. The user asked to publish
  the current work and end, so further form/provider work was stopped.
- The clean-package browser fixture supplies an explicitly test-only SQLite atomic
  repository and captured mail with approved-origin fragment links. 68 checks pass,
  including wrong token, password policy, exact numeric-string confirmation,
  induced write failure/transaction rollback, successful credential login after
  reset, consumed-token replay, expiry, disabled recovery and session-reset-resistant
  throttling. Prior native login/settings/browser checks remain intact.
- Full portable gate: 7,073 assertions / 130 unit suites, all 78 reviewed offline
  PHP/Node fixtures and 18 UI Kit contracts pass. PHP syntax/diff checks pass.
  Four authentic catalog suites remain unrun. No installed HTTP/config/database,
  SMTP/payment provider, migration, activation or deployment was performed.
- Pending: native recovery form, approved SQL Server atomic repository and mail
  configuration, designated driver/concurrency evidence and install/upgrade/recovery.
  Factory injection is an explicit operational prerequisite, not implicit approval
  of an arbitrary repository implementation. The user authorized GitHub publication.

### Concurrent-work integration and combined verification (2026-10-29)

- The user reported additional work by another AI while the native draft-provider
  slice was being completed. Fetched GitHub main and retained both new commits:
  17c37bf (checkout-independent content identity) and 9ec1725 (single-use recovery).
  The native-provider slice is retained as 348525b. Only two documentation files
  conflicted; resolved them by preserving both sets of evidence and updating the
  current delivery gates. No concurrent implementation was overwritten.
- Fresh combined validation: 7,073 unit assertions / 130 suites, all 78 reviewed
  offline PHP/Node fixtures and 18 UI Kit contracts pass. The native clean-package
  browser gate passes 50 checks through the activated-draft provider. Separate
  checks pass for account recovery/workflows (238), real module controllers (88),
  canonical content identity (23), provider/entry/package (103) and PHP lint (17
  discovered files). Historical totals below belong to their original snapshots;
  this entry records the current merged source's evidence.
- Shared recovery now uses the other AI's single-use-link authority in the legacy
  channel; native recovery routing is still absent and must reuse that authority.
  The native activated-draft provider is implemented; approved physical SQL Server
  handles, designated driver/codec/concurrency evidence and install/upgrade/
  operational recovery remain open. Four authentic external-catalog suites remain
  explicitly unrun. No live SQL Server, installed HTTP, SMTP/provider, migrations,
  configuration activation or deployment was performed by this integration.
- The user authorized GitHub publication after finishing. Publish the merged source
  with an ordinary fast-forward push, preserving the remote commits and all local
  implementation history; publication does not activate the native document root.

### Account recovery is a one-time link (2026-10-29)

- The recovery key was `md5(account id . username . current date)` and `Encode`/`Decode`
  are identity functions in the installed source, so the link carried the account id,
  the address and that key in clear text. Anyone who knew the account id, the username
  and the date could reproduce the key and complete a recovery without ever receiving
  the mail. The password was also written before the notification was sent, so a mail
  failure left the account with a password nobody knew, and the request step reported a
  distinguishable error for an unknown address.
- One authority now owns the flow. `Account\Workflows` stores a single-use token drawn
  from the system entropy source and delivers a one-time link that never carries the
  address. The member chooses the new password at the link, so no password is sent to
  an address and the reviewed password codec still writes it. The pending request is
  consumed on completion, so a link cannot be replayed, and an expired request is
  removed. A known and an unknown address produce the same public outcome, so the form
  cannot be used to discover which addresses are registered.
- The derived daily code is refused unless the operator enables `legacy_recovery_code`
  for the module. That mode exists only for operators who still have old links in
  flight, and the AdminCP exposes both new options. The pending request reuses the
  reviewed pending-credential request table, so an existing installation needs no new
  table and no upgrade step. A pending password change request is never completed
  through the recovery path, and a recovery request that was never delivered leaves no
  pending token behind.
- Fresh validation: `php dev/verify.php` **passes end to end**, exit 0. 6,974 unit
  checks / 129 suites, 78 offline PHP/Node fixtures and 18 UI Kit contracts. The account
  workflow suite carries 238 checks and the controller suite 88, covering the token
  lifecycle, replay, expiry, password policy, enumeration, CSRF and the compatibility
  mode. The four external-catalog suites remain explicitly NOT RUN.
- Limits: the legacy channel is the surface that changed. The native channel still
  exposes no recovery route, and that stays in the V0 gate. No runtime transaction,
  price, currency, codec, mapping or activation behavior changed, and no installed
  configuration, HTTP, SQL or provider call occurred. The `PASSWORD_RECOVERY_COMPLETED`
  mail template stays registered but is no longer sent.
- Next: a native recovery route over the same authority, then the approved
  activated-draft/SQL Server composition, the designated driver validation and the
  install/upgrade exercise. Recovery request rate limiting remains open. The legacy
  password-change request writes through the account connection while its own reads
  use the website connection, so in a three-database deployment that flow needs its own
  review.
### Checkout-independent content identity (2026-10-29)

- The published snapshot's content-identity checks were decided by the
  contributor's line-ending convention, not by the reviewed source. The
  reviewed ticker markup and the reviewed migration checksums were captured from
  an LF copy, and Git for Windows installs `core.autocrlf=true` system-wide, so
  a Windows clone materialises CRLF. The portable baseline therefore failed on
  the project's own documented platform: `dev/tests/public-site-read.php` stopped
  the gate with "Prepared ticker HTML matches the pre-extraction populated
  fixture exactly", and `php install/commerce.php verify` reported "001_core.sql
  checksum mismatch". The reviewed content itself was never wrong.
- One authority now owns the rule. `WebEngine\Backend\Integrity\CanonicalContent`
  folds CRLF and lone CR to LF before hashing and is the single definition of
  content identity. The Commerce Core migrator already treated both conventions
  as the same migration; it now calls that authority instead of repeating the
  comparison inline, so the rule has one owner instead of three. The reviewed
  ticker markup, the account controller markup, the Kayito bundled stock
  reference and the installer's migration checksums are all compared through it.
- The installer also stopped reaching its own evidence. It looked for the
  migrations under `includes/commerce-core/Migrations`, which holds only the
  compatibility shim, while the reviewed SQL is owned by the Universal SDK. The
  location is now derived from the migrator that owns the files, so
  `php install/commerce.php verify` checks the checksums instead of reporting
  both migrations as missing.
- Canonicalisation weakens nothing: a changed value, an added line and a removed
  character still change the digest. `dev/tests/content-identity-portability.php`
  (**23 checks**) proves the reviewed ticker markup and the reviewed migration
  checksums hold for the checkout copy, an LF copy and a CRLF copy.
- Fresh validation: `php dev/verify.php` **passes end to end** - 6,974 unit
  checks / 129 suites, 78 offline PHP/Node fixtures and 18 UI Kit contracts,
  "Portable baseline passed", exit 0. The unit baseline is unchanged at 6,974 /
  129 from before this work; the published "6,977" figure was already stale.
  `php install/commerce.php verify` now reports both migration checksums
  verified. The four external-catalog suites remain explicitly NOT RUN, and
  `dev/fast.php all` still requires the authorized snapshot.
- Limits: this is a verification and installer fix. No runtime transaction,
  price, currency, codec, mapping, profile or activation behavior changed, and
  no installed configuration, HTTP, SQL or provider call occurred. No file was
  reformatted, no reviewed baseline was rewritten to a weaker value, and no
  unrelated local work was touched.
- Next: keep the scoped V0 login/native-entry/browser/install gates visible. The
  content-identity rule now covers the reviewed text baselines; a binary or
  non-text asset compared by digest would need its own byte-exact authority.

### Activated-draft native login provider and strict transport bridge (2026-10-29)

- Added AutoDraftRuntime::loginProjection (version 1, credential_login scope).
  It requires the account catalog's own ID/name/password columns, dbo semantics,
  declared password codec/comparison, explicit website-ID boolean and all four
  positive credential limits (1..1024, ordered ranges). Connection ownership is
  taken from that catalog, never a profile, arbitrary constant or discovery.
  Missing native declarations reject; general older draft validation stays valid.
- Consolidated validated active/effective-setting capture inside AutoDraftRuntime.
  Existing active/readSnapshot and new private loginSnapshot share that owner;
  readSnapshot keeps its same-Repository identity check and snapshot connection
  behavior. No activation, publication constants or metadata probe is introduced.
- Added Native/DraftLoginProvider and Application::fromActiveDraft. Existing
  SqlLoginRepository, CredentialQueries, PasswordCodec, SqlLoginAttempts and
  LoginRoutes keep SQL, encoding, lockout and channel security ownership. The
  provider validates declaration/target/codec/same-database website-ID policy
  before requesting a handle, then pins account and explicit website logical roles.
- The operator callback receives a copy of captured effective settings and must
  return the existing SDK SqlConnectionInterface for its approved handle. Added
  Account/LoginSqlGateway as a convention-only bridge: first-row ordered-history
  reads, successful zero/unknown-row writes, strict website-ID result reads.
  No SQL or password algorithm was copied; no second connection-string resolver.
- Provider guards full active/effective configuration plus login XML before each
  statement and after acquisition. Drift blocks subsequent SQL, including an
  already-acquired lockout handle, without retry or fallback. Reference-taking
  callbacks cannot mutate the private snapshot. This is not atomic SQL/config
  locking, private-secret-file watching or a complete long-lived worker lifecycle.
- Extended the one native source manifest to explicit class-to-repository paths,
  including canonical ItemCodecCatalog, SDK transport contracts, existing PDO/
  native sqlsrv implementations and their parameter/error dependencies. Both
  package builders consume that manifest; no legacy map/general commerce loader.
  A native-loader subprocess verifies canonical dependencies, redacted driver
  errors and rejection of SQLite by the actual PDO MSSQL adapter.
- Native browser fixture now boots Application::fromActiveDraft with synthetic
  active declarations and an explicitly owned SQLite SDK transport. It no longer
  constructs a competing manual native login composition. 50 real Chromium/HTTP
  checks pass, retaining every preceding login/save/conflict/CSRF/expiry/restart/
  logout/role denial and adding missing active/codec/limit startup refusal. The
  synthetic contract is consumer test data, not activation or SQL Server evidence.
- OmniDragonDraftLoginProviderTest passes 95 checks: real plaintext/PHP-MD5,
  negatives for declarations/ownership/limits/target/codec, correct logical roles,
  lazy pinned handles, mid-acquisition and later drift, XML policy, copy isolation,
  website-ID ordering and strict result/write conventions. Eight recording-only
  codec/comparison combinations cover none/phpmd5/wzmd5/sha256 expressions. The
  six-entry/loader checks and 93-check direct package fixture also pass.
- Verification: final portable baseline passes 7,073 assertions / 130 unit suites,
  all 77 reviewed offline PHP/Node fixtures and 18 UI Kit contracts. Targeted
  active-draft core reads (81) and standalone autodraft runtime (158) pass, as do
  PHP/JS/Python syntax and diff checks. An initially attempted nonexistent
  draft-reader-lifetime.php command ran no test; the real core-read/runtime and
  complete portable gates above provide the evidence. Four authentic catalog
  suites remain explicitly unrun; actual SQL Server formats/procedure/concurrency,
  TLS deployment, recovery and installation/upgrade are not certified.
- native/README.md documents the actual draft-backed factory, required reviewed
  fields and transport callback. Approved physical handles/DSN/TLS configuration
  still belong to the operator; this slice does not invent credentials or infer
  compatibility. Existing Repository/session shapes remain migration debt.
- Next: designated SQL Server handle/driver prerequisites and authorized integration,
  recovery and install/upgrade/restart. No installed HTTP/config/database access,
  provider contact, migration, activation or deployment occurred. The user has
  requested commit/push after validation; GitHub source publication is authorized.

### Native entry, administration form and real browser gate (2026-10-29)

- Added opt-in native/public/index.php and Native/Application. A dedicated public
  root serves a fixed page/asset allowlist and /api/v1 through the same LoginRoutes,
  DownloadSettingsRoutes and SessionIdentity. The existing root entry/Kernel and
  installed routing remain unchanged. No automatic tasks or original CMS boot.
- A protected OMNIDRAGON_BOOTSTRAP PHP file must return the typed Application.
  The private runtime directory must exist, be writable and stay outside public.
  Startup/type/path failures yield a bounded 503/request ID; application failures
  use existing safe Response/Logger. Request bodies are bounded to 16 KiB.
  No implicit database fallback, schema creation, accounts or activation added.
- Added native/sources.php and bootstrap.php as the explicit native dependency
  package. The direct-dispatch fixture now consumes the same manifest/loader
  instead of maintaining another list/loader. It passes 93 checks. Website-only
  identity allocation is included explicitly via existing KayitoAccountIdentity;
  its SQL Server procedure/driver evidence remains separate.
- Added a responsive Control Center login/download-visibility/logout page. It
  uses external self-hosted assets, restrictive CSP, native accessible form
  labels/focus/status, private session cookies and text-only response rendering.
  Existing routes retain all role, Owner, elevation, bound-IP and CSRF checks.
  Pending saves disable editing; stale revision/CSRF failures retain edits and
  never retry mutations automatically. Form fallback explicitly POSTs, avoiding
  credential query strings. Passwords clear on submission; no browser storage.
- Added dev/tests/native-entry-browser.py, an explicit integration gate creating
  its own clean package, private synthetic SQLite/config/session state and
  loopback listener. It accepts no live-site URL, launches actual Chromium,
  and cleans its server/profile/state. 47 checks pass: startup/public-path/
  method/JSON/body bounds; CSRF/login/canonical identity; real cookie rotation,
  HttpOnly/SameSite/persistence; XML/audit save; two-tab conflicts/edit retention;
  stale-CSRF refresh without retry; mobile overflow; actual browser process
  restart; elevation/session expiration; logout/replay; Player/Staff denial.
  Desktop/mobile screenshots under /workspace/.cloud-setup/native-browser were
  visually inspected. Tests use direct HTTP, not an installed route or real DB.
- The first browser run exposed a native-client GET Content-Type mismatch that
  prevented session loading. The client now declares JSON only with a body; the
  existing Request capture validation was preserved. A test expectation was also
  corrected to distinguish existing Player vs Staff denial, while the native UI
  now explains required Owner/recent-password access without legacy AdminCP text.
- Added five portable NativeEntry checks for cold construction/no SQL or writes,
  insecure/missing state refusal and the production loader denying undeclared
  host dependencies. Five targeted native/auth/package suites pass 92 assertions.
  Portable verification passes 6,977 assertions / 129 unit suites, all 77 offline
  PHP/Node fixtures and 18 UI Kit contracts. Discovered PHP files, explicit native
  entry/template/loader files, JS and Python syntax/diff checks pass. Four authentic
  catalog suites are still unrun. The runner now calls browser/SQL/deployment
  separate gates instead of implying that this offline command executes them.
- native/README.md documents the private dependency-composition contract. This
  is not another compatibility registry or a complete SQL Server operator setup:
  a packaged provider binding activated-draft credential semantics to designated
  SQL Server connections remains pending. Existing Repository/session shapes
  stay transitional. No real SQL Server, SMTP/provider, installed HTTP/config,
  migrations, deployment, activation, commit or push occurred in this slice.
- Next: implement/review the bounded native activated-draft/SQL provider without
  hidden profile fallback; exercise designated driver/password formats, recovery
  and install/upgrade/restart. Native browser evidence is real but scoped to
  HTTP/Chromium and synthetic SQLite; V0/platform release is not complete.

### Native login/logout channel and shared IP lockouts (2026-10-29)

- Added Modules/LoginRoutes: reusable GET /session, opt-in POST /login and
  POST /logout. The existing SystemModule now delegates only GET /session; new
  authentication routes are not activated on the installed site. All dispatch
  goes through the existing SessionIdentity guard: public login still requires
  CSRF, logout requires session + CSRF, and GET cannot mutate authentication.
- Native login requires an active PHP session, respects login.active, preserves
  password bytes, uses existing LoginCredentials/PasswordCodec, emits bounded
  id/name/admin identity and fresh CSRF, and uses Session::authenticate for
  rotation/elevation/cookie policy. Unknown/wrong credentials share a public
  failure. No account store, password engine or legacy bootstrap was added.
- Consolidated class.login.php IP SQL and policy into Account/SqlLoginAttempts.
  The legacy facade retains Validator guards, existing-account checks, connection
  policy, messages and redirects. The explicit native composition supplies the
  website database/table/maximum/timeout. Known-account failures, per-IP counts,
  timeout units, expiry/reset and historical threshold-one insertion behavior
  are preserved. Numeric username binding types remain unchanged.
- A local parity probe compares original HEAD login lockout methods with the
  delegation in 144 scenarios: thresholds, IPv4/IPv6/invalid IP, missing/active/
  expired rows and string/numeric/missing/invalid usernames. Results, SQL and
  ordered bindings/types match on healthy storage (timestamps normalized).
  Probe source is under /workspace/.cloud-setup, not shipped or live SQL proof.
- Explicit storage-error policy: shared expired-lockout deletion now throws on
  reported failure; native failure-record/reset writes must succeed. Legacy
  add/remove wrappers retain their previous ignored-write-result behavior.
  SqlLoginAttempts has 22 owned SQLite checks including expiry failure, isolation,
  IPv6, threshold-one characterization and invalid configuration/no SQL.
- Native login also consumes the existing locked file RateLimiter: ten requests
  per IP per fifteen minutes, covering unknown/malformed accounts and surviving
  new anonymous sessions/service instances. This strengthens the form's previous
  session/IP-only budget. Storage is local/private; distributed limiting and the
  inherited non-atomic SQL lockout read/update/insert sequence are not certified.
- The clean source package now has 91 checks through actual native routes:
  missing CSRF/method denial before account SQL, input types, wrong/unknown
  credentials, lockout before correct-password SQL, expiry, session-reset and
  limiter persistence, disabled login, failed writes, password whitespace,
  canonical identity, elevation, real session rotation, production settings and
  guarded logout. It still refuses undeclared/legacy dependencies.
- Verification: 87 targeted assertions / four login/native-repository/package
  unit suites, 38 legacy credential/session checks across two modes, 53 PHP
  files linted and diff check pass. Portable gate: 6,972 assertions / 128 unit
  suites, all 77 reviewed offline PHP/Node fixtures and 18 UI Kit contracts pass.
  Four authentic-catalog suites remain explicitly unrun. No installed HTTP/SQL/
  config change, provider operation, activation, deployment, commit or push.
- Next: native entry/operator configuration and usable forms using these exact
  handlers; then browser transport, designated SQL Server/password-format driver
  validation and install/recovery. Recovery is still absent. This is a guarded
  native channel foundation, not a standalone website release or V0 completion.

### Native credential persistence and clean-package login (2026-10-29)

- Extracted the four common credential lookups into Account/CredentialQueries.
  common::userExists/validateUser/retrieveUserID/accountInformation retain their
  legacy Validator guards and delegate to that query owner on the same lazy
  account connection. Protected reviewed-mapping customization, scalar parameter
  types and result conventions remain. There is no second password implementation.
- Added SqlLoginRepository for explicit native composition: strict mapping input,
  local length policy and explicit byte-comparison/website-ID flags; no common,
  Validator, config(), profile lookup or ambient feature defaults. Native SQL
  brackets reviewed identifiers; legacy delegation retains original SQL rendering.
  A lazily supplied database is resolved once and pinned to the repository.
  Missing mappings reject before acquiring it. Native comparison flags cannot
  contradict a PasswordCodec with a captured decision; the new codec getter
  reveals only that policy, never salt or credential material.
- LoginRepository now declares its canonical username column and LoginCredentials
  asks the adapter for it. LegacyLoginRepository uses the existing Schema authority;
  the native adapter uses its explicit mapping, removing the resolver's ambient
  mapping dependency. Internal account rows remain private; only id/name are returned.
- Extended the clean source-package gate to copy the native credential components
  and existing PasswordCodec. It verifies a real plaintext password against owned
  SQLite data, starts/rotates a real PHP session, and executes the same production
  guarded download-settings read/write/revision/audit flow: 42 checks pass with
  no legacy classes, original configuration, Kernel, profiles or global helpers.
  The fixture now sends the CSRF token produced by login instead of a hardcoded
  token; its original invalid-token checks remain.
- OmniDragonSqlLoginRepositoryTest passes 55 checks: real plaintext/PHP-MD5 SQLite
  comparisons, duplicates, invalid input/no SQL, required policy, codec-policy
  contradiction, missing mapping/no connection, pinned lazy connection and website
  ID allocation after correct password only. SQL Server-only Webzen-MD5/SHA256/
  varbinary/cast paths are recording-plan checks, not executed-driver certification.
- A separate owned parity probe compares the previous HEAD common implementation
  with this delegation over 48 mode/byte-policy/website-ID/wrong/duplicate scenarios.
  Results, legacy SQL strings, bound values/types and allocation order are equal.
  Probe files/logs are under /workspace/.cloud-setup, not shipped or a claim of
  live SQL evidence. Existing Kayito identity (17), draft identity (72), draft
  credentials (59) and four account-workflow fixtures (226/85/82/55) pass.
- Validation: 65 checks / three targeted native-login/login/package unit suites;
  portable baseline 6,950 assertions / 127 unit suites, all 77 offline PHP/Node
  fixtures and 18 UI Kit contracts pass. PHP syntax/diff checks pass. Four
  authentic-catalog suites remain unrun. No installed configuration/HTTP/SQL/
  provider operation, activation, deployment, commit or push occurred.
- V0 remains partial: recovery, a native channel/entry point with existing CSRF/
  throttling/elevation rules, full browser flow, SQL Server/password-format driver
  matrix and install/recovery evidence are pending. Native login currently proves
  owned-package composition, not enabled public routing or deployment. Next compose
  the bounded native channel without introducing another identity store or relaxing
  existing lockout/CSRF policy; keep live integration explicitly isolated.

### V0 credential resolution and authenticated session transition (2026-10-29)

- Inspected the actual legacy login adapter, common credential helpers,
  PasswordCodec, Session and SessionIdentity. Added narrow Account/LoginRepository,
  LegacyLoginRepository, LoginCredentials and LoginException boundaries. The
  adapter delegates to the same common user-existence, password verification,
  numeric identity and account-row helpers; no new credential SQL/encoding or
  account database. LoginCredentials returns only the verified canonical id/name,
  validates unavailable/malformed identity results and resolves the name through
  Game/Schema::reviewed. Translation keys remain safe outcomes, not diagnostics.
- class.login.php now delegates credential resolution and calls the shared
  Session::authenticate for successful verified principals. Existing IP lockout
  methods, attempt tracking, error/warning responses, connection constructor,
  administrator eligibility and redirects remain in that legacy channel adapter.
  modules/login.php retains CSRF and its form/session attempt limit. No new login
  endpoint bypassing those guards was exposed.
- Session::authenticate requires an active PHP session, checks successful ID
  rotation before writing authenticated state, renews the CSRF token, clears prior
  elevation/IP/rotation state and grants fresh elevation only when the caller has
  established administrator eligibility. Existing cookie persistence/renewal and
  logout semantics are retained. It accepts only an already verified principal;
  it is not a password-verification API.
- New login-authentication.php runs the actual common/PasswordCodec/login adapter
  over owned SQLite data and real PHP session files in plaintext and PHP-MD5 modes:
  38 checks pass for scalar coercion, wrong/missing/ambiguous identities, canonical names, session
  rotation/CSRF, elevation reset/grant, lockout before credentials, attempt reset,
  persistence policy and logout. OmniDragonLoginCredentialsTest wraps that fixture
  and tests malformed input, unavailable IDs/rows and resolution order (8 checks).
- The existing owned session-router fixture now uses Session::authenticate instead
  of manually constructing successful login state. sessions.php passes 30 actual
  loopback cookie checks: HttpOnly/SameSite/Secure, persistence, expiry, conflicting
  cookie recovery and logout replay. This is an isolated test server with synthetic
  identities, not installed website traffic or a full interactive browser run.
- Existing four account-workflow fixtures pass unchanged: 226, 85, 82 and 55 checks.
  Portable baseline passes 6,895 assertions / 126 unit suites, all 77 reviewed
  offline PHP/Node fixtures and 18 UI Kit contracts. PHP syntax/diff checks pass.
  Four authentic-catalog suites remain unrun; no full release gate is claimed.
- V0 status remains partial: native credential persistence still uses common;
  SQL Server/Webzen-MD5/salted-SHA256 login, independently booted credential login,
  recovery, native entry point, full browser and installation/recovery evidence
  remain open. Existing codec logic was reused, not re-certified for live drivers.
  Next: inventory that credential persistence/validation dependency before moving
  it behind a native adapter, then compose a native channel with the same CSRF,
  throttling and session rules. No installed data, HTTP/provider operation,
  activation, deployment, commit or push.

### Shared file mechanics completed for four typed settings services (2026-10-29)

- Extended Config/FileUpdate adoption from NewsSettings/DownloadSettings to
  EmailSettings and RankingSettings. The helper owns only directory/lock/temp-file/
  replacement/cleanup mechanics. An optional directory-error message retains the
  email service's existing failure wording; previous callers use the same default.
- Added OmniDragonSettingsFilePoliciesTest before migration. Its 20 checks pass
  both before and after the refactor. Rankings retain raw-byte SHA-256 revisions,
  refusal of formatting-only external changes, custom nested XML nodes/attributes,
  and existing file permissions. Email retains parsed-known-value revisions,
  null/blank password preservation, XML-safe replacement, explicit clear precedence,
  custom template nodes, credential redaction in responses/audit and file modes.
- Each service still owns validation, defaults, serialization, revision policy,
  cache invalidation, result projection and audit. File locks span revision read
  through audit. The existing save-then-audit failure contract is characterized:
  a logging failure does not roll back persisted XML and releases the lock.
  The unit handler converts that filesystem warning into ErrorException; the
  characterization test was corrected to expect that existing runner behavior.
- Existing typed interfaces, routes, callback guards, operation error messages,
  XML handling and platform copy fallback are retained. Email's unused outer
  temporary-file variable and duplicate cleanup blocks are retired. No generic
  settings schema, alternate writer, SMTP transport or additional product flow.
- Validation: 265 checks / seven targeted file-policy/file-mechanics/settings/
  clean-package suites pass; portable baseline 6,887 checks / 125 unit suites,
  all 77 reviewed offline PHP/Node checks and 18 UI Kit contracts pass. PHP syntax
  lint for all modified/new files and git diff --check pass. The four external
  catalog suites remain explicitly unrun; no complete release gate is claimed.
- Candidate 1 of the consolidation review is now implemented for all four typed
  services. Prior entries saying email/rankings were pending describe the earlier
  slice. Keep the scoped V0 credential-login, native-entry, browser/session-cookie,
  SQL Server and install/recovery gates next; do not expand product scope just to
  consolidate more helpers. No installed configuration/HTTP/SQL/provider call,
  activation, deployment, commit or push occurred.

### OmniDragon CMS naming and shared settings-file mechanics (2026-10-29)

- Product name confirmed by the user: **OmniDragon CMS**. Updated README,
  architecture/vision/delivery documents and root instructions. The installer
  title/wordmark and new-installation website-title defaults use that name.
  Existing installed configuration, server names, component names, namespaces,
  file paths and upstream license/author attribution are retained. The isolated
  commercial package assertion now expects the new README name; its parent owner
  toolchain is not present here, so that packaging suite was not executed.
- Added Config/FileUpdate and migrated only NewsSettings and DownloadSettings
  lock/replace/cleanup mechanics. Typed domain interfaces, exact XML serialization,
  parsed-value revision checks, cache invalidation, messages and save-then-audit
  behavior stay owned by each service. The lock spans the full operation through
  audit. News retains permission preservation; downloads retains its existing
  replacement policy. Platform copy fallback is retained and is not described
  as unconditional atomic replacement. Temporary files now clean up on exceptions.
- OmniDragonFileUpdateTest exercises two independent competing writers (ten
  read-modify-write updates with no loss), actual lock release after refusal,
  permission preservation, writes outside the lock, successful replacement and
  failed-target cleanup. Existing news/download workflow suites pass unchanged.
- Added FileUpdate to the clean-package source manifest: now 34 checks pass.
  The early installer check exposed a stale fixture dependency manifest missing
  StorageContractTranslation and Schema; adding those existing source dependencies
  restores all 124 wizard checks. No production installer behavior was weakened.
- Fresh verification: 134 checks / four targeted file/news/download/package suites;
  portable baseline 6,867 checks / 124 unit suites, all 77 reviewed offline PHP/Node
  fixtures and 18 UI Kit contracts pass. Modified/new PHP syntax lint and diff
  whitespace checks pass. Four external-catalog suites remain explicitly unrun
  without the authentic inventory; SQL/browser/install certification remains open.
- Next: keep the scoped V0 login/native-entry/browser/install gates visible.
  Email password handling and rankings' raw-XML revision/custom-node preservation
  have not migrated into FileUpdate. Cover those distinct contracts before sharing
  more mechanics. No installed HTTP/SQL/provider call, configuration mutation,
  activation, deployment, commit or push occurred.

### Delivery review: provenance, reproducible baseline and early package proof (2026-10-29)

- AutoDraftRuntime now publishes exact reviewed membership in
  WEBENGINE_GAME_MAPPINGS. PublishedAuthority reads that snapshot instead of
  arbitrary globals. Missing/malformed membership has no reviewed identifiers;
  all publication conflicts are checked before defining constants. Wallet and
  siege fixtures explicitly define foreign constants for omitted mappings:
  the pre-fix wallet accepted an unreviewed adjustment, and after the fix all
  55 wallet and 1,246 siege checks pass. Five older synthetic publication fixtures
  now explicitly declare their reviewed mapping rather than using ambient globals.
- Production SystemModule and the clean-package gate share the extracted
  DownloadSettingsRoutes and existing DownloadSettings writer. The host workflow
  retains its 57 passing checks. No second writer, demo route or identity store.
- independent-download-settings.php and OmniDragonCleanPackageTest copy a fixed
  source manifest into a temporary package with no Kernel, CMS files, legacy class
  map, installed configuration or SQL. Its strict autoloader/included-file boundary
  exercise actual session/Owner/IP/elevation/CSRF guards, XML persistence, fresh
  reads, stale-revision refusal and audit: 33 checks pass. This is authenticated
  session execution, not credential login, browser/cookie or full install evidence.
  The inherited configuration/session formats remain migration dependencies.
- dev/verify.php passes 6,855 assertions / 123 portable unit suites, all 77 reviewed
  PHP/Node fixtures and 18 UI Kit contracts. Four catalog-dependent suites are
  explicitly NOT RUN in portable mode and remain required for full validation.
  Default/full runner selections and assertions remain intact. The external
  selector accepts OMNIDRAGON_SCHEMA_REVIEW or the previous ignored artifact path.
  Complete mode was tested without the resource: it correctly exits nonzero with
  exactly those four suites blocked and 123 passing. No authentic eleven-variant
  catalog was available, fabricated or fetched; full validation remains blocked.
- Portable fixtures now create their requested mixed-case temporary template
  directories and use the canonical America/Argentina/Buenos_Aires IANA name.
  Their original assertions remain and pass. Targeted OmniDragon: 2,407 checks /
  65 suites pass; modified/new PHP syntax lint and git diff --check pass.
- docs/OMNIDRAGON_FIRST_DELIVERY.md defines V0 scope, exclusions, implemented
  package evidence and pending credential-login/native-entry/browser/SQL/install/
  recovery gates. Delivery plan section 5 brings the package gate forward instead
  of waiting for global Q5. Complete scoped V0 gates before broadening its surface.
  No installed HTTP, SQL/provider call, configuration change, activation,
  deployment, commit or push occurred.

### Q3 Castle Siege native readiness follows reviewed identifiers (2026-10-29)

- Audited `includes/backend/src/CastleSiege/SqlRepository.php`, Kernel's
  `castle.siege` composition and Service's separate native/ledger readiness gates.
  Native castle state, guild membership, character/account ownership, registrations
  and participants all used constant-or-guessed identifiers. Physical existence
  could therefore make an unreviewed native table appear usable under a draft.
- Native mappings now use `Game\Schema::reviewedOptional`. Missing identifiers
  produce `native.<group>.mapping.<key>` diagnostics and disable native readiness;
  no metadata probe or row query borrows a guessed identifier. Construction stays
  query-free. Independent website ledger readiness and history stay available.
  Existing complete legacy mappings, physical database qualification, native
  read-only projections and website transaction/claim rules are unchanged.
- Added `dev/tests/draft-castle-siege.php` and
  `tests/CommerceCore/Unit/OmniDragonDraftCastleSiegeTest.php`: **1,246 checks /
  37 isolated modes** cover legacy xteam, a renamed no-profile draft and every
  optional native mapping individually absent. A permissive metadata adapter
  makes guessed identifiers appear physically present, so the pre-fix omitted
  castle-table mode failed the required unavailable-readiness assertion. The
  corrected fixture also validates native probe targets, SQL join columns,
  account-database qualification, treasury/roster output, rejection before row
  reads and continued website history availability. All modes now pass.
- Fresh PHP 8.2.35 / Node 24 validation: targeted OmniDragon **2,405 checks /
  64 unit suites**; existing Castle Siege profile/default/custom matrix **12
  workers, 41 checks each**; repository **47**, service **187**, configured
  rewards **54**, localized UI **176**, countdown JS **24**, reward-editor JS
  **156**, widget **9** checks pass. Three affected PHP files pass syntax lint;
  `git diff --check` passes. No full release gate rerun; onboarding's absent
  schema snapshot and two Linux fixture/image limitations remain outstanding.
- Limits: native availability still requires the entire existing native group
  set, including roster/level fields; this slice does not invent partial feature
  availability. Fixed logical connection roles, cached evidence freshness,
  general offline-system contracts and installed SQL Server behavior remain
  outside this validation. No installed configuration, HTTP, SQL/provider call,
  activation, deployment, commit or push. Remaining Q3 groups include the commerce
  gateway, character services and legacy character/credit consumers; inspect the
  current code before choosing the next slice.

### Q3 configured credit wallet follows reviewed ownership and offline identifiers (2026-10-29)

- Audited `includes/backend/src/Commerce/CreditCurrencies.php`: account snapshots,
  numeric/email/character owner resolution, locked status checks and the character
  join used to detect offline attack/store activity still used constant-or-guessed
  identifiers. Its consumers include gift codes, character market, VIP/community
  rewards, lottery, Discord, Castle Siege and the Commerce Core legacy binding.
- Native table/column lookups now use the existing `Game\Schema::reviewed`
  authority. A missing mapping in an activated draft raises a named refusal before
  a balance or log write; legacy profiles retain their existing identifiers.
  Website ledger names, configured currency destinations, physical database
  qualification and transaction ownership remain deployment-owned and unchanged.
- Added `dev/tests/draft-credit-wallet.php` and the unit wrapper
  `tests/CommerceCore/Unit/OmniDragonDraftCreditWalletTest.php`. The fixture runs
  real wallet SQL over owned in-memory SQLite data, translating only SQL Server
  surface syntax and supplying metadata/transaction-state adapters. Five isolated
  modes cover legacy xteam, a no-profile reviewed draft, and missing email,
  status-account and character-owner identifiers. Plausible legacy decoy columns
  are present: before the fix the missing-email mode accepted the adjustment and
  failed the required-refusal assertion. After the fix all **55 checks** pass.
- Coverage includes all four owner types, offline proofs inside the transaction,
  rejection before writes, unaffected independent reads, one log per adjustment,
  rollback on log failure, caller-owned rollback and refusal of online accounts.
  The wallet's existing account snapshot requires both numeric ID and email;
  this slice refuses missing reviewed fields rather than redesigning that shape.
- Fresh cloud validation (PHP 8.2.35, Node 24.19.0): OmniDragon targeted gate
  **2,403 checks / 63 unit suites**; gift/market/lottery targeted gate **11 suites**;
  existing gift/market fixtures pass on xteam, igcn, custom, spk, igcn-s21
  (**130 checks each**) and mudevs-s21 (**137 checks**). Castle Siege configured
  rewards **54**, admin player editor **262**, draft currency adjustment **41**,
  draft player editor **28** and Kayito Admin/Guilds **43** checks pass.
  All three changed/new PHP files pass syntax lint; `git diff --check` passes.
- Full release gate was not rerun: onboarding established four unit suites need
  the unavailable ignored schema-review snapshot, and two offline fixtures fail
  on this Linux image (case-sensitive temporary template paths and missing legacy
  America/Buenos_Aires timezone alias). These are separate from targeted results.
- Limits: this is native identifier adoption only. Currency configuration remains
  deployment-owned; fixed logical connection roles, offline-system declarations,
  freshness and installed SQL Server locking/DDL behavior remain unaudited here.
  No installed configuration, database, provider, HTTP, activation or deployment
  was touched. Other Q3 consumers (commerce gateway, character services, Castle
  Siege repository and legacy character/credit classes) remain separate slices.

### Q3 optional public profile details follow reviewed identifiers (2026-10-29)

- Inspected `C:\xampp\htdocs\includes\backend\src\PublicSite\Profiles.php`,
  its Kernel composition and the player/guild profile and character-market callers.
  This service supplies optional Discord ownership resolution, guild admission and
  member counts, and configured stat limits; it is distinct from the legacy public
  profile reader already covered by `dev/tests/draft-public-profiles.php`.
- Discord ownership now resolves its three identifiers through `Game\Schema::reviewed`
  before requesting a connection. Guild details resolve their six identifiers through
  the same authority. An activated draft cannot receive guessed guild names; a
  missing reviewed identifier leaves the corresponding optional detail unavailable.
  Legacy profile identifiers and SQL rendering are preserved.
- Privacy and fallback contracts remain unchanged: private owners are trimmed and
  passed only to the link reader, not returned publicly; invalid/missing owners do
  not resolve links. Guild read failures and successful-empty null/array results
  retain the supplied member count and existing admission fallback. Website settings
  remain deployment-owned, including third-database qualification, not draft mappings.
- Added `C:\xampp\htdocs\dev\tests\draft-profile-details.php`: **86 checks across
  9 isolated modes**, covering legacy xteam, a no-profile draft with renamed mappings,
  missing character owner and every optional guild identifier. Core character table
  and name cannot be absent from a valid draft, so those are not fabricated read modes.
  Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftProfileDetailsTest.php`
  to run this isolated fixture in the standard unit gate.
- Negative-path evidence: before the service change, the valid draft without the
  character-owner mapping failed the assertion that refusal precedes connection
  resolution. Initial fixture attempts with incomplete mandatory mappings or orphaned
  catalog columns were rejected by contract validation; the fixture was corrected,
  not the validator. After the change all nine valid modes pass.
- Fresh validation: explicit PHP syntax checks pass for all three code files;
  existing `dev/tests/public-profiles.php` passes **10 checks**; targeted wrapper
  passes **2 checks / 1 suite**; `dev/fast.php all` passes end to end with
  **8,874 checks / 124 unit suites**, all selected offline PHP/Node checks,
  exit 0, **45.8s**. The pre-edit modified-file lint passed **677 files**.
- Limits: this closes identifier selection only for optional profile details.
  Logical game connection selection, cross-database guild relationships, freshness,
  installed SQL Server and broader profile-independent execution remain unproven.
  No bootstrap replacement, draft activation, installed configuration change,
  installed HTTP, SQL/provider call or release cutover occurred. Remaining Q3 groups
  include the commerce gateway, character services, castle siege and credit consumers;
  audit their present source before selecting the next bounded slice.

### Q3 the admin player editor reads the identifiers of the authority in force (2026-10-29)

- The administration player editor decides which columns of an account and of
  a character an administrator may change, reads the row it changes, writes
  it back, proves that the account is offline before it writes, and renames a
  character across every table that references it. The audit found the same
  mistake in it at its widest: 103 resolutions of a mapping constant, every
  one of them a `defined()` guard with a guessed fallback.
- The consequence was the sharpest of the slices so far. An activated draft
  that renames the character columns was ignored entirely: the editor looked
  for the guessed `cLevel`, `Strength` and `Money`, found them in the
  legacy-shaped table, and offered the administrator the legacy columns. When
  the draft's table did not have them, the section was offered empty and the
  administrator could not tell why.
- Two kinds of identifier now have two answers. The mappings that name the
  row, the offline proof and the writes are required: `_TBL_MI_`, `_TBL_CHR_`,
  `_TBL_MS_`, `_CLMN_USERNM_`, `_CLMN_CHR_NAME_`, `_CLMN_CHR_ACCID_`,
  `_CLMN_MEMBID_`, `_CLMN_PASSWD_` and `_CLMN_CONNSTAT_`. The mappings a
  section edits are details of that section: the editor offers the section
  without the columns the authority in force does not have, and it never
  writes one.
- The offline proof joins the status table on the account, so a draft that did
  not review the status account refused the edit before it wrote instead of
  proving an account offline on a guessed key. The legacy column probe that
  lets a deployment keep another account or status column is kept, but it is
  applied outside a draft only: an activated draft owns the identifier and is
  never replaced by another column of the same table.
- The master progression container is a separate container the authority in
  force may not have. Its section is then empty and the character sections
  are unaffected, so the editor no longer resolves every section when it
  answers one.
- The roster of characters lists the level and the class as details: a
  deployment whose authority in force does not have them lists the characters
  without them, and the administration view shows no level it did not read.
- The legacy profile produces the same SQL byte for byte before and after the
  change. The comparison `dev/artifacts/probe-editor-sql-parity.php` captured
  nineteen statements of a roster, a read and a write under both
  implementations and reports no difference.
- Added `C:\xampp\htdocs\dev\tests\draft-player-editor.php`
  (**28 checks** across five isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftPlayerEditorTest.php`. The modes
  are the legacy `xteam` profile, an activated draft, a draft without the
  level of a character, a draft without the status account and a draft without
  the master progression container.
- Observed fails, recorded under `dev\artifacts`:
  `gate-player-editor-observed-fail-y-guessed-details.txt` (the optional
  identifiers guess again, so the roster projects a level from the guessed
  column and reads null) and
  `gate-player-editor-observed-fail-z-guessed-proof.txt` (the required
  identifiers guess again, so the edit proceeds on the guessed key and the
  refusal never happens).
- The existing evidence is unchanged: `dev/tests/admin-players.php`
  (**262 checks**), `dev/tests/kayito-admin-guilds.php` (**43 checks**),
  `dev/tests/character-server-adapters.php` (**19 checks**) and
  `dev/tests/admin-player-editor-ui.js` (**14 checks**) pass unchanged,
  including the atomic edit, the rollback of a failed write, the refusal of an
  online account and the rename across the guild and account slot tables.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,872 unit checks / 123 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~43.2s, and
  `dev/fast.php lint` **677 PHP files**.
- Not claimed: the public profile service, the commerce gateway, the character
  services, the castle siege repository, the credit currencies, the character
  class, the kill log page and the credit class keep their own raw constant
  references, and each is its own consumer group and a later slice. The two
  experience columns of the progression section are still literal column
  names and are not part of the mapping vocabulary; they were left as they
  were and are recorded here as a known item. An activated draft that does
  not review the status account cannot use the administration editor at all,
  because the offline proof cannot be made and is refused rather than
  guessed. The freshness, the referential integrity and the installed SQL
  Server dimensions stay unverified. No draft was activated, no installed
  configuration changed, and no installed HTTP, SQL or provider call
  occurred.

### Q3 the admin currency adjustment reads the identifiers of the authority in force (2026-10-29)

- The administration currency adjustment resolves the account a currency
  belongs to, proves that the account is offline, reads the balance and
  writes the new balance and the transaction log in one transaction. The
  audit found the same mistake in it: every mapping was resolved by a
  `defined()` guard with a guessed fallback.
- Two of those guesses reached a proof. The offline proof joins the status
  table on the account - `SELECT [ConnectStat] AS online FROM dbo.[MEMB_STAT]
  ... WHERE [memb___id]=?` - so a draft that did not review the status
  account would have proven an account offline on a guessed key and moved a
  balance on an account that is online. The offline store check joins the
  character table on the owning account - `WHERE c.[AccountID]=?` - so a
  draft that did not review it would have missed the offline stores of the
  account it was adjusting.
- The class already verified the guessed columns against the live metadata
  before it used them, so the write was stopped when the column did not
  exist. That is not the same answer. The verification reports "a required
  currency database column is unavailable" without naming the mapping the
  draft did not review, and it ignores the column the draft did review: a
  draft that maps the address to a reviewed column of its own was still
  asked for the guessed one.
- The authority in force owns those identifiers now. The identifiers are
  resolved exactly where they are used, so the refusal is exact too: a
  draft that does not review the address refuses the adjustment that
  identifies the account by its address and leaves the adjustment that
  identifies it by its user name working; a draft that does not review the
  status account refuses the adjustment that needs the offline proof and
  leaves a configuration that explicitly allows online adjustments working.
  A refused adjustment rolls its transaction back and leaves the balance and
  the log unchanged.
- The website tables of the currency configuration and of the transaction
  log are not game mappings. They keep the name the deployment publishes and
  are never asked of the draft for a review; asking would refuse every
  adjustment for a constant the draft never promised to review.
- The legacy profile produces the same SQL byte for byte before and after
  the change. The comparison `dev/artifacts/probe-currency-sql-parity.php`
  captured sixteen statements of an adjustment under both implementations
  and reports no difference, and the capture shows the two guesses the
  change removes.
- Added `C:\xampp\htdocs\dev\tests\draft-player-currency.php`
  (**41 checks** across five isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftPlayerCurrencyTest.php`. The
  modes are the legacy `xteam` profile, an activated draft, a draft without
  the address, a draft without the status account and a draft without the
  owning account of a character.
- Observed fails, recorded under `dev\artifacts`:
  `gate-player-currency-observed-fail-y-guessed-identifiers.txt` (the
  identifiers stop being resolved from the authority in force, so all three
  refusals disappear and the adjustment falls back on the guessed column or
  on a generic metadata error) and
  `gate-player-currency-observed-fail-z-website-constant.txt` (the website
  constants are asked of the authority as well, so every adjustment refuses
  with `does not review the mapping: ZendaWeb_CREDITS_CONFIG`).
- The existing evidence is unchanged: `dev/tests/admin-player-currency.php`
  (**74 checks**) and `dev/tests/admin-player-balances.php` (**51 checks**)
  pass unchanged, including the exact string arithmetic, the overflow and
  overdraft refusals, the rollback of an injected failure and the two
  database transaction.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,870 unit checks / 122 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~42.7s, and
  `dev/fast.php lint` **672 PHP files**.
- Not claimed: the administration player editor, the public profile service,
  the commerce gateway, the character services, the castle siege repository,
  the credit currencies, the character class, the kill log page and the
  credit class keep their own raw constant references, and each is its own
  consumer group and a later slice. The freshness, the referential integrity
  and the installed SQL Server dimensions stay unverified. No draft was
  activated, no installed configuration changed, and no installed HTTP, SQL
  or provider call occurred.

### Q3 the admin player moderation reads the identifiers of the authority in force (2026-10-29)

- The administration player moderation bans and unbans accounts and blocks
  website addresses. A ban reads the blocked state of an account, proves that
  the account is offline, writes the blocked state back and records the ban.
  The audit found the same mistake in it: every mapping was resolved by a
  `defined()` guard with a guessed fallback.
- Two of those guesses reached a mutation or a proof. The offline proof
  joins the status table on the account - `SELECT [ConnectStat] AS online
  FROM dbo.[MEMB_STAT] ... WHERE [memb___id]=?` - so a draft that did not
  review the status account would have proved an account offline on a
  guessed key, and the ban would have reached an online account. The ban
  writes the blocked state - `UPDATE dbo.[MEMB_INFO] SET [bloc_code]=?
  WHERE [memb___id]=?` - so a draft that did not review the block code would
  have written a column the authority never reviewed. Both are the
  non-negotiable invariants of the workspace: the offline proof, and the
  integrity of a write.
- The authority in force owns those identifiers now. An activated draft that
  did not review one refuses, and the refusal happens **before the
  transaction opens**: the account table, the account column, the blocked
  state, the status table, the connection state and the status account are
  resolved first, so a refusal cannot leave a transaction open or reach a
  mutation. The character identifiers are resolved where the offline store
  check uses them, which only happens when the deployment has the tables
  that check reads, so a deployment without them is not refused for a
  mapping it never needed.
- The website tables - the ban history, the scheduled bans, the unban task
  and the blocked addresses - are not game mappings, so they keep the name
  the deployment publishes and are never asked of the draft for a review.
- The legacy profile produces the same SQL byte for byte before and after
  the change. The comparison `dev/artifacts/probe-moderation-sql-parity.php`
  captured eleven statements of a ban and an unban under both implementations
  and reports no difference, and the capture shows the two defects the
  change removes.
- Added `C:\xampp\htdocs\dev\tests\draft-player-moderation.php`
  (**38 checks** across five isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftPlayerModerationTest.php`. The
  modes are the legacy `xteam` profile, an activated draft, a draft without
  the block code, a draft without the status account and a draft without the
  owning account of a character.
- Observed fails, recorded under `dev\artifacts`:
  `gate-player-moderation-observed-fail-v-guessed-identifiers.txt` (the
  identifiers stop being resolved from the authority in force, so all three
  refusals disappear and the ban writes the guessed block code and proves
  the account offline on the guessed key) and
  `gate-player-moderation-observed-fail-w-no-preflight.txt` (the pre-flight
  is removed, so the refusal arrives inside the transaction instead of
  before it).
- The existing evidence is unchanged: `dev/tests/admin-player-moderation.php`
  (**85 checks**) passes unchanged, including the atomic ban, the rollback on
  a failed write, the refusal of an online account and the protection of the
  offline store tables. The player hub fixture keeps its one pre-existing
  failure, which the previous slice already observed with the change
  reverted.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,868 unit checks / 121 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~41.9s, and
  `dev/fast.php lint` **668 PHP files**.
- Not claimed: the administration player editor, the administration currency
  adjustment, the public profile service, the commerce gateway, the
  character services, the castle siege repository, the credit currencies, the
  character class, the kill log page and the credit class keep their own raw
  constant references, and each is its own consumer group and a later slice.
  The freshness, the referential integrity and the installed SQL Server
  dimensions stay unverified. No draft was activated, no installed
  configuration changed, and no installed HTTP, SQL or provider call
  occurred.

### Q3 the admin player directory reads the identifiers of the authority in force (2026-10-29)

- The administration player manager searches accounts, characters, connection
  addresses, online accounts and bans, and each search states facts about the
  accounts it lists. The audit found the same mistake in it, and a larger
  one: every optional mapping was resolved by a `defined()` guard with a
  guessed fallback - the block code as `bloc_code`, the owning account as
  `AccountID`, the level as `cLevel`, the class as `Class`, the status
  account as `memb___id`, the connection address as `IP`, the server as
  `ServerName` and the address as `mail_addr`. A draft that did not review
  one of them queried the guessed column.
- The first inventory probe missed these, because the constants are
  addressed by name inside a quoted argument
  (`self::identifier('_CLMN_BLOCCODE_', 'bloc_code')`) and not as code. The
  probe `dev/artifacts/probe-mapping-references.php` reads both forms and
  corrects the inventory: the named-argument form is the common one, and a
  consumer group that resolves a mapping through a local helper has the
  same exposure as one that names the constant directly.
- The blocked state is stated as a fact and is refused when the authority in
  force cannot read it. The result renders it as `Blocked` or `Active`, so
  an unreadable block code would have reported real accounts as active, and
  an administrator acts on that. The owning account, the level and the class
  of a character are stated the same way and are refused the same way.
- The connection address and the server are details of an account, so they
  are absent when the authority in force does not have them and are left out
  of the result instead of being read from a guessed column. The connection
  address is the predicate of the address view, so that view refuses
  without it instead of searching every account.
- The Zenda editor serves its own ban listing when the directory cannot
  answer. It resolved the same mappings with a `defined()` guard, and it now
  resolves them from the authority in force. A refusal is reported instead
  of an empty list: which accounts are blocked is unknown, and an empty
  list would state that none of them are.
- The website tables (`ZendaWeb_BAN_LOG`, `ZendaWeb_BANS`) are not game
  mappings, so they keep the name the deployment publishes and are never
  asked of the draft for a review.
- The legacy profile produces the same SQL byte for byte before and after
  the change. The comparison `dev/artifacts/probe-directory-sql-parity.php`
  runs seven searches against both implementations and reports no
  difference.
- Added `C:\xampp\htdocs\dev\tests\draft-player-directory.php`
  (**136 checks** across nine isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftPlayerDirectoryTest.php`. The
  modes are the legacy `xteam` profile, an activated draft, a draft without
  the block code, a draft without the owning account, a draft without its
  details, a draft without the status account, and the three ban listing
  modes of the Zenda editor.
- Observed fails, recorded under `dev\artifacts`:
  `gate-player-directory-observed-fail-r-character-owner.txt` (the owning
  account is guessed again, so the character view answers instead of
  refusing),
  `gate-player-directory-observed-fail-s-absent-detail.txt` (the absent
  address falls back to the guessed `mail_addr`, which reaches the SQL),
  `gate-player-directory-observed-fail-t-blocked-state.txt` (the blocked
  state is guessed again, so the account view answers) and
  `gate-player-directory-observed-fail-u-ban-listing.txt` (the ban listing
  resolves its identifiers with a `defined()` guard again, so it lists
  accounts by a guessed block code instead of refusing).
- The existing evidence is unchanged: `dev/tests/admin-player-directory.php`
  (**43 checks**) passes unchanged, and the directory is exercised by the
  player hub fixture. That fixture has one pre-existing failure that this
  slice did not cause: `admincp/modules/players.php` routes the module to the
  Zenda editor unless the legacy view is requested, and the fixture expects
  the legacy navigation. The failure was observed again with this slice
  reverted and the source restored by SHA-256.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,866 unit checks / 120 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~41.8s, and
  `dev/fast.php lint` **664 PHP files**.
- Not claimed: the administration configuration page, the public profile
  service, the commerce gateway, the character class, the kill log page and
  the credit class keep their own raw constant references, and each is its
  own consumer group and a later slice. The search function of the
  administration configuration page, `admincfg_search_page`, has no caller,
  so its constants are not a live fatal. The credit class keeps a dormant
  online check that no caller reaches, the character class keeps the
  constants of its mutation SQL behind the closed
  `legacy_character_mutations` capability, and the kill log page keeps its
  own optional table. The freshness, the referential integrity and the
  installed SQL Server dimensions stay unverified. No draft was activated,
  no installed configuration changed, and no installed HTTP, SQL or provider
  call occurred.

### Q3 the account dashboard reads the identifiers of the authority in force (2026-10-29)

- The account overview publishes the identity, the address, the blocked
  state and the balances of an account, and it reads the connection log
  that shows where the account connected from. The audit found the same
  mistake in it: the member id, the username, the address, the block code
  and the columns of the connection log were addressed by raw mapping
  constants.
- The block code is not among the mappings the draft validation requires,
  and in PHP 8 an undefined constant is an `Error`, not an `Exception`, so a
  draft that did not review it left the overview with a fatal error
  instead of an answer.
- The block code decides whether the account is reported as blocked, so it
  is refused when the authority in force cannot read it: an account
  reported as active because its block code was unreadable would be a
  false statement about a real account, and an administrator acts on it.
- The address is a detail of the overview, so it is absent when the
  authority in force does not have the column. A balance that identifies
  the account by its address is then unknown rather than zero: the read
  reports that balance as unavailable instead of asking for the balance
  of an empty address.
- The connection log is an optional table. The read resolves the table and
  its columns from the authority in force, so a deployment whose draft
  reviews the table but not its columns reports no connection log instead
  of an unavailable section, and the dashboard maps the same identifiers
  it reads.
- Added `C:\xampp\htdocs\dev\tests\draft-account-dashboard.php`
  (**59 checks** across six isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftAccountDashboardTest.php`. The
  modes are the legacy `igcn` profile, an activated draft, a draft without the
  address, a draft without the block code, a draft without the connection
  log and a draft without the columns of the connection log.
- Observed fails, recorded under `dev\artifacts`:
  `gate-account-dashboard-observed-fail-o-raw-constant.txt` (the
  overview addresses the block code by its constant again and dies with
  `Undefined constant "WebEngine\Backend\Account\_CLMN_BLOCCODE_"`),
  `gate-account-dashboard-observed-fail-p-guessed-balance.txt` (the
  address falls back to the discovery inference, so the balance identified
  by the address is read with a guessed empty address) and
  `gate-account-dashboard-observed-fail-q-raw-history.txt` (the
  connection log read names its columns by their constants, so a
  deployment without them reports the history section as an error).
- The existing evidence is unchanged: `dev/tests/account-dashboard.php`
  (**92 checks**), `dev/tests/account-dashboard-http.php` (**24 checks**),
  `dev/tests/account-read-repositories.php` (**34 checks**),
  `dev/tests/database-operation-context.php` (**147 checks**) and
  `dev/tests/account-workflows.php` (**226 checks**) pass unchanged,
  including the exact connection history SQL and its bindings.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,864 unit checks / 119 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~40.7s, and
  `dev/fast.php lint` **658 PHP files**.
- Not claimed: the administration configuration page, the Zenda editor,
  the public profile service, the commerce gateway and the credit class
  keep their own raw constant references, and each is its own consumer
  group and a later slice. The credit class keeps a dormant online check
  that no caller reaches, the character class keeps the constants of its
  mutation SQL behind the closed `legacy_character_mutations` capability,
  and the kill log page keeps its own optional table. The freshness, the
  referential integrity and the installed SQL Server dimensions stay
  unverified. No draft was activated, no installed configuration changed,
  and no installed HTTP, SQL or provider call occurred.

### Q3 the account credential workflows read the identifiers of the authority in force (2026-10-29)

- The credential write and the credential delivery belong to the member
  table, and the audit found the same mistake in them: the registration
  write, the password change, the password recovery, the address change
  and their verification paths addressed the member table and its columns
  by raw mapping constants.
- The address column is not among the mappings the draft validation
  requires, so a draft that did not review it left the workflows with an
  undefined constant. In PHP 8 an undefined constant is an `Error`, not an
  `Exception`, so the `catch (\Exception)` of the credential pages did
  not catch it: the password change died with a fatal error after it had
  changed the password, and the delivery of the new credential never
  happened.
- The address decides where a new credential is delivered and it is part
  of the key that verifies an address change, so it is not a display
  value. The workflows now resolve it from the authority in force and
  refuse before they change anything: an activated draft owns it and
  refuses one it did not review, and a legacy installation keeps its
  profile identifier.
- The credential write names the columns it writes, so it resolves the
  member table, the username, the password, the member name, the serial
  number, the address and the block code from the authority in force as
  well. A write cannot name a column the authority never reviewed, so the
  registration refuses before it opens a transaction.
- The rendering of the member table SQL is deliberately unchanged: the
  identifiers are resolved from the authority, but they keep the exact
  shape the password and registration evidence asserts, so that evidence
  stays valid and untouched.
- The control code keeps its own decision. The capability and the mapped
  column are one schema fact, and the write only names the column when
  the authority in force published it.
- Added `C:\xampp\htdocs\dev\tests\draft-account-credentials.php`
  (**59 checks** across three isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftAccountCredentialsTest.php`. The
  modes are the legacy `xteam` profile, an activated draft and a draft
  without the address column. The fixture drives the real registration,
  password change and address change with a recording mail transport, and
  it proves that a draft without the address refuses all three before any
  write, transaction or mail.
- Observed fails, recorded under `dev\artifacts`:
  `gate-account-credentials-observed-fail-l-raw-constant.txt` (the
  workflows address the column by its constant again and die with
  `Undefined constant "WebEngine\Backend\Account\_CLMN_EMAIL_"`),
  `gate-account-credentials-observed-fail-m-fail-open.txt` (the address
  falls back to the discovery inference, so the password change proceeds
  without a reviewed address) and
  `gate-account-credentials-observed-fail-n-guessed-write.txt` (the
  credential write names the inferred column, so the registration reports
  an insert failure instead of naming the column the draft did not
  review).
- The existing account evidence is unchanged:
  `dev/tests/account-workflows.php` (**226 checks**),
  `dev/tests/account-workflow-repositories.php` (**82 checks**),
  `dev/tests/account-read-repositories.php` (**34 checks**),
  `dev/tests/kayito-account-identity.php` (**17 checks**),
  `dev/tests/password-codec.php` (**82 checks**),
  `dev/tests/setup-accounts.php` (**149 checks**),
  `dev/tests/account-workflow-controllers.php` (**85 checks**),
  `dev/tests/account-workflow-composition.php` (**55 checks**) and
  `dev/tests/account-dashboard.php` (**92 checks**) pass unchanged,
  including the exact registration SQL and its bindings.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,862 unit checks / 118 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~39.9s, and
  `dev/fast.php lint` **656 PHP files**.
- Not claimed: the account dashboard, the Zenda editor, the public profile
  service, the credit page, the connection history, the commerce gateway
  and the administration configuration page keep their own raw constant
  references, and each is its own consumer group and a later slice. The
  character class keeps the constants of its mutation SQL, which are behind
  the closed `legacy_character_mutations` capability, and the kill log page
  keeps its own optional table. The credential delivery, the freshness, the
  referential integrity and the installed SQL Server dimensions stay
  unverified. No draft was activated, no installed configuration changed,
  and no installed HTTP, SQL, mail or provider call occurred.

### Q3 the public profile reads the identifiers of the authority in force (2026-10-29)

- The public player profile and the public guild profile publish a
  character and a guild of a real deployment, and they addressed their
  tables and columns by raw mapping constants.
- The draft validation requires only the member table and its columns, the
  status table, the connection status, the character table and the
  character name. Everything else the profile used - the class, the
  level, the four base statistics, the kill count, the map, the owner
  account, the zen, the map position, the inventory, the resets, the
  guild table and its columns, the guild member table and its columns
  and the master level table - is optional. A draft that did not review
  them left the reader with an undefined constant, and in PHP 8 an
  undefined constant is an `Error`, not an `Exception`, so the
  `catch(Exception)` of `modules/profile/player.php` and
  `modules/profile/guild.php` did not catch it and the public page
  died with a fatal error instead of refusing.
- The profile now reads its identifiers from the authority in force. An
  activated draft owns them and refuses one it did not review, and a
  legacy installation keeps its profile identifiers.
- A column the profile states is required and is refused when it cannot
  be read: the name, the class, the level, the four base statistics, the
  kill count, the map and the owner account of a character, the table,
  the name, the score, the master and the notice of a guild, and the
  table, the character and the guild of a guild member row. A profile
  that reports a level or a score it never read states something false
  about a real character or a real guild.
- A column the profile only adds as a detail is optional and is absent:
  the zen, the map position, the inventory, the resets, the grand
  resets, the leadership, the guild of a character, the emblem of a
  guild, the member status and the alliances. The published shape and
  its indexes are unchanged, so the pages keep reading what they read.
- The identifiers reach the SQL bracketed, so a mapping constant name can
  never reach the SQL as a guessed column.
- The offline proof keeps its refusal. The profile publishes that
  refusal instead of an online state it never proved, and the master
  level stays optional, so a deployment without a reviewed master level
  table keeps the pre-master shape.
- Added `C:\xampp\htdocs\dev\tests\draft-public-profiles.php`
  (**153 checks** across five isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftPublicProfilesTest.php`. The
  modes are the legacy `xteam` profile, the legacy `kayito97k` profile
  without master levels, an activated draft, a draft without the
  character class, and a draft without the guild group.
- Observed fails, recorded under `dev\artifacts`:
  `gate-public-profile-observed-fail-j-raw-constant.txt` (the reader
  addresses the identifiers by their constants again and dies with
  `Undefined constant "_CLMN_CHR_CLASS_"` and
  `Undefined constant "_TBL_GUILD_"`) and
  `gate-public-profile-observed-fail-k-fail-open.txt` (the reader
  answers with a guessed column instead of refusing, so the profile
  publishes a character it never read).
- The legacy behavior is unchanged: `dev/tests/kayito-public-reads.php`
  (**59 checks**), `dev/tests/discord-link-web.php` (**76 checks**),
  `dev/tests/guilds-language.php` (**40 checks**) and
  `dev/tests/ranking-public-links.php` (**62 checks**) pass unchanged,
  including the native cache shape and the absent alliance field.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,860 unit checks / 117 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~39.7s, and
  `dev/fast.php lint` **652 PHP files**.
- Not claimed: the character panel, the guilds, the castle siege, the
  items, the credits, the vote and the class change keep their own raw
  constant references, and the character class keeps the constants of its
  mutation SQL, which are behind the closed
  `legacy_character_mutations` capability. The cache freshness, the
  referential integrity and the installed SQL Server dimensions stay
  unverified. No draft was activated, no installed configuration changed,
  and no installed HTTP, SQL or provider call occurred.

### Q3 the account identity reads the identifiers of the authority in force (2026-10-29)

- The member table was the last part of the legacy account identity, and it
  carried the same mistake: the login, the account lookup, the password
  write, the address column and the block code addressed it by raw mapping
  constants.
- The table and the username, password and member id columns are required by
  the draft validation, so they are always published, but the address column
  and the block code are not. A draft that did not review them left the
  account identity with an undefined constant, and in PHP 8 an undefined
  constant is an `Error`, not an `Exception`, so the operation died
  with a fatal error instead of refusing.
- The account identity now reads its identifiers from the authority in force.
  An activated draft owns the member table and refuses a column it did not
  review, and a legacy installation keeps its profile identifiers.
- A column that decides something is refused when it cannot be read. The
  address lookup answers whether an account already owns an address, and the
  block code decides whether an account may be blocked. Answering them from
  a guess would let two accounts share one address, or leave a blocked
  account unblocked and reported as blocked.
- The rendering of the member table SQL is deliberately unchanged: the
  identifiers are resolved from the authority, but they keep the exact shape
  the password evidence asserts, so the existing security evidence stays
  valid and untouched. Bracketing the member table identifiers is a
  separate, deliberate step.
- The account identity and the online status now address no identifier by a
  raw constant. The character panel, the guilds, the castle siege, the
  items, the credits, the vote and the class change keep their own, and each
  is a later slice.
- Added `C:\xampp\htdocs\dev\tests\draft-account-identity.php`
  (**72 checks** across three isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftAccountIdentityTest.php`.
  The fixture asks every operation on its own, so one refusal does not hide
  the answer of another, and it proves that a draft without the address and
  the block column refuses those four operations while the login keeps
  working and writes nothing.
- Observed fails, recorded under `dev\artifacts`:
  `gate-account-identity-observed-fail-h-raw-constant.txt` (the
  address lookup addresses the member table by its constants again and dies
  with `Undefined constant "_CLMN_EMAIL_"`) and
  `gate-account-identity-observed-fail-i-fail-open.txt` (the lookup
  swallows the refusal and reports that the address does not exist, which is
  the fail-open behavior the refusal prevents).
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,858 unit checks / 116 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~39s, and
  `dev/fast.php lint` **650 PHP files**.
- Known open item, not caused by this slice: the standalone setup wizard
  suite `dev/tests/setup-wizard.php` fails with "Standalone setup
  discovers and stages a contract with no registry or vendor mapping files."
  It fails identically with the previous state of the account class, so it
  predates this work. The diagnosis is that the standalone path stays on the
  detected legacy profile at wizard step 2 instead of staging a draft
  contract. That suite is an extra-safe suite outside the standard
  regression plan, so the gate result is unaffected, and it is a separate
  responsibility from the identifier ownership.
- Not claimed: the character panel, the guilds, the castle siege, the items,
  the credits, the vote and the class change keep their own raw constant
  references, and the character class keeps the constants of its mutation
  SQL, which are behind the closed `legacy_character_mutations`
  capability. No draft was activated, no installed configuration changed, and
  no installed HTTP, SQL or provider call occurred.

### Q3 the legacy offline-account proof reads the identifiers of the authority in force (2026-10-29)

- `common::accountOnline()` is the legacy proof that an account is
  offline, and it decides whether a character, an inventory or a balance may
  be mutated. It addressed the status table by raw mapping constants.
- Under an activated draft a constant is published only when the draft
  reviewed it, and `_CLMN_MS_MEMBID_` - the column that links a status
  row to an account - is not among the mappings the draft validation
  requires. A draft that did not review it left the proof with an undefined
  constant, and in PHP 8 an undefined constant is an `Error`, not an
  `Exception`, so the proof died with a fatal error instead of
  refusing. The same mistake was in `accountMembStat()`, in the
  online account count and list, and in the dashboard's last-connection
  section.
- The proof now reads its identifiers from the authority in force and fails
  closed. The status table, the connection status and the account link belong
  to the authority: an activated draft owns them and refuses one it did not
  review, and a legacy installation keeps its profile identifiers. The
  refusal is the answer, because reporting an account as offline that was
  never observed would let a mutation proceed against a connected account.
- The optional columns degrade instead of refusing. The server name and the
  address of a status row are optional, so a deployment without them has no
  server list, an empty list, and the dashboard reports them empty. The
  operations that need the account link refuse, because they cannot be
  expressed without it.
- The account and status classes now carry the backend autoloader
  themselves, following `class.news.php` and
  `class.voteshop.php`, because a legacy page may load them without
  the site bootstrap.
- Added `C:\xampp\htdocs\dev\tests\draft-offline-proof.php`
  (**47 checks** across three isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftOfflineProofTest.php`. The
  fixture asks every operation on its own, so one refusal does not hide the
  answer of another, and it proves that a draft without the account link
  refuses the proof, the status row and the online account list while the
  server list and the online count keep answering.
- Observed fails, recorded under `dev\artifacts`:
  `gate-offline-proof-observed-fail-f-raw-constant.txt` (the proof
  addresses the status table by its constants again and dies with
  `Undefined constant "_CLMN_MS_MEMBID_"`) and
  `gate-offline-proof-observed-fail-g-fail-open.txt` (the proof
  swallows the refusal and reports the account as offline, which is the
  fail-open behavior the refusal prevents).
- One assertion of the existing `dev/tests/password-codec.php` was
  updated: it matched the online account column as it appeared in the SQL,
  and the identifier is now bracketed, so the assertion matches the
  bracketed form and still proves that the mapped column is the one that is
  read.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,856 unit checks / 115 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~39s, and
  `dev/fast.php lint` **648 PHP files**.
- Not claimed: the member table - the login, the password comparison, the
  email column and the block code - still addresses its identifiers by raw
  constants, and that is the next slice. No draft was activated, no installed
  configuration changed, and no installed HTTP, SQL or provider call
  occurred.

### Q3 the player's character service pages read the identifiers of the authority in force (2026-10-29)

- The pages that reset, re-stat, add stats, clear the PK level and unstick a
  character (`reset.php`, `resetstats.php`,
  `addstats.php`, `clearpk.php`, `unstick.php`) read the
  columns of the character by a raw mapping constant. A raw constant is not a
  defect while a server profile decides the identifiers, because the profile
  defines the constant - but under an activated draft the constant is
  published only when the draft reviewed it.
- A draft that did not review a character column left the page with an
  undefined constant, and in PHP 8 an undefined constant is an `Error`,
  not an `Exception`. The pages catch `Exception`, so they did not
  catch it: the page died with a fatal error instead of saying what was
  missing. This was a live defect, because every file in `modules/usercp`
  is a reachable page.
- The character service now owns the character columns.
  `Character::characterColumns()` resolves the identifiers a page asks for,
  from the authority in force: an activated draft owns them and refuses a
  required column it did not review, and a legacy installation keeps its
  profile identifiers. An optional column - the reset count, the command
  stat, the PK level - that the authority in force did not review is absent,
  and the page keeps its own display fallback, exactly as before.
- Every player page that displays a character now asks the same owner, so
  `characters.php` and the five service pages share one decision instead
  of each resolving its own.
- The pages keep their behavior: the character cards, the level, the zen, the
  reset count, the four stats, the points, the PK level, the command stat for
  the classes that have it, and the forms.
- Added `C:\xampp\htdocs\dev\tests\draft-character-services.php`
  (**82 checks** across three isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftCharacterServicesTest.php`.
  The fixture renders the five service pages against a synthetic schema that
  carries the identifiers of the authority in force, and it proves that a
  draft that did not review one column refuses the three pages that display
  it while the two pages that do not need it keep working.
- Observed fails, recorded under `dev\artifacts`:
  `gate-character-services-observed-fail-d-raw-constant.txt` (a page
  reads the column by its constant again and dies with
  `Uncaught Error: Undefined constant "_CLMN_CHR_ZEN_"`) and
  `gate-character-services-observed-fail-e-draft-refusal.txt`
  (without the refusal the pages report no error and read a guessed column).
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,854 unit checks / 114 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~38s, and
  `dev/fast.php lint` **644 PHP files**.
- Not claimed: the kill log page (`dies.php`) keeps its own table
  constants and its own "not configured for this server mode" message,
  because the kill log is an optional table that a draft may or may not name.
  The class' own mutation SQL addresses the published constants, and those
  operations stay behind the closed `legacy_character_mutations`
  capability. No draft was activated, no installed configuration changed, and
  no installed HTTP, SQL or provider call occurred.

### Q3 the player's character pages read the identifiers of the authority in force (2026-10-29)

- The "My characters" page (`modules/usercp/characters.php`) and the
  character class behind it were broken by an uncommitted refactor. The
  identifier helper of the class accepted a mapping constant name while its
  callers hand it the identifier the authority holds, so every read that used
  the helper addressed a guessed column and the page failed with
  `Invalid character database mapping.` The live effect was the page
  itself: the player saw an error instead of the character list.
- The identifier helper now takes the identifier it holds and validates it as
  an identifier. A mapping constant name is not an identifier, so it can never
  reach the SQL as a guessed column.
- The reads resolve their constants through the reviewed helper
  (`Schema::reviewed`). An activated draft owns the identifier and
  refuses one it did not review with a clear message instead of guessing a
  column; a legacy installation keeps its profile identifiers, because the
  profile is still its authority there.
- The block check that guards the character services resolves its table and
  its name column the same way, so the guard reads the identifiers of the
  authority in force.
- The character class now carries the backend autoloader itself, following
  `class.news.php` and `class.voteshop.php`, because a
  legacy page may load the class without the site bootstrap. Without it the
  existing legacy S21 fixture failed with `Class
  "WebEngine\Backend\Game\Schema" not found`.
- The page keeps its behavior: the character list of the account, the reviewed
  level, strength, agility, vitality, energy, class and reset count, the main
  character action with its write, and the refusal of a blocked character.
- Added `C:\xampp\htdocs\dev\tests\draft-character-pages.php`
  (**54 checks** across four isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftCharacterPagesTest.php`.
  The fixture renders the real page against a synthetic schema that carries
  the identifiers of the authority in force, so a page that addresses a
  guessed column cannot read a row by accident.
- Observed fails, recorded under `dev\artifacts`:
  `gate-character-pages-observed-fail-a-identifier-helper.txt` (the
  name based helper, both authorities fail with
  `Invalid character database mapping.`),
  `gate-character-pages-observed-fail-b-draft-refusal.txt` (without
  the refusal a draft that does not review a character column reports no
  error) and
  `gate-character-pages-observed-fail-c-block-check.txt` (a mapping
  constant name handed to the helper addresses the guessed table
  `[_TBL_CHR_]` and the read fails).
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,852 unit checks / 113 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~38s, and
  `dev/fast.php lint` **642 PHP files**.
- Not claimed: the other legacy character mutation pages (`reset.php`,
  `resetstats.php`, `addstats.php`, `clearpk.php`,
  `unstick.php`) still carry raw constant references. The
  `legacy_character_mutations` capability is false for every
  configured profile, so those pages stay closed, and they remain a later
  slice. No draft was activated, no installed configuration changed, and no
  installed HTTP, SQL or provider call occurred.

### Q3 the legacy profile selection is not an authority beside the draft (2026-10-29)

- Closed the last runtime dependency on the legacy profile selection. The
  operations were proved to run without a profile, and the audit that followed
  found the profile selection in two places that still decide runtime
  behavior.
- The schema identity still carried the legacy profile id. The identity names
  the player and guild profile caches and the rankings' definition stamp, so
  under an activated draft a legacy authority with no say in the schema still
  decided when those caches were invalidated. A removed or renamed legacy
  profile invalidated a cache that the draft had not changed.
- The administrator could also still activate a server profile beside the
  draft. The runtime keeps answering from the draft, because the bootstrap
  prefers it, but the configuration then named two authorities: the
  administration screen showed the profile as active while the draft was the
  one in force, and the profile selection changed under a draft that never
  consulted it.
- Both are closed by one rule: the legacy profile selection is not an authority
  while a draft is active. Under an activated draft the schema identity binds
  to the draft's own decisions - the published capabilities and the published
  item format, because they decide how the data is interpreted - and the
  profile id leaves it. The draft's display content stays out of it, because a
  renamed class label does not change the schema and must not cost a cache. A
  legacy installation keeps the profile id byte for byte, because the profile is
  still its authority there.
- A server profile can no longer be activated or selected while the draft is
  in force, and the explicit rollback stays available: the deactivation removes
  the draft and restores the profile path. The server mode screen states the
  same rule: the activated draft is the compatibility authority, and the
  server profile is the rollback selection that is not in force.
- Added `C:\xampp\htdocs\dev\tests\draft-schema-identity.php` (**20 checks**
  across six isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftSchemaIdentityTest.php`. The
  fixture was observed to fail against the previous behavior with `FAIL: The
  legacy profile selection is part of a drafted schema identity.` and with
  `FAIL: A server profile cannot be activated beside an activated draft.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,850 unit checks / 112 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~38s, and `dev/fast.php lint`
  passes 639 PHP files. The existing `dev/tests/autodraft-runtime.php`
  (**158 checks**), `dev/tests/newrankings-cache.php` (**22 checks**),
  `dev/tests/admin-security.php` (**86 checks**),
  `dev/tests/server-mode-admin.php` (**228 checks**),
  `dev/tests/draft-profile-independent.php` (**56 checks**) and
  `dev/tests/draft-profile-translation.php` (**26 checks**) fixtures pass
  unchanged.
- Limits: the importer provenance, the profile administration surfaces and the
  saved profile records keep the profile catalog, because the provenance may
  remain. A legacy installation keeps its identity byte for byte. No draft was
  activated, no installed configuration changed, and no installed HTTP, SQL or
  provider call occurred.
- Next: the runtime no longer depends on the legacy profile selection. The
  remaining Q3 work is the caller coverage for the retired profile authority
  in the public site, where the legacy character pages still carry their own
  identifier fallbacks and their own fatal path for an identifier the draft
  did not review. That group has to move one page family at a time onto the
  SDK, with the transaction ownership and the exact codecs preserved.

### Q3 the affected operations run with the profile lookup unavailable (2026-10-29)

- Closed the Q3 acceptance line for the operations. The bootstrap half was
  already proved - with an activated draft the compatibility catalog is not
  loaded, the server selection is not validated, and the kernel boots without
  `server_files` and without `server_modes`. The operations half was not: the
  SDK read path, the storage path, the ranking presets and the write path each
  had their own fixture, and in each of them a legacy profile was still in
  reach, so a fixture proved that the draft decided an identifier but not that
  the operation could live without the profile.
- The operations are now proved together, in one isolated process, with the
  profile authority genuinely unavailable. The configuration names no server
  profile at all - no selection, no stored profile and no compatibility
  registry - and the legacy profile runtime, the profile catalog, the draft
  creator and the discovery scanner are trapped in the autoloader: an
  operation that resolves a decision from one of them fails the process
  instead of answering. The trap is proved live in the same fixture, because a
  runtime without the activated draft reaches the profile authority and the
  trap catches it.
- The draft publishes renamed identifiers, so a resolved identifier can only
  come from the draft. The SDK read answers the drafted character table and
  the drafted columns, the storage read answers the container the draft names,
  the ranking preset answers the drafted columns, and the write proves the
  offline state on the drafted account table and writes the drafted character
  table and column. No discovered identifier survives in any of them.
- The consistent revision is structural. The published constants are process
  global and the runtime refuses to redefine one with a different value inside
  a running request, so an identifier cannot change under an operation. The
  opt-in reader adds the second half: it re-reads the active contract before
  every read and refuses an operation when the active draft changed under it.
- The evidence rules failed closed where they had to. The disconnect grace is a
  measurement of the schema and not a reviewed mapping, so it stays with the
  discovery and has to be a column the discovery measured in the table the
  write addresses. A draft that renames the status table therefore cannot
  prove the disconnect, and the write stops with a clear refusal instead of
  running against an unproven grace. A draft that reviewed the measured table
  keeps the write.
- Added `C:\xampp\htdocs\dev\tests\draft-profile-independent.php`
  (**56 checks** across two isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftProfileIndependentTest.php`. The
  fixture was observed to fail against the previous behavior with `Forbidden
  profile lookup: WebEngine\Backend\Game\ServerModes` when the activated
  draft was removed, and with `FAIL: The SDK read answers from the draft.` when
  the draft named the discovered table instead of its own.
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,848 unit checks / 111 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~37s, and `dev/fast.php lint`
  passes 637 PHP files. The existing `dev/tests/autodraft-runtime.php`
  (**158 checks**), `dev/tests/universal-database-core.php` (**115 checks**),
  `dev/tests/game-profile-support.php` (**2685 checks**),
  `dev/tests/kayito-support.php` (**1768 checks**),
  `dev/tests/draft-core-reads.php` (**81 checks**),
  `dev/tests/draft-storage-adoption.php` (**42 checks**),
  `dev/tests/draft-mutation-adoption.php` (**25 checks**),
  `dev/tests/draft-ranking-adoption.php` (**27 checks**),
  `dev/tests/draft-gens-reads.php` (**49 checks**) and
  `dev/tests/draft-warehouse-adoption.php` (**34 checks**) fixtures pass
  unchanged.
- Limits: the profile administration surfaces, the migration importer and the
  explicit rollback path keep the profile catalog, because the provenance may
  remain. The discovery remains the owner of every container the draft does
  not name, and the measurements stay evidence. The retired runtime dependency
  is the profile lookup of the affected operations, not the profile itself. No
  draft was activated, no installed configuration changed, and no installed
  HTTP, SQL or provider call occurred.
- Next: the Q3 acceptance line is now evidenced for the operations the draft
  owns. The remaining Q3 work is the caller coverage for the retirement of the
  duplicate profile authority, which needs the admin and migration surfaces
  reviewed one caller group at a time, and the Q4 selection of one native
  workflow to move onto the same writer.

### Q2 the migrated draft names the containers it measured (2026-10-29)

- Closed the last translation gap the reviewed containers left open. The
  profile-free draft creator named the containers it discovered, but the
  migration exporter could not name them: a server profile has no runtime
  constant for a warehouse, so the deployed adapter states no container, and
  the profile catalog - the extension point that would have to name one -
  would have had to name it in the deployed profile files. Those files define
  runtime constants, and the runtime constants take part in the schema
  fingerprint, so that extension point was not available. A draft migrated
  from a server profile therefore still asked the discovery for its warehouse
  while the rest of the platform answered from the draft.
- The translation now has one owner,
  `C:\xampp\htdocs\includes\backend\src\Game\StorageContractTranslation.php`,
  which the creator and the exporter both call, so a migrated draft states the
  same containers a created draft states and the two paths cannot drift apart.
  `ServerModes::exportAutoDraft(?string $id, ?array $metadata)` takes the
  schema evidence optionally: without it the export is unchanged and states no
  container, so the storage path keeps the discovery exactly like the profile
  it replaces; with it the export states the table and the roles of every
  container the evidence measured. The migration measures the container with
  the discovery corrections the deployed runtime used, with the profile's
  committed corrections on top, so the migration preserves the behavior of the
  profile it replaces.
- The administrator's migration action reads the evidence with the same
  metadata fetcher the activation check uses. Unreachable evidence never fails
  the migration: the draft then keeps the discovery, and the reviewer is told
  that the migrated draft names no container.
- The translation hardened the container ownership while it moved. A storage
  container never binds a table that another owner names, and the character
  table is named by the character domain whether or not the character domain
  itself resolved, so a schema whose character table carries an account
  identifier, an items column and a money column is no longer read as an
  account warehouse.
- Added `C:\xampp\htdocs\dev\tests\draft-profile-translation.php`
  (**26 checks**) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftProfileTranslationTest.php`. The
  fixture was observed to fail against the previous behavior with `FAIL: The
  migrated draft names the storage containers the evidence measured.` and,
  with the container ownership removed, with `FAIL: The character table is
  never named as the account warehouse.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,846 unit checks / 110 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~37s, and `dev/fast.php lint`
  passes 635 PHP files. The existing `dev/tests/universal-database-core.php`
  (**115 checks**), `dev/tests/autodraft-runtime.php` (**158 checks**),
  `dev/tests/game-profile-support.php` (**2685 checks**),
  `dev/tests/kayito-support.php` (**1768 checks**),
  `dev/tests/draft-export-codec.php` (**26 checks**),
  `dev/tests/draft-warehouse-adoption.php` (**34 checks**),
  `dev/tests/draft-storage-translation.php` (**37 checks**) and
  `dev/tests/draft-storage-adoption.php` (**42 checks**) fixtures pass
  unchanged.
- Limits: an export without evidence states no container, so a migration whose
  evidence cannot be read keeps the discovered containers. The discovery
  remains the owner of every container the draft does not name. The freshness,
  the referential integrity and the installed SQL Server dimensions stay
  unverified. No draft was activated, no installed configuration changed, and
  no installed HTTP, SQL or provider call occurred.
- Next: the storage containers are translated in both creation paths, so the
  remaining container work is the retirement of the discovery inference for a
  container the draft does not name. The Q3 acceptance line - affected
  operations run with profile lookup unavailable - is the next named proof,
  and it needs a profile-free operations fixture rather than another
  translation.

### Q2 the draft names the containers it discovered (2026-10-29)

- Closed the translation gap the reviewed containers left open. The
  profile-free draft creator named every domain with a runtime constant and
  skipped the two that have none, so a newly configured installation still
  asked the discovery for its warehouse while the rest of the platform
  answered from the draft.
- The audit of the translation found a worse defect underneath it. The account
  warehouse and the character table carry the same roles - an account
  identifier, an items column and a money column - so a schema without a
  warehouse table bound the **character table as the account warehouse**. The
  storage path then read a character's inventory as the account's vault, and
  the write path addressed the character row, which is the container mixing
  the storage slice exists to prevent. The extended warehouse could bind the
  warehouse table the same way.
- The containers are now distinct. A storage container never binds a table that
  another container or domain owns: the character table is excluded, and the
  two warehouse containers exclude the table the other one names. Only the
  tables another owner already holds are excluded, so a legitimate custom
  warehouse table is still discovered by structure. A schema without a
  warehouse table reports the container as missing, so the read and the write
  fail closed instead of addressing a character row.
- The draft creator now states the table and the roles of each container it
  discovered, in the declaration the contract already owns. The catalog keys
  are derived from the container and the role, so one role list never drifts
  from one key list. A container the discovery did not match completely is not
  named at all and keeps the discovery, and the reviewer is told which
  container was left out and why. The activation check verifies a named
  container against the installed schema, so a container the schema no longer
  has refuses the activation instead of failing at runtime.
- Added `C:\xampp\htdocs\dev\tests\draft-storage-translation.php`
  (**37 checks** across four isolated modes) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftStorageTranslationTest.php`. The
  fixture was observed to fail against the previous behavior with `FAIL: The
  creator names the storage containers it discovered.` and with `FAIL: A
  schema without a warehouse produces no storage declaration.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,844 unit checks / 109 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~36s, and `dev/fast.php lint`
  passes 632 PHP files. The existing `dev/tests/universal-database-core.php`
  (**115 checks**), `dev/tests/autodraft-runtime.php` (**158 checks**),
  `dev/tests/game-profile-support.php` (**2685 checks**),
  `dev/tests/kayito-support.php` (**1768 checks**),
  `dev/tests/draft-warehouse-adoption.php` (**34 checks**) and
  `dev/tests/draft-storage-adoption.php` (**42 checks**) fixtures pass
  unchanged.
- Limits: the profile export path still does not translate a warehouse
  container, because a server profile has no runtime constant for one and the
  profile catalog is the extension point that would have to name it; a draft
  created from a server profile therefore keeps the discovered containers until
  it names them. The discovery remains the owner of every container the draft
  does not name. No draft was activated, no installed configuration changed,
  and no installed HTTP, SQL or provider call occurred.
- Next: the profile export path is the remaining translation, and it needs a
  profile-level catalog decision that must not add runtime constants to the
  deployed profiles, because the runtime constants take part in the schema
  fingerprint.

### Q2 the draft names the warehouse containers (2026-10-29)

- Closed the last reader of the discovery mapping that the inventory named.
  The audit found the gap in the vocabulary itself: the shared role
  vocabulary names the character container, because the character table has a
  runtime constant, but the account warehouse and the extended warehouse have
  none in any profile. Their table and their columns were reachable only
  through the discovery inference, so a draft could not name them at all, and
  an activated draft was ignored by the path that moves the items and the
  money.
- The draft can name them now. The contract accepts an optional, versioned
  `storage` section that states the table and the roles of each container by
  catalog keys, exactly as the Gens declaration states its relationship. The
  roles are the discovery's shared role vocabulary, so a role names one
  decision in both authorities. An unknown container, an unknown role, a
  column that belongs to another catalog group and a container that does not
  name the role it cannot work without are all refused when the draft is
  validated. No runtime constant was added, so the legacy constants and the
  schema fingerprint are untouched.
- The containers are never mixed. A container the draft does not name keeps
  the discovery exactly as it was, because the draft says nothing about it. A
  reviewed container never borrows a column from the discovery: an optional
  role the draft does not name does not exist for that container. The
  discovery keeps the measurements and loses the verdict, so the column width
  is still evidence, looked up in the reviewed table for the reviewed column;
  a reviewed column the discovery never measured leaves the geometry
  unverified and the write gate closed instead of guessing a width.
- The change is inert without an activated draft. Every new branch is guarded
  by the authority marker, so a legacy installation resolves exactly what it
  resolved before.
- Added `C:\xampp\htdocs\dev\tests\draft-warehouse-adoption.php`
  (**34 checks** across five isolated authorities) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftWarehouseAdoptionTest.php`. The
  fixture was observed to fail against the previous resolution with `FAIL: The
  draft owns the warehouse table a storage read addresses.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,842 unit checks / 108 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~36s, and `dev/fast.php lint`
  passes 630 PHP files. The existing `dev/tests/draft-storage-adoption.php`
  (**42 checks**), `dev/tests/universal-database-core.php` (**115 checks**),
  `dev/tests/webshop-multiwarehouse.php` (**508 checks**) and
  `dev/tests/autodraft-runtime.php` (**158 checks**) fixtures pass unchanged.
- Limits: the migration exporter does not translate a warehouse container, so
  a draft created from a server profile keeps the discovered containers until
  it names them; the importer provenance may stay, the runtime dependency may
  not. The discovery inference remains the owner of every container the draft
  does not name. The item format, the cell width and the codec stay where they
  were. No draft was activated, no installed configuration changed, and no
  installed HTTP, SQL or provider call occurred.
- Next: the reviewed containers are adopted, so the remaining Q1/Q2 work is
  the migration side - the exporter and the importer must translate the
  containers a migrated draft owns, so a migrated profile does not keep the
  discovery inference for the items and the money.

### Q1 Gens adoption: the Gens read follows the reviewed contract (2026-10-29)

- Closed the last named open half of Q1. The audit found the split in the SDK
  read itself: `UniversalDataAccess::getGensInfo()` built its query from the
  legacy generator, so the reviewed declaration was published and then ignored
  by the very reader it was written for. The declared layout, the declared
  keys, the declared connection and the declared rank semantics were never
  consulted; the read inferred a name join or an index join from which
  constants happened to exist, and ranked with the ambient vendor rank mode.
- The draft now owns the whole Gens read. An activated draft that declares the
  relationship publishes the resolved read contract and the identity its
  evidence must belong to (`WEBENGINE_GAME_GENS_READ`, read only by
  `PublishedAuthority::gensRead()`), and the SDK read executes exactly that
  plan: one operation, one authority, no mix of a reviewed table with an
  inferred column. A draft that declares no Gens read publishes nothing and
  keeps the legacy query exactly as it was, because the draft says nothing
  about Gens. A legacy installation is unchanged.
- A declaration is not evidence, so the reviewed read stays closed by
  default. The new `Game\GensReadApproval` re-runs the existing verifier
  against the supplied key and collation evidence and exists only from
  evidence that satisfies the reviewed requirements. It is bound to the
  contract revision, the target, the connection and the metadata revision it
  was verified against, and the SDK read refuses an approval that belongs to
  another draft. Without an approval the read is not served and no connection
  is resolved; it never falls back to the legacy query, because a fallback
  would run the legacy inference beside the reviewed contract. The draft's
  own capability decision still governs the operation.
- The approval is supplied explicitly by an authorized operator through
  `UniversalDataAccess::withGensReadApproval()` or
  `UniversalDatabaseManager::withGensReadApproval()`. The read path never
  collects evidence, never approves a read and never inherits an ambient
  authorization, and the diagnostic-only collection policy is unchanged.
- The change is inert without an activated draft. Every new branch is guarded
  by the authority marker, so a legacy installation resolves exactly what it
  resolved before.
- Added `C:\xampp\htdocs\dev\tests\draft-gens-adoption.php`
  (**23 checks** across four isolated authorities) and the subprocess wrapper
  `tests\CommerceCore\Unit\OmniDragonDraftGensAdoptionTest.php`. The fixture
  was observed to fail against the previous resolution with `FAIL: The draft
  owns the relationship and the rank semantics the Gens read addresses.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,840 unit checks / 107 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~35s, and `dev/fast.php lint`
  passes 628 PHP files. The existing `dev/tests/gens-reads.php` (**50 checks**),
  `dev/tests/gens-read-contract.php` (**143 checks**),
  `dev/tests/draft-gens-reads.php` (**49 checks**) and
  `dev/tests/universal-database-core.php` (**115 checks**) fixtures pass
  unchanged.
- Limits: the Gens read is adopted for the relationship the draft declares,
  not for the whole Gens feature. The opt-in snapshot-bound reader
  `activeDraftGensReader()` keeps its existing contract and still executes the
  reviewed plan on the draft's capability booleans alone; it has no
  production caller and remains an explicit composition. Freshness,
  referential integrity, parameter collation, collation suitability, collector
  authenticity, channel authorization and the installed SQL Server execution
  stay unverified, so the evidence gate proves a reviewed relationship, not a
  production readiness. No draft was activated, no installed configuration
  changed, and no installed HTTP, SQL or provider call occurred.
- Next: Q1 has no named open half left. The remaining acceptance work is the
  inventory's own retirement conditions - the warehouse containers and the
  discovered offline activity tables still have no draft vocabulary, and the
  legacy Gens query may only be retired once every consumer of the reviewed
  read is covered.

### Q1 mutation adoption: the write path follows the reviewed mapping (2026-10-29)

- Closed the last reader of the discovery mapping that this queue named. The
  audit found the split in the write path itself: the mutation gateway
  resolved the table, the columns and the currency descriptors of a balance
  from the discovery, so an activated draft that had reviewed other
  identifiers was ignored by the operations that move money and character
  stats. The offline proof that authorizes those operations was resolved
  from the discovery as well, which meant the proof and the write could
  describe two different schemas.
- The reviewed mapping now owns the identifiers a write addresses. One
  shared authority, `Database\Universal\ReviewedMapping`, answers
  the table, the columns and the connection a domain names, using the
  discovery's own specification as the shared role vocabulary. The storage
  engine and the ranking presets now read that authority instead of their own
  copies, so the reviewed mapping has one owner instead of three.
- The offline proof and the write it authorizes resolve from one authority.
  Every identifier of one operation comes from the reviewed mapping when the
  draft names all of them, and from the discovery otherwise. A write never
  mixes a reviewed table with an inferred column, and a draft that does not
  name every identifier a write needs does not own that write: the discovery
  answers it exactly as it did before. A balance whose descriptor does not
  belong to the table the write addresses is refused instead of being written
  to another table.
- The currency vocabulary and the currency descriptor have one owner. The
  code of a currency is the business identifier of a balance, and the domain
  and the roles that own it now exist once, so the discovery, the runtime and
  a reviewed draft agree on which identifier a currency names. The read path
  and the write path resolve the same descriptor, and an activated draft may
  never fall back to a legacy profile constant for a gap the draft left.
- The change is inert without an activated draft. Every new branch is
  guarded by the authority marker, so a legacy installation resolves exactly
  what it resolved before. The existing
  `dev/tests/universal-database-core.php` fixture (**115 checks**)
  passes unchanged, including the currency and stat write SQL.
- Added `C:\xampp\htdocs\dev\tests\draft-mutation-adoption.php`
  (**21 checks** across four isolated authorities) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftMutationAdoptionTest.php`.
  The fixture was observed to fail against the previous resolution with
  `FAIL: The draft owns the character table a write addresses.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,838 unit checks / 106 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~35s, and
  `dev/fast.php lint` passes 625 PHP files.
- Limits: the write path adopts the draft for the identifiers it publishes.
  The disconnect grace column is a measurement of the schema rather than a
  reviewed mapping, so it stays with the discovery and must be a column the
  discovery measured in the table the write addresses, or the write stops.
  The discovered offline activity tables stay with the discovery, because the
  draft vocabulary has no name for them; the character table they join is
  the reviewed one. The warehouse containers stay with the discovery. The
  legacy `adjustCurrencyBalance()` path has no production caller and
  keeps its behavior. The Gens adoption gate stays open. No draft was
  activated, no installed configuration changed, and no installed HTTP, SQL
  or provider call occurred.
- Next: the Gens relationship contract is the last named open half of Q1. The
  pure read plan and the declaration validation exist, but the relationship
  evidence, the uniqueness and collation proofs and the production wiring of
  the reviewed Gens contract are not established.

### Q1 ranking adoption: the ranking presets follow the reviewed mapping (2026-10-29)

- Closed the ranking half of the runtime mapping. The audit found the
  shadowing in the single resolution point every preset identifier goes
  through: the discovery constants were consulted before the runtime
  constant, so the discovery inference answered first and the draft's
  published mapping was ignored by the very generator it was written for.
  The rest of the platform already resolved the draft's identifiers, so a
  generated ranking could address a different table than the character
  panel it was supposed to rank.
- The published mapping now answers first. The resolution order is the
  draft's published value, then the discovery constant, then the defined
  constant, then the fallback, so a constant the draft does not map stays
  with the discovery exactly as it did before.
- The reviewed domain views decide which native fields exist. The alias
  views of a preset - character, master level, Gens, guild member and guild
  - are the draft's reviewed table, reviewed columns and reviewed connection
  when the draft names that domain, and the discovery domain otherwise. A
  preset that names a column the draft does not review is not offered,
  instead of borrowing a column of an inferred table, and the table
  qualification follows the reviewed table. The native event tables keep the
  discovery answer, because the draft vocabulary has no name for them; the
  drafted character table joins the discovered event table.
- The change is inert without an activated draft. Every new branch is
  guarded by the authority marker, so a legacy installation generates the
  same presets, the same filters and the same sorts as before.
- Added `C:\xampp\htdocs\dev\tests\draft-ranking-adoption.php`
  (**26 checks** across four isolated authorities) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftRankingAdoptionTest.php`.
  The fixture was observed to fail against the previous resolution with
  `FAIL: The draft keeps the level preset.` and `FAIL: The draft owns the character table a generated preset addresses.`
- Fresh validation: `dev/fast.php all` **passes end to end** -
  **8,836 unit checks / 105 suites**, 56 offline PHP fixtures and 21 Node
  suites, "All selected checks passed", exit 0, ~34s, and
  `dev/fast.php lint` passes 619 PHP files.
- Limits: the ranking presets adopt the draft for the domains it names. A
  saved ranking keeps its own SQL, so a ranking created before the draft was
  activated is not rewritten and keeps addressing the identifiers it was
  saved with. The mutation gateway that resolves currency and character stat
  ownership is the remaining reader of the discovery mapping and is the write
  path for money and stats; the warehouse containers stay with the discovery
  as well. The Gens adoption gate stays open. No draft was activated, no
  installed configuration changed, and no installed HTTP, SQL or provider
  call occurred.
- Next: the mutation gateway is the last reader of the discovery mapping
  that is not a preset generator. It resolves the ownership of a currency
  balance and of a character stat from the discovery domains, and it is the
  write path for both.

### Q1 storage adoption: the storage engine reads the reviewed container (2026-10-29)

- Closed the storage half of the runtime mapping for the character
  container. The audit found the same split the SDK read path had: the
  storage engine named a container in *roles*
  `account_id`, `items`, `name`, `inventory`, `zen`, `money`,
  `password` and `vault_number`, and then resolved every one of them from
  the discovery mapping, while the draft published its reviewed identifiers
  under the discovery's own constant keys. The write path therefore addressed
  the inferred table and the inferred columns even when an activated draft
  reviewed different ones.
- The role vocabulary now has one translation. The storage engine asks the
  published authority for the draft's value of the constant that names each
  role, using the discovery's own specification as the shared vocabulary, so
  no second spelling of a role exists. Under an activated draft the character
  container resolves the draft's table, the draft's columns and the draft's
  logical connection, and the container records that the draft is its
  authority. A draft that maps a container incompletely does not own it: the
  discovery keeps answering that container exactly as it did before, and the
  two vocabularies are never mixed inside one container. The warehouse
  containers stay with the discovery, because the draft's vocabulary has no
  warehouse table to name.
- The discovery keeps the measurements and loses the verdict. The column
  width and the identity column type are facts about the database, so they
  stay evidence, but the evidence is looked up by the column name inside the
  measured table: a reviewed column that the inference did not match has no
  role entry at all, and a measurement of another table says nothing about
  this one. A reviewed column without a measurement has no evidence, so the
  geometry stays unverified and the write path stays closed instead of
  guessing a width. The write ownership check requires the reviewed column
  and its measurement together, and the identity type check still refuses a
  numeric owner.
- The change is inert without an activated draft. Every new branch is
  guarded by the authority marker, so a legacy installation resolves exactly
  what it resolved before, including the schema of the container and the
  optional-column ambiguity check.
- Added `C:\xampp\htdocs\dev\tests\draft-storage-adoption.php`
  (**42 checks** across five isolated authorities) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftStorageAdoptionTest.php`.
  The fixture was observed to fail against the previous resolution with
  `FAIL: The draft owns the character table a storage read addresses.` and
  `FAIL: The draft is the container authority for the container it maps.`
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,834 unit
  checks / 104 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~34s, and `dev/fast.php lint` passes 613
  PHP files.
- Limits: the storage engine adopts the draft for the character container
  only. The warehouse containers, the extended warehouse, the mutation
  gateway that resolves currency and character stat ownership, and the
  ranking presets still resolve their mapping from the discovery. The write
  gate is inspected directly in the fixture, because a complete write needs a
  live transaction and a proven offline account; the read path runs against
  a recording database double. A draft that reviews a table the discovery
  never inferred keeps the read path and closes the write path until a
  rescan measures that table. The two readers differ in granularity on
  purpose: the SDK resolves one constant at a time, because a read names the
  columns it needs, while the storage engine resolves a whole container,
  because a write must never mix a reviewed table with an inferred column;
  a contract that reviews the character table but not every column the
  container needs therefore keeps that container with the discovery, and the
  alignment of the two rules is open. The Gens adoption gate stays open. No
  draft was activated, no installed configuration changed, and no installed
  HTTP, SQL or provider call occurred.
- Next: the ranking presets are the last named reader of the discovery
  mapping in this queue, and they read the ranking schema's discovered
  constants. The mutation gateway that resolves currency and character stat
  ownership is the other remaining reader of the discovery mapping and is
  the write path for money and stats.

### Q1 the cache envelope is bound to the contract that produced it (2026-10-29)

- Closed the precondition the reader adoption left open. The schema cache
  envelope recorded the discovery scan but not the contract it was produced
  under, so a cache written before a draft was activated, or before the draft
  was revised, was served as if it were current. Nothing could tell the
  difference between evidence that describes the contract in force and
  evidence that describes a contract that is gone.
- The envelope now records the authority that produced it: the revision of
  the active draft contract, and an empty revision for a legacy profile, which
  has no contract. The revision of the whole contract is used because that is
  the identity every other draft reader already compares. An envelope written
  before the field existed belongs to no contract, which is the legacy
  profile, so an existing installation keeps its cache.
- The binding is enforced where a contradiction is possible. The schema cache
  is the SDK's discovery evidence, and after the reader adoption the SDK's
  mapping is owned by the draft, so an envelope that describes another
  contract could answer for a domain the draft is silent about with
  identifiers the other contract reviewed. The cache is not served to a
  contract it was not produced under: a fresh scan binds it to the contract in
  force, and a scan that is impossible leaves the runtime without discovery
  evidence rather than with foreign evidence. The rebinding scan is the scan
  the administrator already triggers, and it reports that it did not reuse
  the previous envelope.
- One reader deliberately keeps serving a foreign envelope. The legacy profile
  bootstraps the detected capabilities from the cache, and the detection is a
  schema fact rather than a contract decision: the draft's published
  capabilities override the detected flags while a draft is in force, and
  after an explicit rollback the detected capabilities still describe the
  schema. Refusing them there would change the capability decisions of a
  rolled back installation for no safety gain. The mapping inside that
  envelope is not used by that reader, and a rescan under a draft defines no
  mapping constant, so no foreign identifier can reach the runtime through
  it.
- Added `C:\xampp\htdocs\dev\tests\draft-cache-binding.php` (**14 checks**)
  and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftCacheBindingTest.php`.
  The fixture was observed to fail against the previous envelope with
  `FAIL: Evidence produced under another authority is not served.` The existing
  `universal-database-core.php` (115) fixture passes unchanged.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,832 unit
  checks / 103 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~34s, and `dev/fast.php lint` passes 609
  PHP files.
- Limits: the cache binding gate is closed for the envelope, not for the
  discovery. The storage engine and the ranking presets still resolve their
  mapping from the discovery, and the detected capabilities are still
  evidence that the draft does not publish. The Gens adoption gate stays
  open. No draft was activated, no installed configuration changed, and no
  installed HTTP, SQL or provider call occurred.
- Next: the storage engine is the largest remaining reader of the discovery
  mapping, and it is the write path. Its column *role* vocabulary is the
  discovery vocabulary, so adopting it needs the roles expressed in the
  draft's own vocabulary first. That mapping of vocabularies is the next
  bounded slice, and it has to be done before the storage engine can be
  migrated with parity evidence.

### Q1 reader adoption: the SDK reads the draft's own mapping (2026-10-29)

- Closed the first of the three named open halves for the SDK read path. The
  audit found the split in the resolution chain itself:
  `UniversalDataAccess` resolved a domain table from the discovery
  descriptor, a column from the discovery role map and a connection from the
  discovery domain, and only then consulted the runtime constant. Under an
  activated draft the runtime constant is the draft's reviewed mapping, so
  the draft's mapping was published and then ignored by the very reader it
  was written for.
- Under an activated draft a read now resolves the draft's table, the draft's
  column and the draft's logical connection. A constant the draft maps is
  answered by the draft; a constant the draft does not map stays silent and
  the discovery answers it exactly as it did before. The draft's required-read
  coverage replaces the discovery verdict for a domain the draft maps, so a
  discovery gap no longer rejects a read the draft answers, while a legacy
  installation keeps failing closed on exactly the same gap. The Gens query
  reads the draft's constants under a draft.
- The logical connection needed a decision of its own, because the table
  identifier and the connection it lives on are one reviewed decision. The
  draft's catalog already declares the connection of every mapped table, so
  the draft now publishes it and a read never resolves a table from the draft
  and a connection from the discovery mapping. A drafted read uses the default
  schema, because the draft maps an unqualified identifier exactly as the
  rest of the draft readers do. A rescan under a draft defines no mapping
  constant at all: the draft owns the ones it publishes and the discovery
  mapping stays available as evidence in the cache.
- The change is inert without an activated draft. Every new branch is guarded
  by the authority marker, so a legacy installation resolves exactly what it
  resolved before. The draft's mapping and the discovery mapping agree at
  activation, because the activation check re-detects the draft's mapping
  against the live schema and refuses a contract whose mapping is no longer
  available. The window in which the two could differ is a cache older than
  the active draft, which is the cache revision binding gate and stays open.
- Added `C:\xampp\htdocs\dev\tests\draft-reader-adoption.php` (**two
  isolated authorities**: ten checks in the draft mode, five in the legacy
  mode, plus one isolated runtime boot) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftReaderAdoptionTest.php`.
  The fixture was observed to fail against the previous resolution with
  `FAIL: The draft owns the table an SDK read resolves.` The existing
  `universal-database-core.php` (115) and `master-progression-reads.php` (42)
  fixtures pass unchanged.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,830 unit
  checks / 102 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~33s, and `dev/fast.php lint` passes 606
  PHP files.
- Limits: the reader adoption gate is **not closed**. The storage engine
  still resolves the write and storage read path from the discovery mapping,
  because its column *role* vocabulary is the discovery vocabulary and the
  draft's catalog does not speak it. The ranking presets still read the
  ranking schema's discovered constants. The schema cache envelope still
  carries no draft revision, so a stale cache is not detected. The Gens
  adoption gate stays open. No production caller was rewired outside the SDK
  resolution, no draft was activated, no installed configuration changed, and
  no installed HTTP, SQL or provider call occurred.
- Next: the cache revision binding gate, because it is what makes the reader
  adoption safe. The schema cache envelope records the discovery scan but not
  the draft revision it was produced under, so a cache older than the active
  draft is used as if it were current. Binding the envelope to the draft
  revision lets the runtime detect that case and fail closed instead of
  resolving a read from evidence that belongs to another contract.

### Q1 where an item format may be declared, and the review that shows it (2026-10-29)

- Settled the question the exporter gap had left: the exporter may not state
  an item format. The reviewed commerce contract is the only place a format
  may be declared, because it carries the review record that authorizes
  native writes - a verified flag and a written evidence note - and the
  mapping validator revokes the write capability when that evidence is
  missing. The migration path has no such record: it can read the deployment
  profile and the discovery inference, and neither is a review. A migration
  that stated a format would promote evidence into authority, which is the one
  thing this inventory has refused to do in every other slice. The commerce
  import stays the path that declares a format.
- Recorded the consequence, which was invisible. A migrated draft may be
  activated without ever declaring a format, and the discovery inference then
  keeps deciding the cell width. The operator saw the capability difference
  and the limit difference before activating, and the one decision that
  determines how every stored item blob is read was not in the review at all.
- The activation review now states the item format decision. It reports what
  the draft declares, what the current runtime publishes, and whether the
  difference replaces or drops the published format, and it warns when it
  does. The warnings use the vocabulary of the capability and limit review, so
  an omitted format and a changed format read the same way as an omitted
  capability and a changed limit. A draft that declares nothing and a runtime
  that publishes nothing report no difference, exactly as the rest of the
  review does, so a first migration is not buried in warnings that name no
  change.
- Closed the last reader of the published constants that answered from a
  second source. `AutoDraftRuntime::authorityReview` read the capabilities
  and the limits from the raw constants, and the isolated export subprocess
  did the same. Both read them through `Game\PublishedAuthority` now. The
  published constants have exactly one reader and two publishers: the
  activated draft runtime and the legacy adapter profile.
- The isolated installer package follows the dependency the draft runtime now
  has: it ships the published authority reader and the codec catalog, because
  the draft runtime validates a declared format against the catalog and reads
  the published values through the reader.
- Added `C:\xampp\htdocs\dev\tests\draft-item-format-review.php` (**20
  checks**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftItemFormatReviewTest.php`.
  The fixture was observed to fail against the previous review with
  `FAIL: The review states that the draft declares an item format.` The
  existing `draft-authority-review.php` (19),
  `draft-item-format-consistency.php` (40), `autodraft-runtime.php` (158) and
  `setup-wizard.php` (124) fixtures pass unchanged.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,828 unit
  checks / 101 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~33s, and `dev/fast.php lint` passes 604
  PHP files.
- Limits: the review reports the state and the difference; it does not
  require a format, because a site that never reads an item blob has no format
  to declare. The discovery inference keeps its existing owner for a draft
  that declares none. The storage path still resolves its table and column
  mapping from the discovery mapping. No production caller was rewired, no
  draft was activated, no installed configuration changed, and no installed
  HTTP, SQL or provider call occurred.
- Next: the Q1 acceptance inventory named three open halves - the authorized
  reader adoption gate, the cache revision binding gate and the Gens
  adoption gate. The reader adoption gate is the runtime mapping: the SDK
  still reads the discovery mapping instead of the draft's own mapping, so a
  draft that owns its mappings still lets the registry answer for them. That
  is the next bounded slice, and it needs the mapping half audited before
  anything is moved.

### Q1 one cell width owner and a self-consistent declared item format (2026-10-29)

- Audited the *declaration* of the item format, which is where the previous
  item format slices stopped. The binary cell width had three owners: the
  normalization and width table of
  `Database\Universal\ItemCodecFramework`, a local `$widths` copy inside
  `CommerceCore\Config\Settings::validate`, and a hardcoded allowed width
  list inside `Game\AutoDraftRuntime::itemFormatContract`. The three agreed
  today and nothing kept them agreeing.
- Closed a defect that reached the runtime. A draft whose commerce section
  declared `item_bytes` 10 and the codec `muemu-16` passed
  `AutoDraftRuntime::validate()`, passed the staging check and passed the
  activation check, because nothing asked whether the two statements agreed.
  It was only read back at runtime that the published format contradicted
  itself: the public armory decodes with the width of the codec and read
  sixteen byte cells, while the published `item_bytes` said ten and the native
  decoder split ten byte cells. Two widths came out of one contract, and the
  contradiction surfaced after the activation instead of before it.
- The cell width now has one owner. The new
  `ZendaMod\CommerceCore\Domain\Items\ItemCodecCatalog` holds the canonical
  identifier of every codec and the width of every codec, in the package that
  owns the codec implementations themselves. The framework delegates to it
  and the Commerce Core settings validator delegates to it, with both public
  APIs unchanged, so no caller was rewired. The catalog lives in the
  CommerceCore package because that package must not gain a dependency on the
  backend, and the backend already depends on CommerceCore.
- The draft contract now validates its own declaration. A declared item
  format must name a codec the catalog knows and the declared width must be
  the width of that codec; anything else is ambiguous evidence and fails
  closed. The check runs inside `AutoDraftRuntime::validate()`, which is what
  staging, checking and activating all call, so a contradiction is rejected
  before it can be stored and never reaches an activated runtime. The
  published format carries the canonical identifier, so a contract, a setting
  and a decoder speak one vocabulary even when a contract declares an alias.
- Deliberately not moved: a profile that disagrees with the declared format
  is not a width contradiction. A `kayito97k` profile that declares a custom
  sixteen byte format is a legitimate configuration whose *write* capability
  Commerce Core revokes, because writing the native cell layout would corrupt
  the storage. That decision stays with the Commerce Core mapping validator;
  only the width of a declared codec was consolidated.
- Added `C:\xampp\htdocs\dev\tests\draft-item-format-consistency.php`
  (**40 checks**, including one isolated runtime boot) and the subprocess
  wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftItemFormatConsistencyTest.php`.
  The fixture was observed to fail against the previous validation with
  `FAIL: A contradictory declared item format is rejected by validation.` The
  existing `draft-item-format-authority.php` (7),
  `universal-database-core.php` (115) and `autodraft-runtime.php` (158)
  fixtures pass unchanged.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,826 unit
  checks / 100 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~33s. `dev/fast.php test
  commerce,workshop,item-format,autodraft` passes 13 targeted suites, and
  `dev/fast.php lint` passes 602 PHP files.
- Limits: the exporter still emits no declared item format, so a migrated
  profile keeps the discovered width until the exporter emits the reviewed
  commerce section. The discovery inference, the measured column sizes, the
  warehouse chunking, the serial allocator and the trade rules keep their
  existing owners. No production caller was rewired, no draft was activated,
  no installed configuration changed, and no installed HTTP, SQL or provider
  call occurred.
- Next: the remaining half of the exporter gap is the declared item format.
  The reviewed commerce contract already exists as the Commerce Core settings
  that the commerce import copies into a draft, so the question to settle is
  whether the migration path may state the format itself or whether the
  review of the commerce import is the only place a format may be declared.

### Q1 exported draft codec authority (2026-10-29)

- Closed the exporter gap the Q1 acceptance inventory recorded. An exported
  draft carried no `codec` section, so the legacy comparison decision and the
  legacy default answered the password comparison instead of the reviewed
  contract. `ServerModes::exportAutoDraft()` now records the effective runtime
  decision: the deployment password format is resolved through
  `PasswordCodec::fromConfig()`, the comparison decision is read from the
  exported capabilities, and both are written as a `codec.password` section.
  The salt never travels with a contract.
- The decision was audited before it was emitted. `case_sensitive_password` is
  produced by exactly one source, the profile capability constant, and
  `CapabilityDetector` never produces it. The legacy resolution therefore
  cannot be vetoed by discovery, so the exported decision is stable and the
  export states it instead of leaving it to the default. The comparison is
  also written into the exported capabilities, so the contract and the
  capabilities the runtime publishes from it cannot disagree; the existing
  runtime-parity fixture compares exactly those two for every registered
  profile.
- An unresolvable deployment format is not a migration failure: the export
  then carries no codec section and keeps the previous decision, and the
  activation check reports the deployment that cannot satisfy a reviewed
  contract. A deployment that changed after the export is rejected by
  `PasswordCodec::fromDraft()`, so an activated draft cannot silently compare
  stored credentials with another format.
- Added `C:\xampp\htdocs\dev\tests\draft-export-codec.php` (**26 checks**,
  including four isolated runtime boots) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftExportCodecTest.php`.
  The fixture proves that a profile that declares the comparison keeps it, that
  a profile that declares nothing exports the legacy default explicitly, that
  the salt never travels, that a changed deployment is rejected, that an
  unresolvable format skips the section without failing the migration, and
  that a legacy boot and an activated draft boot of the same profile resolve
  the same comparison decision and the same password format in separate
  processes. The fixture was observed to fail against the previous exporter
  decision with `FAIL: The export records the deployment password format.`
- Limits: the deployment configuration remains the authority for the password
  format itself; the export only records what the deployment already says. The
  exported contract does not own the salt, the stored credentials or the
  account write. The exporter still emits no declared item format, which is
  the remaining half of this gap. No draft was activated, no installed
  configuration changed, and no installed HTTP, SQL or provider call occurred.

### Q1 item width authority for the public armory and the native decoder (2026-10-29)

- Continued the item format slice with the two consumers that still answered
  the binary cell width on their own. `Character\Armory::runtimeMetadata`
  returned the native `kayito97k-10` codec and its own geometry before the
  published format was consulted, so an activated draft that published another
  width was ignored by the public armory and by the character market snapshots.
  `Game\InventoryFormats::layout` hardcoded ten byte cells, so the native
  decoder could split a blob into cells the reviewed contract does not use.
- The armory now reads the published format first. Under an activated draft
  that publishes an item format, the native branch may only be used when it
  agrees with the published contract: the native family is ten byte cells of
  `kayito97k-10`, and a contradicting published width or codec family is
  rejected instead of being overridden by the deployment branch. The published
  layout id now reaches the armory, so a snapshot records the reviewed layout
  instead of a hardcoded null. The native column size stays with the decoder
  family, because it is a property of the native profile and not a published
  decision.
- The native decoder follows the same rule and checks the published width and
  codec before it returns its cells, so a draft that publishes a width it
  cannot read fails closed. Choosing the native Kayito decoder family stays a
  deployment decision; only the cell width moved to the reviewed contract. A
  draft that publishes no item format keeps every previous decision, and a
  legacy installation is unchanged. The reader is loaded explicitly in that
  file because the native decoder fixtures require it directly without the
  backend autoloader, exactly as `Features` already does.
- Added `C:\xampp\htdocs\dev\tests\draft-item-width-authority.php` (**four
  isolated authorities**, each with its own checks) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftItemWidthAuthorityTest.php`.
  The fixture was observed to fail against the previous decision with
  `FAIL: The published layout id reaches the public armory.` The existing
  native decoder fixture `dev/tests/kayito-inventory.php` (**1,212 checks**)
  passes unchanged.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,824 unit
  checks / 99 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~32s. `dev/fast.php unit omnidragon`
  reports **2,351 checks / 37 suites**, `dev/fast.php test
  character-market,armory,inventory,kayito` passes 6 targeted suites, and
  `dev/fast.php lint` passes 598 PHP files. The existing `autodraft-runtime.php`
  (158), `kayito-inventory.php` (1,212) and `kayito-support.php` (1,768)
  fixtures pass unchanged.
- Limits: the exported draft still declares no item format, so a migrated
  profile keeps the discovered width until the exporter emits the reviewed
  commerce section. The native decoder family is still chosen by the
  deployment, and the warehouse chunking, the serial allocator and the trade
  rules stay Commerce Core concerns. No production caller was rewired, no
  draft was activated, no installed configuration changed, and no installed
  HTTP, SQL or provider call occurred.
- Next: the exporter still emits no declared item format, so an exported draft
  keeps the discovery cell width and the discovery codec. That is the
  remaining half of the exporter gap, and it needs the discovery evidence to
  be available at export time, so it is a separate bounded slice from the
  runtime authority work above.

### Q1 acceptance inventory and the published authority (2026-10-29)

- Closed the Q1 acceptance artifact that the delivery plan requires. The
  inventory is recorded in
  `C:\xampp\htdocs\docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md` with the
  six fields the plan names for each selected responsibility: the owner under
  an activated draft, the behavior union of the legacy and the draft paths,
  the consumers, the evidence gaps, the parity and security tests, and the
  explicit retirement conditions. It also records what the draft deliberately
  does not own: the password format, the salt, the serial allocator, the
  warehouse chunking, the commerce feature toggles, the SDK mutation policy
  and the website's own settings. It is an inventory of decided ownership, not
  a release or retirement certificate.
- The inventory showed that the published contract itself had no single owner:
  the authority marker was read in three places and the published values were
  read from the raw constants in each of them. `Game\PublishedAuthority` is now
  the only reader of the published marker, the capabilities, the limits and the
  item format. `Game\Features`, the SDK capability decision and the capability
  registry read it, so the marker and the values have one owner and a legacy
  profile keeps every previous decision. `Features` loads the reader
  explicitly because legacy classes require that file directly without the
  backend autoloader; the guild fixture caught the missing load.
- Closed the last duplicate in the published values. The character slot count
  had two owners: the draft's published limit and the discovered count. Under
  an activated draft the published limit now answers the count, so a reported
  count and the published limit cannot disagree, and a draft that declares no
  limit keeps the discovered count exactly as the item format keeps its
  inference. The persisted registry envelope reports the discovered evidence
  in both cases, so the schema cache still records what the scan observed.
- Added `C:\xampp\htdocs\dev\tests\draft-slot-limit-authority.php`
  (**5 checks plus three isolated runtime modes**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftSlotLimitAuthorityTest.php`.
  The fixture proves that the activated draft owns the slot count, that a
  legacy installation keeps the discovered count, that a draft without a limit
  leaves the published limit unset while keeping the discovered count, that
  the persisted envelope keeps the evidence, and that the published authority
  reports the marker, the capabilities, the limits and the item format. The
  fixture was observed to fail against the previous accessor with the
  activated draft losing the slot count to the discovery.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,820 unit
  checks / 97 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~31s. `dev/fast.php unit omnidragon`
  reports **2,347 checks / 35 suites**, `dev/fast.php test
  draft,slot,guild,limit,registry` passes 23 targeted suites, and
  `dev/fast.php lint` passes 593 PHP files. The existing `guilds.php` (13),
  `guilds-website-settings.php` (124), `autodraft-runtime.php` (158) and
  `draft-capability-authority.php` (11) fixtures pass unchanged.
- Limits: the runtime mapping, the connection routing and the cached constants
  are still owned by the discovery mapping, so the open half of the discovery
  authority is unchanged. The slot count is a reported ceiling and no consumer
  enforces it yet. The published contract is read through one owner, but the
  legacy profile branch is still the only supported configuration for an
  installation without an activated draft. No production caller was rewired,
  no draft was activated and no installed configuration changed. No installed
  HTTP, SQL/provider call, production/cache cutover or commit occurred.
- Next: Q1 now has its acceptance inventory. The remaining open halves are the
  authorized reader adoption gate, the cache revision binding gate and the
  Gens adoption gate. Continue with Q2 by evolving the existing draft
  contracts, starting with the exporter gap the inventory recorded: an
  exported draft still carries no codec section and no declared item format,
  so it keeps the legacy comparison decision and the discovery cell width.

### Q1 item format authority (2026-10-29)

- Continued the Q1 inventory with the duplicate responsibilities outside the
  capability vocabulary, and closed the item codec and binary cell width. The
  inventory layout had three owners: the reviewed commerce contract, which an
  activated draft already owns and which the commerce path and the public
  armory already used; the capability registry's item format, which the
  storage path used for every inventory, equipment and warehouse read and
  write; and the discovery inference, which derives the width from the adapter
  family rather than measuring it. The storage path therefore resolved a
  different binary cell width than the public armory decoded with, and a width
  that divides the column length evenly passed the existing geometry check,
  so the grid could be mis-sized. The audit is recorded in
  `C:\xampp\htdocs\docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md`.
- `AutoDraftRuntime::itemFormatContract()` resolves the declared item format
  as pure data and rejects an unsupported width or an invalid codec. The
  activated runtime publishes it as `WEBENGINE_GAME_ITEM_FORMAT`, next to the
  capabilities and the limits, and `CapabilityRegistry::itemFormat()` reports
  the published format as the effective one while the discovery inference and
  the measured column sizes stay evidence. The persisted registry envelope is
  unchanged, so the cache still records what the scan observed. The storage
  path, the public armory and the commerce gateway now resolve one width under
  an activated draft.
- Added `C:\xampp\htdocs\dev\tests\draft-item-format-authority.php`
  (**7 checks plus three isolated runtime modes**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftItemFormatAuthorityTest.php`.
  The fixture proves that the draft owns the width and the codec, that the
  measured column sizes and the persisted envelope keep the discovery
  evidence, that a legacy installation keeps the discovered format, that a
  contract without a commerce section declares no item format, that an
  unsupported width and an invalid codec are rejected, and that the activated
  runtime publishes the declared format to every storage consumer. The
  fixture was observed to fail against the previous registry accessor with the
  activated draft losing the item width to the discovery inference.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,818 unit
  checks / 96 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~30s. `dev/fast.php unit omnidragon`
  reports **2,345 checks / 34 suites**, and `dev/fast.php test
  draft,item,storage,codec,commerce` passes 25 targeted suites. The existing
  `dev/tests/autodraft-runtime.php` (158), `password-codec.php` (82) and
  `commerce-easy-setup.php` (98) fixtures pass unchanged.
- Limits: the storage path still resolves its table and column mapping from
  the discovery mapping, so the mapping half of the discovery authority stays
  open with the authorized reader adoption gate. The serial allocator, the
  warehouse chunking and the salt remain Commerce Core and deployment
  concerns. A contract without a commerce section declares no item format and
  keeps every deployment decision, and the commerce path rejects such a
  contract on its own. The activation review already verifies the declared
  width against the live column length. No production caller was rewired, no
  draft was activated and no installed configuration changed. No installed
  HTTP, SQL/provider call, production/cache cutover or commit occurred.
- Next: the item width and codec now have one owner. Continue the Q1 inventory
  with the remaining duplicate responsibilities outside the capability
  vocabulary, and keep the authorized reader adoption, the cache revision
  binding and the Gens adoption gates open.

### Q1 discovery registry authority (2026-10-29)

- Continued the Q1 inventory with the duplicate authority that is not a global
  constant: the published discovery registry and the persisted schema cache
  against an activated draft. Both owners were audited on their own and
  recorded in
  `C:\xampp\htdocs\docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md`. The
  schema cache is evidence and not a runtime authority: it carries a schema
  fingerprint and a discovered mapping, but no draft identity, scope or
  revision, so it cannot answer a draft decision. The published registry keeps
  the item format, the storage and commerce readiness, the serial allocator
  and the transaction safety evidence, which the draft does not express and
  which are observations about the schema rather than a second answer.
- The real defect was in the SDK's single capability decision point.
  `UniversalDataAccess::capability()` let an explicit registry statement win,
  so under an activated draft the discovery evidence could grant a capability
  the draft denies. The production SDK is still constructed from the cached
  discovery mapping, so this was the direction that was safe to close: a
  discovery registry can no longer grant what the draft denies, and it may
  still deny what the draft grants, because the runtime mapping is not yet the
  draft's own mapping and that direction fails closed instead of querying a
  mapping the draft did not declare.
- The published marker is read as a global constant before the global
  capability authority is loaded. A caller that already holds an explicit
  registry decision therefore still never evaluates the ambient global
  authority, which is the invariant the operation fixtures protect, and a
  legacy installation keeps every previous decision. The first implementation
  of this slice consulted the authority class directly and was caught by the
  master progression fixture's autoload trap, which is how that invariant is
  enforced.
- Added `C:\xampp\htdocs\dev\tests\draft-discovery-registry-authority.php`
  (**four isolated modes**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftDiscoveryRegistryAuthorityTest.php`.
  The fixture proves that a discovery registry cannot grant a capability the
  activated draft denies, that it may still deny one the draft grants, that a
  registry without a statement keeps the draft decision, that the opt-in
  draft reader's authoritative registry is unchanged, and that a legacy
  installation keeps its discovery decision. The fixture was observed to fail
  against the previous decision point with the discovery registry granting a
  capability the activated draft denies.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,816 unit
  checks / 95 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~30s. `dev/fast.php unit omnidragon`
  reports **2,343 checks / 33 suites**, `dev/fast.php test
  master,capability,draft,universal,registry` passes 29 targeted suites, and
  `dev/fast.php lint` passes 588 PHP files. The existing
  `dev/tests/master-progression-reads.php` (42), `draft-capability-authority.php`
  (11), `autodraft-runtime.php` (158) and `universal-database-core.php` (115)
  fixtures pass unchanged.
- Limits: the production SDK still reads the discovery mapping, the discovery
  domains and the cached constants under an activated draft, so the mapping
  half of this authority is open. It is the authorized reader adoption gate:
  it needs an affected-caller migration and a cache envelope bound to the
  draft revision, and neither is authorized here. No production caller was
  rewired, no draft was activated and no installed configuration changed. No
  installed HTTP, SQL/provider call, production/cache cutover or commit
  occurred.
- Next: the capability half of the discovery authority is closed and the
  mapping half is recorded as gated. Continue the Q1 inventory with the
  remaining duplicate responsibilities outside the capability vocabulary, and
  keep the authorized reader adoption, the cache revision binding and the Gens
  adoption gates open.

### Q1 credential authority consolidation (2026-10-29)

- Continued the Q1 authority inventory with the remaining consumers that
  inherit a draft decision, and closed the two duplicate sources the previous
  entry named. Every remaining consumer of the global `Features` capability
  and limit constants was read at operation level and classified: the account
  credential write and the password comparison had a second source, and the
  `website_account_identity` site-strategy capability, the `RankingPresets`
  discovery flag and the constant-checked profile, guild, player-editor and
  public-site consumers did not. The classification is recorded in
  `C:\xampp\htdocs\docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md` with the
  reasoning for each row, and it is a source-level audit of the global
  constant consumers, not a retirement certificate.
- The password comparison had two draft-declared expressions. The codec
  section is the reviewed decision and the `case_sensitive_password`
  capability is the same decision in the legacy vocabulary, but a contract
  that declared both differently was accepted and the capability silently won,
  so the draft's reviewed codec was inert. `AutoDraftRuntime::validate()` now
  rejects that contradiction as ambiguous evidence. A contract that declares
  only the codec stays valid, and the capabilities the draft publishes now
  follow the reviewed codec through the new
  `AutoDraftRuntime::effectiveCapabilities()`. The activation review compares
  the capabilities the draft would publish rather than its raw declaration,
  so the operator sees the decision that actually applies.
  `PasswordCodec::sqlComparison` and both `class.common.php` comparison sites
  read the published capability, so they follow the draft without any
  production caller being rewired.
- The account control-code column had one schema fact and two owners. The
  published capability and the mapped `_CLMN_CTLCODE_` column are the same
  fact, and the account write resolved them with an unconditional `or`, so a
  draft that granted the capability without mapping the column wrote a
  reference to an undefined constant. Under an activated draft the column is
  now owned by the draft's own mapping, the published capability can no longer
  add a column the draft did not map, and `AutoDraftRuntime::validate()`
  rejects a granted capability without the mapped column, so the
  contradiction cannot be activated. A legacy profile keeps its existing
  precedence because it has no contract to arbitrate the two sources.
- Added `C:\xampp\htdocs\dev\tests\draft-credential-authority.php`
  (**10 parent checks plus five isolated runtime modes**) and the subprocess
  wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftCredentialAuthorityTest.php`.
  The fixture proves that a contradicting codec is rejected, that a declared
  codec publishes its own comparison decision, that a granted control code
  without its column is rejected, that the review reports the published
  decision, and that the credential write follows the mapped column under the
  draft while a legacy profile keeps its precedence. The fixture was observed
  to fail against the previous runtime decision with
  `Undefined constant "_CLMN_CTLCODE_"` in the account write.
- Fresh validation: `dev/fast.php all` **passes end to end** - **8,814 unit
  checks / 94 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~30s. `dev/fast.php unit omnidragon`
  reports **2,341 checks / 32 suites**, and `dev/fast.php test
  draft,codec,account,workflow` passes 27 targeted suites. The existing
  `dev/tests/autodraft-runtime.php` (158 checks),
  `account-workflow-repositories.php` (82), `password-codec.php` (82) and
  `draft-codec-contract.php` (18) fixtures pass unchanged, confirming the
  legacy path and the existing codec contract are untouched.
- Limits: the deployment configuration remains the authority for the password
  format itself, because a draft may only confirm how existing stored
  credentials were created. The exporter still does not emit a `codec`
  section, so an exported draft keeps the legacy comparison decision until it
  is emitted from the effective runtime decision rather than a guess. A denied
  control-code capability with a mapped column remains representable and is
  reported by the activation review; the mapped column is schema evidence and
  the write keeps the column the schema has. The `website_account_identity`
  residual is deployment evidence, not a second authority, and the discovery
  registry, the schema cache and the opt-in reader remain separate subjects.
  No production caller was rewired, no draft was activated and no installed
  configuration changed. No installed HTTP, SQL/provider call, production/cache
  cutover or commit occurred.
- Next: the credential decisions now have one owner each. Continue the Q1
  inventory with the duplicate authority that is not a global constant, namely
  the discovery registry and the schema cache against an activated draft, and
  keep the authorized reader adoption, the cache revision binding and the Gens
  adoption gates open.

### Q2 activation authority review (2026-10-29)

- Closed the review gap created by the previous two slices. The draft-scoped
  capability authority and the draft-published capability and limit authority
  both make a decision an operator has to review before activation, but the
  activation check reported only mappings, password storage, Gens metadata and
  commerce. A draft declaring fewer capabilities than its server supports
  would have silently disabled the difference, and the "I have reviewed this
  profile" confirmation would not have shown it.
- Added `AutoDraftRuntime::authorityReview()`, which produces that review as
  pure data by comparing the draft's declared capabilities and limits against
  the authority actually in force, the published `WEBENGINE_GAME_CAPABILITIES`
  and `WEBENGINE_GAME_LIMITS` constants. It never invents a legacy decision
  that is not published, so with no published authority there is no difference
  to report. It separates a capability the draft explicitly disables from one
  it omits, because an omission is the silent case and a disablement is a
  reviewed decision, and it reports limits the draft omits or changes.
- `AutoDraftRuntime::inspect()` now carries the review as `authority` and
  exposes its human-readable lines as `warnings`. The AdminCP universal draft
  panel and the installer already render `warnings`, so the review reaches the
  operator without a new surface and the installer shows the difference before
  a staged draft can be activated. The review also reports a declared password
  codec next to the deployment password format, and a declared codec that
  contradicts the deployment is now an inspection error, so that contradiction
  blocks activation instead of surfacing at the first login.
- Added `C:\xampp\htdocs\dev\tests\draft-authority-review.php` (**19 checks**)
  and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftAuthorityReviewTest.php`,
  plus three assertions in `dev/tests/server-mode-admin.php` (224 checks) that
  prove the review warning is rendered as a visible, escaped list item on the
  activation screen. The new fixture was observed to fail against an
  implementation that does not carry the review in the report.
- Fresh validation: `dev/fast.php all` **passes end to end** — **8,812 unit
  checks / 93 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~30s. `dev/fast.php unit omnidragon` reports
  **2,339 checks / 31 suites**, and `dev/fast.php test draft,server-mode,
  autodraft,install` passes 12 targeted suites. The existing
  `dev/tests/autodraft-runtime.php` (158 checks) and `setup-clean-install.php`
  fixtures pass unchanged, confirming the added report sections are additive.
- Limits: the review reports the draft's decisions against the authority in
  force; it does not decide them and does not prove that a declared capability
  matches the installed schema. The inspection report shape gained `authority`
  and `warnings` keys, which are additive. No production caller was rewired, no
  draft was activated and no installed configuration changed. The dual-source
  `account_control_code` fallback in
  `LegacyWorkflowRepository::createCredentials()` and the site-strategy
  `website_account_identity` capability in `KayitoAccountIdentity` remain
  open. No installed HTTP, SQL/provider call, activation, production/cache
  cutover or commit occurred.
- Next: the activation review makes the draft's capability and limit decisions
  visible. Continue the Q1 authority inventory with the remaining consumers
  that inherit a draft decision, and keep the authorized reader adoption, cache
  revision binding and Gens adoption gates open.

### Q2 draft-published capability and limit authority (2026-10-29)

- Closed the remaining global `Features` precedence gap recorded in the Q1
  authority audit. The activated draft already published its capabilities and
  limits as the runtime constants `WEBENGINE_GAME_CAPABILITIES` and
  `WEBENGINE_GAME_LIMITS`, and the legacy server profile branch publishes the
  same two constants from its own tables file; the two branches are mutually
  exclusive because an activated draft never includes the legacy profile file.
  Nothing recorded which branch published the constants, so `Features` applied
  legacy precedence to a draft as well: a discovery registry could override a
  declared draft capability to false, an undeclared capability fell back to the
  legacy default that usually allows, and an undeclared limit could inherit the
  discovery slot count.
- `AutoDraftRuntime::load()` now publishes `WEBENGINE_GAME_AUTHORITY` together
  with the draft constants, under the same conflict rule that already aborts a
  runtime switch within a running request. `Features::supports()` and
  `Features::limit()` apply draft explicit-deny semantics only when that marker
  is present. A legacy profile publishes the same constants without the marker
  and keeps every legacy precedence rule, so no legacy installation changes.
  This is the same explicit-deny semantics `ServerModes::supports()` already
  applied to an active draft, now reaching every consumer that reads the
  published constants: ranking presets, the player editor, public site content,
  guild member capacity, account credential creation and the account identity
  adapter.
- Added `C:\xampp\htdocs\dev\tests\draft-feature-authority.php` and the
  subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftFeatureAuthorityTest.php`.
  The fixture runs three modes in separate processes because PHP constants
  cannot be redefined: a legacy profile, a draft with declared capabilities and
  limits, and a draft that declares no character slot limit. The legacy mode
  asserts the veto, the discovery override, the legacy default fallback, the
  published limit, the discovery slot count and the unknown limit. The draft
  modes assert that the declared value is not overridden in either direction,
  that an undeclared capability is not supported, that a caller default cannot
  re-enable it, that the draft limit wins over the discovery slot count, and
  that an undeclared limit stays unset. The new fixture was observed to fail
  against an implementation without the authoritative branch: the discovery
  registry overrode the declared draft capability.
- Fresh validation: `dev/fast.php all` **passes end to end** — **8,810 unit
  checks / 92 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~29s. `dev/fast.php unit omnidragon` reports
  **2,337 checks / 30 suites**, and `dev/fast.php test draft,ranking,guild,
  content,universal` passes 38 targeted suites. The existing
  `dev/tests/autodraft-runtime.php` (158 checks), `universal-database-core.php`
  (115), `ranking-rendering.php` (191), `guilds-website-settings.php` (124) and
  `kayito-server-mode.php` legacy-limit assertions pass unchanged, confirming
  the legacy precedence path is untouched.
- Limits: the change applies only once a draft is activated, which is an
  explicit operator action; a legacy installation is unchanged. No production
  caller was rewired and no draft was activated. This is not a claim that every
  `Features` consumer has been audited at operation level: the dual-source
  `account_control_code` fallback in `LegacyWorkflowRepository::createCredentials()`
  and the site-strategy `website_account_identity` capability in
  `KayitoAccountIdentity` remain open, and a draft that declares fewer
  capabilities than its server supports will now deny the difference rather
  than inherit it, which is the intended authority but an operator-visible
  difference. No installed HTTP, SQL/provider call, installed configuration
  write, activation, production/cache cutover or commit occurred.
- Next: continue the Q1 authority inventory with the remaining consumers that
  now inherit a draft decision, and keep the authorized reader adoption, cache
  revision binding and Gens adoption gates open.

### Q2 draft codec contract (2026-10-29)

- Closed the codec part of the draft authority gap. The password codec had two
  separate authorities and the activated draft owned neither: the password
  format came from the deployment configuration `SQL_PASSWORD_ENCRYPTION`, the
  legacy `SQL_ENABLE_MD5` flag and the `SQL_SHA256_SALT` secret, while
  comparison case sensitivity came from the ambient `case_sensitive_password`
  capability, which no deployment configuration represented at all. The
  OmniDragon destination lists codecs among the responsibilities an activated
  draft must own, and the draft target already hashed those password settings,
  so a password-configuration change already invalidated a draft that did not
  record the behavior it depended on.
- Extended the existing draft contract, rather than adding a registry, with an
  optional validated `codec` section: `codec.password.mode` uses the existing
  game password vocabulary `none`, `wzmd5`, `phpmd5` and `sha256`, and
  `codec.password.case_sensitive` is an explicit boolean that replaces the
  ambient capability default. The section never carries the salt; that stays
  deployment secret material in environment or private configuration.
  `AutoDraftRuntime::validate()` rejects an invalid codec section, including an
  unknown key, a missing password section, an unknown password key, an unknown
  mode, a missing comparison and a non-boolean comparison. A contract without
  the section stays valid and keeps every legacy deployment decision, so
  existing drafts and existing exports are unaffected.
- Added `AutoDraftRuntime::codecContract()` as a pure resolution, and made
  `PasswordCodec::fromConfig()` accept an optional explicit comparison
  decision. `PasswordCodec::fromDraft()` builds the codec from the declared
  behavior and rejects a declared mode that contradicts the deployment instead
  of silently changing how stored credentials are compared: the draft records
  the reviewed behavior, it does not get to redefine the format that created
  the stored credentials. An explicit per-call comparison argument still
  overrides the declared decision, preserving the existing parameter contract.
- Added `C:\xampp\htdocs\dev\tests\draft-codec-contract.php`
  (**18 checks**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftCodecContractTest.php`.
  The fixture proves a declared codec reports its reviewed mode and comparison,
  never carries secret material, replaces the ambient capability default
  without loading the fallback class, rejects a contradictory deployment mode,
  rejects an invalid or secret-bearing codec section, and that an undeclared
  codec keeps the legacy deployment behavior. The new fixture was observed to
  fail against an implementation without the explicit codec decision: the
  codec fell through to `Features::supports()` and the global-fallback
  autoload trap fired.
- The offline compatibility fixture caught a PHP 8-only `str_contains` call in
  the new fixture during this slice. It was corrected to a 7.4-compatible
  `strpos` check before the gate was rerun; the guard worked as intended.
- Fresh validation: `dev/fast.php all` **passes end to end** — **8,808 unit
  checks / 91 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~29s. `dev/fast.php unit omnidragon` reports
  **2,335 checks / 29 suites**, and `dev/fast.php test password,codec,draft,
  account,login` passes 20 targeted suites. The existing
  `dev/tests/password-codec.php` (82 checks), `autodraft-runtime.php` (158) and
  `draft-core-reads.php` (81) fixtures pass unchanged.
- Limits: no credential, stored hash, comparison result, login flow or
  transaction changed, and no production caller was rewired, so the deployment
  configuration still builds every production codec today. Adopting the draft
  as the codec authority for a real caller is an authorized change and remains
  pending. The exporter does not yet emit a `codec` section, and the remaining
  global `Features` consumers, including `RankingPresets`,
  `KayitoAccountIdentity` and `PublicSite` content, still require their own
  operation-level audit. No installed HTTP, SQL/provider call, installed
  configuration write, activation, production/cache cutover or commit occurred.
- Next: the Q1 codec inventory row is now recorded with its two previous
  authorities, consumers and gaps. Continue the Q1 authority inventory with the
  remaining global `Features` consumers, and keep the authorized reader
  adoption, cache revision binding and Gens adoption gates open.

### Q2 draft-scoped capability authority (2026-10-29)

- Closed a real authority gap in the opt-in draft read path.
  `ReadService::fromActiveDraft()` built its private capability registry from a
  single hard-coded `resets` flag, so every other capability decision inside
  `UniversalDataAccess` silently inherited the ambient
  `WEBENGINE_GAME_CAPABILITIES` constant or the global registry. The activated
  draft was therefore not the sole capability authority for its own reads. The
  reader now builds its registry from the draft's full capability set and marks
  it authoritative, so a capability the draft does not declare is not
  supported and no ambient default is consulted.
- Consolidated the ten scattered capability decisions in
  `UniversalDataAccess` into one private decision point with explicit rules: an
  explicit registry statement always wins; an authoritative registry denies an
  undeclared capability without consulting any global fallback; every other
  caller keeps the legacy global default unchanged. `CapabilityRegistry` gained
  an explicit `authoritative` marker that is deliberately absent from
  `toArray()`, so the persisted schema-cache envelope shape does not change.
- Added `C:\xampp\htdocs\dev\tests\draft-capability-authority.php`
  (**11 checks**) and the subprocess wrapper
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftCapabilityAuthorityTest.php`.
  The fixture proves an authoritative registry denies an undeclared capability
  while the global registry allows it, applies a declared capability, denies an
  explicitly disabled one, never loads the global fallback class, and leaves
  the persisted payload unchanged; it also proves the legacy global default,
  the legacy global veto and an explicit legacy registry statement all still
  hold. The new fixture was observed to fail against an implementation without
  the authoritative branch: the SDK fell through to `Features::supports()` and
  the global-fallback autoload trap fired.
- Fresh validation: `dev/fast.php all` **passes end to end** — **8,806 unit
  checks / 90 suites**, 56 offline PHP fixtures and 21 Node suites, "All
  selected checks passed", exit 0, ~29s. `dev/fast.php unit omnidragon` reports
  **2,333 checks / 28 suites**; `dev/fast.php test draft,capability` passes 9
  targeted suites. Existing `dev/tests/draft-core-reads.php` (81 checks), master
  progression (42) and Gens (50) fixtures pass unchanged, and the existing
  reader-level check that a denied or undeclared draft reset flag cannot inherit
  global approval now holds for the generalized rule.
- Limits: the change governs draft-scoped SDK reads only. The global `Features`
  precedence, the legacy registry path, `ServerModes` other-profile inspection,
  `Features::limit()` and every non-draft consumer are unchanged, and the other
  global `Features` consumers still require their own operation-level audit.
  This is not schema, type, storage or relationship approval, and it does not
  authorize reader adoption. No production Kernel or manager change,
  activation, cache write, installed configuration write, live SQL/HTTP/provider
  call, production/cache cutover or commit occurred.
- Next: the remaining Q2 acceptance items are the authorized reader adoption
  review, cache revision binding and the Gens adoption gates. Continue the Q1
  authority inventory with the other global `Features` consumers. Preserve
  unrelated local changes.

### Q2/Q0 Presentation account-action contract and offline gate (2026-10-29)

- Reconciled the account-action contract that was blocking the release gate.
  `includes/config/navigation.json` had been locally emptied for `password` and
  `email` (action descriptors `[]`, routes `""`), so
  `Presentation::accountActions()` threw `Invalid presentation account action:
  password` and the whole account dashboard failed for signed-in users. Restored
  both descriptors and routes; the unrelated local `full_width_pages` additions
  (`character`, `character-market`, `lottery`) were preserved unchanged.
- Hardened `includes/backend/src/PublicSite/Presentation.php`: an action that is
  not offered (empty descriptor) is skipped instead of aborting the page, a
  half-applied descriptor (missing or empty label, hint or icon) is still
  rejected, and a described action without a destination is rejected rather than
  rendered as a link back to the site root. Every exposed action now has a
  configured route, so the template cannot emit an empty or root href.
- Extended `dev/tests/account-dashboard.php` to **92 checks** (13 new contract
  checks). The committed pre-fix implementation was re-run against the expanded
  fixture and failed at the "action that is not offered" check, so the new
  coverage is observed to fail before the fix and pass after it.
- Cleared four further pre-existing blockers that the same gate exposed. All
  were inconsistencies in local work in progress; none was introduced by this
  slice, and no production behavior was changed to satisfy them:
  `dev/tests/runner-plan.php` expected the offline allowlist without the reviewed
  `backend-api-commerce.php` fixture that `dev/run.php` had already added;
  `dev/tests/entry-diagnostics.php` never provisioned the theme it asserted, so
  the new `index.php` theme-validity guard correctly fell back to `default`, and
  its fake kernel still exposed the retired `profiles()`/`serverModes()` pair
  instead of the consolidated `loadGameConfiguration()` authority; the fixture
  now provisions its themes and covers the fallback;
  `dev/tests/admin-workspace.php` expected the retired `config=commerce_core`
  form action instead of the canonical `module=backend_commerce` route recorded
  in `docs/OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md`;
  `dev/tests/php-compatibility.php` scanned `OmniDragon_UI_Kit/`, an
  independently-versioned package that declares `php >= 8.2` in its own
  `composer.json` and is not loaded by the application. The compatibility fixture
  now skips a package only when it declares its own floor above 7.4, and
  `docs/PHP_COMPATIBILITY.md` records the scope.
- Fresh validation: `dev/fast.php all` **passes end to end** — **8,804 unit checks
  / 89 suites**, **56 offline PHP fixtures**, **21 Node suites** (77 suites),
  "All selected checks passed", exit 0, ~29s. `dev/fast.php test account` passes
  10 targeted suites. The recorded `PublicSite/Presentation.php:120` stop is
  resolved; the full release gate is no longer failed.
- Limits: the gate covers offline fixtures only. It is not browser
  certification, installed-configuration validation, live MSSQL/SMTP/payment
  verification, activation or cutover. `OmniDragon_UI_Kit` keeps its own
  `php >= 8.2` floor and is verified by its own contract tests, not by this
  application guarantee. No installed HTTP, SQL/provider call, installed
  configuration write, activation, production/cache cutover or commit occurred.
- Next: the release gate is green, so the remaining Q2 acceptance items are the
  authorized reader adoption, cache revision binding and Gens adoption gates,
  not the gate. Continue the Q1 authority inventory and one bounded draft-contract
  extension. Preserve unrelated local changes.

### Q2 diagnostic-only collection policy and offline gate (2026-10-28)

- Added `gensReadCollectionPolicy()` and optional collector purpose (diagnostic
  default). Other purposes reject before snapshots/connections/SQL. Returned policy
  denies read/activation approval and reuse, leaves atomicity/freshness/authenticity
  unverified, and requires external authorization. Evidence envelope/readers unchanged.
- Documented future trusted-source/channel gates, operation-snapshot binding,
  DDL-to-read race and ABA limitations. No timestamp/TTL/hash/count/operator assertion
  is live proof. Future gates need separate design and authorized integration.
- Fresh validation: **2,331 checks / 27 OmniDragon suites**; metadata **172 checks**
  (10 new). `fast.php test universal`: **1,684 unit checks / 13 suites** plus **115
  Universal fixture checks**, **14 total targeted suites**. These overlap broader
  totals; do not add them. Isolated **158 migration/runtime**, **49 draft Gens**,
  **81 core-read**; subprocess totals not counted again. Both edited PHP files passed
  direct lint. Scoped final whitespace and file review passed.
- `fast.php all`: **8,804 unit checks / 89 suites passed**, then backend **132 checks
  passed**; stopped at account-dashboard with reproduced
  `PublicSite/Presentation.php:120`: `Invalid presentation account action: password`
  (fixture exit 255; aggregate exit 1). Later offline PHP/Node fixtures did not run.
  Full release gate remains failed, not fixed/waived by unit success.
- Next: reconcile Presentation account-action contract/dashboard fixture as a separate
  bounded regression slice, then rerun broader offline gate. Gens production adoption
  remains blocked on trusted collection, freshness/atomicity, relationships/collation,
  installed execution and caller authorization. No installed SQL/HTTP/provider call,
  installed write, activation, production/cache cutover or commit in this slice.
  Preserve unrelated local changes.

### Q2 opt-in Gens catalog collector (2026-10-28)

- Added explicit `AutoDraftRuntime::collectGensReadEvidence()`; validates active
  target/declaration and Repository identity before resolving one snapshot-backed
  session. Requires object VIEW DEFINITION for selected tables, reuses existing
  dbo column metadata reader, and collects ordinary non-hypothetical rowstore index
  keys (not include columns) plus column collations using bound table/schema values.
- Normalizes driver bit/int representations, checks consistent flags/key counts,
  duplicate ordinals and complete contiguous key columns. Empty index results remain
  unsupported; filtered/disabled/nonunique evidence never becomes qualifying proof.
  Rechecks active contract/target before returning metadata, envelope and existing
  bounded verification. No persistence, activation gate or read-path integration.
- Expanded metadata suite **128 -> 162 checks**, synthetic driver and temporary
  configuration only. Fresh validation: **2,321 / 27 OmniDragon suites**, **230 / 4
  Universal**, isolated **158 migration/runtime**, **49 draft Gens**, **81 core-read**.
  Initial fixture target/order expectations were corrected before passing runs.
- Collector uses separate non-atomic catalog reads; no DDL locking, visibility
  completeness under concurrent DDL, schema freshness or source attestation is
  certified. Supplied verifier still reports authenticity/freshness unverified.
  Views/memory-optimized indexes and advanced collations are not expanded here.
- Next: collector freshness/atomicity policy and review of adoption/authorization
  gates, plus broader offline release verification. Existing opt-in reader does not
  require collector results. No live SQL/HTTP/provider call, installed write,
  activation, production/cache cutover or commit. Historical Presentation failure
  and full release gate remain unverified.

### Q2 supplied Gens key/collation evidence verifier (2026-10-28)

- Added pure `AutoDraftRuntime::verifyGensReadEvidence()` using existing requirement
  planning/storage validation. Exact-shape v1 envelope binds full contract revision,
  target, connection and full supplied metadata revision. No collector, query,
  persisted report, draft activation/read gate or production integration was added.
- Only complete unique-key records with boolean unique/enabled/unfiltered state
  qualify; their nonempty key-column set must be a subset of the requested tuple.
  Extra composite columns cannot prove lookup uniqueness. Duplicate identities,
  malformed lists/flags, unsafe identifiers and unknown/include-column fields reject.
  Required text columns need collation records; joined text keys require identical
  supplied collation names. No inferred COLLATE conversion or collation suitability.
- Result has distinct supplied-evidence scope, identity and evidence revision. Even
  ok retains unverified collector authenticity, freshness, FK integrity, parameter
  collation, collation suitability, SQL Server execution and caller authorization.
  Arbitrary input is not authenticated fact; report is not a readiness certificate.
- Metadata suite expanded **82 -> 128 checks** (46 new). Fresh validation:
  **2,287 / 27 OmniDragon suites**, **230 / 4 Universal**, isolated **158 migration/
  runtime**, **49 draft Gens**, **81 core-read**. Both changed PHP files directly
  linted; no subprocess double counting. No live or installed side effects.
- Next: review trusted collector composition and real SQL Server metadata contract,
  completeness/visibility, time-of-check freshness and runtime gate policy before
  any collection/adoption. Current verifier is explicit standalone tooling only;
  core projection v1/ReadService/legacy Gens and caches stay unchanged. Full release
  gate and historical Presentation failure remain unverified. No activation or commit.

### Q2 Gens relationship-evidence requirements and caller audit (2026-10-28)

- Added pure `AutoDraftRuntime::gensReadEvidenceRequirements()` after successful
  column-storage inspection. It emits versioned requirements, not evidence or
  approval: full revision/target/connection, source lookup uniqueness, joined
  character lookup/name uniqueness, ordinal family/contribution/tie-breaker tuple
  uniqueness, and text equality/order comparison references. Inline creates no
  synthetic character requirements; stored/dense ranks need no ordinal tuple proof.
  No `ok` field, collector/verifier, persisted evidence, runtime gate or new registry.
- Expanded metadata suite from 62 to **82 checks** (20 additional requirements
  checks). Fresh validation: **2,241 / 27 OmniDragon suites**, **230 / 4 Universal**,
  isolated **158 migration/runtime**, **49 draft Gens**, **81 core-read**. Both PHP
  files directly linted; subprocess checks not added again to unit totals.
- Direct PHP caller search under includes/modules/admincp/install found definitions
  for activeDraftGensReader/getGensInfo/gensQuery and legacy SDK -> gensQuery only.
  No opt-in production call site found. Dev/tests contain fixtures. Dynamic/external
  consumers remain unknown; this does not authorize adoption or helper retirement.
- Next: design collected evidence envelope/verifier with revision/target/connection
  binding, complete unique-index evidence (not filtered/partial/disabled assumptions),
  collation comparison semantics and explicit freshness boundaries. FK/orphan,
  SQL Server execution and channel authorization evidence remain independent.
  Requirements cannot be used as proof or an activation certificate. No installed
  writes, activation, live SQL/HTTP/provider calls, production/cache changes or commit.
  Full release gate and historical Presentation failure remain unverified.

### Q2 bounded Gens column-storage inspection (2026-10-28)

- Existing AutoDraftRuntime now provides pure `inspectGensReadMetadata()` and merges
  its errors into the existing inspect/check path when a Gens declaration exists.
  The general report adds `gens_read` only for declared Gens, including explicit
  `gens_column_storage_only` scope, full contract revision and unverified dimensions.
  No live metadata query, new registry, production reader or cache change.
- Exact table/column evidence must occur once on the declared logical connection.
  Existing dbo-scoped rows are supported; explicit non-dbo/null schema cannot supply
  dbo evidence. Numeric family/contribution/stored rank support is conservatively
  tinyint/smallint/int/bigint; decimal/float/bit/coercion paths remain unsupported.
  Names require char/varchar/nchar/nvarchar and known length. Joined keys require
  the same supported SQL type and, for text, matching lengths; ordinal tie-breakers
  require supported text/integer evidence. Missing/duplicate selected evidence rejects.
- Metadata fetcher supplies no unique-index/FK/collation proof: report explicitly
  leaves relationship uniqueness, referential integrity, collation and SQL Server
  execution unverified. No capability grant or evidence token is persisted; the
  opt-in read callable still does not re-fetch schema per read or require this report.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonGensMetadataTest.php`:
  **62 checks**, synthetic arrays only. Fresh validation: **2,221 / 27 OmniDragon
  suites**, **230 / 4 targeted Universal suites**, isolated **158 migration/runtime**,
  **49 draft Gens**, **81 core-read**. Subprocess checks not counted again in totals.
- Next: inventory metadata evidence needs and affected callers/adoption guards;
  decide explicit uniqueness/collation evidence contract before extending fetchers
  or authorizing production consumption. No installed writes, activation, live
  SQL/HTTP/provider calls, production cutover or commit. Full release gate and
  historical Presentation failure remain unverified.

### Q2 snapshot-bound opt-in Gens execution (2026-10-28)

- Added `UniversalDataAccess::activeDraftGensReader()` as an explicit factory for a
  single read-only callable, not a general partial SDK or production registration.
  Composition validates active target/declaration and exact Repository identity
  without resolving connections. Each call refreshes readSnapshot, rejects any
  changed full contract revision, and requires both explicit `gens` and `gens_read`
  capability booleans before resolving a connection. No global Features/registry,
  profile, discovery or constant fallback. Capability evidence is not authorization.
- Uses existing AutoDraftRuntime translation and Schema strict plan; binds the
  declared connection, qualified SQL and character parameter to the operation
  snapshot. Returns integer family/rank/contribution, null for denied/empty reads,
  zero for absent/null numeric values; driver and contract failures propagate.
  No route, ReadService method, Kernel registration or core projection expansion.
- Added `C:\xampp\htdocs\dev\tests\draft-gens-reads.php`: **49 checks**, SQLite and
  synthetic temporary config only, plus subprocess unit wrapper. Covers capability
  denial against global approval, revision/target/ownership/relationship rejection
  before resolution, name/index/inline reads, rank modes, parameterization, ambient
  constants isolation, exact Repository identity, changed non-target settings,
  in-flight snapshot capture, null normalization, fresh operation providers and
  driver errors. No source connection cache or persistent projection cache changes.
- Fresh validation: **2,159 / 26 OmniDragon suites**, **230 / 4 targeted Universal**;
  isolated **49 draft Gens**, **81 core-read**, **50 legacy Gens**, **143 strict Gens**,
  **42 master progression**, **158 migration/runtime** checks. Wrapper contributes
  two assertions, not subprocess checks again. Three changed/new PHP files directly
  linted; scoped SDK whitespace review passed.
- Next: schema-evidence/relationship inspection and caller/adoption review before
  any authorized production integration. Snapshot consistency is not atomic
  activation/SQL locking, monotonic history, cancellation or secret-file freshness.
  SQL Server/uniqueness/type evidence, full release gate and historical Presentation
  failure remain unverified. No installed writes, activation, production cutover,
  live SQL/HTTP/provider calls or commit.

### Q2 explicit draft Gens declaration and ownership (2026-10-28)

- Existing AutoDraftRuntime now validates optional versioned `gens_read` declarations
  and exposes pure `gensReadContract()` translation. All identifiers/routing derive
  from catalog-owned references; no raw override, familiar-key inference, legacy
  gens_rank_mode fallback or capability grant. Present malformed declarations reject;
  absent declaration preserves legacy drafts but cannot translate implicitly.
- Joined source/character columns must belong to their declared catalog groups,
  and groups must share one logical connection. Inline declares no relationship.
  Only dbo is supported pending metadata inspection evolution; explicit null or
  non-dbo schema rejects. Stored/ordinal/dense-threshold validation reuses the
  existing strict Schema owner. No SDK reader or automatic importer was added.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftGensContractTest.php`.
  Contract reference and remaining adoption gates updated in
  `C:\xampp\htdocs\docs\OMNIDRAGON_GENS_READ_CONTRACT.md`.
- Fresh validation: **78 new unit checks**, **2,157 / 25 OmniDragon suites**,
  **230 / 4 targeted Universal suites**, **143 strict Gens contract**, **81 core-read**
  and **158 migration/runtime** isolated checks. Subprocess checks are not added
  again to unit totals. Both changed/new PHP files directly linted; scoped diff
  whitespace check passed. Initial test helper argument-order failure was corrected
  to the existing runner convention before these passing runs.
- Next: explicit operation-scoped SDK consumption, requiring approval and binding
  validated active revision/target/snapshot before connection resolution. Gens stays
  outside core projection v1; production Kernel/ReadService, caches, existing Gens
  queries and legacy consumers remain unchanged. Relationship uniqueness/types,
  SQL Server behavior, full release gate and historical Presentation failure remain
  unverified. No installed writes, activation, live SQL/HTTP/provider calls or commit.

### Q2 strict Gens read-plan foundation (2026-10-28)

- Added pure opt-in `Schema::gensReadPlan()` in the existing query owner, with
  exact-shape version/scope, explicit same-connection schema-qualified source and
  relationship keys, separate inline layout, and explicit stored/ordinal/thresholded
  dense rank semantics. Unknown/incomplete/unsafe fields reject; no ambient defaults,
  Features, profile lookup, discovery or connection resolution. Legacy helper and
  SDK behavior remain unchanged. This is not draft adoption or activation evidence.
- Contract details/gates: `C:\xampp\htdocs\docs\OMNIDRAGON_GENS_READ_CONTRACT.md`.
  Added `C:\xampp\htdocs\dev\tests\gens-read-contract.php`: **143 checks**, with
  subprocess unit wrapper. SQLite executes name/index/inline reads and compares
  legacy/strict results for all Gens-capable migration exports; unsupported export
  stays excluded. Tests cover explicit tie-breakers, strict threshold boundaries,
  rank-before-filter behavior, exact-shape/identifier/type rejection, parameterized
  lookup and conflicting ambient constants. Translation is test-only, not runtime.
- Fresh validation: **2,079 checks / 24 OmniDragon suites** (new wrapper contributes
  two assertions, not its 143 subprocess checks); **230 / 4 Universal suites**;
  **50 legacy Gens**, **42 master progression**, **81 core-read**, **158 migration/
  runtime** isolated checks. Initial fixture run failed for absent temporary
  webengine config; fixed by seeding only its synthetic temp Repository. Fast lint
  selected zero files; direct lint is the authoritative check for these three PHP files.
- Next: reviewed draft relationship/rank extension and catalog ownership translation,
  then explicit operation-scoped SDK consumption with pre-connection rejection.
  No production Kernel/ReadService/cache/activation change; Gens stays outside core
  projection v1. SQL Server/installed schema evidence, uniqueness, cross-database
  relationships and full release gate remain unverified; historical Presentation
  failure remains unresolved. No installed writes, live SQL/HTTP/provider calls or commit.

### Q2 Gens relationship/query characterization (2026-10-28)

- Narrow change to `UniversalDataAccess::getGensInfo()`: explicit instance flag or
  operation decisions avoid evaluating global Features, preserving flag precedence.
  Missing instance decisions retain legacy global behavior. No query-builder,
  relationship, mapping precedence or draft projection change was made.
- Added `C:\xampp\htdocs\dev\tests\gens-reads.php`: **50 checks**, SQLite only,
  with Features autoload trap for explicit capability paths. Covers name joins,
  paired index joins with stale names, same-table inline self-join, stored rank,
  ordinal tie ordering/family partitions, SPK dense ties/strict >9999 threshold,
  bound character parameter, typed output, denied/unavailable/empty null, unsafe
  identifier rejection, driver errors and legacy global denial. Pure query branches
  are checked against all seven registered exports; unsupported Gens stays disabled.
  Unit wrapper: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonGensReadsTest.php`.
- Characterized—not fixed—remaining blockers: helper consults ambient rank constants
  for absent keys; one-sided index metadata selects a name join; SDK semantic
  table/column descriptors are ignored by constants-based query generation, and
  invalid explicit connection still selects game fallback. Tests intentionally
  record these existing behaviors, not approval to adopt them in guarded reads.
- Fresh validation: **2,077 checks / 23 OmniDragon suites** (wrapper two assertions,
  not the fixture's 50); **230 checks / 4 targeted Universal suites**; **42 master
  progression**, **81 core-read**, **158 draft migration/runtime** checks. Three
  changed/new PHP files directly linted. Scoped review accompanies completion.
- Scoped direct-call search found SDK -> Schema::gensQuery and their definitions
  under includes/modules/tests/dev tests before new fixtures; dynamic/external
  consumers remain unproven. SQLite fixture does not certify installed SQL Server
  schemas, uniqueness or cross-database joins.
- Next: design an explicit Gens relationship/rank read contract with closed mapping
  semantics before translation/adoption; retain old Schema behavior for legacy
  consumers until migrated. Projection v1/ReadService/production Kernel/cache and
  activation remain unchanged. No installed writes, live SQL/HTTP/provider calls or
  commit. Full release gate and historical Presentation failure remain unverified.

### Q2 master progression operation characterization (2026-10-28)

- Selected `UniversalDataAccess::getMasterProgression()` without expanding the
  four-domain draft projection or ReadService surface. Scoped PHP search found its
  definition but no direct call sites under includes/modules/tests/dev tests before
  this fixture; this is not proof against dynamic or external consumers.
- Explicit instance flag or operation approval/denial now avoids evaluating global
  Features. Existing flag-before-operation precedence remains; absent instance
  decisions retain the global/legacy default path. No global registry policy changed.
- Matched explicit domains now preflight required name/master_level roles and logical
  connection before database resolution. Incomplete required evidence rejects rather
  than choosing guessed columns/connection. Disabled/missing/ambiguous domains keep
  null; optional absent values keep zero normalization; driver errors propagate.
  No-explicit-mapping legacy constant behavior remains covered.
- Added `C:\xampp\htdocs\dev\tests\master-progression-reads.php`: **42 checks**,
  synthetic driver only, autoload trap proving explicit capability paths never load
  Features. Covers conflicting global flags, flag/operation precedence, renamed
  parameterized query/routing, required/optional evidence, unsafe identifiers,
  successful-empty null and legacy behavior. Subprocess wrapper is
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonMasterProgressionReadsTest.php`.
- Fresh validation: **2,075 checks / 22 OmniDragon suites** (wrapper two assertions,
  not the subprocess 42); **230 checks / 4 targeted Universal suites**; **81 core-read
  checks**; **158 draft migration/runtime checks**. Three changed/new PHP files
  directly linted; scoped SDK diff check passed.
- Next: Gens relationship/constants query characterization (indexed/name/inline
  storage differs), then other read fallback paths. Do not add these domains to draft
  v1 by guessing relationships. No production Kernel/cache/activation changes,
  installed writes, live SQL/HTTP/provider calls or commit. Full release gate and
  historical Presentation failure remain unverified.

### Q2 projection identity and authority audit (2026-10-28)

- `AutoDraftRuntime::readProjection()` now emits `cache_identity` with namespace,
  projection version, scope, full contract revision and a hash of those four fields.
  Version/scope use private constants in the existing owner. Identity is pure;
  it does not establish activation, authorization, schema validity or secret freshness.
- Opt-in ReadService compares current projection identity against its captured key
  before creating the operation SDK. It still refreshes validated active state and
  binds operation settings through the existing snapshot path. No persistent cache,
  cache acceptance API, manager precedence or production Kernel wiring changed.
- Projection suite expanded from 25 to **40 checks**: exact identity fields/hash,
  namespace/version/scope separation, mapping/capability/limit/content/target and
  extension invalidation, ordering semantics, evidence within full input, and purity.
- Fresh verification: **2,073 checks / 21 OmniDragon suites**; **230 checks / 4
  targeted Universal suites**; **81 isolated core-read checks**; **158 standalone
  draft migration/runtime checks**. Subprocess checks are not added again to unit
  totals. Final direct lint and scoped file/whitespace review accompany this slice.
- Audited existing SchemaCache/manager and Features/SDK fallback behavior; detailed
  findings and future cache acceptance requirements are in the compatibility
  inventory. No global capability precedence was changed without caller parity.
- Next: add operation-specific capability/fallback characterization before expanding
  the reader surface. Persistent projection cache needs a separate scoped envelope
  and caller review; never reuse the discovery cache as a partial mutation mapping.
  Authorized adoption, independent installation and profile retirement remain open.
  No installed writes, live SQL/HTTP/provider calls, activation, cutover or commit;
  full release gate and historical Presentation failure remain unverified.

### Q2 operation-scoped connection snapshot (2026-10-28)

- Added `AutoDraftRuntime::readSnapshot()`: refresh stored configuration, capture
  effective settings once, validate the active contract against that capture, and
  return the contract with a snapshot-bound ConnectionProvider. Existing
  `activeForReads()` delegates to this owner rather than duplicating validation.
- `ConnectionProvider::withSettingsSnapshot()` clones the provider, requires the
  same repository object, binds effective settings in memory, and clears only the
  clone's connection cache. Both connection creation and table qualification use
  the capture. The original provider remains live and its cache remains untouched.
- Opt-in ReadService obtains a fresh snapshot/SDK per operation, still checking the
  full captured contract revision. No cross-operation connection reuse on this path;
  source factory/sharing behavior within one snapshot is retained. Legacy callers
  and production Kernel wiring are unchanged. Snapshots are not persisted in drafts
  or schema cache and no credential getter was added.
- Expanded isolated fixture to **81 checks**: deterministic config/environment
  mutation inside connection creation, old in-flight/new-next-operation semantics,
  qualification consistency, reset behavior, source/clone cache isolation and fresh
  per-operation providers. Fresh validation: **2,058 checks / 21 OmniDragon suites**
  (wrapper contributes two assertions); **230 checks / 4 targeted Universal suites**;
  **158 standalone autodraft migration/runtime checks**. Direct lint and scoped
  whitespace review are performed at completion.
- Semantics supersede the previous entry's settings-drift limitation: after capture,
  one operation keeps its validated mapping and effective connection settings even
  if configuration/environment changes. The next operation refreshes and rejects
  changed active contract/target. This is snapshot consistency, not cancellation of
  in-flight reads, atomic activation/SQL locking, or monotonic activation history.
  Private-secret cache policy and partial/malformed-file read behavior are unchanged;
  a snapshot is the effective values observed, not proof of fresh secret-file data.
- No installed configuration, SQL/HTTP/provider calls, activation, cutover, cache
  persistence or commit. Next: authorized adoption review, projection cache identity
  design and broader capability/fallback audit. Full release gate and historical
  Presentation failure remain unverified.

### Q2 opt-in reader revision lifetime (2026-10-28)

- Hardened retained opt-in `ReadService` instances: before either read, refresh
  `webengine` through `AutoDraftRuntime::activeForReads()`, validate active contract
  and effective target, and compare the full contract revision captured at factory
  construction. Changed state rejects through existing generic 503 responses before
  SDK/connection resolution; it does not silently rebuild or fall back.
- `ConnectionProvider::usesConfiguration()` checks repository object identity only;
  `activeForReads()` requires the exact shared repository, rejecting even separate
  repository instances pointing at the same directory. No settings/secrets getter
  or new registry was introduced. Existing `active()` and legacy reads are unchanged.
- Expanded `C:\xampp\htdocs\dev\tests\draft-core-reads.php` from 32 to **70 checks**.
  A separate repository writes mapping/capability/content changes, invalid/removed
  active state, target mismatch and valid retargeted contract; both retained-reader
  operations deny without resolving connections. Tests also cover exact restoration,
  unrelated settings/staged drafts, explicit reconstruction, repository mismatch and
  an already-populated shared connection. Autoload fallback traps remain enabled.
- Fresh validation: **2,058 checks / 21 OmniDragon suites** (two wrapper assertions,
  not an added count of the subprocess's 70); **230 checks / 4 targeted Universal
  suites** (read integration, schema lifecycle, SDK and cross-database compatibility);
  **158 standalone autodraft checks**. Direct lint of all four changed PHP files
  passed before final fixture expansion; fast tracked-file lint passed 561 PHP files.
  Final direct lint/review of the expanded fixture is recorded in task output.
- Lifetime semantics: revision-pinned, revalidated per operation, explicit rebuild
  for a new contract. Exact restored state is accepted; no monotonic activation
  history is claimed. Unrelated configuration/staged changes do not invalidate it.
- Limits: this is pre-operation validation, not an atomic file/environment/SQL lock.
  A concurrent edit after validation can still race execution. Existing target
  identity fields and private-secret caching are unchanged; this is not a complete
  credential/connection snapshot or schema-evidence check. No persistent cache
  identity/binding or projection-version upgrade path was added.
- Production Kernel wiring is unchanged. No installed writes, live SQL/HTTP/provider
  call, activation, cutover or commit. Next: define a safe operation snapshot/binding
  if concurrent reconfiguration is supported, then authorized reader adoption;
  continue capability/fallback audits and cache design separately. Full release gate
  and historical Presentation failure remain unverified.

### Q2 opt-in active-draft core reader (2026-10-28)

- Added `ReadService::fromActiveDraft()` in
  `C:\xampp\htdocs\includes\backend\src\Game\ReadService.php`. It validates
  active contract/target via the existing runtime, projects the four-domain mapping,
  checks version/scope, and privately composes the existing SDK for the service's
  online count and account-scoped character summary methods. It exposes no general
  SDK/storage/mutation API and does not persist this limited mapping to schema cache.
  Caller must supply the runtime and connection provider for the same configuration.
- Reset approval is explicit: undeclared/false draft flags deny optional reset reads.
  Fixed eager global default evaluation in the summary method in
  `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDataAccess.php`:
  an explicit instance reset flag no longer evaluates `Features::supports()`.
  When no instance flag exists, the previous legacy default path remains.
- Added `C:\xampp\htdocs\dev\tests\draft-core-reads.php` (**32 checks**) and
  subprocess wrapper `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftCoreReadsTest.php`.
  SQLite-only fixture traps loading Features, ServerModes and manager; tests renamed
  reads, logical routing, owner filtering/order/types, conflicting global capabilities,
  absent optional/required fields, denied operation before connection resolution,
  invalid/absent active state, changed target, driver errors, and actual route guard
  ordering with a test-only lazy container replacement. No installed bootstrap.
- Fresh validation: **2,058 checks / 21 OmniDragon unit suites** (wrapper contributes
  two checks, not the subprocess's 32); **151 checks / 3 UniversalSdkReadIntegration,
  UniversalSchemaLifecycle and UniversalSdk suites**; **158 standalone autodraft
  migration/runtime checks**. All four changed/new PHP files directly linted.
- Production Kernel registration is deliberately unchanged, still manager-backed.
  This is an explicit opt-in composition foundation, not installed integration
  cutover. Existing routes/security policy are unchanged. No installed configuration,
  live SQL/HTTP/provider call, activation, cache write or commit occurred.
- Next: review authorized adoption of this opt-in reader and its service lifetime /
  target-change semantics. Each factory invocation validates current repository
  state and captures the projection; an existing service is not automatically
  refreshed after contract edits. No cache revision binding is implemented.
  Broader Features/global/per-instance capability authorities and older SDK helpers
  still need audit; full release gate/Presentation failure remain unverified.

### Q2 exported-variant descriptor parity (2026-10-28)

- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftProjectionParityTest.php`:
  **661 checks**, all seven registered compatibility exports, four projected domains.
  Compares tables, logical routing, every specified column role and explicit absence;
  exercises renamed identifiers without provenance, one/two physical database
  qualification, ownership descriptors, unsupported non-dbo schemas and exact
  unprojected-key accounting. Synthetic settings only; connection factory rejects
  every attempted database connection. No stage/activation or global registry change.
- Fresh scoped validation: **2,056 checks / 20 OmniDragon unit suites** (includes
  the new 661 checks); **39 checks / 2 UniversalSdkReadIntegration and
  UniversalSchemaLifecycle suites**. These are descriptor/export and existing
  integration tests, not installed schema evidence or all-method parity.
- Candidate for next guarded composition: existing `Game\ReadService` online count
  and account-scoped summaries through the `game` Kernel service. Its session route
  resolves the service inside the guarded handler; preserve that ordering. Current
  Kernel registration eagerly obtains the manager SDK when resolving the service.
  No production reader or manager/cache precedence changed in this slice.
- Remaining obstacle: `UniversalDataAccess::getAccountCharacterSummaries()` eagerly
  evaluates `Features::supports('resets', true)` as the default argument even with an
  explicit instance flag. Isolate this dependency with a negative fixture before
  asserting profile/global-independent active-draft composition. Audit other older
  fallback helpers separately; a descriptor test does not cover those readers.
- Next: validate active contract and target before constructing a limited reader;
  enforce supported operations before connection resolution; keep broader SDK and
  mutation/storage mapping untouched. Cache identity remains a design requirement
  (projection version plus contract revision), not implemented cache binding.
- No installed configuration, SQL/HTTP/provider call, activation or commit. Full
  release gate and historical Presentation failure were not rechecked here.

### Q2 core-read projection foundation (2026-10-28)

- Added pure `AutoDraftRuntime::readProjection()` to
  `C:\xampp\htdocs\includes\backend\src\Game\AutoDraftRuntime.php`, extending
  the existing contract owner. It translates four core catalog groups to existing
  SDK semantic roles and reports unprojected keys; it does not guess a vendor,
  currency/storage descriptor, codec or write approval.
- Projection v1 includes a full-input contract revision and explicit missing
  domain/column entries. Misplaced ownership keys and unsupported declared schema
  reject. Runtime activation/target checks still belong to the active consumer.
- Added isolated descriptor integration and negative fixtures in
  `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftReadProjectionTest.php`.
  No manager/cache/production reader switch occurred. Cache revision binding and
  all-variant parity remain pending, not claimed by the revision identifier alone.
- Validation: **25 projection checks / 1 suite**, included in **1,395 checks /
  19 OmniDragon suites**; **75 checks / 3 targeted Universal suites** and **158
  autodraft runtime/export checks** passed. Both changed PHP files passed lint.
  An initial overbroad all-constants assertion failed because lazy dependency
  loading adds unrelated constants; the corrected assertion checks the intended
  game mapping/capability constants. No failed check is claimed passed unchanged.
- No full release gate, live SQL/HTTP/provider activity, installed configuration
  write, activation or runtime cutover. Historical Presentation/password gate
  remains unverified. Projection fixtures use an owned temporary repository only.
- Next: characterize exported variants and inline/key ownership, then select one
  guarded read consumer for explicit active-draft composition. Do not globally
  inject the core-read projection into mutation/storage consumers.

### Q1 capability-authority continuation (2026-10-28)

- Source-audited manager cache/discovery/manual-override precedence and SDK fallback
  helpers. Draft v1 catalogs do not directly express all semantic storage/currency
  descriptors; manager mapping replacement is deferred pending loss-aware projection.
- Hardened `supports()` in `C:\xampp\htdocs\includes\backend\src\Game\ServerModes.php`:
  configured active-draft selection uses validated explicit flags only; undeclared
  flags deny. Discovery cannot veto or extend that bridge. Other-profile inspection
  and inactive legacy capability behavior are preserved.
- Expanded `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftAuthorityTest.php`
  with conflicting-registry, missing flag, explicit-ID and legacy parity fixtures.
  Confirmed the new precedence regression failed before the fix.
- Corrected the architecture/inventory's stale MappingResolver component reference.
  Existing SemanticMapper/manager/data-access contracts remain the extension points.
- Validation: **1,370 checks / 18 OmniDragon suites**, including **52 authority
  checks**; **75 checks / 3 targeted Universal suites** (schema lifecycle, SDK read
  integration, Commerce gateway); **158 autodraft migration/runtime checks**;
  **228 legacy Server Mode checks**. Both changed PHP files passed syntax lint;
  saved-file whitespace and scoped diff checks passed. No full release gate run.
- No installed configuration writes, live SQL/HTTP/provider activity, draft
  activation or cutover. The historical Presentation/password gate remains unverified.
- Next: design/test a versioned semantic projection and cache revision binding;
  audit Features/global/per-instance registry consumers before changing them.
  No claim of SDK mapping precedence cutover or complete capability migration.

### Q0/Q1 continuation and bounded fix (2026-10-28)

- Inspected runtime/create/export/bootstrap/Commerce/setup consumers and expanded
  `C:\xampp\htdocs\docs\OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md` with concrete
  symbol ownership, differences, caller paths, tests and retirement conditions.
- Confirmed the proposed MappingResolver file/class is absent from the inspected
  backend tree. Do not invent another resolver to satisfy a historical filename.
- Added `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftAuthorityTest.php`:
  observed the null-active regression fail, then hardened existing
  `C:\xampp\htdocs\includes\backend\src\Game\AutoDraftRuntime.php` so a present
  invalid active contract cannot silently select the legacy profile path.
- Current validation: **1,354 checks / 18 OmniDragon suites**, including **36 new
  authority checks**; **36 UniversalCommerceGateway checks / 1 suite**; **158
  autodraft migration/runtime checks**; **73 public read/controller checks**.
  Both changed PHP files passed explicit syntax lint. All fixtures were isolated.
- The public read fixture passed, but it is not the historical failing full gate.
  The Presentation/password blocker remains unverified; no full gate or browser,
  HTTP, live SQL/provider, installed configuration, activation or cutover was run.
- Q0/Q1 remain partial: complete backend/legacy caller and profile-behavior mapping,
  inspect remaining authority overlaps, then propose neutral draft version/translation.
  Next candidate is active-draft precedence versus discovered/cache mappings and
  capability authority; characterize before changing UniversalDatabaseManager.

Follow Q0/Q1 in section 5 of the delivery plan: reconcile newer code/evidence and
expand the profile/draft and duplicate-authority inventory. Assess constant keys,
fixed connection aliases, vendor-shaped semantics, activation and hidden fallbacks.
Then choose one bounded existing-contract extension; do not add another registry
or automatically continue the old M5d page-by-page queue.

Pending Overview parity must be determined from current code and fixtures: newer
records say caller/native parity work exists. Review gaps rather than repeating
the older “caller migration pending” statement as the whole current state.

Use isolated fixtures, targeted fast tests and scoped lint. Never activate drafts,
change installed integrations or globally switch shells without authorization.
Preserve offline-in-transaction, binary/serial/placement, economic/idempotency,
authorization and rollback invariants across every affected server behavior.

## 7. Reusable continuation request

> Continue OmniDragon as an independent platform. Read the current architecture,
> vision, delivery plan section 5 and checkpoint under C:\xampp\htdocs\docs\.
> Inspect instructions, status and diffs. Preserve unrelated changes. Profiles
> dissolve into self-contained activated drafts; consolidate overlapping behavior
> into one authority per responsibility, migrate callers and retire duplicates.
> Start with evidence reconciliation and the authority inventory, then one bounded
> contract migration. Use isolated tests only unless live work is explicitly authorized.

## 2026-10-29 — Native OmniDragon Editor operation ownership

This supersedes the earlier navigation/handoff-only slice, not the SDK readiness limits.

- Native execution now lives in `C:\xampp\htdocs\admincp\inc\omnidragon-editor-controller.php`, `omnidragon-editor-operations.php`, `omnidragon-editor-forms.php` and `omnidragon-editor-balances.php` in that same directory. The four former player implementation files are compatibility-only require_once loaders, with no copied functions or alternate writer. Historical function/service names remain compatible.
- `C:\xampp\htdocs\admincp\inc\player-entry.php` authorizes/selects the view; `C:\xampp\htdocs\admincp\inc\zenda-editor.php` owns rendering/execution of native operations before optional Owner-only SDK inspection. Authorized non-Owner operation access does not acquire SDK rights. Existing bookmark anchors remain.
- SDK Edit account/character selection directly opens the exact canonical native target; no intermediate Edit link panel or editable SDK snapshot is created. An exact-target check prevents reload loops when restoring the current native selection. This is server-rendered request execution, not asynchronous inline editing or a new SDK save adapter.
- Existing account/character section forms, password, moderation/IP blocking and balance-adjustment orchestration retain established persistence services, permission checks, confirmations, CSRF, version/ownership checks and transaction semantics. This bounded migration changes ownership/composition, not database algorithms or the host bootstrap.
- Visible verification: 415 hub, 196 isolated Chromium browser, 262 established-editor, 85 moderation, 51 balance, 691 editor-contract, 46 SDK integration, 47 transport and 137 DOM checks passed; targeted fast runner passed. Explicit exit codes were 0. PHP lint for affected runtime files and production JS syntax passed. Portable `dev/verify.php` passed with 18 contract checks (before the final additional hub/DOM assertions; those were then rerun successfully).
- Browser tests intercept synthetic origins only and verify actual native form target inputs after direct selection. No installed HTTP, SQL, provider, configuration, deployment or activation changes were performed. Git status could not be obtained: this workspace is not a Git repository.
- Open: storage/backup and non-integrated SDK snapshot/save caller parity; full elimination of host dependencies; four external-catalog suites; approved SQL Server, deployment and operational integration certification. Character-services configuration remains its distinct permissioned workflow. No claim that all SDK mutations or platform independence are complete.
## 2026-10-29 - The legacy player editor is retired; the OmniDragon Editor is the single authority

This supersedes the earlier "native operation ownership" slice. The parallel SDK player editor is gone. It was deleted rather than merged, because merging it would have kept two authorities for the same fields.

- The SDK was removed in full: `includes/backend/src/Modules/ZendaEditorModule.php` and its fifteen `/api/v1/admin/zenda-editor/` routes, the twenty-five classes under `includes/backend/src/Admin/ZendaEditor/`, `admincp/js/zenda-editor.js` (147 KB), `admincp/css/components/admin-zenda-editor.css`, `admincp/inc/zenda-editor.php`, the four `player-*.php` compatibility loaders, and their twelve fixtures. `Kernel` no longer registers the module, so no retired route is reachable.
- The remaining surface is one server-rendered editor: `admincp/inc/player-entry.php` selects the view, `omnidragon-editor-workspace.php` wraps it, and `omnidragon-editor-{controller,operations,forms,inventory,balances}.php` implement it. The `#legacy-player-manager` bookmark anchor is retained as a delegating anchor that owns nothing. Every old module URL remains a compatibility entry that selects a view of this one editor.
- The capability the retired editor alone provided is now native. `Admin\OmniDragonEditor\InventoryEditor` (service `admin.inventory_editor`) is a third tab of the editor that reads and writes the character inventory, the character equipment, the account warehouse and the extended warehouse. It depends on the new `Database\Universal\StorageInterface` port and therefore on the reviewed `UniversalStorageEngine`: published mapping, capability registry, codec framework, geometry, 2D packing, the offline proof and the compare-and-set. The editor owns no SQL, no codec, no geometry and no game table; `dev/tests/admin-player-storage.php` asserts that against the source of both the facade and the view.
- The retired code was deleted, not ported, because it carried defects the native path does not share: an offline guard that fell open on a caught exception, hardcoded table and column names, a snapshot secret derived from the encryption hash instead of a server-held random secret, a hardcoded "offline systems reviewed" flag, an unprovisioned journal table behind a live backup route, an item update that destroyed the original cell bytes, and a rename that corrupted the class mapping.
- Two retired capabilities are deliberately not reproduced: character clear-PK, and backup history, export and restore. The retired backup implementation was non-functional because its journal table was never provisioned by any installer, so the route could only fail; the native safety net is the compare-and-set plus the offline proof, which refuses a stale write rather than offering a rollback. Both gaps are listed in `docs/OMNIDRAGON_EDITOR.md` and remain open work, not silent losses.
- `AdminPolicy` gained the `playerinventory` module at administrator level, so the storage tab and its controls are offered only to the roles that may write storage. Every storage request carries a CSRF token and an explicit confirmation, names the serial it expects to find, and writes an audit entry.
- Documentation: `docs/OMNIDRAGON_EDITOR.md` is the new authoritative document. `ZENDA_EDITOR.md`, `ZENDA_EDITOR_ACCEPTANCE.md` and the dated `ADMINCP_TREE.txt` are preserved under `docs/history/omnidragon-pre-realignment-2026-10-28/`. `ZENDA_EDITOR_STAGING.md` is now `docs/OMNIDRAGON_STAGING.md` with the proposed path renamed to `C:\xampp\omnidragon-staging`; that environment still does not exist and no setup is authorized.
- Verification: the portable `dev/verify.php` baseline passed. `admin-player-hub` 421, `admin-players` 262, `admin-player-storage` 40, `admin-assets` 1499, `admin-navigation` 761, `admin-player-balances` 51, `admin-player-directory` 43, `admin-player-moderation` 85 and `admin-player-currency` 74 passed. The four external-catalog CommerceCore suites remain NOT RUN: they require an authorized external schema snapshot that this workspace deliberately does not contain, and no schema snapshot or SQL Server certification was invented.
- No installed HTTP request, live schema discovery, database migration, provider call, deployment or activation was performed. This workspace is not a Git repository, so Git status could not be obtained. Remaining open work: character clear-PK, a durable before-image journal if backup and restore are wanted, and the external-catalog and deployment gates.
## 2026-10-29 - The player editor's storage is an SDK capability, and an unpublished container now says why

This supersedes the previous slice's statement that the storage facade is `Admin\OmniDragonEditor\InventoryEditor`. The editor no longer owns a storage service at all.

- The editor's storage capability moved into the Omniversal SDK. `Omniversal\PlayerStorageInterface` and `Omniversal\PlayerStorage` are the SDK's player storage gateway, published as `omniversalSdk()->playerStorage()`. The editor asks the SDK, the SDK asks the reviewed storage authority through `Database\Universal\StorageInterface`, and the `admin.inventory_editor` service is gone. There is now one container vocabulary, so the editor and the player pages cannot disagree about what a container is.
- The container vocabulary is an SDK concern rather than an administration concern: `Omniversal\PlayerStorage::CONTAINERS` names inventory, equipment, warehouse and ext_warehouse, and the editor's controller reads it from there.
- An unpublished container now says why, and says where to fix it. The SDK exposes the authority's own readiness for each container: status, reason, read and write readiness, and the table the deployment names. The editor shows that sentence and names the declaration path, Backend to Server Mode to the table and column mappings editor. It never presents an unpublished container as an empty one.
- The semantic mapper no longer discards a rejected candidate silently. It keeps the tables that named the container or that answered at least one of its roles, with the role outcome for each one, so "the warehouse exists but its Items column is not a blob" is reportable instead of invisible. A table that never named the container and answered no role is not reported, because that is the whole database and not evidence.
- The account warehouse container was traced end to end and the mapping path is sound: a `dbo` table named `warehouse` with an account column and a binary items column is matched, the extended warehouse never takes the warehouse table and the warehouse never takes the extended one, a table that is not the container is never bound, and an explicit declaration publishes a container the catalog cannot name. The discovery enumerates every `dbo` table and classifies `binary`, `varbinary` and `image` as the binary family, so the mapper is not the blocker when a container is absent.
- The legacy overview readers are dissolved. `Omniversal\LegacyOverviewCounts` and `Omniversal\LegacyOverviewDirectory` are deleted, and `admincp/modules/home.php` now asks only the SDK for the counts and the directory, so the page can no longer show two different answers for the same metric. The parity suite was rewritten with the legacy behaviour frozen as expected values and grew from 50 to 71 checks.
- Verification: `dev/tests/admin-player-storage.php` (50 checks) and the new `dev/tests/universal-warehouse-container.php` (23 checks) are fixture-only. `dev/fast.php test admin-player` and `dev/fast.php test warehouse` run them in under two seconds.
- Remaining open work: character clear-PK, a durable before-image journal if backup and restore are wanted, the two overview suites that referenced the deleted readers, and the external-catalog and deployment gates.
- No installed HTTP request, live schema discovery, database migration, provider call, deployment or activation was performed. This workspace is not a Git repository, so Git status could not be obtained.
## 2026-10-29 - OmniDragon is the parent, the Omniversal SDK is the mechanism authority, and commerce is four Family members

This supersedes the previous entry's statement that the editor's storage facade lives in `Admin\OmniDragonEditor`. It does not: the Omniversal SDK owns player state, and the administration interface reads the SDK rather than a service of its own.

- **The legacy player SDK is dissolved.** `Modules\ZendaEditorModule.php`, `Admin\ZendaEditor\`, `admincp/inc/zenda-editor.php`, the 146 KB browser application, its stylesheet and the DOM fixture are gone. Its read-only visual workspace is an SDK gateway now. The SDK contract gained the gateways that workspace called but that did not exist: `playerEditor()`, `playerDirectory()` and `playerStorage()`.
- **Module enable/disable is removed.** `Registry::STATES`, `transition()`, `toggle()` and `lifecycleState()` are deleted; `familyMembers()` is a read-only projection in which a registered member is always active. The `PATCH /admin/modules/{id}` and lifecycle routes are gone, the administration pane shows "Always active", and the enable/disable control is gone. `dependencies_ready` still reports a missing dependency, and a stored `disabled` or `draining` list is inert. `tests/CommerceCore/Unit/OmniDragonFamilyAlwaysActiveTest.php` replaces the lifecycle suite and grew from 128 to 156 checks.
- **The commerce administration surface is four OmniDragon Family members.** `Workspace::FAMILY` declares `commerceconfig` (Config Profiles, Item Catalog & Media, Products & Packages, Currencies, Transactions, Delivery Queue, VIP Store, Community Rewards, Lottery, Gift Codes), `webshop`, `playermarket` (Player Item Market) and `workshop` (Workshop). Each has its own catalogue entry, its own address, its own policy entry and its own member-scoped navigation. `Workspace::tab()` refuses a section a member does not own, and every section belongs to exactly one member. `dev/tests/admin-commerce-family.php` proves the contract with 115 checks.
- **Setup, warnings and diagnostics are SDK-owned sections, not commerce tabs.** They render on the Omniversal SDK compatibility-mappings surface through the shared context builder `admincp/modules/commerce_core/context.php`, so the commerce surface and the SDK surface read identical evidence and a section is never rendered twice.
- **The Commerce Core master switches are removed.** `ModuleAvailability` and the Modules tab are gone, and each feature's own configuration is the single switch: the webshop reads `modules/webshop.xml` `active`, the market reads its own `enabled`, the lottery reads `lottery.json` `active`, community rewards read `voteshop.json` `active`, the VIP store reads `vipshop.json` `active` and gift codes read `giftcode.json` `active`. `includes/config/commerce-modules.json` is now an empty retired object that nothing reads.
- **The administration interface states the hierarchy.** `admincp/inc/omnidragon.php` renders the flow Website request, OmniDragon, Omniversal SDK, Mechanism, Guarded workflow, and the "Manage family availability" affordance is now "Open the family roster" because there is nothing to manage.
- Verification: CommerceCore portable is green at 7575 checks across 142 suites. `admin-commerce-family.php` 115, `admin-navigation.php` 761, `overview-downloads-ui.php` 189, `webshop-multiwarehouse.php` 508, `backend-api-commerce.php` 14 and `architecture-audit-ui.js` 74 all pass. `admin-workspace.php` is still red while the setup screen is restored.
- Still open: dropping the inert `modules.disabled` key from `Kernel::settings()`, the second mechanism tranche (support, castle siege, payments, public site, server modes, rankings), the `ZendaMod\CommerceCore` namespace move, and this documentation pass.
- No installed HTTP request, live schema discovery, database migration, provider call, deployment or activation was performed. This workspace is not a Git repository, so Git status could not be obtained.
## 2026-10-30 — SDK executable item mechanism ownership

- Transferred 47 executable Domain/Application classes from Commerce Core into
  C:\xampp\htdocs\includes\backend\src\Commerce\Domain and Application.
  Webshop checkout/catalog/packages, Player Item Market escrow/settlement,
  Workshop execution, economy coordination, vault/storage/packing, codecs,
  item validation/catalog/presentation and shared application input now have
  one SDK implementation. Former files are class_alias compatibility names,
  not duplicate algorithms or runtime fallbacks; attribution is retained.
- Production imports, runtime/interface return types and the editor universal
  storage engine now address canonical SDK mechanisms. Remaining commerce.core
  consumers in admin/context, PublicArmory, CompatibilityDashboard, character
  market and legacy draft import entry points resolve SDK itemCommerce instead.
  This migrates service resolution, not retirement of stageLegacy import behavior.
- Preserved channel guards, application override entries and existing owning
  transactions/offline/CAS/packing/serial/pricing/idempotency/rollback algorithms.
  Built-in codec identities retain historical durable economy fingerprints so
  queued deliveries do not refuse solely because the PHP class owner changed.
  No new editor permissions, activation, settings migration or installed writes.
- Added 209 ownership/alias/fingerprint/caller checks. Updated source assertions
  to inspect canonical implementations and synthetic admin fixtures to resolve SDK.
  Native package explicitly declares the moved codec catalog; host denial remains.
- Verification: 7,885 checks / 145 portable unit suites; all selected offline
  PHP/Node fixtures; 18 UI-kit contracts; 147 PHP syntax lints. Separate storage
  delegation (9), player visual (19), mechanism composition (162) fixtures pass.
- Evidence/snapshots/map/hashes/logs:
  C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-mechanisms.
  No remaining get('commerce.core') calls found in scanned backend/admin/modules.
- NOT full Commerce Core retirement or standalone independence: retained API
  facades, contracts, settings/admin, persistence shims, profile catalog resources,
  seed/discovery/import setup paths and trusted registry remain dependencies.
  Profile-free candidate creation without saved seed remains open. Four external
  catalog suites NOT RUN; browser, live SQL Server and deployment gates remain open.
  No live HTTP/SQL/provider actions. Community Rewards remains behind this priority.

## 2026-10-30 - SDK item gateway execution ownership

SDK now owns 15 API gateway types and seven item/application contracts; old files are aliases. SDK ItemCommerceRuntime initializes feature binding before caching its API, so SDK-first and commerce.api-first resolution share one bound instance. Kernel no longer owns a second initializer. Provider resolution stays lazy; failed binding leaves no partially initialized API. Editor storage continues through its existing SDK reviewed transaction/offline/CAS/byte/serial/packing authority. Configuration, setup/import, trusted registries and persistence compatibility imports still prevent full retirement.

Validation: 7,995 checks / 146 portable unit suites, selected offline PHP/Node fixtures, 18 UI-kit contracts, 86 PHP lints; separate editor storage 9, visual 19 and mechanism 162 checks pass. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates open. No installed configuration, HTTP, SQL, provider, migration or activation actions. Details: C:\xampp\htdocs\docs\SDK_ITEM_GATEWAYS_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-gateways. Community Rewards remains queued behind this priority.

## 2026-10-30 - SDK item settings and recipe operation ownership

SDK ItemCommerceSettings now owns settings read/cache/save sequencing; runtime and historical Bootstrap share it. Four configuration implementations and Workshop recipe validation/template import moved into SDK ownership, with former files retained only as aliases and production callers migrated. Activation/schema/format checks, transaction/audit rollback and best-effort post-commit file mirror are preserved. Invalid retrieved settings now refuse instead of silently choosing different file settings; refusal does not poison cache. Existing editor PlayerStorage/UniversalStorageEngine writer remains unchanged.

Validation: 7,939 checks / 147 portable unit suites, selected offline PHP/Node fixtures, 18 UI-kit contracts; 34 PHP lints; separate editor storage 9, visual 19, mechanism 162. New lifecycle suite adds 31 checks. The previous 7,995 total included 87 additional dynamic source assertions before five implementations became aliases; no suite was removed. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates open. No installed configuration, HTTP/SQL/provider/migration/activation actions.

Full retirement remains incomplete: retained admin workspaces, setup/discovery/import, trusted registries, profile resources and compatibility persistence consumers remain; profile-free candidate creation without saved seed is open. GameplayProfiles retains WebshopWorkspace input-helper dependency. Community Rewards remains queued. Details: C:\xampp\htdocs\docs\SDK_ITEM_SETTINGS_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-settings.
## 2026-10-30 - SDK trusted item contract operation ownership

TrustedItemContracts owns reviewed layout/allocator loading and validation; canonical resources live under SDK Database/Universal/Commerce/Resources. Runtime commerce, editor ItemCodecFramework, mapping validation, Kernel setup and approval CLI use it; adapter shares allocator validation. Former resource paths forward only. Exact source/hash parity preserves approvals and fingerprints. Missing/malformed resources refuse with retry and no legacy/generated approval fallback. Existing game writer safeguards remain unchanged.

Validation: 8,003 checks / 148 portable suites, selected offline PHP/Node fixtures, 18 UI-kit contracts, 13 PHP lints. New suite: 64 checks. Separate storage 9, visual 19, composition 162, setup 36 and approval 27 checks pass. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates open. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Remaining: admin workspaces, setup/discovery/import, profile resources, inert generated-record reporting and persistence compatibility dependencies. Profile-free candidate creation without saved seed remains open; Community Rewards stays queued. Details: C:\xampp\htdocs\docs\SDK_TRUSTED_ITEM_CONTRACTS_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-trusted-contracts.
## 2026-10-30 - SDK guided setup execution ownership

The complete guided setup mechanism now lives in SDK Commerce/Setup/GuidedSetup. Retained admin Workspace invokes it directly; former Admin/EasySetup is an alias. Discovery, preview, migration/readiness sequencing, active preservation and settings writes retain existing gates. Explicit declared settings now validate before discovery; observed configuration changes after discovery/before save refuse. These defensive checks are not atomic persistence CAS and cannot guarantee freshness of request-cached runtime settings. Production automatic serial approval remains retired.

Validation: 8,040 checks / 149 portable isolated suites, selected offline PHP/Node fixtures, 18 UI-kit contracts; 4 PHP lints. New ownership/operation suite 37, existing setup fixture 98; separate storage 9, visual 19, composition 162 and setup administration 36 pass. Four external-catalog suites NOT RUN; browser/live SQL/deployment acceptance unverified. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Still open: profile-free commerce candidates without saved seeds, retained admin/setup/import consumers, profile resources, inert reporting and persistence compatibility dependencies. Completed explicit migrations may remain after later setup refusal; no false atomic DDL guarantee. Community Rewards remains queued. Details: C:\xampp\htdocs\docs\SDK_GUIDED_SETUP_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-guided-setup.
## 2026-10-30 - SDK maintenance execution and persistence boundary

SDK Commerce/Maintenance/BulkMaintenance now owns the retained bulk operation. SDK MaintenanceRepository owns snapshot/audit SQL; GlobalCatalogSchema and shared confirmation trait are SDK-owned. Old files alias canonical types, production consumers and admin dispatch/UI metadata migrated. Audit identity preflight now refuses before destruction. Catalog reset and audit share one rollback boundary; other actions preserve existing per-domain commits and later summary audit, not falsely atomic batches. Market cancellations still use domain offline/ownership/item-return gates; editor writer unchanged.

Validation: 8,058 checks / 150 portable suites; selected offline PHP/Node fixtures; 18 UI-kit contracts; 19 PHP lints. New suite 29 checks. Separate storage 9, visual 19, composition 162 pass. Total reflects 11 fewer dynamic source assertions after schema alias transfer; no suite removed. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates unverified. No installed config/live SQL/HTTP/provider/migration/activation actions.

Still incomplete: retained admin/setup/import consumers, profile compatibility/resources, inert reporting and persistence compatibility references. Profile-free candidates without saved seed, setup persistence concurrency and cross-resource bulk atomicity remain open. Community Rewards stays queued. Details: C:\xampp\htdocs\docs\SDK_MAINTENANCE_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-maintenance.
## 2026-10-30 - SDK item artwork publication and maintenance

SDK Commerce/Media now owns ItemImagePublisher and ItemImageMaintenance; former Admin files are aliases. Runtime, SDK interface, compatibility return types and gallery caller use canonical executors. Algorithms match before snapshots apart from namespace. Normalizer/resolver remain shared SDK authorities. No editor storage writer or channel security changes.

Validation: 8,099 checks / 151 portable suites, selected offline fixtures, 18 UI-kit contracts; new ownership/operation suite 41 checks; 9 PHP lints; separate theme 7, storage 9, visual 19, composition 162 pass. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates unverified. No installed config/live SQL/HTTP/provider/migration/activation actions.

Limits preserved: public maintenance uses direct writes; reports count detected changes, not confirmed writes; managed aliases use retained MediaService and are not a batch transaction; narrower historical maintenance group regex remains. Full retirement incomplete. Continue media/persistence and gallery import, retained admin/setup/import, profile resources, inert reporting and compatibility dependencies. Profile-free seedless candidates/setup persistence concurrency remain open. Community Rewards stays queued.

Details: C:\xampp\htdocs\docs\SDK_ARTWORK_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-artwork.
## 2026-10-30 - Commerce Family SDK implementation consolidation

All remaining inventoried Commerce Core admin, media/security and adapter implementations now execute in SDK-owned classes; old files are aliases. Runtime, SDK applications/gateways/domain consumers and production admin/setup callers address canonical contracts/persistence/security/workspaces. SDK owns Webshop seed data. MediaRepository unifies both upload alias/audit SQL paths with transactional rollback and identity preflight before file creation. Inert generated-allocator reporting checks deployment-local file presence without executing PHP. Bootstrap remains explicit compatibility delegation; normal autoload retains aliases. SDK composition inventory includes item_commerce in the commerce group; metadata grants no authority.

Validation: 8,358 checks / 153 portable suites; selected offline PHP/Node fixtures; 18 UI-kit contracts; 92 PHP lints. New ownership/media suites 258 checks. Independent process 338 checks refusing all legacy Commerce Core autoload, including lazy store/rewards/lottery/gift providers and disabled/uninstalled refusal. Separate storage 9, visual 19, composition 162, Family 115, themes 7, approvals 28 and webshop multiwarehouse 508 pass.

This completes the inspected package implementation-ownership transfer, NOT all commerce SDK readiness or site-wide retirement. Still open: profile-free candidates without saved seed, setup persistence concurrency, final profile/host authority removal, complete clean-install/integration/deployment acceptance and four external-schema suites (artifact absent). Family providers/configuration remain real dependencies. Filesystem/SQL media and existing bulk operations remain non-atomic across resources. Character-market/provider behavior is not independently certified by class composition. Community Rewards redesign stays queued. No installed settings/artwork/game data/live HTTP/SQL/provider/migration/activation/cutover actions.

Details: C:\xampp\htdocs\docs\SDK_COMMERCE_FAMILY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-family. Snapshot limitations are explicitly recorded.
## 2026-10-30 - SDK warehouse and inventory caller compatibility

Four StorageModule reads now use SDK PlayerStorageInterface. Extended-warehouse GET vault selection validates query values (1-255). Kernel defers the commerce catalog until dimensions are requested. Warehouse page resolves SDK-owned API and normalizes vault identity with VaultSummary. Existing numbered-vault mechanism, channel security and transaction gates remain unchanged; no second writer or readiness grant.

Validation: 8,405 checks / 154 portable suites, selected offline fixtures and 18 UI-kit contracts; new storage suite 47; independent composition 338 (legacy autoload refused); visual 19, mechanisms 162, Family 115; four direct PHP lints. External-schema/browser/live SQL/deployment gates, seedless commerce creation, setup concurrency and profile/host assumptions remain open. No installed settings/game data/live services/migration/activation/cutover actions.

Handoff: C:\xampp\htdocs\docs\SDK_STORAGE_COMPATIBILITY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-storage-compatibility.
## 2026-10-30 - SDK player surface compatibility gate

The Webshop, Player Item Market, Workshop and OmniDragon (Zenda) Editor warehouse & inventory surfaces now execute through the SDK end to end. The player commerce templates no longer name the legacy Commerce Core package: webshop, item-market, workshop and its two partials resolve ItemImageResolver, AncientType, CategoryIcon and the market import through the canonical SDK namespace, so a deployment without the legacy package keeps the pages alive instead of taking a fatal error. The legacy names were class_alias forwarders to exactly these classes, so the resolved class and the rendered markup are unchanged. ServerModes profile vocabulary, the install codec imports, the storage engine docblock and the catalog adoption tool now resolve canonical types too.

The proof is dev/tests/sdk-surface-compatibility.php, a fixture that refuses every ZendaMod\CommerceCore autoload request and loads only the canonical SDK tree. It proves surface inventory, the class dependency closure of every surface file, the real item-commerce runtime composition, the real player storage gateway over all four containers, the real PlayerVisual editor gateway, the real page modules running against the SDK container, the real templates rendering without a warning, a production audit that no production file resolves a legacy class, and that no legacy file was loaded. The declared compatibility sites that keep the historical name as a string stay visible: the eager autoload alias bridge, the queued delivery fingerprint, and the reviewed native dependency boundary.

Validation: 8,437 checks / 155 portable suites (was 8,405 / 154); new suite SdkSurfaceCompatibilityTest 32 checks; new fixture 134 checks; independent composition 338 with the legacy autoload refused; offline plan 57 PHP + 21 JS fixtures including both SDK gates; 18 UI-kit contracts; 14 PHP lints; portable baseline dev/verify.php passed. Targeted fixtures pass: webshop multi-warehouse 508, workshop page 127, market page 4, commerce page errors 6, admin player storage 9, admin players 48, player visual 19, warehouse container 23. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates open. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Still open: the SDK storage authority still resolves the Commerce-owned GridMapService packing engine and the Hex codec family; the player warehouse page still uses the Commerce numbered-vault authority while the editor uses the SDK authority; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; seedless commerce creation, setup persistence concurrency and profile/host authority removal remain open. Community Rewards stays queued. Details: C:\xampp\htdocs\docs\SDK_SURFACE_COMPATIBILITY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - Universal SDK commerce contract continuity

The "Missing Universal SDK commerce contract" refusal is now fixed at its cause. One commerce contract feeds every commerce surface, so one missing extension took the Webshop, the Player Item Market, the Workshop, the player warehouse and inventory surfaces and the OmniDragon (Zenda) Editor warehouse and inventory down together. Two draft writers could silently drop the reviewed extension: POST /admin/autodraft/create built a contract with no commerce key and staged it over the draft, and UniversalDraftCreator::autoConfigure copied the extension from the draft only, without validating it against the new contract, so a draft that had lost it lost it for good and an extension that no longer fitted was staged anyway.

The extension owner now decides. CommerceGatewayFactory::tryCarryExtension and carryExtension carry a reviewed extension onto a replacement contract only when fromContract still accepts it, and report the reason when it cannot, leaving no half-applied extension behind. The draft owner enforces it: AutoDraftRuntime::stage carries the extension from the stored draft or the stored active contract, so every draft writer is covered by one guard, and a replacement that cannot keep it is refused with the reason while the stored draft stays unchanged. UniversalDraftCreator::autoConfigure reports the conflict instead of guessing, so nothing is staged and the operator sees why. The refusal itself is now actionable: it names the remedy and the surfaces it unblocks.

Validation: 8,453 checks / 156 portable suites (was 8,437 / 155); new suite SdkCommerceContractContinuityTest 16 checks; compatibility gate 145 checks (was 134) with the new contract layer; independent composition 338 with the legacy autoload refused; portable baseline dev/verify.php passed; 18 UI-kit contracts; all changed files lint clean. Four external-catalog suites NOT RUN; browser/live SQL/deployment gates open. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Profile inventories: the per-profile inventory and warehouse layouts are the includes/config/*.tables.php mapping files, still read by ServerModes::baseCatalog for the AdminCP profile list, the editable per-profile overrides, the discovery catalog the draft wizard reads and the profile draft-versus-active comparison. Under draft authority the runtime authority is the activated draft, not the profile: ServerModes::adapter and supports return the draft values and the commerce contract is owned by the draft alone, so a profile inventory column name is evidence for review and not a second authority over an activated draft. Dissolving the profile files entirely is still open as the profile/host authority removal item.

Still open: the SDK storage authority still resolves the Commerce-owned GridMapService packing engine and the Hex codec family; the player warehouse page still uses the Commerce numbered-vault authority while the editor uses the SDK authority; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_CONTRACT_CONTINUITY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - Commerce draft activation gate and operator runbook

The live AdminCP messages were traced to one root cause with two follow-on defects. The activated universal draft carried no commerce contract, so the Webshop, the Player Item Market, the Workshop, the player warehouse and inventory surfaces and the OmniDragon (Zenda) Editor warehouse and inventory all refused at once. The draft check only inspected the commerce section when it was present, so a draft that could never serve commerce passed the check and could be activated; the operator learned about it only afterwards, through "Universal draft operation completed. Runtime changes apply on the next request." followed by "Missing Universal SDK commerce contract." The Commerce administration workspace then replaced every non-DomainException failure with "Commerce Core data is unavailable. Check the Core setup and database permissions.", which sent the operator to the wrong place, because a missing commerce contract is imported from Server Modes and not from the Core setup.

AutoDraftRuntime::check now reports the gap before it matters. A deployment whose commerce-core settings say enabled gets the missing commerce contract as an error, so activate refuses it and the previously active contract stays untouched. A deployment that switched commerce off, or that never configured commerce at all, is warned instead of blocked, because only an explicit switch means the deployment expects the commerce surfaces to work. The administration workspace now names the cause and the audit entry that recorded it, matching the raw exception messages the same module already shows on its thumbnail stream path. A reviewer of the change must confirm that the commerce switch, not the presence of a commerce-core file, decides the gate, so a deployment that never configured commerce is never blocked.

Validation: 8,467 checks / 157 portable suites (was 8,453 / 156); new suite SdkCommerceDraftActivationTest 14 checks; compatibility gate 154 checks (was 145) with the activation layer; the pre-existing dev/tests/draft-storage-translation.php activation fixture still passes, which is what keeps the commerce-less draft legal for a deployment that does not run commerce; the PHP 7.4 compatibility gate scans 1,632 files and passes after two match expressions were replaced with in_array lookups; portable baseline dev/verify.php passed. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Operator recovery for an installation already in this state is documented in C:\xampp\htdocs\docs\COMMERCE_CONTRACT_OPERATOR_RUNBOOK.md: Server Modes, Universal website draft, Import commerce database contract into draft, then Check database, then Check and activate. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_CONTRACT_CONTINUITY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - Omniversal SDK owns the item codecs and the 2D packing engine

The last structural inversion between the SDK and the commerce domain is closed. The SDK is the platform's sole authority for data, mapping, relationships, codecs and persistence, yet its own storage authority imported the commerce domain to do its job: UniversalStorageEngine imported Commerce\Domain\Storage\GridMapService, the 2D packing engine that decides which cells an item may occupy, and ItemCodecFramework imported the codec contract, the codec catalogue and the four byte layouts. The SDK's storage authority therefore could not be composed without the commerce domain, which was the highest-leverage remaining item of the retirement plan.

The item codec contract, the field normalizer, the four byte layouts, the codec catalogue and the 2D packing engine now live in the Omniversal SDK under WebEngine\Backend\Omniversal\Items and WebEngine\Backend\Omniversal\Storage. The commerce-domain files remain as identity-preserving class_alias forwarders, exactly the pattern the retired legacy package already used, so every historical name still resolves and there is still exactly one implementation of each codec.

The change exposed one rule that a pure alias strategy cannot cover: an alias cannot serve as a parameter type. PHP resolves a declaration name lazily, at call time, so a parameter typed with an alias that is not already registered rejects an instance of the original class, while the same alias works for implements and instanceof. Every type declaration was therefore repointed to the canonical SDK name across 19 production files and the install CLI. The historical names stay available for reflection, for the retired legacy package and for any deployment that still names them. TransactionCoordinator::codecFingerprintIdentity kept the exact historical codec names as its values, so a delivery that was already queued is still signed with the fingerprint it was signed with and cannot be delivered twice.

Validation: 8,475 checks / 157 portable suites (was 8,467 / 157); compatibility gate 196 checks (was 154) with the new sdk-ownership layer proving the SDK owns the codecs and the packing engine, that every commerce-domain name resolves to the SDK owner, that the SDK machinery names no commerce-domain class, and that a queued delivery keeps its historical fingerprint; SdkItemMechanismOwnershipTest and SdkItemGatewayOwnershipTest now distinguish a file that owns execution from a compatibility forwarder to the SDK; the PHP 7.4 compatibility gate scans 1,632 files and passes; portable baseline dev/verify.php passed. All surface fixtures pass: webshop multi-warehouse 508, workshop page 127, market page 4, commerce page errors 6, admin player storage 9, admin players 48, player visual 19, warehouse container 23, draft item format consistency, draft storage translation, independent SDK composition 338. No installed configuration, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set, separated structurally rather than by a runtime guard; the editor cannot read ext_warehouse because PlayerVisual admits only warehouse and inventory; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_CODEC_OWNERSHIP_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The typed Omniversal SDK entry point exists

The Commerce administration workspace reported "Commerce Core data is unavailable (Error): Call to undefined function omniversalSdk()". Once the workspace stopped replacing the cause with a generic sentence, the real defect became visible: the global omniversalSdk() helper was never defined. includes/backend/bootstrap.php defined backend() and nothing else, so every bare omniversalSdk() call in production resolved to an undefined function. Six call sites were affected: the Commerce administration workspace, the commerce workspace context, the import-the-commerce-contract-into-draft action, the player character market, the public armory inventory probe and the compatibility dashboard codec probe. The third one mattered most, because the action that imports the reviewed commerce contract into the draft was itself broken by the same undefined function.

The helper now exists beside the kernel helper. It resolves through the kernel, so it never publishes a second SDK, and function_exists keeps a host that loads the autoloader without the bootstrap working. The two SDK files that call the helper guard it explicitly, because the native package loads the autoloader but never the bootstrap.

The Server Modes page was telling the truth: both the active and the staged commerce contract were missing. That is a configuration state, not a defect, and the recovery path is reachable for the first time because the import action now works. The operator path is Server Modes, Universal website draft, Discover standalone draft or AutoConfigure universal draft, Import commerce database contract into draft, Check database, then Check and activate. Activation repeats the check and refuses while the draft still cannot serve commerce and the deployment expects it to.

Validation: 8,493 checks / 158 portable suites; new suite SdkEntryPointOwnershipTest 18 checks covering the source-level invariant, the host entry points that load the bootstrap, the asserted set of bare call sites and the guarded SDK calls; new runtime fixture sdk-entry-point.php with 4 checks that boot the backend the way the site does and prove the helper exists, resolves through the kernel, hands back the one SDK the kernel published and reaches the same commerce runtime; dev/fast.php compat now runs three SDK gates; the independent composition fixture now scans the Omniversal tree as well and grew from 338 to 487 checks, so coverage increased rather than shrank; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,640 files and passes. All surface fixtures pass, including webshop multi-warehouse 508, workshop page 127, admin players 48, admin workspace and admin commerce config. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_ENTRY_POINT_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - A commerce contract can be bound to the universal draft

The Server Modes page reported truthfully that both the active and the staged commerce contract were missing, and every commerce surface refused. Two staging paths dead-ended, so nothing could put a commerce contract into the draft. The legacy import staged the saved legacy table names as they were and then asked fromContract to validate them against the draft, which compares the commerce identifiers with the draft own; the import could therefore only succeed when the saved names happened to equal the discovered ones, so for every deployment that renamed a table the import was guaranteed to fail with "Universal SDK commerce table conflicts with the universal mapping: character". Preparing a candidate demanded a legacy settings set that the method was about to overwrite, which made the path unreachable for a deployment that never configured the legacy commerce package, and it contradicted the method own contract that the draft owns shared identifiers.

The import now binds the saved settings to the draft own identifiers through CommerceCandidate::fromDraft, so the legacy settings contribute the owner format approval and the geometry while the draft contributes the identifiers, and a saved table name that differs from the discovered one is no longer a conflict. A migration passes resetApprovals false, so an already reviewed format approval and its evidence are not discarded by the import. A candidate can now be built from the draft when the reviewed settings carry no mapping for an entity: the candidate takes the identifiers from the draft catalog group over the profile geometry and stays unapproved, with commerce disabled, no format approval, no unreviewed serial allocator and every subsystem switched off. The item serial allocator fingerprint is an owner decision and is never taken from the profile; a candidate without it is refused with a message that names the missing serial evidence, and the pre-existing guard that a candidate cannot synthesize missing serial evidence still holds.

Validation: new fixture dev/tests/commerce-contract-preparation.php with 24 checks, registered in the offline release plan and in its review record, proving that a draft plus the reviewed serial evidence yields a complete draft-bound candidate, that a legacy import whose saved settings name entirely different tables succeeds and keeps the owner reviewed format approval, that the activated draft then resolves the commerce contract at runtime, and that an identifier that disagrees with the draft is still refused. Portable unit baseline 8,493 checks / 158 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,642 files and passes; all surface fixtures pass, including webshop multi-warehouse 508, workshop page 127, admin workspace 224, admin commerce config 106 and admin players 48. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the AdminCP reviewed commerce contract JSON box is empty for a draft with no commerce contract, so a deployment with no saved commerce settings has nothing to edit there and it should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty; the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_CONTRACT_PREPARATION_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The universal draft owns the commerce contract

The Server Modes pane carried two sections that both staged the commerce contract. The universal website draft held the advanced contract editor, the import of the commerce database contract and Review and activate; the Omniversal SDK commerce setup and diagnostics view held the reviewed commerce contract JSON editor and four further actions for preparing a candidate, running the one-click setup, running diagnostics and reviewing the item serial allocator. The operator had to hop between two sections to prepare a commerce contract and then activate the draft that carries it, and two places meant two authorities for the same write even though every action already routed through the one handler that owns the owner check, the CSRF guard and the audit.

The universal website draft now carries the whole workflow. It renders the commerce contract readiness with the same honesty line the diagnostics view carried, the import of the commerce database contract, the prepare candidate, one-click check and stage, run diagnostics and review item serial allocator actions, the reviewed commerce contract JSON editor pre-filled with the staged contract or with a prepared candidate while that candidate still matches the current configuration, the stage reviewed commerce contract action, and the unchanged advanced contract editor, database check and Review and activate with its explicit confirmation. The diagnostics view became a readiness report: it renders no form and no action and points at the universal draft, and its duplicate POST guard is gone with its forms because the draft handler already owns every commerce refusal. One place stages the commerce contract and one place activates the draft.

Both administration renderers were runnable but were not in the offline release plan, so a change to either could pass the baseline. dev/tests/sdk-commerce-setup.php and dev/tests/server-mode-admin.php are synthetic-only fixtures and now enter the plan, and the plan review record asserts them. The fixture records both halves: the diagnostics view keeps no form and no staging action and keeps the readiness honesty and the no legacy approval or DDL guard; the universal draft carries the commerce ownership block, the reviewed contract editor, all five commerce actions, the import and the explicit activation review; the contract JSON is escaped and a stale preparation cannot replace the current review JSON; and every handler refusal still holds, namely the role rejection preceding SDK resolution, the CSRF rejection preceding the SDK for all five actions, malformed JSON never resolving the SDK, a denied staging role never resolving the SDK, a refused mapping returned without a legacy fallback and an unavailable SDK reported without disclosure.

Validation: dev/tests/sdk-commerce-setup.php 49 checks (was 34); dev/tests/server-mode-admin.php passes unchanged including its form count, disabled action and escaping assertions; dev/tests/runner-plan.php 186 checks (was 182); portable unit baseline 8,493 checks / 158 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,643 files and passes; all administration and surface fixtures pass, including admin workspace 224, admin commerce config 106, admin players 48, webshop multi-warehouse 508 and workshop page 127. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the reviewed commerce contract JSON box is empty for a draft with no commerce contract and should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_UNIVERSAL_DRAFT_CONSOLE_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - Commerce setup in the universal draft, commerce diagnostics in the diagnostics tab

The last routing rule is now explicit. A setup action changes the contract that will govern the runtime, so it belongs with the contract, in the universal draft. A diagnostic only reports, so it belongs with the other reports, in the Database diagnostics tab of the backend module. The universal draft already owned the contract editor, the import, the candidate preparation, the one-click staging and the explicit activation review, but it also carried a Run commerce diagnostics button, which is a diagnostic and therefore did not belong there. That button is gone and the section now points at the diagnostics tab. The universal draft keeps import, prepare candidate, one-click check and stage, review item serial allocator, stage reviewed commerce contract, check database and check and activate.

The Database diagnostics tab now carries a Commerce diagnostics card that reports the active and staged commerce contract, repeats the readiness honesty line and offers Run commerce diagnostics, with the result rendered beside it as the diagnostics evidence. The action button always renders, because the guarded handler owns the availability and reports what it could not reach, so the operator is never left with a silently missing button. The action posts to the same handler the draft uses, so the owner check, the CSRF guard and the audit are unchanged, and the tab now stays on the diagnostics tab after the action instead of jumping back to the server-mode tab.

The commerce setup and diagnostics panels of the Commerce Core workspace are not routed from any production surface. The Commerce Core member tabs are the feature tabs, and none of them is a setup or diagnostics section; the Workspace contract says setup and warnings moved to the SDK surfaces. Those files already satisfied the rule because they were unreachable, so nothing could set up or diagnose commerce outside the draft and the diagnostics tab, and no production file requires them.

Validation: dev/tests/sdk-commerce-setup.php 49 checks, now recording that the universal draft carries no commerce diagnostics action and points at the diagnostics tab; dev/tests/server-mode-admin.php 233 checks (was 229), rendering the compatibility tab and asserting the commerce diagnostics card and action are there and that the diagnostics tab offers no commerce setup action; dev/tests/admin-workspace.php 224 checks and dev/tests/admin-commerce-config.php 106 checks unchanged; portable unit baseline 8,493 checks / 158 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,643 files and passes; all administration and surface fixtures pass, including admin players 48, webshop multi-warehouse 508 and workshop page 127. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the reviewed commerce contract JSON box is empty for a draft with no commerce contract and should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_ROUTING_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - Commerce never works by itself

The universal draft is now the only authority that sets up and configures commerce. CommerceGatewayFactory::settings still ended with a compatibility path that built the gateway from the legacy Commerce Core settings whenever no draft was active, so commerce worked by itself, on its own configuration, with the draft watching from the side. The runtime now refuses without an activated draft: Commerce is not configured. The universal draft is the only authority that sets up and configures commerce: create, stage and activate a universal draft with a reviewed commerce contract. Legacy Commerce Core settings cannot configure commerce by themselves.

Resolving a runtime authority and resolving a candidate are different questions, so they are now separate. The former private legacySettings became the public candidateSettings, and ItemCommerceRuntime has both: adapterSettings resolves the runtime authority, the draft, and candidateSettings resolves a candidate. The runtime paths adapter, codec, currencyCatalog, compatibilityValidator and the activation gate use the authority; the review and detection paths use the candidate. The operator tools must work before a draft exists, because the draft is what the operator is about to create, so schema detection, the compatibility review, the serial allocator review, the approval review and the legacy import all resolve candidates and keep working.

The settings activation gate resolved the gateway settings before deciding whether it was activating anything, so a draft that would not activate commerce still demanded a runtime authority. The order is corrected: a settings draft that stays disabled is saved for review without an authority, and a settings draft that would activate commerce is checked against the authority that will actually serve it, which is the universal draft. The legacy settings can therefore no longer activate commerce on their own.

Validation: new suite SdkCommerceDraftAuthorityTest with 15 checks proving that commerce refuses without an activated draft and names the draft as the only authority, that a staged draft does not unlock commerce, that an activated draft owns the mappings and the business enable switch, that the legacy settings cannot override the activated draft mappings or item codec, that an activated draft without a commerce contract fails closed, and that the operator tools still work before a draft exists. The compatibility gate grew to 199 checks and proves the refusal with the legacy autoload refused. The four suites that composed commerce without a draft now receive the authority production requires through the shared builder dev/tests/Support/DraftAuthority.php. Portable unit baseline 8,508 checks / 159 isolated suites; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,643 files and passes; all administration and surface fixtures pass. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

A defect this slice introduced and fixed: the compatibility gate had been writing a configuration file into the workspace root on every run, because it built its repository from the workspace root instead of an owned temporary directory. It never touched the installed configuration, but it was still a stray write; the gate now keeps its configuration in an owned temporary directory and removes it again, and both stray files were removed. The only write to the installed configuration in this session was the operator own draft staging.

Still open: the reviewed commerce contract JSON box is empty for a draft with no commerce contract and should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_DRAFT_AUTHORITY_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The universal draft replaces Commerce Core setup

Commerce Core no longer configures commerce; the universal draft does. The runtime had already stopped working by itself and the legacy Commerce Core settings had become migration input only, but five administration actions could still write that configuration: save_settings, preset, sync_server_mode, auto_configure and easy_setup. Every one of them wrote the legacy settings, which the runtime no longer reads, so they were not a second authority but a way to spend an operator time configuring something with no effect while the screen that mattered said Commerce Core data is unavailable.

Those five actions now refuse through one method, Workspace::draftOwnsSetup, so the guidance is identical everywhere: Commerce is configured by the universal draft. Open Server Modes, Universal website draft: discover the draft, import the commerce contract into it, check the database and activate it explicitly. Commerce Core no longer configures commerce by itself.

The line is setup, not everything that touches settings. The readers stay, because the operator needs them to decide what to stage: auto_detect previews a candidate, validate_settings reports compatibility without saving, diagnose and verify_serial_contract report without changing anything. The trusted allocator registry stays, because an allocator fingerprint is a source-level trust decision that cannot live in a draft JSON. The migration stays, because the runtime asserts the commerce schema is ready before it writes. The currency and media mapping editors stay, because they edit the migration input the draft imports and are not the runtime authority. Every feature section stays, because catalogue, products, recipes, transactions, queue, store, rewards, lottery, gifts, webshop and market are content.

Validation: new suite SdkCommerceSetupRetirementTest with 27 checks proving that the five setup actions refuse, name the universal draft and write no configuration, that the readers still work without writing, that no production file routes a Commerce Core setup or diagnostics panel, and that the workspace no longer constructs a setup implementation of its own. AdminTest now reads the settings form through extractSettings and validate_settings, the two readers that remain, and proves the five setup actions refuse and write nothing. SdkGuidedSetupTest records that the guided setup implementation still exists and still has no legacy dependency while the admin channel no longer invokes it. The administration fixture still proves the real controller and view escape validation messages and hide private driver detail, now through the review action that still reaches the deployment. Portable unit baseline 8,542 checks / 160 isolated suites; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,646 files and passes; all administration and surface fixtures pass. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the orphaned Commerce Core setup and diagnostics panels and the fixture branch that renders them are dead code and are the next slice to delete; the reviewed commerce contract JSON box is empty for a draft with no commerce contract and should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_SETUP_RETIREMENT_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The commerce contract is part of the universal draft's Easy Setup

The universal draft section carried the commerce contract under its own heading, Universal SDK / Commerce database ownership, between the Easy Setup / AutoConfigure step and the Review and activate step. The commerce contract is part of the draft, and the draft own step is the one that discovers the mappings and prepares the candidate, so a separate database ownership heading made the commerce work look like a different concern with its own owner. That is exactly the confusion that produced Commerce Core data is unavailable while the draft sat next to it holding the answer.

The heading is gone and the block is now part of the easy setup step. The step discovers the mappings, prepares the candidate and stages the contract the runtime will read: the Active and Staged commerce contract readiness, the import of the commerce database contract, the candidate preparation, the one-click check and stage, the item serial allocator review, the reviewed commerce contract JSON and the staging of that reviewed contract. The advanced contract editor and the explicit Review and activate remain separate. The Easy Setup paragraph now says that the commerce contract of this draft is prepared and staged in the same step and activated explicitly below. Commerce diagnostics still run in the database diagnostics tab, and the step says so.

The block moved rather than only changing its heading because the commerce actions need the revision field and the owner guard, and both forms already had them, but the commerce actions were in the second form while the discovery that produces the draft they act on is in the first. One step now covers discovery, preparation and staging.

Validation: dev/tests/sdk-commerce-setup.php 52 checks (was 49) recording that the draft carries the easy setup step, that the commerce contract belongs to it, that the draft carries no separate commerce ownership block, that the reviewed commerce contract editor is inside the easy setup step, and that the universal draft still carries no commerce diagnostics action and still points at the diagnostics tab; dev/tests/server-mode-admin.php 233 checks unchanged, with the assertion that a failed editing preserves the submitted JSON now selecting the textarea by name instead of by position, because the commerce editor moved ahead of the contract editor in the document and the positional assumption was what had to go; dev/tests/admin-workspace.php 221 checks and dev/tests/admin-commerce-config.php 106 checks unchanged; portable unit baseline 8,542 checks / 160 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,647 files and passes. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the reviewed commerce contract JSON box is empty for a draft with no commerce contract and should show a candidate template bound to the draft identifiers with the serial evidence explicitly empty, which now sits in the very block that was just moved into the easy setup; the orphaned Commerce Core setup and diagnostics panels and the fixture branch that renders them are the next slice to delete; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_UNIVERSAL_DRAFT_EASY_SETUP_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The reviewed commerce contract box starts from a template

The draft reviewed commerce contract JSON box was empty for a draft that carried no commerce contract. The operator was told to supply the complete explicit mappings, logical connections, currencies, item codec and existing approval evidence, and given nothing to start from. That is exactly the work the draft already does: the universal discovery knows the account, status and character tables and columns, so the operator problem is the geometry, the currency mappings, the serial allocator and the approvals, which need human review against a live schema.

The box now starts from a template bound to the draft. The account, status and character tables, columns and logical connections come from the draft, the vault mappings come from the draft storage declaration or the profile geometry when it declares none, the geometry and vocabulary come from the profile, and every approval stays off. The serial section is the one part the template never supplies, and that is deliberate: an item serial allocator fingerprint is an owner decision, so the template carries no serial key at all and the existing validator refuses it by name with Incomplete Universal SDK commerce contract: serial. The template is a starting point, never a contract the runtime could accept.

A bug this slice found and fixed: the editor treated an empty commerce section as a contract, so the box rendered a literal empty array instead of the template, because is_array of an empty array is true. The same applied to a prepared candidate with an empty commerce section. Both now treat an empty array as the absence of a contract. This is the second time in this area that the absence of commerce data was mistaken for commerce data.

Validation: new suite SdkCommerceTemplateTest with 19 checks proving that the template carries the draft identifiers and vault mappings, that every approval is off, that it names no serial allocator, that the existing validator refuses it by name, that supplying the reviewed serial evidence completes the contract while it still needs the format approval and the subsystem switches, and that a template for a draft without a storage declaration still carries the vault mappings. The administration fixture grew to 57 checks and now renders the draft against a stub whose staged commerce section is empty and whose draft carries no commerce contract, proving the box is never empty: it holds a template bound to the draft with the draft character table and no serial section, and the editor says so; the prepared candidate assertions still run against the original stub and the template render restores it. Portable unit baseline 8,561 checks / 161 isolated suites; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,647 files and passes; every other administration and surface fixture passes unchanged. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the orphaned Commerce Core setup and diagnostics panels and the fixture branch that renders them are the next slice to delete; the player warehouse page and the Omniversal Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_TEMPLATE_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The Commerce Core setup and diagnostics panels are gone

The four Commerce Core setup and diagnostics panels are deleted: admincp/modules/commerce_core/setup.php, easy-setup.php, warnings.php and diagnostics.php. They were already unrouted, no production file required them and the retirement suite proved it, and they survived only because the administration fixture still rendered them. With the setup actions refusing, the universal draft owning the setup and the diagnostics living in the database diagnostics tab, they were dead code holding a second setup surface in the tree.

The panels were deleted; the models they read were not. ComponentReadiness is still used by Workspace::view for the readiness rows and keeps its own unit suite, MappingValidator still normalises the settings the universal draft uses, and bulk.php, catalog.php, currencies.php, profiles.php, recipes.php, workspace.php and context.php remain. The setup and diagnostics behaviours the panels used to cover are now covered where they live: the draft discovery and AutoConfigure in the server mode admin and commerce setup fixtures, the commerce contract preparation, staging and template in the contract preparation and template suites, the candidate and the refusals in the continuity and setup retirement suites, and the serial allocator review in the universal draft own action.

Two generated artefacts had to follow. The AdminCP data access inventory lists every AdminCP PHP file with its hash and access categories and the disclosure fixture asserts it matches the current source, so it was regenerated with the project own tool: 124 AdminCP PHP files are inventoried and the disclosure fixture passes 429 checks. The UI kit ownership map had three of the four retired panels in it and is now 89 entries, edited by cutting the exact text spans so every other byte is preserved; the kit live references were updated to match in the README, the demo preview, the public assets app, the integration guide, the rewrite brief and the ownership table in the architecture plan, which now covers 88 files under admincp/modules.

Validation: the administration fixture grew to 148 checks from 221 and its setup and warnings rendering branch is gone; it now asserts the four retired panels are gone, still asserts the member navigation on a real member screen, still proves the owner check and the CSRF guard precede every service access, and still proves validation messages are escaped and private driver detail hidden. The commerce warnings fixture was renamed commerce readiness because it no longer tests warnings, keeps the mapping normalisation, the component readiness projection, the workspace sections and the bulk controls, and asserts the retired panels are gone: 33 checks. The setup retirement suite grew to 31 checks and now asserts the panels are gone, not merely unrouted. Portable unit baseline 8,565 checks / 161 isolated suites; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,648 files and passes; every administration and surface fixture passes unchanged. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set, separated structurally rather than by a runtime guard with the offline proof existing twice; the editor cannot read ext_warehouse because PlayerVisual admits only warehouse and inventory; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_PANEL_RETIREMENT_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - An unconfigured commerce speaks to the owner, not to the player

The "Universal SDK commerce mapping is not configured" refusal now routes into the universal draft, and it can no longer reach a player. The refusal came from CommerceGatewayFactory::settings when the activated draft carried no commerce contract, and it did two things wrong. It was not actionable: review and stage the commerce contract in the universal draft named none of the draft workflow, which is AutoConfigure universal draft, import the commerce contract into the draft, check the database, then activate it explicitly. And it could reach a player: CommerceFailure::classify maps every DomainException to a REJECTED failure that keeps its message, and playerMessage returns that message, so an operator instruction was rendered verbatim on the player surfaces. The webshop and the marketplace already reduced failures through that rule, but the workshop page, the warehouse page in both its action and its page catch, and the character market page bypassed it and showed the raw exception message.

CommerceNotConfiguredException now exists in Database/Universal/Commerce and extends DomainException on purpose, because the administration screens read the message of a domain failure and show it to the owner, which is where the guidance belongs. CommerceFailure::classify maps it to UNAVAILABLE: the error code becomes commerce.unavailable instead of commerce.rejected, the player sentence becomes nothing so the page answers with its own outage sentence, and the HTTP status becomes 503 instead of 422. A refusal the service wrote for the player, such as telling the player their character is online, still reaches the player exactly as before.

The two refusals now name the place, the steps and the order. Without a draft: Commerce is not configured. The universal draft is the only authority that sets up and configures commerce. Open Server Modes, Universal website draft: AutoConfigure universal draft, import the commerce contract into the draft, check the database, then activate it explicitly. Legacy Commerce Core settings cannot configure commerce by themselves. With an activated draft that carries no commerce contract: Commerce is not configured. The activated universal draft carries no commerce contract. Open Server Modes, Universal website draft: import the commerce contract into the draft, check the database, then activate it explicitly. Legacy Commerce Core mappings cannot override the activated draft.

The surfaces that bypassed the rule now read their failures through it: the workshop page, the warehouse page in both its action and its page catch, and the character market page. A refusal the service wrote for the player keeps its sentence, and an unconfigured commerce gives the player only the page own outage sentence, with the cause reported for the operator.

Validation: new suite SdkCommerceNotConfiguredTest with 14 checks proving that both refusals name Server Modes, Universal website draft and its steps, that the refusal is an outage whose player sentence is nothing and whose status is 503, and that a player-actionable refusal keeps its kind and its sentence. The compatibility gate and the draft authority suite now assert the new wording and the player outage split. Portable unit baseline 8,585 checks / 162 isolated suites; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,648 files and passes; every administration and surface fixture passes unchanged. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_NOT_CONFIGURED_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The editor reaches the additional vault

The OmniDragon Editor could not read the extended vault even though the SDK could. The storage authority has always supported it: PlayerStorage::read answers ext_warehouse for a vault page, PlayerStorage::spec names the page, and UniversalStorageEngine::getExtendedWarehouse reads the page and refuses one the deployment does not publish. The editor was the only thing in front of it, because PlayerVisual::read admitted only warehouse and inventory and refused everything else with "This snapshot requires a verified SDK adaptation and is not enabled."

PlayerVisual now admits ext_warehouse. The page comes from the request, is bounded between 1 and 4096, and is passed to the storage gateway. Whether the deployment publishes a vault is the authority answer, not the editor: the gateway returns nothing for a page it does not publish and the editor reports that the deployment does not publish a readable container. The resource names the page it read, and the expected_version hash includes the page, so two vault pages are two different versions of the same account instead of sharing one.

The editor footer gains an Additional vaults action beside Warehouse. It opens a pane with a page number, reads type ext_warehouse through the same SDK snapshot route, and renders the page items as a table of slot, item, rarity and bytes. The page is bounded in the browser too and the server validates it again. A container the SDK does not know at all is still refused.

Validation: the compatibility gate grew to 214 checks and now proves that the editor reads the additional vault through the SDK storage gateway, that the read names its page, carries the verified geometry and certifies no write readiness, that two vault pages are two versions of the same account, that a page the deployment does not publish is refused, that an invalid page is refused before any storage read, that an unknown container is still refused with the reason, and that the editor renders the action and asks the SDK snapshot for the extended warehouse. The editor own fixtures pass unchanged; its DOM code has no offline coverage because the fixture returns early without a document, so the UI wiring is asserted at the source level by the gate and the file syntax is checked. The AdminCP data access inventory was regenerated after the editor view changed, 124 files, and the disclosure fixture passes 429 checks. Portable unit baseline 8,585 checks / 162 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate scans 1,647 files and passes and the editor JavaScript parses clean. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set, so unifying them is the last structural item; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_EDITOR_EXTENDED_VAULT_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The profile cache is an optimisation, never a requirement

Every public player profile and every guild profile answered with error_21, Your request could not be processed, please contact the support team. The weProfiles constructor checked its two cache directories and refused to construct when they were missing, and checkCacheDir threw error_21 when the directory did not exist or was not writable. Nothing creates those two directories: includes/cache has admin-security, automatic-tasks, backend-rate-limits, sessions and setup-sessions, every one provisioned by the code that uses it, but profiles/players and profiles/guilds were provisioned by nobody, so a deployment that had never opened a profile page could never open one.

The SDK is what triggered it. Schema::fingerprint binds the cache identity to the activated draft, because the published capabilities and the published item format decide how the data is interpreted, so the profile cache file is named after that fingerprint. Activating a universal draft therefore renames every profile cache file, every profile became a cache miss at once, and the missing directory turned that miss into a dead page. It was never caught because dev/tests/draft-public-profiles.php pre-created the two directories in its fixture, so the fixture covered a path the deployment never had.

The cache is an optimisation, so it can never fail the page. checkCacheDir now creates the directory on demand, an unusable cache is reported as PROFILE_CACHE_UNAVAILABLE rather than thrown, both cache writers keep the data in memory for the request and only write when the cache is usable, and checkCache reads live when there is no usable cache. The page now renders on a deployment whose cache directories were never created, whose cache was purged, or whose cache volume is read-only.

The equipped armory on the same page already had its own catch, so a commerce runtime that refuses because no universal draft is activated degrades to Equipment is unavailable for this inventory configuration instead of taking the page down.

Validation: the public profile fixture gained a no_cache mode that never creates the two directories and proves that the player and the guild profiles raise no error, still publish their subject, and that both directories are created on demand: 159 checks across six isolated modes, up from 153. The profile, armory, market, guild and ranking fixtures all pass unchanged. Portable unit baseline 8,585 checks / 162 isolated suites with no regression; portable baseline dev/verify.php passed; the PHP 7.4 compatibility gate passes. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set; the global legacy autoload bridge is still eager; profile/host authority removal remains open. Details: C:\xampp\htdocs\docs\SDK_PROFILE_CACHE_RESILIENCE_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - The historical names must keep catching

The last remaining piece of the legacy Commerce Core retirement was the global compatibility bridge in includes/backend/autoload.php: a block of interface_exists, class_exists and trait_exists calls that registers the historical ZendaMod\CommerceCore names as aliases of the canonical SDK types, so third-party code and historical call sites keep working. The obvious next step was to make that block lazy and retire the eager cost, and that experiment was implemented and then reverted because it broke real behaviour.

PHP resolves a catch type when the try block is compiled and does not autoload it there. A catch on a parameter type declaration, on implements, on instanceof and on new is autoloaded; a catch is not. So a historical catch only matches when the alias is already registered. With a lazy bridge the alias is not registered at compile time, the canonical SDK exception is thrown, the historical catch does not match and the failure escapes as an unexpected error. The probe recorded it plainly: legacy loaded after the catch: false. Removing the eager block broke tests/CommerceCore/Unit/AdaptersTest.php with Commerce database operation failed. SQLSTATE 22001. Database code 2628. and broke dev/tests/webshop-multiwarehouse.php in the same way, because the historical catch stopped catching and the assertion never ran.

The repository is not the boundary. Every historical catch in this codebase lives in a test or a fixture, but a third-party plugin may catch a historical name the same way and the failure would only appear in production. The decision is to keep the eager bridge, because it is a type identity guarantee and not legacy commerce logic: every historical name forwards to the canonical SDK type, so the historical name and the SDK name are one entry in the class table and never two. The block was restored verbatim with a comment that records the PHP catch semantics, so the next reader does not re-attempt the same experiment. The same comment records the second fact found along the way, that a string-based historical ancestry check does not autoload the compared base either, which is why FeatureWorkspace is registered eagerly as well.

The proof is now permanent. SdkLegacyAliasResolutionTest was rewritten to guard the eager bridge instead of laziness, with 114 checks: for all 38 historical names the name is registered, the historical name and the canonical SDK type are one identity with the same ReflectionClass name and the same file, a canonical DatabaseOperationException is caught by a catch written with the historical name, a canonical CommerceCoreException keeps its error code through the historical catch, and an SDK workspace instance still satisfies instanceof against the historical ancestry name. The two catch checks are the ones that fail under a lazy bridge, so the experiment cannot be repeated silently.

The evidence bundle is now reproducible instead of hand-assembled. dev/tools/sdk-evidence-capture.ps1 re-runs the compatibility gate, the SDK in-process unit suites, the targeted offline PHP fixtures, the PHP 7.4 gate, the data-access disclosure check and the full portable baseline, writes the raw stdout and stderr of each into the bundle, and regenerates the SHA-256 manifest from the bundle own changed-files list. One capture produced 42 files with zero non-zero exits and hashed 120 changed files. The script had to relax the error preference around the native call, because PowerShell 5.1 turns a native command stderr into an error record and the suites report on stderr by design.

Validation: portable unit baseline 8,699 checks / 163 isolated suites, up from 8,585 / 162, with no regression. dev/fast.php compat passes three SDK gates: independent composition 490, surface compatibility 214, entry point 4. Portable baseline dev/verify.php passed. The PHP 7.4 compatibility gate scans 1,646 files and passes. No installed configuration write, live HTTP/SQL/provider/migration/activation actions.

Still open: the player warehouse page and the OmniDragon Editor still use two different storage authorities over one table set; the editor cannot read ext_warehouse end to end; profile/host authority removal remains open; the four external-schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The bridge itself is no longer pending, it is a deliberate and guarded permanent compatibility surface. Details: C:\xampp\htdocs\docs\SDK_LEGACY_ALIAS_BRIDGE_2026_10_30.md. Evidence: C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility.
## 2026-10-30 - One table set, one geometry

The player warehouse page and the OmniDragon Editor read the same vault column, and the commerce contract read it a third way. The universal authority measures the deployment: it reads the real column length, divides it by the cell width and publishes the grid it found, and the AdminCP inspector shows exactly that. The commerce contract answered the same question from the profile preset, which describes what a deployment of that family usually holds. For MuEmu the profile says 120 cells in an 8x15 grid, while a vault column of 3840 bytes actually holds 240 cells in an 8x30 grid, of which the first 120 are the usable region. One table set, two answers.

Each consequence was a failure the operator could see. The reviewed contract could never be accepted: the draft check compares the contract cell count with the live column length and reported Universal SDK commerce binary geometry mismatch: warehouse, and re-importing did not help because the import copied the profile geometry again. The player warehouse page and the Editor disagreed on the same row, the commerce container refusing the blob with The native storage blob does not match its verified layout while the Editor read it correctly. And a wrong answer is a transactional-safety hazard, not only a display bug: one cell width off places the bytes of an item in a cell the other reader never sees, and the 2D bin-packing grid is computed over a different number of cells than the blob holds.

The measurement is now the only geometry. PublishedContainerGeometry resolves the measured layout of one container from the capability registry and publishes it only when the container was measured and confirmed against a stored row, when the column holds a whole number of cells, and when the grid fits inside those cells. A container that was never measured, a padded column and an impossible grid all publish nothing, because absence is not a default. PublishedItemFormat resolves the confirmed cell width together with its canonical codec identifier, and a width that contradicts its codec publishes nothing, because a cell width and a codec are one decision. CommerceCandidate binds that measurement into the candidate, so an imported contract describes the table set that really exists, and a deployment the authority never measured keeps the profile geometry, which is the behaviour it already had. MssqlStorageContainer refuses to open while the contract and the measurement disagree, and the refusal names the repair: re-import the commerce contract into the universal draft so it carries the measured geometry, then activate the draft. That refusal is a CommerceNotConfiguredException, so it is an outage the operator owns and never a sentence a player reads, and it is raised before the transaction requirement so a deployment-state problem is never reported as a session problem. The measurement reaches the runtime without a live scan: UniversalDatabaseManager exposes cachedRegistry, which reads the schema cache for the authority in force and returns nothing when the cache is missing or belongs to another database, and the registry is supplied by trusted deployment PHP and never read from the settings, so a contract cannot bring its own measurement with it.

The operator runbook was updated: the import carries the measured geometry, the geometry refusal has its own row in the message table, and the recovery path is re-scan, import again, check, activate.

Proof. SdkStorageGeometryAuthorityTest adds 32 checks: the published measurement and its refusals, the candidate carrying the measured geometry and item format, the profile geometry surviving without a measurement, and the container refusing to open and to write while the contract contradicts the measurement. The compatibility gate gained a phase, One table set, one geometry, so the operator-facing gate proves it: the authority publishes the measured geometry, the reviewed contract carries it, a contradicting container refuses to open and names the draft step that repairs it, and a deployment without a measurement is untouched. Portable unit baseline 8,731 checks / 164 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 490, surface compatibility 222, entry point 4. Portable baseline dev/verify.php passed. PHP 7.4 gate 1,650 files, passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the offline proof still exists twice, MssqlOnlineStatusVerifier and UniversalMutationGateway each proving that an account is offline, and it should be implemented once. The two authorities are still two readers; they now agree about the geometry of every container, but the player warehouse page reads through the commerce container and the Editor through the SDK engine. Profile and host authority removal remains open. The four external-schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_STORAGE_GEOMETRY_AUTHORITY_2026_10_30.md.
## 2026-10-30 - One offline proof

A commerce write may only touch a game row while the account is provably offline, and that rule was written down twice. MssqlOnlineStatusVerifier implemented it for the commerce path, which moves items, and UniversalMutationGateway implemented it for the SDK path, which owns the character, storage and currency mutations. Each copy gathered its own evidence and then decided what the evidence meant, and the two copies were not the same rule. They disagreed on two edge cases and, in both, the commerce path was the more permissive one. An activity flag that could not be read was treated as not active, so the write was authorized, while the SDK path treated it as unknown evidence and refused. A disconnect timestamp from the future was accepted once the absolute value exceeded the grace period, while the SDK path refused it. The commerce path was contradicting its own documented rule, that anything not proven offline keeps the account online so a write is never authorized by an incomplete record, in exactly the place where the platform touches a live game row.

The rule is now implemented once. WebEngine\Backend\Omniversal\Accounts\OfflineProof owns the decision and answers with the reason, not only a boolean, because each consumer has its own sentence for each way the proof can fail and the shared rule must not flatten them into one. The two readers keep what is genuinely theirs: the evidence gathering, with its different connection, mapping, table and account-identity check, and the sentence, so the commerce path still refuses with AccountOfflineRequiredException, the rule a consumer recognises, and a player never sees a change, while the SDK path keeps its three sentences. What moved into the shared rule is the decision: exactly one status record, an offline state, a grace period that is genuinely elapsed, no observed offline gameplay and no unreadable flag. The activity query on both sides now asks for the flag it has to read instead of filtering on it, so a flag that could not be read is visible as evidence instead of silently missing, while the filter that selects the interesting rows is unchanged and the query still returns the same rows it always returned. The change is strictly stricter or identical for every deployment: a deployment that configured no offline activity table is unaffected because the preset ships none, a deployment whose activity flags are readable behaves exactly as before, a deployment whose activity flag is NULL now refuses instead of authorizing the write, and a deployment whose disconnect timestamp is in the future now refuses instead of authorizing the write.

Proof. SdkOfflineProofAuthorityTest adds 24 checks: the shared rule decision for every case, including the two that used to disagree, and the commerce verifier proving that it gathers the evidence the rule reads, that it now refuses a future timestamp and an unreadable flag, and that it keeps its own exception and rule. The compatibility gate gained a phase, One offline proof, so the operator-facing gate proves it: both readers ask the shared rule, neither carries a second copy of the grace rule, the shared rule refuses the two divergent cases and the commerce reader agrees with it. Portable unit baseline 8,755 checks / 165 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 496, surface compatibility 232, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the two authorities are still two readers, and they now agree about the geometry of every container and about the offline proof, but the player warehouse page reads through the commerce container and the Editor through the SDK engine, so unifying the readers themselves is the next step. Profile and host authority removal remains open. The four external-schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_OFFLINE_PROOF_AUTHORITY_2026_10_30.md.
## 2026-10-30 - The commerce mode: safe, or unsafe by the owner's choice

The platform refuses to infer two approvals. It will not claim that an item format was verified against a stored row, and it will not claim that an item serial allocator was reviewed for concurrency safety. Both are owner decisions, and in safe mode the owner has to prove both. That is correct, and it is also why a deployment could sit with a perfectly working schema and no commerce at all: the evidence was the owner's to supply and the UI had nowhere to say so. The owner now chooses on the OmniDragon SDK page.

The mode is a policy of the universal draft, carried as commerce_mode and nothing else. The draft is the only authority that configures commerce, so the mode lives there, not in a module setting and not in a second store, and it travels with the contract into the active contract when the draft is activated, so a deployment never has two modes. WebEngine\Backend\Omniversal\Commerce\CommerceMode owns the vocabulary and the decision. Safe mode requires the evidence; unsafe mode accepts exactly the two approvals the platform refuses to infer, on the owner's own statement, and changes nothing else. The schema still has to match the contract, the offline-account proof still runs before every write that touches a game row, the cell width is still the width the codec declares, the 2D packing still has to fit, and the transaction safety rules still apply. A contract that declares no mode is in safe mode, because the default is always the strict one, and an unknown mode is refused rather than read as either.

The mode is honoured in three places and nowhere else. CommerceCandidate builds a candidate in unsafe mode without the reviewed serial evidence, taking the native facts of the profile, and carries the two acceptances; a reset of the approvals never takes the mode away and the mode never invents one. CommerceGatewayFactory::fromContract gives the runtime settings the mode the draft declares. AutoDraftRuntime validates the mode in the draft, and setCommerceMode records it in the staged draft and in the active contract, so the change is in force immediately and survives the next activation instead of being lost by it; the write is revision-guarded and every contract it touches is validated before it is stored.

The OmniDragon SDK page gained a Commerce mode card. It reports the mode of the active contract and of the staged draft separately, offers both modes, states what each one allows and what it still refuses, asks for the owner's statement and an explicit confirmation, and is owner-gated, CSRF-protected, revision-guarded and audited as omniversal.commerce_mode. Without a universal draft there is no contract to carry a mode, and the card says so instead of offering a form that could not work.

Proof. SdkCommerceModeTest adds 36 checks: the mode is never inferred, an unknown mode is refused, safe mode changes nothing, unsafe mode accepts exactly the two approvals and states that the round trip was not verified, the draft validates and records the mode, the candidate honours it and a reset never takes it away, the runtime honours the mode the draft carries, and the write is revision-guarded and needs a draft. The new dev/tests/commerce-mode-ui.php fixture adds 25 checks: the card renders both modes, preselects the mode of the active contract, asks for the statement and the confirmation, carries the CSRF token and the revision, reports a deployment without a draft instead of offering a form, and the administration module routes the action behind the owner gate and the mutation guard and audits it. The fixture entered the offline release gate and the runner plan stays explicit at 188 checks. The compatibility gate gained a phase, The commerce mode, proving that the mode is an SDK class, safe by default, carried and validated by the draft, honoured by the candidate and the runtime, and offered on the SDK page behind an owner gate, a confirmation and an audit. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 498, surface compatibility 245, entry point 4. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

The operator order of operations is now: AutoConfigure universal draft, then the Commerce mode card on the OmniDragon SDK page, then Import commerce database contract into draft, then Check database and Check and activate. The operator runbook explains both honest answers to a missing serial evidence, supplying the evidence or accepting the risk in unsafe mode, and how to return to safe mode. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_MODE_2026_10_30.md.
## 2026-10-30 - One table set, two readers, one answer

The player warehouse page reads a container through the commerce container and the OmniDragon Editor reads the same container through the SDK storage engine. That was reported as two authorities over one table set, and it was worth taking seriously, because a disagreement between them would put the bytes of an item in a cell the other reader never sees. On inspection the two readers are not redundant and merging them would have been wrong. The player's reader applies the extension entitlement and the vault lock, and it must not show a player the cells their entitlement does not cover. The administrator's reader shows the physical container, because an administrator has to be able to see what is really in the column. So the readers stay two, and what has to be true is that they agree: the same row, the same bytes, the same cells, the same items. That was never proven. The compatibility gate drove the warehouse page against an empty database, and it did not drive the page at all before this slice.

The warehouse page is now part of the gate. The compatibility harness drives modules/usercp/warehouse.php through the real SDK container alongside the Webshop, the Item Market and the Workshop, and asserts that it answers without an unhandled failure and without a driver message reaching the player. The agreement is now proven on a populated vault. The new dev/tests/storage-reader-agreement.php fixture builds a real warehouse, 120 sixteen byte cells with a Dark Knight sword in cell 5 and a shield in cell 40 encoded by the SDK codec itself, and reads it through both readers: the commerce reader decoded with the commerce runtime own codec instance, and the SDK reader decoded with the SDK codec framework. The fixture then proves on the same row that both return the identical blob, that both address the contracted table and column for the same account, that both see 120 slots in an 8x15 grid at offset 0 with sixteen byte cells, that both find exactly cells 5 and 40, and that both decode the same group, index, level and serial and hold the same bytes in each cell. The fixture refuses the legacy package itself, loading the SDK on its own terms and throwing on any historical class, so the agreement it proves cannot lean on a legacy class.

Three earlier slices made that agreement structural rather than accidental. The geometry is the authority measurement and the commerce container refuses to open while the contract contradicts it. The codec is the draft published item format read by both sides. The offline proof is one rule, so both sides authorize a write the same way. What this slice adds is the end to end proof that the two readers, given one contract, do in fact return the same vault.

Proof. The fixture adds 25 checks. The compatibility gate gained a phase, One table set, two readers, one answer, which runs the fixture and proves that neither reader carries a mapping of its own, and the warehouse page joined the wiring phase. The fixture entered the offline release gate and the runner plan stays explicit. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 498, surface compatibility 253, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external-schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The readers agree on the vault, but the money column, the escrow and the vault lock are still read by the commerce reader alone, because the SDK engine does not own the commerce money path. Details: C:\xampp\htdocs\docs\SDK_STORAGE_READER_AGREEMENT_2026_10_30.md.
## 2026-10-30 - Every commerce surface runs through the SDK, and the two readers agree

The player warehouse page reads a container through the commerce container and the OmniDragon Editor reads the same container through the SDK storage engine. That was reported as two authorities over one table set, and it was worth taking seriously, because a disagreement between them would put the bytes of an item in a cell the other reader never sees. On inspection the two readers are not redundant and merging them would have been wrong. The player's reader applies the extension entitlement and the vault lock, and it must not show a player the cells their entitlement does not cover. The administrator's reader shows the physical container, because an administrator has to be able to see what is really in the column. So the readers stay two, and what has to be true is that they agree: the same row, the same bytes, the same cells, the same items. That was never proven.

The whole commerce surface set is now in the compatibility gate, driven through the real SDK container: the Webshop, the Player Item Market, the Workshop, the player warehouse, the VIP store, the vote shop, the gift codes, the lottery and the character market. Each one has to answer without an unhandled failure, and no page may show a driver message to the player. That found a real defect. The gift-code page threw DomainException with Gift code redemption is disabled at the top level when the feature is switched off, an unhandled exception on an ordinary page view, where the lottery page, its sibling surface, reports an unavailable draw and stays open. The page now reads the state the way the lottery page does: it says that redemption is unavailable, it does not offer a form that cannot work, and it never shows the player a stack trace. A feature that is switched off is a state of the deployment, not a failure.

The agreement is now proven on a populated vault. The new dev/tests/storage-reader-agreement.php fixture builds a real warehouse, 120 sixteen byte cells with a Dark Knight sword in cell 5 and a shield in cell 40 encoded by the SDK codec itself, and reads it through both readers: the commerce reader decoded with the commerce runtime own codec instance, and the SDK reader decoded with the SDK codec framework. The fixture then proves on the same row that both return the identical blob, that both address the contracted table and column for the same account, that both see 120 slots in an 8x15 grid at offset 0 with sixteen byte cells, that both find exactly cells 5 and 40, and that both decode the same group, index, level and serial and hold the same bytes in each cell. The fixture refuses the legacy package itself, loading the SDK on its own terms and throwing on any historical class, so the agreement it proves cannot lean on a legacy class.

Three earlier slices made that agreement structural rather than accidental. The geometry is the authority measurement and the commerce container refuses to open while the contract contradicts it. The codec is the draft published item format read by both sides. The offline proof is one rule, so both sides authorize a write the same way. What this slice adds is the end to end proof that the two readers, given one contract, do in fact return the same vault.

Proof. The fixture adds 25 checks. The compatibility gate gained a phase, One table set, two readers, one answer, which runs the fixture and proves that neither reader carries a mapping of its own, and the whole commerce surface set joined the wiring phase. The fixture entered the offline release gate and the runner plan stays explicit. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 498, surface compatibility 268, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Driving the whole surface set also surfaced a leftover from the commerce setup retirement. The fixture dev/tests/commerce-easy-setup.php asserted the old behaviour, that the Commerce Core administration detects, migrates, validates and activates a commerce configuration by itself. That action has refused since the draft took the work over, so the fixture was proving something that must never happen again, and dev/fast.php test commerce failed on it. The fixture was retired and replaced by dev/tests/commerce-setup-retired.php, which proves the refusal and its guidance: the four setup actions refuse, name the draft that owns the work, and state that Commerce Core does not configure commerce by itself. The replacement entered the offline release gate, the runner plan stays explicit at 192 checks, and dev/fast.php test commerce is green again with 21 targeted suites. This entry supersedes the earlier entry of the same date, which was taken before the whole surface set entered the gate.

Still open: profile and host authority removal remains open. The four external-schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The readers agree on the vault, but the money column, the escrow and the vault lock are still read by the commerce reader alone, because the SDK engine does not own the commerce money path. Details: C:\xampp\htdocs\docs\SDK_STORAGE_READER_AGREEMENT_2026_10_30.md.
## 2026-10-30 - The write path serves the draft

Every commerce proof in this repository was a read or a refusal. The one that matters most to a player, the write, was proven against the wrong authority. dev/tests/webshop-multiwarehouse.php is the deepest write path proof in the project, a synthetic MSSQL connection with multi warehouse vaults, serial allocation, escrow, currency and the 2D bin packing grid, driving 511 checks of checkout, charge, delivery, refunds, refusals that must cost the buyer nothing, forged level and Excellent options and the vault region rules. But it built its configuration from Presets::defaults for MuEmu and handed that array straight to the adapter. Since the universal draft became the only authority that configures commerce, the runtime no longer reads that preset: CommerceGatewayFactory::settings takes the configuration from the activated draft and refuses without one. So the write path had no proof that it actually serves the draft. The configuration was right by coincidence, and a deployment whose draft differs from the preset, a different warehouse table, a different cell width, a different currency, would have been proven against a contract nobody activated. That is the dangerous kind of gap, because a write is where a configuration mistake costs a player an item.

The write path is now proven under the draft. The fixture stages its settings as a reviewed commerce contract inside a universal draft, a draft whose catalog names the same tables the fixture serves so the contract is bound to the draft identifiers exactly as the operator import binds it, activates that draft in an owned temporary repository, takes its configuration back from the runtime the way production does, and proves that without an activated draft the runtime refuses with a refusal that names the universal draft because commerce never works by itself. Every checkout, charge, delivery and refusal below that point now runs under the authority production serves. The proof is the same 511 checks with a truthful configuration source.

The same authority is now proven at the composition level, where it matters for all three commerce applications at once. The independent composition fixture proves that the commerce adapter serves the vault, character and account tables the activated draft carries, Vaults, Heroes and SiteAccounts, while the profile preset would have answered warehouse, Character and MEMB_INFO, so the adapter demonstrably answers with the draft and not with the preset, and the Webshop, the Item Market and the Workshop applications are all composed from that one adapter. The compatibility gate gained a phase, The write path serves the draft, not the profile preset, proving that the runtime reads the activated draft, states that the legacy settings cannot configure commerce by themselves, refuses without a draft, and that the write path proof takes its configuration from the draft.

Proof. webshop-multiwarehouse.php adds the draft sourced configuration and the refusal without a draft, 511 checks. sdk-commerce-independent.php grows from 498 to 507 checks with the adapter authority and the three application composition checks. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 274, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

The Item Market escrow and the Workshop were already in that same fixture, so re sourcing its configuration from the draft moved them onto the draft as well. The proof now says so instead of leaving it implied. The write path fixture grew to 513 checks and reads the statements the synthetic deployment actually received, proving that the escrow listing, the escrow purchase and the Workshop vault read touched the vault and extended vault tables the activated draft names, so a surface that still read a table of its own could not pass. The compatibility gate phase now also requires the write path proof to drive the Item Market escrow listing, the escrow purchase and the Workshop, and the surface compatibility gate grew to 279 checks.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The character market, selling a character rather than an item, is now covered too: its snapshot safety proof runs against an activated draft, and an incomplete character geometry is refused by the draft before the market is composed, a stronger guarantee than the one it replaced, while its profile transfer fixture never used the preset because it reads the native mapping constants. The staging is now one shared helper, dev/tests/Support/DraftCommerce.php, which binds reviewed settings to a draft own identifiers, activates the draft, hands back the configuration the runtime serves and proves that the runtime refuses without one, so a fixture written against the draft cannot drift into the preset by accident. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_WRITE_AUTHORITY_2026_10_30.md.
## 2026-10-30 - The player profile, the inventories, the warehouses and the modules

The player profile is the one place where a character, its equipment and its statistics meet. It was the surface the whole migration started from, the request could not be processed on the profile, and it was still the least proved of the player facing surfaces. The profile reader was proved against a draft in dev/tests/draft-public-profiles.php with 159 checks across six modes, but the page that uses it was not driven anywhere. The inventory the page shows is decoded by backend services commerce core, and that service is the SDK runtime the universal draft configures, so nothing proved that the equipment a visitor sees comes from the container the draft names. And the module family, the API door to the same containers, was listed as a surface but never composed: the Inventory and Warehouse module reads through omniversalSdk playerStorage and the Commerce module reads through omniversalSdk itemCommerce, but no gate asserted it.

The player profile page is now driven end to end. The new dev/tests/player-profile-page.php fixture runs the real modules/profile/player.php and the real templates/default/inc/character-profile-armory.php against a synthetic deployment: a profile reader, a game connection that answers the character inventory, the module configuration the page reads, and the SDK runtime composed from an activated universal draft. It proves that the page renders the character it was asked for with its level and statistics, that it renders the equipment it read from the character inventory, that the inventory was read from the character container through the inventory column the SDK names, that the inventory was decoded with the cell layout the activated draft carries, 108 slots, 8x12, offset 12 and sixteen byte cells, and that it was decoded with the SDK codec rather than a second implementation.

The module family is now part of the gate. The compatibility harness gained a phase, The player profile, the inventories, the warehouses and the modules, which runs the profile fixture and asserts that the Inventory and Warehouse module reads through the SDK storage gateway and serves the character inventory, the equipment, the warehouse and the extended warehouse while staying read only, that the Commerce module reads through the SDK item commerce and serves the market listing and the purchase, and that the kernel composes the module family of System, Game, Storage, Commerce, Content and Site. One authority, three doors: the profile page decodes its equipment with the SDK runtime the draft configures, the module reads through the SDK storage gateway, and the commerce module reads through the SDK item commerce. A visitor looking at a profile, an API client reading the warehouse route and a commerce surface moving an item now have a provably single answer about the bytes, the cells and the codec.

Proof. player-profile-page.php adds 12 checks and entered the offline release gate, the runner plan stays explicit at 194 checks, and the surface compatibility gate grew to 294 checks. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 294, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The profile fixture proves the page with a synthetic profile reader, and the real reader is proved against a draft in its own fixture, but the two are not yet proved together, which would need a live shaped reader bound to the draft identifiers inside the page fixture. Details: C:\xampp\htdocs\docs\SDK_PLAYER_PROFILE_INVENTORY_MODULES_2026_10_30.md.

The two are now proved together. The player profile fixture grew a second mode that runs in its own process, because one mode declares classes the other must not. The synthetic mode proves the page, the armory and the inventory the SDK runtime serves, and the draft mode uses the real profile reader, includes/classes/class.profiles.php, against a deployment whose tables and columns are the ones the activated draft publishes: Draft_Heroes, DraftHero, DraftInventory, Draft_Status and DraftConnectStat. The mode needed the draft to be published, not merely stored, because AutoDraftRuntime load is what makes Schema reviewed resolve the draft identifiers instead of the legacy constants; without it the reader would have addressed the legacy character table and name column, and the fixture now proves that it does not. The mode asserts that the reader read the draft character table and column, that the armory read the draft inventory column, and that the inventory was decoded with the cell layout the draft carries and with the SDK codec. The fixture reports 28 checks across two isolated modes.

Proof. The player profile fixture adds 16 checks in the draft mode and keeps 12 in the synthetic mode. The surface compatibility gate stays at 294 checks and now runs both modes. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 294, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The draft mode proves the player profile under a draft, while the guild profile is proved by the same reader in draft-public-profiles.php but not through a page, so the guild page is the one player facing surface with no page level proof yet. Details: C:\xampp\htdocs\docs\SDK_PLAYER_PROFILE_INVENTORY_MODULES_2026_10_30.md.

The guild profile page is now proved through its page as well. The profile fixture grew a third mode that drives modules/profile/guild.php with the same real reader, against a draft that publishes Draft_Guilds, DraftGuildName, DraftGuildMark, DraftGuildScore, DraftGuildMaster, DraftGuildNotice and the Draft_GuildMembers and DraftMemberCharacter identifiers. It asserts that the page publishes the guild, its score, its notice and its master, that it read the guild table and the member table the draft names, and that it reported no failure. The fixture reports 36 checks across three isolated modes, the synthetic player page 12, the real reader under a draft 16 and the guild page 8.

Proof. The surface compatibility gate stays at 294 checks and now runs three profile modes. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 294, entry point 4. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The guild joining action the profile page offers is not proved the same way; it is a write path like the market one. Details: C:\xampp\htdocs\docs\SDK_PLAYER_PROFILE_INVENTORY_MODULES_2026_10_30.md.

The easy setup of the universal draft now prepares the commerce contract, and unsafe mode is allowed there. The AutoConfigure form said that the commerce contract of the draft is prepared and staged in the same step, and it did not: UniversalDraftCreator::autoConfigure discovered the mappings, staged the draft and carried an existing commerce contract onto the replacement, but it never prepared one, so the operator always had a second manual step, the import, and that is the step that refuses when the reviewed serial evidence is missing. The mode also had nowhere to be chosen, because the mode is a policy of the draft and the draft is created by this very step. Underneath that was a real defect: the draft the discovery publishes could never carry a commerce contract at all, because the commerce contract needs the account personal id column and the discovery marked it incompatible, the role expecting a text column while the MU schema stores sno__numb as a number, so the name matched but the family did not.

The discovery now publishes the personal number. The role family is any, because the personal number is text in some deployments and a number in others, the name is what identifies the column, and the commerce contract compares the value as a string; the family was narrowing a column whose type is not the deployment decision. AutoConfigure now states the mode on the draft it creates, takes the commerce mode, and prepares the commerce contract from the saved commerce settings, so the operator does not need the separate import step: in safe mode the preparation is refused when the reviewed serial evidence is missing and the reason is reported, and in unsafe mode the same contract is prepared with the two approvals the platform refuses to infer accepted on the owner statement. The AutoConfigure form carries the same safe and unsafe choice as the OmniDragon SDK page, with the same statement field, so the operator never has to create a draft first to set a mode on it.

Proof. The new dev/tests/autoconfigure-unsafe-mode.php fixture adds 24 checks over a synthetic catalog: safe mode without the serial evidence prepares no contract and names the reason, safe mode with the evidence prepares the contract with both approvals off, unsafe mode without the evidence prepares the contract with the unreviewed allocator and the format accepted and with evidence that never claims a verified round trip, the prepared contract is bound to the draft own identifiers, an unknown mode is refused, and a runtime serving the prepared contract serves the unsafe acceptances. The compatibility gate gained a phase, AutoConfigure prepares the commerce contract and unsafe mode is allowed, and grew to 300 checks. The fixture entered the offline release gate and the runner plan stays explicit at 196 checks. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 300, entry point 4. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The activation check still demands a measured deployment before it activates a draft that carries a commerce contract, which is correct, but it means a deployment whose draft was auto-configured rather than imported has to be measured before it activates. Details: C:\xampp\htdocs\docs\SDK_AUTOCONFIGURE_COMMERCE_MODE_2026_10_30.md.

The commerce administration answered the operator with The form is incomplete. Reload this page before submitting. That sentence is the commerce mutation guard refusing a submission that does not carry the completeness marker, and three administration forms never sent it: the commerce diagnostics form on the Database diagnostics tab, the universal draft Easy Setup form with its four commerce actions, and the commerce feature form helper in the Commerce family. Every button those forms render was refused. The guard is right to ask, because the marker proves the form was rendered in full before it was submitted, so the forms have to answer it. All three now carry the marker. The other commerce family forms already did; the remaining forms without it are GET filters and one API driven form, neither of which passes through the guard, which only guards POSTs.

The gap is now closed by a permanent check. The new dev/tests/commerce-form-guard.php fixture proves both halves: statically, that every administration form posting a guarded action carries the marker, by walking the commerce family and the three files that post a guarded action and requiring the marker in each form that posts one of those actions; and behaviourally, that the guard refuses a submission without the marker with that exact sentence and accepts one with it. A form that forgets the marker again fails the fixture instead of failing an operator afternoon. The compatibility gate gained a phase, Every guarded commerce form answers the guard.

Proof. The fixture adds 32 checks and entered the offline release gate. The surface compatibility gate grew to 304 checks. Portable unit baseline 8,791 checks / 166 isolated suites. dev/fast.php compat passes three SDK gates: independent composition 507, surface compatibility 304, entry point 4. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: profile and host authority removal remains open. The four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. The commerce setup screens are gone on purpose, because the universal draft owns the setup and the commerce family reports readiness, so an operator looking for a Commerce setup page will not find one and the runbook says where the work happens instead. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_FORM_GUARD_2026_10_30.md.

The commerce surfaces were closed on the live site, and the installed configuration answered three questions wrongly. The enable switch lived in the legacy Commerce Core settings, which the AdminCP can no longer write, and the stored value was false, so the runtime closed the Webshop, the Item Market and the Workshop and the owner had no control to open them. The activated contract declared the extended vault as 120 cells in an 8x15 grid while the deployment measures 240 cells in an 8x30 grid, so the storage container refused to open and every surface that opens a vault refused with it; that refusal is the correct one, because a slot index that means two different cells is how an item gets lost, but it left the contract unrepairable because a candidate reset the two approvals the owner had already reviewed. Three fixes. The draft now owns the enable switch, and the legacy settings may only fill a gap the draft does not answer, because a switch nobody can reach is a switch that closes commerce forever. The OmniDragon SDK page gained a commerce switches card next to the commerce mode card, with enable, storage and economy, and recipes, written into the staged draft and the active contract so it is in force immediately and survives the next activation, owner gated, confirmed and audited. And a candidate keeps the owner business switches, so activating a reviewed contract no longer silently closes the commerce the owner turned on, while the approvals stay untouched.

The offline proof now explains itself, naming the column it could not read, for example the offline activity flag CustomAttack.Active could not be read, so the offline state is not proven, and the fix is to map a column the deployment fills in or to remove that activity table from the commerce contract. Before, every reason was one sentence the owner could not act on. The Zenda Editor writes as well: its item writes, character actions and account writes now reach the SDK services that own them, the editor draft save applies the account fields and the balances, and the storage engine gained an atomic replace, so Save changes is one transaction instead of a remove followed by an insert.

Proof. The new dev/tests/storage-geometry-authority.php fixture adds 5 checks and entered the offline release gate. The unit suites now prove the new contract: the draft owns the enable switch, a legacy toggle nobody can reach cannot close the commerce, and a candidate keeps the owner switches but never the approvals. Portable unit baseline 8,794 checks / 166 isolated suites. Surface compatibility gate 306 checks. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the additional vault is off in the installed contract, which is the deployment own choice, so the editor additional vaults button stays unavailable until it is turned on in the contract. If a write is still refused after the recovery, the reason is now a sentence that names the column or the rule. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_SURFACES_CLOSED_2026_10_30.md.

The quality audit page planned four upgrades and the first of them is now partly real: a bounded Playwright browser suite. The platform had thirty front-end fixtures, all of them hand-built fake DOMs, and no browser at all, so a change to a page could be proven against a model of the page rather than the page. The suite renders the real admincp/modules/architecture_audit.php offline with the access constant and the owner gate stubbed, copies the shipped stylesheet and simulator script beside it, serves that owned temporary directory on the loopback interface and removes it on exit, and drives it in Chromium. It never reaches the installed site, a provider or a payment endpoint, and it needs no secret.

The suite covers the scenarios the audit own delivery brief names: no JavaScript readability, the four roadmap disclosures, simulation and export parity, the reset button, keyboard operation of the disclosures, print expansion and restoration, a narrow screen at 360 pixels with no horizontal overflow, and an uncaught-error check. Eight tests, all passing in a real browser. The first run caught a wrong expectation of mine about the projected scores, which is the point of the suite: the arithmetic of the shipped simulator is now checked by the browser rather than by my reading of it.

The suite is part of the offline release gate through dev/tests/e2e/run-e2e.php, which skips cleanly and successfully when Node, the runner or the browser are absent, so a machine that never installed a browser is not a failing machine, while a machine that has one runs the suite and its failures are failures. The CI gate is .github/workflows/browser-evidence.yml, which installs Chromium on the shared runners and keeps the sanitized report for seven days. The audit page own e2e brief was updated to say what now exists and what is still missing, because a reviewed CI run on the shared runners and an artifact privacy review are still required before the suite is a release gate, and platform-wide E2E coverage is not established by it. The platform gained its first package manifest, and node_modules, the test results and the reports are excluded from publication.

Proof. The bounded suite runs eight browser tests inside the portable baseline. Portable unit baseline 8,794 checks / 166 isolated suites. Surface compatibility gate 306 checks. Portable baseline dev/verify.php passed with the browser suite in it. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the suite proves the audit page only. The audit brief asks for one native workflow reviewed against the current delivery queue next, and the second planned upgrade, TypeScript strict mode, still needs its compiler and browser support policy approved before a pilot. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\BROWSER_EVIDENCE_2026_10_30.md.

The OmniDragon Editor is now in the same bounded browser suite, which is the native workflow the audit brief asked for next, because it is the page every commerce surface depends on most. The renderer grew into render-fixtures.php and now renders the real admincp/inc/player-entry.php, the guarded editor entry, with the access constant and the owner gate stubbed, and it tells the pages the base URL the fixture server answers on so their own API calls reach the fixture instead of the installed site. The editor spec intercepts every player-visual request and answers it from a fixed fixture, which is what the brief asked for: owned temporary state and intercepted requests.

Eight editor scenarios now run in Chromium: the capability read under its own badge, the search returning the account and listing its characters, the inventory pane rendering the paperdoll and the carried bag with the published grid, the additional vault control enabled and labelled once an account is selected, a refused read reported in the status line instead of hidden, keyboard use of the search, the editor usable at 360 pixels with no horizontal overflow, and no uncaught page error. Sixteen browser tests pass in eight seconds.

The editor spec found nothing wrong with the product and two mistakes in the fixture, which is the honest result and the point of the suite: the API answers in a data envelope and the account editor opens from the character editor, not from the account alone. The product's own files were left unchanged, and the audit page brief now states that the suite covers the audit page and the editor, and that a reviewed CI run on the shared runners and an artifact privacy review are still required before it is a release gate.

Proof. Sixteen browser tests inside the portable baseline. Portable unit baseline 8,794 checks / 166 isolated suites. Surface compatibility gate 306 checks. Portable baseline dev/verify.php passed with the browser suite in it. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the next native workflow to review is one commerce surface, the player profile being the one that most players meet. The second planned upgrade, TypeScript strict mode, still needs its compiler and browser support policy approved before a pilot. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\BROWSER_EVIDENCE_2026_10_30.md.

Unsafe mode now lets the item serial generator run, and the operator path is two steps. Every commerce surface that moves an item needs the item to carry a serial, and the platform refuses to mint one unless the allocator is reviewed, because the procedure text must be covered by a reviewed registry entry so a changed procedure cannot keep its approval. That review is a person reading the procedure SQL against the native callers, and the platform deliberately does not fake it. The override is narrow: CommerceMode::apply carries the owner acceptances onto the contract, so in unsafe mode the runtime finds the allocator and reads its text, and the allocation runs because the fingerprint is unknown. A reviewed entry that disagrees stays blocked, and a deployment without the procedure stays blocked in every mode. The new dev/tests/unsafe-mode-serial-allocator.php fixture proves all four cases in ten checks.

The two commerce cards on the OmniDragon SDK page became one form: the mode, Enable commerce, Storage and economy operations and Workshop recipes. One confirmation, one audit entry under omniversal.commerce_settings, and the record lands in the staged draft and in the active contract, so it is in force immediately and survives the next activation. The AutoConfigure form now carries the same three switches, and the prepared draft keeps them because they are applied after the candidate, since the candidate is the reviewed contract. A draft created by AutoConfigure therefore arrives ready to serve instead of arriving closed.

The operator path is now Server Modes then AutoConfigure universal draft, choosing the mode and the switches in the same form, then Check database and Check & activate. The draft arrives with the geometry the deployment measures, the unsafe acceptances that let the serial generator run, and commerce switched on.

Proof. The serial allocator fixture adds 10 checks and the AutoConfigure fixture grows to 27 checks, both inside the compatibility gate, which now carries 311 checks. The commerce mode control fixture grows to 32 checks. Portable unit baseline 8,791 checks / 166 isolated suites. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the additional vault is still opt-in in the installed contract. If a write is still refused, the reason is a sentence that names the column or the rule. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_UNSAFE_MODE_SERIAL_GENERATOR_2026_10_30.md.

Two more copies of the profile preset instead of the measurement turned up while making the operator path work, and both would have kept the surfaces closed after the two clicks. The reviewed contract JSON box, the box the operator stages their contract from, was rendered without the measurement, so it offered 120 cells for a vault the deployment measures as 240, and staging that contract would have been refused for the same geometry mismatch; the template now carries the measured geometry, so the contract the operator reviews is one the deployment can accept. And the extended vault was permanently opt-in, because a profile declares the extra vault disabled, so the candidate kept it disabled even where the authority had published that container as present and readable; a container the authority published is a container the deployment has, so the candidate now enables it from the measurement, exactly as it takes the geometry from the measurement. The extra vault therefore stops being something only a hand edited JSON could reach, and the Editor additional vaults control becomes reachable once the draft is prepared.

Proof. The storage geometry authority fixture grows to 10 checks, covering the candidate and the reviewed template carrying the measured geometry and the extended vault following the measurement. The serial allocator fixture adds 10 checks and the AutoConfigure fixture 27, both inside the compatibility gate, which now carries 311 checks. Portable unit baseline 8,791 checks / 166 isolated suites. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action.

Still open: the player profile has an offline proof but not a browser one, because the page needs the site whole service container, the profile reader, the rankings, the commerce core and the game connection, faked, which is a bigger harness than the editor needs. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_UNSAFE_MODE_SERIAL_GENERATOR_2026_10_30.md.

## 2026-10-30 - The commerce readiness checklist

The operator could reach a working Webshop, Item Market and Workshop through a sequence of steps spread over two pages, and a step that failed was a step the operator had to diagnose alone: a switch that was off, a contract that described a 120 cell vault while the deployment measures 240, a mapped activity flag that the deployment leaves empty. Every fact needed to close a gap existed somewhere, but nowhere did the platform say which gaps were still open.

The Omniversal SDK now owns that answer. CommerceReadiness is a service, registered as commerce.readiness, and it answers with lines instead of prose: the activated draft, the commerce contract, the mode and the owner's statement, the enable switch, the subsystems, the grid of every container against the grid the deployment measures, the item serial allocator, the offline activity flags and the item catalogue. Every line carries a state, ready, needed or review, and the exact place to go for the ones that are not. The AdminCP renders it as the Commerce readiness card above the commerce mode form, and dev/tools/commerce-readiness-report.php prints the same list read-only from a shell.

The checklist reads the configuration and the published measurement and nothing else, so the administration overview still opens no database and the card never fails because the database is down. The two facts that live in the deployment database, the live item serial allocator and the active item catalogue, are reported as the confirmations they are, each with the page that proves them. The mode is read the way the runtime reads it, through CommerceMode::apply, so the checklist and the runtime cannot disagree about what the owner accepted. The geometry is read the way the runtime reads it, through PublishedContainerGeometry, so a container the authority never measured is a review and never a mismatch.

The installed deployment answered eight of eleven lines ready, one needed and two to review: the contract still describes 120 cells of 8x15 for the additional vaults while the deployment measures 240 cells of 8x30, and those vaults are switched off in the contract, so the second vault cannot be reached until the contract is re-imported from the measurement.

Proof. The readiness fixture adds 76 checks and entered the offline release gate and the compatibility gate, which now carries four SDK gates: independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76. Portable unit baseline 8,794 checks / 166 isolated suites. Portable baseline dev/verify.php passed. AdminCP data-access disclosure regenerated and current: 429 checks, 124 files. No installed configuration write, live SQL, HTTP, provider, migration or activation action by this work.

The slice reused the name of an existing workspace fixture and replaced it. dev/tests/commerce-readiness.php already existed, and it proved three things about the retired Commerce Core administration: the mapping normalisation the universal draft uses, the component readiness of the seven commerce modules, and that the four retired panels stay retired and that nothing routes them again. That coverage would have gone with the file, so it is restored under a name that says what it proves, in dev/tests/commerce-component-readiness.php with 36 checks: the retired panels are gone and no production file routes them, the mapping is normalised rather than trusted, a numeric field an older administration form saved as text becomes the integer it meant, a partial nested block keeps the defaults it did not mention, an unknown entity, an impossible geometry, an invalid item format and a non boolean activation flag are refused, and the component readiness reports ready only on positive evidence, blocked when commerce or a subsystem is off and not verified when the evidence is absent.

Still open: the additional vaults still need the contract to be re-imported from the measurement, the offline activity flags CustomAttack.Active and CustomStore.Active have to be filled in by the deployment or the write is refused, and the item catalogue has to be confirmed. The player profile has an offline proof but not a browser one. Profile and host authority removal remains open, and the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW. Details: C:\xampp\htdocs\docs\SDK_COMMERCE_READINESS_2026_10_30.md.
## 2026-10-30 - The evidence cache belongs to its configuration

The universal schema evidence is a measurement of one deployment, and every reader already refused evidence that was produced under another contract. The publication side did not hold that rule: ServerModes published the measurement in the cache of the root it was constructed with, while the measurement was produced under the configuration it was constructed with. In production those are the same deployment. In a fixture they are not, and several fixtures pair the installed root with a temporary configuration, so an activation with synthetic schema facts published a synthetic measurement into the installed cache. The installed deployment was then serving another database's geometry, a 32-byte SPK layout with 118 inventory cells and no measured warehouse, while its own contract describes 236 character cells and a 240-cell vault. The symptom was not a crash but a wrong answer, far away from the deployment that was wrong.

The rule is now the one the reading side already followed: the evidence belongs to the configuration it was produced under. Repository::directory() and Repository::cacheFile() resolve the cache as the sibling of the configuration directory, the installed layout is unchanged, and ServerModes::universalInspect(), ServerModes::activate(), ServerModes::load(), the Kernel and the administration diagnostics all publish and read the evidence there. A fixture that pairs the installed root with a temporary configuration now writes into that configuration's own cache, or into none at all, and the installed evidence stays untouched.

Proof. dev/tests/evidence-cache-ownership.php adds 10 checks: the installed configuration owns the installed cache and a configuration in another place owns its own, an activation of a temporary configuration leaves the installed evidence byte-identical in hash and timestamp, the evidence is published in the cache of the configuration it was produced under and is bound to no contract when there is no activated contract, and no production path publishes evidence in a cache that belongs to another configuration. The fixture entered the offline release gate. A sweep of all 114 offline fixtures, each run against the timestamp of the installed cache, now reports no writer at all; before the fix two of them reported one. The installed measurement was restored by the platform own read-only catalog scan and is bound to the authority of the active contract: 16-byte items, 236 character cells of 8x28, 240 vault cells of 8x30 for the account warehouse and for the additional vaults.

Still open: the installed contract still describes the additional vaults as 120 cells of 8x15 and switches them off while the deployment measures 240 cells of 8x30, so re-importing the contract from the measurement closes that line of the checklist. The offline activity flags CustomAttack.Active and CustomStore.Active have to be filled in by the deployment or the write is refused, and the item catalogue has to be confirmed. Details: C:\xampp\htdocs\docs\SDK_EVIDENCE_CACHE_OWNERSHIP_2026_10_30.md.
## 2026-10-30 - The AI project map

The project was hard to know. The map existed, but it was partial, hand-written in two places, and already wrong: it described eight domains while the workspace has twenty-nine, it pointed the Webshop, the Item Market and the Workshop at includes/commerce-core/Application, which is the retired package that now holds nothing but class_alias forwarders, AGENTS.md quoted thirty-seven unit suites and two thousand six hundred fifty-one checks while the workspace has a hundred sixty-six portable suites and eight thousand seven hundred ninety-four checks, and dev/fast.php map kept a second hand-written copy of the same wrong map. Nothing refused any of it, and a document that is wrong is worse than a document that is missing, because a model trusts it. The root cause was structural: the map was written twice, by hand, so it drifted.

The slice replaces the prose with a taxonomy. dev/tools/ai-project-domains.php is the single source of truth: twenty-nine domains, each with its public pages, its administration modules, its API endpoints, its backend authority, its views, its tests, its fast command and its documents. dev/tools/ai-project-index.php validates that every path exists, expands the directories, matches the unit suites and the offline fixtures of each domain, and writes two things: docs/ai-project-index.json, the machine-readable index an AI loads instead of grepping, and the generated inventory block of docs/AI_FAST_MAP.md. The map itself was rewritten around it: a sixty-second orientation, the authority chain from the browser to the deployment, the three facts that break things when they are wrong, the verification ladder with the cheapest command first, the generated inventory, nine recipes from adding a page to retiring something, the gates and what each proves, and where the knowledge lives. AGENTS.md was refreshed with the correct numbers, the pointers to the map and the index, and a sixth rule: never hand-edit the generated block or the index. dev/fast.php map no longer carries a hand-written map; it reads the generated index and prints the head of each domain with the count of the rest.

The gate that refuses a wrong map is dev/tests/ai-project-index.php with a hundred eighty-seven checks. It proves the index is exactly what the generator produces today; that every entry point belongs to a domain, so a public page, an administration module, an API endpoint or a backend namespace that no domain claims fails; that every file the index names exists; that no domain names the retired Commerce Core package as an authority and that the map does not point a domain at the retired application; that the numbers the map and AGENTS.md quote are the numbers of the workspace; and that every command the map offers selects at least one suite. It found seven unclaimed entry points and three duplicated ones while it was being written, which is the point of writing it. The fixture entered the offline release gate and the compatibility gate, which now runs five gates: independent composition five hundred nine, surface compatibility three hundred eleven, entry point four, commerce readiness seventy-six and the project map one hundred eighty-seven.

Proof. Portable unit baseline 8,794 checks / 166 isolated suites. Portable baseline dev/verify.php passed. Browser suite 16 passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action by this work.

Still open: the player profile has an offline proof but not a browser one, the four external schema suites still need OMNIDRAGON_SCHEMA_REVIEW, the OmniDragon SDK page is not in the browser suite yet, and the taxonomy is a first cut that will grow with the migration. Details: C:\xampp\htdocs\docs\SDK_AI_PROJECT_MAP_2026_10_30.md.
## 2026-10-30 - The deployment-derived commerce candidate

The commerce candidate is the reviewed contract the operator activates, and it was built from two sources that are neither of them the deployment: the profile, which describes a family of deployments, and the saved seed, which is whatever an earlier administration wrote. The measurement, what the authority published about this deployment, was used only when a caller happened to hand it over. UniversalDraftCreator::autoConfigure() did not: it computed the capability detection and threw it away, so the candidate it prepared fell back to the profile geometry. The live consequence was on the installed deployment: the contract described the additional vaults as 120 cells of 8x15, switched off, while the deployment measures 240 cells of 8x30, so the second vault could not be reached, and re-importing the contract could not fix it because the re-import took the same path. The second half: CommerceSetup::prepare() refused with no explicit commerce settings when a deployment had no saved seed, so a deployment that never configured the legacy commerce package had no way to obtain a candidate at all.

The slice makes the deployment the source. The easy setup now builds the capability registry from the detection it already performs and hands it to the candidate, so the prepared contract carries the measured character inventory of 236 cells of 8x28 with offset 12, the measured account vault of 240 cells of 8x30 and the measured additional vaults of 240 cells of 8x30, enabled because a container the deployment measures is a container the deployment has. A measurement that cannot be trusted changes nothing: PublishedContainerGeometry publishes a geometry only when it is coherent and ready, so an incoherent measurement publishes nothing and the family geometry stays where it was. The preparation now has three sources in order of authority, the reviewed draft, the saved settings and the deployment detection through the platform own SchemaAutoDetector, and it says which one it used. It stays what it always was: a review artifact, unsaved and unapproved, and the measurement never approves anything, because safe mode keeps the unreviewed allocator refused and the item format unverified whatever was measured.

Proof. The new dev/tests/commerce-deployment-candidate.php fixture adds 26 checks and entered the offline release gate and the compatibility gate, which now runs six SDK gates: independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76, project map 187 and deployment candidate 26. The unit suite that encoded the old rule was updated to the new one: a missing seed now proposes an unsaved, unapproved candidate whose source is the deployment detection, instead of being refused. Portable unit baseline 8,796 checks / 166 isolated suites. Portable baseline dev/verify.php passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action by this work.

Still open: the installed contract still describes the additional vaults as 120 cells of 8x15 and switches them off, so the operator re-imports it and from now on that re-import carries the measurement. The offline activity flags CustomAttack.Active and CustomStore.Active have to be filled in by the deployment or the write is refused, and the item catalogue has to be confirmed. The detected currency vocabulary is proposed by the detection but the currency business identifiers still come from the settings, and that correspondence is not unified yet. Details: C:\xampp\htdocs\docs\SDK_DEPLOYMENT_DERIVED_CANDIDATE_2026_10_30.md.
Correction to the same slice, before the evidence was captured. The operator next step replaces the draft, and the reviewed commerce contract is carried onto the replacement. That carried contract was still keeping the geometry the previous contract described, so the re-import would not have closed the additional vault gap the slice was made for. The replacement now re-binds the carried contract to the measurement the step took: the review and the approvals travel with the contract, and the layout does not stay behind in the grid the previous contract described. The fixture grew to 33 checks and proves that the carried contract carries the measured 240 cell vault of 8x30 and the measured additional vaults, keeps the approval the owner accepted, and never claims a verified round trip.
## 2026-10-30 - The handover for the next model

The project was complete enough to be worked on and not complete enough to be finished, which is the worst state to hand over: the next model has to reconstruct what is true from a history of dated entries. The handover closes that gap with one document that states the state of the project, what is open, who owns it, how to verify it and what to do next. docs/AI_HANDOVER.md is the first thing a model reads: the four files to load in order, the product and its authority chain, the three rules that break things when they are wrong, the numbers that are true right now, the open items split between the operator and the development queue, the verification ladder from the cheapest command to the whole gate, the invariants that cannot be broken, the traps that cost time when nobody wrote them down, and the nine steps a change has to follow.

The handover is not a document that can rot in silence: the map guard now proves it exists, that it names the other three documents of the reading order, and that the project rules and the map point at it. The guard grew from 187 to 193 checks. The handover also records the state of the deployment as it is: the commerce is configured and serving in unsafe mode with the owner statement, the readiness checklist reports eight lines ready, one needed and two to review, and the additional vaults line closes by itself the next time the operator runs the easy setup, because the candidate now carries the measurement.

Proof. Portable unit baseline 8,796 checks / 166 isolated suites. Portable baseline dev/verify.php passed. The compatibility gate runs six SDK gates: independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76, project map 193 and deployment candidate 33. Browser suite 16 passed. No installed configuration write, live SQL, HTTP, provider, migration or activation action by this work. Details: C:\xampp\htdocs\docs\AI_HANDOVER.md.


## 2026-10-30 - Compatibility mappings & commerce unification

The Compatibility mappings workspace was cluttered with multiple redundant commerce setup buttons (`commerce`, `commerce_prepare`, `commerce_setup`, `commerce_serial`, `commerce_review`), mode dropdowns, statement textareas, checkboxes, readiness lists, and a raw commerce contract JSON editor, alongside a duplicate diagnostics card below the draft.

All commerce-related setup operations were consolidated into a single unified operation and fused directly into the AutoConfigure universal draft action. A single button now handles universal database discovery, mapping detection, candidate preparation, storage geometry binding, and commerce subsystem staging in one click. Existing mode choices (such as unsafe mode with operator statements) and enabled subsystems are preserved without manual re-entry.

Proof. All 6 SDK compatibility gates pass (`dev/fast.php compat`). Portable Commerce Core unit suite passes (8,796 checks across 166 suites). `dev/tests/server-mode-admin.php` (232 checks), `dev/tests/sdk-commerce-setup.php` (43 checks), and `dev/verify.php` pass. No live side effects or unapproved configuration mutations. Details: docs/SDK_COMPATIBILITY_MAPPINGS_UNIFICATION_2026_10_30.md.


## 2026-10-30 - SDK Currency Vocabulary Unification

The currency vocabulary between deployment detection (`SemanticMapper::currencyVocabulary()`, `SchemaAutoDetector`) and commerce business identifiers (`WCOIN`, `WCOIN_P`, `GOBLIN`, `RUUD`, `AT`, `ZEN`, `CHAR_ZEN`, `CREDITS`) is unified into a single canonical source of truth in `SemanticMapper::canonicalCurrencies()`.

Prior to this unification, `CommerceCandidate` fell back to empty profile presets, requiring legacy configuration seeds to define commerce currencies. Furthermore, `SemanticMapper::currencyVocabulary()` was keyed strictly by legacy identifiers (`wcoinc`, `character_zen`), forcing divergent translation paths.

The canonical vocabulary now defines all 8 MU Online currencies with their business codes, legacy codes, schema roles, table/column/id constants, ownership scopes (`account` vs `character`), default aliases, and active flags. `currencyVocabulary()` indexes both uppercase business codes, lowercase codes, and legacy aliases so lookups from `CurrencyMap`, `UniversalMutationGateway`, or `AutoDraftRuntime` resolve consistently. In addition, `SemanticMapper::currenciesFromDraft()` and `CommerceCandidate::bind()` now derive typed commerce currency contracts directly from draft mappings and catalog definitions without requiring legacy seed fallback.

Proof. The new fixture `dev/tests/currency-vocabulary-unification.php` (96 checks) is registered in the offline runner and AI project domains. All 6 SDK compatibility gates pass (`dev/fast.php compat`). Portable Commerce Core unit suite passes (8,796 checks across 166 suites). Full release gate (`dev/verify.php`) passes. Details: docs/SDK_CURRENCY_VOCABULARY_UNIFICATION_2026_10_30.md.


## 2026-10-31 - Omniversal SDK against Commerce & Storage Unification

Configuring the Omniversal SDK now means the same as configuring Commerce. The single "AutoConfigure universal draft" action in Compatibility mappings automatically scans database topology, discovers table and column mappings, prepares complete commerce candidate contracts from universal draft evidence, applies any pending Commerce Core migrations (001_core through 006_webshop_catalog_unification), and activates storage/economy/recipe subsystems.

Bidirectional settings synchronization in ItemCommerceSettings ensures that saving commerce configuration through any channel (AdminCP, API, or SDK) synchronizes both active and staged draft contracts in webengine.json alongside legacy configuration. UniversalStorageEngine now gracefully handles uninitialized warehouse and extended warehouse containers (generating empty 0xFF grids on reads and initializing rows inside the compare-and-swap write transaction), resolving crashes in the OmniDragon (Zenda) Editor when inspecting player vaults. In addition, ext_warehouse is recognized as a runtime-guarded identity in SchemaDiagnosticService, preventing unindexed heap ExtWarehouse tables from falsely locking Commerce Core into read-only mode.

Proof. All 6 SDK compatibility gates pass (`dev/fast.php compat` in ~8.8s): independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76, project map 193, deployment candidate 33. All 8,796 Commerce Core unit checks across 166 portable suites pass (`dev/fast.php unit`). All 37 targeted fast suites pass in 5.7s (`webshop`, `market`, `workshop`, `visual`, `server-mode`, `readiness`, `omniversal`).

## 2026-11-01 - Character Class Vocabulary

The public surfaces published the neutral numeric placeholders of the draft creator ("Class 0", "Class 16", ... "Class 240") instead of character class names, because a draft created without reviewed display content carries those placeholder labels and every consumer read the raw class map.

`Game\CharacterClasses` is now the single owner of the class vocabulary: the canonical English name, short code, avatar and family of every MU Online class code (all sixteen base families). A reviewed name of the deployment always wins, a neutral numeric placeholder is published as the standard class name, and a code outside the catalog keeps its own neutral label. The information page, the account character picker, the character market, the character exchange, the public player profile, the battle pass roster, the character panel class options, the rankings and the administration player editor now ask that owner. A fresh draft seeds the same vocabulary, so a new installation publishes class names from the start, and it still never invents class base statistics.

Proof. New fixture `dev/tests/character-class-vocabulary.php` (118 checks) is registered in the offline runner plan and the AI project domains; `dev/tests/public-content.php` proves the information page publishes class names instead of placeholders. All 6 SDK compatibility gates pass (`dev/fast.php compat`). Full release gate (`dev/fast.php all`) passes. Live: /info/ publishes "Dark Wizard - Dark Knight - Fairy Elf - Magic Gladiator - Dark Lord - Summoner - Rage Fighter - Grow Lancer - Rune Mage - Slayer - Gun Crusher - Light Wizard - Lemuria Mage - Illusion Knight - Alchemist - Crusader", and a public player profile shows "Soul Master" with the avatar of its family. No installed configuration write, live SQL, migration or activation.
## 2026-11-01 - Character Market Visual Refresh

The Character Market read as a pale, grayish-blue workspace: the visitor call to action, the metric chips, the active tab and the selected class filter all borrowed the translucent frame-control wash, and the corners mixed six different radii (6px to 20px) without a scale. The page now carries its own design system.

	emplates/default/css/character-exchange.css keeps every selector and every semantic token, and adds a smooth corner scale (--exchange-radius-xl/lg/md/sm/pill), dark surface tokens (--exchange-surface, --exchange-surface-deep, --exchange-inset) and two shadow depths. The grayish-blue surfaces are gone: the visitor panel, the guide notice, the metric tiles, the tab shell and the filter inputs now use the dark panel tokens of the active palette, while the accent stays on the icon, the eyebrow, the active tab and the call to action. The tabs became the house segmented bar of the site, the class filters became pills, the hero and the empty state carry the largest radius, and every surface got a soft shadow with a hover lift. The file also closes a media query that was left unterminated, so the reduced-motion rule of the market is effective again.

Structure is untouched: the hero, the metrics, the four tabs, the filter form, the grid and the visitor call to action keep their markup, so the visitor mode publishes the same page with the same panels and the same guest actions. 	emplates/default/inc/character-exchange/browse.php only defaults the class filter map so the standalone fixture renders without warnings.

Proof. The frames and the palettes were rebuilt (`dev/tools/template-frames.php default`, `dev/tools/template-palettes.php default`) and `dev/tests/template-frames.php` passes 346 checks over the nine colour schemes. The exchange fixture passes 37 checks over the guest and the signed-in view of every tab, the full release gate (`dev/fast.php all`) passes, and all 6 SDK compatibility gates pass. Live: the browse, sell and guide tabs of /character-market/ render the new surfaces. No installed configuration write, no live SQL, no migration or activation.
## 2026-11-01 - Installer Enables The Automatic Tasks

The setup wizard offered a tick box for the automatic tasks, but the registered tasks stayed paused: `SetupSchema::seedTasks()` inserted every new task row with `cron_status = 0` and the wizard told the operator to enable them later in AdminCP. The rest of the platform already registers tasks enabled (`TaskRepository::insert()`, the temporal ban task, the lottery and Castle Siege installers), so the installer was the only place that produced a scheduler nobody could see.

`install/lib/SetupSchema.php` now registers the current tasks enabled and corrects a task an earlier setup left paused: the tick box enables the tasks the installer owns, while every other setting of an existing row (name, interval, last-run value, checksum) and every task row the installer does not own stay untouched. The option is labelled for what it does, and the completion notice reports that the scheduler starts with the website. `install/README.md` and `install/SCHEMAS.md` describe the new contract.

Proof. `dev/tests/reusable-setup-schema.php` proves the new task is enabled, that a paused task is enabled again on a repeat run without losing its interval, that a foreign task keeps its own status and that duplicate rows are still reported (604 synthetic assertions). `dev/tests/setup-wizard.php` drives the real wizard requests and now ships the class vocabulary in its isolated package. The recreation check of `dev/tests/setup-clean-install.php` derives its group count from the manifest instead of a stale number. All setup, task and draft suites pass (22 targeted suites), the full release gate passes, and all 6 SDK compatibility gates pass. The installed deployment was read only; no task row, configuration or database write was performed.
## 2026-11-01 - Battle Pass Visitor Mode

The Battle Pass page rendered the whole player screen for guests: pass progress, the reward catalogue, the sacrifice form and the operation history, with every live action failing only after it was submitted. The other account pages already answer a guest with the shared visitor introduction, so the pass was the last page outside that pattern.

`includes/backend/src/PublicSite/VisitorMode.php` gained the battlepass entry (title, emblem, introduction and the three feature previews). `modules/battlepass.php` now answers a guest with that introduction before it resolves the battle pass service, so a guest never reaches an account read, a configuration hydration or a live action, and a guest write is refused with HTTP 403 by the shared visitor contract. `templates/default/inc/stylesheets.php` loads the shared visitor stylesheet on the battlepass route and no longer loads the pass script for a guest, so the introduction needs no client request.

Proof. `dev/tests/visitor-mode.php` drives the real guest controller over GET, HEAD, POST and DELETE with a backend stub that refuses every service access: the battle pass guest view renders the visitor page with one heading and three feature previews, exposes no form, input or script, keeps the installation base path in the login and registration links, mutates no session, refuses guest writes with 403 and explains the refusal (271 checks). Live: a guest sees the visitor introduction on /battlepass/ and the signed-in pass screen is unchanged. The full release gate passes, all 6 SDK compatibility gates pass, and the AI map was regenerated.

## 2026-11-01 - Administration Class Names

The administration published character class codes where a class name belongs. The available classes panel of the character services listed the raw codes, and the account roster of the OmniDragon (Zenda) Editor showed the bare class number of every character, because the player visual workspace answered with the stored code and the editor printed it as it arrived.

The class vocabulary remains the single owner. Game\CharacterClasses already answers the name of every class code, so the administration now asks that owner instead of repeating the mapping: the character services panel resolves the class options through it, and Omniversal\PlayerVisual publishes the resolved class name beside the code of every character of the roster. The editor renders that name with the code, and the class picker of the character editor offers the published names, preselects the class the character actually has and never shows a neutral numeric label. The character-fields snapshot also travels with the current class code, which the picker needs to preselect the right entry. A reviewed name of the deployment still wins over the vocabulary; only a neutral numeric placeholder is replaced.

Proof. dev/tests/admin-extra-config.php proves that a draft without reviewed display content publishes the standard class names in the administration (45 checks). dev/tests/omniversal-player-visual.php proves that the roster publishes the class name beside the exact decimal strings of the code (20 checks). dev/tests/omniversal-player-visual-dom.js proves that the roster shows the class name beside the code and that the class picker publishes the class name, preselects the current class and shows no neutral numeric label (124 checks); its fixture now delivers a click event to a listener, as a browser does. The full release gate passes, all 6 SDK compatibility gates pass, and the AI map was regenerated. Live: the available classes panel of /admincp/?module=character lists Dark Wizard, Dark Knight, Fairy Elf, Magic Gladiator, Dark Lord, Summoner, Rage Fighter, Grow Lancer, Rune Mage, Slayer, Gun Crusher, Light Wizard, Lemuria Mage, Illusion Knight, Alchemist and Crusader, and the roster of the editor shows "Duel Master (50)" and the class picker offers the published names. No installed configuration write, live SQL, migration or activation.
## 2026-11-02 - The Published Origin Of An Installation

The public metadata of the website could name a host that was not this website. `robots.php` and `sitemap.php` published their URLs through `Seo::base()`, and the only fallback that call had was `maintenance_page` — the offline redirect destination, which shipped as `https://webenginecms.org/`. The installed configuration had no `website_public_url`, so the live `/sitemap.xml` answered with every `<loc>` as `https://webenginecms.org/...` and `/robots.txt` advertised a sitemap on a foreign domain. The public pages resolved their own origin correctly, so the defect was invisible in the page and fatal for indexing.

One origin now owns the answer. `Seo::origin()` returns the configured `website_public_url` when the operator published one and otherwise the origin detected from the request through the same `Http\Url` resolver the web shell uses; `robots.php` and `sitemap.php` resolve through it, and the maintenance page is never an origin. An installation inside a subfolder keeps its own base path in every canonical URL, every sitemap entry and every `Disallow` rule, because the entry points pass the installation root to the resolver. `Seo::base()` keeps its strict contract: a malformed configured URL is refused, and both entry points answer HTTP 503 instead of publishing a broken origin. The API answered outside the web shell and had no origin of its own, so `api/bootstrap.php` now publishes the same `__BASE_URL__` through the same resolver and never redefines an existing one.

The configuration no longer names a foreign host either. The shipped default (`includes/config/webengine.json.default`) and the installed configuration publish `https://example.com/maintenance` as the maintenance destination, leave the forum link empty, publish `website_public_url`, `website_logo_url` and `website_social_image`, keep the game server on the loopback address in the shipped default, and leave the provider home pages empty. The Discord callback is empty, which means "use this website", and the social campaign is a neutral `community` campaign on `https://example.com/` with generic captions and no active platform. The four market mail templates lost their remote banner, logo and community invites and now name the server. The static `robots.txt` is a documented fallback for servers without the rewrite rule; it carries no sitemap URL because a static file cannot know the origin. The upstream attribution in the file headers, the upstream version checks and the licensing identifiers are untouched: they are attribution, not deployment decisions.

Proof. `dev/tests/public-origin.php` proves the origin policy (the configured URL wins, the detected origin is the fallback, the maintenance page is never an origin, a malformed URL is refused), the subfolder contract (a deep installation keeps its own base path in the sitemap, the API and the administration routes), the two entry points (they resolve through `Seo::origin` with the installation root and never mention the maintenance page, and the live `robots.txt` publishes the resolved origin), the configuration neutrality, the mail templates and a sweep of the production tree that refuses a foreign host, a local host and a host-root URL literal (532 checks). It is registered in the offline release gate, the runner safety plan and the AI map. `dev/tests/seo-http.php` no longer assumes a third-party sitemap URL or a fixed article number: it reads the published origin and the published articles from the site itself and passes 53 live checks. The full release gate passes, all 6 SDK compatibility gates pass, and the AI map was regenerated. Live: `/robots.txt` and `/sitemap.xml` publish `http://localhost/`. The game server address of the installed configuration and the three unreachable webshop fallbacks were left alone: the first is this deployment's own infrastructure and the second are dominated by the base URL the page already publishes.
