# Universal mutation adoption continuation — October 24, 2026

Workspace: `C:\xampp\htdocs`. This is a scoped continuation, not platform-wide
deployment certification.

## Completed: concrete stat writer

- `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDataAccess.php`
  now rejects absent account ownership and `requireOffline=false`, preserving
  the supported-field and feature-capability checks.
- `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalMutationGateway.php`
  performs stat assignments in an owned transaction on the character connection.
  Account, status, grace and discovered activity checks run on that same session
  using qualified tables. The character read locks exactly one row by name and
  account; assignments compare the previous values and require one affected row.
- Null/malformed/negative/overflowed previous values reject. SQL errors and CAS
  mismatches roll back. Caller transactions are rejected without taking ownership.
- The small injectable SDK interface is unchanged. The concrete stat method's
  previously optional owner/offline bypass is intentionally no longer supported.
- Negative regression tests were added before the runtime change; the first run
  failed at the explicit-owner requirement. The custom-schema offline fixture now
  exercises qualified ownership/CAS SQL with an explicit fixture-only zero-grace
  policy. Its isolated activity list is not deployment evidence.

## Caller inventory and module audit starting points

PHP searches of `C:\xampp\htdocs\includes`, `C:\xampp\htdocs\modules`, and
`C:\xampp\htdocs\admincp` found no production call sites for legacy
`adjustCurrencyBalance()` or `updateCharacterStats()` outside their declarations
and the new gateway delegation. This is static inventory, not proof against
dynamic/plugin callers. Generic storage wrappers remain in `UniversalDataAccess`.

| Area | Observed boundary / next audit |
| --- | --- |
| Rankings | `modules\newrankings.php` resolves `rankings.reader`; read-path compatibility, not SDK mutation adoption. |
| VIP Store | `modules\usercp\vipshop.php` resolves `commerce.api->store()`; payment fulfillment and idempotency must stay in the specialized store contract. |
| Item Market | `MarketApplication` has preflight assertions; audit transaction-level domain/gateway verification separately. |
| Workshop | Existing specialized application and warehouse/material gateways remain untouched; audit transaction-level safeguards and profile contracts. |
| Community Rewards | VoteShop uses website transactions; reward/VIP/credit delivery must be traced individually, not replaced with an owned SDK transaction. Social/Discord/event paths remain to review. |
| Support Tickets | Not certified by this pass; distinguish website-only persistence from account/game mutations. |
| Guilds | Legacy guild writes own PDO transactions; ownership/offline, schema and concurrency audit remains. |
| Character Market | Market and ServiceRepository use owned transactions, locked account/character reads and explicit offline checks. ServiceRepository checks named offline tables, not the SDK's full discovered activity/grace policy; parity is not claimed. |
| Lottery | Service repository transaction plus configured reward gateway; preserve atomic ticket/reward ledger and inspect same-session delivery. |
| Gift Codes | Redemption uses a character repository transaction; preserve claim/idempotency semantics and inspect configured reward delivery. |

These are audit entry points, not completed safety reviews of the ten modules.

## Specialized reward continuation: locked VIP reads

Reviewed the shared Lottery/Castle Siege configured reward gateway and Gift Code
VIP delivery. Their existing caller-owned claim/redemption transactions remain
in place; no SDK-owned transaction was substituted.

`C:\xampp\htdocs\includes\backend\src\Commerce\ConfiguredRewardGateway.php`
previously returned null on every VIP query exception, including locked delivery
reads. That conflated an unreadable existing tier with a missing row and could
bypass the pre-delivery downgrade check. Locked reads now propagate the original
failure so the caller can roll back. Unlocked optional display reads retain their
existing fallback. Successful empty reads and duplicate-ownership rejection are
unchanged. Gift Codes already reject VIP query failures in their separate path;
this is not certification of all Gift Code mutation behavior.

Regression evidence:
`C:\xampp\htdocs\tests\CommerceCore\Unit\ConfiguredRewardSafetyTest.php`
first failed against the existing locked-read exception fallback, then passed
16 checks across both concrete reward subclasses after the fix. These directly
exercise the shared read contract with synthetic database results, not complete
claim transactions or live SQL concurrency.

Observed continuation verification (October 24, 2026):

| Check | Result |
| --- | --- |
| Targeted ConfiguredRewardSafety/Lottery/Gift fixtures | PASS: 6 selected suites, including 16 new unit checks |
| Direct offline Castle Siege configured reward fixture | PASS: 54 checks |
| Full `C:\xampp\htdocs\dev\fast.php all` | PASS: 3,141 checks across 47 Commerce Core suites and all selected reviewed offline PHP/Node fixtures, 20.82 seconds |
| `C:\xampp\htdocs\dev\fast.php lint` | PASS: 346 PHP files |
| Direct syntax and scoped whitespace/conflict scans, including new files | PASS |

No live SQL, installed HTTP endpoints, migrations or external providers were used.
Unrelated local changes were preserved. The shared gateway was already untracked
in this working tree; include it and the new regression suite in eventual packaging.

Remaining: ServiceRepository offline-policy parity (grace and discovered activity),
VIP numeric identity fallback, Lottery expiry/type verification, and end-to-end
claim rollback fault injection. None is certified by this narrow fix.

## Storage defects identified in the stat pass (resolved by the later storage pass)

`C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalStorageEngine.php`:

- `assertContainerWritable()` and `reverifyOfflineWithinTransaction()` use
  presentation online status, not the fail-closed locked SDK verifier.
- Cross-connection `moveItem()` opens two sessions and commits destination before
  source. Rollback cannot undo an already committed destination. Refactor to a
  single qualified-table transaction before claiming atomic cross-database moves.
- Review caller transaction ownership and warehouse password/owner predicates in
  that refactor. Preserve item bytes, serials, codec restrictions and 2D placement.

Legacy direct currency adjustment remains outside the safe SDK contract. Do not
blindly substitute SDK-owned transactions into caller-owned reward workflows.

The two storage transaction/status defects above are now resolved in the generic
engine. See
`C:\xampp\htdocs\dev\docs\UNIVERSAL-STORAGE-SAFETY-2026-10-24.md`
for implementation, evidence and remaining scope boundaries. The module-specific
audit table above remains incomplete.

## Verification and deployment gates

Observed verification using `C:\xampp\php\php.exe`:

| Command | Result |
| --- | --- |
| `C:\xampp\htdocs\dev\fast.php test UniversalSdk` | PASS: 112 checks (31 added to the prior 81-check SDK suite) |
| `C:\xampp\htdocs\dev\fast.php test UniversalSdk,universal-database-core` | PASS before the final six negative checks: 106 SDK checks plus 115 custom-schema checks; final full gate includes those six additional checks |
| `C:\xampp\htdocs\dev\fast.php all` | PASS: 3,059 checks across 45 Commerce Core suites and all selected reviewed offline PHP/Node checks, 21.84 seconds |
| `C:\xampp\htdocs\dev\fast.php lint` | PASS: 343 PHP files |
| Direct syntax checks on gateway and SDK test | PASS |
| Scoped tracked-file `git diff --check` | PASS |

No live database, HTTP endpoint, provider, migration or installed configuration
was used. Existing unrelated working-tree changes were preserved.

Remaining gates: live SQL/GameServer locking and concurrency, deployment-specific
activity mappings/caps, staging install/upgrade/recovery, browser acceptance and
private packaging/licensing evidence.