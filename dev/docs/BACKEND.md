# Backend architecture

This project now has a shared PHP 7.4 backend inside the existing WebEngine installation. The current website, templates, account database, game services, AdminCP, cron and payment integrations remain the application. There is no separate CMS account store or replacement frontend.

## Entry points

| Entry | Purpose |
| --- | --- |
| `index.php` → `includes/webengine.php` | Existing rendered website and modules |
| `admincp/index.php` | Existing administration, including **Herramientas → Backend & API** |
| `api/v1/index.php` | Versioned JSON API with session authentication |
| `api/online.php` | Compatible `{ "online": n }` response using the shared API read service |
| `dev/tools/backend.php` | Diagnostics and backend validation, CLI only |

`includes/backend/bootstrap.php` registers the autoloader and exposes `backend()`. The kernel assembles services lazily. Loading a configuration or checking API liveness does not open a database connection. Legacy global class names remain available through an explicit class map.

## Boundaries

```mermaid
flowchart TD
  Website[Existing website and templates] --> Kernel[Shared backend]
  Admin[Existing AdminCP] --> Kernel
  API[API v1] --> Kernel
  Kernel --> Configuration[Configuration repository]
  Kernel --> Services[Lazy service container]
  Kernel --> Modules[Backend module registry]
  Modules --> Router[API router and access policies]
  Services --> Provider[Named connection provider]
  Provider --> Facade[Compatible dB facade]
  Facade --> MSSQL[(Existing MSSQL databases)]
  Services --> Calendar[Existing event calendar]
```

- `Config/Repository`: request-scoped JSON/XML reads, path validation, DTD/entity rejection, environment overrides, locked updates and same-directory replacement.
- `Container`: explicit lazy factories, one instance per service, duplicate/circular dependency detection.
- `Modules/Registry`: module manifests, dependency ordering, required modules, persisted enable/disable controls.
- `Http`: route dispatch, HEAD handling, 405/Allow, body validation, JSON responses, OpenAPI generation.
- `Security`: shared hardened sessions, existing MU identity/admin mapping, CSRF, trusted proxy handling and file-backed API rate limiting.
- `Database/ConnectionProvider`: explicit `MuOnline` and `Me_MuOnline` connections; the second aliases the first when `SQL_USE_2_DB` is false.
- `Game/ReadService`: parameterized account-scoped game reads using existing table constants.
- `PublicSite/Shell`, `RankingTicker` and `HomeEvents`: prepared data for shipped shell count, default ticker and default homepage events through existing readers.
- `Rankings/Renderer`: standard ranking, guild center, menu and listing markup from data/copy/fragments prepared by compatible NewRankings methods.
- `Account/Workflows`: nine legacy registration, verification, recovery, password and email operations through focused persistence/mail interfaces; Account remains the compatible response adapter.
- `Support/Logger`: allowlisted JSON-lines diagnostics, severity/error identifiers and sanitized development traces; preserves trusted audit fields and failure behavior. `Support/RequestContext` and `Support/ErrorHandler` supply web request correlation and PHP observers; see [diagnostic architecture](architecture/DIAGNOSTICS.md).

## Public read preparation and ranking presentation

Phase 4A extends the existing Kernel/Container with `public.shell`, `public.ticker` and `public.home-events`. Handler prepares `$publicShellData` for default/backup and, for default, `$tickerLeaders` plus homepage-only `$homeEventData` before including the configured template in its existing scope. Selection guards normalize default/backup name case while retaining the original include path. Custom templates keep their existing preparation. The migrated views consume these arrays and retain their current copy, markup, CSS/JavaScript and routes.

The shell reader delegates to Account::getOnlineAccountCount(), keeping the account-table mapping, legacy non-row-to-zero semantics, integer cast and homepage path comparison. It does not substitute the API's stricter game online read. The ticker service preserves existing enable flags, ranking/cache ordering and independent Hall of Honor append/fallback. Homepage events retain the configured timezone, page size, one clock value, active window and upcoming order. A new EventCalendar is constructed for each public.home-events read, preserving the old view's instance/configuration lifetime; the shared `calendar` service remains memoized for its existing callers.

Default home currently has no ranking carousels. Backup home retains its distinct ranking/event preparation and layout; only its shell count moves owner in this slice. SEO/news and other legacy template reads remain. These public read services still call legacy code: resolving NewRankings can run its existing definition-table setup, and some cache reads can refresh producers.

