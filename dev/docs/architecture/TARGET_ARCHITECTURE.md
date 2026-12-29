# Target architecture and implemented boundaries

Design date: 2026-10-09. This document defines the incremental migration direction for the application described in [OVERVIEW](OVERVIEW.md). It does not claim that every existing module already follows these boundaries. Phase 2 establishes developer/test boundaries and one read-only My Account pilot; Phase 3 implements shared diagnostics. Phase 4A extracts selected public read preparation and ranking presentation; Phase 4B isolates nine Account workflows. Remaining module isolation and mutation reliability stay on the roadmap.

## Architecture choice

Retain a modular monolith with the existing namespaced backend, include-based legacy controllers and compatible infrastructure. The Kernel/Container remains the composition root, the current autoloader and legacy class map remain in use, and existing public/Admin/API/callback paths remain request adapters. No framework, package manager, new schema or replacement routing layer is required for this slice.

Separate responsibilities where doing so removes a real dependency or makes a contract testable. A focused interface at an existing persistence or integration seam is useful; an interface for every helper or a duplicate application-wide abstraction is unnecessary.

```mermaid
flowchart TD
    Entry[Existing HTTP / CLI entry points] --> Controller[Controller and security adapters]
    Controller --> Application[Application services / read models]
    Application --> Domain[Pure domain rules where useful]
    Application --> Contract[Focused read / repository / integration contracts]
    Infrastructure[Legacy and MSSQL adapters] -. implements .-> Contract
    Infrastructure --> Existing[Existing services / dB / named connection provider]
    Controller --> Template[Templates with supplied view data]
    Template --> Browser[Existing CSS and browser interactions]
    Composition[Kernel / Container composition] -. builds .-> Application
    Composition -. injects .-> Infrastructure
```

This is the target dependency direction. The [current data flows](DATA_FLOW.md) include direct SQL, globals, presentation in services and other dependencies that will remain until their own migration slice.

## Responsibilities and allowed dependencies

| Boundary | Owns | Dependency rule |
| --- | --- | --- |
| Entry/controller | Existing request parsing, session/CSRF/access guards, use-case invocation and current HTTP/redirect mapping | May use shared security and application services; avoid embedding new SQL or business calculations |
| Application service/read model | Use-case coordination, ownership/eligibility decisions and an explicit result/view contract | Consume focused interfaces; do not render HTML or silently create schema |
| Pure domain rule | Calculations and policies with explicit inputs and meaningful reuse/coverage | No request globals, container lookup, SQL, file/network access or presentation |
| Repository | Prepared queries, active mapping inputs, row/result mapping and persistence failure semantics | Use the existing owning connection and compatible database facade; no HTTP or HTML |
| Legacy/integration adapter | Translate a narrow contract to an existing service or transport | Preserve that implementation's behavior and lazy construction; no unrelated feature dependencies |
| Template/browser code | Escaped rendering, formatting, accessible UI and interaction | Receive view data; new presentation code must not query SQL or construct backend services |
| Shared infrastructure/security | Configuration, connection management, identity, authorization, diagnostics and transports | Extend existing implementations rather than duplicating cross-cutting systems |
| Composition root | Build implementations and connect their contracts | Keep service IDs, request lifetime and existing compatibility routes stable |

Existing modules may retain mixed responsibilities until migrated. Do not turn a boundary rule into a wholesale rewrite, or move authorization solely into presentation. Request guards and use-case ownership checks enforce different parts of the same contract.

## My Account read-only pilot

The pilot covers [My Account controller](../../modules/usercp/myaccount.php), [Dashboard](../../includes/backend/src/Account/Dashboard.php), its production composition in [Kernel](../../includes/backend/src/Kernel.php), and [dashboard presentation](../../templates/default/inc/account/dashboard.php). It introduces explicit account, credit and connection-history read seams and moves connection-history SQL out of the composition root. Legacy account and credits implementations remain behind adapters, and the existing shop factory remains lazy; their business/persistence behavior is not rewritten.

