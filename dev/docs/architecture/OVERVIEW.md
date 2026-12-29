# Website architecture discovery

Requested shared image integration, 2026-10-13: restored root img assets now live inside templates/default/img. The bootstrap maps the legacy shared image, country flag and online/offline URL constants to the selected template. Guild profiles continue using getCountryFlag without changing their markup. Commercial release .8 includes 252 added assets and requires every country GIF and shared status image before packaging. The guild-language fixture passed 40 checks with actual template paths and synthetic country data; all 34 offline PHP suites and 4,802 commercial checks passed. No installed bootstrap, player data or SQL was used by these fixtures. See [packaging responsibilities](../../documentation/COMMERCIAL_BUILDER.md).

Requested commercial documentation simplification, 2026-10-13: release `.7` ships a single customer README.md at the package root with current installation steps and mandatory removal of install/ after use. Manifest filtering and package checks omit other guides and demonstration pages while retaining executable dependencies and legal notices. Internal developer guides remain private. The dedicated commercial suite passed 6,682 checks with one complete obfuscated ZIP build, and all 34 offline PHP suites passed. No installed account, SQL schema, provider setting, issued license or historical customer package was changed. See [builder responsibilities](../../documentation/COMMERCIAL_BUILDER.md).

VIP Store URL follow-up, 2026-10-13: the payment URL resolver ignores older example.com placeholders; AdminCP exposes return and webhook overrides for Paymentwall, MercadoPago and Tebex while retaining PayPal's controls. Clean release defaults derive callbacks from the configured or detected website. The default logo is now the requested “Your logo” image. See [verification and scope](../VIPSHOP-PAYMENT-URLS-2026-10-13.md). No installed provider settings or orders were changed.

Commercial neutral-brand preparation, 2026-10-13: public views share configured identity through SiteBranding; the header uses the template logo with a neutral commercial asset override. Fresh package defaults contain generic URLs and disabled sample reward campaigns. The builder preserves signed-license compatibility while using generic public errors and CLI documentation. See [scope and verification](../COMMERCIAL-PREPARATION-2026-10-13.md). Installed settings and gameplay writes remain unchanged.

Requested VIP Store and recent-log fixes, 2026-10-13: the existing AdminCP entry delegates catalog preparation/validation to its focused product helper and persists through the shared atomic configuration repository, refreshing the request cache. Dynamic products, inactive drafts, explicit removals and disabled fresh provider defaults are included in commercial manifest `.4`. Narrow ODBC parameter casts and safe missing-request/empty-wallet handling address errors found after the authorized log reset. See [scope and verification](../VIPSHOP-ADMIN-FIXES-2026-10-13.md). No gameplay mutation, provider charge or schema change was executed.

Requested payment packaging fix, 2026-10-13: runtime exclusions now match directories only, retaining the payment Runtime.php class. PackageRequirements requires every backend application PHP source file and Builder verifies payment-runtime autoloading before ZIP publication. The local website class was restored and a minimal protected patch ZIP was prepared for the live copy. See [scope and verification](../PAYMENT-RUNTIME-PACKAGING-2026-10-13.md); no installed SQL/provider/credential/XAMPP operation was performed.

Requested external URL fix, 2026-10-13: redirect mode 3 validates complete HTTP/HTTPS URLs independently of internal route construction, fixing Community Rewards/legacy vote-site links and same-site absolute AdminCP links. VIP gateway entry routes and hosted provider redirects retain their existing behavior. Actual helper/controller HTTP fixtures and the offline baseline passed; only the two approved source hashes were updated in the commercial manifest. See [redirect correction](../URL-REDIRECTS-2026-10-13.md). This does not resume deferred gameplay/database work.

Requested YAK Pro migration, 2026-10-13: the commercial builder replaces PHPBolt with pinned YAK Pro/PHP-Parser tools inside htdocs and retains signed domain licensing. Customer ZIPs include every PHP Ed25519 runtime dependency and no native-loader setup. Per-file compile checks, a complete dependency catalog and extracted-ZIP execution on PHP -n block incomplete packages. Existing owner keys/records and older packages are preserved. See [YAK Pro workflow](../../documentation/YAKPRO.md). This does not resume deferred gameplay/database work.

