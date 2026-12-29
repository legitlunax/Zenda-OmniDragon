# OmniDragon CMS architecture — independent platform contract

Revision 2.0 — 2026-10-28. Authoritative ownership decisions, not a claim of
completed runtime migration. Supersedes profile-preserving and host-dependent
target language in previous plans. Historical evidence is preserved separately.

## 1. Platform boundary and ownership

OmniDragon CMS is an independent, configurable, modular MU Online website platform.
WebEngine is the migration source, not a required final runtime. Public website,
player portal, administration, API, jobs, installation, upgrades and operations
must be owned by OmniDragon. Incremental replacement is the method, not the end state.

OmniDragon is the parent platform; Omniversal SDK is its sole SDK authority.
Legacy/Commerce/player-editor SDK identities must not own separate contracts,
composition or persistence engines. Preserve retired implementation source in a
non-runtime inspection archive only after behavior and callers migrate. See
`C:\xampp\htdocs\docs\OMNIVERSAL_SDK_RETIREMENT.md` for inspected scope and gaps;
this requirement is not a claim that all direct persistence is already migrated.

| Responsibility | Sole contract owner | Not its responsibility |
| --- | --- | --- |
| Data, schema, mappings, relationships, codecs and persistence | Omniversal SDK and typed gateways | Rendering, authorization grants or all business rules |
| Application execution and channel adapters | OmniDragon API | Second persistence/compatibility engine or automatic HTTP exposure |
| Feature identity, dependencies, lifecycle and requirements | OmniDragon Family | Menu-only enablement or implied authorization |
| Native administration presentation and orchestration | OmniDragon Control Center | Duplicate writers or compatibility registries |

Domain services own business rules and transaction coordination; gateways own
persistence; controllers adapt requests; templates consume prepared data. These
are collaborating responsibilities, not a monolith. Commerce is one domain, not
the platform umbrella. Existing routes, namespaces and IDs may remain transitional
identifiers without defining final ownership.

## 2. Decision: profiles dissolve into drafts

The reviewed, versioned, explicitly activated draft becomes the single server
compatibility authority. It absorbs mappings, logical connection roles, ownership
relationships, behavior integrations, codecs, content, limits and capability
evidence. Secrets stay in protected operational configuration; the draft refers
to dependencies rather than copying credentials.

Profile knowledge may be imported during migration/creation. The activated result
must be self-contained. Runtime presets, vendor-name switches, profile defaults
and hidden profile fallback are not the destination. Retain legitimate existing
server behavior while translating it; do not remove support to remove profiles.
Executable adapters/codecs remain modular code, with explicit versioned selection
and semantics in the contract rather than implicit vendor inference.

Extend `Game\UniversalDraftCreator` and `Game\AutoDraftRuntime`, supported by
`Game\Schema`, `Database\Universal\SemanticMapper`, `UniversalDataAccess` and
`UniversalDatabaseManager`. No MappingResolver class/file exists in the inspected
backend tree; the old planning name is not a requirement to add one. Do not create
another compatibility registry.
Constant-shaped mapping keys, fixed MuOnline/Me_MuOnline aliases, vendor-shaped
behavior values, activation and downstream fallbacks require migration review.
Their existence does not establish that a neutral contract is already complete.

Required lifecycle (target, not a claim about current APIs):

1. Gather bounded schema evidence and explicit operator-supplied semantics.
2. Produce a candidate with provenance, version and unresolved requirements.
3. Validate identifiers, relationships, connections, codecs and operation evidence.
   Discovery alone cannot approve sensitive mutations or password algorithms.
4. Review an immutable revision/diff; explicitly activate through authorized,
   conflict-safe execution. Saving is not activation.
5. Resolve a consistent active revision per operation; reject missing/unsupported
   semantics without profile fallback or mixed-revision execution.
6. Retain prior revisions and define recovery. Metadata rollback cannot undo
   committed economic effects or incompatible database changes.

Unknown, invalid, unsupported, disabled and incomplete are explicit states, not
invented health. Evidence is operation-specific, not a generic capability badge.

## 3. Decision: consolidate authority, preserve behavior

For every overlap: inventory owners, differences and callers; specify the union of
legitimate behavior; choose one owner; migrate adapters/consumers; prove parity,
negative paths and recovery; then retire duplicates. Distinguish intentional
behavior changes from compatibility corrections. Unknown consumers block retirement.

Multiple entry points may share one operation without multiple writers. Distinct
responsibilities, backend implementations and channel checks remain separate.
Aliases delegate, not silently execute another implementation after failure.
Production and fixture-only fallbacks require caller review before retirement.

## 4. Execution, security and invariants

Public web/API, admin HTML/API, callbacks and jobs adapt to shared domain operations
with their own identity, authorization, input, retry and response contracts.
Preserve browser session, owner elevation, bound-IP and CSRF checks; provider
signature/raw-body, replay and durable idempotency checks; explicit job authority
and overlap behavior. A session guard cannot replace webhook verification.
Revision tokens prevent conflicts; they are not authorization credentials.

Family lifecycle must enforce dependencies, required members and pending obligations
at execution. Registered, selected, enabled, capable, available, healthy and
authorized are separate dimensions. Drain/disable needs per-operation review;
a helper does not prove every installed entry point enforces lifecycle.

Offline-account checks belong inside owning transactions. Preserve exact item
bytes/hex, serials, warehouse placement, prices/currencies/VIP/cooldowns/refunds,
rollback, concurrency and transaction ownership. Reads specify null/empty/error,
ordering, qualification, privacy and snapshot/freshness semantics. Do not silently
convert `dB::query_fetch()` successful-empty `null` into synthetic fixture `[]`.

## 5. Present reality and independence proof

All four replacements and draft-authority migration remain partial. Existing
typed gateways, mapped Overview, shell pilot, lifecycle helpers and settings
workflows are bounded foundations, not exclusive execution or independence proof.
Composition metadata does not certify operational readiness.

Independence requires a dependency inventory and isolated clean package that
boots without WebEngine bootstrap/globals/constants, class maps, sessions,
configuration readers, AdminCP, renderer, installer or scheduler. Native replacements
need tested ownership before adapters retire. Namespace renaming alone is not
dependency removal. Use the confirmed stack; upgrades need separate review.

## 6. Document authority and safety

Under `C:\xampp\htdocs\docs\`:

- `OMNIDRAGON_COMPLETE_VISION.md`: destination and product scope.
- `INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`, section 5: ordered queue and gates.
- `INCREMENTAL_OMNIDRAGON_PROJECT.md`: present evidence and continuation.
- `OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md`: inventory seed, not a registry.
- `history\omnidragon-pre-realignment-2026-10-28\`: preserved historical inputs only.

No document authorizes installed HTTP, live SQL/provider actions, installed
configuration changes, activation, global cutover or deployment. Preserve unrelated
local changes. Resolve target conflicts against this architecture and implementation
claims against inspected code and scoped test evidence.