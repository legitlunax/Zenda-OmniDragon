# Xsolla Pay Station API research

Official webhook/pricing/permission documentation was rechecked on **2026-10-12**; dated SDK and provider investigations below preserve their historical results. These are current contracts and local business decisions, not a claim of successful provider sandbox testing. After explicit user approval, dev/sql/upgrade-xsolla-sandbox.php --apply completed successfully on 2026-10-12. Read-only installed metadata confirms CK_XSOLLA_FULFILLMENT permits sandbox fulfillment only with both payment/item proofs and is enabled/trusted; see [schema deployment](../dev/sql/XSOLLA-SCHEMA.md).

A filtered local configuration check on 2026-10-12 confirmed checkout enabled, sandbox selected and settings ready; this update did not edit the private file. Local configuration/schema readiness is established, while actual public provider payment and resulting reward delivery remain unverified. The approved deployment changed only the constraint, with no account/balance/order/configuration writes.

## Checkout contract

For WCoin and fixed-duration VIP offers, create a catalog item representing each server-controlled offer, then request its SKU with quantity `1`. The current merchant Pay Station token page limits opening payment UI with that token to Subscriptions; use the Catalog server checkout for this integration. [Merchant token](https://developers.xsolla.com/api/pay-station/token), [server checkout](https://developers.xsolla.com/api/catalog/payment-server-side/admin-create-payment-token).

| Operation | Contract |
| --- | --- |
| Create checkout | `POST https://store.xsolla.com/api/v3/project/{project_id}/admin/payment/token` |
| Authentication | `basicAuth`: Basic authentication using `project_id:api_key`, Base64 encoded |
| Trusted identity | `user.id.value` comes from the logged-in WebEngine account |
| Trusted purchase | `purchase.items[].sku`, `purchase.items[].quantity`; derive both from private package configuration |
| Local association | The client sends the local order token in `custom_parameters.webengine_order`; settings.external_id is documented but omitted because this project previously rejected it. The returned provider order ID is persisted before exposing checkout. Missing callback references use the explicit evidence join below. |
| Currency | `settings.currency` is preferred; authenticated provider order/catalog data and signed bound item data supply final recorded price/currency. |
| Sandbox | Explicit `sandbox: true` |
| Success | HTTP `201`, JSON `token` and `order_id` |
| API error request ID | Error JSON can contain `transactionId` |

Catalog `basicAuth` uses project ID; `basicMerchantAuth` uses merchant ID. Do not conflate these schemes. The checkout schema has no arbitrary price field. Xsolla catalog pricing controls the charged SKU price; local mapping amounts are estimates and do not override it. [Authentication schemes](https://developers.xsolla.com/api/catalog/payment-client-side).

The documented settings.external_id association depends on project integration settings and must be unique across both sandbox and live transactions. It is not silently reintroduced to fix optional webhook fields: previous 422/2000 rejection remains a separate token/configuration investigation. [External-ID configuration](https://developers.xsolla.com/dev-resources/faq/payments/).

Sandbox payment UI: `https://sandbox-secure.xsolla.com/paystation4/?token={token}`. Production uses `https://secure.xsolla.com/paystation4/?token={token}` after the owner's explicit Production save and a successful production order preflight. The owner requested and saved local Production on 2026-10-12; this is separate from Xsolla project approval and successful provider verification. Checkout tokens are authorization material: never write them, Authorization headers, API keys, or webhook secrets to logs.

### Headless Checkout SDK review, 2026-10-11

The official [`@xsolla/pay-station-sdk`](https://github.com/xsolla/pay-station-sdk) provides a customizable browser payment UI with Xsolla-owned secure inputs. Its initialization requires an existing payment token through `headlessCheckout.setToken(token)`. The [official demo](https://github.com/xsolla/headless-checkout-demo) fetches that token from a backend configured by `VITE_GET_TOKEN_URL`; its default shared demo service does not test this site's project. Using the site's own backend requires Pay Station enabled for the project. The SDK is a possible later UI integration, but cannot bypass a rejected server payment-token request. No SDK or new frontend framework has been installed as part of this review.

The reported live `XSOLLA_TOKEN_HTTP_422_CODE_2000` identifies rejection before either hosted or headless checkout can initialize; it does not identify a unique configuration cause. Do not require external/public user-ID switches that are absent from this owner's Publisher Account UI. Catalog error responses can include `transactionId`, documented as the API request ID. `CheckoutException` now accepts only a bounded hexadecimal ID or UUID from that field; the checkout adapter records it as `reference: xsolla-{transactionId}` using the existing logger allowlist. Raw error descriptions, extended response fields, payloads and credentials remain excluded. This trace is optional and does not resolve the rejection by itself. [Catalog error format](https://developers.xsolla.com/api/catalog/payment-server-side/admin-create-payment-token/#error-response-format).

2026-10-11 token-stage probe: one isolated Catalog sandbox POST used the current client payload with a synthetic non-player identity and a fresh local association, without CMS bootstrap or database access. The API returned HTTP 422 / errorCode 2000 at 20:17:55 UTC. Neither errorMessageExtended nor the Merchant API extended_message field was present, so this response did not identify an incorrect parameter. The provider returned a validated transactionId for a support trace; it is recorded in the curated support-request artifact, not as a successful player checkout. This probe cannot establish that a valid player's user validation succeeds or that the reported live installation sends identical configuration. The payload's string/boolean/numeric field types match the documented Catalog schema. Keep analysis of Merchant extended_message separate from this Catalog response contract.

### PHP SDK review, 2026-10-11

The official [`xsolla/xsolla-sdk-php`](https://github.com/xsolla/xsolla-sdk-php) includes API and webhook helpers. Its [Composer requirements](https://github.com/xsolla/xsolla-sdk-php/blob/master/composer.json) permit PHP 7.4 with curl/json and compatible Guzzle/Symfony dependency versions. This is a source review; dependencies have not been installed or executed here.

The actual [`CreatePaymentUIToken` operation](https://github.com/xsolla/xsolla-sdk-php/blob/master/src/API/Resources/api.php) posts to `https://api.xsolla.com/merchant/v2/merchants/{merchant_id}/token`. [`XsollaClient::factory`](https://github.com/xsolla/xsolla-sdk-php/blob/master/src/API/XsollaClient.php) sets Basic authentication using merchant ID and API key. Its built-in operation descriptions do not include `store.xsolla.com` or `/admin/payment/token`. This site's Catalog SKU checkout uses project-ID authentication and returns both the payment token and Catalog order ID. The SDK's built-in token helper therefore cannot replace this client unchanged; a deliberate Catalog adapter would still need the existing order/amount/SKU verification and signed fulfillment service.

[`XsollaAPIException`](https://github.com/xsolla/xsolla-sdk-php/blob/master/src/Exception/API/XsollaAPIException.php) embeds complete request and response text in its exception message. Any future adapter must preserve this site's sanitized diagnostics rather than log that message. Installing the SDK is not evidence that the provider's current 422 / 2000 rejection has been resolved. Fixed WCoin/VIP offers can continue to use real-money virtual-good SKUs mapped to local rewards; a provider SDK does not perform those local rewards or replace their transaction/idempotency rules.

### Country and IP

Checkout requires either `user.country.value` or the `X-User-Ip` header. The country field takes precedence when both exist; only IPv4 is supported for the IP header. [Country determination and checkout](https://developers.xsolla.com/api/catalog/payment-server-side/admin-create-payment-token).

Local decision: use a reviewed server-controlled country with `user.country.allow_modify: false`. If deployment elects to use an IP instead, validate the directly observed `REMOTE_ADDR` as IPv4. An IPv6 address requires a reviewed country source. Do not accept arbitrary forwarded headers or client country fields as pricing authority. A trusted proxy setup must explicitly establish the original address. Regional/provider price and currency changes can update financial fields through authenticated order/catalog data and a signed bound item order; they cannot change account, offer quantity/SKU or saved reward benefits.

### Order preflight

Before returning the payment URL, use the returned checkout token as Bearer authorization for:

`GET https://store.xsolla.com/api/v2/project/{project_id}/order/{order_id}`

Its security scheme is `AuthForCart`, and Catalog documentation permits payment UI tokens as an alternative to a user's JWT. [Get order](https://developers.xsolla.com/api/catalog/order/get-order), [Catalog token authorization](https://developers.xsolla.com/api/catalog/payment-client-side).

Validate returned order_id, new status, non-free order/item flags, and the exact selected single SKU/quantity. Parse content.price.amount (discounted total string) as positive exact money and content.price.currency as a three-letter ISO code; accept provider base-price/discount/currency changes without altering the reward snapshot. Before exposing checkout, record these financial fields and refresh the binding hash on the owning transaction after verifying its original immutable snapshot. Free purchases and extra/mismatched items fail. The general API status enum includes new, paid, done, canceled and expired; a read or browser redirect does not authorize fulfillment. Money normalization accepts extra trailing decimal zeros, never rounding a non-zero sub-cent value or comparing floats.

The sandbox-only fallback introduced on 2026-10-11 remains available for HTTP 401/404 order lookup with an opaque token: `GET /v2/project/{project_id}/items/sku/{sku}?country={configured_country}`. Its current contract requires exact SKU, virtual_good type, purchasable/non-free flags, positive provider price/currency and an explicitly empty promotions array; changed price/currency are accepted. Production still requires actual order verification. JWT order failures, other HTTP failures and unexpected package contents fail closed. This fallback verifies catalog data, not a personalized final order, so it cannot authorize production checkout. Signed callbacks and both required proofs still gate sandbox rewards. A read-only catalog check on 2026-10-11 matched the then-configured price; that historical check does not lock future prices or certify current deployment. [Get sellable item by SKU](https://developers.xsolla.com/api/catalog/common-catalog/get-sellable-item-by-sku).

## Event model and Publisher Account settings

Accounts registered after January 22, 2025 receive combined `order_paid` / `order_canceled` events. Older accounts receive financial `payment` / `refund` events plus separate item `order_paid` / `order_canceled` events. Xsolla can migrate older accounts. Configure the selected model explicitly after inspecting Publisher Account, never infer it solely from one received payload. [Required webhook models](https://developers.xsolla.com/webhooks/overview).

The Add order object to webhook toggle supplies optional separate financial data nested at purchase.order. This object, custom parameters and refund-reason details are all optional; supplied purchase.order data remains structurally validated and bound. Send custom parameters can return a direct local association, while refund codes can refine classification. Their absence does not prevent durable financial staging or delivery. ps_declined and dispute require activation through Xsolla Customer Success. Documentation still lists separate events and the older order toggle; its absence from a particular UI is not proof that separate webhooks are unsupported. [Webhook settings](https://developers.xsolla.com/webhooks/payments), [payment nesting](https://developers.xsolla.com/webhooks/payments/payment), [decline activation](https://developers.xsolla.com/webhooks/payments/payment-declined), [dispute activation](https://developers.xsolla.com/webhooks/anti-fraud/dispute).

### Permission options

The handler supports these switches in either position. Optional financial/account/card details never identify an order, calculate benefits or enter diagnostics; a valid custom local reference may assist direct association. Minimal financial/validation user payloads use user.id, and item callbacks use user.external_id. [Official permission descriptions](https://developers.xsolla.com/webhooks/payments).

| Permission | Additional payload / compatibility |
| --- | --- |
| Show country WHT and user acquisition fees | payment_details.country_wht and payment_details.user_acquisition_fee, nested under billing for combined financial data; optional withholding/acquisition details |
| Saved payment account | Optional payment_account details; not a separate account-add/remove event subscription |
| Only necessary user parameters | Account ID and country suffice; no email, name, phone, IP or ZIP dependency |
| Send 3DS info | Optional cards object; not a payment-success or reward requirement |
| Card BIN/suffix or brand | Optional card metadata; not stored in event receipts or JSONL diagnostics |
| Send custom parameters | Optional custom_parameters.webengine_order association, including supported nested billing parameters; conflicting supplied local references fail |
| Refund reason | Optional refund_details; numeric code 2 identifies chargeback when available, while missing reason still preserves cancellation/review |

The user's Publisher Account may show custom parameters affecting only User validation. Do not assume they appear in Payment: staging handles a first financial event without custom parameters, external_id or purchase.order. These switches do not change the configured combined/separate event model or authorize additional products/events.

This provider does not implement `user_search`. If the project's purchase flow emits that event, its integration needs to be reviewed before enabling that flow. Publisher Account controls differ between interfaces; verify supported event behavior instead of assuming external/public user-ID switches exist. Enable only documented products/events handled by this provider.

## Signature and HTTP response

Authenticate before decoding JSON. Header format is `Authorization: Signature <signature>`; the signature is lowercase hexadecimal SHA-1 over the **unchanged raw body followed by the project's webhook secret**. PHP verification uses `hash_equals(sha1($rawBody . $secret), $receivedSignature)` after validating the lowercase hexadecimal format. This is the documented construction, not HMAC-SHA1. [Signature procedure](https://developers.xsolla.com/webhooks/combined-webhooks/successful-order-payment).

Successful handling and valid duplicate deliveries return `204` (or `200` / `201`). Invalid signatures return HTTP `400` with `{"error":{"code":"INVALID_SIGNATURE","message":"Invalid signature"}}`. Temporary persistence failures return `5xx`. Other documented HTTP-400 codes are `INVALID_USER`, `INVALID_PARAMETER`, `INCORRECT_AMOUNT`, and `INCORRECT_INVOICE`. Do not acknowledge a successful grant before durable database commit. [Errors](https://developers.xsolla.com/webhooks/errors).

The webhook endpoint is exempt from browser CSRF/session requirements, but checkout creation requires authenticated ownership and CSRF protection. HTTPS and a valid certificate are required for Xsolla callbacks.

The existing private includes/logs/backend.jsonl logger receives trusted payments.xsolla/webhook request context. Bounded diagnostic IDs distinguish received/authenticated/processed requests, invalid signature or payload, method/configuration rejection and retryable processing failure. Adapter audit records use only allowed notification-type, phase, code and outcome enums; awaiting_order is durable staging, awaiting_evidence is a bound order awaiting another proof, and fulfilled / sandbox_fulfilled are committed grants. No raw body, provider message, signature/Authorization, credentials/token, user/contact/card fields or refund text is logged. SQL event receipts remain the durable authority; diagnostic write failures are swallowed and cannot turn a committed grant into a provider retry. This logging adds no callback authentication dependency and does not expose implementation data to checkout users.

## Exact fulfillment fields

### Combined payment

For `notification_type = order_paid`, use:

| Purpose | JSON paths |
| --- | --- |
| Provider order | `order.id` |
| Provider transaction | `billing.transaction.id`, `order.invoice_id` |
| Local order | Saved provider order association via order.id; optional billing.transaction.external_id and custom_parameters corroborate it |
| Account | `user.external_id` |
| Offer | `items[].sku`, `items[].quantity`, `items[].type` |
| Environment | `order.mode` = `sandbox` / `default`; `billing.transaction.dry_run` |
| Project | `billing.settings.project_id`, `billing.settings.merchant_id` |
| Cart price | `order.amount`, `order.currency`, `order.currency_type`; positive signed bound cart price can update recorded price/currency before fulfillment |
| Financial total | `billing.purchase.total.amount/currency`; positive, well-formed financial evidence, independently validated from cart price |
| Financial event | `billing.notification_type = payment` |

Require the expected real-currency offer and environment. Use a single `virtual_good` SKU for each offer to avoid bundle expansion ambiguity. Bundle/currency-package events can contain both the parent and its component items. [Combined payment payload](https://developers.xsolla.com/webhooks/combined-webhooks/successful-order-payment).

### Separate payment and delivery

Financial `payment` has `user.id`, `settings.project_id/merchant_id`, `transaction.id/external_id/dry_run`, and `purchase.total.amount/currency`. Optional order data includes `purchase.order.id` and `purchase.order.lineitems[].sku/quantity/price.amount/price.currency`. The official schema does not require this order object. [Financial payment](https://developers.xsolla.com/webhooks/payments/payment).

Separate order_paid has root order, items, user.external_id and optional custom_parameters; it has no billing. Bind saved provider order ID to delivery order.id and, when supplied, financial purchase.order.id; match delivery order.invoice_id to financial transaction ID. Persist both proofs and fulfill once after validation. Xsolla sends order_paid only after successfully acknowledging payment, so rejecting a first financial event merely for missing optional references prevents the item callback. [Separate delivery and sequence](https://developers.xsolla.com/webhooks/separate-webhooks/successful-order-payment-separate).

For an otherwise valid first financial event with no local/provider-order reference, verify signed project/environment/merchant/account scope, then atomically save its raw-body SHA-256 receipt with order_token NULL and outcome awaiting_order plus an explicit internal evidence event. The marker hash is SHA-256 over a versioned domain and JSON tuple of event kind, project, sandbox flag, numeric user ID and provider transaction ID. payment_evidence, refund_evidence, partial_refund_evidence and chargeback_evidence preserve success/cancellation classification independently. Their key contains neither amounts nor sensitive payload data and cannot select an arbitrary recent account order.

The signed item callback derives the same key after validating its owned provider order/SKU/quantity/account. Evidence adoption, transaction ownership, canceled/fulfilled markers, local status and any reward grant share its owning SQL transaction. A marker cannot link to a second local order. After financial staging commits, another lookup handles an item callback that committed during staging; duplicate raw orphan receipts may be linked and their outcome updated without inserting another raw receipt. Financial evidence alone never grants benefits. Permanent cancellation evidence blocks late payment from reopening the purchase.

purchase.total and payment_details.payment represent financial totals, while order.amount represents cart cost. VAT, sales tax, fees, withholding and currency conversion can make these values differ; they must not be required to equal each other or an estimated mapping price. Parse mandatory positive financial total/currency independently: gross values allow up to 12 fractional decimal places without rounding and never become stored package prices. The positive signed, bound item cart amount/currency supplies final recorded price before fulfillment and must fit exact two-decimal local money. Optional purchase.order line-item data remains parsed/validated and cannot grant goods by itself. Refund amounts cannot reprice an order. Saved account, offer and benefits remain immutable regardless of provider price changes. [Financial fields](https://developers.xsolla.com/webhooks/payments/payment), [combined cart and financial fields](https://developers.xsolla.com/webhooks/combined-webhooks/successful-order-payment).

### User validation

`notification_type` and `user.id` identify the event/account. The official schema does **not** mark `settings`, `settings.project_id`, or `settings.merchant_id` required. Authenticate all requests; validate project identifiers when present and reject malformed or mismatched supplied values. A signed minimal event without settings can validate an existing account. This event has no mandatory order, package or price fields and must never grant rewards. It can occur repeatedly during checkout. Failed validation is not retried and blocks subsequent payment/delivery callbacks. [User validation schema](https://developers.xsolla.com/webhooks/user-validation/user-validation).

### Sandbox markers

Store the environment with each local order. order.mode = sandbox identifies test orders; default identifies live orders. Financial transaction.dry_run = 1 identifies test transactions; for live transactions this property is absent. In combined events this object is under billing. Do not treat absence as sandbox. Require consistent markers; settings cannot convert a saved live order into sandbox. Sandbox uses the same atomic WCoin/VIP grant path, marks fulfilled/delivered and records sandbox_paid / sandbox_fulfilled with Sandbox rewarded display text. Its transaction prefix and Hall of Honor exclusion remain distinct. The approved 2026-10-12 constraint deployment is enabled/trusted and requires both proofs in either environment. Actual provider payment/reward verification remains separate from that metadata check. [Environment fields](https://developers.xsolla.com/webhooks/combined-webhooks/successful-order-payment), [dry-run field](https://developers.xsolla.com/webhooks/payments/payment).

## Refunds, cancellations, declines and disputes

| Event | Exact identifying fields |
| --- | --- |
| Combined `order_canceled` | Root `order.id/invoice_id/mode/currency/amount`, `items[]`, `user.external_id`; `billing.transaction`, `billing.purchase.total`, `billing.settings`; `billing.notification_type = refund`; `billing.refund_details.code/reason/author` |
| Separate `order_canceled` | Root order/items/user shape, no billing |
| Financial `refund` | Original `transaction.id/external_id/dry_run`, `user.id`, settings, `purchase.total.amount/currency`, `refund_details.code/reason/author` |
| `partial_refund` | Original transaction fields, settings/user; `purchase.total.amount/currency` is the partial refund sum; optional `transaction.date`, `refund_details.date/author` |
| `ps_declined` | `transaction.id/external_id/dry_run/payment_method`, `user.id`, settings; `refund_details.code/reason/reason_detail` |
| `dispute` | `action`, `settings`, `user.id`, `transaction.id/external_id/total.amount/total.currency`, `dispute.incoming_date/reason/type/status` |

Sources: [combined cancellation](https://developers.xsolla.com/webhooks/combined-webhooks/order-cancellation), [separate cancellation](https://developers.xsolla.com/webhooks/separate-webhooks/order-cancellation-separate), [refund](https://developers.xsolla.com/webhooks/payments/refund), [partial refund](https://developers.xsolla.com/webhooks/payments/partial-refund), [decline](https://developers.xsolla.com/webhooks/payments/payment-declined), [dispute](https://developers.xsolla.com/webhooks/anti-fraud/dispute).

Cancellation is emitted after a previously successful payment is canceled; an abandoned or failed checkout does not produce it. Official cancellation examples retain `order.status = paid`, so cancellation classification must use the authenticated event type rather than require a different status string.

Refund code **2** identifies a chargeback. A dispute may be retrieval, chargeback, or reversal; statuses include `new`, `accepted`, `no_actions_required`, `won`, and `lost`. These are not interchangeable with an item-delivery instruction.

### Explicit local business rules

The site owner selected **ignore chargebacks for rewards**: authenticate, record and acknowledge chargeback events, retain already credited WCoin/VIP, and impose no account bans or checkout freeze. Ignoring reward reversal does not mean discarding webhook evidence.

Other refunds/cancellations/partial refunds enter staff review, retain already credited rewards, and block fulfillment of the affected canceled or refunded purchase if it had not been granted. A later duplicate or late successful event must never reopen that canceled purchase. Review requires a deliberate business decision; the handler must not guess proportional VIP or WCoin deductions.

Disputes are recorded for review and do not automatically debit rewards, ban accounts, freeze future checkout, or recredit on a won/reversed dispute. No event may create a second grant. Preserve unmatched authenticated declines/disputes for reconciliation instead of associating them with an arbitrary account order.

A partial refund has no dedicated refund ID documented. Retain original transaction association and a durable event fingerprint; multiple partial refunds may occur against the same transaction. Do not enforce one partial-refund event per transaction or automatically treat every changed body as a new financial credit/debit.

## Delivery retries and reconciliation

Combined order callbacks can retry up to 20 deliveries within 12 hours, with increasing intervals. A listener failure cannot safely be hidden behind a success response; durable receipt is required. [Webhook retry overview](https://developers.xsolla.com/webhooks/overview).

Financial refunds initiated by the partner are not resent, and the refund proceeds regardless of callback response. Third-party initiated refunds retry `5xx` up to 12 retries within 48 hours; Xsolla-initiated refunds can proceed despite unsuccessful callbacks. [Refund retry contract](https://developers.xsolla.com/webhooks/payments/refund).

Local operational requirement: reconcile MSSQL order/transaction records against Xsolla reports after any outage or lost callback. Do not rely exclusively on redelivery for refunds. A timed-out checkout API call is ambiguous; do not blindly retry it while creating another local order. Record its request ID and creation uncertainty for review.

Sandbox sign-off must include real Publisher Account webhook tests, actual sandbox checkout with these SKUs, refunds and duplicate/out-of-order callbacks, and a real MSSQL transactional failure/concurrency run. Mock fixtures verify parsing and local behavior; they do not certify Publisher Account configuration, network reachability, payment method behavior, or SQL locking.
