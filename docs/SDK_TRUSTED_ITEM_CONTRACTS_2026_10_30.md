# SDK trusted item contract loading — 2026-10-30

## Working operation transferred

`WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts` now owns
loading and structural validation of reviewed codec layouts and serial allocator
contracts. Canonical PHP resources live beside it under `Resources`. Both files
are byte-for-byte copies of the inspected deployment resources: no fingerprint,
evidence, approval, layout identity or binary semantics were changed.

Runtime item commerce, mapping validation, editor ItemCodecFramework, Kernel
commerce setup composition and the approval CLI use this SDK operation. The
adapter uses the same allocator structural validator for injected deployment
contracts. No second registry loader or approval writer was introduced.

Historical Commerce Core resource paths forward to the SDK loader for existing
callers. SDK production callers do not read those compatibility paths. Authored
deployment extensions must now be maintained in the canonical SDK resources;
editing a forwarding file is not a supported way to authorize SDK writes.

## Refusal and preserved behavior

- Missing, linked, non-array, malformed or unparsable SDK resources refuse.
  Optional editor deployment roots select the SDK resource directory under that
  root, never an old Commerce Core registry fallback.
- Loading never writes configuration, persists approval or caches a refusal.
  Corrected source can retry. Empty explicit arrays grant no approval.
- Historical generated allocator records never enter the trusted loader. Existing
  ApprovalReview inert-record reporting still reads the historical generated file
  to count/display it, not to authorize allocation. That reporting dependency is
  retained and not claimed retired by this transfer.
- Known allocator hash/profile/width/result-column mismatches, missing procedure
  refusal and existing explicit unsafe-override rules are unchanged.
- Unknown layouts remain opaque/read-only. Unreviewed 25-byte cells retain opaque
  extensions and cannot encode. Reviewed 32-byte codecs preserve 64-bit serials,
  exact byte lengths and round trips; unexpected tails still refuse.
- Existing PlayerStorage/UniversalStorageEngine remains the editor writer.
  Authorization, CSRF, ownership, offline enforcement, transactions, CAS, packing,
  prices, idempotency, rollback and durable queued codec identities were not
  replaced or bypassed.

## Evidence and verification

Evidence root:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-trusted-contracts`.

- New SDK trusted contract suite: **64 checks**.
- `dev/verify.php`: **8,003 checks / 148 portable isolated suites**, selected
  offline PHP/Node fixtures and **18 UI-kit contracts** passed.
- Separate editor storage **9**, visual **19**, SDK mechanism composition **162**,
  setup administration **36** and approval review **27** checks passed.
- All **13** changed/new PHP files passed syntax validation.
- Registry source SHA-256 parity checked against before snapshots.
- Initial test run failed because its synthetic 25-byte sample used invalid
  reserved base-item bits. Replaced the fixture base with real codec output;
  production codec behavior was not changed. Final verification passes.
- Four external-catalog suites NOT RUN. Browser integration, live SQL Server
  credential login and deployment acceptance remain unverified separate gates.

## Remaining retirement work

This completes SDK ownership of trusted-contract loading, not all Commerce Core
retirement. Admin workspaces, setup/discovery/import, profile resources, inert
generated-record reporting and remaining persistence compatibility consumers
still need migration. Profile-free commerce candidate creation without an explicit
saved seed remains open. Community Rewards remains behind this priority.

No installed configuration, live HTTP/SQL, provider, migration, activation or global
cutover actions. Workspace has no Git repository.