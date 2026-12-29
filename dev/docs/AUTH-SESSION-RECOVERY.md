# Login and registration session recovery

Requested on 2026-10-12 after Chrome reported an invalid security token while Edge could log in. Public live probes passed token checks with fresh sessions on both production hostnames. The affected Chrome profile's cookies were not inspected, so its exact cause remains unconfirmed.

`Security/Session.php` detects duplicate copies of the website's own session cookie in the raw Cookie header. It expires that name at the current request's path prefixes, website root, prior PHP cookie path, current host and applicable www/parent or previously configured domain scopes. Other cookie names are untouched. Cleanup follows `session_start()` because PHP removes earlier Set-Cookie headers for its session name. The replacement cookie is issued last with an explicit host-only domain, HttpOnly, SameSite=Lax and the existing HTTPS Secure policy.

Different cookie values create a fresh anonymous session. Identical duplicate values preserve the existing identity while their competing scopes are cleaned. Ordinary single-cookie sessions retain their names and existing persistence and expiry policy. Old server-side sessions are not deleted by this cleanup; conflicting cookies never select an authenticated identity based on their order.

Both auth forms load `templates/default/js/auth-session.js`. Before their native POST, it obtains the current token from the existing same-origin `api/v1/session` endpoint, bypassing caches and refusing redirects. Only the token is requested; usernames and passwords stay in the form until normal submission. `requestSubmit()` preserves validation and the named submit button. Pending submissions are deduplicated. A failed or malformed refresh shows a localized message and restores controls after a ten-second timeout. Unsupported browsers and JavaScript-disabled browsers retain native form behavior.

This handles expired or rotated sessions and forms restored from browser history. Existing PHP CSRF comparisons and login/registration rate checks remain in place. Invalid submissions are never silently accepted or replayed. Browser policies that prohibit site cookies still need to allow the site's session cookie.

## Deployment

Back up and upload these four files together, preserving their paths:

- `includes/backend/src/Security/Session.php`
- `modules/login.php`
- `modules/register.php`
- `templates/default/js/auth-session.js`

The archive is `dev/artifacts/auth-session-fix-20261012/zendamu-auth-session-fix.zip`. It includes only those files and installation notes; installed configuration, credentials, caches and tests are excluded. The existing `api/v1/session` endpoint must remain reachable; its live availability was verified read-only. Open a fresh HTTPS login page after deployment to load the new form hooks. Browsers sending conflicting identities will need to authenticate again. No database migration is required.

## Verification

- PHP 7.4 syntax passed for the three application PHP files and modified PHP fixture sources. JavaScript syntax passed.
- `dev/tests/sessions.php`: **30** native HTTP/cookie/CSRF checks against an owned synthetic installation. Covers persistence, expiry, ambiguous and identical duplicates, inherited domain/path cleanup, invalid-token rejection and stable replacement cookies.
- `dev/tests/auth-session-ui.js`: **18** source-only DOM/transport checks. Covers stale forms, named/Enter submission, subfolders, deduplication, privacy, malformed responses, retry, timeout and unsupported-browser fallback.
- Actual login and registration modules ran in a fresh Chrome context against the dedicated synthetic router. Both completed with deliberately stale form tokens. A synthetic shadowing page cookie was removed by the server. No console errors occurred. Login/account boundaries were fake; no installed bootstrap, scheduler, database, provider or real account was used.
- **33 PHP and 12 JS suites** from the reviewed offline plan passed. `diagnostic-boundaries.php` failed its unrelated Xsolla unexpected-failure/service-correlation assertion. That fixture mocks payment runtime and does not load the changed session implementation or auth forms. The normal runner stopped there; a separate plan-based continuation ran the remaining 29 reviewed suites successfully. The full aggregate is not reported as passing. Registration's **85** controller checks include recovery-hook assertions and compare the original UI after removing only the new hooks.

These are local results; the patch has not been uploaded to the live host. The owned HTTP/browser fixture was stopped and removed. Session tests remain separate from the no-HTTP offline allowlist.
