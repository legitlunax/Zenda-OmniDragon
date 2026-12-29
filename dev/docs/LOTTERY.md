# Lottery module

Implemented on 2026-10-10 as a separate user-requested feature. This does not reopen the closed refactoring roadmap.

## Using the module

Open **AdminCP → Modules → Module settings**, then select the **Lottery** card (`admincp/?module=modules_manager&config=lottery`). Lottery is a normal module without a separate navbar link; the old direct route remains compatible. Administrators (level 50+) and the owner can manage draws; moderators cannot mutate them. Create a lottery with eligibility thresholds, participant limits, automatic duration or manual ending, claim expiration, and one or more prize groups. Each group has its own winner count and configured currency or VIP rewards. Groups are awarded in displayed order.

Participation and claims appear in **MyAccount** (`usercp/myaccount/`). The entire section hides when there are no eligible open draws and no unexpired unclaimed awards. All pending awards are loaded, including older draws. Claimed/expired rewards appear alongside available draws or pending rewards; complete records remain in AdminCP history. MyAccount labels support English, Spanish and Portuguese.

MyAccount redesign (2026-10-10): pending prizes appear first in gold-accented claim cards, with the recipient selector, personalized message and expiration together. Available draws show individual prize groups, winner totals, participation badges, countdowns and capacity meters where entry limits apply. Claimed/expired rewards live in a collapsed native history panel. The layout adapts to desktop and mobile and retains ordinary protected join/claim forms without requiring JavaScript. `lottery-award.php` shares presentation between pending and historical cards; eligibility and delivery remain in the existing backend. Claim countdowns use the expiration label when time runs out.

Redesign verification: 40 synthetic controller/localization/rendering checks, PHP/JavaScript syntax checks and the full 34-PHP/12-JavaScript offline aggregate passed. Isolated browser previews at 1366px and 390px verified layout, expanded history, recipient labels, countdowns and expired-claim disabling without disabling a separate draw’s join button. No installed player data or reward mutations were used.

One account may enter and win once per lottery. The same unblocked character must satisfy every level/reset/grand-reset requirement. Leave VIP boxes unchecked for a normal lottery; checking boxes restricts entry to those exact currently active VIP tiers. Joining rechecks eligibility under locks. Draws honor valid entries; subsequent membership expiry does not revoke an entry or vested prize. If fewer players enter than the winner count, later prize slots remain unawarded. Limits are 10 prize groups, 10 rewards per group, 1,000 total winners and 100,000 entrants per lottery.

Before the first entry, editing can change all settings; automatic duration remains anchored to creation. After an entry, only title, description and default winner message can change. Ending is irreversible and retry-safe. Disabling stops joins without pausing the deadline. Module-wide disabling leaves existing prizes claimable. Deletion removes availability while retaining participants, winners, claims and audit records; existing awards remain claimable.

Messages support `{account}`, `{lottery}`, `{prize}` and `{place}`. Staff can override each winner's message in history. Text is escaped on rendering, never executable HTML.

## Backend and rewards

`account.lottery` is a lazy Kernel service. `Lottery/Service` coordinates use cases; `Rules` owns policies; `Repository` and `SqlRepository` own persistence; `RewardGateway` and `ConfiguredRewards` adapt established account, currency, offline and VIP behavior. Controllers are `modules/usercp/lottery.php` and `admincp/modules/lottery.php`; templates receive prepared data. MyAccount's existing dashboard service and balances retain their behavior.

Currency rewards use **Credits Configurations** and `CreditCurrencies::adjust()`, including balance limits, owner mapping, wallet logs and transaction-state verification. Account-name, account-ID, unique email and owned-character destinations are supported. Character currencies require an owned available character. Claims require disconnection, including established offline attack/store checks. VIP uses `VIPShop::deliverVip()` on the same connection: same-tier stacking, upgrade price conversion and active higher-tier downgrade protection. A player with a higher active tier must wait for expiry or contact staff; consider this when choosing prize expiration.

The installed catalog contains GoblinPoint, WCoinC, HuntPoints, Ruud and Zenda Points. HuntPoints uses the existing WCoinP destination, so lottery labels show **HuntPoints (WCoinP)**. No duplicate wallet/balance is introduced. Newly configured currencies become available through the same catalog.

