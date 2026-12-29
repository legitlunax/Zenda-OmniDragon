# Universal MU Online Commerce Core (MSSQL Edition)

Architecture, implementation, compatibility matrix and integration guide for ZendaMod CMS Commerce Core.

Catalog gallery previews use the server-generated AdminCP route for search, thumbnails and the selected image, including subfolder installations. Image paths are query-encoded once; reference assets remain behind the authenticated thumbnail endpoint. Catalog miniatures resolve from the website's `templates/default/img/items` directory. Active artwork can be indexed even when developer reference collections are absent. Verify with `node dev/tests/catalog-gallery.js` and the isolated `Unit/AdminTest.php` suite; no installed bootstrap or SQL is needed.

## 1. Emulator Compatibility Matrix

Commerce Core targets Microsoft SQL Server exclusively (`pdo_odbc`, `sqlsrv`, `pdo_sqlsrv`, `pdo_dblib`) using a strict Ports-and-Adapters (Hexagonal) architecture. All storage, item codecs, and currency operations are validated through `SchemaDiagnosticService` before write operations are authorized.

| Emulator / Profile | Binary Layout | Storage Dimensions | Max Level / Upgrades | Addressing & Constraints | Status & Verification |
| --- | --- | --- | --- | --- | --- |
| **Kayito 97k (`MuEmu-0.97k-kayito`)** | 10-byte (`Hex10ByteCodec`) / optional 16-byte (`Hex16ByteCodec` in `97kStrictMode`) | Inventory: 76 slots (12 equip + 64 8x8 body). Warehouse: 120 slots (8x15), optional ExtWarehouse (`dbo.ExtWarehouse`). | Max Level: **+11**. Durability: 255. | 16 groups (`0..15`), 32 indexes per group (`0..31`). 4 classic classes (DW, DK, FE, MG). Classic options: Level, Option, Skill, Luck, Exc (6 bits). No Harmony, 380, Socket, or Pentagrams. | **VERIFIED (Live MSSQL)**: Passed 62 isolated integration checks on `MuOnline97D` schema including atomic CAS, currency transactions, catalog import, outbox delivery, escrow locks, and recipe evaluation. |
| **MuEMU (Season 4 / 6 / 8+)** | 16-byte (`Hex16ByteCodec`) | Inventory: 76 or 108 slots (expanded inventory). Warehouse: 120 or 240 slots (expanded vault). | Max Level: **+15**. Durability: 255. | 16 groups, 512 indexes per group. Expanded classes (DL, SU, RF). Level, Option, Skill, Luck, Exc, Ancient/Set, 380 Option, Harmony, Socket (1..5). | **VERIFIED (Contract & Offline)**: Validated in 755 unit tests with full 16-byte codec round-trips, XML/TXT catalog parsing, and schema length matching (`max_length == slots * item_bytes`). |
| **MuDevs (Season 6-21 MSSQL)** | 25-byte (`Hex25ByteCodec`, Season 21 cell) / 32-byte (`Hex32ByteCodec`) for other seasons | Inventory: 239 slots (`VARBINARY(5975)`) in 25-byte cells: 12 equipment + 8x28 grid + 3 reserved cells. Warehouse: 240 slots (`VARBINARY(6000)`). | Max Level: **+15**. Durability: 255. | 16-32 groups, 512+ indexes. All modern classes (GL, RW, Slayer, GC, KM, Lemuria, Illusion Knight). Mastery, Pentagram, Errtel, Socket, 64-bit serials. | **PARTIAL (read-only)**: the Season 21 cell decodes losslessly, but its writer is not reviewed yet, so writes stay locked until a GameServer round-trip verifies it. The 32-byte codec and XML catalog parsing are verified for other seasons. |
| **SPK Mobile (MSSQL)** | 32-byte (`Hex32ByteCodec`) | Inventory: 118 slots (`VARBINARY(3776)`). Warehouse: 120 slots (`VARBINARY(3840)`). | Max Level: **+15**. Durability: 255. | S6-based mobile profile with 64-bit serials and Season 6+ option packing. | **PARTIAL**: Structural column dimensions match 32-byte slot layout (`3776 = 118 * 32`, `3840 = 120 * 32`). Binary write gate requires operational validation with targeted mobile server binaries before live write authorization. |
| **Custom MSSQL Schemas** | Configurable via JSON Schema Mapping | Arbitrary slot grids and column mappings defined in `ZendaWeb_core_config` | Configurable per schema preset | Custom table, column, and primary key names for `MEMB_INFO`, `Character`, `warehouse`, and currency balances. | **VERIFIED**: Dynamic schema mapping and `SchemaDiagnosticService` inspect `sys.tables`, `sys.columns`, and `sys.procedures` to validate invariants before enabling writes. |

