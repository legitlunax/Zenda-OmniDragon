# OmniDragon CMS first bounded delivery

Decision: 2026-10-29. This is a delivery scope and evidence register, not a
platform completion or deployment certificate. The architecture remains binding.

## Deliverable V0: administrative download settings

One production workflow: an authenticated, elevated website Owner reads and
changes download visibility through GET/PUT `/admin/download-settings`.
The existing SystemModule and the isolated package use the same
`Modules/DownloadSettingsRoutes` and `Omniversal/DownloadSettings` writer.
There is no second implementation, example server or alternative account store.

Included: session validation, Owner authorization, IP binding, administrative
password-elevation expiry, CSRF for writes, typed input, bounded settings
projection, optimistic revision checks, locked XML persistence and audit.
Existing URL, request fields, response shape and stale-revision HTTP 422 behavior
are preserved. Audit failure still follows the existing save-then-audit behavior;
it is not an atomic transaction across XML and log files.

Excluded from V0: game state and economic writes, payment providers, item codecs,
all-emulator certification, full Control Center page migration, and global legacy
retirement. Exclusion from this delivery does not remove future requirements.

## Early independent-package acceptance

`php dev/tests/independent-download-settings.php` copies a fixed list of production
source dependencies into an owned temporary package and boots it in a subprocess.
That package has no Kernel, legacy class map, installed CMS bootstrap, templates,
SQL Server connection, game profile or original configuration directory. Undeclared
class dependencies fail. Every included PHP file must belong to that package.
It exercises the actual session guard, shared production routes, real XML writer,
revision conflicts and audit with owned temporary state.

Current evidence: the direct-dispatch clean package passes 93 checks using the
same bounded native source manifest and loader as the public entry. It now performs native
GET /session, POST /login and POST /logout through LoginRoutes, verifies a
plaintext credential against owned SQLite through SqlLoginRepository and the
existing PasswordCodec, establishes a real PHP session, and exercises the
production guarded settings workflow. Anonymous/non-Owner, expired elevation, IP mismatch,
invalid CSRF, stale writes and secret/private-field boundaries retain coverage.
This proves native credential persistence and authenticated operation in a bounded
source package, not live SQL Server authentication or a standalone website release.
The retained Repository::legacy configuration shape and session format remain
explicit migration dependencies; no legacy source files/global helpers are loaded.

Before V0 can be called a standalone website release, all of these must pass:

| Gate | State / evidence needed |
| --- | --- |
| Shared route/writer, no duplicate authority | Implemented; existing host workflow test |
| Clean source-package boot and operation | Implemented; isolated package fixture |
| Initial credential login, logout and recovery | Verified offline, externally blocked: guarded login/logout and recovery forms pass the isolated Chromium gate, including member-selected password, fragment scrubbing, replay denial and recovered-password login. Recovery uses an owned SQLite repository and captured mail, not certified SQL Server recovery or delivered email; approved handles, atomic repository/driver behavior and mail configuration remain pending |
| Native entry point and operator configuration | Partial: opt-in entry, private composition and activated-draft login provider implemented; approved SQL Server handles/driver evidence still pending |
| Browser/session cookies and usable administration form | Verified offline: 84 real Chromium/HTTP checks through the activated-draft provider, responsive form, browser and PHP server restarts, recovery and private-composition restoration; no complete-site/accessibility or live SQL Server certification |
| SQL Server integration where login requires it | Pending: designated non-production database, real driver, negative and concurrent cases |
| Install, restart, upgrade and recovery | Partial: owned clean-package assembly/init, PHP process restart, persisted settings and private-composition failure/restoration rehearsed. Missing: production candidate packaging, supported-runtime prerequisites, upgrade/migration and operational backup/restore certification. These are not closed by fixture initialization |

Do not postpone this small package gate until all Q3 consumers have migrated.
Every new production dependency of this workflow must be added deliberately and
pass the clean-package check. Complete the remaining V0 gates before broadening
its product scope. Authentication, cookies or DB evidence cannot be replaced by
fixture assertions or by raising a test count.

### Evidence reconciliation — 2026-10-29

Fresh runs: `dev/tests/independent-download-settings.php` passes 93 direct-dispatch
checks; `dev/tests/native-entry-browser.py` passes 84 isolated browser/HTTP checks;
targeted native/recovery suites pass 128 unit checks plus 25 socket-free UI checks.
The portable `dev/verify.php` baseline and 18 UI Kit contracts pass; four external
catalog suites remain unrun. Counts describe bounded checks, not progress scores.

