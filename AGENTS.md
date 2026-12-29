# OmniDragon CMS — Principal Engineering & AI Rules

## 0. Start here (the whole map in five lines)

- **Product**: OmniDragon CMS, an independent, configurable, modular MU Online website platform.
- **Handover**: [`docs/AI_HANDOVER.md`](docs/AI_HANDOVER.md) — the state of the project, what is open,
  who owns it and what to do next. Read it before anything else.
- **Complete map**: [`docs/AI_FAST_MAP.md`](docs/AI_FAST_MAP.md) — every domain, its files, its fast command.
- **Machine-readable map**: [`docs/ai-project-index.json`](docs/ai-project-index.json) — load it instead of grepping.
- **Authority**: the activated universal draft (`includes/config/webengine.json` → `game_autodraft.active`).
- **Fastest proof**: `C:\xampp\php\php.exe dev\fast.php test <keyword>` → `compat` → `dev\verify.php`.

The map is **generated** from `dev/tools/ai-project-domains.php` by `dev/tools/ai-project-index.php`, and
`dev/tests/ai-project-index.php` refuses it when it drifts. If you add a domain, a page or a suite,
add it to the taxonomy and regenerate: `C:\xampp\php\php.exe dev\tools\ai-project-index.php`.

## Project Direction and AI Handoff (2026-10-28)
OmniDragon CMS is the product name: an independent, configurable, modular MU Online website platform.
Keep existing component names, namespaces, configuration keys and upstream attribution during migration.
WebEngine / Commerce Core are migration sources, not required final host authority.
Read `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`, the complete vision,
delivery plan section 5, and project checkpoint before continuing project work.
Server profiles dissolve into custom draft creation: the reviewed, versioned,
activated draft becomes the sole compatibility authority, with no hidden profile
fallback. Existing profile support below is a behavior-preservation obligation
during conversion, not a mandate to retain profiles as runtime authority.
One responsibility, one authority: inventory differences/callers, preserve legitimate
behavior, unify contracts, migrate consumers, then retire duplicates. Multiple entry
points may share an operation; distinct security and responsibilities stay separate.
Historical documents under `C:\xampp\htdocs\docs\history\` are not current plans.
These are destination requirements, not claims that migration is complete.

## 1. Environment & Binary Fast-Path (Windows XAMPP)
Always use explicit binary paths from the workspace root `C:\xampp\htdocs`:
- **PHP CLI**: `C:\xampp\php\php.exe`
- **Node CLI**: `node`
- **Git CLI**: `& 'C:\Program Files\Git\cmd\git.exe'`
- **Search**: `.ignore` / `.cursorignore` / `.aiignore` / `.geminiignore` automatically exclude caches, binary images, vendor libs, DB dumps, and generated palette CSS. To read an excluded file, access it directly by path or run `rg --no-ignore` scoped to a specific subdirectory.

## 2. Fast Verification & Testing Commands (Use `dev/fast.php` First!)
During iterative development, **do not run the full release gate on every edit**. Use `dev/fast.php` for sub-second feedback:
```powershell
# 1. Run targeted unit + offline PHP/Node UI tests by keyword (<0.6s):
C:\xampp\php\php.exe dev/fast.php test workshop
C:\xampp\php\php.exe dev/fast.php test webshop,market
C:\xampp\php\php.exe dev/fast.php test guilds

# 2. Parallel PHP syntax lint on git-modified files (<0.2s):
C:\xampp\php\php.exe dev/fast.php lint

# 3. Auto-detect git-modified files, lint them, and run their matching tests (<1.0s):
C:\xampp\php\php.exe dev/fast.php changed

# 4. Run all 166 portable CommerceCore in-process unit suites (8,796 checks in ~4s, or filtered in ~0.1s):
C:\xampp\php\php.exe dev/fast.php unit
C:\xampp\php\php.exe dev/fast.php unit workshop

# 5. Instant module architecture map (routes, controllers, domain, templates, tests):
C:\xampp\php\php.exe dev/fast.php map

# 5b. SDK compatibility gate — refuses the legacy Commerce Core autoload and proves the
#     Webshop, Player Item Market, Workshop, OmniDragon Editor warehouse & inventory,
#     the commerce readiness, the project map and the deployment-derived commerce
#     candidate execute through the Omniversal SDK (~6s, 6 gates):
C:\xampp\php\php.exe dev/fast.php compat

# 6. The map itself: regenerate the AI index, or refuse it when it drifted:
C:\xampp\php\php.exe dev/tools/ai-project-index.php
C:\xampp\php\php.exe dev/tests/ai-project-index.php

