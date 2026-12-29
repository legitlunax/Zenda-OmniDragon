# Global Item Catalog and Packages

*2026-10-22 - one definition of every sellable item; channels only set a price.*

Continues [COMMERCE-CORE-FEATURE-TABS-2026-10-22.md](./COMMERCE-CORE-FEATURE-TABS-2026-10-22.md).

## 1. The problem

The webshop owned its own item catalog (`ZendaWeb_webshop_items`) and its own
packages (`ZendaWeb_webshop_packages`). Those tables carried the item definition
*and* the price, which meant:

* the same sword could be defined twice with two different names;
* no other channel could sell an item without copying the whole definition;
* changing an item meant editing a webshop table, even for the lottery.

## 2. The model

Three ideas, three responsibilities:

| Table | Owns | Never owns |
| --- | --- | --- |
| `ZendaWeb_core_products` | what a sellable item **is** | price, channel |
| `ZendaWeb_core_packages` | a bundle of products and raw items | price, channel |
| `ZendaWeb_core_listings` | who sells what, for how much | the item definition |

A **listing** is the only thing a channel owns. It names a channel
(`webshop`, `vipstore`, `rewards`, `gifts`, `lottery`), a target (a product or a
package), a currency and a price. Because the definition lives in one place, the
VIP store can sell the same package as the webshop at a different price without a
single duplicated row.

### Products inherit into packages

A package member either points at a product or carries a raw item. When it
points at a product, it **inherits** the product's current definition. That is why
raising the level of a product updates every package that contains it, and why a
package can never drift away from the item it claims to contain.

## 3. Migration and adoption

`004_global_catalog.sql` creates the four tables and then **adopts the existing
webshop** rather than replacing it:

* 8 webshop items became 8 global products;
* 2 webshop packages became 2 global packages with 11 members;
* each item's existing price became a `webshop` listing.

Nothing is lost and nothing is deleted: the webshop tables stay in place while
the webshop transitions into a channel. The migration is registered in
`Migrator::plan()` and was applied to this installation.

## 4. Delivery is one path

`ItemRewardService` is the only code that turns a catalog entry into items in a
player's vault. It runs the same proven sequence the webshop already used:

1. validate each item against the emulator capabilities;
2. reject a level above the item catalog allows;
3. generate a serial;
4. encode the binary with the configured codec;
5. read the real dimensions from the item catalog;
6. **one** 2D bin packing pass for the whole batch, so a package is only
   promised if every item fits at the same time;
7. write into the vault in a single transaction.

Because every channel uses this, a serial is generated the same way and packing
decides the same way no matter who is paying out.

The service does **not** take money. A channel settles its price first and then
asks for the goods, which is what keeps a refund from producing an orphaned
delivery.

## 5. The API

`$api->catalog()` is the door:

~~~php
$catalog->products();                       // what may be listed
$catalog->packages();                       // bundles, with resolved members
$catalog->listings('webshop');              // what this channel sells
$catalog->list('vipstore', 'package', 7, 'WCOIN', 2500);   // sell it for 2500
$catalog->preview('package', 7);            // what it would deliver
$catalog->grant('account', 'package', 7, ['character' => 'Hero'], 'lottery');
~~~

`list()` is the whole commercial contract: a channel picks what to sell from the
global catalog and what it costs.

## 6. Administration

Commerce Core gained a **Products & packages** tab:

* **Products** - every sellable item definition, with its options and limits.
* **Packages** - bundles. A member can point at a product, in which case it
  follows the product.
* **Channel listings** - a channel selector, and for the selected channel every
  listing with its price, plus a form that adds a new one from any product or
  package in the catalog.

## 7. How a channel uses it

The intended shape for each feature, once its reward contract gains a catalog
reference:

~~~php
// lottery prize, community reward, gift code, VIP store product
['type' => 'package', 'target_id' => 7]

// at payout time, through the one delivery path
$api->catalog()->grant($account, 'package', 7, ['character' => $character], 'lottery');
~~~

The catalog side is complete and verified. Adding a reward kind to a channel is
now a small change in that channel's contract plus one `grant()` call, rather
than a second item catalog.

## 8. Verification

* **Migration applied** to this installation. Result: 8 products, 2 packages,
  11 package members and 8 webshop listings with their original prices.
* **Live catalog checks** - 14 checks: products, packages and their resolved
  members (including a member correctly inheriting from `WS-STAFF-KUNDUN`
  while its siblings stay raw), listings, and seven validation rejections for an
  unknown channel, a bad currency, a missing target, a negative price, a bad
  SKU, an out-of-range group and an empty package.
* **Live gateway checks** - 11 checks across all five channels, package and
  product previews, and four rejections for an unknown target kind, a missing
  package, an invalid account and a missing product.
* **Render** - the Products, Packages and Listings views and four other feature
  tabs all render against live data with no PHP notice.
* **dev/tests/webshop-multiwarehouse.php** - **338 checks** (was 316). The new
  block asserts the catalog, delivery service and gateway exist, that the API
  publishes them, that all five channels are served, that a listing can only
  target a product or a package, that the migration creates all four tables and
  adopts the webshop, and that the migrator plans it.
* **php dev/run.php --offline** - the reviewed suite stays green.