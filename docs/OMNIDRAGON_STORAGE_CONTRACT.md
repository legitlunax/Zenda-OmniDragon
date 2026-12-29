# Draft storage declaration v1 - the reviewed warehouse containers

2026-10-29. Implemented as an optional, versioned draft contract section,
not as a rival registry. Owner:
`C:\xampp\htdocs\includes\backend\src\Game\AutoDraftRuntime.php`,
`AutoDraftRuntime::storageContract()`, published as `WEBENGINE_GAME_STORAGE`
and read only by `Game\PublishedAuthority::storage()`.

## Why the declaration exists

The shared role vocabulary names the character container, because the
character table has a runtime constant (`_TBL_CHR_`). The account warehouse and
the extended warehouse have no runtime constant in any profile, so the draft
could not name them at all - not even wrongly. Their table and their columns
were reachable only through the discovery inference, so an activated draft
was ignored by the path that moves the items and the money.

The declaration gives the draft that vocabulary without changing the shared
one: the role names are the discovery's roles, and the catalog keys are the
draft's own. Adding runtime constants for the warehouses would have changed
the legacy constants and the schema fingerprint, so it was not done.

## Exact input and output

The section is optional. When it is absent every legacy behavior stays
exactly as it was. When it is present it must validate; a malformed or
incomplete declaration rejects the draft.

```php
'storage' => [
    'version' => 1,
    'containers' => [
        'warehouse' => [
            'table' => '_TBL_WH_',
            'account_id' => '_CLMN_WH_ACCOUNT_',
            'items' => '_CLMN_WH_ITEMS_',
            'money' => '_CLMN_WH_MONEY_',       // optional
            'password' => '_CLMN_WH_PASSWORD_',  // optional
        ],
        'ext_warehouse' => [
            'table' => '_TBL_EXWH_',
            'account_id' => '_CLMN_EXWH_ACCOUNT_',
            'items' => '_CLMN_EXWH_ITEMS_',
            'money' => '_CLMN_EXWH_MONEY_',         // optional
            'vault_number' => '_CLMN_EXWH_NUMBER_', // required
        ],
    ],
],
```

The rules are strict and explicit:

- Only `warehouse` and `ext_warehouse` may be declared. The character
  container keeps the shared vocabulary and is not declared a second time.
- `table` names a catalog group of the draft. Every column names a catalog key
  of that same group; a column of another group is refused.
- The required roles are `account_id` and `items`, plus `vault_number` for the
  extended warehouse. A container that does not name them is refused.
- The optional roles are `money` and `password` for the warehouse and `money`
  for the extended warehouse. An optional role the draft does not name does
  not exist for that container; it is never borrowed from the discovery.
- An unknown container, an unknown role and any other field reject.
- The resolved identifiers come from the draft's catalog mappings and the
  logical connection comes from the catalog group, so a container never mixes
  a reviewed table with an inferred column.

The resolved declaration is published as:

```php
[
    'version' => 1,
    'scope' => 'storage_authority',
    'contract_revision' => <revision of the whole contract>,
    'target' => <contract target>,
    'containers' => [
        'warehouse' => [
            'domain' => 'warehouse',
            'table' => 'T_Warehouse',
            'connection' => 'MuOnline',
            'columns' => ['account_id' => 'memb___id', 'items' => 'Items', ...],
        ],
    ],
]
```

## Consumption and the evidence rule

The storage engine resolves a named container from the publication: its table,
its columns and its logical connection. A container the draft does not name
keeps the discovery exactly as it was, because the draft says nothing about
it. The storage read path and the storage write gate use the same resolved
container, so a read and a write can never describe two different schemas.

The discovery keeps the measurements and loses the verdict. The column width
is a fact about the database, so it stays evidence, looked up by the column
name inside the measured table. A reviewed column that the inference did not
match has no role entry at all, and a measurement of another table says
nothing about this one. A reviewed column without a measurement leaves the
geometry unverified, so the write gate stays closed instead of guessing a
width. The identity column type check still refuses a numeric owner.

