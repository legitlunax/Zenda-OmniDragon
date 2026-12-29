# Module map and source inventory

Separate 2026-10-10 addition: [Lottery](../LOTTERY.md) uses `account.lottery`, `includes/backend/src/Lottery/`, `modules/usercp/lottery.php`, the MyAccount controller/partial, `admincp/modules/lottery.php`, and `includes/cron/lottery.php`. It adds four lottery/history tables; currency/VIP delivery remains on existing backend services.

Discovery date: 2026-10-09; source inventory updated through Phase 5A1 database diagnostics and offline failure characterization, following the Account/public-read extractions and Phase 4C1 offline character preparation. A module below is a feature/responsibility group, not an assertion that all code already implements a formal domain boundary. File presence does not establish deployment activation. Current data movement is documented in [DATA_FLOW](DATA_FLOW.md).

## Feature ownership

| Feature | Entry / presentation | Business and persistence owner | Existing seam / extraction concern |
| --- | --- | --- | --- |
| Public shell/home | `index.php`, `templates/*/index.php`, `inc/modules/home.php`, shell/ticker/news partials | Handler prepares public.shell for default/backup; public.ticker and public.home-events prepare default views using legacy readers | Migrated views consume arrays; backup home, SEO/news and other template preparation remain; preserve DOM and asset order |
| Registration | `modules/register.php` → compatible Account facade | Workflows, WorkflowRepository/LegacyWorkflowRepository, WorkflowMailer/LegacyWorkflowMailer; existing common/PasswordCodec and reCAPTCHA | Phase 4B isolates coordination/direct workflow SQL/mail; facade retains success, login and redirect behavior, controller unchanged |
| Login/logout | `modules/login.php`, `logout.php`; template preferences script | login, common, PasswordCodec, Session/CSRF/admin elevation | Existing credential format, session namespace, failed attempts and remembered-name behavior are contracts |
| Recovery/verification | `forgotpassword.php`, `verifyemail.php`, account email/password modules → Account facade | Workflows and focused repository/mail adapters around the same account owner/codec | Nine operations extracted with existing token/expiry/mail policies; common/login/Email and five controllers unchanged |
| My Account | `usercp/myaccount.php`, account helpers/dashboard partials | account.dashboard, account/credit/history read interfaces and compatibility adapters, lazy shop | Phase 2 pilot: SQL history repository and explicit read seams, unchanged controller/view and failure semantics |
| Unified character services | `usercp/character.php`, picker and character-services partial, `characterpanel.js` | `legacy.character_panel`, CharacterPanel, game/season adapters | Raw PDO transaction, replay/offline/ownership policy and separate wallet SQL |
| Legacy character services | `characters`, `addstats`, `reset`, `resetstats`, `clearpk`, `clearskilltree`, `unstick`, `buyzen`, `renamecharacter` modules | Character, CreditSystem, global module XML and game SQL | Overlapping implementations require behavior comparison before consolidation |
| Character marketplace/older extensions | `marketpj`, `venderpj`, `sellchar`, `buychar`, `giftcode`, `dies`, `gmission` modules | Character market/Character/CreditSystem/common and controller SQL | Retained source; activation/profile capabilities unverified; high-risk sequential writes need characterization |
| Currency configuration/admin balances | `admincp/modules/creditsconfigs.php`, `creditsmanager.php`, player balance workspace | CreditSystem, CreditCurrencies, PlayerCurrencyAdjustment, configured credit mappings | `credit:<id>` is authoritative; old currency names are physical-mapping compatibility aliases |
| VIP and real-money store | `usercp/vipshop.php`, commerce partials/scripts, admin VIP store workspace | `payments.shop` / VIPShop in `includes/payments/Shop.php`, VIP config/perks, order and gateway services | Preserve saved order amount/destination, paid/delivered state and fulfillment transaction |
| Gateways/callbacks | `api/payments/*`, `api/vipshop/*`, dedicated Tebex path | Endpoint/Runtime plus PayPal, Mercado Pago, Tebex, Paymentwall, Xsolla implementations | Provider-specific signatures/lookups/status/body/retry/refund rules, no live verification performed |
| Community rewards | `usercp/voteshop.php`, commerce vote/exchange partials, old `vote.php`, admin settings | VoteShop, Vote, shop VIP benefits, configured points/delivery currencies | Separate earning wallet, reward delivery wallet and payment currency; cooldown/history preservation |
| Social rewards | API module + community partial/script/admin config | social.campaigns, social.rewards, Campaigns/Rewards/Cooldown, CreditCurrencies | Claim eligibility, historical awards and per-platform cooldowns |
| Discord linking | API module + `api/discord/callback.php`, private callback and community/profile UI | discord.settings/client/links/flow, Links/LinkFlow, configured rewards | Session state, permanent uniqueness and one-time award transaction |
| Rankings | `rankings.php` alias, `newrankings.php`, ranking ticker/home panels/admin ranking editor | NewRankings retains SQL/cache/enrichment and prepares standard views for Rankings/Renderer | Standard ranking/guild center/menu/list markup extracted; Hall renderers/dashboard and constructor DDL remain legacy |
| Hall of Honor | Honor ranking render/ticker, admin honor settings | rankings.honor / HallOfHonor, verified purchase evidence and cache | Privacy/eligibility/tie order; no provider lookup run |
| Guild management/chat | `usercp/guilds.php`, guild home/chat/manage includes, picker and `guilds.js` | legacy.guilds / Guilds, native and WEBENGINE_GUILD extension persistence | Raw PDO, transaction locks, membership/master policy, partial navigation |
| Player/guild profiles | `modules/profile/player.php`, `guild.php` | weProfiles, ranking positions, controller Discord/guild queries | Controller SQL and rendering interleaved; private fields/ownership rules |
| Event calendar | `modules/events.php`, home cards, `event-calendar.js`, API EventsModule/admin schedule editor | calendar / EventCalendar; public.home-events prepares default homepage data with a fresh calendar per read | Timezone/active windows/copy preserved; backup home and old API event/invasion implementations retain their paths |
| Castle siege | Public/module/admin settings + `api/castlesiege.php` | CastleSiege, game mapping, cron cache | Preserve stage/schedule/owner semantics and old JSON contract |
| News/changelogs/content | Public modules/home-news; admin news content/translation/changelog editors | News, Cache, admin news helpers and configured files/tables | Safe publication/cache generation; mixed file storage and rendering |
| Support | `usercp/supporttickets.php`, support partial/script/admin tickets | legacy.support / SupportTickets | Ownership, staff masking, limits, ODBC reconnect workaround and POST/303 contract |
| Legal/downloads/help/contact/info | Public modules + admin content/configuration pages | LegalPages, Ayuda, Email, Items, global language/config helpers | Mostly presentation/configuration; preserve current copy and extension assumptions |
| Administration | `admincp/index.php`, Handler, admin modules and workspace includes | AdminPolicy/Elevation/Request, Admin domain services, Repository/legacy classes | Central authorization exists; form/persistence/view responsibilities still vary |
| Automatic tasks | Cache readers, CMS shutdown, optional `api/cron.php`, Admin task pages | Scheduler, Cron and trusted `includes/cron/*.php` task includes | Rendering can trigger writes; explicit test replacement needed |
| Shared infrastructure | backend bootstrap/autoload, functions, config/table mapping PHP | Kernel, Container, Events, Repository, ConnectionProvider/dB, security/logger | Existing foundations, not a greenfield application |

## Backend services and extension seams

The composition root registers `connections`, `identity`, `logger`, `rate_limiter`, `game`, `tasks`, `calendar`, `public.shell`, `public.ticker`, `public.home-events`, `payments.shop`, `account.dashboard`, `account.workflows`, `rankings.honor`, `legacy.support`, `legacy.character_panel`, `legacy.guilds`, `social.campaigns`, `social.rewards`, and `discord.settings/client/links/flow`. See [Kernel](../../includes/backend/src/Kernel.php).

Container instances are memoized after first resolution. Provider replacement is permitted only before an existing service is resolved. Legacy constructors can still obtain connections/configuration through globals, so a registered factory does not by itself make every dependency explicit. Phase 2 moved dashboard history SQL into SqlConnectionHistoryReadRepository and uses Dashboard::fromRepositories(); the character factory still reads global `$custom`.

`account.workflows` memoizes a connection-free WorkflowFactory. Each Account facade call supplies its existing Me_MuOnline owner/PasswordCodec and receives a fresh Workflows service/repository/mail adapter. Direct usage without `backend()` constructs the same factory through the autoloader. Inherited public URL/recovery-code hooks remain callbacks, and typed dependencies retain untyped legacy inputs. [ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) documents the nine-operation boundary; shared common SQL and Account country/server methods remain legacy.

Public read services are memoized, but their callable readers run when invoked. In particular, public.home-events constructs a fresh EventCalendar on each read to retain the former homepage instance/configuration lifetime; it does not reuse the memoized `calendar` service. Handler normalizes default/backup names for preparation guards and preserves the configured include path. Default home has no ranking carousels; backup home retains its distinct ranking/event preparation.

Built-in API modules are registered in [Kernel::modules](../../includes/backend/src/Kernel.php) and declare dependency on `system` except system itself. Trusted `providers/` and `extensions/` directories are hooks; no web upload/install API is implied by them.

## API and URL compatibility

