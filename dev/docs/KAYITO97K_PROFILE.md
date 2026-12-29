# Kayito 0.97k support

Select `kayito97k` (Kayito 0.97k) in Backend & API / Server Mode. Both account and game connections use the native database, such as `MuOnline97k`. Native table definitions, indexes and game procedures remain unchanged. The installed website profile is not automatically switched.

## Account setup

Kayito has no numeric account ID. `Game/KayitoAccountSchema.php` generates eight batches that add only `WEBENGINE_*` objects inside the existing database:

- `ZendaWeb_KAYITO_ACCOUNT_IDS` stores stable website IDs without adding a column to `MEMB_INFO`.
- `ZendaWeb_KAYITO_ACCOUNTS` projects native accounts plus the website ID. The profile maps account and VIP queries to this view; characters, slots, guilds and connection status use native tables directly.
- A website procedure allocates an ID lazily. Successful login checks the native password first; a failed login cannot create an ID. Account lookup for website workflows can also allocate an ID.
- Three triggers attach only to the website view. Registration/password/email/VIP operations reach native fields while retaining caller transaction ownership and native creation defaults. Updates change only explicitly requested fields. Account names and website IDs are immutable; explicit website deletion retires its ID.

No setup step imports player rows or changes game-owned objects. Native plaintext passwords are compared as complete bytes, preserving JoinServer case and trailing-space behavior even with a case-insensitive database collation. Select the password format matching your JoinServer; selecting a format never converts existing passwords. Maximum account and password lengths are 10.

For a customer installation, `php install/kayito.php --plan --source MuOnline97k` reads catalog metadata and prints the account addon SQL. The web installer wizard (`install/install.php`) also inspects the native catalog and plans the website account addon dynamically under `kayito-accounts`, enforcing single-database setup and applying website identity objects before core tables. Supply installed connection settings or process-only `KAYITO_SQL_HOST`, `KAYITO_SQL_PORT`, `KAYITO_SQL_USER` and `KAYITO_SQL_PASSWORD`; commercial CLI also needs the licensed `WEBSITE_LICENSE_HOST`. There is no separate database option.

In **Server Mode Profiles** (`admincp/?module=backend#server-mode`), Kayito GUID compatibility is automatically detected (`verified`, `pending`, or `missing`) by `ServerModes::kayitoGuidStatus()`. When inspecting a Kayito draft or profile without the addon, a dedicated **Kayito GUID Compatibility Banner** alerts the administrator with clear diagnostics and provides a 1-click **Install Kayito GUID Fix** button (`server_mode_action=install_kayito_identity`) executing `ServerModes::installKayitoGuidFix()`. Additionally, `UniversalDataAccess::getAccount()` includes automatic identity resolution ensuring numeric account GUIDs via `KayitoAccountIdentity` / `dbo.ZendaWeb_KAYITO_ACCOUNT_IDS` even when querying raw `MEMB_INFO`.

External game tools that delete and reuse the same account name cannot automatically retire the website ID. Coordinate website identity cleanup before reusing a deleted username; the adapter adds no native hooks.

## Feature behavior

The adapter supports native accounts/VIP, five character slots, classic class codes 0/1/16/17/32/33/48, four stats, resets and grand resets, PK clearing, rename references, and the transactional Character Services and Character Market. Class changes use the configured website base stats and validate all 760 inventory bytes. Ownership, offline checks, currency fees, cooldowns and transaction/replay rules remain in force. Account currencies must be configured against existing supported tables; there is no invented native cash-shop wallet.

Public profiles/rankings and `/api/v1/status` / `/api/v1/me/characters` use native mappings. The authenticated API account ID is the stable website ID; character ownership still uses the native username. Missing leadership/master fields render zero where the existing read contract expects them. Unsupported master/Gens/union and modern event presets are hidden or rejected rather than issuing nonexistent-column queries. Existing custom ranking definitions remain available for administrator review.

Guilds use native identity numbers, a maximum of 40 members (or a lower configured limit), and native member/master roles. Website guild settings/chat/request/audit tables are additive. Advanced guild ranks and unions are unavailable.

Stock Kayito has no Castle Siege, Gens or master progression implementation. Those features are explicitly unavailable in this profile; website tables alone cannot add GameServer mechanics. Legacy character mutation/market/class-change paths are gated in favor of reviewed shared services. The [native inventory decoder](KAYITO_INVENTORY.md) supports equipment/tooltips without a SQL item catalog. Native item generation/placement remains unavailable until a native writer is reviewed.

## Verification and local setup

On 2026-10-14 the user designated `MuOnline97k` as a test database and approved same-database addons. All 29 reviewed batches (account addons plus core/guild/character/gift-market tables) were applied. A catalog signature covering native columns, defaults, indexes, constraints and module definitions was identical before and after. The unused `WebEngine97k` database from the superseded design was removed only after ownership, empty-table and inactive-connection checks. SPK remains a live, read-only inspection target.

The explicit `dev/tests/kayito-support.php` aggregate uses only synthetic connections, metadata and owned temporary files. SQL integration stays outside the offline runner: inspect `dev/tests/kayito-sql-integration.php` before using it, supply process-only credentials and its exact test-database authorization flag. It creates and cleans up only owned synthetic records; it does not bootstrap the installed CMS or exercise payments, SMTP, live players or the GameServer.

The aggregate passed **1,741** checks across 11 reviewed offline workers, including 179 setup account, schema and wizard contract checks. Actual PDO ODBC integration passed **75 checks** with production connection defaults, covering native authentication, selective account/VIP updates, API reads, character services/full-inventory class changes/rename, market transfer/cancel/replay and wallet rollback, gifts, and guild readiness. All owned records were removed and the native schema signature stayed unchanged. Login/password-update queries explicitly type account names and convert ODBC text IDs through bounded text before integer comparison; passwords retain their full byte comparison. Failed preliminary test records were cleaned before completion. Release `2026.10-commercial.11` includes the adapter, addon planner and authored inventory resource in the license builder.

Vendor references are pinned to commit `2bd0991436c5f2b654e098b466a85207564e6e7a`: [native schema](https://github.com/nicomuratona/MuEmu-0.97k-kayito/blob/2bd0991436c5f2b654e098b466a85207564e6e7a/MuServer/MSSQL/DB/CreateDatabase.sql), [JoinServer account handling](https://github.com/nicomuratona/MuEmu-0.97k-kayito/tree/2bd0991436c5f2b654e098b466a85207564e6e7a/Source/MuServer/JoinServer), and [GameServer guild rules](https://github.com/nicomuratona/MuEmu-0.97k-kayito/blob/2bd0991436c5f2b654e098b466a85207564e6e7a/Source/MuServer/GameServer/GuildManager.h).
