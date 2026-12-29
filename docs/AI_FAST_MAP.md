# AI Fast Architecture & Verification Map

**Read this file first.** It is the complete navigation of `C:\xampp\htdocs` for an AI model that has
to change this codebase and prove the change. It replaces exploratory searching: every domain, its
entry points, its authority, its views and the exact command that proves it are here.

- **Handover for the next model**: `docs/AI_HANDOVER.md` — the state of the project, what is open,
  who owns it and what to do next.
- **Machine-readable index** (load it instead of grepping): `docs/ai-project-index.json`.
- **Generated from** `dev/tools/ai-project-domains.php` by `dev/tools/ai-project-index.php`.
- **Drift is refused** by `dev/tests/ai-project-index.php`: a map that no longer covers the
  workspace, or that names a file that does not exist, fails the offline release gate.
- **Project rules** (the non-negotiables): `AGENTS.md`.
- **Architecture contract**: `docs/OMNIDRAGON_ARCHITECTURE.md`. **Scope**:
  `docs/OMNIDRAGON_COMPLETE_VISION.md`. **Current queue**: section 5 of
  `docs/INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`. **State and evidence**:
  `docs/INCREMENTAL_OMNIDRAGON_PROJECT.md`.

---

## 0. The 60-second orientation

### 0.1 What this project is

OmniDragon CMS is an independent, configurable, modular **MU Online website platform**. It is not a
plugin of WebEngine or Commerce Core: those are migration sources. The product is the website.

### 0.2 The authority chain (read this before changing anything)

```
browser / API client
        │
        ▼
index.php → includes/webengine.php → includes/backend/bootstrap.php
        │                            (backend() and omniversalSdk() are defined here)
        │   native/bootstrap.php → native/sources.php  (the bridged legacy classes)
        ▼
Kernel (includes/backend/src/Kernel.php)
        │  services, routes, container, connections
        ▼
Omniversal SDK (includes/backend/src/Omniversal/, contract OmniversalSdkInterface)
        │  the ONE mechanism authority: omniversalSdk()-><mechanism>()
        ▼
domain code (includes/backend/src/{Commerce,Character,Account,Game,PublicSite,…})
        │
        ▼
Universal database layer (includes/backend/src/Database/Universal/)
        │  discovery → semantic mapping → capability detection → storage
        ▼
the deployment's SQL Server (MuOnline97D + Me_MuOnline in this installation)
```

**The one rule:** *one responsibility, one authority*. Multiple entry points may share an
operation; distinct security and responsibilities stay separate. When two things own the same
decision, the survivor is the one the **activated universal draft** owns.

### 0.3 The three facts that break things when they are wrong

1. **The universal draft is the sole compatibility authority.** `includes/config/webengine.json` →
   `game_autodraft.active` holds the reviewed, versioned, activated contract. Server profiles
   (`igcn`, `xteam`, `spk`, `custom`, `igcn-s21`, `mudevs-s21`, `kayito97k`) are migration input
   and mapping presets, not a runtime fallback.
2. **The retired package is retired.** `includes/commerce-core/` contains `class_alias` forwarders
   only; every behaviour lives in `includes/backend/src/`. `dev/tests/sdk-surface-compatibility.php`
   proves that no production file resolves a class from it. Never name it as an authority.
3. **A write may only touch a game row while the account is provably offline.**
   `Omniversal/Accounts/OfflineProof.php` owns that rule; the commerce verifier and the SDK
   mutation gateway each gather their own evidence and ask the same question.

### 0.4 The verification ladder (cheapest first)

| When | Command | Time | Proves |
| :--- | :--- | :--- | :--- |
| while typing | `C:\xampp\php\php.exe dev\fast.php lint` | <0.3s | syntax of the changed files |
| while typing | `C:\xampp\php\php.exe dev\fast.php test <keyword>` | <0.6s | the suites of one domain |
| while typing | `C:\xampp\php\php.exe dev\fast.php changed` | <1.0s | lint + the tests that match the changed files |
| before a claim | `C:\xampp\php\php.exe dev\fast.php compat` | ~3s | the legacy autoload is refused and the commerce surfaces run through the SDK |
| before a claim | `C:\xampp\php\php.exe tests\CommerceCore\run.php --portable --keep-going` | ~4s | 166 isolated unit suites (8,796 checks at the time of writing) |
| before a release | `C:\xampp\php\php.exe dev\verify.php` | ~60s | the unit baseline + 94 offline PHP/Node suites |
| before a release | `npx playwright test --reporter=line` | ~15s | 16 browser checks of the Editor and the audit page |
| after CSS | `C:\xampp\php\php.exe dev\tools\template-frames.php default` + `dev\tools\template-palettes.php default` + `dev\tests\template-frames.php` | ~1s | the palette and frame contract |