The six added browser checks rehearse a new PHP server process, byte-preserved
settings/configuration/audit after restart, failed private composition without
secret disclosure or configuration writes, restored composition with anonymous
denial, and recovered-password administration. Each composition replacement is
followed by a process restart; this does not certify hot reload or OPcache policy.
Only an owned temporary candidate, loopback listener, synthetic SQLite accounts,
captured mail and private files are used. No installed HTTP, SQL Server, provider,
activation, migration or deployment was performed. Account data is deliberately
not rolled back: restoring metadata cannot reverse committed credential changes.

## Credential/session foundation

The existing login adapter delegates verified principal resolution to
Account/LoginCredentials through LegacyLoginRepository. Legacy common helpers
and the native SqlLoginRepository now share CredentialQueries and PasswordCodec.
There is no second credential query engine, account store or password algorithm.
Common keeps its legacy validation, lazy connection and reviewed-mapping hooks;
the native adapter receives explicit mappings, limits and behavior. It quotes SQL
identifiers, rejects missing evidence before connecting and pins its connection.
Comparison flags that contradict a captured codec policy reject construction.

The legacy channel retains credential validation, connection selection, form
CSRF/session limiting, responses and redirects. Both channels now delegate website
IP-lockout persistence and expiry policy to Account/SqlLoginAttempts.
Session::authenticate owns active-session checks, successful ID rotation, fresh
CSRF, elevation reset/grant and cookie renewal. LoginCredentials gets its canonical
username key from the adapter rather than global mapping state.

login-authentication.php covers common/login/session behavior in two SQLite
credential modes (38 checks). The native repository suite adds 55 checks and the
clean-package flow adds genuine native plaintext credential login. The existing
owned loopback cookie fixture passed 30 checks in the preceding slice. A 48-case
recording probe confirms original common SQL/result/binding/allocation parity.
Webzen-MD5, SHA256, byte casts and website-ID procedure behavior have bounded
recording-plan evidence; their live SQL Server driver execution is not certified.
Native recovery, approved SQL Server handles/driver integration, installed deployment
and install/recovery remain pending. The native browser transport now has bounded
evidence below. No new login/logout endpoint is enabled on the installed site.

## Native browser-channel foundation

Modules/LoginRoutes supplies the existing GET /session response plus opt-in
POST /login and POST /logout. SystemModule delegates its existing session route
to the shared registration; it does not enable the new POST routes. A native
composition must start Session and dispatch through SessionIdentity::guard.
The existing guard requires CSRF even for public POST login; logout requires a
valid authenticated session and CSRF. GET cannot log in or log out. Credential
bytes are preserved, account rows stay private, and unknown/wrong credentials
share the public failure. The login enable flag is enforced before any SQL.

The native channel uses the same SqlLoginAttempts policy/table as the legacy
adapter, with an explicit website database/table/maximum/timeout supplied by its
composition. Legacy validation and healthy-storage SQL/results/binding types
remain equal in 144 recording scenarios. The historical threshold-one first-row
unlock behavior is characterized and retained. Shared expiry now fails closed
if deleting an expired lockout reports failure; native failure-record/reset writes
also must succeed before proceeding. Legacy add/remove wrappers still retain
their original ignored-write-result behavior. No database migration is involved.

A separate existing RateLimiter budgets ten requests per IP per fifteen minutes,
including unknown and malformed accounts, across anonymous session resets. This
is stronger than the old form's session/IP-only budget; it requires writable
private rate-limit storage. It is a local filesystem budget, not a distributed
limiter. The inherited SQL read/update/insert lockout sequence is not newly atomic;
concurrent SQL Server behavior remains an integration gate.

The 93-check direct-dispatch clean package verifies CSRF/method/input denials, lockout before
credential SQL, expiry, session reset resistance, persistent rate limiting with
fresh service instances, disabled login, storage failures, canonical identity,
password whitespace, owner/non-owner elevation, real session rotation, settings
persistence and guarded logout. SqlLoginAttempts adds 22 persistence/policy checks.
These are direct dispatch and owned SQLite/files/PHP-session evidence. They do
not certify browser transport, live SQL Server or an installed standalone site.
The native entry and form now use these same handlers, as described below.
Approved SQL Server handle/driver evidence, native recovery and install/upgrade remain open.

## Opt-in native entry and real browser evidence

`native/public/index.php` is a separate document root; the installed root entry
is unchanged. `Native/Application` composes existing LoginRoutes,
DownloadSettingsRoutes and SessionIdentity. It serves a fixed page/asset allowlist
and bounded /api/v1 requests, starts the existing Session on private storage,
enforces a 16-KiB body limit and emits safe errors through existing Response/Logger.
A missing/invalid private operator composition returns HTTP 503 without exception
text. Public runtime storage is refused. The page uses a restrictive self-only
script/style/connect policy, no inline scripts and no external assets.

