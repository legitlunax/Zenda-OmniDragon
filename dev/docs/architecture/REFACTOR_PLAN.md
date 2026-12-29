# Phased refactoring roadmap

**Project closed at the user's request on 2026-10-09. All phases are closed for this engagement; no further implementation or integration is queued.** [PHASE_CLOSURE](PHASE_CLOSURE.md) distinguishes delivered work from deferred technical objectives and records developer-artifact retention.

Discovery date: 2026-10-09. Phases 1, 2, 3, the Phase 4A public-read and 4B account-workflow slices, Phase 4C1 offline character preparation and Phase 5A1 database diagnostics/failure characterization were completed within the documented source/fixture scope. Phase 4C2/4D, remaining Phase 5 work, expanded quality tooling and publication were not technically completed. The user confirmed a test SQL Server exists, but closed the project before identifying its configuration or any new SQL verification; no SQL harness files or connections were created. Closing the project does not certify those objectives or authorize schema changes, framework replacement, publication or live-player testing.

## Goals and invariants

Use a modular monolith built on the existing Kernel/Container and legacy compatibility adapters. Separate presentation, request handling, business coordination and persistence one coherent module at a time. Keep existing URLs, response contracts, sessions/cookies, text/layout, game rules, rewards, VIP benefits, currency balances, server adapters and provider verification/acknowledgment behavior.

No database schema change is part of this plan by default. If a later step proves one necessary, document its justification/migration/rollback and obtain the user's explicit approval. Do not add a framework, silently switch SQL drivers, enable shared connections globally, or route old mutations through new implementations without characterization.

## Phase 1 deliverables and review

Completed: [OVERVIEW](OVERVIEW.md), [MODULE_MAP](MODULE_MAP.md), [DATA_FLOW](DATA_FLOW.md), [DEPENDENCIES](DEPENDENCIES.md) and this roadmap. Existing feature documents remain unchanged. Discovery inspected first-party entry points, module families, frontend/backend source, shared state, SQL origins, security/config/logging code and test tooling; vendored code and runtime/private contents were excluded from behavioral analysis.

Review these documents before the next major phase. Unknown deployment activation and live behavior are explicitly retained as unknowns. The absence of Git metadata prevents a tracked diff/history audit; it does not justify initializing, staging or publishing the entire working tree.

## Target responsibilities (design for Phase 2)

| Boundary | Allowed responsibility | Migration approach |
| --- | --- | --- |
| Templates/browser scripts | Render supplied view data; presentation formatting; progressive interaction | Keep template locations and DOM/CSS contracts; remove queries/service construction gradually |
| Controllers | Parse existing request formats, apply HTTP/session/CSRF/access guards, invoke one application service, map outcomes to current responses | Keep current module files as compatible adapters |
| Application services | Coordinate use cases, transactions, domain policies and repository/integration calls | Extend current backend domains; do not wrap every helper in a class |
| Domain rules | Pure calculations/eligibility with explicit inputs | Extract only where meaningful tests and reuse justify it |
| Repositories | Prepared MSSQL reads/writes, row mapping and strict persistence failures | Introduce small interfaces next to each migrated domain; reuse dB and active mappings |
| Security | Shared identity, permissions, elevation, CSRF and ownership checks | Retain established policies; avoid duplicating guards across new layers |
| Infrastructure | Configuration, named connections, diagnostics, scheduling and gateway/mail transports | Build on existing adapters, preserving transaction owner and error/result contracts |

A suitable dependency direction is controller → application service → domain/repository interface → existing infrastructure. Templates receive data from controllers. Pure domain calculations should not read globals or issue SQL. This is a proposed direction; [OVERVIEW](OVERVIEW.md) describes the current graph.

## Ordered implementation slices

The table preserves technical results and deferred scope at closure. Future-facing descriptions are reference only and require a new request before work resumes.