The controller continues to obtain authenticated identity, display flags and existing feature availability, invoke `account.dashboard`, and provide the resulting array to the active template. The dashboard owns account identity validation, safe field selection, optional-section coordination and view-data shaping. The SQL history repository owns the existing bounded connection-history read and result semantics. The Kernel constructs and injects these implementations; templates receive the same array shape.

| Contract / implementation | Responsibility |
| --- | --- |
| [AccountReadRepository](../../includes/backend/src/Account/AccountReadRepository.php) | `accountInformation`, `accountOnline` and `accountMembStat` reads needed by the dashboard |
| [LegacyAccountReadRepository](../../includes/backend/src/Account/LegacyAccountReadRepository.php) | Bridge those calls to the existing legacy account service without broadening its public surface |
| [CreditReadRepository](../../includes/backend/src/Account/CreditReadRepository.php) | Read credit `configurations` and a selected `balance` without exposing mutable CreditSystem setup to the dashboard |
| [LegacyCreditReadRepository](../../includes/backend/src/Account/LegacyCreditReadRepository.php) | Delegate to the existing configured-credit implementation, preserving its identifier and result behavior |
| [ConnectionHistoryReadRepository](../../includes/backend/src/Account/ConnectionHistoryReadRepository.php) | The narrow `recent` history read contract |
| [SqlConnectionHistoryReadRepository](../../includes/backend/src/Account/SqlConnectionHistoryReadRepository.php) | Existing `SELECT TOP 10` query, parameters, ordering and `query_fetch` array/null/false behavior, moved from Kernel |
| [CallableConnectionHistoryReadRepository](../../includes/backend/src/Account/CallableConnectionHistoryReadRepository.php) | Compatibility bridge for existing injected history callbacks |

`Dashboard::fromRepositories()` gives production composition typed account/credit/history seams. Its existing five-argument constructor stays available; its history input accepts either the history interface or a callable. Credit dependencies are still lazy: create one adapter per dashboard read that needs balances, reuse it within that read, and do not share its mutable legacy state between reads. The existing shop factory remains unchanged. [ACCOUNT_DASHBOARD](ACCOUNT_DASHBOARD.md) records the full request/view contract.

Preserved contract:

- Required account information must match both the authenticated numeric ID and username. Missing/mismatched ownership fails before private data is rendered; raw account rows and credentials are never view data.
- Optional unavailable values remain distinct from legitimate empty results. Existing section markers and safe failure behavior remain compatible.
- Credit balances come only from configured credits enabled for display, honor supported account identifiers and avoid duplicate currency references. The default-template balances section stays hidden when no wallet rows are present; the backup template's preexisting divergence is recorded in ACCOUNT_DASHBOARD.
- Display flags and feature availability retain their existing meaning. Disabled optional sections should not resolve unrelated dependencies.
- Order summaries retain the existing limit and safe fields. Only pending, undelivered orders with a valid saved token produce a resume link.
- VIP/connection dates, feature links, translations, markup and current routes remain unchanged. No character mutation, vote award, checkout or balance write is introduced.

Fixtures compare view-data behavior and rendered HTML, including ownership failures, unavailable sections, currency selection and empty balances. [account-read-repositories.php](../../dev/tests/account-read-repositories.php) exercises the explicit adapters/repository with synthetic services and a fake query connection; [account-dashboard.php](../../dev/tests/account-dashboard.php) retains projection/controller/template coverage. Real MSSQL or provider behavior remains unverified by this read-only slice.

## Account workflow slice

The five existing registration, verification, recovery, password and email controllers continue to call the public [Account](../../includes/classes/class.account.php) methods. Nine methods now delegate coordination to [Workflows](../../includes/backend/src/Account/Workflows.php). The facade emits the same localized success messages, redirects and automatic-login behavior; email-success messages already owned by controllers remain there. Workflows returns those existing outcomes and contains no response rendering or direct SQL.

