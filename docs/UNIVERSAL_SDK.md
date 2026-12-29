# Universal SDK: contract, adoption, and verification

Canonical identity has evolved to **Omniversal SDK**, codename **OmniDragon**.
See `C:\xampp\htdocs\docs\OMNIVERSAL_SDK.md` for the canonical accessor,
single-instance compatibility, and query-free architecture evidence. Existing
Universal contracts and workflow APIs below remain supported; production API/task
delegation now uses `backend()->omniversalSdk()`.

## Scope

### SDK-owned task administration (October 28, 2026)

`CronManager` now delegates task catalog reads, duplicate lookup, registration,
enable/disable (single/all), deletion, interval updates, and last-run resets
(single/all) to the SDK-owned task gateway. It no longer acquires its own
connection, embeds SQL, or submits raw database commands. Existing callers retain
their public manager methods and AdminCP authorization/CSRF boundaries. The
historical public `memuonline` property remains for compatibility but is no longer
used or populated with a connection.

The typed task gateway validates positive IDs/intervals, registration names, and
deployed PHP file containment; registration computes its checksum inside the SDK.
`TaskRepository` owns the fixed SQL with bound values, including SQL Server TEXT
filename comparison via `CAST`. Successful mutations invalidate the same schedule
snapshot used by the runner; rejected mutations propagate without invalidating it.
Legacy interval-choice validation remains in `CronManager`; custom positive
registration intervals retain their earlier compatibility. Registration's duplicate
check is not a new cross-process uniqueness guarantee or migration.

The task gateway remains a trusted internal channel, not an independently
authorized public endpoint. This change does not move task-body SQL or the
legacy filename-based `updateCronLastRun()` helper into the SDK. Other website
commands and trusted PHP direct calls still require migration; site-wide exclusive
control is not yet established. Custom `TaskGatewayInterface` implementations
must implement the new typed administration methods.

`C:\xampp\htdocs\dev\tests\automatic-task-integration.php` now also verifies
connection-free manager construction, failed-write snapshot preservation,
single-task reset, invalid command rejection, and the no-SQL manager boundary.

### SDK-owned automatic scheduling (October 28, 2026)

`backend()->universalSdk()->tasks()` is the typed internal scheduling channel.
The existing `services()->get('tasks')` service delegates to that exact instance,
so existing cache refresh, shutdown maintenance, cron dispatcher, rankings, and
AdminCP manual-run consumers do not create an independent scheduler. The former
`WebEngine\Backend\Tasks\Scheduler` class is a compatibility alias of the
implementation under `Database\Universal\Tasks\Scheduler`.

The SDK-owned `Tasks\TaskRepository` now owns schedule catalog reads, ID lookup,
and completion writes. It retains the configured `ZendaWeb_CRON` table mapping,
website connection, legacy null/false read conventions, and bound task IDs and
timestamps. Table identifiers are validated; the API does not accept SQL.
Connections remain lazy and warm schedule snapshots do not need a database.
The task gateway is an optional sixth constructor factory; custom implementations
of `UniversalSdkInterface` must implement `tasks()`. Missing/invalid factories
throw instead of constructing an independent scheduler.

Runner file locks, current-row rechecks, deployment-file containment, output
suppression, due intervals, forced-run behavior, retry state, dependency refresh,
and request budgets remain in the SDK-owned scheduler. Existing task bodies are
trusted deployed PHP, not caller-supplied handlers. This internal channel is not
a new public HTTP endpoint: manual administration must retain its existing
admin/CSRF authorization. SDK ownership does not make task-body writes atomic
with completion timestamps or replace account/offline transaction checks.

This scheduling migration alone did **not** move task-registration CRUD; that is
covered by the administration continuation above. Task-body SQL and filename-based
legacy completion helpers remain outside the SDK. Nor does this sandbox
trusted PHP that directly constructs services or includes files. Those remain
explicit migration work along with legacy pages, payment callbacks, and installer
flows. The earlier production API dispatch boundary remains unchanged.

Offline verification includes `UniversalTaskGatewayTest`, plus
`C:\xampp\htdocs\dev\tests\automatic-tasks.php`,
`C:\xampp\htdocs\dev\tests\automatic-task-integration.php`, and
`C:\xampp\htdocs\dev\tests\scheduler-tasks.php`. Tests use fixture databases,
temporary task files, and isolated caches only; never installed tasks.