| Phase / slice | Concrete change | Risk and entry requirements | Verification and review gate |
| --- | --- | --- | --- |
| 2A: source and test boundaries — complete | Root/development guidance, complete test-family catalog, --offline/--list runner and target architecture | Existing default/unit-only selections preserved; offline excludes live/config-validation paths | 74 runner safety checks and reviewed offline aggregate passed |
| 2B: request/view contract pilot — complete | My Account read contracts/adapters, SQL history repository and typed Kernel composition | ID/name ownership, null/unavailable/zero values, displayed credits, hidden empty section and pending checkout preserved | 76 existing + 33 new read contracts passed; legacy/new HTML and pre/post fixture hashes matched |
| 3A: diagnostic context — complete | Existing Logger gains trusted request/module/operation labels, severity, stable IDs and bounded development traces; database fields/references retained with correlation | Diagnostic allowlist excludes raw messages, SQL/bindings, request bodies, credentials, paths and trace arguments; audit contract retained | 87 logger + 116 database fixture checks; rejected sinks remain nonthrowing/nonrecursive |
| 3B: shared error boundary — complete | Shared web PHP observers plus compatible HTML/Admin/API/provider/Discord catches; CLI explicit opt-in; validated production/development modes | Warning/expected outcome semantics and callback responses retained; fatal observer does not append body or clear scheduler last-error signal | 90 hook/API + 36 legacy API + 57 provider/Discord + 155 entry checks; native headers/Apache/live transports remain unverified |
| 4A: public read isolation — complete | Handler prepares default/backup shell data and default ticker/home events; standard ranking facade delegates prepared data to Renderer | Legacy online failure/count/path rules, read lifetime, ranking aliases/order/cache/markup/localization retained; backup home/Hall/dashboard/DDL remain legacy | 298 new read/render + 40 existing ranking checks; 77 separate isolated HTTP contracts; reviewed offline aggregate passed |
| 4B: account workflow isolation — complete | Nine Account methods delegate coordination to Workflows, direct SQL to a same-owner repository and delivery to a fresh Email adapter; facade retains outcomes/messages/login/redirects | Existing codec/debug, duplicate/verification, mail timing, inherited hooks and controller/session rules preserved; common/login/Email unchanged | 443 new workflow/controller/repository/composition checks, existing credential fixtures and reviewed offline aggregate; no real email/accounts |
| 4C1: character dependency preparation — complete offline | Characterize legacy/unified rules and stage a character-specific wallet repository/adapter; leave active command paths unchanged | User chose offline preparation; preserve original SQL, owner kinds, integer bounds and caller transaction | Synthetic legacy-equivalence/ownership/failure checks and reviewed picker/legacy/mapping fixtures; active integration remains pending |
| 4C2: character command integration — closed, deferred | Wire the staged wallet into CharacterPanel only after designated non-production SQL verification; retire wider duplication only with characterized compatibility routes | High-risk writes; preserve server-mode/offline/ownership/replay and original charge/reward/rename timing on one connection | Same/split database driver, locks, nonzero wallet costs/rewards, failures/rollback/commit and owned fixture cleanup before changing active paths |
| 4D: guild/support/admin boundaries — closed, deferred | Extract persistence and view preparation per coherent module; keep authorization at request/use-case boundaries | Retain guild lock/master rules, ticket privacy and admin policy/elevation | Existing synthetic permission/rollback/render suites, followed by isolated SQL where required |
| 5A1: database diagnostics and failure characterization — complete offline | Per-handle repository scopes and effective logical aliases in existing failure records; selected Account wiring and standalone transaction/cleanup characterization | Preserve PDO stage/request context, exact owner, SQL/returns/cursors/transactions and provider defaults; omit unsafe values | 147 scoped diagnostic + 107 transaction failure contracts, existing regressions and 3,070-assertion offline aggregate passed |
| 5A2: MSSQL reliability consolidation — closed, unverified | Verify actual driver/timeouts, strict/legacy results, raw PDO interactions and transaction/cleanup limitations before changing behavior | Explicit non-production inputs; no installed-config fallback, driver swap or shared-connection switch | Real prepare/read/write/timeout/trigger/rollback/commit and same/split database tests with owned disposable resources |
| 5B: risky legacy mutation review — closed, audit only | Address characterized Buy Zen/DeductZEN/marketplace atomicity and constructor DDL placement one operation at a time | Activation unknown; fixes may change behavior and need focused scope review; moving DDL must preserve existing installations | Failure-injection and rollback coverage; schema-related changes require explicit approval |
| 5C: commerce/reward persistence — closed, audit only | Consolidate repository access around existing Shop/CreditCurrencies and reward services, preserving saved order destinations | Highest-risk balances/VIP/payments; preserve signatures, provider retries, refund_review and historical awards | Duplicate/concurrent callbacks, partial failures, retries, reversals and destination invariants in isolated SQL/provider fixtures |
| 6: automated quality — closed, further work deferred | Existing offline aggregate retained; expanded include/route/class checks, dependency-boundary checks, CI and compatible static analysis remain unimplemented | Avoid flaky checks that merely mirror implementation; confirm tool compatibility before adding dependencies | No static-analysis/CI completion claim; existing executed fixtures retain their documented scope |
| 7: GitHub preparation — closed, unpublished | Existing README/AGENTS retained; curated publication package, CONTRIBUTING, ignore rules, sanitized deployment examples, CI and license/asset review remain incomplete | No Git baseline currently; exclude secrets/runtime/proprietary artifacts before any staging; no push without instruction | No staging, remote modification or publication performed |
| 8: staged verification — closed, recorded scope only | Architecture and verification records retained for completed slices; live deployment checks remain unexecuted | Source-only checks do not certify live provider or MSSQL behavior | Closure records executed results and limits; no automatic continuation |

