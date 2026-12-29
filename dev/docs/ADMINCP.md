# AdminCP configuration and security

## Language editor

**Backend → Language editor** now edits the shared website catalogs with language cards, search, section/fallback/edited filters and English source comparisons. Owners can save or restore translations; other staff can browse. English, Spanish, Russian, Simplified Chinese, Japanese, Vietnamese, Portuguese and Hindi are bundled. Country-based visitor defaults, remembered manual choices and English fallback are described in [language editing and detection](LANGUAGES.md).

## Public content

**Modules → Module settings → Public content**, in the Website category, replaces the former section embedded in Website Settings. Owners edit homepage system order/news count, footer links, promotional text and server information in one form. Native position selectors and Move up/down controls determine the saved homepage order; disabled modules stay hidden. Existing saved values are preserved. See [configuration and verification](PUBLIC-CONTENT-2026-10-15.md).

## Commerce Core

Setup separates database mapping compatibility from installation and activation. Preview detection fills an unsaved candidate; auto-configuration saves a disabled draft and can explicitly apply the isolated Core migrations. The status overview uses persisted settings, so previewing another profile cannot change the displayed activation state. Native mappings, serial contracts and advanced JSON remain available in expandable sections.

Detection checks catalog access and native mappings, not database write permissions or configuration-directory access. Auto-configuration errors now identify the failed migration, detection or draft-save stage. Review the migration status before retrying: an earlier migration stage may already have committed. See the Commerce Core guide for verification boundaries.

**Modules → Module settings → Commerce Core**, in the Commerce category, provides owner-only management for the universal MSSQL Commerce Core. Owners configure adapter presets (`kayito97k`, `muemu`, `mudevs`, `spkmobile`, `custom`), run `sys.columns` schema diagnostics, manage versioned item catalogs (`Item.txt` / XML imports), configure currency limits and Chaos Machine recipes, and audit delivery outbox retries and refunds. See [Commerce Core architecture and integration](COMMERCE-CORE-2026-10-15.md).

## VIP Store products and saving

VIP Store ? Products has controls to add VIP products and currency packs, mark products for removal, and undo removal before saving. Existing codes remain fixed; historical purchases retain their saved benefits. Inactive products can remain incomplete or reference missing currencies; enabling them requires valid fields and an account currency. VIP offers use levels 1?3, with one enabled product per level.

Saving updates the shared configuration cache so the response shows the saved values immediately. Fresh packages and missing provider flags default to disabled, including test payments; existing explicit installed settings are preserved. Serialized catalog/provider rows prevent large forms from losing values to PHP input limits. See [behavior and verification](VIPSHOP-ADMIN-FIXES-2026-10-13.md).

## Gift codes and character marketplace

Open **Modules → Module settings** and select the **Gift Codes** or **Lottery** card in Community. These modules have no separate navbar links. Owners and administrators retain access; the directory filters other modules and related links by permission, and each selected controller is checked again before loading. Embedded forms, history links and redirects stay within Module settings; old direct URLs remain compatible.

**Gift Codes** manages generated/custom codes, currency/Zen/VIP rewards, usage limits, UTC dates, activation and redemption histories. Public redemption appears in My Account and returns there after submitting. **Lottery** manages draw eligibility, prizes, participants, winners and claims; see [Lottery](LOTTERY.md).

**Character Services → Character Market** precedes **Available classes** and uses the same expand/collapse controls. Its independent save configures an account currency, availability, minimum level/resets/price and commission. The unified player marketplace supports IGCN and MUDevs S21, preserves native bigint indexes and discovers the server's actual account slots. [Feature details and the unexecuted migration](architecture/GIFTS_AND_CHARACTER_MARKET.md) describe installation, old listing review and verification limits.

## Shared VIP configuration

Owners can configure membership storage under **Backend → VIP**. Select the game or account database, an existing table (including a custom schema), the owner column, integer VIP level column, and date/time expiration column. Owners can identify accounts by account name or numeric account ID. Saving validates the selected database columns and rejects stale forms.

The mapping is stored atomically in `includes/config/vip.json`. Until it is first saved, the existing VIP Store mapping remains the default. Changing a mapping does not migrate memberships. Separate membership tables must allow insertion using the owner, level and expiration columns; additional required columns need database defaults.

