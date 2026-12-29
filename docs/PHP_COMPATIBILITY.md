# PHP 7.4 and PHP 8.2 compatibility

The same application source supports PHP 7.4 and PHP 8.2. No version-specific
checkout, pricing, inventory, authentication, or transaction implementation is needed.
Compatibility is not a claim of upstream security maintenance for an older PHP release.

## Deployment

- Install extensions compiled for the hosting PHP version and architecture. Do not
  copy PHP 8.2 extension DLLs into PHP 7.4 (or the reverse).
- Required setup extensions: PDO, JSON, OpenSSL, cURL, SimpleXML, and mbstring,
  plus a PDO SQL Server transport (`sqlsrv`, `odbc`, or `dblib`). Image upload
  validation also needs fileinfo; image processing needs GD when enabled.
- Verify the web-server PHP version, not just `php -v`: web and CLI can differ.
- Deploy the corrected application files together, including
  `includes/commerce-core/Api/CommerceFailure.php`,
  `includes/commerce-core/Application/IdempotencyKey.php`,
  `includes/commerce-core/Application/WebshopApplication.php`,
  `includes/backend/src/Modules/CommerceModule.php`, and
  `includes/backend/src/Database/Universal/GuildSchemaAdapter.php`.
- Preserve installed private configuration and player data. No database migration
  is required by these compatibility changes. If OPcache does not revalidate file
  timestamps, use the hosting provider's PHP worker restart procedure after deployment.
- Do not repeat a failed checkout before checking its order history and vault:
  a receipt-rendering failure can occur after the transaction has committed.

## Repeatable offline verification

Run these commands with **each** target PHP CLI. Replace `php` with its absolute
binary path. For example, the local PHP 8.2 binary is `C:\xampp\php\php.exe`.

```text
php C:\xampp\htdocs\dev\tests\php-compatibility.php --lint
php C:\xampp\htdocs\dev\fast.php unit
php C:\xampp\htdocs\dev\fast.php test webshop,workshop,commerce-page-errors,account-workflows
php C:\xampp\htdocs\dev\tests\catalog-product-form.php
php C:\xampp\htdocs\dev\fast.php all
```

The compatibility fixture scans PHP application, installer, template, tool, test,
and bundled-library files, excluding runtime/cache/private/generated directories.
Independently-versioned packages that share the workspace but are not application
source are excluded only when they declare their own PHP floor above 7.4 in their
`composer.json`; such a package is verified by its own toolchain and contract
tests instead. `OmniDragon_UI_Kit` is currently excluded on that basis and is not
loaded by the application.
With `--lint`, it lints every scanned file using the running interpreter. It also
checks common PHP 8-only tokens/APIs and exercises idempotency input, guild role
mapping, and commerce error boundaries. It is included in the reviewed offline
runner; that normal run omits the slower full syntax scan.

This lightweight guard is not an exhaustive PHP language/API compatibility analyzer.
Actual execution on both runtimes remains required. Standalone compatibility
attributes such as `ReturnTypeWillChange` and `SensitiveParameter` remain intact:
PHP 7.4 treats those lines as comments.

## Verification scope (October 25, 2026)

- PHP 7.4.33 and PHP 8.2.12: all scanned PHP files pass syntax lint, and all 54
  Commerce Core unit suites pass (5,215 checks).
- Webshop integration, Workshop rendering, account workflows, database-error
  handling, and commerce page-error fixtures execute on both runtimes.
- The full `dev/fast.php all` release gate passes on both runtimes: all 54
  Commerce Core unit suites and all 75 approved offline PHP/Node fixtures.
- The calendar fixture `dev/tests/events.php` uses temporary synthetic settings
  and a fixed clock, with 61 checks including midnight and daylight-saving cases.
  It neither reads nor changes the installed calendar configuration.
- Live MSSQL, SMTP, payment providers, and web-server deployment are not exercised
  by offline verification. Hosting-specific extension/configuration problems still
  require sanitized evidence from the deployed environment.
