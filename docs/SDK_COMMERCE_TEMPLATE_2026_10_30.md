# The reviewed commerce contract box starts from a template — 2026-10-30

**Slice:** the last thing standing between the operator and a self-serve commerce setup.
**Status:** implemented and verified.

## 1. The problem

The draft's *Reviewed commerce contract JSON* box was **empty** for a draft that carried no commerce
contract. The operator was told to *"supply the complete explicit mappings, logical connections, currencies,
item codec and existing approval evidence"* — and given nothing to start from.

That is exactly the work the draft already does. The universal discovery knows the account, status and
character tables and columns; the operator's problem is not the identifiers, it is the **geometry, the
currency mappings, the serial allocator and the approvals**, which need human review against a live schema.

So the box now starts from a **template bound to the draft**.

## 2. What the template is

| Part | Comes from |
| :--- | :--- |
| account, status and character tables, columns, logical connections | **the draft** |
| the vault mappings | the draft's storage declaration, or the profile geometry when it declares none |
| geometry, codec, item width, currency and vault vocabulary | the profile |
| `enabled`, `format_verified`, `format_evidence`, `allow_unreviewed_serial_allocator`, every subsystem | **off** |
| the **serial section** | **absent** |

The serial section is the one part the template never supplies, and that is deliberate. An item serial
allocator fingerprint is an owner decision, so the template carries no `serial` key at all — and the
**existing** validator then refuses it by name:

```
Incomplete Universal SDK commerce contract: serial
```

So the template is a starting point, never a contract the runtime could accept. The operator sees exactly
what is missing, by name, and the system still refuses until they supply the reviewed serial evidence.

## 3. A bug this slice found

The first implementation did not show the template, and the reason was worth fixing:

```php
$stagedCommerce = is_array($commerceReadiness['commerce'] ?? null) ? $commerceReadiness['commerce'] : null;
```

An **empty** commerce section (`[]`) is the *absence* of a contract, but `is_array([])` is true — so the box
rendered a literal `[]` instead of the template. The same applied to a prepared candidate with an empty
commerce section. Both now treat an empty array as absent.

This is the second time the *absence* of commerce data was mistaken for commerce data in this area. The
runtime already refuses an active contract with no commerce; the editor now refuses to pretend an empty
section is one.

## 4. The proof

### New suite — `tests/CommerceCore/Unit/SdkCommerceTemplateTest.php` (19 checks)

- the template carries the draft's character table, owner column, account table, logical connection and
  schema, and the vault mappings the runtime expects;
- every approval is off: not enabled, not format-verified, no format evidence, no unreviewed serial
  allocator, every subsystem off;
- the template names **no** serial allocator;
- the existing validator refuses the template by name — *Incomplete Universal SDK commerce contract:
  serial*;
- supplying the reviewed serial evidence completes the contract, which still carries the draft identifiers and
  still needs the format approval and the subsystem switches;
- a template for a draft that declares no storage still carries the vault mappings.

### `dev/tests/sdk-commerce-setup.php` — 57 checks (was 52)

Renders the universal draft against a stub whose staged commerce section is empty and whose draft carries no
commerce contract, and proves the box is never empty: it holds a template bound to the draft, with the draft's
character table, with **no** serial section, and the editor says so.

The prepared-candidate assertions still run against the original stub, and the template render restores it, so
the two halves stay independent.

## 5. The operator path, end to end

1. **Server Modes → Universal website draft → AutoConfigure universal draft** — discovers the mappings.
2. The *Reviewed commerce contract JSON* box now shows a **template with your tables and columns already
   filled in**.
3. Fill in the geometry, the currency mappings and the **item serial allocator** (the *Review item serial
   allocator* button prepares it), and record the format evidence.
4. **Stage reviewed commerce contract** — refused by name until the serial section is present.
5. **Check database** → **Check & activate**.

## 6. Validation

- Portable unit baseline: **8,561 checks / 161 isolated suites** (was 8,542 / 160).
- New suite: `SdkCommerceTemplateTest`, **19 checks**.
- `dev/tests/sdk-commerce-setup.php`: **57 checks** (was 52).
- All other administration and surface fixtures unchanged and passing: server mode admin 233, admin workspace
  221, admin commerce config 106, contract preparation 24, independent composition 488, webshop
  multi-warehouse 508, workshop page 127, admin players 48, runner plan 186.
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,647 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 7. Still open

1. **Delete the orphaned Commerce Core setup and diagnostics panels** and the fixture branch that renders them.
2. **The player warehouse page and the editor use two different storage authorities** over one table set.
3. **The editor cannot read `ext_warehouse`.**
4. **The global legacy autoload bridge is still eager.**
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