---

## 2.0 Storage capacity versus the active item area

A MSSQL `varbinary(n)` column is **never padded**: `n` is a capacity, not the stored
length. Vendor schemas therefore size a column for the widest client they ever
supported, and the game server that writes the rows may use fewer cells.

The Season 21 DDL is the clearest example. Every storage column is sized for
25-byte cells:

| Column | Declared capacity | Cells |
| --- | --- | --- |
| `Character.Inventory` | `VARBINARY(5975)` | 239 x 25 bytes |
| `warehouse.Items` | `VARBINARY(6000)` | 240 x 25 bytes |
| `ExtWarehouse.Items` | `VARBINARY(6000)` | 240 x 25 bytes |
| `MuunInventory.Items` | `VARBINARY(2575)` | 103 x 25 bytes |
| `EventInventory.Items` | `VARBINARY(800)` | 32 x 25 bytes |

No other plausible cell width divides all of them, which is what identifies the
Season 21 cell as 25 bytes. The same DDL is reused by older servers that store
16-byte cells: the live 97d deployment writes 3,776 bytes (236 x 16) into the
5,975-byte `Character.Inventory` column and 3,840 bytes (240 x 16) into the
6,000-byte `warehouse.Items` column. The declared size therefore says nothing
about the active item area.

Commerce Core therefore separates three facts:

| Fact | Source | Used for |
| --- | --- | --- |
| Column capacity | `sys.columns.max_length` | The column must be **able to hold** the configured slots. |
| Stored length | `DATALENGTH()` of the stored rows | The exact active area, confirmed per row when a container is read. |
| Configured layout | Profile preset or auto-detection | Slots, grid width, height and equipment offset. |

`SchemaDiagnosticService` now requires the capacity to hold the configured
slots instead of demanding an exact equality, and `SchemaAutoDetector` samples
the stored length so the detected layout matches the bytes the server actually
writes. A container may also declare trailing **reserved cells** past its
addressable grid (Season 21 keeps three); those cells are preserved untouched
and never receive an item.

When a column capacity is larger than a whole number of cells, the Universal
Database layer reports the container as `detected` rather than `unsupported`:
reads stay available, because the real blob is measured per row, while writes
stay blocked until a whole-cell layout is confirmed.

## 2. Developer Integration Guide

The Commerce Core exposes strict service interfaces in the `ZendaMod\CommerceCore\Contracts` and `Domain` namespaces. Frontend modules call these services directly. The [Workshop guide](WORKSHOP.md) covers the administrator recipe builder and the player Chaos Machine style page, including configurable upgrades, exchanges, crafting, recycling, fusion and evolution.

### 2.1 Storage & Escrow Operations (`StorageContainerInterface` & `StorageService`)

`StorageService` manages 2D grid placement, reservations (escrow locks), and safe restorations.

