# Tracing application failures

Use the reference/request ID from an existing safe error response to locate its private JSON-lines record. [Diagnostic architecture](../architecture/DIAGNOSTICS.md) defines fields and adapter behavior. Never paste full operational logs, private configuration or player/payment data into a public report.

Backend diagnostics use `includes/logs/backend.jsonl`. Database failures retain `includes/logs/database_errors.log`: match the existing database `reference`, then use `request_id` to correlate with backend records. `operation` is the PDO failure stage; `context_operation` names the trusted request operation. Missing context can indicate standalone dB use. A missing backend row can indicate a failure before hooks were installed or a rejected log write; logging deliberately never masks the original error.

Database records may also include `repository_operation` for a scoped source-defined use case and `connection` for the effective `MuOnline`/`Me_MuOnline` alias. These complement the PDO stage and request operation. Missing fields can indicate an unscoped/direct/raw-PDO call or constructor/factory failure; do not infer an unknown connection or outcome. [Database reliability guidance](../architecture/DATABASE_RELIABILITY.md) explains selected Account scopes and pending SQL Server verification.

For an isolated reproduction, use synthetic accounts/connections and an owned temporary application root. Run the reviewed [offline checks](../development/TESTING.md). Never request an ordinary installed localhost page merely to test a failure: successful pages may run scheduled maintenance, and some readers perform constructor schema work.

`diagnostics.mode = development` adds bounded file/line traces to private logs. It does not reveal raw messages, bindings, arguments or browser output. Restore production mode after an isolated investigation. The legacy browser error-reporting switch no longer controls this policy; pre-bootstrap PHP failures still require host configuration.

Fatal shutdown records observe failures without appending a new response body. Payment retries/acknowledgments keep their existing contracts; do not replay a real callback or award to verify logging. Use provider fixtures or an explicitly designated sandbox/non-production environment for integration work.
