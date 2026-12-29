# Request diagnostics and error boundaries

Phase 3 implementation, 2026-10-09. This infrastructure extends the existing JSON-lines Logger and database facade. Request adapters retain ownership of HTML, API, redirect and payment responses. [The roadmap](REFACTOR_PLAN.md) records verification and remaining integration limits.

## Responsibilities

| Source | Responsibility |
| --- | --- |
| [RequestContext](../../includes/backend/src/Support/RequestContext.php) | Trusted request ID and module/operation labels; scoped includes preserve lexical variables and restore their previous context |
| [Logger](../../includes/backend/src/Support/Logger.php) | Structured, allowlisted diagnostics, severity, stable identifiers and optional sanitized traces; existing audit payload/failure contract |
| [ErrorHandler](../../includes/backend/src/Support/ErrorHandler.php) | PHP warning/exception/fatal observation, generic uncaught fallback, nonrecursive logging and per-request exception identity deduplication |
| [Backend bootstrap](../../includes/backend/bootstrap.php) | Install web hooks before Kernel construction, then configure the validated diagnostics mode |
| [Kernel](../../includes/backend/src/Kernel.php), [Router](../../includes/backend/src/Http/Router.php) | API policy/outcome mapping and correlation; label matched registered patterns instead of actual path parameters |
| [Database facade](../../includes/classes/class.database.php) | Preserve query/transaction/result behavior while adding trusted context to existing failure records |
| Existing entry points, Handler and callbacks | Preserve protocol-specific status, body, session, redirects and provider acknowledgments while supplying context/reporting failures |

RequestContext never accepts incoming request-ID headers. It generates a 16-character lowercase hexadecimal ID; trusted existing Xsolla IDs retain their 32-character form. Kernel's optional second `handle()` argument carries an entry ID through dispatch; callers omitting it receive a fresh ID on every call. Nested scopes preserve the active ID. Labels allow a bounded ASCII identifier only. Website/Admin module labels are selected after existing filename validation, and API operation labels derive from registered route patterns.

The shared handler installs automatically for web SAPIs. CLI bootstrap retains its existing isolation and does not install global hooks or write diagnostics merely because it is included. A CLI adapter can opt in after loading the autoloader with `ErrorHandler::install($ownedRoot, $development)`; uncaught failures then produce a generic reference on STDERR and exit 1. The offline fixtures opt in only against owned temporary roots.

## Configuration and response policy

Backend defaults contain `diagnostics.mode = production`. A deployment can merge this setting into its backend JSON:

```json
{"diagnostics": {"mode": "development"}}
```

Only `production` and `development` are valid. Development mode adds up to twenty sanitized trace frames to diagnostic records; both modes suppress raw PHP browser output and native message logging while the observer is installed. The legacy `webengine.error_reporting` setting no longer enables raw browser exception/warning details. No installed configuration was rewritten during this phase. Invalid diagnostics configuration fails through the existing safe bootstrap/API boundary; Logger still defaults to production when settings cannot be read.

Unsuppressed warnings/notices are logged and remain nonthrowing. The handler honors the active error-reporting mask and `@` suppression. User/recoverable fatal error types retain native termination rather than continuing application execution. Exception catches keep expected domain and HTTP outcomes. Fatal shutdown observation writes metadata only, preserves `error_get_last()` for the scheduler's fatal guard, and appends no text to a completed or partial provider/binary/HTML response. Failures before autoload/hook installation remain the responsibility of host PHP configuration.

| Boundary | Preserved response |
| --- | --- |
| Website/Admin bootstrap | Existing 503 themed error/reference; Admin expected HTTP status, headers and escaped message |
| Website module | Existing expected Exception message; unexpected engine Error is reported with the validated module, then rethrown to the outer boundary |
| Admin module | Existing 500 in-page message/reference; permission/elevation 403 guards retain behavior |
| Versioned API | Existing expected status/message/headers; unexpected 500 generic error envelope and X-Request-ID; HEAD is bodyless |
| Online API | Existing online-count shape; distinct bootstrap 503 envelope and Kernel error mapping |
| Legacy version/castlesiege API | Existing success keys and 500 `code`/`error` keys; failure text is now generic and engine Errors also use that envelope |
| Payment adapters | Existing checkout redirects, provider rejection/acknowledgment bodies, retry statuses and Endpoint generic 503 JSON |
| Discord callback | Existing domain notice/303 behavior and generic unexpected-failure notice |

