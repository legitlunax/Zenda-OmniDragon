# Registration, recovery and account-setting workflows

Phase 4B slice, 2026-10-09. Nine existing Account workflows now coordinate persistence and mail through explicit dependencies. The five module controllers, forms, URLs, messages, redirects, credential formats and policy rules retain their existing contracts. This is an extraction, with no schema, mail-template or account-data migration. [The roadmap](REFACTOR_PLAN.md) records executed checks and limits.

## Responsibilities and composition

Separately requested follow-up, 2026-10-12: [authentication session recovery](../AUTH-SESSION-RECOVERY.md) cleans conflicting website cookies in `Security/Session` and refreshes login/registration form tokens through the existing same-origin session API before native submission. CSRF comparisons, rate limits and account workflows remain unchanged. This support fix does not resume the closed refactoring engagement.

| Boundary | Responsibility |
| --- | --- |
| [Registration](../../modules/register.php), [recovery](../../modules/forgotpassword.php), [verification](../../modules/verifyemail.php), [password](../../modules/usercp/mypassword.php), [email](../../modules/usercp/myemail.php) controllers | Existing authentication/active/request checks, submitted fields, module messages, forms and session-rate behavior; unchanged source |
| [Account compatibility facade](../../includes/classes/class.account.php) | Preserve the nine public untyped method signatures; invoke workflows; map success outcomes to the existing messages, login and redirects |
| [Workflows](../../includes/backend/src/Account/Workflows.php) | Existing validation order, configuration reads, verification/time/random rules, mutation/mail ordering and method-specific exception policy; return success outcomes without message/redirect/login calls |
| [WorkflowRepository](../../includes/backend/src/Account/WorkflowRepository.php) | Explicit persistence contract with legacy inputs and result shapes |
| [LegacyWorkflowRepository](../../includes/backend/src/Account/LegacyWorkflowRepository.php) | Move private/direct Account registration/request/credential SQL behind the contract; delegate inherited validated common reads/writes to the same Account object |
| [CredentialCreationException](../../includes/backend/src/Account/CredentialCreationException.php) | Stable internal duplicate/false-insert reasons translated by Workflows to the existing `error_10` / `error_22` text |
| [WorkflowMailer](../../includes/backend/src/Account/WorkflowMailer.php), [LegacyWorkflowMailer](../../includes/backend/src/Account/LegacyWorkflowMailer.php) | Create a fresh existing Email instance, apply template/ordered variables/recipient and send; leave failure policy to the workflow |
| [WorkflowFactory](../../includes/backend/src/Account/WorkflowFactory.php), [Kernel](../../includes/backend/src/Kernel.php) | Build a workflow using the already initialized Account's owning connection, password codec and debug/default-serial values; resolve no new connection |

Kernel's `account.workflows` service is a lazy factory. Resolving it performs no account, SQL, mail or configuration work. Account constructs a fresh workflow for each operation, passing its existing `memuonline` and PasswordCodec rather than resolving another connection. The inherited common constructor still obtains MuOnline and then Me_MuOnline before its existing codec/configuration setup. Direct callers without `backend()` use the same factory locally; the established autoloader/class map stays in place.

The factory injects module configuration, the existing website configuration call, translation, lazy request IP/base URL readers and the same Account's public password-verification-link/recovery-code hooks. Subclass overrides remain effective. Workflows retains weak scalar coercion because the original code accepts integer timestamp inputs to `md5()` and generated integer passwords; stricter scalar handling would change PHP 7.4 behavior.

Shared common validation, credential comparison/update, account/online reads and password-request helpers remain unchanged. They are reached through the repository adapter, including their true/false/null distinctions and expired-request cleanup. Validator, encoding helpers and PHP date/time/random functions remain compatibility dependencies. The Season 1 configuration callback deliberately retains the original `config(key)` call without a return flag, including that helper's legacy echo/return behavior. This slice does not claim that every inherited helper is now a pure repository or domain rule.

## Workflow and response contracts

| Existing Account method | Preserved coordination and response owner |
| --- | --- |
| `registerAccount` | Validate fields, read register settings and check username. EVS checks pending username/email, inserts a pending request and sends verification mail, then the facade emits `success_18` with no login/redirect. Direct signup creates credentials, performs optional Season 1/welcome work, then the facade emits `success_1` before automatic login or a five-second meta refresh to `login/`. |
| `verifyRegistrationProcess` | Read matching pending username/key, decode credentials, create the account, delete pending request, perform optional Season 1/welcome work; facade emits `success_1` and the same five-second login refresh. |
| `changePasswordProcess` | Validate fields/credentials and offline state, update password, obtain account data and attempt notification; facade emits `success_2`. |
| `changePasswordProcess_verifyEmail` | Validate credentials/offline state/pending request, obtain account data, generate six-digit code/link, insert request and mail; facade emits `success_3`. |
| `changePasswordVerificationProcess` | Decode/validate link inputs, load request/configuration, check timeout/code, load account/password and offline state, update, notify, then delete request; facade emits `success_5`. |
| `passwordRecoveryProcess` | Validate email/IP/existence, retrieve ID/account, generate current-day recovery key/link and mail; facade emits `success_6`. |
| `passwordRecoveryVerificationProcess` | Validate decoded ID/email existence/account/key, generate an eight-digit password, update and mail; facade emits `success_7`. |
| `changeEmailAddress` | Validate ID/new email/IP and duplicate/account data. Verification mails a same-day key/link to the old address; direct mode updates email. The existing email controller chooses `success_19` / `success_20`. |
| `changeEmailVerificationProcess` | Decode ID, validate email/duplicate/account/current-day key, then update. Verification controller retains `success_20`. |

