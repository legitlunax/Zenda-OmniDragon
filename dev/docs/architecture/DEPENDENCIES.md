# Dependencies and compatibility

Discovery date: 2026-10-09. Values below describe inspected source or explicitly measured CLI tools. They do not certify the live Apache/MSSQL/provider environment.

## Runtime baseline

| Dependency | Observed state | Constraint |
| --- | --- | --- |
| Windows/XAMPP | Workspace `C:\xampp\htdocs`; explicit PHP path `C:\xampp\php\php.exe` | Preserve path handling, ACL assumptions, file locks and same-directory replacement behavior |
| PHP CLI | 7.4.33, ZTS, Visual C++ 2017 x64 | Retain PHP 7.4 syntax; a runtime upgrade is a separate deployment decision |
| SQL access | PDO, PDO_ODBC and ODBC loaded; PDO_SQLite available for fixtures | Preserve the actual deployment DSN/driver and T-SQL behavior |
| Other SQL drivers | `pdo_sqlsrv`, `sqlsrv`, `pdo_dblib` not loaded in inspected CLI | Their source branches are compatibility options, not verified alternatives on this machine |
| Parsing/security | JSON, SimpleXML, DOM, libxml, session, filter, hash, OpenSSL, SPL loaded | Existing config, body, markup and authentication workflows rely on these |
| Text/media/network | mbstring, curl, GD, fileinfo, iconv loaded | Preserve multibyte copy, mail/provider transport and image behavior |
| Node | 24.21.0, available on PATH | Used for syntax and isolated browser-interaction fixtures, not production PHP bootstrapping |
| Python | 3.14.8, available on PATH | Development/artifact tools only |
| Git/Composer/PHP PATH | Git and Composer not found; PHP absent from PATH | No Git diff/history/remote audit or dependency-manager/static-analysis run was possible |

PHP's web SAPI version, extensions and php.ini may differ from the CLI; they were not probed. Database host/names/users, payment keys and private settings were not recorded.

## Internal dependency graph

| Consumer | Actual dependency | Why the edge matters |
| --- | --- | --- |
| CMS bootstrap | Backend bootstrap, Session, Repository, ServerModes, legacy functions, PHPMailer, Handler, deployed plugins | Ordering establishes constants/global state expected by included modules |
| Handler | Config/language/custom/mconfig/template globals, filesystem modules, backend legacy-enable policy, guarded PublicSite read services | Route cleaning, aliasing, include scope and configuration switching remain; default/backup selection guards normalize case and preserve configured include paths |
| Kernel | Container, Repository, Router, Registry, Events, ConnectionProvider, security and logger | Existing composition root; extend factories/providers here rather than another global locator |
| Legacy `Connection` | Backend `ConnectionProvider` | Compatibility facade already centralizes named connection construction |
| Read services | Named connection provider, server table constants | Active game profile determines identifiers and supported fields |
| Account dashboard | AccountReadRepository, lazy payments.shop/CreditReadRepository, ConnectionHistoryReadRepository | Phase 2 adapters preserve common/CreditSystem semantics; history SQL is behind its repository and named connection supplier |
| Account workflow facade | Lazy account.workflows / WorkflowFactory → fresh Workflows per public operation | Supplies the existing Account, Me_MuOnline handle and PasswordCodec; direct usage falls back to the same factory without backend resolution |
| Account workflow service | WorkflowRepository, WorkflowMailer, configuration/translation/URL/recovery callbacks and legacy validators | No direct SQL or response rendering; untyped inputs and weak scalar coercion preserve existing validation and integer values |
| Account workflow persistence/mail | LegacyWorkflowRepository → supplied owner/codec and same Account/common; LegacyWorkflowMailer → fresh Email | Only former private/direct Account workflow SQL moves; common/login/Email stay unchanged, including raw results and method-specific mail timing |
| CharacterPanel | dB/raw PDO, character config, server mapping/adapters, global-derived configuration | Rules and transaction connection must stay aligned during wallet extraction |
| Guilds | Raw PDO, guild config, legacy settings, native game and extension tables | Permission/lock checks belong to command/read boundary, not templates |
| VIPShop | dB/raw PDO, CreditCurrencies, VIP configuration/perks, gateway classes and saved orders | Paid/delivered states and wallet/VIP changes are an atomic fulfillment boundary |
| Community controllers | VoteShop, payments.shop, social rewards, Discord flow/links | Shared currencies/benefits create a coherent dependency group for future migrations |
| Public shell | public.shell → legacy Account online-count reader | Preserve mapped account-table query, integer cast and non-row-to-zero result; do not replace with the stricter API game.online contract |
| Public ticker | public.ticker → XML options, lazy NewRankings and rankings.honor | Retain independent ranking/Honor failure fallback, enable flags and leader ordering |
| Default homepage events | public.home-events → fresh EventCalendar factory and zoned clock | Each read retains the prior view-created calendar lifetime; shared calendar service/API is unchanged |
| Rankings | NewRankings, Scheduler/cache, table constants, profiles, HallOfHonor → selected prepared views → Rankings/Renderer | SQL/cache/enrichment and constructor DDL remain legacy; standard ranking/guild center/menu/list presentation is separated |
| Rankings/Renderer | Prepared data, localized copy/base URL, presentation fragments and formatting helpers | No configuration, SQL, cache or container reads; Hall renderers/dashboard remain in NewRankings |
| Admin workspaces | AdminPolicy/AdminElevation, validators, operation-specific Admin services, Repository | Authorization and validation precede every included command |
| API modules | Kernel identity/rate/router plus selected services | Module registry dependencies control API registration, not legacy website routes |

