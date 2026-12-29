# OmniDragon CMS

OmniDragon CMS is a commercial web platform and transactional commerce suite for **MU Online** servers, originally based on WebEngine CMS and extensively modernized with a modular service backend, **Commerce Core**, and a **Universal Multi-Database Compatibility Architecture**.

- **Author / Lead Engineer (Modernization, Modular Backend, Universal DB & Commerce Core):** Gonzalo Ciocca
- **Commercial & Professional Contact:** gonzalo.ciocca@hotmail.com
- **Upstream Base:** WebEngine CMS by Lautaro Angelico ([LICENSE-WebEngine.txt](LICENSE-WebEngine.txt))

The [native Control Center entry](native/README.md) provides a bounded login,
download-visibility and logout workflow using shared guarded services. Its real
browser and clean-package evidence, plus remaining SQL Server and installation
requirements, are recorded in the [first delivery register](docs/OMNIDRAGON_FIRST_DELIVERY.md).

---

## Value Proposition & Problem Solved

Operating a MU Online server across different emulator generations (from classic 0.97d/0.97k/0.99b to Season 6, Season 18, and Season 21) traditionally forces server owners to maintain brittle, emulator-specific website forks where binary item formats, character slot counts, reset columns, and currency tables frequently break or corrupt player data.

This platform solves that problem by providing an **out-of-the-box commercial website and transactional economy** that:

1. **Adapts dynamically to 11+ SQL Server database schemas** (`DarksTeam`, `Kayito97k`, `MuDev99b`, `KGEmu`, `MatrixEmu`, `MSPro`, `MuOnline31`, `MuOnline97D`, `SPK`, `ssemu`, `MuDevS21`) via live `sys.*` catalog discovery and capability probing.
2. **Protects gameplay invariants fail-closed**: enforces 4-rule account disconnect verification (`MEMB_STAT` / `ConnectStat` + offline attack/store tables) and row-level SQL locks (`UPDLOCK, HOLDLOCK`) before mutating characters, inventories, vaults, or balances.
3. **Preserves byte-exact binary item integrity**: supports 10-byte, 16-byte, 25-byte (Season 21), and 32-byte `varbinary` item layouts with explicit write-certification gates and reviewed serial allocation contracts.
4. **Delivers a cohesive player and administrator experience**: responsive templates (`default` and `GlobalMu`), 8-language localization (`en`, `es`, `pt`, `ru`, `cn`, `ja`, `vi`, `hi`), white-label AdminCP branding, and idempotent payment webhooks.

---

## Architecture Overview

The repository combines a legacy-compatible entrypoint layer with a modern, dependency-injected service kernel and an isolated transactional commerce engine:

- `includes/backend/src/`: Modular application kernel (`Kernel`, `Container`, `Router`, `Events`), `Universal` database discovery/capability gateway, account workflows, character services, Castle Siege, Lottery, Discord linking, social sharing, and payment gateways.
- `includes/commerce-core/`: Self-contained transactional engine (`ZendaMod\CommerceCore`) powering the Global Item Catalog, Webshop, Player Item Market, Item Workshop (crafting/upgrade recipes), Multi-Warehouse, and schema diagnostics.
- `includes/classes/`: Legacy compatibility facades (`Account`, `Character`, `CharacterPanel`, `Guilds`, `NewRankings`, `SupportTickets`, `VoteShop`, `SiteBranding`) that preserve backwards compatibility while delegating domain rules to typed backend services.
- `modules/` & `admincp/`: Public/UserCP controllers and the central administration panel, separating request handling from persistence and rendering.
- `native/`: Opt-in public entry, responsive download-library Control Center and bounded dependency manifest; private operator composition is explicit.
- `templates/default/` & `templates/GlobalMu/`: Theme layouts, modular CSS palettes, and progressive-enhancement JavaScript components.
- `dev/` & `tests/CommerceCore/`: Isolated offline test runners, synthetic SQL fixtures, and DOM/JS verification suites.

```mermaid
flowchart LR
    Req["HTTP / CLI Request"] --> Ctrl["Controller<br/>(modules/ or admincp/)"]
    Ctrl --> Kernel["Backend Kernel & Services<br/>(includes/backend/src/)"]
    Ctrl --> CCore["Commerce Core API<br/>(includes/commerce-core/)"]
    Kernel --> Univ["Universal Data Gateway<br/>(SemanticMapper & CapabilityRegistry)"]
    CCore --> Adapter["MSSQL Schema & Item Codec Adapters<br/>(10B / 16B / 25B / 32B)"]
    Univ --> SQL[("Microsoft SQL Server<br/>(Game, Account & Website DBs)")]
    Adapter --> SQL
```

