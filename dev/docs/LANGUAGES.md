# Website languages and language editor

AdminCP → Backend → **Language editor** replaces the former phrase listing at the existing `phrases` route. English, Spanish, Russian, Simplified Chinese, Japanese, Vietnamese, Portuguese and Hindi have complete bundled interface catalogs. Existing Romanian, Filipino and Lithuanian installations remain selectable and use English for missing phrases.

| Language | Internal code | HTML language |
| --- | --- | --- |
| English | en | en |
| Spanish | es | es |
| Russian | ru | ru |
| Simplified Chinese | cn | zh-Hans |
| Japanese | ja | ja |
| Vietnamese | vi | vi |
| Portuguese | pt | pt |
| Hindi | hi | hi |

The legacy `cn` route/session identifier is preserved. Native language labels, Unicode text, HTML language attributes, social metadata and CJK/Hindi font fallbacks support the selected script. Shared navigation, authentication, account, character, guild, Castle Siege, commerce, events, support, legal-page and metadata dictionaries use the same catalog. Administrator-authored news/legal content, promotions, game definitions and player messages retain their own content editors; interface localization does not automatically translate that authored content.

Every installed standard language has a flag in the public selector. Japanese, Vietnamese, Hindi, Filipino and Lithuanian reuse the existing `templates/default/img/flags/` country icons; the original language icons remain unchanged. Unknown installed languages use the bundled default flag. No external images are requested.

## Editing

Choose a language, section and filter, or search source text, translation or phrase key. The panel shows English source alongside the effective translation, bundled/fallback/edited counts and 30 phrases per page. Save applies that page. **Restore bundled text** removes an edited override. Staff may browse; owners alone may save. Forms also work without JavaScript; JavaScript marks unsaved rows and warns before leaving them.

New translations include machine-assisted additions produced locally using Argos models/CTranslate2. Existing compatible translations and reviewed common navigation/game terms were retained. Structural validation verifies UTF-8, placeholders and HTML, but does not certify linguistic accuracy. Native-language review is recommended, especially for longer explanations and game terminology; the panel exposes all shared phrases for refinement.

Saves require POST, owner access, CSRF, a complete bounded form and the revision displayed when the page opened. Concurrent edits reject stale saves. Validation is atomic: invalid UTF-8, empty required text, unknown keys, changed printf placeholders or modified HTML tags/attributes reject the whole page. Rejected text remains escaped in the form for review. Runtime text changes on subsequent requests.

## Visitor country and manual preferences

With the visitor selector enabled, automatic country detection defaults to enabled even when an older configuration has no `language_auto_detect` key. **Website Settings → Appearance** can disable it. A new public visitor receives the supported country language; unavailable languages, unknown countries and lookup failure use English. India maps to Hindi; Chinese-speaking country mappings use the requested Simplified Chinese catalog. Country is only a starting hint: multilingual visitors can choose another language.

An explicit choice takes precedence over detection. It persists in the existing session and a one-year `we_language` cookie scoped to the website base path, with HttpOnly, SameSite=Lax and Secure on HTTPS requests. Existing selected-language sessions are preserved and receive the preference cookie. Automatic selections are stable for the session and are reevaluated when detection mode changes. Disabling automatic detection uses the configured default for visitors without a manual choice. Disabling the visitor selector retains the existing configured-language policy.

Detection runs before public phrases load; it does not run for AdminCP/API/cron entries. The service accepts `CF-IPCountry`/`CF-Connecting-IP` only from exact addresses already configured as trusted proxies in Backend/API settings. Other forwarded country/IP headers are ignored. Otherwise it uses the directly connected public IP. Private, reserved, loopback and invalid addresses never trigger a lookup.

The optional country-only provider is HTTPS `ipwho.is`, requesting only `success,country_code`. It requires outbound HTTPS and PHP cURL, validates TLS, forbids redirects, caps responses at 4 KB, connects within 350 ms and stops within 900 ms. A failure does not block page rendering. A global 900-request/24-hour budget bounds external requests. Country results cache for seven days; unsuccessful responses cache for one hour. These are best-effort hints and can be inaccurate for VPNs or proxies.

The private `includes/cache/localization/visitor-language.json` cache holds SHA-256 address identities, country codes and expirations, capped at 2,000 entries; it does not store raw visitor IPs. The provider necessarily receives the queried public IP. Lookup-rate state is stored beside this cache. Cache/transport failures safely fall back to English. No API credentials, schema changes or new scheduled tasks are required.

## Source and runtime integration

`includes/backend/src/Localization/` contains the catalog, editor, country lookup and preference services, registered lazily in Kernel. Legacy `Handler`, public dictionaries and the language-switch route remain compatible. Public templates request only the active language plus English fallback rather than loading every catalog.

`includes/languages/<code>/interface.json` stores bundled modern/legacy additions. Existing trusted PHP language files remain readable. Owner edits go into data-only `overrides.json` using the existing locked atomic configuration writer; editable strings never become executable PHP. Resolution is English bundle/overrides, then selected-language bundle/overrides. Keep language directories writable for the web-server identity when using the editor. Preserve overrides when updating customer deployments; do not copy an installed site's overrides into clean release defaults or private recovery checkpoints.

## Verification

Run these explicit reviewed synthetic fixtures from the website source:

```powershell
& C:/xampp/php/php.exe dev/tests/localization.php
& C:/xampp/php/php.exe dev/tests/languages-ui.php
& C:/xampp/php/php.exe dev/tests/visitor-language-entry.php
node dev/tests/languages-ui.js
```

They use owned temporary catalogs/caches, injected transports/cookies, synthetic identity/CSRF and the actual editor/authentication/Handler views. No installed bootstrap, ordinary CMS HTTP, real geolocation requests, SQL or player accounts are used. `languages-ui.php --render` leaves one uniquely named system-temporary preview directory, prints its exact path and must be followed by file-only browser inspection with non-file requests blocked, then deletion of that exact owned directory. The normal fixture cleans all its files. These focused fixtures remain outside the closed offline runner allowlist.

Browser checks cover all eight login scripts and Japanese/Hindi editor previews at 390 and 1366 pixels. The existing offline baseline remains required. Production country accuracy, outbound-provider availability and native linguistic review are separate deployment checks; no release or publication is implied.