| Surface | Contract / owner |
| --- | --- |
| Public clean URLs | Apache → `page/subpage/request` → Handler; path pairs become existing GET keys |
| `/newrankings/...` | Apache redirects to `/rankings/...`; rankings PHP delegates to NewRankings |
| `/myaccount/`, `/usercp/` | Existing aliases redirect to `/usercp/myaccount/` |
| `admincp/?module=...` | Policy-protected admin module dispatch; `accountservices&config=myaccount` remains the account settings route |
| `api/v1/health`, `session`, `me`, `openapi` | System module; health is liveness, not DB connectivity |
| `api/v1/status`, `me/characters` | Game module; characters are session scoped |
| `api/v1/events` | Events module; shared calendar service |
| `api/v1/me/social-shares` and `/claim` | SocialSharing module; session, write CSRF and cooldown behavior |
| `api/v1/me/discord-link` and `/start` | Discord module; session, consent/CSRF and permanent-link flow |
| `api/v1/admin/modules` and `/family` | System module; admin/elevation guard, read-only backend and family member inventory |
| `api/online.php` | Legacy `{online: n}` response via shared backend reads |
| `api/servertime.php`, `castlesiege.php`, `guildmark.php`, `version.php`; historical `events.php` / `invasiones.php` | Separate legacy JSON/image/runtime contracts; events/invasiones source is absent from the current inventory |
| `api/cron.php` | Optional key-protected scheduler compatibility endpoint; runs operational tasks |
| `api/payments/*`, `api/vipshop/*` | Shared dispatch/runtime and provider handlers; both public path families retained |
| `tebex/vipshop/webhook/` | Dedicated compatibility adapter |
| Historical `api/binance/*` | Endpoint source is absent from the current inventory; no deployment/integration claim |
| `robots.txt`, `sitemap.xml` | Apache → lightweight PHP utilities; do not load the full CMS shell |

Route contracts are grounded in [.htaccess](../../.htaccess), [Handler](../../includes/classes/class.handler.php), [API module source](../../includes/backend/src/Modules/), and [payment endpoint dispatcher](../../includes/backend/src/Payments/Endpoint.php). API method/access details remain in [API.md](../API.md); its old root URL example should not be copied as a deployment value.

## Mixed responsibilities and compatibility risks

| Source anchor | Static finding | Treatment |
| --- | --- | --- |
| `class.handler.php:70-149`, `includes/functions.php:264-285` | Module includes share globals, rewrite GET and switch `$mconfig`; catch renders exception messages | Preserve routing/config scope while introducing explicit controller inputs and safe diagnostic adapters |
| `templates/default/index.php:25-26` (Phase 1) | Shell count was read in template; Phase 4A supplies public.shell data to default/backup | Retain legacy reader/cast semantics; remaining backup home reads need a later slice |
| `templates/default/inc/ranking-ticker.php:13-18` (Phase 1) | Ranking/Honor construction was in view; Phase 4A supplies public.ticker data | Preserve independent fallback, cache/order, localized copy and DOM |
| `class.newrankings.php:9-38,95-111,314-612` (Phase 1) | Standard markup now uses Rankings/Renderer; constructor DDL, SQL/cache, Hall renderers/dashboard remain | Separate remaining setup/read/render responsibilities in reviewed slices |
| `class.account.php:30-106,108-438` (Phase 1) | Nine methods now delegate to Workflows; former private/direct workflow SQL and mail use focused adapters | Account preserves responses; common SQL, country/server methods, token and mail policies remain unchanged |
| `class.characterpanel.php:103-200,255-267` | Raw transaction command and independent configured-wallet SQL | Preserve one transaction owner; characterize against central wallet adapter |
| `modules/usercp/buyzen.php:70-90` | Credit debit then Zen update has no enclosing controller transaction; failed-update conditional has a trailing semicolon | Later focused atomicity review; no live operation executed |
| `modules/usercp/marketpj.php:82-83,143-154`, `venderpj.php:30-48,153-163` | Interpolated SQL/sequential game-wallet changes and rendering | Activation unknown; high-risk legacy migration requires explicit characterization |
| `modules/profile/player.php:45-47`, `guild.php:59-69` | SQL in rendering controllers | Introduce scoped read repository while retaining privacy/markup |
| `templates/default/index.php:99-100` | Secondary layout references absent `sidebar-i.php` / `sidebar-d.php` | Record missing include; branch reachability not verified, no Phase 1 fix |
| Login/register/character/event/profile helpers | Inline translations coexist with global language files | Preserve copy/fallbacks; avoid broad localization rewrite |
| `includes/functions.php:355-362`, `includes/webengine.php:182-189` | Cache producer and shutdown scheduler can write during page reads | Test in isolated bootstrap; do not visit live pages for discovery |

Line anchors refer to the inspected snapshot and will move during later refactoring. These findings are architectural migration inputs, not a generic bug-fix authorization.

## Complete source-location index

The index below inventories the current source files by responsibility. It excludes generated runtime directories, developer backups/artifacts/logs, caches, bundled library internals and game update archives. Nested guild files are internal controller/view includes, not automatically standalone routes. Configuration JSON/XML and language/email data are listed as families rather than copying deployment values. A filename inventory cannot prove that dynamic include/plugin paths or configured routes are enabled. Earlier mixed-responsibility line anchors identify the Phase 1 snapshot; consult current source after extraction.

### Public and account modules

50 files currently present; the earlier 53-file inventory also included `ayuda.php`, `changelogs.php` and `info.itemdrop.php`, which are absent and retained below as historical records.

| Directory | Files |
| --- | --- |
| `modules` | `ayuda.php` (historical, absent), [castlesiege.php](../../modules/castlesiege.php), `changelogs.php` (historical, absent), [contact.php](../../modules/contact.php), [downloads.php](../../modules/downloads.php), [events.php](../../modules/events.php), [forgotpassword.php](../../modules/forgotpassword.php), `info.itemdrop.php` (historical, absent), [info.php](../../modules/info.php), [login.php](../../modules/login.php), [logout.php](../../modules/logout.php), [myaccount.php](../../modules/myaccount.php), [newrankings.php](../../modules/newrankings.php), [news.php](../../modules/news.php), [privacy.php](../../modules/privacy.php), [rankings.php](../../modules/rankings.php), [refunds.php](../../modules/refunds.php), [register.php](../../modules/register.php), [rules.php](../../modules/rules.php), [tos.php](../../modules/tos.php), [usercp.php](../../modules/usercp.php), [verifyemail.php](../../modules/verifyemail.php) |
| `modules/language` | [switch.php](../../modules/language/switch.php) |
| `modules/profile` | [guild.php](../../modules/profile/guild.php), [player.php](../../modules/profile/player.php) |
| `modules/usercp` | [addstats.php](../../modules/usercp/addstats.php), [buychar.php](../../modules/usercp/buychar.php), [buyzen.php](../../modules/usercp/buyzen.php), [character.php](../../modules/usercp/character.php), [characters.php](../../modules/usercp/characters.php), [clearpk.php](../../modules/usercp/clearpk.php), [clearskilltree.php](../../modules/usercp/clearskilltree.php), [dies.php](../../modules/usercp/dies.php), [giftcode.php](../../modules/usercp/giftcode.php), [gmission.php](../../modules/usercp/gmission.php), [guilds.php](../../modules/usercp/guilds.php), [marketpj.php](../../modules/usercp/marketpj.php), [myaccount.php](../../modules/usercp/myaccount.php), [myemail.php](../../modules/usercp/myemail.php), [mypassword.php](../../modules/usercp/mypassword.php), [renamecharacter.php](../../modules/usercp/renamecharacter.php), [reset.php](../../modules/usercp/reset.php), [resetstats.php](../../modules/usercp/resetstats.php), [sellchar.php](../../modules/usercp/sellchar.php), [supporttickets.php](../../modules/usercp/supporttickets.php), [unstick.php](../../modules/usercp/unstick.php), [venderpj.php](../../modules/usercp/venderpj.php), [vipshop.php](../../modules/usercp/vipshop.php), [vote.php](../../modules/usercp/vote.php), [voteshop.php](../../modules/usercp/voteshop.php) |
| `modules/usercp/guilds` | [chat.php](../../modules/usercp/guilds/chat.php), [home.php](../../modules/usercp/guilds/home.php), [manage.php](../../modules/usercp/guilds/manage.php) |

### Administrative modules and settings

72 files.