```php
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;

$core = Bootstrap::instance($kernel);
$storage = $core->storage();

// 1. Reserve an item for Market listing or Chaos Machine staging (atomic escrow lock)
$lock = $storage->reserve(
    string $account,        // e.g. 'player1'
    string $container,      // 'warehouse', 'inventory', or 'ext_warehouse'
    int $slotIndex,         // Slot number to lock and remove from storage
    string $moduleName,     // 'market', 'chaos_machine', or 'webshop'
    ?string $character = null,
    int $vaultNumber = 0,
    int $ttlSeconds = 86400 // Escrow expiration in seconds
);
// Returns: ['id' => int, 'serial' => string, 'item' => array, 'slot' => int]

// 2. Restore an expired or cancelled escrow reservation back into user storage
$storage->restore(
    int $lockId,
    string $account,
    string $moduleName,
    string $actorId,
    string $actorIp
);

// 3. Find available slot for an item of width W and height H
$availableSlot = $storage->findSlot(
    string $account,
    string $container,
    int $itemWidth,
    int $itemHeight,
    ?string $character = null,
    int $vaultNumber = 0
); // Returns int slot index or throws DomainException if container is full
```

### 2.2 Financial Transactions & Outbox Delivery (`TransactionCoordinator`)

`TransactionCoordinator` implements the transactional outbox pattern: debits and deliveries are recorded with unique idempotency keys. If delivery fails (e.g., player is online), the item/currency payload remains safely queued in `dbo.ZendaWeb_delivery_queue` for automatic retry or administrator refund.

```php
use ZendaMod\CommerceCore\Bootstrap;

$coordinator = Bootstrap::instance($kernel)->coordinator();

// 1. Purchase flow (WebShop or Player Market checkout)
$transaction = $coordinator->submit(
    string $idempotencyKey, // Unique request UUID/hash
    string $accountId,
    string $moduleName,     // 'webshop', 'market'
    array $costs,           // e.g. ['CREDITS' => 500, 'ZEN' => 10000000]
    array $deliveries       // Array of item or currency delivery specifications
);
// Example delivery specification:
// [
//     'type'      => 'ITEM',
//     'target'    => 'warehouse',
//     'character' => null,
//     'item'      => $itemPropertiesArray
// ]

// 2. Deliver outbox payloads (must be offline)
$results = $coordinator->deliver($transaction['id']);
// If player is online, transaction status stays DEBITED and outbox status is PENDING

// 3. Automatic refund / compensation if delivery cannot proceed
$coordinator->refund($transaction['id'], 'AdminUser', '127.0.0.1');
```

### 2.3 Chaos Machine Recipe Engine (`RecipeEngineService`)

`RecipeEngineService` executes recipes with cryptographically secure random number generation (`random_int(1, 10000)`), enforcing emulator bounds (such as +11 ceiling on Kayito 97k) and ingredient consumption rules.

```php
use ZendaMod\CommerceCore\Bootstrap;

$recipes = Bootstrap::instance($kernel)->recipes();
$coordinator = Bootstrap::instance($kernel)->coordinator();

// Evaluate and execute a recipe atomically
$mixResult = $coordinator->executeRecipe(
    string $idempotencyKey,
    string $accountId,
    int $recipeId,
    array $reservedLockIds,  // Escrow lock IDs of ingredient items
    string $moduleName,      // 'chaos_machine'
    ?string $characterName = null
);

// Returns:
// [
//     'id'       => int (transaction_id),
//     'outcome'  => [
//         'success'        => bool,
//         'roll'           => int (1..10000),
//         'effective_rate' => int (basis points),
//         'rewards'        => array,
//         'mutations'      => array (burned, downgraded, or kept items)
//     ]
// ]
```

### 2.4 Item Catalog & Codecs (`ItemCatalogService`)

```php
use ZendaMod\CommerceCore\Bootstrap;

$catalog = Bootstrap::instance($kernel)->catalog();
$codec = Bootstrap::instance($kernel)->codec();

// Fetch canonical item definition
$itemDef = $catalog->item($group, $index);
// ['name' => 'Dragon Helm', 'width' => 2, 'height' => 2, 'slot' => 2, ...]

// Encode/decode binary item strings
$binary = $codec->encode($itemProperties); // 10, 16, or 32 raw bytes
$props  = $codec->decode($binary);         // Normalized properties array
```

