# OmniDragon CMS — compatibility and consolidation inventory

Revision 1.1 — 2026-10-28. **Scoped inventory, not exhaustive caller evidence or a
runtime registry.** Paths below are relative to `C:\xampp\htdocs\` unless stated.
Architecture and delivery plan section 5 govern decisions and sequence.

## Decision and inventory method

### Shared VIP mapping operation ownership (2026-10-29 continuation)

- Owner: typed Omniversal `VipSettings`: effective snapshot, schema-type inspection,
  revision-checked mapping replacement. Lazy game/account role resolution.
- Consumer: VIP admin page relinquishes direct schema SQL and configuration write;
  role/CSRF/form normalization/rendering/audit remain with OmniDragon.
- Preserve shared VipConfiguration rules/legacy precedence, effective-mapping tokens,
  Repository lock and save-before-audit outcome. Read failure safe; malformed results
  refuse. Existing memberships are not moved; shared rules are not retired.
- Captured exit 0: 42 VIP, 106 admin, 36 schema, 71 definition, 130 player gateways,
  80 currency, 268 editor, 52 balances, 428 hub, 119 SDK; ten lints, baseline/contracts.
- Five inspection snapshots, manifest, refreshed inventory and logs:
  `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-vip-settings`.
- Remaining: currency usage/obligation, Commerce wallets/legacy reads and host/global
  dependencies. Live VIP SQL fixture adapted/linted only; four catalogs,
  browser/SQL/deployment and exclusive platform authority still require acceptance.

### Schema catalog ownership (2026-10-29 continuation)

- Owner: typed Omniversal `SchemaCatalog`; lazy game/account-role connection reads.
  Actual user-table metadata only, ordered and qualified as before. Empty is `[]`;
  invalid/failed reads throw safe errors. No guessed schema or activated mappings.
- Consumers: currency and VIP configuration through `admincp_database_catalog()`.
  Helper no longer owns metadata SQL; existing fallback choices remain UI hints.
  VIP role denial now explicitly precedes discovery; no new permission grant.
- Captured exit 0: 36 schema, 99 admin, 71 definition, 130 player gateway, 80 currency,
  268 editor, 52 balances, 428 hub, 118 SDK, 11 lints; portable baseline/18 contracts.
- Five inspection-only source snapshots, manifest, inventory/logs:
  `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-schema-catalog`.
- Remaining: currency usage/obligation, VIP save-time column/type SQL/configuration,
  Commerce wallets/legacy reads and host dependencies. VIP SQL fixture adapted and
  linted only; four catalogs, browser/SQL/deployment and full exclusivity stay open.

### Currency definition mutation authority (2026-10-29 continuation)

- Owner: typed Omniversal `CurrencyDefinitions`, lazy website-role Kernel composition.
- Native consumer: currencies page; explicit role guard before private resolution,
  CSRF/confirmation/exact target validation before writer resolution.
- Legacy mutation bodies now delegate inward: saveConfig/editConfig/deleteConfig.
  Duplicate definition SQL removed; CreditSystem reads/wallet remain active.
- Retained dependency: fresh Commerce obligation policy on owning update/delete
  transaction; locks, saved destination protection, title-only edits and rollback.
  Query failures are safe; final-newline titles intentionally refuse.
- Captured exit 0: 71 definition, 94 config/delegate, 130 player gateways, 80 currency,
  268 editor, 52 balances, 428 hub, 117 SDK; ten lints, portable baseline/18 contracts.
- Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-definitions`.
  Six inspection-only source snapshots, manifest, refreshed candidate inventory/logs.
- Remaining: direct usage reader and schema-catalog admin helper, Commerce policy
  backend/global dependencies, legacy wallet/read persistence. Four catalogs,
  browser, SQL/deployment and full SDK exclusivity remain unproven. No live actions.

### Shared currency-selector SDK adoption (2026-10-29 continuation)

- Authority: existing `Omniversal\PlayerCurrencyDirectory`; no additional gateway.
- Consumers: `admincp/inc/module-config.php` selectors and submitted-ID validation,
  `admincp/inc/player-services.php` cost/reward validation; six legacy mconfig
  forms shed unused CreditSystem construction. Guards and rendering remain host-side.
- Preserve saved missing IDs, explicit zero, escaping and exact targets. Failed reads
  refuse, including saved-ID validation; genuine empty keeps its existing contract.
- Evidence: captured exit-0 logs for 130 player gateways, 77 configuration, 44 extra,
  25 skill-tree, 165 gift/market, 179 workspace, 80 currency, 268 editor, 52 balances,
  428 hub, 116 SDK, 15 lints and portable baseline/18 contracts.
- Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-selectors`;
  nine inspection-only snapshots, manifest and refreshed static candidate hashes.
- Remaining admin CreditSystem construction: creditsconfigs definition persistence
  and catalog workflow. Pending-obligation transaction guards must survive migration.
  Legacy/Commerce and host/profile/global debt, four catalogs, browser/SQL/deployment
  gates remain open. Git diff unavailable because this workspace has no repository.

### Administration currency-directory SDK adoption (2026-10-29)

- Owner: `Omniversal\PlayerCurrencyDirectory` via typed SDK accessor; Kernel lazily
  supplies website-role connection and deployment table names. Configuration rows
  retain all fields, ASC config order and no display filter; history DESC log order,
  validated 1–50 bound. Genuine empty is `[]`; driver/invalid-result failures refuse.
- Consumer: balances page now asks SDK for configurations/history, without
  constructing legacy CreditSystem. Role, escaping, CSRF, confirmation, validation
  and adjustment/audit orchestration stay with OmniDragon. Denied tools never
  resolve the private currency reader.
- Legacy CreditSystem remains active and unchanged elsewhere, including other
  readers and writers; configuration reads are not yet globally unified. No class
  alias or retirement claim is made for that active dependency.
- Evidence: 47 typed directory, 52 balance UI, 428 hub checks; combined player
  gateways 121, portable SDK 116; portable baseline/18 contracts and syntax pass.
- Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-currency-directory`.
  Three source snapshot hashes and 161 static candidate hashes match. Archived
  legacy class is inspection-only, not retired. Catalog/SQL/browser/deployment
  acceptance and remaining Commerce/global/profile dependencies stay open.

### Player editor SDK ownership (2026-10-29 continuation)

- Owner: `Omniversal\PlayerEditor` through typed `playerEditor()` SDK contract.
  Former Admin class aliases it; historical service forwards, with both resolution
  orders tested. Administration controller consumes canonical SDK directly.
- Preserved union: account/character/schema reads, snapshots, password codec,
  revision-checked edits, offline proof, ownership, rename references, class/
  equipment/master cleanup, VIP and final balances; original transaction handle.
  No persistence-body changes beyond namespace/interface declarations.
- Administration keeps view/edit permissions, CSRF, confirmation, submitted-target
  checks, audit and rendering. SDK access never confers permission. Denied tools
  resolve no editor gateway. Rename/class/password rollback tested after writes.
- Evidence: 24 gateway, 268 editor, 28 draft, 425 hub; 74 combined player gateway
  checks, 115 portable SDK checks; portable baseline/18 contracts and syntax pass.
- Source-only archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-editor`.
  Three snapshot hashes and 159 static source candidate hashes independently match.
- Remaining: Commerce wallet internals, legacy readers/writers, global class data,
  configuration/schema constants, profile/draft adapters and offline detection.
  Access/final-balance overlap still needs domain consolidation. No claim of full
  SDK exclusivity, host independence or external SQL/browser/deployment acceptance.

### Configured adjustment SDK ownership (2026-10-29 continuation)

- Owner: `Omniversal\PlayerCurrencyAdjustment`, exposed through its typed private
  interface and `OmniversalSdk::playerCurrencyAdjustment()`. Historical Admin class
  is alias-only; the persistence body is unchanged beyond namespace/interface.
- Consumer: `C:\xampp\htdocs\admincp\inc\omnidragon-editor-balances.php` delegates
  adjustment composition to SDK; Kernel supplies the one game transaction handle
  and existing account/website qualification settings. No second connection.
- Preserved union: username/user-ID/email/character targeting, owner ambiguity
  refusal, locked current balances/configuration, exact numeric bounds/overdraft
  handling, configured online policy, required offline proof, atomic history and
  rollback. Permission/CSRF/confirmation/audit remain administration concerns.
- Evidence: 18 typed gateway, 80 atomic currency, 41 draft, 51 balance UI, 422 hub,
  114 portable SDK checks; portable baseline/18 contracts and syntax pass, exit 0.
  Two pre-change source hashes and all 157 candidate inventory hashes match.
- Archive: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-currency`.
  Remaining CreditSystem reads, PlayerEditor final-balance writes and Commerce
  persistence are active, not retired. Existing global mapping/request-context
  dependencies and external SQL/catalog/browser/deployment gates remain open.

### Moderation SDK ownership (2026-10-29 continuation)

- Owner: `Omniversal\PlayerModeration` via `PlayerModerationInterface` and
  `OmniversalSdk::playerModeration()`. Former Admin class is alias-only.
- Consumer: editor moderation helper asks SDK; Kernel supplies account connection
  and post-commit cache/scheduler effects. No administration-side cache SQL or
  moderation connection construction remains. Channel/role/CSRF/confirmation and
  audit/presentation stay administration responsibilities, not SDK grants.
- Preserved union: permanent/timed bans, expiry task registration, unban/history,
  locked offline proof, rollback, IP normalization/deduplication/paging, and
  explicit persisted-change reporting if cache refresh fails after commit.
- Cache projection is now SDK-owned and reads persisted rows on the qualified
  account transaction connection after commit. Failed mutations never refresh;
  failed cache reads never publish a guessed/empty cache. Only one refresh owner.
- Evidence: 15 gateway checks, 99 moderation, 38 five-mode draft, 421 hub checks;
  portable baseline/18 contracts pass, syntax passes. Browser blocked by missing
  Playwright. Four external-catalog and SQL/deployment gates remain separate.
- Inspection source: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-moderation`.
  Remaining host/global mapping/configuration and offline-system assumptions are
  not retired; balances, editing and Commerce migration remain open.

### Player directory SDK ownership (2026-10-29 continuation)

- Sole reader: `Omniversal\PlayerDirectory`, typed by `PlayerDirectoryInterface`
  and composed through `OmniversalSdk::playerDirectory()`; former Admin identity
  is an alias, not another SQL reader.
- Consumer: OmniDragon editor directory helper delegates to SDK; Kernel composes
  game/account handles. Existing selected-view/role guards remain before directory
  resolution. No new public/admin API route or permission widening.
- Behavior union: five searches, bound partial/literal-underscore matching, exact
  IPv4/IPv6, 50-row paging plus next-page evidence, distinct account/game routing,
  reviewed required/optional mapping refusal and no password/recovery projection.
- Evidence: 43 behavior, 120 draft, 421 hub checks and typed SDK unit coverage;
  portable baseline passes with 18 contracts. Browser rerun blocked by missing
  Playwright. External schema/SQL/deployment gates not completed.
- Archived source: external `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-29-player-directory`.
  Still open: mutation services, Commerce gateway adoption, reader host/global
  dependencies. No assertion of SDK-wide exclusivity enforcement.

### Sole SDK authority and inspection archive (2026-10-29)

OmniDragon is parent; Omniversal SDK is the sole destination SDK authority.
Canonical contract/composition no longer depend on historical SDK ownership.
Old Universal class/interface/service/accessor identities delegate to Omniversal;
Commerce aliases are not independent SDK engines. Active Commerce applications,
PlayerEditor readers/writers and residual direct SQL still require actual
persistence-contract migration, not renaming or deletion. See
`C:\xampp\htdocs\docs\OMNIVERSAL_SDK_RETIREMENT.md` for callers/categories, source
archive path, inventory command, evidence and retirement gates. Source archive
is outside the web root, contains `.txt` implementation snapshots and hashes,
and is never a runtime fallback. Four external-catalog suites and approved
SQL/deployment acceptance remain separate. Portable baseline currently stops
at the Overview separate-account-handle fixture assertion; do not claim green.

### Optional public profile detail identifiers (2026-10-29)

- Owner: `Game\Schema::reviewed` supplies reviewed game identifiers to
  `C:\xampp\htdocs\includes\backend\src\PublicSite\Profiles.php`; no new
  compatibility registry or persistence writer. Kernel's `public.profiles` service
  is used by player/guild profile pages and the character market's stat-limit read.
- Former differences: Discord queried raw character constants and requested a
  connection before resolving them; guild details used constants with guessed
  Guild/GuildMember column fallbacks. Both now resolve before connecting and refuse
  absent draft mappings locally. The legacy no-draft path retains profile values.
- Behavior union: parameter-bound names, exact existing SQL rendering, private
  ownership handoff, null/invalid-owner rejection, optional read failures and
  successful-empty guild fallback, configured capacity and website database selection.
  The website guild-settings table is deployment-owned, not a game mapping.
- Evidence: `C:\xampp\htdocs\dev\tests\draft-profile-details.php`, 86 checks in
  nine isolated processes; existing public-profiles fixture, 10 checks; standard unit
  wrapper and full offline gate pass. No optional consumer in this service addresses
  a missing reviewed identifier. Duplicate fallback is retired only in this scope.
- Recovery: read-only change; failed detail resolution retains existing unavailable
  data behavior and never changes game data. No activation or installed state changes.
- Still open: logical connection authority, cross-database guild relationships,
  freshness and installed SQL Server evidence; other consumer groups are separate.

### Strict Gens plan foundation (2026-10-28)

Policy follow-up: `gensReadCollectionPolicy()` now owns diagnostic-only collection
policy. Optional collector purpose defaults to diagnostic; other purposes reject
before snapshots/connections/SQL. Returned policy does not approve read/activation
or reuse and does not establish freshness, atomicity, authenticity or authorization.
No production integration or evidence envelope change. Metadata **172 checks** (10
new); OmniDragon **2,331 / 27 suites**. Broader offline gate passed **8,804 / 89 unit
suites** and **132 backend checks**, then reproduced Presentation account-action
`password` failure; later fixtures did not run. See Gens contract for trusted-source,
snapshot/DDL-race and channel gates; checkpoint owns next regression work.

## Admin page/module consolidation inspection (2026-10-29)

### Primary OmniDragon Editor hierarchy (2026-10-29)

Eight-tool follow-up: Accounts, Characters, By IP, Online, Bans, Ban account,
IP blocks and Balances now use one navigation owned directly by the editor shell.
Removed the separate Player operations heading/description and embedded tool strip;
the selected operation is a named editor view. Shared navigation preserves standalone
callers without another roster or permission authority. Existing tool policies and
writers remain unchanged. SDK inspection retains its Owner boundary. Evidence:
405 hub and 193 browser checks, covering every tool/role and duplicate-navigation
absence; existing editor/security suites and portable baseline remain required.

Follow-up: production SDK markup declares a canonical operations URL. Account and
character editing now delegate exact selection to existing section-scoped forms
in the same editor rather than fetching parallel SDK editable snapshots. Character
selection keeps account/name/tab; account editing clears unrelated character state.
Existing permission, ownership, version, confirmation, CSRF and transaction guards
remain the execution authority. Non-integrated SDK renderers and storage/backup
paths are not retired by this bounded migration. Evidence: 691 editor contracts,
133 DOM, 262 established-editor and 85 isolated browser checks; browser transport
is fully intercepted and verifies no editable snapshot request for these actions.

Supersedes the earlier decision to collapse ZendaEditor below operational management.
One player-entry shell now presents the former SDK editor first under OmniDragon
Editor branding, followed by subordinate Player operations using the existing
player-manager orchestration. Canonical players and ten forced legacy aliases
share this shell and assets. Selected-tool policy precedes rendering; SDK access
remains Owner-only. Legacy DOM/API identifiers and bookmark anchors intentionally
remain; the rename does not create another backend namespace or persistence owner.

Account/character edits, moderation and balances still delegate to their existing
writers with unchanged CSRF/confirmation, version and transaction contracts. Removed
hardcoded live-write/backup readiness claims in the browser. SDK acceptance remains
operation-specific and unproven by restoring the UI. Project checkpoint records
offline regression/browser evidence and external gates. Rollback the shell/JS/assets
together; never roll back player data. This replaces the earlier presentation
hierarchy, not the proven operational implementation.

User requests fewer overlapping pages and implementations. This inventory supports
delivery plan section 5, not a second execution queue or authorization to widen V0.
Status: News consolidation implemented below; remaining groups are source-inspected
candidates only, not retired handlers or certified parity.

| Inspected group | Actual relationship | Consolidation decision |
| --- | --- | --- |
| rankings_manager / newrankings_manager | Former directly requires latter | Already one implementation; keep guarded compatibility alias, do not count two engines |
| webshop / commerce_core / backend_commerce | Webshop redirects to Commerce settings; backend wrapper requires the existing Commerce handler | Canonical Commerce workspace, preserve tab/query/POST and gallery response behavior; wrappers are not duplicate writers |
| searchaccount / accountinfo / searchcharacter / editcharacter | Small adapters invoke admin_players_render with different selections | Already shared legacy renderer; compare it with default players ZendaEditor before retiring either channel |
| managenews / addnews / editnews / addnewstranslation / editnewstranslation / newssettings | Shared news-ui heading and News service, separate handlers and overlapping editor setup | Recommended first page-consolidation candidate: one News workspace with explicit library/editor/translation/settings actions and shared editor presentation |
| modules_manager / accountservices / feature settings | Directory and selected owner-specific configuration | Do not replace distinct domain policies with one generic all-powerful settings handler |

### Account service presentation assimilation (2026-10-29)

Owner: admincp/inc/module-workspace.php now presents login, register,
forgotpassword, myaccount, myemail, mypassword and contact through the existing
directory/status/editor implementation. Original mconfig controllers still own
validation and their distinct XML writes. Canonical forms and navigation target
modules_manager&config=...; accountservices is a policy-checked account-only alias
without redirects. Historical email/news/VIP branches remain. Removed the duplicate
account-services-workspace.php renderer, exclusive stylesheet and separate sub-tab;
shared enhancement loads on both entries. No new generic persistence authority.

Evidence: 179 module checks including unchanged fields, canonical/alias routing,
isolated destination-only saves, method/CSRF denial, malformed selectors and denied
roles; 99 socket-free browser checks; 761 navigation, 1,473 assets, 137 config.
OmniDragon suites and portable baseline pass; project checkpoint records totals
and external gates. Character services and Email Delivery remain distinct. No
installed state or live providers touched. Rollback adapters/forms/assets/catalog
together, not service configuration data. Generated historical source maps are
inventory snapshots, not live caller authority.

### Menu page assimilation (implemented 2026-10-29)

Old navbar/usercp pages already called the same admincfg_menu_page renderer. They
are now one Navigation & menus workspace via `admincp/inc/menu-workspace.php`:
canonical navbar with an allowlisted menu selector, forced usercp compatibility
entry, canonical POST form targets and one directory/sub-navigation item. Existing
AdminPolicy checks both landing and selected destination before reading/writing.
No duplicate persistence engine was present or invented. Separate config documents,
custom links/icons, extension metadata, audiences, order, public grouping/glow and
existing validation/CSRF behavior remain. Old requests delegate without redirects.

Evidence: 137 configuration checks (13 added for alias parity, separate destinations,
canonical forms, CSRF, malformed selection and role denial), 754 navigation,
1,469 assets and 14 socket-free browser checks; 2,765 / 76 OmniDragon unit checks.
Eight PHP files lint; portable baseline/18 contracts pass. Four external-catalog
suites unrun; no installed HTTP, SQL, providers or deployment. Rollback page/forms/
navigation together, not menu data. Public runtime and configuration keys unchanged.

### Players operational entry consolidation (implemented 2026-10-29)

Inspected owners: player-workspace/player-manager already share directory, editor,
moderation and balance services. `players.php` instead selected a read-only
Owner preview, ignoring generated operational `view` links. Preview explicitly
lacks save/inventory/backup acceptance, so deleting the working editor is unsafe.

One `admincp/inc/player-entry.php` now selects guarded operational views, invoked
by canonical players and ten legacy adapters: searchaccount, accountinfo,
searchcharacter, editcharacter, accountsfromip, onlineaccounts, searchban,
banaccount, blockedips and creditsmanager. Original alias policy and selected
tool policy are checked before service reads/mutations. Query overrides cannot
change an alias's operation; selected targets and POSTs are preserved. Canonical
links already target players; they now reach the working renderer. Owner-only
preview is collapsed and retained, with stable legacy workspace anchor/bookmarks.

Evidence: 252 hub checks (82 added, actual entry/roles/views/malformed requests,
alias override, CSRF and single adjustment), 262 editor, 51 balances, 85 moderation,
754 navigation, 1,469 assets, 690 ZendaEditor checks; 77 isolated browser checks.
Fifteen PHP files lint; portable baseline/18 contracts pass. Four external-catalog
suites unrun. No installed HTTP, SQL or providers; not installed transaction proof.
Existing writer/transaction contracts unchanged. New registrations and character
service settings are not equivalent tools and remain separate. Rollback all entry
adapters together, not player data; preview retirement requires actual save parity.

### Bounded News consolidation contract (implemented 2026-10-29)

Implementation: `admincp/modules/managenews.php` is the canonical entry;
`admincp/inc/news-ui.php` maps six allowlisted actions to existing policy IDs
before resolving handlers. `news-library.php` holds the existing library and
`news-editor.php` replaces four article/translation editor implementations with
one form and shared orchestration. News and NewsSettings remain the writers.
The five old module URLs force their original actions, ignoring action overrides;
canonical workspace tabs/links/forms use `news_action`. No POST redirects.

Verification: 106 action checks (34 new canonical/alias parity, method/token,
malformed action/selection and settings-denial checks), 754 navigation, 1,469
asset, 112 publication-security and 32 isolated browser checks pass. Explicit
lint of all 11 changed/new PHP files passes; portable baseline and 18 UI Kit
contracts pass, exit 0. Four external-catalog suites unrun. Browser settings
persistence and installed end-to-end behavior are not certified. No installed
HTTP, SQL, providers or deployment. Existing aliases deliberately remain; the
duplicated editor bodies, not compatibility IDs, were retired.

- Outcome: one visible News workspace and one shared editor presentation, retaining
  library, create, edit, translation, settings, deletion and cache behavior. One
  workspace does not require one giant PHP file or combining public and admin UI.
- Existing owners: News service for content operations; news settings configuration
  owner for configuration. Reuse these; no new persistence or permission registry.
- Callers: six existing admin handlers, news-ui tabs, navigation/WorkspaceCatalog,
  forms, redirects and external bookmarks. Full dynamic-caller audit remains open.
- Security difference: AdminPolicy permits moderator content handlers, while
  newssettings is outside moderator/administrator allowlists (Owner-only). A
  shared route must check the selected action's original policy before loading
  content/settings or executing a mutation; directory access grants nothing.
- Preserve session/elevation/IP/CSRF, destructive confirmation, title/HTML
  validation and sanitization, IDs/languages, cache refresh, current errors and
  settings semantics. Never redirect an in-flight POST into another operation.
- Negative cases: invalid/unknown action, malformed IDs/language, unauthorized
  settings access through aliases, missing CSRF, failed content/cache writes,
  duplicate submission and missing article/translation.
- Acceptance: existing admin-news-content, admin-security, navigation/assets and
  relevant News unit tests pass; add direct-action/alias denial and editor parity
  regressions, then isolated browser checks. Retain aliases until audited callers
  and POST behavior are covered. Roll back routing/presentation, not content data.
- Exclusions: economic/player writes, production endpoints, SQL/provider access,
  runtime cutover, public news rewrite and changing V0 release-gate status.

Collector follow-up: explicit AutoDraftRuntime collection now uses one snapshot
session, object VIEW DEFINITION checks, existing dbo metadata reader, parameterized
rowstore key/collation queries and ordinal/count consistency checks, then rechecks
active contract/target and calls existing verifier. Metadata suite 162 checks
(34 added), synthetic driver only. No persistence/read/activation gate. Catalog
statements are non-atomic; concurrency/freshness/authenticity and SQL Server
integration remain unproven. Production reader/cache paths unchanged.

Verifier follow-up: existing AutoDraftRuntime now verifies an exact-shape supplied
key/collation envelope bound to full draft/target/connection/metadata revisions.
Only complete enabled unfiltered unique-key subsets qualify; duplicates/invalid
records reject. Required collation records and joined text-name agreement are
checked, not collation suitability or parameter semantics. Metadata suite: 128
checks (46 added). No collector/authenticity/freshness proof or runtime/activation
gate. Result always preserves these and FK/SQL Server/authorization boundaries;
arbitrary supplied evidence is not live fact. Production/cache paths unchanged.

Requirements follow-up: existing AutoDraftRuntime now emits pure versioned Gens
evidence requirements after passing storage inspection: lookup/cardinality and
ordinal tuple uniqueness plus role-specific text comparison references, bound to
full revision/target/connection. No approval field, collector/verifier, persisted
evidence or runtime gate. Metadata suite expanded to 82 checks. Scoped direct-call
audit under includes/modules/admincp/install found no production opt-in callable
consumer; only definitions and SDK -> legacy gensQuery. Dynamic/external consumers
remain unknown. Evidence collection, applicable unique-key/collation proof and
freshness remain next gates; requirements do not certify relationship correctness.

Metadata follow-up: AutoDraftRuntime now owns a bounded pure Gens column-storage
report, merged into existing draft inspection using already captured metadata.
Exact selected rows, supported integer/text roles and matching join-key storage
are checked; missing/duplicate/unsupported evidence rejects. General reports expose
the bounded scope and unverified uniqueness/FK/collation/SQL Server dimensions.
62 synthetic-metadata unit checks pass. Existing fetcher provides only dbo column
types/lengths/nullability, not relationship proof. No persisted evidence cache or
per-read schema requirement was added; production adoption remains gated.

Execution follow-up: explicit `UniversalDataAccess::activeDraftGensReader()` now
returns only a read callable. It validates active target/declaration and Repository
identity, pins full revision, refreshes snapshot per invocation, and requires both
draft gens/gens_read booleans before connection resolution. No global registry,
Features, profile or constants fallback. Isolated SQLite fixture passes 49 checks.
Legacy SDK getGensInfo, core ReadService/projection v1 and production Kernel remain
unchanged. Capability approval is not authorization. Relationship evidence and
installed SQL Server behavior remain unproven; no production adoption is implied.

Follow-up: optional versioned `gens_read` declarations are now validated by existing
AutoDraftRuntime. Pure `gensReadContract()` resolves explicit catalog references,
rejecting wrong ownership, cross-connection joins, unknown fields and explicit
null/non-dbo schema. Raw identifiers/routing are not duplicated in declarations;
legacy drafts without the extension remain accepted, but cannot translate Gens by
inference. Rank semantics reuse the strict Schema validator. No capability grant,
automatic importer, SDK execution, activation or projection expansion was added.
The existing metadata inspector does not prove uniqueness/type relationships or
schema-qualified support; these remain adoption gates, as do revision/snapshot-bound
SDK consumption and rejection before connection resolution.

`Schema::gensReadPlan()` now owns a pure opt-in exact-shape read plan contract:
explicit source/relationship identifiers and schemas, one logical connection,
joined or inline layout, stored/ordinal/dense-threshold rank semantics. It never
consults constants or resolves connections. Details and adoption gates are in
`C:\xampp\htdocs\docs\OMNIDRAGON_GENS_READ_CONTRACT.md`. Legacy helpers/SDK paths
remain intact. No parallel registry or automatic export translator was introduced.
The isolated fixture passes 143 checks, including legacy result parity across
Gens-capable exports and exclusion of unsupported Gens. This is SQLite evidence,
not SQL Server/uniqueness/activation proof. Draft declaration validation/catalog
translation and authorized snapshot-bound SDK execution remain outstanding; core
projection v1, production wiring and discovery/persistent caches are unchanged.

Profiles dissolve into custom draft creation. The reviewed/versioned/activated
draft is the target sole compatibility authority. Each overlapping responsibility
must have one owner supporting the union of legitimate behavior; callers migrate
before duplicate authority retires. Preserve channel-specific checks and distinct
responsibilities. Do not convert this document into another runtime registry.

For each expanded row record: actual symbols and files; current owner(s); behavior
differences; all callers/channels; chosen contract owner; draft requirements;
security/transaction constraints; migration fixtures; recovery and retirement proof.
Unknown fields remain investigation tasks, not invented completeness claims.

## Initial investigation map

| Responsibility / existing sources | Target owner | Behaviors and callers to establish | Migration tests / retirement condition |
| --- | --- | --- | --- |
| Profile selection and mappings: Game\ServerModes, Game\Schema, includes\config\*.tables.php | Activated draft via existing SDK mapping contracts | Profile constants/defaults; all mapping/bootstrap/install/admin consumers | Existing-variant conversion parity; no runtime profile lookup/default; caller audit before removal |
| Candidate construction/validation: Game\UniversalDraftCreator, Game\AutoDraftRuntime | Evolved existing draft contract | Legacy constant keys, MuOnline/Me_MuOnline aliases, vendor-shaped values, content/limits, validation and activation consumers | Versioned old/new fixtures; ambiguous/incomplete/unsupported evidence denied; explicit activation/recovery |
| Mapping and connection resolution: Database\Universal\SemanticMapper, UniversalDatabaseManager, UniversalDataAccess | Existing SDK resolution contracts consuming one active revision | Resolution precedence, logical roles, qualification, discoveries/caches and profile fallback | Renamed schema and one/two/three database fixtures; profile-unavailable traps; no mixed revision |
| Behavioral adapters: GuildSchemaAdapter, AccountSlotAdapter and server-mode consumers | Explicit validated draft semantics through typed adapters | Guild/slot relationships, identity, rank modes, profile branches and custom behavior | Full affected behavior union, unsupported-operation failures, no vendor identity required |
| Codec/content/capability selection: draft/runtime, inventory and Commerce integrations | Draft-declared contracts with modular implementations | Password/item codecs, serials, class/map definitions, mutation evidence and downstream consumers | Exact bytes/serial/placement and offline/rollback fixtures; discovery cannot approve writes |
| Overview: legacy readers, MappedOverviewReads, OverviewSummary, admincp\modules\home.php | Typed SDK read contracts and one summary composer | Caller fallback, VIP precedence, null/empty/error, ordering, role/privacy and qualification | Existing parity fixtures plus audited fallback consumers; remove duplicate reader authority only after coverage |
| Configuration: Omniversal settings gateways, legacy editors and repositories | One typed domain writer per setting operation | Revision/lock behavior, XML/custom preservation, cache, audit failure ordering and fixture fallbacks | Same operation through all entry points, conflicts/denials/secrets; no alternate writer |
| Execution: API/legacy page commands, tasks, callbacks and jobs | Shared domain operations through channel-aware API adapters | All aliases, guards, side effects, provider semantics, retries and duplicate execution | Direct-alias/security/idempotency tests; no dual economic execution; complete caller migration |
| Feature enablement/lifecycle: registry, Family helpers and legacy switches | Family contracts with execution enforcement | Required/dependent members, pending obligations, unknown modules and channel bypasses | Drain/disable and direct-execution tests; no parallel lifecycle authority |
| Runtime/bootstrap/install/config/identity/presentation/scheduler | Independent OmniDragon platform services | Full host globals/constants/classes/assets/session/jobs/install dependency graph | Clean isolated package works without host; operational recovery and caller proof before adapters retire |

Class locations in the first five rows are beneath `includes\backend\src\` unless
an explicit different prefix is given. This is a search map, not proof each symbol
or consumer has been reviewed in this documentation revision.

## Concrete foundation observations

Source inspection of UniversalDraftCreator shows schema-backed construction,
explicit capability gating, constant-shaped override keys and fixed logical
connection aliases. AutoDraftRuntime validates catalog groups, mappings,
capabilities/limits and behavior values; its existing vocabulary is not yet the
neutral final contract. Extend and version these foundations rather than replace
them with an independent authority. Full activation/fallback caller audit is pending.

## Required next inventory artifacts

1. A scoped symbol/caller map for every profile-controlled runtime decision.
2. A behavior-difference matrix per selected overlapping responsibility.
3. A versioned draft evolution proposal with backward translation and no hidden fallback.
4. Fixture matrix covering existing variants plus genuinely profile-free custom drafts.
5. Explicit adapter retirement checklist and independent-install dependency map.

No row is marked migrated, activated or retired by this document. Do not use the
table as permission to change installed settings or activate a draft.

## Q0/Q1 source audit — active contract selection (2026-10-28)

All source paths in this section are absolute. This is the first bounded audited
responsibility, not completion of the repository-wide inventory.

### Current owners, differences and confirmed callers

| Symbol / absolute source | Current behavior and consumers | Destination / retirement condition |
| --- | --- | --- |
| `enabled`, `active`, `stage`, `activate`, `deactivate`, `load` in `C:\xampp\htdocs\includes\backend\src\Game\AutoDraftRuntime.php` | Selects presence of active draft, validates target, stages with revision, validates metadata before activation, exports legacy constants/content; explicit deactivation still requires legacy server configuration | Keep this existing owner; evolve versioned contract and recovery, remove legacy rollback requirement only with independent recovery evidence |
| `autoDraft`, `loadGameConfiguration` in `C:\xampp\htdocs\includes\backend\src\Kernel.php` | Loads draft when active is present, otherwise calls ServerModes; adapter consumers include PlayerEditor, CharacterPanel, Character Market and Castle Siege composition | Migrate behavior consumers through existing contracts before retiring ServerModes runtime bridge |
| Compatibility bootstrap in `C:\xampp\htdocs\includes\webengine.php` | Skips legacy compatibility-file setup when runtime reports active | Independent bootstrap remains pending; invalid active state must never select compatibility fallback |
| `adapter`, `supports`, `commerceCompatibility`, `exportAutoDraft` in `C:\xampp\htdocs\includes\backend\src\Game\ServerModes.php` | Active draft supplies adapter; capability checks may additionally consult active CapabilityRegistry; Commerce compares family vocabulary; exporter freezes committed overrides, not pending edits, in an isolated subprocess | Preserve exported content/behavior; remove runtime profile/vocabulary and parallel capability authority only after affected caller/operation parity |
| `settings`, `stageLegacy`, `fromContract` in `C:\xampp\htdocs\includes\backend\src\Database\Universal\Commerce\CommerceGatewayFactory.php` | Active contract exclusively owns Commerce mappings/codecs; absent Commerce contract rejects; legacy business enable switch remains separate; importer stages disabled settings only | Keep economic toggles separate from compatibility; retire legacy mapping path after consumer migration, not by merging unrelated responsibilities |
| Draft routes in `C:\xampp\htdocs\includes\backend\src\Modules\SystemModule.php` | Create, autoconfigure, import, stage, inspect/check, migrate and activation routes use existing runtime; route registration uses admin boundary | Guards/audit ordering and full channel policy need separate review; no claim that admin registration alone proves owner/elevation/CSRF parity |
| Setup in `C:\xampp\htdocs\install\install.php`, `C:\xampp\htdocs\install\lib\SetupAccounts.php`, `C:\xampp\htdocs\install\lib\SetupRuntime.php` | Installer builds candidate draft/active values; account setup validates active mappings/target; setup runtime inspects staged settings | Installer activation/review semantics differ from runtime staging; characterize before unification; do not call installer during audit |
| `effectiveOverrides`, `bootFromCache`, `inspect`, `dataAccess` in `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDatabaseManager.php` | Reads universal_database.manual_overrides and discovered/cache mapping independently; can export constants and active capability registry | Needs active-draft precedence/translation design; cache/discovery must become evidence, not rival runtime mapping authority |
| `mapped`, `has`, `fingerprint`, `rankedGens` in `C:\xampp\htdocs\includes\backend\src\Game\Schema.php` | Explicit mapping then constants/defaults; fingerprint includes server_files; Gens supports stored rank, SPK thresholded dense and ordinal modes | Preserve all rank semantics while making requirements explicit; audit defaults/callers before removing them |

### Corrected search-map assumption

`C:\xampp\htdocs\includes\backend\src\Database\Universal\MappingResolver.php`
does **not** exist in the inspected tree, and the backend PHP symbol search found
no `class MappingResolver`. Earlier planning references were investigation hints,
not implemented components. Current inspected resolution responsibilities reside
in SemanticMapper, UniversalDatabaseManager, UniversalDataAccess and Game Schema.
Do not create a new resolver/registry solely to match the old filename.

### Bounded fix: present invalid active state must fail closed

Before this slice, `AutoDraftRuntime::enabled()` used `isset()`: an explicitly
stored `active: null` was treated as inactive and could select the legacy profile
path. It now checks key presence. Null/malformed active payloads fail domain
validation instead of falling through; malformed non-null draft containers reject.
Absent active keys and staged-only drafts retain their migration behavior.
`active()` normalizes malformed scalar payloads to the existing domain-validation
failure rather than leaking an array type error. No new contract version, registry,
activation, constants or installed configuration changes were introduced.

### Fixtures, negative evidence and recovery

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftAuthorityTest.php`
uses only a random temporary repository, no registered profiles or mapping files.
Its 36 checks cover absent/staged state; null, false, string, empty/incomplete array
active values; direct runtime, Kernel load, adapter bridge and Commerce consumers;
unchanged stored state after rejection; valid custom semantics and malformed
containers. The null regression was observed failing before the runtime fix.

