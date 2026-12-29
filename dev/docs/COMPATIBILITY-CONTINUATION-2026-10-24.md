# Cross-cutting compatibility continuation — 2026-10-24

## Scope

Continues the all-around improvement and compatibility work recorded in
`C:\xampp\htdocs\dev\docs\COMMERCE-CORE-EVOLUTION-BASELINE-2026-10-22.md`.
This pass fixes universal schema lifecycle handling; it is not a declaration
that commercial deployment acceptance is complete.

## Changes

Updated `C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDatabaseManager.php`:

- Cache reuse now compares effective mapping overrides as well as the catalog
  fingerprint. Saving, changing, or removing an override no longer silently
  reuses the previous mapping when SQL metadata is unchanged.
- Override key ordering does not cause unnecessary rebuilds. Identical explicit
  overrides can reuse the cache; explicit nonempty overrides still take
  precedence over saved configuration.
- A persisted rescan that cannot produce a ready mapping invalidates the old
  disk/in-memory cache and replaces the manager's runtime data-access instance
  and active capabilities with the newly inspected state.
- Read-only inspection remains non-mutating. Restoring required schema permits
  a subsequent synchronization to rebuild a ready cache.

Added `C:\xampp\htdocs\tests\CommerceCore\Unit\UniversalSchemaLifecycleTest.php`
with 23 synthetic checks covering these transitions, including a new manager
reading persisted cache. The override regression failed before the runtime fix.
The fixture owns its temporary configuration/cache and restores the previous
active capability registry during cleanup.

## Verification

Executed from `C:\xampp\htdocs` using `C:\xampp\php\php.exe`:

| Command | Result |
| --- | --- |
| `dev/fast.php test UniversalSchemaLifecycle,UniversalCompatibility,CrossDatabase,universal-database-core` | PASS: 222 checks across 3 unit suites plus 115 universal database fixture checks |
| `tests/CommerceCore/run.php --filter=UniversalSchemaLifecycle --keep-going` | PASS: 23 checks |
| `dev/fast.php all` | PASS: 2,911 checks across 44 unit suites and all selected reviewed offline PHP/Node fixtures; 20.04 seconds |
| `dev/fast.php lint` | PASS: 339 PHP files |
| Direct `php -l` on both changed/new PHP files | PASS |
| Scoped `git diff --check` on the manager | PASS |

No installed configuration, live SQL database, HTTP endpoint, provider, signing
toolchain, or migration was invoked. Existing unrelated local changes were
preserved. Database-family matrix results are offline metadata/fixture evidence,
not live transaction certification.

## Remaining commercial acceptance boundaries

- Staging installation, upgrade, recovery, SQL transport settings, and actual
  GameServer/SQL concurrency behavior still need deployment-specific evidence.
- Customer packaging/licensing needs the private owner toolchain; it is not
  covered by the standard offline baseline.
- Real-browser mobile, keyboard, palette, uploads, and translation acceptance
  remain separate from fake-DOM tests.
- This pass discards a manager's stale data-access reference but cannot revoke
  references already retained by another consumer or redefine PHP constants
  already exported in a running request. Rescans belong in an administrative
  workflow followed by a fresh request, not concurrent game-data mutation.