All facades still return null. Internal registration outcomes retain the already-read configuration so the facade can decide automatic login after the success message without rereading settings. Other successful service methods return their existing success phrase key or no outcome for controller-owned email messages. No credentials or account rows become template/API view data.

Password-request and both recovery facades preserve the original catch around success translation/rendering as well: an Exception maps to the same debug text or `error_20` / `error_23`; an engine Error propagates unchanged. Their service call occurs before that presentation catch, so validation and mail failures are not caught or delivered twice.

Registration's existing module CSRF and IP/session rate rules stay unchanged. Successful automatic login can terminate before that module's later rate-counter increment; delayed meta refresh returns and permits it. The password controller still constructs common for its pre-submit pending-request check and a separate Account for submission. Verification operation 1 is password, 2 is registration, and the original default branch handles email changes. Missing fields/authentication/active flags retain existing redirects and messages. No additional request guard or token rule was added during extraction.

## Persistence, delivery and time

Credential creation alone owns a transaction. PasswordCodec prepares the same expression/positional bindings before entering the existing account connection's transaction. The callback's owning database performs the strict `SELECT TOP 1 ... WITH (UPDLOCK,HOLDLOCK)` absence check and mapped INSERT. Duplicate and false INSERT results roll back; Workflows then translates their internal reasons to the old localized failures. Other database/transaction exceptions preserve their original objects. No driver, affected-row requirement, shared-connection mode or transaction scope was changed.

Pending-registration deletion, suppressed Season 1 inserts, password/email updates and password-request insert/deletes retain their separate timing. Password validation/update still checks exactly one username identity, uses canonical stored spelling for all four supported credential modes, and binds the account ID. Legacy failed reads/writes are not globally converted to strict repository results.

Each delivery uses a fresh Email with the existing template, variable order and recipient. False `send()` returns remain ignored; catches handle Exception, while engine Errors propagate. Direct password notification ignores mail Exceptions in both modes. Registration/welcome and verified-password completion ignore them outside legacy debug mode. Password request/recovery request/recovery completion map them to their original debug text or generic phrase; email-change verification returns its existing failure outcome. A successful write can therefore precede a delivery error, and debug verified-password mail failure can prevent request deletion. No retry, rollback or delivery-outbox behavior was introduced.

Mail date sampling and row/configuration field reads use deferred Closure values, evaluated by the adapter at the original ordered `addVariable` / `addAddress` stage after Email construction and template selection. Plain values pass through unchanged. This preserves warning/failure order and avoids sampling a date earlier if Email construction is slow. Shared diagnostic hooks remain nonthrowing for warnings; native SMTP behavior remains unverified.

Pending password activity uses `now < expiry`; verification rejects only `expiry < now`. Registration pending reuse checks expiration, while direct registration verification retains its existing lack of an expiry check. Recovery keys use the PHP local date; email keys use that date's `23:59`. Encoding helpers, random generators/ranges and existing stateless URLs remain unchanged. Missing pending-registration rows retain legacy warning/cleanup behavior.

## Remaining boundaries and verification

The original immediate signup shared-email allowance, recovery email-membership behavior and lack of a recovery-completion online check remain characterized behavior. Request guards, token algorithms, password-bearing mail/pending storage and ignored deletion failures require their own policy/security review; changing them would exceed a behavior-preserving extraction. Common/login/Admin identity persistence, account country/server reads and unrelated features are outside this slice.

[TESTING](../development/TESTING.md) catalogs synthetic workflow, controller, repository and production-composition fixtures. Characterization captures real Account/common mutation/mail/message order and seven exact form HTML hashes before extraction. Repository fixtures check mapped SQL/bindings, same owner, codec formats, rollback and original exception identity. Controller workers replace Account/common/CSRF/session/redirect boundaries and execute no installed bootstrap. Composition fixtures use an owned temporary Kernel root and reject additional connections or real delivery.

Live MSSQL transaction/driver behavior, SMTP delivery, Apache/session cookies and real automatic login are unexecuted. The passing fixtures certify their explicit synthetic contracts. For rollback, restore Account and Kernel composition and remove the workflow service/repository/mail/factory files together; leave the unchanged common/controllers/login/Email implementations and earlier account/public-read fixes intact. No data or schema migration is needed.
