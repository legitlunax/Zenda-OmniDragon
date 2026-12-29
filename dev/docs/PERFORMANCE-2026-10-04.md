# Resource-use changes — 4 October 2026

The website now avoids repeated ranking queries, unnecessary scheduler connections, full-result allocation for single-row reads, and redundant browser work. The changes preserve account response caching rules, database transaction isolation, ranking freshness and automatic maintenance intervals.

## Backend changes

| Area | Previous work | Current work |
| --- | --- | --- |
| Homepage ranking definitions | 10 reads with the current 8 active definitions | 1 request-local definition snapshot |
| Fresh ranking snapshots | JSON decoded twice by `getOrFetch()` | Decoded once |
| Warm scheduler catalog | Opens a database connection even if no query is needed | Opens no scheduler connection until a query is needed |
| Online character ranking | Fetches all characters, then filters | Bound SQL filter for the built-in Character table, followed by the existing exact-name filter |
| Guild online counts | Loads the whole member roster | Loads memberships for online character names only |
| Single-row database helpers | Allocate an array containing every returned row | Fetch one associative row and close the cursor |

Ranking definition snapshots are invalidated after administrator changes. Online ranking custom FROM expressions and lists above the safe SQL parameter budget keep the prior query path. Guild lookups use bounded parameter batches. Scheduler catalogs keep their existing 30-second lifetime; cache producers, retry backoff, task locks and execution limits remain intact. Connection sharing remains disabled because legacy services depend on independent transactions and reconnect behavior.

Read-only verification against the current local SQL Server compared the resulting rows and counts with the previous queries. Online ranking reads returned **24 rows instead of 190**, and guild member reads returned **6 instead of 33**, with equivalent results for all 15 guilds. These counts reflect this installation at measurement time.

## Browser changes

Server and local HH:mm clocks wake at minute boundaries, avoid writing unchanged labels, and stop while hidden. The Castle Siege countdown uses a deadline, so time spent in a background tab is subtracted immediately on return. It stops at expiry. The calendar releases hidden timers, caches card state and schedule formatting, and sorts homepage events only when their order can change.

Guild chat polling stops on hidden, minimized and history views. Live chat retains the latest server page of messages while the player follows the bottom; it preserves older nodes and the scroll position while the player reads earlier messages. Returning to the bottom releases retained messages on the next poll. Reinitializing a panel does not accumulate scroll listeners.

The sidebar event widget caches parsed schedules and its timezone formatter instead of recreating them each second, and removes a redundant clock timer. Its notification/audio checks still run in the background to preserve subscribed alerts; ordinary hidden countdown updates are skipped.

## Measurements

Twelve sequential anonymous local homepage requests had a median elapsed time of **728.68 ms before** and **581.04 ms after** the backend changes: about **20% less elapsed time**. These are local smoke measurements, including database and filesystem work; they are not a concurrent load test or a CPU utilization measurement. Cache state and maintenance timing can affect individual requests.

After OPcache activation in the normal website service, a further 12-request sample measured **543.20 ms median**, about **25% below the initial baseline**. The individual samples are saved in `dev/logs/performance-live-http.json`.

An isolated SQLite benchmark returning 25,000 synthetic 1 KiB rows measured **42 MiB peak PHP memory** for a full-result read and **2 MiB** for the single-row helper. Measured elapsed times were 31.571 ms and 0.214 ms respectively. This demonstrates bounded PHP result allocation for a single-row caller; it does not estimate total server RAM savings or SQL Server execution time. Repeat with:

```powershell
C:\xampp\php\php.exe dev/tools/performance.php all
C:\xampp\php\php.exe dev/tools/performance.php single
```

The benchmark never connects to the installed game database.

## PHP compiled-code cache

`C:\xampp\php\php.ini` now loads the installed `php_opcache.dll` and enables OPcache for Apache with a **32 MiB shared cache budget**, a 4 MiB interned string buffer, and capacity for 2,000 configured script keys. Command-line caching remains disabled. Timestamp validation stays enabled with a two-second recheck interval so source edits are picked up automatically. OPcache avoids repeated compilation by retaining compiled PHP code; its memory budget is separate from per-request memory. See the [PHP installation guide](https://www.php.net/manual/en/opcache.installation.php) and [configuration reference](https://www.php.net/manual/en/opcache.configuration.php).

The new configuration was tested with a temporary Apache instance bound only to local port 18081. It loaded OPcache successfully and passed backend, homepage/login and AdminCP HTTP checks, plus the backend unit checks with caching enabled. After homepage warm-up it cached 45 scripts, used about 5.6 MiB of its shared cache, and reported a 91.7% hit rate. The temporary instance was removed after verification.

**Active in the normal service:** the initial Windows service restart command returned `Access denied`. Apache subsequently restarted during validation, and a local runtime check confirmed OPcache is loaded and enabled in the normal website service. That check reported 95 cached scripts, about 6.4 MiB used shared cache memory and a 97.2% hit rate. Evidence is saved in `dev/logs/performance-live-runtime.json`. No additional restart is needed. The `memory_limit` setting was left unchanged: lowering that ceiling would not reduce ordinary allocation and could interrupt larger operations.

## Verification and rollback

The existing 56 regression groups passed through `php dev/run.php --node`, covering the backend, payments, administration, character/account services, public pages, sessions and JavaScript interactions. Three new clock/sidebar/guild-chat performance suites also passed (41 additional checks) and are included in the runner. After the sidebar change, the live homepage/login and public experience HTTP suites passed again (170 checks). Validation output is in `dev/logs/performance-validation.txt`.

Original files and the original PHP configuration are backed up outside the webroot at `C:\Users\gonza\.codex\backups\webengine-performance-20261004\`, grouped under `root`, `scheduler`, `data` and `frontend`. Restore only corresponding original files when reverting. After restoring `root/xampp/php.ini` to `C:\xampp\php\php.ini`, restart Apache. Developer tools, logs and tests remain denied to web clients. Temporary profiling endpoints are removed after measurement.