`dev\fast.php map` prints the module architecture map; `dev\fast.php all` is the whole pre-release
gate. **Never** run the full runner on every edit — the ladder above exists so that you do not have
to.

---

## 1. The complete domain inventory

Every domain of the workspace, with the files that own it and the command that proves it. The block
is generated; `dev/tests/ai-project-index.php` refuses the map when it drifts.

<!-- BEGIN GENERATED: ai-project-index (dev/tools/ai-project-index.php) -->

| Domain | Public / API | Administration | Backend authority | Views | Prove with |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Accounts, access and recovery**<br>`account-access` | modules/login.php<br>modules/register.php<br>modules/logout.php<br>… and 14 more | admincp/modules/accountservices.php<br>admincp/modules/newregistrations.php<br>admincp/modules/usercp.php<br>… and 6 more | includes/backend/src/Account/AccountReadRepository.php<br>includes/backend/src/Account/AtomicRecoveryRepository.php<br>includes/backend/src/Account/CallableConnectionHistoryReadRepository.php<br>… and 43 more | templates/default/inc/account/dashboard.php<br>templates/default/inc/account/characters.php<br>templates/default/inc/account/helpers.php<br>… and 3 more | `fast.php test account` |
| **Webshop**<br>`webshop` | modules/usercp/webshop.php<br>modules/webshop.php | admincp/modules/commerce_core/webshop.php<br>admincp/modules/webshop.php<br>admincp/modules/commerce_core/feature/products.php | includes/backend/src/Commerce/Application/WebshopApplication.php<br>includes/backend/src/Commerce/Domain/Webshop/CategoryIcon.php<br>includes/backend/src/Commerce/Domain/Webshop/ItemPackageService.php<br>… and 8 more | templates/default/inc/webshop.php<br>templates/default/inc/webshop-wallet.php<br>templates/default/inc/commerce/store.php<br>… and 3 more | `fast.php test webshop`<br>`fast.php unit webshop` |
| **Player Item Market**<br>`item-market` | modules/usercp/itemmarket.php<br>modules/market.php | admincp/modules/commerce_core/market.php<br>admincp/modules/playermarket.php | includes/backend/src/Commerce/Application/MarketApplication.php<br>includes/backend/src/Commerce/Domain/Market/ItemVocabulary.php<br>includes/backend/src/Commerce/Domain/Market/MarketService.php<br>… and 1 more | templates/default/inc/item-market.php<br>templates/default/inc/market/activity-table.php<br>templates/default/inc/market/browse.php<br>… and 4 more | `fast.php test market` |
| **Workshop**<br>`workshop` | modules/usercp/workshop.php<br>modules/workshop.php | admincp/modules/commerce_core/recipes.php<br>admincp/modules/workshop.php | includes/backend/src/Commerce/WorkshopPage.php<br>includes/backend/src/Commerce/WorkshopPresenter.php<br>includes/backend/src/Commerce/Application/WorkshopApplication.php<br>… and 4 more | templates/default/inc/workshop.php<br>templates/default/inc/workshop/item-card.php<br>templates/default/inc/workshop/mix-selector.php<br>… and 5 more | `fast.php test workshop`<br>`fast.php unit workshop` |
| **Character Market and Armory**<br>`character-market-armory` | modules/character-market.php<br>modules/character.php | admincp/modules/marketchar.php<br>admincp/modules/character.php | includes/backend/src/Character/Market.php<br>includes/backend/src/Character/Armory.php<br>includes/backend/src/Character/PublicArmory.php<br>… and 1 more | templates/default/inc/character-exchange.php<br>templates/default/inc/character-profile-armory.php<br>templates/default/inc/armory-inspection.php<br>… and 2 more | `fast.php test character-market` |
| **Character services**<br>`character-services` | modules/usercp/reset.php<br>modules/usercp/resetstats.php<br>modules/usercp/renamecharacter.php<br>… and 6 more | admincp/modules/grandreset.php<br>admincp/modules/mconfig/addstats.php<br>admincp/modules/mconfig/clearpk.php<br>… and 2 more | includes/backend/src/Character/ServiceRepository.php<br>includes/backend/src/Game/CharacterLimits.php<br>includes/backend/src/Game/Features.php<br>… and 1 more | templates/default/inc/character-services.php<br>templates/default/inc/character-picker.php<br>templates/default/css/characterpanel.css<br>… and 1 more | `fast.php test character-services`<br>`fast.php unit character-services` |
| **Guilds**<br>`guilds` | modules/guilds.php<br>modules/usercp/guilds.php<br>modules/profile/guild.php | admincp/modules/guilds.php | includes/classes/class.guilds.php<br>includes/backend/src/Database/Universal/GuildSchemaAdapter.php<br>includes/backend/src/Omniversal/Guilds.php | templates/default/css/guilds.css<br>templates/default/js/guilds.js<br>templates/default/css/components/usercp-guilds.css<br>… and 1 more | `fast.php test guilds`<br>`fast.php unit guilds` |
| **Rankings and Hall of Honor**<br>`rankings-honor` | modules/rankings.php<br>modules/newrankings.php | admincp/modules/newrankings_manager.php<br>admincp/modules/rankings_manager.php<br>admincp/modules/mconfig/rankings.php<br>… and 3 more | includes/classes/class.newrankings.php<br>includes/backend/src/Rankings/Renderer.php<br>includes/backend/src/Rankings/Visibility.php<br>… and 4 more | templates/default/inc/modules/home-rankings.php<br>templates/default/inc/ranking-ticker.php<br>templates/default/css/newrankings.css<br>… and 2 more | `fast.php test ranking` |
| **VIP, votes and gift codes**<br>`vip-votes-gifts` | modules/usercp/vipshop.php<br>modules/vipshop.php<br>modules/usercp/voteshop.php<br>… and 4 more | admincp/modules/vipshop.php<br>admincp/modules/voteshop.php<br>admincp/modules/vipconfigs.php<br>… and 4 more | includes/backend/src/Commerce/VipConfiguration.php<br>includes/backend/src/Commerce/VipPerks.php<br>includes/backend/src/Commerce/ConfiguredRewardGateway.php<br>… and 3 more | templates/default/inc/account/gift-code.php<br>templates/default/inc/commerce/vote.php<br>templates/default/css/commerce.css<br>… and 3 more | `fast.php test vip` |
| **Lottery and Castle Siege**<br>`lottery-siege` | modules/lottery.php<br>modules/usercp/lottery.php<br>modules/castlesiege.php<br>… and 1 more | admincp/modules/lottery.php<br>admincp/modules/mconfig/castlesiege.php | includes/backend/src/Lottery/ConfiguredRewards.php<br>includes/backend/src/Lottery/Repository.php<br>includes/backend/src/Lottery/RewardGateway.php<br>… and 14 more | templates/default/inc/lottery.php<br>templates/default/inc/account/lottery.php<br>templates/default/inc/account/lottery-award.php<br>… and 3 more | `fast.php test lottery` |
| **Warehouse and inventory**<br>`warehouse-inventory` | modules/usercp/warehouse.php<br>modules/warehouse.php<br>modules/profile/player.php | — | includes/backend/src/Commerce/ItemVaults.php<br>includes/backend/src/Commerce/Domain/Storage/GridMapService.php<br>includes/backend/src/Commerce/Domain/Storage/MultiWarehouseService.php<br>… and 7 more | templates/default/inc/warehouse.php<br>templates/default/css/characterpanel.css | `fast.php test warehouse` |
| **Events and Season Passes**<br>`events` | modules/events.php<br>modules/battlepass.php | admincp/modules/events.php<br>admincp/modules/battlepass.php<br>admincp/modules/commerce_core/battlepass.php | includes/backend/src/Omniversal/Events.php<br>includes/backend/src/Modules/EventsModule.php<br>includes/backend/src/PublicSite/HomeEvents.php<br>… and 5 more | templates/default/inc/events/calendar.php<br>templates/default/css/event-calendar.css<br>templates/default/css/components/home-events.css<br>… and 4 more | `fast.php test events` |
| **News, downloads and site content**<br>`news-content` | modules/news.php<br>modules/downloads.php<br>modules/info.php<br>… and 6 more | admincp/modules/addnews.php<br>admincp/modules/editnews.php<br>admincp/modules/managenews.php<br>… and 15 more | includes/backend/src/PublicSite/Content.php<br>includes/backend/src/PublicSite/HomeNews.php<br>includes/backend/src/PublicSite/ArticleImages.php<br>… and 6 more | templates/default/inc/site-copy.php<br>templates/default/inc/modules/home-news.php<br>templates/default/inc/modules/home.php<br>… and 2 more | `fast.php test news` |
| **Support tickets**<br>`support` | modules/usercp/supporttickets.php<br>modules/supporttickets.php | admincp/modules/supporttickets.php | includes/backend/src/Support/ErrorHandler.php<br>includes/backend/src/Support/Logger.php<br>includes/backend/src/Support/RequestContext.php<br>… and 3 more | templates/default/inc/supporttickets/page.php<br>templates/default/css/components/usercp-supporttickets.css<br>templates/default/js/supporttickets.js | `fast.php test support`<br>`fast.php unit support` |
| **Social sharing and Discord**<br>`social-sharing-discord` | — | admincp/modules/socialshares.php<br>admincp/modules/discordlink.php | includes/backend/src/SocialSharing/Campaigns.php<br>includes/backend/src/SocialSharing/Cooldown.php<br>includes/backend/src/SocialSharing/Rewards.php<br>… and 8 more | templates/default/inc/commerce/social-shares.php<br>templates/default/inc/commerce/discord-link.php<br>templates/default/inc/profiles/discord.php<br>… and 1 more | `fast.php test discord` |
| **Payments and checkout**<br>`payments` | — | admincp/modules/connection_settings.php | includes/backend/src/Payments/CallbackUrls.php<br>includes/backend/src/Payments/Endpoint.php<br>includes/backend/src/Payments/HallOfHonor.php<br>… and 14 more | templates/default/inc/commerce/checkout.php<br>templates/default/inc/commerce/stripe-checkout.php<br>templates/default/inc/commerce/xsolla-checkout.php<br>… and 2 more | `fast.php test payments` |
| **OmniDragon API**<br>`api-v1` | api/v1/index.php<br>api/index.php<br>api/bootstrap.php<br>… and 6 more | admincp/inc/backend-api.php | includes/backend/src/Omniversal/ApiPolicy.php<br>includes/backend/src/Http/Exception.php<br>includes/backend/src/Http/OpenApi.php<br>… and 19 more | — | `fast.php test api` |
| **Omniversal SDK**<br>`omniversal-sdk` | — | admincp/inc/omnidragon.php | includes/backend/src/Omniversal/Accounts.php<br>includes/backend/src/Omniversal/Accounts/OfflineProof.php<br>includes/backend/src/Omniversal/AccountsInterface.php<br>… and 85 more | — | `fast.php test omniversal`<br>`fast.php unit omniversal` |
| **Universal database layer**<br>`universal-database` | — | admincp/modules/backend.php | includes/backend/src/Database/Universal/AccountSlotAdapter.php<br>includes/backend/src/Database/Universal/AdapterRegistry.php<br>includes/backend/src/Database/Universal/CapabilityDetector.php<br>… and 92 more | — | `fast.php test universal` |
| **Server modes and the universal draft**<br>`server-modes-draft` | — | admincp/inc/server-mode.php<br>admincp/inc/autodraft.php<br>install/lib/SetupAutodraft.php | includes/backend/src/Game/ServerModes.php<br>includes/backend/src/Game/AutoDraftRuntime.php<br>includes/backend/src/Game/UniversalDraftCreator.php<br>… and 4 more | admincp/css/components/admin-configuration.css | `fast.php test server-mode` |
| **OmniDragon Control Center**<br>`admin-control-center` | — | admincp/modules/control_center.php<br>admincp/modules/architecture_audit.php<br>admincp/modules/modules_manager.php<br>… and 4 more | includes/backend/src/ControlCenter/ControlCenter.php<br>includes/backend/src/ControlCenter/OverviewSummary.php<br>includes/backend/src/ControlCenter/ShellPilot.php<br>… and 18 more | admincp/views/control-center.php<br>admincp/css/components/admin-backend.css | `fast.php test admin` |
| **Commerce administration**<br>`commerce-administration` | — | admincp/modules/commerce_core.php<br>admincp/modules/backend_commerce.php<br>admincp/modules/commerceconfig.php<br>… and 11 more | includes/backend/src/Commerce/Admin/AdminFeatureWorkspace.php<br>includes/backend/src/Commerce/Admin/ComponentReadiness.php<br>includes/backend/src/Commerce/Admin/ConfigProfilesWorkspace.php<br>… and 5 more | admincp/css/components/admin-configuration.css | `fast.php test commerce` |
| **Player administration**<br>`player-administration` | — | admincp/modules/players.php<br>admincp/inc/player-entry.php<br>admincp/inc/omnidragon-editor.php<br>… and 2 more | includes/backend/src/Admin/PlayerCurrencyAdjustment.php<br>includes/backend/src/Admin/PlayerDirectory.php<br>includes/backend/src/Admin/PlayerEditor.php<br>… and 6 more | admincp/js/omnidragon-editor.js<br>admincp/css/components/admin-omnidragon-editor.css | `fast.php test admin-player` |
| **Content and site administration**<br>`content-administration` | — | admincp/modules/admincp_access.php<br>admincp/modules/cachemanager.php | includes/backend/src/Config/FileUpdate.php<br>includes/backend/src/Config/LookupRegistry.php<br>includes/backend/src/Config/Repository.php<br>… and 8 more | admincp/css/components/admin-configuration.css | `fast.php test admin-config` |
| **Automatic tasks**<br>`tasks-cron` | — | admincp/modules/cronmanager.php | includes/backend/src/Tasks/Scheduler.php<br>includes/backend/src/Database/Universal/Tasks/Scheduler.php<br>includes/backend/src/Database/Universal/Tasks/TaskRepository.php<br>… and 1 more | — | `fast.php test tasks` |
| **Theme, palettes and the shared frame**<br>`theme-palettes` | — | — | includes/backend/src/PublicSite/Palettes.php<br>includes/backend/src/PublicSite/Presentation.php<br>dev/tools/material-palette.mjs<br>… and 1 more | templates/default/css/palettes.json<br>templates/default/css/palette-tokens.json<br>templates/default/css/global-blue.css<br>… and 2 more | `fast.php test template` |
| **Installer and setup**<br>`installer` | — | install/install.php | includes/backend/src/Game/DraftCreator.php<br>includes/backend/src/Game/KayitoInstallerPlan.php<br>includes/backend/src/Game/KayitoAccountSchema.php<br>… and 2 more | — | `fast.php test setup` |
| **Legacy classes and native bootstrap**<br>`legacy-classes` | — | — | includes/classes/class.account.php<br>includes/classes/class.cache.php<br>includes/classes/class.castlesiege.php<br>… and 50 more | — | `fast.php test native` |
| **Commercial licensing**<br>`commercial-licensing` | — | — | includes/backend/src/Licensing/Crypto.php<br>includes/backend/src/Licensing/Domain.php<br>includes/backend/src/Licensing/LicenseVerifier.php | — | `fast.php test commercial` |

