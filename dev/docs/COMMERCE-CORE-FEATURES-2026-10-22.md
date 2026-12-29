# Commerce Core feature gateways

*2026-10-22 - VIP store, Community Rewards, lottery and gift codes moved behind
CommerceCoreAPI.*

This document continues
[COMMERCE-CORE-API-2026-10-22.md](./COMMERCE-CORE-API-2026-10-22.md). The first
part built the door for currencies, inventories and items. This part opens four
more doors for the features that each used to reach into the backend on their
own: the VIP store, Community Rewards, the lottery and gift codes.

## 1. Why

Each of these four screens already had a service that owned its transaction and
its rules. What they did not have was a payload. Every controller asked the
service for eight or nine separate things and merged the answers by hand, and
the templates went around the controller entirely and called the service again
(`vipShop->shopCurrency()`, `voteShop->findVoteSite()`).

So there were three problems, and the gateways fix all three:

1. A module could see a service, and a service could see a table.
2. Two screens that sell the same coin spelled its name in two places.
3. One broken provider took the whole screen down with it.

## 2. The shape

Four gateways extend `BoundGateway`:

| Feature | Gateway | Wraps | Module |
| --- | --- | --- | --- |
| VIP store | StoreGateway | payments.shop | modules/usercp/vipshop.php |
| Community Rewards | RewardsGateway | community.rewards, social.rewards, discord.links | modules/usercp/voteshop.php |
| Lottery | LotteryGateway | account.lottery | modules/usercp/lottery.php, myaccount.php |
| Gift codes | GiftCodeGateway | account.gift_codes | modules/usercp/giftcode.php, myaccount.php |

`BoundGateway` holds the shared behaviour: it resolves the wrapped service once
and only on first use, it turns a service that cannot be built into
`commerce.unavailable`, and it runs every method through the same error boundary
as the currency, inventory and item gateways.

The gateway is **bound**, not constructed, by the kernel:

```php
// includes/backend/src/Kernel.php
private function bindCommerceFeatures(CommerceCoreAPI $api): void
{
    $api->bind('store', new StoreGateway(
        function (): object { return $this->container->get('payments.shop'); },
        $api->currencies()
    ));
    $api->bind('rewards', new RewardsGateway(
        function (): object { return $this->container->get('community.rewards'); },
        function (): object { return $this->container->get('social.rewards'); },
        function (): object { return $this->container->get('discord.links'); },
        $api->currencies(),
        $api->store()
    ));
    $api->bind('lottery', new LotteryGateway(/* ... */, $api->currencies()));
    $api->bind('gift_codes', new GiftCodeGateway(/* ... */, $api->currencies()));
}
```

The kernel replaces the `commerce.api` factory so the features are attached the
first time anything asks the API for them. A site that never opens the lottery
never builds a lottery service.

`$api->profile()['features']` lists what this deployment serves.

## 3. Currency identity

The store, the vote shop, the lottery and the gift codes all name their wallets
as `credit:<id>`, because that is what the legacy Credits Configuration uses.
The registry on the AdminCP Currencies page is what a player actually sees.

The currency gateway now translates between the two, so no feature keeps its own
lookup table:

```php
$currencies->codeForCreditReference('credit:5');   // 'WCOIN', or null when unbound
$currencies->codeForCreditConfig(7);               // throws when not bound
$currencies->codesForCreditReferences();           // ['credit:5' => 'WCOIN', ...]
```

Each feature gateway reports both identities side by side and never invents a
third one:

```php
['points_reference' => 'credit:8', 'points_code' => null]
```

`points_reference` keys the shared coin list. `points_code` is the Commerce Core
currency, and it is null until an administrator binds the wallet on the
Currencies page. Nothing is hardcoded and nothing is guessed.

## 4. Payloads

### Store