NewRankings::renderRanking(), renderGuildCenter(), renderMenu() and renderList() now prepare view data and call [Rankings/Renderer](../includes/backend/src/Rankings/Renderer.php). NewRankings retains SQL, cache snapshots, enrichment, guild preparation, localized copy and configuration-dependent profile/avatar/map fragments. The renderer only emits the preserved markup and formatting. Hall of Fame, Hall of Honor and dashboard rendering, along with constructor DDL, remain in NewRankings. This is a selected Phase 4A slice; persistence/schema separation and the remainder of Phase 4 are pending. See [target boundaries](architecture/TARGET_ARCHITECTURE.md), [data flows](architecture/DATA_FLOW.md) and [verification guidance](development/TESTING.md).

## Account workflow isolation

Phase 4B moves coordination for nine Account operations into [Workflows](../includes/backend/src/Account/Workflows.php). The five existing controllers still call the same public Account methods and retain their markup, guards and fields. Account maps service outcomes to the existing localized success messages, redirects and automatic login; controller-owned email-success messages remain unchanged. Workflows contains no SQL or response rendering, retains untyped public inputs and intentionally preserves legacy scalar coercion.

Kernel's `account.workflows` service is a lazy [WorkflowFactory](../includes/backend/src/Account/WorkflowFactory.php). It opens no connection and creates a fresh service per facade call from the Account object's existing Me_MuOnline handle, PasswordCodec, debug flag and serial. Direct Account use without `backend()` uses the same factory through the autoloader. Password-verification URL and recovery-code callbacks call the same inherited public methods, preserving subclass hooks.

[WorkflowRepository](../includes/backend/src/Account/WorkflowRepository.php) exposes the existing persistence contracts. [LegacyWorkflowRepository](../includes/backend/src/Account/LegacyWorkflowRepository.php) owns only the former private/direct Account workflow SQL and delegates remaining validated reads/writes to the same Account/common object. Credential creation retains codec preparation before its locked absence-check/insert transaction on the callback owning handle. Stable [credential failure reasons](../includes/backend/src/Account/CredentialCreationException.php) map to the existing duplicate/insert errors; other database exceptions propagate unchanged. Pending-request cleanup, password/email writes and optional suppressed Season 1 writes keep their separate timing and return contracts.

[WorkflowMailer](../includes/backend/src/Account/WorkflowMailer.php) and [LegacyWorkflowMailer](../includes/backend/src/Account/LegacyWorkflowMailer.php) isolate delivery using a fresh unchanged Email object, existing template variables and ignored send return value. Workflows retains each operation's exception policy, token/expiry rules and mail ordering. `common`, login, Email, all five controllers and Account country/server methods remain unchanged. No security policy or schema change is included; [the workflow contract](architecture/ACCOUNT_WORKFLOWS.md) documents synthetic verification and unexecuted live MSSQL/mail checks.

## Configuration and customization

`includes/config/webengine.json` remains the existing application configuration. `includes/config/backend.json` controls backend behavior. Do not edit `includes/backend/defaults.php` for deployment settings: use `backend.json`.

```json
{
  "api": {
    "enabled": true,
    "max_body_bytes": 1048576,
    "requests_per_minute": 120
  },
  "database": { "shared_connections": false },
  "security": { "trusted_proxies": [] },
  "modules": { "legacy_disabled": [] },
  "game_profiles": {}
}
```

`modules.legacy_disabled` controls actual website modules, such as `usercp/reset`, and the AdminCP backend panel manages that list. Essential `news`, `login`, `logout` and `usercp` website modules cannot be disabled. Disabling keeps files and data; enabled routes are rebuilt on the next request. Menu visibility and a legacy module's own XML/JSON settings remain under the existing navigation/module editors.

Registered backend modules are always active: there is no module lifecycle, no enable/disable control and no transition API, and the registry is a read-only projection of what is registered. A `modules.disabled` or `modules.draining` list stored by an earlier release is ignored and never blocks a registered module.

The template remains configurable using the existing website settings. No frontend assets were redesigned by this backend refactor.

Environment variables override database configuration:

```text
WEBENGINE_SQL_DB_HOST
WEBENGINE_SQL_DB_PORT
WEBENGINE_SQL_DB_NAME
WEBENGINE_SQL_DB_2_NAME
WEBENGINE_SQL_DB_USER
WEBENGINE_SQL_DB_PASS
WEBENGINE_SQL_PDO_DRIVER
```

