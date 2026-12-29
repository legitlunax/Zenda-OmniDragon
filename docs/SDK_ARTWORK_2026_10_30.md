# SDK item artwork publication and maintenance — 2026-10-30

## Delivered

SDK `Commerce/Media/ItemImagePublisher` and `ItemImageMaintenance` now own the
complete existing public publication and normalization maintenance algorithms.
Historical `CommerceCore/Admin` files are aliases, not wrappers or second writers.
Runtime composition, ItemCommerceInterface, Bootstrap compatibility return types
and the retained gallery caller use canonical SDK types directly.

The existing SDK normalizer/resolver remain authoritative for image normalization
and lookup. Both transferred executors are byte-identical to their before snapshots
after substituting the namespace. No dependency, upload permission or new endpoint
was introduced. Channel authorization/CSRF and existing editor storage writers
remain unchanged.

## Preserved behavior and limitations

- Public publication normalizes bytes, writes a temporary file, renames it, removes
  shadowed raster extensions of that address, and invalidates resolver assets.
- Invalid addresses, unsupported extension, invalid image decoding or unavailable
  target refuse. `publishNormalized` remains an internal trusted-normalizer-input
  contract; it is not an independent untrusted-upload sanitizer.
- Public maintenance retains historical hyphen/underscore address matching, format
  conversion, dry-run reports and its existing direct file-write behavior. It is
  not upgraded to atomic publisher semantics in this ownership transfer.
- Maintenance filename patterns still accept one/two digit groups rather than
  all groups accepted by the publisher. This pre-existing discrepancy is retained,
  not silently expanded. Direct file symlinks are skipped; no new claim of complete
  ancestor-path confinement or concurrent filesystem safety is made.
- Reports count detected changes, not successful writes. Public maintenance can
  skip failed writes. Managed maintenance reports candidates without an updater,
  invokes the supplied alias updater when applying, and removes the old immutable
  file only when the callback returns an existing replacement. Callback failures
  propagate and preserve that old file. Multi-file work is not an atomic batch.
- Runtime managed callbacks still use the retained MediaService upload/audit path;
  media persistence, upload sanitization and gallery import are NOT retired by this
  change. Caller ownership is distinguished from execution dependency retirement.

## Verified offline

- New `SdkArtworkOwnershipTest`: **41 checks**, including aliases, source ownership,
  canonical callers, shared normalizer, publication bytes/metadata/shadow cleanup,
  refusal preserving existing assets, dry-run/apply semantics, managed callbacks,
  callback failure preservation and repeat stability. Temporary generated images
  and directories only; no installed artwork is modified.
- `dev/verify.php`: **8,099 checks / 151 isolated portable suites**, selected offline
  PHP/Node fixtures and **18 UI-kit contracts** pass.
- Separate theme fixture **7**, editor storage **9**, player visual **19**, SDK
  mechanism composition **162** pass. **9 PHP syntax checks** pass.
- New suite initially exposed a test assertion using native Windows separators
  instead of the publisher's existing normalized path; corrected the assertion.

Evidence, original files, implementation parity, logs, caller/ownership inventories,
final file list and SHA-256 manifest:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-artwork`.

## Remaining

Continue retained MediaService/persistence, gallery import, admin/setup/import
consumers, profile resources, inert generated-registry reporting and persistence
compatibility dependencies. Profile-free creation without a saved seed and setup
persistence concurrency remain open; Community Rewards remains queued.

Four external-catalog suites NOT RUN. Browser, live SQL Server and deployment
acceptance remain unverified. No installed configuration, live SQL/HTTP, provider,
migration, activation or cutover actions were performed. Full retirement is not
complete.