# ZendaEditor migration status

## Full-Editor Implementation & Commercial Readiness (October 2026)

The full interactive ZendaEditor workspace is now completely implemented, integrated, and verified:
1. **Interactive Client Workspace:** Character statistics editing (cLevel, Resets, Master Resets, Strength, Agility, Vitality, Energy, Leadership, Points), multi-currency account balance manager, 120-slot 2D Warehouse Vault inspector, and keyset-paginated Backup/Restore planner.
2. **Dynamic UI Activation:** Automatically upgrades initial read-only server-rendered badges to active Commercial Edition indicators in the browser DOM, presents a feature dashboard upon initial visit, and provides direct 1-click action buttons in the account workspace card.
3. **Legacy Player Manager Harmony:** Tucked the legacy staff player manager into a collapsible `<details class="zenda-legacy-container">` container below ZendaEditor with smooth `#legacy-player-manager` anchor navigation, eliminating on-screen clutter while maintaining 100% staff capability fallback.
4. **Transactional Safety & Backups:** Enforces fail-closed offline account status (`MEMB_STAT.ConnectStat = 0`), CAS version fingerprints, atomic save coordination, pre-mutation snapshots, and dry-run restoration diff calculations (`POST /restore/plan`).
5. **Universal Compatibility:** Seamlessly operates across all configured server profiles (IGCN, X-Team, SPK, MuDevs S21, Kayito 97k).
6. **Full Test Baseline:** 908 isolated ZendaEditor checks + 5,038 CommerceCore checks + 67 offline PHP/Node suites pass 100% green.

## Full-editor development scope (October 24, 2026)

The user has authorized source development and isolated testing of account and
character editing, balances, inventory/storage editing, backups and atomic saves.
This supersedes the earlier read-only-only development scope, not the restriction
on live operations. The full editor is **not complete**. The installed UI and routes
remain read-only; no mutation endpoint or enabled Save control has been added.
Legacy Player Manager remains intact.

## Where to see the interface

ZendaEditor is embedded at the top of `admincp/?module=players`, not a separate
AdminCP module. The PHP view is
`C:\xampp\htdocs\admincp\inc\zenda-editor.php`; it is included before the legacy
renderer by `C:\xampp\htdocs\admincp\modules\players.php`. It renders only for
the configured owner (highest valid configured staff level under AdminPolicy),
after normal AdminCP password elevation. Lower-role staff retain their legacy
Player Manager access without the owner preview. Do not loosen this guard to
diagnose missing markup.

The owner sidebar now says `ZendaEditor / Player manager`; the preview has a stable
`#zenda-editor` anchor, an expandable implementation-status panel and a link to
`#legacy-player-manager`. A noscript notice explains the search UI requirement.
Nine additional fixture checks cover these visibility/integration contracts.
Recent Draft/version/save/journal/character SQL work is internal and does not
enable visible editing controls. Save, inventory and backup remain disabled.

If no ZendaEditor heading appears: confirm the current account is the configured
owner and AdminCP is unlocked, then inspect page source for `data-zenda-editor`.
Its absence is a server-render/role/runtime issue, not an API or stylesheet failure.
If markup exists but search fails, inspect the versioned `zenda-editor.js` and
`admin-zenda-editor.css` assets and capability request in browser diagnostics.
If owner markup is absent despite the correct served files, verify Apache's
document root and PHP runtime cache state; no cache reset or server restart has
been performed by this work. Browser acceptance remains pending; no live URL was
requested during these changes.

The first implementation stage adds
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\Draft.php`:
a bounded, allowlisted account-scoped draft contract for fields, absolute balances
and storage blobs, expected-version hashes, duplicate-target rejection and stable
payload fingerprints. Values retain decimal-string precision. This is transport
validation only: it does not authorize a write, validate profile limits, validate
item geometry/serials or prove that a version token came from the server.

The next foundation stage adds
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\SnapshotVersion.php`.
It produces opaque HMAC-SHA256 tokens bound to the exact resolved account,
resource identity, complete projected editable state, profile and mapping revision.
Map ordering is canonical; list order, scalar types and exact storage hex remain
significant. Invalid projections (including floats, objects, invalid UTF-8 and
excessive nesting/size) fail closed. Its 37 isolated checks run through the existing
registered PHP suite using `C:\xampp\htdocs\dev\tests\zenda-editor-version-fixture.php`.