Commercial packaging follow-up, 2026-10-13: the owner builder now audits required configuration/module/class/asset/schema dependencies and runs the encrypted AdminCP filesystem checker before publishing each ZIP. Writable metadata, empty runtime slots and a plugin directory are generated without copying installed state. The private XAMPP dependency kit and Spanish guide are described in [commercial architecture](../../documentation/ARCHITECTURE.md) and [installation instructions](../../documentation/XAMPP_DEPENDENCIES.md). Verification remains synthetic; this does not resume deferred gameplay/database work.

Separate commercial CMS work, 2026-10-12: see `documentation/ARCHITECTURE.md` and the commercial documentation. The owner's later direction requires internal application configuration: Xsolla now uses `includes/config/private/webengine-xsolla.json`, with external overrides rejected and HTTP access denied. Owner licensing/build/recovery tools are in denied `license/private/commercial/`, excluded from commercial packages. This supersedes historical outside-root storage descriptions below without changing payment settings or gameplay persistence.

Separate requested Community Rewards UI update, 2026-10-12: the shared vote template omits Sharing and Discord navigation and panels when their prepared service state is disabled, and falls back to Voting for disabled selections. Reward services and persistence remain unchanged. Synthetic tab rendering, JavaScript navigation, PHP syntax and the offline baseline were checked; no installed account or database writes were exercised. This does not resume deferred refactoring phases.

Separate Xsolla environment follow-up, 2026-10-12: the owner can select Production and save through the existing owner/POST/CSRF/revision-protected AdminCP form. Its environment choice derives private production_owner_approved without falsifying historical sandbox/security attestations; Sandbox clears this authorization. Complete enabled settings and immutable signed fulfillment bindings remain required. At the explicit user's request the local private file was saved in Production, with credentials/mappings/other settings preserved. The description distinguishes supported mobile-game integrations from PC emulator/private-server eligibility requiring Xsolla project approval. Public webhook signature/deployment mismatch and actual real-payment verification remain unresolved. This does not resume deferred refactoring phases.

Separate support fix, 2026-10-12: [login and registration session recovery](../AUTH-SESSION-RECOVERY.md) removes shadowing session-cookie scopes and refreshes stale form tokens before protected native submissions. The existing account and CSRF policies remain in place. Local native-cookie, isolated DOM and actual-form Chrome checks passed; the broader offline plan has an unrelated Xsolla fixture failure. This does not resume deferred refactoring phases.

Discovery date: 2026-10-09 (America/Buenos_Aires). Scope: Phase 1, source inspection and isolated verification only.

Separate requested setup update, 2026-10-12: [Reusable installation and recovery](../../install/README.md) replaces the stock 1.2.5 wizard with a filesystem-key gate and standalone setup helpers for configuration backups, committed server mappings, additive website schemas, metadata-validated currency presets and canonical administrator recovery. It avoids the website bootstrap and scheduler, retains existing configuration/data/destinations, and bundles the fifteen reviewed `dev/sql` schemas. Setup-specific synthetic fixtures and the existing offline baseline are the verification boundary; no live schema/account/configuration changes are implied. The closed refactoring engagement remains closed.

The currency-selection follow-up keeps unchecked presets optional, including unsupported Ruud and an entirely empty selection. The request adapter retains submitted checkbox choices across errors and Back navigation. `SetupCurrencies::register()` automatically skips IDs reserved by missing unbound package references inside its existing transaction, removing only its just-inserted collision row before continuing; existing definitions and IDs remain immutable. The request adapter supplies these reserved IDs regardless of connection changes or maintenance status. Every native or custom currency is covered without requiring optional bindings, and unavailable saved currencies stay informational and unchanged. Explicit future bindings still require selected compatible account currencies. Verification is recorded in [TESTING](../development/TESTING.md).

