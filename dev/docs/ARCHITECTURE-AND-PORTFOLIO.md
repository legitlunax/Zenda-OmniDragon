# Architecture, Modernization & Technical Portfolio Guide

- **Author / Lead Engineer:** Gonzalo Ciocca
- **Email:** gonzalo.ciocca@hotmail.com
- **Platform:** MU Online Commercial Website & Commerce Core (WebEngine CMS Modernization)

---

## 1. Executive Technical Overview

This repository demonstrates the incremental modernization of a legacy PHP application (**WebEngine CMS**) into a modular, transactionally safe, multi-database commercial product for **MU Online** game servers using **Microsoft SQL Server (MSSQL)**.

Rather than performing a destructive rewrite that breaks existing templates, routes, or operator workflows, the architecture introduces clear domain boundaries:

1. **Modular Service Kernel (`includes/backend/src/`):**
   - Dependency injection container (`WebEngine\Backend\Container`), lazy service resolution (`WebEngine\Backend\Kernel`), structured JSONL diagnostic logging (`WebEngine\Backend\Support\Logger`), request correlation (`RequestContext`), and API rate limiting (`RateLimiter`).
2. **Universal Multi-Database Compatibility Layer (`includes/backend/src/Database/Universal/`):**
   - Inspects live `sys.*` SQL Server catalogs (`DiscoveryEngine`), maps heterogeneous emulator schemas onto canonical domains (`SemanticMapper`), probes feature capabilities (`CapabilityDetector`, `CapabilityRegistry`), and provides a unified gateway (`UniversalDataAccess`) across 11 verified MU Online database families.
3. **Commerce Core Engine (`includes/commerce-core/`):**
   - Self-contained domain and application layer (`ZendaMod\CommerceCore`) governing the Global Item Catalog, Webshop, Player Item Market, Item Workshop (crafting/upgrading), Multi-Warehouse (`warehouse` / `ExtWarehouse`), and item binary codecs (10-byte, 16-byte, 25-byte Season 21, and 32-byte).

---

## 2. System Architecture Diagram

```mermaid
flowchart TD
    subgraph Entry_Layer["HTTP & CLI Entry Layer"]
        Idx["index.php / Public Modules<br/>(modules/*.php, modules/usercp/*.php)"]
        Adm["admincp/index.php<br/>(admincp/modules/*.php)"]
        Api["api/v1/* & Webhooks<br/>(PayPal, MercadoPago, Tebex, Paymentwall, Xsolla)"]
        Cron["Scheduler & CLI Tasks<br/>(includes/cron/*.php)"]
    end

    subgraph Kernel_Layer["Modular Backend (WebEngine\\Backend)"]
        K["Kernel & Service Container"]
        Sec["Security & Identity<br/>(SessionIdentity, AdminPolicy, CSRF, RateLimiter)"]
        Dom["Domain Services<br/>(Account Workflows, Character Market, Lottery, Castle Siege, Rewards, Gift Codes)"]
        Univ["Universal Database Gateway<br/>(DiscoveryEngine, SemanticMapper, CapabilityRegistry, AccountSlotAdapter, GuildSchemaAdapter)"]
    end

    subgraph Commerce_Layer["Commerce Core (ZendaMod\\CommerceCore)"]
        C_App["Application Contracts<br/>(WebshopApplication, MarketApplication, WorkshopPage)"]
        C_Cat["Global Item Catalog & Package Engine"]
        C_Stor["Storage & Binary Codec Engine<br/>(10B, 16B, 25B S21, 32B + SerialAutoContract)"]
        C_Safe["MssqlOnlineStatusVerifier<br/>(4-Rule Fail-Closed Offline Verification)"]
    end

    subgraph Persistence_Layer["Microsoft SQL Server"]
        DB_Acc[("Account DB<br/>(Me_MuOnline / MEMB_INFO / MEMB_STAT)")]
        DB_Game[("Game DB<br/>(MuOnline / Character / warehouse / Guild)")]
        DB_Web[("Website Ledger<br/>(ZendaWeb_* / Commerce Core Tables)")]
    end

    Entry_Layer --> K
    K --> Sec
    K --> Dom
    K --> Univ
    K --> C_App
    C_App --> C_Cat
    C_App --> C_Stor
    C_App --> C_Safe
    Dom --> Univ
    Univ --> Persistence_Layer
    C_Stor --> Persistence_Layer
    C_Safe --> Persistence_Layer
```

