# Website improvements — 4 October 2026

The current template now loads substantially less artwork, serves its core scripts locally, and shares accessible navigation and reliable event timing across public and account pages.

## Delivered changes

| Area | Result |
| --- | --- |
| Artwork | 12 full-resolution PNG display assets converted to WebP at quality 84; originals retained. 24,507,844 bytes became 2,007,884 bytes, a 91.8% reduction for this asset set. This measures file size, not a claimed page-load-time improvement. |
| Dependencies | Public jQuery upgraded from 2.2.4 to 3.7.1 and Bootstrap CSS/JS from 3.3.7 to 3.4.1. Both scripts are local, pinned, and protected by integrity hashes. Bootstrap's existing major version preserves the site's markup conventions. Admin vendor libraries are separate. |
| Initial loading | Removed unused slider and Facebook SDK requests. Discord loads after the visitor opens community chat, with a loading state, timeout, retry, and direct Discord link. |
| Caching | Public template assets receive a one-hour browser cache policy. Session HTML stays `no-store`; no account or API response is made publicly cacheable. Compression is configured only when Apache's deflate module is available. |
| Navigation | Added compact account/download/ranking shortcuts. Mobile controls have larger touch targets; menus remain usable without JavaScript. |
| Accessibility | One main landmark per page, a working skip link, visible keyboard focus, translated button labels, reduced-motion support, and a back-to-top control removed from keyboard navigation when hidden. |
| Events | Homepage and calendar use the same server-clock controller, five-minute activity windows, polling, request deduplication, and timeout recovery. Active events sort first on the homepage. Pagination preserves the selected page; dates display in the configured timezone. Background tabs stop polling. |
| Localization | Shared controls use English, Spanish, or Portuguese. Login, registration, recovery and account services now have useful translated browser-tab titles while retaining `noindex`. |
| Test tooling | Live tests share a validated local base URL. The obsolete `/webengineExample/` assumption is removed; use `WEBENGINE_TEST_BASE_URL` for another local installation. |

## Verification

The full `php dev/run.php --node` run passed all **56 suites/check groups**, including backend, payments, administration, account services, public pages and JavaScript interactions. The Hall of Honor check requires an actual read-only database connection; it passed with the normal connection available outside the execution sandbox. No purchase was delivered and no real game/account mutation was submitted by the tests.

The final semantic-markup and metadata refinements were additionally checked with the affected storefront, Community Rewards, shared UI, public HTTP and SEO suites. The shared HTTP suite now covers 108 assertions, and the SEO unit suite covers 28.

Browser review covered the homepage at 390 px and 1440 px, mobile menu opening, language switching, login rendering, and a real scheduled event changing from its countdown to Active at noon in server time. Neither tested viewport had horizontal page overflow. The original English language selection was restored. The loaded local scripts produced no new browser console errors during the reviewed page loads.

The optional `dev/tests/vendor-runtime.html` fixture provides manual checks for legacy dropdowns, tabs and tooltip sanitization. It was not executed by the browser automation: that browser blocks `file:` URLs. It is not counted in the 56 automated suites.

Automated regression output: `dev/logs/site-evolution-validation.txt`. Visual review captures: `dev/screenshots/`. These locations are denied to HTTP clients by the existing `/dev/` access rule.

## Maintenance

- Rebuild display artwork with `php dev/tools/optimize-artwork.php --apply`. The command preserves PNG originals and updates `dev/artwork-manifest.json`.
- Shared styling: `templates/default/css/site-experience.css`; shared controls: `templates/default/js/site-experience.js`; shared translations: `templates/default/inc/site-copy.php`.
- Event behavior: `templates/default/js/event-calendar.js`; homepage markup: `templates/default/inc/modules/home.php`.
- Updated CSS references use WebP assets. Keep those files with their corresponding template when copying or deploying the site.
- Existing source files changed in this pass have `.bak` snapshots under `dev/backups/site-evolution-20261004/`. Restore individual files by removing the `.bak` suffix when copying to their original relative locations. Restore the template, CSS references and dependency selection together when reverting the public dependency upgrade.
- The site remains on the installed PHP/Apache runtime. This pass does not migrate the database, change hosting, or redesign the separate administrator theme.

## Vendor references

Pinned jQuery comes from the [official jQuery release distribution](https://releases.jquery.com/jquery/). Bootstrap 3.4.1 files and their published integrity values are documented in [Bootstrap's official installation guide](https://getbootstrap.com/docs/3.4/getting-started/). License banners are retained. The only alteration to the downloaded Bootstrap stylesheet is its local font path and removal of an unavailable source-map reference.

The on-demand chat uses the provider's documented [Crate toggle API](https://docs.widgetbot.io/embed/crate/api).