The order may be adjusted after each review. Avoid treating all rows as one large rewrite. Phases 4 and 5 overlap deliberately at transaction-sensitive module boundaries; persistence work belongs to the module being migrated.

## Diagnostics design requirements for Phase 3

Preserve existing JSON-lines logging and safe outer responses. Add timestamp, severity, module, operation, correlation ID and a limited stable identifier such as `DATABASE_QUERY_FAILED`, `AUTH_PERMISSION_DENIED` or a use-case failure ID where useful. Do not create an identifier for every internal exception.

Maintain source class/file/line. If a sanitized stack is needed, record frames without arguments and normalize paths; current logger deliberately excludes risky messages/traces. Database context should identify a trusted repository operation and logical connection, not raw SQL/parameters/DSN. Expected validation failures should remain user-safe domain outcomes.

Create one request context at an entry boundary and propagate it through services/database diagnostics; current database references and API request IDs are separate. Define logging failure behavior that cannot re-enter the logger recursively. Development verbosity must use synthetic data and remain distinct from production responses. Callback acknowledgments and API error envelopes must keep their existing external contracts.

## Phase 1 verification baseline actually executed

Phase 1 commands used explicit PHP and Node executables. No installed database diagnostic tools, SQL installers, live HTTP tests or aggregate runner were executed during discovery. Later phase aggregates and synthetic diagnostic suites are recorded separately below.

| Check | Result | Scope |
| --- | --- | --- |
| PHP `-l` | 519 selected PHP files passed | Source, mapping/config PHP and test files; generated runtime/backup/artifact/vendor directories were excluded, with first-party Paymentwall handlers checked separately |
| Node `--check` | 48 JavaScript files passed | 18 JS fixture suites + 13 `templates/default/js` and 17 `templates/backup/js` scripts; syntax only |
| `dev/tests/backend.php` | 98 checks passed | Temporary configuration, injected SQLite/fake services, database/transaction/container/API/security contracts |
| `dev/tests/account-dashboard.php` | 76 checks passed | Synthetic account ownership, credit display, optional errors, controller/template/admin-form behavior |
| `dev/tests/commerce.php` | 49 checks passed | Synthetic storefront rendering; no browser-fixture mode |
| `dev/tests/character-services.php` | 222 checks passed | Synthetic read-only services and real controller/template rendering |
| `dev/tests/admin-security.php` | 81 checks passed | Isolated authorization/config fixtures |
| `dev/tests/events.php` | 61 checks passed | Temporary schedule, timezone and active-window rules |
| `dev/tests/password-codec.php` | 82 checks passed | Memory database and temporary configuration; credential format/flow invariants |
| `dev/tests/character-server-adapters.php` | 17 checks passed | Fake PDO adapter/transaction/progression checks |

Total: **686 passing fixture assertions**, plus syntax checks. Expected synthetic failure messages in the dashboard suite exercise unavailable states; they are not live incidents. These checks establish a representative baseline, not complete application coverage.

## Phase 2 results and changed responsibilities

Implemented [TARGET_ARCHITECTURE](TARGET_ARCHITECTURE.md) and [ACCOUNT_DASHBOARD](ACCOUNT_DASHBOARD.md), root README/AGENTS, and [development/testing guidance](../development/README.md). `dev/run.php --offline` selects reviewed fixtures explicitly and skips installed configuration validation, HTTP/loopback suites, SQL integration and provider/maintenance tools. `--list` is inert. Existing default and unit-only selections remain available with their documented broader effects.

Dashboard now depends on three read interfaces; seven new interface/adapter files preserve legacy objects, callback behavior and result contracts. Kernel injects them through `fromRepositories()` instead of embedding history SQL. Credits remain lazy and per-read. The existing five-argument constructor stays compatible, including its inert vote factory. No controller, template, configuration, schema, mutation or provider behavior was changed.