---

## 3. Concrete Engineering Highlights

### 3.1 Universal Schema Adaptation (11 MSSQL Database Families)
Different MU Online emulators vary drastically in table and column definitions:
- **Classic 0.97d / 0.97k (`DarksTeam`, `Kayito97k`):** 10-byte item hex layout, 5 character slots (`GameID1`..`5`), absent `memb_guid` in `Kayito97k`, absent `G_Status`/`G_Union` in guild tables, and absent native VIP columns in `MEMB_INFO`.
- **Custom 0.99b (`MuDev99b`):** 16-byte item hex layout, `ResetCount` / `MasterResetCount`, `Leadership`.
- **Season 6–18 (`KGEmu`, `MatrixEmu`, `MSPro`, `MuOnline31`, `MuOnline97D`, `SPK`, `ssemu`):** 32-byte item hex layout, 5 or 10 character slots (`GameID1`..`10`), `CashShopData`, `ExtWarehouse`.
- **Season 21 (`MuDevS21`):** 25-byte item hex layout (`5,975` inventory bytes = 239 slots, `6,000` warehouse bytes = 240 slots) and dual character indexing (`GameID1`..`10` + `CharacterIndex_1`..`10` + `AccountIndex`).

**Engineering Solution:**
- `AccountSlotAdapter` dynamically discovers whether an account table holds 5 slots, 10 slots, or Season 21 indexed slots, preventing character market transfers from truncating or orphaning slots 6–10.
- `GuildSchemaAdapter` dynamically adapts roster queries when `G_Status`, `G_Level`, or `G_Union` are absent.
- `VipConfiguration` and `CapabilityDetector` probe for native VIP columns and `account_guid`, automatically falling back to website-managed VIP ledgers (`ZendaWeb_VIPS`) and username primary keys when native columns do not exist.

### 3.2 Fail-Closed Transactional Boundaries & Offline Verification
Mutating a character or warehouse while a player is connected to the game server causes the MU DataServer to overwrite the website's changes on disconnect—or worse, duplicate items/currency.
- `MssqlOnlineStatusVerifier` and `ServiceRepository::offline()` execute inside the active SQL transaction using `WITH (UPDLOCK, HOLDLOCK)`.
- They enforce a 4-rule fail-closed check:
  1. Account exists and is unambiguous (`TOP 2` guard).
  2. Account is not blocked (`bloc_code = 0`).
  3. `MEMB_STAT` row exists, is unambiguous, and `ConnectStat = 0` (respecting configured disconnect grace seconds).
  4. No character on the account is active in configured offline helper tables (`CustomAttackOffline`, `CustomStoreOffline`, etc.).

### 3.3 Consolidated Reward & Community Ledger Architecture
To eliminate parallel duplication across modules:
- `WebEngine\Backend\Commerce\ConfiguredRewardGateway` unifies currency and VIP reward normalization, destination snapshot verification, player identity resolution, and transactional VIP/wallet delivery shared by **Castle Siege** (`WebEngine\Backend\CastleSiege\ConfiguredRewards`) and **Lottery** (`WebEngine\Backend\Lottery\ConfiguredRewards`).
- `WebEngine\Backend\Commerce\CommunityPointsTrait` unifies account validation, currency title resolution, and locked points ledger updates shared by **Discord Linking** (`WebEngine\Backend\Discord\Links`) and **Social Sharing** (`WebEngine\Backend\SocialSharing\Rewards`).

### 3.4 Isolated Reproducible Verification
- **Offline Runner (`php dev/run.php --offline --node`):** Runs 47 reviewed PHP suites and 18 Node.js DOM/VM fixtures using in-memory `ServiceDatabaseFixture` and synthetic configurations—zero network, zero live SQL, zero side effects.
- **Commerce Core Runner (`php tests/CommerceCore/run.php --keep-going`):** Runs 37 unit suites (2,650+ assertions) including the 11-database synthetic matrix (`CrossDatabaseUniversalCompatibilityTest` and `UniversalCompatibilityDashboardTest`).

