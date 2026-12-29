# Backend autodraft configuration

## Profile-free creation and editing

### Easy Setup / AutoConfigure

### Universal SDK commerce contract

Commerce SQL infrastructure is now owned by
`C:\xampp\htdocs\includes\backend\src\Database\Universal\Commerce`.
The **Import commerce database contract into draft** action (owner-only, revision
protected) copies existing reviewed commerce mappings and format settings into
the draft's `commerce` extension without activation. Conflicting shared SQL
identities are rejected. `POST /api/v1/admin/autodraft/commerce` accepts `revision`
for the same operation. AutoConfigure preserves an existing commerce extension.

With standalone autodraft active, a missing extension blocks Commerce Core's
gateway; legacy module mappings cannot silently take over. Codec and currency
storage consumers also use the SDK-resolved contract. Database and binary
dimensions are checked again, while runtime write gates continue to require fresh
schema, offline, uniqueness, format and allocator evidence on the owning session.

This does not migrate every transaction service's embedded SQL or eliminate the
remaining Commerce settings/codec dependencies. See
`C:\xampp\htdocs\docs\UNIVERSAL_SDK.md` for the precise adoption boundary.

### Easy Setup workflow

The AdminCP universal draft page now starts with **AutoConfigure universal draft**.
No server mode, vendor selection or behavior JSON is required. It scans the two
configured logical databases and prepares an inactive contract with schema-backed
feature flags and detected character slots. Optional named mapping corrections
resolve custom names; unresolved required mappings prevent saving.

Existing standalone behavior/content is retained when available; otherwise the
currently loaded public display content is copied. Fresh installs use neutral
numeric class/map labels without inventing class base stats. Legacy mutations,
class changes and inventory decoding are disabled for newly generated behavior.
Passwords remain configured in Connection Settings, and commerce encoding remains
unconfigured until explicitly reviewed. Schema dimensions are not codec proof.

`POST /api/v1/admin/autodraft/autoconfigure` provides the same flow with `revision`
and optional `mappings`. The installer also uses AutoConfigure when advanced
behavior JSON is blank. Scanning does not install SQL, change balances or activate
the AdminCP draft. Check and explicit activation remain separate steps.

This is a conservative configuration path, not a claim that all third-party
schemas and binary behaviors can be inferred. Missing numeric account identity
(including a pending Kayito addon) still blocks setup and needs explicit handling.

`UniversalDraftCreator` now builds standalone contracts directly from normalized
database metadata and semantic domain specifications. It does not read a profile
registry, select a vendor base, or execute adapter files. Required unresolved
domains/columns and unresolved explicit mapping overrides prevent creation.

`POST /api/v1/admin/autodraft/create` accepts `revision`, `behavior` and optional
`mappings`. The behavior object supplies `adapter`, `content`, `capabilities`,
`limits` and `gens_rank_mode`; `adapter.commerce_family` is an explicitly reviewed
strategy, not a detected vendor. Complete results are saved as inactive drafts.
The ordinary check/activate endpoints remain separate and authoritative.

The AdminCP backend workspace now provides a standalone JSON editor, discovery,
legacy import, checks, activation and explicit rollback. Legacy profile tools are
opened only on request. This is an advanced JSON editor, not yet a full field-by-field
configuration wizard. Password configuration remains in Connection Settings and
Commerce Core retains its explicit codec/serial/transaction safety configuration.

Installer connections default to universal standalone discovery with reviewed
behavior JSON. It stages the contract in session, checks fresh metadata before
schema/currency/account operations and final commit, and saves via the existing
configuration preservation flow. A request fixture completes with the compatibility
registry and vendor mapping file deleted, and verifies final schema drift blocks
commit. Legacy detection is still supported for importing old settings and for the
pending Kayito account-identity addon workflow; those files must not yet be deleted.

## Standalone runtime migration

The runtime can now load a self-contained `game_autodraft.active` contract without
`server_files`, `server_modes`, the compatibility registry or executable vendor
mapping files. Browser, versioned API and payment callback boot prefer that
contract. The legacy `serverModes()->adapter()` bridge reads its captured behavior
for existing consumers. Nothing is migrated automatically on read.

