# Castle Siege website persistence

The existing emulator stores current Castle Siege state, cycle boundaries, registrations and selected guilds in `MuCastle_DATA`, `MuCastle_REG_SIEGE` and `MuCastle_SIEGE_GUILDLIST`. Installed schema/procedure metadata was inspected read-only on 2026-10-11. Guild and character ownership use the existing configured maps; account eligibility is captured using the stable numeric `MEMB_INFO.memb_guid` identity. No player rows were used during that inspection.

These native tables do not provide immutable website reward claims or preserved historical rosters. Native finish processing can clear selected guilds immediately after setting the ended flag. The module therefore needs its own evidence and claim records; it never adds invented fields to game-owned tables or executes native Castle Siege procedures.

## Additive migration

Review [15 - WEBENGINE CASTLE SIEGE.sql](./15%20-%20WEBENGINE%20CASTLE%20SIEGE.sql) before installation. It creates only four website-owned tables on the configured **MuOnline** database:

| Table | Responsibility |
| --- | --- |
| `ZendaWeb_CASTLE_SIEGE_CYCLES` | Unique native group/cycle identity and bounded JSON evidence, including the frozen roster and verified result; indexed winner fields support complete history/statistics |
| `ZendaWeb_CASTLE_SIEGE_AWARDS` | One immutable account award per cycle, separate master/member reward snapshots, fixed claim expiration and atomic claim marker |
| `ZendaWeb_CASTLE_SIEGE_REGISTRATIONS` | Website registration requests; approval does not register a guild with the emulator |
| `ZendaWeb_CASTLE_SIEGE_AUDIT` | Bounded administrative/action context and UTC epoch timestamps |

The script is repeatable for an intact installation: existing tables and records are preserved. It does not automatically repair incompatible preexisting tables. Foreign keys reference only website tables, so ordinary game deletions and renames are not blocked. JSON uses ASCII Unicode escapes to preserve text through the installed legacy ODBC driver. Website records should be backed up with the game database; deleting claim records removes duplicate-delivery protection.

## Installation

Without arguments, [install-castlesiege.php](./install-castlesiege.php) only prints the plan and never connects to SQL. After the administrator approves the migration and selects a backed-up installation:

```powershell
& 'C:/xampp/php/php.exe' dev/sql/install-castlesiege.php --apply
```

The explicit installer adds the tables and registers `castle_siege.php` in the existing account-database scheduler if the task is missing. An existing task receives the new file checksum and a 60-second interval, required to capture a recent pre-battle roster. Its enabled/disabled status is retained; existing disabled tasks must be enabled deliberately in Cron Manager. The installer does not synchronize results, issue awards, claim rewards, modify game settings or write balances. Application constructors never run DDL.

## Native compatibility

All native reads select explicit mapped columns and filter `MAP_SVR_GROUP`. Runtime metadata checks reject missing required columns. Website readiness also checks the required unique indexes, including the cycle/account award key; a superficially matching table without duplicate-delivery protection is rejected. Fields without existing mapping constants use the native defaults verified during inspection; a different emulator must pass metadata and semantic checks before enabling synchronization.

`GUILD_ID` in the native siege list is the event side, not `Guild.Number`: side 1 defends and sides 2–4 attack. `GUILD_INVOLVED` identifies the primary guild. Website results require the service's observed ended transition for the same cycle and its frozen guild/account roster. Current ownership or a website countdown alone does not establish a verified winner. Missing/missed evidence is never reconstructed into reward eligibility.

All website writes, account/reward checks and claim markers use the same owning MuOnline connection. The repository rejects nested transactions through the existing database facade, requires an active transaction for writes and lock reads, checks mutation row counts, and verifies saved state. Reward adapters retain their configured currency/VIP destinations and online restrictions. Split account databases are fully qualified through existing installation settings; SQL permissions must permit the required cross-database reads on the same server.

Castle Siege opts into explicit PDO scalar types. Installed ODBC checks required integer binding for multiple numeric predicates, bounded varchar conversions for character/account comparisons, and bounded varchar parameters for metadata functions. The default database methods remain unchanged for existing callers. Native cycles can last more than seven days: configure the actual week offsets and times, rather than treating native cycle start/end dates as battle timestamps. Archived or incompatible calendars cannot authorize rewards.

After explicit user approval, the installer completed on 2026-10-11 against the configured databases. A separate read-only metadata check confirmed all required website columns/unique indexes and exactly one enabled `castle_siege.php` task with a 60-second interval and the current file checksum. No synchronization, player registration or real-account reward claim was invoked as part of installation. Offline fixtures establish application contracts; designated non-production SQL and actual game-cycle verification remain separate checks.
