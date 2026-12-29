# Paymentwall for VIP Shop

Open AdminCP > VIP Store > Paymentwall. Enter the Paymentwall project key,
secret key and the Digital Goods custom-price widget code. Save all settings.
Paymentwall appears in the player store when enabled and configured. Test mode
limits checkout to accounts with AdminCP access.

Set General > Site Base URL to your actual public site or leave it empty for
the detected address. The Paymentwall tab has optional success, failure and
pingback URL overrides. Empty fields use the site URL. Older `example.com`
placeholders are ignored. A custom pingback address must reach the deployed
Paymentwall webhook adapter; changing the URL field does not create a new route.
Buyer return URLs only navigate the browser. Signed pingbacks deliver rewards.

In Paymentwall project settings:

1. Select Digital Goods with a custom-price, one-time widget. Enable widget
   signature validation. Select signature version 3 (SHA-256) for widget calls
   and pingbacks.
2. Set the pingback URL shown in AdminCP, using the site's public HTTPS address:
   `https://your-domain/api/payments/paymentwall-webhook.php`.
3. Add custom pingback parameter `pw_amount` with the Paymentwall-provided value
   `PRODUCT_PRICE`, and `pw_currency` with `PRODUCT_CURRENCY_CODE`. These values
   must come from Paymentwall, not from OWN widget parameters.
4. Enable the Test payment method for the project, test with an administrator
   account, then switch the module to Live for normal players.

Open the deployed pingback URL without parameters first. A configured endpoint
returns HTTP 401 with `Invalid signature`. A 404 means the adapter is missing at
the public address; both the public adapter and its backend dependencies must be
deployed there. This reachability check does not fulfill a purchase.

To use Paymentwall's Test Pingback Tool, create a pending Paymentwall purchase
with an administrator account. Use its 64-character order token for `goodsid`,
its exact game username for `uid`, and the stored price/currency for `pw_amount`
and `pw_currency`. Use signature version 3 and test mode. Both the test payment
method's `t...` references and the Tool's normal references with `is_test=1` are
accepted only for administrators in test mode. Tool references are stored with
a sandbox prefix so they cannot count as live Hall of Honor contributions.

Localhost cannot receive Paymentwall's server callbacks. Set General > Site Base
URL to the public deployment address. MU accounts do not need an email. Players
enter a receipt email at the Paymentwall checkout step, in both test and live mode.
The email is passed to Paymentwall for that payment only; it is never stored on
the MU account or local order. No placeholder email is generated. The order
recipient remains the authenticated game username.

The integration signs the stored order amount, currency, order token and recipient.
It delivers only after an authenticated GET pingback, returning `OK` after a
successful transaction. Delivery failures return 503 for retry. Duplicate positive
and negative notifications do not credit or subtract rewards twice. Turning off new
checkout does not prevent outstanding signed payments from being fulfilled.
Verified live Paymentwall purchases also count in Hall of Honor. Paymentwall's
sandbox references are excluded from contributions.

Full currency refunds reverse the original reward. VIP refunds and partial refunds
retain goods and mark the order `refund_review` for staff assessment. Negative
notifications received before fulfillment block later delivery. Browser success
redirects display status only and never deliver purchases. Paymentwall orders
cannot change payment provider; create a new order to use another method.

No SQL migration is required: existing order gateway and transaction fields support
Paymentwall. The private handlers live in `includes/payments/paymentwall`; public
adapters exist under both `api/payments` and `api/vipshop`.

Validation:

```
C:/xampp/php/php.exe dev/tests/paymentwall.php
C:/xampp/php/php.exe dev/tests/paymentwall-checkout.php
C:/xampp/php/php.exe dev/tests/paymentwall-webhook-sql-http.php
C:/xampp/php/php.exe dev/tests/admin-vipshop-workspace.php
C:/xampp/php/php.exe dev/tests/paymentwall-http.php http://localhost/
```

The signed HTTP/SQL test starts a loopback PHP server and runs the actual public
adapters, webhook, backend runtime and shop against a disposable SQL Server
database. It checks native currency/VIP delivery, duplicate callbacks, refunds,
risk review, sandbox restrictions, and a trigger-induced rollback followed by
a successful retry. It clones only the production order schema, reads database
connection settings, and removes its test database and files in cleanup. No
live accounts, orders, wallets or payment credentials are changed.

The localhost HTTP check makes unauthenticated checkout/unsigned pingback
requests and, when a secret is configured, signs a random nonexistent order
to verify the real deployment can boot the backend and reach its database.
It never signs an existing purchase or delivers live goods. A real provider
test is still required to confirm Paymentwall project settings and routing.

References: [Digital Goods](https://docs.paymentwall.com/integration/widget/digital-goods),
[signatures](https://docs.paymentwall.com/reference/signature-calculation),
[pingbacks](https://docs.paymentwall.com/reference/pingback-home),
[custom parameters](https://docs.paymentwall.com/reference/pingback/custom-parameter),
[test payments](https://docs.paymentwall.com/sandbox/test-payment).
