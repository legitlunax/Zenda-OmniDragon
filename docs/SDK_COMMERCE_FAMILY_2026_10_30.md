# Omniversal SDK commerce Family foundation — 2026-10-30

## Status: implementation ownership consolidated; deployment completion not certified

The remaining Commerce Core admin, media/security and adapter implementations
identified by the current inventory now have SDK-owned implementations. Commerce
SDK source resolves canonical SDK types rather than historical aliases. An isolated
process loads the canonical commerce tree and composes the runtime/API while
refusing every `ZendaMod\CommerceCore` autoload request. This removes the inspected
package-execution dependency, not every outstanding platform compatibility gap.

This checkpoint does **not** certify that every commerce Family member can start
on an arbitrary or unconfigured deployment. Registered, configured, installed,
capable, enabled and authorized remain distinct. No availability flags or live
configuration were changed to manufacture readiness.

## Delivered ownership

- SDK `Commerce/Admin`: Workspace, FeatureWorkspace, AdminFeatureWorkspace,
  GlobalCatalogWorkspace, WebshopWorkspace, ConfigProfilesWorkspace,
  ComponentReadiness. Retained protected admin routes invoke these canonical
  implementations. This is operation ownership, not a new native Control Center UI.
- SDK `Commerce/Media`: MediaService and GalleryAssetService, joining the already
  owned publisher/maintenance. Gallery lookup depth and Workspace root lookup
  account for the new location; configured destinations remain unchanged.
- SDK `Commerce/Security`: owner/elevation/CSRF Guard, UploadSanitizer, AuditLogger
  and CredentialVault. Existing environment key, encryption AAD, upload contracts
  and channel authorization are preserved.
- SDK `Database/Universal/Commerce/Profiles`: all five existing adapter identities;
  canonical ProfileVocabulary selects them. Profiles are preserved migration debt,
  not newly approved final runtime authority.
- SDK adapter factory and Webshop seed data. ProfileCatalog and WebshopSchema
  read the SDK seed resource; the old seed entry point delegates to that data.
- Canonical contracts, persistence and migration imports replace historical
  references across SDK implementations and production callers. Former moved
  files are type aliases. Bootstrap remains explicit compatibility delegation.
- SDK `MediaRepository` is the single managed alias/audit SQL implementation used
  by both HTTP and byte uploads. It retains UPDLOCK/HOLDLOCK and one owning website
  transaction for alias plus mandatory audit. Invalid audit identity now refuses
  before creating an immutable file. Failed alias commit preserves prior alias
  and content; safe unreferenced immutable files may remain.
- Historical generated-serial reporting uses the requested deployment root and
  observes file presence without executing PHP. Entry count is unknown, not zero.
  Generated records grant nothing. The approvals fixture now owns its historical
  file rather than relying on the installed workspace.
- SDK composition inventory includes `item_commerce` in the commerce group. This
  metadata grants no execution permissions and does not claim runtime readiness.

## Commerce Family consumer map

| Consumer | Existing shared SDK mechanism | Evidence / remaining gate |
| --- | --- | --- |
| Webshop | itemCommerce application, catalog, pricing, economy, storage and delivery | Offline operation suites; deployment schema/codec/serial/currency/offline gates remain |
| Player Item Market | itemCommerce market application and per-listing domain transactions | Escrow/return/settlement and partial maintenance semantics retained; live acceptance required |
| Workshop | itemCommerce application, recipes, codecs, economy and storage | Recipe validation/import and execution safeguards retained; live acceptance required |
| OmniDragon player storage editor | PlayerStorage / UniversalStorageEngine | Existing CAS/ownership/offline/byte/serial/packing writer unchanged |
| VIP Store | API StoreGateway and payments.shop provider, shared currencies | Lazy provider composition proved; payment/provider and deployment acceptance not run |
| Community Rewards | API RewardsGateway, community.rewards/social.rewards/discord.links providers | Lazy primary provider composed; redesign remains queued, not claimed complete |
| Lottery | API LotteryGateway and account.lottery provider | Disabled/uninstalled refusal and existing suites retained; deployment acceptance not run |
| Gift codes | API GiftCodeGateway and account.gift_codes provider | Disabled refusal and existing suites retained; deployment acceptance not run |
| Character Market and other commerce consumers | Existing SDK character/economy contracts and canonical dependencies | Not rewritten or independently certified by this bounded package consolidation |