Source anchors: [Kernel](../../includes/backend/src/Kernel.php), [Container](../../includes/backend/src/Container.php), [legacy map](../../includes/backend/legacy-map.php), [Handler](../../includes/classes/class.handler.php), [bootstrap](../../includes/webengine.php).

Phase 4A changes dependencies for default/backup shell count, default ticker and default homepage events. Custom templates do not acquire these reads. The default homepage has no ranking carousels; backup home keeps its ranking/event preparation and presentation. [PublicSite](../../includes/backend/src/PublicSite/) and [Renderer](../../includes/backend/src/Rankings/Renderer.php) are narrow extraction seams within the existing composition root, not replacements for legacy persistence.

The built-in API registry contains `system` (required), `game`, `events`, `social-sharing`, and `discord-link`; each optional module declares `system` as a dependency. Trusted PHP extensions under `includes/backend/extensions/` and provider callables under `includes/backend/providers/` are existing seams. No uploaded code installer should be introduced as part of modularization.

## Configuration and shared state

| Source | Role / lifetime |
| --- | --- |
| `includes/config/webengine.json` | Legacy deployment/server/admin/database settings, cached by the repository |
| `includes/config/backend.json` + backend defaults | API limits, shared connections, trusted proxies, disabled modules and additional profile registrations |
| `includes/config/modules/*.xml` | Per-module options loaded into shared `$mconfig`; current module selection changes their meaning |
| Feature JSON | Character, guild, VIP shop, community, events, Discord, social and other feature configuration |
| Table mapping PHP | Native/game/CMS identifiers and server-mode capability data |
| `$_SESSION` | Authentication/elevation, CSRF, language, character choice, one-use operation IDs and flash state |
| Globals/constants | Legacy bridge used by included controllers, rendering classes and callbacks |

`Config\Repository` validates names, caches reads, rejects XML DTD/entity constructs and supports locked updates. Existing environment overrides are `WEBENGINE_SQL_DB_HOST`, `WEBENGINE_SQL_DB_PORT`, `WEBENGINE_SQL_DB_NAME`, `WEBENGINE_SQL_DB_2_NAME`, `WEBENGINE_SQL_DB_USER`, `WEBENGINE_SQL_DB_PASS`, `WEBENGINE_SQL_PDO_DRIVER` and `WEBENGINE_SQL_SHA256_SALT`. Overrides should not be copied back into stored JSON by admin editors. No dotenv dependency is present; `.env.example` must not imply dotenv loading without a separately approved implementation.

Container services remain memoized. The public.home-events service is reused, but its production calendar factory constructs a new EventCalendar for each read, preserving the former homepage's file/configuration lifetime even if the shared calendar has already been resolved. This targeted lifetime does not change repository snapshot rules or the existing shared calendar used by the API.

The memoized `account.workflows` service is a connection-free WorkflowFactory. `Account::workflowService()` requests a fresh Workflows/repository/mail adapter for each operation, supplying the already initialized account owner and codec. Factory callbacks invoke the same object's inherited public password-verification URL and recovery-code methods, including subclass overrides. This does not change the shared `common` constructor's connection/configuration ordering or enable shared database connections.

