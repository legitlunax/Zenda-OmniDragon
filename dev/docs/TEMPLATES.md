# Template stylesheet ownership

All website stylesheet files live in `templates/<template>/css/`. Public pages, account modules, payment checkout, error pages and the admin panel use the configured `website_template`. Modules emit HTML classes and page data; they do not embed CSS or select another template's stylesheets.

GlobalMu uses semantic `--gm-*` color roles across its public components, with nine schemes and shared neutral surfaces. `php dev/tools/template-palettes.php GlobalMu` builds its compact palette from its catalog through the GlobalMu-specific generator; the Default generator is unchanged. Its standalone checkouts honor the same visitor preference and administrator default. See [GlobalMu color schemes](GLOBALMU.md#unified-css-and-color-schemes) for maintenance and verification.

The current installed template is `default`. To build another template, copy its complete directory, including `inc/`, `css/` and `js/`, before selecting it in configuration.

`GlobalMu` is the merged replacement for `similar`: it retains that theme's module views, scripts, local dependencies and MU item tooltips, with the supplied GlobalMu artwork and a new homepage/shell. The retired `templates/similar/` directory is removed. Existing `similar` selections resolve to `GlobalMu` through the effective configuration reader without writing on GET; the next Website Settings save persists the canonical name. Other template selections remain unchanged. See [GlobalMu](GLOBALMU.md) for content controls and verification.

Shared accessibility and loading behavior live in `css/site-experience.css`, `js/site-experience.js` and `inc/site-copy.php`. Public pages use local jQuery 3.7.1 and Bootstrap 3.4.1 assets under the template's vendor directories. The homepage uses the calendar controller for synchronized event state and pagination. Large decorative artwork uses WebP display copies with the original PNGs retained. See [the website improvement report](SITE-EVOLUTION-2026-10-04.md) for regeneration and validation details.

| Location inside the template | Purpose |
| --- | --- |
| `css/*.css` | Existing theme and feature styles |
| `css/components/*.css` | Styles extracted from individual modules, template fragments, item tooltips and checkout |
| `css/components/shared.css` | Shared markup, item colors and equipment backgrounds |
| `css/components/admin-inline.css` | Admin module presentation |
| `css/admin/` | Admin theme and plugin styles, preserving their relative structure |
| `css/vendor/` | Local Bootstrap, Font Awesome and font dependencies |
| `css/preferences.css` | Color selector, saved-account controls and palette contrast adjustments |
| `css/palettes.json` | Palette IDs, hue/mode settings and translated selector labels |
| `css/palettes.css` | Generated color tokens, logo filters and button contrast colors |
| `inc/stylesheets.php` | Public stylesheet selection by page and subpage |
| `inc/admin.stylesheets.php` | Admin stylesheet selection |
| `js/style-data.js` | Validated bindings for changing game values |
| `js/preferences.js` | Browser-local color choice and saved account names |
| `inc/navigation.php`, `css/navigation.css` and `js/navigation.js` | Main navigation, active links, responsive drawer and language controls |
| `inc/commerce/`, `css/commerce.css` and `js/commerce.js` | Shared VIP Store, Community Rewards and saved checkout presentation |
| `inc/character-picker.php` and `css/character-picker.css` | Shared character cards for the character and guild panels |
| `inc/character-services.php`, `css/characterpanel.css` and `js/characterpanel.js` | Character service menu, individual action forms and partial refreshes |
| `inc/account/`, `css/components/usercp-myaccount.css` and `img/account/` | Account dashboard, account actions and palette-aware crest, VIP and security artwork |
| `css/components/home-rankings.css` and `js/home-rankings.js` | Retained ranking rotation/guild pagination assets; the current default homepage has no ranking carousel |
| `css/event-calendar.css` and `js/event-calendar.js` | Calendar category filters, five-minute activity badges and synchronized countdowns |
| `inc/commerce/social-shares.php`, `css/social-shares.css` and `js/social-shares.js` | Prepared social posts, copy controls, goodwill claims and sharing reward history |

Edit the corresponding component file to customize a module. Add new public stylesheet entries to `inc/stylesheets.php`; `css/components/routes.json` lists module component routes. Public CSS links include modification timestamps so saved changes invalidate browser caches.

The event calendar offers All, Event, Invasion and Boss filters. Links also work without JavaScript through the `category` query parameter. All cards retain their live countdowns while filtered. Entries display Active for five minutes after their latest scheduled start, using the configured timezone and server clock. The controller refreshes the public events API at scheduled starts, every 30 seconds and when returning to a visible tab; temporary request failures preserve the known activity window.

Visitors can select blue, red, purple, emerald, teal, gold, pink, silver or navy in the navbar without an account. The choice is scoped to this installation's URL path and saved in localStorage. Previously saved white, black, yellow or orange choices fall back to blue while preserving saved account names. Semantic success/error and warm rarity colors retain their meanings. Theme color tokens have the original colors as fallbacks, so blue also works when JavaScript or browser storage is unavailable. The topbar logo uses a palette-specific CSS filter; its original image is preserved. The adjacent brand title also follows the palette.

Hall of Fame and Castle Siege use the same palette tokens for banner overlays, crests, borders and highlights. Their decorative background images sit in separate pseudo-elements using `--theme-logo-filter`, so changing the color scheme updates the artwork without filtering headings or controls. Character Market's Browse, Sell and History styles use palette tokens for surfaces, tabs, prices, focus outlines and listing borders; character portraits and semantic status/action colors retain their original colors. The 2026-10-12 follow-up was checked across all nine palettes at desktop and 390-pixel mobile widths using synthetic browser markup, and all 34 reviewed offline PHP suites passed. The installed application and database were not used for verification.

The navbar reads its primary links from the existing navbar configuration. Matching internal routes receive `aria-current="page"`, including nested ranking pages. The navigation controller handles the mobile drawer, language dropdown, outside clicks, focus and Escape without depending on the external Bootstrap JavaScript. Older navbar rules have been removed from the general theme stylesheets so the layout is controlled by `css/navigation.css`.

The two storefront controllers prepare account data and call the existing payment or voting services. Their selected-template partials share package cards, wallet summaries, order/reward previews and activity tables. `js/commerce.js` keeps variant fields and displayed totals consistent with the server's duration, multiplier and discount rules; server-side validation remains authoritative. Wallet summaries hide Ruud and display WCoinP as HuntPoints. Product codes and database currency identifiers retain their existing values. The admin-only Test payment method and provider checkout routes remain available.

VIP packages show an optional introduction followed by an ordered list of perks, with one checked row per benefit. Edit these under **AdminCP → VIP Store → VIP packages**: the description is optional, and the perks field accepts one benefit per line. Add, remove or reorder lines to change the list; leave it empty to remove all perks. Community Rewards displays the same introduction and perks for the matching VIP level, including levels whose cash-store package is disabled. Its exchange codes, point costs and durations remain independent. Perk lists accept up to 100 distinct entries of 500 bytes each and display saved text safely in the selected template.

`WebEngine\Backend\Commerce\VipPerks` normalizes presentation data. Existing descriptions consisting entirely of groups such as `(DailyVIP) (BattlePass) (+50% EXP)` display as separate perks until saved through the new fields. Ordinary prose and descriptions containing mixed or nested parentheses retain their original presentation. An explicitly empty perks list stays empty. The shared markup is in `inc/commerce/catalog.php`, and its layout is in `css/commerce.css`; these display fields do not change payment or VIP delivery data.

Character and guild panels render the same character cards. Each card has a GET form, allowing selection without JavaScript. The guild controller validates ownership before remembering the character in the session. `js/guilds.js` is loaded from the selected template and replaces only the guild panel during navigation; it preserves CSRF fields for guild actions and never automatically repeats a failed POST.

The character service menu displays one enabled operation at a time, with Reset selected initially when available. Menu links work as GET navigation without JavaScript; the controller validates `service` against enabled, known operations and remembers the choice in the session. The same choice is carried through character picker forms and POST/303 redirects. With JavaScript, changing services switches forms immediately and preserves unfinished values for the current character. Each operation keeps its own form, costs, requirements, warnings, CSRF token and request nonce. Disabled services are omitted, and an empty configuration displays an empty state. Desktop uses a side menu; mobile places a compact menu above the form.

Add Stats displays the selected character's available points minus the amounts currently entered, plus the planned allocation total. The preview updates on input, includes Command for Dark Lord characters, retains drafts when changing services and resets from the server response when changing characters. Overspending shows a translated warning and prevents submission through browser validation; the game service still validates all stats and available points before applying changes. The counter works independently of enhanced fetch navigation.

MyAccount uses the read-only `account.dashboard` backend service. It checks the authenticated account ID and username and returns only display fields for identity, membership, currencies, vote points, game connection activity and the five latest purchases. Passwords, serials and provider transaction details are excluded. Account feature links follow their existing enabled settings, and account display options remain configurable in the admin panel. Missing data and failed optional reads have separate empty/unavailable states. A pending undelivered order can be resumed through the existing shop checkout; the dashboard itself performs no delivery or game changes.

Character summaries and their display settings have been removed from MyAccount. The character panel remains reachable from account actions. The former root `myaccount/` route redirects to `usercp/myaccount/`. Account layout and artwork belong entirely to the active template; the new vector assets use its palette filter. Account details are private to the signed-in account and are not saved in browser-local storage.

To rebuild color tokens after changing public theme CSS, run `php dev/tools/template-palettes.php default` (replace `default` with your template name). The tool skips vendor/admin styles and asset URLs, preserves original colors as fallbacks and can be run repeatedly. Customize palette IDs, labels, hues and modes in `css/palettes.json`; conversion rules live in the tool. The selector and preference validation use that same catalog. Use `css/preferences.css` for palette-specific contrast rules.

The login page offers an opt-in saved-account list, with selection and removal controls. It retains up to eight account names only after the matching account successfully signs in. Passwords, session cookies and authentication tokens are never stored by this feature; the password input supports the browser password manager. A saved name fills the username and focuses the password field. Storage failures keep ordinary login available.

The backup homepage's top guilds uses `NewRankings::guildDefinition()` and `getOrFetch()`, including the active definition's configured columns and cache TTL. Its rows and “View guilds” link open that definition's NewRankings page. No separate guild cache parser or account guild-directory link is used. The current default homepage contains news, welcome, events and system cards, without the older player/guild ranking widgets.

The NewRankings guild score panel now shares that same snapshot and deterministic tie order. See [ranking cache and persistent session behavior](CACHE-SESSIONS.md) for cache upgrades and login persistence.

The retained backup homepage player card prepares the top five for every active non-guild NewRankings definition. The configured default ranking appears first. Previous/next controls cycle through the rankings, updating their titles, statistic labels and full-ranking links. Guild controls page through the selected guild ranking five at a time, keeping rank numbers continuous and disabling navigation at the boundaries. Without JavaScript, the first ranking and first guild page remain visible. Results always come from the server's NewRankings snapshots, rather than browser-local copies.

Handler now supplies prepared shell data to default/backup and prepared ticker/event data to default. Standard `NewRankings::renderRanking()`, `renderGuildCenter()`, `renderMenu()` and `renderList()` remain compatible adapters but delegate markup to the separate ranking renderer. [Public read boundaries](architecture/PUBLIC_READ_MODELS.md) describe data lifetime, optional-source failures and unmigrated views. Text, markup, script attributes and routes are preserved.

Generated `mu-…-style-…` classes replace former inline declarations. Their reserved-ID `:not()` selectors preserve the previous precedence against theme rules without overriding existing `!important` declarations. The reserved IDs must not be assigned to actual elements.

Dynamic widths, guild pixel colors, item colors and equipment image URLs remain HTML data attributes. `js/style-data.js` validates them and assigns CSS custom properties. The layout rules remain in the template CSS. It also observes inserted tooltip markup and updated data attributes. JavaScript must be enabled for these dynamic values; third-party widgets may still apply their own runtime styles.

Old admin plugin CSS URLs are redirected by `admincp/.htaccess` and `admincp/styles.php` to the selected template. `css/admin/assets.json` restricts redirects to known stylesheet paths. Admin images and fonts remain in their original asset folders, with CSS references adjusted accordingly.

Use `php dev/run.php --offline --node` for the reviewed synthetic baseline, following [testing guidance](development/TESTING.md). `php dev/tests/public-site-http.php` separately checks actual default views with an owned loopback root, synthetic services and mocked scheduler. The default runner and older homepage/login/stylesheet HTTP suites request the installed website and need separate isolation; `home-http.php` still assumes retired default ranking widgets. Browser fixtures are `dev/tests/style-data.html`, `dev/tests/preferences.html` and `dev/tests/home-rankings.html`; open them locally as files because Apache blocks `dev/`. The preferences fixture uses isolated storage keys and removes them after its checks. The storefront fixture generator `php dev/tests/commerce.php --browser-fixture` uses synthetic accounts and never submits payments or votes; remove its `runtime-commerce.html` after use. Diagnostic scripts and fixtures remain under `dev/`.

Pre-migration sources and retired admin CSS are backed up outside the webroot in `C:\Users\gonza\.codex\backups\webengine-css-20261002`.
