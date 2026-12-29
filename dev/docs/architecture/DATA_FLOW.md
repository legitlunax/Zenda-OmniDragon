# Current data flows

Discovery date: 2026-10-09. These are source-grounded flows, not a new routing design or proof of live integration behavior. See [dependencies](DEPENDENCIES.md) for compatibility contracts and [module map](MODULE_MAP.md) for file locations.

## Public HTML request

1. Apache rewrites compatible URL segments into `index.php?page=...&subpage=...&request=...`. It separately handles API v1, robots, sitemap, ranking redirects and Tebex callback paths.
2. `index.php` defines `access=index`, sets private/no-store response headers, and includes `includes/webengine.php` inside an outer `Throwable` catch.
3. The CMS bootstrap loads the backend/autoloader, normalizes trusted proxy headers, starts the shared session, defines paths, loads functions/configuration/table mappings, applies maintenance/IP policy and includes deployed plugins.
4. `Handler::loadPage()` selects the configured template. For default/backup it prepares `public.shell` data; for default it also prepares ticker leaders and, on the homepage, event data. The configured template is then included in the same scope. Preparation guards normalize template-name case while the original include path is retained; custom templates do not acquire these reads.
5. On module routes, the template calls `Handler::loadModule()`, which cleans route names, copies `request` path pairs into `$_GET`, loads the matching XML into global `$mconfig`, and includes the module in shared scope. The homepage retains its direct `inc/modules/home.php` include.
6. Modules either invoke services and template partials or interleave database/business calls with emitted HTML. The resulting HTML uses template CSS and browser scripts.
7. Successful web HTML requests may execute due tasks at shutdown after releasing the session. Some cache reads also request producer refreshes before rendering finishes.

Sources: [.htaccess](../../.htaccess), [index.php](../../index.php), [webengine.php](../../includes/webengine.php), [Handler](../../includes/classes/class.handler.php), [functions](../../includes/functions.php), [default shell](../../templates/default/index.php).

**State crossing the boundaries:** `$config`, `$lang`, `$custom`, `$mconfig`, `$tSettings`, constants, `$_GET`, `$_POST`, `$_REQUEST` and `$_SESSION`. Container/configuration caches are normally request-lifetime; session state survives requests. Extracting a controller must preserve configuration loading order and the URL-to-GET compatibility behavior.

The Phase 4A flow is Handler → Kernel public read services → prepared arrays → shipped shell/default partials. `public.shell` invokes the existing Account count reader and casts its result to an integer, preserving mapped account-table and non-row-to-zero behavior; homepage detection keeps the former trimmed URI/base-URL path comparison. `public.ticker` retains ranking enable flags/cache ordering and the independent Honor append/fallback. These reads can still invoke legacy dependencies with side effects. Default home has no ranking carousels. Backup home retains its separate ranking/event preparation; only its shell count has moved.

Sources: [Shell](../../includes/backend/src/PublicSite/Shell.php), [RankingTicker](../../includes/backend/src/PublicSite/RankingTicker.php), [HomeEvents](../../includes/backend/src/PublicSite/HomeEvents.php), [ticker view](../../templates/default/inc/ranking-ticker.php), [default home](../../templates/default/inc/modules/home.php), [backup home](../../templates/backup/inc/modules/home.php).

## JSON API v1

```mermaid
sequenceDiagram
    participant Client
    participant Entry as api/v1/index.php
    participant Kernel
    participant Guard as SessionIdentity / RateLimiter
    participant Router
    participant Service
    Client->>Entry: Existing HTTP path, method and body
    Entry->>Kernel: Normalized Request
    Kernel->>Guard: Maintenance, blocked IP, rate and identity policy
    Kernel->>Router: Boot modules and dispatch route
    Router->>Guard: Route access and write CSRF guard
    Router->>Service: Invoke registered handler
    Service-->>Router: View data or operation result
    Router-->>Kernel: Response
    Kernel-->>Client: JSON, status, X-Request-ID
```

`api/bootstrap.php` supplies the compatible server mapping and shared session without rendering the public template. Phase 3 carries the entry-point request ID through Kernel dispatch (direct callers get a fresh ID), handles expected HTTP exceptions separately from unexpected failures, and returns safe JSON. Matched registered route patterns supply diagnostic operation labels without actual path parameters. `Request` validates body shape/size and exposes typed field readers. The route schema also feeds OpenAPI; it does not replace runtime business validation.