VIP Store delivery/refunds, Community Rewards, legacy vote rewards, player VIP additions/edits/removals, account status and the AdminCP overview use this mapping. Store renewals and upgrade conversion retain their existing behavior. Player changes still require an offline account and reject stale records. Removal sets the level to zero and expiration to a safe past date. Product prices, benefits and reward costs remain in their respective module settings.

Run `C:\xampp\php\php.exe dev/tests/vip-configuration-sql.php` for cross-database mapping and transaction checks. It creates and removes disposable SQL databases and a temporary configuration directory; it never modifies production accounts or saves the production VIP mapping.

AdminCP continues to use existing MU accounts and configuration files. These changes require no database migration or replacement of payment providers. Development checks live under `dev/` and are blocked over HTTP.

## Compact layout

Visible horizontal navigation replaces the sidebar. Configuration pages use the full available width with smaller controls, tighter tables and compact cards. On narrow screens, navigation scrolls horizontally.

Descriptions are hidden by default. **Show help** reveals them without hiding warnings or changing form values. **Find a setting** filters configuration controls; large selection lists also have an option search.

## Administrative access

**Support Tickets** now presents the same Team Inbox layout used in UserCP: status filters and counts, a compact ticket list, threaded messages, a reply form, ticket details and close/reopen/delete controls. AdminCP uses the existing `legacy.support` service for ticket data and actions. Moderators can manage conversations; administrators and owners can also open the separate support configuration panel. Ticket actions retain POST/CSRF checks, and deletion requires confirmation. AdminCP loads the shared UserCP inbox stylesheet with a local color adapter. Native links and forms remain usable without JavaScript.

A fresh website password login authorizes AdminCP for one hour. Older persistent sessions must confirm the account password in AdminCP. Expiration locks administration while keeping the player's website account signed in. **Lock AdminCP** immediately ends administrative authorization. Administrative APIs require the same recent confirmation. Failed confirmation attempts are limited by account and IP using private server storage.

| Level | Role | Access |
| --- | --- | --- |
| 1–49 | Moderator | News, support tickets, account/character searches and read-only account details |
| 50–99 | Administrator | Moderator tools plus character/account actions, credits management, events, rankings, Community Rewards and social sharing |
| 100 | Owner | All configuration, database/payment credentials, plugins, scheduling, navigation and backend APIs |

Existing numeric levels are preserved. Without level 100, the highest valid configured level retains owner access until an owner is explicitly configured. The access editor prevents removing or demoting the current owner and leaving the installation without an owner. Unknown extension pages require owner access. Permissions apply to direct URLs as well as navigation; missing module links are hidden.

Pages use private no-store responses, frame denial, a nonce-based script policy, same-origin form destinations and direct-controller restrictions. A central gate verifies every POST security token, rejects cross-origin submissions when browser origin metadata is present, restricts request methods and caps submissions at 2 MB. Mutation handlers also validate POST/CSRF. Destructive operations require confirmation. Audit logs identify submission attempts and authorization changes without recording form bodies, credentials or CSRF tokens.

News preserves standard article formatting while excluding scripts, forms, frames, event handlers and unsafe URL schemes. Public rendering also cleans old cached article bodies and escapes default/translated titles without rewriting stored posts. Plugin imports accept bounded XML without DTDs or external entities and reference only existing PHP files contained inside the deployed plugin directory.

## Configuration controls