| Directory | Files |
| --- | --- |
| `admincp/modules` | [accountinfo.php](../../admincp/modules/accountinfo.php), [accountservices.php](../../admincp/modules/accountservices.php), [accountsfromip.php](../../admincp/modules/accountsfromip.php), [addnews.php](../../admincp/modules/addnews.php), [addnewstranslation.php](../../admincp/modules/addnewstranslation.php), [admincp_access.php](../../admincp/modules/admincp_access.php), [backend.php](../../admincp/modules/backend.php), [banaccount.php](../../admincp/modules/banaccount.php), [blockedips.php](../../admincp/modules/blockedips.php), [cachemanager.php](../../admincp/modules/cachemanager.php), [character.php](../../admincp/modules/character.php), [connection_settings.php](../../admincp/modules/connection_settings.php), [creditsconfigs.php](../../admincp/modules/creditsconfigs.php), [creditsmanager.php](../../admincp/modules/creditsmanager.php), [cronmanager.php](../../admincp/modules/cronmanager.php), [discordlink.php](../../admincp/modules/discordlink.php), [editcharacter.php](../../admincp/modules/editcharacter.php), [editnews.php](../../admincp/modules/editnews.php), [editnewstranslation.php](../../admincp/modules/editnewstranslation.php), [emaildelivery.php](../../admincp/modules/emaildelivery.php), [events.php](../../admincp/modules/events.php), [gmmanager.php](../../admincp/modules/gmmanager.php), [gmsettings.php](../../admincp/modules/gmsettings.php), [grandreset.php](../../admincp/modules/grandreset.php), [guilds.php](../../admincp/modules/guilds.php), [home.php](../../admincp/modules/home.php), [managenews.php](../../admincp/modules/managenews.php), [marketchar.php](../../admincp/modules/marketchar.php), [modules_manager.php](../../admincp/modules/modules_manager.php), [navbar.php](../../admincp/modules/navbar.php), [newrankings_manager.php](../../admincp/modules/newrankings_manager.php), [newregistrations.php](../../admincp/modules/newregistrations.php), [newssettings.php](../../admincp/modules/newssettings.php), [onlineaccounts.php](../../admincp/modules/onlineaccounts.php), [phrases.php](../../admincp/modules/phrases.php), [players.php](../../admincp/modules/players.php), [plugin_install.php](../../admincp/modules/plugin_install.php), [plugins.php](../../admincp/modules/plugins.php), [rankings_manager.php](../../admincp/modules/rankings_manager.php), [searchaccount.php](../../admincp/modules/searchaccount.php), [searchban.php](../../admincp/modules/searchban.php), [searchcharacter.php](../../admincp/modules/searchcharacter.php), [socialshares.php](../../admincp/modules/socialshares.php), [supporttickets.php](../../admincp/modules/supporttickets.php), [topvotes.php](../../admincp/modules/topvotes.php), [usercp.php](../../admincp/modules/usercp.php), [vipconfigs.php](../../admincp/modules/vipconfigs.php), [vipshop.php](../../admincp/modules/vipshop.php), [voteshop.php](../../admincp/modules/voteshop.php), [website_settings.php](../../admincp/modules/website_settings.php) |
| `admincp/modules/mconfig` | [addstats.php](../../admincp/modules/mconfig/addstats.php), [buyzen.php](../../admincp/modules/mconfig/buyzen.php), [castlesiege.php](../../admincp/modules/mconfig/castlesiege.php), [clearpk.php](../../admincp/modules/mconfig/clearpk.php), [clearskilltree.php](../../admincp/modules/mconfig/clearskilltree.php), [contact.php](../../admincp/modules/mconfig/contact.php), [downloads.php](../../admincp/modules/mconfig/downloads.php), [email.php](../../admincp/modules/mconfig/email.php), [forgotpassword.php](../../admincp/modules/mconfig/forgotpassword.php), [login.php](../../admincp/modules/mconfig/login.php), [myaccount.php](../../admincp/modules/mconfig/myaccount.php), [myemail.php](../../admincp/modules/mconfig/myemail.php), [mypassword.php](../../admincp/modules/mconfig/mypassword.php), [newrankings.php](../../admincp/modules/mconfig/newrankings.php), [news.php](../../admincp/modules/mconfig/news.php), [profiles.php](../../admincp/modules/mconfig/profiles.php), [rankings.php](../../admincp/modules/mconfig/rankings.php), [register.php](../../admincp/modules/mconfig/register.php), [reset.php](../../admincp/modules/mconfig/reset.php), [resetstats.php](../../admincp/modules/mconfig/resetstats.php), [unstick.php](../../admincp/modules/mconfig/unstick.php), [vote.php](../../admincp/modules/mconfig/vote.php) |

### Administrative shared includes

23 files.

| Directory | Files |
| --- | --- |
| `admincp/inc` | [account-services-workspace.php](../../admincp/inc/account-services-workspace.php), [actions.php](../../admincp/inc/actions.php), [check.php](../../admincp/inc/check.php), [configuration.php](../../admincp/inc/configuration.php), [functions.php](../../admincp/inc/functions.php), [module-config.php](../../admincp/inc/module-config.php), [module-workspace.php](../../admincp/inc/module-workspace.php), [navigation.php](../../admincp/inc/navigation.php), [news-ui.php](../../admincp/inc/news-ui.php), [omnidragon-editor-balances.php](../../admincp/inc/omnidragon-editor-balances.php), [omnidragon-editor-controller.php](../../admincp/inc/omnidragon-editor-controller.php), [omnidragon-editor-forms.php](../../admincp/inc/omnidragon-editor-forms.php), [omnidragon-editor-inventory.php](../../admincp/inc/omnidragon-editor-inventory.php), [omnidragon-editor-operations.php](../../admincp/inc/omnidragon-editor-operations.php), [omnidragon-editor-workspace.php](../../admincp/inc/omnidragon-editor-workspace.php), [player-entry.php](../../admincp/inc/player-entry.php), [player-services.php](../../admincp/inc/player-services.php), [scripts.php](../../admincp/inc/scripts.php), [security.php](../../admincp/inc/security.php), [server-mode.php](../../admincp/inc/server-mode.php), [skill-tree-settings.php](../../admincp/inc/skill-tree-settings.php), [stylesheets.php](../../admincp/inc/stylesheets.php), [unlock.php](../../admincp/inc/unlock.php), [vipshop-workspace.php](../../admincp/inc/vipshop-workspace.php), [vipshop.paymentwall.php](../../admincp/inc/vipshop.paymentwall.php), [vipshop.tebex.php](../../admincp/inc/vipshop.tebex.php), [vipshop.xsolla.php](../../admincp/inc/vipshop.xsolla.php) |

### Namespaced backend components

82 files after Phase 4C1: the historical 60 became 67 in Phase 2 and 69 in Phase 3, then three PublicSite read services and Rankings/Renderer brought Phase 4A to 73. Seven Account workflow components brought Phase 4B to 80; two unwired Character wallet components bring Phase 4C1 to 82. Together with the four backend bootstrap/class-map helpers below, the backend contains 86 PHP files. Active character implementations remain unchanged pending non-production SQL integration.

| Directory | Files |
| --- | --- |
| `includes/backend/src/Account` | [AccountReadRepository.php](../../includes/backend/src/Account/AccountReadRepository.php), [CallableConnectionHistoryReadRepository.php](../../includes/backend/src/Account/CallableConnectionHistoryReadRepository.php), [ConnectionHistoryReadRepository.php](../../includes/backend/src/Account/ConnectionHistoryReadRepository.php), [CredentialCreationException.php](../../includes/backend/src/Account/CredentialCreationException.php), [CreditReadRepository.php](../../includes/backend/src/Account/CreditReadRepository.php), [Dashboard.php](../../includes/backend/src/Account/Dashboard.php), [LegacyAccountReadRepository.php](../../includes/backend/src/Account/LegacyAccountReadRepository.php), [LegacyCreditReadRepository.php](../../includes/backend/src/Account/LegacyCreditReadRepository.php), [LegacyWorkflowMailer.php](../../includes/backend/src/Account/LegacyWorkflowMailer.php), [LegacyWorkflowRepository.php](../../includes/backend/src/Account/LegacyWorkflowRepository.php), [SqlConnectionHistoryReadRepository.php](../../includes/backend/src/Account/SqlConnectionHistoryReadRepository.php), [WorkflowFactory.php](../../includes/backend/src/Account/WorkflowFactory.php), [WorkflowMailer.php](../../includes/backend/src/Account/WorkflowMailer.php), [WorkflowRepository.php](../../includes/backend/src/Account/WorkflowRepository.php), [Workflows.php](../../includes/backend/src/Account/Workflows.php) |
| `includes/backend/src/Admin` | [PlayerCurrencyAdjustment.php](../../includes/backend/src/Admin/PlayerCurrencyAdjustment.php), [PlayerDirectory.php](../../includes/backend/src/Admin/PlayerDirectory.php), [PlayerEditor.php](../../includes/backend/src/Admin/PlayerEditor.php), [PlayerModeration.php](../../includes/backend/src/Admin/PlayerModeration.php) |
| `includes/backend/src/Commerce` | [CreditCurrencies.php](../../includes/backend/src/Commerce/CreditCurrencies.php), [VipConfiguration.php](../../includes/backend/src/Commerce/VipConfiguration.php), [VipPerks.php](../../includes/backend/src/Commerce/VipPerks.php) |
| `includes/backend/src/Config` | [Repository.php](../../includes/backend/src/Config/Repository.php) |
| `includes/backend/src` | [Container.php](../../includes/backend/src/Container.php), [Events.php](../../includes/backend/src/Events.php), [Kernel.php](../../includes/backend/src/Kernel.php) |
| `includes/backend/src/Database` | [ConnectionProvider.php](../../includes/backend/src/Database/ConnectionProvider.php), [DatabaseDiagnostics.php](../../includes/backend/src/Database/DatabaseDiagnostics.php), [OperationContext.php](../../includes/backend/src/Database/OperationContext.php) |
| `includes/backend/src/Database/Universal` | [AdapterRegistry.php](../../includes/backend/src/Database/Universal/AdapterRegistry.php), [CapabilityDetector.php](../../includes/backend/src/Database/Universal/CapabilityDetector.php), [CapabilityRegistry.php](../../includes/backend/src/Database/Universal/CapabilityRegistry.php), [CompatibilityAdapterInterface.php](../../includes/backend/src/Database/Universal/CompatibilityAdapterInterface.php), [DiscoveryEngine.php](../../includes/backend/src/Database/Universal/DiscoveryEngine.php), [SchemaCache.php](../../includes/backend/src/Database/Universal/SchemaCache.php), [SemanticMapper.php](../../includes/backend/src/Database/Universal/SemanticMapper.php), [UniversalDataAccess.php](../../includes/backend/src/Database/Universal/UniversalDataAccess.php), [UniversalDatabaseManager.php](../../includes/backend/src/Database/Universal/UniversalDatabaseManager.php) |
| `includes/backend/src/Discord` | [Client.php](../../includes/backend/src/Discord/Client.php), [LinkFlow.php](../../includes/backend/src/Discord/LinkFlow.php), [Links.php](../../includes/backend/src/Discord/Links.php), [Settings.php](../../includes/backend/src/Discord/Settings.php) |
| `includes/backend/src/Game` | [Features.php](../../includes/backend/src/Game/Features.php), [PasswordCodec.php](../../includes/backend/src/Game/PasswordCodec.php), [RankingPresets.php](../../includes/backend/src/Game/RankingPresets.php), [ReadService.php](../../includes/backend/src/Game/ReadService.php), [Schema.php](../../includes/backend/src/Game/Schema.php), [ServerModes.php](../../includes/backend/src/Game/ServerModes.php) |
| `includes/backend/src/Character` | [WalletRepository.php](../../includes/backend/src/Character/WalletRepository.php), [LegacyWalletRepository.php](../../includes/backend/src/Character/LegacyWalletRepository.php) — staged and unwired |
| `includes/backend/src/Http` | [Exception.php](../../includes/backend/src/Http/Exception.php), [OpenApi.php](../../includes/backend/src/Http/OpenApi.php), [Request.php](../../includes/backend/src/Http/Request.php), [Response.php](../../includes/backend/src/Http/Response.php), [Router.php](../../includes/backend/src/Http/Router.php) |
| `includes/backend/src/Modules` | [DiscordLinkModule.php](../../includes/backend/src/Modules/DiscordLinkModule.php), [EventsModule.php](../../includes/backend/src/Modules/EventsModule.php), [GameModule.php](../../includes/backend/src/Modules/GameModule.php), [ModuleInterface.php](../../includes/backend/src/Modules/ModuleInterface.php), [Registry.php](../../includes/backend/src/Modules/Registry.php), [SocialSharingModule.php](../../includes/backend/src/Modules/SocialSharingModule.php), [SystemModule.php](../../includes/backend/src/Modules/SystemModule.php) |
| `includes/backend/src/Payments` | [Endpoint.php](../../includes/backend/src/Payments/Endpoint.php), [HallOfHonor.php](../../includes/backend/src/Payments/HallOfHonor.php), [Runtime.php](../../includes/backend/src/Payments/Runtime.php) |
| `includes/backend/src/Payments/MercadoPago` | [Client.php](../../includes/backend/src/Payments/MercadoPago/Client.php) |
| `includes/backend/src/Payments/PayPal` | [Gateway.php](../../includes/backend/src/Payments/PayPal/Gateway.php) |
| `includes/backend/src/Payments/Xsolla` | [AdminSettings.php](../../includes/backend/src/Payments/Xsolla/AdminSettings.php), [Client.php](../../includes/backend/src/Payments/Xsolla/Client.php), [Protocol.php](../../includes/backend/src/Payments/Xsolla/Protocol.php), [Service.php](../../includes/backend/src/Payments/Xsolla/Service.php), [Settings.php](../../includes/backend/src/Payments/Xsolla/Settings.php), [WebhookException.php](../../includes/backend/src/Payments/Xsolla/WebhookException.php) |
| `includes/backend/src/PublicSite` | [HomeEvents.php](../../includes/backend/src/PublicSite/HomeEvents.php), [RankingTicker.php](../../includes/backend/src/PublicSite/RankingTicker.php), [Seo.php](../../includes/backend/src/PublicSite/Seo.php), [Shell.php](../../includes/backend/src/PublicSite/Shell.php) |
| `includes/backend/src/Rankings` | [Renderer.php](../../includes/backend/src/Rankings/Renderer.php) |
| `includes/backend/src/Security` | [AdminElevation.php](../../includes/backend/src/Security/AdminElevation.php), [AdminPolicy.php](../../includes/backend/src/Security/AdminPolicy.php), [AdminRequest.php](../../includes/backend/src/Security/AdminRequest.php), [NewsContent.php](../../includes/backend/src/Security/NewsContent.php), [PluginManifest.php](../../includes/backend/src/Security/PluginManifest.php), [RateLimiter.php](../../includes/backend/src/Security/RateLimiter.php), [Session.php](../../includes/backend/src/Security/Session.php), [SessionIdentity.php](../../includes/backend/src/Security/SessionIdentity.php) |
| `includes/backend/src/SocialSharing` | [Campaigns.php](../../includes/backend/src/SocialSharing/Campaigns.php), [Cooldown.php](../../includes/backend/src/SocialSharing/Cooldown.php), [Rewards.php](../../includes/backend/src/SocialSharing/Rewards.php) |
| `includes/backend/src/Support` | [Logger.php](../../includes/backend/src/Support/Logger.php), [RequestContext.php](../../includes/backend/src/Support/RequestContext.php), [ErrorHandler.php](../../includes/backend/src/Support/ErrorHandler.php), [SafePath.php](../../includes/backend/src/Support/SafePath.php) |
| `includes/backend/src/Tasks` | [Scheduler.php](../../includes/backend/src/Tasks/Scheduler.php) |