| Contract / implementation | Responsibility |
| --- | --- |
| [Workflows](../../includes/backend/src/Account/Workflows.php) | Existing validation, configuration/token policy, ordered repository/mail coordination and legacy outcome/error mapping |
| [WorkflowRepository](../../includes/backend/src/Account/WorkflowRepository.php) | Focused persistence contract with untyped legacy inputs and existing raw/true/false/null results |
| [LegacyWorkflowRepository](../../includes/backend/src/Account/LegacyWorkflowRepository.php) | Private/direct workflow SQL moved from Account; inherited validated reads/writes delegate to the same Account/common object |
| [CredentialCreationException](../../includes/backend/src/Account/CredentialCreationException.php) | Stable duplicate/false-insert reasons translated to the existing localized errors by Workflows; other database exceptions propagate unchanged |
| [WorkflowMailer](../../includes/backend/src/Account/WorkflowMailer.php) | Send one existing template with supplied variables/address; workflow owns exception policy |
| [LegacyWorkflowMailer](../../includes/backend/src/Account/LegacyWorkflowMailer.php) | Fresh legacy Email object per delivery, existing variable order and ignored send return value |
| [WorkflowFactory](../../includes/backend/src/Account/WorkflowFactory.php) | Build a fresh service/repository/mail adapter around an already initialized Account and its supplied connection/codec |

Kernel memoizes the lazy `account.workflows` factory. Each facade invocation calls `forAccount()` with its current `Me_MuOnline` handle, PasswordCodec, debug flag and serial; factory resolution opens no connection. Direct Account use without `backend()` constructs the same factory through the existing autoloader. Inherited public password-verification URL and recovery-code hooks are passed as callbacks, preserving subclass behavior. Service inputs remain untyped, and its weak scalar coercion is intentional for compatibility with legacy integer passwords/date values; typed repository/mail dependencies do not tighten public validation.

Only credential creation owns the existing transaction: codec preparation precedes the callback, its owning handle performs the strict locked absence check and insert, and failures roll back. Pending-request cleanup, optional suppressed Season 1 writes, mail and password/email writes retain their separate timing. Existing canonical username hashing, expiry comparisons, daily tokens, false/null semantics and workflow-specific mail exception rules are preserved. This extraction changes neither security policy nor schema.

`common`, login, Email and all five controllers remain unchanged. Shared common SQL and Account country/server methods remain legacy responsibilities; this slice does not isolate every account operation. [ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) records the detailed contracts, synthetic characterization and unexecuted live MSSQL/mail checks.

## Public read and ranking presentation slice

[Handler](../../includes/classes/class.handler.php) remains the compatible include-based controller boundary. For default/backup it obtains prepared shell data; only default also obtains ticker data, and only its homepage obtains event data. Template selection is normalized for these preparation guards while the original configured include path is retained. Custom templates do not acquire these new reads. Module include scope, homepage path comparison, routes and assets remain compatible.

| Boundary | Implemented responsibility | Retained dependency / contract |
| --- | --- | --- |
| [PublicSite/Shell](../../includes/backend/src/PublicSite/Shell.php) | Online count and homepage flag for both shipped shells | Lazy legacy Account reader; mapped account-table query, integer cast and non-row-to-zero behavior |
| [PublicSite/RankingTicker](../../includes/backend/src/PublicSite/RankingTicker.php) | Ranking leaders and independently appended Hall of Honor leader | Existing XML enable flag, legacy ranking/cache and Honor readers, independent failure fallback and ordering |
| [PublicSite/HomeEvents](../../includes/backend/src/PublicSite/HomeEvents.php) | Configuration, configured page size with a minimum of one, one zoned clock value, upcoming events and active window for default home | A fresh EventCalendar per read preserves the former view instance lifetime; shared API calendar remains memoized |
| [Rankings/Renderer](../../includes/backend/src/Rankings/Renderer.php) | Standard ranking, guild center, menu and listing markup from prepared data/copy/fragments | NewRankings compatibility methods retain definition loading, SQL/cache/enrichment, guild preparation and configuration-dependent fragments |

