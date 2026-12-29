# Payments

Commercial package repair, 2026-10-13: the manifest accidentally excluded Payments/Runtime.php as if it were a runtime directory. The filter and dependency audit are corrected; builds verify actual payment-runtime autoloading. The existing local website copy was repaired without running a payment, and a protected single-file ZIP patch is prepared for the live installation. See [repair scope and verification](PAYMENT-RUNTIME-PACKAGING-2026-10-13.md).

The payment subsystem supports PayPal, Mercado Pago, Tebex, Paymentwall, and the independent Xsolla provider, plus the existing administrator-only free test method. It runs on PHP 7.4 without Composer or a payment SDK. Private settings control Xsolla checkout availability; the website owner can select and save Production in AdminCP. This records explicit owner authorization without marking provider tests/security review completed. Sandbox WCoin/VIP fulfillment is supported, and its constraint upgrade was explicitly approved and applied on 2026-10-12 with enabled/trusted installed metadata verified; see [architecture, setup and verification](XSOLLA.md).

A later explicit request on 2026-10-12 switched the installed private Xsolla settings to Production; enabled/ready are true and other settings are preserved. The earlier approved constraint upgrade changed no account, balance or order. Actual public provider payment and resulting local reward delivery remain unverified, and the public webhook signature mismatch found during the 2208 investigation remains unresolved.

## Structure

| Responsibility | Location |
| --- | --- |
| Product pricing, orders and atomic VIP/coin fulfillment | `includes/payments/Shop.php` (`VIPShop`) |
| Shared public adapter and response policy | `includes/backend/src/Payments/Endpoint.php` |
| Browser session / server callback startup | `includes/backend/src/Payments/Runtime.php` |
| PayPal REST client and capture validation | `includes/backend/src/Payments/PayPal/Gateway.php` |
| Mercado Pago API client | `includes/backend/src/Payments/MercadoPago/Client.php` |
| Provider checkout and webhook controllers | `includes/payments/{paypal,mercadopago,tebex}/` |
| Mercado Pago verification and conversion handling | `includes/payments/mercadopago/Handler.php` |
| Tebex package mapping, checkout and signature validation | `includes/payments/tebex/Gateway.php` |
| Xsolla provider checkout, signed payloads, evidence/fulfillment and private settings | `includes/backend/src/Payments/Xsolla/`, `includes/payments/xsolla/` |
| Payment configuration and admin settings | `includes/config/vipshop.json`, `admincp/modules/vipshop.php` |

`backend()->services()->get('payments.shop')` provides the configured shop with its database dependency. The shop also accepts an optional database and configuration in its constructor, allowing isolated tests and trusted backend extensions. Original class loader files under `includes/classes/` remain as small compatibility adapters for modules and integrations that require them directly.

Provider scripts are private: the existing `includes/.htaccess` blocks HTTP access. Public files contain only bootstrap and dispatch calls. Checkout and callback logic are separate files under each provider. Mercado Pago's handler and controller use distinct filenames (`Handler.php` and `webhook.php`) for Windows compatibility.

## URLs

Prefix these paths with the deployed site's base URL.

| Provider | Checkout and callback | Supported existing URL |
| --- | --- | --- |
| PayPal | `api/payments/paypal.php` | `api/vipshop/paypal.php` |
| Mercado Pago | `api/payments/mercadopago.php` | `api/vipshop/mercadopago.php` |
| Tebex checkout | `api/payments/tebex.php` | `api/vipshop/tebex.php` |
| Tebex callback | `api/payments/tebex-webhook.php` | `tebex/vipshop/webhook/` |
| Xsolla checkout | `api/payments/xsolla.php` | `api/vipshop/xsolla.php` |
| Xsolla callback | `api/payments/xsolla-webhook.php` | `api/vipshop/xsolla-webhook.php` |
| Admin test checkout | `api/payments/test.php` | `api/vipshop/test.php` |

The website uses the new checkout paths. Existing configured callback URLs and default callback paths remain valid; provider dashboards do not need to change. Set custom public callback URLs through the existing VIP Store admin settings when changing deployment domains.

PayPal and Mercado Pago accept GET for checkout and POST for callbacks. PayPal's existing `?paypalreturn=1&token=...` return/capture flow and email-only IPN fallback remain supported. Tebex's webhook is POST only. The test method retains administrator, enabled-gateway and order-owner checks.

Server callbacks do not start player sessions, load templates/plugins, or follow website maintenance redirects. All payment responses use `no-store`; webhook bodies are limited to 1 MiB. PayPal and Mercado Pago clients restrict authenticated API requests to their provider hosts and verify TLS.

## Verification and fulfillment

PayPal validates provider captures against the saved local order, amount and currency. REST callbacks requery PayPal; signature verification continues to use `paypal_webhook_id` when configured. IPN continues to require PayPal's VERIFIED response and the configured seller. Already-captured HTTP 422 responses are matched by their `ORDER_ALREADY_CAPTURED` issue before retrieving captures. Capture requests keep their existing idempotency key. Foreign local references cannot initiate a capture.

