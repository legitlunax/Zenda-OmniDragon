# The editor reaches the additional vault — 2026-10-30

**Slice:** the OmniDragon (Zenda) Editor could not read the extended vault, even though the SDK could.
**Status:** implemented and verified.

## 1. The gap

The SDK storage authority has always supported the additional vault. `PlayerStorage::read()` answers
`ext_warehouse` for a given vault page, `PlayerStorage::spec()` names the page, and
`UniversalStorageEngine::getExtendedWarehouse()` reads the page and refuses one the deployment does not
publish.

The **editor** could not reach it. `PlayerVisual::read()` admitted only two container types:

```php
if (!in_array($type, ['warehouse','inventory'], true))
    throw new \DomainException('This snapshot requires a verified SDK adaptation and is not enabled.');
```

So the editor's warehouse button could open the account warehouse but not a vault page, even where the
deployment publishes one. The capability existed; the editor was the only thing standing in front of it.

## 2. What changed

### 2.1 `PlayerVisual` reads a vault page

`ext_warehouse` is now an admitted container. The page comes from the request, is bounded, and is passed to
the storage gateway:

```php
$page = filter_var($query['vault'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4096]]);
if ($page === false) throw new \InvalidArgumentException('Invalid vault page.');
$vault = (int)$page;
$data = $storage->read($type, $account, $character, $vault);
```

The page is only bounded here. **Whether the deployment publishes a vault is the authority's answer**: the
storage gateway returns nothing for a page it does not publish, and the editor reports *"This deployment does
not publish a readable container."*

Two details that matter:

- **the resource names the page** — `['type'=>'ext_warehouse','character'=>'','vault'=>2]` — so a consumer
  knows which page it read;
- **the version names the page too** — `expected_version` is a hash over
  `account|character|type|vault|bytes` for a vault, so **two vault pages are two different versions** of the
  same account. Without that, two pages would share one version and a consumer could not tell them apart.

### 2.2 The editor exposes it

The editor footer gains an **Additional vaults** action beside **Warehouse**. It opens a pane with a page
number, reads `type: 'ext_warehouse'` through the same SDK snapshot route, and renders the page's items as a
table — slot, item, rarity and bytes. The page is bounded in the browser too (1..4096), and the server
validates it again.

The editor still refuses a container the SDK does not know at all.

## 3. The proof

### The compatibility gate — 214 checks (was 196)

The editor phase now proves, with the legacy Commerce Core autoload refused:

- the editor reads the additional vault through the SDK storage gateway;
- the read names the page it read, carries the verified geometry and certifies **no** write readiness;
- **two vault pages are two versions** of the same account;
- a page the deployment does not publish is refused;
- an invalid page is refused before any storage read;
- a container the SDK does not know is still refused, and the refusal still says why;
- the editor renders the additional-vault action and asks the SDK snapshot for the extended warehouse.

### The editor's own fixtures

`dev/tests/omniversal-player-visual-ui.js` and `dev/tests/admin-player-storage.php` pass unchanged. The editor's
DOM code has no offline coverage — the fixture returns early without a document — so the UI wiring is asserted
at the source level by the gate, and the file's syntax is checked.

## 4. Validation

- Portable unit baseline: **8,585 checks / 162 isolated suites** — no regression.
- Compatibility gate: **214 checks** (was 196).
- `dev/verify.php` portable baseline: **passed**.
- The AdminCP data-access inventory was regenerated (124 files) after the editor view changed; the disclosure
  fixture passes **429 checks**.
- The PHP 7.4 compatibility gate scans 1,647 files and passes; the editor JavaScript parses clean.
- All administration and surface fixtures pass unchanged.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. Still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set. The
   editor now reaches the extended vault through the SDK authority; the player page still reads through the
   commerce numbered-vault path. Unifying them is the last structural item.
2. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
3. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
4. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
5. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