### 1.1 The entry points, by surface

| Surface | Where it lives | Files |
| :--- | :--- | :--- |
| Public pages | `modules/**` | 66 |
| Administration modules | `admincp/modules/**` | 90 |
| Administration helpers | `admincp/inc/*.php` | 39 |
| API endpoints | `api/**` | 31 |
| Backend source files | `includes/backend/src/**` | 478 |
| Templates | `templates/default/inc/**` | 64 |
| Stylesheets | `templates/default/css/**` | 81 |
| Scripts | `templates/default/js/**` | 28 |
| Retired forwarders | `includes/commerce-core/**` (alias only) | 141 |

**Counts at generation time:** 29 domains · 167 portable unit suites (4 external-schema suites not run) · 342 offline fixtures, 107 of them in the release plan · 478 backend source files.

<!-- END GENERATED: ai-project-index -->

### 1.1 The entry points, by surface

The counts are generated with the inventory above.

---

## 2. How to do things

The recipes below are the shortest correct path for each kind of change. Each one ends in the
command that proves it.

### 2.1 Add a public page

1. Create `modules/<page>.php`; it renders a template and never touches SQL directly.
2. Create the partial in `templates/default/inc/<page>.php`.
3. Register the route in `includes/backend/src/Modules/` (the module owns its routes) and, if it
   needs data, add a mechanism to the SDK.
