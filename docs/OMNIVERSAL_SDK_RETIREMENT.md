# Omniversal SDK exclusive-ownership migration

## Binding destination — 2026-10-29

OmniDragon is the parent platform. Omniversal SDK is its sole SDK authority for
data, mapping, relationships, codecs and persistence. No Legacy, Commerce Core or
Player Editor SDK may remain an independent data/persistence authority. Domain
rules, channel authorization, rendering and transaction coordination still have
their distinct responsibilities; this is not a mandate for one giant SDK class.

## Implemented foundation

### Item-commerce executable composition — 2026-10-30

Kernel now registers SDK ItemCommerceRuntime, exposed through itemCommerce().
Bootstrap has explicit operation delegates, no domain/application builders;
commerce.core aliases the same SDK runtime. Player webshop/market/workshop and
CommerceModule API consumers use SDK; editor PlayerStorage footprint/catalog and
PlayerVisual resolution use SDK too. Typed vault operations preserve shared
multi-vault behavior; replaceable application entries retain page/API identity.
Existing transaction/offline/CAS/serial/codec/packing/idempotency rules are reused,
not rewritten or bypassed. This is composition ownership replacement, not namespace
renaming or a claim that retained package mechanisms have been eliminated.

Portable verify: 7,672 checks/144 suites plus selected offline fixtures and 18 UI
contracts; targeted 1,227 checks/eight suites, editor storage/visual and player
request/error fixtures pass; 20 lints pass. External catalogs/browser/SQL/deployment
remain open. Evidence: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-commerce-runtime`.
Remaining historical service consumers are recorded in remaining-callers.txt:
admin commerce workspace/context, PublicArmory, CompatibilityDashboard, HTML/API
legacy imports and character market. Alias callers already receive SDK execution,
but explicit migration and shared domain/settings/API/persistence/registry ownership
still block complete Ex-CommerceCore retirement and standalone independence.

### Unsaved commerce candidate bridge — 2026-10-30

`prepareCommerce()` is SDK-owned and does not resolve Bootstrap. Explicit draft
settings, owning-session saved settings, or an explicit file seed provide migration
input; missing/incomplete seeds and failed SQL reads refuse rather than inheriting
profile defaults. Shared identifiers and named storage come from the universal
draft. Review JSON is unsaved and revision-bound; mutation switches, format proof
and unsafe serial override are cleared. No new trusted allocator is invented.
81 gateway/36 administration checks cover translation, storage roles, approval
clearing, stale/missing seed refusal, unchanged active/staged configuration and
protected UI dispatch/escaping. Portable verify: 7,660 checks/143 unit suites,
selected offline fixtures and 18 contracts pass. External catalogs/browser/SQL/
deployment remain open. Evidence:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-candidate`.

Remaining caller inventory (not retired): Bootstrap autoDetector/autoDetect and
autoConfigure; Workspace easy_setup/detect/import/fallbackAutoDetect;
EasySetup::run; admincp/inc/autodraft.php legacy commerce import; SystemModule
POST /admin/autodraft/commerce import; SDK stageLegacy compatibility helper and
trusted source registry. UniversalDraftCreator is the actual universal discovery
creator; no Discovery/AutoConfigurator.php exists here. Fresh profile-free commerce
creation without an explicit persisted seed still requires a reviewed contract.

### Setup / diagnostics / serial controls — 2026-10-30 continuation

Native Server Mode exclusively consumes typed SDK setup operations for both legacy
and draft installations. SDK CommerceSetup directly composes SDK-owned catalog and
serial diagnostics; it does not resolve Commerce Core Bootstrap. Explicit inspection
uses revision and owning-session boundaries; GET snapshot remains connection-free.
One-click setup checks and stages an existing complete reviewed candidate disabled;
serial action prepares hash/trusted-match evidence without executing an allocator.
Active authority, format evidence and source trust are not automatically changed.

Retired executable hazards: Workspace's source-registry writer and generic native
procedure/table DDL installer. Their public methods now refuse; warning controls
and generic manual SQL script were removed. This is an intentional safety correction,
not parity for unsafe auto-approval. Reviewed deployment migration remains separate.
Legacy EasySetup and Bootstrap setup/diagnostic entry points, optional imports,
historical view files and trusted source registry remain active dependencies; the
consumer replacement does not prove complete package retirement or independence.
Discovery-to-commerce generation and remaining callers require the next review.

