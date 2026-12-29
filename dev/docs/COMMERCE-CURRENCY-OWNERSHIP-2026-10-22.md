# Commerce Core currency ownership

**Status:** the boundary below is the one the code actually has today. It is
recorded so the open question can be decided on evidence rather than on
memory. Nothing in this document changes the behaviour of either wallet, and
converging them is still an operator decision.

## The two wallets

There are two currency implementations in this tree. They are not two ways to
do the same job, and they do not both own the same coins.

| | `WebEngine\Backend\Commerce\CreditCurrencies` | Commerce Core's currency provider |
|---|---|---|
| Lives in | `includes/backend/src/Commerce/CreditCurrencies.php` | `includes/commerce-core/Adapters/MssqlCurrencyProvider.php`, `includes/commerce-core/Domain/Economy/CurrencyCatalog.php` |
| Its source of truth | the `ZendaWeb_CREDITS_CONFIG` table | the `currencies` registry in the Commerce Core settings |
| Names a currency as | a `credit:<id>` reference, by configuration id | a code such as `ZEN`, `WCOINC` or `POINTS` |
| Declares | the table, the balance column, the owner column, the owner kind, the display title | the code, the display name, the owner kind, the ceiling, the store default, and the physical mapping of a currency that is not bound to a legacy configuration |
| Owns the money of | every coin this installation configured | the native MU money and every currency with its own physical mapping |

## Where they meet

`Adapters\MssqlCurrencyProvider::definition()` is the join. When a Commerce
Core currency entry carries a `credit_config` binding, the provider asks the
legacy wallet to resolve that reference and **replaces its own physical
mapping** with the one the legacy row declares:

```
database, schema, table, key, column, owner, user_col_id
```

So a bound coin is not implemented twice. The legacy wallet owns where the
money lives; Commerce Core's provider owns the transaction discipline, the
identity rules and the format authorization around reading and writing it.

The other direction is the vocabulary. `Admin\Workspace::extractCurrencies()`
builds the Commerce Core registry entries out of the legacy catalog, and
`Api\CurrencyGatewayInterface::codeForCreditReference()` is the one place an
incoming `credit:<id>` reference becomes the Commerce Core code a player sees.
The store, the vote shop, the lottery and the gift codes ask that contract
rather than parsing a reference themselves, so one currency has one identity
across both walls. (The AdminCP Currencies page parses a posted reference in
the other direction, because it is building the registry binding and has to
find the legacy row to bind to.)

## Which subsystem moves money through which wallet

| Subsystem | Wallet it moves money through | Notes |
|---|---|---|
| Webshop, Item Market, Workshop, the Zen exchange | Commerce Core | the currency registry names the code, the provider owns the write |
| VIP store | the legacy wallet | `includes/payments/Shop.php`; the coin packs are configured coins |
| Gift codes | the legacy wallet | `includes/backend/src/Account/GiftCodes.php` |
| Lottery | the legacy wallet | `includes/backend/src/Lottery/` |
| Community Rewards and the Discord link | the legacy wallet | `includes/backend/src/SocialSharing/Rewards.php`, `includes/backend/src/Discord/Links.php` |
| Player (character) market | the legacy wallet | `includes/backend/src/Character/Market.php` |
| Castle Siege | the legacy wallet | `includes/backend/src/CastleSiege/` |
| Xsolla payments service | the legacy wallet | `includes/backend/src/Payments/Xsolla/Service.php` |
| Admin player editor | the legacy wallet | `includes/backend/src/Admin/PlayerEditor.php` |
| The credit balances on the My Accounts page | the legacy wallet | `includes/backend/src/Account/LegacyCreditReadRepository.php` reads through the legacy `CreditSystem` |
| AdminCP Currencies page | neither | it edits the Commerce Core registry, and reads the legacy catalog to build it |

## What is actually duplicated

Not the money. For a bound currency there is one physical balance and one
write path. What is duplicated is the **discipline around** the write:

- the legacy wallet has its own transaction rules - `lockAccount()`,
  `assertTransactionActive()`, `assertSavedDestination()` - while Commerce
  Core has its own - `assertWritable()`, `requireTransaction()`, the identity
  authorization and the item-format approval;
- the legacy features price, charge and refund inside their own services,
  while the Commerce Core consumers price, charge and refund through the
  transaction engine;
- a currency name lives in the legacy `config_title` and, again, in the
  Commerce Core registry entry that was built from it. The registry entry
  wins for the players who see it, but the title is still editable in two
  places.

That overlap is the convergence question. It is not a question about which
file wins: it is a question about whether the legacy features should move
money through Commerce Core's transaction engine, which is a change to their
payment behaviour and therefore an operator decision with a deployment
impact.

## What this document does not claim

- It does not claim that either wallet is correct for every deployment.
- It does not claim live compatibility. Nothing here was exercised against a
  live database or a live payment provider.
- It does not change behaviour. The only code changes that accompanied it are
  the currency contract, which is described in
  `dev/docs/COMMERCE-CORE-EVOLUTION-BASELINE-2026-10-22.md`.

## What an operator has to decide

1. Keep two wallets and accept the overlap, or converge the legacy features
   onto Commerce Core's transaction engine. Converging is a behaviour change
   to the store, the lottery, the gift codes and community rewards, so it
   needs a deployment plan and a non-production environment.
2. Until that is decided, the registry entry is the name players see, and the
   legacy `config_title` is the name the legacy administration screens show.
   Both are editable; the registry is the one Commerce Core consumers use.
