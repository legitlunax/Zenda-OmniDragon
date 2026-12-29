# Development guide

The refactoring engagement is [closed at the user's request](../architecture/PHASE_CLOSURE.md). This guide retains development references for separately requested future work; it does not queue deferred phases or authorize installed integration tools. [The closure cleanup inventory](../CLEANUP-2026-10-09.md) records archived runtime fixtures.

This guide applies to incremental refactoring of the existing ZendaMu installation. [Target architecture](../architecture/TARGET_ARCHITECTURE.md) sets the dependency direction; [AGENTS.md](../../AGENTS.md) records the working constraints. The [roadmap](../architecture/REFACTOR_PLAN.md) defines the sequence and review points.

## Start with the actual module

Use [MODULE_MAP](../architecture/MODULE_MAP.md) to locate the entry point, implementation and presentation, then read [DATA_FLOW](../architecture/DATA_FLOW.md) and the relevant feature guide. Existing include scopes, globals, configuration timing and native server mappings are compatibility inputs. Source presence alone does not establish that a deployment feature is enabled.

Before an extraction, identify its incoming request/view contract, account/character ownership rules, response/redirect behavior, SQL result semantics and transaction connection. Preserve current behavior in synthetic checks, then move one responsibility at a time. Retain current controller paths as adapters and compose dependencies in the existing Kernel/Container rather than adding a second service locator.

My Account is the first read-only contract pilot. Its default-template baseline includes matching account ID and username, filtering private fields, optional unavailable states, configured-credit-only balances and hiding the entire balances section when the wallet is empty. Display flags govern presentation; they do not change currency fulfillment or reward destinations. [ACCOUNT_DASHBOARD](../architecture/ACCOUNT_DASHBOARD.md) documents the request/view contract and backup-template divergence; [TARGET_ARCHITECTURE](../architecture/TARGET_ARCHITECTURE.md#my-account-read-only-pilot) identifies the narrow account/credit/history interfaces and compatible adapters.

[DIAGNOSTICS](../architecture/DIAGNOSTICS.md) defines trusted request context, sanitized Logger fields, PHP hooks and protocol-specific catches. Use `ErrorHandler::report()` at a known failure boundary and scoped validated module/operation labels around work; never add raw exception messages or request/SQL data to diagnostic context. CLI tools explicitly opt in against the appropriate root. [Troubleshooting](../troubleshooting/DIAGNOSTICS.md) explains reference correlation and mode configuration.

[PUBLIC_READ_MODELS](../architecture/PUBLIC_READ_MODELS.md) defines the next migrated view inputs: shell count/homepage flag, default ticker leaders and default homepage event snapshot. Standard ranking adapters prepare configuration-dependent presentation values before calling the renderer. Direct view fixtures must supply prepared data; installed ranking constructors/cache readers still require isolation. The dedicated public HTTP fixture replaces services and scheduler work and runs separately from the offline plan.

## Safe verification

From `C:\xampp\htdocs`:

```powershell
& 'C:/xampp/php/php.exe' dev/run.php --offline
```

Use [TESTING](TESTING.md) for the exact suite classification, available options and integration prerequisites. Use an explicit PHP path because PHP was not available on PATH during discovery. Inspect and run relevant individual fixtures for focused work, and run PHP `-l` on changed PHP files. Browser interaction fixtures and Node syntax checks are separate evidence from live page behavior.

The reviewed offline mode avoids installed configuration validation, live HTTP, operational scheduler work, SQL integration and provider calls. The default runner and `--unit-only` retain their existing broader semantics. A new fixture belongs in the offline set only after its inputs, bootstrap, generated files and network/database effects have been reviewed.

No normal localhost request is automatically isolated: cache readers can invoke producers, normal successful HTML requests can run due tasks, and some read paths contain constructor DDL. Use a separate fixture bootstrap/installation for HTTP checks. MSSQL integration requires designated non-production credentials and data, with no real player accounts; its cleanup and transaction behavior must be reviewed before execution. Maintenance tools and schema installers are not regression tests.

## Compatibility and scope

- Keep PHP 7.4 syntax, the deployed MSSQL driver and Windows locking/path/replacement behavior. [DEPENDENCIES](../architecture/DEPENDENCIES.md) distinguishes inspected CLI facts from unverified deployment settings.
- Keep existing table mappings, stored procedures and SQL return contracts during extraction. Repositories must respect transaction ownership; adapters do not justify a global shared-connection change.
- Preserve templates, UI text, browser contracts and public routes. Keep request security in the established controller/security paths and repeat ownership/eligibility enforcement where a use case needs it.
- Never change balances, gameplay, VIP or payment semantics as an incidental cleanup. Mutation migrations need failure, retry and rollback coverage beyond a read-only pilot.
- No framework/dependency installation or schema change belongs to this phase. Schema changes and new frameworks need explicit approval; publishing/remote changes also need explicit instruction.

## Records and review

Record the files and responsibilities changed, exact checks executed, observed results and material limits. Update architecture documents to distinguish current implementation from future design. Do not present an unexecuted integration test, live feature or static analyzer as passing.

Review each major phase's results before starting the next. Existing [dev/README.md](../../README.md) remains the detailed feature-fixture and tool inventory; this guide and TESTING define the offline boundary used by this refactoring. Root [README](../../README.md#publication-status) explains why this deployment tree is not yet a publishable repository.