### Representative Transactional Flow

`Request → Controller → Service → Repository/Adapter → SQL Server`

1. **Request & Identity Guard:** The controller validates session identity, CSRF tokens, and request rate limits via `Kernel::identity()` and `RateLimiter`.
2. **Application Service:** The use-case service (e.g., `WebshopApplication`, `MarketApplication`, `Lottery\Service`, `Character\Market`) validates domain inputs and checks active feature capabilities.
3. **Offline & Ownership Verification:** Before any mutation, `MssqlOnlineStatusVerifier` or `ServiceRepository::offline()` verifies within the active SQL transaction (`UPDLOCK, HOLDLOCK`) that the account is disconnected and not running an offline attack/store session.
4. **Repository / Binary Codec Adapter:** Currency adjustments use compare-and-set / locked ledger queries (`CreditCurrencies`), and item deliveries encode validated hex payloads through the deployment's certified `ItemCodecInterface`.
5. **Commit or Full Rollback:** Audit records and gameplay state commit atomically on the owning connection; any validation or persistence error rolls back the entire transaction cleanly.

---

## Getting Started

### Prerequisites

- Apache with `mod_rewrite` and `.htaccess` overrides enabled, or equivalent web-server routing and access rules.
- PHP 7.4 or PHP 8.2. The shared source is syntax-linted and offline-tested on PHP 7.4.33 and PHP 8.2.12; see `docs/PHP_COMPATIBILITY.md` for the verification matrix and deployment requirements.
- Microsoft SQL Server with your MU game database and an account database if your server uses two databases.
- PHP PDO with a compatible SQL Server driver: `sqlsrv`, `odbc`, or `dblib`.
- PHP JSON, OpenSSL, cURL, SimpleXML, and mbstring extensions.
- Write access for the website's configuration, cache, log, and plugin directories, as checked by the installer.
- The supplied `license.lic` file and the exact hostname authorized by your commercial license.
- An existing, unblocked MU account to assign as the website Owner.

The package includes its PHP license-verification libraries. No PHPBolt loader or build tools need to be installed on the hosting server.

### Installing

1. Back up your website files and MU databases before installing or updating.
2. Extract the package into your website's web directory. Keep hidden files such as `.htaccess`, the bundled libraries, and `license.lic` in their supplied locations.
3. Point the licensed hostname to that directory and use HTTPS for the public website. Keep `includes/`, private configuration, logs, and `license.lic` protected from direct web access. For Apache, allow the included `.htaccess` rules; configure equivalent rules on other web servers.
4. Open `https://your-domain.com/install/`, replacing the hostname and including your installation subfolder if applicable. Commercial packages must be opened under their licensed hostname. Local testing requires a license issued for `localhost` or your chosen local hostname.
5. On the access screen, select the same `license.lic` file supplied with the package. The commercial installer uses this file to authorize setup; no separate setup key is required.
6. Choose the installation workflow and resolve the server requirements. Configure your SQL connection, game-server profile, password format, and account length limits to match your DataServer. Selecting a password format does not convert existing player passwords.
7. Review and install the required website table groups. Configure only currencies supported by your database, then review the store and reward bindings. Setup adds website tables; it does not replace your game database or move player balances.
8. At the final review, select your existing MU account as Owner. Leave password fields blank to keep its password, or follow the installer's requirements for a reset. Save the configuration and finish setup.
9. Sign in at `/admincp/`. Set your website name, public URL, logo, server information, SMTP, and enabled modules. Review game-server mappings, currencies, VIP destinations, and payment settings before enabling related features.
10. **After installation is complete, remove the entire `install/` directory from the deployed website. Do not leave it on the public server.**

### Kayito 0.97k

Use your existing Kayito database for both website connections. Before selecting the **Kayito 0.97k** profile, run `php install/kayito.php --plan --source MuOnline97k` with your native database name. The command reads schema metadata and prints SQL; review and apply it to that same database, then complete the normal installer's website table setup. It adds only `WEBENGINE_*` account objects, including a stable website ID and account view, and keeps native table definitions unchanged.

The command uses installed SQL settings or process environment variables `KAYITO_SQL_HOST`, `KAYITO_SQL_PORT`, `KAYITO_SQL_USER` and `KAYITO_SQL_PASSWORD`. Set `WEBSITE_LICENSE_HOST` to your licensed hostname for commercial CLI commands. Match your JoinServer password mode and limit account/password lengths to 10. Character services, character transfers and native inventory previews are supported. Stock Kayito has no Castle Siege, Gens, master progression or modern cash shop; native item creation is unavailable. Configure currencies only against tables your server supports.

