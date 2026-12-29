# Gens read plan v1 — bounded opt-in contract

2026-10-28. Implemented pure query planning, not active-draft integration or a new
compatibility registry. Owner: `C:\xampp\htdocs\includes\backend\src\Game\Schema.php`,
`Schema::gensReadPlan(array $contract)`. Legacy `gensQuery()` is unchanged.

## Exact input and output

All fields are required; unknown fields reject with DomainException. No constants,
profiles, Features, discovery, connections or installed configuration are consulted.

```php
[
    'version' => 1,
    'scope' => 'gens_read_only',
    'connection' => 'MuOnline', // or Me_MuOnline; transitional logical aliases
    'layout' => 'joined', // or inline
    'source' => [
        'schema' => 'dbo', 'table' => 'GensRows',
        'lookup_key' => 'CharacterIndex',
        'family' => 'Family', 'contribution' => 'Contribution',
    ],
    'character' => [
        'schema' => 'dbo', 'table' => 'Characters',
        'lookup_key' => 'CharacterIndex', 'name' => 'Name',
    ],
    'rank' => ['mode' => 'ordinal', 'tie_breakers' => ['Name', 'CharacterIndex']],
]
```

The single connection applies to both tables. Each schema/table/column is an
explicit simple identifier (1–128 ASCII characters, starting with letter or
underscore); dotted identifiers and cross-database/cross-connection overrides
reject. Joined mode declares both keys independently: no name/index inference.
Inline mode requires `character => null`; source.lookup_key is the character name
column and no self-join is generated. Uniqueness/type compatibility must be reviewed
externally; valid identifiers do not establish schema or relationship evidence.

Rank alternatives (exact shapes):

- `['mode'=>'stored','column'=>'Rank']`: use stored rank, no window function.
- `['mode'=>'ordinal','tie_breakers'=>['Name','CharacterIndex']]`: row number
  partitioned by family, contribution descending, then each ordered explicit
  tie-breaker ascending. Nonempty, sequential, duplicate-free list required.
- `['mode'=>'dense_threshold','threshold'=>9999]`: dense contribution rank within
  family only for contribution strictly greater than threshold, otherwise zero.
  Threshold must be an integer between 0 and 2147483647 inclusive.

Rank windows operate on the whole source before character filtering or joining.
Explicit projected aliases avoid collisions with source column names. The output
is exactly `['connection'=>logicalAlias, 'sql'=>parameterizedSql]`; SQL selects
`Family`, `Rank`, `Contribution`, with one positional character-name parameter.
The builder does not bind/execute, normalize rows, grant capability/authorization,
or choose empty/error handling. A future SDK consumer must preserve existing typed
integer output, successful-empty null and propagated driver errors.

## Evidence and adoption gates

`C:\xampp\htdocs\dev\tests\gens-read-contract.php`: **143 checks** using SQLite
memory databases and synthetic temporary export configuration only. Includes all
seven migration exports (six Gens-capable result comparisons, unsupported variant
excluded), stored/ordinal/dense ranks, name/index/inline layouts, stale/duplicate
names, threshold boundaries, invalid field/type/identifier cases, parameterization
and ambient-constant isolation. Export translation exists only in the fixture;
no runtime importer was added; the later draft extension is described below. SQLite does not certify installed
SQL Server syntax/version, collation, uniqueness, schema evidence or query plans.

Before execution adoption: bind active revision/target and operation snapshots; require operation approval;
test rejection before connection resolution; review callers and SQL Server support.
Do not pass this contract into core projection v1 or put it in discovery SchemaCache.
No public ReadService method, production Kernel/manager change, persistent cache,
configuration activation, integration cutover or legacy retirement is implied.

## Draft declaration extension v1 (2026-10-28)