66 gateway, 29 administration, 98 setup, 54 warnings, 228 Server Mode and 162
mechanism checks plus ten lints pass. Portable verify: 7,645 unit checks/143 suites,
selected offline fixtures, 18 contracts. Four external catalogs NOT RUN; browser,
SQL and deployment acceptance open. Explicit fixture logs and scoped snapshots:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-sdk-deployment-serial`.

### SDK commerce setup recovery — 2026-10-30

Draft-authority Setup now consumes typed `ServerModesInterface::commerceSetup()`
and `stageCommerce()` over SDK-owned CommerceSetup. Configuration-only readiness
does not construct Commerce Core, a wallet or a SQL session; active/staged status
is explicit and does not imply write readiness. Reviewed JSON stages only after
existing shared mapping/connection/format validation, with revision checking and
owner/elevation/CSRF boundaries. Runtime no-commerce failure remains intact.
Native Server Mode exposes recovery without opening legacy migration tools.
48 gateway checks, 12 administration checks, 228 Server Mode checks, 162 mechanism
checks and nine lints pass. Portable verify passes; four external-catalog suites
NOT RUN and browser/SQL/deployment acceptance remain open. New administration
fixture is explicit, not selected by portable verify. Snapshots/evidence:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-setup`.
Legacy non-draft setup and optional legacy import paths remain, as do shared
Commerce Core implementation dependencies; no full retirement claim is made.

### Character-market administration currency consumer — 2026-10-30 continuation

`C:\xampp\htdocs\admincp\inc\player-services.php` now invokes existing SDK
commerce `choices()` and `currency()` operations. Its independent wallet construction
and silent Connection-class fallback were removed. Role/CSRF checks run before
SDK resolution; unavailable composition refuses safely without a legacy reader.
Account-only selection, schema/type inspection and combined character/market
JSON/XML staging/rollback are preserved. The shared wallet implementation and
settings writer are not retired; only this consumer's direct wallet coupling is.

174 gift/market checks (nine new), 44 extra configuration checks, 55 directory
checks and four PHP lints pass. Typed fixture composition remains synthetic.
New cases prove no SDK resolution for rejected role/CSRF/GET, safe missing gateway
errors, mapping inspection refusal and unchanged combined configurations.
Evidence archive:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-character-market-selector`.
Portable log reports 7,615 unit checks across 143 suites, selected offline fixtures
and 18 UI-kit contracts passed, with empty stderr; four external-catalog suites NOT
RUN. Final guard deduplication has targeted UI/configuration/directory/lint reruns.
Next inspect Community Rewards' two direct constructions, preserving connection
roles, account-only choices and legacy reward references. Full exclusivity,
standalone runtime and approved browser/SQL/deployment acceptance remain open.
No live configuration, data, HTTP, activation or provider actions were performed.

### Overview page duplicate probe retirement — 2026-10-30 continuation

`C:\xampp\htdocs\admincp\modules\home.php` no longer constructs CreditCurrencies,
resolves global compatibility capabilities, quotes guessed mapping constants or
issues its own schema probes. The existing SDK counts/directory contracts own all
operational persistence and evidence; OmniDragon retains role-guarded orchestration
and escaped presentation. Directory VIP/order metadata governs even when row reads
are unavailable. Shared MappedOverviewReads probes remain active, not retired.

198 offline UI checks (nine new), 330 Overview contract checks and two PHP lints pass.
The new tests forbid direct persistence dependencies, render without page database
globals and prove denied roles resolve neither SDK nor SQL. Corrected the old test
assertion that relied on a duplicate probe using global game-database settings rather
than the SDK's account role. No SDK SQL or domain/write policy was changed.
Inspection snapshots/manifest and verification output are under
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-overview-probes`.
Completed portable log: 7,615 checks across 143 unit suites, selected offline
PHP/Node fixtures and 18 UI-kit contracts passed; stderr empty. Four external-catalog
suites are NOT RUN; browser, SQL Server and deployment acceptance remain open.
Community Rewards and character-services/market settings still construct wallets;
their filtering, legacy references, validation and guards need separate migration.
Environment globals, shared wallet implementations, host independence and complete
SDK/interface exclusivity remain open. No live actions were performed.

### Currency usage consumer consolidation — 2026-10-30 continuation

`C:\xampp\htdocs\admincp\modules\creditsconfigs.php` now obtains usage evidence
through the existing SDK `commerce()->usage()` contract, not direct wallet construction.
Kernel composes a fresh account-origin usage reader; qualified website definitions,
labels and reference protection remain owned by the shared CreditCurrencies engine.
Its optional configuration reader removes global backend resolution for this SDK
path and the definition-change guard. Legacy callers retain their existing default.
No new gateway, SQL engine, route or permission was introduced. Definition changes
still check obligations on their own website transaction before mutation.

17 new unit checks prove configuration ownership, account/website routing, fresh
readers, saved purchase evidence, refusal on read/contract/configuration failures,
and definition lock/rollback. Combined currency checks: 88; mechanism checks: 162;
five explicit PHP lints pass. Portable verifier log ends in success: 7,615 checks
across 143 unit suites, selected offline fixtures and 18 UI-kit contracts. Shell
reported terminal closure, so no clean enclosing process exit is claimed. Four
external-catalog suites are NOT RUN. Browser, SQL Server and deployment remain open.

