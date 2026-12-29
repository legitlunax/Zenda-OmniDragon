# Castle Siege

This separately requested module replaces the previous Castle Siege class, public screen and AdminCP form. It reuses the existing Kernel, account session, Guilds panel, rankings renderer, scheduler, currency catalog and VIP store. It does not change the Castle Siege event inside the game.

## Routes and configuration

- Public: `rankings/castlesiege/`; the existing `castlesiege/` route remains compatible.
- Claims and website registration requests: `usercp/guilds/?tab=castlesiege`.
- Administration: AdminCP → Module settings → Castle Siege. The existing owner permission and CSRF checks apply.
- Configuration: existing `includes/config/castlesiege.json`. Legacy weekday/time settings are read; newly saved settings use typed switches, server group, timezone, battle duration, cycle-week offsets, registration windows, requirements, claim period, distinct role rewards and plain-text copy.

The module switch controls rankings, the Guilds tab and event actions. The existing backend module switch also applies. The rewards switch independently blocks new awards and delivery; existing awards retain their saved policy. Rewards start disabled until an administrator configures distinct nonempty member and Guild Master rewards. Existing site configuration and player accounts were not rewritten during implementation.

Each role starts with one reward row when it has no saved rewards. Use **Add reward** and **Remove reward** to edit the list; clearing the last row leaves one blank starter. All saved rows remain visible. There is no fixed ten-row limit in the editor, configuration validator or delivery gateway. Configured destinations, amount bounds, one entry per currency/one VIP per role, JSON/storage bounds and complete-submission validation still apply. A truncated PHP form is rejected before saving rather than silently losing later rewards.

Rewards are optional independently of owner/history synchronization. Disabled policies are not resolved against potentially removed currency/VIP definitions, and invalid VIP mapping does not block currency-only or reward-free operation. Turning rewards off during battle also suppresses new awards when the result is verified; later enabling does not backfill missed awards. Existing awards retain their immutable policy and require the current rewards switch for claims.

Match the website's calendar to the actual GameServer configuration. Week `0` means the first matching weekday from the native cycle start; week `1` means the following week. This supports the emulator's longer cycles without assuming every event lasts seven days. Registration must close before battle, and battle must fit the real native cycle. An old or incompatible native calendar keeps the actual owner visible and presents future times as a forecast, with registrations closed. The website cannot repair the GameServer connection or invent a current cycle.

The optional `phase_schedule` adds `signs`, `qualification` and `preparation` windows. Each configured phase stores `start_day`, `start_week`, `start_time`, `end_day`, `end_week` and `end_time`. Unlike the inclusive registration closing minute, phase end times are exclusive. Phases follow registration in that order, may have gaps, and cannot overlap each other or battle. AdminCP supplies typed controls; no dates are assumed when a phase is unconfigured. These remain website calendar labels, not a new native phase feed.

`website_requests_enabled` independently hides and rejects optional website applications. Existing installations default to enabled for compatibility. Turning it off keeps native NPC guidance and account reward claims available; historical applications remain visible to administrators. Application approval has no effect on participation in the game.