- **Website:** installed templates, languages and game profiles have selectors; numbers, hostnames, colors and URLs are validated.
- **Appearance & language → Default color scheme:** replaces the old standalone accent picker with the same nine schemes available in the public selector. Choices come from `templates/default/css/palettes.json`. The saved `template_color_scheme` defaults to blue, renders before JavaScript, and applies when a visitor has no valid saved color. A visitor's selected scheme retains priority. The legacy `color_template` hex setting remains available to custom templates but is no longer the default template's scheme control.
- **Navigation/account menus:** select an installed page, translated label and icon; custom internal paths and HTTP/HTTPS links remain available. Extension metadata and stable identifiers are preserved.
- **Connections:** select an accessible database or specify a custom database for a new deployment. Connections are checked before saving. Environment-managed credentials take precedence.
- **Characters:** open a service's section and select currencies, destination maps and base classes by name.
- **VIP Store/Community Rewards:** edit descriptions/perks, select configured account currencies for coin packages/rewards and manage providers; admin-only Test checkout remains available. Paid callbacks and administrative deliveries use the same destination. See [store and reward currency setup](COMMERCE-CURRENCIES.md).
- **Discord:** owners configure the application credentials, select this website's callback or a production URL, and set the one-time reward (default 50 vote points). The link is unique, permanent and public on character profiles. See [application setup and database deployment](DISCORD-LINKING.md).
- **Credits/Currencies:** database tables/columns are discovered through read-only metadata. Advanced custom identifiers remain available and validated. Store/reward selectors use these mappings and their offline flags. Community Rewards also selects a shared currency for voting, sharing, Discord awards and reward costs. The existing Community Points ledger is represented by a currency configuration without moving earned balances.
- **Rankings:** select supported types, columns and filter/sort choices; saved custom definitions remain available. **Add New Ranking → Ranking Type** also offers BloodCastle, DevilSquare, ChaosCastle, Illusion Temple, Duel, Battle Royale, PvP Championship, Guild vs Guild and Team vs Team. Each supplies its query, columns and sorting; set the title, URL key, result limit and refresh interval before saving. Selecting a preset does not create a ranking until the form is saved.
- **Events:** select time zone, category, artwork and icon; add each start time using a time control.
- **Automatic Tasks:** existing enabled tasks refresh on website visits. Set repeat intervals with selectors, pause/enable tasks, view their last completion and run them manually. Expired caches refresh when read; maintenance runs after page processing. No external cron calls are required. During idle periods, execution waits for the next visit. The shared Rankings task (`rankings.php`) checks all active rankings using their individual snapshot lifetimes. The owner can register it from Rankings Manager with a one-minute polling interval, see its status and force a refresh there. Run now rebuilds all active snapshots, even when paused; ordinary reads respect pause and retry backoff. A due online-character dependency runs before Rankings takes the shared task lock. Existing task settings are preserved when setup is repeated.
- **Backend/API:** select status, request size and connection reuse; configure request limits and trusted proxy addresses without editing JSON.
- **Support:** administrators edit bounded limits and categories; moderators retain ticket handling.

Large option lists include a search filter. Pages offer **Find a setting** and warn about unsaved edits. Saved custom choices are preserved. Credential fields are blank: leaving them blank keeps the saved value, replacements update it, and clearing requires an explicit control where offered. Credentials and external URLs still require actual values because they cannot be inferred.

AdminCP CSS lives in `admincp/css/components/`, independently of the selected website template. Shared behavior lives in `admincp/js/configuration.js` and `configuration-commerce.js`; Player manager adds `player-manager.js`. Shared controls/validators live in `admincp/inc/configuration.php`, `actions.php` and `module-config.php`.

VIP tiers use wide package editors: perks occupy most of each card's width, and description/perks fields stack on narrow screens. Save behavior and the shared presentation in VIP Store/Community Rewards are unchanged.

The task runner lives in `includes/backend/src/Tasks/Scheduler.php` and uses the existing `ZendaWeb_CRON` rows without a schema migration. Private schedule snapshots are reused for thirty seconds and across cache readers within each request; the task database connection opens only when a schedule reload or task execution actually needs it. Warm idle checks therefore open no scheduler database connection. Nonblocking locks serialize website, manual and optional legacy CLI/API execution. Failed attempts retry after a short cooldown while existing caches remain readable. Keep `includes/cache` writable. The old cron entry points remain compatible, but are optional. Filename comparisons also support installations storing task filenames in SQL Server's legacy `TEXT` type.

## Verification

### Unified player manager

Open **Player manager** for Accounts, Characters, By IP, Online, Bans, Ban account, IP blocks, Balances and Character services. The former menu entries and existing account-information/character-edit URLs open this single workspace. A selected player has just two editor tabs: **Account** and **Character**. Each shows all its settings as compact modules with independent Save buttons. Jump links locate sections, the character picker switches the selected character, and the account roster opens complete character editors. **Find another player** expands the search without taking space from the editor. Tabs, jump links, searches and save forms work when JavaScript is disabled.

Account and character searches use GET links, accept 1–10 letters, numbers or underscores, and match partial names with literal underscores. Searches run on the correct game/account connection, show at most 50 records per page, and retain their filter while opening or editing a player. IP lookup accepts a complete IPv4 or IPv6 address. Connection, IP and server information are loaded together, without a separate account-ID query per result. Empty searches browse accounts, characters, online accounts or ban history.

