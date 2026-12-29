# SDK Surface Compatibility — Webshop, Player Item Market, Workshop, Zenda Editor Warehouse & Inventory

**Date:** 2026-10-30
**Slice:** player/admin surface compatibility against the Omniversal SDK, with a runnable proof.
**Status:** implemented and verified. The slice proves the four surfaces execute through the SDK; it does **not** complete the global retirement of the legacy package.

## 1. What was wrong

The four surfaces named in the request were already SDK-clean in their **controllers**:

- `modules/usercp/webshop.php`, `modules/usercp/itemmarket.php`, `modules/usercp/workshop.php` all resolve
  `backend()->omniversalSdk()->itemCommerce()->…`.
- The admin editor resolves `omniversalSdk()->playerVisual()` → `PlayerVisual` → `PlayerStorage` → `UniversalStorageEngine`.
- `modules/usercp/warehouse.php` resolves `omniversalSdk()->itemCommerce()->api()->inventory()`.

Their **rendering layer** was not. Every player commerce template reached into the legacy package:

| File | Legacy references (before) |
| :--- | :--- |
| `templates/default/inc/webshop.php` | 9 |
| `templates/default/inc/item-market.php` | 10 |
| `templates/default/inc/workshop.php` | 1 |
| `templates/default/inc/workshop/item-card.php` | 2 |
| `templates/default/inc/workshop/workbench.php` | 1 |

They named `ZendaMod\CommerceCore\Domain\Items\ItemImageResolver`, `…\AncientType`, `…\Webshop\CategoryIcon`
and a dead `use …\Market\MarketService` import. Because `includes/backend/autoload.php` maps that namespace to
`includes/commerce-core/`, the pages only worked while the legacy package was physically present — a
deployment that dropped it would have taken the Webshop, the Item Market and the Workshop down with a fatal
error, even though the controllers were already SDK-only.

## 2. What changed

### 2.1 Templates moved to the canonical SDK namespace

Every reference now names the canonical SDK type (`WebEngine\Backend\Commerce\Domain\…`). The legacy names
were `class_alias` forwarders to exactly these classes, so the resolved class, the rendered markup and the
behaviour are unchanged; only the resolution path moved.

The `CategoryIcon` guard was kept (`class_exists` on the canonical name), so a deployment without the class
still degrades instead of failing.

### 2.2 The remaining production legacy resolutions

| File | Before | After |
| :--- | :--- | :--- |
| `includes/backend/src/Game/ServerModes.php` | `class_exists('ZendaMod\CommerceCore\Adapters\ProfileVocabulary')` | `\WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary::class` |
| `install/commerce.php` | three `use ZendaMod\CommerceCore\Domain\Items\Hex*ByteCodec` | canonical `WebEngine\Backend\Commerce\Domain\Items\Hex*ByteCodec` |
| `includes/backend/src/Database/Universal/UniversalStorageEngine.php:1118` | `@param \ZendaMod\CommerceCore\Domain\Storage\ItemCodecInterface` | canonical docblock |
| `dev/tools/webshop-catalog-adoption.php` | `use ZendaMod\CommerceCore\Domain\Webshop\LegacyCatalogAdoption` | canonical |

### 2.3 The compatibility sites that were deliberately left

These are declared, load-bearing compatibility surfaces, not accidental ownership:

- `includes/backend/autoload.php` — the eager alias-identity bridge. It resolves the historical names so a
  `catch`/`instanceof` against a legacy name compares identical to the canonical SDK type.
- `includes/backend/src/Commerce/Domain/Economy/TransactionCoordinator.php` — the queued-delivery fingerprint
  maps the canonical codec classes to their **historical names**. Changing those strings would change the
  fingerprint of deliveries that are already queued, so the names are data, not resolution.
- `native/sources.php` + `native/bootstrap.php` — the reviewed native dependency boundary. The legacy entries
  are proven load-bearing by `tests/CommerceCore/Unit/OmniDragonNativeEntryTest.php`, which asserts that the
  legacy exception name and the legacy codec catalogue resolve **inside** the native boundary and are
  identical to the canonical types.

## 3. The proof

### 3.1 The gate