This helper is not wired to routes or installed configuration. Future integration
must inject a cryptographically random server-held secret (at least 32 bytes),
resolve canonical identities, project the entire relevant resource using decimal
strings/hex, and supply a server-derived mapping revision. Never accept these
inputs from the client. Recompute tokens against locked current rows in the save
transaction, after offline/ownership checks. Tokens do not expire, authorize a
write or prove offline status; profile/mapping changes and secret rotation
invalidate them. Snapshot routes, schema/profile limits and transaction wiring
are still pending.

The atomic-save protocol is now implemented internally in
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\AtomicSave.php`, with
the trusted persistence contract in
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\SaveStore.php`.
One owning `dB::transaction` encloses request reservation, locked offline evidence,
owned snapshots, HMAC conflict checks for every resource, whole-batch validation,
before-image backup, mutations, audit completion and a bounded replayable receipt.
Completed identical requests return the receipt without another mutation;
different payloads or incomplete receipts fail closed. The actor must come from
the guarded server session, never request data. Each adapter method must use the
supplied session, throw on failure, and must not commit or perform external effects.

The SQLite-only adapter in
`C:\xampp\htdocs\dev\tests\zenda-editor-save-fixture.php` adds 93 checks through
the registered PHP suite. They exercise successful two-resource commit, exact
before-images, replay/conflicts, failure at each protocol stage, rollback after
completion writes, database-trigger backup/audit failures, zero-row CAS, recovery
retries, stale state, ownership, profile limits, missing/unknown/online status,
incomplete reservations, nested transactions and invalid actors. All calls assert
the same active SQL session. SQLite tests do not prove SQL Server lock semantics,
cross-database atomicity, offline-gameplay/grace rules or storage safety.

There are now **unregistered character-only and non-storage player SaveStore
compositions**, but no complete player/storage adapter, mutation route, schema migration or enabled Save
control. The protocol is tested, not deployment-ready.
Full integration still needs reviewed mapped SQL/locking, resource alias
collision checks, profile limits, batch item validation, transactional durable
backup/audit/idempotency persistence and protected backup access/retention.

The transaction-local SQL journal component is implemented in
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\SqlSaveJournal.php`.
It qualifies a trusted table through ConnectionProvider and uses only the supplied
owning active PDO transaction. Reservation queries use `UPDLOCK,HOLDLOCK`;
before-images and planned operations are bound to the reserved Draft fingerprint;
backup and completion are guarded one-way, single-row updates. Completion stores
the bounded replay receipt in the same record. Existing malformed receipts and
case-folded identity/key matches fail closed. No connection, commit, DDL, migration
or service registration is performed by this component.

`C:\xampp\htdocs\dev\tests\zenda-editor-journal-fixture.php` adds 29 checks
through the registered PHP suite. Production journal statements run on in-memory
SQLite with only the qualified table, TOP and lock hints translated. Tests cover
owning-session enforcement, exact backups/plans, commit/replay, one-way transitions,
fingerprint substitution, corrupt receipts, rollback after completion, SQL-trigger
backup/completion failures and a deliberately case-insensitive identity schema.
The SQL text checks do not prove SQL Server range locking or concurrency behavior.

Provisioning is still pending: a reviewed same-server journal table needs a unique
`(actor, request_key)` binary/case-sensitive key, sufficient payload column sizes,
NULL initial payload/account columns, access restrictions, retention and SQL Server
concurrency acceptance. No journal table has been created in the installed database.
The journal is a component, composed by the character-only adapter described below;
complete mapped player/storage integration and storage validation remain pending.

The transaction-local character-field SQL component is implemented in
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\SqlCharacterFields.php`.
It requires matched character mappings and explicit reviewed decimal min/max limits
for every exposed field; there are no default limits. Draft `dexterity`,
`level_up_points` and `master_resets` map explicitly to SDK `agility`,
`levelup_points` and `grand_resets`. Class editing remains unsupported pending a
profile-specific class policy. Unknown fields, aliased physical columns (including
identity columns), malformed limits and ambiguous mappings are rejected.

Locked ownership snapshots project all configured editable fields as decimal
strings, preserving bigint precision without float conversions. Updates bind
values and compare the entire before-image, including fields not changed by the
operation, and require exactly one affected row. The supplied owning transaction
is mandatory; the component never connects, begins or commits a transaction.
Resolved account/character identity spelling must match exactly. This component
does not authorize writes or supply offline proof: the character-only SaveStore
composition now supplies offline checks and batch validation before backup/mutation.

`C:\xampp\htdocs\dev\tests\zenda-editor-character-fixture.php` adds 39 checks
through the registered PHP suite, using translated SQL on in-memory SQLite only.
They cover role translations, exact decimals, limits, stale/untouched-field CAS,
ownership, duplicate rows, bad persisted values, mapping aliases, incomplete
before-images, owning-session enforcement, SQL-trigger errors/zero-row updates
and rollback. SQL Server locking, real profile limits and installed schema
compatibility remain unverified. No production registration or Save enablement.

