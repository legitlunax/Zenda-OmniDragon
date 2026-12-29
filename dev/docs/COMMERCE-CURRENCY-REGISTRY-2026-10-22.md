# Commerce Core currency registry: one vocabulary, one owner

Status: landed. The Webshop no longer owns a currency list, a default currency or an
allowed-currency filter. **Commerce Core &rarr; Currencies** is the only place a currency is
declared, activated or marked as the store default, and every consumer reads that registry.

## 1. What the problem was

Before the refactor the same currency vocabulary was declared in four different places:

| Surface | Problem |
| --- | --- |
| `admincp/modules/commerce_core/webshop.php` | A *Dynamic Currencies & Payment Options* card with a *Default Store Currency* select and an *Allowed Currencies* multi-select, populated from a private list. |
| `includes/config/modules/webshop.xml` | `<default_currency>` and `<allowed_currencies>` nodes duplicating the same choice. |
| `includes/commerce-core/Admin/WebshopWorkspace.php` | Its own `SETTINGS_DEFAULTS` copy, with its own validation, and its own currency validation block. |
| `includes/commerce-core/Domain/Webshop/WebshopCatalogService.php` | A third list, merged with `CreditCurrencies::discovered()` &mdash; a *fourth* source. |
| `includes/commerce-core/Domain/Market/MarketService.php` | A hardcoded `['ZEN','CREDITS','WCOINC','WCOINP']` list published by the API. |
| `templates/default/inc/item-market.php` | A hardcoded `['ZEN','CREDITS']` fallback. |

Adding a coin therefore meant editing half a dozen files, and a coin could be offered in one
subsystem and rejected in another. A native `ZEN`/`CHAR_ZEN` pair was also presented as if it
were shop configuration, which is why the Webshop looked like it owned currencies it does not.

## 2. The new ownership model

```text
AdminCP > Currencies (backend Credits Configurations)   <- where custom coins are defined
              |  credit:<id> reference, title, physical mapping
              v
Commerce Core > Currencies   (registry: active flag + store default)   <- single source of truth
              |
              +--> CurrencyCatalog  (read-only vocabulary, one class)
                        |
                        +--> Webshop (items, packages, bundles, custom maker, seed catalog)
                        +--> Player Item Market (listing + settlement currencies)
                        +--> Backend API  (/market/config, /core/currencies)
                        +--> Webshop admin UI (every currency dropdown)
```

`ZEN` and `CHAR_ZEN` are *structural* to every MU Online schema (warehouse money and character
money), so they are declared once as native entries in the registry and their display titles are
held in `CurrencyCatalog::NATIVE_TITLES`. Custom coins (WCoin, WCoinP, GoblinPoint, Ruud, VotePoint,
...) are never named in source code: their title comes from the registry, which is filled from the
backend Credits Configuration title.

## 3. The pieces

### 3.1 CurrencyCatalog &mdash; the vocabulary

`includes/commerce-core/Domain/Economy/CurrencyCatalog.php`

```php
$catalog = new CurrencyCatalog($settings['currencies']);

$catalog->registry();      // every registered currency (active or not)
$catalog->active();        // only the enabled ones, each fully described
$catalog->all();           // registry + disabled entries
$catalog->choices();       // ['WCOIN' => 'WCoinC (WCOIN)', ...] ready for a <select>
$catalog->defaultCode();   // the currency flagged 'default', else the first active one, else null
$catalog->activeCodes();   // 'ZEN,CHAR_ZEN,WCOIN'
$catalog->isActive('WCOIN');
$catalog->label('WCOIN');  // 'WCoinC'
```

Consumers never merge a second list. `WebshopCatalogService::activeCurrencies()`,
`availableCurrencies()`, `defaultCurrencyCode()` and `activeCurrencyCodes()` are now thin
delegates to it, and the old `CreditCurrencies::discovered()` merge was deleted.

### 3.2 The store default

The registry entry gains an optional `default` flag:

```json
"WCOIN": {
  "database": "game", "table": "CashShopData", "column": "WCoinC",
  "owner": "account", "maximum": 2000000000, "active": true,
  "credit_config": "credit:5", "backend_credit_id": 5, "title": "WCoinC",
  "default": true
}
```

- `Config\Settings::validate()` accepts the flag and rejects a second default
  (*Only one currency can be the store default.*).
- `Admin\Workspace::extractCurrencies()` reads the `commerce_default_currency` field, applies
  `default => true` to the selected code and unsets it on every other code, and rejects a default
  that is not registered.
- `admincp/modules/commerce_core/workspace.php` renders the **Store Default Currency** select at
  the top of the Currencies tab. Its options are exactly the registered currencies; leaving it
  empty means *first active currency wins*, so a store is never left without a price currency.
- `Bootstrap::currencyCatalog()` exposes the catalog from the resolved settings.

### 3.3 WebshopSettings &mdash; one settings file, one reader

`includes/commerce-core/Config/WebshopSettings.php`