`AutoDraftRuntime::validate()` now recognizes optional `gens_read`. Presence means
the declaration must validate; null/malformed declarations reject. Absent declarations
preserve existing drafts but `AutoDraftRuntime::gensReadContract()` rejects rather
than inferring Gens from legacy mappings or gens_rank_mode. This additive extension
has its own version; the enclosing draft and four-domain projection remain v1.

```php
'gens_read' => [
    'version' => 1,
    'layout' => 'joined',
    'source' => [
        'table' => '_TBL_GENS_',
        'lookup_key' => '_CLMN_GENS_CHARIDX_',
        'family' => '_CLMN_GENS_TYPE_',
        'contribution' => '_CLMN_GENS_POINT_',
    ],
    'character' => [
        'table' => '_TBL_CHR_',
        'lookup_key' => '_CLMN_CHR_CHARIDX_',
        'name' => '_CLMN_CHR_NAME_',
    ],
    'rank' => [
        'mode' => 'ordinal',
        'tie_breakers' => ['_CLMN_GENS_NAME_', '_CLMN_GENS_CHARIDX_'],
    ],
],
```

These are explicit catalog references, not raw identifiers. Custom table/column
keys are supported. Referenced columns must belong to the referenced table group;
joined groups must share a logical connection. Raw connection/schema/identifier
overrides and unknown declaration fields reject. This bounded extension supports
only dbo (absent legacy schema is dbo, explicit null/non-dbo rejects), because
existing metadata inspection does not establish schema-qualified relationship proof.
Catalog mappings own SQL identifiers, and catalog groups own connection routing.

Rank field shapes match the strict contract, but stored.column and ordinal
tie_breakers contain source-group catalog keys. Dense threshold remains a literal
integer. Inline requires character=null and a source lookup key representing the
character name. No name/index inference, capability grant, rank-mode fallback,
uniqueness/type verification or compatibility with legacy consumers is implied.
The explicit extension governs only its opt-in translation; older consumers still
use their historical constants/gens_rank_mode until separately migrated.

