# The universal draft owns the commerce contract — 2026-10-30

**Slice:** one administration section now does the whole commerce contract job.
**Status:** implemented and verified.

## 1. What was split

The Server Modes pane carried **two** sections that both staged the commerce contract:

- **Universal website draft** — the advanced contract editor, the *Import commerce database contract into
  draft* button, and *Review & activate* with its explicit confirmation.
- **Omniversal SDK / Commerce setup & diagnostics** — the *Reviewed commerce contract JSON* editor and four
  more actions (*Prepare unsaved commerce candidate*, *One-click setup*, *Run diagnostics*, *One-click item
  serial generator contract review*).

So the operator had to hop between two sections to prepare a commerce contract and then activate the draft
that carries it. Two places also meant **two authorities** for the same write, even though every action
already routed through the one handler (`admin_autodraft_submit()`), which owns the owner check, the CSRF
guard and the audit.

## 2. What changed

### 2.1 The universal draft carries the whole workflow

`admin_autodraft_render()` now renders, in the section that already owned the draft:

- the commerce contract readiness — **Active commerce contract** and **Staged commerce contract**, and the
  same honesty line the diagnostics view carried (*database compatibility, item format approvals and
  transactional write readiness are not certified by this view*);
- **Import commerce database contract into draft**;
- **Prepare candidate from saved settings**, **One-click check and stage**, **Run commerce diagnostics** and
  **Review item serial allocator**;
- the **Reviewed commerce contract JSON** editor, pre-filled with the staged contract — or with a prepared
  candidate while that candidate still matches the current configuration, so a stale preparation can never
  replace the current review JSON;
- **Stage reviewed commerce contract**;
- and, unchanged, the advanced contract editor, *Check database* and *Review & activate* with the explicit
  *I reviewed the behavior, mappings and target* confirmation.

### 2.2 The diagnostics view became a readiness report

`admin_server_mode_commerce_sections()` now reports the status and the staged evidence and points at the
universal draft. It renders **no form and no action**, so there is exactly one place that stages the commerce
contract and exactly one place that activates the draft.

Its own POST guard is gone with its forms: the universal draft handler already owns the owner check, the CSRF
guard and the audit for every commerce action, and a duplicate guard was a second authority for the same
refusal.

## 3. The proof

### `dev/tests/sdk-commerce-setup.php` — 49 checks (was 34)

The fixture now records both halves:

- the diagnostics view keeps **no form and no staging action**, points at the universal draft, and keeps the
  readiness honesty and the "no legacy approval or DDL actions" guard;
- the universal draft carries the commerce ownership block, the reviewed contract editor, all five commerce
  actions, the import, and the explicit activation review;
- the contract JSON is escaped, and a prepared candidate populates the review JSON while a stale preparation
  cannot replace it;
- every handler refusal still holds: the role rejection precedes SDK resolution, CSRF rejection precedes the
  SDK for all five actions, malformed JSON never resolves the SDK, a denied staging role never resolves the
  SDK, a refused mapping is returned without a legacy fallback, and an unavailable SDK is reported without
  disclosure.

### Both administration renderers are now in the offline baseline

`dev/tests/sdk-commerce-setup.php` and `dev/tests/server-mode-admin.php` were runnable but were **not in the
offline release plan** — so a change to either renderer could pass the baseline. Both are synthetic-only
fixtures, so both now enter the plan, and the plan's review record (`dev/tests/runner-plan.php`) asserts them.

## 4. Validation

- Portable unit baseline: **8,493 checks / 158 isolated suites** — no regression.
- `dev/tests/sdk-commerce-setup.php`: **49 checks**.
- `dev/tests/server-mode-admin.php`: passes unchanged, including its form-count, disabled-action and
  escaping assertions.
- `dev/tests/runner-plan.php`: **186 checks** (was 182) with the two administration fixtures registered.
- `dev/verify.php` portable baseline: **passed**.
- All AdminCP and surface fixtures pass: admin workspace 224, admin commerce config 106, admin players 48,
  player visual 19, warehouse container 23, webshop multi-warehouse 508, workshop page 127, commerce page
  errors 6.
- The PHP 7.4 compatibility gate scans 1,643 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What the operator sees now

**Server Modes → Universal website draft**, in one section:

```
Easy Setup / AutoConfigure
Advanced contract editor / optional legacy import   (contract JSON, migrate / create / save / check)
Universal SDK / Commerce database ownership        (status, import, prepare, one-click, diagnostics,
                                                    serial review, reviewed contract JSON, stage)
Review & activate                                  (check, confirm, activate, roll back)
```

and below it, the *"Omniversal SDK / Commerce setup & diagnostics"* view reporting the readiness of the
staged contract.

## 6. Still open

1. **The reviewed commerce contract JSON box is empty for a draft with no commerce contract.** It should show
   a candidate template bound to the draft's identifiers, with the serial evidence explicitly empty.
2. **The player warehouse page and the editor use two different storage authorities** over one table set.
3. **The editor cannot read `ext_warehouse`.**
4. **The global legacy autoload bridge is still eager.**
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