4. Add the style to `templates/default/css/` and the script to `templates/default/js/`.
5. Prove it: `C:\xampp\php\php.exe dev\fast.php test <keyword>`.

### 2.2 Add an administration page

1. Create `admincp/modules/<page>.php`; the AdminCP is a module directory, and the Control Center
   lists the workspaces.
2. If it is a new workspace, add it to `WorkspaceCatalog` and to
   `admincp/inc/workspace-directory.php`.
3. Every mutation needs the owner policy, a CSRF token and an audit entry
   (`backend()->logger()->audit(...)`).
4. If it reads or writes the game database, go through the SDK or the universal data access — never
   a direct query.
5. Regenerate the disclosure: `C:\xampp\php\php.exe dev\tools\admin-data-access-inventory.php`,
   then prove it: `C:\xampp\php\php.exe dev\tests\admin-data-access.php`.

### 2.3 Add a mechanism to the SDK

1. The contract is `includes/backend/src/Omniversal/OmniversalSdkInterface.php`; the implementation
   is `Omniversal/OmniversalSdk.php`. Add the pair, then wire it in `Kernel.php`.
2. A mechanism is one responsibility. If the new mechanism overlaps an existing one, unify the
   contracts first and migrate the callers — do not add a second owner.
3. Prove it: `C:\xampp\php\php.exe dev\fast.php test omniversal` and
   `C:\xampp\php\php.exe dev\fast.php compat`.

