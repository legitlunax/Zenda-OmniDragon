# Developer tools

This directory lives at `C:\xampp\htdocs\dev`. Run all `dev/...` commands from the workspace root `C:\xampp\htdocs`. Start with [AGENTS.md](../AGENTS.md) and [docs/AI_FAST_MAP.md](../docs/AI_FAST_MAP.md) for the source map, and use `C:\xampp\php\php.exe dev/fast.php` for rapid targeted verification or `C:\xampp\php\php.exe dev/run.php --offline --node` for the full reviewed offline baseline.

`C:\xampp\php\php.exe dev/fast.php compat` is the SDK compatibility gate. It runs the two fixtures that refuse every `ZendaMod\CommerceCore` autoload request, so a legacy dependency in the Webshop, the Player Item Market, the Workshop or the OmniDragon Editor warehouse & inventory is a named failure instead of a silent fallback. `dev/tests/sdk-surface-compatibility.php` also audits the whole production tree and lists the declared compatibility sites that keep the historical name as a string. Handoff: [docs/SDK_SURFACE_COMPATIBILITY_2026_10_30.md](../docs/SDK_SURFACE_COMPATIBILITY_2026_10_30.md).

The [reusable setup](../install/README.md) has six separately invoked synthetic fixtures: `tests/reusable-setup-security.php`, `tests/setup-accounts.php`, `tests/setup-currencies.php`, `tests/setup-currency-references.php`, `tests/reusable-setup-schema.php` and `tests/setup-wizard.php`. They cover the actual installer with private temporary roots and injected account/metadata/transaction doubles; they never connect to installed SQL or request ordinary website pages. The established offline runner's allowlist is unchanged. The installer bundles reviewed schema snapshots from `sql/` and does not execute developer CLI installers.

The separate [Lottery module](docs/LOTTERY.md) adds `tests/lottery.php` and `tests/lottery-ui.php` to the reviewed offline plan (34 PHP suites). `tests/lottery-sql.php` is an explicit integrated-driver check using only guarded connection-local temporary writes. `sql/install-lottery.php --apply` installs the additive schema/task; `tools/lottery-diagnostic.php` reads metadata without player data. Optional static browser previews are generated with `tests/lottery-ui.php --browser-fixtures`.

