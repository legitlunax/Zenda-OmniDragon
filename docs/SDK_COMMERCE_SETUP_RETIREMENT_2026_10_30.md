# The universal draft replaces Commerce Core setup — 2026-10-30

**Slice:** Commerce Core no longer configures commerce; the universal draft does.
**Status:** implemented and verified.

## 1. What was still configuring commerce

Two slices earlier the **runtime** stopped working by itself: commerce now refuses without an activated
universal draft, and the legacy Commerce Core settings are migration input only.

But Commerce Core could still **write** that configuration. Five actions in the administration workspace
still configured commerce on its own:

| Action | What it wrote |
| :--- | --- |
| `save_settings` | the whole Commerce Core settings blob: mappings, codec, item width, format approval, subsystem switches |
| `preset` | an adapter preset as the settings |
| `sync_server_mode` | the Server Mode table and column constants as the mappings |
| `auto_configure` | the detected configuration as a disabled draft |
| `easy_setup` | the guided setup: detect → migrate → save → activate → approve serial |

Every one of them wrote the **legacy** settings, which the runtime no longer reads. So they were not a
second authority — they were a way to spend an operator's time configuring something that had no effect,
while the screen that actually mattered said *"Commerce Core data is unavailable"*.

## 2. What they do now

They refuse, and they name the authority:

> Commerce is configured by the universal draft. Open Server Modes, Universal website draft: discover the
> draft, import the commerce contract into it, check the database and activate it explicitly. Commerce Core no
> longer configures commerce by themselves.

The refusal is one method, `Workspace::draftOwnsSetup()`, so the guidance is identical everywhere and cannot
drift per action.

## 3. What deliberately stays

The line is **setup**, not "everything that touches settings":

| Still working | Why |
| :--- | :--- |
| `auto_detect`, `validate_settings` | readers. The operator needs the detected candidate and the compatibility report to decide what to stage. |
| `diagnose`, `verify_serial_contract` | diagnostics. They report; they change nothing. |
| `approve_serial_contract`, `install_serial_procedure` | the trusted allocator registry. An allocator fingerprint is a source-level trust decision, not a runtime setting, and it cannot live in a draft JSON. |
| `migrate` | the commerce schema. The runtime asserts it is ready before it writes, so creating it stays available. |
| `save_currencies`, `delete_currency`, `save_media_budget` | the currency and media mapping editors. They write the **migration input** that the draft imports. |
| every feature section | content: catalogue, products, recipes, transactions, queue, store, rewards, lottery, gifts, webshop, market. |

The currency and media editors are the deliberate exception: they are where an operator edits the mapping
**before** importing it into the draft. They are not the runtime authority — the draft is — and the runbook
says so.

## 4. The proof

### New suite — `tests/CommerceCore/Unit/SdkCommerceSetupRetirementTest.php` (27 checks)

- Every one of the five setup actions **refuses**, the refusal names the universal draft and says where the
  operator goes, and **no configuration is written**.
- `auto_detect` still previews a candidate, `validate_settings` still reports compatibility, and `diagnose`
  still returns read-only evidence — and none of them writes.
- **No production file routes a Commerce Core setup or diagnostics panel** — the audit scans the whole
  workspace for a require of `commerce_core/setup.php`, `easy-setup.php`, `warnings.php` or `diagnostics.php`
  and finds none outside the test tree.
- The workspace no longer constructs a setup implementation of its own, and names the draft as the owner.

### Updated fixtures

- `tests/CommerceCore/Unit/AdminTest.php` — the settings form is now read through `extractSettings()` and
  `validate_settings`, the two readers that remain; the five setup actions are proven to refuse and to write
  nothing.
- `tests/CommerceCore/Unit/SdkGuidedSetupTest.php` — the guided setup implementation still exists and still
  has no legacy dependency, but the admin channel no longer invokes it.
- `dev/tests/admin-workspace.php` — the real controller/view still escapes validation messages and still
  hides private driver detail, now proven through the review action that still reaches the deployment.

## 5. The orphaned panels

`admincp/modules/commerce_core/setup.php`, `easy-setup.php`, `warnings.php` and `diagnostics.php` are **not
routed from any production file** — the suite above proves it. They are the historical panels, kept only
because the administration fixture still renders them.

They are dead code and the next slice deletes them together with the fixture branch that renders them
(`dev/tests/admin-workspace.php`, the `setup`/`warnings` branch of `commerceFixtureRender`). That excision
was deliberately left out of this slice: it is a mechanical removal of unreachable files, and the
behavioural retirement above is what the authority rule requires.

## 6. Validation

- Portable unit baseline: **8,542 checks / 160 isolated suites** (was 8,515 / 159).
- New suite: `SdkCommerceSetupRetirementTest`, **27 checks**.
- `dev/tests/admin-workspace.php`: **221 checks** (was 224 — three setup-flow assertions consolidated into
  the refusal contract).
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- All administration and surface fixtures pass: admin commerce config 106, commerce setup administration 49,
  server mode admin 233, contract preparation 24, independent composition 488, webshop multi-warehouse 508,
  workshop page 127, admin players 48, runner plan 186.
- The PHP 7.4 compatibility gate scans 1,646 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 7. The operator path, end to end

1. **Server Modes → Universal website draft → Discover standalone draft**
2. **Import commerce database contract into draft** — binds your saved mappings to the draft's identifiers
3. **Prepare candidate from saved settings** — a reviewable candidate, still unapproved
4. **Check database**
5. **Check & activate** — the explicit review and the activation

Commerce Core no longer offers a second way in, and the surfaces read exactly the contract the draft carries.

## 8. Still open

1. **Delete the orphaned Commerce Core setup and diagnostics panels** and the fixture branch that renders them.
2. **The reviewed commerce contract JSON box is empty for a draft with no commerce contract.** It should show
   a candidate template bound to the draft's identifiers, with the serial evidence explicitly empty.
3. **The player warehouse page and the editor use two different storage authorities** over one table set.
4. **The editor cannot read `ext_warehouse`.**
5. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
6. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
7. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
8. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