`C:\xampp\htdocs\dev\tests\autodraft-runtime.php` additionally passed 158 checks
for export/runtime parity and profile-free creation. Existing Commerce gateway
fixtures passed 36 checks. These prove the bounded selection fix, not complete
profile independence or every consumer's fallback retirement.

Recovery is explicit operator correction/review through existing mechanisms;
invalid state is not silently erased or replaced. Repository-wide no-profile
proof, installer activation review, neutral schema evolution and persistent
revision history remain pending. Preserve current legitimate server support.

## Q1 continuation — capability bridge and mapping precedence (2026-10-28)

### Confirmed current mapping precedence — source audit, not migration

The methods below are in
`C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDatabaseManager.php`.

- `bootFromCache()` loads cached mappings/capabilities into a data-access instance
  and the static CapabilityRegistry. A database mismatch can invoke `sync()`;
  that path can perform discovery and is not necessarily zero-query.
- `inspect()` builds semantic mappings from catalog evidence and explicit/saved
  manual overrides. Without persistence it leaves runtime/cache unchanged. With
  persistence it updates cache, registry and data-access state.
- `sync()` may reuse cache if fingerprint and overrides match; otherwise it runs
  persisted inspection. `dataAccess()` reuses the in-memory instance first, then
  matching cache, otherwise creates an empty mapping with an empty registry.
- These paths do not currently derive a semantic projection from AutoDraftRuntime.
  Cache/manual/discovery precedence therefore remains a separate authority gap.
  Runtime target/cache validation and global registry lifetimes require more work.

`C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDataAccess.php`
resolves domain/column mappings before mapping constants, runtime constants and
fallbacks. Explicit semantic-domain gaps are denied by guarded reads; older helper
paths and mutation descriptors must be audited independently. Discovery mappings
also carry schema/database, currencies, offline systems and adapter recommendations.
Draft v1 catalogs alone are not a drop-in replacement for all of that information.
No mapping precedence or mutation/storage authority was changed in this slice.

### Bounded capability contract implemented

`supports()` in `C:\xampp\htdocs\includes\backend\src\Game\ServerModes.php`
previously consulted discovered flags even when `adapter()` came from the active
draft. A discovered denial could veto an explicit reviewed flag; discovered-only
or unknown capabilities could extend the draft through the legacy true default.

For the configured active ID (including implicit selection), `supports()` now
validates the active draft and reads its explicit capability flags exclusively.
Undeclared flags return false. The discovered registry cannot override or extend
that bridge decision. Invalid active contracts reject rather than selecting a
profile. Legacy-only selection and inspection of another explicit profile retain
their existing behavior. No new registry, version, constant or activation exists.

The confirmed direct production caller is the Castle Siege availability closure
in `C:\xampp\htdocs\includes\backend\src\Kernel.php`. This changes compatibility
selection, not authorization, economic rules or transaction semantics. It does
not replace `Game\Features`, SDK per-instance registries, or complete lifecycle
enforcement. Discovery can still supply diagnostics and future draft review inputs;
independent safety checks must not be removed to establish a single authority.

### Regression and remaining gates

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftAuthorityTest.php` now
covers conflicting global flags, denied/undeclared flags, configured-ID selection,
registry absence, preserved settings, other-profile inspection and inactive legacy
behavior. The reviewed-true/discovered-false case failed before the fix. Every
synthetic active state also exercises capability resolution's validation boundary.
Global registry state is restored after the owned temporary fixture.

Next: specify a versioned, loss-aware draft-to-semantic projection before changing
manager consumers. Inventory currency/storage descriptors, domain identity/schema,
column ownership and duplicate/inline table semantics; define missing/unknown
operation behavior and cache revision binding. Characterize discovery inspection
as evidence versus active runtime composition. Do not silently infer a vendor,
codec or mutation approval from a draft's table names or a cached adapter family.

## Q2 foundation — pure core-read projection (2026-10-28)

Implemented `AutoDraftRuntime::readProjection()` in
`C:\xampp\htdocs\includes\backend\src\Game\AutoDraftRuntime.php`. This extends
the existing contract owner; it is not another mapping registry. No production
caller, manager precedence, capability registry, schema cache or activation path
has been switched to it.

### Projection contract v1

- Input: a complete draft v1 accepted by the existing validator. This pure method
  does not compare against installed target settings or claim that input is active.
  A future runtime consumer must obtain/validate active state before projecting.
- Output: `version=1`, `scope=core_reads_only`, a `contract_revision` hash over the
  entire validated input, semantic `mapping.domains`, and `unprojected_keys`.
  Revision identity uses the existing Repository serializer: deterministic for
  the same array, but not canonical across reordered objects. Conservative rebuilds
  are acceptable; this is not a schema fingerprint or an activation revision log.
- Domains: account, online_status, account_character and character only. Roles
  derive from the existing SemanticMapper specifications, not table/vendor guesses.
  Column ownership must match the catalog group for its semantic table key.
- Absent domains and columns are explicit `missing` entries, preventing guarded
  SDK descriptors from selecting legacy fallback identifiers. Sharing a physical
  table across explicit semantic groups is preserved. Unknown keys remain reported
  as unprojected and are not silently claimed migrated.
- Connection aliases come directly from the validated catalog. Draft v1's existing
  dbo convention is explicit; a declared non-dbo or null schema rejects pending
  schema evolution. No physical database names, vendor family, inferred currencies,
  item formats, storage dimensions or mutation approvals are generated.
- No constants or global capabilities are exported; no services, connections,
  discovery, configuration writes, cache writes or installed activation occur.

### Verification boundary and remaining work

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftReadProjectionTest.php`
uses renamed custom tables/columns, catalog ownership, two-database qualification,
explicit missing roles/domains, shared physical tables, unsupported versions/schema,
revision changes and unchanged inputs/global constants. The existing SDK descriptor
is exercised with a connection factory that refuses every connection attempt.

Additional exported-variant descriptor parity (2026-10-28):
`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftProjectionParityTest.php`
passes 661 checks across all seven registered exports. It compares the four domains'
tables/routing/column ownership and missing roles, exercises fully renamed mappings
without provenance under one/two-database settings, rejects non-dbo schemas, and
accounts for all unprojected keys. No database is opened. The original custom
fixture separately covers shared physical tables. This is not installed database
evidence, inline vendor-storage behavior certification, or all-method SDK parity.

This does not establish parity for all SDK read methods;
several older methods still use legacy fallback helpers. It is not safe to inject
the projection into the manager globally yet. A read-only scope label is descriptive,
not write enforcement. Future consumers must enforce scope and reject uncovered
operations before resolving database work.

Opt-in reader foundation (2026-10-28): `ReadService::fromActiveDraft()` now validates
active target and projection scope and privately composes the existing SDK for its
two reads, with explicit reset capability and no global-default evaluation when the
instance flag exists. The isolated `C:\xampp\htdocs\dev\tests\draft-core-reads.php`
initially passed 32 checks with autoload traps for Features, ServerModes and manager, including
real route denial before lazy reader resolution. Production Kernel registration is
unchanged; this is not production migration or a general SDK write-isolation policy.
Lifetime hardening now requires the exact same Repository object for runtime and
connections, via `ConnectionProvider::usesConfiguration()` and
`AutoDraftRuntime::activeForReads()`. Before each opt-in operation, refresh active
state, validate target and compare the full captured contract revision. Retained
readers reject changed revisions/targets before connection resolution; rebuilding
is explicit. Unrelated settings/staged drafts and exact restoration remain accepted.
The fixture now passes 70 checks, including external-repository edits, retargeted
contracts and shared-connection reuse. This is pre-operation validation, not atomic
configuration/SQL locking, monotonic activation history, secret-cache refresh or a
complete connection snapshot. Legacy `active()` semantics remain unchanged.

Operation snapshot foundation (2026-10-28): `AutoDraftRuntime::readSnapshot()`
captures effective settings once and validates the active contract against them.
`ConnectionProvider::withSettingsSnapshot()` binds a clone for both connection
creation and qualification, clearing clone connections only. Opt-in ReadService
uses a fresh snapshot/SDK per operation and still rejects revision changes. Source
providers/legacy callers and production Kernel registration remain unchanged.
The fixture now passes 81 checks, including deterministic configuration/environment
mutation during connection creation and source/snapshot cache isolation. In-flight
reads retain the validated capture; next reads refresh/reject changed state. This
does not cancel in-flight reads or make activation atomic with SQL; existing private
secret caching and file-read policies are unchanged. No persistent cache binding.

### Projection identity and future cache acceptance (2026-10-28)

Implemented pure `cache_identity` in AutoDraftRuntime projection output:
`namespace=omnidragon.draft.read-projection`, `projection_version`, `scope`,
`contract_revision`, and `key=Repository::revisionOf(the preceding four fields)`.
The opt-in reader compares this identity on every operation. A future projection
version change must bump the version constant. Whole-input hashing preserves existing
Repository ordering behavior; reordered objects may conservatively invalidate.
Identity contains no credentials or physical connection settings. It does not
assert schema freshness, active state, read authorization or mutation readiness.

No persistent projection cache was added. Acceptance requirements before one is:

1. Validate active contract/target independently; rebuild expected projection and
   identity from that validated input, never trust identity supplied by cache alone.
2. Compare namespace/version/scope/revision and validate or compare projection payload;
   matching a copied key alone cannot authenticate cached mappings.
3. Keep schema fingerprint/evidence identity separate. Equal schema fingerprints
   do not permit reuse across contract edits; equal projection identity does not
   certify the installed schema. Do not cache operation connection snapshots.
4. Scope the envelope to core reads; reject legacy/unbound/wrong-scope entries as
   misses without falling back to discovery/profile mappings for an active draft.
5. Do not pass this envelope to SchemaCache's existing broad consumers. Review the
   persistence owner/path, corruption handling and concurrent writer behavior first.

### Remaining authority/fallback audit (bounded source review, 2026-10-28)

