# Custom WebEngine setup and recovery

This replaces the stock WebEngine 1.2.5 installer with a reusable setup for this custom website. Keep the complete `install/` folder with the custom application source, including `includes/backend`, the deployed mapping files and normal feature configuration. The installer bundles the reviewed SQL schemas; it does not need the `dev/` tools on a deployed server. Original WebEngine CMS is copyright Lautaro Angelico and licensed under the repository's MIT license.

## Setup access: download and verify ownership

### Clean deployment and changed credentials

Setup now supplies its own minimum defaults when website configuration or its default
template is missing. Cleared database names and credentials are entered in the connection
form; no particular game database name or SQL username is required. Newly entered
credentials take precedence over saved private credentials; `WEBENGINE_*` environment
variables remain authoritative. Blank password fields retain a saved password. Changes
to private credentials during a wizard invalidate its revision snapshot: start over.
The game database and native game tables still must exist; setup does not create a
game server database or invent a password salt.

### Recreate website tables (destructive)

On the schema step, expand **Destructive: recreate all website tables**, select its
checkbox and type `RECREATE WEBSITE TABLES`. This rebuilds every bundled website
schema group, not just the checked groups. It deletes website balances, orders,
payment evidence, delivery queues and audit history. Back up SQL independently and
resolve pending payments, deliveries and market escrow before proceeding. Never use
this as routine maintenance. Native account, character, warehouse and guild tables
are not dropped. Custom mappings outside the website table namespace are rejected.
Internal website foreign keys are removed inside the same transaction; external
references block the operation. Failed creation/verification rolls back the rebuild.

### Clear sensitive deployment configuration

The **Open sensitive-data cleanup & maintenance** button is visible at the top of
every unlocked installer page, above connection errors. It opens a dedicated screen
at `/install/install.php?maintenance=1` which bypasses configuration parsing and SQL.
If setup is locked, verify filesystem ownership first; no SQL credentials are needed.
Cleanup creates `includes/config/setup-maintenance.lock` before changing settings.
The shared application bootstrap returns a local HTTP 503 maintenance page while
this marker exists, before loading application configuration or opening SQL. Setup
itself remains accessible. Successful setup completion removes the marker. Do not
remove the marker manually while credentials are cleared.

After ownership verification, expand **Clear sensitive deployment configuration** and
type `CLEAR SENSITIVE DATA`. This runs before configuration/database initialization,
so even malformed website JSON can be reset. It clears credential-like fields from
configuration JSON and JSON defaults, resets VIP Shop, Vote Shop and Commerce Core
configuration, removes private environment credentials, setup backups and setup
sessions, marks the website uninstalled and inactive, and locks setup. It makes no
SQL connection. Verify a fresh ownership file to configure the installation again.

This is **not a complete distribution anonymizer or secure disk erasure**. It does not
clear SQL player passwords/data, process environment variables, PHP/XML configuration,
logs, unrelated backups, external provider data or arbitrary custom sensitive fields.
Review those separately before sharing files. No secret-bearing recovery backup is
created by this operation. Filesystem failure can leave a partially cleared deployment;
correct permissions and repeat cleanup. Existing local configuration is not cleared
merely by installing these code changes.

No setup password, pasted key, license upload, or initial CLI activation is required. Commercial packages still pass their existing product/license entry gate; the ownership proof does not replace or bypass that gate.

1. Open this website's `/install/` path in one browser tab.
2. Download `setup-ownership.txt` using the installer button.
3. Using SFTP, your hosting file manager, or local filesystem access, place that exact file at `includes/config/setup-ownership.txt` under this deployment. On this checkout that is `C:\xampp\htdocs\includes\config\setup-ownership.txt`. Overwrite an older file with the same name. Do not place it in the public document root and do not upload it through a website form.
4. Return to the same tab and select **Verify ownership & continue**.

The filename stays fixed; each locked-page GET/reload generates a new random 256-bit challenge. The download and verification POSTs use the current session's challenge so downloading does not invalidate it. Challenges expire after 15 minutes. Reloading, switching browser sessions, or using an old download requires a new download/upload. Active authorized wizard requests do not rotate the proof. Successful verification deletes the local proof and persists only its SHA-256 hash plus revocation state; the pending token resides in the private PHP session. Never upload a proof supplied by another person.

Verification reads only the fixed local private path, rejects symlinks and mismatched contents, and fails closed if proof removal fails. Strict cookies, CSRF, inactivity expiry and exclusive mutation locks remain enabled. Completion or Lock setup revokes browser grants; the next setup requires another file. Another successful ownership verification revokes earlier grants. With one fixed filename, concurrent operators must coordinate uploads.

Keep `includes/` inaccessible over HTTP and the session directory private. Use HTTPS for remote setup. This mechanism proves write access to a sensitive server directory; it does not protect against a compromised hosting account, arbitrary server-file writes, malicious extensions, or a compromised server. A hash alone is not a general installation security guarantee.

## Optional server-side disable control