### 2.4 Change a commerce surface

1. The universal draft owns the configuration; the commerce runtime reads it and refuses without an
   activated draft.
2. `CommerceMode` decides which approvals are allowed: safe mode proves everything, unsafe mode
   accepts exactly two on the owner's statement (the item format and the item serial allocator).
3. Money, prices, currencies, cooldowns, idempotency keys and rollback semantics are invariants.
4. Prove it: `C:\xampp\php\php.exe dev\fast.php test commerce,webshop,market,workshop` and
   `C:\xampp\php\php.exe dev\fast.php compat`.

### 2.5 Change the game database schema

1. The measurement is published in the cache that belongs to the configuration it was produced
   under (`Repository::cacheFile()`); never publish evidence into another configuration's cache.
2. The contract has to carry the measured geometry: `CommerceCandidate::bind()` binds
   `PublishedContainerGeometry` and `PublishedItemFormat`.
3. A container whose contract contradicts the measurement refuses to open and names the repair.
4. Prove it: `C:\xampp\php\php.exe dev\tests\storage-geometry-authority.php` and
   `dev\tests\evidence-cache-ownership.php`.

### 2.6 Add a unit suite

1. Create `tests/CommerceCore/Unit/<Name>Test.php`; it returns `static function (callable $check,
   callable $throws): void`.
