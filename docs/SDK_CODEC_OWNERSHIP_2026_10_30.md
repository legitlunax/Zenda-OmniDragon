# Omniversal SDK owns the item codecs and the 2D packing engine — 2026-10-30

**Slice:** close the last structural inversion between the SDK and the commerce domain.
**Status:** implemented and verified.

## 1. What was inverted

The Omniversal SDK is the platform's sole authority for data, mapping, relationships, **codecs** and
persistence. Two pieces of that authority still lived in the commerce domain, so the SDK's own machinery
imported the commerce domain to do its job:

| SDK file | Imported from the commerce domain | What it is |
| :--- | :--- | :--- |
| `Database/Universal/UniversalStorageEngine.php` | `Commerce\Domain\Storage\GridMapService` | the 2D packing engine — which cells an item may occupy |
| `Database/Universal/ItemCodecFramework.php` | `Commerce\Contracts\ItemCodecInterface`, `Commerce\Domain\Items\ItemCodecCatalog`, `Hex10/16/25/32ByteCodec` | the item byte layouts and the codec vocabulary |

The consequence was structural, not cosmetic: the SDK's storage authority — the thing that reads and writes
the character's inventory, the equipment and the warehouse blob — could not be composed without the commerce
domain. That is the dependency the retirement plan named as the highest-leverage remaining step.

## 2. What moved

| Was | Now |
| :--- | :--- |
| `WebEngine\Backend\Commerce\Contracts\ItemCodecInterface` | `WebEngine\Backend\Omniversal\Items\ItemCodecInterface` |
| `WebEngine\Backend\Commerce\Domain\Items\ItemFields` | `WebEngine\Backend\Omniversal\Items\ItemFields` |
| `WebEngine\Backend\Commerce\Domain\Items\Hex10ByteCodec` | `WebEngine\Backend\Omniversal\Items\Hex10ByteCodec` |
| `WebEngine\Backend\Commerce\Domain\Items\Hex16ByteCodec` | `WebEngine\Backend\Omniversal\Items\Hex16ByteCodec` |
| `WebEngine\Backend\Commerce\Domain\Items\Hex25ByteCodec` | `WebEngine\Backend\Omniversal\Items\Hex25ByteCodec` |
| `WebEngine\Backend\Commerce\Domain\Items\Hex32ByteCodec` | `WebEngine\Backend\Omniversal\Items\Hex32ByteCodec` |
| `WebEngine\Backend\Commerce\Domain\Items\ItemCodecCatalog` | `WebEngine\Backend\Omniversal\Items\ItemCodecCatalog` |
| `WebEngine\Backend\Commerce\Domain\Storage\GridMapService` | `WebEngine\Backend\Omniversal\Storage\GridMapService` |

The commerce-domain files remain as **identity-preserving forwarders** (`class_alias`), exactly the pattern
the retired legacy package already used. Every historical name still resolves, and there is still exactly one
implementation of each codec.

## 3. The finding that shaped the change

**An alias cannot serve as a parameter type.** When a declaration names an alias, PHP resolves that name
lazily, at call time. If the alias is not already registered at that moment, the resolution loads the
forwarder, and the type check then rejects an instance of the original class:

```
TypeError: MultiWarehouseService::__construct(): Argument #3 ($codec) must be of type
WebEngine\Backend\Commerce\Contracts\ItemCodecInterface,
WebEngine\Backend\Omniversal\Items\Hex16ByteCodec given
```

The same alias works for `implements` (resolved eagerly when the class is declared) and for `instanceof`.
It fails only for a lazily resolved declaration.

So every **type declaration** was repointed to the canonical SDK name — 19 production files plus the install
CLI. The historical names stay available for reflection, for the retired legacy package and for any
deployment that still names them.

This is the one place where a pure alias-forwarder strategy is not enough, and it is worth knowing before the
next transfer.

## 4. The queued-delivery fingerprint

`TransactionCoordinator::codecFingerprintIdentity()` names the codec that signed a queued delivery, so a
pending delivery is recognised after a transfer. The canonical classes moved, so the map had to move with
them — while the **historical values stayed byte for byte the same**:

```
WebEngine\Backend\Omniversal\Items\Hex16ByteCodec  =>  ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec
```

Without this, a delivery that was already queued would have been signed with a different fingerprint and
would have been delivered twice. The compatibility gate now proves this for all four codecs.

## 5. The proof

### The compatibility gate — `dev/tests/sdk-surface-compatibility.php`

A new `sdk-ownership` layer proves, with the legacy Commerce Core autoload refused:

- the SDK owns the codec contract, the field normalizer, the four byte layouts, the codec catalogue and the
  2D packing engine, and each implementation lives in the Omniversal SDK tree;
- every commerce-domain name still resolves and resolves to the Omniversal SDK owner;
- the SDK's own storage and codec machinery names **no** commerce-domain class;
- a queued delivery keeps its exact historical codec fingerprint.

### The unit suites

- `SdkItemMechanismOwnershipTest` and `SdkItemGatewayOwnershipTest` now distinguish a file that **owns**
  execution from a file that is a **compatibility forwarder** to the SDK. Both assert that a forwarder owns no
  execution and points at the Omniversal SDK, so "no second implementation" is now proven for the transferred
  classes as well.
- `dev/tests/draft-item-format-consistency.php` and `dev/tests/draft-storage-translation.php` still pass
  unchanged: the codec width still has exactly one owner and the storage translation still activates.

## 6. Validation

- Portable unit baseline: **8,475 checks / 157 isolated suites**.
- Compatibility gate: **196 checks** (154 + the 42-check ownership layer).
- `dev/fast.php compat`: both gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,632 files and passes.
- Surface fixtures, all passing: webshop multi-warehouse 508, workshop page 127, market page 4, commerce page
  errors 6, admin player storage 9, admin players 48, omniversal player visual 19, warehouse container 23,
  draft item format consistency, draft storage translation, independent SDK composition 338.
- No installed configuration, live SQL, HTTP, provider, migration or activation action.

## 7. Still open

1. **The player warehouse page and the editor use two different storage authorities.** The page goes through the
   commerce numbered-vault path (`MultiWarehouseService` → `MssqlStorageContainer`), the editor through the SDK
   authority (`PlayerStorage` → `UniversalStorageEngine`). They share one table set and are separated
   structurally rather than by a runtime guard; safety rests on CAS-on-blob, and the offline proof exists twice.
   This is now the largest remaining structural item.
2. **The editor cannot read `ext_warehouse`.** `PlayerVisual` admits only `warehouse` and `inventory`, so the
   extended vault is unreachable from the admin editor even though `PlayerStorage` exposes it and
   `StorageModule` serves it.
3. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap. Retiring it is a site-wide milestone that needs its own gate for user code that may
   still catch the historical exception names.
4. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
5. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
