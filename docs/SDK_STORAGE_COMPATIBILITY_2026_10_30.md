# Omniversal SDK warehouse and inventory compatibility — 2026-10-30

## Delivered

- `C:\xampp\htdocs\includes\backend\src\Modules\StorageModule.php` now
  delegates inventory, equipment, primary warehouse and extended warehouse reads
  through `omniversalSdk()->playerStorage()` / `PlayerStorageInterface`, not a
  concrete universal engine. Existing session access, account scoping, response
  payloads, authority readiness and null-to-404 handling are preserved.
- The extended-warehouse GET route now reads `vault` from the query string rather
  than request body data, validating the existing 1–255 bounds before storage
  resolution. Its default remains 1. This container page identifier is NOT the
  commerce active-vault identity or its separate 0–1000 switching contract.
- `C:\xampp\htdocs\includes\backend\src\Kernel.php` resolves the commerce item
  catalog inside the dimensions callback rather than while creating PlayerStorage.
  Read-only container access therefore does not require commerce catalog setup.
  Dimension-dependent operations still resolve the existing catalog and fail when
  that dependency refuses; no guessed mapping or new write capability was added.
- `C:\xampp\htdocs\modules\usercp\warehouse.php` resolves the SDK-owned commerce
  API. Its summary passes through the existing `VaultSummary` normalizer so the
  gateway's `vault_id` becomes the `vault_number` expected by page tabs. Inspection,
  item presentation, error handling and vault switching retain their existing
  gateway; login, CSRF and transaction-scoped offline/CAS checks are not replaced.

## Authority inventory and boundaries

PlayerStorage delegates reviewed containers to UniversalStorageEngine; that engine
still owns mapping, ownership, codec/byte integrity, geometry and mutation gates.
The commerce InventoryGateway / MultiWarehouseService owns numbered-vault listing,
inspection and in-game switching, including storage-model-specific behavior and
player-safe item presentation. These are not interchangeable persistence contracts.
This slice migrates entry points without creating a second writer or flattening
their distinct identities. The compatibility diagnostics route still reports the
existing active CapabilityRegistry and adapter metadata; it was not replaced by
an invented SDK readiness projection. Equipment payload shape is unchanged.

## Verification

- New `C:\xampp\htdocs\tests\CommerceCore\Unit\SdkStorageModuleTest.php`: 47 checks
  using a real SDK and a synthetic storage authority. Covers exact account/character/
  vault delegation, all four read routes, query bounds, absent containers, anonymous
  rejection, retained write refusal, lazy catalog composition and vault vocabulary.
- Targeted fast run: 277 unit checks / seven suites, plus three selected fixtures
  (508 multiwarehouse checks, 9 storage delegation, 23 warehouse mapping checks).
- `dev/verify.php`: **8,405 checks / 154 portable unit suites**, selected offline
  PHP/Node fixtures and **18 UI-kit contracts**, exit 0.
- Independent commerce composition: **338 checks**, legacy autoload refused.
- Separate player visual **19**, mechanism composition **162**, commerce Family
  **115** checks pass. Four edited/created PHP files pass direct `php -l`.
- Fast lint selected zero files in this non-Git workspace and is not counted as
  verification; direct explicit-file syntax checks were used instead.

Evidence: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-storage-compatibility`.
Before snapshots of the three existing implementation files precede these edits.
The new test and this handoff have no pre-edit original. Project/delivery entries
are append-only updates; no pristine snapshots of those documents are claimed.

## Remaining gates

This is offline caller/composition compatibility, not deployment certification.
Four external-schema suites remain NOT RUN without authorized artifacts. Browser,
live SQL Server, clean-install and deployment acceptance remain unverified.
Profile-free seedless commerce creation, persistence-level setup concurrency and
remaining profile/host assumptions remain open. No installed settings, game data,
live HTTP/SQL/provider, migration, activation or cutover actions were performed.
No storage algorithm, codec, serial allocator, packing rule or transaction writer
was changed. Broader storage-authority convergence requires a separate behavior
inventory and parity evidence, not treating these distinct contracts as aliases.