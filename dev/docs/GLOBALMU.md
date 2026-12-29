# GlobalMu merged template

`templates/GlobalMu/` combines the functional former Similar template with the supplied GlobalMu design reference. It includes the original module components, account navigation, shops/payment presentation, Player Item Market/warehouse, language and color selectors, event synchronization and the current Workshop views and MU-style item descriptions. The shell uses a compact brand bar, dark navigation with the selected accent, a configured hero and status panel, news, welcome/community panels, events and ordered system cards. All assets needed by the template are local.

The cinematic gaming pass adds original dark-knight/citadel hero artwork, a forged-metal realm HUD, illustrated system portals, a featured news story, larger encounter cards, restrained metallic navigation and a quieter codex-style footer. The hero is a local **1774 × 887 WebP (243,866 bytes)** at `img/globalmu/citadel-knight-v1.webp`, generated as original decorative concept art and encoded for the website. Copy remains live HTML from Public Content, with configured rates and the prepared online count. Six decorative CSS embers respect `prefers-reduced-motion`; the artwork, links, stats and navigation remain available without JavaScript.

The downloaded capture is preserved at `dev/private/references/globalmu-capture-20261016/`, outside the installed templates and Git's normal source selection. Only selected decorative images enter the runtime theme. Downloaded HTML, scripts, cookies, captured players/listings and copied third-party widgets are not runtime dependencies. The original `templates/similar/` directory is removed.

## Configuration and content

Choose **GlobalMu** under **Website Settings → Appearance & language → Installed template**. A saved `similar` or case-variant `globalmu` selection resolves to `GlobalMu` in `Config/Repository::legacy()` before template paths are built. Reads do not rewrite saved configuration; saving Website Settings persists the canonical selection. Other template selections, including `default`, are preserved.

The public Handler prepares `public.shell`, `public.ticker`, `public.content` and homepage-only `public.home-events` for GlobalMu. The template consumes the same prepared data as the default theme; it does not initialize database readers in its new views. Non-home modules render in the full-width shell without the retired missing-sidebar includes.

**Modules → Module settings → Public content** controls:

- Homepage article count, selected system cards and their exact order, titles and descriptions.
- Localized hero heading and description via the two **Homepage hero … (GlobalMu)** promotional areas. Without overrides, these use the configured server name and translated tagline.
- Community copy and footer copy/ordered links, preserving their existing availability checks.
- The existing information page's commands, maps, mix rates, progression descriptions and systems.

Website Settings supplies branding, season/experience/drop, capacity, Discord invitation and optional chat configuration. The online number comes from prepared shell data. Links, session handling, localization, CSRF, ownership, balances and gameplay services retain their existing behavior. Template selection and Public Content edits do not enable destination services or install gameplay recipes.

The shell/home base lives in `css/globalmu.css`, with the cinematic skin in `css/globalmu-gaming.css`, `inc/header.php` and `inc/modules/hero.php`. Existing module-specific CSS and JS stay in their original relative directories. Public stylesheet URLs retain modification timestamps. Paymentwall/Xsolla checkout and Lottery use the selected theme's assets. The Workshop carries the current partials, warehouse inputs/results and touch/keyboard inspection, with integration fixes: prepared recipe transformation/delivery details remain visible in item descriptions, inspecting a recipe item no longer triggers card navigation, and warehouse checkboxes remain visible/usable without JavaScript. Existing Default-theme edits are preserved.

The information route owns its complete base layout in `css/components/info.css`, including the hero, tabs/panel visibility, stats, cards, tables and responsive rules. The former Similar component only supplied mix/drop refinements and implicitly depended on information styles in Default's global stylesheet; GlobalMu's shell has no such dependency. The component now includes the canonical information layout before its existing mix/drop theme. Its hero artwork URL is relative to the component directory (`../../img/`), and the normal route loader supplies the selected-template URL and modification timestamp. No shared module markup, content settings or Default-theme CSS changes are needed.

## Unified CSS and color schemes

GlobalMu's public styles now share semantic `--gm-*` variables for neutral stone surfaces, readable text, borders, accents and primary buttons. Legacy blue/gold variable names are compatibility aliases to those roles. The 63 public stylesheet migrations replace competing literal colors across the shell, home and feature components. Vendor and AdminCP CSS remain unchanged. Game item descriptions/rarity and semantic success, error and warning/status rules retain their original colors. VIP package trims follow the scheme; names, levels and purchasing rules are unchanged. Decorative full-color artwork is retained.