Sources: [API entry](../../api/v1/index.php), [API bootstrap](../../api/bootstrap.php), [Kernel](../../includes/backend/src/Kernel.php), [HTTP source](../../includes/backend/src/Http/), [SessionIdentity](../../includes/backend/src/Security/SessionIdentity.php).

Legacy `api/*.php` endpoints are separate contracts. They must not be silently converted to the API v1 `{data: ...}` envelope.

## My Account read model

Authenticated session ID/name + XML display flags + feature JSON → `account.dashboard` → AccountReadRepository, lazy shop/credit readers and ConnectionHistoryReadRepository → sanitized array → active-template account helpers and dashboard. Phase 2 compatibility adapters delegate account/credit reads to `common` and `CreditSystem`; SqlConnectionHistoryReadRepository holds the former Kernel query. No template or controller change was required.

Ownership is checked against both authenticated ID and username. Optional read failures populate an unavailable marker and null values. Passwords, serials, provider transaction data and raw account rows are excluded from the view model. Wallet entries come only from configured account credits whose `config_display` flag is enabled; the global `show_credits` flag still applies. A zero balance remains an entry; an empty wallet suppresses the entire section. The vote feature does not append a separate balance.

Sources: [controller](../../modules/usercp/myaccount.php), [service](../../includes/backend/src/Account/Dashboard.php), [template](../../templates/default/inc/account/dashboard.php), [credit adapter](../../includes/classes/class.credits.php). This behavior is part of the pre-discovery baseline and should have regression protection before further extraction.

The [read contract](ACCOUNT_DASHBOARD.md) documents interface methods, legacy null/false behavior and lifecycle. The new repository suite verifies old/new data and exact HTML equivalence; the existing dashboard suite remains in the offline baseline.

## Identity, registration and account settings

Login form → module format/CSRF checks → `login` → account lookup and `PasswordCodec` verification → failed-attempt handling or session-ID rotation, CSRF rotation and optional admin elevation → existing redirect.

Registration/recovery/verification/password/email controller → compatible Account method → fresh Workflows service from `account.workflows` factory → WorkflowRepository and WorkflowMailer → existing outcome → Account/controller message or redirect. The five controller files retain their guards, fields, localization and markup. The factory uses the already initialized Account's `Me_MuOnline` connection and PasswordCodec; it obtains no second connection. Direct usage without `backend()` uses the same WorkflowFactory through the autoloader.

For direct or verified registration, the repository prepares the existing codec expression, enters the existing credential transaction, and uses its callback handle for the strict locked absence read and insert. Verified registration deletes its pending request after commit; optional suppressed Season 1 writes and welcome mail retain their later order. The facade emits success before automatic login, preserving login's existing session/CSRF/elevation effects and termination; the alternative remains the same five-second login redirect.

Password and email updates, pending-request writes/cleanup and delivery keep their existing separate persistence/mail timing. Workflow-specific handling of mail exceptions and false send results is unchanged, including failures after a password has already changed. The mail adapter creates a fresh unchanged Email instance for each delivery. Registration/password expiry comparisons and stateless daily recovery/email tokens remain the same; inherited public URL/recovery-code hooks are supplied through factory callbacks.

LegacyWorkflowRepository owns only the private/direct workflow SQL formerly in Account; its remaining methods call the same Account/common instance. `common`, login and Email stay unchanged, and country/server/online-list methods remain in Account. Workflows emits no HTML and returns the existing success outcomes; localized validation errors still propagate through the compatible facade/controller catches. Public inputs remain untyped and legacy scalar coercion is preserved. This is a responsibility extraction with no security or schema change.

Sources: [login controller](../../modules/login.php), [login class](../../includes/classes/class.login.php), [registration controller](../../modules/register.php), [Account](../../includes/classes/class.account.php), [Workflows](../../includes/backend/src/Account/Workflows.php), [repository](../../includes/backend/src/Account/LegacyWorkflowRepository.php), [factory](../../includes/backend/src/Account/WorkflowFactory.php), [mail adapter](../../includes/backend/src/Account/LegacyWorkflowMailer.php), [PasswordCodec](../../includes/backend/src/Game/PasswordCodec.php). [ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) records the nine operations and remaining compatibility limits.

