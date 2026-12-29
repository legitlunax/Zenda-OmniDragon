# Database reliability boundaries

Reviewed 2026-10-09. Phase 5A1 adds scoped repository-operation metadata and effective logical connection labels to the existing database failure records. It does not change SQL, values, drivers, connections, result contracts or transaction ownership. This is one offline-verifiable diagnostic improvement; Phase 5 remains incomplete. [The roadmap](REFACTOR_PLAN.md) records executed results, and [testing guidance](../development/TESTING.md) defines the reviewed offline boundary.

The staged [Character wallet adapter](../../includes/backend/src/Character/LegacyWalletRepository.php) remains unwired under the user's offline preparation choice. This slice does not authorize its activation, gameplay changes, schema changes, installed maintenance or live SQL/provider tests. Read [the character contract](CHARACTER_DEPENDENCIES.md), [target architecture](TARGET_ARCHITECTURE.md) and [request diagnostics](DIAGNOSTICS.md) alongside this document.

## Implemented diagnostic scope

[dB](../../includes/classes/class.database.php) now exposes `withOperation($operation, callable $work)`. It stores a validated operation label on that exact facade instance, invokes the callback with the same instance, returns the callback's existing result and restores the previous label in `finally`. Nested scopes restore their outer label; different handles keep independent labels. A Throwable is not translated or replaced by the scope.

Labels use a bounded ASCII identifier: an initial letter, followed by letters, digits, underscore, period or hyphen, at most eighty characters total. Invalid input omits the scoped label rather than introducing a new query failure. Repository call sites supply source-defined constants. Grammar validation does not make a username or another private value safe metadata: never construct labels from request values, SQL, parameters, database names or account/character identifiers.

The scope does not start, modify or clear [RequestContext](../../includes/backend/src/Support/RequestContext.php). Database failure records continue to observe the current request/module context when that class is already loaded. Standalone facade use still does not autoload or bootstrap the backend, fabricate a request ID, or install global handlers. The new metadata describes the facade operation; it is not a response boundary, transaction wrapper or successful-operation audit.

[ConnectionProvider](../../includes/backend/src/Database/ConnectionProvider.php) attaches a safe alias with `setDiagnosticConnection()` after obtaining a healthy dB handle. Only `MuOnline` and `Me_MuOnline` are accepted. The provider uses its effective logical destination: requesting Me_MuOnline with the second database option disabled yields `MuOnline`. No host, database name, username, password, DSN or connection-key hash is logged. Existing factory arguments, connection selection, default non-sharing and optional shared-handle lifetime remain unchanged.

The provider cannot label a constructor's connection failure retrospectively: a dead handle is rejected before alias assignment. A direct dB instance has no alias unless a trusted caller explicitly supplies one. These absent fields are expected and must not be treated as a fabricated connection identity.

## Failure record compatibility

| Field | Meaning and existing compatibility |
| --- | --- |
| `at`, `level`, `reference`, `sqlstate`, `error_id` | Existing timestamp, severity, independent database reference, validated SQLSTATE and connection/query error identifier |
| `operation` | Existing PDO failure stage: connection, prepare, execute or fetch. It is not replaced with a repository name. |
| `request_id`, `module`, `context_operation` | Existing optional active request context, retaining its ID and entry/controller operation label |
| `repository_operation` | Optional validated label from this dB instance's active `withOperation()` scope |
| `connection` | Optional effective logical alias assigned by a trusted caller/provider |

Generic database error text and its reference remain unchanged. Diagnostic writes stay suppressed and best effort; a failed sink or encoding/write exception must not replace query results, prevent rollback or recursively report another failure. Raw driver messages, exception text, SQL, bindings, request bodies, DSNs, credentials, user identifiers and absolute paths remain excluded. The additive fields belong to the database's existing failure record; they do not broaden unrelated audit/provider records or introduce a second logger.

