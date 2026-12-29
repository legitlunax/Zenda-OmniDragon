# Commercial setup and white-labeling

## Scope and verified architecture

Project root: `C:\xampp\htdocs`. This change extends the existing product, not a second installer or settings database. No SQL migration is required and no game tables are modified by the branding workflow.

| Capability | Status before this change | Implementation / authority |
| --- | --- | --- |
| Setup entry and staged wizard | Existing | `C:\xampp\htdocs\install\index.php` redirects to `install.php`; `loader.php` isolates setup from normal scheduled work. |
| Private setup authorization | Updated | `C:\xampp\htdocs\install\lib\SetupAccess.php`: session-specific filesystem ownership proof, revocable sessions and exclusive mutation leases; legacy credential helpers are not a web authorization path. |
| Install/reconfigure/recovery | Partial | `C:\xampp\htdocs\install\install.php`; fresh mode on installed configurations requires filesystem ownership and explicit backup confirmation. Reconfiguration is the existing upgrade/schema-preparation path, not a new release updater. |
| Prerequisites | Partial | Existing blocking checks in `loader.php`; new `SetupReadiness.php` adds deployment warnings, not automatic TLS configuration. |
| Connections/profiles | Existing / partial transport controls | `SetupRuntime.php`, `SetupDetection.php`, backend `Game\ServerModes`, legacy `class.database.php`. Existing sqlsrv/ODBC/dblib behavior is preserved; explicit encryption/certificate controls remain a release gap. |
| CMS schema preparation | Existing | `SetupSchema.php`, reviewed SQL manifest, optional `SetupKayitoSchema.php`; see `C:\xampp\htdocs\install\SCHEMAS.md`. Do not select game-affecting features without explicit review. |
| Administrator identity | Existing | `SetupAccounts.php`, `Game\PasswordCodec`, existing MU accounts and JSON `admins` permission map. No second password store or default production login. |
| Config persistence/backups | Partial | `SetupConfig.php`: revisions, config locks, backups, rollback. Private credentials are now included in backups and restored on ordinary write failure. |
| Site identity/SEO/social links | Existing | `webengine.json`, `SiteBranding`, `PublicSite\Seo`, Website Settings. Existing attribution remains. |
| Palettes/visitor choices | Existing | `PublicSite\Palettes`, `templates\default\css\palettes.json`, CSS variables, `preferences.js`. |
| Managed brand images | Missing | `PublicSite\BrandAssets`, `PublicSite\Branding`, existing Website Settings includes `website_branding.php`. |
| Settings stale-save protection | Missing for Website Settings | `Config\Repository` revision verification under its existing config lock. Other legacy config screens are not globally converted. |
| Brand preview/reset | Missing | Workspace uses the same validation for preview and publish; reset is server-confirmed and clears only managed branding. |

### Source of truth

* `C:\xampp\htdocs\includes\config\webengine.json` remains authoritative for `server_name`, `website_title`, SEO, public URL, social links, `template_color_scheme`, new `brand_accent`, and `brand_assets` references.
* Deployment credentials remain in existing private configuration/environment overrides. Environment values take precedence. `Config\Repository` now recognizes the same connection override keys as `SetupRuntime`, including third/web database topology.
* New `brand_assets` is a map of `logo`, `favicon`, `background` to generated `{filename,width,height}` records. It contains no absolute filesystem paths, uploads, credentials, or arbitrary URLs.
* `brand_accent` is blank or six-digit hex. It uses existing `--gb-blue`, `--gb-cyan`, and button text variables. No duplicate palette catalog is created.
* `C:\xampp\htdocs\assets\brand` contains immutable hash-named PNGs, not settings. References publish through the existing atomic `webengine.json` replacement.
* `website_logo_url` remains backward compatible. A valid managed logo takes precedence; clearing managed branding restores the legacy URL or active-theme logo.
* Visitor palette selection stays in the existing browser preference mechanism. A saved valid visitor palette wins over a changed administrator default. Clearing browser preferences follows the new default. A custom global accent intentionally overrides primary controls across palettes; logout selectors are not changed.

## Administrator workflow

### Fresh installation