## Unified character command

Phase 4C1 adds an unwired Character wallet contract/adapter and legacy-equivalence fixtures. The live flow below is unchanged: CharacterPanel still executes its private credits SQL on its own PDO. No service alias, controller, game API, action policy, transaction scope or legacy route switches to the staged adapter. See [CHARACTER_DEPENDENCIES](CHARACTER_DEPENDENCIES.md) for ownership and the integration gate.

Authenticated module → selected character/service + CSRF + one-use request identifier → `CharacterPanel::execute()` → transaction → ownership/offline/replay locks and configured action checks → game and wallet mutation → commit → session flash and HTTP 303 redirect.

The service uses the active server mapping and season-specific adapters. The raw PDO connection is the transaction owner; configured wallet work must stay on the same transaction. Existing request/session keys affect character selection, flash messages and replay prevention.

Sources: [controller](../../modules/usercp/character.php), [CharacterPanel](../../includes/classes/class.characterpanel.php), [game adapters](../../includes/backend/src/Game/).

Older routes instantiate `Character`/`CreditSystem` directly and read global `mconfig()`. Their equivalent-looking actions are not assumed to have identical behavior. Legacy Zen/market paths have different transaction structure and need independent characterization.

## Commerce: checkout, verification and fulfillment

```mermaid
flowchart TD
    Form[Store form / session / CSRF] --> Order[Shop validates package and creates saved order]
    Order --> Checkout[Existing checkout endpoint and gateway]
    Checkout --> External[Payment provider]
    External --> Webhook[Existing signed or verified callback]
    Webhook --> Verify[Provider evidence and saved-order checks]
    Verify --> Transaction[Locked order / owning SQL connection]
    Transaction --> Credit[CreditCurrencies or VIP fulfillment]
    Credit --> Commit[Persist payment evidence and delivery state]
    Commit --> Ack[Provider-compatible acknowledgment]
    Transaction --> Retry[Rollback / retry or staff-review state]
```

Saved orders retain the purchased amount/destination; changing a package does not redefine an earlier order. Stable configured currency references are `credit:<config_id>`, with physical-mapping compatibility for older aliases. Cross-database wallet operations use qualified identifiers on the owning SQL Server connection, rather than two independent commits. Fulfillment checks repeated callbacks and existing delivered state. Provider-specific verification/acknowledgment and refund/staff-review rules remain separate.

The generic provider completion path uses `VIPShop::completeVerifiedOrder()`. Xsolla instead has its own evidence/binding ledger and atomic `Payments\Xsolla\Service`; it reuses native benefit delivery on the transaction-owning PDO connection. Separate mode waits for both payment and item evidence, and sandbox verification records `sandbox_paid` without delivering rewards. Existing Xsolla chargeback/refund rules retain rewards for the prescribed retention/review outcome, and generic resend/reversal actions are blocked. Refactoring must preserve this distinct path.

Sources: [Shop](../../includes/payments/Shop.php), [CreditCurrencies](../../includes/backend/src/Commerce/CreditCurrencies.php), [gateway implementations](../../includes/payments/), [payment guide](../PAYMENTS.md), [currency guide](../COMMERCE-CURRENCIES.md). No live checkout, callback, refund or delivery was exercised in discovery.

## Community rewards and Discord

Vote/store forms and API handlers → `VoteShop`, `social.rewards` or `discord.flow`/`discord.links` → configured community wallet + cooldown/permanent-link history → transaction-owned award or redemption → existing redirect/JSON state.

The earning wallet selection, delivered reward currency and real-money payment currency are different concepts. The My Account display flag controls presentation, not whether a currency can be delivered. Preserve historical award amounts, cooldowns, one-time Discord uniqueness, owner identifiers and retry behavior.

Sources: [community controller](../../modules/usercp/voteshop.php), [VoteShop](../../includes/classes/class.voteshop.php), [SocialSharing](../../includes/backend/src/SocialSharing/), [Discord](../../includes/backend/src/Discord/).

## Guild and support commands

Guild controller/picker → `legacy.guilds` → native and extension-table reads/commands with ownership, membership/master checks and transaction locking → partial/full HTML, flash state and existing redirects. The controller includes guild home/chat/manage subviews; browser scripts update history and selected-character state.

