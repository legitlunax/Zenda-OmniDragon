# Store and Community Rewards currencies

**AdminCP → Currencies** (`?module=creditsconfigs`) defines each balance's database, table, balance column, owner column and account identifier. VIP Store and Community Rewards use these configurations for currency delivery, including payment webhooks and administrative delivery.

## Commerce Core currency registry

The backend Currencies page above is where every balance is *defined*. Commerce Core keeps its own
registry that *points at* those definitions, and the registry is what the Webshop, the Player Item
Market and the Backend API read.

- **Commerce Core &rarr; Currencies** (`?module=modules_manager&config=commerce_core&tab=currencies`)
  lists every currency the deployment may use. A custom coin is registered by selecting its
  Credits Configuration here, which copies the physical mapping and the display title. Each entry
  carries an **active** flag and can be marked as the **Store Default Currency**.
- The **Webshop no longer has a currency selector.** Its old *Dynamic Currencies & Payment Options*
  card was removed; every dropdown (items, packages, bundles, custom maker, seed catalog) is filled
  from the Commerce Core registry, and the store default comes from the Currencies page.
- A currency that is not registered in Commerce Core is never offered anywhere, so a coin can no
  longer be sellable in one subsystem and rejected in another.

See [Commerce Core currency registry](COMMERCE-CURRENCY-REGISTRY-2026-10-22.md) for the ownership
model, the migration steps and the recipe for adding a new currency.

## Configure a package

1. Add or review the currency in **Currencies**.
2. Open **VIP Store** or **Community Rewards** and select that currency for a coin package or reward.
3. Save its amount, price or Community Points cost, and active status.

The selected currency controls the destination balance. A package's name and description remain editable. Real-money checkout currency, such as USD or ARS, remains a separate payment setting.

Store and reward recipients must use account identifiers: account name, numeric account ID or account email. Character-owned currencies require a character choice and are unavailable for account purchases and redemptions. A hidden MyAccount balance can still be selected for a package; the display flag does not disable delivery.

## Existing accounts and orders

New configured destinations are stored as `credit:<config_id>` in the existing order and redemption `credits_type` field. Product codes remain stable, so changing a package's destination affects future purchases without rewriting saved orders or their purchased amounts.

Existing `wcoinc`, `wcoinp`, `goblinpoint` and `ruud` destinations remain supported through their corresponding currency configurations. Compatibility matching uses the configured database/table/columns and owner identifier, rather than a currency's display name. For example, a currency named HuntPoints may map to the server's WCoinP column. Preserve the original mapping needed by legacy orders.

Used currency mappings cannot be deleted or redirected while protected store/reward references exist. Create a new configuration for a different destination and select it for future packages. Disabling a package does not remove its saved references; preserve configurations needed by existing orders and reward history.

## Community earning and spending

**Community Rewards → Community reward currency** selects one account currency for voting, social sharing, Discord awards and reward costs. Its saved setting is `points_credit_config`. The selected currency's Credits Configuration title supplies its display name.

The deployment registers the existing Community Points wallet as a currency mapping to `ZendaWeb_VOTESHOP_POINTS.points`, owned by `user_id`. This uses the existing rows and balances; it does not transfer or reset earned points. The current installation calls this currency Zenda Points.

Changing the selection uses the new wallet's existing balance for future earnings and redemptions. Previous balances stay in their original wallets. Vote cooldowns, social sharing cooldowns and permanent Discord links retain their existing history; changing currencies does not award a second Discord linking reward. New history rows record the currency used and its name.

Community Rewards spends the selected earning currency and delivers the selected package's currency or VIP benefit. Configure each coin reward's destination separately from its cost. The legacy Community Rewards balance remains available in the selector; its display name uses `points_name`.

## Deployment

From the project root, run:

```text
C:\xampp\php\php.exe dev/sql/install-commerce-currencies.php
```

The command adds wallet references and names to Community history tables, registers missing mappings for the existing game currencies and Community Points, and converts legacy currency values in package configuration and saved orders/redemptions to `credit:<id>` references. Existing award amounts, purchased amounts, delivery states and player balances are preserved.

Configuration backups are written outside the webroot before migration. The installer is CLI only and can be run again; it retains an already selected Community currency.

## Offline protection and transactions

The selected currency's **Offline protection** flag applies to delivery. A currency that requires an offline account waits until that account can be confirmed offline. A verified payment remains undelivered when fulfillment fails, allowing the provider to retry after the player disconnects. Staff can also retry through the existing delivery tools.

Balance changes validate the destination, account identity and whole-number amount. Unsupported mappings, ambiguous identifiers, insufficient balances and database column limits fail instead of silently discarding part of an award.

Order fulfillment changes the balance and paid/delivered state in one transaction. Community redemption changes the points balance, delivered reward and redemption history in one transaction. Operations spanning the configured game and account databases use qualified table names on the transaction's owning SQL Server connection.

## Webhooks

PayPal, Mercado Pago and Tebex retain their existing public callback URLs and provider verification. Currency configuration changes fulfillment after verification; it does not replace provider signatures, API lookups or saved order/account/package checks.

Callbacks deliver the destination and amount saved on the order. The order lock and provider transaction checks make repeated completion notifications return the existing result without adding the reward again. Failed delivery returns a retry response. Currency reversals use the saved destination and commit the deduction and order status together; a failed reversal remains available for retry or staff review.

Automatic VIP refund notifications mark the order `refund_review` and retain the current VIP. Staff review later renewals and upgrades before using the confirmed administrative reversal action. Repeated refund notices do not remove the VIP or deliver another benefit.

Tebex refund and other review events retain their existing staff-review behavior. Avoid configuring another provider command or integration to deliver the same purchased package.

See [payment endpoints and provider behavior](PAYMENTS.md).