Snapshots/manifest/log:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-currency-usage`.
The displaced page construction is removed, not the shared wallet. Remaining direct
wallet/catalog callers, legacy/global/profile mapping dependencies, SDK exclusivity
and full interface replacement require further work. No installed HTTP, SQL,
configuration, credentials, activation or provider actions were performed.

### Shared VIP mapping settings authority — 2026-10-29 continuation

Typed `vipSettings()` now owns the effective mapping snapshot, save-time column/type
SQL and revision-checked `vip.json` replacement formerly in the VIP admin page.
Implementation: `C:\xampp\htdocs\includes\backend\src\Omniversal\VipSettings.php`.
Kernel/service/snapshot resolution remains connection-free; replacement inspects
the selected game/account role with parameterized schema/table values. Existing
VipConfiguration validation, default/store/saved precedence, integer/date/owner
type rules and effective-mapping SHA-256 form token are retained. Revision comparison
runs within Repository's configuration lock. No memberships or balances are moved.

The administration page no longer owns schema SQL or direct mapping persistence;
OmniDragon retains explicit role guard, CSRF, complete form normalization, escaped
rendering and post-save audit. Mapping/revision display comes from one SDK snapshot.
Save-before-audit behavior is preserved: audit failure reports error but does NOT
roll back an already saved mapping. SDK schema read failures now expose safe text;
malformed results refuse. Fresh snapshots/legacy-store settings are reloaded instead
of trusting stale repository caches. VipConfiguration remains shared active mapping
behavior, not a competing writer to delete. Other VIP runtime consumers are unchanged.

Captured exit 0: 42 VIP gateway, 106 administration, 36 schema, 71 definition,
130 player gateway, 80 currency, 268 editor, 52 balances, 428 hub and 119 portable
SDK checks; ten PHP syntax checks. `dev/verify.php` passes 7,539 unit checks/142
isolated suites, selected offline PHP/Node fixtures and 18 UI-kit contracts.
The live SQL VIP fixture was adapted/linted, NOT run. Four external-catalog suites,
browser (not rerun), authorized SQL and deployment acceptance remain open.

Five pre-change inspection snapshots, manifest, captured output/exit codes and
refreshed static inventory:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-vip-settings`.
Only the page's schema/write implementation is displaced; whole active files and
shared mapping rules are not retired. No runtime loads the archive. No live HTTP,
SQL, installed configuration, credentials or provider actions. Workspace has no Git
repository. Next inspect currency usage/obligation persistence and its callers;
Commerce wallets, legacy reads, host/global/profile dependencies remain active.
Full SDK exclusivity, administration replacement and host independence remain partial.

### Administration schema-catalog authority — 2026-10-29 continuation

OmniDragon is the parent platform; typed Omniversal `schemaCatalog()->tables()`
now owns table/column discovery previously embedded in the admin helper.
Canonical SQL is in
`C:\xampp\htdocs\includes\backend\src\Omniversal\SchemaCatalog.php`.
Kernel composition and gateway resolution are connection-free; an explicit supported
game/account role opens its configured connection only when queried. User tables,
schema/table/column ordering, dbo shorthand and non-dbo qualification remain.
Actual unusual identifier strings are retained as data, not interpolated into SQL.
SDK empty discovery returns `[]`; invalid results/driver errors throw safe text.
The SDK does not invent schema, activate drafts, cache discovery or grant permission.

`admincp_database_catalog()` delegates metadata reads to this contract. Its existing
fallback menu choices remain administration-owned hints on empty/failed discovery,
not metadata or readiness proof. Both callers, currency and VIP configuration,
consume the helper; VIP now explicitly denies unauthorized roles before catalog
resolution. VIP save-time column/type SQL and configuration persistence remain
active and unchanged. The live SQL VIP fixture's composition was updated and linted,
but that suite was NOT executed: it creates databases and needs explicit authorization.

Captured exit 0: 36 schema gateway, 99 administration, 71 definition, 130 player
gateway, 80 currency, 268 editor, 52 balances, 428 hub and 118 portable SDK checks;
11 PHP syntax checks. `dev/verify.php` passes 7,496 unit checks/141 isolated suites,
selected offline PHP/Node fixtures and 18 UI-kit contracts. Four external-catalog
suites remain explicitly NOT RUN; browser (not rerun), authorized SQL and deployment
acceptance remain open. No live endpoints/SQL/configuration/providers were touched.

