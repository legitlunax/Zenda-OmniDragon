# Universal SDK Commerce Contract Continuity — 2026-10-30

**Slice:** the "Missing Universal SDK commerce contract" refusal, and the draft replacement that caused it.
**Status:** implemented and verified.

## 1. The symptom

`CommerceGatewayFactory::fromContract()` refused a contract with no commerce extension:

```
Missing Universal SDK commerce contract.
```

The message named the problem but not the cause and not the remedy, and it escaped to surfaces whose
operator has no way to act on it. Because **one** commerce contract feeds **every** commerce surface, one
missing extension takes all of them down at once:

| Surface | How it reaches the contract |
| :--- | :--- |
| Webshop | `ItemCommerceRuntime::adapterSettings()` → `CommerceGatewayFactory::settings()` |
| Player Item Market | the same runtime |
| Workshop | the same runtime |
| Player warehouse (inventory, warehouse, extended vault) | `itemCommerce()->api()->inventory()` |
| OmniDragon (Zenda) Editor warehouse & inventory | the same runtime's storage gateway |
| AdminCP Server Mode / commerce setup | `serverModes()->commerceSetup()` |

`CommerceGatewayFactory::settings()` fails closed when the **activated** contract has no commerce section,
with `'Universal SDK commerce mapping is not configured…'` — the legacy Commerce Core mappings are
deliberately not allowed to override an activated draft.

## 2. The root cause

The commerce extension is **reviewed data bound to the universal mappings**. It is staged into the draft by
`CommerceGatewayFactory::stageLegacy()` and validated by `fromContract()`, which refuses any extension whose
table or column identifiers disagree with the draft's own mappings.

Two draft writers could silently drop it:

1. **`POST /admin/autodraft/create`** → `UniversalDraftCreator::create()` builds a contract with no
   `commerce` key at all (it is discovered from SQL metadata), and `SystemModule` then staged it **over the
   draft**. A previously staged and reviewed commerce extension was destroyed with no warning.
2. **`POST /admin/autodraft/autoconfigure`** → `UniversalDraftCreator::autoConfigure()` copied the extension
   from `$existing` **only when `$existing` was the draft**, and did so **without validating it** against the
   new contract. When the draft had lost the extension but the active contract still had it, the extension
   was lost for good; when the copy no longer fitted the new mappings, an incompatible extension was staged.

The draft is the sole compatibility authority, so the draft owner is the only layer that may decide whether a
reviewed extension survives a replacement. It did not.

## 3. The fix

### 3.1 The extension owner decides — `CommerceGatewayFactory`

Two new methods, next to `fromContract()`:

- `tryCarryExtension(array $contract, array $sources, array $site): array` — returns
  `[$contract, $reason]`. It carries a reviewed extension from the first source that has one onto a
  replacement contract **only when `fromContract()` still accepts it**. When it does not, the reason is
  returned and **no half-applied extension is left behind**.
- `carryExtension(array $contract, array $sources, array $site): array` — the same, but refuses the
  replacement with the reason.

### 3.2 The draft owner enforces it — `AutoDraftRuntime::stage()`

```php
$contract = CommerceGatewayFactory::carryExtension(
    $contract,
    [$stored['game_autodraft']['draft'] ?? null, $stored['game_autodraft']['active'] ?? null],
    $this->config->legacy()
);
```

Every draft writer funnels through `stage()`, so both routes are covered by one guard. The stored **draft**
and the stored **active** contract are both preservation sources, which closes the case where the draft lost
the extension but the activated contract still carries it. A replacement that cannot keep the extension is
**refused with the reason**, and the stored draft is left byte-for-byte unchanged.

### 3.3 The discovery tool reports instead of guessing — `UniversalDraftCreator::autoConfigure()`

The raw copy became a validated carry. When the extension cannot be kept, the candidate is **not** offered for
staging: `complete` becomes `false`, the contract is `null`, and the reason is added to `errors`. Nothing is
staged and the operator sees why.

### 3.4 The draft check now reports the gap — `AutoDraftRuntime::check()`

The draft check only inspected the commerce section **when it was present** (`if (isset($contract['commerce']))`),
so a draft with no commerce contract passed the check and could be activated. The runtime then refused every
commerce surface, and the operator learned about it only after activating.

The check now reports the gap:

- a deployment that **expects** commerce to work (the `commerce-core` settings say `enabled`) — the gap is an
  **error**, so `activate()` refuses and the previously active contract is left untouched;
- a deployment that **never enabled** commerce — the gap is a **warning**, so a site that does not run the
  commerce surfaces can still activate its draft.

Only an explicit switch counts. A deployment that never configured commerce is not blocked.

### 3.5 The administration workspace names the cause