### SDK-owned production API command dispatch (October 28, 2026)

Production `Kernel::handle()` now delegates registered API commands to
`backend()->universalSdk()->commands()->dispatch($request)`. The typed
`CommandGatewayInterface` accepts a request only: consumers cannot submit their
own handler, access policy, SQL, or authorization callback. The deployment router
selects the registered handler and policy; the SDK gateway invokes the existing
`SessionIdentity` guard before that handler. Session identity, owner-only API
administration, administrative elevation/IP binding, and CSRF behavior remain
authoritative. Unknown routes/methods/policies fail closed. Existing explicit
read-only preview CSRF exemptions remain unchanged; this is not a new exemption.

The gateway is lazy, singleton per SDK instance, and needs no database discovery.
Missing or invalid gateway factories throw rather than falling back to direct
dispatch. Existing SDK constructors remain compatible through an optional fifth
factory argument; custom implementations of `UniversalSdkInterface` must now
provide `commands()`. API enablement, installation/maintenance gates, blocked-IP
checks, rate limiting, response formatting, and failure logging remain in Kernel.
Database transaction/account ownership checks remain in the relevant workflows;
passing API authorization never replaces them.

This is an enforced **production API entry-point boundary**, not a PHP sandbox
or complete site-wide command monopoly. The router remains accessible to trusted
deployment registration and isolated tests; trusted PHP can still call it or
domain services directly. Legacy page controllers, AdminCP forms, cron task bodies,
payment callbacks, installer flows, filesystem/config mutations, and residual SQL
have not all been routed through this command gateway. They require explicit
typed migrations and suitable channel-specific authorization before claiming
site-wide enforcement. Do not route payment callbacks through player-session CSRF
or replace webhook signatures with this gateway.

Offline verification: `C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit UniversalCommandGateway`.
The fixture covers lazy typed composition, anonymous/player/nonowner/owner access,
elevation, IP binding, CSRF, privilege-forgery rejection, unknown commands/methods,
guard-before-handler behavior, propagated failures, and production composition.

### Read-only world-data API

`backend()->universalSdk()->worldData()` supplies the typed `WorldDataInterface`:

```php
$world = backend()->universalSdk()->worldData();
$coverage = $world->coverage();
$characters = $world->characters($authenticatedAccount);
$character = $world->character($authenticatedAccount, $characterName);
$master = $world->masterProgression($authenticatedAccount, $characterName);
$gens = $world->gens($authenticatedAccount, $characterName);
$guild = $world->guild($guildName);
$members = $world->guildMembers($guildName);
$vip = $world->vip($authenticatedAccount);
$balances = $world->cashShop($authenticatedAccount);
```

`account($account)` returns only the canonical username, never authentication
credentials. The character projection excludes inventory/skill blobs; existing
account-scoped `gameData()` remains responsible for item containers. CashShop
projects discovered `wcoinc`, `wcoinp`, `goblin`, `ruud`, and `at` roles only.
Each operation has a fixed allowlisted projection; callers cannot supply SQL,
physical identifiers, or arbitrary roles. Mapped schemas and logical connections
are honored. Missing optional fields are omitted, not synthesized as zero.
Numeric values retain transport types to avoid bigint/decimal precision loss;
consumers must not assume every numeric value fits a PHP integer.
Character currency uses the canonical mapper role `zen` (not `money`).

`coverage()` performs no queries and reports per-operation mapping evidence,
canonical fields, and unsupported reasons. It does not certify the live schema,
authorize access, or certify writes. It requires explicit matched discovery
evidence and never uses global constants as a fallback. Disabled feature flags,
missing ownership roles, invalid identifiers, and unresolved required fields
fail closed before a connection is acquired. Unsupported reads throw
`DomainException`; missing records return `null` or an empty list; transport
errors propagate. Single-record APIs reject duplicate identities.

Authorization remains with callers. Master/Gens reads check account ownership
before the progression query, but this is not a transactional authorization lock
and must not authorize a later write. Index-backed Master/Gens progression uses
the matched `character_index` of the account-owned character as an additional
bound filter. The index is internal: it is not added to public character or
progression projections. Both character and progression index mappings must be
matched and valid; ambiguous identity mappings never fall back to names. Stored
IDs must be positive integer values or decimal strings (up to 20 digits), and
are not converted to PHP integers. Mapped progression name and account identity
must also agree with the owned character. Separate logical connections are
supported, but these sequential reads are not a cross-database snapshot or lock.
Gens rank is returned only when
mapped; this API does not guess vendor rank semantics. World-data reads are not
a shared purchase unit of work. They add no migrations or database writes.

