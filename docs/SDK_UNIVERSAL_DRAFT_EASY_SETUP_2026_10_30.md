# The commerce contract is part of the universal draft's Easy Setup — 2026-10-30

**Slice:** the draft's commerce work belongs to the Easy Setup / AutoConfigure step, not to a separate
"database ownership" block.
**Status:** implemented and verified.

## 1. What changed

The universal draft section carried the commerce contract under its own heading:

```
Easy Setup / AutoConfigure
Advanced contract editor / optional legacy import
Universal SDK / Commerce database ownership      ← the commerce block
Review & activate
```

The commerce contract *is* part of the draft, and the draft's own step is the one that discovers the
mappings and prepares the candidate. A separate "database ownership" heading made the commerce work look
like a different concern with its own owner, which is exactly the confusion that produced *"Commerce Core
data is unavailable"* while the draft sat next to it holding the answer.

The block is now part of the Easy Setup step:

```
Easy Setup / AutoConfigure
  ├─ Mapping corrections (optional)
  ├─ AutoConfigure universal draft
  └─ The commerce contract of this draft
       ├─ Active / Staged commerce contract
       ├─ Import commerce database contract into draft
       ├─ Prepare candidate from saved settings
       ├─ One-click check and stage
       ├─ Review item serial allocator
       ├─ Reviewed commerce contract JSON
       └─ Stage reviewed commerce contract
Advanced contract editor / optional legacy import
Review & activate
```

The heading **"Universal SDK / Commerce database ownership"** is gone. The Easy Setup paragraph now says that
the commerce contract is prepared and staged in the same step and activated explicitly below.

## 2. Why the block moved and not just its heading

The commerce actions need the `revision` hidden field and the same owner guard, and both forms already had
them — but the commerce actions were in the *second* form, while the discovery that produces the draft they
act on is in the *first*. One step now covers discovery, preparation and staging; the second form keeps only
the advanced contract editor and the explicit review and activation.

The commerce diagnostics still live in the **Database diagnostics** tab, and the step says so.

## 3. The proof

### `dev/tests/sdk-commerce-setup.php` — 52 checks (was 49)

Now records the new arrangement:

- the draft carries the easy setup step, and the commerce contract belongs to it;
- the draft carries **no** separate commerce ownership block;
- the reviewed commerce contract editor is inside the easy setup step;
- the universal draft still carries no commerce diagnostics action and still points at the diagnostics tab;
- the diagnostics view still keeps no form and no staging action.

### `dev/tests/server-mode-admin.php` — 233 checks (unchanged)

The commerce editor moved ahead of the contract editor in the document, so the assertion *"failed editing
preserves submitted JSON for correction"* now selects the textarea **by name** (`//textarea[@name="contract_json"]`)
instead of by position. The intent — the submitted JSON survives a failed edit — is unchanged; the
positional assumption was what had to go.

## 4. Validation

- Portable unit baseline: **8,542 checks / 160 isolated suites** — no regression.
- `dev/tests/sdk-commerce-setup.php`: **52 checks** (was 49).
- `dev/tests/server-mode-admin.php`: **233 checks**.
- `dev/tests/admin-workspace.php`: **221 checks**.
- `dev/tests/admin-commerce-config.php`: **106 checks**.
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,647 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What the operator sees

**Server Modes → Universal website draft** — one easy setup that discovers the mappings and prepares,
stages and reviews the commerce contract; an advanced editor for the raw draft JSON; and the explicit
review and activation.

## 6. Still open

1. **The reviewed commerce contract JSON box is empty for a draft with no commerce contract.** It should show
   a candidate template bound to the draft's identifiers, with the serial evidence explicitly empty. This is
   now the one thing standing between the operator and a self-serve flow, and it sits in the very block that
   was just moved into the easy setup.
2. **Delete the orphaned Commerce Core setup and diagnostics panels** and the fixture branch that renders them.
3. **The player warehouse page and the editor use two different storage authorities** over one table set.
4. **The editor cannot read `ext_warehouse`.**
5. **The global legacy autoload bridge is still eager.**
6. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
7. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
8. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