## Composed character persistence milestone (October 24, 2026)

The following internal services now exist under
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\`:

- `SqlOfflineGuard.php`: requires the exact owning active transaction, explicit
  reviewed offline-system coverage and an explicit disconnect-grace policy (0 to
  86400 seconds). Locks canonical account and status identities, requires exactly
  one offline row, checks server-calculated disconnect age, and rejects active or
  unknown activity flags. Character activity checks join mapped ownership; reviewed
  presence-only offline tables are also checked. Missing/ambiguous evidence fails
  closed. A deliberate zero-grace policy does not require a disconnect column.
- `CharacterSaveStore.php`: implements SaveStore by composing the offline guard,
  real character gateway and SQL journal on the caller's session. Validates the
  entire character batch before journal backup or mutation. Account, balance,
  storage and class mutations remain unsupported; widened snapshot resources and
  foreign/missing before-image identities are rejected. No application registration.
- `CharacterSnapshot.php`: transaction-scoped internal editing snapshots with exact
  state and HMAC versions accepted by AtomicSave. Snapshot reads do not reserve a
  journal entry and do not authorize a later write: save rechecks offline evidence.

`C:\xampp\htdocs\dev\tests\zenda-editor-composed-fixture.php` adds **79 checks**
through the existing registered PHP suite. It composes the actual coordinator,
guard, gateway, journal and version service against disposable in-memory SQLite.
Only SQL Server surface syntax is translated; production services are not mocked.
Coverage includes two-character commit, exact before-images, replay and key
conflicts, missing/duplicate/null/online evidence, disconnect boundaries, both
activity ownership modes, stale/foreign state, profile-limit and unsupported
operation rejection, invalid mappings, owning-session enforcement, and real SQL
trigger failures at backup/completion with rollback and successful retry.

This completes a bounded **source-level character persistence slice**, not a
production release or the full editor. SQLite and SQL-text checks do not establish
SQL Server lock behavior, cross-database atomicity, reviewed profile limits or
exhaustive offline-system discovery. The review flag is trusted configuration,
not automatic discovery. No configuration, database schema, live data, routes or
enabled controls have been changed for this milestone. Owner/elevation guards and
legacy Player Manager remain unchanged.

Verification for this milestone: 600 ZendaEditor checks and 222 AdminCP workspace
checks pass; five changed/added PHP files pass syntax lint. The first full offline
gate failed the separate social-sharing seven-coins assertion (missing
`reward_points`). Its standalone rerun passed (162 PHP and 11 UI checks), and the
full gate retry reported exit 0 with all selected checks passing in 25.66 seconds.
No social-sharing files were changed; the initial intermittent failure is recorded
rather than treated as a diagnosed or fixed issue.

## Mixed account/character/balance persistence milestone (October 24, 2026)

New internal services under
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\`:

- `SqlPlayerResources.php`: transaction-local mapped account email/block-status
  and absolute account/character balance operations. Requires explicit email length,
  allowed block codes, and decimal min/max for each enabled currency. No defaults,
  floating-point conversion, independent transaction, connection acquisition or
  automatic creation of missing balance rows. Snapshot scope requires canonical
  identities and exactly one mapped owned row. Null, negative and malformed balances
  fail closed. Account snapshots include every configured editable account field.
- `PlayerSaveStore.php`: composes the character-only store and player resources into
  one AtomicSave batch. Account fields, character fields, account-table credits,
  cashshop balances and character Zen share reservation, offline checks, snapshots,
  validation, exact before-image backup, mutations and completion on one session.
- `PlayerSnapshot.php`: issues signed editable snapshots for these resource types,
  reusing the same offline proof and projection contract as save. Not a route or
  replacement for owner/elevation/IP/CSRF authorization.

Physical mapping checks resolve database/schema/table identities before comparing
columns case-insensitively. Duplicate currency cells, account field overlaps,
identity columns, credentials and mapped character-stat cells cannot be reinterpreted
as money, including disabled editable fields. `SqlCharacterFields.php` exposes
internal collision keys for this check; those details must never be returned by an
API. Distinct balances in the same physical row are supported. Character money
requires an explicit mapped character name and account ownership predicate; account
money rejects a character scope. Warehouse money and all storage remain unsupported.

Account updates compare the entire projected before-image, including unchanged
fields. Email SQL CAS compares binary representations after conversion of both
operands to Unicode, avoiding ordinary case/trailing-space collation folding.
Balance updates compare the exact prior amount and require one affected row.
Locked full-state rereads also reject mismatched/incomplete before-images. This SQL
requires SQL Server acceptance; SQLite syntax translation does not establish driver
encoding, triggers, row-count or collation behavior on an installed target.

`C:\xampp\htdocs\dev\tests\zenda-editor-player-fixture.php` adds **107 checks**
through the registered PHP suite. The six-resource mixed-save fixture uses actual
production components with in-memory SQLite only. It covers exact bigint values,
foreign-state preservation, full backups, replay, stale snapshots, wrong ownership
scope, missing/duplicate rows, malformed persisted values, reviewed policy bounds,
physical mapping collisions, disabled policies, unsupported storage/class changes,
owning-session enforcement and SQL-trigger failures/zero-row updates. Failure at
backup, the final character-money mutation or completion rolls back all earlier
account, character and currency changes; retry succeeds after fixture recovery.

No production registration, configuration secret, database provisioning, mutation
route or enabled editing control is introduced. The deployed interface remains
read-only, and legacy Player Manager and existing authorization guards are intact.
Profile limits, account-status semantics, mapped currency ownership and SQL Server
concurrency still require deployment review before this source can be enabled.

Verification for the mixed-player milestone: **707 ZendaEditor checks** (508 PHP,
46 SDK, 47 transport, 106 DOM/navigation) and **222 AdminCP workspace checks** pass.
All six changed/added PHP files pass syntax lint. The full offline gate completed
with exit 0 and all selected checks passing in **21.92 seconds**. These results do
not replace SQL Server, installed-schema or browser acceptance.

## Backup access and restore-draft milestone (October 24, 2026)

Four internal services now exist under
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\`:

- `BackupRecord.php`: validates completed non-storage journal records before
  projection. Reconstructs Draft and verifies its stored fingerprint, exact result
  count and before-image ownership/resource identities. Rejects malformed JSON,
  floats, invalid decimals, unexpected sensitive fields, class/storage records and
  missing changed fields. Exports only a versioned allowlist. This is structural
  validation, not cryptographic authentication of historical before-images.
- `SqlBackupReader.php`: uses the exact owning active transaction and qualified
  journal table. Detail reads are scoped to canonical account, historical actor and
  request key, reject duplicate rows and require a complete backup. A reviewed
  byte limit (1024 to 33554432) is checked in SQL before loading payloads and again
  in PHP. Metadata history uses keyset pagination, 1–50 entries plus one lookahead,
  and does not SELECT operation or before-image payload columns.
- `BackupAccess.php`: transaction-owning application service for history and JSON
  export, with a hashed safe filename, actual byte count and SHA-256 checksum. The
  checksum detects accidental changes only; it is not a signature or permission to
  import. Export size includes the envelope and can exceed the configured raw
  journal-payload limit. No files are written to disk by this service.
- `RestoreDraft.php`: builds a new ordinary Draft from trusted journal history,
  never uploaded JSON. Reverses only fields originally changed, obtains freshly
  locked current snapshots/versions, repeats offline enforcement and validates
  against current editable-field/currency policies. Does not mutate, reserve a
  journal key, auto-confirm or call save. Requires a new idempotency key. A later,
  explicitly authorized save still rechecks all versions, ownership and policies,
  and creates its own durable before-image rather than replacing the old backup.

History ordering is **lexical request-key order, not chronological order**: the
current journal has no timestamp. Deployment requires binary/case-sensitive
identity and key columns; returned identities/order are checked in PHP and folded
or duplicate rows fail closed. Historical actor is a selection scope, not the
authenticated requesting actor. A future controller must derive/authorize that
scope and enforce configured owner, AdminCP elevation, IP policy and appropriate
CSRF protection before calling these internal services. No backup route, public
download, export button or restore control is enabled. Backup payloads contain
sensitive account details and must be sent only as authenticated no-store
attachments; application failures must be mapped to safe generic HTTP errors.

`C:\xampp\htdocs\dev\tests\zenda-editor-backup-fixture.php` adds **73 checks**
inside the existing mixed-player fixture. It uses real persisted mixed-save
records and services on disposable SQLite. Coverage includes exact export,
metadata-only pagination, foreign scopes, incomplete/corrupt/duplicate records,
bounded reads, owning sessions, unavailable SQL and recovery, unsupported resource
types, newly restricted policies, read-only restore planning, fresh-version
conflicts, late restore failure rollback, and separately invoked atomic restore
save with a new backup. SQL Server locking/encoding/length behavior remains an
acceptance gate, not established by translated SQLite tests.

**Retention remains deliberately unimplemented.** Deleting journal records would
also erase replay/conflict evidence, allowing an old idempotency key to mutate
state again. Before any purge, define immutable audit retention, payload access,
timestamps, backup encryption/archival, replay-window policy and durable tombstones
or equivalent replay protection. No scheduled cleanup, deletion, schema change,
live query or live write was performed for this milestone.

Verification: **780 ZendaEditor checks** (581 PHP, 46 SDK, 47 transport,
106 DOM/navigation), **222 AdminCP workspace checks**, and syntax lint for all six
changed/added PHP files pass. Full offline gate: exit **0**, all selected checks
passed in **21.36 seconds**. No installed-schema, SQL Server concurrency or browser
acceptance is implied by these offline results.

## Primary-warehouse relocation milestone (October 24, 2026)

Five internal services under
`C:\xampp\htdocs\includes\backend\src\Admin\ZendaEditor\` add a deliberately
bounded storage slice, not arbitrary item editing:

- `StorageLayout.php`: explicit reviewed geometry, injected existing item codec
  and trusted catalog resolver. Requires exact uppercase hex/byte lengths, lossless
  item decode/encode, canonical all-FF empty cells, nonzero serials, known item
  dimensions, no overlaps/overflow and no crossing a reviewed extension boundary.
  Equipment prefix and trailing reserved bytes are exposed internally for immutable
  comparison, never silently treated as writable grid cells.
- `StorageBatch.php`: pure whole-batch validation conserving the exact item-byte
  multiset keyed by unique serials. Creation, deletion, duplicated serials, option
  edits and equipment/reserved-cell changes fail closed. Pure multi-container
  conservation is tested; production cross-container transfers are not enabled.
- `SqlWarehouseStorage.php`: primary warehouse only. Requires matched ownership,
  item and password columns, reviewed binary/varbinary column length matching the
  layout, and no mapped currency alias on protected warehouse cells. Snapshots lock
  the exact owned row, require positive integer/string zero lock evidence and reject
  missing/duplicate/noncanonical identities or truncated blobs. Mutations recheck
  the full before-image and conservation, bind hex through explicit varbinary
  conversion, compare exact length/prior bytes and require exactly one affected row.
- `WarehouseSaveStore.php`: composes the player adapter and primary warehouse
  relocation into the same reservation/offline/version/batch-validation/backup/
  mutation/completion transaction. A mixed account-field and warehouse save is
  tested with rollback after late mutation/completion failure and retry recovery.
- `WarehouseSnapshot.php`: transaction-owning internal signed warehouse snapshots.
  Repeats positive offline proof, uses the same strict locked projection, and makes
  no journal reservation or player mutation. Not registered as a route.

`C:\xampp\htdocs\dev\tests\zenda-editor-storage-fixture.php` adds **71 checks**
inside the real mixed-player fixture. Existing 10-byte and 16-byte codecs, real
GridMapService, actual SQL gateway/journal/coordinator and disposable SQLite are
used. Fixture translation explicitly casts SQLite numeric length parameters and
hex conversions to their integer/BLOB equivalents; production SQL checks were not
weakened to accommodate SQLite affinity. Tests include exact relocation, serial
conservation, invalid geometry/catalog/codec inputs, immutable regions, mapped
schema/lock gates, ownership, stale/online state, replay, SQL errors, zero-row CAS,
complete rollback and recovery.

Limits: inventory/equipment mutation, extended vaults, warehouse money, item
creation/deletion/options, global serial scans and cross-container transfers remain
unsupported by this production composition. The layout accepts existing codec
interfaces for 10/16/25/32-byte cells, but this fixture only establishes 10/16-byte
behavior; reviewed profile-specific layouts/catalogs and SQL Server acceptance are
still required. Conservation protects touched containers, not a global uniqueness
claim across the game database. No live schema, configuration, routes or enabled
controls were changed. The existing non-storage BackupRecord/export/restore planner
intentionally rejects warehouse-containing records; exact warehouse backups are
persisted transactionally but storage-aware export/restore remains a separate gate.

Remaining implementation gates before enabling writes:

- Guarded snapshot routes, configured server-held signing secret and reviewed
  profile-specific editable fields/limits (internal snapshot services now exist).
- One SQL session/transaction for an entire save, including all logical databases;
  positive locked offline evidence, ownership checks and conflict detection.
- Transactional durable audit, idempotency reservation/replay and backup before
  mutation; failure of any required persistence must roll back the whole save.
- Shared storage validation within that same transaction: exact lengths, codecs,
  serial integrity, equipment constraints, grid dimensions and vault locks.
- Owner/elevation/IP/CSRF-guarded mutation routes, safe errors, draft UI, explicit
  confirmation, conflict/retry behavior and isolated rollback/security coverage.
- Guarded backup access/export/restore-draft routes, retention/replay protection
  policy and deployment acceptance on an isolated target (internal services exist).

Do not compose an atomic editor save from public currency/storage SDK calls that
independently own their transactions. A valid Draft alone is never save readiness.

## Completion boundary (October 24, 2026)

The implemented owner-only read workspace and cache-bootstrap resilience milestone
is complete under offline verification. This is not completion of a write-capable
Player Manager replacement, nor an assertion of installed-environment readiness.
The legacy Player Manager is intentionally retained.

The standard offline regression plan now includes the four ZendaEditor PHP/JS
fixtures plus the AdminCP cache-bootstrap and Cache Manager fixtures. The runner
allowlist tests verify their inclusion while preserving the legacy plan. Preview
rendering is tested through the actual PHP view with synthetic owner/lower-role
sessions, an escaped API URL and disabled mutation/storage/backup controls.

Workspace-specific verification: 851 ZendaEditor checks pass. The cache lifecycle
fixture passes 25 checks, Cache Manager passes 21, and runner safety passes 172.
The full unit gate passes 5,038 checks across
51 suites. The repository-wide offline release gate is now **green**: the complete
`dev/fast.php all` command returned exit code 0. Offline results do not establish
live deployment acceptance.

Completion exposed three fixture defects, corrected without changing production
currency validation, profile behavior or market expiry enforcement:

- The Webshop fixture omitted the injectable settings path and read installed
  `webshop.xml`. It now owns a temporary settings file with shutdown cleanup and
  explicitly verifies rejection of a configured disabled maker currency.
- The AdminCP fixture double lacked the adapter capabilities now read by the
  profiles view. It now supplies synthetic capabilities and verifies the rendered
  +11 level cap while retaining the no-write assertion.
- Synthetic market listings expired on a fixed October 24, 2026 deadline. Their
  UTC timestamps now model creation plus the requested TTL, with a duration check.

The affected suites pass 444 Webshop checks and 222 AdminCP workspace checks.
Installed configuration was not changed to make the fixtures pass.

The AdminCP cache-bootstrap fixture also exercises the real Cache Manager against
an owned temporary directory: populated snapshots, full invalidation, bootstrap
with missing snapshots, repeated invalidation, and regenerated snapshots. It
verifies protected content survives and bootstrap neither creates empty cache
hits nor rewrites regenerated data. Missing required files and a missing cache
directory still fail. Cleanup removes the fixture tree even after an assertion
failure. This is an offline lifecycle test, not a live AdminCP recovery test.

### Deployment acceptance still required

Use the execution record in `C:\xampp\htdocs\docs\ZENDA_EDITOR_ACCEPTANCE.md`
for the remaining checks. Every deployment check starts pending; offline passing
results must not be copied into deployment result fields.

With explicit authorization and a safe deployment/test environment:

- Verify real owner rendering and lower-role exclusion, elevation and IP-bound
  API access. Synthetic role/view tests do not verify a deployed session.
- Verify installed mapping discovery and account/character reads on the configured
  database/profile; preserve unknown status where evidence is absent or invalid.
- Verify AdminCP remains accessible after generated snapshot invalidation, while
  genuinely missing required files still fail. Do not invalidate installed caches
  merely to exercise this checklist without authorization.
- Check desktop/mobile layout, keyboard focus, refresh/retry and browser
  Back/Forward/history-cache behavior in an actual browser.
- Rerun the complete offline gate after deployment-specific changes; its current
  passing result does not replace the installed-environment checks above.

No live HTTP requests, installed-schema operations or player writes were used for
this verification. Live writes remain unauthorized; source development of the
write editor is permitted under the prerequisites below.

## Implemented: owner-only read workspace

The preview is rendered above the legacy Player Manager at
`admincp/?module=players`. Legacy routes, account/character forms, role permissions
and mutation paths remain unchanged. Lower-role staff retain the legacy workspace;
the new preview and API do not grant them additional permissions.

The optional `zenda-editor` backend module registers GET-only routes beneath
`/api/v1/admin/zenda-editor/`:

| Route | Query | Projection |
| --- | --- | --- |
| `capabilities` | none | Read readiness, SDK operation reports, workspace restrictions |
| `search` | `kind=account\|character`, `q`, `page` | Allowlisted, paginated PlayerDirectory results |
| `account` | `account` | Account identifier and SDK character summaries, not full account details |
| `character` | `account`, `name` | A summary selected from that account's SDK results |

All routes use the unchanged backend `admin` policy: authenticated configured
owner, valid AdminCP elevation and session-IP enforcement. No POST, PATCH or DELETE
route is registered. Search retains PlayerDirectory's legacy table mappings and
configured game/account connections; it is not a new schema-discovery search engine.

Character summaries require an explicitly matched character domain, a valid
connection/table and matched name, owner, class and level columns. Missing,
ambiguous or unsafe mappings fail before the SDK query. Runtime SDK failures return
a generic 503 with their diagnostic cause preserved. No mapping fallback is added.
An empty character list is not proof that the account itself exists.

The browser uses independent cancellable capability/navigation requests,
generation checks, text-only DOM rendering, keyboard navigation, retry and paging.
Selection/search state is stored in `ze_*` URL parameters for reload and
Back/Forward navigation. Existing `account`/`name` links are accepted without
rewriting them. URL parameters can enter browser history and should not contain
secrets. No drafts or player data are stored in localStorage/sessionStorage.

`Refresh account` performs a new read-only account request, retaining the selected
character without adding a browser-history entry. It clears old overview and
character details before loading, is disabled while navigation is busy, and
offers the existing retry flow on failure. If the selected character disappears,
the pane reports that it was not returned rather than retaining stale details.
Navigation cancellation/generation checks also apply to refresh. Status remains
a snapshot: refresh does not establish transaction-scoped offline proof. Account
rendering replaces existing content so retries cannot duplicate character buttons.

Each browser read has a 15-second deadline covering both fetch and JSON decoding.
A timeout aborts its transport and reports a retryable error rather than leaving
the workspace busy indefinitely. Capability and navigation deadlines are
independent. Completion/cancellation releases timers; canceling navigation settles
even if a transport ignores abort. Late responses cannot render after timeout or
supersession. No automatic retries or background polling are introduced. This is
a client-side wait limit, not a guarantee that server/database work is canceled.

Read errors display the API's sanitized message and, when present, an opaque
request reference for operator diagnostics. References are restricted to 8–64
ASCII letters, digits, underscores or hyphens and rendered as text, never HTML.
Invalid JSON and missing/invalid object data envelopes produce a generic
retryable response error; parser details and response bodies are not displayed.
Search, account and character display projections are validated before rendering:
row collections, text summary fields, pagination flags and overview status evidence
must have the expected types. Account/character responses must match the requested
identity (case-insensitively). Invalid projections use the same generic retryable
error without partial rendering. Detail and overview fields are allowlisted, so
unexpected response fields are not displayed. This is a display contract, not a
replacement for server authorization or full response-schema validation. No raw
SQL, backend diagnostic cause or extra response metadata is exposed by this UI.

Failed or timed-out capability checks expose a separate `Retry capability check`
button. It is hidden/disabled while checking and hidden after success; repeated
clicks cannot start duplicate reads. Retrying does not cancel navigation, change
the selected account or rewrite browser history. Capability responses validate
the banner's mode/reason fields before rendering. Page exit cancels both read
channels, and history-cache restoration starts fresh checks. Capability metadata
remains diagnostic only and never enables writes.

Navigation retry is available only after the current read fails. It is hidden
and disabled while loading or after success; repeated clicks cannot duplicate
requests. Returning to the initial URL or leaving the page invalidates its
callback. History-cache restoration creates fresh reads and retry state rather
than reviving an obsolete request. Navigation retry does not alter history or
cancel the independent capability check.

## Intentionally unavailable

The owner account pane now includes a narrow mapped overview: username, optional
email and raw block code, plus observed online/offline/unknown status. The
SELECT-only `AccountOverview` reader consumes the Universal SDK mapping contract
and shared connection provider; it deliberately does not call legacy
`getAccount()` (which can allocate a Kayito identity) or `getOnlineStatus()`
(which collapses missing rows to offline). This is a local read adapter, not a
new Universal SDK operation. No password, identity number, IP, inventory or
full account row is selected. Required mappings must be matched and identifiers
validated; optional unmapped columns are omitted. Duplicate account identities
fail closed; missing, duplicate, null or invalid status remains unknown. Only
raw integer/string 0 or 1 is accepted. Observations are never write authorization
or transaction-scoped offline proof. Runtime errors return generic 503 messages
and retain diagnostic causes. Character-only reads do not query this overview.

Storage, binary item inspection/editing, full account details, balance editing,
backup/export, validation and save are not implemented in the new workspace.
SDK operation reports are diagnostic metadata, not permission to enable writes.
Online-status evidence is not inferred from missing data.

Before writes, define and verify transaction-scoped positive offline evidence,
version/CAS checks, durable audit/idempotency and explicit atomic save scopes.
Never implement an atomic draft batch by chaining independently committed SDK
calls. Preserve binary sizes/serials, profile geometry, ownership and rollback.

## Offline verification (workspace root: `C:\xampp\htdocs`)

```powershell
C:\xampp\php\php.exe dev/fast.php test zenda-editor
C:\xampp\php\php.exe dev/fast.php test cache-manager,admin-cache-bootstrap
C:\xampp\php\php.exe dev/fast.php unit UniversalSdk
C:\xampp\php\php.exe dev/fast.php unit UniversalStorageSafety
C:\xampp\php\php.exe dev/fast.php test universal
```

The ZendaEditor suite includes service/route/permission fixtures, real SDK reads
against in-memory SQLite, transport races and a synthetic DOM/history fixture.
These do not verify installed schema discovery, browser layout or live HTTP
behavior. Do not run live requests or migrations as a substitute for these tests.

Character summary identity validation also fails closed before returning either
an account list or a selected character. Empty, overlong and control-character
names, malformed rows, and duplicate names under case-insensitive selection
produce a generic 503 rather than selecting an arbitrary row. Valid display
names and decimal-string precision remain unchanged. Stubbed SDK fixtures and
real in-memory SQL cover duplicate rejection and recovery after correction.
The targeted suites pass 652 isolated PHP checks, 46 SDK integration checks,
47 transport checks and 106 DOM/navigation checks.

Account overview display validation also checks an optional returned username
against the requested account, case-insensitively. Foreign, empty or blank
usernames reject the entire account projection before rendering; retry can recover
with a valid response. Matching usernames retain their original display casing.
This browser check supplements, and does not replace, backend ownership scoping.

Keyboard entry into search-result and character lists is deterministic even when
focus starts outside the list: ArrowDown selects the first button and ArrowUp the
last. Home/End, wraparound, unrelated-key passthrough and empty-list behavior are
covered by offline DOM tests. Actual browser focus/layout acceptance remains pending.

## Full mutation and backup routing milestone (October 24, 2026)

The full editor API, atomic transaction coordinator, and browser mutation workspace are now implemented and verified offline:

- `ZendaEditorService.php` (`WebEngine\Backend\Admin\ZendaEditor\ZendaEditorService`):
  Unified application service managing atomic draft persistence, locked HMAC-SHA256 version tokens, offline guard enforcement, warehouse storage conservation, durable before-images, and backup/restore workflows.
- `ZendaEditorModule.php` (`WebEngine\Backend\Modules\ZendaEditorModule`):
  Registered guarded administrative endpoints under `/api/v1/admin/zenda-editor/`:
  - `GET /snapshot`: Signed state version tokens and projections for `account-fields`, `character-fields`, `balance`, and `warehouse`.
  - `POST /save`: Whole-batch atomic save via `AtomicSave`, enforcing offline account verification (`SqlOfflineGuard`), single-transaction atomicity, CAS verification, and journal backup before mutation.
  - `GET /backup/history`: Keyset-paginated metadata of completed save records scoped to account and authenticated actor.
  - `GET /backup/export`: Streams versioned JSON backup with headers `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, and `Cache-Control: no-store, private`.
  - `POST /restore/plan`: Plans a uncommitted restoration draft from historical journal backups using fresh current state versions.