```php
$store->presentation();
// ['active'=>true,'title'=>'VIP Store','currency'=>'USD','symbol'=>'$',
//  'durations'=>[7,30,90],'coin_max_multiplier'=>100,
//  'discounts'=>['vip'=>[...],'coins'=>[...]],
//  'currencies'=>['credit:5'=>'WCoinC',...],      // label, keyed by reference
//  'currency_codes'=>['credit:5'=>null,...],      // registry binding, may be null
//  'gateways'=>['paypal'=>'PayPal','tebex'=>'Tebex',...]]   // keyed by code

$store->catalog($account, $userId);
// ['presentation'=>[...], 'groups'=>['vip'=>[...],'coins'=>[...]],
//  'vip'=>[...], 'balances'=>['credit:5'=>1000,'credit:6'=>null],
//  'orders'=>[...]]
```

A wallet that cannot be read is `null`, never absent, so a page can say that
one coin is unavailable instead of silently hiding it.

### Rewards

One call answers the whole screen:

```php
$rewards->state($userId, $account, 'en');
// ['active'=>true,'title'=>'Community Rewards','points'=>200,
//  'points_name'=>'Community Points','points_reference'=>'credit:8','points_code'=>null,
//  'durations'=>[...],'default_days'=>30,'coin_max_multiplier'=>10,
//  'sites'=>[...],              // each with its own 'cooldown_left'
//  'groups'=>['vip'=>[...],'coins'=>[...]],
//  'votes'=>[...],             // each row carries 'site_title'
//  'redemptions'=>[...],'vip'=>[...],'balances'=>[...],
//  'social'=>[...], 'discord'=>[...]]
```

`social` and `discord` are optional providers. If one is missing or broken the
payload reports `['unavailable' => true]` and the rest of the screen still
renders.

A vote row carries its own site title, so a template never resolves a site and
a deleted site cannot break a history page.

### Lottery and gift codes

```php
$lottery->view($account, $userId);   // ['lotteries'=>[...],'awards'=>[...],'visible'=>bool,'now'=>int]
$lottery->join($id, $account, $userId);
$lottery->claim($awardId, $account, $userId, $character);  // ['claimed'=>bool,'award'=>int]

$gift->overview($account);          // ['enabled'=>bool,'characters'=>[...],'history'=>[...]]
$gift->redeem($account, $code, $character, $requestId);   // the title to show
$gift->normalize($code);            // the same normalisation the service hashes
$gift->choices();                   // reference => ['reference','title','code']
```

## 5. Errors

Every method runs behind the same boundary, so a module catches one exception:

| Situation | errorCode() | Message |
| --- | --- | --- |
| A rule a player can act on | commerce.rejected | the rule, in its own words |
| A service that cannot be built | commerce.unavailable | one safe sentence |
| A feature this installation does not bind | commerce.unavailable | not enabled on this installation |

An unexpected failure never carries a driver message, a table name or a
credential. `BoundGateway::service()` catches a construction failure before it
can reach a controller, and the optional providers degrade to a marker instead of
taking the screen with them.

## 6. Migrated modules

The four modules now ask the gateway and nothing else.

```php
// before
$voteShop  = backend()->services()->get('community.rewards');
$social    = backend()->services()->get('social.rewards');
$vipShop   = backend()->services()->get('payments.shop');
$sites     = $voteShop->voteSites(true);
foreach ($sites as &$site) { $site['cooldown_left'] = $voteShop->voteCooldownLeft($userId, $site['id']); }
$myVip     = $vipShop->currentVipStatus($account);
$balances  = $vipShop->accountBalances($account);
$labels    = $vipShop->accountCurrencyLabels();
foreach ($voteShop->vipRewards() as &$vip) {
    $vip['locked'] = !$vipShop->canBuyVipLevel($account, (int)$vip['level']);
    $vip = array_replace($vip, $vipShop->vipPresentation((int)$vip['level']));
}
$socialView  = $social->state($userId, $account, 'en');
$discordView = backend()->services()->get('discord.links')->state($userId, $account);
```

```php
// after
$rewards  = backend()->services()->get('commerce.api')->rewards();
$view     = $rewards->state($userId, $account, 'en');
$sites    = $view['sites'];            // cooldowns already included
$myVip    = $view['vip'];
$balances = $view['balances'];
$labels   = $rewards->currencyLabels();
$groups   = $view['groups'];           // every tier already locked and presented
$socialView  = $view['social'];
$discordView = $view['discord'];
```