### Important Installation Caution

**The installer can change database connections and website settings, add website tables, and recover Owner access. Remove `install/` immediately after use, including after maintenance or recovery.** Completing setup or locking its browser session does not remove the directory. Keep a private copy of the package if you need to restore the installer for authorized maintenance; remove it again afterward.

Keep `license.lic` private and intact. It is required to run the commercial website and also authorizes setup when the installer is present. Do not delete it when removing `install/`.

---

## Configuration and Maintenance

- Use AdminCP to configure the website, modules, currencies, rewards, and payment providers. Replace sample content and links with your own server information.
- Keep payment providers disabled until their credentials, webhook URLs, signatures, and test delivery have been verified.
- Automatic tasks run through the website's scheduler. Review their settings and monitor their results in AdminCP.
- Keep backups of files and databases before updates. Retain your installed configuration and use an update package compatible with your licensed website.
- For commercial CLI commands, set `WEBSITE_LICENSE_HOST` to the licensed hostname before running PHP (see `.env.example`).

---

## Verification & Testing Environments

The repository provides high-speed developer verification and separates testing into explicit tiers so offline suites never touch live SQL Server databases, installed configurations, or external payment gateways:

1. **Sub-Second Fast-Path Verification (`dev/fast.php`):**
   ```bash
   # Targeted unit + offline PHP/Node UI tests by keyword (<0.8s):
   php dev/fast.php test zenda-editor
   php dev/fast.php test guilds,market,character
   php dev/fast.php test workshop

   # Parallel PHP syntax lint on git-modified files (<0.3s):
   php dev/fast.php lint

   # Auto-detect git-modified files, lint them, and run matching tests (<1.0s):
   php dev/fast.php changed

   # CommerceCore in-process unit suites (5,000+ checks in ~2s, or filtered in ~0.1s):
   php dev/fast.php unit
   php dev/fast.php unit workshop

   # Full pre-release gate (CommerceCore 5,000+ checks + 67 offline PHP/Node suites in parallel, ~22s):
   php dev/fast.php all
   ```

2. **Reviewed Offline Baseline (Memory & Isolated Fixtures Only):**
   ```bash
   php dev/run.php --offline --list
   php dev/run.php --offline
   php dev/run.php --offline --node
   ```

3. **Commerce Core Isolated Unit & Cross-Database Matrix Suite:**
   ```bash
   php tests/CommerceCore/run.php --keep-going
   ```

4. **Unit-Only & Optional Non-Production SQL Integration Suites:**
   ```bash
   php dev/run.php --unit-only
   ```
   SQL integration suites (`*-sql.php`, `--integration`) require a designated non-production SQL Server instance and write exclusively to connection-local `#temporary` tables.

---

## Engineering Decisions & Known Limitations

- **Backward Compatibility vs. Modernization:** Legacy global helpers (`config()`, `mconfig()`, `lang()`) and `includes/classes/class.*.php` entrypoints are intentionally preserved so existing templates and plugins continue to work, while core business rules live in `WebEngine\Backend\*` and `ZendaMod\CommerceCore\*`.
- **Fail-Closed Binary Mutations:** Reading and previewing items works across all detected item codecs (10B, 16B, 25B, 32B), but writing binary items into native `Character` or `warehouse` columns requires explicit administrator format approval (`format_verified`) and a reviewed serial allocation contract.
- **External Infrastructure Requirements:** Live payment checkouts (PayPal, MercadoPago, Tebex, Paymentwall, Xsolla), Discord OAuth2 linking, SMTP email delivery, and live SQL Server transactions require external provider credentials and infrastructure not invoked during offline test runs.

---

## License, Attribution and Support

- **Modernization, Modular Backend, Universal Multi-Database Architecture & Commerce Core:**
  Engineered by **Gonzalo Ciocca** (<gonzalo.ciocca@hotmail.com>).
- **Commercial License:**
  This commercial edition uses a permanent Ed25519-signed license for its authorized hostname. Additional hostnames and WWW aliases require the appropriate license. Contact your website supplier for installation support, compatible updates, or a license change; do not edit the signed license file.
- **Upstream & Third-Party Notices:**
  WebEngine CMS was created by **Lautaro Angelico**. Its MIT notice is included in [LICENSE-WebEngine.txt](LICENSE-WebEngine.txt). Bundled libraries, including PHPMailer, Bootstrap, jQuery, reCAPTCHA, sodium_compat, and random_compat, retain their own copyright and license notices. The commercial edition and third-party resources remain subject to their respective terms.