Source: [Repository](../../includes/backend/src/Config/Repository.php), [defaults](../../includes/backend/defaults.php), [module helper](../../includes/functions.php), [server modes](../../includes/backend/src/Game/ServerModes.php).

## Database contracts that must survive extraction

`Connection::Database('MuOnline'|'Me_MuOnline')` delegates to `ConnectionProvider`. When the second database option is disabled, the second logical name targets the first physical database. Shared connections default to false: legacy code owns transactions, changes PDO attributes and sometimes reconnects for ODBC cursor behavior. Enabling sharing globally would change transaction ownership and is not a harmless optimization.

| Existing method | Contract |
| --- | --- |
| `query()` | `true` or `false`; closes cursor |
| `query_fetch()` | Rows, `null` if empty, `false` on failure |
| `query_fetch_single()` | Row or `null`; the legacy contract does not distinguish absence from failure |
| `fetchAllOrFail()` | Rows, including an empty array; throws on failure |
| `fetchOneOrFail()` | Row or null; throws on failure |
| `executeOrFail()` | Affected-row value; throws on failure |
| `transaction()` | Owns one transaction, refuses nesting/existing ownership, rolls back on exceptions and failed facade operations |
| Public `$db->db` | Raw PDO retained for existing services; raw failures do not automatically mark the facade transaction failed |

New repositories should wrap strict helpers with operation-specific context. Do not change every legacy false/null call to exceptions in one operation. Preserve `TOP`, `UPDLOCK`, `HOLDLOCK`, qualified DB/schema identifiers, row-count and cursor behavior, stored procedures and profile-specific mappings. There is no uniform explicit connection/query timeout policy established by the inspected facade; driver-appropriate timeout work requires isolated SQL Server verification.

Phase 5A1 adds optional `repository_operation` and `connection` fields to existing database failure records. `withOperation()` scopes a trusted label on one dB instance and restores it without changing request context or transaction state. ConnectionProvider sets only the effective logical alias after validating a healthy handle; constructor/factory failures cannot receive it retrospectively. The history repository and credential read/insert supply labels while retaining their existing results and callback owner. [Database reliability boundaries](DATABASE_RELIABILITY.md) record exact coverage and unresolved rollback/cursor/driver cases.

Sources: [database facade](../../includes/classes/class.database.php), [provider](../../includes/backend/src/Database/ConnectionProvider.php), [connection bridge](../../includes/classes/class.connection.php).

Phase 4B's [LegacyWorkflowRepository](../../includes/backend/src/Account/LegacyWorkflowRepository.php) retains the existing credential transaction and `UPDLOCK,HOLDLOCK` strict absence read on the transaction callback's owning handle. Only duplicate and false-insert conditions become stable [CredentialCreationException](../../includes/backend/src/Account/CredentialCreationException.php) reasons, which Workflows maps to the prior localized errors; database/transaction exceptions keep their identity. Pending registration/password requests, credential updates, email updates and suppressed Season 1 compatibility writes retain their existing separate operations and raw/legacy results. No new transaction, retry, row-count requirement or mapping/schema validation is introduced.

## Game profile and credential compatibility

Phase 4C1's staged [Character wallet adapter](../../includes/backend/src/Character/LegacyWalletRepository.php) receives the exact command PDO and explicit website settings; it resolves no connection and manages no transaction. Nonzero use fails outside an active caller transaction, while zero amount performs no PDO/configuration work. Within that boundary it retains CharacterPanel's original raw prepare/execute/fetchAll/closeCursor behavior and driver error text, first-row integer cast and absolute balance update. These policies differ from commerce delivery and are not silently consolidated. The user chose offline preparation, so all active character paths remain unchanged pending designated non-production SQL verification. See [character contracts](CHARACTER_DEPENDENCIES.md).

The source registers IGCN, XTeam/MuEmu/Louis, custom, IGCN Season 21 and MUDevs Season 21 profiles. Profile capabilities restrict unverified character, market, class and inventory mutations; MUDevs Season 21 also restricts skill reset. Loading table constants alone does not authorize a native write. `ServerModes::load()` defines request-lifetime mapping constants and prevents switching those mappings during the same request. The selected deployment profile was not read or exercised in Phase 1.