Offline regression: `C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit UniversalWorldData`.
The SQLite fixture executes parameterized reads with renamed tables/columns,
schema qualification, account isolation, precision preservation, optional fields,
invalid mappings, typed lazy composition, duplicate identities, indexed
same-name character isolation, bigint IDs, progression ownership mismatches,
authoritative mapper role consistency, separate logical connections, and transport
failure propagation. This does not certify every emulator's live database.

The SDK is implemented under `C:\xampp\htdocs\includes\backend\src\Database\Universal`.
It is not a claim that every module has migrated or that a discovered emulator is
safe for all writes. Schema discovery, runtime capability checks, item-codec
verification, and feature-specific transactional rules remain separate concerns.

## Verified source-level consumers

| Consumer | Integration |
| --- | --- |
| `C:\xampp\htdocs\includes\backend\src\Kernel.php` | Registers the manager and its cached, mapping-backed data-access service. |
| `C:\xampp\htdocs\includes\backend\src\Game\ReadService.php` | Uses the SDK contract for online count and account-scoped character summaries. Registered game routes are `/status` and session-protected `/me/characters`. |
| `C:\xampp\htdocs\includes\backend\src\Modules\StorageModule.php` | Uses the concrete SDK storage engine and adapter-family diagnostics. |
| `C:\xampp\htdocs\includes\backend\src\Game\RankingSchema.php` | Obtains universal mapping metadata; this is not migration of every ranking query to the SDK. |
| `C:\xampp\htdocs\includes\backend\src\Admin\PlayerDirectory.php` | Consults SDK account-GUID capability metadata. |
| `C:\xampp\htdocs\includes\classes\class.characterpanel.php` | Consults capability metadata; existing mutation service remains separate. |
| `C:\xampp\htdocs\includes\backend\src\Modules\ExampleFutureModule.php` | Reference-only trait consumer. Not a registered daily-reward endpoint. |

The discovery/capability pipeline also invokes `CommerceCoreFusion` to describe
Commerce Core compatibility. That does **not** mean Commerce Core transactions
are delegated to `UniversalModuleTrait` or certified merely by discovery.

These findings come from source inspection and offline behavioral tests. They
do not certify installed configuration, a current schema cache, or live traffic.

## Stable module contract

Depend on `UniversalDataAccessInterface`, supplied by the kernel or explicit test
injection. `UniversalModuleTrait` offers optional convenience injection and
feature checks. The contract includes:

- `capabilities()` for feature checks, not write authorization.
- `getOnlineCount()` for aggregate status reads, not mutation authorization.
- `getAccountCharacterSummaries($account)` for sorted `name`, `class`, `level`,
  `resets` rows. Numeric fields are integers; absent/disabled resets become zero.
  No account identifier, inventory, currency balance, or full stat vector is exposed.
- `getCharacter($account, $name)` for the existing detailed character read.
- `assertAccountOffline($account)` for preflight only.
- `adjustCurrencyOffline(...)` for the guarded currency mutation gateway.

The game service preserves existing API errors as HTTP 503 with generic public
messages and retained diagnostic causes. Discovery mappings for its required
columns must be matched; ambiguous/incomplete evidence does not fall back to a
guessed owner column. Runtime-constant compatibility remains available when no
domain discovery mapping is provided. An empty character-summary account is rejected.

SDK writes must recheck ownership and offline evidence inside their transaction.
Do not perform preflight followed by raw SQL. Currency/stat mutations must not be
substituted into existing multi-step purchases or rewards as independently
committed calls: preserve the owning transaction, durable idempotency ledger,
auditing, rollback behavior, and feature-specific business rules first.

## Remaining adoption work

### Commerce infrastructure migration (October 28, 2026)

The SQL transports, mapping validator, schema diagnostics and account, character,
storage, currency, serial and offline-status repositories are now implemented in
`C:\xampp\htdocs\includes\backend\src\Database\Universal\Commerce`.
The former Commerce Core names are compatibility aliases, not second implementations.
SQL contracts are SDK-owned as well; the legacy contracts keep identical type
identity for existing services and injected test transports.