2. It runs in-process, with no installed bootstrap, no SQL and no HTTP.
3. Prove it: `C:\xampp\php\php.exe dev\fast.php unit <Name>` and then the portable baseline.

### 2.7 Add an offline fixture

1. Create `dev/tests/<name>.php` (or `.js`); it runs offline, in isolation, and prints one
   `PASS: N <what it proved>.` line on stdout.
2. Add it to the offline plan in `dev/run.php` **and** to `$workspaceFixtures` in
   `dev/tests/runner-plan.php` — the runner plan asserts that the tail of the plan is exactly that
   list.
3. Prove it: `C:\xampp\php\php.exe dev\fast.php test <name>`.

### 2.8 Change a template or a style

1. Use the semantic variables: `var(--gb-bg)`, `var(--gb-panel)`, `var(--gb-panel-2)`,
   `var(--gb-cyan)`, `var(--gb-blue)`, `var(--gb-line)`, `var(--gb-text)`, `var(--gb-muted)`,
   `var(--theme-frame-*)`.
2. The MU item rarity colours never rotate: Ancient cyan `#38bdf8`, Excellent green `#22c55e`,
   Harmony gold `#facc15`, 380 purple `#d946ef`, in all nine palettes.
3. After editing `templates/default/css/*.css`, rebuild the frames and the palettes (0.4 above).

### 2.9 Retire something

1. Find every caller first: `grep` the workspace, then check the callers in the unit suites and the
   offline fixtures.
2. Keep one authority, migrate the consumers, then delete the duplicate.
3. Prove the retirement with a suite that asserts the old path is gone and that nothing routes it
   (see `tests/CommerceCore/Unit/SdkCommerceSetupRetirementTest.php`).

---

## 3. The administration surface

`Kernel::controlCenter()` owns the ordinary shell page dispatch through
`includes/backend/src/ControlCenter/ControlCenter.php`. The native `?module=control_center` renders
`admincp/views/control-center.php` with a curated, installed, role-filtered workspace catalog,
without legacy handler or database resolution. Unmigrated routes delegate unchanged; `home` remains
the default. Native directory GET parameters `workspace` and `q` select and filter the already
permitted catalog; they never resolve handlers.

- `admincp/modules/backend.php` defaults to the Omniversal landing page; `admincp/inc/backend-api.php`
  defines the query-free navigation.
- `admincp/inc/omnidragon.php` projects `omniversalSdk()->architecture()` and `family()` metadata
  without resolving gateways or probing databases, and renders the **Commerce readiness** card.
- Commerce administration is `admincp/modules/backend_commerce.php`, which reuses the guarded
  Commerce workspace. The legacy Commerce Core routes stay compatible.