| Executed verification | Actual result |
| --- | --- |
| `php dev/run.php --offline --node` using the explicit XAMPP executable | 793 PHP assertions across ten suites + 210 JavaScript assertions across eleven suites = **1,003 passed** |
| New account read repository suite | 33 contracts passed with fake connections/synthetic accounts |
| New runner safety suite | 74 checks passed with injected process/error stubs; no real subprocess in that fixture |
| Syntax on changed/new PHP files | All 12 passed under PHP 7.4.33 |
| Pre/post existing account fixture | View-array and DOM HTML hashes matched with VIP wall-clock fields fixed; new suite also compares exact unnormalized legacy/repository HTML |
| Documentation | Local file links and code-fence structure checked |

The first optional offline Node run exposed a preexisting stale `sidebar-performance-ui.js`: it reads absent `templates/default/inc/modules/sidebar-d.php` and failed with ENOENT. It is now documented as reviewed but unavailable and excluded only from the offline Node plan; legacy `--node` retains its original selection. No retired sidebar/template was restored. The revised offline aggregate passed. This exclusion is not a claim that sidebar behavior is verified.

Live MSSQL/provider/HTTP behavior, backup-template divergence, broader module extraction, static analysis/CI and publication readiness remain unverified or future work. Phase 3 followed the user's continuation after this review; its results are recorded below.

## Phase 3 results and changed responsibilities

[DIAGNOSTICS](DIAGNOSTICS.md) and [troubleshooting guidance](../troubleshooting/DIAGNOSTICS.md) document the shared request context, PHP observers, logger fields, mode policy, callback adapters and legacy/host limits. Web bootstrap installs hooks before Kernel construction; CLI remains explicit opt-in. Existing response catches retain mapping and scoped include variables. Duplicate reporting of one Throwable within a request keeps its first granular diagnostic.

Logger keeps compatible constructor/error calls and audit payload/throwing behavior while diagnostics become best effort. RequestContext uses trusted generated 16/32-hex IDs and bounded module/operation labels, never incoming headers. Kernel carries an optional entry ID through dispatch, labels registered patterns, reports scheduler failures with the originating ID and scopes task includes. Database records retain their independent reference and PDO stage plus safe request/module/context-operation fields; bindings, cursors, result semantics, connections and transactions are unchanged.

Production/development modes suppress raw PHP display/native message logging while installed; development adds bounded file/line traces only. Warnings honor masks/suppression and remain nonthrowing. Native user/recoverable fatal termination remains intact; the scheduler guard now excludes those fatal types too. Fatal observation logs without appending a body or clearing last-error state. Legacy version/castlesiege APIs retain success/500 envelope keys but now use generic failure text and catch engine Errors. Existing module messages and provider audit/review fields remain compatible, with their documented privacy limits.

| Executed verification | Actual result |
| --- | --- |
| Explicit XAMPP `php dev/run.php --offline --node` | **1,346 PHP assertions across sixteen suites + 210 JS assertions across eleven suites = 1,556 passed** |
| Six new diagnostic suites | **541 contracts passed**, including real CLI subprocess warning/uncaught/native-fatal behavior, copied entries/fake CMS, actual module/provider includes and fake PDO/SQLite failures |
| Runner safety | 86 assertions passed; exact offline/default legacy selection and inert listing verified |
| Changed/new PHP syntax | All **36** files passed under PHP 7.4.33 |
| Targeted existing Paymentwall checkout fixture | 11 isolated checks passed; separate from the offline aggregate |
| Targeted existing Discord web fixture | Attempted and failed on its preexisting `DiscordWebShop` fake missing `accountCurrencyLabels()` during commerce-template rendering, before callback checks. Left unchanged and outside offline selection; new callback failure/domain/success checks pass |

No installed configuration, schema, UI template, balances, gameplay or provider state was changed by this phase. CLI Response header arrays are covered; native outgoing HTTP headers/cookies, Apache hooks, live MSSQL and provider behavior remain unexecuted. Standalone scripts/CLI tools and historic legacy message/operational log catches retain the explicitly documented boundaries. The stale sidebar fixture remains excluded as in Phase 2.

At the Phase 3 review, no Phase 4 extraction, static-analysis/CI setup, publication or schema work had started. The user's continuation then authorized the public read slice below. Diagnostic rollback is source-only and should restore the diagnostic helpers and their adapters together, retaining earlier account behavior fixes.

## Phase 4A results and changed responsibilities