The website/connection/admin-access editors now update only their allowed stored keys through the repository. Values currently overridden by environment variables are not written back into JSON and cannot be changed through the editor until their environment override is removed. A web request uses a configuration snapshot; repository writes invalidate affected cached values immediately. If legacy code writes files directly, call `backend()->config()->forget('name')` before reading that configuration again in the same request.

Do not trust arbitrary Cloudflare or forwarded-protocol headers. Only explicitly configured direct peer IPs in `trusted_proxies` may supply `CF-Connecting-IP` and `X-Forwarded-Proto`. The default is an empty list. This implementation uses exact IP matches, not CIDR ranges.

## Database contract

All legacy calls remain supported:

```php
$db = Connection::Database('MuOnline');
$ok = $db->query($sql, $parameters);             // true or false
$rows = $db->query_fetch($sql, $parameters);     // rows, null if empty, false on error
$row = $db->query_fetch_single($sql, $parameters); // row or null (legacy contract)
$pdo = $db->db;                                 // retained for existing transactions
```

New service code should use strict helpers:

```php
$rows = $db->fetchAllOrFail($sql, $parameters);  // [] if empty; throws on failure
$row = $db->fetchOneOrFail($sql, $parameters);   // null if absent; throws on failure
$affected = $db->executeOrFail($sql, $parameters);

$db->transaction(function (dB $transaction) use ($account) {
    $transaction->executeOrFail(
        'UPDATE example SET value = ? WHERE account = ?',
        [123, $account]
    );
});
```

The transaction helper rolls back on exceptions and also on a failed legacy query inside its callback, even if the callback ignores the failure. It refuses nesting or taking ownership of a transaction already opened by another service. Raw PDO operations must check their own results or throw; failures performed directly through `$db->db` cannot automatically set the facade's failure flag.

Phase 5A1 adds `withOperation($trustedLabel, $callback)` on the exact dB handle; it preserves the callback's result/Throwable and restores the prior label in `finally`. Selected Account repositories supply fixed labels. Database failure records retain PDO stage and request context while optionally adding `repository_operation` and the provider's effective `MuOnline`/`Me_MuOnline` `connection` alias. These APIs alter no queries or transactions. Offline characterization also records existing limitations: rollback or cursor-close exceptions can mask earlier errors, and failed rollback can leave the native transaction active. [Database reliability guidance](architecture/DATABASE_RELIABILITY.md) records pending driver/timeouts, atomicity and commerce verification; Phase 5 is incomplete.

Connection sharing is deliberately disabled by default: existing services change PDO attributes, own transactions and sometimes explicitly reconnect for ODBC cursor issues. Opt-in sharing is available for migrated services but requires verifying transaction ownership and removing reconnect assumptions first. It is request-local and never a persistent pool.

Driver `3` preserves the working legacy SQL Server ODBC DSN. Drivers `1`/`2` remain available for dblib/sqlsrv installations. This change does not silently switch drivers, alter game passwords, run schema migrations or deliver payments.

## Add a backend module

Create a trusted deployment PHP file in `includes/backend/extensions/`. It returns a factory producing `ModuleInterface`. No web endpoint installs or executes uploaded code.

```php
<?php
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\ModuleInterface;
use WebEngine\Backend\Http\Response;

return static function (Kernel $kernel): ModuleInterface {
    return new class implements ModuleInterface {
        public function manifest(): array {
            return [
                'id' => 'launcher', 'name' => 'Launcher',
                'version' => '1.0.0', 'api_version' => 1,
                'required' => false, 'depends' => ['system'],
                'description' => 'Launcher integration.'
            ];
        }
        public function register(Kernel $kernel): void {
            $kernel->router()->add('GET', '/launcher/version',
                static function (): Response {
                    return Response::data(['version' => '1.0.0']);
                }, 'public');
        }
    };
};
```

Access policies are `public`, `session`, and `admin`. Controllers receive `Request` plus named route parameters. Write handlers require CSRF regardless of policy. Declare a request-body schema in the router's final argument for OpenAPI. The handler must validate inputs itself; schema metadata does not perform runtime validation. Register business services with `$kernel->services()->set(...)`, and obtain them with `get(...)` instead of constructing databases in route handlers.

Hooks are synchronous: `backend()->events()->listen('module.toggled', $listener)`. A listener runs after module state has been persisted; listener failures do not roll back a committed setting. Keep listeners small; use a separately implemented outbox/queue for durable external work.