Mercado Pago retains server-side payment/order lookups and its preference/merchant-order checks for currency conversions. Its API client retains the shared request time budget. Tebex retains signature verification and exact order/account/package binding.

The existing providers call `completeVerifiedOrder()`: it locks the order, checks gateway and transaction reuse, delivers the saved benefits, and commits reward plus paid status together. Duplicate notifications cannot deliver twice. Fulfillment errors return a non-success response for provider retry; their existing administrator resend tools remain available. The test method uses this same transaction while retaining its prior administrator VIP-downgrade exemption.

Xsolla uses its own evidence/fulfillment ledger and atomic service instead of completeVerifiedOrder(). It reuses native VIP/coin delivery on the same PDO transaction, enforces SQL uniqueness, waits for financial plus bound item evidence in separate mode, and blocks generic resend/reversal/switch actions. A signed financial event arriving first without optional references is durably staged and acknowledged; its explicit marker binds project/environment/account/transaction for later exact item matching. Permission-controlled account/card/3DS/fees/custom/refund details are optional and never determine benefits. Minimal user payloads work without contact data.

Xsolla catalog/order pricing is authoritative: positive authenticated preflight and signed bound item prices/currencies can update the local financial fields before fulfillment, while saved account, SKU, quantity and WCoin/VIP benefits remain invariant. Mapping amounts are estimates; financial gross/tax/fee/conversion totals need not equal the cart price. Sandbox grants actual saved benefits with the same atomic/idempotent path, sandbox_paid status and Sandbox rewarded display label. The approved 2026-10-12 installed CK_XSOLLA_FULFILLMENT upgrade is enabled/trusted and requires both payment_seen and items_seen for every fulfilled row. Chargebacks retain already delivered rewards under the owner's explicit rule; other refunds retain rewards for review, and pre-delivery cancellations prevent late grants. Existing providers' routes and actions remain available.

Xsolla webhook lifecycle/rejection/retry diagnostics and enum-only outcomes use the existing private includes/logs/backend.jsonl logger and request ID. Raw callbacks, signatures, tokens, credentials and user/card/refund-text values are excluded. A log failure after durable commit cannot provoke a second delivery. Source behavior, installed schema readiness and actual provider tests are tracked separately in [Xsolla deployment notes](XSOLLA.md).

VIP Store coin packages and Community Rewards coin destinations use AdminCP currency configurations. Payment callbacks deliver the configured destination saved on the order through the shared currency layer, including per-currency offline protection. Provider verification and callback URLs retain their existing behavior. See [configuration, legacy orders and Community Points](COMMERCE-CURRENCIES.md).

Automatic PayPal and Mercado Pago refunds for VIP purchases record `refund_review` and keep the current VIP membership. Later renewals and upgrades cannot be separated safely from the refunded purchase. Repeated refund notifications leave that review state unchanged; completion notifications cannot mark it paid again. Staff reviews the account's later purchases and can explicitly **Reverse delivery** from VIP Store, with confirmation that this removes the account's current VIP access. Coin reversals continue to use the purchase's saved currency configuration in the same transaction as its order status.

The now-unused `completeOrder()`, `retryDelivery()` and `validateOrderAmount()` methods were removed. Extensions should verify payment first, then call `completeVerifiedOrder()`; browser input must never authorize fulfillment.

Provider documentation: [PayPal webhooks](https://developer.paypal.com/api/rest/webhooks), [Mercado Pago webhooks](https://www.mercadopago.com.ar/developers/en/docs/checkout-pro-orders/resources/notifications/webhooks), [Tebex webhook signatures](https://docs.tebex.io/developers/webhooks/overview).

## Removed code

Removed the obsolete root donation callbacks (`api/paypal.php`, `api/mercadopago.php`, `api/paymentwall.php`), the separate Mercado Pago demo and its unused SDK tree (`api/mercadopago/`), its unused admin editors, and the unused standalone PayPal IPN library. These depended on absent configuration, classes or plugins, or had no callers from the working shop. Current products, credentials, orders, logs and account/game data were retained. Stale provider-name assignments in shared credit logging were removed so logs retain the actual originating module.

Backups are outside the webroot at `C:\Users\gonza\.codex\backups\webengine-payments-20261002`: `original/` contains pre-refactor files, `removed/` contains retired code, and `removed-paths.json` records retired paths. The backup may contain old demo credentials; keep it private. Restore the related adapters and implementations together if rolling back.

## Validation

Run with `C:\xampp\php\php.exe`:

```text
dev/tests/paypal.php
dev/tests/mercadopago-webhook.php
dev/tests/vipshop-tebex.php
dev/tests/payments-http.php [optional-local-base-url]
dev/tests/backend.php
dev/tests/backend-http.php
dev/tools/backend.php validate
```

Validation passed: 315 regression checks across the backend, existing modules and payment suites; syntax checks for 35 PHP files; backend configuration validation; and read-only MSSQL connection probes. Unit checks use test doubles. HTTP checks do not create provider checkouts, charges or deliver purchases; they exercise both URL layouts, malformed requests, size limits, authentication and signed Tebex validation/missing-order retry behavior. Live external buyer checkout and payment confirmation were not performed.