Separate requested module replacement, 2026-10-11: [Castle Siege](../CASTLESIEGE.md) uses `castle.siege`, focused native-read/website-ledger persistence, immutable account reward snapshots and transactional Guilds claims. Rankings and AdminCP reuse existing routes, layouts and security. Native metadata and seven TOP-zero query shapes were verified with no player rows or game writes. After explicit user approval, its four website tables were installed; read-only checks confirmed required unique indexes and an enabled 60-second task with matching checksum. Actual battle observation and account delivery remain unverified, and the native calendar is archived. New opt-in typed database helpers address installed ODBC numeric binding without changing legacy calls. The closed refactoring engagement remains closed.

Separate requested payment fix, 2026-10-11, followed by the 2026-10-12 webhook/pricing update: [Xsolla](../XSOLLA.md) keeps its private settings, order reservations and signed fulfillment service. The sandbox-only catalog fallback remains available for opaque tokens rejected by client order reads; production still requires actual order preflight. Authenticated provider catalog/order and signed bound item data now supply positive recorded price/currency, including base-price changes. Mapping prices are estimates; saved account/SKU/quantity/reward benefits remain invariant and gross tax/fee/conversion totals do not determine benefits. AdminCP mappings select existing products/variants and submit bounded JSON. This separately requested work does not resume deferred refactoring phases.

The Xsolla follow-up reads native Authorization headers when Apache omits the PHP server variable, with signature authentication still preceding JSON/runtime/database access. `CheckoutException` carries bounded provider-stage/HTTP/numeric-code identifiers and an optional validated provider API trace ID into the existing checkout logger; raw provider messages and tokens remain excluded. Isolated fixtures cover these paths; public webhook configuration and a valid-account provider payment remain separate deployment checks. The Headless Checkout SDK review confirms that a custom UI still requires a successful backend payment-token request; the SDK has not been installed.

Separate financial callbacks can omit purchase.order, transaction.external_id and custom parameters. A correctly scoped signed first event is persisted as an unchanged raw-body SHA-256 receipt plus an explicit domain-separated evidence marker bound only to event kind/project/environment/account/transaction. It is acknowledged so Xsolla's sequential item callback can proceed. The bound item callback adopts the exact marker in the owning SQL transaction; no recent-order or amount guess is used. Supplied order data stays validated. Optional permission-controlled WHT/acquisition, saved-account/card/3DS, custom and refund details never gate fulfillment or enter logs. Existing backend JSONL diagnostics record bounded phases, codes and outcomes without raw callbacks or sensitive fields.

The 2026-10-12 source uses the same atomic/idempotent WCoin/VIP grant path for sandbox, recording sandbox_paid, fulfilled/delivered and sandbox_fulfilled with Sandbox rewarded display text and a distinct transaction prefix; sandbox remains excluded from Hall of Honor. After explicit user approval, dev/sql/upgrade-xsolla-sandbox.php --apply completed successfully. Read-only installed metadata confirms CK_XSOLLA_FULFILLMENT permits either environment only with both payment/item proofs and remains enabled/trusted. That deployment changed no accounts, balances, orders, private/provider settings or production gates. Actual public provider payment and resulting local reward commit remain unverified; non-production SQL behavior checks are separate from metadata verification.

A filtered read-only settings check confirms enabled/sandbox/ready are already true; no private file was edited. Positive gross financial totals can retain up to 12 fractional decimal places without entering price/reward calculations, while stored item/catalog prices retain exact two-decimal precision. The shared payment body reader accepts an optional rejection observer so oversize failures use the same 1 MiB policy and sanitized diagnostics.

Separate support update, 2026-10-10: AdminCP's Support Tickets controller keeps request authorization and mutations on the existing `legacy.support` service, while `admincp/inc/support-tickets-view.php` renders a Team Inbox layout. The AdminCP route, ticket tables and configuration schema are unchanged. The shared UserCP inbox CSS is loaded with AdminCP colors. This user-requested page update does not resume the deferred support dependency extraction.