This allowlist does not sanitize historic business/operational logs. For example, Shop's existing `refund_failed` log still receives the caught exception's message, and VoteShop's existing operational log includes its business text. Those private outputs remain unchanged and must not be treated as sanitized diagnostic exports. Their contents were not read for this review.

## Focused repository wiring

The [connection-history repository](../../includes/backend/src/Account/SqlConnectionHistoryReadRepository.php) retains its mapping-presence guard and lazy database factory. Only the existing bounded history query is scoped as `account.connection-history.read` after the factory returns. Missing mapping still returns null before construction; factory timing and exceptions remain outside the scope. A non-dB compatibility object follows its original query path without requiring the new facade method. The query, ordering, bindings and legacy false/null result remain identical.

The [account workflow repository](../../includes/backend/src/Account/LegacyWorkflowRepository.php) scopes credential creation's existing locked absence read and insert together as `account.credentials.create` on the transaction callback's supplied owner. Codec/query preparation remains before the transaction. The callback handle remains the only persistence owner, even when a synthetic/custom transaction supplies a distinct object. Non-dB compatibility owners retain their original calls. Duplicate-account and false-insert reasons still become the existing CredentialCreationException values; all other database/transaction exceptions retain their existing identity.

No global factory scope is introduced, and the entire workflow group is not assigned one long-lived database label. Other workflow delegation, pending requests, optional suppressed Season 1 writes, password/email changes, mail, localization and response mapping retain their separate implementations and timing. The scope does not create a transaction or include unrelated services merely to obtain metadata.

## Preserved facade contracts

| Existing entry | Result/failure contract |
| --- | --- |
| `query()` | True on successful execution, false on facade failure; successful execution closes the cursor. No affected-row requirement is added. |
| `query_fetch()` | Row array, null for an empty successful read, false for a facade failure |
| `query_fetch_single()` | One row or null; its legacy failure-to-null behavior remains distinct from the strict helper |
| `fetchAllOrFail()` | Row array, including an empty array; RuntimeException on a facade read failure |
| `fetchOneOrFail()` | One row or null for successful absence; RuntimeException on a facade read failure |
| `executeOrFail()` | Driver row count, including zero; RuntimeException on statement failure. The operation decides whether a count is acceptable. |
| `transaction()` | Uses one owning handle, rejects nesting/an already-active transaction, preserves callback return, rejects ignored failed facade operations, and rolls back when active on Throwable |
| Public `$db->db` | Existing raw PDO remains available. Raw errors do not automatically mark the facade transaction as failed or produce facade records. Their owning service must check/throw/report them. |

Existing parameter normalization, SQL preparation, error/ok/dead fields, silent PDO error mode, associative fetch mode and statement cleanup paths remain unchanged. Single-row reads continue to fetch one row rather than materializing the full result set. Existing finally-based fetch/strict-write cleanup and prepare/execute failure handling are retained; this slice does not claim new cleanup for every engine Error or driver edge case.

The ODBC, SQLSRV and DBLIB DSN branches remain unchanged, including the existing ODBC format and separately supplied credentials. No new timeout, retry, SQL session setting, PDO attribute, shared-connection default, stored procedure, binding conversion or table mapping is introduced. [Dependencies](DEPENDENCIES.md) describes why changing these globally could affect existing raw transactions and legacy reconnect/cursor behavior.

## Offline evidence and remaining SQL matrix

Meaningful offline fixtures can compare legacy/strict results, nested and two-handle scope restoration, Throwable identity, exact SQL/bindings, cursor counts, same transaction owner, false-return rollback, invalid-label omission, standalone no-autoload behavior, failed log sinks and private-value exclusion. Synthetic provider configuration can verify effective same/two-database aliasing without constructing an installed connection. Existing workflow/history fixtures must also preserve lazy construction, original return values and callback-owner behavior.