- The setup, warnings and diagnostics panels are SDK-owned sections, not commerce tabs.
- **Module enable/disable is gone**: a registered backend module is always active.
  `tests/CommerceCore/Unit/OmniDragonFamilyAlwaysActiveTest.php` proves it.
- Bounded route audit: `docs/OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md`.

## 4. The database and multi-emulator layer

All SQL Server access respects the configured profiles and the two-database
(`MuOnline` + `Me_MuOnline`) versus single-database topology.

- **Table and column constants**: `includes/backend/src/Game/ServerModes.php` and
  `includes/config/<profile>.tables.php` (`_TBL_MI_`, `_TBL_CHR_`, `_TBL_MS_`, `_TBL_GUILD_`,
  `_TBL_GUILDMEMB_`, …).
- **Cross-database joins** need `COLLATE DATABASE_DEFAULT` on string predicates.
- **Universal adapters** (`includes/backend/src/Database/Universal/`): `UniversalDatabaseManager`,
  `UniversalDataAccess`, `CapabilityDetector`, `CapabilityRegistry`, `GuildSchemaAdapter`
  (`G_Union`, `G_Rival`, `G_Notice`, `G_Mark` varbinary/hex across profiles), `AccountSlotAdapter`
  (`GameID1..5` versus `GameID1..10` + `GameIDC`), `CommerceCoreFusion`, `SemanticMapper`,
  `DiscoveryEngine`, `ItemCodecFramework`, `UniversalStorageEngine`.
- **Item byte integrity**: 10, 16 or 32 bytes per profile, exact varbinary/hex lengths, item serials
  and the 2D warehouse bin-packing rules are invariants.
- **Commands**: `Kernel::handle()` → `universalSdk()->commands()->dispatch()` → the deployment
  router behind the session, owner and CSRF guard.
- **Tasks**: `services()->get('tasks')` → `universalSdk()->tasks()` → the SDK-owned
  `Tasks\Scheduler` and `TaskRepository`.
- Contract: `docs/UNIVERSAL_SDK.md` and `docs/OMNIVERSAL_SDK.md`.

## 5. Commerce

1. **Webshop** — `modules/usercp/webshop.php` → `Commerce/Application/WebshopApplication`:
   catalogue packages, bundles, single items, the custom item maker, 2D bin-packing
   (`WarehouseAccess`, `WarehouseGrid`) and multi-vault delivery.
2. **Player Item Market** — `modules/usercp/itemmarket.php` → `Commerce/Application/MarketApplication`:
   peer-to-peer listings, escrow storage, seller withdrawal, idempotent purchases.
3. **Workshop** — `modules/usercp/workshop.php` → `Commerce/WorkshopPage`,
   `Commerce/WorkshopPresenter` and `Commerce/Application/WorkshopApplication`: recipes, material
   matching, success and failure rules, forge preview.
4. **Character Market and Armory** — `modules/character-market.php`, `modules/character.php` →
   `Character/Market.php`, `Armory.php`, `PublicArmory.php`, `InventorySnapshot.php`.
5. **Commerce mode** — `Omniversal/Commerce/CommerceMode.php` owns the safe/unsafe policy as a key
   of the universal draft (`commerce_mode`). The owner chooses it on the OmniDragon SDK page and in
   the easy setup that creates the draft.
6. **Commerce readiness** — `Omniversal/Commerce/CommerceReadiness.php` is the SDK service
   `commerce.readiness`; it answers, line by line, what the deployment still needs and where to go
   for it. It reads configuration and the published measurement only.
7. **Evidence ownership** — the universal schema measurement is published in the cache that belongs
   to the configuration it was produced under (`Repository::cacheFile()`).
8. **The draft owns the enable switch** — `CommerceGatewayFactory::settings()` takes `enabled` from
   the activated contract; the legacy Commerce Core settings are migration input only.
9. **The candidate comes from the deployment** — `UniversalDraftCreator::autoConfigure()` prepares
   the commerce contract with the measurement the step just took, and a contract carried onto a
   replacement draft is re-bound to it. A deployment without a saved commerce seed is detected by
   the platform instead of being refused. The profile keeps only what cannot be measured: the
   game-rule vocabulary and the native procedure names.

## 6. The player surfaces

- **The OmniDragon Editor** — `admincp/modules/players.php` → `admincp/inc/player-entry.php`; the
  editor itself is `admincp/inc/omnidragon-editor.php` with `admincp/js/omnidragon-editor.js`.
  Storage goes through `omniversalSdk()->playerStorage()` →
  `Database/Universal/StorageInterface` → `UniversalStorageEngine`. Full document:
  `docs/OMNIDRAGON_EDITOR.md`.