All four feature gateways bind without resolving providers. Independent checks
exercise disabled/uninstalled store, rewards, lottery and gift providers and verify
only the requested provider resolves. No module is auto-enabled or activated.

## Safety and limitations preserved

Authorization, current owner elevation, complete POST/CSRF forms, account offline
checks inside owning game transactions, item byte/serial integrity, 2D placement,
CAS, prices, currencies, idempotency, queued codec fingerprints and rollback gates
remain existing authorities. This transfer does not add a competing game writer.

Gallery compatibility includes its existing non-normalizable-asset branch and
optional sibling publication. Public file publication can precede a failed managed
alias update. Filesystem and SQL are not one atomic resource. The inherited
UploadSanitizer.storeImage helper and media file creation paths have not been
redesigned into a universal filesystem writer in this pass. MediaRepository owns
alias persistence, not a claim of complete filesystem race safety.

Legacy settings keys, encryption identity, SQL table names, locks, module names and
upstream attribution are retained. Legacy aliases are not removed from disk or
normal backend autoload. Historical exception catches and string-based ancestry
checks require their identities loaded before PHP comparisons; autoload handles
DatabaseOperationException and FeatureWorkspace in addition to earlier contracts.
The independent fixture intentionally bypasses compatibility autoload to prove
canonical implementation composition.

## Verification

- `dev/verify.php`: **8,358 checks / 153 portable suites**, selected offline PHP/Node
  fixtures and **18 UI-kit contracts** pass.
- New ownership and media persistence suites: **258 checks** combined. Covers
  aliases, canonical source dependencies, inert generated PHP non-execution,
  isolated composition, upload parity, identity refusal before filesystem work,
  mandatory audit rollback, old alias/content preservation, integrity refusal and
  stored path validation.
- Independent canonical process: **338 checks**, refusing legacy autoload. This is
  class loading/composition and disabled-provider evidence, not a clean-install
  end-to-end transaction test against every family provider.
- Separate player storage **9**, player visual **19**, SDK mechanisms **162**,
  commerce Family **115**, theme **7**, approvals **28** pass.
- **92 changed/new PHP syntax checks** pass. Webshop multiwarehouse fixture:
  **508 checks** pass.
- Initial failures were historical source/constant expectations, exception/base
  alias loading, one seed relative-path depth, and an approvals fixture relying on
  the workspace's generated registry. Source assertions now inspect canonical
  implementations; behavior/ownership requirements were not removed.

Evidence: `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-commerce-family`.
Includes caller/dependency inventories, ownership map, changed-file list, snapshots,
logs and final SHA-256 manifest. See `snapshot-limitations.txt`: two snapshots were
captured after initial changes and are not represented as pre-edit originals.

## Completion gates still open

1. Profile-free commerce candidate creation without an explicit saved seed; current
   preparation intentionally refuses absent complete settings instead of guessing.
2. Persistence-level cross-process concurrency for setup/configuration. Request
   caching and defensive revision rechecks are not atomic CAS.
3. Final removal of profile-based compatibility authority and inherited host
   assumptions. SDK package ownership alone does not satisfy activated-draft-only
   compatibility or independent clean installation.
4. Four external-schema suites were NOT RUN: the authorized schema-only artifact
   is absent. No replacement schema evidence was fabricated.
5. Browser integration, live SQL Server, provider callback/payment integration and
   deployment acceptance remain unverified. Existing integration safeguards must
   be tested through separately authorized gates before claiming all members run.
6. Community Rewards work remains after the SDK replacement priority; this does
   not claim its feature redesign or native administration is complete.

No installed settings, artwork, game data, HTTP endpoint, provider, migration,
activation or deployment cutover actions were performed.