Separate AdminCP updates, 2026-10-10: [Player editor currencies](ADMIN_PLAYER_MANAGER.md) use the existing backend wallet for catalog, owner, metadata and current-balance checks on the same transaction connection. [Lottery and Gift Codes](../ADMINCP.md) are permission-filtered normal module cards, with their embedded action routes and assets preserved and no separate navbar links. AdminCP now loads the complete local Font Awesome 6.4.0 bundle and removes the blocked remote Flot font import; security headers remain unchanged. These user-requested changes do not resume deferred refactoring phases or alter schemas.

Separate Backend API update, 2026-10-10: [Server Mode draft deletion](../../dev/docs/server-modes.md#delete-custom-drafts) keeps owner/CSRF/confirmation handling in the AdminCP request adapter and deletion rules in `Game\ServerModes`. The configuration repository owns the locked revision check and atomic record removal. Only saved unactivated custom drafts are eligible; defaults, registered adapters and active or committed profiles are protected. No SQL connection or schema change is involved.

Separate profile update, 2026-10-10: [SPK](../SPK_PROFILE.md) registers native defaults inspected against the selected SPK5.2 database, including short Coin columns and thresholded dense Gens ranking. Metadata and top-zero SQL checks passed without player rows or activation. The profile does not install website ledgers or migrate currency/VIP settings.

Separate feature update, 2026-10-10: [Lottery](../LOTTERY.md) adds `account.lottery`, focused persistence/reward adapters, MyAccount claims, AdminCP management/history and an automatic task. Rewards reuse the owning currency/VIP connection and established rules. Its additive schema is installed; integrated checks used synthetic connection-local temporary tables. The closed refactoring engagement remains closed.

Phase 2 update, 2026-10-09: [target boundaries](TARGET_ARCHITECTURE.md), root/development guidance and an explicit offline runner are implemented. My Account now uses account/credit/history read interfaces and compatibility adapters; its SQL history query lives in a repository instead of Kernel. Its data/UI behavior is preserved by regression and before/after fixture checks. See [the read contract](ACCOUNT_DASHBOARD.md) and [phase results](REFACTOR_PLAN.md). The discovery statements below describe the original Phase 1 snapshot where noted.

Phase 3 update: [shared diagnostics](DIAGNOSTICS.md) add trusted request/module/operation context, severity/error identifiers, sanitized development traces and PHP warning/exception/fatal observers. Existing response adapters retain their contracts; legacy version/castlesiege failure text is now generic. Database failure references remain compatible and gain request correlation. Legacy module message catches, standalone scripts and live Apache/MSSQL/provider behavior retain the limits described in that document.

Phase 4A update: Handler prepares public shell data for default/backup, plus the default ticker and homepage events through `public.shell`, `public.ticker` and `public.home-events`. Those views consume prepared arrays. Selected `NewRankings` compatibility methods now prepare data for [Rankings/Renderer](../../includes/backend/src/Rankings/Renderer.php); SQL/cache/enrichment and constructor DDL remain in the legacy class. Backup homepage preparation and other mixed modules remain future slices; this does not complete Phase 4.

Phase 4B update: nine registration, verification, recovery, password and email operations now pass through the compatible [Account facade](../../includes/classes/class.account.php) to [Workflows](../../includes/backend/src/Account/Workflows.php), a focused repository and a legacy mail adapter. Kernel registers `account.workflows` as a lazy factory; each facade call supplies its existing account connection and PasswordCodec to a fresh workflow service. Messages, redirects and automatic login stay in the facade. `common`, login, Email and the five existing controllers retain their implementations. See [the workflow contract](ACCOUNT_WORKFLOWS.md) for preserved policies and remaining limits.

## Status and evidence

Phase 4C1 prepares a separate Character wallet repository and synthetic compatibility checks. The user selected offline preparation without switching active writes. CharacterPanel, legacy Character, Kernel composition and controllers still use their existing implementations; [CHARACTER_DEPENDENCIES](CHARACTER_DEPENDENCIES.md) records policy differences and the non-production SQL integration gate.

Phase 5A1 adds per-handle repository-operation labels and effective logical connection aliases to existing database failure records. The history query and credential creation's locked read/insert now supply trusted labels on their existing owners. Query/result/cursor/transaction semantics and connection defaults remain unchanged; [DATABASE_RELIABILITY](DATABASE_RELIABILITY.md) records the remaining driver, legacy mutation and commerce work. Phase 5 is not complete.

This installation is a **modular PHP application with a substantial legacy WebEngine layer**. It already has a namespaced backend, lazy service container, versioned API router, configuration repository, shared session/security code, and a compatible database facade. It does not consistently separate controllers, business rules, persistence, and presentation. Building a replacement framework or assuming conventional MVC would misrepresent the current system.

No application behavior, configuration, schema, balance, reward, payment, URL, or interface was changed during this discovery. Earlier My Account changes remain part of the baseline: only credit configurations enabled for display appear, and an empty wallet hides the entire balances section.

Evidence comes from deployed source, directory inventory, PHP/Node runtime inspection, and eight reviewed synthetic fixture suites. We did not inspect secret values, player records, operational log contents, or live database metadata. No live HTTP request, payment-provider request, schema installer, or SQL integration suite was executed. A file's presence does not prove it is enabled or reachable in the installed configuration.

Read the companion documents:

- [Module map and source inventory](MODULE_MAP.md)
- [Request and operation data flows](DATA_FLOW.md)
- [Dependencies and compatibility contracts](DEPENDENCIES.md)
- [Account workflow contract](ACCOUNT_WORKFLOWS.md)
- [Phased refactoring roadmap and verification baseline](REFACTOR_PLAN.md)

## Repository structure

| Location | Actual responsibility |
| --- | --- |
| `index.php`, `.htaccess` | Public HTML entry point, Apache rewrites, cache/security headers |
| `includes/webengine.php` | CMS bootstrap: session, global constants, configuration, server mappings, plugins, handler, task shutdown hook |
| `includes/backend/` | Autoloading, composition root, application services, API infrastructure, security, diagnostics, task scheduler |
| `includes/classes/` | Legacy global classes; several are compatibility loaders; some combine business logic, SQL and rendering |
| `includes/functions.php` | Global configuration, language, cache, form, URL, authentication and presentation helpers |
| `includes/config/` | Deployment JSON, module XML, table mappings and compatibility/timezone PHP; some files are private |
| `modules/` | Include-based public and account controllers, plus older mixed controller/view implementations |
| `templates/default/`, `templates/backup/` | Two template trees, PHP shell/partials, CSS, JavaScript, fonts and artwork |
| `admincp/` | Separate admin shell, policy-protected module dispatcher, configuration and player workspaces, vendor assets |
| `api/`, `tebex/` | Versioned JSON API, legacy APIs, payment entry points and compatibility callback paths |
| `includes/payments/` | Shared shop and gateway/checkout/webhook implementations |
| `includes/cron/` | Fifteen task scripts; cache refreshes and some game/account maintenance operations |
| `includes/cache/`, `includes/logs/` | Runtime snapshots, limit/lock state and diagnostic/audit output; not public-source fixtures |
| `dev/` | Custom test runner, PHP/JS/HTML fixtures, explicit SQL integration/install tools, diagnostics and generated artifacts |
| `docs/` | Existing feature/operations documentation plus this architecture discovery |
| `MuUpdate97D/` | Game update assets/archives; redistribution rights and release scope need separate review |

Phase 1 inventories included 60 namespaced backend PHP files; Phase 2 adds seven Account read contracts/adapters, reaching 67, and Phase 3 adds RequestContext/ErrorHandler, reaching 69. Phase 4A adds three PublicSite read services and Rankings/Renderer, reaching 73. Phase 4B adds seven Account workflow components, bringing `includes/backend/src/` to 80 PHP files, or 84 with the four backend bootstrap/autoload/defaults/class-map files. Phase 4C1 stages two Character wallet components, reaching 82 source / 86 total backend PHP files without changing active composition. Current filename inventories include 50 public/account module PHP files, 72 admin module PHP files, 23 admin include PHP files, 27 API PHP files and 15 cron PHP files. The earlier public/account inventory contained 53 and the API inventory contained 31; their three/four absent paths remain annotated in MODULE_MAP. There are now 32 top-level legacy application class PHP files, with the absent `class.ayuda.php` retained as a historical record; the preceding inventory listed 33 and the Phase 1 overview reported 34. Nested class directories include third-party code and must not be treated as new application services. The two template trees contain 56 PHP files in total. Exact file inventories are in [MODULE_MAP](MODULE_MAP.md).

## Current architecture

```mermaid
flowchart TD
    Browser[Browser] --> Apache[Apache rewrites]
    Apache --> Public[index.php / CMS bootstrap]
    Apache --> Admin[admincp/index.php]
    Apache --> API[api/v1/index.php]
    Provider[Payment provider] --> Callback[Existing payment callback endpoints]
    Public --> Handler[Legacy Handler and template shell]
    Handler --> Controllers[modules/*.php]
    Handler --> PublicReads[PublicSite shell / ticker / homepage events]
    PublicReads --> Services
    PublicReads --> Views
    Admin --> AdminModules[Admin policy and module workspaces]
    API --> Router[Kernel / registry / API router]
    Controllers --> Services[Namespaced services and legacy classes]
    AdminModules --> Services
    Router --> Services
    Callback --> Services
    Services --> DB[Connection provider / dB facade / raw PDO]
    Services --> Files[Configuration and runtime cache]
    Services --> Integrations[Mail and external gateways]
    DB --> MSSQL[(Existing SQL Server databases)]
    Controllers --> Views[Template partials or embedded HTML]
    Handler --> DB
    Handler --> Scheduler[Cache producers / shutdown scheduler]
    Scheduler --> Services
```

The diagram describes existing dependencies, including undesirable ones. The migrated shell/ticker/default homepage event views receive prepared data, while other templates, including backup home, still construct services and read data. The Account workflow service consumes repository and mail interfaces; its repository still delegates shared reads/writes to `common`. Some other legacy services generate HTML and retain persistence inside business classes. API module objects register routes, but they are not replacements for the older website modules.

## Existing foundations to retain

| Foundation | Source and current guarantee |
| --- | --- |
| Compatible autoloading | [autoload.php](../../includes/backend/autoload.php), [legacy-map.php](../../includes/backend/legacy-map.php): namespace-to-file loader and explicit legacy class map, without Composer |
| Explicit composition | [Kernel.php](../../includes/backend/src/Kernel.php), [Container.php](../../includes/backend/src/Container.php): lazy factories, request-local instances, cycle/duplicate checks and provider extension points |
| Typed configuration access | [Repository.php](../../includes/backend/src/Config/Repository.php): JSON/XML caching, validated paths, guarded updates and environment overrides |
| Database contracts | [class.database.php](../../includes/classes/class.database.php): legacy returns, strict helpers, cursor cleanup, transaction ownership and rollback |
| Security infrastructure | [Security source](../../includes/backend/src/Security/): hardened sessions, CSRF, admin elevation/policy, plugin path validation and rate limiting |
| Thin module example | [My Account controller](../../modules/usercp/myaccount.php) → [Dashboard service](../../includes/backend/src/Account/Dashboard.php) → [template](../../templates/default/inc/account/dashboard.php) |
| Public read preparation | [Handler](../../includes/classes/class.handler.php) → [PublicSite read services](../../includes/backend/src/PublicSite/) → existing shells, default ticker and default homepage event view; [Renderer](../../includes/backend/src/Rankings/Renderer.php) consumes legacy-prepared ranking data |
| Account workflow coordination | [Account](../../includes/classes/class.account.php) preserves public response behavior; [Workflows](../../includes/backend/src/Account/Workflows.php) consumes persistence/mail contracts using the existing owner and codec |
| Critical commerce boundary | [Shop.php](../../includes/payments/Shop.php), [CreditCurrencies.php](../../includes/backend/src/Commerce/CreditCurrencies.php): saved order destinations, configured currencies and transaction-owned fulfillment |
| Existing regression seams | [dev/README.md](../../dev/README.md): synthetic services, SQLite/fake connections, template rendering and optional SQL integration suites |

## Architectural findings

| Finding | Evidence | Refactoring implication |
| --- | --- | --- |
| Include context is an implicit dependency | `Handler::loadModule()` and `loadAdminCPModule()` share globals; `loadModuleConfigs()` replaces global `$mconfig` | Introduce request/view inputs gradually; preserve route/config timing until covered |
| Presentation and reads remain mixed | Phase 4A extracts shell/ticker/default home event preparation and selected ranking markup; backup home, other helpers, Hall renderers/dashboard and legacy ranking SQL/cache remain mixed | Continue one coherent slice at a time with generated-markup checks |
| Account persistence is partly isolated | Phase 4B extracts private/direct Account workflow SQL and mail orchestration; shared validated reads/writes remain in unchanged `common`, and country/server methods remain in Account | Preserve legacy results and the supplied transaction owner when migrating further responsibilities |
| Overlapping character implementations | Unified `CharacterPanel` and legacy `Character` modules coexist | Compare operation behavior before routing one path through the other |
| Wallet persistence is duplicated | `CharacterPanel::credits()` implements configured wallet SQL separately from `CreditCurrencies` | Consolidate only after proving owner, offline, bounds and transaction semantics |
| Diagnostics are inconsistent | API/outer entry points sanitize exceptions; legacy Handler displays exception messages; other modules call `error_log()` independently | Extend existing logger and request context instead of adding another unrelated logger |
| Reads can have side effects | Cache reads refresh producers; normal HTML requests register scheduled work; `NewRankings` constructor conditionally creates its definition table | Isolate test bootstraps and separate schema/setup responsibilities in a reviewed later change |
| Some older mutations need characterization | Legacy Zen purchase and character marketplace have sequential wallet/game writes | Treat as high-risk persistence migrations; their activation and live outcomes were not tested |
| Publication tooling is incomplete | Phase 1 lacked root Git metadata, README, AGENTS, ignore rules, application dependency manifest and CI; Phase 2 adds README/AGENTS guidance, while publication/tooling preparation remains pending | Prepare a curated source baseline later; current web access rules do not make the tree publication-ready |

These are source findings, not a claim that every reachable feature is broken. Details and verification requirements are in the roadmap.

## Important operational limits

The inspected CLI is PHP 7.4.33 on Windows, with PDO ODBC and SQLite available. Apache's loaded PHP configuration, the selected deployment database driver, actual schema, active modules, gateway setup and server profile were not established through live execution. Preserve PHP 7.4 syntax and Windows paths/rename/lock behavior until a separately reviewed environment change.

Do not treat `http://localhost/` as an isolated test environment. `includes/functions.php::loadCache()` can refresh registered producers, and `includes/webengine.php` schedules due tasks on successful HTML requests. Some tasks mutate installed tables. Phase 1 deliberately avoided this path.

## Documentation precedence

Existing [BACKEND.md](../BACKEND.md), [API.md](../API.md), [ADMINCP.md](../ADMINCP.md), [PAYMENTS.md](../PAYMENTS.md), [COMMERCE-CURRENCIES.md](../COMMERCE-CURRENCIES.md) and [TEMPLATES.md](../TEMPLATES.md) remain useful feature references. Some examples refer to an older `webengineExample` root or predate configured-credit-only My Account behavior. This discovery uses `C:\xampp\htdocs` and current source; historical descriptions are not evidence that a deployment setting or integration is active. Existing documents were not rewritten in Phase 1.
