# Ranking caches and persistent website sessions

NewRankings owns `includes/cache/newrankings_<slug>.cache`. The homepage's top guilds and the NewRankings guild score panel both obtain their rows through `NewRankings::getOrFetch()` using the same active guild definition. The guild directory's recruitment and online information remain supplementary live data; they do not determine score-ranking order.

Ranking snapshots use versioned JSON with associative rows, a generation timestamp and a hash of their query/display definition. Legacy positional files and malformed files request a refresh on access. Changing a ranking definition invalidates the old snapshot immediately; empty successful results replace old results instead of leaving old guilds visible. Failed database reads and writes preserve previous snapshots. Guild rankings add `G_Name ASC` as a tie breaker when no name order was configured. Updates use a temporary file followed by replacement, so readers receive a complete snapshot.

The Automatic Tasks producer `includes/cron/rankings.php` refreshes expired active rankings. Register it through the owner-only setup action in Rankings Manager (default polling interval: 60 seconds), or add it in Automatic Tasks. Each ranking's `cache_ttl` remains its snapshot lifetime; zero uses 300 seconds. An expired, missing or definition-mismatched snapshot also requests a locked task run on access. Configured tasks honor pause and retry backoff, serving the previous matching snapshot when a run fails or cannot acquire the lock. New or changed definitions with no matching snapshot remain empty until updates resume. Manual Run now forces every active snapshot to rebuild without enabling a paused task. Unconfigured installations retain refresh-on-access compatibility. Renaming or deleting a ranking removes its old snapshot only after the database mutation succeeds.

Website and API sessions use the same `Security\Session` service and `SessionIdentity` policy. The configured defaults in `includes/config/modules/login.xml` are:

| Setting | Default | Behavior |
| --- | --- | --- |
| `enable_session_timeout` | `0` | No inactivity logout |
| `session_timeout` | `3600` | Minimum one hour if inactivity logout is enabled |
| `persistent_session_days` | `365` | Login cookie expires after one year; visits renew it daily |

The login settings screen in AdminCP exposes these controls. Set persistence to zero for a browser-session cookie. Changing persistence affects newly issued/renewed cookies; explicit logout takes effect immediately.

Session files live in `includes/cache/sessions/`, protected by the existing `includes/.htaccess` denial. The directory belongs to this installation, so other XAMPP applications' session garbage collection cannot remove its sessions. PHP session retention is aligned with the configured cookie lifetime. Cookies use a name derived from the installation root, the installation's URL path, HttpOnly and SameSite=Lax; HTTPS adds Secure. Session IDs rotate on login and admin entry, retaining their persistence settings.

The session-cookie namespace changed from shared `PHPSESSID`. Existing visitors must sign in once to start the new private session. Closing/reopening the browser then preserves a successful login. Clearing cookies, deleting the private server cache or reaching the cookie's expiry still requires signing in again. Manual logout destroys the server session and deletes the browser cookie, so the old cookie cannot restore authentication.

Saved usernames and color choices remain in browser localStorage. Passwords and authentication/session tokens are never placed there. Authentication remains server-side; authenticated HTML/API responses retain their no-store behavior.

Regression coverage under `dev/tests/` includes cache upgrades, changed definitions, empty and corrupted caches, deterministic ties, exact homepage/guild-panel order, inactivity policy, cookie persistence, browser restart, expiry/CSRF continuity and cookie replay after logout. Session HTTP tests use a temporary isolated local PHP server and synthetic identity; no real account is logged in or modified.

Read-only ranking diagnostics: `php dev/tools/newrankings-diagnostic.php`. Source backups are outside the webroot at `C:\Users\gonza\.codex\backups\webengine-persistence-20261002`.