The operator file returns the typed application dependencies. This defines a
reviewable composition boundary, not a second mapping/configuration authority.
The application does not discover tables, open an implicit fallback database,
activate a draft or create accounts/schema. The packaged DraftLoginProvider now binds activated-draft semantics to explicit
operator-supplied SDK transports; approved handles and real driver evidence remain
pending. See
[native operator instructions](../native/README.md) for the exact contract.

`native/sources.php` is the shared dependency boundary for the production native
loader, direct-dispatch fixture and full browser package. No legacy class map,
Kernel, original configuration or CMS templates are loaded by that package.
Game/KayitoAccountIdentity is explicitly included for providers selecting the
existing website-ID operation; its procedure still needs real driver evidence.

The responsive page signs in, displays the verified account, reads/changes the
five visibility flags, explicitly reloads stale settings and signs out. Backend
Owner/elevation/IP/CSRF checks remain authoritative. Checkbox edits survive stale
revision and CSRF errors; rejected writes are never retried automatically. Pending
requests disable editing. Passwords are cleared after submission and never placed
in browser storage. HTML form fallback uses POST so credentials cannot enter a
query string. Native authorization copy directs password renewal through sign-in.

`python3 dev/tests/native-entry-browser.py` passes 68 browser/API checks through the activated-draft provider and optional recovery service with actual Chromium,
a production PHP entry in a temporary clean source package, owned SQLite/files,
and its own loopback listener. It covers private-path/startup failures, public-file
and method restrictions, CSRF/JSON/body bounds, canonical login/real cookie
rotation, HttpOnly/SameSite/persistence, XML/audit saves, stale tabs/edits, explicit
CSRF recovery, mobile layout, browser process restart, elevation/session expiry,
logout/cookie replay and Player/Staff authorization. Desktop/mobile screenshots
were inspected. A browser run caught an unnecessary JSON Content-Type on GET;
the native client now sends that header only with a request body, preserving the
existing Request capture contract.

This explicit socket/browser gate is separate from `php dev/verify.php`. It needs
Python Playwright and Chromium; it accepts no installed-site URL and removes its
private fixture/profile/listener. Current portable baseline: 7,073 assertions /
130 unit suites, 78 offline PHP/Node fixtures and 18 UI Kit contracts. Four external
catalog suites remain unrun. Browser evidence is bounded to this HTTP/Chromium
slice; SQL Server formats/concurrency, real TLS deployment, recovery and complete
installation/upgrade operation remain separate requirements.

## Activated-draft credential composition

AutoDraftRuntime now supplies a versioned credential_login projection and private
loginSnapshot using the same validated active-state capture as existing read
snapshots. The projection selects the account catalog's logical owner, proves
column ownership, and requires explicit codec, website-ID policy and four length
limits. It has no profile, discovery, global-constant or deployment-limit fallback.
Older drafts lacking these declarations remain valid for their existing consumers
but refuse native login. This consumer does not activate or synthesize a contract.

Native/DraftLoginProvider feeds that projection to existing SqlLoginRepository,
CredentialQueries and PasswordCodec. Application::fromActiveDraft composes it
with the shared lockout service. Accounts use their catalog role; lockouts use an
explicit website role/table and login.xml policy. The operator supplies a callback
returning existing SDK SqlConnectionInterface handles from captured configuration.
The package includes both existing PDO MSSQL and native sqlsrv adapters; opening
approved handles and selecting DSN/TLS policy remain operator responsibilities.
There is no new database-connection resolver or alternate password SQL engine.

Account/LoginSqlGateway adapts query conventions only: ordered-history reads
retain first-row behavior, successful zero/unknown-row-count statements remain
successful, and website-ID allocation uses strict single-result fetching. Handles
are lazy and pinned per logical role. Before each query, and again after acquiring
a handle, the provider validates the captured full contract/effective configuration
and login XML. Drift fails before later SQL with no rerouting or automatic retry.
This does not lock configuration against concurrent database execution or watch
Repository's existing private-secret-file cache in long-lived processes.

Evidence: 95 provider/transport tests cover real owned SQLite plaintext/PHP-MD5,
missing/staged/stale/wrong-owner/codec/limit evidence, catalog role changes, isolated
website roles, acquired-handle pinning, changes during/between queries, XML policy
changes, callback-by-reference isolation, website-ID ordering, transport failure
and zero-row/ambiguous-result conventions. Eight additional mode/comparison plans
exercise all four existing codecs; SQL Server-only expressions remain recording
evidence. Six native-entry tests also load canonical SDK dependencies in the
isolated production loader and reject a SQLite handle passed to the MSSQL adapter.
The complete native browser fixture now uses this provider and passes 50 checks,
including missing-active/codec/limit startup refusal. It keeps all prior browser
security/expiry/conflict/logout assertions. No live SQL Server, provider call,
installed configuration write, migration, activation or deployment occurred.

