# OmniDragon: Complete Architecture, System & Experience Vision

**Document Version**: 1.0.0 — Canonical Target State  
**Project**: Incremental OmniDragon Project  
**Authoritative Architectural Foundation**: [OMNIDRAGON_ARCHITECTURE.md](file:///c:/xampp/htdocs/docs/OMNIDRAGON_ARCHITECTURE.md)  
**Implementation Ledger**: [INCREMENTAL_OMNIDRAGON_PROJECT.md](file:///c:/xampp/htdocs/docs/INCREMENTAL_OMNIDRAGON_PROJECT.md)  
**Delivery Plan**: [INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md](file:///c:/xampp/htdocs/docs/INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md)  

---

## 1. Executive Summary & End-State Architectural Blueprint

When the **Incremental OmniDragon Project** is fully completed, WebEngine CMS and Commerce Core will have transitioned from a collection of disparate legacy PHP scripts, fragmented database helpers, and untracked file-based configurations into a cohesive, commercial-grade, multi-emulator web platform.

The completed platform is governed by **four authoritative replacements**:

```
+----------------------------------------------------------------------------------------------------+
|                                    OMNIDRAGON CONTROL CENTER                                       |
|  Unified, accessible (WCAG 2.2 AA) administrative console replacing AdminCP across 8 workspaces:    |
|  [Operations]  [Players]  [Commerce]  [Website]  [Game World]  [Family]  [System]  [Omniversal]     |
+----------------------------------------------------------------------------------------------------+
                                                  |
                                                  v
+----------------------------------------------------------------------------------------------------+
|                                         OMNIDRAGON API                                             |
|  Unified execution, routing & security boundary replacing fragmented APIs (api/, v1/, raw POSTs):  |
|     - Channel-Aware Guarding (public_web, public_api, admin_html, admin_api, callbacks, jobs)       |
|     - Strict Security Gates: Session Identity, Owner Elevation, Bound-IP, CSRF & Replay Defense    |
+----------------------------------------------------------------------------------------------------+
                   |                                                              |
                   v                                                              v
+--------------------------------------+      +------------------------------------------------------+
|          OMNIDRAGON FAMILY           |      |                   OMNIVERSAL SDK                     |
|  Managed feature module registry     |      |  Canonical data, schema, mapping & profile engine    |
|  replacing loose module folders:     |      |  replacing direct SQL and legacy db helpers:         |
|  - Explicit identity & dependencies  |      |  - Multi-profile adapters (IGCN, X-Team, SPK, etc.)   |
|  - Lifecycle states: active,         |      |  - Exact byte/hex item packing (10/16/32 bytes)      |
|    draining, disabled                |      |  - Offline account invariant (ConnectStat = 0)       |
|  - Zero economic stranding on drain  |      |  - Optimistic concurrency & atomic file locking      |
+--------------------------------------+      +------------------------------------------------------+
```

### Key Structural Transformations
1. **Zero Raw Direct SQL in Controllers**: All character, account, guild, ranking, and commerce persistence routes exclusively through `backend()->omniversalSdk()`.
2. **Unified Presentation Boundary**: AdminCP is fully replaced by the OmniDragon Control Center, offering task-oriented navigation, deep keyboard accessibility, and a modern design system.
3. **Execution Guardrails**: The `FamilyChannelGuard` ensures that disabling a public storefront or player feature never blocks administrative configuration, payment webhook reconciliations, or background delivery jobs.
4. **Optimistic Concurrency Everywhere**: All file-based and configuration updates utilize typed snapshots, 64-character SHA-256 revision conflict tokens, file locking (`flock(LOCK_EX)`), and atomic replace operations.

---

## 2. Public Website & Community Portal Experience

The visitor and player public experience is modern, responsive, hyper-performant, and visually integrated with the server's MU Online branding.

```
+----------------------------------------------------------------------------------------------------+
| TOPBAR: Server Status [ONLINE: 1,420] | Version: S21 | XP: 100x | Drop: 40% | Language: [EN v]     |
+----------------------------------------------------------------------------------------------------+
| NAVBAR:  [Home]  [News]  [Downloads]  [Rankings]  [Market]  [Events]  [Info]  |  [UserCP / Login]   |
+----------------------------------------------------------------------------------------------------+
| HERO BANNER:                                                                                       |
|   "SEASON 21 EPISODE 2 NOW LIVE"                                                                    |
|   [Download Game Client (PC / Android)]          [Join Discord Community]                          |
+----------------------------------------------------------------------------------------------------+
| REAL-TIME EVENT TICKER:                                                                            |
|   Blood Castle: 00:14:22 | Devil Square: 00:44:10 | Chaos Castle: 01:12:00 | Castle Siege: Sunday  |
+----------------------------------------------------------------------------------------------------+
| MAIN GRID:                                            | SIDEBAR:                                   |
|  - Latest News & Patch Notes (Rich formatted cards)   |  - Live Player & Guild Rankings Ticker     |
|  - Community Highlights & Video Showcase              |  - Discord Member Stream / Social Feed     |
|  - Featured Item Market Listings                      |  - Top Voters & Hall of Fame Podiums       |
+----------------------------------------------------------------------------------------------------+
| FOOTER: WebEngine CMS / OmniDragon Core | Anti-Cheat Status: Active | Server Time: 22:15 UTC       |
+----------------------------------------------------------------------------------------------------+
```

### Core Public Modules
- **Dynamic News & Publishing**: Articles rendered from typed `NewsSettings` snapshots with localized translations, short previews, and rich HTML embeds.
- **Download Library (`/downloads/`)**: Multi-platform client library categorizing Windows PC installers, Android APKs, patches, and utility tools. Displays real-time file sizes, mirror hosts, and verified download hashes.
- **Dynamic Rankings (`/rankings/`)**: Zero-DDL, cached ranking readers supporting Level, Resets, Grand Resets, Master Level, Guilds, Killers, Hall of Fame, Hall of Honor, and Castle Siege occupancy.
- **Color Palettes & MU Item Rarity**: Seamless runtime switching between 9 semantic palettes (Blue, Gold, Green, Navy, Pink, Purple, Red, Silver, Teal). Across all palettes, MU item rarity colors remain invariant:
  - *Ancient*: Vibrant Cyan (`#00f0ff`)
  - *Excellent*: Emerald Green (`#00ff66`)
  - *Harmony*: Aureate Gold (`#ffcc00`)
  - *380 Option*: Royal Purple (`#cc66ff`)

---

## 3. Player Dashboard & UserCP (Account Portal)

The player control panel is an all-in-one portal for character servicing, inventory management, and commerce participation:

```
+----------------------------------------------------------------------------------------------------+
| USERCP DASHBOARD:  Account: DarkLord99  |  VIP: Level 3 (Expires: 14 Days)  |  Status: Offline     |
+----------------------------------------------------------------------------------------------------+
| WALLET SUMMARY:                                                                                    |
|   [ 12,450 Credits ]   [ 8,500 WCoins ]   [ 4,200 Goblin Points ]   [ 1,850,000,000 Zen ]          |
+----------------------------------------------------------------------------------------------------+
| CHARACTER ROSTER:                                                                                  |
|   +-------------------+  +-------------------+  +-------------------+  +-------------------+       |
|   | [3D/2D Avatar]    |  | [3D/2D Avatar]    |  | [3D/2D Avatar]    |  | [ Empty Slot ]    |       |
|   | Name: Valkyrie    |  | Name: ArchMage    |  | Name: BloodKnight |  |                   |       |
|   | Class: Elf (ME)   |  | Class: DW (SM)    |  | Class: DK (BK)    |  |                   |       |
|   | Resets: 45        |  | Resets: 32        |  | Resets: 12        |  |                   |       |
|   | Level: 400 (ML400)|  | Level: 400 (ML210)|  | Level: 380 (ML0)  |  |                   |       |
|   | [Manage / Reset]  |  | [Manage / Reset]  |  | [Manage / Reset]  |  | [Create Character]|       |
|   +-------------------+  +-------------------+  +-------------------+  +-------------------+       |
+----------------------------------------------------------------------------------------------------+
| QUICK ACTIONS:                                                                                     |
|   [ Add Stats ]  [ Reset Character ]  [ Clear PK Status ]  [ Unstick Character ]  [ Armory View ]  |
+----------------------------------------------------------------------------------------------------+
| SECURITY CENTER:                                                                                   |
|   - Primary Email: dark***@gmail.com [Verified]                                                    |
|   - Two-Factor Authentication: Enabled (TOTP)                                                      |
|   - Recent IP Logins: 192.168.1.1 (Today, 20:15 UTC)                                               |
+----------------------------------------------------------------------------------------------------+
```

### Transactional Character Services
- **Strict Offline Invariant**: Services requiring inventory, stat, or character state changes verify `ConnectStat = 0` inside the transaction. If a player is online in the game client, mutations fail immediately with an informative message.
- **Universal Slot Compatibility**: Automatically supports 5-character (`GameID1..GameID5`) and 10-character (`GameID1..GameID10`) layouts via `AccountSlotAdapter`.

---

## 4. Commerce & Economic Ecosystem

The platform features an integrated, multi-storefront commerce engine driven by **Commerce Core**:

```
+----------------------------------------------------------------------------------------------------+
|                                      COMMERCE ECOSYSTEM                                            |
|                                                                                                    |
|  +--------------------+  +--------------------+  +--------------------+  +--------------------+    |
|  |      WEBSHOP       |  |    ITEM MARKET     |  |  CHARACTER MARKET  |  |      WORKSHOP      |    |
|  | Direct server item |  | Player-to-player   |  | Full character     |  | In-browser Chaos   |    |
|  | catalog with deep  |  | escrow market with |  | exchange with live |  | Machine crafting   |    |
|  | option customizer  |  | bin-packing checks |  | armory snapshot    |  | & recipe combiner  |    |
|  +--------------------+  +--------------------+  +--------------------+  +--------------------+    |
|            |                       |                       |                       |               |
|            +-----------------------+-----------+-----------+-----------------------+               |
|                                                |                                                   |
|                                                v                                                   |
|                              +------------------------------------+                                |
|                              |      CENTRAL WALLET & ESCROW       |                                |
|                              | Multi-currency balances, credits,  |                                |
|                              | WCoins, Zen, VIP tier discounts    |                                |
|                              +------------------------------------+                                |
|                                                |                                                   |
|                                                v                                                   |
|                              +------------------------------------+                                |
|                              |    PAYMENT PROVIDER GATEWAYS       |                                |
|                              | Stripe Checkout, Xsolla, Paywall   |                                |
|                              | Idempotent signature webhooks      |                                |
|                              +------------------------------------+                                |
+----------------------------------------------------------------------------------------------------+
```

### Storefront Details
1. **Webshop**:
   - Customizable item builder: Level (+0 to +15), Luck, Additional Damage/Defense (+4 to +28), Skill, Excellent options (up to 6), Ancient sets, 380 options, Harmony options, and Socket spheres.
   - Deliverability engine verifies 2D warehouse space before deducting currency.
2. **Item Market**:
   - Player-to-player exchange with zero-duplication guarantees. Items are placed in escrow during active listings and returned safely upon cancellation.
3. **Character Market**:
   - Allows trading entire characters. Generates an immutable `InventorySnapshot` and public armory inspection link before listing.
4. **Workshop (Chaos Machine Combiner)**:
   - Web-based recipe crafting. Consumes materials from character warehouse and produces upgraded or specialized items based on profile-aware success rates.
5. **Payment Webhooks**:
   - Webhooks operate over provider-specific raw signature verification, replay protection, and durable idempotency keys. Disabling the webshop never blocks in-flight webhook fulfillment.

---

## 5. OmniDragon Control Center (Administration Interface)

The OmniDragon Control Center completely supersedes legacy AdminCP with an 8-workspace administration environment:

```
+----------------------------------------------------------------------------------------------------+
| OMNIDRAGON CONTROL CENTER   | Staff: SuperAdmin (Owner) | IP Bound: 127.0.0.1 | Elevation: Active  |
+----------------------------------------------------------------------------------------------------+
| WORKSPACE SELECTOR:                                                                                |
|  [1. Operations]  [2. Players]   [3. Commerce]     [4. Website]                                    |
|  [5. Game World]  [6. Family]    [7. System Infra] [8. Omniversal SDK]                             |
+----------------------------------------------------------------------------------------------------+
| ACTIVE WORKSPACE: Commerce & Storefronts                                                           |
| +----------------------------------+-------------------------------------------------------------+ |
| | SIDEBAR NAVIGATION:              | MAIN WORKSPACE CANVAS:                                      | |
| |                                  |                                                             | |
| | - Operations Overview            |  COMMERCE CATALOG & INVENTORY MANAGEMENT                    | |
| | > Webshop Catalog [Active]       |  Manage items, prices, discounts, and item option profiles. | |
| | - Item Market Orders             |                                                             | |
| | - Character Exchange Ledger      |  [ + Add New Product ]   [ Export Catalog ]                 | |
| | - Workshop Recipes               |                                                             | |
| | - VIP Package Manager            |  +------+-------------------+----------+---------+--------+ | |
| | - Currency Exchange Rates        |  | ID   | Item Name         | Category | Price   | Status | | |
| | - Payment Transactions           |  +------+-------------------+----------+---------+--------+ | |
| | - Webhook Reconciliation         |  | 1001 | Dragon Knight Helm| Sets     | 1,200 C | Active | | |
| |                                  |  | 1002 | Archangel Sword   | Weapons  | 2,500 C | Active | | |
| | [Classic View Fallback]          |  | 1003 | Wings of Conqueror| Wings    | 5,000 C | Active | | |
| +----------------------------------+-------------------------------------------------------------+ |
+----------------------------------------------------------------------------------------------------+
| FOOTER: OmniDragon Control Center v2.0 | API Gateway: Healthy | Active Server Mode: igcn-s21       |
+----------------------------------------------------------------------------------------------------+
```

### The 8 Curated Workspaces
1. **Operations Workspace**:
   - Live system health telemetry, staff activity ledger, session elevation manager, bound IP status, and quick server shortcuts.
2. **Players & Accounts Workspace**:
   - Unified player directory with fast search, character editing, ban enforcement, IP correlation, and integrated ZendaEditor.
3. **Commerce & Storefronts Workspace**:
   - Product catalog, pricing rules, recipe combinations, transaction history, and webhook order reconciliation.
4. **Website & Publishing Workspace**:
   - News article publisher, multi-platform download manager, static page editor, and dynamic rankings configuration.
5. **Game Systems & World Workspace**:
   - Castle Siege scheduler and tax manager, lottery pools, server events schedule, and social share campaigns.
6. **Modules & Family Lifecycle Workspace**:
   - Family registry inspector, channel matrix evaluation, dependency readiness checker, and graceful `active` $\rightarrow$ `draining` $\rightarrow$ `disabled` lifecycle transitions.
7. **System & Infrastructure Workspace**:
   - Email delivery configuration (SMTP), database connection pool inspector, cache invalidation manager, cron scheduler, and translation phrases.
8. **Omniversal SDK & Architecture Workspace**:
   - Multi-emulator compatibility dashboard, profile mapping inspector, server-mode auto-drafting, and API policy administration.

---

## 6. OmniDragon API & Execution Channels

The OmniDragon API provides a unified, self-documenting (OpenAPI v3) execution boundary:

```
+----------------------------------------------------------------------------------------------------+
|                                    INCOMING CLIENT REQUEST                                         |
+----------------------------------------------------------------------------------------------------+
                                                  |
                                                  v
+----------------------------------------------------------------------------------------------------+
|                                      REQUEST CAPTURE & CONTEXT                                     |
|  Captures method, path, headers, client IP, assigns RequestContext correlation ID                  |
+----------------------------------------------------------------------------------------------------+
                                                  |
                                                  v
+----------------------------------------------------------------------------------------------------+
|                                     FAMILY CHANNEL GUARD                                           |
|  Evaluates channel execution policy across target module and lifecycle state:                      |
|  - public_web / public_api : Allowed only if state is ACTIVE (503 on draining/disabled)            |
|  - admin_html / admin_api  : ALWAYS allowed across all states (preserves management)                |
|  - callbacks               : Allowed on active/draining; allowed on disabled if reconciliation     |
|  - jobs                    : Allowed on active/draining; allowed on disabled if drain-only         |
+----------------------------------------------------------------------------------------------------+
                                                  |
                                                  v
+----------------------------------------------------------------------------------------------------+
|                                     IDENTITY & SECURITY GUARD                                      |
|  - Access: public   -> Allowed                                                                     |
|  - Access: session  -> Requires authenticated player session                                      |
|  - Access: admin    -> Requires Owner/Admin policy, Bound-IP check, Session Elevation & CSRF Token |
+----------------------------------------------------------------------------------------------------+
                                                  |
                                                  v
+----------------------------------------------------------------------------------------------------+
|                                     DISPATCH & COMMAND EXECUTION                                   |
|  Executes versioned command handler through Omniversal SDK, records structured audit trail         |
+----------------------------------------------------------------------------------------------------+
```

---

## 7. Omniversal SDK & Multi-Profile Persistence

The Omniversal SDK understands server profiles, table mappings, binary hex geometry, and transaction integrity:

| Profile Key | Target Server Distribution | Item Byte Length | Table Mapping Source | Character Slot Adapter |
| :--- | :--- | :--- | :--- | :--- |
| `igcn` | IGCN Season 6 – Season 19 | 32 Bytes (64 Hex) | `includes/config/igcn.tables.php` | 5 Character Slots |
| `xteam` | X-Team Season 6 – Season 8 | 32 Bytes (64 Hex) | `includes/config/xteam.tables.php` | 5 Character Slots |
| `spk` | SPK Season 6 Ep 3 | 32 Bytes (64 Hex) | `includes/config/spk.tables.php` | 5 Character Slots |
| `custom` | Custom Season 6 | 32 Bytes (64 Hex) | `includes/config/custom.tables.php` | 5 Character Slots |
| `igcn-s21` | IGCN Season 21 | 32/64 Bytes | `includes/config/igcn-s21.tables.php` | 10 Character Slots |
| `mudevs-s21` | MuDevS Season 21 | 32/64 Bytes | `includes/config/mudevs-s21.tables.php` | 10 Character Slots |
| `kayito97k` | Kayito 97k / Classic 0.97 | 10/16 Bytes | `includes/config/kayito97k.tables.php` | Classic GUID-less |

### Non-Negotiable Domain Invariants
1. **Offline Verification**: All character modifications, inventory changes, and balance deductions enforce `ConnectStat = 0` inside the active transaction.
2. **Serial & Geometry Integrity**: Item hex strings preserve exact lengths (10, 16, or 32 bytes) without truncation. Serials are generated deterministically per profile.
3. **Warehouse Bin-Packing**: The 2D grid allocation algorithm validates that the item's width and height fit into an available rectangular block within the warehouse space before completing transactions.

---

## 8. Life-of-a-Request: End-to-End Walkthroughs

### Scenario A: Player Purchases an Item in Webshop
1. **Initiation**: Player selects "Dragon Knight Helm" (+13, Luck, Skill, 2 Exc options) in the Webshop.
2. **Channel Evaluation**: `FamilyChannelGuard::guard()` verifies `commerce` module lifecycle is `active`.
3. **Session & Balance Check**: Identity guard validates player session. SDK verifies player has sufficient Credits (1,200).
4. **Offline & Space Check**:
   - Enforces `ConnectStat = 0` (player is offline).
   - Simulates 2D warehouse grid packing for a $2 \times 2$ helm.
5. **Atomic Transaction**:
   - Deducts 1,200 Credits.
   - Encodes 32-byte item hex string with serial.
   - Inserts item into warehouse binary buffer.
   - Commits transaction.
6. **Audit & Response**: Logs `webshop.purchase` audit trail; returns JSON confirmation with updated wallet balance.

### Scenario B: Administrator Updates Download Settings
1. **Initiation**: Administrator navigates to *Website Workspace $\rightarrow$ Download Library*.
2. **Read Snapshot**: `DownloadSettings::snapshot()` returns allowlisted flags and 64-char SHA-256 revision token.
3. **Form Submission**: Administrator enables Android APK downloads and submits the form with hidden `download_settings_revision`.
4. **API Security Guard**: Router dispatches `PUT /admin/download-settings`.
   - Validates owner identity, bound IP, and session elevation.
   - Validates CSRF token.
5. **Atomic Compare-and-Swap**:
   - Acquires `flock(LOCK_EX)` on `downloads.xml.lock`.
   - Compares revision token against current file hash.
   - Writes updated XML to temporary file and renames atomically.
   - Invalidates config cache (`$config->forget('downloads')`).
   - Releases file lock.
6. **Audit**: Logs `downloads.settings` in `backend.jsonl` with administrator username and updated flags.

### Scenario C: Stripe Payment Webhook During Storefront Maintenance Drain
1. **Context**: Storefront module `commerce` is placed in `draining` state for scheduled server maintenance.
2. **Incoming Webhook**: Stripe sends `checkout.session.completed` POST event.
3. **Channel Guard**: `FamilyChannelGuard::evaluate('draining', 'callbacks')` returns `allowed => true` (callbacks execute during drain to complete financial commitments).
4. **Webhook Security**: Raw payload signature is verified against Stripe endpoint secret; idempotency key is checked against processed transactions.
5. **Fulfillment**: Credits are credited to the player's account record.
6. **Result**: Webhook returns HTTP 200 to Stripe; no player payment is stranded despite public storefront being offline.

---

## 9. Completed Milestone Checklist & Transition Roadmap

| Milestone | Scope / Domain | Status | Key Deliverables & Validation |
| :--- | :--- | :--- | :--- |
| **M0** | Baseline & Isolation | Complete | Zero installed HTTP, synthetic fixtures, command map |
| **M1** | Operational Overview | Complete | M1a (Directory), M1b (Mapped Reads), M1c (Env & Parity) |
| **M2** | One-Route Shell Pilot | Complete | `website.news` pilot shell, skip links, fallback link |
| **M3** | News Settings Workflow | Complete | `NewsSettingsInterface`, revision tokens, atomic replacement |
| **M4** | Family Lifecycle Model | Complete | `FamilyChannelGuard`, state transitions, channel matrix |
| **M5a** | Downloads Settings | Complete | `DownloadSettingsInterface`, APK/PC visibility controls |
| **M5b** | Rankings Settings | Complete | `RankingSettingsInterface`, custom XML preservation |
| **M5c** | Email Delivery Settings| Complete | `EmailSettingsInterface`, credential protection, template preservation |
| **M5d** | General Website Settings| Next | `WebsiteSettingsInterface`, branding, maintenance switches |
| **M5e** | Commerce & Storefronts | Queued | Webshop, Item Market, VIP Store unified command migration |
| **M6** | Cutover & Retirement | Final | Full Control Center cutover, legacy adapter removal |