The navbar offers **blue, red, purple, emerald, teal, gold, pink, silver and navy**. Blue now renders blue; gold is an explicit choice. The existing URL-scoped visitor preference wins over **Website Settings → Appearance & language → Default color scheme**. Without JavaScript or browser storage, the server-rendered default remains visible. Standalone Paymentwall and Xsolla documents load the same palette and preference scope through `inc/color-scheme.php`. Scheme-aware account artwork retains its hue filter. No installed configuration is changed by this CSS update.

`css/palettes.json` owns scheme hues; `css/palettes.css` now contains compact semantic variables instead of thousands of per-literal overrides. Rebuild with `php dev/tools/template-palettes.php GlobalMu`, which delegates to `dev/tools/globalmu-palettes.php`. Keep new presentation colors in semantic variables. The migration helper `dev/tools/globalmu-colors.py` requires Python/tinycss2: default mode reports remaining conversions; `--write` explicitly rewrites public CSS while excluding game/status scopes. It is not required at runtime.

Verification: the focused CSS audit checks parsed source, defined tokens, distinct palettes and semantic text/button contrast (minimum **5.43:1** for the tested pairs). Comparison with an owned pre-change snapshot verified unchanged non-color layout declarations and asset URLs, unchanged vendor/admin assets and **134** preserved game/status rules. Intentional layout refinements are checkout typography/note spacing and positioning the commerce history scroll wrapper so its hidden accessible heading cannot overflow the mobile page. **360** static browser cases covered ten pages, nine schemes and four widths (320/390/768/1440), with distinct accents and no page overflow. Actual navbar selection/reload preserved all nine choices and saved synthetic account names; standalone checkout inherited the choice, and blocked-storage/no-JavaScript previews retained the configured default. Palette generation is deterministic and migration is idempotent.

The **603** GlobalMu, **49** GlobalMu storefront, **127** Public Content, **113** AdminCP configuration, **92** Workshop view, **40** Workshop UI and **12** hub checks passed, together with changed-file PHP 7.4 syntax and the **37 PHP + 12 JavaScript / 14 release-check** offline baseline. Checks use synthetic data and copied static assets only; no installed CMS/SQL/provider requests, release generation or publication were exercised.

```powershell
python dev/tests/globalmu-colors.py
& C:\xampp\php\php.exe dev/tests/commerce.php --globalmu
```

The GlobalMu fixture also supports inert `--preview login|downloads|xsolla|paymentwall` output. `commerce.php --preview store|vote|checkout --globalmu` prints actual GlobalMu partials with synthetic data. Workshop's GlobalMu preview includes the semantic palette. Serve generated HTML and copied assets from an owned temporary static directory, as described below.

## Form controls and store readability

Authentication now owns its submit styling in `auth-gaming.css`; `preferences.css` only styles saved-account controls. Auth and commerce buttons use the same quieter solid accent, restrained shadows and stationary hover states. Disabled submits keep their disabled appearance on hover. Auth labels and helper text are larger, and the shared body font replaces the isolated Arial input font. Mobile auth/saved-account inputs and package selects use 16px text; saved-account buttons have 44px targets and package selects are 46px tall. Wallet expiry text no longer shrinks to 7px, supporting commerce labels are larger, and monetary values use tabular digits.

Shared text-field rules exclude native checkbox/radio/hidden/button/range inputs with low-specificity `:where()` guards. The auth wrapper owns its focus border, with the shared accessibility rule excluding its inner input to avoid a clipped duplicate outline. Product and gateway keyboard focus remains visible. Reduced-motion settings also cover the account-switch link. No markup, translations, authentication, pricing, purchase or delivery behavior changed.

Verification: **135** synthetic browser page/width/scheme combinations passed (login, store and information; five widths from 320 to 1440px; all nine schemes). Checks also covered saved accounts, single auth focus outline, password Tab order, enabled package-select focus, native gateway keyboard selection, live local order previews, disabled hover states, long brand text and reduced motion. The CSS/token/contrast audit, **603** GlobalMu checks, **49** storefront checks and **37 PHP + 12 JavaScript / 14 release-check** offline baseline passed. Review used an isolated in-memory HTML/asset snapshot on loopback, without serving PHP or requesting the installed CMS, APIs, SQL or payment providers; no preview files were needed.

## Verification

Run from the private website source:

```powershell
& C:\xampp\php\php.exe dev/tests/globalmu-template.php
& C:\xampp\php\php.exe dev/tests/public-content.php
& C:\xampp\php\php.exe dev/tests/admin-config-ux.php
& C:\xampp\php\php.exe dev/tests/workshop-page.php --globalmu
node dev/tests/workshop-ui.js --globalmu
node dev/tests/globalmu-hub.js
```