[PUBLIC_READ_MODELS](PUBLIC_READ_MODELS.md) documents the extracted shell, ticker, homepage event and standard ranking presentation contracts. Kernel composes three lazy public services using existing legacy readers; Handler prepares their data in its existing include scope after template validation. The default/backup shell receives the original online account count and homepage path flag. Default additionally receives ranking leaders and, only on its homepage, the event snapshot. The preparation selector retains Windows template-name casing compatibility; custom templates receive no additional reads. HomeEvents creates a fresh calendar per read rather than reusing a possibly stale singleton.

Default ticker/home views consume prepared data. NewRankings keeps `renderRanking()`, `renderGuildCenter()`, `renderMenu()` and `renderList()` as compatible adapters that finish query/cache/enrichment/config-dependent helper preparation before delegating markup to `Rankings/Renderer`. Its direct class include remains compatible. The constructor/DDL, persistence/cache/admin methods and Fame/Honor/account-dashboard renderers are unchanged. The active default homepage has no older player/guild ranking widgets; the backup home retains them and its calendar/sidebar reads. The event page controller was already separate and is unchanged.

| Executed verification | Actual result |
| --- | --- |
| Explicit XAMPP `php dev/run.php --offline --node` | **1,699 PHP assertions across twenty-three suites + 236 JS assertions across twelve suites = 1,935 passed** |
| New public read/controller suite | **58 checks**: lazy dependencies, optional failures, public-only Honor data, path rules, default/backup/custom/Windows-cased templates, exact pre-extraction ticker HTML |
| New homepage event suite | **49 checks**: five fixed-clock legacy/current HTML comparisons, inactive/full schedule/clock/failure contracts and real Kernel composition against owned changing configuration |
| New standard ranking suite | **191 checks**: 42 en/es/pt scenarios preserve exact HTML, ordered fake queries/bindings and conditional helper reads; independent prepared renderer calls deny all config/cache/database reads |
| Four newly reviewed existing PHP suites | **40 checks**: guild definition selection, ranking cache contracts, ticker projection and ticker markup |
| Reviewed ticker motion JS | **26 checks**, included in the offline JS total; no JS production source changed |
| Runner safety | **101 checks**; explicit additions, inert listing, HTTP exclusion and unchanged legacy/default selections verified |
| Separate `php dev/tests/public-site-http.php` | **77 isolated HTTP contracts**: actual Handler/default views in en/es/pt, disabled sources, nonhomepage dispatch, native fixture status/type/cache headers, links/escaping/full event schedule, zero database calls and mocked scheduler |
| Changed/new PHP syntax | All **19** files passed under PHP 7.4.33 |
| Documentation and cleanup | **898** local links across 34 Markdown files resolve; 52 code-fence markers balance; no owned Phase 4A temporary directories or ranking cache fixture directories remain |

HTTP used an ephemeral loopback server and owned temporary document root, language/news/module data, rejecting installed Account/NewRankings/connections and replacing scheduler work with memory counters. No installed CMS/bootstrap, private configuration, real accounts, database, cache producer or provider transport was executed. The temporary roots and server were removed. Its native HTTP evidence applies to the PHP built-in fixture server; Apache and installed entry-point/session/diagnostic headers remain unverified.

The extraction preserves legacy online unavailable-as-zero behavior and SQL/cache definitions. It introduces no schema, gameplay, balance, reward or payment changes. Earlier configured-credit-only My Account balances and hidden empty section still pass their existing fixture. Remaining constructor schema work, backup view preparation, Fame/Honor/dashboard presentation, broader module isolation, live MSSQL/provider integration, static analysis/CI and publication remain future work. The old `home-http.php` and default-sidebar fixture have stale source assumptions and remain outside the passing baseline.

The user continued after the Phase 4A review, authorizing the account-workflow extraction below. Public-read rollback restores the public services, Kernel factories, Handler preparation, affected views and ranking facade/renderer together; no data/configuration/schema migration is needed.

## Phase 4B results and changed responsibilities

[ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) documents registration, verification, recovery and password/email settings. The nine public Account signatures remain compatible response adapters. Workflows owns their existing validation/configuration/time/token and mutation/mail ordering, returning success keys or registration outcomes without rendering, login or redirects. The five existing controllers and their forms, request guards, localization, CSRF/session counters and routes are unchanged.

Kernel registers a lazy workflow factory. Every facade operation supplies its already initialized account connection, PasswordCodec, debug value and default serial to a fresh workflow. LegacyWorkflowRepository delegates inherited common reads/writes to that same Account and moves direct registration/request/credential SQL behind a focused interface. Credential creation retains its codec-before-transaction preparation, callback owner, duplicate lock and rollback; no other mutation is brought into that transaction. Internal duplicate/false-insert reasons map to existing localized errors; other database exceptions retain identity.