Create `includes/config/setup-file-access.disabled` to disable file-based setup and revoke access for active sessions. Remove it to allow fresh ownership verification. The optional utility uses the same policy:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\install\setup.php' disable
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\install\setup.php' enable
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\install\setup.php' status
```

`enable` revokes prior setup state and removes the disable marker; it no longer issues temporary/permanent keys. Existing legacy access-key files cannot authorize the web installer. A legacy commercial disabled state remains disabled until server-side re-enable. Original low-level legacy credential helpers remain for compatibility tests, not as a web entry path.

Fresh installation is available even when this website is already installed. It requires a current ownership session and an explicit confirmation that configuration/databases have been backed up. It runs the existing reviewed additive setup workflow, retaining buyer configuration, administrator entries and data; it does not erase databases or reset every setting. Reconfiguration and administrator recovery remain available.

Commerce Core and Player Item Market maintainers can also run `install/commerce.php plan` to output the full MSSQL DDL batch plan with `GO` delimiters.

Successful completion and **Lock setup now** revoke setup sessions. The next entry requires a different ownership file. Protected CLI commands retain their existing signed-domain requirements. Keep private includes and licensing files inaccessible over HTTP; IIS/nginx deployments need equivalent server rules.

Existing protected builds require regeneration to include this ownership workflow; source changes do not patch previously distributed encrypted builds.

## Modes and workflow

- **Fresh installation** selects all website schema groups and offers the compatible currency presets. It registers the current automatic tasks and enables them, so the scheduler runs with the website.
- **Reconfigure** lets you change connections, detect compatibility, review account length limits and configure currencies. Schema installation is optional.
- **Recover administrator access** leaves schemas, task registration and currencies unselected by default. Continue through those steps to restore an existing account's Owner role, with an optional password reset.

The connection step tests the actual SQL driver and both selected databases. Core website tables belong to the account database; game-side website ledgers belong to the game database. Single-database deployments share one handle. ODBC uses the application's existing SQL Server driver/host-instance convention, including its existing handling of the port field. Driver availability, private directory protection and required writable directories are checked before continuing.

The connection step automatically analyzes every required table and column against the selected account and game catalogs. It compares the trusted Kayito, IGCN, X-Team/MuEmu/Louis, custom IGCN, SPK, IGCN S21 and MUDevs S21 mappings, including known aliases and uniquely identifiable renamed tables. The normal form does not require a server scheme selection. A single database and separate game/account databases on the configured SQL instance are supported; metadata from another loaded database cannot satisfy a missing field on the selected connection. Setup never switches to an unrelated database or combines catalogs to hide an incompatibility.

Detection shows the mapping evidence and keeps incomplete or ambiguous results on Connections. Advanced options allow an explicit behavior adapter when evidence cannot distinguish candidates, or retaining the saved committed mappings for recovery. Compatible committed custom mappings and their pending draft edits are preserved. Renamed detected mappings receive a separate generated profile without replacing other records; the existing 32-record limit still applies. The candidate stays in the private setup session until the final reviewed configuration save, with backup and stale-revision protection. Exact mappings are checked again before schema application, currency planning and final saving; a changed/missing table or column blocks that step.

Native Kayito's missing website account identity view is the only deferred mapping exception: setup preserves the real addon-view destination, verifies the native account schema and offers the existing website-only addon in Website schemas. Full view validation must pass after that explicit step and before recovery/saving. Detection never fabricates a native numeric account ID or changes native tables. Account/password/online-status storage checks still apply to every adapter. Metadata does not determine password encoding, item codecs, classes or gameplay rules.

Blank SQL-password and game-salt fields retain the saved values. Environment-managed SQL connection fields and SHA256 salt keep the website's existing precedence and are omitted from saved patches. Credentials are not echoed into forms. Select the DataServer's actual password format: plain text, Webzen MD5, PHP MD5 or salted binary SHA256. Selecting a format does not convert player passwords. Webzen MD5 requires the existing `dbo.fn_md5` function. Account length limits must fit the selected native storage.

The schema step applies its selections immediately, on the submitted form. Dependencies are automatically included. Successful additions remain after another group fails; resolve the reported error and retry. Starting over reloads configuration and leaves completed additive schemas in place. There is no table-reset, drop-table or force URL. See [the schema catalog](SCHEMAS.md) for connections, dependencies, supported upgrades and bundle maintenance.

The currency step validates the mappings and prepares the final review. It does not create balance rows or award currency. Final submission registers only missing currency definitions, saves the requested configuration and grants Owner access to the verified MU account. Existing custom settings, provider settings, products and administrator entries are retained; stale configuration revisions prevent accidental overwrites from another editor.

## Currency presets

| Preset | Detection and configuration |
| --- | --- |
| WCoin / WCoinC | Existing shop/profile binding, compatible CashShopData or T_InGameShop_Point columns |
| WCoinP | Existing shop/profile binding or verified native WCoinP column |
| GoblinPoint | Existing shop/profile binding or verified native GoblinPoint column |
| Ruud | Verified account column, or Character.Ruud as a character currency |
| Community Points | Existing Community Rewards binding, otherwise the website points ledger installed by the Vote schema |

Detection uses metadata and existing currency definitions. You can edit the logical database, table/schema, balance and owner columns, owner identifier, label, display flag and offline flag before validating. Only checked currencies are required and registered; you can leave unsupported currencies such as Ruud unchecked or skip all currencies. Submitted selections stay unchanged when returning to the form or correcting an error. Undetected presets remain unchecked. SPK short coin columns follow explicit profile mappings; the installer does not assume that `RD` means Ruud.

An existing physical destination retains its exact `credit:<id>` and saved fields. Changing its label/display/offline fields during setup does not rewrite it; use AdminCP's Credits/Currencies editor after recovery. An existing destination cannot be silently redirected. Character currencies require a selected character and cannot be used by account-only storefronts or Community Rewards. Account currencies can identify owners by username, numeric member ID or email when metadata is compatible.

Missing legacy storefront column defaults and missing Community Rewards points bindings can be preconfigured. The **Future store & reward bindings** controls can explicitly bind each existing store package, Community Rewards package, and points earning/spending to a selected account currency. Prices, amounts, labels, provider settings and historical reward/purchase destinations remain intact. Leaving a binding as saved preserves it. To move a preset to another physical destination, choose **Create a separate definition**; the old definition remains available for its saved destinations.

Copied `credit:<id>` values can be missing or point to a different balance in another database. Setup inspects saved references before inserting new definitions and shows their current destination or incompatibility. When the database or committed server profile changes, review these future bindings and confirm that you reviewed other module IDs, including Character Services, Character Market, Castle Siege and custom modules. Missing or incompatible saved currencies remain informational when left unselected and do not require installation, rebinding or maintenance mode. Registration automatically skips missing saved IDs: if an insert allocates a reserved ID, only that newly inserted definition is removed inside the same transaction and registration advances to an unused ID. Existing definitions retain their IDs. This applies to every native or custom saved currency reference, even with unchanged connections or maintenance enabled; saved packages and references stay unchanged. SQL Server permits identity gaps and does not reuse consumed identity values under the existing seed/increment; see [Microsoft's identity documentation](https://learn.microsoft.com/en-us/sql/t-sql/statements/create-table-transact-sql-identity-property?view=sql-server-ver16). These other configurations are retained for explicit AdminCP review. Setup never moves balances or migrates transaction history. Payment gateway credentials, products and native gameplay rules still require their real configuration in AdminCP.

## Recover access and restore configuration

At final review, enter a MU account for administrator access. If the account does not exist in the database, select **Create account if it does not exist in the game database** and provide a password (and optional email); setup creates the new active game account using the mapped credentials schema and password codec. When using an existing unblocked account, setup verifies its unique canonical username and grants it level `100` (Owner), retaining all other administrators. Bans are never removed automatically.

Leave the new-password fields blank to retain an existing account's password, or enter and confirm a replacement (required when creating a new account). A replacement respects the configured game password codec and length limits; existing accounts must be offline, and the transactional reset rechecks identity and online state under locks. Only its password changes. Existing player sessions and legacy recovery links are not revoked by this workflow; manage those separately if account compromise is the reason for recovery.

The website maintenance toggle lets you enable the website when needed for sign-in. Existing website status is selected by default.

Before replacing configuration, setup creates exact private copies of the files being changed under:

```text
includes/config/setup-backups/<UTC timestamp>-<random suffix>/
```

Writes use the same per-file lock convention as the website's configuration repository, temporary files and atomic replacement. If a later file save fails, earlier file writes are restored. To restore a backup manually, first disable setup, then copy the desired backup JSON files to their matching names in `includes/config/` using server filesystem access. Keep these files private: they can contain credentials.

Database failures use the application's sanitized diagnostics in `includes/logs/setup-database.log`: references, stages and SQLSTATE only, without credentials, raw SQL, submitted values or driver messages.

Schema additions and currency-definition insertion are separate transactions from file saves and are retained on a later failure. If configuration saved but the password reset or key closure failed, the review page reports that state and supports a safe retry. The retry retains new configuration revisions and reuses existing currency IDs. A recovery request never claims that all SQL/file operations are one distributed transaction.

## Verification

The setup-specific suites use synthetic accounts, metadata and database doubles, owned temporary configuration roots and CLI request workers:

```powershell
& 'C:\xampp\php\php.exe' dev/tests/reusable-setup-security.php
& 'C:\xampp\php\php.exe' dev/tests/setup-accounts.php
& 'C:\xampp\php\php.exe' dev/tests/setup-currencies.php
& 'C:\xampp\php\php.exe' dev/tests/setup-currency-references.php
& 'C:\xampp\php\php.exe' dev/tests/reusable-setup-schema.php
& 'C:\xampp\php\php.exe' dev/tests/setup-wizard.php
& 'C:\xampp\php\php.exe' dev/tests/setup-detection.php
& 'C:\xampp\php\php.exe' dev/tests/kayito-setup-wizard.php
& 'C:\xampp\php\php.exe' dev/run.php --offline
```

The new suites are separately invoked, not added to the closed refactoring runner's allowlist. No installed database, player account, ordinary website page, provider or mail transport is used. Passing fixtures and PHP 7.4 lint do not certify live SQL Server DDL/driver behavior or deployment-specific web-server rules. Test actual installation on a separately designated non-production database before deploying schema changes.