Five pre-change inspection snapshots, manifest, captured output/exit codes and
refreshed static candidate inventory are under
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-schema-catalog`.
Only the admin helper's SQL ownership was displaced; whole active files are not
retired and application code never loads the archive. Static candidates are not an
exhaustive caller graph. Next coherent candidates: currency usage/obligation
dependencies or VIP mapping inspection/persistence. Commerce policy, wallets,
legacy reads and host/global/profile dependencies remain active; SDK exclusivity
and host independence remain incomplete. Workspace has no Git repository.

### Currency definition writer consolidation — 2026-10-29 continuation

OmniDragon is the parent platform; Omniversal remains its sole SDK authority.
Typed `currencyDefinitions()` now owns create/update/delete definition SQL in
`C:\xampp\htdocs\includes\backend\src\Omniversal\CurrencyDefinitions.php`.
Kernel composes it lazily on the configured website-role connection. Update/delete
run the existing Commerce obligation checker on that same transaction/session,
using a fresh policy instance and captured routing settings. Definition locks,
saved reward/purchase protection, title-only edits, transaction ownership and
rollback remain. Create retains its single-statement, non-transactional contract.
The canonical writer validates identifiers, owner type, database, title and flags;
query failures return safe text. Tightening: terminal-newline titles are rejected
rather than inheriting the old regex's final-newline acceptance.

The currencies page uses typed SDK directory reads and writes; explicit AdminPolicy
denial precedes SDK resolution, and CSRF/confirmation/target/choice validation
precedes writer resolution. It retains rendering and usage warnings. Legacy
CreditSystem `saveConfig`, `editConfig`, `deleteConfig` now delegate inward;
their duplicate definition SQL was removed after six pre-change source snapshots.
The class is NOT retired: wallet and legacy reads remain active. No new route,
permission grant, independent registry or cosmetic CreditSystem wrapper was added.

Captured exit-0 evidence: 71 definition gateway checks, 94 real administration/
legacy-delegate configuration checks, 130 player gateways, 80 currency, 268 editor,
52 balances, 428 hub, 117 portable SDK checks and ten PHP syntax checks.
`dev/verify.php` passes 7,459 unit checks/140 isolated suites, selected offline
PHP/Node fixtures and 18 UI-kit contracts. Four external-catalog suites remain
explicitly NOT RUN. Browser was not rerun; authorized SQL and deployment remain open.
Logs, six inspection-only pre-change snapshots, SHA-256 manifest and refreshed
static candidate inventory are retained at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-definitions`.
Snapshot files are never runtime dependencies; entire active files are not retired.

Remaining: Commerce obligation/usage implementation still uses backend configuration
and legacy/native mapping helpers; the page still directly constructs its usage
reader, and schema-catalog SQL remains in the admin helper. Legacy currency reads,
wallets and broader Commerce persistence remain active. Next inspect a coherent
usage/catalog boundary and all callers before consolidation. SDK exclusivity and
host independence are NOT complete. No live HTTP/SQL, installed configuration,
credentials or providers were changed. Workspace still has no Git repository.

### Shared administration currency selectors — 2026-10-29 continuation

`C:\xampp\htdocs\admincp\inc\module-config.php` now reads currency choices and
validates submitted configuration IDs through the existing typed
`omniversalSdk()->playerCurrencyDirectory()->configurations()` contract.
`C:\xampp\htdocs\admincp\inc\player-services.php` uses the same reader for cost
and reward validation. Six legacy mconfig forms no longer construct unused
CreditSystem instances. No second gateway, SQL implementation or permission was added.
Saved missing IDs, explicit zero/no-currency, escaped labels and exact submitted
targets remain unchanged. Directory failure refuses even a saved-ID validation;
it cannot masquerade as a successful empty result. Character POST token/role
checks still precede validation; rendering remains subject to existing dispatch guards.

Captured outputs and exit codes are retained under
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-selectors`.
Nine pre-change source snapshots have SHA-256 manifests. All are inspection-only,
not retirement claims; CreditSystem itself is unchanged and active. Refreshed
candidate inventory is static, not an exhaustive caller graph.

Verified exit 0: 130 combined player-gateway checks (56 directory), 77 admin
configuration, 44 extra configuration, 25 skill-tree settings, 165 gift/market UI,
179 module workspace, 80 atomic currency, 268 player editor, 52 balances,
428 hub and 116 portable SDK checks. All 15 changed/new PHP files pass syntax.
`dev/verify.php` passes 7,387 unit checks across 139 isolated suites, selected
offline PHP/Node fixtures and 18 UI-kit contracts. Four external-catalog suites
remain explicitly NOT RUN; browser, authorized SQL and deployment acceptance
remain open. No live HTTP, SQL, installed configuration or provider actions.

Remaining administrative legacy construction is in
`C:\xampp\htdocs\admincp\modules\creditsconfigs.php`: definition reads/writes
and schema catalog selection. Its writer retains pending-Commerce-obligation
checks inside edit/delete transactions. Migrate that coherent boundary separately,
not by wrapping CreditSystem or removing its active guards. Commerce wallet,
public/legacy consumers and host/global/profile dependencies remain active debt.
Git status was unavailable: this workspace has no Git repository. Scoped source
snapshots, offline verification and hashes are the change evidence for this step.

### Administration currency directory — 2026-10-29 continuation

`OmniversalSdk::playerCurrencyDirectory()` publishes the typed private
`PlayerCurrencyDirectoryInterface` for all configured currency rows and recent
transaction history. Canonical SQL lives at
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerCurrencyDirectory.php`.
The balances page consumes `configurations()` and `recentTransactions(50)` rather
than constructing `CreditSystem`; this avoids its unrelated legacy account/game
dependencies. Kernel lazily supplies the website-role connection and published
table names. Single/two/three database routing is delegated to ConnectionProvider.

