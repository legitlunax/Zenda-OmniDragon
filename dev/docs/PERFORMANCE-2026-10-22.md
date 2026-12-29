# Resource-use changes - 22 October 2026

The website answered a page view with eleven SQL Server logins, sent 5.9 MB and
76 requests for the homepage and loaded the whole color scheme catalog on every
page. This document records the measured cause, the change and the result. The
previous round is in [PERFORMANCE-2026-10-04](PERFORMANCE-2026-10-04.md).

## Cause

A fresh SQL Server authentication costs about 150 ms on this host. The same
cost appears with the native .NET client with connection pooling turned off
(152-161 ms) and with the ODBC driver used by the website (145-183 ms), while a
query on an open handle takes 0.1 ms. The cost is the login itself, not the
driver and not the query.

The homepage opened eleven connections for one page view: three for the account
object that reads the online count, two for the ranking reader, two for the
Hall of Honor service and three to six for the task scheduler that runs after
the response. Every one of them was a separate login. The page itself ran in
about 1,190 ms of which roughly 1,100 ms was spent opening connections that
were never used, and the scheduler added a further 450-750 ms of database work
after the response had been sent.

The browser transferred 5.9 MB for the homepage. The largest part was artwork
that was never the layout size: the hero logo was 1.8 MB at 1983 pixels for a
260 pixel slot, the language flags were up to 2000 pixels wide for a 22 pixel
slot, the color scheme catalog was 288 KB for the one scheme on the page and the
bundled fonts were served as TrueType. The server sent no compressed response
because `mod_deflate` and `mod_filter` were not loaded, so the `AddOutputFilterByType`
rule in the template never ran.

## Backend changes

| Area | Previous work | Current work |
| --- | --- | --- |
| Account and ranking handles | Every constructor opened its databases | `common`, `NewRankings` and the Hall of Honor service open a handle on first use and keep the previous fail-fast behavior for an unreachable database |
| Ranking definitions | Read from the website database on every page view | Kept in a snapshot that every administrative write drops; the ranking rendering read contract is unchanged |
| Task catalog | Deleted after every task, so the next visitor read it from the database | Kept and updated with the new run time, so the catalog is read once per snapshot lifetime instead of on every page view |
| Language catalog | Every group of a language was read to answer for one group | Only the requested group is read, and a language that is not installed falls back to English without the exception path |
| Public content | Built the command descriptions of eight languages on every page | The command descriptions are built only for the information page and the administration editor |

The homepage now opens one connection and runs one query. The remaining login
reads the live online count and is kept live on purpose.

## Frontend changes

| Area | Previous work | Current work |
| --- | --- | --- |
| Color scheme | One 288 KB stylesheet with nine schemes | One stylesheet per scheme; the page loads the scheme it shows and the visitor preference loads another on demand |
| Hero logo | A 1.8 MB PNG, and a display copy that was never used | The display copy keeps the source dimensions for the artwork manifest and the hero picks a 92 kB copy of the same artwork through a `srcset` |
| Language flags | Up to 2000 pixels wide for a 22 pixel slot | Sized for the slot they are shown in |
| Fonts | TrueType | WOFF2 next to the TrueType file |
| Cache | One hour for every asset | One hour for an asset without a revision, one year and immutable for a revision in the query string |
| Compression | `mod_deflate` and `mod_filter` were not loaded | Both are loaded and the server compresses the text responses; the images stay uncompressed because they are already compressed formats |

The 28 `Thumbs.db` files of the public tree were removed. They were operating
system caches of about 2.5 MB and were reachable over HTTP.

## Measurements

Eleven sequential requests per route, median time to first byte, on two local
Apache instances that run the same configuration: the baseline checkout and the
changed website.

| Route | Before | After | Change |
| --- | --- | --- | --- |
| Homepage | 1026.3 ms | 204.2 ms | -80% |
| Rankings | 1065.5 ms | 332.2 ms | -69% |
| Login | 1049.2 ms | 201.9 ms | -81% |
| News | 1051.3 ms | 215.4 ms | -80% |

Four browser runs per page with a fresh profile, so every run is a first visit.

| Page | Measure | Before | After |
| --- | --- | --- | --- |
| Homepage | Time to first byte | 1503 ms | 202.5 ms |
| Homepage | Largest contentful paint | 1938 ms | 438 ms |
| Homepage | DOM content loaded | 1891.5 ms | 432.5 ms |
| Homepage | Transferred bytes | 5,978,846 | 2,780,283 |
| Homepage | Requests | 76 | 77 |
| Homepage | Long tasks | 72 | 0 |
| Rankings | Time to first byte | 1607.5 ms | 353 ms |
| Rankings | Transferred bytes | 4,145,868 | 1,011,194 |
| Login | Time to first byte | 1355 ms | 191 ms |
| Login | Transferred bytes | 4,177,882 | 1,051,504 |
| Administration | Time to first byte | 1478.5 ms | 208 ms |

The change of page in one browser profile, which keeps the assets in the cache:

| Page | Before | After |
| --- | --- | --- |
| Homepage | 1831 ms | 453 ms |
| Rankings | 1505 ms | 378 ms |
| Login | 1532 ms | 234 ms |
| Back to the homepage | 1490 ms | 231 ms |

The server side of a homepage request went from eleven logins and fourteen
queries to one login and one query. The task scheduler no longer opens a
connection for a visitor whose request does not make a task due.

## Verification and rollback

The public HTTP suites, the backend suite and the ranking, hall of honor,
automatic task, localization and public content suites pass on the changed
website. The suites that failed before the change, `account-dashboard.php`,
`automatic-task-integration.php`, `scheduler-tasks.php`, `public-content.php`,
`ranking-visibility-controller.php`, `ranking-public-links.php`,
`localization.php` and `stylesheets.php`, fail with the same message on the
unchanged baseline, so they are not a result of this work.

The compression needs the Apache service to load the two modules. The service
runs as `Apache2.4` and this account cannot restart it, so the running service
still sends the uncompressed responses until an administrator runs
`Restart-Service Apache2.4`. The changed configuration was verified on a local
instance that loads the same file.

The change is source only. The website is under `C:/xampp/htdocs` with the
history in the local Git repository, the work is on the branch `perf/optimize`
and the baseline checkout is the commit `25c1dc5`.

## Remaining limits

The one login that is left takes about 135 ms and is 67% of the remaining
204 ms of the homepage. It reads the live online count, which the website shows
as a live number, so it is not cached. A deployment that may show a count that
is a few seconds old can read it from the server information cache the
scheduler already writes.

The remaining 2.1 MB of the 2.78 MB homepage is decorative artwork that is shown
at a large size. Re-encoding it at a lower quality would change how the site
looks, so it was left as it is.

`mod_deflate` and `mod_filter` are the only parts of this work that the running
service has not picked up yet.