### Legacy application classes

32 files currently present; the earlier 33-file inventory also included `class.ayuda.php`, which is now absent and retained below as a historical record.

| Directory | Files |
| --- | --- |
| `includes/classes` | [class.account.php](../../includes/classes/class.account.php), `class.ayuda.php` (historical, absent), [class.cache.php](../../includes/classes/class.cache.php), [class.castlesiege.php](../../includes/classes/class.castlesiege.php), [class.changeclass.php](../../includes/classes/class.changeclass.php), [class.character.php](../../includes/classes/class.character.php), [class.characterpanel.php](../../includes/classes/class.characterpanel.php), [class.charmarket.php](../../includes/classes/class.charmarket.php), [class.common.php](../../includes/classes/class.common.php), [class.connection.php](../../includes/classes/class.connection.php), [class.credits.php](../../includes/classes/class.credits.php), [class.cron.php](../../includes/classes/class.cron.php), [class.database.php](../../includes/classes/class.database.php), [class.email.php](../../includes/classes/class.email.php), [class.events.php](../../includes/classes/class.events.php), [class.guilds.php](../../includes/classes/class.guilds.php), [class.guildslanguage.php](../../includes/classes/class.guildslanguage.php), [class.handler.php](../../includes/classes/class.handler.php), [class.items.php](../../includes/classes/class.items.php), [class.legalpages.php](../../includes/classes/class.legalpages.php), [class.login.php](../../includes/classes/class.login.php), [class.mercadopagowebhook.php](../../includes/classes/class.mercadopagowebhook.php), [class.newrankings.php](../../includes/classes/class.newrankings.php), [class.news.php](../../includes/classes/class.news.php), [class.plugins.php](../../includes/classes/class.plugins.php), [class.profiles.php](../../includes/classes/class.profiles.php), [class.supporttickets.php](../../includes/classes/class.supporttickets.php), [class.validator.php](../../includes/classes/class.validator.php), [class.vipshop.php](../../includes/classes/class.vipshop.php), [class.vipshoppaymentwall.php](../../includes/classes/class.vipshoppaymentwall.php), [class.vipshoptebex.php](../../includes/classes/class.vipshoptebex.php), [class.vote.php](../../includes/classes/class.vote.php), [class.voteshop.php](../../includes/classes/class.voteshop.php) |

### Backend bootstrap and class-map helpers

4 files.

| Directory | Files |
| --- | --- |
| `includes/backend` | [autoload.php](../../includes/backend/autoload.php), [bootstrap.php](../../includes/backend/bootstrap.php), [defaults.php](../../includes/backend/defaults.php), [legacy-map.php](../../includes/backend/legacy-map.php) |

### Public API and callback adapters

27 files currently present. The earlier 31-file inventory included four paths now absent: `api/binance/class/class.php`, `api/binance/success.php`, `api/events.php` and `api/invasiones.php`. Their records remain below without executable-source links; this filename observation does not establish when or why they became absent.

| Directory | Files |
| --- | --- |
| Historical `api/binance/class` | `class.php` (absent) |
| Historical `api/binance` | `success.php` (absent) |
| `api` | [bootstrap.php](../../api/bootstrap.php), [castlesiege.php](../../api/castlesiege.php), [cron.php](../../api/cron.php), `events.php` (historical, absent), [guildmark.php](../../api/guildmark.php), [index.php](../../api/index.php), `invasiones.php` (historical, absent), [online.php](../../api/online.php), [servertime.php](../../api/servertime.php), [version.php](../../api/version.php) |
| `api/discord` | [callback.php](../../api/discord/callback.php) |
| `api/payments` | [mercadopago.php](../../api/payments/mercadopago.php), [paymentwall-webhook.php](../../api/payments/paymentwall-webhook.php), [paymentwall.php](../../api/payments/paymentwall.php), [paypal.php](../../api/payments/paypal.php), [tebex-webhook.php](../../api/payments/tebex-webhook.php), [tebex.php](../../api/payments/tebex.php), [test.php](../../api/payments/test.php), [xsolla-webhook.php](../../api/payments/xsolla-webhook.php), [xsolla.php](../../api/payments/xsolla.php) |
| `api/v1` | [index.php](../../api/v1/index.php) |
| `api/vipshop` | [mercadopago.php](../../api/vipshop/mercadopago.php), [paymentwall-webhook.php](../../api/vipshop/paymentwall-webhook.php), [paymentwall.php](../../api/vipshop/paymentwall.php), [paypal.php](../../api/vipshop/paypal.php), [tebex.php](../../api/vipshop/tebex.php), [test.php](../../api/vipshop/test.php), [xsolla-webhook.php](../../api/vipshop/xsolla-webhook.php), [xsolla.php](../../api/vipshop/xsolla.php) |

### Dedicated callback adapters

1 files.

| Directory | Files |
| --- | --- |
| `tebex/vipshop/webhook` | [index.php](../../tebex/vipshop/webhook/index.php) |

### Private payment implementation

17 files.

