# The typed Omniversal SDK entry point now exists — 2026-10-30

**Slice:** the Commerce administration workspace and the commerce-contract import action both failed with
`Call to undefined function omniversalSdk()`.
**Status:** implemented and verified.

## 1. What the operator saw

```
Commerce Core data is unavailable (Error): Call to undefined function omniversalSdk()
The cause was recorded as COMMERCE_ADMIN_FAILED.
```

and, on the Server Modes page:

```
Omniversal SDK / Commerce setup & diagnostics
Active commerce contract      missing
Staged commerce contract      missing
```

The second block was accurate: the draft carries no commerce contract, so the runtime keeps commerce closed.
That is a configuration state, and it is recoverable.

The first block was a **defect**, and it had been hiding behind a generic sentence until the administration
workspace was changed to report the real cause.

## 2. The root cause

The Omniversal SDK is reached through a global helper, `omniversalSdk()`, exactly as `backend()` reaches the
kernel. The docs, the data-access inventory and the SDK's own code all use that idiom — it is the documented
typed SDK entry point.

**The helper was never defined.** `includes/backend/bootstrap.php` defined `backend()` and nothing else, so
every bare `omniversalSdk()` call in production resolved to an undefined function:

| Call site | What it broke |
| :--- | :--- |
| `admincp/modules/commerce_core.php:37` | the Commerce administration workspace |
| `admincp/modules/commerce_core/context.php:49` | the commerce workspace context |
| `admincp/inc/autodraft.php:41` | **the "import the commerce contract into draft" action** |
| `modules/character-market.php:41` | the player character market |
| `includes/backend/src/Character/PublicArmory.php:24` | the public armory inventory probe |
| `includes/backend/src/Database/Universal/CompatibilityDashboard.php:128` | the compatibility dashboard codec probe |

The third one is the important one: the action that imports the reviewed commerce contract into the draft —
the remedy for a missing commerce contract — was itself broken by the same undefined function.

## 3. The fix

`includes/backend/bootstrap.php` now defines the helper next to `backend()`:

```php
if (!function_exists('omniversalSdk')) {
    function omniversalSdk(): \WebEngine\Backend\Omniversal\OmniversalSdkInterface
    {
        return backend()->omniversalSdk();
    }
}
```

It resolves **through the kernel**, so it never publishes a second SDK: the helper hands back the one SDK the
kernel published. `function_exists` guards it, so a host that loads the autoloader without the bootstrap keeps
working.

The two SDK files that call the helper now guard it explicitly, because the native package loads the
autoloader but never the bootstrap:

```php
function_exists('backend') && function_exists('omniversalSdk') && backend()->services()->has('omniversal.item-commerce-runtime')
    ? omniversalSdk()->itemCommerce()
    : null;
```

## 4. The proof

### Runtime — `dev/tests/sdk-entry-point.php` (4 checks)

Boots the backend the way the site does, in a child process, and proves that the helper exists, resolves
through the kernel, hands back the one SDK the kernel published, and reaches the same commerce runtime the
kernel published. The kernel is lazy: no connection, no write, no activation.

This gate is part of `dev\fast.php compat`.

### Source level — `tests/CommerceCore/Unit/SdkEntryPointOwnershipTest.php` (18 checks)

Part of the portable baseline, so a regression is caught before release:

- the helper is defined, declares the SDK contract, resolves through the kernel, and sits beside the kernel
  helper;
- the host entry points that load it are proven: the public site (`includes/webengine.php`), the shared page
  helpers (`includes/functions.php`), the administration console (`admincp/index.php`) and the public API
  (`api/bootstrap.php`);
- the set of bare call sites is **asserted**, not assumed, so a new one must be reviewed before it is added;
- an SDK file that calls the helper guards it;
- the administration workspace names the cause of a failed read.

### Coverage increased, it did not shrink

`dev/tests/sdk-commerce-independent.php` scans the SDK tree for types that must load without the legacy
package. It now scans `Omniversal` as well as `Commerce` and `Database/Universal/Commerce`, because the
codecs and the packing engine moved into it: **487 checks**, up from 338.

## 5. What the operator still has to do

The helper being defined does not create a commerce contract. The Server Modes page is telling the truth:
both the active and the staged commerce contract are missing. The recovery path is now reachable for the
first time:

1. **Server Modes → Universal website draft → Discover standalone draft** (or *AutoConfigure universal draft*
   with your mapping corrections).
2. **Import commerce database contract into draft** — this action now works; it was failing with the
   undefined function.
3. **Check database** — the report states whether the draft can serve the commerce surfaces.
4. **Check & activate** — activation repeats the check and refuses while the draft still cannot serve
   commerce and your deployment expects it to.

Full detail: `docs/COMMERCE_CONTRACT_OPERATOR_RUNBOOK.md`.

## 6. Validation

- Portable unit baseline: **8,493 checks / 158 isolated suites**.
- `dev/fast.php compat`: **three** SDK gates pass — independent composition 487, surface compatibility 196,
  entry point runtime 4.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,640 files and passes.
- All surface fixtures pass: webshop multi-warehouse 508, workshop page 127, market page 4, commerce page
  errors 6, admin player storage 9, admin players 48, player visual 19, warehouse container 23, admin
  workspace, admin commerce config.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 7. Still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set,
   separated structurally rather than by a runtime guard.
2. **The editor cannot read `ext_warehouse`** — `PlayerVisual` admits only `warehouse` and `inventory`.
3. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
4. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
5. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
