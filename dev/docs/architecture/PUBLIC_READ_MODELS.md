# Public shell, events and standard ranking reads

The separately requested [2026-10-15 public configuration update](../PUBLIC-CONTENT-2026-10-15.md) extends preparation with `public.content`, `public.profiles`, shared public language dictionaries and the request-owned `rankings.reader`. It moves article thumbnails, footer/card availability and optional profile SQL out of views/controllers, reads palettes once and removes ranking-constructor DDL. The phase history below describes the earlier extraction.

## Event ranking creation presets

At the user's request on 2026-10-10, `Game/RankingPresets::eventDefinitions()` supplies nine additional choices to the existing AdminCP ranking creation form. BloodCastle, DevilSquare and ChaosCastle use weekly score then score; Duel uses weekly wins, wins and fewer losses; Illusion Temple, Battle Royale and Guild vs Guild use score; PvP Championship uses wins, kills and fewer deaths; Team vs Team uses kills and fewer deaths. Name ordering breaks remaining ties. Event tables retain their native `Ranking*` names, including `RankingTvT.Deads`; character/guild joins use the committed Server Mode mapping and retain stable result aliases. The installed event schema was inspected through metadata only. No saved ranking definitions or game records were changed.

Guild vs Guild uses the `guild_event` display template marker. `NewRankings` prepares its guild cells for the standard score table and exposes a separate event navigation link. It remains classified as a guild ranking for profiles and ticker leaders, while the regular guild ranking continues to supply the Guild Center. Existing ranking rendering stays equivalent under the constructor-free regression fixture.

Verification: 165 targeted preset/controller/guild-rendering checks and all 32 existing offline PHP suites passed. The targeted fixture exercises the real creation dropdown and save controller with memory-only connections, validates mapped identities and storage limits, checks CSRF/type rejection, and renders guild event results from an owned synthetic cache. No installed HTTP page, scheduler or live ranking query was executed.

## Post-closure main navbar position update

Default and backup now load `js/navbar-scroll.js` on all template pages. Ordinary main-menu and direct account-action links save the tab's scroll position and restore it on the selected destination after layout/load. Matching allows equivalent trailing slashes and the existing Rankings/default and UserCP/MyAccount redirects. Language controls, hash/external/download links and modified/new-tab clicks retain normal behavior. Storage is separate from the account/rankings bars, expires after 30 seconds and is consumed once. User interaction cancels the later correction; shorter pages naturally clamp the position. The existing mobile menu, server routes and module scripts are unchanged.

Verification: 38 targeted navbar memory checks, 30 account hub checks and 33 rankings checks passed, along with the offline PHP aggregate. Both JS copies and PHP stylesheet loaders passed syntax checks. An intercepted browser fixture ran the actual menu and scroll scripts at 1280px and 375px, retaining position through Home, Information, Downloads, Events, Rankings, MyAccount and browser Back. Redirects were simulated on the client; installed HTTP routes, accounts, databases and providers were not exercised.

## Post-closure rankings navigation update

At the user's request, default and backup load `js/rankings-navigation.js` on `rankings` and `newrankings` pages. Ranking tabs, listing cards and Hall of Honor pagination preserve the current tab's scroll position across normal full-page navigation. The Players index redirect to the configured default ranking also retains position. Profile links, modified clicks, external URLs and hash links keep their normal behavior. Restoration consumes a destination-specific session-storage entry within 30 seconds, runs after layout/load and cancels when the user interacts; shorter pages naturally clamp the scroll coordinate. Ranking services, data, routes and rendering remain unchanged.

Verification: 33 targeted Node memory checks and the existing 30 account hub checks passed; the offline PHP aggregate passed all selected suites, and both stylesheet loaders passed PHP syntax checks. An intercepted browser fixture preserved position across player/guild rankings, Hall of Fame, Hall of Honor, a simulated Players redirect and browser Back. The fixture used a client redirect to exercise destination matching; installed HTTP redirect behavior was not tested. No installed site, cache producer, account or database was accessed. The targeted fixture is separate from the aggregate selection.

Phase 4A slice, 2026-10-09. This extraction moves selected read preparation out of the active default views and separates standard ranking presentation from legacy query/cache work. It preserves URLs, text, markup, scripts, server mappings and read failure behavior. [The roadmap](REFACTOR_PLAN.md) records executed checks and remaining scope.

## Controller and read responsibilities

| Boundary | Responsibility |
| --- | --- |
| [Handler::loadPage](../../includes/classes/class.handler.php) | Validate the selected template; prepare migrated view inputs in the existing include scope; leave custom-template contracts alone |
| [Shell](../../includes/backend/src/PublicSite/Shell.php) | Read/cast the existing online account count and compare request/base URL paths for the homepage flag |
| [RankingTicker](../../includes/backend/src/PublicSite/RankingTicker.php) | Read active ranking configuration, obtain public leaders and append the first public Honor entry with existing failure isolation |
| [HomeEvents](../../includes/backend/src/PublicSite/HomeEvents.php) | Load the calendar snapshot, page size and one timezone-aware clock; obtain all upcoming entries when enabled |
| [Kernel](../../includes/backend/src/Kernel.php) | Compose these narrow callable read dependencies using the existing Account, NewRankings, Honor and calendar implementations |
| Default/backup shell | Render prepared online count/homepage flag; keep existing SEO/assets/layout behavior |
| Default ticker/home event view | Render prepared leader/event arrays; retain localized text, escape rules, duplicated ticker groups, event art and client data attributes |
| Legacy NewRankings adapters | Retain definition/query/cache/enrichment/configuration reads and compatible public render methods |
| [Rankings presentation](../../includes/backend/src/Rankings/) | Render the prepared standard ranking/menu/list/guild inputs without persistence, configuration or service reads |