| Directory | Files |
| --- | --- |
| `includes/payments/mercadopago` | [checkout.php](../../includes/payments/mercadopago/checkout.php), [endpoint.php](../../includes/payments/mercadopago/endpoint.php), [Handler.php](../../includes/payments/mercadopago/Handler.php), [webhook.php](../../includes/payments/mercadopago/webhook.php) |
| `includes/payments/paymentwall` | [checkout.php](../../includes/payments/paymentwall/checkout.php), [Gateway.php](../../includes/payments/paymentwall/Gateway.php), [webhook.php](../../includes/payments/paymentwall/webhook.php) |
| `includes/payments/paypal` | [checkout.php](../../includes/payments/paypal/checkout.php), [endpoint.php](../../includes/payments/paypal/endpoint.php), [webhook.php](../../includes/payments/paypal/webhook.php) |
| `includes/payments` | [Shop.php](../../includes/payments/Shop.php) |
| `includes/payments/tebex` | [checkout.php](../../includes/payments/tebex/checkout.php), [Gateway.php](../../includes/payments/tebex/Gateway.php), [webhook.php](../../includes/payments/tebex/webhook.php) |
| `includes/payments/test` | [checkout.php](../../includes/payments/test/checkout.php) |
| `includes/payments/xsolla` | [checkout.php](../../includes/payments/xsolla/checkout.php), [webhook.php](../../includes/payments/xsolla/webhook.php) |

### Scheduled task source

15 files.

| Directory | Files |
| --- | --- |
| `includes/cron` | [account_country.php](../../includes/cron/account_country.php), [castle_siege.php](../../includes/cron/castle_siege.php), [character_country.php](../../includes/cron/character_country.php), [cron.php](../../includes/cron/cron.php), [hunt_ranking.php](../../includes/cron/hunt_ranking.php), [hunt_ranking_wek.php](../../includes/cron/hunt_ranking_wek.php), [marketlist.php](../../includes/cron/marketlist.php), [online_characters.php](../../includes/cron/online_characters.php), [rankings.php](../../includes/cron/rankings.php), [rankings_golden.php](../../includes/cron/rankings_golden.php), [server_info.php](../../includes/cron/server_info.php), [temporal_bans.php](../../includes/cron/temporal_bans.php), [top3bc.php](../../includes/cron/top3bc.php), [top3cc.php](../../includes/cron/top3cc.php), [top3ds.php](../../includes/cron/top3ds.php) |

### Default template PHP

30 files.

| Directory | Files |
| --- | --- |
| `templates/default/inc/account` | [dashboard.php](../../templates/default/inc/account/dashboard.php), [helpers.php](../../templates/default/inc/account/helpers.php) |
| `templates/default/inc` | [character-picker.php](../../templates/default/inc/character-picker.php), [character-services.php](../../templates/default/inc/character-services.php), [header.php](../../templates/default/inc/header.php), [navigation.php](../../templates/default/inc/navigation.php), [ranking-ticker.php](../../templates/default/inc/ranking-ticker.php), [site-copy.php](../../templates/default/inc/site-copy.php), [stylesheets.php](../../templates/default/inc/stylesheets.php), [template.functions.php](../../templates/default/inc/template.functions.php) |
| `templates/default/inc/commerce` | [catalog.php](../../templates/default/inc/commerce/catalog.php), [checkout.php](../../templates/default/inc/commerce/checkout.php), [discord-link.php](../../templates/default/inc/commerce/discord-link.php), [helpers.php](../../templates/default/inc/commerce/helpers.php), [hero.php](../../templates/default/inc/commerce/hero.php), [history.php](../../templates/default/inc/commerce/history.php), [paymentwall-email.php](../../templates/default/inc/commerce/paymentwall-email.php), [social-shares.php](../../templates/default/inc/commerce/social-shares.php), [status.php](../../templates/default/inc/commerce/status.php), [store.php](../../templates/default/inc/commerce/store.php), [summary.php](../../templates/default/inc/commerce/summary.php), [vote.php](../../templates/default/inc/commerce/vote.php), [xsolla-checkout.php](../../templates/default/inc/commerce/xsolla-checkout.php) |
| `templates/default/inc/modules` | [footer.php](../../templates/default/inc/modules/footer.php), [home-news.php](../../templates/default/inc/modules/home-news.php), [home.php](../../templates/default/inc/modules/home.php), [new-players.php](../../templates/default/inc/modules/new-players.php) |
| `templates/default/inc/profiles` | [discord.php](../../templates/default/inc/profiles/discord.php) |
| `templates/default/inc/supporttickets` | [page.php](../../templates/default/inc/supporttickets/page.php) |
| `templates/default` | [index.php](../../templates/default/index.php) |

### Alternate backup template PHP

26 files.

| Directory | Files |
| --- | --- |
| `templates/backup/inc/account` | [dashboard.php](../../templates/backup/inc/account/dashboard.php), [helpers.php](../../templates/backup/inc/account/helpers.php) |
| `templates/backup/inc` | [character-picker.php](../../templates/backup/inc/character-picker.php), [character-services.php](../../templates/backup/inc/character-services.php), [navigation.php](../../templates/backup/inc/navigation.php), [site-copy.php](../../templates/backup/inc/site-copy.php), [stylesheets.php](../../templates/backup/inc/stylesheets.php), [template.functions.php](../../templates/backup/inc/template.functions.php) |
| `templates/backup/inc/commerce` | [catalog.php](../../templates/backup/inc/commerce/catalog.php), [checkout.php](../../templates/backup/inc/commerce/checkout.php), [discord-link.php](../../templates/backup/inc/commerce/discord-link.php), [helpers.php](../../templates/backup/inc/commerce/helpers.php), [hero.php](../../templates/backup/inc/commerce/hero.php), [history.php](../../templates/backup/inc/commerce/history.php), [social-shares.php](../../templates/backup/inc/commerce/social-shares.php), [status.php](../../templates/backup/inc/commerce/status.php), [store.php](../../templates/backup/inc/commerce/store.php), [summary.php](../../templates/backup/inc/commerce/summary.php), [vote.php](../../templates/backup/inc/commerce/vote.php) |
| `templates/backup/inc/modules` | [footer.php](../../templates/backup/inc/modules/footer.php), [home.php](../../templates/backup/inc/modules/home.php), [sidebar-d.php](../../templates/backup/inc/modules/sidebar-d.php), [sidebar-i.php](../../templates/backup/inc/modules/sidebar-i.php) |
| `templates/backup/inc/profiles` | [discord.php](../../templates/backup/inc/profiles/discord.php) |
| `templates/backup/inc/supporttickets` | [page.php](../../templates/backup/inc/supporttickets/page.php) |
| `templates/backup` | [index.php](../../templates/backup/index.php) |

### Default browser scripts

13 files.

| Directory | Files |
| --- | --- |
| `templates/default/js` | [characterpanel.js](../../templates/default/js/characterpanel.js), [commerce.js](../../templates/default/js/commerce.js), [event-calendar.js](../../templates/default/js/event-calendar.js), [guilds.js](../../templates/default/js/guilds.js), [main.js](../../templates/default/js/main.js), [navigation.js](../../templates/default/js/navigation.js), [preferences.js](../../templates/default/js/preferences.js), [ranking-ticker.js](../../templates/default/js/ranking-ticker.js), [site-experience.js](../../templates/default/js/site-experience.js), [social-shares.js](../../templates/default/js/social-shares.js), [style-data.js](../../templates/default/js/style-data.js), [supporttickets.js](../../templates/default/js/supporttickets.js), [vote-exchange-tabs.js](../../templates/default/js/vote-exchange-tabs.js) |

### Alternate browser scripts

17 files.

| Directory | Files |
| --- | --- |
| `templates/backup/js` | [character-services.js](../../templates/backup/js/character-services.js), [characterpanel.js](../../templates/backup/js/characterpanel.js), [commerce.js](../../templates/backup/js/commerce.js), [event-calendar.js](../../templates/backup/js/event-calendar.js), [events.js](../../templates/backup/js/events.js), [guilds.js](../../templates/backup/js/guilds.js), [home-rankings.js](../../templates/backup/js/home-rankings.js), [ism-2.2.min.js](../../templates/backup/js/ism-2.2.min.js), [main.js](../../templates/backup/js/main.js), [navigation.js](../../templates/backup/js/navigation.js), [onload.js](../../templates/backup/js/onload.js), [preferences.js](../../templates/backup/js/preferences.js), [site-experience.js](../../templates/backup/js/site-experience.js), [social-shares.js](../../templates/backup/js/social-shares.js), [style-data.js](../../templates/backup/js/style-data.js), [supporttickets.js](../../templates/backup/js/supporttickets.js), [vote-exchange-tabs.js](../../templates/backup/js/vote-exchange-tabs.js) |

### Default stylesheets

54 files.