### 2.5 Player Item Market (`MarketService`)

`MarketService` orchestrates safe player-to-player item commerce using atomic escrow locks, multi-currency support, seller payouts with automated commission calculation, and offline status enforcement.

```php
use ZendaMod\CommerceCore\Bootstrap;

$market = Bootstrap::instance($kernel)->market();

// 1. List an item from warehouse for sale
$listing = $market->list(
    string $sellerAccount,
    string $sourceContainer, // 'warehouse', 'ext_warehouse', or 'inventory'
    int $slotIndex,
    string $currencyCode,    // 'ZEN', 'CREDITS', 'WCOINC', etc.
    int $price,
    int $durationDays = 7,   // 1 to 30 days
    ?string $character = null,
    ?string $pin = null      // Optional 4-32 char PIN for private sales
);

// 2. Buy a listed item
$purchase = $market->buy(
    string $idempotencyKey,
    string $buyerAccount,
    int $listingId,
    ?string $pin = null,
    string $targetContainer = 'warehouse',
    ?string $targetCharacter = null
);

// 3. Cancel active listing and restore item to seller warehouse
$market->cancel($sellerAccount, $listingId, $actorId, $actorIp);

// 4. Reclaim an expired listing back into seller warehouse
$market->reclaimExpired($sellerAccount, $listingId, $actorId, $actorIp);

// 5. Inspect warehouse items formatted for visual 8x15 grid selection
$storageData = $market->getStorageItems($account, 'warehouse');
// ['width' => 8, 'height' => 15, 'items' => [...], 'occupancy' => [...]]

// 6. Browse active listings with pagination and filters
$browseResult = $market->browse([
    'group' => 0,            // Category (0..15)
    'currency' => 'ZEN',
    'sort' => 'date_desc',   // 'price_asc', 'price_desc', 'level_desc'
], $page = 1, $perPage = 20);
```

---

## 3. Implementation Summary

### AdminCP setup and autoconfiguration correction (2026-10-15)

Auto-detect reads native schema metadata; a compatible result does not certify the separate migration or settings write operations. Setup now distinguishes persisted state from an unsaved detection/validation candidate and presents inspection, disabled-draft saving, isolated migrations, diagnostics and activation as separate steps. Advanced mappings and format evidence remain editable without JavaScript.

Commerce transaction entry initializes the SQL Server ANSI options required for indexed-table writes, including `ARITHABORT ON` and `NUMERIC_ROUNDABORT OFF`, using the existing owning connection. The PDO ODBC transaction-start probe now drains its results inside the rollback boundary; probe failure no longer leaves a transaction owned by the failed operation. Autoconfiguration reports fixed, stage-specific errors without returning driver text, SQL, bindings or credentials. Migration and activation domain checks remain enforced.

Regression verification uses injected SQL/PDO doubles, owned temporary configuration and synthetic AdminCP rendering. No installed CMS request, live database write, migration application or activation is part of these checks. A live MSSQL retry remains a separate operational verification; a successful schema preview alone cannot establish its outcome.

Verification: `php tests/CommerceCore/run.php` passed **899** checks across nine isolated suites; `php tests/CommerceCore/admin-workspace.php` passed **78** controller/view checks, including real form serialization and saved-versus-preview activation state. PHP **7.4.33** syntax passed for all nine changed PHP files. File-only pending/applied/incompatible previews fit **390 / 768 / 1366** pixels with no page overflow, unlabeled settings or duplicate IDs; expanded details, keyboard toggling, workflow anchors and both settings submitters also passed. The final workspace baseline passed **36 PHP + 12 JavaScript** suites and **14** release checks. No release manifest was refreshed or package published.

