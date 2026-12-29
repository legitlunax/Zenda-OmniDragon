# SDK maintenance execution and persistence boundary — 2026-10-30

## Delivered operation

The former Commerce Core Admin BulkMaintenance implementation now lives at
`C:\xampp\htdocs\includes\backend\src\Commerce\Maintenance\BulkMaintenance.php`.
It coordinates confirmed catalog clearing, product/package removal, Webshop
listing removal, channel disabling, Workshop recipe removal and Player Item Market
cancellation through existing domain operations. Existing pack/lottery/gift actions
retain their original providers and behavior.

`Database/Universal/Commerce/Persistence/MaintenanceRepository` owns snapshot SQL,
audit readiness and summary audit persistence on the supplied website connection.
The operation no longer issues raw SQL. GlobalCatalogSchema and the shared
confirmation trait now have SDK implementations too. Former files are aliases;
production schema/confirmation consumers, Workspace dispatch and bulk UI metadata
use canonical SDK names.

## Safety and transaction boundaries

- Confirmation and allowed module/action pairs are checked before persistence.
- Audit actor/address now validate before destructive API execution, avoiding a
  predictable audit validation failure after a separately committed domain action.
- Full configured-catalog clear retains its existing outer transaction: the clear
  and summary audit share the session and roll back together on audit failure.
- Market snapshots include every active offer, without public browse page caps;
  each cancellation retains its domain offline/ownership/item-return transaction.
  Domain refusals count as blocked; unexpected failures propagate.
- Product/package snapshots likewise have no page cap. Referenced definitions
  remain protected by existing domain deletion rules. Recipe removal uses the
  existing SDK recipe repository and its deletion contract.
- Other bulk actions retain per-domain commits plus a later summary audit, not an
  atomic batch. Later failures can leave earlier actions committed. Configuration
  packs cannot be rolled back by the website SQL transaction. This work does not
  claim to solve those existing cross-resource/partial-completion limitations.
- Channel authorization and CSRF remain at protected entry points. This SDK
  operation does not independently grant an owner role. No new permissions or
  editor writer were introduced.
- Existing PlayerStorage/UniversalStorageEngine, byte/serial integrity, warehouse
  packing, offline checks, CAS, prices, idempotency and queued codec fingerprints
  retain their existing mechanisms.

## Verification

- New SDK ownership/maintenance suite: **29 checks** for aliases, laziness,
  preflight refusal, unchanged stores, transactional clear/audit rollback,
  market delegation/refusals, full snapshots and repository transaction enforcement.
- `dev/verify.php`: **8,058 checks / 150 portable isolated suites**, all selected
  offline PHP/Node fixtures and **18 UI-kit contracts** passed.
- Separate editor storage **9**, visual **19**, SDK composition **162** passed.
- **19 changed/new PHP syntax checks** passed.
- Previous total 8,040 plus 29 new checks minus 11 dynamic source assertions after
  the schema implementation became an alias gives 8,058; no suite was removed.
- Initial full verification identified the confirmation trait placed among item
  gateway contracts, whose established migration contract expects same-path legacy
  identities. Relocated the trait beside maintenance, preserving its historical
  Admin identity without weakening that ownership test. Final verification passes.

Evidence, before snapshots, caller map, final hashes and logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-maintenance`.

## Remaining

Not full Commerce Core retirement. Remaining admin/setup/import consumers,
profile-derived compatibility/resources, inert reporting and other persistence
compatibility references still require migration. Profile-free candidates without
a saved seed and persistence-level setup concurrency remain open. Community
Rewards remains behind this priority.

Four external-catalog suites NOT RUN; browser integration, live SQL Server and
deployment acceptance remain unverified. No installed configuration, live SQL/HTTP,
provider, migration, activation or global cutover actions were performed.