All paths below are under `C:\xampp\htdocs\includes\backend\src\`.

| Path / caller boundary | Current behavior and migration constraint |
| --- | --- |
| `Database\Universal\SchemaCache.php`, `read/write` | Version-1 discovery mapping/capability envelope keyed by schema fingerprint, with memory reuse. No draft identity/scope validation. Not an appropriate container for partial core-read mapping. |
| `Database\Universal\UniversalDatabaseManager.php`, `bootFromCache/inspect/sync/dataAccess` | Publishes global CapabilityRegistry and constructs broad SDK. Saved/manual overrides and schema fingerprint drive reuse; `dataAccess()` may create an empty mapping when uncached. Preserve until migrated caller parity; do not inject the draft projection globally. |
| `Game\Features.php`, `supports/limit` | Explicit false constant veto, then global registry flag, then constant/default. Character-slot limits prefer constants, then global metadata. It remains the global authority for every non-draft consumer; draft-scoped SDK reads no longer consult it, and an activated draft now applies explicit-deny semantics to every consumer that reads the published constants. See the draft-published capability and limit authority section below. |
| `Game\ServerModes.php`, `supports` | Configured active draft already uses validated explicit flags with undeclared deny; other-profile inspection/legacy path retains registry/default behavior. This bridge does not consolidate Features callers. The same explicit-deny semantics now also govern the draft-scoped SDK read path. |
| `Database\Universal\UniversalDataAccess.php`, constructor and capability decisions | Uses supplied capabilities or global registry/default. Opt-in reader supplies explicit private registry; broader callers require separate audit. Every capability decision now passes through one private decision point that also supports an authoritative registry; see the draft-scoped capability authority section below. |
| Same SDK, `updateCharacterStats`, `getMasterProgression`, `getGensInfo`, `getCastleSiegeState`, `buildCharacterSelectList` | Still evaluates Features defaults eagerly for applicable roles/domains. Summary resets have the earlier narrow fix only. Mutation/read business semantics differ; no blanket replacement authorized by this audit. |
| Same SDK, `domainConnection/domainTable/domainColumn/tryDomainColumn` | Connection/table/required-column fallbacks remain. Explicit missing column suppresses constant lookup in tryDomainColumn, but domainColumn may still choose its caller fallback. Guarded descriptors/core summaries preflight required roles; older reads need operation-specific negative fixtures. |
| `Game\RankingPresets.php`, `Game\KayitoAccountIdentity.php` | Representative global Features consumers cover ranking shape and account identity. Different responsibilities/security constraints; cannot change global precedence based on core-read tests. |
| `Game\PasswordCodec.php`, `fromConfig`/`sqlComparison` | Password format comes from the deployment configuration `SQL_PASSWORD_ENCRYPTION`, `SQL_ENABLE_MD5` and the `SQL_SHA256_SALT` secret; comparison case sensitivity comes from the ambient `case_sensitive_password` capability. Two authorities for one codec responsibility, and the activated draft owned neither even though its target already binds the password settings. The codec now accepts an explicit comparison decision and a draft-declared codec; see the draft codec contract section below. |

This is a bounded audit, not a complete application caller inventory or retirement
certificate. Follow remaining module/class callers before changing global authority.

### Master progression read characterization (2026-10-28)

`UniversalDataAccess::getMasterProgression()` now short-circuits global Features
evaluation for explicit instance flag or operation decisions (flag takes precedence).
No explicit decision retains the old global default. Matched explicit domains must
have reviewed name/master_level roles and a valid connection; no guessed required
identifier/routing fallback is accepted. Unavailable/disabled domain remains null,
successful-empty remains null, optional numeric outputs retain zero defaults and
driver failures propagate. Legacy no-explicit-domain constant path remains intact.

`C:\xampp\htdocs\dev\tests\master-progression-reads.php` passes 42 synthetic-driver
checks, isolated by a unit subprocess wrapper. It traps Features loading for explicit
paths, tests conflicting global flags/operation precedence, identifier/connection
rejection before resolution, parameterization, optional fields and legacy behavior.
Scoped direct-call search before adding tests found only the SDK definition under
includes/modules/tests/dev tests; dynamic/external consumers remain unproven.

This supersedes only the master-progression row's eager-default finding above.
Other listed methods remain unaudited at operation parity level. Draft projection
v1 still excludes master progression and ReadService still exposes only two reads.
No schema/type/storage/relationship approval or production composition is claimed.

### Gens relationship/query characterization (2026-10-28)

`C:\xampp\htdocs\dev\tests\gens-reads.php` passes 50 checks, with an isolated unit
wrapper. SQLite executes renamed name/index/same-table joins and rank windows;
exported query shapes cover all seven registered variants (unsupported Gens denied).
Stored native ranks bypass windows. Ordinal ranks partition by family and order
contribution descending, name ascending, with available Gens index as tie-breaker.
SPK mode uses dense contribution rank above strict 9999 threshold, otherwise zero.
Paired character/Gens indexes select index join even when Gens names are stale.

Only capability-default evaluation changed: explicit instance flag/operation avoids
global Features, flag still wins, absent instance decision retains legacy defaults.
Return types, query shape and relationships remain unchanged. The fixture traps
Features loading for explicit paths and covers denied/unavailable/empty/error paths.

Important characterized blockers, deliberately preserved:

- `Schema::has/mapped` may consult ambient constants for absent keys: an ambient
  rank key can change a supposedly supplied mapping's rank branch.
- A one-sided index declaration chooses name join, not an explicit incomplete state.
- `getGensInfo` passes mapping.constants to Schema: semantic table/column descriptors
  are not sufficient, and malformed logical routing still uses game fallback.
- Inline self-join success does not prove key uniqueness. Cross-database joins,
  schema qualification and installed SQL Server behavior are not certified here.

Gens remains outside draft projection v1 and guarded ReadService. Before adoption,
specify explicit relationship keys, rank semantics and closed identifier/routing
resolution. Keep legacy helper behavior until callers are migrated; direct-call
search alone does not exclude dynamic or third-party consumers.

Next: explicit Gens relationship/rank contract design and authorized reader
adoption review. Do not persist this
limited projection as an already complete mutation/storage mapping. Extend draft
schema/connection and currency/storage contracts only with loss-aware fixtures.

### Draft-scoped capability authority (2026-10-29)

`UniversalDataAccess` now has a single capability decision point. The ten
scattered call sites that read `Features::supports()` or the private registry
directly are replaced by one private `capability()` method:

- An explicit registry statement, flag or operation, always wins.
- An authoritative registry is the sole authority: a capability it does not
  declare is not supported, and no ambient constant or global registry is
  consulted for that decision.
- Every other caller keeps the legacy global default unchanged.

`CapabilityRegistry` gained an explicit `authoritative` marker exposed by
`isAuthoritative()`. The marker is deliberately absent from `toArray()`, so the
persisted schema-cache envelope shape does not change.

`ReadService::fromActiveDraft()` now builds the reader's registry from the
draft's full capability set and marks it authoritative. Previously it injected a
single hard-coded `resets` flag, so every other capability decision inside the
SDK silently inherited the ambient `WEBENGINE_GAME_CAPABILITIES` constant or the
global registry. The activated draft is now the sole capability authority for
its reads, matching the explicit-deny semantics already used by
`ServerModes::supports()` for an active draft.

This supersedes the `Features.php`, `ServerModes::supports` and
`UniversalDataAccess` constructor rows above for draft-scoped reads only. The
global `Features` precedence, the legacy registry path, the `ServerModes`
other-profile inspection path, `Features::limit()` and every caller that does
not supply an authoritative registry are unchanged.

Verified by `dev/tests/draft-capability-authority.php` (11 checks) with the
existing `dev/tests/draft-core-reads.php` (81 checks), master progression (42)
and Gens (50) fixtures. The new fixture was observed to fail against an
implementation without the authoritative branch: the SDK fell through to
`Features::supports()` and the global-fallback autoload trap fired, which is
the hidden fallback this section removes.

No schema, type, storage or relationship approval is claimed. No production
Kernel or manager change, activation, cache write, installed configuration
write, live SQL/HTTP/provider call or commit occurred.

Next: authorized reader adoption review, cache revision binding and the Gens
adoption gates remain open. The broader `Features` global consumers, including
`RankingPresets`, `PasswordCodec`, `KayitoAccountIdentity` and `PublicSite`
content, still require their own operation-level audit before any global
precedence change.

### Draft codec contract (2026-10-29)

The OmniDragon destination lists codecs among the responsibilities an activated
draft must own. The codec had two separate authorities and the draft owned
neither:

| Decision | Previous authority | Notes |
| --- | --- | --- |
| Password format | Deployment configuration `SQL_PASSWORD_ENCRYPTION`, the legacy `SQL_ENABLE_MD5` flag and the `SQL_SHA256_SALT` secret | The draft target already hashed these settings, so a password-configuration change already invalidated the draft, but the draft did not record the behavior it depended on. |
| Comparison case sensitivity | Ambient `case_sensitive_password` capability | No deployment configuration represented this decision at all. |

The draft contract now has an optional, validated `codec` section:

```json
"codec": { "password": { "mode": "wzmd5", "case_sensitive": false } }
```

`mode` uses the existing game password vocabulary `none`, `wzmd5`, `phpmd5` and
`sha256`. `case_sensitive` is an explicit boolean that replaces the ambient
capability default. The section never carries the salt: that stays deployment
secret material in environment or private configuration.

`AutoDraftRuntime::validate()` rejects an invalid codec section, including an
unknown key, a missing password section, an unknown password key, an unknown
mode, a missing comparison and a non-boolean comparison. A contract without the
section stays valid and keeps every legacy deployment decision, so existing
drafts and existing exports are unaffected.

`AutoDraftRuntime::codecContract()` resolves the declared behavior as pure data.
`PasswordCodec::fromConfig()` accepts an optional explicit comparison decision,
and `PasswordCodec::fromDraft()` builds the codec from the declared behavior.
A declared mode that contradicts the deployment is rejected rather than
silently changing how stored credentials are compared: the draft records the
reviewed behavior, it does not get to redefine the format that created the
stored credentials.

Verified by `dev/tests/draft-codec-contract.php` (18 checks) with the existing
`dev/tests/password-codec.php` (82 checks). The new fixture was observed to
fail against an implementation without the explicit codec decision: the codec
fell through to the ambient `Features::supports()` and the global-fallback
autoload trap fired, which is the hidden fallback this section removes.

Not claimed: no credential, stored hash, comparison result, login flow or
transaction changed. No production caller was rewired, so the deployment
configuration still builds every production codec today. Adopting the draft as
the codec authority for a real caller is an authorized change and remains
pending. The exporter does not yet emit a `codec` section, and the remaining
global `Features` consumers, including `RankingPresets`, `KayitoAccountIdentity`
and `PublicSite` content, still require their own operation-level audit.

### Draft-published capability and limit authority (2026-10-29)

The draft already published its capabilities and limits as the runtime
constants `WEBENGINE_GAME_CAPABILITIES` and `WEBENGINE_GAME_LIMITS`. The legacy
server profile branch publishes the same two constants from its own tables
file, and the two branches are mutually exclusive: an activated draft never
includes the legacy profile file.

The gap was that nothing recorded which branch published the constants, so
`Features` could not tell a draft from a legacy profile and applied legacy
precedence to both:

| Decision | Legacy profile precedence | Draft precedence required |
| --- | --- | --- |
| Capability declared false | veto | veto |
| Capability declared true | discovery registry may override it to false | the draft value stands |
| Capability not declared | falls back to the legacy default, which usually allows | not supported |
| Limit not declared | discovery metadata may supply it, such as the slot count | unset |

`AutoDraftRuntime::load()` now publishes `WEBENGINE_GAME_AUTHORITY` with the
draft constants, using the same conflict rule: a different already-defined
value aborts the switch instead of silently redefining it. `Features::supports()`
and `Features::limit()` apply draft explicit-deny semantics only when that
marker is present. A legacy profile publishes the same constants without the
marker and keeps every legacy precedence rule, so no legacy installation
changes.

Verified by `dev/tests/draft-feature-authority.php`, which runs three modes in
separate processes because PHP constants cannot be redefined: a legacy profile,
a draft with declared capabilities and limits, and a draft that declares no
character slot limit. The legacy mode asserts the veto, the discovery override,
the legacy default fallback, the published limit, the discovery slot count and
the unknown limit. The draft modes assert that the draft value is not overridden
in either direction, that an undeclared capability is not supported, that a
caller default cannot re-enable it, that the draft limit wins over the discovery
slot count, and that an undeclared limit stays unset.

The new fixture was observed to fail against an implementation without the
authoritative branch: the discovery registry overrode the declared draft
capability.

This is the last global `Features` precedence change recorded as open in the
remaining authority audit above, and it applies only once a draft is activated,
which is an explicit operator action. The consumers that read these constants
are unchanged and now inherit the draft's decision: ranking presets, the
player editor, public site content, guild member capacity, account credential
creation and the account identity adapter. Their individual operation-level
audits, including the dual-source `account_control_code` fallback in
`LegacyWorkflowRepository::createCredentials()`, remain open.

### Activation authority review (2026-10-29)

The draft-scoped capability authority and the draft-published capability and
limit authority both make a draft decision that the operator has to review
before activation, but the activation check reported only mappings, password
storage, Gens metadata and commerce. A draft that declared fewer capabilities
than its server supports would have silently disabled the difference, and the
"I have reviewed this profile" confirmation would not have shown it.

`AutoDraftRuntime::authorityReview()` now produces that review as pure data. It
compares the draft's declared capabilities and limits against the authority
actually in force, which is the published `WEBENGINE_GAME_CAPABILITIES` and
`WEBENGINE_GAME_LIMITS` constants. It never invents a legacy decision that is
not published: with no published authority there is no difference to report.

| Report field | Meaning |
| --- | --- |
| `capabilities.granted` | Capabilities the draft declares as supported. |
| `capabilities.denied` | Capabilities the current runtime grants and the draft explicitly disables. |
| `capabilities.omitted` | Capabilities the current runtime grants and the draft does not declare. These become unsupported after activation. |
| `capabilities.added` | Capabilities the draft grants and the current runtime does not. |
| `limits.granted` | Limits the draft declares. |
| `limits.omitted` | Published limits the draft does not declare. They become unset after activation. |
| `limits.changed` | Limits both declare with a different value. |

An omitted capability and an explicitly disabled one are reported separately,
because an omission is the silent case and a disablement is a reviewed
decision.

`AutoDraftRuntime::inspect()` carries the review as `authority` and exposes its
human-readable lines as `warnings`. The AdminCP universal draft panel and the
installer already render `warnings`, so the review reaches the operator without
a new surface. The installer review is the same report, so a setup that stages
a narrower draft shows the difference before it can be activated.

The review also reports a declared password codec next to the deployment
password format, and a declared codec that contradicts the deployment is an
inspection error, so the contradiction blocks activation instead of surfacing
at the first login.

Verified by `dev/tests/draft-authority-review.php` (19 checks), the isolated
unit wrapper `tests/CommerceCore/Unit/OmniDragonDraftAuthorityReviewTest.php`
and three added assertions in `dev/tests/server-mode-admin.php` (224 checks)
that prove the review warning is rendered as a visible, escaped list item on
the activation screen. The new fixture was observed to fail against an
implementation that does not carry the review in the report.

Not claimed: the review reports the draft's decisions against the authority in
force; it does not decide them, and it does not prove that a declared
capability matches the installed schema. The `account_control_code` dual-source
fallback and the `website_account_identity` site-strategy capability remain
open.

### Discovery registry and schema cache against an activated draft (2026-10-29)

The remaining duplicate authority is not a global constant, so it was audited
on its own. Two owners can still answer a question the activated draft owns:
the published discovery registry and the persisted schema cache.

| Owner | What it still owns under an activated draft | Overrules the draft? | Finding |
| --- | --- | --- | --- |
| `Database\Universal\UniversalDatabaseManager`, `dataAccess` and `bootFromCache` | The runtime mapping. The production SDK is still constructed from the cached discovery mapping, and the discovery registry is published as the active global registry. | **Yes, for the mapping.** | The semantic domains, the connection routing and the cached constants still come from discovery, while the draft owns the contract. The reader adoption and the storage adoption closed the SDK read path and the character storage container below; the ranking presets and the mutation gateway still resolve their mapping from the discovery. |
| `Database\Universal\UniversalStorageEngine`, `resolveContainerSpec` and the write ownership checks | The character container's table, columns and logical connection. | **Yes, before this entry.** | The container was resolved from the discovery roles even when an activated draft had reviewed the identifiers, so the write path addressed the inferred table and the inferred columns. Closed below for the character container. |
| `Game\Schema`, `mapped` and `Game\RankingPresets`, `generalColumns` and `definitions` | The identifiers a generated ranking preset addresses, and the verdict on which native fields exist. | **Yes, before this entry.** | The discovery constants were consulted before the runtime constant, so the discovery inference answered first and the draft's published mapping was ignored by the generator it was written for. Closed below for the domains the draft names. |
| `Database\Universal\UniversalMutationGateway`, the currency descriptors and the offline proof | The table, the columns and the currency descriptors a write addresses, and the identity that proves the account offline. | **Yes, before this entry.** | The write path resolved every identifier from the discovery, so an activated draft that had reviewed other identifiers was ignored by the operations that move money and stats, and the offline proof could describe another schema than the write it authorized. Closed below. |
| `Database\Universal\UniversalDataAccess`, `capability` | The capability decision for every SDK read that is gated on a capability. | **Yes, before this entry.** | The single decision point let an explicit registry statement win, so discovery evidence could grant a capability the activated draft denies. Closed below. |
| `Database\Universal\SchemaCache`, `read` and `write` | The persisted discovery envelope: fingerprint, mapping, capabilities and manual overrides. | No | The cache is evidence, not a runtime authority. It carries no draft identity, scope or revision, so it cannot answer a draft decision; it only describes the schema a scan observed. Binding it to a draft revision is the separate cache binding gate. |
| `Game\Features`, `supports` and `limit` | Nothing under a draft. | No | The published draft constants already win and the discovery registry is not consulted. |
| `Game\ServerModes`, `supports` | Nothing for the active profile under a draft. | No | The active draft's validated flags are the only answer; other-profile inspection keeps the legacy path. |
| The published global registry as a whole | The item format, the storage and commerce readiness, the serial allocator and the transaction safety evidence. | No | The draft does not express format or readiness evidence, so the registry keeps it. Those are observations about the schema, not a second answer to a draft decision. |

The SDK's capability decision point was closed. Under an activated draft, a
discovery registry can no longer grant a capability the draft denies. It may
still deny one the draft grants, because the runtime mapping is not yet the
draft's own mapping, and that direction fails closed instead of querying a
mapping the draft did not declare. The published marker is read as a global
constant before the global capability authority is loaded, so a caller that
already holds an explicit registry decision still never evaluates the ambient
global authority. That is the invariant the operation fixtures protect, and a
legacy installation keeps every previous decision.

Verified by `dev/tests/draft-discovery-registry-authority.php` (four isolated
modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftDiscoveryRegistryAuthorityTest.php`.
The fixture was observed to fail against the previous decision point with the
discovery registry granting a capability the activated draft denies.

Not claimed: the production SDK still reads the discovery mapping, the
discovery domains and the cached constants under an activated draft. The
mapping half of this authority therefore remains open and is the authorized
reader adoption gate, which needs an affected-caller migration and a cache
envelope bound to the draft revision. No draft was activated, no installed
configuration changed, and no installed HTTP, SQL or provider call occurred.

### Item format and inventory geometry authority (2026-10-29)

The item codec and the binary cell width are a responsibility outside the
capability vocabulary, and they carry byte and placement integrity. They were
audited on their own.

| Owner | What it decides | Source | Finding |
| --- | --- | --- | --- |
| `Database\Universal\UniversalStorageEngine`, `resolveContainerSpec` | The cell width, the codec and the grid used by every inventory, equipment and warehouse read and write. | The capability registry's item format. | **Duplicate owner.** The registry's format was the only source here, so the reviewed commerce contract did not reach the storage path. |
| `Character\Armory::runtimeMetadata` | The public equipment format and geometry. | The capability registry's item format. | The same duplicate, on the read side of the same bytes. |
| `Character\Armory::commerceMetadata` and `CommerceGatewayFactory::settings` | The same facts for the commerce path. | The commerce contract, which an activated draft owns. | Already correct. Under a draft the commerce contract replaces the module settings entirely, so this path and the public armory agreed and the storage path did not. |
| `Database\Universal\CapabilityDetector`, `inferItemBinaryFormat` | The discovery item format. | An inference from the adapter family, with the measured column sizes. | The width is an inference and not a measurement. It can disagree with a verified contract, while the column sizes are measurements that stay evidence. |

The activated draft now owns the item codec and the width. The commerce
contract already declared the reviewed `item_bytes`, `codec` and
`codec_layout`, and its activation review already verifies the width against
the live column length, so the contract is the stronger evidence. The runtime
publishes the declared format, and the capability registry reports it as the
effective item format while the discovery inference and the measured column
sizes stay evidence. The persisted registry envelope is unchanged, so the
cache still records what the scan observed.

The consequence is that the storage path, the public armory and the commerce
gateway resolve one binary cell width under an activated draft. Before this
entry the storage path could size a grid from the adapter-family inference
while the public armory decoded with the reviewed width, and a width that
divides the column length evenly would have passed the existing geometry
check and mis-sized the grid.