| Directory | Files |
| --- | --- |
| `templates/default/css` | [auth-gaming.css](../../templates/default/css/auth-gaming.css), [character-picker.css](../../templates/default/css/character-picker.css), [characterpanel.css](../../templates/default/css/characterpanel.css), [commerce.css](../../templates/default/css/commerce.css), [downloads-gaming.css](../../templates/default/css/downloads-gaming.css), [event-calendar.css](../../templates/default/css/event-calendar.css), [footer-blue.css](../../templates/default/css/footer-blue.css), [global-blue.css](../../templates/default/css/global-blue.css), [guilds.css](../../templates/default/css/guilds.css), [legal-blue.css](../../templates/default/css/legal-blue.css), [masthead.css](../../templates/default/css/masthead.css), [modules.css](../../templates/default/css/modules.css), [muex-theme.css](../../templates/default/css/muex-theme.css), [navigation.css](../../templates/default/css/navigation.css), [newrankings.css](../../templates/default/css/newrankings.css), [palettes.css](../../templates/default/css/palettes.css), [player-profile.css](../../templates/default/css/player-profile.css), [preferences.css](../../templates/default/css/preferences.css), [profile-rankings.css](../../templates/default/css/profile-rankings.css), [ranking-ticker.css](../../templates/default/css/ranking-ticker.css), [site-experience.css](../../templates/default/css/site-experience.css), [social-shares.css](../../templates/default/css/social-shares.css) |
| `templates/default/css/components` | [ayuda.css](../../templates/default/css/components/ayuda.css), [castlesiege.css](../../templates/default/css/components/castlesiege.css), [changelogs.css](../../templates/default/css/components/changelogs.css), [contact.css](../../templates/default/css/components/contact.css), [error.css](../../templates/default/css/components/error.css), [forgotpassword.css](../../templates/default/css/components/forgotpassword.css), [hall-of-honor.css](../../templates/default/css/components/hall-of-honor.css), [home-events.css](../../templates/default/css/components/home-events.css), [home-new-players.css](../../templates/default/css/components/home-new-players.css), [home-news.css](../../templates/default/css/components/home-news.css), [home-systems.css](../../templates/default/css/components/home-systems.css), [info.css](../../templates/default/css/components/info.css), [news-list.css](../../templates/default/css/components/news-list.css), [payment-checkout.css](../../templates/default/css/components/payment-checkout.css), [paymentwall-email.css](../../templates/default/css/components/paymentwall-email.css), [profile-guild.css](../../templates/default/css/components/profile-guild.css), [profile-player.css](../../templates/default/css/components/profile-player.css), [shared.css](../../templates/default/css/components/shared.css), [template.css](../../templates/default/css/components/template.css), [usercp-buychar.css](../../templates/default/css/components/usercp-buychar.css), [usercp-dies.css](../../templates/default/css/components/usercp-dies.css), [usercp-gmission.css](../../templates/default/css/components/usercp-gmission.css), [usercp-guilds.css](../../templates/default/css/components/usercp-guilds.css), [usercp-marketpj.css](../../templates/default/css/components/usercp-marketpj.css), [usercp-myaccount.css](../../templates/default/css/components/usercp-myaccount.css), [usercp-myemail.css](../../templates/default/css/components/usercp-myemail.css), [usercp-mypassword.css](../../templates/default/css/components/usercp-mypassword.css), [usercp-supporttickets.css](../../templates/default/css/components/usercp-supporttickets.css), [usercp-venderpj.css](../../templates/default/css/components/usercp-venderpj.css), [usercp-vipshop.css](../../templates/default/css/components/usercp-vipshop.css), [usercp-vote.css](../../templates/default/css/components/usercp-vote.css), [usercp-voteshop.css](../../templates/default/css/components/usercp-voteshop.css) |

### Alternate stylesheets

49 files.

| Directory | Files |
| --- | --- |
| `templates/backup/css` | [auth-gaming.css](../../templates/backup/css/auth-gaming.css), [bootstrap.css](../../templates/backup/css/bootstrap.css), [character-picker.css](../../templates/backup/css/character-picker.css), [characterpanel.css](../../templates/backup/css/characterpanel.css), [commerce.css](../../templates/backup/css/commerce.css), [downloads-gaming.css](../../templates/backup/css/downloads-gaming.css), [event-calendar.css](../../templates/backup/css/event-calendar.css), [footer-blue.css](../../templates/backup/css/footer-blue.css), [global-blue.css](../../templates/backup/css/global-blue.css), [guilds.css](../../templates/backup/css/guilds.css), [legal-blue.css](../../templates/backup/css/legal-blue.css), [modules.css](../../templates/backup/css/modules.css), [muex-theme.css](../../templates/backup/css/muex-theme.css), [navigation.css](../../templates/backup/css/navigation.css), [newrankings.css](../../templates/backup/css/newrankings.css), [palettes.css](../../templates/backup/css/palettes.css), [player-profile.css](../../templates/backup/css/player-profile.css), [preferences.css](../../templates/backup/css/preferences.css), [profile-rankings.css](../../templates/backup/css/profile-rankings.css), [site-experience.css](../../templates/backup/css/site-experience.css), [social-shares.css](../../templates/backup/css/social-shares.css) |
| `templates/backup/css/components` | [ayuda.css](../../templates/backup/css/components/ayuda.css), [castlesiege.css](../../templates/backup/css/components/castlesiege.css), [changelogs.css](../../templates/backup/css/components/changelogs.css), [contact.css](../../templates/backup/css/components/contact.css), [error.css](../../templates/backup/css/components/error.css), [forgotpassword.css](../../templates/backup/css/components/forgotpassword.css), [hall-of-honor.css](../../templates/backup/css/components/hall-of-honor.css), [home-events.css](../../templates/backup/css/components/home-events.css), [home-rankings.css](../../templates/backup/css/components/home-rankings.css), [info.css](../../templates/backup/css/components/info.css), [payment-checkout.css](../../templates/backup/css/components/payment-checkout.css), [profile-guild.css](../../templates/backup/css/components/profile-guild.css), [profile-player.css](../../templates/backup/css/components/profile-player.css), [shared.css](../../templates/backup/css/components/shared.css), [template.css](../../templates/backup/css/components/template.css), [usercp-buychar.css](../../templates/backup/css/components/usercp-buychar.css), [usercp-dies.css](../../templates/backup/css/components/usercp-dies.css), [usercp-gmission.css](../../templates/backup/css/components/usercp-gmission.css), [usercp-guilds.css](../../templates/backup/css/components/usercp-guilds.css), [usercp-marketpj.css](../../templates/backup/css/components/usercp-marketpj.css), [usercp-myaccount.css](../../templates/backup/css/components/usercp-myaccount.css), [usercp-myemail.css](../../templates/backup/css/components/usercp-myemail.css), [usercp-mypassword.css](../../templates/backup/css/components/usercp-mypassword.css), [usercp-supporttickets.css](../../templates/backup/css/components/usercp-supporttickets.css), [usercp-venderpj.css](../../templates/backup/css/components/usercp-venderpj.css), [usercp-vipshop.css](../../templates/backup/css/components/usercp-vipshop.css), [usercp-vote.css](../../templates/backup/css/components/usercp-vote.css), [usercp-voteshop.css](../../templates/backup/css/components/usercp-voteshop.css) |

### Table mapping / compatibility PHP

9 files.

| Directory | Files |
| --- | --- |
| `includes/config` | [compatibility.php](../../includes/config/compatibility.php), [custom.tables.php](../../includes/config/custom.tables.php), [igcn-s21.tables.php](../../includes/config/igcn-s21.tables.php), [igcn.tables.php](../../includes/config/igcn.tables.php), [mudevs-s21.tables.php](../../includes/config/mudevs-s21.tables.php), [season21-content.php](../../includes/config/season21-content.php), [timezone.php](../../includes/config/timezone.php), [webengine.tables.php](../../includes/config/webengine.tables.php), [xteam.tables.php](../../includes/config/xteam.tables.php) |

### Shared resources and independent entries

- Root entries: [index.php](../../index.php), [robots.php](../../robots.php), [sitemap.php](../../sitemap.php), [.htaccess](../../.htaccess).
- CMS/global helpers: [webengine.php](../../includes/webengine.php), [functions.php](../../includes/functions.php); include-scoped admin helpers are indexed above.
- Private Discord callback: [callback.php](../../includes/discord/callback.php).
- Language catalogs: `includes/languages/`; email templates: `includes/emails/`; deployment/module settings: `includes/config/*.json`, `includes/config/modules/*.xml`; asset catalogs and typography live under each template.
- Trusted legacy plugins: `includes/plugins/` and cached deployment manifests. Activation/manifest contents were not inspected; no plugin implementation inventory is claimed from runtime configuration.
- Third-party families: `includes/classes/phpmailer/`, `includes/classes/recaptcha/`, `includes/libraries/`, `admincp/assets/libs/`, template vendor/font assets. These are compatibility/licensing dependencies, not application-owned module boundaries.
- Development tooling: [dev/run.php](../../dev/run.php), [dev/README.md](../../dev/README.md), `dev/tests/`, `dev/tools/`, `dev/sql/`. The current top-level catalog includes 104 PHP and 18 JS files, with an explicit offline allowlist; SQL integration/installers remain explicit and separate from the executed baseline. [TESTING](../development/TESTING.md) identifies reviewed fixtures rather than inferring isolation from filenames.


## Static SQL-origin index

This index identifies deployed source files containing persistence call sites or SQL-shaped literal fragments, including dynamic builders. Line numbers are lexical candidates, not a statement count or a proof of execution; comments and markup may produce false positives. `prepare()` includes raw PDO access; helper calls may execute SQL defined elsewhere. No query text, parameter values, credentials or private rows are copied. Runtime-generated SQL, stored procedure definitions and conditional plugin queries need further targeted inspection before each migration.

The candidate line lists below retain historical source snapshots and are not regenerated after every extraction; consult current source for exact anchors. They make persistence locations discoverable without claiming a verified live database/query inventory.

Phase 4B moves Account's private/direct registration-request CRUD, password-verification request read, credential creation and Season 1 compatibility insert to [LegacyWorkflowRepository](../../includes/backend/src/Account/LegacyWorkflowRepository.php). Its current SQL/helper sites are lines 35, 40, 45, 50, 55-56, 61, 67, 70-73 and 79. Other inherited workflow persistence remains in unchanged [common](../../includes/classes/class.common.php); Account retains its country/server/online-list SQL. The historical Account row below predates this extraction. [ACCOUNT_WORKFLOWS](ACCOUNT_WORKFLOWS.md) records ownership and failure contracts.