`CommerceGatewayFactory` creates a single mapping-driven `MssqlGateway`; a vendor
name no longer selects a separate SQL implementation. Commerce codecs still use
reviewed format vocabulary and deployment approvals. This migration does not
pretend that codec strategies are discoverable from column dimensions.

When autodraft is active, the SDK exclusively reads its `commerce` extension for
database mappings, currency storage, codec, geometry and approval data. Commerce's
business `enabled` switch remains module-owned. A missing extension blocks commerce
instead of falling back. Conflicting core account/status/character mappings or
logical connections are refused. Legacy credit-configuration lookups cannot
override currency identities resolved from the universal contract.

Owners can use **Import commerce database contract into draft** in AdminCP, or
`POST /api/v1/admin/autodraft/commerce` with `revision`, to stage the existing
commerce contract. Import never activates it or grants approvals. It rejects
conflicts rather than choosing between two competing mappings. The universal
check validates referenced commerce tables/columns and exact native blob sizes;
runtime diagnostics still require unique identities, types, format evidence and
allocator contracts on the exact owning session before writes.

Existing non-autodraft installations temporarily retain legacy configuration
resolution inside the SDK. No installed configuration is rewritten on reads.

**Not yet database-free:** Commerce's catalog/recipe persistence, migrations,
bootstrap settings persistence and SQL embedded in transaction services (including
market, webshop, escrow, ledgers and multi-vault entitlements) still need typed SDK
repositories. SDK infrastructure currently retains dependencies on Commerce
settings validation, domain error types and reviewed codec resources. Therefore
this is an infrastructure ownership and mapping-authority migration, not a fully
independent SDK or completion of all Commerce persistence extraction.

Further extraction must preserve the existing caller-owned single physical
transaction. Do not replace atomic purchases with independently committing SDK
balance/storage calls. Business services must retain price validation, cooldowns,
idempotency decisions and rollback semantics, while repository operations move
behind named contracts. No SQL migrations or live certification were performed.

Offline coverage:
`C:\xampp\htdocs\tests\CommerceCore\Unit\UniversalCommerceGatewayTest.php`
exercises renamed schemas, split logical databases, alias ownership, transaction
participation, inactive import, stale revisions, contradictory mappings, missing
tables, and refusal to use legacy settings under active autodraft.

1. Legacy public-profile and character reads still contain SQL outside this SDK.
   Migrate one response contract at a time with sparse/renamed schema tests.
2. Most existing transactional features use specialized services/adapters rather
   than the module trait. Audit their transaction boundaries before migration.
3. The concrete data-access class exposes more methods than the small interface.
   Promote methods only alongside a real consumer and behavior tests.
4. Inspect cache validity and deployed configuration separately in an explicitly
   authorized staging review. Offline success does not establish runtime usage.

## Offline verification

### Website core API entry point

#### Game data: inventory, warehouse, and item mutations

`backend()->universalSdk()->gameData()` exposes `GameDataInterface`. Modules do
not receive SQL, table mappings, database handles, or binary-offset arithmetic.
Available operations:

| Operation | Purpose |
| --- | --- |
| `inventory($account, $character)` | Read owned character inventory/equipment and decoded items |
| `warehouse($account, $vault = 0)` | Read primary warehouse (0) or positive extended vault |
| `item($account, $container, $slot)` | Read one item anchor |
| `addItem($account, $target, $item, $slot, $dimensions, $resolver)` | Insert an existing reviewed item payload/definition, optionally auto-place with null slot |
| `removeItem($account, $source, $slot, $expectedSerial)` | Delete one matching serial-bearing item anchor and return its exact bytes |
| `moveItem($account, $source, $slot, $target, $targetSlot, $dimensions, $resolver)` | Atomically transfer an item, preserving its bytes |
| `transaction($account, $callback)` | Compose storage operations on one physical session/transaction |

Logical container descriptors are `['type'=>'inventory','character'=>'Hero']`,
`['type'=>'equipment','character'=>'Hero']`, `['type'=>'warehouse']`, or
`['type'=>'ext_warehouse','vault_id'=>1]`. Arbitrary keys/physical identifiers and
account overrides are rejected. All character reads through this API require
the owning account. Explicit ambiguous/incomplete ownership mappings fail closed.

