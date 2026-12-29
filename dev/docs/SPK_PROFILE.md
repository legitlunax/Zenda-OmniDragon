# SPK database profile

## Current SPK support, 2026-10-14

The separately requested compatibility work inspected the live **SPK** database read-only: 101 tables, 812 columns, 10 foreign-key relationships and one trigger. `dev/fixtures/spk-live-schema.json` contains sanitized catalog metadata only. No player rows, passwords or balances were read; no database writes or active-profile changes were made. Database names and credentials remain installation settings.

The current SPK database already contains the Character Services action ledger, Character Market V2, gift and Castle Siege website ledgers. This differs from the older SPK5.2 inspection below. Required columns and indexes still have to pass each module's readiness checks; missing setup produces a setup message and does not create tables implicitly.

- Character Market uses the five native name slots. Purchases transfer an existing `MasterSkillTree.AccountID` to the buyer in the same owning transaction, preserving master progression. A missing master row stays missing. Native/renamed profiles also support padded text slots, nullable slots and stable numeric indexes with verified empty defaults.
- Unified class change is enabled using the **current website base-stat settings**, as explicitly requested. SPK must have an entirely empty inventory of exactly **3,776 bytes**. Creation presets are not imported. Existing fees, stat/reset limits, offline, ownership, replay and rollback rules apply. Inventory decoding and retired legacy mutation paths remain gated.
- Castle Siege exposes editable native group, calendar, registration, guild and participant mappings. Driver `bit` values are normalized strictly; missing native fields or website ledgers block the affected operations. Reward policies and native game registration remain unchanged.

Twenty-five distinct mapped/service/Castle Siege `SELECT TOP 0` projections compiled through the actual PDO ODBC SQL Server driver and returned zero rows. Synthetic fixtures cover all six built-in adapters and renamed compatible profiles, including market ownership transfer, class changes, fees, aliases, missing setup and rollback. See [profile validation](SERVER-PROFILES-2026-10-14.md) for the executed checks and limits. Live transfers, reward claims, game-server races and SQL mutation tests were not performed. Normal Server Mode checking/activation is still required to select SPK; the installed profile was not switched.

## Historical SPK5.2 inspection, 2026-10-10

The sections below record the earlier SPK5.2 database and initial capability gates. The current support and live SPK ledger availability above supersede those historical limits.

Added on 2026-10-10 from the selected **SPK5.2** database. **SPK** is a built-in, editable profile in **AdminCP → Backend → API → Server Mode** (`?module=backend&mode=spk#server-mode`). It can also serve as the base for named profiles. Registration does not switch the active profile; the inspected installation remains on X-Team. Use the existing check and activation controls to select SPK for subsequent website/API/payment requests.

The inspected database has 56 `dbo` tables, 428 columns, two foreign-key relationships and 86 procedures/functions. Inspection read schema metadata, procedure definitions and static `DefaultClassType` settings. No player, password, balance or operational-log rows were read, and no database/configuration mutation was performed.

## Native mappings

| Area | SPK storage | Design |
| --- | --- | --- |
| Accounts | `MEMB_INFO.memb___id`, `memb_guid`, `memb__pwd` | Name up to 10 characters; numeric identity primary key; password column `varchar(10)` |
| Online status | `MEMB_STAT` | `ConnectStat`, server/IP, connection timestamps and hours |
| Character slots | `AccountCharacter` | Five `GameID1`–`GameID5` slots; `GameIDC` selection; `Id` account key |
| Characters | `Character` | Name primary key; account name owner; ordinary stats, resets and PK/map fields |
| Zen | `Character.Money` | `bigint`; existing service limits remain in force |
| Master progression | `MasterSkillTree` | Name primary key; separate level/points/experience and 360-byte skill storage |
| Coins | `CashShopData` | AccountID primary key; native integer balances `WC`, `WP`, `WG`, `RD`, `AT` |
| VIP | `MEMB_INFO` | `AccountLevel` and `AccountExpireDate` (`smalldatetime`) |
| Gens | `Gens_Rank` | Name, family and contribution; rank is derived |
| Guild/siege | `Guild`, `GuildMember`, `MuCastle_*` | Existing mapped names and score/ownership fields |