## Record format and privacy boundary

A synthetic backend failure looks like:

```json
{"at":"2026-10-09T12:00:00+00:00","level":"error","request_id":"0123456789abcdef","module":"account.dashboard","operation":"read.history","error_id":"ACCOUNT_SECTION_UNAVAILABLE","exception":"RuntimeException","file":"Dashboard.php","line":47}
```

Diagnostic records retain `at`, `level`, `request_id`, `exception`, source basename and line. They add module, operation and a small stable identifier set: `UNEXPECTED_ERROR`, `PHP_RUNTIME_ERROR`, `APPLICATION_FATAL_ERROR`, `API_REQUEST_FAILED`, `DATABASE_CONNECTION_FAILED`, `DATABASE_QUERY_FAILED`, `TASK_EXECUTION_FAILED`, `ACCOUNT_SECTION_UNAVAILABLE` and selected payment/Discord use-case failures. Severity supports info, warning, error and critical. Expected API HTTP outcomes without a previous technical exception do not create error records. Legacy Handler/Admin bootstrap catches continue to report their caught exceptions while preserving existing user messages.

The context allowlist is request ID, module, operation, reference, validated SQLSTATE, PHP severity, file and line. Exception messages, previous-exception text, SQL/parameters/DSNs, request bodies, credentials, arbitrary fields, absolute paths and trace arguments are excluded. Anonymous exception class names fall back to `Throwable` because their generated names can embed paths. Development traces contain file/line only.

Database records retain their original `at`, `reference`, `operation` (prepare/execute/fetch/connection) and SQLSTATE. `level` and error identifier are added; loaded active context adds request ID, module and `context_operation`. Database references remain independent, so existing user-facing references/log consumers stay compatible while request correlation is available. Standalone dB use never autoloads the backend. Raw public PDO calls still need their owning service to check/throw/report failures; this phase does not change connection sharing, DSNs, bindings, cursors or rollback semantics.

Phase 5A1 adds optional `repository_operation` and `connection` fields to that existing database record. Repository labels are source-defined bounded identifiers scoped on the same dB handle with finally-based restoration; RequestContext is untouched. ConnectionProvider supplies only the effective `MuOnline`/`Me_MuOnline` alias after validating a healthy handle. Invalid values are omitted, and constructor/factory failures remain unlabelled. These fields do not broaden Logger's unrelated context allowlist. History reads use `account.connection-history.read`; credential creation's locked read/insert use `account.credentials.create` on the callback owner. Begin/commit remain outside that repository scope. See [DATABASE_RELIABILITY](DATABASE_RELIABILITY.md) for contracts and remaining work.

Diagnostic writes are best effort and swallow writer/encoding failures. Suppression and a writer guard prevent recursive warning handling. No raw fallback log is attempted. `audit()` retains its trusted actor/target/context payload and throwing failure behavior because module/configuration actions depend on it; audit/operational records are separate from the diagnostic allowlist. Provider audit/review records also retain existing business fields. These private files must not be treated as sanitized export artifacts.

## Limits and verification

[TESTING](../development/TESTING.md) catalogs the reviewed temporary-root, fake PDO/SQLite, subprocess and response fixtures. CLI subprocesses verify real catches, statuses, bodies, notices and termination without HTTP, installed configuration, scheduler or provider activity. CLI cannot verify native outgoing HTTP headers/cookies or Apache behavior; API Response header arrays are covered separately. No live MSSQL/provider or browser request was made.

Legacy modules still contain their own expected Exception/message catches and operational `error_log()` calls. Their explicit log calls retain the existing private PHP-log destination in CMS/payment callback runtimes; native automatic PHP message logging stays disabled while observed. This slice does not infer whether every historic message is safe or silently rewrite domain messages; that remains part of each module's isolation. Standalone helpers that bypass backend bootstrap, such as guild-mark image generation and the static legacy event script, do not install these hooks. CLI tools remain opt-in. Hosts need to suppress display errors before application bootstrap for pre-bootstrap parse/startup failures. A failed log sink intentionally provides no guaranteed diagnostic record.

Rollback is source-only: restore the changed observer/logger/context and adapters together. No schema, player state, provider settings or installed configuration migration is involved. Retain the earlier My Account credit filtering/empty-section behavior when reverting unrelated diagnostics.