Example: move an existing warehouse item into an owned character inventory.
The callback must resolve dimensions from a trusted item catalog; it must not
guess dimensions when an item definition is unavailable.

```php
use WebEngine\Backend\Database\Universal\GameDataInterface;
use WebEngine\Backend\Database\Universal\GameDataWriterInterface;

function transferWarehouseItem(
    GameDataInterface $game,
    string $authenticatedAccount,
    string $character,
    int $sourceSlot,
    array $dimensions,
    callable $trustedDimensionResolver
): array {
    return $game->transaction(
        $authenticatedAccount,
        static function (GameDataWriterInterface $tx) use (
            $character, $sourceSlot, $dimensions, $trustedDimensionResolver
        ): array {
            return $tx->moveItem(
                ['type'=>'warehouse'],
                $sourceSlot,
                ['type'=>'inventory','character'=>$character],
                null,
                $dimensions,
                $trustedDimensionResolver
            );
        }
    );
}
```

Dimensions use integer `w` and `h`. The dimension resolver receives item
`group`/`index` and returns verified `w`/`h` for existing grid occupants. Placement
rejects unresolved occupancy rather than continuing with unsafe assumptions.
The callback receives a scoped writer, not a database connection. Remove/add
can be composed similarly using removal's `raw_binary`; any failed mutation,
even if caught by the callback, forces rollback. Writers expire at completion.
Independent mutation methods open one guarded transaction; callers must not
nest them inside a separate transaction. Use the supplied scoped writer.

**Safety and remaining limitations:** offline/account checks run in the owning
transaction; locked warehouse, ambiguous ownership, incompatible codecs, unknown
geometry, round-trip loss, CAS conflicts, and placement failures block writes.
The API does not allocate serials, prove uniqueness of caller-supplied items,
provide durable request idempotency, authorize users, or make pricing/reward
decisions. It is not an HTTP endpoint or a whole-warehouse wipe API. No new item
should be minted without a reviewed serial allocator and delivery/idempotency
policy. Existing codec implementations/resources still have Commerce dependencies;
this iteration exposes and composes their reviewed behavior, not profile-free
proof of all game semantics. Commerce workflows using other connection contracts
must not call independently committing storage methods mid-purchase; their full
unit-of-work integration remains pending.

`C:\xampp\htdocs\includes\backend\src\Database\Universal\UniversalSdkInterface.php`
defines the module-facing entry point registered as `universal.sdk` and exposed
by `backend()->universalSdk()`. It is lazy: resolving the SDK itself does not open
a connection. `data()` resolves the same authoritative `universal.db` gateway;
`connectionHistory()` exposes the small `ConnectionHistoryReaderInterface`.
The module trait prefers this entry point while retaining legacy injection.

```php
$sdk = backend()->universalSdk();
$characters = $sdk->data()->getAccountCharacterSummaries($authenticatedAccount);
$history = $sdk->connectionHistory()->getConnectionHistory($authenticatedAccount, 10);
```

These are internal PHP APIs, not newly exposed HTTP routes. Controllers must
derive the account from authenticated identity and enforce their existing access
controls. SDK history returns only canonical `date`, `server`, `ip`, and `state`
fields; it never returns hardware identifiers or raw database rows. Unsupported
optional history returns null; incomplete/ambiguous explicit mappings and query
failures propagate. Ownership is parameterized, limits bounded, mapped logical
connections validated, and omitted optional fields never inherit profile columns.
Runtime constants remain a compatibility path only when no explicit mapping
state is supplied. Account dashboard production wiring uses the SDK reader;
the old SQL-named adapter delegates its historical shape to an SDK legacy reader.

The architectural target is website-wide: SQL, physical mappings, transport,
schema compatibility, and persistence APIs belong in the SDK. Modules,
application services, templates, tasks, and installers consume typed operations;
they do not submit arbitrary SQL to a facade. Business decisions remain outside
the SDK. This entry point does not automatically migrate remaining consumers or
certify write mappings, codecs, or allocators. Existing offline approval and
caller-owned transaction requirements still apply.

### Persistence boundary continuation (October 28, 2026)

