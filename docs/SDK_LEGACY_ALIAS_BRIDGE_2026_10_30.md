# The historical names must keep catching — 2026-10-30

**Slice:** the eager legacy compatibility bridge in `includes/backend/autoload.php`.
**Status:** investigated, the eager bridge is kept on purpose, and the reason is now proven by a permanent test.

## 1. What was attempted

The SDK retirement removed every production reference to the historical `ZendaMod\CommerceCore\…` namespace.
The last thing standing was the compatibility bridge in `includes/backend/autoload.php`: a block of
`interface_exists()` / `class_exists()` / `trait_exists()` calls that register the historical names as
aliases of the canonical SDK types, so third-party code and historical call sites keep working.

The obvious next move was to make that block **lazy** — register the aliases only when something actually
resolves a historical name — and retire the eager cost.

## 2. Why laziness is not safe

The lazy experiment was implemented and then reverted, because it broke real behaviour.

PHP resolves a `catch` type when the **try block is compiled**. It does **not** autoload the caught type
there. The consequence is precise and was verified empirically:

| resolution site | autoloaded by PHP? |
| :--- | :--- |
| `catch (LegacyName $e)` | **no** — resolved at compile time |
| parameter type declaration | yes |
| `implements` / `instanceof` | yes |
| `new LegacyName` | yes |

So a historical `catch` only matches when the alias is **already registered**. With a lazy bridge:

- the alias is not registered at compile time,
- the canonical SDK exception is thrown,
- the catch does not match, and the failure escapes as an unexpected error.

Measured with a probe: `legacy loaded after the catch: false`.

Removing the eager block broke two suites immediately:

- `tests/CommerceCore/Unit/AdaptersTest.php` — *"Commerce database operation failed. SQLSTATE 22001.
  Database code 2628."* (the historical catch stopped catching, so the assertion never ran);
- `dev/tests/webshop-multiwarehouse.php` — the same class of failure.

All the historical catches in this repository live in tests and fixtures
(`tests/CommerceCore/Unit/CatalogDeletionTest.php`, `tests/CommerceCore/Unit/AdaptersTest.php`,
`dev/tests/webshop-multiwarehouse.php`), but **the repository is not the boundary**. A third-party plugin
may catch a historical name the same way, and the failure would only appear in production.

## 3. The decision

**Keep the eager bridge.** It is not legacy commerce logic — it is a *type identity* guarantee. Each
historical name forwards to the canonical SDK type, so the historical name and the SDK name are one entry
in the class table, never two.

The eager block was restored verbatim, with a comment that records the PHP catch semantics so the next
reader does not re-attempt the same experiment.

A second, independent fact is recorded in the same file: a string-based historical ancestry check does not
autoload the compared base either, which is why `FeatureWorkspace` is registered eagerly as well.

## 4. The proof

### `tests/CommerceCore/Unit/SdkLegacyAliasResolutionTest.php` — 114 checks

The suite now guards the *eager* bridge instead of laziness, and it fails loudly if anyone makes it lazy
again:

1. **Identity** — for all 38 historical names: the name is registered, and the historical name and the
   canonical SDK type are **one identity** (same `ReflectionClass::getName()`) served by the same file.
2. **The historical catch still catches** — a canonical
   `DatabaseOperationException` is caught by `catch (ZendaMod\CommerceCore\Persistence\DatabaseOperationException)`,
   and a canonical `CommerceCoreException` is caught by its historical name, keeping its error code.
   These two checks are the ones that fail under a lazy bridge.
3. **The historical ancestry check still holds** — an SDK workspace instance still satisfies
   `instanceof ZendaMod\CommerceCore\Admin\FeatureWorkspace`.

## 5. Validation

- Portable unit baseline: **8,699 checks / 163 isolated suites** (was 8,585 / 162).
- New suite: `SdkLegacyAliasResolutionTest`, **114 checks**.
- `dev/fast.php compat`: three SDK gates pass — independent composition 490, surface compatibility 214,
  entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,646 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 6. What is still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set.
2. **The editor cannot read `ext_warehouse`.**
3. **Profile/host authority removal.**
4. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
5. Browser integration, live SQL Server credential login and deployment validation remain separate gates.

The bridge itself is now *documented and guarded* rather than pending: it is a deliberate, permanent
compatibility surface, not a retirement step.