1. Back up any existing deployment; configure the supported SQL PDO driver and private directory access before exposing setup.
2. Open the existing `/install/` path under the site's subdirectory. Download the session-specific ownership file, upload it using server access to includes/config/setup-ownership.txt, and verify it; see `C:\xampp\htdocs\install\README.md`.
3. Complete readiness, connection testing/profile detection, reviewed CMS schema selection, currency review, administrator selection and final identity review.
4. Resolve blocking errors. Warnings explain HTTPS, image capability, request-size, SQL transport and privilege considerations. Setup does not infer TLS from untrusted forwarded headers.
5. Complete setup and sign in with the selected MU account. Browser setup grants are revoked by the existing completion flow. Optionally create includes/config/setup-file-access.disabled when setup is not needed.
6. Open AdminCP → Website Settings. Set server identity, public URL including any subdirectory, SEO, social/community links, active template and default palette. Save these fields before using the separate branding publisher.

### Managed branding

At **Brand assets & accent**, optionally set a hex accent and choose **one** replacement file per submission. The existing AdminCP request guard caps the entire request at 2 MiB, so this workflow uses a 1 MiB per-file budget rather than weakening that guard.

* Logo: PNG/JPEG/WebP, up to 2048×2048 and 2,097,152 pixels.
* Background: PNG/JPEG/WebP, up to 4096×2160 and 8,388,608 pixels.
* Favicon: square PNG, 16–512 pixels. ICO, SVG, animated GIF and arbitrary remote ingestion are not supported.
* PHP upload status, real uploaded-file origin, actual bytes/size, Fileinfo MIME, image metadata, dimensions, memory budget and decoding are checked. Every accepted image is re-encoded as PNG; browser filenames/types do not select storage names. Keep PHP/GD patched: decoding is not a substitute for a maintained image library.

**Preview** validates and shows a sample plus image previews without writing files or configuration. It is not an iframe/live public-site preview. Browsers clear file inputs after a response: reselect replacement files before **Publish branding**. **Cancel** reloads published state. **Reset managed branding** requires confirmation and clears only the managed references/accent, not identity, palette, legacy URLs or files.

Publishing writes normalized immutable files first, then switches configuration under its existing lock and revision check. Failed replacement leaves the previous published reference active. A failed config write can leave an unreferenced immutable file, but not a broken active reference. Files are intentionally not deleted through AdminCP, preventing deletion of shared/history references. Retain them for rollback; any future garbage collection must inspect references and backups under a maintenance window.

The default template resolves branding through `SiteBranding`. Missing managed images fall back to bundled/legacy assets. Hash filenames invalidate caches without query manipulation and respect `__BASE_URL__` subdirectories. Only the deployed default theme exists in this checkout; third-party themes must call `SiteBranding::asset()` / `style()` rather than read JSON independently.

### Updates, repair and recovery

Installed configurations can select fresh-install mode after current filesystem ownership verification and explicit backup confirmation; this is additive setup, not a database wipe. Use the existing reconfiguration flow for reviewed schema additions or connection changes and recovery for administrator repair. Neither deleting the stock `password.lock` nor hiding the setup UI supplies authorization: a fresh server-file ownership proof and a current grant are still required. This release does not add a separate irreversible installation lock or replace reusable-license recovery policy.

Before reconfiguration back up configuration **and private credentials**, CMS database contents and active assets. Setup backups now include `environment.json` when private credentials existed. Backups are sensitive and must never be publicly served. Restore the matching shared config and private credential snapshot together under maintenance, then revoke existing recovery grants. Do not copy a backup credential file into a public assets directory.

Setup attempts are serialized by existing `SetupAccess` leases and JSON writes by configuration locks. Ordinary configuration-write failures restore changed JSON/private secrets. This is not a distributed transaction across SQL, filesystem and account password changes, and abrupt process termination/power loss across multiple renames is not crash-atomic. Review the existing setup retry flow before retrying interrupted SQL work. SQL DDL backup/rollback limitations remain documented in `install\SCHEMAS.md`; brand publishing introduces no DDL.

## Deployment requirements

Apache/XAMPP: permit the bundled access-control rules with appropriate `AllowOverride`, keep private `includes` denied, and allow the PHP service identity to write only the required config/cache/log/brand directories. Never use world-writable permissions. `assets\brand\.htaccess` allows only hash PNG filenames, disables execution/directory listing, and adds static-image headers. `Options`/`Require`/`SetHandler` must be supported by the actual host; verify with an HTTP request, not merely file existence.

For nginx/IIS, `.htaccess` is not enforcement. Before enabling uploads configure an equivalent static-only allowlist for `/assets/brand/`, deny hidden/temp files and scripts, set PNG content type and `nosniff`, and deny public access to `includes`, config backups and private session data. These configurations have not been tested here; do not advertise them as certified deployment targets. Restrict PHP handler matching to PHP files, not arbitrary uploaded PNGs.

