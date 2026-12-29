# Universal compatibility SDK

Updated October 24, 2026. Workspace: `C:\xampp\htdocs`.

## Supported developer contract

`C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalDataAccessInterface.php`
is the deliberately small SDK boundary implemented by `UniversalDataAccess`:

- `capabilities()` — feature/operation metadata, not deployment certification.
- `getCharacter($account, $name)` — account-scoped normalized character read.
- `getOnlineStatus($account)` — presentation read; never use it to authorize writes.
- `assertAccountOffline($account)` — locked offline preflight in an owned transaction.
- `adjustCurrencyOffline($account, $currency, $delta, $character)` — currency CAS
  with offline authorization and ownership verification inside the write transaction.

`UniversalModuleTrait` delegates its `adjustCurrency()` helper to the safe SDK
method, not the legacy `adjustCurrencyBalance()` method. Modules can inject the
interface with `setUniversalDataAccess()`; otherwise existing backend resolution
is retained. No new framework or Composer dependency is required.

```php
<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\UniversalDataAccessInterface;
use WebEngine\Backend\Database\Universal\UniversalModuleTrait;

final class CharacterCurrencyAdjustment
{
    use UniversalModuleTrait;

    public function __construct(UniversalDataAccessInterface $gateway)
    {
        $this->setUniversalDataAccess($gateway);
    }

    public function adjust(string $account, string $character, int $delta): int
    {
        return $this->adjustCurrency($account, 'character_zen', $delta, $character);
    }
}
```

Authorization to award/debit, CSRF, request identity, pricing, cooldowns and
durable claim/idempotency ledgers remain the calling application's obligations.
`ExampleFutureModule` is an executable SDK example, not a player-accessible daily
reward service. Do not expose it as a recurring reward without a claim ledger.

## Offline and transaction policy

`UniversalMutationGateway` uses one SQL session and the existing `dB::transaction()`
ownership contract. Account/status/activity tables in another configured database
are qualified on that session through `ConnectionProvider::qualifiedTable()`.
All databases must be accessible on the configured SQL Server by that login.
No independent two-connection commit is used. A caller-owned transaction is
rejected rather than committed or rolled back by the SDK.

The SDK requires:

1. Exactly one mapped account identity.
2. Exactly one status row explicitly reporting `0` (or the driver's equivalent).
3. A mapped disconnect timestamp proving the configured grace has elapsed.
4. No active discovered offline attack/store/leveling row or mapped inline flag.

Checks use `UPDLOCK,HOLDLOCK,ROWLOCK`. Missing/ambiguous rows, null or malformed
status, future/unknown disconnect times, SQL errors, and unmapped activity
ownership/flags fail closed. A preflight is not reusable authorization: the SDK
currency method repeats the checks within its mutation transaction.

Default SDK disconnect grace is **5 seconds**. A deployment whose GameServer
does not publish disconnect timestamps must explicitly review and configure:

```json
{
  "universal_database": {
    "sdk_policy": {
      "disconnect_grace_seconds": 0
    }
  }
}
```

Merge this into the existing configuration; do not replace the configuration
file with this fragment. Zero grace removes only the wait/timestamp requirement,
not account, status-row, or activity checks. This work did not change installed
configuration. Rescan metadata before SDK adoption so disconnect and activity
column mappings are present. Old incomplete activity mappings deny SDK writes.

## Currency scope and limits

- Use explicit `character_zen`, not the ambiguous `zen` alias.
- Character currency descriptors must match the mapped character table, name
  key, connection and account owner. Reads for mutation and CAS writes bind both
  character and account, protecting account-local duplicate character names.
- Account currencies require a matching username-based account/cashshop/legacy
  credits domain. Unreviewed GUID/character identities are not guessed.
- Missing/duplicate balance rows, negative results, PHP integer overflow and
  CAS/multi-row mismatches reject and roll back the owned transaction.
- Database column overflow/constraints are additionally enforced by SQL Server;
  the gateway propagates failure and rolls back. Emulator-specific currency caps
  still belong in the application/approved currency contract.
- `warehouse_zen` is intentionally unavailable through this generic SDK method:
  numbered/inline vault ownership needs a dedicated reviewed money contract.

## Evidence and remaining adoption boundaries

`C:\xampp\htdocs\tests\CommerceCore\Unit\UniversalSdkTest.php` executes the real
gateway and reference module with synthetic SQL/transaction doubles, including
mapped character currencies from all eleven schema snapshots. Negative cases
cover account/status ambiguity, grace, activity, ownership, bounds, rollback,
driver failure and nested transaction ownership.

AdminCP reports **mapped**, **blocked**, or **unsupported** based on discovered
prerequisites/operation readiness. It does not claim live module certification;
codec round-trip support alone does not authorize item writes.

The October 24 continuation hardens the concrete `updateCharacterStats()` method:
an explicit owning account and `requireOffline=true` are mandatory. It now uses
the same transaction-bound offline policy, locks exactly one owned character,
and compares previous assigned stat values in the update predicate. Missing,
ambiguous, null, malformed or out-of-range previous values fail closed. Database
column bounds remain SQL-enforced; gameplay caps, pricing and progression rules
remain application responsibilities. This concrete method is not added to the
small injectable SDK interface. Callers relying on implicit ownership or the
offline bypass must migrate; these unsafe modes now throw.

The subsequent storage continuation moves concrete `insertItem()`, `removeItem()`
and `moveItem()` writes into one owned game-session transaction. The same offline
policy is applied before locked unique container reads. Cross-database tables are
qualified on that session; there are no independent destination commits. Container
ownership, exact payload length, mapped password locks, vault numbers and binary
CAS predicates are checked. Slot-zero occupancy is no longer mistaken for empty.
Read-only container APIs retain their existing transaction-free behavior.

Storage writes now reject missing/ambiguous ownership mappings, unreviewed numeric
identities, non-verified geometry, malformed/truncated payloads, invalid explicit
vault numbers and caller-owned transactions. Existing codec restrictions remain;
this does not establish native writer support for opaque vendor layouts. Callers
remain responsible for trusted item dimensions/catalog resolution, serial
allocation, authorization and durable delivery/idempotency ledgers. Inline vault
selection and numeric owner adapters are not inferred by this generic writer.

This does not retrofit every legacy writer. Direct `adjustCurrencyBalance()` and
module-specific gateways still require separate adoption/safety audits. Native
disconnect procedures, unknown emulator activity
tables, numeric account ownership and specialized vault writes are not inferred
by the SDK. Future modules inherit only the operations they actually use and the
schema mappings supported by those operations—not automatic universal coverage.

Live SQL locking/concurrency, GameServer behavior, native item formats/serials,
staging installation and customer packaging remain separate acceptance gates.