`AutoDraftRuntime::gensReadContract()` validates the complete input, resolves keys,
then reuses `Schema::gensReadPlan()` for strict query semantics validation. General
draft validation runs the same resolver before schema fetch/staging/activation
paths proceed. No activation was performed. Whole-contract revision/identity
already includes declarations; Gens keys remain unprojected in core projection v1.
Runtime export/import generators do not automatically add this declaration.

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonDraftGensContractTest.php`
passes **78 checks** covering explicit custom-key translation, purity, JSON round-trip, name/index/inline
layouts, rank alternatives, routing, projection isolation, and negative ownership,
shape/schema/connection/type evidence including rejection before metadata fetch.
SDK execution was added in the bounded slice below; production adoption remains separate.

## Opt-in snapshot-bound SDK execution (2026-10-28)

`UniversalDataAccess::activeDraftGensReader(ConnectionProvider, AutoDraftRuntime)`
returns a read-only callable accepting one character name. It does not expose a
partial SDK instance or register any route/Kernel integration. Core ReadService
and projection v1 remain unchanged; legacy getGensInfo() is unchanged.

Composition calls readSnapshot and validates the explicit declaration with no
connection resolution. Runtime/provider must use the exact same Repository object.
The callable pins the full contract revision. Each invocation refreshes active
state, target validation and effective connection settings, rejects changed contract
revision, then requires `capabilities.gens === true` AND
`capabilities.gens_read === true`. Both keys are ordinary existing draft booleans
and must agree with adapter.capabilities through general validation. Missing or
false approvals return null before any connection resolution; changed revisions
reject rather than silently switching or returning denied. Rebuild explicitly.
These booleans are compatibility evidence, not channel/user authorization.

The current snapshot's translated strict plan supplies logical routing and SQL;
the character is bound as one positional parameter. Output preserves legacy
integer family/rank/contribution, absent/null numeric fields as zero, successful
empty as null, and driver errors as exceptions. No generic HTTP wrapper is added.
Contract errors also propagate, with no legacy recovery fallback.

Each operation uses a fresh snapshot-backed provider (no shared source connection
cache reuse). In-flight reads retain validated settings even if config changes
during connection resolution; subsequent calls refresh and reject changed targets.
This is not atomic activation or SQL locking, cancellation, monotonic activation
history, or secret-file freshness. Caller authorization and installed schema/type/
relationship uniqueness evidence still need review before production adoption.

`C:\xampp\htdocs\dev\tests\draft-gens-reads.php` passes **49 isolated checks**;
its subprocess unit wrapper contributes two assertions to unit totals. SQLite and
temporary synthetic configuration only; no installed SQL Server or provider calls.
No import-generated declaration, persistent cache, activation or production consumer
migration was performed.

## Bounded column-storage inspection (2026-10-28)

`AutoDraftRuntime::inspectGensReadMetadata($contract, $metadata)` consumes already
captured metadata keyed by logical connection. It resolves the validated explicit
declaration and returns `ok`, `errors`, `scope=gens_column_storage_only`, full
`contract_revision`, and `unverified` dimensions. It does not fetch, cache, persist,
activate, grant capability or execute SQL. General draft inspect/check merges its
errors and includes its report as `gens_read` only when a declaration exists.
The metadata fetch is reused, not repeated; legacy reports remain unchanged.

Evidence policy is deliberately conservative:

- Exactly one selected table/column row, exact spelling, on declared connection.
  Duplicate selected rows reject; no alias or connection fallback. Existing
  ServerModes metadata fetch is dbo-scoped; absent schema_name is that legacy
  input shape. Explicit schema_name must be dbo. Arbitrary metadata callers are
  responsible for truthful connection/schema scoping; this is not authentication.
- Family, contribution and stored rank: tinyint/smallint/int/bigint. Decimal,
  numeric, float, money, bit, unknown and text storage are not silently coerced.
  This is a support boundary, not a claim those SQL types can never work.
- Character names and inline lookup: char/varchar/nchar/nvarchar with known
  positive character length (or -1 max). SQL metadata numeric strings are accepted.
- Joined lookup keys: same supported integer type, or same supported text type
  and length. No implicit conversion assumptions. Text collation remains unverified.
- Ordinal tie-breakers: supported integer or text storage. Unused rank/name
  columns do not constrain other rank operations. Nullable numeric fields remain
  accepted, preserving the read's existing null-to-zero normalization.

The report explicitly leaves `relationship_uniqueness`, `referential_integrity`,
`collation`, and `sql_server_execution` unverified. Current dbo column metadata
contains no unique-index, foreign-key or collation evidence. `ok` means only the
bounded storage checks passed; it is not production readiness or activation proof.
An activation check now rejects failed Gens storage evidence, but passing does not
prove these remaining dimensions. No activation was performed in this slice.

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonGensMetadataTest.php` passes
**62 checks** using synthetic metadata only. Tests include wrong/missing routing,
missing/duplicate selected rows, exact spelling/schema boundaries, name/index/inline
layouts, integer/text types, join mismatches, rank requirements, purity, and general
inspection integration without additional fetches.

The active-draft Gens callable does not fetch schema on each invocation or require
a persisted copy of this report. A reviewed evidence freshness/uniqueness/collation
contract and caller authorization review remain prerequisites for production adoption.

## Evidence requirements planner v1 (2026-10-28)

`AutoDraftRuntime::gensReadEvidenceRequirements($contract, $metadata)` first requires
successful bounded column-storage inspection, then returns pure versioned requests
in scope `gens_read_evidence_requirements`. Full contract revision, target and
logical connection bind the requests. There is deliberately no `ok` field: this
is neither collected evidence nor an approval report. No new stored draft field,
metadata query, collector/verifier, cache or runtime gate was introduced.

Uniqueness requests:

- Source lookup key: at most one selected Gens row per lookup.
- Joined character lookup key and character-name column: no ambiguous join/name
  selection. The same physical key may have two purposes; purposes remain explicit.