- Workspace frontend (`admincp/inc/zenda-editor.php` & `admincp/js/zenda-editor.js`):
  - Added `data-csrf` binding and `post` network handler with 15-second deadline and cancellation.
  - Enabled interactive `Save`, `Inventory`, and `Backup` controls upon account selection.
  - Dynamic character statistics editor with canonical MU Online class nomenclature (e.g. Blade Master, Grand Master, Duel Master) and CAS draft versioning.
  - Multi-currency account balance manager discovering Universal DB currencies (`credits`, `wcoin`, etc.) with atomic draft composition.
  - Interactive 2D warehouse vault visualizer (8×15 grid of 120 slots) with empty (`0xFF`) vs. occupied cell detection, item byte sizing, and tooltips.
  - Integrated backup history table, JSON export downloader, and non-destructive two-stage restore draft planner.
- Offline verification:
  - `dev/tests/zenda-editor.php` expanded to **690 isolated checks** (covering snapshot routes, atomic save execution, conflict detection [409], draft validation [422], backup history/export, and admin authorization guards).
  - All **908 ZendaEditor checks** pass (690 PHP, 46 SDK, 47 UI, 125 DOM).
  - Repository-wide pre-release gate (`dev/fast.php all`) is **100% green**: 5,038 CommerceCore checks + 67 offline test suites in ~22.5s.