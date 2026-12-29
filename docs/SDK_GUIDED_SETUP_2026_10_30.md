# SDK guided setup execution — 2026-10-30

## Operation and caller transfer

The complete former Commerce Core Admin EasySetup implementation now lives at
`C:\xampp\htdocs\includes\backend\src\Commerce\Setup\GuidedSetup.php`.
It owns setup sequencing: option/revision checks, mapping discovery, declared
settings, exact-layout approval preservation, preview, migration ordering,
compatibility/serial/catalog readiness, active-configuration preservation and
the final call to the existing settings writer.

The retained admin Workspace dispatches directly to this SDK operation. The old
EasySetup file is a class alias only. SDK setup has no Commerce Core implementation
imports, raw SQL, new writer, registry mutation or parallel activation authority.
Existing channel authorization and CSRF remain with the protected entry point.

## Behavior and deliberate safeguards

- Existing behavior preserved: preview does not migrate, approve or save; unchanged
  setup does not rewrite settings; blocked candidates do not replace active
  configuration; discovery never grants codec or serial proof; final activation
  still passes existing readiness checks and the shared settings writer.
- Explicit declared settings now validate before discovery. Invalid declarations
  or unsupported approval evidence refuse without migration or persistence.
- Settings are compared against the operation's initial snapshot after discovery
  and again before save. Observed changes refuse rather than overwrite them.
  Comparison ignores associative key ordering, matching existing layout logic.
- These are defensive observed-state checks, NOT a cross-process atomic CAS.
  The runtime settings service is request-cached, so external database/file changes
  are not necessarily visible to these rechecks. This transfer does not solve that
  persistence-level concurrency limitation or claim universal draft CAS replacement.
- Completed explicit migrations may remain applied after a later failure. This
  existing partial-completion behavior remains stated in error messages; setup
  does not pretend settings and database DDL form one atomic transaction.
- The optional historical serial-registration callback remains for compatibility.
  Production Workspace still supplies its retired-approval refusal; no automatic
  allocator registration or procedure installation was re-enabled.
- Existing commerce and editor game writers are unchanged: ownership, offline
  checks, transactions, CAS, item bytes/serials/packing, prices, idempotency,
  queued codec identities and rollback retain their existing authority.

## Validation

- New `SdkGuidedSetupTest`: **37 checks** for ownership, ordering, activation,
  idempotent rerun, preview, stale revisions, invalid declared settings, observed
  configuration changes, retry, failures, unchanged settings and active preservation.
- Existing guided setup fixture: **98 checks**, including historical alias callers.
- `dev/verify.php`: **8,040 checks / 149 portable isolated suites**, selected
  offline PHP/Node fixtures and **18 UI-kit contracts** passed.
- Separate editor storage **9**, visual **19**, mechanism composition **162** and
  SDK setup administration **36** checks passed.
- **4 changed/new PHP files** passed syntax validation.
- Initial new fixture incorrectly supplied preset-only fields to strict settings
  validation. Corrected it to use the existing supported settings projection;
  production validation was not weakened. Final verification passes.

Evidence and before snapshots:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-guided-setup`.

## Remaining scope

This is a complete guided operation transfer, not full package retirement.
Retained admin workspaces, profile-based compatibility behavior/resources,
setup/import consumers, inert registry reporting and persistence compatibility
dependencies remain. Profile-free commerce candidate creation without a saved
seed remains open. Community Rewards stays behind this user priority.

Four external-catalog suites NOT RUN. Browser integration, live SQL Server and
deployment acceptance remain unverified. No installed configuration, live HTTP/SQL,
provider, migration, activation or global cutover actions were performed.