# External website redirect correction

The shared `redirect()` helper resolved every destination through `websiteUrl()` before selecting its redirect mode. Complete external HTTP/HTTPS URLs therefore reached `Http/Url::path()` and raised `Invalid internal URL path.` before the external mode could send its Location header. Community Rewards, legacy voting and AdminCP cache-manager redirects use this external mode.

`redirect(3, $location)` now validates a complete HTTP/HTTPS website URL with `Http/Url::external()` and sends that exact destination, preserving its query string, port, capitalization and fragment. An empty destination uses the website base. Internal immediate/delayed redirects continue using the existing path validator and login return-location behavior. Unsupported schemes, missing hosts, raw whitespace/control bytes and backslashes are rejected before an external Location header is sent.

The VIP Shop controller uses internal URLs for its six gateway entry routes. Hosted checkout adapters for PayPal, MercadoPago, Tebex, Paymentwall and Xsolla already send the provider destination directly in Location headers and do not pass it to the internal helper. Their payment, callback, reward, cooldown, delivery and idempotency rules were not changed. Social-sharing destination links and Discord authorization likewise avoid the faulty internal-path conversion.

## Executed verification

- `dev/tests/url-redirects.php` reproduced the real external redirect failure before the fix. After the fix, **35 checks passed** against actual helper declarations, the Community Rewards/VIP Shop controllers and the Tebex checkout adapter. The native loopback HTTP fixture uses synthetic service doubles, never loads the installed bootstrap, never connects to SQL/providers, never follows external destinations and removes its own files.
- Coverage includes configured vote links and provider URLs, exact queries/fragments/ports, same-site absolute AdminCP links, invalid schemes/control bytes, strict internal paths, delayed redirects, login return state, one synthetic vote service invocation, all six VIP gateway entry routes and a hosted Tebex 303.
- Community Rewards rendering: **135 checks passed**. Existing Tebex checkout/delivery policies: **41 checks passed**. Commercial license/URL/encoder contracts: **269 checks passed**.
- All **34 PHP and 12 JavaScript offline suites passed**; the two changed application files and new fixture passed PHP 7.4.33 syntax.

Only the two approved source hashes (`includes/functions.php`, `includes/backend/src/Http/Url.php`) were updated in the existing frozen commercial manifest. Earlier customer ZIPs retain their old source and need regeneration to acquire this fix. No customer license, installed configuration, game account, database, live payment or XAMPP setting was changed. Actual remote-provider navigation/payment completion was not exercised.