The combined source also retains the separately published one-time recovery and
canonical content-identity changes. Its fresh merged baseline passes 7,073 unit
assertions / 130 suites, all 78 reviewed offline fixtures, 18 UI Kit contracts
and 50 native-browser checks; native recovery now has opt-in backend routes over the shared operation; its form and approved atomic SQL Server persistence remain pending.

Next: native recovery over that authority, approved SQL Server transport/driver
prerequisites and designated integration, and install/upgrade/restart. The user requested this slice be committed
and pushed to GitHub after validation; publication is separate from deployment.

## Shared settings-file mechanics

Config/FileUpdate now serves news, download, email and ranking settings. It owns
file locking, replacement and cleanup only. Typed services retain their revision
and serialization policies: rankings hash raw XML and preserve custom nodes;
email hashes known parsed values, preserves templates and keeps/replaces/clears
passwords explicitly with redacted projections. Both preserve file permissions.
The existing save-then-audit behavior remains and has no multi-file rollback.
The clean-package download workflow still uses the same production components.
This completes the first consolidation candidate without expanding V0's surface.

## Reproducible verification

Prerequisites: PHP 8.2 CLI with PDO SQLite, SimpleXML, mbstring, JSON, OpenSSL and
normal application extensions; Node for the reviewed JS fixtures. No Composer or
npm packages are required by this workflow. In the configured cloud machine,
first run `source /workspace/.cloud-setup/activate.sh`.

From the repository root:

```sh
php dev/verify.php
```

This runs the portable unit baseline (including the clean-package and draft
pollution regressions), the complete reviewed offline PHP/Node plan, and UI Kit
contracts. It preserves subprocess failures and rejects zero selected unit suites.
Four external-catalog suites are explicitly reported NOT RUN, not passed:
CrossDatabaseUniversalCompatibilityTest, RankingSchemaTest,
UniversalCompatibilityDashboardTest and UniversalSdkTest. Their assertions remain
intact and the default unit runner / `dev/fast.php all` still require them.
The portable gate is a distinct baseline, not a waiver of release evidence.

Content identity belongs to the reviewed source, not to the checkout that
produced it. Git for Windows installs `core.autocrlf=true` system-wide, so a
Windows clone materialises CRLF while a Linux or macOS clone materialises LF.
The reviewed ticker markup, the reviewed account controller markup, the Kayito
bundled stock reference and the Commerce Core migration checksums are therefore
compared as canonical content: CRLF and lone CR are folded to LF before
hashing. `WebEngine\Backend\Integrity\CanonicalContent` owns that single rule,
the Commerce Core migrator calls it instead of repeating the comparison inline,
and `dev/tests/content-identity-portability.php` proves every reviewed baseline
holds for the checkout copy, an LF copy and a CRLF copy. Canonicalisation
weakens nothing: a changed value, an added line and a removed character still
change the digest. `.gitattributes` keeps the two checksummed migrations LF in
every checkout.

## Account recovery is a one-time link

Recovery is a credential operation, so it is held to the credential rules.
The recovery key used to be `md5(account id . username . current date)`, and
`Encode`/`Decode` are identity functions in the installed source, so the link
carried the account id, the address and that key in clear text. The key could
be reproduced by anyone who knew the account id, the username and the date, so
a recovery could be completed without ever receiving the mail. The password
was also written before the notification was sent, so a mail failure left the
account with a password nobody knew, and the request step reported a
distinguishable error for an unknown address.

The shared `Account\Workflows` authority now owns the flow:

- The request stores a single-use token drawn from the system entropy source
  and delivers a one-time link. The link never carries the address, and the
  token is not derivable from the account.
- The member chooses the new password at the link. No password is ever sent to
  an address, and the reviewed password codec still writes it.
- The pending request is consumed on completion, so a link cannot be replayed,
  and an expired request is removed.
- A known and an unknown address produce the same public outcome, so the form
  cannot be used to discover which addresses are registered.
- The derived daily code is refused unless the operator enables
  `legacy_recovery_code` for the module. That mode exists only for operators
  who still have old links in flight.
- The pending request reuses the reviewed pending-credential request table, so
  an existing installation needs no new table and no upgrade step.

The native channel still exposes no recovery route. That, the complete SQL
Server/password-format coverage and approved SQL Server handle configuration remain
open, and they stay in the V0 gate above.