- Ordinal rank only: family + contribution + declared ordered tie-breakers must
  distinguish rows. Requirements describe columns, not a forced index layout;
  a later verifier may establish uniqueness from an appropriate unique subset.

Text comparisons are emitted only for supported text roles: paired join equality,
character parameter equality (joined or inline), and each ordinal text tie-breaker.
Integer joins/order keys need no collation request. These references do not choose
a collation or SQL COLLATE override. Equality with a parameter still depends on
driver/type/collation behavior; matching column names/types alone does not prove it.

Future collector/verifier requirements: explicit complete identity-scoped evidence;
enabled/unfiltered applicable unique-key proof (not include-only columns or an
unreviewed filtered/composite key); trustworthy collation semantics for the declared
comparisons; freshness policy independent of contract revision. Do not mistake an
operator-provided `unique=true`, a count sample, requirement list or a saved report
for verified live constraints. Referential integrity/orphan handling, SQL Server
execution and caller authorization remain separate dimensions.

The planner preserves all four unverified dimensions and labels limitations:
`requirements_not_evidence`, `no_collector_or_verifier`, `no_freshness_or_authorization`.
Metadata suite now passes **82 checks**, including 20 requirements tests; previous
62-check storage-inspection evidence remains covered. No production invocation of
the opt-in callable was found in the scoped direct-call audit of includes/modules/
admincp/install; dynamic/third-party usage is not excluded.

## Supplied evidence verifier v1 (2026-10-28)

`AutoDraftRuntime::verifyGensReadEvidence($contract, $metadata, $evidence)` is pure,
standalone verification of supplied records against the existing requirements.
It is not integrated into inspect/activate or activeDraftGensReader. The existing
requirements planner's `no_collector_or_verifier` limitation still describes its
output alone: it requests evidence, never performs verification. This separate
verifier performs bounded structural checks but cannot authenticate input records.

Exact envelope fields (all required, no extensions):

```php
[
    'version' => 1,
    'scope' => 'gens_read_supplied_evidence',
    'contract_revision' => Repository::revisionOf($contract),
    'target' => $contract['target'],
    'connection' => 'MuOnline',
    'metadata_revision' => Repository::revisionOf($metadata),
    'unique_keys' => [
        [
            'schema' => 'dbo', 'table' => 'GensRows', 'name' => 'UQ_CharacterIndex',
            'columns' => ['CharacterIndex'], // key columns only, never includes
            'is_unique' => true, 'is_disabled' => false,
            'has_filter' => false, 'complete' => true,
        ],
    ],
    'collations' => [
        [
            'schema' => 'dbo', 'table' => 'Characters', 'column' => 'Name',
            'collation' => 'Latin1_General_CI_AS',
        ],
    ],
]
```

Example records illustrate shape, not a complete envelope for every declaration;
all requested key and text-comparison evidence must be supplied. Arrays are
sequential lists. Names use the existing simple identifier bounds. Envelope identity
must exactly match current contract, target, route and full metadata revision.
Revision hashes bind supplied content only, not authenticity, freshness or database
state. No timestamp, credential or operator approval acts as an authenticity token.

Applicable keys require actual booleans: unique=true, disabled=false, filter=false,
complete=true. Complete means all key columns were collected, excluding include-only
columns. The verifier trusts this supplied assertion; a future trusted collector
must establish it. Key columns must be nonempty and distinct. Schema/table must
match; an applicable key's column set may equal or be a subset of the required
tuple. A composite superset does not establish smaller-key uniqueness. No filtered
predicate implication, expression key, alternate collation or include-column
inference is supported. Duplicate key identities reject, not first/last-win.

Each required text column needs one explicit collation record; duplicate column
records reject. Paired text join records must have identical supplied collation
names. This checks naming agreement, not existence/suitability of a server collation
or driver parameter comparison semantics. The verifier generates no SQL/COLLATE.