The Universal SDK now owns Commerce catalog and recipe persistence, mandatory
audit writes/redaction, SQL helpers/driver diagnostics, Core schema validation,
webshop schema persistence, and the six reviewed Commerce SQL migrations under
`C:\xampp\htdocs\includes\backend\src\Database\Universal\Commerce\`.
Historical persistence and migrator names remain compatibility aliases. The
recipe facade retains gameplay validation/template checks and injects its
validator into SDK persistence; SDK persistence does not import Commerce classes.
Migration bytes/checksums and the established migration application mutex are
unchanged. Migration execution remains explicit, not part of SDK construction.

Commerce bootstrap uses `SettingsRepository`, while `StorageService` uses
`EscrowRepository` for account application locks, reservation insertion,
ownership-scoped locked reads/deletes, and queued warehouse capacity locks.
These operations use the supplied SQL connection and require the caller's
transaction; they do not start or commit an independent transaction. Offline
checks, codec/serial handling, bin-packing, vault checks, and restore decisions
remain in Commerce. Settings audit failure propagates into the caller's rollback.

This is **not yet site-wide SQL isolation**. Run the read-only source inventory:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tools\universal-sql-audit.php
```

It reports SQL-looking PHP string literals and SQL resources outside the SDK,
excluding cache/vendor directories. Use `--strict` for a nonzero exit while
candidates remain. This is a review aid, not a SQL parser: dynamic query fragments,
non-PHP consumers, and compatibility code require additional review.
`UniversalPersistenceBoundaryTest` enforces the migrated bootstrap, storage,
persistence facade, and migrator boundaries and tests caller-session participation.
Remaining candidates include market/webshop workflows,
multi-warehouse persistence, global catalog CRUD, legacy backend services,
installer SQL resources, and a template account read. Their mappings and locking
must be extracted workflow-by-workflow, not bypassed with a public raw-SQL API.
Core auxiliary tables still use their reviewed fixed schema; extraction does not
establish arbitrary renamed-column support. The webshop seed loader still reads
the existing trusted Commerce resource; seed policy separation remains pending.

### Ledger/outbox persistence continuation (October 28, 2026)

`C:\xampp\htdocs\includes\backend\src\Database\Universal\Commerce\Persistence\EconomyRepository.php`
now owns the transaction coordinator's 33 former SQL calls through 30 fixed,
typed operations. The coordinator consumes SDK persistence for replay lookup,
ledger insertion/transitions, frozen delivery enqueueing, recipe reservation
and usage reads, delivery processing, retry/refund persistence, and bounded
administrative history/queue projections. It no longer embeds SQL or invokes
raw fetch/execute operations. There is no public arbitrary-SQL entry point.

All writes and locking reads require the caller's active transaction on the
supplied physical connection. SQL projections, bound parameters, update/range
locks, item hex conversion, timestamps, and retry ordering are retained.
Construction issues no SQL. Metadata lookup accepts only the two economy table
names and binds the configured schema-qualified name. Driver-returned transaction
IDs are normalized at the coordinator's typed repository call sites.

Commerce still owns transaction boundaries, account/offline checks, ownership,
idempotency request comparison, debits, serial allocation, codecs, recipe
evaluation, retry policy, refund eligibility, and mandatory audit coordination.
The repository neither commits independently nor authorizes a mutation. Fixed
auxiliary-table mappings are not a claim of universal renamed-column support.
This continuation does not establish site-wide SQL isolation; remaining consumers
must still be migrated workflow-by-workflow.

Offline verification: `UniversalEconomyPersistenceTest` covers all 23 guarded
operations, caller rollback, lock hints, schema qualification, frozen binary and
payload bindings, reservation ownership/expiration, retry parameters, bounded
projections, and metadata rejection. `UniversalPersistenceBoundaryTest` now also
guards the transaction coordinator against embedded SQL/raw persistence calls.

Run from `C:\xampp\htdocs` using the explicit PHP binary:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit UniversalSdk
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php test universal
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\backend.php
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\kayito-public-reads.php
```

`UniversalSdkReadIntegrationTest` exercises renamed tables/columns using SQLite,
logical connection aliases, account isolation, sparse resets, required mapping
refusals, identifier rejection, production service registration, and failures.
The Kayito fixture additionally exercises real router handling with synthetic
sessions, including the unauthenticated refusal. No installed HTTP or SQL is needed.