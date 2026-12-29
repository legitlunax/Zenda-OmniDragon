# The commerce contract can now be bound to the draft — 2026-10-30

**Slice:** the two paths that stage a commerce contract both dead-ended, so the draft could never carry one.
**Status:** implemented and verified.

## 1. The symptom

The Server Modes page reported, truthfully:

```
Active commerce contract      missing
Staged commerce contract      missing
```

and every commerce surface refused with *"Missing Universal SDK commerce contract…"* / *"Universal SDK
commerce mapping is not configured…"*. The operator had created a draft, but nothing could put a commerce
contract into it.

## 2. Why both staging paths dead-ended

### 2.1 The legacy import always conflicted with the draft

`CommerceGatewayFactory::stageLegacy()` staged the legacy settings **as they were** — legacy table names
and all — and then asked `fromContract()` to validate them against the draft. `fromContract()` compares the
commerce table and column identifiers with the draft's own:

```php
if (($contract['mappings'][$table] ?? null) !== $map['table'])
    throw new \DomainException('Universal SDK commerce table conflicts with the universal mapping: ' . $entity);
```

So the import could only succeed when the saved legacy table names happened to equal the discovered draft's.
For every deployment where they differ — which is every deployment that renamed a table — the import was
**guaranteed to fail**. The operator was told to "import the commerce contract", and the import could not
work.

### 2.2 Preparing a candidate demanded the legacy settings it was meant to replace

`CommerceCandidate::fromDraft()` refused when the reviewed settings carried no mapping for a shared entity:

```php
if (!is_array($settings['mappings'][$entity] ?? null))
    throw new \DomainException('Commerce candidate requires explicit settings: ' . $entity);
```

Yet the very next lines **overwrite** every identifier field from the draft:

```php
$settings['mappings'][$entity]['table'] = $contract['mappings'][$table];
```

The method's own docblock says it: *"Migration input is not authority: the draft owns shared identifiers and
review stays explicit."* Requiring a legacy skeleton it was about to overwrite was a contradiction, and it
made the path unreachable for a deployment that never configured the legacy commerce package.

## 3. The fix

### 3.1 The import binds to the draft — `CommerceGatewayFactory::stageLegacy()`

The import now goes through `CommerceCandidate::fromDraft()`, so the legacy settings contribute the owner's
**format approval and the geometry**, while the draft contributes the **identifiers**. A saved table name
that differs from the discovered one is no longer a conflict.

The migration keeps the owner's existing approval evidence: `fromDraft()` takes a `$resetApprovals` flag, and
a migration passes `false`, so an already reviewed format approval is not discarded by the import.

### 3.2 A candidate can be built from the draft — `CommerceCandidate::fromDraft()`

When the reviewed settings carry no mapping for an entity, the candidate is built from the draft's own
catalog group over the profile geometry, and the contract blocks that describe the format are taken from the
profile so the candidate is complete enough to be reviewed.

The identifiers always come from the draft. The candidate stays **unapproved**: `enabled=false`,
`format_verified=false`, `format_evidence=''`, `allow_unreviewed_serial_allocator=false` and every subsystem
switched off. Review is still explicit.

### 3.3 The serial evidence is never inferred

An item serial allocator fingerprint is an owner decision, so it is **not** taken from the profile. A
candidate without it is refused, and the refusal now names the remedy:

```
Commerce candidate requires the reviewed item serial evidence. Supply the complete reviewed commerce
contract, including the item serial allocator review, in the universal draft.
```

The existing guard `Candidate cannot synthesize missing serial evidence` still holds, and now says why.

## 4. The proof

`dev/tests/commerce-contract-preparation.php` — **24 checks**, registered in the offline release plan.

It builds a deployment whose discovered tables are deliberately **not** the profile defaults
(`Heroes`, `SiteAccounts`, `SessionState`) and proves:

- a draft plus the reviewed serial evidence yields a **complete** candidate whose table, owner column,
  logical connection and schema all come from the draft, with the reviewed geometry;
- the candidate is **not** an approval: no format approval, no unreviewed serial allocator, every subsystem
  off, commerce not enabled;
- a candidate without the serial evidence is refused with a message that names it;
- a **legacy import** whose saved settings name entirely different tables (`LegacyHeroes`,
  `LegacyAccounts`, `LegacyStatus`, `LegacyVaults`) succeeds, binds to the draft's identifiers, and **keeps
  the owner's reviewed format approval and evidence**;
- the activated draft then **resolves the commerce contract** at runtime, with the draft's character table
  and the configured game database;
- a contract whose identifiers disagree with the draft is **still refused**, naming the conflict.

## 5. The operator path

1. **Server Modes → Universal website draft → Discover standalone draft** (or *AutoConfigure universal draft*).
2. **Import commerce database contract into draft** — now binds to the draft instead of conflicting.
3. **Check database**.
4. **Check & activate**.

If the import reports that no explicit commerce settings are available, use **Prepare unsaved commerce
candidate from explicit saved settings**, or supply the complete reviewed contract in the *Reviewed commerce
contract JSON* box.

Full detail: `docs/COMMERCE_CONTRACT_OPERATOR_RUNBOOK.md`.

## 6. Validation

- Portable unit baseline: **8,493 checks / 158 isolated suites** — no regression, including the pre-existing
  `UniversalCommerceGatewayTest` guard that a candidate cannot synthesize serial evidence.
- New fixture: **24 checks**, registered in the offline release plan and in its review record.
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,642 files and passes.
- All surface fixtures pass: webshop multi-warehouse 508, workshop page 127, admin players 48, admin
  workspace 224, admin commerce config 106, player visual 19, warehouse container 23, commerce page errors 6.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 7. Still open

1. **The AdminCP's "Reviewed commerce contract JSON" box is empty for a draft with no commerce contract.** A
   deployment with no saved commerce settings has nothing to edit there. It should show a candidate template
   bound to the draft's identifiers, with the serial evidence explicitly empty.
2. **The player warehouse page and the editor use two different storage authorities** over one table set.
3. **The editor cannot read `ext_warehouse`.**
4. **The global legacy autoload bridge is still eager.**
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