LegacyWorkflowMailer constructs a fresh Email per delivery and retains template/variable/recipient/send order, ignored false returns and workflow-specific Exception policies. Deferred date/row/configuration values preserve their original evaluation stage after Email construction. Engine Errors remain unchanged. The Account facade also preserves the three original catches around success translation/rendering. Public inherited password-link and recovery-code hooks remain bound to the same Account, retaining subclass overrides. Weak scalar coercion, Season 1's original configuration echo/no-return behavior, date/token rules and existing recovery/registration policy gaps are preserved rather than silently revised.

| Executed verification | Actual result |
| --- | --- |
| Explicit XAMPP `php dev/run.php --offline --node` | **2,150 PHP assertions across twenty-seven suites + 236 JS assertions across twelve suites = 2,386 passed** |
| New workflow suite | **226 checks**: pre-extraction 121-contract baseline, nine mail Error paths, inherited URL/token overrides and 24 translation/message failure scenarios; synthetic mutations/mail preserve order and completed writes |
| New controller suite | **81 checks**: actual five modules in allowlisted CLI workers, seven exact pre-extraction form hashes, en/es/pt/fallback text, auth/active/request/operation handling, CSRF/rate limits and automatic-login versus delayed-return counter timing |
| New repository suite | **82 checks**: same-instance legacy results, mapped SQL/bindings, four codecs, separate callback owner, lock/rollback and original database exceptions; no real PDO/connection |
| New composition suite | **54 checks**: actual Kernel/factory/facade using owned XML/memory services, original connection/codec/debug despite changed globals, lazy/fresh dependencies, response-free direct calls, mail protocol and deferred-field Exception/Error ordering |
| Runner safety / dry run | **109 checks**; four explicit additions, inert offline listing and unchanged legacy/default selections |
| Changed/new PHP syntax | All **15** files passed under PHP 7.4.33; no production JavaScript changed |
| Source comparison | Safe pre-extraction snapshot matches unchanged common source, Account header/setters and country/server/online methods; no Git tracked diff is available |
| Documentation and cleanup | **957** local links across **36** Markdown files resolve; **56** code-fence markers balance; no owned workflow-composition temporary roots remain. Previously inventoried absent paths are annotated without restoring source |

The new tests run only synthetic accounts, memory databases, fake Email/login/response boundaries and owned temporary configuration. They do not run installed bootstrap, MSSQL, SMTP, native HTTP or maintenance. Live driver/rollback behavior, native cookies/Apache headers and real automatic login remain unverified. Earlier configured-credit-only balances and the hidden empty account section still pass the existing dashboard suite. Common, login, Email, Validator, password codec, database implementation, controller/template/configuration/schema and unrelated gameplay/payment paths were not changed by this slice.

The user continued after the Phase 4B review, then explicitly selected offline character preparation without switching active writes. Account-workflow rollback restores the facade/Kernel registration and removes its seven new backend classes together, retaining earlier account/public-read fixes. No data/configuration/schema migration is required. Character activation, wider module isolation, SQL reliability, policy/security changes, static analysis/CI and publication remain future work.

## Phase 4C1 results and staged responsibilities

[CHARACTER_DEPENDENCIES](CHARACTER_DEPENDENCIES.md) maps unified/legacy routes, nine character actions, current request/session/replay rules and wallet/connection ownership. The implementations have different gameplay and persistence policies; no legacy caller was routed through the unified panel or commerce wallet. In particular, CharacterPanel's configured wallet uses three owner kinds, first-row integer casting, a fixed 0..2,000,000,000 resulting-balance limit, missing-row rejection and an absolute update without credit logs. Commerce uses different recipient validation, metadata limits, missing-row creation, delta updates and logging.

Two new Character classes stage that narrow wallet boundary. WalletRepository exposes an untyped cost/reward adjustment; LegacyWalletRepository receives the operation's exact PDO and explicit website settings. It retains configuration-read lifetime, same/split database prefixes, owner input, lock hints, raw prepare/execute/fetch/cursor semantics, existing errors, weak arithmetic and original Throwable identity. The new inactive API explicitly requires a caller-owned transaction for a nonzero adjustment; zero-like amounts return before inspecting PDO or settings. It never resolves another connection or starts/commits/rolls back the caller's transaction.

The adapter is deliberately **unwired**. CharacterPanel, legacy Character, Kernel and the unified controller match the safe source snapshots; their commands, config, routes, templates, transactions, balances and gameplay rules are unchanged. Rename still supplies the original name to wallet work after parent/reference renaming, and existing policy/diagnostic gaps remain documented rather than changed. The user selected this offline scope; active integration is a separate Phase 4C2 prerequisite.