Additional standalone fake-PDO transaction characterization targets begin/commit/rollback failures, refusal of an externally owned transaction, ignored facade-failure poisoning, raw-PDO bypass and closeCursor failure masking. These fixtures record the existing control flow rather than fixing it: begin occurs before the transaction catch, rollback can replace the preceding Throwable if rollback itself throws, cursor-close failure can replace an earlier outcome, and ignored raw-PDO failures do not set the facade's failure flag. Executed results and reviewed runner inclusion belong in the roadmap/testing record; this characterization introduces no automatic retries or new error/rollback policy.

The standalone [transaction-failure fixture](../../dev/tests/database-transaction-failures.php) directly includes the facade and rejects backend autoload, using constructor-free fake PDO/statement objects and an owned temporary log. It also characterizes ignored row-count errors, false cursor-close returns, cleanup masking and private failure-flag lifetime. The separate [operation-context fixture](../../dev/tests/database-operation-context.php) uses fake PDO, in-memory SQLite and temporary synthetic provider configuration for scoped metadata and repository behavior.

Fake PDO and SQLite establish these source contracts, not the actual MSSQL driver or server behavior. The following matrix remains future integration work. Every test requires reviewed source, explicit non-production server/credential inputs and owned fixture resources; installed settings or real accounts are not acceptable substitutes.

| Integration concern | Required evidence before changing behavior |
| --- | --- |
| Actual Windows/XAMPP driver | Verify installed target PDO/ODBC driver version and execution behavior against explicit non-production inputs; do not silently substitute a different driver. |
| Connection/query timeout | Establish which driver options are supported, where they take effect, error/SQLSTATE results, cursor behavior and rollback after a timeout. Current source defines no uniform timeout policy. |
| Prepare/bind/fetch/write failures | Exercise false results and exceptions on real statements, Unicode/string/bigint inputs, successful absence and meaningful affected-row cases while retaining each legacy/strict contract. |
| Cursor and subsequent commands | Verify one-row/full-row reads, failure cleanup and subsequent statement/transaction reuse with the target driver and stored procedures. |
| Begin/commit/rollback ownership | Test already-active transactions, begin/commit failures, ignored facade errors and raw PDO errors without changing ownership or swallowing the original failure. |
| Trigger rollback / server transaction state | Characterize PDO `inTransaction()` versus `@@TRANCOUNT`/`XACT_STATE()` after trigger rollback or an uncommittable transaction; preserve existing service-specific persisted-state checks. |
| Same/split database atomicity | Verify qualified account/wallet SQL, permissions, one operation handle and rollback across the explicit disposable databases. A second connection is not an atomic substitute. |
| Locks/concurrency/replay | Verify `UPDLOCK,HOLDLOCK`, ownership checks, absence locking, duplicate/concurrent commands and ledger behavior; avoid new retries without an idempotency contract. |
| Rename and foreign keys | Verify parent-first rename, cascades, reserved references and original-name wallet timing before wiring the staged Character adapter. |
| Payment/reward persistence | Verify saved destinations, duplicate/reversed events, partial failures, acknowledgments/retries and delivery/review state on the operation's owning connection. |

The existing SQL suites can connect through installed deployment configuration and create/drop databases or temporary tables. A disposable table/database name alone does not establish a non-production environment. Their exclusion and prerequisite remain recorded in [TESTING](../development/TESTING.md).

## Concrete Phase 5B and 5C risks

These are source findings and future work, not claims that the installed routes are active or that this diagnostic slice repairs their behavior.

