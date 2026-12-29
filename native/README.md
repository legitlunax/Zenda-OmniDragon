# OmniDragon CMS native entry

This is the bounded download-library Control Center: credential login, Owner-only
download visibility, revision-safe saves and logout. It uses the same domain
services and guards as the existing site. It does not replace the repository's
root `index.php` or activate a deployment.

Bounded offline operational gate: `dev/tests/native-entry-browser.py` assembles an
owned temporary package and checks the production entry using synthetic SQLite
accounts and captured mail. It now rehearses PHP process restart, persisted
settings, broken private composition returning 503, restoration and subsequent
recovered-password login. Composition replacements are followed by server restart;
hot reload is not certified. It never restores account data. This is not a
production installer, upgrade test, database backup/restore or SQL Server/mail
certification. Current release boundaries live in
`C:\xampp\htdocs\docs\OMNIDRAGON_FIRST_DELIVERY.md`.

Serve **only `native/public`** as the document root on a dedicated origin. Route
all requests to its `index.php`; the entry serves an explicit page/asset allowlist
and `/api/v1` routes. Mounting under a URL subdirectory is not implemented.
Use HTTPS and ensure PHP receives the real HTTPS state. Session cookies retain
the existing host-only, HttpOnly, SameSite and persistence rules. Forwarded headers
are not trusted to supply identity or client IP here.

## Private operator composition

Set `OMNIDRAGON_BOOTSTRAP` to a protected PHP composition file outside the public
directory. It must return `WebEngine\Backend\Native\Application`. A missing,
invalid or failing composition returns HTTP 503 with a request ID and no private
exception text. The native loader includes only `sources.php`; it does not load
the old CMS bootstrap, Kernel, legacy map or automatic tasks.

The constructor receives:

| Dependency | Required contract |
| --- | --- |
| Configuration | Existing `Config\Repository`, including `webengine.json` administrator policy and `modules/login.xml` |
| Accounts | `Account\LoginRepository`; native composition uses `SqlLoginRepository` with explicit reviewed mappings, limits, behavior and `PasswordCodec` |
| Lockouts | `Account\SqlLoginAttempts` on the designated website database/table, with maximum/timeout from that login configuration |
| Private runtime directory | Existing writable directory outside public; session and rate-limit storage live beneath it |
| Audit/diagnostics | Existing `Support\Logger`, writing to protected storage |
| Download service factory | Callable returning the existing `Omniversal\DownloadSettingsInterface`; XML/audit paths must be private and explicit |

The existing constructor still accepts explicitly composed adapters. For native
activated-draft composition, use the packaged provider through `fromActiveDraft`:

```php
<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Native\Application;
use WebEngine\Backend\Omniversal\DownloadSettings;
use WebEngine\Backend\Support\Logger;

$config = new Repository(__DIR__.'/config');
$logger = new Logger(__DIR__.'/logs/cms.log');
// Trusted operator callback: (logical connection, captured settings) => SqlConnectionInterface.
$transports = require __DIR__.'/sql-transports.php';

return Application::fromActiveDraft(
    $config, $transports, 'ZendaWeb', 'ZendaWeb_FLA',
    __DIR__.'/runtime', $logger,
    static function () use ($config, $logger) {
        return new DownloadSettings($config, $logger, __DIR__.'/config/modules/downloads.xml');
    }
);
```

`Native\DraftLoginProvider` consumes the existing
`webengine.json.game_autodraft.active`, through `Game\AutoDraftRuntime`, rather
than another mapping preset. Native login requires all of these reviewed values:

- The account table and ID/username/password columns in its own catalog group,
  its explicit logical connection, and dbo schema semantics.
- A declared `codec.password.mode` and boolean `case_sensitive` decision. The
  existing PasswordCodec verifies that mode against deployment configuration;
  any separately declared comparison capability must agree.
- An explicit boolean `capabilities.website_account_identity`, including false
  for normal stored IDs. Website-only IDs retain the existing same-database and
  allocation-procedure requirements.
- Integer `limits.username_min_len`, `username_max_len`, `password_min_len` and
  `password_max_len`, each 1..1024 with minimum <= maximum.
- Explicit positive `max_login_attempts` and `failed_login_timeout` in login.xml.

Missing, staged-only, wrong-target or contradictory evidence refuses composition
before any transport is acquired. Older drafts remain usable by their existing
consumers but cannot silently supply omitted native login semantics. Review,
stage and activate the needed declarations through the existing workflow; saving
an ad hoc preset or copying the synthetic test contract is not that review.