The public page includes a localized introduction based on the [official Castle Siege guide](https://muonline.webzen.com/en/gameinfo/guide/detail/118). Native registration rows show Marks of Lord and withdrawal status; selected guilds show their side and primary/allied role. The server's own rules and calendar remain authoritative. Website prizes explicitly describe membership-based eligibility, one prize per account, Guild Master priority and exclusion of allies; they do not claim to measure attendance.

## Native database authority

Installed X-Team table/column metadata and 33 `WZ_CS_*` procedure definitions were inspected read-only. The integration reads explicit mapped columns from `MuCastle_DATA`, `MuCastle_REG_SIEGE`, `MuCastle_SIEGE_GUILDLIST`, `Guild`, `GuildMember`, `Character` and the configured account database. Stable guild identity is `Guild.Number`; stable reward identity is numeric `MEMB_INFO.memb_guid`. The siege list's `GUILD_ID` represents a side, not the persistent guild number.

The Louis emulator family source is a compatibility reference: [GameServer CastleSiege.cpp](https://github.com/LouisEmulator/Main5.2/blob/main/Source%20MuServer%20Update%2015/GameServer/GameServer/CastleSiege.cpp) and [DataServer CastleDBSet.cpp](https://github.com/LouisEmulator/Main5.2/blob/main/Source%20MuServer%20Update%2015/DataServer/DataServer/CastleDBSet.cpp). Installed procedures were checked separately; the website does not assume that a published source tree is the installed binary.

Native owner and ended notifications are separate updates, and finish processing may clear selected participants. Current ownership, a timer or a website application therefore cannot prove a winner. No native historical winner/attendance/kill ledger was verified, so the website records only events it actually observes and does not invent earlier victories or battle statistics.

Website applications are reviewed in AdminCP. Approval never inserts a native registration or changes game guild caches. The Guild Master must complete the emulator's in-game registration. Native attackers, defenders, selected guilds and registrations are displayed directly; website application requirements do not override the game rules.

## Database profiles

X-Team, IGCN, IGCN S21, MUDevs S21, SPK and Custom expose the complete native Castle Siege mapping: server group, cycle dates, ended/list-set/occupied flags, owner, taxes, treasury, registration fields, guild identity and selected participants. Committed custom profiles can rename these tables and columns through Server Mode. No emulator procedure or constructor schema installation is used. The stable guild and numeric account identity checks are the same for every profile, including a separate account database.

Native column availability and website ledger availability are checked independently. Ownership and native participants can be read before the website ledger is installed; synchronization, applications, history and claims still require its tables and unique identity/claim indexes. A missing native field keeps native integration unavailable instead of guessing an owner or winner. Driver representations of SQL `bit` are normalized strictly from booleans, `0`/`1` integers or `"0"`/`"1"` strings; invalid participant-primary flags cannot establish winning eligibility. Native `money` treasury values retain their decimal representation.

The current SPK database metadata was inspected read-only on 2026-10-14 and matches the mapped native siege columns. Sanitized facts are retained in `dev/fixtures/spk-live-schema.json`; they contain schema metadata only. This does not certify a live battle, registration, synchronization or reward claim. Game data and installed settings were not changed, and production account/integrated write testing remains excluded.

## Verification and account claims

1. Before battle, synchronization observes the same native cycle unended, with its selected guilds. A later pre-battle revocation of the native selection clears that evidence. A first observation of an already-ended cycle cannot backfill history or prizes.
2. Result history and reward roster evidence are independent. The complete account roster must still be captured within the preceding 180 seconds to create prizes. It freezes at battle start; missing or stale account evidence blocks prizes without discarding a subsequently observed winner. A newer invalid roster never reuses an earlier valid roster. Typed roster validation failures permit a separate native read; native identity/state errors and database failures still abort synchronization.
3. After the configured battle ending, the native occupied owner must match a frozen primary participant. An early native finish is also accepted after battle starts when the selected participants contained no attacking side and the primary defender remains the previously observed owner. Two identical native ended/owner observations at least 60 seconds apart verify either result. A contested early finish, unknown owner or unobserved transition remains unverified.
4. The website creates one award per winning guild account, with Guild Master priority when that account owns several characters. Allied guilds are displayed but do not receive the primary winner's member prize.
5. Claiming rechecks the signed-in numeric account identity, stored winning roster, saved role/rewards/expiration, current reward switch and native result. A rename or selecting another character cannot create another award. Changing the saved winner, ended flag or occupancy blocks delivery.
6. Currency/VIP delivery, the claim marker and administrative audit share the owning MuOnline transaction. Failures roll back the complete claim. Saved currency and VIP destinations are revalidated; current offline/blocked-character restrictions and VIP stacking/upgrade rules remain in force. Account rewards can be claimed without a character; character-owned currencies require an owned eligible recipient.

Observers re-read the native snapshot after acquiring the website cycle lock. This prevents a waiting observer from applying an older unended result to an already verified cycle. The evidence timestamp is taken after the read/lock, so a query finishing after battle starts cannot masquerade as a pre-battle roster. A native cycle changing during the lock wait is rejected for the next poll to retry. Claims recheck time after locks and after delivery; an expired operation rolls back the complete reward and marker.

Verified history is retained if the native ended/occupied/owner fields later change within the same cycle. The saved winner and verification timestamp remain unchanged, while `result_review_required` blocks unclaimed prizes and creates one audit event. A later matching snapshot does not automatically clear this flag. Existing `conflict` records are not retroactively promoted and there is no arbitrary-winner or prize-release override. This preserves the previous conservative delivery policy while avoiding disappearance of recorded victories. The additional evidence fields use the existing JSON payload; no schema migration is required. Older verified payloads retain their established roster eligibility.

Frozen and verified cycles no longer reread the full account roster on every observer tick. Native result reads continue so changed evidence still blocks claims. Missing rosters never generate awards later, and enabling prizes later does not backfill them.

There is no admin action to declare an arbitrary winner or grant an unverifiable event. Histories paginate all verified records within the selected server group, and lifetime win counts aggregate all such records.

AdminCP independently paginates requests, results and administrative logs. Guild request status uses an exact cycle/guild lookup, so newer requests cannot hide it or permit duplicates. Saved request status remains visible after the registration window closes; administrators can reject stale pending requests, but cannot approve them for a newer cycle. Statistics use the latest verified guild label while retaining stable guild-ID totals. The public page includes authoritative tax/treasury values when available; the homepage widget uses the current JSON module/widget switches rather than the removed legacy XML configuration.

## Website ledger and installation

The four new tables belong to the website, not the emulator. Their purpose is immutable cycle evidence, unique account claims, website requests and administration history. Native tables lack those records, and reusing unrelated feature ledgers would not preserve the required identities and uniqueness rules. Review [schema rationale and installer](../dev/sql/CASTLESIEGE-SCHEMA.md) and [migration 15](../dev/sql/15%20-%20WEBENGINE%20CASTLE%20SIEGE.sql).

Installation is an explicit, separately approved operation:

```powershell
& 'C:/xampp/php/php.exe' dev/sql/install-castlesiege.php
# Plan only; no connection or changes.
& 'C:/xampp/php/php.exe' dev/sql/install-castlesiege.php --apply
# After approval: install website tables and update/register the existing task.
```

The installer does not run synchronization, award delivery, native procedures or game mutations. It preserves existing task enabled/disabled status. Configuration preferences can be saved before the ledger is installed; persistent histories and claims remain unavailable until installation.

The user approved this installation on 2026-10-11. All four website tables were installed successfully in the configured database. Read-only verification confirmed their required columns/unique indexes and one enabled `castle_siege.php` task, with a 60-second interval and matching checksum. No native game tables, player balances or reward claims were changed by the installer. This confirms the installed website ledger and task configuration, not a completed live battle or reward delivery.

The site scheduler uses `castle_siege.php` at a 60-second interval. It runs when the website is visited. For reliable observation during quiet periods, schedule the CLI observer every minute using the hosting scheduler or Windows Task Scheduler:

```powershell
& 'C:/xampp/php/php.exe' dev/tools/castlesiege-sync.php --run
```

AdminCP's Result observer panel shows the last saved observation for the current native cycle, identifies absent observations or gaps over three minutes, and exposes roster/result-review diagnostics. Its CLI command must run with the installation as the working directory and the host's full PHP executable path. This follow-up does not install an operating-system task or execute the operational observer against installed SQL.

The public JavaScript refreshes the current page with a same-origin GET every minute and at countdown boundaries, replacing only the siege dashboard. It retains the route/history query, reanchors the countdown to the new server timestamp, pauses hidden pages, aborts pending background requests, preserves focused controls and backs off on invalid/error responses while keeping the last good display. It adds no endpoint and preserves the existing `api/castlesiege.php` `TimeLeft` body. A normal public GET retains the CMS's existing visitor-driven scheduler behavior; browser verification must intercept responses instead of loading the installed application.

This observer has a process lock, uses the same service/transaction checks and never claims prizes. No operating-system task is installed implicitly. Missing pre-battle roster evidence cannot authorize prizes, so delivery safety does not depend on assuming that the scheduler ran.

## Validation and limits

Module improvements, 2026-10-15: **976 targeted PHP checks** passed across the verification/service (187), configured rewards (54), repository (47), SQLite typed database (11), localized UI (176), 12 mapped profile workers (492) and widget (9) fixtures. The two JavaScript fixtures passed **180 checks** (24 refresh/countdown + 156 reward editor). Regression cases cover independent history/roster eligibility, typed roster-read fallback, revoked selection, early uncontested results, immutable history with blocked conflicting claims, observer health, no repeated frozen roster queries, phase validation and optional application enforcement. All **36 PHP + 12 JavaScript** offline suites and **14 release checks** passed. All 23 relevant PHP files passed PHP 7.4.33 syntax checks. These totals overlap the baseline and must not be added to it.

Synthetic file-only browser previews passed public/Guilds/AdminCP layout checks at 390 and 1366 pixels, with no page overflow or script errors. An intercepted synthetic HTTPS response verified an actual owner update after the minute refresh with the history query preserved; no installed application or live HTTP/SQL endpoint was reached. Owned previews were removed afterward. Installed settings, schema, native state, balances and enabled tasks were not changed. Actual-driver/game verification remains outside this follow-up.

Profile compatibility, 2026-10-14: `dev/tests/castlesiege-profiles.php` passed **420 checks in 12 isolated workers**, covering each deployed adapter's defaults and fully renamed custom tables/columns. It checks native mappings against sanitized schema facts, split account database ownership, group-bound reads, money treasury, all supported bit representations, missing native fields/website ledgers/unique indexes and drifting, duplicate or unowned roster evidence. No installed bootstrap, SQL connection, configuration write or player identity is used. The targeted service (142), configured rewards (54), repository (47), typed database (11), localized UI (141) and widget (9) suites also passed; changed PHP passed 7.4 syntax. The offline baseline runs this profile fixture through `game-profile-support.php`.

Reviewed offline checks after the reward-editor/module audit: `castle-siege.php` (140), `castle-siege-rewards.php` (54), `castle-siege-repository.php` (47), `castle-siege-database.php` (11), `castlesiege-ui.php` (141), `castlesiege-ui.js` (8), `castlesiege-rewards-ui.js` (156) and `castlesiege-widget.php` (9). They use synthetic identities, memory records or SQLite `:memory:`; no installed account or reward write is used. The original replacement passed the reviewed baseline's 34 PHP and 12 JS suites; subsequent validation is recorded in [testing guidance](development/TESTING.md).

The opt-in scalar-binding database methods preserve legacy execute-array behavior, failure diagnostics, cursor cleanup and transaction ownership. Read-only installed-driver checks reproduced numeric parameter rejection (ODBC SQLSTATE `22018`) and text comparison rejection (native error `402`). Explicit integer binding and bounded varchar conversions corrected the Castle Siege paths. Seven actual native query shapes and metadata now compile on the installed driver using `TOP 0`, returning no player rows. Native calendar dates alone were read to detect stale configuration.

Browser QA serves only synthetic rendered pages and allowlisted static assets. Public, Guilds and AdminCP layouts were checked at 375, 768 and 1366 pixels, with no page overflow; claim forms retain CSRF, the countdown advances and reward details toggle without inline scripts.

The approved website migration and read-only installation metadata verification completed separately from the offline checks. That earlier inspection found native group 0 with the archived cycle `2018-05-06` through `2018-05-07`; the current native calendar was not rechecked in this follow-up. The GameServer must supply a current cycle and the website times must match its schedule before new winners can be verified. No native dates were rewritten. Configure distinct rewards in AdminCP and enable the independent rewards switch when ready; it remains disabled by default.

Native-cycle observation and real account delivery remain separate operational checks. Production account tests and game-state changes are excluded. Real integration/concurrency tests need an explicitly designated non-production server. The executed checks do not certify a running GameServer or an actual reward claim.