Configuration rows remain ordered by config ID ascending without display filtering;
all fields and extension columns remain intact. History remains newest log ID first,
with a validated 1–50 limit. Strict database failures/invalid results are refused,
not turned into empty data. This intentionally strengthens legacy read-failure
semantics; genuine empty results return `[]`. Administration retains configuration
selection validation, escaped output, roles, CSRF, confirmation, audit and mutations
through the existing typed adjustment gateway. No new HTTP route or permission.

Source-only snapshots and SHA-256 manifest are at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-directory`.
All three snapshot hashes match. **The CreditSystem snapshot is inspection-only:
that class remains active and unchanged for other callers, not retired.** The
pre-change consumer/Kernel are likewise historical snapshots, not entirely retired
files. Refreshed inventory has 161 static candidate files with independently
verified hashes, not 161 SDKs or an exhaustive caller graph.

Visible passing evidence, exit 0: 47 directory/gateway checks, 52 administrative
balance-form checks, 428 hub checks (including denied private reader resolution),
80 atomic currency checks and 57 setup references. Combined player gateways pass
121 checks across five suites; portable SDK selection passes 116 checks. Full
portable baseline/18 contracts and all nine affected PHP syntax checks pass.
Portable verification output is retained beside inspection snapshots. Four
external-catalog suites, approved SQL/deployment and browser acceptance remain
outstanding; no browser rerun here. No installed HTTP/SQL/configuration, live data,
credentials or providers changed.

Remaining: legacy CreditSystem callers/writers, Commerce wallet/application
persistence, duplicated configuration-read implementations outside this consumer
and residual global/profile/draft dependencies. This is a bounded administrative
consumer migration, not SDK-wide exclusive persistence or host independence.

### Player editor operation ownership — 2026-10-29 continuation

`OmniversalSdk::playerEditor()` now publishes `PlayerEditorInterface`: schema-aware
account/character reads, group snapshots, password resets and revision-checked
saves (including VIP, final balances, class progression and rename propagation).
Canonical implementation:
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerEditor.php`.
The former Admin class is identity-only aliasing; `admin.player_editor` forwards
to the SDK. Both accessor orders resolve the same owner. Native administration
asks the SDK directly; Kernel lazily supplies the original game transaction
handle, wallet and existing configuration/adapter dependencies.

The persistence body is byte-for-byte equivalent to its archived predecessor
after substituting namespace/interface declarations. Existing offline proof,
ownership/version checks, rename references, class/equipment safeguards, password
codec and transaction behavior are preserved. Administrative view/edit permissions,
CSRF, confirmations, exact submitted-target checks, audit and presentation remain
in OmniDragon. SDK availability does not grant authority to edit a player.

Pre-change implementation, controller and Kernel source are `.txt` snapshots at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-editor`.
All three manifest hashes match. Refreshed inventory reports 159 candidate files
whose source hashes independently match, not 159 SDKs or an exhaustive call graph.
Full portable verification output is retained alongside these inspection files.

Visible results, exit 0: 24 typed-editor gateway/composition checks; 268 editor
behavior/controller checks driven through the SDK; 28 draft checks in five modes;
425 hub checks; 50 storage, 51 balance UI, 82 password-codec, 19 character-adapter
and 43 Kayito checks. Combined canonical player gateways pass 74 checks across
four suites. Portable SDK selection passes 115 checks. Full portable baseline
passes with 18 contracts; all ten affected PHP files pass syntax. Added rollback
evidence exercises partial rename propagation and commit failures after class
cleanup/password writes; denied tools do not resolve editor gateways.

Scope limits: this adopts the existing operation set, not a new host-independent
compatibility engine. Commerce `CreditCurrencies`, global class metadata, profile/
draft adapters, schema constants, hardcoded offline-system detection and remaining
legacy readers/writers remain active dependencies. Overlapping access/final-balance
entry points are not unified domain operations by this migration. Four external-
catalog suites, authorized SQL Server/deployment and browser acceptance remain
outstanding; browser was not rerun here. No installed SQL/HTTP/configuration,
credentials, live player records or providers were changed.

### Configured currency adjustment adoption — 2026-10-29 continuation

`OmniversalSdk::playerCurrencyAdjustment()` now publishes
`PlayerCurrencyAdjustmentInterface` for metadata inspection and configured
add/subtract operations. The implementation is owned by
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerCurrencyAdjustment.php`;
the former Admin class is identity-only aliasing. Kernel lazily supplies the
existing game handle and configuration, preserving one session for balance and
qualified account/website history operations. The editor adjustment helper asks
the SDK instead of opening a connection or constructing persistence itself.

