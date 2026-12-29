# The Commerce Core setup and diagnostics panels are gone — 2026-10-30

**Slice:** the last Commerce Core setup surfaces, retired.
**Status:** implemented and verified.

## 1. What was deleted

Four files:

| File | Bytes | What it was |
| :--- | ---: | --- |
| `admincp/modules/commerce_core/setup.php` | 13,136 | the deployment settings and approvals panel |
| `admincp/modules/commerce_core/easy-setup.php` | 5,882 | the guided setup preview panel |
| `admincp/modules/commerce_core/warnings.php` | 7,935 | the component readiness panel |
| `admincp/modules/commerce_core/diagnostics.php` | 6,146 | the compatibility and write-readiness panel |

They were already **unrouted**: no production file required them, and the retirement suite proved it. They
survived only because the administration fixture still rendered them. With the setup actions refusing, the
universal draft owning the setup, and the diagnostics living in the Database diagnostics tab, they were dead
code holding a second setup surface in the tree.

## 2. What was kept, and where its coverage went

The panels were deleted; the **models** they read are not:

| Kept | Still used by |
| :--- | :--- |
| `ComponentReadiness` | `Workspace::view()` for the readiness rows, and its own unit suite |
| `MappingValidator` | the settings normalisation the universal draft uses |
| `bulk.php`, `catalog.php`, `currencies.php`, `profiles.php`, `recipes.php`, `workspace.php` | the Commerce Core feature sections |
| `commerce_core/context.php` | the shared commerce context renderer |

The **setup and diagnostics behaviours** the panels used to cover are now covered where they actually live:

| Behaviour | Now covered by |
| :--- | :--- |
| the draft discovery and AutoConfigure | `server-mode-admin.php` (233 checks), `sdk-commerce-setup.php` (57) |
| the commerce contract preparation and staging | `commerce-contract-preparation.php` (24), `SdkCommerceTemplateTest` (19) |
| the candidate, the template and the refusals | `SdkCommerceContractContinuityTest` (16), `SdkCommerceSetupRetirementTest` (31) |
| the commerce diagnostics action | the Database diagnostics tab, asserted in `server-mode-admin.php` |
| the serial allocator review | the universal draft's *Review item serial allocator* action |

## 3. Two generated artefacts had to follow

### 3.1 The AdminCP data-access inventory

`admincp/data/data-access-inventory.json` lists every AdminCP PHP file with its hash and its access
categories, and `dev/tests/admin-data-access.php` asserts that the inventory matches the current source.
Deleting four files made it stale, so it was regenerated with the project's own tool:

```powershell
C:\xampp\php\php.exe dev\tools\admin-data-access-inventory.php
C:\xampp\php\php.exe dev\tests\admin-data-access.php
```

124 AdminCP PHP files are inventoried now, and the disclosure fixture passes 429 checks.

### 3.2 The UI kit planning map

`OmniDragon_UI_Kit/docs/legacy-controller-map.json` is the kit's ownership map for the AdminCP controller
files. Three of the four retired panels were in it; the map is now **89 entries**. The kit's live references
were updated to match: the README, the demo `preview.html`, `public/assets/app.js`, `docs/INTEGRATION.md`,
`docs/REWRITE_BRIEF.md`, and the ownership table in `docs/ARCHITECTURE_PLAN.md` (which now covers 88 files
under `admincp/modules/`).

The map was edited by cutting the exact text spans of the retired entries, so every other byte of the file is
preserved — re-encoding it would have rewritten the whole document.

## 4. The fixtures that rendered them

### `dev/tests/admin-workspace.php` — 148 checks (was 221)

The `setup`/`warnings` branch of `commerceFixtureRender()` is gone, and with it the assertions that read the
panels. What remains in its place:

- the four retired panels are asserted **gone**;
- the member navigation is still asserted on a real member screen;
- the owner check and the CSRF guard are still proven to precede every service access;
- the validation messages are still proven escaped, and an unexpected failure still proven to hide private
  driver detail.

The removed coverage is the panel's own rendering, which no production surface can reach.

### `dev/tests/commerce-warnings.php` → `dev/tests/commerce-readiness.php` — 33 checks

Renamed, because it no longer tests warnings. It keeps the mapping normalisation, the component readiness
projection, the workspace sections and the bulk controls, and it asserts the four retired panels are gone.

## 5. The proof

- `tests/CommerceCore/Unit/SdkCommerceSetupRetirementTest.php` — **31 checks**: the setup actions refuse and
  name the draft, the readers still work without writing, **the four panels are gone**, no production file
  routes them, and the workspace no longer constructs a setup implementation of its own.
- `dev/tests/admin-workspace.php` — 148 checks.
- `dev/tests/commerce-readiness.php` — 33 checks.
- `dev/tests/admin-data-access.php` — 429 checks, with the inventory regenerated and current.
- Portable unit baseline: **8,565 checks / 161 isolated suites** (was 8,561 / 161).
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,648 files and passes.
- All administration and surface fixtures pass unchanged.

## 6. Still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set. The
   editor reads through `PlayerStorage` → `UniversalStorageEngine`; the player warehouse page reads through
   the commerce numbered-vault path. They share one table set, are separated structurally rather than by a
   runtime guard, and the offline proof exists twice.
2. **The editor cannot read `ext_warehouse`** — `PlayerVisual` admits only `warehouse` and `inventory`.
3. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
4. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
5. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