The **Account** tab edits email, display name, recovery serial, password, access status, VIP rank/expiration, native coins and account-owned website currencies. The **Character** tab edits name, race/class/evolution, level, experience, resets, grand resets, Zen, stat points, stats, master progression, map/coordinates, PK/GM status and character-owned currencies. Fields are discovered from the installed schema; unsupported fields are omitted. Missing native coin/master rows can be initialized when their tables exist. Account usernames remain stable identifiers. Old section URLs open the corresponding complete editor.

Edited modules show **Unsaved changes**. Saving a module returns to that section and shows **Saved**. Saving while other modules have edits, searching again or switching characters asks before discarding those edits. Canceling keeps the current values. The existing leave-page warning also applies to editor tab links.

Each save validates permissions, CSRF, confirmation, the actual character owner, numeric column limits and a snapshot of the current section. Edits require a confirmed offline account and no offline attack/store activity. Changes run in one game-connection transaction, including qualified account-database updates when a separate account database is configured. Renaming updates account slots, guild/master records, configured references and cascading foreign keys. A foreign key without update cascading blocks renaming until its schema is migrated. Changing race requires unequipping items and explicit confirmation to clear incompatible skills, quests and master progression; stats and levels stay available in modules on the Character tab.

Account access edits replace scheduled temporary bans; use **Ban account** for timed suspensions. Ban/unban actions verify offline status and update account access, history and scheduled expiry transactionally. Permanent bans clear stale timers; expiry rechecks the current locked timer and preserves history. IP block changes refresh the website's block cache. If cache refresh fails after the database commit, the page reports that the change was saved so it is not accidentally repeated.

**Balances** includes final balance editors, configured-currency add/subtract controls and the latest 50 transaction logs. Adjustments lock the current balance, prevent overdrafts and numeric overflow, and save the currency transaction log in the same database transaction. Username, user ID, email and character identifiers are supported; names may contain underscores. Currency settings determine whether an adjustment requires a confirmed offline account. The page reads fresh balances after an adjustment. **Character services** retains the eight service configuration sections. Moderator roles see searches and read-only player details; administrator-only tools and write actions retain their original permission checks inside the unified route.

The Account and Character editors obtain website-currency definitions, owner resolution, column limits and current amounts from the backend's shared `Commerce\CreditCurrencies` service. A save locks the current definition and balance on the editor's existing connection and rejects a stale balance or changed destination. Missing wallet rows display zero without creating an editable record. The editor's existing offline, transaction and audit requirements remain enforced.

Saved game edits appear on reconnect. Public profile/ranking caches refresh on their configured schedule. The editor does not replace binary inventory or equipment blobs. Successful completion records the administrator, target account, section and character without passwords or form bodies.

`dev/tests/admin-players.php` covers transaction rollback, stale forms, field limits, permissions, ownership, CSRF, account/VIP/native/configured balances, safe renaming and complete two-tab rendering with synthetic connections. `dev/tests/admin-player-editor-ui.js` verifies module state and canceling saves/searches that would discard edits. The `admin-player-directory`, `admin-player-hub`, `admin-player-moderation`, `admin-player-balances` and `admin-player-currency` fixtures cover searches, legacy URLs, per-tool roles, protected actions, IP cache failure, currency controls and transaction rollback. `dev/tests/admin-players.php --browser-fixture` exports synthetic account/character HTML to a unique directory under `dev/artifacts`; remove that owned directory after visual checks. See [editor responsibilities and verification](architecture/ADMIN_PLAYER_MANAGER.md).

## Local fonts and icons

Both AdminCP theme stylesheets load Font Awesome Free 6.4.0 from `css/vendor/fontawesome`; Nunito Sans is bundled locally and imported once. The previous 5.0.9 bundle lacked newer icon names used by the administration pages. The Flot stylesheet's unused remote Google Fonts import was also blocked by the same-origin security policy and has been removed. Keep the policy unchanged and ship the CSS together with its matching webfonts. `dev/tests/admin-font-assets.js` checks stylesheet imports, local font dependencies and icon glyph coverage in the actual font files.

Run `C:\xampp\php\php.exe dev/run.php --offline --node` for the reviewed regressions and consult [verification boundaries](development/TESTING.md) before other checks. Targeted AdminCP fixtures use synthetic connections and temporary configuration; installed HTTP requests can trigger scheduled maintenance. These checks verify their isolated contracts and do not certify production database behavior.
