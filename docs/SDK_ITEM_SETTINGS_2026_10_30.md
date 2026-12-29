# SDK item settings and recipe operation ownership — 2026-10-30

## Delivered

- SDK `Commerce/ItemCommerceSettings` owns settings read/cache/save sequencing.
  `ItemCommerceRuntime::settings()` and `saveSettings()` delegate to this one
  operation; Bootstrap delegates to the same runtime. No second configuration
  writer, service registry or activation path was introduced.
- Four implementations (`Settings`, `MarketSettings`, `WebshopSettings`,
  `GameplayProfiles`) now live in `includes/backend/src/Commerce/Config`.
  Former Commerce Core files are compatibility aliases. Production callers,
  diagnostics, admin workspaces and interface types use canonical SDK names.
- Workshop recipe validation and template import now live in
  `includes/backend/src/Commerce/Recipes/RecipeRepository.php`. Its persistence
  remains inherited from the existing SDK repository and owning transaction.
  The previous repository is an alias, not a competing import implementation.
- Preserved installation-relative Webshop XML location after the deeper move.
  Preserved profile vocabulary/defaults as migration behavior, not a claim of
  profile-free runtime compatibility. GameplayProfiles still uses retained
  WebshopWorkspace input helpers; this is an explicit remaining dependency.

## Safeguards and intentional change

Retrieved settings that fail validation now refuse instead of silently falling
back to a different file configuration. Invalid JSON also propagates. Refused
loads do not cache a result and can retry after correction. Unavailable bootstrap
database reads retain the prior file fallback; this work does not eliminate that
compatibility path.

Save still validates format evidence and active-draft authority first. Activation
still requires reviewed website schema, compatibility diagnostics and adapter
writability. Disabled drafts remain saveable without requiring adapter activation.
Settings and audit use the same website connection and transaction. Failed audit
rolls back settings and prevents file mirroring. After database success, file
mirroring remains best-effort, preserving the prior behavior. Successful saves
invalidate the settings cache.

Game writers were not replaced with new SQL: editor writes still use existing
PlayerStorage/UniversalStorageEngine authorization, offline checks, ownership,
CAS and byte/serial/packing enforcement. Economy prices, queued codec identities,
idempotency and rollback behavior remain unchanged.

## Verification

- New settings ownership/lifecycle suite: **31 checks** (success, refusal, retry,
  caching, unchanged files, schema gate, audit rollback and same-session commit).
- `dev/verify.php`: **7,939 checks / 147 portable isolated unit suites**, all
  selected offline PHP/Node fixtures and **18 UI-kit contracts** passed.
- **34 changed/new PHP syntax checks** passed.
- Separate fixtures: editor storage delegation **9**, visual contracts **19**,
  SDK mechanism composition **162** checks passed.
- Initial post-transfer baseline was 7,908 / 146, before adding these 31 checks.
  The previous handoff reported 7,995: 87 fewer dynamic source assertions are
  generated after five implementation files became short aliases. No unit suite
  was removed or skipped beyond the existing portable runner exclusions.
- Four external-catalog suites NOT RUN. Browser integration, live SQL Server
  credential login and deployment acceptance remain separate unverified gates.

## Not complete retirement

Configuration ownership is transferred, but admin workspaces, setup/discovery/
import, trusted codec/serial registries, profile resources and remaining
persistence compatibility consumers still need migration. Profile-free candidate
creation without an explicit saved seed remains open. Community Rewards stays
behind the user-prioritized SDK replacement.

No installed configuration, live HTTP/SQL, provider, migration, activation or
global cutover actions were performed. Workspace has no Git repository.

Evidence, before snapshots, ownership/caller inventory, final manifest and logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-settings`.