Verified by `dev/tests/draft-item-format-authority.php` (7 checks plus three
isolated runtime modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftItemFormatAuthorityTest.php`. The
fixture was observed to fail against the previous registry accessor with the
activated draft losing the item width to the discovery inference.

Not claimed: the storage path still resolves its table and column mapping from
the discovery mapping, so the mapping half of the discovery authority remains
open. The serial allocator, the warehouse chunking and the salt remain Commerce
Core and deployment concerns, and the draft does not own them. A contract
without a commerce section declares no item format and keeps every deployment
decision, and the commerce path rejects such a contract on its own. No draft
was activated, no installed configuration changed, and no installed HTTP, SQL
or provider call occurred.

## Q1 acceptance inventory (2026-10-29)

The delivery plan closes Q1 when the selected responsibilities have an owner, a
behavior union, their consumers, their evidence gaps, their parity and
security tests and explicit retirement conditions. This is that record for the
responsibilities audited so far. It is an inventory of decided ownership, not a
release certificate and not a retirement certificate.

| Responsibility | Owner under an activated draft | Status |
| --- | --- | --- |
| Capability decisions | The published draft capabilities | Closed |
| The SDK capability decision | The draft, with the discovery registry able to deny | Closed, one direction open by design |
| The password comparison decision | The draft's codec contract | Closed |
| The password format | The deployment configuration | Deliberately not the draft's |
| The account control-code column | The draft's mapping | Closed |
| The item codec and cell width | The draft's commerce contract | Closed |
| The character slot count | The draft's published limit | Closed |
| The runtime mapping, the connection routing and the cached constants | The discovery mapping | **Closed for the runtime mapping**: the SDK read path, the schema cache envelope, the character storage container, the warehouse containers the draft names, the ranking presets and the write path follow the draft |
| The currency vocabulary and the currency descriptor | The shared vocabulary, with the reviewed mapping owning the identifiers | Closed: one owner resolves a currency for the read path and the write path |
| The character storage container | The draft's reviewed mapping, with the discovery measurements as evidence | Closed for the character container |
| The warehouse storage containers | The draft's reviewed storage declaration, with the discovery measurements as evidence | Closed for the containers the draft names, in both creation paths; a container the draft does not name stays with the discovery |
| The schema cache envelope | The discovery scan, bound to the contract that produced it | Closed, the cache binding gate |
| The Gens relationship contract | The draft's Gens contract | Closed for the read decision and its evidence gate; the freshness, referential integrity and installed SQL Server dimensions stay open |
| The display content | The draft's content section | Closed |
| The commerce feature toggles and the SDK mutation policy | Commerce Core and the deployment | Deliberately not the draft's |
| The salt, the serial allocator and the warehouse chunking | The deployment and Commerce Core | Deliberately not the draft's |
| The website's own settings | The site module | Deliberately not the draft's |

### Selected responsibilities in detail

**The capability decision.** Owner: the published draft capabilities. Behavior
union: a legacy profile publishes the same constants without the marker and
keeps the discovery registry and the legacy defaults; an activated draft denies
an undeclared capability and cannot be overridden in either direction.
Consumers: the ranking presets, the player editor, the public site content,
the guild member capacity, the account credential creation and the account
identity adapter. Evidence gap: the review reports the difference against the
authority in force and does not prove that a declared capability matches the
installed schema. Tests: `dev/tests/draft-feature-authority.php`,
`draft-capability-authority.php`, `draft-authority-review.php` and
`server-mode-admin.php`. Retirement condition: the legacy branch may be
removed only when an activated draft is the only supported configuration and
no installation still boots a legacy profile.

**The SDK capability decision.** Owner: the draft. Behavior union: an
authoritative registry is the sole authority and denies what it does not
declare; a discovery registry is evidence, so it can deny what the draft grants
but never grant what the draft denies. Consumers: every SDK read gated on a
capability, including the reset summary, the master progression, the Gens
summary and the Castle Siege state. Evidence gap: the runtime mapping is still
the discovery mapping, so the SDK is a transitional reader. Tests:
`dev/tests/draft-capability-authority.php` and
`draft-discovery-registry-authority.php`. Retirement condition: the discovery
registry may not answer a capability decision once the SDK reads the draft's
mapping, which is the reader adoption gate.

**The password comparison decision.** Owner: the draft's codec contract.
Behavior union: the deployment configuration owns the stored format and the
draft may only confirm it; the comparison is the draft's reviewed decision, and
a contract that states both the codec and the capability differently is
rejected. Consumers: the credential creation, the login comparison and the
password change. Behavior union addendum: the exporter states the effective
runtime decision, so an exported draft no longer keeps the legacy comparison
default. Evidence gap: a contract that was written by hand, or produced before
this change, still carries no codec section and keeps the legacy decision.
Tests: `dev/tests/draft-codec-contract.php`, `draft-credential-authority.php`,
`draft-export-codec.php` and `password-codec.php`. Retirement condition: the
ambient capability default may not answer a comparison once every contract in
the field carries a codec section.

**The password format.** Owner: the deployment configuration, deliberately.
Behavior union: a draft may declare the mode it reviewed and must match the
deployment, and a contradiction blocks activation instead of changing how
stored credentials are compared. Consumers: the credential creation, the login
comparison, the password change and the activation review. Evidence gap: none
recorded; this is a separate responsibility and not a duplicate. Tests:
`dev/tests/password-codec.php` and `draft-codec-contract.php`. Retirement
condition: none. The draft records the reviewed behavior and never redefines
the format that created the stored credentials.

**The account control-code column.** Owner: the draft's mapping. Behavior
union: a legacy profile keeps its capability and constant precedence; an
activated draft owns the fact once and cannot add a column it did not map.
Consumers: the account credential creation. Evidence gap: a denied capability
with a mapped column remains representable, and the mapping is schema evidence
while the write keeps the column the schema has. Tests:
`dev/tests/draft-credential-authority.php` and
`account-workflow-repositories.php`. Retirement condition: the published
capability may not answer the column decision once no legacy profile remains.

**The item codec and cell width.** Owner: the draft's commerce contract.
Behavior union: the discovery inference and the measured column sizes stay
evidence; the reviewed width governs the storage path, the public armory and
the commerce gateway alike, and the native Kayito decoder may only be used
when it agrees with the published width. Consumers: the storage engine, the
public armory, the character market, the commerce gateway and the native
decoder. Evidence gap: the storage path still resolves its table and column
mapping from the discovery mapping, and the exporter still emits no declared
item format, so a migrated profile keeps the discovered width. Tests:
`dev/tests/draft-item-format-authority.php`,
`dev/tests/draft-item-width-authority.php`,
`dev/tests/draft-item-format-consistency.php`,
`dev/tests/draft-item-format-review.php` and the commerce fixtures. The
declared width and the declared codec are one fact with one owner, the codec
catalog, and a contract that states them differently is rejected before it can
be activated. Retirement condition: the discovery inference may not decide a
cell width once the storage path reads the draft's mapping and the exporter
emits the reviewed commerce section. The exporter deliberately states no item
format, because only the reviewed commerce contract carries the evidence that
authorizes a format; the activation review states the decision and reports a
replaced or dropped format.

**The character slot count.** Owner: the draft's published limit. Behavior
union: a legacy installation keeps the discovered count; a draft that declares
the limit owns it, and a draft that declares none keeps the discovered count.
Consumers: the storage compatibility report and the published limit query.
Evidence gap: no consumer currently enforces the limit, so it is a reported
ceiling rather than an enforced one. Tests:
`dev/tests/draft-slot-limit-authority.php`. Retirement condition: the
discovered count may not answer the slot count once the draft's limit is
always declared.

**The runtime mapping, the connection routing and the cached constants.**
Owner: **not yet the draft.** Behavior union: the SDK still reads the
discovery mapping, the discovery domains and the cached constants, while the
draft owns the contract and the legacy constants. Consumers: the SDK reads,
the ranking presets through the ranking schema and the storage engine.
Evidence gap: the SDK read path, the character storage container, the
ranking presets and the write path are migrated; only the warehouse
containers stay with the discovery. The cache envelope is bound to the
contract that produced it, so evidence from another contract is not served. Tests:
`dev/tests/draft-reader-adoption.php` covers the migrated SDK,
`dev/tests/draft-cache-binding.php` covers the bound envelope,
`dev/tests/draft-storage-adoption.php` covers the migrated storage
container, `dev/tests/draft-ranking-adoption.php` covers the migrated
ranking presets and `dev/tests/draft-mutation-adoption.php` covers
the migrated write path; the existing SDK and ranking fixtures describe the
current behavior of the callers that are not migrated yet. Retirement
condition: the affected callers must be migrated with parity evidence before
the discovery mapping may be retired. This is the authorized reader adoption
gate, and it is closed for the runtime mapping; the warehouse containers stay
with the discovery because the draft vocabulary has no name for them.

**The warehouse storage containers.** Owner: the draft's reviewed storage
declaration, with the discovery measurements as evidence. Behavior union: a
legacy installation keeps the discovered containers; a draft that names no
container keeps them as well, because the draft says nothing about them; a
draft that names a container owns its table, its columns and its connection,
and the discovery never fills a gap inside a reviewed container. The character
container keeps the shared role vocabulary, because the character table has a
runtime constant; the warehouse containers have none, so the draft names them
explicitly. Consumers: the storage engine's container resolution, the storage
read path and the storage write gate. Evidence gap: the column width is a
measurement of the reviewed column in the reviewed table, so a reviewed column
the discovery never measured has no evidence and the write gate stays closed;
the migration names the containers it measured, so a draft migrated from a
server profile carries the reviewed identifiers of its warehouse, while an
export whose evidence cannot be read keeps the discovered containers.
Tests: `dev/tests/draft-warehouse-adoption.php` covers the declaration and the
adoption, `dev/tests/draft-storage-translation.php` covers the translation and
the container ownership, `dev/tests/draft-profile-translation.php` covers the
migration translation, `dev/tests/draft-storage-adoption.php` covers the
character container. Retirement condition: the discovered warehouse containers
may not answer beside a reviewed container, and the discovery inference may
only be retired once every migrated draft names its containers.

**The Gens relationship contract.** Owner: the draft's Gens contract. Behavior
union: a legacy installation keeps the legacy Gens query; a draft that
declares no Gens read keeps it as well, because the draft says nothing about
Gens; a draft that declares the relationship owns the whole read - its
connection, its identifiers, its layout, its keys and its rank semantics - and
the legacy inference never runs beside it. Consumers: the SDK Gens read
(`UniversalDataAccess::getGensInfo()`), the opt-in snapshot-bound reader
(`activeDraftGensReader()`) and the activation review that validates the
declaration. Evidence gap: a declaration is not evidence. The reviewed read
executes only with approved relationship evidence - the verified unique keys
and the collations of the compared columns - bound to the same contract
revision, target, connection and metadata revision as the read. Freshness,
referential integrity, parameter collation, collector authenticity and the
installed SQL Server execution stay unverified. Tests:
`dev/tests/draft-gens-adoption.php` covers the adoption and the evidence gate,
`dev/tests/gens-read-contract.php` covers the pure plan and
`dev/tests/draft-gens-reads.php` the opt-in reader. Retirement condition: the
legacy Gens query may not run beside the reviewed contract, and the reviewed
read may not run without approved evidence, before the legacy inference is
retired. This is the Gens adoption gate, and it is closed for the read
decision and its evidence gate.

### What the published contract is

The draft publishes its reviewed decisions as global constants, and
`Game\PublishedAuthority` is the only reader of them: the authority marker,
the capabilities, the limits and the item format. Every consumer that needs a
published decision reads it there, so the marker and the values have one owner
and a legacy profile keeps its previous behavior. The persisted registry
envelope is unchanged, so the schema cache still records what the scan
observed rather than what the draft decided.

### Remaining global capability consumer audit (2026-10-29)

Every remaining consumer of the global `Features` capability and limit
constants was read at operation level, so the two items the previous entry
left open are now classified instead of listed. The constants an activated
draft publishes are already the sole authority for the draft branch; the audit
asked a narrower question: does any consumer resolve that decision with a
second source that the draft does not own?

| Consumer | Decision it reads | Second source | Finding |
| --- | --- | --- | --- |
| `Account\LegacyWorkflowRepository::createCredentials` | `account_control_code` | `defined('_CLMN_CTLCODE_')` | **Duplicate authority.** The published capability and the mapped column are one schema fact, and the account write resolved them with an unconditional `or`. A draft that granted the capability without mapping the column wrote a reference to an undefined constant. Closed below. |
| `Game\PasswordCodec::sqlComparison`, `classes\class.common.php` (login and password change) | `case_sensitive_password` | the ambient capability only | **Duplicate declaration.** The draft could declare `codec.password.case_sensitive` and the runtime still read the capability, so the reviewed codec decision was inert. Closed below. |
| `Game\KayitoAccountIdentity::enabled` | `website_account_identity` | none | **No duplicate authority.** The draft branch returns the declared value and denies an undeclared capability, and the legacy branch keeps the profile constant. The residual is deployment evidence, not a second authority: the decision executes `dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT`, and the absence of that procedure is not a capability question. The activation review already reports the grant, and `AutoDraftRuntime::inspect` already rejects a grant that splits the account and game databases. |
| `Game\RankingPresets` | `leadership`, `master_progression`, `gens`, `guild_unions`, `modern_event_rankings`, `event_weekly_scores` | `$discovered` | **Not a duplicate.** `$discovered` reports whether the ranking schema owns the event tables, which is evidence about the ranking schema rather than a second answer to a game capability question. The capability remains the fallback when no ranking evidence exists. |
| `classes\class.profiles.php` (3), `classes\class.guilds.php` (4), `modules\usercp\guilds.php`, `modules\usercp\guilds\manage.php`, `admincp\inc\player-editor.php`, `Admin\PlayerEditor` (3), `PublicSite\Content` (3), `PublicSite\Profiles` | capability gates and limits | mapping constants and column checks | **No duplicate authority.** Every constant check is an `and` condition, so a draft denial wins and the constant only narrows a granted capability to the schema that actually exists. No consumer resolves a decision with an unconditional fallback. |

This is a source-level audit of the global constant consumers, not a complete
application caller inventory or a retirement certificate. The opt-in draft
reader, the schema cache and the discovery registry remain separate subjects.

### Credential authority: one owner per credential decision (2026-10-29)

The two duplicate sources above were closed in the existing owners, without a
new registry, a new consumer and no change to a legacy installation.

The password comparison decision had two draft-declared expressions. The
codec section is the reviewed decision, and the `case_sensitive_password`
capability is the same decision in the legacy vocabulary. A contract that
declared both differently was accepted and the capability silently won, so
`AutoDraftRuntime::validate()` now rejects it as ambiguous evidence. A contract
that declares only the codec stays valid, and the capabilities the draft
publishes now follow the reviewed codec through
`AutoDraftRuntime::effectiveCapabilities()`. The activation review compares the
capabilities the draft would publish rather than its raw declaration, so the
operator sees the decision that actually applies. `PasswordCodec::sqlComparison`
and both `class.common.php` comparison sites read the published capability and
therefore follow the draft without any production caller being rewired.

The account control-code column had one fact and two owners. Under an activated
draft the column is owned by the draft's own mapping, so the published
capability can no longer add a column the draft did not map, and the account
write can no longer reference an undefined constant. A legacy profile keeps its
existing precedence, because it has no contract to arbitrate the two sources.
`AutoDraftRuntime::validate()` additionally rejects a contract that grants the
capability without mapping the column, so the contradiction cannot be
activated in the first place.

Verified by `dev/tests/draft-credential-authority.php` (10 parent checks plus
five isolated runtime modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftCredentialAuthorityTest.php`. The
fixture was observed to fail against the previous runtime decision with
`Undefined constant "_CLMN_CTLCODE_"` in the account write.

Not claimed: the deployment configuration remains the authority for the
password format itself, because a draft may only confirm how existing stored
credentials were created. At this point the exporter did not emit a `codec`
section, so an exported draft kept the legacy comparison decision; that gap
was closed later in this document, in "Exported draft codec authority". A
denied control-code
capability with a mapped column remains representable and is reported by the
activation review; the mapped column is schema evidence and the write keeps the
column the schema has. No draft was activated, no installed configuration
changed, and no installed HTTP, SQL or provider call occurred.

### Exported draft codec authority (2026-10-29)

The Q1 acceptance inventory recorded the exporter gap as an open item: an
exported draft carried no `codec` section, so it kept the legacy comparison
decision and the legacy default answered the question instead of the
reviewed contract. This section closes that gap in the existing owner, with no
new registry and no change to a legacy installation.

The decision itself was audited before it was emitted. `case_sensitive_password`
is produced by exactly one source, the profile capability constant, and
`CapabilityDetector` never produces it. The legacy resolution therefore cannot
be vetoed by discovery: a profile that declares the capability answers with
its declared value, and a profile that declares nothing answers with the
default `false`. That is a stable decision, so the exporter states it instead
of leaving it to the default.

`ServerModes::exportAutoDraft()` now records the effective runtime decision in
the exported contract: the deployment password format is resolved through
`PasswordCodec::fromConfig()`, the comparison decision is read from the
exported capabilities, and both are written as a `codec.password` section. The
section carries the reviewed mode and the reviewed comparison only. The salt
never travels with a contract; it stays deployment secret material.

The comparison decision is also written into the exported capabilities, so the
contract and the capabilities the runtime publishes from it cannot disagree.
The existing runtime-parity fixture compares the published capabilities with
the exported contract for every registered profile, and that comparison would
have failed if the codec section and the capability vocabulary described two
different answers.

An unresolvable deployment format is not a migration failure. The export then
carries no codec section and keeps the legacy comparison decision, exactly as
before, and the activation check reports the deployment that cannot satisfy a
reviewed contract. A deployment that changed after the export is rejected by
`PasswordCodec::fromDraft()`, so an activated draft cannot silently compare
stored credentials with another format.

Verified by `dev/tests/draft-export-codec.php` (**26 checks**, including four
isolated runtime boots) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftExportCodecTest.php`. The fixture was
observed to fail against the previous exporter decision with
`FAIL: The export records the deployment password format.` It proves that a
profile that declares the comparison keeps it, that a profile that declares
nothing exports the legacy default explicitly, that the salt never travels,
that a changed deployment is rejected, that an unresolvable format skips the
section without failing the migration, and that a legacy boot and an activated
draft boot of the same profile resolve the same comparison decision and the
same password format in separate processes.

Not claimed: the deployment configuration remains the authority for the
password format itself, and the exporter only records what the deployment
already says. The exported contract does not own the salt, the stored
credentials, the account write or the login flow; it states the reviewed
comparison so that the runtime reads one decision instead of two. The exporter
still emits no declared item format, which is the remaining half of this gap.
No draft was activated, no installed configuration changed, and no installed
HTTP, SQL or provider call occurred.

### Item width authority for the public armory and the native decoder (2026-10-29)

The item format slice closed the item codec and the binary cell width for the
storage path, the commerce gateway and the registry accessors. Two consumers
still answered the width on their own, and the audit found them here.

| Consumer | Decision it read | Second source | Finding |
| --- | --- | --- | --- |
| `Character\Armory::runtimeMetadata` | the item codec and the cell width | the adapter's `inventory_format === 'kayito97k'` branch | **Duplicate authority.** The native branch returned `kayito97k-10` and its own geometry before the published format was consulted, so an activated draft that published another width was ignored by the public armory and by the character market snapshots. Closed below. |
| `Game\InventoryFormats::layout` | the binary cell width | the native decoder's fixed ten byte cells | **Same decision, two owners.** The native decoder only understands ten byte cells of the Kayito family, so it may only be used when the published width agrees. Closed below. |
| `Game\InventoryFormats::isKayito` | the decoder family | the adapter | **Not a duplicate authority.** Choosing the native Kayito decoder family is a deployment decision about which decoder applies. It stays with the deployment; only the cell width moves to the reviewed contract. |

The armory now reads the published format first. Under an activated draft that
publishes an item format, the native branch may only be used when it agrees
with the published contract: the native family is ten byte cells of
`kayito97k-10`, and a draft that publishes another width or another codec
family is rejected instead of being overridden by the deployment branch. The
published layout id reaches the armory, so a snapshot records the reviewed
layout rather than a hardcoded null. The native geometry stays with the
decoder family, because the column size of the native profile is a property of
that profile and not a published decision.

The native decoder follows the same rule. `InventoryFormats::layout()` checks
the published width and codec before it returns its ten byte cells, so a draft
that publishes a width the native decoder cannot read fails closed instead of
splitting a blob into the wrong cells. A draft that publishes no item format
keeps every previous decision, and a legacy installation is unchanged. The
reader is loaded explicitly in that file because the native decoder fixtures
require it directly without the backend autoloader, exactly as `Features`
already does.

Verified by `dev/tests/draft-item-width-authority.php` (**four isolated
authorities**, each with its own checks) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftItemWidthAuthorityTest.php`. The
fixture was observed to fail against the previous decision with
`FAIL: The published layout id reaches the public armory.` It proves that a
legacy profile keeps the native codec, layout and column size, that a
published ten byte format reaches the armory and the native decoder, that the
measured column sizes stay with the discovery evidence, that a contradicting
published width is rejected by both consumers, and that a draft without an
item format keeps every previous decision. The existing native decoder fixture
`dev/tests/kayito-inventory.php` (**1,212 checks**) passes unchanged.

Not claimed: the exported draft still declares no item format, so a migrated
profile keeps the discovered width until the exporter emits the reviewed
commerce section. The native decoder family is still chosen by the
deployment, and the warehouse chunking, the serial allocator and the trade
rules stay Commerce Core concerns. No production caller was rewired, no draft
was activated, no installed configuration changed, and no installed HTTP, SQL
or provider call occurred.

### One cell width owner, and a declared item format that cannot contradict itself (2026-10-29)

The item format slice closed the codec and the width for the runtime, but the
audit of the *declaration* found that the cell width still had more than one
owner and that a contract could state two different answers.

| Owner of "how wide is this codec" | Form of the fact | Finding |
| --- | --- | --- |
| `Database\Universal\ItemCodecFramework::byteWidthForCodec` | a normalization table and a width table | The framework's own copy. It is the owner every decoder asks, so it stayed the reference implementation. |
| `CommerceCore\Config\Settings::validate` | a local `$widths` map | **Duplicate owner.** A second copy of the same table inside the settings validator. It agreed with the framework, and nothing kept it agreeing. |
| `Game\AutoDraftRuntime::itemFormatContract` | a hardcoded allowed width list | **Duplicate owner, and the dangerous one.** The list said which widths may be declared, but nothing said the declared width had to be the width of the declared codec. |

The consequence was a contract that activated and then broke the runtime. A
draft whose commerce section declared `item_bytes` 10 and the codec
`muemu-16` passed `AutoDraftRuntime::validate()`, passed the staging check and
passed the activation check, because none of them asked whether the two
statements agreed. It was only read back at runtime that the published format
contradicted itself: the public armory decodes with the width of the codec, so
it read sixteen byte cells, while the published `item_bytes` said ten and the
native decoder split ten byte cells. Two widths came out of one contract, and
the contradiction surfaced after the activation instead of before it.

The cell width now has one owner. `ZendaMod\CommerceCore\Domain\Items\ItemCodecCatalog`
holds the canonical identifier of every codec and the width of every codec,
in the package that owns the codec implementations themselves. The framework
delegates to it, the Commerce Core settings validator delegates to it, and the
public API of both is unchanged, so no caller was rewired. The catalog lives
in the CommerceCore package because that package must not gain a dependency on
the backend, and the backend already depends on CommerceCore.

The draft contract now validates the declaration itself. A declared item
format must name a codec the catalog knows, and the declared width must be the
width of that codec; anything else is ambiguous evidence and fails closed. The
check runs inside `AutoDraftRuntime::validate()`, which is what staging,
checking and activating all call, so a contradiction is rejected before it can
be stored and never reaches an activated runtime. The published format carries
the canonical identifier, so a contract, a setting and a decoder speak one
vocabulary even when a contract declares an alias.

What deliberately did not move: a profile that disagrees with the declared
format is not a width contradiction. A `kayito97k` profile that declares a
custom sixteen byte format is a legitimate configuration whose *write*
capability Commerce Core revokes, because writing the native cell layout
would corrupt the storage. That decision stays with the Commerce Core
mapping validator; only the width of a declared codec was consolidated.

Verified by `dev/tests/draft-item-format-consistency.php` (**40 checks**,
including one isolated runtime boot) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftItemFormatConsistencyTest.php`. The
fixture was observed to fail against the previous validation with
`FAIL: A contradictory declared item format is rejected by validation.` It
proves that the catalog owns the vocabulary and the width, that the framework
and the commerce settings read the same owner, that a consistent declaration
is accepted and published canonically, that a contradictory, an unknown, an
untyped and an unimplemented width are all rejected, that a contradictory
draft is never stored, and that the activated runtime publishes the canonical
identifier. The existing `dev/tests/draft-item-format-authority.php` (7
checks), `dev/tests/universal-database-core.php` (115 checks) and
`dev/tests/autodraft-runtime.php` (158 checks) fixtures pass unchanged.

Not claimed: the exporter still emits no declared item format, so a migrated
profile keeps the discovered width until the exporter emits the reviewed
commerce section. The discovery inference, the measured column sizes, the
warehouse chunking, the serial allocator and the trade rules keep their
existing owners. No production caller was rewired, no draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### Where an item format may be declared, and the review that shows it (2026-10-29)

The exporter gap had one question left: the exporter emits no item format, so
may it? The answer decides where a format may be declared at all, and this
section records it.

The reviewed commerce contract is the only place a format may be declared.
The Commerce Core settings carry the review record that authorizes native
writes: a declared format needs a verified flag and a written evidence note,
and the mapping validator revokes the write capability when the evidence is
missing. The migration path has no such record. It can read the deployment
profile and the discovery inference, and neither is a review: the inference is
evidence about a schema, and the deployment profile is a profile. A migration
that stated a format would promote evidence into authority, which is the one
thing this inventory has refused to do in every other slice.

So the exporter deliberately states no item format, and the commerce import
remains the path that declares one. That decision has a consequence, and the
consequence was invisible: a migrated draft may be activated without ever
declaring a format, and the discovery inference then keeps deciding the cell
width. The operator saw the capability difference and the limit difference
before activating, and the one decision that determines how every stored item
blob is read was not in the review at all.

The activation review now states the item format decision. It reports what
the draft declares, what the current runtime publishes, and whether the
difference replaces or drops the published format, and it warns when it does.
The warnings use the vocabulary of the capability and limit review, so an
omitted format and a changed format read the same way as an omitted
capability and a changed limit. A draft that declares nothing and a runtime
that publishes nothing report no difference, exactly as the rest of the
review does, so a first migration is not buried in warnings that name no
change.

The review also stopped reading the published constants itself. It read the
capabilities, the limits and now the item format from the raw constants, which
was the last reader that answered from a second source. It reads them through
`Game\PublishedAuthority` now, and so does the isolated export subprocess. The
published constants have exactly one reader and two publishers: the activated
draft runtime and the legacy adapter profile.

| Consumer | Decision it reads | Second source | Finding |
| --- | --- | --- | --- |
| `Game\AutoDraftRuntime::authorityReview` | the published capabilities, limits and item format | the raw constants | **Duplicate reader.** The review answered from the constants instead of the one reader, so a published value could be read two ways. Closed below. |
| `backend\resources\runtime-export.php` | the deployed adapter's capabilities and limits | the raw constants | **Duplicate reader.** The isolated export subprocess read the same constants directly. Closed below. |
| `admincp\inc\autodraft` | the review result | none | **No duplicate authority.** The screen renders the review warnings and the technical report, so the new item format decision reaches the operator without a new channel. |

The isolated installer package follows the dependency the draft runtime now
has: it ships the published authority reader and the codec catalog, because
the draft runtime validates a declared format against the catalog and reads
the published values through the reader.

Verified by `dev/tests/draft-item-format-review.php` (**20 checks**) with the
subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftItemFormatReviewTest.php`. The
fixture was observed to fail against the previous review with
`FAIL: The review states that the draft declares an item format.` It proves
that the review states the declared width and codec, that it reports the
published width, that a replaced format is reported as a change and a dropped
format as an omission, that an unchanged format reports no warning, that the
inspection report carries the decision for the activation screen, and that the
published values are read through their one reader. The existing
`dev/tests/draft-authority-review.php` (**19 checks**),
`dev/tests/draft-item-format-consistency.php` (**40 checks**),
`dev/tests/autodraft-runtime.php` (**158 checks**) and
`dev/tests/setup-wizard.php` (**124 checks**) fixtures pass unchanged.

Not claimed: the exporter still states no item format, and that is now a
recorded decision rather than an omission. The review reports the state and
the difference; it does not require a format, because a site that never reads
an item blob has no format to declare. The discovery inference keeps its
existing owner for a draft that declares none. No production caller was
rewired, no draft was activated, no installed configuration changed, and no
installed HTTP, SQL or provider call occurred.

### Reader adoption: the SDK reads the draft's own mapping (2026-10-29)

The Q1 inventory named three open halves. This slice closed the first one for
the SDK read path: under an activated draft, a read resolves the draft's
table, the draft's column and the draft's logical connection instead of the
discovery inference.

The audit found the split in the resolution chain itself. `UniversalDataAccess`
resolved a domain table from the discovery descriptor, a column from the
discovery role map, and a connection from the discovery domain, and only then
consulted the runtime constant. Under an activated draft the runtime constant
is the draft's reviewed mapping, so the draft's mapping was published and then
ignored by the very reader it was written for. A reviewed correction could not
reach the SDK, and the discovery could not be told to stop answering.

| Consumer | Decision it read | Second source | Finding |
| --- | --- | --- | --- |
| `Database\Universal\UniversalDataAccess` table, column and connection resolution | the discovery domain descriptor, the discovery role map and the discovery connection | the runtime constant, which is the draft's mapping under a draft | **Duplicate authority.** The discovery answered first, so the draft's reviewed mapping never reached the SDK. Closed below. |
| `Database\Universal\UniversalDataAccess` required read coverage | the discovery domain status and roles | the draft's catalog | **Duplicate authority.** A discovery gap rejected a read the draft answers. Closed below. |
| `Database\Universal\UniversalDataAccess` Gens query constants | the discovery constant map | the runtime constant | **Duplicate authority.** Closed below. |
| `Database\Universal\UniversalDatabaseManager::exportRuntimeConstants` | the discovery constant map | the draft's published mapping constants | **Duplicate authority.** A rescan under a draft defined the constants the draft did not review. Closed below. |
| `Database\Universal\UniversalStorageEngine` | the discovery domain descriptor for the write and storage read path | the runtime constant as its fallback | **Not yet adopted.** The storage engine resolves its table and its column *roles* from the discovery mapping, and its role vocabulary is the discovery vocabulary. It stays on the discovery for now and is recorded below. |
| `Game\RankingPresets` | the ranking schema's discovered constants | the runtime constant | **Not yet adopted.** The ranking schema is a separate scan with its own evidence. It stays on the ranking discovery for now and is recorded below. |

The adoption is deliberately narrow and reversible. A constant the draft maps
is answered by the draft; a constant the draft does not map stays silent and
the discovery answers it exactly as it did before. The draft's required-read
coverage replaces the discovery verdict for a domain the draft maps, so a
discovery gap no longer rejects a read the draft answers, while a legacy
installation keeps failing closed on exactly the same gap. The Gens query
reads the draft's constants under a draft. A rescan under a draft defines no
mapping constant at all, because the draft owns the ones it publishes and the
discovery mapping stays available as evidence in the cache.

The logical connection needed a decision of its own. The table identifier and
the connection it lives on are one reviewed decision, and the draft's catalog
already declares the connection of every mapped table. The draft now
publishes it, so a read never resolves a table from the draft and a connection
from the discovery mapping. A drafted read uses the default schema, because the
draft maps an unqualified identifier exactly as the rest of the draft readers
do.

The change is inert without an activated draft: every new branch is guarded by
the authority marker, so a legacy installation resolves exactly what it
resolved before. The draft's mapping and the discovery mapping agree at
activation, because the activation check re-detects the draft's mapping
against the live schema and refuses a contract whose mapping is no longer
available. The window in which the two could differ is a cache that is older
than the active draft, which is the cache revision binding gate and stays
open.

Verified by `dev/tests/draft-reader-adoption.php` (**two isolated
authorities**, ten checks in the draft mode and five in the legacy mode, plus
one isolated runtime boot) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftReaderAdoptionTest.php`. The fixture
was observed to fail against the previous resolution with
`FAIL: The draft owns the table an SDK read resolves.` It proves that the
draft owns the table, the column and the connection of a read, that no
discovered identifier survives in a drafted read, that a domain the draft does
not map keeps the discovered answer, that the draft replaces the discovery
verdict for a domain it covers, that a legacy installation keeps every
discovered answer and still fails closed on a discovery gap, and that the
activated draft publishes the connection of every table it maps. The existing
`dev/tests/universal-database-core.php` (**115 checks**) and
`dev/tests/master-progression-reads.php` (**42 checks**) fixtures pass
unchanged.

Not claimed: the reader adoption gate is not closed. The storage engine still
resolves the write and storage read path from the discovery mapping, and the
ranking presets still read the ranking schema's discovered constants. The
schema cache envelope still does not record the draft revision, so a stale
cache is not detected. The Gens adoption gate stays open as well. No
production caller was rewired outside the SDK resolution, no draft was
activated, no installed configuration changed, and no installed HTTP, SQL or
provider call occurred.

### The cache envelope is bound to the contract that produced it (2026-10-29)

The reader adoption left one precondition open: the schema cache envelope
recorded the discovery scan but not the contract it was produced under. A
cache written before a draft was activated, or before the draft was revised,
was served as if it were current. Nothing could tell the difference between
evidence that describes the contract in force and evidence that describes a
contract that is gone.

The envelope now records the authority that produced it. The authority is the
revision of the active draft contract, and an empty revision for a legacy
profile, which has no contract. The revision of the whole contract is used
because that is the identity every other draft reader already compares. An
envelope written before this field existed belongs to no contract, which is
the legacy profile, so an existing installation keeps its cache.

The binding is enforced where a contradiction is possible. The schema cache
is the SDK's discovery evidence, and after the reader adoption the SDK's
mapping is owned by the draft, so an envelope that describes another contract
could answer for a domain the draft is silent about with identifiers that the
other contract reviewed. The cache is therefore not served to a contract it
was not produced under: a fresh scan binds it to the contract in force, and a
scan that is impossible leaves the runtime without discovery evidence rather
than with foreign evidence. The scan that rebinds is the same scan the
administrator already triggers, and it reports that it did not reuse the
previous envelope.

One reader deliberately keeps serving a foreign envelope. The legacy profile
bootstraps the detected capabilities from the cache, and the detection is a
schema fact rather than a contract decision: the draft's own published
capabilities override the detected flags while a draft is in force, and after
an explicit rollback the detected capabilities still describe the schema.
Refusing them there would change the capability decisions of a rolled back
installation for no safety gain. The mapping inside that envelope is not used
by that reader, and a rescan under a draft defines no mapping constant, so no
foreign identifier can reach the runtime through it.

Verified by `dev/tests/draft-cache-binding.php` (**14 checks**) with the
subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftCacheBindingTest.php`. The fixture
was observed to fail against the previous envelope with
`FAIL: Evidence produced under another authority is not served.` It proves
that the envelope records its authority, that evidence is served for the
authority it was produced under and not for another one, that an envelope
written before the binding belongs to the legacy profile, that the active
contract is the authority of the evidence in force, that a scan binds the
cache to that contract, that a foreign envelope is not served to the SDK even
when the schema fingerprint is identical, that a rescan rebinds the envelope,
and that an envelope belonging to the contract in force is served. The
existing `dev/tests/universal-database-core.php` (**115 checks**) fixture
passes unchanged.

Not claimed: the cache binding gate is closed for the envelope, not for the
discovery. The storage engine and the ranking presets still resolve their
mapping from the discovery, and the detected capabilities are still evidence
that the draft does not publish. The Gens adoption gate stays open. No draft
was activated, no installed configuration changed, and no installed HTTP, SQL
or provider call occurred.

### The storage engine reads the reviewed container (2026-10-29)

The storage engine was the second reader of the runtime mapping, and the
write path. The audit found the same split the SDK read path had: the storage
engine named a container in *roles* - `account_id`, `items`,
`name`, `inventory`, `zen`, `money`,
`password` and `vault_number` - and then resolved every one
of them from the discovery mapping, while the draft published its reviewed
identifiers under the discovery's own constant keys. A role and a constant
are two spellings of the same decision, so the draft's reviewed table and
columns were published and then ignored by the writer that would have used
them.

The role vocabulary now has one translation. The storage engine asks the
published authority for the draft's value of the constant that names each
role, using the discovery's own specification as the shared vocabulary, so no
second spelling of a role exists. Under an activated draft the character
container resolves the draft's table, the draft's columns and the draft's
logical connection, and the container records that the draft is its
authority. A draft that maps a container incompletely does not own it: the
discovery keeps answering that container exactly as it did before, and the
two vocabularies are never mixed inside one container. The warehouse
containers stay with the discovery, because the draft's vocabulary has no
warehouse table to name.

The discovery keeps the measurements and loses the verdict. The column width
and the identity column type are facts about the database, so they remain
evidence, but the evidence is looked up by the column name inside the
measured table: a reviewed column that the inference did not match has no
role entry at all, and a measurement of another table says nothing about
this one. A reviewed column without a measurement has no evidence, so the
geometry stays unverified and the write path stays closed instead of
guessing a width. The write ownership check requires the reviewed column and
its measurement together, and the identity type check still refuses a
numeric owner.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, so a legacy installation resolves exactly what it
resolved before, including the schema of the container and the optional
column ambiguity check.

Verified by `dev/tests/draft-storage-adoption.php` (**42 checks**
across five isolated authorities) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftStorageAdoptionTest.php`. The
fixture was observed to fail against the previous resolution with `FAIL:
The draft owns the character table a storage read addresses.` and
`FAIL: The draft is the container authority for the container it maps.`
It proves that a legacy installation keeps the discovered container and the
discovered write ownership, that the draft owns the table, the columns and
the connection a storage read addresses, that a container the draft cannot
name keeps the discovery, that a partially reviewed container is never mixed
with the draft, that a reviewed column without a measurement keeps the write
path closed, and that a reviewed container with measured evidence keeps the
write path open.

Not claimed: the storage engine adopts the draft for the character container
only. The warehouse containers, the extended warehouse, the mutation gateway
that resolves currency and character stat ownership, and the ranking presets
still resolve their mapping from the discovery. The write gate is inspected
directly in the fixture, because a complete write needs a live transaction
and a proven offline account; the read path runs against a recording
database double. A draft that reviews a table the discovery never inferred
keeps the read path and closes the write path until a rescan measures that
table. The two readers also differ in granularity on purpose: the SDK
resolves one constant at a time, because a read names the columns it needs,
while the storage engine resolves a whole container, because a write must
never mix a reviewed table with an inferred column. A contract that reviews
the character table but not every column the container needs therefore keeps
that container with the discovery, and the alignment of the two rules is
open. The Gens adoption gate stays open. No draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The ranking presets follow the reviewed mapping (2026-10-29)

The ranking presets were the last reader of the discovery mapping that this
queue named. The audit found the shadowing in the single resolution point
every preset identifier goes through: the discovery constants were consulted
before the runtime constant, so the discovery inference answered first and
the draft's published mapping was ignored by the very generator it was
written for. The rest of the platform already resolved the draft's
identifiers, so a generated ranking could address a different table than the
character panel it was supposed to rank.

The published mapping now answers first. The resolution order is the
draft's published value, then the discovery constant, then the defined
constant, then the fallback, so a constant the draft does not map stays with
the discovery exactly as it did before.

The reviewed domain views decide which native fields exist. The alias views
of a preset - character, master level, Gens, guild member and guild - are the
draft's reviewed table, reviewed columns and reviewed connection when the
draft names that domain, and the discovery domain otherwise. A preset that
names a column the draft does not review is not offered, instead of
borrowing a column of an inferred table, and the table qualification follows
the reviewed table. The native event tables keep the discovery answer,
because the draft vocabulary has no name for them; the drafted character
table joins the discovered event table.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, so a legacy installation generates the same
presets, the same filters and the same sorts as before.

Verified by `dev/tests/draft-ranking-adoption.php` (**26 checks**
across four isolated authorities) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftRankingAdoptionTest.php`. The
fixture was observed to fail against the previous resolution with
`FAIL: The draft keeps the level preset.` and `FAIL: The draft owns
the character table a generated preset addresses.` It proves that a legacy
installation keeps the discovered identifiers, the discovered filters and the
discovered event tables, that the draft owns the table, the columns and the
joins a generated preset addresses, that the native event table keeps the
discovery answer while the drafted character table joins it, that a domain
the draft does not name keeps the discovered identifiers, that a preset
naming an unreviewed column is not offered, and that an unreviewed column is
not offered as a filter.

Not claimed: the ranking presets adopt the draft for the domains it names.
A saved ranking keeps its own SQL, so a ranking created before the draft was
activated is not rewritten and keeps addressing the identifiers it was saved
with. The warehouse containers and the mutation gateway that resolves
currency and character stat ownership still resolve their mapping from the
discovery, and the mutation gateway is the write path for money and stats.
The Gens adoption gate stays open. No draft was activated, no installed
configuration changed, and no installed HTTP, SQL or provider call occurred.

### The write path follows the reviewed mapping (2026-10-29)

The mutation gateway was the remaining reader of the discovery mapping, and
it is the write path for money and character stats. The audit found the split
in the write path itself: the gateway resolved the table, the columns and
the currency descriptors of a balance from the discovery, so an activated
draft that had reviewed other identifiers was ignored by the operations that
move money and stats. The offline proof that authorizes those operations was
resolved from the discovery as well, which meant the proof and the write
could describe two different schemas.

The reviewed mapping now owns the identifiers a write addresses. One shared
authority, `Database\Universal\ReviewedMapping`, answers the table,
the columns and the connection a domain names, using the discovery's own
specification as the shared role vocabulary. The storage engine and the
ranking presets now read that authority instead of their own copies, so the
reviewed mapping has one owner instead of three.

The offline proof and the write it authorizes resolve from one authority.
Every identifier of one operation comes from the reviewed mapping when the
draft names all of them, and from the discovery otherwise. A write never
mixes a reviewed table with an inferred column, and a draft that does not
name every identifier a write needs does not own that write: the discovery
answers it exactly as it did before. A balance whose descriptor does not
belong to the table the write addresses is refused instead of being written
to another table.

The currency vocabulary and the currency descriptor have one owner. The code
of a currency is the business identifier of a balance, and the domain and
the roles that own it now exist once, so the discovery, the runtime and a
reviewed draft agree on which identifier a currency names. The read path and
the write path resolve the same descriptor, and an activated draft may never
fall back to a legacy profile constant for a gap the draft left.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, so a legacy installation resolves exactly what it
resolved before.

Verified by `dev/tests/draft-mutation-adoption.php` (**21 checks**
across four isolated authorities) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftMutationAdoptionTest.php`. The
fixture was observed to fail against the previous resolution with
`FAIL: The draft owns the character table a write addresses.` It
proves that a legacy installation keeps the discovered table, the discovered
column and the discovered proof, that the draft owns the table, the column
and the balance a write addresses, that a draft that does not name the proof
identity does not own the write and never mixes a reviewed column with an
inferred table, and that a balance the draft does not review is refused
rather than written to another table. The existing
`dev/tests/universal-database-core.php` fixture (**115 checks**)
passes unchanged, including the currency and stat write SQL.

Not claimed: the write path adopts the draft for the identifiers it
publishes. The disconnect grace column is a measurement of the schema rather
than a reviewed mapping, so it stays with the discovery and must be a column
the discovery measured in the table the write addresses, or the write stops.
The discovered offline activity tables stay with the discovery, because the
draft vocabulary has no name for them; the character table they join is the
reviewed one. The warehouse containers stay with the discovery. The legacy
`adjustCurrencyBalance()` path has no production caller and keeps
its behavior. The Gens adoption gate stays open. No draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The Gens read follows the reviewed contract (2026-10-29)

The Gens relationship contract was the last named open half of Q1. The audit
found the split in the SDK read itself: `getGensInfo()` built its query from
the legacy generator, so the reviewed declaration was published and then
ignored by the very reader it was written for. The declared layout, the
declared keys, the declared connection and the declared rank semantics were
never consulted; the read inferred a name join or an index join from which
constants happened to exist, and it ranked with the ambient vendor rank mode.
Two rows of one family and one contribution could therefore be ordered by
name under the draft and by the reviewed key under the declaration, and the
read answered two different questions about the same character.

The draft now owns the whole Gens read. An activated draft that declares the
relationship publishes the resolved read contract and the identity its
evidence must belong to, and the SDK read executes exactly that plan: one
operation, one authority, and no mix of a reviewed table with an inferred
column. A draft that declares no Gens read publishes nothing and keeps the
legacy query exactly as it was, because the draft says nothing about Gens. A
legacy installation is unchanged.

A declaration is not evidence, so the reviewed read stays closed by default.
The relationship evidence - the unique keys of the selected source and
character tables, and the collations of the compared columns - is verified
against the contract before it becomes an approval, and the approval is bound
to the contract revision, the target, the connection and the metadata
revision it was verified against. The SDK read executes the reviewed plan only
with that approval, and evidence of another draft is refused instead of being
used. Without an approval the read is not served and no connection is
resolved; it never falls back to the legacy query, because a fallback would
run the legacy inference beside the reviewed contract. The draft's own
capability decision still governs the operation, so a draft that does not
approve the Gens read never serves it.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, so a legacy installation resolves exactly what it
resolved before.

Verified by `dev/tests/draft-gens-adoption.php` (**23 checks** across four
isolated authorities) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftGensAdoptionTest.php`. The fixture
was observed to fail against the previous resolution with `FAIL: The draft
owns the relationship and the rank semantics the Gens read addresses.` It
proves that a legacy installation keeps the legacy Gens read and its
discovered connection, that a draft that declares no Gens read keeps the
legacy Gens read while the draft owns the connection, that the activated
draft publishes the reviewed authority with its connection, its tables and its
rank semantics, that the reviewed read answers the reviewed relationship and
the reviewed order, that the read stays closed and resolves no connection
without approved evidence, that evidence of another draft is refused, that
incomplete evidence never becomes an approval, and that a draft that does
not approve the Gens read never serves it. The existing
`dev/tests/gens-reads.php` (**50 checks**),
`dev/tests/gens-read-contract.php` (**143 checks**),
`dev/tests/draft-gens-reads.php` (**49 checks**) and
`dev/tests/universal-database-core.php` (**115 checks**) fixtures pass
unchanged.

Not claimed: the Gens read is adopted for the relationship the draft
declares, not for the whole Gens feature. The opt-in snapshot-bound reader
(`activeDraftGensReader()`) keeps its existing contract and still executes the
reviewed plan on the draft's capability booleans alone; it has no production
caller and remains an explicit composition. Freshness, referential
integrity, parameter collation, collation suitability, collector
authenticity, channel authorization and the installed SQL Server execution
stay unverified, so the evidence gate proves a reviewed relationship, not a
production readiness. The approved evidence is supplied explicitly by an
authorized operator and is never collected by the read path. No draft was
activated, no installed configuration changed, and no installed HTTP, SQL or
provider call occurred.

### The draft names the warehouse containers (2026-10-29)

The warehouse containers were the last reader of the discovery mapping that
the inventory named. The audit found the gap in the vocabulary itself: the
shared role vocabulary names the character container, because the character
table has a runtime constant, but the warehouse containers have none. Their
table and their columns were reachable only through the discovery inference,
so a draft could not name them at all - not even wrongly. The storage engine
therefore resolved the account warehouse and the extended warehouse from the
discovery, while an activated draft that had reviewed other identifiers was
ignored by the path that moves the items and the money.

The draft can name them now. The contract accepts an optional, versioned
`storage` section that states the table and the roles of each container by
catalog keys, exactly as the Gens declaration states its relationship. The
roles are the discovery's shared role vocabulary, so a role names one decision
in both authorities, and the declaration never infers a legacy relationship:
an unknown container, an unknown role, a column that belongs to another
catalog group and a container that does not name the role it cannot work
without are all refused when the draft is validated. The activated draft
publishes the resolved containers, and the storage engine resolves a named
container from that publication: its table, its columns and its logical
connection.

The containers are never mixed. A container the draft does not name keeps the
discovery exactly as it was, because the draft says nothing about it. A
reviewed container never borrows a column from the discovery: an optional role
the draft does not name does not exist for that container. The discovery keeps
the measurements and loses the verdict, so the column width is still evidence,
looked up in the reviewed table for the reviewed column. A reviewed column the
discovery never measured has no evidence, the geometry stays unverified and
the write gate stays closed instead of guessing a width.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, so a legacy installation resolves exactly what it
resolved before, and the shared vocabulary, the discovery mapping, the runtime
constants and the schema fingerprint are untouched.

Verified by `dev/tests/draft-warehouse-adoption.php` (**34 checks** across five
isolated authorities) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftWarehouseAdoptionTest.php`. The
fixture was observed to fail against the previous resolution with `FAIL: The
draft owns the warehouse table a storage read addresses.` It proves that a
legacy installation keeps the discovered container, the discovered connection
and the discovered write ownership, that a draft that names no container keeps
the discovered container, that the activated draft publishes the reviewed
container with its table and its payload column, that the reviewed container
addresses the reviewed table, the reviewed columns and the reviewed
connection, that no discovered identifier survives inside a reviewed
container, that a reviewed column without a measurement keeps the write path
closed, that a measured reviewed column keeps the write path open, that the
extended warehouse is named by the same declaration, and that a declaration
that names a column of another catalog group or omits a required role is
refused before the draft can be activated. The existing
`dev/tests/draft-storage-adoption.php` (**42
checks**), `dev/tests/universal-database-core.php` (**115 checks**),
`dev/tests/webshop-multiwarehouse.php` (**508 checks**) and
`dev/tests/autodraft-runtime.php` (**158 checks**) fixtures pass unchanged.

Not claimed: the migration exporter does not translate a warehouse container
yet, so a draft created from a server profile keeps the discovered containers
until it names them. The discovery inference remains the owner of every
container the draft does not name, and the reviewed container never borrows a
column from it. The item format, the cell width and the codec stay where they
were. No draft was activated, no installed configuration changed, and no
installed HTTP, SQL or provider call occurred.

### The draft names the containers it discovered (2026-10-29)

The reviewed containers were adopted, but a draft could not reach them: the
profile-free creator produced a contract that named every domain with a
runtime constant and skipped the two that have none, so a newly configured
installation still asked the discovery for its warehouse while the rest of
the platform answered from the draft. The audit that closed this gap found a
worse defect underneath it.

The containers were not distinct. The shared role vocabulary names the
character container by a runtime constant, and the warehouse containers have
none, so the discovery inferred them. The account warehouse and the character
table carry the same roles - an account identifier, an items column and a
money column - so a schema without a warehouse table bound the **character
table as the account warehouse**. The storage path then read a character's
inventory as the account's vault, and the write path addressed the character
row, which is the container mixing the storage slice exists to prevent. The
extended warehouse could bind the warehouse table the same way.

The containers are now distinct. A storage container never binds a table that
another container or domain owns: the character table is excluded, and the two
warehouse containers exclude the table the other one names. A legitimate
custom warehouse table is still discovered by structure, because only the
tables another owner already holds are excluded. A schema without a warehouse
table now reports the container as missing, so the read and the write fail
closed instead of addressing a character row.

The draft creator names the containers it discovered. The creator states the
table and the roles of each container by catalog key, in the declaration the
contract already owns, so the draft carries the reviewed identifiers of its
warehouse instead of leaving them to the discovery. A container the discovery
did not match completely is not named at all and keeps the discovery, and the
reviewer is told which container was left out and why. The activation check
verifies the named container against the installed schema, so a container the
schema no longer has refuses the activation instead of failing at runtime.

The change is inert without an activated draft. Every new branch is guarded
by the authority marker, and the discovery change only removes an
inference that addressed the wrong table.

Verified by `dev/tests/draft-storage-translation.php` (**37 checks** across
four isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftStorageTranslationTest.php`. The
fixture was observed to fail against the previous behavior with `FAIL: The
creator names the storage containers it discovered.` and with `FAIL: A schema
without a warehouse produces no storage declaration.` It proves that the
creator names both containers it discovered, that the named warehouse carries
the discovered table and the discovered payload column, that the named
container owns a catalog group and its logical connection, that the
translated contract validates and resolves its declaration, that the activated
draft publishes the named container and the storage read addresses the
reviewed table and payload column, that the measured reviewed column keeps
the geometry verified, that the extended warehouse is named by the same
declaration, that a schema without a warehouse produces no declaration at all,
that an incomplete warehouse is reported to the reviewer and keeps the
discovery, and that a named container the schema no longer has refuses the
activation. The existing `dev/tests/universal-database-core.php` (**115
checks**), `dev/tests/autodraft-runtime.php` (**158 checks**),
`dev/tests/game-profile-support.php` (**2685 checks**),
`dev/tests/kayito-support.php` (**1768 checks**),
`dev/tests/draft-warehouse-adoption.php` (**34 checks**) and
`dev/tests/draft-storage-adoption.php` (**42 checks**) fixtures pass unchanged.

Not claimed at that point: the profile export path still did not translate a warehouse
container, because a server profile has no runtime constant for one and the
profile catalog is the extension point that would have to name it. A draft
created from a profile therefore keeps the discovered containers until it names
them. The discovery remains the owner of every container the draft does not
name. No draft was activated, no installed configuration changed, and no
installed HTTP, SQL or provider call occurred.

That limit is closed by the section below.

### The migrated draft names the containers it measured (2026-10-29)

The reviewed containers were produced by one creation path only. The
profile-free creator named the containers it discovered, but the migration
exporter could not name them: a server profile has no runtime constant for a
warehouse, so the deployed adapter states no container, and the profile
catalog - the extension point that would have to name one - would have had to
name it in the deployed profile files. Those files define runtime constants,
and the runtime constants take part in the schema fingerprint, so that
extension point was not available. A draft migrated from a server profile
therefore still asked the discovery for its warehouse while the rest of the
platform answered from the draft.

The migration now translates the containers from the schema evidence, through
one shared translation owner,
`C:\xampp\htdocs\includes\backend\src\Game\StorageContractTranslation.php`,
which the creator and the exporter both call. One translation serves both
creation paths, so a migrated draft states the same containers a created
draft states and the two paths cannot drift apart. The evidence is optional:
`ServerModes::exportAutoDraft(?string $id, ?array $metadata)` without
evidence states no container and the export is unchanged, so the storage path
keeps the discovery exactly like the profile it replaces. With evidence the
export states the table and the roles of every container the evidence
measured. The migration measures the container with the discovery corrections
the deployed runtime used, with the profile's committed corrections on top,
so the migration preserves the behavior of the profile it replaces. A
container the evidence did not measure completely is not named at all and
keeps the discovery. The administrator's migration action reads the evidence
with the same metadata fetcher the activation check uses; unreachable evidence
never fails the migration, and the reviewer is told that the migrated draft
names no container.

The translation hardened the container ownership while it moved. A storage
container never binds a table that another owner names, and the character
table is named by the character domain whether or not the character domain
itself resolved. A schema whose character table does not match the character
anchors, but carries an account identifier, an items column and a money
column, is no longer read as an account warehouse.

Verified by `dev/tests/draft-profile-translation.php` (**26 checks**) with the
subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftProfileTranslationTest.php`. The
fixture was observed to fail against the previous behavior with `FAIL: The
migrated draft names the storage containers the evidence measured.` and, with
the container ownership removed, with `FAIL: The character table is never
named as the account warehouse.` It proves that an export without evidence
states no container and carries the deployed adapter mappings only, that the
migrated draft names both containers the evidence measured with their measured
tables and columns, that the named container owns a catalog group, that the
translated contract validates and resolves its declaration, that the
character table is never named as a container even when the character domain
does not resolve, that an incomplete container is not named while a complete
one still is, that the activation check verifies the named container against
the installed schema and refuses a container the schema no longer has, and
that a container column that belongs to another catalog group is refused, and
that the migration measures the container the deployed runtime addressed when
a stored discovery correction names it. The
existing `dev/tests/universal-database-core.php` (**115 checks**),
`dev/tests/autodraft-runtime.php` (**158 checks**),
`dev/tests/game-profile-support.php` (**2685 checks**),
`dev/tests/kayito-support.php` (**1768 checks**),
`dev/tests/draft-export-codec.php` (**26 checks**),
`dev/tests/draft-warehouse-adoption.php` (**34 checks**),
`dev/tests/draft-storage-translation.php` (**37 checks**) and
`dev/tests/draft-storage-adoption.php` (**42 checks**) fixtures pass unchanged.

Not claimed: an export without evidence states no container, so a migration
whose evidence cannot be read keeps the discovered containers, and the
discovery remains the owner of every container the draft does not name. The
freshness, the referential integrity and the installed SQL Server dimensions
stay unverified. No draft was activated, no installed configuration changed,
and no installed HTTP, SQL or provider call occurred.

### The affected operations run with the profile lookup unavailable (2026-10-29)

The Q3 acceptance line asks for three things: the affected operations run
with the profile lookup unavailable, they use a consistent active revision,
and they fail clearly for missing evidence. The bootstrap half was already
proved: with an activated draft the compatibility catalog is not loaded, the
server selection is not validated, and the kernel boots without
`server_files` and without `server_modes`. The operations half was not. The
SDK read path, the storage path, the ranking presets and the write path each
had their own fixture, and in each of them a legacy profile was still in
reach, so a fixture proved that the draft decided an identifier but not that
the operation could live without the profile.

The operations are now proved together, in one isolated process, with the
profile authority genuinely unavailable. The configuration names no server
profile at all - no selection, no stored profile and no compatibility
registry - and the legacy profile runtime, the profile catalog, the draft
creator and the discovery scanner are trapped in the autoloader: an operation
that resolves a decision from one of them fails the process instead of
answering. The trap is proved live in the same fixture, because a runtime
without the activated draft reaches the profile authority and the trap
catches it.

The draft publishes renamed identifiers, so a resolved identifier can only
come from the draft. The SDK read answers the drafted character table and the
drafted columns, the storage read answers the container the draft names, the
ranking preset answers the drafted columns, and the write proves the offline
state on the drafted account table and writes the drafted character table and
column. No discovered identifier survives in any of them.

The consistent revision is structural. The published constants are process
global, and the runtime refuses to redefine one with a different value inside
a running request, so an identifier cannot change under an operation. The
opt-in reader adds the second half: it re-reads the active contract before
every read and refuses an operation when the active draft changed under it.

The evidence rules failed closed where they had to. The disconnect grace is a
measurement of the schema and not a reviewed mapping, so it stays with the
discovery and has to be a column the discovery measured in the table the
write addresses. A draft that renames the status table therefore cannot prove
the disconnect, and the write stops with a clear refusal instead of running
against an unproven grace. A draft that reviewed the measured table keeps the
write.

Verified by `dev/tests/draft-profile-independent.php` (**56 checks** across two
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftProfileIndependentTest.php`. The
fixture was observed to fail against the previous behavior with `Forbidden
profile lookup: WebEngine\Backend\Game\ServerModes` when the activated draft
was removed, and with `FAIL: The SDK read answers from the draft.` when the
draft named the discovered table instead of its own. The existing
`dev/tests/autodraft-runtime.php` (**158 checks**),
`dev/tests/universal-database-core.php` (**115 checks**),
`dev/tests/game-profile-support.php` (**2685 checks**),
`dev/tests/kayito-support.php` (**1768 checks**),
`dev/tests/draft-core-reads.php` (**81 checks**),
`dev/tests/draft-storage-adoption.php` (**42 checks**),
`dev/tests/draft-mutation-adoption.php` (**25 checks**),
`dev/tests/draft-ranking-adoption.php` (**27 checks**),
`dev/tests/draft-gens-reads.php` (**49 checks**) and
`dev/tests/draft-warehouse-adoption.php` (**34 checks**) fixtures pass
unchanged.

Not claimed: the profile administration surfaces, the migration importer and
the explicit rollback path keep the profile catalog, because the provenance
may remain. The discovery remains the owner of every container the draft does
not name, and the measurements stay evidence. No draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The legacy profile selection is not an authority beside the draft (2026-10-29)

The operations were proved to run without a profile, and the audit that
followed found that the profile selection was still in two places that decide
runtime behavior.

The schema identity still carried the legacy profile id. The identity names
the player and guild profile caches and the rankings' definition stamp, so
under an activated draft the profile id - a legacy authority with no say in
the schema any more - still decided when those caches were invalidated. A
removed or renamed legacy profile invalidated a cache that the draft had not
changed.

The administrator could also still activate a server profile beside the draft.
The runtime keeps answering from the draft, because the bootstrap prefers it,
but the configuration then named two authorities: the administration screen
showed the profile as active while the draft was the one in force, and the
profile selection changed under a draft that never consulted it.

Both are closed by one rule: the legacy profile selection is not an authority
while a draft is active. Under an activated draft the schema identity binds
to the draft's own decisions - the published capabilities and the published
item format, because they decide how the data is interpreted - and the profile
id leaves it. The draft's display content stays out of it, because a renamed
class label does not change the schema and must not cost a cache. A legacy
installation keeps the profile id byte for byte, because the profile is still
its authority there. A server profile can no longer be activated or selected
while the draft is in force, and the explicit rollback stays available: the
deactivation removes the draft and restores the profile path. The server mode
screen states the same rule: the activated draft is the compatibility
authority, and the server profile is the rollback selection that is not in
force.

Verified by `dev/tests/draft-schema-identity.php` (**20 checks** across six
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftSchemaIdentityTest.php`. The fixture
was observed to fail against the previous behavior with `FAIL: The legacy
profile selection is part of a drafted schema identity.` and with `FAIL: A
server profile cannot be activated beside an activated draft.` It proves that a
legacy profile selection is part of a legacy schema identity, that it is not
part of a drafted one, that the draft capabilities are, that the draft content
is not, that a server profile cannot be activated or selected beside an
activated draft, and that the explicit rollback restores the profile path. The
existing `dev/tests/autodraft-runtime.php` (**158 checks**),
`dev/tests/newrankings-cache.php` (**22 checks**),
`dev/tests/admin-security.php` (**86 checks**),
`dev/tests/server-mode-admin.php` (**228 checks**),
`dev/tests/draft-profile-independent.php` (**56 checks**) and
`dev/tests/draft-profile-translation.php` (**26 checks**) fixtures pass
unchanged.

Not claimed: the importer provenance, the profile administration surfaces and
the saved profile records keep the profile catalog, because the provenance may
remain. A legacy installation keeps its identity byte for byte. The discovery
remains the owner of every container the draft does not name, and the
measurements stay evidence. No draft was activated, no installed configuration
changed, and no installed HTTP, SQL or provider call occurred.

### The player's character pages read the identifiers of the authority in force (2026-10-29)

The "My characters" page and the character class behind it were the next
consumer, and the audit found that the page did not work at all.

The identifier helper of the character class accepted a mapping constant
name, while its callers hand it the identifier the authority holds. The helper
therefore resolved the identifier it received as if it were a constant name,
found no such constant, and raised "Invalid character database mapping.". The
page failed with that error instead of listing the characters, and the same
misuse broke the main character action, the block check that guards the
character services and the master level read.

The rule is now one line: the helper takes the identifier it holds. It
validates the value as an identifier and refuses anything else, so a mapping
constant name can never reach the SQL as a guessed column.

The reads resolve their constants through the reviewed helper. An activated
draft is the sole compatibility authority, so it owns the identifier, and an
identifier it did not review is refused with a clear message instead of being
answered with a guessed column. A legacy installation keeps its profile
identifiers, because the profile is still its authority there. The page
resolves the character and the account character identifiers this way, and so
does the block check that guards the character services.

The character class now carries the backend autoloader itself, following
`class.news.php` and `class.voteshop.php`, because a legacy page may load the
class without the site bootstrap. Without it the class could not reach the
authority at all, and the existing legacy S21 fixture failed because the
authority class was not found.

The page keeps its behavior. It lists the characters of the account with the
reviewed level, strength, agility, vitality, energy, class and reset count,
it writes the main character through the account character table of the
authority in force, and it refuses a blocked character instead of acting on
it. The synthetic schema of the fixture carries the identifiers of the
authority in force, so a page that addresses a guessed column cannot read a
row by accident.

Verified by `dev/tests/draft-character-pages.php` (**54 checks** across four
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftCharacterPagesTest.php`. The fixture
was observed to fail against the previous behavior in three ways: with "FAIL:
The character page raises no error: [["error","Invalid character database
mapping."]]" when the helper takes a constant name, with "FAIL: A draft that
does not review a character column shows one clear error: []" when the
reviewed helper loses its refusal, and with "Database prepare failed" when
the block check hands the helper a mapping constant name and the read
addresses the guessed table [_TBL_CHR_]. The existing
`dev/tests/legacy-character-s21.php` (**20 checks**),
`dev/tests/kayito-public-reads.php`,
`dev/tests/kayito-character-services.php` (**228 checks**) and
`dev/tests/character-services.php` fixtures pass unchanged.

Not claimed: the other legacy character mutation pages (`reset.php`,
`resetstats.php`, `addstats.php`, `clearpk.php`,
`unstick.php`) still carry raw
constant references. The `legacy_character_mutations` capability is false for
every configured profile, so those pages stay closed, and they remain a later
slice. This was closed by the dated section below. No draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The player's character service pages read the identifiers of the authority in force (2026-10-29)

The pages that reset, re-stat, add stats, clear the PK level and unstick a
character were the next consumer group, and the audit found that they read
the columns of the character by a raw mapping constant.

A raw constant reference is not a defect while a server profile decides the
identifiers, because the profile defines the constant. Under an activated
draft the constant is published only when the draft reviewed it, and a draft
that did not review a character column left the page with an undefined
constant. In PHP 8 an undefined constant is an `Error`, not an
`Exception`, so the pages that catch `Exception` did not catch
it: the page died with a fatal error instead of saying what was missing.

The character service now owns the character columns.
`Character::characterColumns()` resolves the identifiers a page asks for,
from the authority in force: an activated draft owns them and refuses a
required column it did not review, and a legacy installation keeps its profile
identifiers. An optional column - the reset count, the command stat, the PK
level - that the authority in force did not review is simply absent, and the
page keeps its own display fallback for it, exactly as before.

Every player page that displays a character now asks the same owner:
`characters.php`, `reset.php`, `resetstats.php`,
`addstats.php`, `clearpk.php` and `unstick.php`. The
pages keep their behavior: the character cards, the level, the zen, the reset
count, the four stats, the points, the PK level, the command stat for the
classes that have it, and the forms.

Verified by `dev/tests/draft-character-services.php` (**82 checks** across
three isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftCharacterServicesTest.php`. The
fixture renders the five service pages against a synthetic schema that
carries the identifiers of the authority in force. It was observed to fail
against the previous behavior with `Uncaught Error: Undefined constant
"_CLMN_CHR_ZEN_"` when a page reads the column by its constant again, and
with `FAIL: The reset page refuses a character column the draft did not
review: []` when the reviewed helper loses its refusal. The existing
`dev/tests/legacy-character-s21.php` (**20 checks**),
`dev/tests/kayito-character-services.php` (**228 checks**),
`dev/tests/kayito-public-reads.php` and
`dev/tests/character-services.php` fixtures pass unchanged.

Not claimed: the kill log page (`dies.php`) keeps its own table
constants and its own "not configured for this server mode" message, because
the kill log is an optional table that a draft may or may not name. The
class' own mutation SQL addresses the published constants, which is the
draft's own answer, and those operations are behind the closed
`legacy_character_mutations` capability. No draft was activated, no
installed configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The legacy offline-account proof reads the identifiers of the authority in force (2026-10-29)

The legacy offline-account proof was the next consumer, and the audit found
that it carries the enforcement of a documented invariant.

`common::accountOnline()` is the proof that an account is offline. It
decides whether a character, an inventory or a balance may be mutated, and it
addressed the status table by raw mapping constants. Under an activated draft
a constant is published only when the draft reviewed it, and
`_CLMN_MS_MEMBID_` - the column that links a status row to an account -
is not among the mappings the draft validation requires. A draft that did not
review it left the proof with an undefined constant, and in PHP 8 an
undefined constant is an `Error`, not an `Exception`, so the proof
died with a fatal error instead of refusing. The same mistake was in
`accountMembStat()`, in the online account count and list, and in the
dashboard's last-connection section.

The proof now reads its identifiers from the authority in force and fails
closed. The status table, the connection status and the account link belong
to the authority: an activated draft owns them and refuses one it did not
review, and a legacy installation keeps its profile identifiers. The refusal
is the answer, because the alternative - reporting an account as offline
that was never observed - would let a mutation proceed against a connected
account.

The optional columns degrade instead of refusing. The server name and the
address of a status row are optional, so a deployment that does not have them
has no server list, an empty list, and the dashboard reports them empty. The
operations that need the account link refuse, because they cannot be
expressed without it.

Verified by `dev/tests/draft-offline-proof.php` (**47 checks** across three
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftOfflineProofTest.php`. The
fixture was observed to fail against the previous behavior with
`Undefined constant "_CLMN_MS_MEMBID_"` when the proof addresses the
status table by its constants again, and with a refusal that never happens
when the proof swallows the refusal and reports the account as offline. The
existing `dev/tests/password-codec.php` (**82 checks**),
`dev/tests/account-workflows.php` (**226 checks**),
`dev/tests/account-read-repositories.php` (**34 checks**),
`dev/tests/kayito-account-identity.php` and
`dev/tests/legacy-character-s21.php` (**20 checks**) fixtures pass.
One assertion of the password fixture was updated: it matched the online
account column as it appeared in the SQL, and the identifier is now
bracketed, so the assertion matches the bracketed form and still proves that
the mapped column is the one that is read.

Not claimed: the member table - the login, the password comparison, the email
column and the block code - still addresses its identifiers by raw constants,
and that is the next slice. No draft was activated, no installed
configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The account identity reads the identifiers of the authority in force (2026-10-29)

The member table was the last part of the legacy account identity, and the
audit found the same mistake in it.

The login, the account lookup, the password write, the address column and the
block code all address the member table by raw mapping constants. The table
and the username, password and member id columns are required by the draft
validation, so they are always published, but the address column and the
block code are not: a draft that did not review them left the account
identity with an undefined constant, and in PHP 8 an undefined constant is an
`Error`, not an `Exception`, so the operation died with a fatal
error instead of refusing.

The account identity now reads its identifiers from the authority in force.
An activated draft owns the member table and refuses a column it did not
review, and a legacy installation keeps its profile identifiers.

A column that decides something is refused when it cannot be read. The
address lookup answers whether an account already owns an address, and the
block code decides whether an account may be blocked. Answering them from a
guess would let two accounts share one address, or leave a blocked account
unblocked and reported as blocked, so those operations refuse instead. The
login log keeps its optional answer: a deployment without a login log table
has no addresses to report, which is an empty answer and not a failure.

The rendering of the member table SQL is deliberately unchanged. The
identifiers are resolved from the authority, but they keep the exact shape
the password evidence asserts, so that the existing security evidence stays
valid and untouched. Bracketing the member table identifiers is a separate,
deliberate step.

Verified by `dev/tests/draft-account-identity.php` (**72 checks** across three
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftAccountIdentityTest.php`. The
fixture asks every operation on its own, so one refusal does not hide the
answer of another, and it proves that a draft without the address and the
block column refuses those four operations while the login keeps working and
writes nothing. It was observed to fail against the previous behavior with
`Undefined constant "_CLMN_EMAIL_"` when the address lookup addresses
the member table by its constants again, and with a refusal that never
happens when the lookup swallows the refusal and reports that the address
does not exist. The existing `dev/tests/kayito-account-identity.php`
(**17 checks**), `dev/tests/password-codec.php` (**82 checks**),
`dev/tests/account-workflows.php` (**226 checks**),
`dev/tests/setup-accounts.php` (**149 checks**),
`dev/tests/account-read-repositories.php` (**34 checks**) and
`dev/tests/account-workflow-repositories.php` (**82 checks**) fixtures
pass unchanged, including the assertions on the exact password SQL.

Not claimed: the character panel, the guilds, the castle siege, the items,
the credits, the vote and the class change keep their own raw constant
references, and each is its own consumer group and a later slice. The
character class keeps the constants of its mutation SQL, which are behind
the closed `legacy_character_mutations` capability. The login class reads
the username column of the account row by its constant; that constant is a
required mapping, so it cannot be undefined, and the reference is a
consistency item rather than a defect. No draft was activated, no installed
configuration changed, and no installed HTTP, SQL or provider call
occurred.

### The public profile reads the identifiers of the authority in force (2026-10-29)

The public player profile and the public guild profile publish a character
and a guild of a real deployment, and the audit found the same mistake in
them: the reader addressed its tables and columns by raw mapping constants.

The draft validation requires only the member table and its columns, the
status table, the connection status, the character table and the character
name. Everything else the profile used - the class, the level, the four
base statistics, the kill count, the map, the owner account, the zen, the
map position, the inventory, the resets, the guild table and its columns,
the guild member table and its columns and the master level table - is
optional. A draft that did not review them left the reader with an
undefined constant, and in PHP 8 an undefined constant is an `Error`, not
an `Exception`, so the `catch(Exception)` of
`modules/profile/player.php` and `modules/profile/guild.php` did not catch it
and the public page died with a fatal error instead of refusing.

The profile now reads its identifiers from the authority in force. An
activated draft owns them and refuses one it did not review, and a legacy
installation keeps its profile identifiers. The identifiers reach the SQL
bracketed, so a mapping constant name can never reach the SQL as a guessed
column.

The decision between a refusal and an absence follows what the profile
does with the value. A column the profile states is required: the name,
the class, the level, the four base statistics, the kill count, the map and
the owner account of a character; the table, the name, the score, the
master and the notice of a guild; and the table, the character and the
guild of a guild member row. A profile that reports a level or a score it
never read states something false about a real character or a real guild,
so those reads refuse. A column the profile only adds as a detail is
optional and absent: the zen, the map position, the inventory, the resets,
the grand resets, the leadership, the guild of a character, the emblem of
a guild, the member status and the alliances. The published shape and its
indexes are unchanged, so the pages keep reading what they read.

The offline proof keeps its refusal. The profile publishes that refusal
instead of an online state it never proved, and the master level stays
optional, so a deployment without a reviewed master level table keeps the
pre-master shape.

Verified by `dev/tests/draft-public-profiles.php` (**153 checks** across five
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftPublicProfilesTest.php`. The modes
are the legacy `xteam` profile, the legacy `kayito97k` profile without master
levels, an activated draft, a draft without the character class, and a
draft without the guild group. The fixture was observed to fail against
the previous behavior with `Undefined constant "_CLMN_CHR_CLASS_"` and
`Undefined constant "_TBL_GUILD_"` when the reader addresses the
identifiers by their constants again, and with a published character when
the reader answers with a guessed column instead of refusing. The
existing `dev/tests/kayito-public-reads.php` (**59 checks**),
`dev/tests/discord-link-web.php` (**76 checks**),
`dev/tests/guilds-language.php` (**40 checks**) and
`dev/tests/ranking-public-links.php` (**62 checks**) fixtures pass
unchanged, including the native cache shape and the absent alliance
field.

Not claimed: the character panel, the guilds, the castle siege, the items,
the credits, the vote and the class change keep their own raw constant
references, and each is its own consumer group and a later slice. The
character class keeps the constants of its mutation SQL, which are behind
the closed `legacy_character_mutations` capability. The cache freshness, the
referential integrity and the installed SQL Server dimensions stay
unverified. No draft was activated, no installed configuration changed,
and no installed HTTP, SQL or provider call occurred.

### The account credential workflows read the identifiers of the authority in force (2026-10-29)

The credential write and the credential delivery belong to the member table,
and the audit found the same mistake in them: the registration write, the
password change, the password recovery, the address change and their
verification paths addressed the member table and its columns by raw
mapping constants.

The address column is not among the mappings the draft validation
requires, so a draft that did not review it left the workflows with an
undefined constant, and in PHP 8 an undefined constant is an `Error`, not
an `Exception`. The credential pages catch an exception, so they did not
catch it: the password change died with a fatal error after it had changed
the password, and the delivery of the new credential never happened.

The address decides where a new credential is delivered and it is part of
the key that verifies an address change, so it is not a display value. The
workflows now resolve it from the authority in force and refuse before they
change anything: an activated draft owns it and refuses one it did not
review, and a legacy installation keeps its profile identifier.

The credential write names the columns it writes, so it resolves the member
table, the username, the password, the member name, the serial number, the
address and the block code from the authority in force as well. A write
cannot name a column the authority never reviewed, so the registration
refuses before it opens a transaction. The rendering of the member table
SQL is deliberately unchanged: the identifiers are resolved from the
authority, but they keep the exact shape the password and registration
evidence asserts, so that evidence stays valid and untouched. The control
code keeps its own decision, because the capability and the mapped column
are one schema fact and the write only names the column when the authority
in force published it.

Verified by `dev/tests/draft-account-credentials.php` (**59 checks** across three
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftAccountCredentialsTest.php`. The modes
are the legacy `xteam` profile, an activated draft and a draft without the
address column. The fixture drives the real registration, password change
and address change with a recording mail transport, and it proves that a
draft without the address refuses all three before any write, transaction
or mail. The fixture was observed to fail against the previous behavior
with `Undefined constant "WebEngine\Backend\Account\_CLMN_EMAIL_"` when the
workflows address the column by its constant again, with a password change
that proceeds without a reviewed address when the address falls back to the
discovery inference, and with an insert failure instead of a named refusal
when the credential write names the inferred column. The existing
`dev/tests/account-workflows.php` (**226 checks**),
`dev/tests/account-workflow-repositories.php` (**82 checks**),
`dev/tests/account-read-repositories.php` (**34 checks**),
`dev/tests/kayito-account-identity.php` (**17 checks**),
`dev/tests/password-codec.php` (**82 checks**),
`dev/tests/setup-accounts.php` (**149 checks**),
`dev/tests/account-workflow-controllers.php` (**85 checks**),
`dev/tests/account-workflow-composition.php` (**55 checks**) and
`dev/tests/account-dashboard.php` (**92 checks**) fixtures pass unchanged,
including the exact registration SQL and its bindings.

Not claimed: the account dashboard, the Zenda editor, the public profile
service, the credit page, the connection history, the commerce gateway and
the administration configuration page keep their own raw constant
references, and each is its own consumer group and a later slice. The
character class keeps the constants of its mutation SQL, which are behind
the closed `legacy_character_mutations` capability, and the kill log page keeps
its own optional table. The credential delivery, the freshness, the
referential integrity and the installed SQL Server dimensions stay
unverified. No draft was activated, no installed configuration changed,
and no installed HTTP, SQL, mail or provider call occurred.

### The account dashboard reads the identifiers of the authority in force (2026-10-29)

The account overview publishes the identity, the address, the blocked state
and the balances of an account, and it reads the connection log that shows
where the account connected from. The audit found the same mistake in it:
the member id, the username, the address, the block code and the columns of
the connection log were addressed by raw mapping constants.

The block code is not among the mappings the draft validation requires, and
in PHP 8 an undefined constant is an `Error`, not an `Exception`, so a draft
that did not review it left the overview with a fatal error instead of an
answer.

The block code decides whether the account is reported as blocked, so it is
refused when the authority in force cannot read it: an account reported as
active because its block code was unreadable would be a false statement
about a real account, and an administrator acts on it.

The address is a detail of the overview, so it is absent when the authority
in force does not have the column. A balance that identifies the account by
its address is then unknown rather than zero: the read reports that balance
as unavailable instead of asking for the balance of an empty address.

The connection log is an optional table. The read resolves the table and its
columns from the authority in force, so a deployment whose draft reviews the
table but not its columns reports no connection log instead of an
unavailable section, and the dashboard maps the same identifiers it reads.

Verified by `dev/tests/draft-account-dashboard.php` (**59 checks** across six
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftAccountDashboardTest.php`. The modes
are the legacy `igcn` profile, an activated draft, a draft without the address,
a draft without the block code, a draft without the connection log and a
draft without the columns of the connection log. The fixture was observed
to fail against the previous behavior with
`Undefined constant "WebEngine\Backend\Account\_CLMN_BLOCCODE_"` when the
overview addresses the block code by its constant again, with a balance
read against a guessed empty address when the address falls back to the
discovery inference, and with the history section reported as unavailable
when the connection log read names its columns by their constants. The
existing `dev/tests/account-dashboard.php` (**92 checks**),
`dev/tests/account-dashboard-http.php` (**24 checks**),
`dev/tests/account-read-repositories.php` (**34 checks**),
`dev/tests/database-operation-context.php` (**147 checks**) and
`dev/tests/account-workflows.php` (**226 checks**) fixtures pass unchanged,
including the exact connection history SQL and its bindings.

Not claimed: the administration configuration page, the Zenda editor, the
public profile service, the commerce gateway and the credit class keep
their own raw constant references, and each is its own consumer group and a
later slice. The credit class keeps a dormant online check that no caller
reaches, the character class keeps the constants of its mutation SQL, which
are behind the closed `legacy_character_mutations` capability, and the kill log page
keeps its own optional table. The freshness, the referential integrity and
the installed SQL Server dimensions stay unverified. No draft was
activated, no installed configuration changed, and no installed HTTP, SQL or
provider call occurred.

### The admin player directory reads the identifiers of the authority in force (2026-10-29)

The administration player manager searches accounts, characters, connection
addresses, online accounts and bans, and every one of those searches states
facts about the accounts it lists. The audit found a larger version of the
same mistake here: every optional mapping was resolved by a `defined()` guard
with a guessed fallback. The block code was guessed as `bloc_code`, the
owning account of a character as `AccountID`, its level as `cLevel`, its
class as `Class`, the status account as `memb___id`, the connection address
as `IP`, the server as `ServerName` and the address as `mail_addr`. A draft
that did not review one of them queried the guessed column.

The first inventory probe missed these, because the constants are addressed by
name inside a quoted argument (`self::identifier('_CLMN_BLOCCODE_',
'bloc_code')`) and not as code. The probe
`dev/artifacts/probe-mapping-references.php` reads both forms and corrects the
inventory: the named-argument form is the common one, and a consumer group
that resolves a mapping through a local helper has the same exposure as one
that names the constant directly.

The blocked state decides whether an account is reported as blocked, so it is
refused when the authority in force cannot read it: the result renders it as
`Blocked` or `Active`, and an account reported as active because its block
code was unreadable would be a false statement about a real account, and an
administrator acts on it. The owning account, the level and the class of a
character are stated the same way and are refused the same way.

The connection address and the server are details of an account, so they are
absent when the authority in force does not have them and are left out of the
result instead of being read from a guessed column. The connection address is
the predicate of the address view, so that view refuses without it instead of
searching every account.

The Zenda editor serves its own ban listing when the directory cannot answer.
It resolved the same mappings with a `defined()` guard, and it now resolves
them from the authority in force. A refusal is reported instead of an empty
list: which accounts are blocked is unknown, and an empty list would state
that none of them are.

The website tables `ZendaWeb_BAN_LOG` and `ZendaWeb_BANS` are not game
mappings, so they keep the name the deployment publishes and are never asked
of the draft for a review.

The legacy profile produces the same SQL byte for byte before and after the
change. The comparison `dev/artifacts/probe-directory-sql-parity.php` runs
seven searches against both implementations and reports no difference.

Verified by `dev/tests/draft-player-directory.php` (**136 checks** across nine
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftPlayerDirectoryTest.php`. The modes
are the legacy `xteam` profile, an activated draft, a draft without the block
code, a draft without the owning account, a draft without its details, a draft
without the status account, and the three ban listing modes of the Zenda
editor. The fixture was observed to fail against the previous behavior with
the character view answering instead of refusing when the owning account is
guessed again, with `a.[mail_addr] AS email` reaching the SQL when the absent
address falls back to the guessed column, with the account view answering
instead of refusing when the blocked state is guessed again, and with the ban
listing listing accounts by a guessed block code instead of refusing. The
existing `dev/tests/admin-player-directory.php` (**43 checks**) fixture passes
unchanged.

Not claimed: the public profile service, the commerce gateway, the character
class, the kill log page and the credit class keep their own raw constant
references, and each is its own consumer group and a later slice. The search
function of the administration configuration page, `admincfg_search_page`, has
no caller, so its constants are not a live fatal. The credit class keeps a
dormant online check that no caller reaches, the character class keeps the
constants of its mutation SQL, which are behind the closed
`legacy_character_mutations` capability, and the kill log page keeps its own
optional table. The freshness, the referential integrity and the installed SQL
Server dimensions stay unverified. No draft was activated, no installed
configuration changed, and no installed HTTP, SQL or provider call occurred.

### The admin player moderation reads the identifiers of the authority in force (2026-10-29)

The administration player moderation bans and unbans accounts and blocks
website addresses. A ban reads the blocked state of an account, proves that
the account is offline, writes the blocked state back and records the ban.
The audit found the same mistake in it: every mapping was resolved by a
`defined()` guard with a guessed fallback.

Two of those guesses reached a mutation or a proof. The offline proof joins
the status table on the account, so a draft that did not review the status
account would have proved an account offline on a guessed key, and the ban
would have reached an online account. The ban writes the blocked state, so a
draft that did not review the block code would have written a column the
authority never reviewed.

The authority in force owns those identifiers now. An activated draft that
did not review one refuses, and the refusal happens before the transaction
opens: the account table, the account column, the blocked state, the status
table, the connection state and the status account are resolved first, so a
refusal cannot leave a transaction open or reach a mutation. The character
identifiers are resolved where the offline store check uses them, which only
happens when the deployment has the tables that check reads, so a deployment
without them is not refused for a mapping it never needed.

The website tables, the ban history, the scheduled bans, the unban task and
the blocked addresses, are not game mappings, so they keep the name the
deployment publishes and are never asked of the draft for a review.

The legacy profile produces the same SQL byte for byte before and after the
change. The comparison `dev/artifacts/probe-moderation-sql-parity.php`
captured eleven statements of a ban and an unban under both implementations
and reports no difference, and the capture shows the two defects the change
removes.

Verified by `dev/tests/draft-player-moderation.php` (**38 checks** across five
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftPlayerModerationTest.php`. The modes
are the legacy `xteam` profile, an activated draft, a draft without the block
code, a draft without the status account and a draft without the owning
account of a character. The fixture was observed to fail against the previous
behavior with all three refusals gone when the identifiers stop being
resolved from the authority in force, so the ban writes the guessed block
code and proves the account offline on the guessed key, and with the refusal
arriving inside the transaction instead of before it when the pre-flight is
removed. The existing `dev/tests/admin-player-moderation.php` (**85 checks**)
fixture passes unchanged, including the atomic ban, the rollback on a failed
write, the refusal of an online account and the protection of the offline
store tables.

Not claimed: the administration player editor, the administration currency
adjustment, the public profile service, the commerce gateway, the character
services, the castle siege repository, the credit currencies, the character
class, the kill log page and the credit class keep their own raw constant
references, and each is its own consumer group and a later slice. The
freshness, the referential integrity and the installed SQL Server dimensions
stay unverified. No draft was activated, no installed configuration changed,
and no installed HTTP, SQL or provider call occurred.

### The admin currency adjustment reads the identifiers of the authority in force (2026-10-29)

The administration currency adjustment resolves the account a currency
belongs to, proves that the account is offline, reads the balance and writes
the new balance and the transaction log in one transaction. The audit found
the same mistake in it: every mapping was resolved by a `defined()` guard
with a guessed fallback.

Two of those guesses reached a proof. The offline proof joins the status
table on the account, so a draft that did not review the status account would
have proven an account offline on a guessed key and moved a balance on an
account that is online. The offline store check joins the character table on
the owning account, so a draft that did not review it would have missed the
offline stores of the account it was adjusting.

The class already verified the guessed columns against the live metadata
before it used them, so the write was stopped when the column did not exist.
That is not the same answer. The verification reports a generic unavailable
column without naming the mapping the draft did not review, and it ignores
the column the draft did review: a draft that maps the address to a reviewed
column of its own was still asked for the guessed one.

The authority in force owns those identifiers now. The identifiers are
resolved exactly where they are used, so the refusal is exact too: a draft
that does not review the address refuses the adjustment that identifies the
account by its address and leaves the adjustment that identifies it by its
user name working, and a draft that does not review the status account
refuses the adjustment that needs the offline proof and leaves a
configuration that explicitly allows online adjustments working. A refused
adjustment rolls its transaction back and leaves the balance and the log
unchanged.

The website tables of the currency configuration and of the transaction log
are not game mappings. They keep the name the deployment publishes and are
never asked of the draft for a review; asking would refuse every adjustment
for a constant the draft never promised to review.

The legacy profile produces the same SQL byte for byte before and after the
change. The comparison `dev/artifacts/probe-currency-sql-parity.php`
captured sixteen statements of an adjustment under both implementations and
reports no difference, and the capture shows the two guesses the change
removes.

Verified by `dev/tests/draft-player-currency.php` (**41 checks** across five
isolated modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftPlayerCurrencyTest.php`. The modes
are the legacy `xteam` profile, an activated draft, a draft without the
address, a draft without the status account and a draft without the owning
account of a character. The fixture was observed to fail against the previous
behavior with all three refusals gone when the identifiers stop being
resolved from the authority in force, and with every adjustment refusing
with `does not review the mapping: ZendaWeb_CREDITS_CONFIG` when the website
constants are asked of the authority as well. The existing
`dev/tests/admin-player-currency.php` (**74 checks**) and
`dev/tests/admin-player-balances.php` (**51 checks**) fixtures pass unchanged,
including the exact string arithmetic, the overflow and overdraft refusals,
the rollback of an injected failure and the two database transaction.

Not claimed: the public profile service, the commerce gateway, the character
services, the castle siege repository, the credit currencies, the character
class, the kill log page and the credit class keep their own raw constant
references, and each is its own consumer group and a later slice. The
freshness, the referential integrity and the installed SQL Server dimensions
stay unverified. No draft was activated, no installed configuration changed,
and no installed HTTP, SQL or provider call occurred.

### The admin player editor reads the identifiers of the authority in force (2026-10-29)

The administration player editor decides which columns of an account and of a
character an administrator may change, reads the row it changes, writes it
back, proves that the account is offline before it writes, and renames a
character across every table that references it. The audit found the same
mistake in it at its widest: 103 resolutions of a mapping constant, every one
of them a `defined()` guard with a guessed fallback.

The consequence was the sharpest of the slices so far. An activated draft that
renamed the character columns was ignored entirely: the editor looked for the
guessed `cLevel`, `Strength` and `Money`, found them in the
legacy-shaped table, and offered the administrator the legacy columns. When
the draft's table did not have them, the section was offered empty and the
administrator could not tell why.

Two kinds of identifier now have two answers. The mappings that name the row,
the offline proof and the writes are required: `_TBL_MI_`, `_TBL_CHR_`,
`_TBL_MS_`, `_CLMN_USERNM_`, `_CLMN_CHR_NAME_`, `_CLMN_CHR_ACCID_`,
`_CLMN_MEMBID_`, `_CLMN_PASSWD_` and `_CLMN_CONNSTAT_`. The mappings a
section edits are details of that section: the editor offers the section
without the columns the authority in force does not have, and it never writes
one.

The offline proof joins the status table on the account, so a draft that did
not review the status account refused the edit before it wrote instead of
proving an account offline on a guessed key. The legacy column probe that
lets a deployment keep another account or status column is kept, but it is
applied outside a draft only: an activated draft owns the identifier and is
never replaced by another column of the same table.

The master progression container is a separate container the authority in
force may not have. Its section is then empty and the character sections are
unaffected, so the editor no longer resolves every section when it answers
one. The roster of characters lists the level and the class as details: a
deployment whose authority in force does not have them lists the characters
without them, and the administration view shows no level it did not read.

The legacy profile produces the same SQL byte for byte before and after the
change. The comparison `dev/artifacts/probe-editor-sql-parity.php` captured
nineteen statements of a roster, a read and a write under both implementations
and reports no difference.

Verified by `dev/tests/draft-player-editor.php` (**28 checks** across five isolated
modes) with the subprocess wrapper
`tests/CommerceCore/Unit/OmniDragonDraftPlayerEditorTest.php`. The modes are the legacy
`xteam` profile, an activated draft, a draft without the level of a character, a draft
without the status account and a draft without the master progression
container. The fixture was observed to fail against the previous behavior
with the optional identifiers guessing again, so that the roster projected a
level from the guessed column, and with the required identifiers guessing
again, so that the edit proceeded on the guessed key and the refusal never
happened.

The existing evidence is unchanged: `dev/tests/admin-players.php` (**262 checks**),
`dev/tests/kayito-admin-guilds.php` (**43 checks**),
`dev/tests/character-server-adapters.php` (**19 checks**) and
`dev/tests/admin-player-editor-ui.js` (**14 checks**) pass unchanged, including
the atomic edit, the rollback of a failed write, the refusal of an online
account and the rename across the guild and account slot tables.

Not claimed: the public profile service, the commerce gateway, the character
services, the castle siege repository, the credit currencies, the character
class, the kill log page and the credit class keep their own raw constant
references, and each is its own consumer group and a later slice. The two
experience columns of the progression section are still literal column names
and are not part of the mapping vocabulary; they were left as they were and
are recorded here as a known item. The freshness, the referential integrity
and the installed SQL Server dimensions stay unverified. No draft was
activated, no installed configuration changed, and no installed HTTP, SQL or
provider call occurred.


## Q3 configured credit wallet identifier adoption (2026-10-29)

Owner: `Game\Schema::reviewed` owns native identifiers; `CreditCurrencies`
coordinates configured wallet operations on the caller's database connection.
`ZendaWeb_CREDITS_CONFIG` owns the configured currency destination, website
ledger names and installation database qualification. These are distinct
responsibilities, not another profile registry.

Audited operations: account snapshots/locks, numeric account lookup, unique email
ownership, character ownership, status-account offline proof and the character
join for CustomAttackOffline/CustomStoreOffline. All native `_TBL_*`/`_CLMN_*`
lookups in this class now refuse absent reviewed mappings under an activated
draft. Legacy profiles keep existing fallbacks. Website constants and configured
wallet tables/columns are not moved into the native mapping vocabulary.

Callers: gifts, character market, VIP/community rewards, lottery, Discord, Castle
Siege, Xsolla and the Commerce Core legacy-currency binding share this wallet.
No price, destination, lock hint, transaction boundary or log format changes.
The existing account snapshot still requires ID and email even for username
currencies; reducing that requirement is not part of this migration.

Evidence: `dev/tests/draft-credit-wallet.php` executes the actual wallet against
owned SQLite data in five isolated modes, **55 checks**, wrapped by
`OmniDragonDraftCreditWalletTest.php`. Missing email/status-account/character-owner
modes contain plausible legacy decoy columns; the pre-fix missing-email mode
accepted an adjustment and failed the refusal assertion. Post-fix failures occur
before balance/log writes, with owned rollback and independent reads preserved.
All owner types, offline transaction context, log rollback, caller rollback and
online rejection are exercised. Targeted OmniDragon **2,403 checks / 63 suites**,
targeted gift/market/lottery **11 suites**, all six gift/market profile fixtures,
Castle Siege rewards and existing admin/draft editor/currency fixtures pass.

Retirement condition for the selected scope: native ownership and offline
identifiers have no constant-or-guessed alternate path in CreditCurrencies.
This does not retire legacy profiles globally or certify revision freshness,
logical connection roles, configured-currency ownership, custom offline-system
contracts or installed SQL Server semantics. Remaining Q3 consumers must be
inspected independently. Full release validation remains blocked by the absent
schema snapshot and known Linux fixture/image issues recorded in onboarding;
no production configuration, HTTP, database, provider or activation was used.


## Q3 Castle Siege native identifier adoption (2026-10-29)

Owner: `Game\Schema::reviewedOptional` resolves native mapping presence;
`CastleSiege\SqlRepository::support` owns availability evidence. Physical metadata
cannot grant a table/column that an activated draft does not review. The native
castle, guild, member, character, account, registration and participant mappings
now use that authority. Missing mappings disable native readiness with named
diagnostics; incomplete groups produce no guessed metadata probes or row reads.

Behavior union: retain legacy complete-profile SQL, the split account database,
exact treasury representation, bound group/ownership inputs and read-only native
state. Keep website tables, schema/index readiness, transaction ownership, history
and claim/idempotency rules independent. Constructor remains query-free; missing
native fields do not prevent reading website history or inspecting ledger state.
Kernel's `castle.siege` service is the composition root; Service gates native
observation/registration/synchronization through native readiness and projects
ledger availability separately for public, player and admin callers.

Evidence: `dev/tests/draft-castle-siege.php`, wrapped by
`OmniDragonDraftCastleSiegeTest.php`, passes **1,246 checks / 37 modes**. Every
optional native mapping is individually omitted from a valid temporary contract.
A metadata double deliberately recognizes guessed names, reproducing the old
false readiness before the fix. Probe targets and alias columns are checked
against reviewed schema, native row reads refuse incomplete mappings and website
history remains available. Existing six-profile default/custom matrix (**12 x
41 checks**), repository (**47**), service (**187**), rewards (**54**), PHP UI
(**176**), countdown JS (**24**), rewards JS (**156**) and widget (**9**) pass.
Targeted OmniDragon gate passes **2,405 checks / 64 suites**.

Retirement condition for this scope: SqlRepository has no native
constant-or-guessed alternate mapping under an activated draft. This does not
retire profiles globally, change the current all-native-fields readiness gate,
certify connection-role migration, cached evidence freshness or installed SQL
Server semantics. Full release gate limitations from onboarding remain. No
installed configuration, HTTP, SQL/provider activity or activation occurred.


## Delivery review: mapping membership provenance (2026-10-29)

AutoDraftRuntime publishes exact validated membership in WEBENGINE_GAME_MAPPINGS.
PublishedAuthority::mapping reads that snapshot rather than arbitrary globals.
Foreign constants cannot extend reviewed mappings. Publication conflicts remain
checked before defining anything. Legacy-profile behavior outside a draft is
unchanged. Wallet and siege omission regressions now include foreign constants;
synthetic adoption fixtures explicitly declare reviewed membership. This closes
provenance for reviewed lookups, not all raw-constant consumers or worker revision
freshness.

SystemModule and the clean package share DownloadSettingsRoutes and the existing
DownloadSettings writer. The 33-check package proof runs without host source
files and preserves session/Owner/elevation/IP/CSRF, revision, XML and audit
behavior. It does not prove credential login, cookie/browser transport or a full
standalone website. docs/OMNIDRAGON_FIRST_DELIVERY.md records V0 and its open gates.

The portable baseline runs through dev/verify.php. Four external-catalog suites
are explicitly NOT RUN, not passed; default/full runners retain all assertions
and fail without authorized evidence through OMNIDRAGON_SCHEMA_REVIEW or the
original artifact. Full validation is blocked until authentic catalog evidence
is supplied. No schema snapshot or SQL Server certification was invented.


## Consolidation candidates preserving both behaviors (2026-10-29)

Source review of the current working tree, including the pending migrations.
These are bounded candidates, not implemented merges or an exhaustive caller
inventory. Preserve legitimate behaviors through explicit modes/adapters; do not
preserve a second writer or silent unsafe fallback merely to keep two paths.
No runtime code changed for this review.

### 1. Settings file replacement mechanics (recommended first)

Sources: Omniversal/NewsSettings, DownloadSettings, EmailSettings and
RankingSettings, composed by Kernel and exposed through SystemModule/SDK plus
legacy administration adapters. Their lock-directory-temp-file-replace-cleanup
mechanics overlap. Dissolve that mechanism into a shared file-update primitive
under the existing Config layer; keep each typed settings service and schema.

Both behaviors to retain: news/download/email revisions describe parsed values;
ranking revisions hash raw XML and its writer preserves custom XML nodes. Email
keeps an existing SMTP password unless explicitly replaced/cleared and exposes
only password presence. Preserve all of these semantics, file permissions,
lock lifetime, cache invalidation, and platform replacement behavior. Audit is
currently save-then-log, not a transaction with the file: do not falsely promise
rollback if logging fails. A helper must accept each service's revision and
serialization strategy rather than silently normalizing them into one format.

Retirement gate: existing four settings workflow suites and the 33-check clean
package gate, plus real lost-update, replacement-failure and secret-redaction
coverage. Start with news/download; add rankings/email only after their differing
contracts are covered. Do not merge the four domain interfaces.

### 2. SQL qualification mechanics

Sources: ConnectionProvider::qualifiedTable, CreditCurrencies::qualifiedTable,
Commerce/SqlIdentifier and AbstractMssqlAdapter::table; VIP and reward services
also consume the wallet qualifier. A shared quoting/qualification primitive can
remove duplicate mechanics while retaining separate logical connection adapters.

Both behaviors to retain: ordinary game/account roles and the optional website
third database; same-session qualified tables for cross-database transactions;
qualified schema/table input and physical-database quoting. The current validators
differ: ConnectionProvider restricts database names, whereas the wallet and
SqlIdentifier::database quote a broader accepted set (including escaped brackets).
Do not silently narrow existing wallets or broaden other caller input contracts.
Temporary Castle Siege table seams remain explicitly connection-local, not a
public identifier mode. Preserve ownership of actual connection selection.

Retirement gate: caller inventory including Character/ServiceRepository,
CreditCurrencies, Commerce adapter and reward consumers; one/two/three-database,
custom-schema, accepted-name and rejected-input fixtures with unchanged SQL and
transaction connections. A quoting helper alone does not migrate logical roles.

### 3. VIP policy and persistence

Sources: includes/payments/Shop.php::deliverVip, Account/GiftCodes::deliverVip,
Lottery/ConfiguredRewards::deliver and CastleSiege/ConfiguredRewards::deliverVip.
The event gateways already share ConfiguredRewardGateway for currencies, player
reads and offline checks; do not duplicate that extraction. Remaining overlap is
VIP mutation and expiry reasoning, including the siege expectedExpiry calculation.

Both behaviors to retain: gifts renew a compatible tier and reject a different
active tier; store/event rewards can convert remaining lower-tier value during
an upgrade and protect against downgrades. Preserve caller transaction ownership,
locked before/after reads, saved destination validation, missing-row behavior,
source-specific eligibility and SQL destination rounding (smalldatetime).
Dissolve shared calculation and persistence into the existing VIP service boundary
with explicit gift-versus-store policy; leave lottery/claim/gift authorization,
limits, expiration and replay protection in their domains. Generic rewards must
not flatten the lottery's nonempty/maximum rules into siege's optional role rewards.

Retirement gate: characterize both policy modes before changing any writer;
cover upgrade conversion, renewal, different-tier refusal, expired VIP, no-downgrade,
ambiguous rows, time boundaries, smalldatetime, transaction rollback and claims.
Current gift/market, lottery, siege rewards and VIP fixtures supply starting evidence.

### 4. Currency physical destination resolution (high value, higher risk)

Sources: CreditCurrencies, Commerce/MssqlCurrencyProvider::definition and the
CurrencyCatalog/CurrencyGateway layers. Keep the catalog/API projection separate
from physical storage. A currency code and a legacy credit:<id> reference can
resolve through one validated destination contract, with thin naming adapters.

Both behaviors to retain: configurable username/userid/email/character wallets
and native/composite Zen behavior; existing maximums, missing-row creation rules,
logs, offline rules, conditional updates and caller-owned transactions. Preserve
physical balances and saved references; this is not balance migration or a new
ledger. Core binding already delegates configuration lookup to CreditCurrencies.

Important audit finding: MssqlCurrencyProvider::definition catches all binding
lookup failures and keeps its previous mapping. A failed explicit binding must
not silently select a different wallet. Classify unbound native configuration
versus failed configured binding before consolidation; do not call them two
interchangeable successful modes. That safety issue needs a separate regression.
Complete owner/third-database handling and resolve the destination once per
operation on the owning connection before retiring alternate resolution.

### 5. Profile-assisted and profile-free draft creation

Sources: DraftCreator::detect via ServerModes::detectMetadata/createAutoDraft,
UniversalDraftCreator::create via the installer, and ServerModes::exportAutoDraft.
These are legitimate distinct inputs to one reviewed draft lifecycle. Consolidate
candidate vocabulary/provenance/validation where it overlaps, not discovery,
review and activation into one automatic action.

Both behaviors to retain: import knowledge from an existing profile, or build a
custom contract without vendor identity. DraftCreator can retain base defaults
for unresolved fields; that must remain explicit migration input, never reviewed
runtime evidence or an implicit grant. Preserve warnings, manual corrections,
behavior declarations, ambiguous/missing evidence and conflict-safe activation.
No producer may grant codecs/password algorithms merely from column names.
Retirement requires both input routes to round-trip through the same validated
contract with no profile lookup after activation. This is later than the small
file-mechanics extraction and does not justify another compatibility registry.

### Apparent duplicates already dissolved or intentionally separate

- Tasks/Scheduler is a class alias of Database/Universal/Tasks/Scheduler.
- Database/Universal/UniversalSdk aliases Omniversal/OmniversalSdk.
- CommerceCore/Adapters/MssqlCurrencyProvider aliases the SDK implementation.
- CommerceCore/Persistence/RecipeRepository inherits SDK persistence and adds
  domain recipe/template validation: those rules must not move into generic SQL.
- Router selects routes; CommandGateway dispatches through that Router with the
  session guard. These are distinct responsibilities, not competing routers.
- Browser session/CSRF, provider callback signatures, and job authority remain
  separate channel guards even when they invoke the same business operation.

Priority: settings file mechanics, SQL qualification, then policy-backed VIP
convergence. Treat currency binding as a safety audit before a broad merge, and
keep candidate creation consolidation subordinate to the bounded V0 delivery.


### Implemented first file-mechanics slice for OmniDragon CMS (2026-10-29)

Config/FileUpdate now owns the lock, same-directory temporary replacement,
platform copy fallback and cleanup used by Omniversal/NewsSettings and
DownloadSettings. Each domain still owns its own XML serialization, defaults,
revision comparison, cache invalidation, audit event and projection. News passes
permission preservation explicitly; downloads retains its previous policy. The
full callback remains under the existing path.lock convention through audit;
audit failure is still save-then-log failure, not a rolled-back file transaction.

The new unit fixture checks actual competing processes, no lost updates, released
locks after failure, permission preservation and failed replacement cleanup. The
existing workflow and expanded clean-package tests pass. EmailSettings and
RankingSettings have not migrated: secret keep/clear semantics, custom XML nodes
and raw-byte revisions remain deliberately separate pending characterization.
The product is OmniDragon CMS; component compatibility names and installed site
configuration remain unchanged. See the checkpoint for current verification.


### File-mechanics candidate 1 completed for all four services (2026-10-29)

Current status supersedes the earlier pending email/rankings slice:
NewsSettings, DownloadSettings, EmailSettings and RankingSettings now delegate
locking/replacement/cleanup to Config/FileUpdate. Each typed service keeps its
own validation, serialization, revisions, cache invalidation and audit. Email
preserves or explicitly clears passwords, retains custom templates and redacts
credentials. Rankings retain raw-file revision conflicts and custom XML nodes.
Permission policies and platform copy fallback are unchanged; the lock spans
through audit. Save-then-audit still does not provide multi-file rollback.

OmniDragonSettingsFilePoliciesTest characterized those differences before the
migration and passes all 20 checks afterward. This includes raw-byte-only ranking
conflicts, parsed-value email revisions, null/blank/replace/clear password modes,
XML special characters, nested custom nodes/attributes, stale-update preservation,
permissions, audit redaction and saved state/lock release after audit failure.
Existing four settings workflow suites and the clean-package gate also pass.
Portable validation: 6,887 assertions / 125 unit suites, 77 offline PHP/Node suites
and 18 UI Kit contracts. External catalog suites remain required but unrun.

Retirement is limited to duplicate file mechanics in these four services. Their
interfaces and domain policies are deliberately retained. Next delivery work
remains the scoped V0 login/native-entry/browser/install gates, rather than a new
settings framework or automatic activation.


### Login principal and session transition ownership (2026-10-29)

Account/LoginCredentials now owns verified principal resolution through the narrow
LoginRepository contract. LegacyLoginRepository delegates to existing common
credential helpers/PasswordCodec, the same authority that supports other account
workflows. The interface is a login-specific boundary, not another account store
or competing verifier. Only canonical id/name leave the resolver; account rows
and credentials are not returned as session/public identity data.

Security/Session::authenticate owns the successful session transition used by
class.login.php and the isolated cookie fixture: require active session, check
ID rotation, renew CSRF, clear old elevation/binding, optionally grant fresh
administrative elevation and renew cookie lifetime. The legacy login adapter
retains IP lockouts/attempt state, connection policy, messages and redirects;
form CSRF/session limiting remain in modules/login.php. Shared business execution
does not remove these distinct channel guards or expose a new endpoint.

Evidence: 38 actual common/codec/login/session checks in two SQLite credential
modes, 8 wrapper/identity-order checks and 30 owned loopback cookie checks pass.
Account workflow fixtures and portable baseline (6,895 / 126 unit suites, 77
PHP/Node fixtures, 18 UI Kit contracts) pass. This retires duplicated successful
session construction in the legacy adapter/test router, not legacy credential
persistence, native routing, recovery, all password-format/driver integration or
full browser certification. No installed HTTP/database/provider calls were used.


### Credential SQL dissolved into one owner with native and legacy adapters (2026-10-29)

Account/CredentialQueries now owns user existence, password comparison, account ID
and account-row query behavior. common keeps its public methods, validation and
lazy connection hooks but delegates the queries. Native SqlLoginRepository uses
that same query implementation with explicit mapping, limits and comparison/
website-ID policy; it does not use common, Validator, global configuration or
profile fallback. Native quoting and legacy raw rendering are explicit modes.
Legacy SQL/results/bindings/allocation order match the prior implementation in
48 recording scenarios. No duplicate password algorithm or account store added.

Both possibilities are preserved: normal stored member IDs and website-only
Kayito allocation after password verification, legacy validation/caller semantics
and strict explicit native composition. PasswordCodec still owns encodings;
explicit native comparison cannot contradict a captured codec decision. The
canonical username column belongs to each repository, so LoginCredentials no
longer resolves a second global mapping. A native repository pins one lazily
resolved connection and refuses incomplete identifiers before acquiring it.

Evidence: 55 native repository checks, existing common/login/draft/Kayito and
workflow fixtures, and the 42-check clean-package credential-to-session-to-settings
flow pass. Portable gate: 6,950 assertions / 127 suites, 77 offline PHP/Node
fixtures and 18 UI Kit contracts. Native plaintext/PHP-MD5 use real owned SQLite
comparisons. SQL Server-only formats/casts/allocation have recording-plan evidence,
not installed-driver or concurrency certification. Four external-catalog suites
remain required but unrun. No new native public login route, recovery flow,
activation or deployment is implied by this persistence extraction.


### IP-lockout policy/query owner and native browser channel (2026-10-29)

Account/SqlLoginAttempts now owns the existing website failed-login table SQL,
IP counters and expiry behavior. class.login.php delegates while retaining its
Validator/account-existence checks, connection selection, messages and redirects;
Modules/LoginRoutes adapts the same persistence and LoginCredentials to native
login/logout. Website lockout storage is explicit operational configuration, not
a game mapping or a second compatibility authority. Native credentials remain
owned by CredentialQueries/PasswordCodec and successful sessions by Session.

The union preserves existing known-account-only failure rows, per-IP counters,
minute-based timeouts, expiry deletion, successful reset, numeric username binding
and the threshold-one first-insert unlock quirk. A 144-case original-HEAD recording
probe preserves healthy-storage results/SQL/binding order/types. Expired reset
failure deliberately fails closed now; native failure-record/success-reset writes
must also succeed. Legacy add/remove still ignore their original false results.
The inherited SQL sequence is not atomic; real SQL Server concurrency is pending.

Channel checks remain separate: legacy form CSRF/session limiting is retained;
native public POST login and session POST logout run through SessionIdentity CSRF,
with a shared private file RateLimiter covering ten attempts/IP/fifteen minutes
across session resets. This strengthens the legacy form session-only budget; it
is not a distributed limiter. Existing GET /session now uses shared registration.
SystemModule does not enable the new POST routes. No public deployment is implied.

Evidence: 91 clean-package direct-dispatch checks include real session rotation,
lockout/limiter/error paths and login-to-settings-to-logout; 22 SqlLoginAttempts
checks and 38 existing login/session checks pass. Portable baseline: 6,972 / 128
unit suites, 77 offline PHP/Node fixtures, 18 UI Kit contracts. No new native entry,
full browser, recovery or live SQL Server evidence is claimed. Four authentic
external-catalog suites remain required and unrun.


### Native source-package/entry composition and browser workflow (2026-10-29)

The fixed dependency list and namespace loader in the isolated download fixture
now dissolve into native/sources.php and bootstrap.php, the same boundary used
by the native public entry and browser package. No second legacy loader, Kernel
or compatibility registry is introduced. Native/Application orchestrates existing
LoginRoutes, DownloadSettingsRoutes, SessionIdentity, Session, Response and Logger;
it does not own credential algorithms or a settings writer. The host entry remains
available and does not automatically activate the new public document root.

The native page adapts those guarded operations with responsive login, download
visibility, explicit stale reload and logout. Private operator composition returns
typed dependencies; missing/invalid boot or public runtime storage fails closed.
The provider binding activated-draft semantics to SQL Server remains a required
next slice, not a new hand-maintained mapping preset. Repository/session legacy
shapes remain explicit migration dependencies. Native package support includes
the existing website-ID allocation operation; no new schema/procedure is created.

Evidence: 93 direct-dispatch package checks, five native-entry isolation checks
and 47 actual Chromium/production-entry checks in an owned clean package. Browser
evidence includes cookie/process restart, stale revisions and CSRF without retry,
expiry/logout/replay, Owner/Player/Staff and desktop/mobile layout. A real GET
header error was corrected in the client while preserving Request capture rules.
Portable gate passes 6,977 / 129 unit suites, 77 PHP/Node fixtures and 18 UI Kit
contracts. Four authentic catalog suites, SQL Server/TLS deployment, recovery
and full install/upgrade evidence remain open. No installed site was contacted.


### Activated-draft credential projection and native SQL adaptation (2026-10-29)

AutoDraftRuntime owns the native credential projection and shared validated active
snapshot. The draft's account catalog owns connection/table/column membership;
its codec, website-ID flag and four credential limits must be explicit. Native
composition has no familiar-profile, discovery, constant or missing-field default.
Older undeclared drafts retain their other consumers rather than being rewritten.

Native/DraftLoginProvider orchestrates that projection into the existing account
and IP-lockout services; Application::fromActiveDraft is the packaged composition.
The explicit operator transport factory remains the handle/DSN/TLS boundary.
LoginSqlGateway dissolves SDK strict-transport/query-convention differences into
one adapter without copying credential SQL, password algorithms or lockout rules.
First-row history, zero/unknown affected-row success and strict allocation results
are retained. Account and website roles are separate and pinned, with no rerouting
on failure. Full active/effective/XML snapshots reject drift before later SQL;
callbacks cannot mutate the captured settings by reference.

The native manifest now owns exact class-to-source paths for all package builders,
including canonical SDK transports/parameters/errors and ItemCodecCatalog. No
legacy class map or general commerce-package fallback is loaded. The browser
composition now consumes the activated-draft provider rather than manually copying
its credential wiring. Precomposed adapters remain possible through the constructor.

Evidence: 95 provider/bridge checks, six native entry/SDK-loader checks, 93 direct
package checks and 50 real Chromium/HTTP checks pass. Codec-specific SQL Server
expressions have eight recording-plan combinations, not driver certification.
Portable baseline: 7,073 / 130 unit suites, 77 PHP/Node fixtures, 18 UI Kit contracts.
Four authentic catalog suites and live SQL Server/installation/recovery remain
required. Snapshot guards are not SQL/config atomicity or private-file cache
watching; no procedures, accounts or schema are created by this consumer slice.

### Content identity is checkout-independent (2026-10-29)

The reviewed content baselines were compared as raw bytes, so a checkout's line
endings decided whether they held. The reviewed ticker markup and the reviewed
migration checksums were captured from an LF copy; Git for Windows installs
`core.autocrlf=true` system-wide, so a Windows clone materialises CRLF. The
portable baseline failed on that checkout and the Commerce Core integrity check
reported a checksum mismatch for content that was never modified.

`WebEngine\Backend\Integrity\CanonicalContent` is now the single authority:
CRLF and lone CR are folded to LF before hashing. The migrator calls it
instead of repeating the comparison inline, and the reviewed ticker markup,
the account controller markup, the Kayito bundled stock reference and the
installer checksums are compared through it. The installer derives the
migrations location from the migrator that owns the files rather than a stale
literal, so `php install/commerce.php verify` reaches the checksums.

Evidence: `dev/tests/content-identity-portability.php` (23 checks) proves each
reviewed baseline holds for the checkout copy, an LF copy and a CRLF copy, and
that a changed value, an added line and a removed character still fail.
Portable gate passes 6,974 / 129 unit suites, 78 PHP/Node fixtures and 18 UI
Kit contracts, exit 0, with the unit baseline unchanged from before the work.
Four authentic catalog suites, SQL Server/TLS deployment, recovery and full
install/upgrade evidence remain open. No installed site was contacted.

### Account recovery is a one-time link (2026-10-29)

The recovery key was an MD5 of the account id, the username and the current day, and
`Encode`/`Decode` are identity functions in the installed source, so the link carried
the account id, the address and that key in clear text. A recovery could therefore be
completed without receiving the mail, the password was written before the notification
so a mail failure stranded the account, and the request step revealed whether an
address was registered.

`Account\Workflows` now issues a single-use token from the system entropy source and
delivers a one-time link that never carries the address. The member chooses the new
password, the pending request is consumed so the link cannot be replayed, an expired
request is removed, and a known and an unknown address produce the same public outcome.
The derived daily code is refused unless the operator enables `legacy_recovery_code`.
The pending request reuses the reviewed pending-credential request table, so no
installation needs a new table or an upgrade step.

Evidence: the account workflow suite carries 238 checks and the controller suite 88,
covering the token lifecycle, replay, expiry, password policy, enumeration, CSRF and
the compatibility mode. Portable gate passes 6,974 / 129 unit suites, 78 PHP/Node
fixtures and 18 UI Kit contracts, exit 0. The native channel still exposes no recovery
route, and the approved SQL Server composition, driver validation and install/upgrade
exercise remain open. No installed site was contacted.


### Concurrent native-provider/recovery integration (2026-10-29)

Integrated native provider commit 348525b with the independently published content
identity (17c37bf) and one-time recovery (9ec1725) commits. Both authority decisions
are retained: CanonicalContent owns reviewed text identity, Workflows owns recovery,
and AutoDraftRuntime/PasswordCodec/CredentialQueries own native credential semantics.
There is no native recovery endpoint or second recovery engine. Documentation
conflicts preserve both evidence histories; concurrent implementation is unchanged.
Fresh combined gate: 7,073 / 130 unit suites, 78 offline PHP/Node fixtures, 18 UI Kit
contracts and 50 real native-browser checks pass. Four authentic catalog suites,
real SQL Server/approved handles and install/operational recovery remain open.


### Recovery authority shared with a guarded native channel (2026-10-29)

RecoveryFlow now owns token issuance, validation, expiry and completion coordination
without global helpers. Legacy Workflows delegates through LegacyRecoveryRepository;
its compatibility code remains explicit and legacy-only. No new credential SQL,
password algorithm or token store is introduced. Native routes require the separate
AtomicRecoveryRepository contract: exact-token/expiry matching and credential
update in one transaction, rollback on failure and conditional cleanup. The old
sequential adapter is not promoted to that atomic contract.

The native backend is optional, CSRF guarded and IP throttled, with uniform request
responses and safe errors. The full UI and approved SQL Server/mail implementation
remain pending. Evidence: 68 clean-package browser/API checks, 238 existing workflow
and 88 controller checks; portable baseline 7,073 / 130 suites, 78 offline fixtures,
18 UI Kit contracts. Four external catalogs and live SQL Server integration remain
unrun. No live providers, activation or deployment were used for this slice.

## 2026-10-29 — Native OmniDragon Editor operation ownership

This supersedes the earlier navigation/handoff-only slice, not the SDK readiness limits.

- Native execution now lives in `C:\xampp\htdocs\admincp\inc\omnidragon-editor-controller.php`, `omnidragon-editor-operations.php`, `omnidragon-editor-forms.php` and `omnidragon-editor-balances.php` in that same directory. The four former player implementation files are compatibility-only require_once loaders, with no copied functions or alternate writer. Historical function/service names remain compatible.
- `C:\xampp\htdocs\admincp\inc\player-entry.php` authorizes/selects the view; `C:\xampp\htdocs\admincp\inc\zenda-editor.php` owns rendering/execution of native operations before optional Owner-only SDK inspection. Authorized non-Owner operation access does not acquire SDK rights. Existing bookmark anchors remain.
- SDK Edit account/character selection directly opens the exact canonical native target; no intermediate Edit link panel or editable SDK snapshot is created. An exact-target check prevents reload loops when restoring the current native selection. This is server-rendered request execution, not asynchronous inline editing or a new SDK save adapter.
- Existing account/character section forms, password, moderation/IP blocking and balance-adjustment orchestration retain established persistence services, permission checks, confirmations, CSRF, version/ownership checks and transaction semantics. This bounded migration changes ownership/composition, not database algorithms or the host bootstrap.
- Visible verification: 415 hub, 196 isolated Chromium browser, 262 established-editor, 85 moderation, 51 balance, 691 editor-contract, 46 SDK integration, 47 transport and 137 DOM checks passed; targeted fast runner passed. Explicit exit codes were 0. PHP lint for affected runtime files and production JS syntax passed. Portable `dev/verify.php` passed with 18 contract checks (before the final additional hub/DOM assertions; those were then rerun successfully).
- Browser tests intercept synthetic origins only and verify actual native form target inputs after direct selection. No installed HTTP, SQL, provider, configuration, deployment or activation changes were performed. Git status could not be obtained: this workspace is not a Git repository.
- Open: storage/backup and non-integrated SDK snapshot/save caller parity; full elimination of host dependencies; four external-catalog suites; approved SQL Server, deployment and operational integration certification. Character-services configuration remains its distinct permissioned workflow. No claim that all SDK mutations or platform independence are complete.
## 2026-10-29 - The legacy player editor is retired; one authority remains

This supersedes the earlier "native OmniDragon Editor operation ownership" entry. The parallel SDK player editor was deleted rather than merged, because merging it would have kept two authorities for the same account and character fields.

- Removed: `includes/backend/src/Modules/ZendaEditorModule.php` and its fifteen `/api/v1/admin/zenda-editor/` routes; the twenty-five classes under `includes/backend/src/Admin/ZendaEditor/`; `admincp/js/zenda-editor.js` (147 KB); `admincp/css/components/admin-zenda-editor.css`; `admincp/inc/zenda-editor.php`; the four `player-*.php` compatibility loaders; and the twelve SDK fixtures. `Kernel` no longer registers the module, so no retired route is reachable.
- Retained as a delegating anchor only: `#legacy-player-manager`. It selects the workspace and owns no renderer, reader or writer. Every old module URL remains a compatibility entry that selects a view of the one editor.
- The capability the SDK alone provided is native. `Admin\OmniDragonEditor\InventoryEditor` (service `admin.inventory_editor`) is a third tab of the OmniDragon Editor and reads and writes the character inventory, the character equipment, the account warehouse and the extended warehouse. It depends on the new `Database\Universal\StorageInterface` port, which `UniversalStorageEngine` implements, so the published mapping, the capability registry, the codec framework, the geometry, the 2D packing rule, the offline proof and the compare-and-set stay with the authority that owns them.
- The editor owns no SQL, no codec, no geometry and no game table. `dev/tests/admin-player-storage.php` asserts that against the source of both the facade and the view, and proves the role gate, the CSRF requirement, the explicit confirmation, the retargeting refusal, the serial compare-and-set, the authority's own refusal wording and that opening the tab writes nothing.
- `AdminPolicy` gained the `playerinventory` module at administrator level, so the storage tab and its controls are offered only to the roles that may write storage.
- Two retired capabilities are open rather than lost: character clear-PK, and a durable before-image journal for backup, export and restore. The retired backup implementation could never run, because no installer ever provisioned its journal table.
- Verification: the portable `dev/verify.php` baseline passed. `admin-player-hub` 421, `admin-players` 262, `admin-player-storage` 40, `admin-assets` 1499, `admin-navigation` 761, `admin-player-balances` 51, `admin-player-directory` 43, `admin-player-moderation` 85 and `admin-player-currency` 74 passed. The four external-catalog CommerceCore suites remain NOT RUN because they require an authorized external schema snapshot that this workspace deliberately does not contain.
- No installed HTTP request, live schema discovery, database migration, provider call, deployment or activation was performed. Git status could not be obtained: this workspace is not a Git repository.
## 2026-10-29 - Player storage is an SDK capability; silent container rejections are reported

This supersedes the previous entry's statement that the editor storage facade is `Admin\OmniDragonEditor\InventoryEditor` under an `admin.inventory_editor` service. Both are gone.

- Player storage moved into the Omniversal SDK. `Omniversal\PlayerStorageInterface` and `Omniversal\PlayerStorage` are the SDK gateway, published as `omniversalSdk()->playerStorage()`, over the `Database\Universal\StorageInterface` port implemented by `UniversalStorageEngine`. The editor asks the SDK and owns no storage service, so the editor and the player pages share one container vocabulary.
- The container readiness is now part of the contract. The SDK reports the authority's own status, reason, read and write readiness and named table for every container, so the editor states the refusal instead of describing it in its own words.
- The semantic mapper keeps the candidates it rejected and the role outcome for each one, and publishes them only for tables that named the container or answered a role. A container that cannot be published now says what it saw instead of nothing.
- The legacy overview readers are dissolved. `LegacyOverviewCounts` and `LegacyOverviewDirectory` are deleted, `admincp/modules/home.php` asks only the SDK, and `MappedOverviewReads` owns the directory statement and projection directly. The legacy behaviour is frozen as expected values in `tests/CommerceCore/Unit/OmniDragonOverviewMappedParityTest.php` (71 checks, up from 50).
- Evidence: `dev/tests/admin-player-storage.php` 50 checks and `dev/tests/universal-warehouse-container.php` 23 checks, both fixture-only. No live HTTP, SQL, migration, provider call, deployment or activation.
## 2026-10-29 - One SDK, one interface, one parent

- The legacy player SDK was dissolved into the Omniversal SDK. There is no second player module, no second route family and no second browser application; the read-only visual workspace is an SDK gateway.
- Module enable/disable was removed from the platform. The registry is a read-only projection and a registered member is always active, so a member can no longer be switched off from the administration surface.
- The commerce administration surface was dissolved into four OmniDragon Family members, each owning its own sections. Commerce Core is no longer a family member.
- Setup, warnings and diagnostics moved to the SDK compatibility-mappings surface. The commerce surface no longer routes them.
- The Commerce Core master switches were removed and each feature's own configuration became the single switch.
- Evidence: CommerceCore portable 7575 checks across 142 suites; `dev/tests/admin-commerce-family.php` 115 checks; `dev/tests/admin-workspace.php` still red while the setup screen is restored. Fixture-only; no live HTTP, SQL, migration, provider call, deployment or activation.