Preserved behavior includes username/user-ID/email/character targeting, exact
identifier validation, ambiguous/missing owner refusal, locked configuration and
balance reads, exact 38-digit whole-number arithmetic, bounds/overdraft refusal,
configured online-check policy (including explicit online allowance), offline
attack/store refusal when required, atomic balance/history, transaction ownership
and rollback. No authorization is inferred from SDK availability. Existing role,
CSRF, explicit confirmation, request validation, audit and presentation remain in
OmniDragon. The implementation body matches its archived predecessor exactly
after accounting for namespace and implemented-interface declarations.

Pre-change implementation and consumer source snapshots with SHA-256 manifest:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-currency`.
Both hashes independently match. The refreshed static inventory contains 157
candidate files with independently verified hashes, not 157 independent SDKs or
an exhaustive call graph. Full portable output is retained beside the archive.

Visible passing results, exit 0: 18 typed gateway/composition checks, 80 atomic
currency checks (actual SDK path), 41 draft checks across five isolated modes,
51 administrative balance checks, 422 hub checks (including role denial before
gateway resolution), 114 portable SDK checks, and full portable baseline with
18 contracts. All affected PHP syntax passes. Four external-catalog suites and
SQL/deployment acceptance remain unrun; browser integration was not rerun here
(last recorded blocker: missing Python Playwright). No installed HTTP, SQL,
configuration, providers, live records or credentials were changed.

Scope limits: legacy `CreditSystem` configuration/history reads, `PlayerEditor`
final-balance edits, Commerce wallets/applications and residual host/global
mapping dependencies are still active. This slice retires only the former Admin
adjustment implementation, not all currency persistence or SDK-wide authority debt.

### Player moderation adoption — 2026-10-29 continuation

`OmniversalSdk::playerModeration()` now publishes `PlayerModerationInterface` for
ban state, permanent/timed bans, unban, block/unblock IP and paginated IP blocks.
The existing operational implementation moved into
`C:\xampp\htdocs\includes\backend\src\Omniversal\PlayerModeration.php`;
`Admin\PlayerModeration` is identity-only aliasing, not an alternate writer.
OmniDragon's editor helper delegates to the SDK, retaining role/view/POST/CSRF,
confirmation and audit/presentation responsibilities. No new route or permission.

Kernel lazily supplies the account connection and post-commit effects. The SDK
now reads the full committed IP-block cache projection through its account
connection/qualified website table and passes plain IPs to the cache writer;
administration no longer owns that SQL or opens the website cache connection.
Existing zero-argument refresh callbacks remain compatible for historical
constructors; supplying both refresh owners is refused. Scheduler invalidation
resolves through the canonical SDK tasks contract only when a timed ban commits.
Timed task registration, offline checks inside the transaction, rollback, ban
history, identifier refusal and post-commit failure reporting remain intact.

Pre-change source and consumer snapshots with SHA-256 manifest are outside the
web root at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-moderation`.
Files use `.txt` and are not runtime fallback targets. This is a bounded operation
ownership migration, not a rewrite of its domain rules or complete removal of
legacy configuration/constants and hardcoded offline-system dependencies.

Visible results: 15 gateway/composition unit checks (including an isolated
transaction-fixture subprocess), 99 moderation behavior checks, 38 draft checks
across five modes, and 421 hub checks pass with exit 0. Full portable baseline
passes including 18 contracts, exit 0. Affected PHP syntax passes. Browser remains
blocked by missing Python Playwright; four external-catalog suites and approved
SQL Server/deployment acceptance remain separate. No installed HTTP, SQL,
configuration, live data or provider changes were performed.

Continuation regression: 43 directory, 120 six-mode draft-directory, 189 Overview,
17 typed-directory and 113 portable SDK checks pass, all exit 0. Both moderation
archive snapshot hashes and all 155 refreshed static candidate hashes independently
match. The refreshed source-only inventory and full portable verification output
are preserved alongside the moderation archive; generated evidence is distinct
from the pre-change source manifest. Candidate count is not an exhaustive call
graph or a count of independent SDKs.

### Player directory adoption — 2026-10-29 continuation

Omniversal now owns `PlayerDirectoryInterface` and the account, character, IP,
online and ban directory implementation. Kernel lazily composes
`OmniversalSdk::playerDirectory()` using its game/account connection provider.
`C:\xampp\htdocs\admincp\inc\omnidragon-editor-operations.php` consumes the typed
SDK reader instead of opening directory connections itself. Administration still
owns role/view authorization, escaping, forms and navigation; SDK availability
grants no permission and exposes no new HTTP route.