The new service IDs are `public.shell`, `public.ticker` and `public.home-events`. Container construction remains lazy. Handler prepares shell data for the existing default and backup templates, normalizing only its preparation selector so Windows-compatible template names such as `Default` still work. Original include paths remain unchanged. It obtains ticker leaders only for default, and home-event data only for a default homepage request. Other default pages do not resolve the home-event service; backup does not gain a ticker read; custom templates do not resolve these services.

The prepared variables enter the same `loadPage()` include scope: `$publicShellData` contains `online_players` and `is_homepage`; `$tickerLeaders` contains public entries; `$homeEventData` contains `config`, `page_size`, `now`, `events` and `active_seconds`. The shell maps its existing rendering variables from the prepared array. Views do not fall back to constructing read services when data is absent; direct fixture/view callers must supply it explicitly.

## Preserved read contracts

Online count uses `(new Account())->getOnlineAccountCount()` through a callable adapter. The existing mapped account-database query, constructor/connection behavior and integer cast are unchanged. Legacy unavailable/nonarray query results still display zero. Replacing this with the strict API `game.online()` would change failure responses and is outside this extraction. Homepage detection still compares the parsed request URI path and base URL path after trimming slashes; query parameters and rewritten `page` values do not decide that flag.

Ticker configuration is read first. Disabled/missing configuration creates neither a NewRankings reader nor an Honor service. With active configuration, a ranking failure can still leave an Honor entry; an Honor failure preserves the other leaders. The first Honor entry exposes only its character names, joined by ` · `; an empty name list retains `Honored supporter`. No account names or monetary totals become ticker data. Existing leader ordering, Fame selection and snapshot reads remain owned by NewRankings. Both loop copies, translated labels, tone selection, links, escaping, aria-hidden and tabindex rules stay in the view.

HomeEvents preserves `max(1, (int)(homepage_limit ?? 6))`, timezone fallback to UTC, one clock read even when the calendar is disabled, and `upcoming(0, now)` only when active. Its production factory constructs a fresh calendar per read, preserving the original view's configuration lifetime even if the shared calendar service was already resolved. It does not truncate event rows: client pagination still receives the complete schedule. Event active duration remains the existing calendar constant. Calendar/config/timezone failures propagate as before. Preparation occurs before shell rendering; the clock is a request snapshot, and deterministic fixture comparisons use an injected clock rather than wall-clock timing.

Standard ranking adapters retain the existing public methods and compatibility alias `/rankings`/`newrankings`. Configuration-dependent profile/avatar/map helpers are evaluated before rendering; the renderer receives their prepared presentation values. Character/guild snapshot order, enrichment, columns, number formats, hidden class/mark columns, timestamps, capacity/recruiting counts, directory/top/online panels and inline search/filter behavior must remain equivalent. Dynamic SQL, cache formats, definition memoization, invalidation and active server identifiers are not rewritten in this slice.

## Boundaries that remain

NewRankings construction resolves the two legacy connections; table provisioning now belongs exclusively to the existing installer/setup path. Cached reads can still ask existing task producers to refresh data. An extracted renderer does not make an ordinary installed page safe for testing.

Hall of Fame, Hall of Honor and account ranking-dashboard rendering retain their existing legacy behavior until separately characterized. The backup homepage retains its older ranking widgets and calendar preparation; its sidebar also constructs a calendar. Default SEO/news helpers still read news cache/template assets; `news.cache` currently has no registered scheduler producer. Ranking/online-character cache producers and normal HTML shutdown tasks remain installed-page side effects. The active homepage no longer contains the player/guild carousel assumed by older `home-http.php`; this extraction does not restore retired widgets. Missing default sidebar includes remain a separate preexisting source issue.

The event page's preparation already lives in its module controller and is unchanged. Account workflows, character mutations, guild writes, rewards, payments, balances and schema work are outside this slice.

## Verification and rollback

[TESTING](../development/TESTING.md) catalogs the temporary-root, constructor-free ranking, prepared-view and isolated HTTP fixtures. Comparisons cover actual generated HTML and failure/data contracts rather than only source structure. The dedicated HTTP fixture uses its own document root, synthetic services and scheduler replacement; it never loads installed CMS/configuration, connections, tasks or provider transports. It remains outside the offline runner.

Live Apache/MSSQL/cache-producer behavior remains unverified. Restore the adapters, read services, Handler preparation and affected views together for source rollback; no data, schema or configuration migration is needed. Preserve the earlier configured-credit-only account balances and hidden empty section when reverting unrelated public reads.