## Evidence and adoption gates

`C:\xampp\htdocs\dev\tests\draft-warehouse-adoption.php`: **34 checks**
across five isolated authorities (a legacy installation, a draft that names no
container, a draft that names the containers without a measurement, a draft
whose containers were measured, and a draft whose declaration is refused).
Synthetic mapping and a recording database double only; no installed SQL
Server, no installed configuration and no live call.

Not claimed: the migration exporter does not translate a warehouse container,
so a draft created from a server profile keeps the discovered containers until
it names them. The importer provenance may stay, the runtime dependency may
not. No activation, no production cutover and no retirement of the discovery
inference for the containers a draft does not name is implied.

## The creator names the containers it discovered (2026-10-29)

The declaration was adopted, but nothing produced it yet. The profile-free
draft creator (`UniversalDraftCreator::create()`) named every domain with a
runtime constant and skipped the two that have none, so a newly configured
installation still asked the discovery for its warehouse while the rest of the
platform answered from the draft.

The creator now states the table and the roles of each container it
discovered, in the same declaration the contract already owns. The catalog
keys are derived from the container and the role, so one role list never
drifts from one key list:

| Container | Table key | Role keys |
| --- | --- | --- |
| `warehouse` | `_TBL_WH_` | `_CLMN_WH_ACCOUNT_ID_`, `_CLMN_WH_ITEMS_`, `_CLMN_WH_MONEY_`, `_CLMN_WH_PASSWORD_` |
| `ext_warehouse` | `_TBL_EXWH_` | `_CLMN_EXWH_ACCOUNT_ID_`, `_CLMN_EXWH_ITEMS_`, `_CLMN_EXWH_MONEY_`, `_CLMN_EXWH_VAULT_NUMBER_` |

The rules are the declaration's rules: a container the discovery did not match
completely is not named at all and keeps the discovery, an optional role the
discovery did not match does not exist for that container, and the reviewer is
told which container was left out and why. The creator's mapping corrections
apply to the named containers as they apply to every other group.

## The containers are distinct (2026-10-29)

The audit of the translation found a defect underneath it. The account
warehouse and the character table carry the same roles - an account
identifier, an items column and a money column - so a schema without a
warehouse table bound the **character table as the account warehouse**. The
storage path then read a character's inventory as the account's vault, and the
write path addressed the character row. The extended warehouse could bind the
warehouse table the same way.

A storage container never binds a table that another container or domain
owns. The character table is excluded, and the two warehouse containers exclude
the table the other one names. Only the tables another owner already holds are
excluded, so a legitimate custom warehouse table is still discovered by
structure. A schema without a warehouse table reports the container as
missing, so the read and the write fail closed instead of addressing a
character row.

The activation check verifies a named container against the installed schema,
so a container the schema no longer has refuses the activation instead of
failing at runtime.

`C:\xampp\htdocs\dev\tests\draft-storage-translation.php`: **37 checks**
across four isolated modes (a translated schema, a schema without a warehouse,
a schema with an incomplete warehouse, and a schema that drifted). Synthetic
metadata and a recording database double only; no installed SQL Server, no
installed configuration and no live call.

Not claimed at that point: the profile export path still did not translate a
warehouse container, because a server profile has no runtime constant for one
and the profile catalog is the extension point that would have to name it.
That limit is closed by the section below.

## The migration names the containers it measured (2026-10-29)

The declaration had two producers and one of them was missing. The
profile-free creator named the containers it discovered, but the migration
exporter could not: a server profile has no runtime constant for a
warehouse, so the deployed adapter states no container, and the profile
catalog - the extension point that would have to name one - would have had to
name it in the deployed profile files. Those files define runtime constants,
and the runtime constants take part in the schema fingerprint, so a
profile-level catalog decision was not available.

The migration translates the containers from the schema evidence instead,
through one shared translation owner,
`C:\xampp\htdocs\includes\backend\src\Game\StorageContractTranslation.php`,
which the creator and the exporter both call. One translation serves both
creation paths, so a migrated draft states the same containers a created
draft states and the two paths cannot drift apart. The evidence is optional:

- `ServerModes::exportAutoDraft(?string $id, ?array $metadata)` without
  evidence states no container. The export is unchanged, and the storage path
  keeps the discovery exactly like the profile it replaces.
- With evidence the export states the table and the roles of every container
  the evidence measured, in the declaration the contract already owns. The
  migration measures the container with the discovery corrections the
  deployed runtime used, with the profile's committed corrections on top, so
  the migration preserves the behavior of the profile it replaces, and a
  container the evidence did not measure completely is not named at all and
  keeps the discovery.

The administrator's migration action reads the evidence with the same
metadata fetcher the activation check uses. Unreachable evidence never fails
the migration: the draft then keeps the discovery, and the reviewer is told
that the migrated draft names no container.

The translation hardened the container ownership while it moved. A storage
container never binds a table that another owner names, and the character
table is named by the character domain whether or not the character domain
itself resolved. A schema whose character table does not match the character
anchors, but carries an account identifier, an items column and a money
column, is no longer read as an account warehouse.

`C:\xampp\htdocs\dev\tests\draft-profile-translation.php`: **26 checks**.
Synthetic schema and synthetic configuration only; no installed SQL Server,
no installed configuration, no live call and no activation.

Not claimed: an export without evidence states no container, so a migration
whose evidence cannot be read keeps the discovered containers, and the
discovery remains the owner of every container the draft does not name. The
freshness, the referential integrity and the installed SQL Server dimensions
stay unverified.

## The storage path runs without a profile (2026-10-29)

The declaration was proved as a contract, and the storage path was proved as a
reader of it. Neither proved that the path could live without the legacy
server profile: the storage fixture published the draft's constants by hand,
so a legacy profile was still in reach in the same process.

The storage read now runs in a process where the profile authority is
genuinely unavailable. The configuration names no server profile at all, and
the legacy profile runtime, the profile catalog, the draft creator and the
discovery scanner are trapped in the autoloader. The storage read answers the
container the draft names, with the drafted table and the drafted payload
column, and no discovered identifier survives in it.

The measurement rule still holds where the draft corrects an identifier. The
column width is a measurement of the reviewed column in the reviewed table, so
a draft that renames the table the measurement belongs to has no measurement
for its reviewed column: the geometry stays unverified and the write gate
stays closed instead of guessing a width. The write path has the same shape:
the disconnect grace is a measurement of the schema, so a draft that renames
the status table cannot prove the disconnect and the write stops with a clear
refusal.

`C:\xampp\htdocs\dev\tests\draft-profile-independent.php`: **56 checks**
across two isolated modes. Synthetic configuration and a recording database
double only; no installed SQL Server, no installed configuration, no live
call and no activation.

## The editor consumes the contract (2026-10-29)

The OmniDragon Editor now reads and writes game containers through the contract
rather than through a private second implementation.

- `Omniversal\PlayerStorage` is the SDK gateway for game containers. It
  depends on `Database\Universal\StorageInterface`, which
  `UniversalStorageEngine` implements. The editor therefore inherits the published mapping, the
  capability registry, the codec framework, the geometry, the 2D packing rule,
  the offline proof and the compare-and-set, and adds no rule of its own.
- The editor Storage tab presents the character inventory, the character
  equipment, the account warehouse and the extended warehouse. A container the
  authority cannot answer is presented as unpublished, never as empty, and a
  refused container shows the authority own refusal sentence rather than an
  explanation the editor invented.
- A removal and a move carry the serial of the slot they expect, so a slot that
  changed underneath the editor is refused instead of overwritten.
- The retired SDK editor implemented its own packing, its own table names and
  its own offline check. It was deleted rather than merged: it fell open on a
  caught exception, hardcoded table and column names, and updated an item by
  re-encoding it, which destroyed the original cell bytes.

`C:\xampp\htdocs\dev\tests\admin-player-storage.php`: 40 checks over a recording
storage double. No installed SQL Server, no live call and no activation.