The historical `Admin\PlayerDirectory` is an identity alias, with no second SQL
implementation. Its displaced source and the pre-change admin consumer are
preserved as `.txt` with SHA-256 manifest outside the web root at
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-directory`.
This is real reader/consumer ownership migration with behavior-preserving SQL,
not a claim that player mutation services have migrated. Reviewed mappings,
parameterization, fixed pagination, optional details and driver failure semantics
are retained. Existing legacy mapping/global configuration dependencies in the
reader remain compatibility debt; this is not host-independent composition.

Visible validation: 43 directory behavior checks, 120 draft checks in six isolated
modes, 421 hub checks and the targeted directory selection (19 assertions across
two unit suites) pass, exit 0. SDK inspection remains lazy; typed factory failure,
identity alias parity, connection routing, exact search terms and input refusal
are covered. Full portable verification now passes, exit 0, including 18 contracts;
four external-catalog suites remain unrun. The Overview failure was traced to a
fixture changing handles after a shared provider cached its original handle.
Resetting that fixture-owned provider before/after its routing scenario restores
189 Overview/download checks; production connection caching is unchanged.

The isolated browser rerun is blocked: the current `python` cannot import
`playwright`. No dependency install or installed endpoint was used to bypass it.
No live records, credentials, configuration, SQL, providers or deployment changed.

- Omniversal declares its own complete contract instead of inheriting the old
  Universal SDK interface. The historical interface and class are identity aliases,
  not alternate implementations.
- Kernel registers `omniversal.sdk` as the primary lazy factory. Historical
  service/accessor names delegate to it, never the reverse.
- The connection-history application adapter consumes the canonical contract.
- Architecture inspection names OmniDragon as parent without claiming that all
  remaining direct persistence has already migrated.

## Inspect preserved source

The pre-change contract/composition sources are preserved as `.txt` outside the
web root at:

`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-contract-ownership`

`manifest.json` records source paths and SHA-256 hashes. These files contain only
selected implementation source, not configuration, credentials or live records.
They are not PHP/autoload targets and the application does not read this archive.
Archive permissions remain an operator-controlled filesystem concern.

Run the source-only inventory with:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tools\sdk-inventory.php'
```

It reports candidate SDK declarations, historical identities, canonical consumers,
aliases, Commerce gateway users and persistence callers with source hashes. This
is a reproducible source inventory, not an exhaustive dynamic call graph or proof
that a regex match is an independently executing SDK.

## Verification of this foundation

- Portable SDK selection: 111 checks across three suites, exit 0 (61 canonical,
  16 mapped-read integration, 34 site SDK). Both accessor orders, lazy resolution,
  old identity equivalence and refusal to resolve an overridden legacy factory
  are covered.
- Source inventory: 151 candidate files; repeated output is deterministic and all
  reported source hashes were independently checked. Archive hashes also match.
- Affected runtime, inventory and unit-test PHP files pass syntax lint.
- Broad SDK selection cannot complete without the authorized external schema
  snapshot. No snapshot was invented or copied from installed data.
- Portable full verification failed at the Overview separate-account-handle
  fixture assertion, `C:\xampp\htdocs\dev\tests\overview-downloads-ui.php:176`.
  The direct fixture rerun exits 255. This remains an open gate, not a pass or a
  proven pre-existing failure. Full verification output is retained in the
  inspection archive as `portable-verification.log`.

## Mechanisms now owned by the SDK — 2026-10-29

The SDK is the mechanism authority. Each gateway below names the operations a
consumer needs and delegates every guard to the mechanism that already owns it;
no gateway re-implements a rule, a check or a transaction.

| Gateway | Mechanism it owns | The rules it delegates |
| --- | --- | --- |
| `accounts` | `Account\Workflows`, `Account\LoginCredentials`, `Account\Dashboard` | username and password validation, duplicate proof, verification mail, credential write, token lifetime, password comparison, field visibility. Sessions stay with the channel: the gateway returns the verified principal, never a cookie. |
| `characters` | `Character\Market`, `CharacterPanel` | the offline proof, the transaction, the class-change empty-inventory contract, the audit row, the inventory snapshot check, the price rules, the wallet debit and the byte integrity. |
| `commerce` | `Commerce\CreditCurrencies`, `VipPerks`, `VipConfiguration`, `ShopOptions` | currency definitions, balances, reference protection, locking, the price ladder and the entitlement mapping. Adjustment stays with `player_currency_adjustment`. |
| `events` | `EventCalendar` | the timezone, the active window, the schedule validation and the locked configuration write. |
| `guilds` | `Guilds`, `GuildsLanguage` | creation, the admission modes, the master rights, the chat rate limit, the cross-guild lock, the audit row and the language fallback. The schema adapter stays with `ServerModes`: exposing it would make the gateway own SQL. |
| `lottery` | `Lottery\Service`, `Lottery\Rules` | eligibility, the participant limits, the transaction, the random draw, the award expiry and the reward delivery. |
| `social_sharing` | `SocialSharing\Campaigns`, `SocialSharing\Rewards` | the prepared posts, the reward amount, the cooldown, the confirmation and the points award. |
| `discord` | `Discord\Settings`, `Discord\Links`, `Discord\LinkFlow` | activation and credentials, the verified identity, the one-time award and the authorization state. |
| `player_visual` | the read-only player inspection | the directory, the editor sections, the moderation, the currency adjustment and the storage read. It is a reader: it mutates nothing. |