The templates stopped calling services too. `inc/commerce/helpers.php` now
declares the formatting contract once, and each module assigns the gateway
answers before including it:

```php
// modules/usercp/voteshop.php
$commercePrice         = static function ($p, $c = null) use ($rewards) { return $rewards->formatPrice($p, $c); };
$commerceCurrencyTitle = static function ($r) use ($rewards) { return $rewards->currencyTitle($r); };
$commerceVipDiscount   = static function ($d) use ($rewards) { return $rewards->vipDiscountPercent($d); };
$commerceCoinsDiscount = static function ($m) use ($rewards) { return $rewards->coinsDiscountPercent($m); };
require __PATH_TEMPLATE_ROOT__ . 'inc/commerce/helpers.php';
```

`$myCurrencyLabels`, `$myBalances`, `$shopCurrency`, `$shopSymbol` and
`$pointsReference` are plain variables now. No template reaches into a service,
which is what let `status.php`, `summary.php`, `catalog.php`, `checkout.php`,
`history.php` and `vote.php` be shared by both stores without either store
knowing about the other one.

## 7. Bugs found and fixed

Bringing these four features behind the gateway exposed three defects that had
been silent, because the features could never start:

1. **CreditCurrencies rejected its own web connection.** The kernel builds the
   vote ledger and Discord wallets with origin ZendaWeb, but the constructor only
   allowed MuOnline and Me_MuOnline, so it threw *Invalid currency connection* on
   every request. ZendaWeb is now accepted, matching what qualifiedTable()
   already treats as a currency database.
2. **The social and Discord table validators rejected their own defaults.**
   SocialSharing Rewards and Discord Links validate table names with [A-Z_]+,
   which does not match the mixed-case names they default to
   (dbo.ZendaWeb_SOCIAL_SHARES). Neither provider could ever be constructed, which
   is why the sharing and Discord tabs had nothing to show. The pattern now
   accepts mixed case.
3. **The vote shop called a method the vote ledger does not have.**
   modules/usercp/voteshop.php asked `voteShop->canBuyVipLevel()` and
   `voteShop->vipPresentation()`; VoteShop defines neither, so that line was a
   fatal. VIP presentation is owned by the store, so the gateway asks the store.

## 8. Extending it

To add a fifth feature:

1. Write the service as today, with its own transaction and its own rules.
2. Extend BoundGateway and give it an unavailableMessage().
3. Add the methods the module actually needs, returning plain arrays.
4. Map any legacy wallet reference to a registry code with
   codeForCreditReference().
5. Bind it in Kernel::bindCommerceFeatures().
6. Replace the module service calls with one gateway call.
7. Prove it in dev/tests/webshop-multiwarehouse.php.

A provider that is genuinely optional should catch inside its own gateway
method and return a marker, the way RewardsGateway::socialState() does.

## 9. Verification

* **dev/tests/webshop-multiwarehouse.php** - 257 checks (was 154). The added
  block builds all four gateways on synthetic services and asserts the payload
  shapes, the locked-tier flag, the null balance, the keyed gateway map, the
  degraded providers, that an unbound wallet invents no code, that a product
  keeps its own identifier next to its currency binding, and that a feature
  whose service cannot be built reports commerce.unavailable without leaking
  the reason.
* **dev/tests/commerce.php** - 49 storefront checks. The fixture now plays the
  role of the module and hands the templates formatted values instead of a
  service, which is the contract the templates now expect.
* **php dev/run.php --offline** - the reviewed suite stays green, including
  account-workflows.php (226), account-workflow-controllers.php (85) and
  lottery.php / lottery-ui.php (79).
* **Live MSSQL smoke** against MuOnline31 / ZendaWeb - 25 checks: the store
  presentation, keyed payment gateways, wallet labels and their registry
  bindings, balances, VIP tier eligibility and money formatting; Community
  Rewards with 6 voting sites, 2 VIP rewards and 3 coin rewards; the lottery
  view, a missing lottery and a rejected join; the gift code choices and two
  rejected redemptions. The gateway reports store, rewards, lottery, gift_codes.