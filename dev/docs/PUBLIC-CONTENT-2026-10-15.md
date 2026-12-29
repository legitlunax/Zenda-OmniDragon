# Public configuration and backend integration

This separately requested update addresses the public configuration review findings without resuming the closed refactoring roadmap. It preserves PHP 7.4, server mappings, configured exchange amounts, character action limits and payment behavior. Moving these controls requires no schema or saved-data migration.

## Administrator controls

**Modules → Module settings → Public content** manages homepage news count (1–20), ordered system cards, ordered footer links, promotional copy by language, and the information page's commands, maps, recipes, VIP display rates, game systems and progression descriptions. It is an owner-only module in the Website category, reached at `?module=modules_manager&config=publiccontent`; the direct `publiccontent` entry uses the same workspace and permission check. Website Settings links to this panel and no longer embeds its form.

The module has one independent CSRF-protected form and save action. Homepage positions use the native selectors, with optional Move up/down controls that swap values without changing their field names. Native/keyboard submissions save even when the browser sends no submit-button name. Blank positions are omitted and duplicate systems appear once. Selected cards always appear in the saved order, including Community Rewards, independently of destination activation, backend route switches or UserCP menu visibility. Selecting a card only publishes its promotion: destination routes retain their activation/access checks, and services must be enabled in their owning modules before use. Saving all positions as Hidden removes the empty systems section. Rankings/Guilds use the correct localized description keys and artwork classes, and the configured systems heading is visibly rendered.

Tables use normal form controls with Add row and Remove; native form submission works without JavaScript. Footer links continue to respect feature/module availability. An end-of-form marker rejects truncated submissions; larger catalogs may require a higher PHP `max_input_vars` setting. Existing `webengine.json.public_content` values remain in place when the editor moves.

Values live under `webengine.json.public_content` through the existing Config Repository; missing values use source compatibility defaults in `PublicSite/Content` and `backend/resources/public-information.php`. GET does not persist defaults. In-game reset descriptions are deliberately separate from website reset configuration: these controls publish information, not GameServer rules. Administrators must keep manually maintained values accurate; the page no longer claims automatic verification against GameServer files. Normal rates, capacity, master experience, configured stat ceiling, guild capacity and active class names reuse their existing configuration/profile sources.

The merged [GlobalMu theme](GLOBALMU.md) consumes the same prepared Public Content data for homepage article count, ordered cards and their copy, community promotion, footer links and information tables. Promotional text adds **Homepage hero heading (GlobalMu)** and **Homepage hero description (GlobalMu)** per language. Missing overrides use the configured server name and translated site tagline. The theme never publishes the captured reference server's player counts, articles, market listings or game rates.

**Website Settings → Community & profiles** now includes chat enablement and public Discord server/channel IDs. No embedded destination is retained in JavaScript. Chat remains hidden until enabled with valid IDs; a blank invitation hides invitation links. Widget code remains interaction-loaded, with the previous timeout/retry/reopen behavior.

The language selector discovers installed `language.php` dictionaries and honors `language_switch_active`. Shared default-template/interface copy is in `includes/languages/{en,es,pt}/public.php`, loaded by `PublicSite/Copy` with English fallback. Adding another installed language's `public.php` overrides those groups without editing templates. Existing language files/routes remain supported. Template artwork, CSS, icons and layouts remain presentation assets.

## Backend boundaries

`public.content` prepares shell palettes once, homepage news/card data, valid community URLs and footer groups. `HomeNews` prepares thumbnails after the configured article limit, retaining safe relative URL behavior. Templates consume prepared data. `public.profiles` owns optional private owner-to-Discord resolution, configured profile stat ceilings and mapped guild admission/capacity reads; account ownership is not returned as view data. Optional reads retain their existing unavailable fallbacks.

`CharacterLimits` distinguishes the existing 32,767-point allocation batch cap, the 65,535 configuration bound and the saved gameplay stat ceiling. Character forms display the smaller of batch cap and remaining stat capacity; information and profile displays use the saved ceiling. Gameplay limits/fees/rewards are not increased.

`rankings.reader` is request-owned in the existing container and is shared by the ticker, public ranking module and profiles. `NewRankings` construction no longer queries or creates its table. Existing installer setup **Custom rankings** / `install/sql/custom/4 - NEW RANKINGS.sql` remains the explicit provisioning path. Cache refresh and scheduler policies are retained; this update does not enable a background worker or global shared database connections.

## Legacy Buy Zen

`commerce.buyzen` replaces sequential controller writes with one MuOnline-owned transaction using the existing `CreditCurrencies` adapter. Account/offline and character ownership checks, configured currency debit/log, Zen update/confirmation and replay record commit together. Failed writes, missing delivery, failed ledger persistence, invalid transaction state and commit failures roll back. The public form includes CSRF and a consumed session token; the existing Character Services ledger provides persistent duplicate-request rejection. Saved exchange ratios/options and normal success messages remain.

**Prerequisite:** the existing Character Services ledger must already be provisioned by the installer. An installation missing it fails before debit and requests setup; no runtime DDL or automatic migration is introduced. SQL integration and setup application remain separate operational actions requiring a designated non-production environment. The staged `Character/LegacyWalletRepository` remains unwired; payment providers, VIP delivery and other character mutation paths are unchanged.

## Verification

Run `workspace.ps1 check` for the reviewed 36-PHP/12-JavaScript offline baseline and release/version-lock checks. The following new explicit fixtures are separate from that allowlist:

```powershell
& C:/xampp/php/php.exe dev/tests/buyzen.php
& C:/xampp/php/php.exe dev/tests/public-content.php
& C:/xampp/php/php.exe dev/tests/public-profiles.php
```

They cover 56 Buy Zen service/controller checks (SQLite memory with explicit SQL Server syntax translation), 124 actual public-content module/form/read/render checks (owned temporary configuration), and 10 optional profile/mapped-read/ranking-construction checks (recording adapters). Card regressions cover disabled JSON/XML services, disabled backend routes, hidden UserCP entries, all six rendered cards in saved order, and unchanged service/menu/route configurations after saving. The existing shared-controls fixture also checks configured IDs and unconfigured-chat rejection. Actual AdminCP configuration and guild-language/profile fixtures remain separate targeted checks. Browser verification uses captured synthetic HTML and local assets with non-file requests blocked; capture mode does not create preview files. The optional legacy --preview mode still writes explicitly owned files for manual review. Offline evidence does not certify native MSSQL locking/trigger/concurrency behavior, installed Apache, providers, live accounts or GameServer values.