In flight: `support`, `castleSiege`, `payments`, `publicSite`, `serverModes` and
`rankings`. `dev/tests/omniversal-mechanisms.php` proves the composition and
that every gateway refuses rather than answers when its mechanism is absent.

## Retired — 2026-10-29

These boundaries are closed. They were deleted rather than aliased, because a
second authority for the same field is worse than no authority at all.

| Retired boundary | What replaced it | Evidence |
| --- | --- | --- |
| The legacy player editor SDK (`Modules\ZendaEditorModule`, `Admin\ZendaEditor`, `admincp/inc/zenda-editor.php`, its browser application and stylesheet) | The Omniversal SDK. Its read-only visual workspace is an SDK gateway, and the SDK contract now publishes `playerEditor()`, `playerDirectory()` and `playerStorage()` that it called but that did not exist | No legacy route, module or asset survives; CommerceCore portable is green at 7575 checks across 142 suites |
| Backend module enable/disable (`Registry::STATES`, `transition()`, `toggle()`, `lifecycleState()`, the `PATCH /admin/modules/{id}` and lifecycle routes, the administration toggle) | Nothing. A registered backend member is always active and the registry is a read-only projection. `dependencies_ready` still reports a missing dependency and a stored `disabled`/`draining` list is inert | `tests/CommerceCore/Unit/OmniDragonFamilyAlwaysActiveTest.php`, 156 checks, up from 128 |
| The Commerce Core master switches (`ModuleAvailability`, the Modules tab, the `save_module` action, the `module_states` view branch) | Each feature's own configuration is the single switch: the webshop reads `modules/webshop.xml` `active`, the market its own `enabled`, the lottery `lottery.json`, community rewards `voteshop.json`, the VIP store `vipshop.json`, gift codes `giftcode.json` | `includes/config/commerce-modules.json` is an empty retired object nothing reads; `commerce-warnings.php` 54 checks |
| The single "Commerce Core" administration surface with its sixteen tabs | Four OmniDragon Family members. `Workspace::FAMILY` declares Commerce Configuration (10 sections), Webshop, Player Item Market and Workshop; a member never renders a section it does not own | `dev/tests/admin-commerce-family.php`, 115 checks |
| Setup, warnings and diagnostics as Commerce Core tabs | SDK-owned sections. They render on the Omniversal SDK compatibility-mappings surface through the shared context builder `admincp/modules/commerce_core/context.php` | The commerce surface no longer routes them |

## Retirement inventory — still running, explicitly not retired

| Boundary | Inspected reality | Required replacement/retirement gate |
| --- | --- | --- |
| Historical Universal SDK names | Alias class/interface and forwarding service/accessor | Migrate remaining external/fixture callers before removing identity files |
| Commerce persistence/contracts | Several files already alias shared `Database/Universal/Commerce` gateways | Preserve gateway behavior; do not mistake aliases for duplicate engines |
| CommerceCoreAPI and Commerce applications | Active domain/application gateway, not a separately declared SDK class | Move persistence-facing contracts and consumers under Omniversal; prove prices, currencies, offline checks, serials, item bytes, transactions and rollback |
| PlayerDirectory | Canonical typed Omniversal reader and SDK consumer; former admin class is alias only | Preserve directory/draft and role-denial parity; eliminate residual host/global mapping dependencies in a separate reviewed migration |
| PlayerModeration | Typed canonical SDK operation; former admin class aliases it; editor consumes SDK and no longer owns cache SQL | Preserve transaction/offline/post-commit parity; migrate remaining host/global configuration and offline-system dependencies separately |
| PlayerCurrencyAdjustment | Typed canonical SDK operation; former admin class aliases it; editor adjustment helper consumes SDK | Preserve configured policy, targeting, exact arithmetic and transaction/log parity; remaining CreditSystem reads and final-balance writers are not retired |
| PlayerEditor | Canonical typed SDK operation, former Admin class aliases it and historical service delegates inward; native controller consumes SDK | Preserve ownership/version/offline/rollback parity; residual Commerce wallet, global configuration and profile/draft dependencies remain active; overlapping operation semantics still require consolidation |
| Legacy classes/pages and direct SQL | Still have persistence calls outside canonical SDK consumers | Inventory operation/channel semantics, rebuild through Omniversal, then archive retired implementation |
| Existing Database/Universal implementations | Shared gateway implementation namespaces | A namespace rename alone is not removal of authority or a functional remake |

Do not delete whole Commerce or player directories: unknown callers and unmatched
behavior block retirement. Archive only after a tested replacement owns the work.
No SDK archive may be loaded as a fallback. No live-data export, installed
configuration change, database migration or deployment was performed or authorized
by this source migration. Four external-catalog suites and approved SQL Server,
deployment and operational acceptance remain separate gates.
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