Owner-only API workflow (existing elevated session and CSRF requirements apply):

1. `GET /api/v1/admin/autodraft` obtains the full configuration `revision`.
2. `POST /api/v1/admin/autodraft/migrate` with `revision` snapshots the committed
   legacy mapping and behavior into an inactive standalone draft. Pending profile
   edits are not promoted. A trusted adapter runs in an isolated PHP CLI process,
   never in the request; exported constants, content, capabilities and limits are
   captured as JSON data. This requires an available PHP CLI and `proc_open`.
3. `PUT /api/v1/admin/autodraft` with `contract` and `revision` saves a complete
   reviewed contract, including manual mapping/content corrections. It does not
   require a base adapter or vendor registry.
4. `POST /api/v1/admin/autodraft/check` checks fresh database metadata.
5. `POST /api/v1/admin/autodraft/activate` with the latest `revision` and
   `confirm: true` repeats that check under the configuration lock before committing.
   The change applies on the next request.
6. `POST /api/v1/admin/autodraft/deactivate` with `revision` and `confirm: true`
   explicitly rolls back to the preserved legacy selection. The draft is retained.

Contracts retain adapter metadata, Gens ranking semantics, class/map/display
content, capability restrictions, limits, exact SQL identifiers and logical
account/game connections. Password secrets are not copied into contracts. The
contract is bound to a fingerprint of database and password configuration; changing
that configuration requires revalidation rather than silent fallback. Item codec
strategies remain explicitly configured in Commerce Core, never guessed from SQL.

**Do not delete legacy files yet.** Runtime independence is covered by fixtures,
but optional legacy migration tools and pending Kayito addon discovery still
depend on registries. `GET /admin/autodraft` reports `removal_ready: false`
and the remaining dependencies. Full repository-wide removal is intentionally
not claimed. Preserve the old selection/files for rollback until those workflows
have migrated and their compatibility gates pass.

Verification commands:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php test autodraft,backend,setup,universal
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\server-modes.php
```

The standalone fixture exports all seven deployed adapters, checks fresh synthetic
metadata, boots the kernel from an owned temporary root with no vendor files or
profile selections, and compares exact mappings/content/limits/capabilities/rank
semantics. It also checks pending-versus-committed overrides, failed activation,
target drift, invalid identifiers, revision protection and explicit rollback.

ServerModes owns schema detection and detected-profile construction. The installer
uses `detectMetadata()` and `detectedProfilePatch()` rather than building profiles
itself. Exact native schemas also get a dedicated detected profile. The registered
adapter remains the behavior base: schema evidence cannot determine password
encoding, inventory decoding, character classes or game rules.

## Administrative API

`GET /api/v1/admin/server-modes` returns `profiles`, `active` and `revision`.

`POST /api/v1/admin/server-modes/autodraft` accepts:

```json
{
  "id": "my-server",
  "name": "My server",
  "revision": "revision returned by the GET request",
  "base": "spk",
  "notes": "Review game behavior before activation."
}
```

`base` and `notes` may be omitted. Without a base, ambiguous evidence returns
`saved: false` with candidate choices and warnings. With a selected base,
incomplete evidence may be saved for manual correction. The response includes
`saved`, `complete`, `mappings`, `groups`, `warnings`, `candidate_id`,
`candidate_name` and the current `revision` inside the standard data envelope.

Both routes use the existing owner-only administrative session policy. Writes
require recent AdminCP password confirmation and a valid `X-CSRF-Token`.
Existing IDs and stale revisions are rejected; autodraft never changes the
active mapping. Review and check the saved draft in AdminCP before activation.

Legacy detection stages a pure configuration patch, validates fresh catalog evidence and
commits through its existing final configuration/recovery flow. Detection itself
does not write configuration or install database addons. Existing committed
profiles and their pending edits are preserved when compatible. Kayito's numeric
account-identity addon remains a separate explicitly authorized schema step.