- **One geometry** — `Omniversal/Storage/PublishedContainerGeometry.php` publishes the measured
  layout; `Omniversal/Items/PublishedItemFormat.php` publishes the confirmed cell width; the
  commerce contract carries both. A contradicting contract refuses to open and names the repair.
- **Two readers, one answer** — the player warehouse page applies the extension entitlement and the
  vault lock; the Editor shows the physical container. They must agree on bytes, cells and items
  (`dev/tests/storage-reader-agreement.php`).
- **The profile, the inventories, the warehouses and the modules** are one authority with three
  doors: the profile page decodes with the SDK runtime the draft configures, the *Inventory &
  Warehouse* module reads through `omniversalSdk()->playerStorage()`, and the *Commerce* module reads
  through `omniversalSdk()->itemCommerce()` (`dev/tests/player-profile-page.php`).
- **Offline proof** — `Omniversal/Accounts/OfflineProof.php` owns the decision that a write may only
  touch a game row while the account is provably offline.

## 7. Theme, palettes and the shared frame

- Nine visitor schemes in `templates/default/css/palettes.json`: `blue`, `gold`, `green`, `navy`,
  `pink`, `purple`, `red`, `silver`, `teal`.
- The semantic variables live in `templates/default/css/global-blue.css`; the shared frame tokens in
  `templates/default/css/components/containers.css`.
- Rebuild after a CSS change: `dev/tools/template-frames.php default`, then
  `dev/tools/template-palettes.php default`, then `dev/tests/template-frames.php`.
- The MU item rarity colours never rotate.

## 8. The gates, and what each one proves

| Gate | Proves |
| :--- | :--- |
| `dev/fast.php lint` | the changed files parse |
| `dev/fast.php test <keyword>` | the suites of one domain pass, offline |
| `dev/fast.php unit <keyword>` | the unit suites of one domain pass |
| `dev/fast.php compat` | the legacy Commerce Core autoload is refused; the Webshop, the Player Item Market, the Workshop, the Editor warehouse and inventory, and the commerce readiness run through the SDK |
| `tests/CommerceCore/run.php --portable` | 166 isolated unit suites, 8,796 checks, no installed bootstrap, no SQL, no HTTP |
| `dev/verify.php` | the unit baseline plus the offline PHP and Node suites, plus the static gates |
| `npx playwright test` | 16 browser checks; the pages are rendered offline and the API is intercepted |
| `dev/tests/ai-project-index.php` | this map still covers the workspace |
| `dev/tests/admin-data-access.php` | the administration disclosure matches the code |

**Four external-schema suites** (`CrossDatabaseUniversalCompatibilityTest`, `RankingSchemaTest`,
`UniversalCompatibilityDashboardTest`, `UniversalSdkTest`) need `OMNIDRAGON_SCHEMA_REVIEW` and are
not run by the portable baseline. Browser integration, live-credential login and deployment
validation are separate gates.

## 9. Where the knowledge lives

| Question | Document |
| :--- | :--- |
| What is the product and where does it go? | `docs/OMNIDRAGON_ARCHITECTURE.md`, `docs/OMNIDRAGON_COMPLETE_VISION.md` |
| What is the current queue? | `docs/INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md` section 5 |
| What happened, with the evidence? | `docs/INCREMENTAL_OMNIDRAGON_PROJECT.md` (append-only, dated entries) |
| What is the SDK? | `docs/OMNIVERSAL_SDK.md`, `docs/UNIVERSAL_SDK.md` |
| How does an operator configure commerce? | `docs/COMMERCE_CONTRACT_OPERATOR_RUNBOOK.md` |
| What is the Editor? | `docs/OMNIDRAGON_EDITOR.md` |
| Where is the API migration? | `docs/BACKEND_API_MIGRATION.md` |
| What did the last slice change? | the dated `docs/SDK_*.md` handoffs, one per slice |

## 10. What is open

1. The additional vaults of the installed contract still describe 120 cells of 8×15 while the
   deployment measures 240 cells of 8×30, and they are switched off. Re-import the contract from the
   measurement (AutoConfigure universal draft) to close that line of the readiness checklist.
2. The offline-activity flags `CustomAttack.Active` and `CustomStore.Active` have to be filled in by
   the deployment, or the write is refused.
3. The item catalogue has to be confirmed in the deployment database.
4. The player profile has an offline proof but no browser proof yet.
5. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Profile and host authority removal remain open migration work.