Calendar, support, character-panel, guild and Community Rewards (`community.rewards`) controllers now resolve their services from the container. For application-wide service customization, put a trusted provider PHP file in `includes/backend/providers/`. Its returned callable receives the kernel before services are resolved. Use the passed kernel rather than the global `backend()` helper inside provider initialization:

```php
<?php
return static function (\WebEngine\Backend\Kernel $kernel): void {
    $kernel->services()->set('custom.notifications', static function () {
        return new MyNotificationService(); // Deploy/autoload this implementation.
    });
    // replace('legacy.support', $factory) can substitute an implementation.
};
```

`replace()` only permits replacing a known, unresolved service, so a request cannot end up with two different instances of a service that has already been used. Do not enable connection sharing in a provider without validating the legacy transaction and reconnect behavior above.

## Additional game profiles

XTeam/MuEmu remains active; existing IGCN/custom definitions are retained. To add a future profile, add a vetted table-definition PHP file under `includes/config/`, register it in `backend.json`, then select the profile through existing website configuration:

```json
{
  "game_profiles": {
    "mudevs-s21": {
      "name": "MuDevs Season 21",
      "file": "mudevs-s21.tables.php"
    }
  }
}
```

This is an extension example, not a shipped or verified MuDevs mapping. New table mappings are sufficient for generic reads, but XTeam-specific character/guild business services still need their own season-specific rules and tests. Do not enable native writes for a new season merely because its table constants load.

## Operations and verification

From `C:\xampp\htdocs\webengineExample`:

```powershell
C:\xampp\php\php.exe dev/tools/backend.php doctor --database
C:\xampp\php\php.exe dev/tools/backend.php validate
C:\xampp\php\php.exe dev/tools/backend.php routes
C:\xampp\php\php.exe dev/tests/backend.php
C:\xampp\php\php.exe dev/tests/backend-http.php
```

`doctor --database` performs only `SELECT 1` against configured logical connections. `backend.php` tests temporary configuration, concurrent updates, in-memory SQLite, dependency registration, database failure/transaction contracts, module controls and session security. It never edits live settings or game data. The HTTP suite is restricted to localhost and checks real routing, headers, maintenance access restrictions, legacy compatibility and read-only MSSQL.

Audit/error records live in `includes/logs/backend.jsonl`. Database failures use sanitized references in `includes/logs/database_errors.log`. The existing `includes/.htaccess` protects both. Tests, SQL documentation, CLI commands and root log/backup files are also denied over HTTP. Maintenance scripts are now CLI-only; the ticket-width script uses configured credentials.

Existing SQL scripts and `dev/tools/db-update.php` remain explicit maintenance tools. No automatic installation/upgrades or destructive database operations were run by this refactor. Back up databases and review scripts before a maintenance deployment.

The file-backed rate limiter and audit log suit one server. Multiple application nodes require shared limiter storage, centralized logging, and operational retention/rotation. To prune old limiter files, stop API traffic first and invoke `dev/tools/backend.php prune-rate-limits --offline`.

## Current scope

The [character dependency slice](architecture/CHARACTER_DEPENDENCIES.md) prepares a transaction-bound wallet repository as an unwired component. It preserves the character wallet's existing policy rather than substituting commerce delivery rules. CharacterPanel/legacy Character, Kernel composition, routes and live writes remain unchanged under the user's offline-only choice; SQL integration is required before activation.

The shared backend infrastructure and read API are integrated, and nine Account workflows now have service/repository/mail boundaries with a compatible facade. Shared common SQL, Account country/server methods, guild, character, shop, payment, support and cron responsibilities remain legacy. Some still use mutable globals or direct PDO/file operations. Extend or migrate those services incrementally behind the container and existing transaction contracts, preserving their characterized behavior.

API v1 uses the existing browser session. AdminCP now enforces page permissions for moderator, administrator and owner levels; administrative API routes require owner access and recent password confirmation. See [AdminCP configuration and security](ADMINCP.md). Scoped bearer credentials, third-party OAuth, resource-specific staff policies, distributed jobs, durable audit outboxes and API game mutations remain separate work. New public-facing commercial features need their own implementation and review; this refactor does not claim a security certification or complete commercial readiness. PHP 7.4 compatibility is preserved; runtime upgrades remain a separate deployment project.