`dev/tests/sdk-surface-compatibility.php` is a standalone fixture that **refuses every
`ZendaMod\CommerceCore\` autoload request** and loads only the canonical SDK tree. A legacy dependency in a
player surface is a named failure, not a silent fallback.

It proves, in order:

1. **Inventory** — every surface file exists and names no legacy class.
2. **Dependency closure** — every class a surface references resolves to the canonical SDK tree or to a PHP
   built-in. The tokenizer resolves short names through the file's own import table and namespace, so a type
   hint is judged as the class it really is.
3. **Authority** — the real `ItemCommerceRuntime` composes the Webshop, Item Market and Workshop
   applications and one shared API; the real `PlayerStorage` answers all four containers, refuses a container
   it cannot answer (absent, never empty), names the vault page in its spec, and names the serial a mutation
   expects to find.
4. **Editor gateway** — the real `PlayerVisual` reads the character inventory and the account warehouse
   through the SDK storage gateway, reports that its read does not certify write readiness, refuses a
   container its adaptation does not prove, and refuses a character the account does not own.
5. **Wiring** — the real page modules run against the real SDK container and keep a driver message away from
   the player.
6. **Presentation** — the real templates render against SDK-owned classes, with a PHP warning treated as a
   failure so a template cannot render "successfully" on incomplete data.
7. **Production audit** — no production file resolves a legacy Commerce Core class. The files that keep the
   historical name as a **string** are listed, so the remaining compatibility surface stays visible.
8. **Independence** — no legacy file was loaded and no legacy class was requested.

### 3.2 How to run it

```
C:\xampp\php\php.exe dev\fast.php compat
```

```
PASS [sdk-commerce-independent.php]: PASS: 338 independent SDK commerce composition checks. Synthetic services; legacy Commerce Core autoload refused.
PASS [sdk-surface-compatibility.php]: PASS: 134 compatibility checks across Webshop, Player Item Market, Workshop and the OmniDragon (Zenda) Editor warehouse & inventory. Synthetic services only; no installed bootstrap, SQL, HTTP or activation.
DONE: 2 SDK compatibility gates passed in 903ms.
```

The gate is also registered in the offline release plan, so `dev/verify.php` runs it, and the CommerceCore
suite enforces it through `tests/CommerceCore/Unit/SdkSurfaceCompatibilityTest.php` (32 checks).

`dev/fast.php test <keyword>` still reaches it by name (`sdk`, `compat`, `surface`); the `compat` subcommand
is the explicit entry point because a keyword match that selects nothing exits 0.

## 4. Validation

- Portable unit baseline: **8,437 checks / 155 isolated suites** (was 8,405 / 154).
- New suite: `SdkSurfaceCompatibilityTest.php`, 32 checks.
- New fixture: `sdk-surface-compatibility.php`, 134 checks.
- Offline plan: 57 PHP fixtures + 21 JS fixtures, including both SDK gates.
- `dev/verify.php` (portable baseline): **passed**.
- 14 changed files linted clean.
- Targeted fixtures: webshop multi-warehouse 508, workshop page 127, market page 4, commerce page errors 6,
  admin player storage 9, admin players 48, omniversal player visual 19, warehouse container 23 —
  **all pass**.
- No installed configuration, live SQL, HTTP, provider, migration or activation action.

## 5. Still open

These are the next coherent slices. None of them is a compatibility defect in the four surfaces.

1. **The SDK storage authority still resolves two Commerce-owned classes.**
   `UniversalStorageEngine` imports `Commerce\Domain\Storage\GridMapService` (the 2D packing engine) and
   `ItemCodecFramework` imports the whole `Hex*ByteCodec` / `ItemCodecCatalog` family. Moving them into the
   SDK is the single highest-leverage remaining step: it retires the dependency from the SDK authority and
   removes the duplicated packing logic. It also makes the SDK own codecs and geometry, which is what
   "Omniversal SDK owns data, mapping, relationships, codecs and persistence" requires.
2. **Two storage authorities still share one table set.** The player warehouse page goes through the Commerce
   numbered-vault authority (`MultiWarehouseService` → `MssqlStorageContainer`), while the editor goes through
   the SDK authority (`PlayerStorage` → `UniversalStorageEngine`). They are separated structurally, not by a
   runtime guard; safety rests on CAS-on-blob. Unifying them (or unifying the offline proof, which currently
   exists twice) is the next boundary.
3. **The editor cannot read `ext_warehouse`.** `PlayerVisual` admits only `warehouse` and `inventory`, so the
   extended vault is unreachable from the admin editor even though `PlayerStorage` exposes it and
   `StorageModule` serves it. This is a deliberate adaptation limit, reported as such.
4. **The global legacy autoload bridge is still eager.** `includes/backend/autoload.php` resolves ~33 legacy
   alias classes on every production bootstrap. Retiring it is a distinct, site-wide milestone and needs its
   own compatibility gate for user code that may still catch the historical exception names.
5. **The external-schema suites remain unrun.** `UniversalSdkTest`, `CrossDatabaseUniversalCompatibilityTest`,
   `RankingSchemaTest` and `UniversalCompatibilityDashboardTest` still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