Malformed or mismatched envelopes throw DomainException. Well-shaped but missing or
inapplicable evidence returns ok=false and bounded errors. Passing result scope is
`gens_supplied_key_and_collation_evidence`, with contract/target/connection/metadata
identity and evidence_revision. It always leaves these unverified:
collector_authenticity, freshness, referential_integrity, parameter_collation,
collation_suitability, sql_server_execution, caller_authorization.

Metadata suite passes **128 checks**, including **46 new supplied-verifier checks**.
Synthetic records only. No SQL Server collector, trusted-source composition,
freshness policy, persisted evidence, automatic approval or production wiring exists.

## Explicit catalog collector (2026-10-28)

`AutoDraftRuntime::collectGensReadEvidence(ConnectionProvider)` is now an opt-in
metadata-only collector, never invoked automatically by reads or activation. Caller
authorization remains external. It validates active draft/target/declaration and
exact Repository identity, then uses one snapshot-backed session. Per selected
table, HAS_PERMS_BY_NAME requires explicit object VIEW DEFINITION before fetching
catalog evidence. Permission denial/null/unknown rejects, not empty success.

Column evidence reuses ServerModes::readMetadata (dbo-scoped, no profile selection).
Index queries select ordinary clustered/nonclustered rowstore keys, exclude
hypothetical indexes and include-only columns, bind schema/table values, and retain
unique/disabled/filter flags. Key counts and contiguous positive ordinals must
agree; duplicate/conflicting/incomplete rows reject. Empty visible index results
remain unsupported via the verifier. Collation queries collect explicit column
names scoped to the selected tables; supplied verifier validates record shapes.

The collector returns metadata, evidence, verification and explicit limitations:
non_atomic_catalog_reads, no_persisted_freshness, no_activation_or_authorization.
Active contract revision and target are rechecked after queries; in-flight session
settings remain captured. Separate catalog statements do not lock against DDL or
prove atomic visibility. Complete key_count is an internal consistency check, not
proof against concurrent DDL or a dishonest injected driver. Existing verifier's
authenticity/freshness boundaries are deliberately retained.

No schema writes, auto-activation, evidence persistence, runtime acceptance or
authorization changes. Views and non-rowstore indexes are not promoted to evidence.
Default identifier validation can reject unusual index/collation names; no unsafe
translation is attempted. Installed SQL Server execution remains untested.

Metadata suite now passes **162 checks**, including **34 collector checks** with a
synthetic dB driver and temporary configuration. No live database queries executed.
Reference contracts reviewed: Microsoft Learn sys.index_columns, sys.indexes,
sys.columns, HAS_PERMS_BY_NAME and Metadata Visibility Configuration. The implemented
SQL/driver behavior still requires separately authorized SQL Server integration proof.

## Diagnostic-only freshness and adoption policy (2026-10-28)

`AutoDraftRuntime::gensReadCollectionPolicy($purpose = 'diagnostic')` owns the
versioned collection policy. `collectGensReadEvidence($connections, $purpose =
'diagnostic')` returns it as `policy`. Only exact `diagnostic` is supported; read,
activation, persisted-reuse and unknown purposes reject before snapshots,
connections or SQL. Existing one-argument calls remain diagnostic. The supplied
evidence v1 envelope and verifier are unchanged.

Atomicity, freshness and collector authenticity remain unverified; reuse is not
approved; read/activation approval is false; caller authorization is externally
required. This diagnostic constraint is not a new authorization system or a
guarantee that arbitrary consumers honor the report. No TTL is invented: timestamps,
hashes, matching repeated queries, key counts and operator assertions cannot establish
live freshness or atomicity. Before/after configuration checks cannot detect an
intervening change restored before the second observation (ABA), or establish
monotonic activation history.

Future adoption requires separately reviewed composition:

- Authenticate/authorize the channel and operator before sensitive resolution.
  Compatibility capability booleans are not authorization.
