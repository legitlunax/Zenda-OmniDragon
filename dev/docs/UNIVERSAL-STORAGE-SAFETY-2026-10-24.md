# Universal storage safety continuation — October 24, 2026

Workspace: `C:\xampp\htdocs`.

## Delivered

- `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalStorageEngine.php`
  now owns one transaction per insert, remove or move through
  `UniversalMutationGateway::storageTransaction()`. Every storage read and CAS
  involved in that mutation uses the callback's game-session handle. Account and
  destination database tables are qualified on that session.
- Removed presentation-status write authorization, manual begin/commit handling
  and the two-session destination-first commit. Offline account/status/grace and
  discovered activity checks run inside the transaction before container reads.
- Mutations require mapped owner/key/payload roles, verified geometry, exact
  stored payload length, exactly one locked container row and one affected CAS
  row. Password locks are read under lock and included in CAS where mapped.
- Missing/ambiguous evidence, SQL failures, CAS mismatches and caller-owned
  transactions fail closed. Unknown container names and invalid explicit vault
  numbers no longer silently resolve to a different container. Unreviewed numeric
  ownership mappings reject writes.
- Fixed an additional regression found by the new negative tests: occupancy
  anchors contain integer slot indexes, so `empty(0)` incorrectly treated the
  first warehouse item as free. Available-space, auto-placement and explicit
  collision checks now compare against null.
- Kept item codecs, serial-bearing bytes, source serial assertions and existing
  dimension/grid calculations. Same-container moves update once; cross-container
  moves update twice in one transaction. Read-only storage APIs are unchanged
  except rejecting invalid explicit vault/container specifications.
- `UniversalDataAccess` passes the existing mutation policy into its storage
  engine; installed configuration was not changed.

## Regression evidence

`C:\xampp\htdocs\tests\CommerceCore\Unit\UniversalStorageSafetyTest.php`
executes the real engine with a stateful synthetic database double. It checks
cross-database move conservation, source rollback on second-write failure,
destination CAS rollback, account/status/grace/activity rejection, locked unique
reads, ownership, exact lengths, malformed payloads, transaction ownership,
password locks, vault selection, serial assertions and slot-zero collision.

The tests were added before the runtime change; the old engine failed the first
missing-status/locked-read assertion. A later occupied-destination assertion
failed until the slot-zero collision defect was fixed.

`C:\xampp\htdocs\dev\tests\universal-database-core.php` now uses its existing
isolated zero-grace stat fixture for storage column translation and supplies
locked container results. Activity isolation and zero grace are fixture-only,
not a production policy recommendation.

## Remaining boundaries

- No live SQL/GameServer concurrency certification, browser/staging acceptance,
  migrations or private packaging evidence was produced.
- Generic storage hardening does not migrate specialized Market, Workshop,
  reward, payment or guild gateways. Preserve their owned transactions and ledgers.
- Caller-supplied item dimensions/resolvers must come from a trusted catalog;
  emulator-specific page boundaries, inline vault selection, native item writer
  contracts, numeric account adapters and serial allocation remain separately
  reviewed contracts. No automatic universal writer certification is claimed.
- Discovered offline activity is checked; unknown emulator activity remains a
  deployment review gate. Caller transactions on the selected mutation session
  are rejected, not joined or committed.

## Verification

Executed with `C:\xampp\php\php.exe`:

| Command | Result |
| --- | --- |
| `C:\xampp\htdocs\dev\fast.php test UniversalStorageSafety,UniversalSdk,universal-database-core` | PASS: 178 checks across 2 unit suites (66 storage + 112 SDK), plus 115 custom-schema checks |
| `C:\xampp\htdocs\dev\fast.php all` | PASS: 3,125 checks across 46 Commerce Core suites and all selected reviewed offline PHP/Node fixtures, 21.65 seconds |
| `C:\xampp\htdocs\dev\fast.php lint` | PASS: 345 PHP files |
| Direct gateway/storage-test syntax checks | PASS |
| Scoped tracked-file `git diff --check` | PASS |

No installed configuration, live SQL, HTTP endpoints, payment/SMTP providers or
migrations were used. Existing unrelated working-tree changes were preserved.