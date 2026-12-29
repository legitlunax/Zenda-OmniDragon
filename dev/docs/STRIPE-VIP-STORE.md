# Stripe VIP Store

## Scope

One-time, Stripe-hosted card checkout for the existing VIP Store catalog (VIP duration and account currency packs). This does not create recurring subscriptions, collect card details in PHP, or require a new SDK/database migration.

## Configure

1. Open AdminCP > VIP Store > General. Save the public **HTTPS Site Base URL**, including any installation subfolder.
2. Open the **Stripe** tab. Initially select Test, enter the matching `sk_test_...` API key and endpoint-specific `whsec_...` signing secret, and enable Stripe. Secret inputs remain empty after saving; leave them blank to preserve saved values. They use the existing protected VIP Store configuration mechanism under `includes/` (do not publish or distribute configured secrets).
3. In Stripe, create a snapshot webhook destination for **your account**, not Connect accounts:
   `https://YOUR-HOST/YOUR-SUBFOLDER/api/payments/stripe-webhook.php`
4. Subscribe to:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `checkout.session.async_payment_failed`
   - `checkout.session.expired`
   - `charge.refunded`
   - `charge.dispute.created`
5. Test with an administrator. Test checkout is not visible to regular players. Confirm purchase history and actual VIP/coin delivery in a disposable staging installation, then resend the event and verify no additional goods.
6. Before launch, configure the matching live API key and a **live** webhook destination/signing secret, then select Live. Resolve outstanding test purchases first: environment switching intentionally rejects events from the other mode. Disabling the Stripe toggle prevents new checkouts but does not disable signed callbacks for outstanding purchases. Keep credentials until those are resolved.

## Safety and lifecycle

- The browser confirmation form uses POST + CSRF and checks account ownership. GET never creates Checkout Sessions or delivers goods.
- Server-side totals include the saved discounts/duration/quantity. Checkout receives one line item at the order total. Automatic price localization is disabled, and payment currency/amount must match exactly.
- Supported currencies match the standard store selector: USD, ARS, EUR, BRL, MXN, CLP, COP, PEN, UYU, GBP, CAD, AUD. CLP prices must have no fractional pesos. Stripe account/country restrictions and minimum charge amounts still apply.
- A stable order-specific Stripe idempotency key protects creation retries. A transaction locks and persists the mode-prefixed Checkout Session ID in `gateway_txn_id` **before** returning the hosted URL. This reference must fit the existing 100-character column; oversized provider references fail closed.
- Reopening a pending order retrieves its original session. Completed/expired sessions cannot be replaced on the same order; check history or create a fresh order. Switching payment providers is blocked for Stripe orders.
- Webhooks verify the exact raw body using HMAC-SHA256, constant-time comparison and a five-minute timestamp window before sessionless payment runtime boot. Invalid signatures/mode return 400, unsupported events 200, and processing/storage failures 503 for provider retry.
- Only paid, complete sessions with the matching provider, local token, metadata, mode, total, currency and saved session binding enter `completeVerifiedOrder()`. That existing pipeline owns atomic rewards, duplicate checks, rollback, and VIP downgrade protection.
- Success/cancel return parameters are informational only; they never authorize fulfillment.
- Refunds (full or partial) and disputes verify the PaymentIntent and bound Checkout Session, then mark `refund_review` transactionally. This blocks late delivery and retains existing goods for staff review, avoiding removal of later VIP renewals/upgrades. Staff handle the money in Stripe and any appropriate goods reversal in AdminCP. Dispute closure does not automatically reinstate goods.
- Live verified Stripe payments count toward Hall of Honor. Test-mode payments do not.
- Canonical checkout: `api/payments/stripe.php`. Compatibility adapters also exist under `api/vipshop/`.

## Offline verification

From `C:\xampp\htdocs`:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php test stripe,admin-vipshop,runner-plan
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\hall-of-honor.php
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php all
```

Fixtures use fake transport and transaction connections; they make no provider requests, charges or live database writes. A genuine staging Checkout/webhook round trip remains a deployment acceptance step.

## Provider references

- https://docs.stripe.com/api/checkout/sessions/create
- https://docs.stripe.com/checkout/fulfillment
- https://docs.stripe.com/events/manage-webhook-endpoints
- https://docs.stripe.com/currencies