| Executed verification | Actual result |
| --- | --- |
| Explicit XAMPP `php dev/run.php --offline --node` | **2,576 PHP assertions across thirty suites + 236 JS assertions across twelve suites = 2,812 passed** |
| New staged wallet fixture | **391 checks** against reflected original private credits on paired synthetic PDO owners: exact SQL/bindings/cursor/warning/output/balance/error equivalence, supported/unsupported owners, missing/duplicate rows, weak coercion/bounds, failure stages and Exception/Error identity; separate zero/transaction guard and no lifecycle ownership |
| Newly reviewed picker / legacy fixtures | **9 + 20 checks**, now included in the offline aggregate; prepared picker rendering, legacy mapped identity/bigint reads and S21 mutation gates |
| Targeted mapping branches outside aggregate | Separate master table **17** and indexed identity **18** checks; fake PDO only. Default same-table **17** remains in the aggregate. These fixtures set credit costs/rewards to zero and do not certify the wallet seam |
| Existing static character-panel fixture | Attempted: first **18** checks passed, then its 19th exact configured-class default assertion failed. Fixture/configuration left unchanged and excluded from the passing aggregate; no constructor/live dependencies executed |
| Runner safety / dry run | **115 checks**; three reviewed additions, inert listing and original legacy/default selections retained |
| Changed/new PHP syntax | All **5** files passed under PHP 7.4.33; no production JavaScript changed |
| Source comparison | CharacterPanel, legacy Character, Kernel and unified controller remain identical to the safe pre-slice source snapshots; no tracked Git comparison is available |
| Documentation | **1,009** local links across **37** Markdown files resolve; **56** code-fence markers balance. The new wallet fixture creates no files or temporary resources |

No SQL Server, installed private connection configuration, real accounts, provider/mail transport, HTTP server or maintenance tool ran. Existing SQL suites connect through installed settings and create/drop databases; their character setup disables currency costs/rewards. They were source-reviewed only, and do not provide the wallet evidence needed for activation. Future integration requires explicit non-production inputs, owned same/split disposable resources, the actual Windows/XAMPP driver, cross-database permissions/atomic rollback, nonzero cost/reward ordering, locking/replay, trigger/prepare/write/commit failures and rename/cascade cases.

Review this preparation before active integration or another dependency group. Rollback removes the two unwired Character classes and wallet fixture, restores runner/catalog additions and retains the earlier production behavior fixes. No data, schema or configuration migration is needed. Phase 4C2 remains pending SQL evidence; the user's offline choice is not authorization to switch active writes.

## Phase 5A1 results and reliability limits

[DATABASE_RELIABILITY](DATABASE_RELIABILITY.md) documents the additive diagnostic boundary, preserved persistence contracts and concrete Phase 5B/C risks. The existing facade now supplies `withOperation()` with finally-based per-handle restoration and `setDiagnosticConnection()` accepting only the two logical aliases. Existing failure records gain optional `repository_operation` and `connection`; PDO stage, independent database reference and loaded request context retain their meanings. ConnectionProvider assigns the effective alias only after validating a healthy handle, with its original connection selection/sharing behavior. Constructor/factory failures cannot be tagged retrospectively.

Account history labels only its original query after lazy construction as `account.connection-history.read`. Credential creation labels its locked absence read and insert as `account.credentials.create` on the transaction callback owner; codec preparation, begin/commit, typed duplicate/false-insert reasons and other workflows retain their timing and contracts. Non-dB compatibility owners bypass the scope. RequestContext, active character commands, UI/routes, schema, balances, gameplay, reward and payment policies remain unchanged.

| Executed verification | Actual result |
| --- | --- |
| Explicit XAMPP `php dev/run.php --offline --node` | **2,834 PHP assertions across thirty-two suites + 236 JS assertions across twelve suites = 3,070 passed** |
| New operation-context suite | **147 checks**: standalone no-autoload, nested/two-handle/result/Throwable restoration, unchanged request context, safe labels/redaction, strict/legacy results/cursors, history/credential owner and success/failure paths, restoration before commit, effective provider aliases/dead rejection and failed sinks |
| New transaction-failure suite | **107 checks**: begin/commit false/throw, owner/results/Throwable identity, ignored facade failure followed by success, external-owner refusal, raw bypass, rollback false/throw, cursor-close and rowCount propagation/masking; fake PDO only |
| Runner safety / plans | **119 checks**; two reviewed additions, inert listing and exact original default/unit-only/Node selection retained |
| Changed/new PHP syntax | All **8** files passed under PHP 7.4.33; no production JavaScript changed |
| Source preservation | Existing dB source matches the pre-slice snapshot after removing only documented metadata properties/APIs/log fields; provider matches after removing alias assignment. Active character classes, Kernel and controller retain their prior snapshots |
| Documentation / cleanup | **1,048** local links across **38** Markdown files resolve; **56** code-fence markers balance. Both new temporary-root prefixes have zero remaining directories. Filename inventory confirms **104 PHP / 18 JS** test files and **82 source / 86 total** backend PHP files |