Support controller → `legacy.support` → ticket/message ownership and configured limits → persistence → existing POST/303 destinations or rendered conversation. The support template and script are separate, while persistence/business behavior still lives in the legacy class.

Sources: [guild controller](../../modules/usercp/guilds.php), [Guilds](../../includes/classes/class.guilds.php), [support controller](../../modules/usercp/supporttickets.php), [SupportTickets](../../includes/classes/class.supporttickets.php).

## Rankings, events and background work

Stored ranking definitions → generated SQL/cache snapshot → enrichment → NewRankings compatibility render methods → prepared definition/row/column/cell or guild/menu/list data → Rankings/Renderer. Phase 4A extracts standard ranking, guild center, menu and listing markup; localized copy, profile/avatar/map fragments and configuration-dependent preparation stay with NewRankings. Hall of Fame, Hall of Honor and dashboard rendering remain in that class. Its constructor still conditionally creates the definitions table, so resolving a legacy ranking reader is not guaranteed to be schema-neutral. Existing definition/tie ordering, cache formats and ranking URL aliases are compatibility surfaces. Default ticker leaders now pass through public.ticker before the view.

Schedule JSON → EventCalendar timezone/occurrence calculations → event view data → server HTML and API v1 polling. For default home, Handler invokes public.home-events: a fresh EventCalendar per read supplies config, `max(1, homepage_limit ?? 6)`, one zoned clock value, all `upcoming(0, now)` entries only when active, and the unchanged active-window seconds. The view retains artwork, localized copy, JSON/DOM formatting and browser behavior. The existing events controller/API use their current calendar paths; the shared container calendar stays memoized. Backup home retains its legacy preparation. Historical `api/events.php`/`api/invasiones.php` source is absent from the current filename inventory; no current flow is claimed for those paths.

Cache read → `Scheduler::refreshCache()` when needed; successful HTML shutdown or explicit cron endpoint → `Scheduler::runDue()`/`runNow()` → task registration/locks/backoff → trusted task include → cache/table updates. The scheduler is synchronous traffic-driven work, not a durable external queue.

Sources: [NewRankings](../../includes/classes/class.newrankings.php), [Renderer](../../includes/backend/src/Rankings/Renderer.php), [EventCalendar](../../includes/classes/class.events.php), [HomeEvents](../../includes/backend/src/PublicSite/HomeEvents.php), [Scheduler](../../includes/backend/src/Tasks/Scheduler.php), [cron endpoint](../../api/cron.php), [cron scripts](../../includes/cron/).

## Administration and diagnostics

Admin entry → shared session/bootstrap and authentication/IP checks → selected module parsing → request/POST origin and CSRF guard → role policy and recent password elevation → Handler-selected module/workspace → operation-specific form validation → service/database or configuration repository → audit/result → existing admin shell. Request authorization precedes module execution.

Phase 3 structured backend errors contain timestamp, level, request ID, module/operation, stable error identifier, exception class and source basename/line. Shared web PHP hooks observe unsuppressed warnings, unexpected exceptions and fatal shutdown failures; development traces are bounded file/line frames. Database records preserve their independent reference and PDO operation/SQLSTATE while adding request/module/context-operation correlation when loaded. Existing protocol catches retain response ownership; legacy module message catches, standalone scripts, CLI opt-in and audit/operational privacy limits remain explicit in [DIAGNOSTICS](DIAGNOSTICS.md). Audit records retain actor/target/context and their throwing write contract.

Sources: [admin entry](../../admincp/index.php), [security](../../admincp/inc/security.php), [Admin security source](../../includes/backend/src/Security/), [Logger](../../includes/backend/src/Support/Logger.php), [database facade](../../includes/classes/class.database.php).

Phase 5A1 adds trusted `repository_operation` metadata from a scope on the operation's dB handle and optional `connection` metadata from the provider's effective logical alias. PDO stage and request `context_operation` remain separate. Account history scopes only its existing query after lazy construction; credential creation scopes the locked read/insert on the transaction callback owner, before commit. No new connection, transaction, retry or request context is introduced. [DATABASE_RELIABILITY](DATABASE_RELIABILITY.md) records remaining raw-PDO and integration limits.