`globalmu-template.php` renders the actual Handler and GlobalMu shell with an owned temporary configuration and recording read services. It checks retired-name resolution without writes, prepared services, article counts, ordered cards, escaped hero/footer text, configured rates/counters, three locales, empty states, the actual information module, account shell dispatch, required module assets and unique IDs. Its `--preview home|empty|member|festival|page|account [en|es|pt]` modes print synthetic HTML with a CSP blocking API requests and submissions. `member` shows the signed-in home; `festival` has eight synthetic encounters, one running, to verify the existing event pager. The account module body is a fixture; it does not open an account or execute account actions. `public-content.php` additionally saves the actual AdminCP form and renders GlobalMu from its resulting settings, including hero fields and hidden system cards.

Serve captured previews only from an owned temporary static directory containing CSS/JS/images/fonts and generated HTML. Never serve the installed CMS for this review. The focused fixtures do not use installed configuration, SQL, real accounts, provider transports or scheduler work. `workspace.ps1 check` runs the existing offline baseline separately. No schema migration, live activation, release build or publication is part of this merge.

Merge verification: **271** GlobalMu controller/view/checkout checks, **127** Public Content actual-form checks, **113** AdminCP configuration checks, **92** GlobalMu Workshop page checks, **40** GlobalMu Workshop JavaScript checks and **416** focused CommerceCore adapter/recipe/Workshop checks passed. The offline baseline passed **36 PHP + 12 JavaScript** suites and **14** release/version checks. PHP 7.4 syntax was checked across the merged PHP views and modified source/fixtures; changed JavaScript syntax passed.

Static browser review covered home/empty/information/account shells and English/Spanish/Portuguese homepages at **320 / 390 / 768 / 1366** pixels, with no page overflow, duplicate IDs or broken images in those checks. Mobile menu/language Escape behavior and color persistence passed. Recipe/warehouse/result descriptions fit **390 / 768 / 1366** pixel widths; recipe inspection stays on the recipe book and displays transformations. The no-JavaScript inspector exposes full stats, and a native warehouse checkbox serializes exactly one selected slot. The preview server and owned temporary files are removed afterward.

The separate Default Workshop page/UI runs currently fail on its hidden transformation details and recipe-inspection navigation. Its production files were not modified by this merge; the corrected GlobalMu runs above pass. This merge is not a claim that every unrelated theme or full CommerceCore aggregate passes.

Cinematic follow-up verification: **277** GlobalMu controller/view/checkout checks and **127** Public Content actual-form checks passed, along with changed-view PHP 7.4 syntax and the **36 PHP + 12 JavaScript / 14 release-check** offline baseline. Static browser review passed **30** page/locale/width combinations at **320 / 390 / 768 / 1024 / 1366** pixels without page overflow or duplicate IDs. All nine palettes, mobile menu/Escape, reduced-motion embers, long configured headings/card copy and no-JavaScript navigation/realm values passed. Original image delivery was verified locally; no installed configuration, real accounts, SQL, provider calls or publication was used.

Information component fix verification: **283** GlobalMu controller/view/asset checks passed, including one versioned information stylesheet from the selected template under a subfolder URL. Static browser checks passed **90** cases (six tabs, three locales, five widths from 320 to 1366 pixels), with exactly one visible panel, loaded component rules and no page overflow or JavaScript exceptions. Mobile pointer clicks switched mixes/commands/overview correctly. The component-relative hero artwork loaded. The fixture PHP syntax and **37 PHP + 12 JavaScript / 14 release-check** offline baseline passed. Browser checks used generated static fixture HTML and copied assets only; no installed CMS requests were made.

## Information page readability follow-up

The information route now loads `css/globalmu-info.css` after the cinematic shell, through the existing selected-template/versioned stylesheet loader. The guide uses neutral stone panels, the shell's palette accents, a larger illustrated header and readable statistics, descriptions and tables. Mobile statistics use two columns; tabs retain all six destinations with larger targets and wrapping labels. The redundant title above the hero is hidden in browsers supporting `:has()`; older browsers retain that label. Long configured season names wrap inside their cards. Reduced-motion preferences suppress the panel entrance animation. The shared information module, its configured values, translations, links and tab behavior are unchanged, and the extra stylesheet stays off the homepage and other routes.