| Boundary | Existing behavior and reason for a separate slice |
| --- | --- |
| [Legacy Zen deduction](../../includes/classes/class.character.php) | `DeductZEN()` performs validation, separate CharacterExists/CharacterData reads and a balance check, followed by unconditional subtraction by name. No atomic funds condition, account predicate or transaction is added by this helper. Concurrent checks/changes and partial command failures require their own characterized correction; the current true/null and capability behavior remains unchanged. |
| [Buy Zen](../../modules/usercp/buyzen.php) | Configured credit subtraction completes before a separate MuOnline Zen update. A trailing semicolon ignores the update's false result and success still renders. Preserving exchange/amount/ownership/online policies while making debit and reward atomic requires characterized command behavior and designated SQL failure evidence. |
| [Character market](../../includes/classes/class.charmarket.php) and [buy controller](../../modules/usercp/buychar.php) | Transfer consumes posted price, uses concatenated SQL, checks buyer online status, then performs separate slot/owner/balance/listing writes without a surrounding locked transaction. Several UPDATE calls use unchecked `query_fetch()` results. Slot helpers cover only five slots, and mail follows the writes. Price/identity/slot/offline/replay and partial-failure policies need their own reviewed boundary. |
| [Sell-character controller](../../modules/usercp/sellchar.php) | Calls `Character::MarketCharFuntion()`, absent from the current Character class. Existing activation/reachability and any external compatibility layer are unverified; a reliability change must not assume this is a functioning command path. |
| [NewRankings constructor](../../includes/classes/class.newrankings.php) | Opens both named connections and executes an unchecked IF-NOT-EXISTS/CREATE-TABLE statement on Me_MuOnline. Public ranking/profile/ticker, scheduler and admin construction can reach it. Moving this DDL changes installation and privilege requirements; merely improving labels does not authorize relocation, schema changes or automatic maintenance. |
| [Commerce currencies](../../includes/backend/src/Commerce/CreditCurrencies.php) | Owns a transaction only when the supplied PDO has none, uses qualified tables, validates recipient/destination/bounds, checks server transaction state and writes credit history. These rules remain distinct from the staged Character wallet. Consolidation must preserve its owner and saved delivery definitions. |
| [Social-sharing rewards](../../includes/backend/src/SocialSharing/Rewards.php) | [Kernel](../../includes/backend/src/Kernel.php) supplies the same account connection to Rewards and CreditCurrencies. Claims retain canonical account locking, the stable points-row/missing-range lock even with another selected wallet, the clock sampled after that lock, per-account/per-platform 86,400-second cooldown, selected-wallet award and saved currency/history data in one transaction. Changing wallet/campaign/amount must not reset cooldown or award again. Explicit injected dependencies remain the constructor caller's responsibility; this review does not certify SQL lock behavior. |
| [VoteShop](../../includes/classes/class.voteshop.php) | Voting locks the account and stable points row, checks site cooldown, updates the selected wallet and saves vote history on the same owner. Redemption reuses that handle for VIPShop delivery, wallet debit and history. `currencyName()` falls back to the original reference on a title-resolution Throwable; `pointsName()` and configured balance reads do not share that catch. `userPoints()` returns zero for a missing/falsy user ID or absent wallet row; legacy points also clamp the int-cast value to zero, whereas configured malformed/ambiguous balances and database failures propagate. Preserve these label/absence/error distinctions and the existing click-award policy. |
| [Shop delivery/reversal](../../includes/payments/Shop.php) | Order locks, gateway transaction uniqueness, delivered-state checks, saved product/currency destinations, persisted-state confirmation, VIP rules and refund-review policy govern acknowledgment and retry. Existing raw transaction boundaries must remain aligned with currency/VIP writes. |
| [Xsolla lifecycle](../../includes/backend/src/Payments/Xsolla/Service.php) | Maintains its independent evidence/order ledger, transaction session options, verified payment/items pairing, fulfillment and reversal/review policy. Do not merge it into another gateway lifecycle or modify provider signature/status/body contracts during persistence extraction. |

Phase 5A1 supplies better attribution for selected facade failures while leaving these implementations in place. Further cursor/timeout/transaction work, risky command fixes, DDL relocation and commerce repository extraction require separate reviewed scopes and the relevant integration evidence. Whole-Phase-5 completion must not be inferred from a passing offline aggregate.

Rollback for this additive slice removes the selected operation wrappers, restores provider/facade diagnostic additions and their reviewed fixture/catalog changes together. No schema, private configuration, data, balance, gameplay or provider migration is involved. Retain earlier My Account currency filtering and empty-section behavior, and keep the Character wallet unwired.