To run all offline suites, supply an authorized schema-only inventory containing
the eleven database variants those suites already require:

```sh
OMNIDRAGON_SCHEMA_REVIEW=/absolute/path/to/authorized-schema.json php dev/verify.php --complete
```

An unset variable retains the original ignored
`dev/artifacts/server-mode-schema-review.json` location. A missing/unreadable
snapshot fails with an explicit requirement. The repository does not contain an
authentic eleven-variant snapshot; none was invented, relabeled or downloaded
from player databases. Providing that evidence remains an external prerequisite.
`dev/tools/server-mode-schema.php --inspect` reads installed SQL metadata and must
only be run with explicit authorization for the designated database environment.
Schema metadata never certifies codec writes or live SQL locking semantics.

Portable fixture fixes: create the exact mixed-case temporary template names
used by the public-read test on case-sensitive filesystems, and use the canonical
`America/Argentina/Buenos_Aires` IANA name in the synthetic home-events fixture.
No assertion or application behavior was removed to make those checks pass.

## Contract membership rule

AutoDraftRuntime publishes an immutable mapping snapshot as
`WEBENGINE_GAME_MAPPINGS` along with its compatibility constants. Reviewed
lookups read that snapshot, not arbitrary global `_TBL_*`/`_CLMN_*` constants.
A missing or malformed snapshot supplies no reviewed mappings. All publication
conflicts are checked before new constants are defined. Legacy-profile behavior
outside a draft remains unchanged.

Wallet and Castle Siege regressions now explicitly define foreign constants for
omitted mappings after a valid draft loads. Those constants must not authorize
queries or writes. The wallet case reproduced the pre-fix failure. Older isolated
publication fixtures now state their reviewed membership explicitly; they do not
get a permissive fallback to globals.

This closes membership provenance for reviewed mapping lookups. It does not claim
that every remaining raw-constant consumer has migrated, nor that a running PHP
process can switch active contracts. Later requests rebuild against the selected
contract; long-lived worker activation/revision lifecycle remains separate work.


## Recovery backend slice

RecoveryFlow is the shared authority for legacy and opt-in native channels.
Legacy Workflows adapts existing persistence and translation; native routes require
an AtomicRecoveryRepository and no legacy-code verifier. The optional factory is
disabled by default. The native API keeps public-POST CSRF, separate durable IP
request/completion budgets, uniform request responses and safe diagnostics.
Completion matches confirmation strings exactly and rotates the current browser
session after success. Other-device sessions are not revoked by this slice.

Owned SQLite/captured-mail integration verifies atomic rollback, expiry, replay,
wrong credentials, changed-password login and throttling, alongside the existing
native workflow: 68 browser/API checks. The unchanged legacy workflows (238) and
controllers (88) pass, as does the complete portable baseline above. The test
repository is not a production SQL Server implementation. The subsequent local
presentation slice adds a native recovery form over the same routes, with 24
socket-free interaction checks in the reviewed offline plan. Credentials are read
from the URL fragment and removed from the current history entry before API calls;
reset requires explicit submission. Password inputs clear on submission and success
returns to login with rotated CSRF. Real-browser validation of that form, approved
atomic SQL Server adapter/mail configuration and real driver/concurrency validation
remain open. The earlier publication request applied to the preceding backend slice.

Local browser continuation (2026-10-29): the same production form now passes the
owned clean-package Chromium gate (78 checks total), including fragment-only
navigation while the page is already open. The browser reproduced that missing
navigation path before the fix. The socket-free recovery fixture now passes 25
checks. Real-browser recovery presentation is therefore evidenced within this
synthetic package; SQL Server, production mail and install/recovery certification
are not established by that result.

Local persistence continuation (2026-10-29): an explicit SqlRecoveryRepository now
implements the atomic contract using one SqlConnectionInterface session, validated
qualified tables/account columns and the existing PasswordCodec. It is packaged,
not automatically composed or activated. Its owned SQLite translation fixture
tests SQL shape and rollback; it does not establish SQL Server schema/permissions,
driver row counts, locking/concurrency or deployment approval. Production
active-draft composition and mail configuration remain open.

Local composition continuation (2026-10-29): DraftRecoveryProvider now selects the
existing SQL recovery repository from the activated credential projection plus
its owned reviewed email column, with one account-role transport and explicit
qualified website request storage. Snapshot guards reject configuration drift,
including before transaction return. Recording-transport tests cover this bounded
composition; no production handles or mail are configured. Website-allocated
identity recovery remains unsupported pending review, and SQL Server/concurrency,
full flow composition and installation gates stay open.