Enable GD and Fileinfo for uploads. Set `upload_max_filesize` at least 1 MiB and `post_max_size` at least 2 MiB; retain the AdminCP 2 MiB overall guard. Ensure enough process memory for the documented pixel budgets. HTTPS and encrypted database transport must be validated in staging; the legacy database facade does not yet expose explicit certificate/encryption controls.

Back up `webengine.json`, `private`, active assets and CMS databases. Branding portability requires both references and their matching immutable asset files. Do not export recovery credentials or production database secrets with a customer branding package.

## Localization and audit

Workspace strings use the existing `public.branding` catalog in `C:\xampp\htdocs\includes\languages\en\public.php`, with existing installed-language fallback/overrides. New translated catalogs beyond English are not supplied. Validation messages follow existing backend English-message conventions. Publication/reset records use the existing backend audit logger and contain trusted event/reset metadata, not passwords, upload bytes or tokens. Audit failure is reported explicitly after publication; it does not falsely report a rollback.

## Acceptance and verification

Isolated tests:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\white-label.php'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\white-label-admin.php'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\reusable-setup-security.php'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\setup-wizard.php'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\tests\CommerceCore\run.php'
```

The tests use synthetic configurations/databases and owned temporary files. They do not claim live browser, real multipart-upload, SQL Server TLS, deployed Apache permissions or production upgrade validation. Existing setup fixtures were updated to assert private-secret storage rather than expect plaintext shared credentials; fresh-install scenarios on an already-installed fixture now assert denial without confirmation and successful additive setup with confirmation.

Remaining release acceptance: real browser keyboard/mobile/palette checks, successful multipart upload with real admin sessions, static-file server enforcement, production PHP support policy, explicit SQL transport options, deployment-specific DDL guarantees, full translation review and fresh database staging installation/upgrade/recovery. The installed configuration has not been rewritten or validated by bootstrapping live services during these isolated checks.

### Observed verification for this implementation

The final rerun completed with no failing suites in this scoped selection:

| Fixture under `C:\xampp\htdocs\dev\tests` | Passed checks |
| --- | ---: |
| `white-label.php` | 51 |
| `white-label-admin.php` | 13 |
| `reusable-setup-security.php` | 93 |
| `setup-wizard.php` | 105 |
| `commercial-branding.php` | 72 |
| `reusable-setup-schema.php` | 549 |
| `setup-accounts.php` | 144 |
| `setup-detection.php` | 223 |
| `setup-currencies.php` | 95 |
| `admin-security.php` | 86 |
| `admin-config-ux.php` | 124 |
| `visitor-mode.php` | 244 |
| `navbar-account-actions.php` | 35 |
| `lottery-ui.php` | 48 |
| `admin-vipshop-workspace.php` | 208 |
| `vip-configuration-sql.php` | 23 |

Each PHP fixture was run as `& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\<fixture>'`. `& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\tests\CommerceCore\run.php'` passed 2,340 checks across 31 isolated suites. `& 'C:\Program Files\nodejs\node.exe' 'C:\xampp\htdocs\dev\tests\site-experience-ui.js'` passed 20 shared-control checks.

All 19 changed/new PHP files passed `php.exe -l`. Scoped `git diff --check -- <changed PHP paths>` returned no whitespace errors. Read-only JSON syntax parsing passed for installed `webengine.json`, `navigation.json`, and `ui.json`; this is not semantic or live database configuration validation. `C:\xampp\htdocs\dev\run.php` was not modified by this work: its pre-existing diff remains 12 additions / 2 deletions.

Initial runs exposed fixture assumptions about shared credentials, missing header autoload/view data, missing revision support in the fake repository, and fresh mode being used for installed sites. Fixtures were updated to assert the intended private-secret and installed-mode behavior rather than weaken production protections. The security fixture also exposed unequal setup/runtime environment key lists; those are now aligned.

### Ownership access workflow update

Web setup now requires a session-specific downloaded file placed at `includes/config/setup-ownership.txt` using server filesystem access. Reloading the locked page rotates its 256-bit challenge; active setup requests retain their verified grant. Proofs expire after 15 minutes, successful verification removes the file, and only its SHA-256 hash is retained in setup access state. Fresh installation on installed sites requires explicit backup confirmation and preserves existing configuration/data. See `C:\xampp\htdocs\install\README.md` for the current access and disable workflow. Earlier counts above are historical; the ownership update passed 22 dedicated checks, 111 standard wizard requests and 45 Kayito wizard requests.