# VIPShop Tebex setup

The UserCP shop creates a Tebex Headless basket, adds one existing package, and sends the buyer directly to Tebex checkout. The logged-in website account name is the Tebex `username`. Only a signed `payment.completed` webhook can deliver the saved VIP/coin reward; the return page never grants anything.

1. Run [6 - WEBENGINE VIPSHOP TEBEX.sql](./6%20-%20WEBENGINE%20VIPSHOP%20TEBEX.sql) in the website's MuOnline database. Alternatively, run `C:\xampp\php\php.exe sql\install-vipshop-tebex.php` from the website root. The migration adds three nullable columns and can be rerun.
2. Open **AdminCP → VIP Store → Tebex**. Enter your **Headless API public token** and **webhook signing secret** from the Tebex Developers dashboard. If basket creation requires authentication, also enter the **Private Key** from **Developers → API Keys**. Headless authentication uses **Public Token + Private Key**, only in server-side Tebex requests. Project ID belongs to the separate Checkout API and is optional here. Blank secret/key fields preserve saved values; the clear checkbox removes both Basic credentials.
3. Add mappings for your existing **one-time** packages: choose the shop product, enter the VIP days or coin multiplier, and enter the numeric Tebex package ID. Example: `vip_gold`, `30`, your Gold 30-day package ID. For `wcoinc_1000`, multiplier `10` means ten times the base amount currently configured in VIPShop; the mapped Tebex package must grant that entire amount. The integration buys quantity **1** of that package. Use a distinct package ID for each benefit. Unmapped choices are rejected before an order is saved.
4. Set the existing **Site Base URL** to your public HTTPS website address. Configure this URL in **Tebex → Developers → Webhooks → Endpoints**:

   `https://YOUR-DOMAIN/tebex/vipshop/webhook/`

   The AdminCP displays the concrete endpoint using your configured base URL. Subscribe to **payment.completed**, save the settings, and use Tebex's **Validate** button. Validation and payment requests both require `X-Signature`. Localhost cannot receive callbacks from Tebex.
5. Enable **Tebex payment method** and save. Purchase from UserCP while logged in. Confirm the selected package, account name and final price at Tebex, then verify the order becomes paid and the expected reward is credited. Resending the same webhook must not credit again.

## Package and store requirements

- Your Tebex store must accept MU Online account usernames. The integration sends `username` during basket creation and refuses checkout if Tebex does not return that username. Stores requiring Steam/FiveM authentication cannot use a MU username as a substitute.
- Tebex sets its own package price, taxes, coupons and currency conversion. Website prices are estimates for Tebex; website bulk discounts are not pushed to Tebex. Configure corresponding Tebex package prices/discounts yourself. Delivery validates package ID and quantity, not a comparison against a converted tax-inclusive total.
- Existing pending orders retain their original package and reward snapshot even if mappings change. Do not repurpose existing Tebex package IDs for different benefits; create new package IDs instead.
- A Tebex order cannot switch payment gateways. Create a new order to select another method. Reopening a pending Tebex order reuses its checkout link.
- One-time purchases only. Subscriptions, additional basket products, edited quantities and mismatched usernames are rejected for review. Do not add other packages to the generated basket.
- The old [legacy webhook](../tebex/webhook/index.php) is preserved. **Do not send these VIPShop payments to that old endpoint or configure a second delivery command for these packages**; that would create a separate reward path outside VIPShop's duplicate protection.

## Operations

Signed webhooks continue processing existing orders even if new Tebex checkout is disabled. Delivery failures return HTTP 503 for Tebex retry; use the existing AdminCP order list to inspect pending orders. PHP checkout/delivery errors go to the existing WebEngine PHP error log. If subscribed, non-completion events (refunds/disputes) are recorded in `includes/logs/vipshop-tebex-review.log` and require staff review; there is no automatic coin removal or VIP revocation. Do not manually resend an order unless you verified the payment in Tebex.

Test without payments: `C:\xampp\php\php.exe dev\tests\vipshop-tebex.php`.

Official references: [basket creation and usernames](https://docs.tebex.io/developers/headless-api/guides/baskets/create-a-basket), [adding packages](https://docs.tebex.io/developers/headless-api/guides/baskets/add-package-to-basket), [webhook signatures and events](https://docs.tebex.io/developers/webhooks/overview).