Verification: **601** GlobalMu controller/view checks, **127** Public Content checks, changed-loader PHP 7.4 syntax and the **37 PHP + 12 JavaScript / 14 release-check** offline baseline passed. Static browser review passed **90** tab/locale/width combinations (six tabs, English/Spanish/Portuguese, 320/390/768/1024/1440 pixels) without page overflow, visible-content spills or JavaScript exceptions. All nine palettes, keyboard Enter, reduced motion, long configured text, 200% content zoom and the no-JavaScript overview/actions were checked. Previews contained generated synthetic HTML and copied assets only; no installed CMS, SQL, player accounts, configuration writes or publication was exercised.

## Community hub follow-up

The homepage now connects its sections with a sticky, keyboard-accessible realm dock. Its anchors and current-section marker follow the actual rendered news, events, ordered system cards and community section. Hidden cards or an absent configured Discord invitation do not leave dead destinations. The starter panel offers account creation (or the signed-in account), the client and server information in three clear steps. The single prepared online counter stays in the realm HUD. News remains chronological with the configured article count, and sparse/empty schedules receive layouts that do not fabricate activity.

The events panel retains the existing schedule, running state, countdowns and pagination, adds a display clock using the configured event timezone and server-rendered epoch, and adapts from one wide encounter to a three-column schedule. The clock stops its timer in hidden tabs and catches up on return. Unsupported timezone formatting leaves the rendered fallback visible. No new API calls, storage writes, game actions or third-party widgets are introduced by the hub script.

The large community banner uses the existing Public Content heading, description and action, and the configured Discord invitation. Its extra guild/ranking destinations come only from the administrator-selected cards. English, Spanish and Portuguese interface copy lives in the normal `public` language group `globalmu-hub`, with existing locale fallback and phrase overrides. The homepage-only `css/globalmu-hub.css` and `js/globalmu-hub.js` load after the shell skin; information, account, Workshop and market components keep their own assets. A narrow-navigation constraint also keeps long account labels inside the 320-pixel shell.

Design research informed the organization, without copying site assets: [Guild Wars 2's community hub](https://www.guildwars2.com/en/Community/) puts community, events, guides and support within reach; [Path of Exile's homepage](https://www.pathofexile.com/) groups dated news with account/game/community destinations. A [Guild Wars 2 community news project](https://www.reddit.com/r/Guildwars2/comments/1cebsoo/introducing_gw2news_a_nononsense_chronological/) explicitly combines chronological updates with upcoming events. GlobalMu applies those organizational ideas to its own prepared data and fantasy identity.

### Original fellowship artwork

The new `templates/GlobalMu/img/globalmu/citadel-fellowship-v1.webp` is **1774 × 887, 201,926 bytes**, generated with the built-in imagegen tool and encoded to WebP with PHP GD. It is decorative, loaded lazily, and composed for readable HTML copy at desktop and mobile widths. The original generated PNG remains in the generation library. Final prompt:

> Use case: stylized-concept. Asset type: original background illustration for a dark fantasy MMORPG community website banner. Scene: an ancient mountain citadel guild hall terrace at dusk; a small fellowship of three armored fantasy adventurers seen from behind, gathered at a stone balustrade on the RIGHT HALF, long crimson and antique-gold guild banners, a tall pennant, a distant illuminated fortress, blue mist in a valley. Hand-painted premium game key art, realistic textured armor, restrained cinematic composition, charcoal navy and warm antique gold light. Wide landscape composition about 2:1. The LEFT HALF must be quiet dark atmosphere and subtle architecture, with negative space so HTML copy can sit over it. Strong atmospheric depth and art direction, looks like a real gaming community destination, no giant close-up faces. NO text, letters, logos, watermark, UI, interface, typography. Original fantasy world, no identifiable franchise characters.

### Hub verification

**601** GlobalMu controller/view checks, **12** clock/navigation JavaScript checks, **127** Public Content checks, **113** AdminCP configuration checks, **92** Workshop view checks and **40** Workshop JavaScript checks passed. The offline baseline passed **37 PHP + 12 JavaScript suites and 14 release checks**. Changed PHP files passed PHP 7.4 syntax. The Server Mode draft fixture's cleanup list was extended for its newly created profile lock file; no Server Mode product code was changed for this follow-up.

Static browser review passed **56** page/locale/width combinations across 320/390/540/768/1024/1440/1920 pixels, with no page overflow, duplicate IDs or dead dock links. Additional checks covered all nine palettes, reduced motion, keyboard Enter/current-section state, long administrator copy, an eight-event running/paginated schedule, single-event layout, and JavaScript-disabled rendering at four widths. Decorative images decoded successfully. Previews use synthetic data, copied static assets and a CSP denying API/form activity. No installed CMS, SQL, real accounts or provider requests were used.
