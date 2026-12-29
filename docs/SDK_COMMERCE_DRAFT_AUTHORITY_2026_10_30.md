# Commerce never works by itself — 2026-10-30

**Slice:** the universal draft becomes the only authority that sets up and configures commerce.
**Status:** implemented and verified.

## 1. The rule

The architecture has said it all along — *"the reviewed, versioned, activated draft becomes the sole
compatibility authority, with no hidden profile fallback"* and *"No SDK archive may be loaded as a fallback"* —
but the runtime still had one more fallback. `CommerceGatewayFactory::settings()` ended with:

```php
// Compatibility path while existing installations migrate. No configuration writes.
return self::legacySettings($site, $legacyCommerce);
```

So with **no** activated draft, the commerce gateway was built from the legacy Commerce Core settings —
the legacy table names, the legacy `enabled` switch and the legacy reset constant. Commerce worked *by
itself*, on its own configuration, with the draft watching from the side. That is exactly what must not
happen: the draft is the authority that sets up and configures commerce, so a deployment that has not
activated one has not configured commerce.

## 2. What changed

### 2.1 The runtime refuses without an activated draft

`CommerceGatewayFactory::settings()` now refuses when no draft is active:

> Commerce is not configured. The universal draft is the only authority that sets up and configures
> commerce: create, stage and activate a universal draft with a reviewed commerce contract. Legacy Commerce
> Core settings cannot configure commerce by themselves.

The legacy settings remain **migration input** — they are what the operator imports into the draft — but
they can never be a runtime authority.

### 2.2 A candidate is not an authority, and is resolved separately

Resolving a runtime authority and resolving a *candidate* are different questions. The operator's tools —
schema detection, the compatibility review, the serial allocator review, the approval review and the legacy
import — must work **before** a draft exists, because the draft is what the operator is about to create.

So the private `legacySettings()` became the public **`candidateSettings()`**, with the rule written on it:

```php
/**
 * Candidate settings for review, detection and migration.
 *
 * These are never a runtime authority. The universal draft is. ...
 */
```

`ItemCommerceRuntime` now has both: `adapterSettings()` resolves the **runtime authority** (the draft) and
`candidateSettings()` resolves a **candidate**. The runtime paths — `adapter()`, `codec()`,
`currencyCatalog()`, `compatibilityValidator()` and the activation gate — use the authority; the review and
detection paths use the candidate.

### 2.3 The activation gate asks whether it is activating first

The settings activation gate resolved the gateway settings *before* deciding whether it was activating
anything, so a draft that would not activate commerce still demanded a runtime authority. The order is now
correct:

```php
$activating = !empty($next['enabled']) || !empty(array_filter($next['subsystems'] ?? []));
if (!$activating) return;
$adapterSettings = $this->adapterSettings($next);
```

A settings draft that stays disabled is saved for review without needing an authority. A settings draft that
*would* activate commerce is checked against the authority that will actually serve it — and that authority
is the universal draft, so the legacy settings can no longer activate commerce on their own.

## 3. The proof

### New suite — `tests/CommerceCore/Unit/SdkCommerceDraftAuthorityTest.php` (15 checks)

- Commerce **refuses** without an activated draft, and the refusal names the universal draft as the only
  authority and says the legacy settings cannot configure commerce by themselves.
- A **staged** draft does not unlock commerce before it is activated.
- An **activated** draft is the authority: it owns the mappings and the business enable switch.
- The **legacy settings cannot override** the activated draft's mappings or item codec.
- An activated draft **without** a commerce contract fails closed, naming the missing mapping.
- The operator's tools still work **before** a draft exists: the saved settings are readable as migration
  input, schema detection succeeds, and the compatibility and serial reviews answer.

### The compatibility gate — `dev/tests/sdk-surface-compatibility.php` (199 checks, +3)

The gate proves the refusal end to end with the legacy autoload refused: commerce refuses to work without an
activated universal draft, and the refusal names the draft and the reason.

### The suites that compose commerce now model production

Four suites composed commerce without any draft. They now receive the authority production requires, through
the shared builder `dev/tests/Support/DraftAuthority.php` (mirrored at
`tests/CommerceCore/Support/DraftAuthority.php`), which stages and activates a reviewed universal draft with
a commerce contract.

## 4. A defect this slice introduced and fixed

While making the change I found that my own compatibility gate had been writing a configuration file into the
**workspace root** on every run: it built its repository from the workspace root instead of an owned
temporary directory, so it left `webengine.json` and `webengine.json.lock` behind. It never touched the
installed configuration (`includes/config/webengine.json`), but it was still a stray write.

The gate now keeps its configuration in an owned temporary directory and removes it again. Both stray files
were removed. The installed configuration was never written by any fixture: the only write to
`includes/config/webengine.json` in this session was the operator's own draft staging.

## 5. Validation

- Portable unit baseline: **8,508 checks / 159 isolated suites** (was 8,493 / 158).
- New suite: `SdkCommerceDraftAuthorityTest`, **15 checks**.
- Compatibility gate: **199 checks** (was 196).
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- All administration and surface fixtures pass: webshop multi-warehouse 508, workshop page 127, admin
  workspace 224, admin commerce config 106, admin players 48, player visual 19, warehouse container 23,
  commerce page errors 6, market page 4, contract preparation 24, commerce setup administration 49, server
  mode admin 233, runner plan 186, independent composition.
- The PHP 7.4 compatibility gate scans 1,643 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 6. What the operator sees

Commerce is closed until a universal draft is activated with a reviewed commerce contract, and the refusal
says so and names the action:

> Commerce is not configured. The universal draft is the only authority that sets up and configures
> commerce: create, stage and activate a universal draft with a reviewed commerce contract. Legacy Commerce
> Core settings cannot configure commerce by themselves.

The Server Modes page carries the whole path: **Discover standalone draft** → **Import commerce database
contract into draft** → **Check database** → **Check & activate**.

## 7. Still open

1. **The reviewed commerce contract JSON box is empty for a draft with no commerce contract.** It should show
   a candidate template bound to the draft's identifiers, with the serial evidence explicitly empty.
2. **The player warehouse page and the editor use two different storage authorities** over one table set.
3. **The editor cannot read `ext_warehouse`.**
4. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