The public services use callable read seams in the existing Kernel/Container. Migrated views keep localization, formatting and DOM/JavaScript contracts, with no backend fallback in those views. Default home has no ranking carousels to migrate. Backup home keeps its different ranking/event preparation and layout; only its shell count changes owner. Hall of Fame, Hall of Honor and dashboard rendering still live in NewRankings, and its constructor still conditionally creates the definition table. No ranking repository or schema/setup migration is included here.

Synthetic fixtures compare public and ranking rendering against the preceding preparation/markup, exercise fixed event clocks and fresh-calendar composition, and reject real connection creation. Their isolated HTTP coverage replaces installed configuration, databases, providers, task/cache dependencies and sessions. It does not certify live Apache, MSSQL or provider behavior; [TESTING](../development/TESTING.md) and the [roadmap](REFACTOR_PLAN.md) record executed checks and remaining work.

## Persistence and transaction constraints

Phase 4C1 stages [Character/WalletRepository](../../includes/backend/src/Character/WalletRepository.php) and [LegacyWalletRepository](../../includes/backend/src/Character/LegacyWalletRepository.php) without Kernel registration or active call-site changes. The adapter accepts the operation's existing raw PDO and explicit website settings. Nonzero adjustments require the caller's transaction; it never opens, commits or rolls back one. Its character-specific owner, row, absolute-update and fixed-limit policies stay distinct from Commerce/CreditCurrencies. [Character dependency guidance](CHARACTER_DEPENDENCIES.md) defines the reviewed differences and SQL evidence needed before integration. The user explicitly chose offline preparation for this slice.

Future repositories are domain-specific and must preserve legacy false/null/error semantics until a deliberate contract migration is characterized. Keep prepared parameter binding, cursor cleanup and active server/table mappings. Do not introduce generic CRUD infrastructure that hides driver behavior or changes schema assumptions.

Phase 5A1 implements `dB::withOperation()` as a diagnostic scope on the exact connection handle, with finally-based restoration and no change to RequestContext. ConnectionProvider labels healthy handles with the effective `MuOnline`/`Me_MuOnline` alias. Selected Account repository call sites use source-defined labels; SQL, result contracts, raw PDO access and transaction ownership remain unchanged. [Database reliability guidance](DATABASE_RELIABILITY.md) separates this completed metadata boundary from pending driver/timeout/atomicity work.

Read-only isolation does not establish a safe write path. Commands involving characters, inventories, wallets, rewards, VIP and payments must retain the operation's owning connection, transaction boundaries, rollback behavior, locks, idempotency and saved destinations. Adapters must not obtain a second connection for part of an atomic command. No global shared-connection switch, driver swap or schema migration is part of Phase 2.

## Verification, diagnostics and next steps

[Development guidance](../development/README.md) and [TESTING](../development/TESTING.md) provide the offline entry point and classify broader checks. Phase 2 adds a reviewed offline runner boundary and contract-focused fixtures. It does not certify active server modes, Apache behavior, MSSQL transactions or live gateways.

Phase 3 extends the existing logger and entry-point error boundaries with safe module/operation/request context, severity/error identifiers, sanitized development traces and PHP observers. [DIAGNOSTICS](DIAGNOSTICS.md) defines configuration, response preservation, database correlation and remaining legacy/host limits. Do not add a parallel logger during an unrelated module extraction or log raw requests, SQL bindings, credentials, personal data or unfiltered exception details. Callback and API response contracts remain owned by their existing adapters.

After reviewing each phase's results, the [roadmap](REFACTOR_PLAN.md) determines the next coherent slice. Update this document as boundaries become current implementation, and keep unfinished target work explicit. Rollback for the pilot is source-only: restore the prior dashboard/composition implementation while retaining its controller/template contracts; no schema, configuration or player-data rollback is required.