- Establish trusted collector/driver and target/principal binding outside supplied
  arrays. Content hashes do not attest origin or permissions.
- Prove metadata visibility and the concurrent-DDL strategy in an authorized SQL
  Server integration environment. Separate statements are not an atomic snapshot;
  a transaction label alone is not proof.
- Bind approved evidence to the same full contract, target, logical routing,
  effective settings and operation snapshot as the read/activation decision. Specify
  invalidation/recollection and the DDL-to-read race. No cached reuse is approved;
  TTL alone cannot close that race.
- Keep activation validation separate from operation freshness and authorization.
  Resolve relationships, parameter collation, collation suitability and installed
  execution before production adoption. `verification.ok` alone is never that gate.

No persistence, read/activation gate, SQL changes or production wiring was added.
Synthetic metadata coverage is **172 checks**, including **10 new policy checks**:
unsupported purposes resolve no connection/SQL, passing evidence retains denied
approval and unverified dimensions, and invalid active state cannot make an approval
request resolve a connection.

## The reviewed Gens read owns the SDK read (2026-10-29)

The activated draft that declares the Gens relationship now owns the Gens
read. `AutoDraftRuntime::load()` publishes `WEBENGINE_GAME_GENS_READ`, the
resolved read contract plus the identity its evidence must belong to, and
`PublishedAuthority::gensRead()` is its only reader. `UniversalDataAccess::getGensInfo()`
executes that plan when the draft publishes it: the reviewed connection, the
reviewed tables, the reviewed layout and keys, and the reviewed rank
semantics. One operation, one authority; the legacy generator never runs
beside the reviewed contract.

A draft that declares no Gens read publishes nothing and keeps the legacy
query exactly as it was. A legacy installation is unchanged.

The published authority is exact-shape:

```php
[
    'version' => 1,
    'scope' => 'gens_read_authority',
    'contract_revision' => <revision of the whole contract>,
    'target' => <contract target>,
    'connection' => 'MuOnline', // or Me_MuOnline
    'capabilities' => ['gens' => true, 'gens_read' => true],
    'plan' => <the resolved gens_read_only contract>,
]
```

### The evidence gate

A declaration is not evidence. The reviewed read executes only with an
approval, and an approval exists only from verified evidence:
`GensReadApproval::fromEvidence($contract, $metadata, $evidence)` re-runs the
existing verifier against the supplied key and collation evidence and refuses
evidence that does not satisfy the reviewed requirements. The approval carries
the identity the evidence was verified against - contract revision, target,
connection, metadata revision and evidence revision.

The SDK read refuses an approval that belongs to another draft, another target
or another connection, and it never falls back to the legacy query: without an
approval the read is not served and no connection is resolved. The draft's own
capability decision governs the operation, so a draft whose `gens_read`
capability is false never serves the read even with matching evidence.

The approval is supplied explicitly by an authorized operator through
`UniversalDataAccess::withGensReadApproval()` or
`UniversalDatabaseManager::withGensReadApproval()`. The read path never
collects evidence, never approves a read and never inherits an ambient
authorization. The collection policy is unchanged: collection stays
diagnostic-only, reuse stays unapproved, and the approval is evidence, never
authorization.

`C:\xampp\htdocs\dev\tests\draft-gens-adoption.php` passes **23 checks**
across four isolated authorities (a legacy installation, a draft that declares
no Gens read, a draft that declares it, and a draft that declares it without
approving the read). Its subprocess wrapper contributes two assertions to the
unit totals. SQLite and a synthetic schema only; no installed SQL Server, no
installed configuration and no live call.

Not claimed: the opt-in snapshot-bound reader `activeDraftGensReader()` keeps
its existing contract and still executes the reviewed plan on the draft's
capability booleans alone; it has no production caller. Freshness,
referential integrity, parameter collation, collation suitability, collector
authenticity, channel authorization and the installed SQL Server execution
stay unverified. No draft was activated and no production reader was
migrated automatically.
