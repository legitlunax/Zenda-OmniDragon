# Developer Tools & Offline Verification Guide (`dev/`)

## OmniDragon direction

For project work, follow `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md` and
delivery plan section 5. The destination is independent OmniDragon operation,
self-contained activated drafts replacing profile authority, and one authority
per responsibility after behavior/caller migration. Historical suite totals below
are illustrative, not current verification. Preserve legacy behavior during
conversion; test no-profile custom drafts and absence of hidden fallbacks.

Start with the root [AGENTS.md](../AGENTS.md) and [docs/AI_FAST_MAP.md](../docs/AI_FAST_MAP.md). All paths are relative to the workspace root `C:\xampp\htdocs`.

## 1. Fast Iteration Workflow (`dev/fast.php`)
Use `C:\xampp\php\php.exe dev/fast.php` for sub-second verification while developing:
- `C:\xampp\php\php.exe dev/fast.php test <keyword>` — Run matching CommerceCore unit tests and isolated PHP/Node fixtures in parallel (`<0.6s`).
- `C:\xampp\php\php.exe dev/fast.php unit [keyword]` — Run CommerceCore in-process unit suites (`tests/CommerceCore/Unit/*Test.php`).
- `C:\xampp\php\php.exe dev/fast.php lint [paths...]` — Parallel `php -l` syntax check on git-modified or specified PHP files (`<0.2s`).
- `C:\xampp\php\php.exe dev/fast.php changed` — Lint git-modified PHP files and run their corresponding test suites (`<1.0s`).
- `C:\xampp\php\php.exe dev/fast.php map [module]` — Display routes, controllers, backend classes, views/CSS, and tests for any module.
- `C:\xampp\php\php.exe dev/fast.php clean-cache` — Purge ephemeral session and profile cache files under `includes/cache/`.
- `C:\xampp\php\php.exe dev/fast.php all` — Run all 37 CommerceCore unit suites (2,651 checks) + all 67 reviewed offline PHP & Node suites.

## 2. Regression Runners
- **Commerce Core Unit Runner**:
  `C:\xampp\php\php.exe tests/CommerceCore/run.php [--workshop] [--filter=<name>] [--keep-going]`
- **Website Offline Regression Runner**:
  `C:\xampp\php\php.exe dev/run.php --offline [--node] [--list]`
  Runs the 48 reviewed PHP fixtures and 19 Node DOM/vm fixtures in parallel without touching installed configuration, live MSSQL, or HTTP servers.

## 3. Core Engineering Rules
- Keep `Kernel`/`Container`, autoloader (`includes/backend/autoload.php`), legacy class map, and entry points intact.
- Controllers handle requests; application/domain services coordinate use cases; repositories/gateways own persistence; templates receive prepared data.
- Retain PHP 7.4+ and Windows/XAMPP/MSSQL compatibility, cursor cleanup (`closeCursor()`), transaction ownership, and legacy `false`/`null` return contracts where expected by callers.
- Never test with real player accounts or production databases. Never expose secrets, credentials, or operational log contents.