The transport callback receives a logical role from the account catalog or the
explicit website-lockout argument, plus the captured effective configuration. It
must return the existing SDK `SqlConnectionInterface` for the approved database.
The bounded package includes `PdoMssqlConnection` (an existing SQL Server PDO
handle) and `NativeSqlsrvConnection` (an existing native sqlsrv handle), and their
canonical dependencies. DSN/TLS policy and opening approved handles remain
operator-owned; there is no new connection-string resolver or fallback engine.
The callback must use its captured settings instead of rereading mutable global
configuration, and must not reroute after a connection/query failure.

Each logical handle is acquired lazily and pinned for this provider. The thin
`Account\LoginSqlGateway` preserves credential/lockout query conventions while
using strict SDK transports, including successful zero/unknown-row-count writes
and strict single-result website-ID allocation. It contains no credential SQL,
password algorithms or independent verifier.

The provider checks the captured active contract, effective configuration and
login XML before each query and after handle acquisition. A change requires a
fresh provider; it cannot mix new routing/credentials with old mappings. This is
an in-memory boundary, not atomic configuration/database locking, private-secret
file watching, schema certification or rollback of an already committed procedure.
Normal PHP requests rebuild the composition. Long-lived workers need their own
secret/configuration lifecycle; Repository's existing private-file cache is kept.
Snapshot data contains deployment secrets and is private to composition; the
versioned login projection contains no secret values and is not an HTTP endpoint.

No database tables, schemas, allocation procedures or player accounts are created
by the application. Designated non-production SQL Server driver/codec/concurrency
validation, approved handle configuration, installation and native recovery are
still release gates. The merged shared Account/Workflows authority now supports
single-use recovery links through the legacy channel; native recovery must reuse
that authority when its route is added. The native browser fixture now uses this same draft provider with
an explicitly synthetic SQLite implementation of the transport contract; it is
not live SQL Server evidence or a production configuration sample.

## Isolated verification

The explicit browser gate creates a temporary clean source package, private
configuration, synthetic accounts and SQLite tables. It runs the **production**
entry on its own loopback listener and uses real Chromium. It cannot accept an
installed-site URL. PHP, PDO SQLite, SimpleXML, Python Playwright and Chromium
must be available. It is separate from the portable, socket-free baseline.

```sh
source /workspace/.cloud-setup/activate.sh
python3 dev/tests/native-entry-browser.py
# Optional desktop/mobile screenshots:
python3 dev/tests/native-entry-browser.py --screenshots /tmp/omni-native-screenshots
```

The temporary package, listener, accounts and browser profile are removed on
completion. Screenshots remain only when requested. This gate covers real
forms, cookies, process restart, stale tabs, expiration, logout and authorization;
it does not certify live SQL Server, recovery, installation or production release.
See [the first delivery register](../docs/OMNIDRAGON_FIRST_DELIVERY.md).


## Optional recovery API

The final optional argument to Application::fromActiveDraft (or its constructor)
is a factory returning Account/RecoveryFlow. With no factory, or an inactive
forgotpassword module, recovery is disabled. GET /api/v1/recovery/options reports
that state; POST /recovery/request and /recovery/complete retain the existing
SessionIdentity CSRF guard even for anonymous requests. The request budget is
three/IP/fifteen minutes and completion is ten/IP/fifteen minutes; session resets
do not clear those budgets. Valid request responses never disclose whether an
address exists or whether delivery/storage failed. Diagnostics use the safe logger.

The service is the same authority used by legacy Workflows through
LegacyRecoveryRepository. Native composition must supply AtomicRecoveryRepository,
WorkflowMailer, a fixed approved-origin link builder, email/password validators
bound to reviewed policy, and an explicit positive lifetime callback. No legacy
recovery-code verifier is accepted. Atomic completion must consume the exact token
and update credentials on one owning transaction, with rollback on failure and
expiry checked again there. Cleanup must match the token so an older mail failure
cannot delete a newer request. The password writer must use the existing codec.
Do not use the sequential legacy adapter as a native atomic repository.

The native API accepts string user_id/token/password/confirmation fields; it
compares confirmation exactly and refuses derived daily codes. A successful reset
clears the current browser authentication and rotates CSRF; it does not revoke
sessions on other devices. Generate links with the secret in a URL fragment,
never an address/token query string or an untrusted Host header. The captured-mail
SQLite transaction implementation under dev/fixtures is test-only.

