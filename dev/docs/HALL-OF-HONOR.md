# Hall of Honor

Public route: `/newrankings/hall-of-honor/`. Its tab appears immediately after Hall of Fame. Hall of Fame's competitive rankings remain unchanged; purchase-based positions belong to Hall of Honor.

`rankings.honor` is a read-only backend service (`Payments\HallOfHonor`). It includes orders only when all of these conditions hold:

- Status is `paid`, delivery is confirmed and `paid_at` exists.
- Gateway is PayPal, MercadoPago or Tebex.
- The provider transaction ID is nonempty and the stored purchase price is positive.

These transaction IDs are persisted by the verified payment-completion pipeline. Free Test orders, pending/failed/refunded orders and manual deliveries without provider transaction evidence do not qualify. Historical duplicate transaction records count once per provider. The page does not create orders, perform verification requests against providers or deliver rewards.

A historical order marked `paid` can still lack a provider transaction or `paid_at`. Those orders remain excluded until the payment is verified. Verified callbacks now fill missing evidence for an already paid, delivered purchase without resending its VIP/coins. Conflicting transaction IDs, reused provider payments and refunded/inconsistent states require manual review.

For MercadoPago, `php dev/tools/mercadopago-reconcile.php <local-order-id>` searches the provider by the local reference and runs the production payment validator in read-only mode. This includes validating the original USD checkout when the approved payment is in ARS. Add `--apply` to record the evidence only after exactly one payment verifies; the order must still be paid and delivered under a database lock. This maintenance mode never delivers rewards or changes provider state, and it invalidates the public honor snapshot after success. It is excluded from the regression runner.

Pass a local order ID or `--paid` to `dev/tools/hall-honor-diagnostic.php` to inspect exclusion reasons and matching log event types without printing account identities or transaction/order tokens.

All eligible account IDs are grouped, with no top-N exclusion. Positions use total recorded purchase value, descending; ties use the first verified purchase time and then the internal account ID. Values use the price/currency saved on the order, excluding any additional provider checkout fees/taxes not recorded there. Multiple currencies require explicit conversion rates into the configured base currency; a missing rate fails closed instead of producing an incorrect ranking. Current store orders use USD.

Native account IDs resolve current account names internally. All current characters are then loaded in batches through the configured server schema mappings. Accounts without characters, including historical accounts no longer available, retain an anonymous numbered card. Each account occupies one position; all its characters appear in that card.

The public DTO and cached entries contain only `position` and character `name`/`class`. Account names/IDs, amounts, transaction IDs, currencies, purchase counts and payment details never reach the rendered cards, HTML data attributes or public cache entries. Characters have their usual public profile links. Spanish, Portuguese and English presentation is supported.

Configuration: `includes/config/hallofhonor.json`.

| Setting | Purpose |
| --- | --- |
| `active` | Enables contributor data |
| `base_currency` | Internal ranking denomination |
| `currency_rates` | Value of one unit of each order currency in the base currency; base rate must be 1 |
| `cache_seconds` | Sanitized snapshot lifetime; default 60, zero disables caching |
| `page_size` | Account cards per page; default 24, between 1 and 100 |

The private snapshot is `includes/cache/hall-of-honor.cache`, protected by the existing includes-directory access denial. Refreshes reflect new verified purchases, refunds and character changes within the configured TTL. Writes replace a complete temporary file, and configuration changes invalidate the snapshot. Card styles live in `templates/<template>/css/components/hall-of-honor.css` and follow the selected palette.

Tests: `php dev/tests/hall-of-honor.php` uses isolated SQLite fixtures for eligibility, provider deduplication, currencies, totals/ties, all-character expansion, privacy, caching and pagination. `php dev/tests/hall-of-honor-http.php` verifies the live read-only route, adjacent navigation and template stylesheet. Both are included in `php dev/run.php`.

`php dev/tools/hall-honor-diagnostic.php` reports eligible order counts by gateway/currency without showing accounts or amounts. No schema migration or real purchase is needed to enable this page. Sources from before this change are backed up outside the webroot in `C:\Users\gonza\.codex\backups\webengine-hall-honor-20261002`.