Both new fixtures were fully source-reviewed before execution and clean their own unique temporary roots. Existing dashboard regression retains configured-display-only credits and the hidden empty balances section. No installed private connection configuration, live SQL Server, real account, HTTP server, SMTP/provider transport or maintenance tool ran.

The transaction suite deliberately exposes existing limitations rather than reporting them fixed: rollback false can leave a native transaction active; rollback throw can mask the primary exception; cursor-close exceptions can mask earlier outcomes; ignored raw PDO/rowCount failures bypass the facade failure flag. Begin/commit/rollback are not newly converted into diagnostic records. Actual driver behavior, timeout policy, trigger transaction state, cross-database permissions/rollback, locks and concurrency remain unverified.

Source audit also records non-atomic Buy Zen/DeductZEN/marketplace work, unchecked constructor DDL and separate commerce/reward ownership, saved-destination, cooldown/history and retry/reversal contracts. These active paths remain unchanged. Phase 5A2 requires designated non-production SQL evidence; Phase 5B/C need focused module work and relevant integration verification. The user's offline choice keeps the Character wallet unwired. **Phase 5 is not complete.** Review this result before changing active mutation paths or starting another major phase. Rollback restores the four additive production changes and two fixture/runner/catalog additions together; no configuration, data or schema migration is involved.

Example safe invocations from `C:\xampp\htdocs`:

```powershell
& 'C:\xampp\php\php.exe' dev/tests/backend.php
& 'C:\xampp\php\php.exe' dev/tests/account-dashboard.php
& 'C:\xampp\php\php.exe' dev/tests/commerce.php
& 'C:\xampp\php\php.exe' dev/tests/character-services.php
& 'C:\xampp\php\php.exe' dev/tests/admin-security.php
& 'C:\xampp\php\php.exe' dev/tests/events.php
& 'C:\xampp\php\php.exe' dev/tests/password-codec.php
& 'C:\xampp\php\php.exe' dev/tests/character-server-adapters.php
```

`dev/run.php --unit-only` omits live HTTP suites but still performs installed configuration validation. It was therefore not used as a strictly offline discovery command.

## Checks not executed and why

| Check | Reason / prerequisite |
| --- | --- |
| Installed HTML/API/admin routes and browser screenshots | Ordinary HTML/cache reads may run installed scheduler work or constructor DDL; require a separate fixture installation. Phase 4A verified only the dedicated synthetic public HTTP fixture |
| MSSQL integration suites | Some create/drop disposable databases on the configured SQL Server; others create temporary tables in the configured account DB. Require explicitly designated non-production credentials and server |
| SQL installers/maintenance | They change schema/configuration or operational state; outside Phase 1 and schema changes require approval |
| Provider checkout/webhook/refund tests against live services | Real external requests/state are outside discovery; use injected provider fixtures or explicit sandbox configuration later |
| Full JS interaction suite | Phase 4A runs twelve reviewed interaction suites. Six JS files remain outside the passing offline baseline, including the attempted stale sidebar fixture that failed on missing source |
| PHPStan/Psalm/PHPUnit | No compatible project configuration or installed dependency tool found; do not report static analysis as passing |
| Git diff/tracked-secret/history scan | No Git executable or repository metadata was found; publication readiness remains unverified |
| Apache/PHP web-driver comparison | Only CLI runtime was measured; no web probe was made |

## Per-slice acceptance and rollback

Before a change, name its controller/service/repository/template responsibilities and public contracts. Preserve existing edits and capture a safe baseline. Keep changes reviewable and revertible; do not modify business constants or schema during an extraction. Run relevant synthetic checks, then designated non-production SQL integration for transaction/driver-sensitive work. Compare response/status/redirect/session/cache and markup behavior. Document any unexecuted checks explicitly.

Update these architecture documents after each accepted slice. Review results before starting another major phase. A passing fixture is evidence only for the behavior it exercises; it is not evidence of a live payment, safe production migration or working active-server command.