Thirteen mapping groups cover twelve physical tables because account and VIP groups share `MEMB_INFO`. Accounts/status/VIP use the existing logical account connection; with the inspected single-database setting, it resolves to SPK5.2. Database names remain installation settings rather than profile constants.

`spk.tables.php` declares all native mappings through the existing guarded helper. Display names/maps reuse X-Team presentation data; classes are restricted to the seven classic families supported by the creation table. No Season 21 character/account index or enhancement tree is imported.

The native `fn_rank_gens` ranks each family with `DENSE_RANK`: tied contributions share a rank, and contribution below 10,000 yields rank zero. The shared game reader reproduces that rule for SPK; other profiles retain their own ranking behavior. Profile loading rejects switching ranking semantics within one PHP request, and cache fingerprints include the ranking mode.

## Existing systems and limits

The inspected `WZ_SetCoin` procedure changes `WC/WP/WG/RD/AT` by account name and has additional large-WC-change logging. The website's reward adapter continues using its existing transactional currency service; profile selection does not execute this procedure or replace its delivery policy. Configure Credits Configurations against the native balance column and `AccountID` before using a currency. `WC/WP/WG` are exposed as the WCoinC/WCoinP/Goblin mappings; RD and AT retain their native labels because a column name alone does not establish their game-facing denomination.

The legacy VIP defaults match `MEMB_INFO.AccountLevel/AccountExpireDate`. VIPShop destinations, tiers and prices remain separate settings; profile activation never rewrites purchased reward bindings or membership values. The account password mode also remains a Connection Settings choice. The current `none` mode matches the inspected column capacity; hashed formats require their own compatible storage and, for WZ MD5, a deployed `fn_md5`. Metadata validation does not inspect stored passwords or prove the DataServer's authentication policy.

Character creation is customized: the seven default class records start at level 400 with 60,000 attributes, and Dark Lord has 30,000 Leadership. These are creation presets, not evidence of the server's stat-reset/class-change policy. They are not copied into the website's base-stat definitions. Unified class change and the retired legacy mutation/market/class-change paths remain gated for this profile. Inventory previews are also gated: `Character.Inventory` is 3,776 bytes, skills 180 bytes and quest data 50 bytes; size alone does not validate the item decoder. Existing mapped character services and the unified marketplace retain their transaction and ownership rules.

The native schema includes SPK jewel-bank/deposit tables, custom quests, equipment storage and custom event rankings. Those remain game-owned extensions. `WZ_RenameCharacter` references several tables missing from the inspected database, so that procedure is not invoked or treated as verified by the profile.

This database currently has no `WEBENGINE_*` ledgers, legacy `MEMB_CREDITS` or connection-history table. The profile does not invent mappings to those absent tables and does not install website schemas. Website module setup and currency/VIP configuration must be completed separately for this database before their features can operate. The lottery schema installed earlier belonged to the previously selected database; selecting SPK5.2 does not copy it or its history.

## Verification

All thirteen groups passed the actual metadata check. Fourteen `SELECT TOP 0` projections, including the SPK Gens/profile query, compiled on the configured legacy SQL Server ODBC driver without returning player rows.

Reviewed fixture checks passed: 38 Season 21/SPK activation, password-storage, rank and upgrade checks; 181 Server Mode checks; 47 AdminCP checks. The actual AdminCP renderer also displayed SPK as both a profile and a base adapter with native Coin fields using synthetic configuration. The full offline baseline passed (34 PHP suites and 12 JavaScript suites). PHP syntax was checked for the changed/new application and test files.

The schema-only fixture is `dev/fixtures/spk-schema.json`; tests never connect to the installed database. Live login, game-server races, inventory decoding and reward/game mutations were not exercised by this profile work. The closed refactoring roadmap remains closed.