### 3.1 Components Implemented
- **Isolated Core Schema (`dbo.ZendaWeb_*`)**: 12 dedicated tables managing migrations, configuration, item catalog versions, item locks (escrow), currencies, transactions, delivery outbox, recipes, recipe components, marketplace listings (`ZendaWeb_market_listings`), and audit logging.
- **Strict Ports and Adapters**:
  - `PdoMssqlConnection`: Native PDO connection supporting `odbc`, `sqlsrv`, and `dblib` with automatic transaction management, `@@TRANCOUNT` tracking, and session-level command routing.
  - `NativeSqlsrvConnection`: Native driver fallback when `sqlsrv` extension is loaded directly.
  - `ParameterBindings`: Lexical placeholder conversion supporting named (`:param`) and positional (`?`) parameters, with ODBC typed chunking and automatic exclusion of stored procedure parameters.
- **Universal Item & Multi-Warehouse System**:
  - `MultiWarehouseService`: Unified multi-vault driver across Warehouse, PlayerItemMarket, Workshop, and Webshop. Dynamically detects Split-Table (`warehouse` + `ExtWarehouse` / `T_ExtWarehouse`), Single-Table Indexed (`VaultID` / `Number`), and Binary Blob Array storage models. Supports active vault switching via `AccountCharacter`, multi-vault enumeration, 2D bin-packing pre-allocation, auto-resolution to first available vault, and optimistic CAS delivery.
  - `ItemTooltipService`: Authentic in-game MU Online color hierarchy (Normal, Magic, Ancient, Excellent, Harmony, Socket), dual payload (JSON structure + HTML markup), real-time met/unmet requirement calculations with class masks, jewel bundle stack indicators, and live preview bindings.
  - `ItemCompatibilityValidator`: Deep Season (Section, Index) boundary validation, base item definition socket flag enforcement, Ancient + Harmony mutex rules, and stackable jewel pack normalization (`x10`, `x20`, `x30`).
  - `Hex10ByteCodec`: Classic 0.97d / Kayito 97k 10-byte binary format with 32-bit serials and classic options.
  - `Hex16ByteCodec`: MuEMU 16-byte format with configurable `97kStrictMode`.
  - `Hex32ByteCodec`: Extended Season 12–21 32-byte format with 64-bit serial support.
  - `ItemTxtParser` & `ItemXmlParser`: Format-profile parsers for Kayito 97k, MuEMU, and MuDevs catalogs.
  - `GridMapService`: 2D occupancy calculations (`8x15` warehouse, `8x8` + 12 equipment inventory).
- **Hardened Economy, Marketplace & Webshop Engine**:
  - `WebshopService`: Atomic, idempotent checkout pipeline with pessimistic row locking (`WITH (UPDLOCK, HOLDLOCK)`), dynamic formula pricing (base price + level/skill/luck/additional/exc/ancient/harmony/socket modifiers), serial allocation, 2D bin-packing allocation, and Multi-Vault delivery.
  - `WebshopCatalogService`: Hierarchical categories, faceted multi-attribute search (class mask, currency, tier, flags), pagination, and stock tracking.
  - `ItemPackageService`: Relational equipment bundle builder (`webshop_packages` -> `webshop_package_items`), multi-item previews, dynamic discount percentages, and concurrent multi-item multi-vault pre-allocation simulation.
  - `TransactionCoordinator`: Idempotent transactions, conditional atomic balance updates, 2-billion Zen overflow threshold protection, and durable outbox queues.
  - `RecipeEngineService`: Chaos Machine probability evaluator with CSPRNG and failure rules (`BURN`, `DOWNGRADE_ZERO`, `DOWNGRADE_RANDOM`, `KEEP`).
  - `MarketService`: Complete player item marketplace with atomic escrow locks, multi-vault listing and delivery support (`vault_number`), original serial preservation, anti-dupe offline gates, private PIN protection, pagination, and multi-currency payouts.