`admincp/modules/commerce_core.php` replaced every non-`DomainException` failure with *"Commerce Core data is
unavailable. Check the Core setup and database permissions."* — which sent the operator to the wrong place,
because a missing commerce contract is imported from **Server Modes**, not from the Core setup. The workspace
now reports the cause (`get_class($error)` and the message) and names the audit entry that recorded it. The
module already surfaced raw exception messages elsewhere (`Thumbnail stream error: …`), so this matches its own
convention on an administrator-only page.

### 3.6 The refusal became actionable

```
Missing Universal SDK commerce contract. Import the commerce contract into the universal draft and
activate it: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces
cannot resolve a commerce contract without it.
```

The message now names the remedy and the surfaces it unblocks.

## 4. The proof

### 4.1 Unit suite — `tests/CommerceCore/Unit/SdkCommerceContractContinuityTest.php` (16 checks)

- A replacement draft **keeps** the reviewed commerce contract, with its reviewed identifiers intact.
- A replacement that cannot keep it is **refused**, and the stored draft is unchanged.
- The **active** contract keeps a commerce contract that the draft lost.
- A fresh installation with no reviewed contract anywhere stages unchanged.
- The refusal names the missing contract, the remedy, and the surfaces it unblocks.
- A refused carry never leaves a half-applied extension behind.

### 4.2 Unit suite — `tests/CommerceCore/Unit/SdkCommerceDraftActivationTest.php` (14 checks)

- A draft that carries the commerce contract passes the check, with no commerce gap reported.
- A draft without one **fails** the check, and the error names the missing contract and the remedy on its own,
  not hidden among mapping errors.
- Activation of such a draft is **refused**, and the active contract is left unchanged.
- A deployment with commerce switched off is **warned**, not blocked.
- A deployment that never configured commerce is also warned, not blocked.
- Importing the commerce contract clears the gap and the check passes again.
- The administration workspace no longer replaces the cause with a generic instruction.

### 4.3 Compatibility gate — `dev/tests/sdk-surface-compatibility.php` (154 checks, +9)

A new `contract` layer in the gate proves the same property with the legacy Commerce Core autoload refused,
and adds the runtime refusal:

- A replacement draft keeps the reviewed commerce contract.
- A replacement that cannot keep it is refused, the refusal names the action, and nothing is staged.
- The active contract keeps a commerce contract that the draft lost.
- A missing contract is refused by name, with the remedy and the surfaces.
- An activated contract without the extension **fails closed** with the actionable message, never with a
  legacy fallback.
- A commerce-less draft **fails the draft check** with the actionable message, and activation is refused.
- A deployment with commerce switched off, or that never enabled it, is warned instead of blocked.

### 4.4 How to run it

```
C:\xampp\php\php.exe dev\fast.php compat
```

## 5. Profile inventories — status

The per-profile inventory and warehouse layouts are the `includes/config/*.tables.php` mapping files
(`_CLMN_CHR_INV_` → `Inventory`, `_TBL_CHR_` → the character table, and so on). `ServerModes::baseCatalog()`
parses them and they still feed three things:

- the AdminCP profile list and its editable per-profile mapping overrides (`ServerModes::profiles()`,
  `overrides()`, `resolvedCatalog()`),
- the **discovery** catalog the draft-creation wizard reads (`detectionCatalogs()`),
- the profile draft-versus-active comparison.

What has already moved: under draft authority the **runtime** authority is the activated draft, not the
profile — `ServerModes::adapter()` and `ServerModes::supports()` both return the draft's values when a draft
is activated, and the commerce contract is owned by the draft alone (`fromContract()` refuses any legacy
override). So a profile's inventory column names are **evidence for review**, not a second authority over an
activated draft.

What is still open: the profile mapping files remain a runtime-adjacent layer rather than being dissolved
into the draft. That is the remaining "profile/host authority removal" item, and it is a separate slice from
this one.

## 6. Validation

- Portable unit baseline: **8,467 checks / 157 isolated suites** (was 8,453 / 156).
- New suites: `SdkCommerceContractContinuityTest` (16 checks), `SdkCommerceDraftActivationTest` (14 checks).
- Compatibility gate: **154 checks** (was 145).
- `dev/fast.php compat`: both gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate (`dev/tests/php-compatibility.php`) scans 1,632 files and passes.
- All changed files lint clean.
- No installed configuration, live SQL, HTTP, provider, migration or activation action.

Operator recovery for an installation already in this state: `docs/COMMERCE_CONTRACT_OPERATOR_RUNBOOK.md`.

## 7. Still open

1. **The SDK storage authority still resolves two Commerce-owned classes** — `GridMapService` (the 2D packing
   engine) and the `Hex*ByteCodec` / `ItemCodecCatalog` family. Moving them into the SDK is the
   highest-leverage remaining step.
2. **Two storage authorities still share one table set** — the player warehouse page uses the Commerce
   numbered-vault authority while the editor uses the SDK authority; the offline proof exists twice.
3. **The editor cannot read `ext_warehouse`** — `PlayerVisual` admits only `warehouse` and `inventory`.
4. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