Awards retain reward/destination snapshots. Existing currency administration cannot delete or redirect mappings referenced by lotteries or awards. `assertSavedDestination()` checks the current locked definition during delivery, preventing stale request-cache definitions from redirecting a reward. A changed VIP mapping fails safely; restore the intended mapping instead of sending rewards elsewhere.

All mutations use an owned MuOnline transaction. Account-database tables are fully qualified on that same connection; global connection sharing and driver settings stay unchanged. Parent-lottery locks serialize joins, caps, draws, deletion and claims. Account/award locks and SQL uniqueness prevent duplicate entries/winners; claimed state is checked under lock. Every reward, wallet log, claim marker and lottery audit commits together, with `@@TRANCOUNT`/`XACT_STATE()` checked before commit. Failures roll back and permit retry. A partial Fisher–Yates shuffle using `random_int()` chooses winners without replacement.

New tables: `ZendaWeb_LOTTERIES`, `ZendaWeb_LOTTERY_ENTRIES`, `ZendaWeb_LOTTERY_AWARDS`, `ZendaWeb_LOTTERY_AUDIT`. Deadlines/history use database UTC epoch seconds; displayed dates use the website timezone. Human text and reward JSON use ASCII Unicode escapes in varchar fields, decoded at the repository boundary, avoiding the installed legacy ODBC driver's wide long-data corruption. Unique creation keys avoid driver-dependent identity batches. Constructors execute no DDL.

## Installation and scheduling

The additive schema and 60-second automatic task were installed successfully here on 2026-10-10. Real player balances were unchanged. For another installation:

```powershell
& 'C:/xampp/php/php.exe' dev/sql/install-lottery.php --apply
& 'C:/xampp/php/php.exe' dev/tools/lottery-diagnostic.php
```

The installer creates missing tables and registers `includes/cron/lottery.php` in the account-database scheduler. Re-running preserves existing task settings. The diagnostic reads schema/configuration metadata only, without players, draws or claims.

Automatic lotteries reject joins at their deadline. The existing scheduler draws due lotteries after normal website requests; MyAccount/AdminCP also catch up due draws. Failures are logged and retried without blocking readable existing prizes or later due draws. For unattended draws without website traffic, run the existing `includes/cron/cron.php` CLI every minute through the server's scheduled-task facility. Claim expiration starts at the actual draw; zero means no expiration. Rewards are delivered only when winners claim.

Installation is a deliberate setup action, never a regression test. To remove the feature, disable participation and its scheduler task, retaining all four tables for history and claims. Dropping those records is not part of module deletion.

## Verification

`dev/tests/lottery.php` and `lottery-ui.php` are reviewed memory/controller/template fixtures in `dev/run.php --offline`. `lottery-sql.php` is an explicit integrated-driver suite, excluded from the aggregate. Its guarded adapter redirects all account, VIP, wallet and lottery writes to connection-local temporary tables; it never reads or writes real player accounts. Temporary tables and owned logs are removed afterward.

Executed evidence: 39 policy/transaction checks, 29 controller/localization/rendering checks, 35 integrated SQL checks, 391 administration navigation checks, syntax checks on 30 PHP files and two JavaScript files, and desktop/mobile browser checks. SQL covers WCoinC/WCoinP/GoblinPoint/HuntPoints destinations, other owner mappings, combined VIP/currency rewards, rollback after crediting, duplicate requests, ownership, online rejection, expiration, remapping and international text. Browser checks cover multiple prizes/rewards, reindexing, VIP controls and responsive overflow. The full offline aggregate passed after integration: 34 PHP suites and 12 JavaScript suites.

SQL Server ignores foreign keys on local temporary tables; these checks verify uniqueness/service behavior but do not certify cross-connection contention or game-server races. The installed diagnostic verifies real mappings/schema. No real-player claim or live game session was used.

Optional synthetic browser previews:

```powershell
& 'C:/xampp/php/php.exe' dev/tests/lottery-ui.php --browser-fixtures
```

Artifacts are under `dev/artifacts/lottery-preview/`, with submissions and navigation prevented. Serve only that directory for isolated checks.
