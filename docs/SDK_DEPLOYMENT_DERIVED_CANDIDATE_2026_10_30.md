# The deployment-derived commerce candidate — 2026-10-30

**Slice:** the commerce candidate is built from the deployment's own measurement, not from a profile and not from a saved seed.
**Status:** the easy setup prepares the candidate with the measurement it just took, a deployment without a saved seed is no longer refused, and a permanent fixture proves both.

## 1. What was wrong

The commerce candidate is the reviewed contract the operator activates. It was built from **two**
sources that are neither of them the deployment:

- the **profile** (`Presets::defaults('muemu')`), which describes a *family* of deployments —
  108 character cells of 8×12 and 120 vault cells of 8×15, and the additional vaults switched
  off; and
- the **saved seed** (`includes/config/commerce-core.json`, the `commerce.settings` row, or the
  draft's own commerce section), which is whatever an earlier administration wrote.

The **measurement** — what the authority published about this deployment — was only used when the
caller happened to hand it over. `UniversalDraftCreator::autoConfigure()` did not: it computed the
capability detection and then threw it away, so the candidate it prepared fell back to the profile
geometry.

The live consequence is on the installed deployment. The contract describes the additional vaults
as **120 cells of 8×15, switched off**, while the deployment **measures 240 cells of 8×30** — so the
second vault could not be reached, and the readiness checklist reported the disagreement as the one
configuration gap that was left. Re-importing the contract could not fix it, because the re-import
took the same path.

The second half: `CommerceSetup::prepare()` refused with *"No explicit commerce settings are
available"* when a deployment had no saved seed. A deployment that never configured the legacy
commerce package therefore had **no way to obtain a candidate at all**.

## 2. What the slice changes

### 2.1 The easy setup hands the candidate the measurement it took

`UniversalDraftCreator::autoConfigure()` builds the capability registry from the detection it
already performs and passes it to `CommerceCandidate::fromDraft()`. The candidate then carries the
deployment's measured layout and item format, and `applyMeasuredGeometry()` binds them:

| container | profile (family) | measured (deployment) |
| :--- | :--- | :--- |
| character inventory | 108 cells, 8×12 | **236 cells, 8×28, offset 12** |
| account vault | 120 cells, 8×15 | **240 cells, 8×30** |
| additional vaults | 120 cells, 8×15, off | **240 cells, 8×30, on** |

A container the authority published is a container the deployment has, so the additional vaults are
enabled in the candidate — the measurement says the table is there.

### 2.2 A measurement that cannot be trusted changes nothing

`PublishedContainerGeometry::resolve()` publishes a geometry only when it is coherent
(`column_bytes === slots × item_bytes`, `offset + width × height ≤ slots`) and ready to be read. An
incoherent measurement publishes nothing, so the candidate keeps the family geometry where it was.
The rule "one table set, one geometry" now has two sides: the measurement wins when it is
trustworthy, and it is ignored when it is not.

### 2.3 A missing saved seed is not a refusal

`CommerceSetup::prepare()` now has three sources, in order of authority:

1. the **reviewed draft** — the draft's own commerce section;
2. the **saved settings** — the `commerce.settings` row or the legacy `commerce-core.json`;
3. the **deployment detection** — the platform's own `SchemaAutoDetector`, which reads the live
   catalog and *proposes* the profile, the item format, the geometry, the serial procedure, the
   offline activity tables and the currencies.

The result says which source it came from (`source`), and it stays what it always was: a review
artifact. `saved` is false, `approved` is false, and no format or serial approval is inferred.

### 2.4 The measurement never approves anything

Safe mode keeps the unreviewed allocator refused and the item format unverified whatever was
measured. Unsafe mode accepts the two approvals on the owner's statement, and the accepted format
evidence still never claims a verified round trip.

## 3. The permanent check

`dev/tests/commerce-deployment-candidate.php` — **33 checks** — synthetic catalog and a mock
connection only, no database, no HTTP, no activation and no installed configuration:

1. the seed describes the family (108 cells of 8×12, 120 vault cells);
2. the prepared draft carries the **measured** character inventory (236 cells of 8×28, offset 12),
   the **measured** account vault (240 cells of 8×30) and the **measured** additional vaults
   (240 cells of 8×30, enabled), with the measured item format;
3. an **incoherent** measurement leaves the family geometry where it was and never invents a vault;
4. safe mode keeps the unreviewed allocator refused and the format unverified whatever was
   measured;
5. a deployment **without a saved seed** is not refused as a missing seed: the preparation reads the
   deployment itself, and the candidate it proposes stays an unsaved, unapproved review artifact.

It entered the offline release gate and the compatibility gate, which now runs **six** gates:
independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76,
project map 187, deployment candidate 33.

## 4. The proof

- `dev/tests/commerce-deployment-candidate.php` — 26 checks.
- `dev/fast.php compat` — six gates pass.
- Portable unit baseline: 8,796 checks / 166 isolated suites.
- `dev/verify.php` portable baseline: passed.
- AdminCP data-access disclosure: 429 checks, 124 files (unchanged; no administration file changed).
- No installed configuration write, live SQL, HTTP, provider, migration or activation action by this
  work.

## 5. What is still open

1. The **installed contract** still describes the additional vaults as 120 cells of 8×15 and
   switches them off. The operator re-imports it (Server Modes → AutoConfigure universal draft);
   from now on that re-import carries the measurement, so the line closes by itself.
2. The **offline-activity flags** `CustomAttack.Active` and `CustomStore.Active` have to be filled
   in by the deployment, or the write is refused.
3. The **item catalogue** has to be confirmed in the deployment database.
4. The **detected currency vocabulary** is proposed by the detection but the currency *business*
   identifiers still come from the settings; the correspondence between the two vocabularies is not
   unified yet.
5. The player profile still has no browser proof, and the four external-schema suites still need
   `OMNIDRAGON_SCHEMA_REVIEW`.