- **Player & AdminCP Frontend Interfaces**:
  - `modules/usercp/webshop.php` & `modules/webshop.php`: Player-facing Webshop with category browser, live search filters, package bundle explorer with component tooltips, custom item builder with real-time MU-style tooltip and formula price calculation, destination vault selector (Auto / Vault #0 / Vault #1 ...), and purchase history.
  - `modules/usercp/warehouse.php`: Multi-Warehouse viewer with interactive vault tabs (Vault 0, Vault 1, Vault N), real-time active vault indicators, 1-click in-game active vault switching, visual 8x15 item grid, and authentic hovering tooltips.
  - `admincp/modules/commerce_core.php` & `admincp/modules/commerce_core/workspace.php`: Dedicated, owner-only AdminCP workspace aligned with WebEngine's Server Mode design system (`admin-server-mode.css`). Includes step-by-step schema migration (001_core, 002_item_market, 003_webshop) and diagnostics, 1-click Auto-Detect & Auto-Configure, 1-click Server Mode mapping synchronization (`sync_server_mode`), live database compatibility validation, structured visual mapping & currency cards, pre-migration read safety across all tabs, and catalog/recipe/outbox/marketplace/webshop management.
  - `modules/usercp/itemmarket.php` & `modules/market.php`: Complete player-facing marketplace UserCP module with:
    - **Browse Tab**: Filter by category, currency, and sort; authentic MU item cards with glowing quality borders; hovering MU tooltip; buy modal with destination vault selector and optional PIN prompt.
    - **Sell Tab**: Authentic 8x15 interactive visual warehouse grid selector supporting unlocked multi-warehouse tabs, real-time commission fee and net payout calculator, duration select, and 1-click submit.
    - **My Listings Tab**: Active listings management with cancellation; expired listings with warehouse reclamation; completed sales history and purchase receipts.
    - **Theme & Client Script**: `templates/default/css/item-market.css` and `templates/default/js/item-market.js`.

### 3.2 Test Verification Results
- **Unit Test Suite (`tests/CommerceCore/run.php`)**: **868 pure unit checks passed across 8 isolated suites** without database or network dependencies.
- **Webshop & Multi-Warehouse Suite (`dev/tests/webshop-multiwarehouse.php`)**: **30 end-to-end integration checks passed** covering multi-warehouse model detection, active vault switching in `AccountCharacter`, full auto-resolution, 2D bin-packing pre-allocation packing all 5 Dragon Set items around obstacles, authentic MU tooltip generation, compatibility validator rules, dynamic pricing formula, CAS write failure rollback, atomic package checkout into Extended Vault #1 with serial allocation, idempotent replay, and cross-module PlayerItemMarket listing and purchasing with multi-vault targets.
- **Integration Test Suite (`tests/CommerceCore/Integration/run.php`)**: **70 checks passed** on live MSSQL database (`MuOnline97D` / `MuOnline97k`) inside an isolated, auto-cleaned schema (`zmtest_*`). Verified table migrations (`001_core`, `002_item_market`, `003_webshop`), stored procedures, CAS delivery, and currency transactions.
- **AdminCP UX & Security Baseline**: **212 checks passed** covering controller routing, CSRF tokens, elevation guards, and permission gates.
- **Global Workspace Baseline (`.\workspace.ps1 check`)**: **Passed all 38 PHP suites, 12 JavaScript suites, and 14 release lock checks**.

### 3.3 Known Emulator Limitations & Operational Boundaries
1. **Serial Allocator Contract**: Stock Kayito 0.97k stored procedure `WZ_GetItemSerial` lacks concurrency guards for simultaneous GameServer callers. Live serial generation requires a reviewed allocator definition registered in `serial-allocators.php`.
2. **Online Status Verification**: Item storage mutations strictly require `ConnectStat = 0` and `DisConnectTM` past the configurable grace window (default 120s) to prevent DataServer cache overwrite.
3. **Database Version Requirements**: `dbo.ZendaWeb_core_config` uses `ISJSON` constraints, requiring Microsoft SQL Server 2016 (v13.x) or newer.