The Webshop had two copies of its settings vocabulary (AdminCP workspace + runtime service) and
the runtime copy read `dirname(__DIR__,4).'/config/modules/webshop.xml'`, a path that does not
exist. The real file is `<install>/includes/config/modules/webshop.xml`, so **values saved in
AdminCP never reached the runtime** (maker limits, pricing weights, discount percentage).
`WebshopSettings::path()` now resolves the correct file and both readers use it.

`WebshopSettings::read()` merges the stored XML over `WebshopSettings::DEFAULTS` and **ignores
unknown nodes**, so a configuration file written by an older release &mdash; or one still carrying
the retired `<default_currency>` / `<allowed_currencies>` nodes &mdash; cannot reintroduce obsolete
settings.

### 3.4 What was deleted

- The *Dynamic Currencies & Payment Options* card in the Webshop admin tab, replaced by a
  **Payment Currencies** card that links to Commerce Core &rarr; Currencies and shows the active
  currencies as read-only badges.
- `default_currency` and `allowed_currencies` from `WebshopWorkspace::SETTINGS_DEFAULTS` and from
  the Webshop settings validation block.
- `<default_currency>` and `<allowed_currencies>` from `includes/config/modules/webshop.xml`.
- The hardcoded `['ZEN','CREDITS','WCOINC','WCOINP']` published by `/market/config`.
- The hardcoded `['ZEN','CREDITS']` fallback in `templates/default/inc/item-market.php`.

## 4. Migration guide (step by step)

1. **Open Commerce Core &rarr; Currencies.** Every currency the store may use must be registered
   here. A custom coin is added by picking its backend Credits Configuration in *Select a Backend
   Currency*; the physical mapping and the display title are filled from that configuration.
2. **Activate it.** A currency with `active = false` is registered but not offered. It cannot be
   the store default.
3. **Choose the store default** with *Store Default Currency*. New Webshop items, packages,
   bundles, the custom maker and market listings fall back to it. Existing catalogue rows keep
   the currency they were saved with.
4. **Deploy.** `includes/config/commerce-core.json` carries the registry; the Webshop reads it at
   runtime through `CurrencyCatalog`.

Nothing has to be migrated in the database: the registry is configuration, and the currencies
themselves keep living in the columns the registry points at.

## 5. Extending the system for a future module

Any new subsystem that prices things reads the same catalog. There is nothing to configure twice:

```php
use ZendaMod\CommerceCore\Domain\Economy\CurrencyCatalog;

final class TournamentPrizeService
{
    private CurrencyCatalog $currencies;

    public function __construct(CurrencyCatalog $currencies)
    {
        $this->currencies = $currencies;
    }

    public function pay(string $code, string $account, int $amount): void
    {
        if (!$this->currencies->isActive($code)) {
            throw new \DomainException('That currency is not registered for this store.');
        }
        // $this->currencies->label($code) is the display title to use.
    }
}
```

Register the service in `includes/backend/src/Kernel.php` and resolve the catalog with
`$core->currencyCatalog()`. A new currency then appears in the new module automatically, because
the module asks the registry instead of keeping a list.

To add a currency that is *not* a shop coin &mdash; a native MU value, for instance &mdash; register
it in the Currencies tab as a native entry with its table and column. `is_native` marks it as
structural, and `CurrencyCatalog::NATIVE_TITLES` supplies the display title for the two values every
MU schema has (`ZEN`, `CHAR_ZEN`).

## 6. Marketplace purchase receipt contract

While the currency work was in progress, a pre-existing inconsistency in the Player Market
purchase receipt was found and fixed.

The receipt reported the listing state in `status` on a first purchase, but the *transaction*
state on an idempotent replay of the same key. A client that retried a purchase therefore got a
different `status` for the same completed order, and the replay response was missing the
delivery details.

The receipt now has one shape on both paths:

```php
[
    'status'             => 'SOLD',      // state the listing ended in
    'transaction_status' => 'COMPLETED', // ledger state
    'listing_status'     => 'SOLD',
    'transaction_id'     => 42,
    'listing_id'         => 7,
    'vault_number'       => 1,
    'delivered_slot'     => 5,
    'price'              => 100,
    'currency'           => 'CREDITS',
    'seller_payout'      => 95,
]
```

`delivered_slot` is now written into the transaction ledger payload when the purchase finalises,
so a replay returns the same receipt as the original execution.

## 7. Verification

```text
C:\xampp\php\php.exe dev/run.php --offline
```

Result: *All selected checks passed.* The Webshop suite grew to 100 checks, covering the catalog
behaviour, the `CurrencyCatalog` contract (active filtering, labels, default fallback, choices,
`isActive`, `activeCodes`) and the `WebshopSettings` contract (path resolution, and the absence of
a currency selector in the Webshop defaults).

## 8. Related documents

- [Commerce Core overview](COMMERCE-CORE-2026-10-15.md)
- [Store and community rewards currencies](COMMERCE-CURRENCIES.md)
- [Centralized services](CENTRALIZED-SERVICES-2026-10-22.md)