`PasswordCodec` preserves the existing none, WZ MD5, PHP MD5 and SHA256 formats and storage checks; applicable WZ behavior relies on existing `dbo.fn_md5`. Do not change hashing/storage independently of the game server's JoinServer/DataServer compatibility. The credential fixture baseline verifies codec behavior with a fake database, not a live game login.

The Account workflow extraction retains canonical stored-username hashing, the existing encoding/token/expiry rules, online checks and mail exception policies. [LegacyWorkflowMailer](../../includes/backend/src/Account/LegacyWorkflowMailer.php) retains a fresh Email object, template-variable order and ignored `send()` return value; Workflows controls the same method-specific exception handling. Token, password-delivery and account-security policies remain as before. Shared common SQL and the five controller implementations remain in place; see [ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) for explicit limits.

Sources: [profile registrations](../../includes/config/compatibility.php), [ServerModes](../../includes/backend/src/Game/ServerModes.php), [PasswordCodec](../../includes/backend/src/Game/PasswordCodec.php).

## External libraries and integrations

| Component | Location / usage | Discovery limit |
| --- | --- | --- |
| PHPMailer | `includes/classes/phpmailer/`, `class.email.php`, email templates | Source dependency identified; no email sent |
| reCAPTCHA | `includes/classes/recaptcha/` and registration/contact paths | No provider call or key inspected |
| PayPal, Mercado Pago, Tebex, Paymentwall, Xsolla | `includes/payments/`, `api/payments/`, `api/vipshop/`, dedicated webhook compatibility paths | Preserve provider signatures/lookups/order checks and exact response contracts; no integration executed |
| Discord | `Discord\Client`, LinkFlow/Links and callback aliases | OAuth transport and permanent identity rules are separate from session authentication; no identity/token retrieved |
| Public browser stack | Default shell pins local jQuery 3.7.1 and Bootstrap 3.4.1; local icon/font/style assets | Syntax inspection does not establish browser layout or vendor runtime behavior |
| Admin browser stack | Separate jQuery/Bootstrap bundle, CKEditor, DataTables, perfect-scrollbar, sparkline and other vendored plugins | Preserve independent admin asset order and form/plugin assumptions |
| Historical Binance/other legacy endpoints | Binance source paths are absent from the current inventory; other endpoints remain under `api/` | Preserve historical records; activation/licensing and deployed availability remain unverified |

There is no root application Composer or npm manifest. Some vendor folders have their own manifests; those are not the application's dependency lock. Inventory versions from shipped source before future updates, without treating this discovery as permission to update dependencies.

## Security and diagnostics dependencies

Sessions and CSRF are shared between browser modules and API. Admin policy and recent password elevation are separate gates. Trusted forwarding headers require configured direct-peer trust. API rate limiting and logs are file-backed and request/server-local. Logger errors deliberately omit exception messages and argument-bearing traces; audit context may still contain identifiers supplied by callers and needs a defined privacy/retention policy.

Phase 1 found no uniform PHP error/exception observer. Phase 3 now installs shared web observers through backend bootstrap, with explicit CLI opt-in, trusted request scopes, severity/error identifiers and bounded file/line development traces. Existing protocol catches retain their responses; legacy domain-message/operational catches and standalone scripts still have documented limits. [DIAGNOSTICS](DIAGNOSTICS.md) defines mode configuration and safe fields. Do not log raw exception text or trace arguments.

Sources: [Security](../../includes/backend/src/Security/), [Logger](../../includes/backend/src/Support/Logger.php), [CMS bootstrap](../../includes/webengine.php), [API Kernel](../../includes/backend/src/Kernel.php).

## Publication boundary

Phase 1 found no root `.git`, README, AGENTS, `.gitignore`, `.env.example`, CI, PHPUnit or PHPStan/Psalm configuration. Phase 2 adds README and AGENTS guidance; Git/publication exclusions, sanitized deployment examples, dependency/static-analysis tooling and CI remain future work. Active configuration, caches, logs, development backups, screenshots/captured markup, browser profiles and game update archives are not an approved public-source package. Filename-only inventory found these classes of material; their sensitive contents were not opened.

Apache denies `dev/` and selected sensitive suffixes, and `includes/.htaccess` denies HTTP access. Those controls do not exclude files from Git. Before any future publication, prepare sanitized examples, ignore runtime/deployment files, review tracked history and third-party/artwork/game-archive rights, and retain the root MIT notice. The root license alone does not establish redistribution rights for every asset. No remote repository was touched in Phase 1.