The refactoring engagement was [closed at the user's request](docs/architecture/PHASE_CLOSURE.md) on 2026-10-09. Retained tests/tools are reference and reusable source. [Cleanup inventory](docs/CLEANUP-2026-10-09.md) records eight generated runtime directories (116 files) moved from `dev/tests/` to `dev/artifacts/phase-closure-20261009/`; no source tests were removed.

All regression tests, diagnostic helpers, database maintenance tools and SQL setup files live in this directory. Apache denies access to the entire directory. Scripts run through the command line; the website does not load developer helpers.

For refactoring in an installed website, use the reviewed offline plan. [Verification boundaries and the complete test catalog](docs/development/TESTING.md) distinguish isolated fixtures, unreviewed candidates, HTTP and installed MSSQL tools.

```powershell
& 'C:\xampp\php\php.exe' dev/run.php --offline --list
& 'C:\xampp\php\php.exe' dev/run.php --offline
& 'C:\xampp\php\php.exe' dev/run.php --offline --node
```

`--offline` selects thirty-four explicitly reviewed PHP fixtures and skips installed configuration validation, all HTTP servers/requests, MSSQL and provider transports. `--offline --node` adds twelve reviewed available DOM/vm fixtures. `--list` prints a plan without starting any process. New suites are not discovered automatically. The default and `--unit-only` selections remain compatible: both still validate installed configuration, and `--unit-only` retains the local session HTTP fixture. These legacy modes are not the offline baseline. Legacy `--node` retains twelve checks; its sidebar fixture currently fails because the referenced default sidebar source is absent, and is explicitly excluded from the offline plan.

The four `account-workflow-*` / `account-workflows.php` suites cover the [Phase 4B extraction](docs/architecture/ACCOUNT_WORKFLOWS.md) using synthetic persistence, Email, controller workers and owned Kernel configuration. They preserve registration/recovery/password/email timing and responses without contacting SQL Server or SMTP. Live driver, cookies and automatic-login behavior require separately isolated integration evidence.

The [character preparation](docs/architecture/CHARACTER_DEPENDENCIES.md) adds an unwired wallet adapter and memory-only equivalence suite, plus reviewed picker/legacy S21 fixtures. Active writes stay unchanged under the user's offline choice. The older static `character-panel.php` has a stale configured-class assertion and remains outside the passing aggregate; SQL fixtures use installed connection settings and must not run without a designated non-production environment.

The two `database-operation-context.php` / `database-transaction-failures.php` fixtures cover [Phase 5A1](docs/architecture/DATABASE_RELIABILITY.md) with owned temporary logs/configuration, fake PDO and in-memory SQLite. They verify additive labels and characterize transaction/cursor failure limitations. They connect to no installed database; actual MSSQL driver, timeout, lock/concurrency and balance/payment integration remain separate work.

AdminCP checks cover central permissions and one-hour authorization (`admin-security.php`), private HTTP entry points (`admin-security-http.php`), real configuration forms with synthetic connections (`admin-config-ux.php`, `admin-extra-config.php`), legacy POST actions (`admin-legacy-actions.php`) and safe publication/cached rendering (`admin-news-content.php`). Temporary data is created under `dev/tests/` and removed afterward. See [AdminCP configuration and security](docs/ADMINCP.md) for the controls and access rules.

`automatic-tasks.php`, `automatic-task-integration.php` and `scheduler-tasks.php` check traffic-driven scheduling, intervals, cache readers/writers, duplicate-run locks, retry backoff and existing task behavior with isolated connections/files. No real tasks execute in these fixtures. `tools/scheduler-diagnostic.php` reads live task registrations; `tools/task-cache-diagnostic.php` checks task query compatibility using SELECT statements and reports only schema/status information. Neither diagnostic executes tasks. Ordinary website visits now run due tasks automatically, so HTTP page checks can trigger configured maintenance just like a player's visit.

| Folder/file | Purpose |
| --- | --- |
| `run.php` | Explicit offline fixture plan, legacy regression/configuration checks and dry-run listing |
| `tests/` | PHP and JavaScript tests, including optional isolated SQL integration tests |
| `tools/` | Backend diagnostics, manual database tools, optional CLI debug helper and Tebex checkout diagnostic |
| `sql/` | SQL schemas, CLI installers and module installation guides |
| `logs/` | Archived development debug output |

Run from the website source root:

The following commands retain the existing installation-aware behavior. Use the offline commands above for source refactoring without live services.

Live HTTP tests default to `http://localhost/`, which now opens the owner license panel rather than the CMS. The private source is not an HTTP installation. For explicitly authorized integration tests, set `WEBENGINE_TEST_BASE_URL` to a separate designated local CMS installation; remote hosts are rejected. The shared configuration lives in `tests/http-config.php`.

```powershell
C:\xampp\php\php.exe dev/run.php
C:\xampp\php\php.exe dev/run.php --unit-only
C:\xampp\php\php.exe dev/tools/backend.php doctor --database
```

Pass `--node` to `dev/run.php` to also run the JavaScript interaction suites when Node is available on PATH. The default suite includes backend/payment checks, guild ranking selection, shared character cards, character service navigation, storefront rendering, homepage/login HTTP and stylesheet checks. It performs no real charges or purchase deliveries. Open `tests/style-data.html` and `tests/preferences.html` locally as files for browser checks of dynamic styling, visitor palettes and saved accounts. The preferences fixture uses isolated storage keys and cleans them up.

`tests/social-sharing.php` checks prepared posts, reward configuration and balance limits, daily platform cooldowns, account isolation, rollback, API authorization/client tampering and real template rendering in three languages with synthetic data. Reward changes must preserve cooldowns, historical amounts and actual-award success messages. `tests/social-sharing-ui.js` checks copy controls and native claim forms. `tests/social-sharing-sql.php` is an explicit integration test using only connection-local temporary SQL tables; it is excluded from the runner. `sql/install-social-shares.php` installs or upgrades only the social claim history schema while preserving balances and claims. See `docs/SOCIAL-SHARING.md` for production deployment.

`tests/discord-link.php` checks verified identities, transport failures, session-bound single-use authorization, permanent uniqueness and one-time rewards. `tests/discord-link-web.php` tests the actual Community Rewards controller, callback, AdminCP fields and character profiles using synthetic identities and injected Discord responses, with no real account writes or Discord calls. The explicit `tests/discord-link-sql.php` suite checks real SQL Server transactions using only connection-local temporary tables and is excluded from the runner. `sql/install-discord-links.php` creates the permanent-link table, constraints and immutability trigger in the configured account database. Read [Discord setup and deployment](docs/DISCORD-LINKING.md) before running it on another installation.

`tests/events.php` checks five-minute boundaries, midnight, overlapping starts and daylight-saving transitions using isolated schedules. `tests/events-state.php` renders category filters and translated activity states without database writes. `tests/event-calendar-ui.js` checks filtering, clock synchronization, automatic refreshes and temporary API failures with an isolated DOM. `tests/backend-http.php` verifies the live read-only calendar API timestamps.

Rebuild visitor palettes after editing template colors with `php dev/tools/template-palettes.php default`. This maintenance tool changes template CSS only and is never run by the regression runner.

The circular MU favicon source is `templates/default/favicon.svg`. On Windows, `powershell.exe -NoProfile -ExecutionPolicy Bypass -File dev/tools/site-icon.ps1` rebuilds its six-resolution ICO and transparent 256px PNG. The build uses local vector shapes and System.Drawing, with no external font, image service or database dependency. Both website and AdminCP link to the active template's icon with a modification-time version.

`newrankings-cache.php` covers ranking snapshot upgrades/invalidation. `sessions.php` launches an isolated local PHP test server, checks persistent cookies and logout, and removes its temporary fixture files. Neither suite uses real accounts or changes the database. `php dev/tools/newrankings-diagnostic.php` reports active guild-ranking definitions and current native guild leaders using SELECT queries only.

`tests/home-rankings.html` checks ranking rotation, guild page boundaries and hidden panels. `tests/preferences.html` checks all nine palettes and logo filters, removed-palette fallback, account-name storage and button contrast.

`tests/commerce.php` renders the production storefront partials using synthetic account data and the real price calculation methods. It checks variants, CSRF fields, VIP restrictions, gateway availability, wallet labels and saved checkout behavior without database writes. `tests/character-picker.php` checks the shared picker forms and selected cards in both panels. `tests/guilds-ui.js` covers character switching, partial updates, browser history and safe POST handling. `tests/guilds-website-settings.php` checks the real AdminCP guild controls with temporary configuration, independent creation/recruitment switches, invalid input and CSRF rejection, backend rejection of disabled actions before writes, and panel controls in all three guild languages. No game data is changed.

`tests/vip-perks.php` checks perk normalization and limits, old parenthesized descriptions, explicit empty lists, and the real VIP Store and Community Rewards controllers with synthetic read-only services. Shared perks follow VIP level while reward codes, prices and durations stay intact. It also renders the real VIP administrator page and exercises adding, removing and reordering perks, invalid input and CSRF rejection against a temporary configuration under `dev/tests/`, which is removed afterward. `tests/commerce.php` checks separate perk rows, identical ordering across both storefronts, escaped text and translated accessible labels. Neither test modifies the installed configuration, game accounts or purchases.

`tests/character-services.php` renders the real character controller and template using a synthetic read-only service. It checks single-service visibility, enabled actions, safe selection fallback, remembered choices, translations and form token bindings. `tests/characterpanel-ui.js` checks instant menu switching, unfinished values, character refreshes, retained service selection, validation, duplicate submission prevention and authentication redirects without contacting the website.

`tests/account-dashboard.php` checks account ownership, private-field filtering, wallet identifiers, VIP expiry, optional read failures, feature visibility, purchase links, translations and SVG validity. It renders the real MyAccount controller with the real module configuration and synthetic read-only services. `tests/account-dashboard-http.php` checks anonymous account redirects and the new public template assets. The Add Stats checks in `character-services.php` and `characterpanel-ui.js` cover the live allocation preview, overspending, character switches and Dark Lord Command points. These tests never submit real character changes or purchases.

To check storefront interactions and responsive layouts in a browser, run `php dev/tests/commerce.php --browser-fixture`, then open `tests/runtime-commerce.html` locally. To check the public navbar at desktop, tablet and mobile sizes, run `php dev/tests/home-http.php --browser-fixture`, then open `tests/runtime-navigation.html`. The navigation fixture copies anonymous public markup and prevents link navigation. Delete both generated runtime files after use; neither fixture triggers purchases, votes or guild actions.

`hall-of-honor.php` covers verified-purchase eligibility, spending order, character expansion and privacy using isolated fixtures. `hall-of-honor-http.php` checks the public page. `php dev/tools/hall-honor-diagnostic.php` reads eligible order counts without printing account identities or amounts.

`php dev/tools/hall-honor-diagnostic.php --paid` shows exclusion reasons and log event types for paid orders. `php dev/tools/mercadopago-reconcile.php <local-order-id>` verifies a historical purchase using provider GET requests without writes. Its explicit `--apply` mode records missing payment evidence only for an already paid, delivered order; it never resends rewards. This maintenance tool is excluded from the regression runner. See `docs/HALL-OF-HONOR.md`.

SQL integration tests, schema installers, `db-update.php`, `db-widen-tickets.php` and `tebex-checkout-diagnostic.php` are never executed by the runner. Invoke them explicitly after reading their source and installation guide. The checkout diagnostic creates an unpaid external Tebex basket; it is not a regression test.

The working admin-only Test payment method remains part of the production shop, as requested. Production error/audit logs remain in `includes/logs/`; they are operational logging rather than developer test output.

`tests/support-interface.php` renders the actual support controller/template with synthetic player and staff tickets. It checks account ownership, safe messages, staff identity masking, list filters, closed conversations, configured form limits and retained input. `tests/supporttickets-redirects.php` checks existing POST/303 destinations, and `tests/supporttickets-ui.js` checks partial navigation, external deletion confirmation, duplicate submissions and browser history without contacting the site. The support layout and all its colors live in `templates/default/css/components/usercp-supporttickets.css`; no game data or ticket schema changes are required.

The former root `tests/`, `bin/`, `sql/`, `debug.log`, `db-update.php` and `db-widen-tickets.php` paths have been retired. No compatibility copies were left scattered in the root. Pre-move files are backed up outside the webroot at `C:\Users\gonza\.codex\backups\webengine-dev-layout-20261002`.

Resource-use checks: `php dev/tools/performance.php single` and `php dev/tools/performance.php all` compare peak PHP memory and elapsed time for one row versus a full result using 25,000 synthetic 1 KiB SQLite rows. Run each in its own process; no installed database is accessed. `backend.php` checks single-row cursor release, absent rows, failed reads and limited row evaluation. `frontend-performance-ui.js`, `guilds-performance-ui.js` and `sidebar-performance-ui.js` cover visible-only timers, minute clock updates, accurate countdown recovery, background alerts, cached schedule formatting, and bounded live chat messages while preserving older messages when the player is reading. All three are included in `dev/run.php --node`. See [resource-use changes and measurements](docs/PERFORMANCE-2026-10-04.md).

`site-experience-http.php` verifies public-page landmarks, keyboard shortcuts, private HTML versus static asset caching, local vendor integrity, artwork dimensions and shared translations. `home-events-ui.js` exercises server-clock homepage pagination, active events, offline recovery and timeouts. `site-experience-ui.js` checks back-to-top behavior, reduced motion, and deferred chat loading without contacting third parties. These checks run through `dev/run.php --node`.

`tools/optimize-artwork.php --apply` rebuilds smaller WebP display copies of the large template PNGs while preserving source files. Its output sizes are recorded in `artwork-manifest.json`. The optional `tests/vendor-runtime.html` is a manual browser fixture for the pinned public jQuery/Bootstrap versions. See [the 4 October upgrade report](docs/SITE-EVOLUTION-2026-10-04.md) for scope and validation.