# 7. Full pre-release gate (8,796 unit checks + 94 offline PHP/Node suites in parallel, ~60s):
C:\xampp\php\php.exe dev/fast.php all
C:\xampp\php\php.exe dev\verify.php
```

### CSS Palette & Frame Rebuild (Required after editing `templates/default/css/*.css`)
```powershell
C:\xampp\php\php.exe dev/tools/template-frames.php default
C:\xampp\php\php.exe dev/tools/template-palettes.php default
C:\xampp\php\php.exe dev/tests/template-frames.php
```

## 3. Architecture & Module Fast-Lookup
The **complete** lookup is [`docs/AI_FAST_MAP.md`](docs/AI_FAST_MAP.md) (every domain, its entry points, its
authority, its views, its fast command) and its machine-readable form
[`docs/ai-project-index.json`](docs/ai-project-index.json). The table below is only the
shortcut to the domains an AI touches most; the map is the authority.

| Feature / Domain | Public / Admin Controllers | Domain & Backend Services | Templates, CSS & JS | Fast Test Command |
| :--- | :--- | :--- | :--- | :--- |
| **Webshop** | `modules/usercp/webshop.php`, `admincp/modules/commerce_core/webshop.php` | `includes/backend/src/Commerce/Application/WebshopApplication.php`, `includes/backend/src/Commerce/Domain/Webshop/` | `templates/default/inc/webshop.php`, `templates/default/inc/commerce/`, `templates/default/css/commerce.css` | `C:\xampp\php\php.exe dev/fast.php test webshop` |
| **Item Market** | `modules/usercp/itemmarket.php`, `admincp/modules/commerce_core/market.php` | `includes/backend/src/Commerce/Application/MarketApplication.php`, `includes/backend/src/Commerce/Domain/Market/` | `templates/default/inc/item-market.php`, `templates/default/inc/market/`, `item-market.css` | `C:\xampp\php\php.exe dev/fast.php test market` |
| **Workshop** | `modules/usercp/workshop.php`, `admincp/modules/commerce_core/recipes.php` | `includes/backend/src/Commerce/WorkshopPage.php`, `includes/backend/src/Commerce/Application/WorkshopApplication.php` | `templates/default/inc/workshop.php`, `templates/default/css/workshop.css`, `admincp/js/commerce-recipes.js` | `C:\xampp\php\php.exe dev/fast.php test workshop` |
| **Character Market & Armory** | `modules/character-market.php`, `modules/character.php`, `admincp/inc/character-market-settings.php` | `includes/backend/src/Character/Market.php`, `Armory.php`, `PublicArmory.php`, `InventorySnapshot.php` | `templates/default/inc/character-exchange.php`, `character-profile-armory.php`, `character-exchange.css`, `character-armory.css` | `C:\xampp\php\php.exe dev/fast.php test gift-market,character-market` |
| **Guilds** | `modules/guilds.php`, `modules/usercp/guilds.php`, `modules/profile/guild.php` | `includes/classes/class.guilds.php`, `includes/backend/src/Database/Universal/GuildSchemaAdapter.php` | `templates/default/css/guilds.css`, `templates/default/js/guilds.js` | `C:\xampp\php\php.exe dev/fast.php test guilds` |
| **Rankings & Hall of Honor** | `modules/rankings.php`, `modules/newrankings.php`, `admincp/modules/newrankings_manager.php` | `includes/classes/class.newrankings.php`, `includes/backend/src/PublicSite/HomeRankings.php`, `RankingTicker.php` | `templates/default/inc/modules/home-rankings.php`, `newrankings.css`, `home-rankings.css` | `C:\xampp\php\php.exe dev/fast.php test ranking,honor` |
| **VIP, Votes, Gifts, Lottery, Siege** | `modules/usercp/vipshop.php`, `voteshop.php`, `giftcode.php`, `modules/lottery.php`, `castlesiege.php` | `includes/backend/src/Commerce/`, `Account/GiftCodes.php`, `Lottery/`, `CastleSiege/`, `SocialSharing/` | `templates/default/inc/commerce/`, `lottery.php`, `commerce.css`, `lottery.css`, `gift-code.css` | `C:\xampp\php\php.exe dev/fast.php test commerce,vip,lottery,gift` |
| **Universal DB & Server Profiles** | `admincp/inc/server-mode.php`, `admincp/inc/autodraft.php`, `install/install.php`, `install/kayito.php` | `includes/backend/src/Database/Universal/`, `includes/backend/src/Game/ServerModes.php`, `includes/config/*.tables.php` | `admincp/css/components/admin-configuration.css` | `C:\xampp\php\php.exe dev/fast.php test universal,server-mode` |
| **Omniversal SDK & readiness** | `admincp/inc/omnidragon.php`, `admincp/modules/backend.php` | `includes/backend/src/Omniversal/`, `Omniversal/Commerce/CommerceReadiness.php` | `admincp/css/components/admin-omnidragon.css` | `C:\xampp\php\php.exe dev/fast.php test omniversal,readiness` |

## 4. Non-Negotiable Domain Invariants & Commercial Standards
1. **Preserve Unrelated Local Changes**: Never run `git reset`, `git clean`, destructive checkouts, or global reformatting.
2. **MU Online Transactional Safety**:
   - **Offline Account Enforcement**: Verify `MEMB_STAT` / `ConnectStat = 0` inside the transaction before mutating characters, inventories, warehouses, or sensitive balances.
   - **Byte/Hex Integrity**: Preserve exact varbinary/hex item lengths (10/16/32 bytes per server profile), item serials, and 2D warehouse bin-packing rules.
   - **Multi-Profile Compatibility**: Support all configured server profiles (`igcn`, `xteam`, `spk`, `custom`, `igcn-s21`, `mudevs-s21`, `kayito97k`) via `ServerModes`, `UniversalDataAccess`, `GuildSchemaAdapter`, and `AccountSlotAdapter`.
3. **Commerce & Payment Integrity**: Preserve prices, currencies, VIP rules, cooldowns, webhook signature verification, idempotency keys, and transaction rollback semantics.
4. **No Live Side Effects**: Never hit live HTTP endpoints on the installed site (which can trigger automatic tasks), contact external payment/SMTP providers, or run live database migrations without explicit user authorization.
5. **Palette & Theme Compliance**: Use semantic CSS variables (`var(--gb-bg)`, `var(--gb-panel)`, `var(--gb-panel-2)`, `var(--gb-cyan)`, `var(--gb-blue)`, `var(--gb-line)`, `var(--gb-text)`, `var(--gb-muted)`, `var(--theme-frame-*)`) while keeping MU item rarity colors (Ancient cyan, Excellent green, Harmony gold, 380 purple) invariant across all 9 palettes.
6. **One Map, One Truth**: The AI map and its index are generated. Never hand-edit the generated block of `docs/AI_FAST_MAP.md` or `docs/ai-project-index.json`; change `dev/tools/ai-project-domains.php` and regenerate.
