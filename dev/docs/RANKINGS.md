# Ranking module availability and Hall of Fame

The [2026-10-15 backend integration](PUBLIC-CONTENT-2026-10-15.md) removes table creation from the `NewRankings` constructor and shares public reads through `rankings.reader`. Installations must provision Custom rankings through the existing installer SQL before use; ordinary requests never create its table. Existing snapshot refresh, visibility and cache rules are retained.

The 2026-10-11 update redesigns the current first-place player Hall of Fame and adds independent public visibility controls using the existing rankings routes, definitions, snapshot/cache reads, native character enrichment and AdminCP configuration repository. No emulator table, payment history or installed ranking definition is changed.

## Administration

AdminCP module settings now includes **Hall of Fame**, **Hall of Honor** and **Guilds**. The existing owner permission and CSRF controls apply.

| Setting | Effect |
| --- | --- |
| Hall module enabled | Allows its direct ranking route. Disabling also removes its navigation/ticker link and blocks data rendering. |
| Hall shown in rankings | Includes an enabled Hall in ranking navigation/ticker. Hiding an enabled Hall preserves direct access. |
| Guilds shown in rankings | Shows the main Guild Center page and its public ranking links. Hiding blocks that main ranking page without disabling guild profiles, recruitment or the Guilds account panel. Standalone Guild vs Guild event rankings remain available. |

Configuration keys are `halloffame.active/show_in_rankings`, `hallofhonor.active/show_in_rankings` and `guilds.show_in_rankings`. Missing new switches default to enabled; GET does not create or rewrite installed configuration. Existing Hall of Honor currency conversion, cache/page settings and verified purchases are preserved by patch-only saves. Guild native write/recruitment settings remain independent.

Both `rankings/` and `newrankings/` aliases use the same rules. A hidden/disabled configured default does not redirect users back into an unavailable ranking; the visible ranking list is rendered instead. The standard Renderer receives prepared flags and still does not read configuration or SQL.

## Hall of Fame presentation

The Hall uses the first character from each populated non-guild ranking in the existing definition order. The first three categories receive spotlight cards, each explicitly marked **#1 in its own category**; remaining champions use a responsive grid. Counts describe available categories, unique champion characters and represented guilds, not invented event statistics. Native class/guild enrichment, profile preference and ranking links are retained. Native labels are escaped with player profiles both enabled and disabled.

The new component stylesheet loads only for Hall of Fame on both ranking aliases. English, Spanish and Portuguese copy follows the selected website language. Isolated browser verification covers 375, 768 and 1366 pixels using synthetic HTML and static assets; no ordinary CMS page or scheduled task is exercised.

## Verification boundary

The isolated suites cover module switches, early disabled-data rejection, independent hidden/direct access behavior, main Guild/standalone event separation, navigation/ticker privacy, default redirects and actual AdminCP saves over temporary configuration. Ordinary installed HTTP, live ranking SQL and payment/provider operations are separate deployment checks. There is no schema migration for this update.