| Source | Query/prepare/strict-helper candidate lines | SQL fragment candidate lines |
| --- | --- | --- |
| [admincp/inc/account-services-workspace.php](../../admincp/inc/account-services-workspace.php) | ? | 43 |
| [admincp/inc/configuration.php](../../admincp/inc/configuration.php) | 117, 149 | 84, 117, 145, 146, 147, 148, 238, 249, 251 |
| [admincp/inc/functions.php](../../admincp/inc/functions.php) | 58, 96, 110, 127, 137, 146 | 58, 96, 110, 127, 137, 146 |
| [admincp/inc/module-config.php](../../admincp/inc/module-config.php) | 143 | 69, 83, 143 |
| [admincp/inc/player-services.php](../../admincp/inc/player-services.php) | ? | 29, 30, 33 |
| [admincp/inc/server-mode.php](../../admincp/inc/server-mode.php) | ? | 22, 95, 102 |
| [admincp/inc/skill-tree-settings.php](../../admincp/inc/skill-tree-settings.php) | ? | 12 |
| [admincp/inc/vipshop-workspace.php](../../admincp/inc/vipshop-workspace.php) | ? | 45, 121, 126, 199, 230 |
| [admincp/inc/vipshop.paymentwall.php](../../admincp/inc/vipshop.paymentwall.php) | ? | 13, 16 |
| [admincp/inc/vipshop.tebex.php](../../admincp/inc/vipshop.tebex.php) | ? | 32 |
| [admincp/inc/vipshop.xsolla.php](../../admincp/inc/vipshop.xsolla.php) | ? | 60, 61, 100 |
| [admincp/modules/addnewstranslation.php](../../admincp/modules/addnewstranslation.php) | ? | 8, 19, 26 |
| [admincp/modules/cachemanager.php](../../admincp/modules/cachemanager.php) | ? | 28 |
| [admincp/modules/connection_settings.php](../../admincp/modules/connection_settings.php) | ? | 17 |
| [admincp/modules/creditsconfigs.php](../../admincp/modules/creditsconfigs.php) | ? | 67, 84, 102 |
| [admincp/modules/cronmanager.php](../../admincp/modules/cronmanager.php) | ? | 18, 31, 45, 46, 63, 68, 84 |
| [admincp/modules/editnews.php](../../admincp/modules/editnews.php) | ? | 15, 26, 37 |
| [admincp/modules/editnewstranslation.php](../../admincp/modules/editnewstranslation.php) | ? | 8, 21, 24 |
| [admincp/modules/gmmanager.php](../../admincp/modules/gmmanager.php) | 7, 16 | 4, 7, 12, 16, 26 |
| [admincp/modules/home.php](../../admincp/modules/home.php) | 18, 21, 31 | 11, 12, 13, 14, 15, 16, 18, 21 |
| [admincp/modules/managenews.php](../../admincp/modules/managenews.php) | ? | 26, 42, 107 |
| [admincp/modules/marketchar.php](../../admincp/modules/marketchar.php) | ? | 81, 88 |
| [admincp/modules/mconfig/castlesiege.php](../../admincp/modules/mconfig/castlesiege.php) | ? | 252, 254 |
| [admincp/modules/mconfig/newrankings.php](../../admincp/modules/mconfig/newrankings.php) | ? | 49 |
| [admincp/modules/mconfig/vote.php](../../admincp/modules/mconfig/vote.php) | ? | 31 |
| [admincp/modules/newrankings_manager.php](../../admincp/modules/newrankings_manager.php) | ? | 4, 68, 98, 145, 147, 176, 200 |
| [admincp/modules/newregistrations.php](../../admincp/modules/newregistrations.php) | 7 | 6 |
| [admincp/modules/plugins.php](../../admincp/modules/plugins.php) | ? | 35 |
| [admincp/modules/socialshares.php](../../admincp/modules/socialshares.php) | ? | 49 |
| [admincp/modules/topvotes.php](../../admincp/modules/topvotes.php) | 8 | 7 |
| [admincp/modules/vipconfigs.php](../../admincp/modules/vipconfigs.php) | 21 | 21, 61 |
| [admincp/modules/voteshop.php](../../admincp/modules/voteshop.php) | ? | 58, 127, 188, 201 |
| [admincp/modules/website_settings.php](../../admincp/modules/website_settings.php) | ? | 13 |
| Historical `api/binance/class/class.php` (currently absent) | 12, 14, 33, 44, 54, 108 | 12, 14, 33, 44, 54, 104 |
| [includes/backend/src/Account/SqlConnectionHistoryReadRepository.php](../../includes/backend/src/Account/SqlConnectionHistoryReadRepository.php) | 14 | 14 |
| [includes/backend/src/Admin/PlayerCurrencyAdjustment.php](../../includes/backend/src/Admin/PlayerCurrencyAdjustment.php) | 23 | 36, 58, 61, 101, 105, 113, 120, 167, 177, 178 |
| [includes/backend/src/Admin/PlayerDirectory.php](../../includes/backend/src/Admin/PlayerDirectory.php) | 40 | 91, 120 |
| [includes/backend/src/Admin/PlayerEditor.php](../../includes/backend/src/Admin/PlayerEditor.php) | 17, 18, 20 | 27, 102, 115, 127, 131, 138, 144, 153, 164, 172, 178, 181, 211, 221, 245, 256, 257, 272, 281, 287, 296, 299, 306, 316, 320, 323, 324 |
| [includes/backend/src/Admin/PlayerModeration.php](../../includes/backend/src/Admin/PlayerModeration.php) | 39, 50, 56, 64 | 103, 111, 119, 123, 130, 155, 158, 160, 161, 173, 174, 182, 185, 192, 210, 211, 218, 222, 223, 240, 245 |
| [includes/backend/src/Commerce/CreditCurrencies.php](../../includes/backend/src/Commerce/CreditCurrencies.php) | 81, 122, 134, 142, 157, 162, 178, 193, 198, 210, 232, 239, 251, 263, 272, 282, 283, 286, 297, 322, 328, 336 | 26, 32, 81, 122, 134, 142, 157, 161, 162, 178, 193, 198, 210, 232, 239, 251, 263, 271, 282, 284, 286, 297, 322, 328, 336 |
| [includes/backend/src/Discord/Links.php](../../includes/backend/src/Discord/Links.php) | 36, 42, 60, 65, 67, 68, 74, 78 | 36, 42, 60, 65, 67, 68, 74, 78 |
| [includes/backend/src/Game/ReadService.php](../../includes/backend/src/Game/ReadService.php) | 20, 28 | 20, 28 |
| [includes/backend/src/Game/Schema.php](../../includes/backend/src/Game/Schema.php) | ? | 39, 51 |
| [includes/backend/src/Game/ServerModes.php](../../includes/backend/src/Game/ServerModes.php) | 298 | 298 |
| [includes/backend/src/Payments/HallOfHonor.php](../../includes/backend/src/Payments/HallOfHonor.php) | 49, 65, 69 | 39, 48, 65, 69 |
| [includes/backend/src/Payments/Xsolla/AdminSettings.php](../../includes/backend/src/Payments/Xsolla/AdminSettings.php) | 105 | 33 |
| [includes/backend/src/Payments/Xsolla/Service.php](../../includes/backend/src/Payments/Xsolla/Service.php) | 37, 48, 57, 61, 130, 138, 263, 264 | 37, 57, 61, 71, 98, 109, 118, 126, 130, 138, 187, 196, 206, 215, 216, 253, 263, 264 |
| [includes/backend/src/Payments/Xsolla/Settings.php](../../includes/backend/src/Payments/Xsolla/Settings.php) | ? | 109, 111 |
| [includes/backend/src/SocialSharing/Rewards.php](../../includes/backend/src/SocialSharing/Rewards.php) | 43, 48, 64, 65, 67, 73, 78 | 43, 48, 64, 65, 67, 73, 78 |
| [includes/backend/src/Tasks/Scheduler.php](../../includes/backend/src/Tasks/Scheduler.php) | 63, 146, 155 | 63, 146, 155 |
| [includes/classes/class.account.php](../../includes/classes/class.account.php) | 81, 207, 390, 413, 434, 436, 442, 455, 463, 469, 479, 483, 490, 494, 546, 553, 560, 574 | 81, 207, 227, 313, 390, 413, 430, 434, 442, 455, 463, 469, 479, 483, 490, 494, 544, 553, 560, 574 |
| [includes/classes/class.castlesiege.php](../../includes/classes/class.castlesiege.php) | 336, 357, 363, 376, 382 | 336, 357, 363, 376, 382, 406 |
| [includes/classes/class.changeclass.php](../../includes/classes/class.changeclass.php) | 63, 69, 138, 148, 218, 229, 252, 257 | 63, 69, 138, 144, 205, 225, 249, 257 |
| [includes/classes/class.character.php](../../includes/classes/class.character.php) | 203, 311, 380, 549, 669, 684, 698, 733, 742, 763, 779, 786 | 187, 305, 377, 444, 538, 661, 684, 698, 733, 742, 763, 779, 786 |
| [includes/classes/class.characterpanel.php](../../includes/classes/class.characterpanel.php) | 29, 40, 42 | 21, 43, 85, 105, 111, 113, 114, 117, 163, 174, 177, 196, 197, 198, 211, 223, 229, 241, 246, 257, 263, 267, 272, 278, 300, 303, 304, 305, 309, 313 |
| [includes/classes/class.charmarket.php](../../includes/classes/class.charmarket.php) | 46, 47, 48, 94, 95, 97, 155, 170, 181, 183, 190, 197, 203, 217, 228 | 46, 47, 48, 94, 95, 97, 155, 170, 181, 183, 190, 197, 203, 217 |
| [includes/classes/class.common.php](../../includes/classes/class.common.php) | 42, 50, 61, 67, 75, 82, 89, 97, 105, 116, 123, 142, 150, 165, 185, 209, 216, 226, 242, 251, 259, 264, 288 | 42, 50, 61, 66, 75, 82, 89, 97, 105, 116, 121, 141, 150, 165, 185, 208, 216, 226, 242, 251, 259, 264, 288 |
| [includes/classes/class.credits.php](../../includes/classes/class.credits.php) | 256, 290, 338, 352, 364, 377, 379, 497, 508, 536 | 256, 285, 320, 352, 364, 377, 379, 387, 397, 492, 507, 533 |
| [includes/classes/class.cron.php](../../includes/classes/class.cron.php) | 72, 87, 95, 120, 127, 134, 141, 176, 190, 198, 205 | 72, 87, 95, 120, 127, 134, 141, 176, 189, 190, 198, 205 |
| [includes/classes/class.database.php](../../includes/classes/class.database.php) | 44 | ? |
| [includes/classes/class.events.php](../../includes/classes/class.events.php) | ? | 43 |
| [includes/classes/class.guilds.php](../../includes/classes/class.guilds.php) | 106 | 20, 76, 153, 154, 161, 163, 164, 165, 166, 167, 168, 173, 176, 180, 182, 187, 200, 202, 209, 211, 213, 215, 217, 220, 225, 226, 228, 243, 259, 264, 273, 279, 280, 281, 289, 295, 297, 299, 306, 308, 312, 314, 317, 329, 332, 341, 344, 345, 346, 347, 348 |
| [includes/classes/class.items.php](../../includes/classes/class.items.php) | 501, 503, 1827, 1829, 1833, 1970, 1984, 2004, 2025, 2045, 2066, 2086, 2107, 2127, 2148, 2168, 2604, 2608, 2612, 2616, 2620, 2624, 2628, 2632, 2636, 2640, 2644, 2648, 2656, 2680, 2682, 2690, 3217, 3225, 3522, 3523, 3524 | 501, 503, 1827, 1829, 1833, 1970, 1984, 2004, 2025, 2045, 2066, 2086, 2107, 2127, 2148, 2168, 2604, 2608, 2612, 2616, 2620, 2624, 2628, 2632, 2636, 2640, 2644, 2648, 2656, 2680, 2682, 2690, 3217, 3522, 3523, 3524 |
| [includes/classes/class.login.php](../../includes/classes/class.login.php) | 75, 85, 103, 105, 110, 117 | 75, 85, 103, 105, 110, 117 |
| [includes/classes/class.newrankings.php](../../includes/classes/class.newrankings.php) | 38, 43, 50, 83, 88, 110, 134, 300, 329, 337, 348, 355, 367, 377 | 16, 18, 43, 50, 83, 88, 101, 109, 123, 134, 299, 328, 337, 347, 354, 367, 377 |
| [includes/classes/class.news.php](../../includes/classes/class.news.php) | 80, 109, 142, 181, 249, 330, 344, 367, 392, 414, 433, 454 | 80, 109, 142, 181, 249, 330, 344, 367, 392, 393, 414, 433, 454 |
| [includes/classes/class.plugins.php](../../includes/classes/class.plugins.php) | 157, 166, 171, 179, 188 | 44, 157, 166, 171, 174, 179, 188, 190, 208 |
| [includes/classes/class.profiles.php](../../includes/classes/class.profiles.php) | 127, 133, 145, 195 | 127, 133, 145, 169, 195, 231 |
| [includes/classes/class.supporttickets.php](../../includes/classes/class.supporttickets.php) | 94, 107, 142, 149, 159, 175, 177, 188, 202, 234, 241, 252, 276, 290, 302, 318, 319 | 94, 107, 120, 143, 150, 160, 175, 177, 189, 190, 202, 235, 242, 253, 277, 278, 279, 290, 303, 306, 318, 319 |
| [includes/classes/class.vote.php](../../includes/classes/class.vote.php) | 103, 147, 160, 185, 190, 202, 217, 223, 229, 234, 235 | 104, 129, 146, 159, 185, 190, 202, 217, 223, 229, 234, 235 |
| [includes/classes/class.voteshop.php](../../includes/classes/class.voteshop.php) | 136, 169, 179, 181, 197, 237, 254, 400, 417, 426, 435 | 136, 169, 179, 181, 197, 238, 254, 401, 417, 426, 435 |
| [includes/cron/account_country.php](../../includes/cron/account_country.php) | 21, 39 | 21, 39 |
| [includes/cron/castle_siege.php](../../includes/cron/castle_siege.php) | ? | 21 |
| [includes/cron/character_country.php](../../includes/cron/character_country.php) | 21, 33 | 21, 33 |
| [includes/cron/hunt_ranking.php](../../includes/cron/hunt_ranking.php) | 22 | 22, 29 |
| [includes/cron/hunt_ranking_wek.php](../../includes/cron/hunt_ranking_wek.php) | 22 | 22, 29 |
| [includes/cron/marketlist.php](../../includes/cron/marketlist.php) | 22 | 22, 29 |
| [includes/cron/online_characters.php](../../includes/cron/online_characters.php) | 22, 34 | 22, 34 |
| [includes/cron/rankings_golden.php](../../includes/cron/rankings_golden.php) | 22 | 22, 29 |
| [includes/cron/server_info.php](../../includes/cron/server_info.php) | 23, 30, 37, 44 | 23, 30, 37, 44, 54 |
| [includes/cron/temporal_bans.php](../../includes/cron/temporal_bans.php) | 20, 39, 41, 49, 50 | 20, 39, 41, 49, 50 |
| [includes/cron/top3bc.php](../../includes/cron/top3bc.php) | 23 | 23 |
| [includes/cron/top3cc.php](../../includes/cron/top3cc.php) | 23 | 23 |
| [includes/cron/top3ds.php](../../includes/cron/top3ds.php) | 23 | 23 |
| [includes/functions.php](../../includes/functions.php) | 221, 386 | 221, 386 |
| [includes/payments/Shop.php](../../includes/payments/Shop.php) | 133, 480, 485, 503, 547, 554, 570, 579, 588, 599, 615, 616, 640, 651, 674, 677, 709, 722, 737, 743, 747, 748, 756, 757, 777, 778, 792, 796, 848, 851, 861, 902, 925, 939, 945 | 40, 133, 466, 503, 547, 554, 570, 579, 588, 599, 615, 616, 640, 651, 674, 677, 710, 723, 737, 743, 747, 748, 756, 757, 777, 778, 793, 796, 848, 851, 862, 903, 907, 925, 939, 944 |
| `modules/ayuda.php` (historical, absent) | ? | 504, 513 |
| [modules/login.php](../../modules/login.php) | ? | 45 |
| [modules/profile/guild.php](../../modules/profile/guild.php) | 60 | 60 |
| [modules/profile/player.php](../../modules/profile/player.php) | 45 | 45 |
| [modules/usercp/buyzen.php](../../modules/usercp/buyzen.php) | 90 | 90, 108, 115 |
| [modules/usercp/character.php](../../modules/usercp/character.php) | ? | 33, 46 |
| [modules/usercp/dies.php](../../modules/usercp/dies.php) | 16 | 16 |
| [modules/usercp/giftcode.php](../../modules/usercp/giftcode.php) | ? | 50 |
| [modules/usercp/gmission.php](../../modules/usercp/gmission.php) | 28, 64, 65 | 28, 64, 65, 98, 99 |
| [modules/usercp/guilds/manage.php](../../modules/usercp/guilds/manage.php) | ? | 6, 24 |
| [modules/usercp/guilds.php](../../modules/usercp/guilds.php) | ? | 106 |
| [modules/usercp/marketpj.php](../../modules/usercp/marketpj.php) | 82, 83, 108, 143, 144, 145, 146, 147, 148, 150, 151, 153, 154, 155, 195, 196, 197, 371, 413 | 82, 83, 108, 115, 119, 123, 127, 131, 144, 145, 146, 147, 148, 150, 151, 153, 155, 195, 196, 197, 371, 413 |
| [modules/usercp/reset.php](../../modules/usercp/reset.php) | ? | 42 |
| [modules/usercp/venderpj.php](../../modules/usercp/venderpj.php) | 30, 31, 48, 87, 119, 153, 154, 162, 163 | 30, 31, 48, 87, 119, 153, 154, 162, 163 |
| [modules/usercp/vote.php](../../modules/usercp/vote.php) | 37 | 37 |
| [templates/backup/inc/account/helpers.php](../../templates/backup/inc/account/helpers.php) | ? | 7 |
| [templates/backup/inc/character-services.php](../../templates/backup/inc/character-services.php) | ? | 40 |
| [templates/backup/inc/commerce/catalog.php](../../templates/backup/inc/commerce/catalog.php) | ? | 34 |
| [templates/backup/inc/commerce/helpers.php](../../templates/backup/inc/commerce/helpers.php) | ? | 13 |
| [templates/backup/inc/commerce/social-shares.php](../../templates/backup/inc/commerce/social-shares.php) | ? | 4 |
| [templates/backup/inc/navigation.php](../../templates/backup/inc/navigation.php) | ? | 21 |
| [templates/backup/inc/supporttickets/page.php](../../templates/backup/inc/supporttickets/page.php) | ? | 42 |
| [templates/default/inc/account/helpers.php](../../templates/default/inc/account/helpers.php) | ? | 7 |
| [templates/default/inc/character-services.php](../../templates/default/inc/character-services.php) | ? | 40 |
| [templates/default/inc/commerce/catalog.php](../../templates/default/inc/commerce/catalog.php) | ? | 34 |
| [templates/default/inc/commerce/helpers.php](../../templates/default/inc/commerce/helpers.php) | ? | 14 |
| [templates/default/inc/commerce/social-shares.php](../../templates/default/inc/commerce/social-shares.php) | ? | 4 |
| [templates/default/inc/commerce/xsolla-checkout.php](../../templates/default/inc/commerce/xsolla-checkout.php) | ? | 13 |
| [templates/default/inc/navigation.php](../../templates/default/inc/navigation.php) | ? | 24 |
| [templates/default/inc/supporttickets/page.php](../../templates/default/inc/supporttickets/page.php) | ? | 42 |