The native page now provides an opt-in request/reset form over these same routes.
Links must target `/#recover=<account-id>&token=<one-time-token>` on the approved
native origin. The script removes that fragment from the current history entry
before making API requests, holds its credentials only in page memory, and never
submits a reset on page load. Reloading after removal requires reopening the link.
Password inputs clear on submission; successful completion returns to sign-in
using the rotated CSRF token. Disabled recovery does not expose the forms.
The socket-free `dev/tests/native-recovery-ui.js` gate covers interaction and
negative responses (25 checks). The owned-loopback browser gate now passes 78
checks, including real recovery forms and same-document recovery-link navigation.
Windows execution detects XAMPP PHP and installed Chrome/Edge. With Python
Playwright available, run `python C:\xampp\htdocs\dev\tests\native-entry-browser.py`.
An approved SQL Server atomic repository/mail configuration is still pending.
The default native installation does not enable recovery or contact SMTP.

### Explicit SQL recovery adapter (offline-tested, not deployment-approved)

`Account\SqlRecoveryRepository` implements the atomic repository contract on the
existing `SqlConnectionInterface`. It is included in the native source manifest
but is not automatically selected or enabled. Its constructor accepts that one
owning SQL Server session, the reviewed `PasswordCodec`, and exactly these keys:

- `account_table` and `request_table`: explicit `schema.table` or
  `database.schema.table` identifiers. Linked-server/four-part names are refused.
- `account_id`, `username`, `password`, `email`: distinct reviewed account columns.

The request table retains the existing website-owned `user_id`, `new_password`,
`auth_code`, `request_date` contract; it is not a game-draft mapping. No fallback
table or column names are inferred. The operator must validate schema types,
single-account/single-request constraints, permissions, and both tables' ownership
on the same physical connection. An adapter for each database cannot provide
atomic completion. No schema creation or migration is performed.

Operations lock the account before the pending request, compare the token and
canonical username exactly in PHP, recheck issue time, and require exact mutation
row counts. Completion consumes only an empty-password recovery request and writes
through the existing codec in one transaction. Ambient transactions are refused;
sequential password writes and non-token-specific cleanup are forbidden. Request
replacement preserves the legacy single-pending-credential policy atomically.
If selecting the WZMD5 codec, its existing `[dbo].[fn_md5]` dependency must be
approved on the owning connection's default database; table qualification does
not relocate that function. Default database/codec evidence remains mandatory.

The unit fixture captures SQL Server statement shape and translates it into owned
in-memory SQLite for rollback tests. It does not certify SQL Server locks,
cross-database transaction support, constraints, driver row counts or concurrency.
Production composition from the activated draft, approved handles, mail delivery
and real SQL Server validation are still open; do not enable recovery from this
offline result alone.

### Recovery repository from the activated draft

An explicitly enabled RecoveryFlow factory can obtain its repository through
`Native\DraftRecoveryProvider::repository($config, $transports, $requestTable)`.
This uses the existing AutoDraftRuntime credential projection, extending it only
with `_CLMN_EMAIL_` reviewed in the account table's own catalog group. It uses the
same explicit codec/limits evidence as login and never consults a server profile.
The website request table remains an explicitly qualified operator-owned name,
not a game mapping. Its schema and permissions must be approved separately.

The transport callback receives the reviewed account logical connection and a
captured private settings snapshot. It must return one SqlConnectionInterface
session whose default database owns the reviewed account table (`dbo` under the
current login contract), and which can reach the supplied website request table.
There is no second website handle or fallback connection. Both tables must be
reachable within the same approved transaction. Codec function/default-database
requirements described above still apply.

Composition requires an enabled forgotpassword module and currently refuses
`website_account_identity=true`: allocating or resolving that separate identity
authority during recovery has not been reviewed. This is a bounded unsupported
case, not removal of its existing legacy login support. Full effective draft and
configuration plus recovery module settings are revision-checked after transport
resolution, before repository reads/transactions and before transaction return.
Changes fail closed and require a newly composed repository. This is optimistic
drift detection, not an activation lock or proof of concurrent deployment safety.

The factory still must provide RecoveryFlow with the approved mailer, fixed-origin
fragment link builder, password/email validators and explicit positive lifetime.
The provider does not install handles, send mail, enable recovery, migrate schema
or certify SQL Server driver behavior. Its recording-transport tests are offline
composition evidence only.
