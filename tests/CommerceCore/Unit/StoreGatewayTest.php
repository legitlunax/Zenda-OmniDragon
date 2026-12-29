<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\StoreGateway;

/**
 * The VIP store behind one door.
 *
 * A store page asks this gateway for a catalog, an order or a balance. It
 * never reads the store configuration, never names a payment gateway and never
 * builds a checkout request. The properties proven here are the ones a page
 * depends on: a closed store shows nothing, an order belonging to somebody else
 * is not an order, one unreadable wallet never hides the others, and a product
 * keeps its own identifier while gaining the currency it pays in.
 */
return static function (callable $check, callable $throws): void {

    /** A store service that answers loosely, the way a legacy one does. */
    $store = new class {
        public bool $active = true;
        public array $calls = [];
        public array $balances = ['credit:1' => '1500', 'credit:2' => null];
        public bool $balanceFails = false;
        public function isActive(): bool { $this->calls[] = ['isActive']; return $this->active; }
        public function shopTitle(): string { return 'VIP Store'; }
        public function shopCurrency(): string { return 'WCOIN'; }
        public function currencySymbol(): string { return 'W'; }
        public function vipDurations(): array { return ['30', 60, '90']; }
        public function coinMaxMultiplier() { return '3'; }
        public function discountSteps(string $kind): array { return $kind === 'vip' ? ['1.0' => 0, '2.0' => 5] : []; }
        public function accountCurrencyLabels(): array { return ['credit:1' => 'Vote Points', 'credit:2' => 'Goblin Coins']; }
        public function availableGateways(): array { return ['paypal' => 'PayPal', 'tebex' => 'Tebex']; }
        public function vipProducts(): array
        {
            return [
                ['level' => '1', 'name' => 'Bronze'],
                ['level' => 2, 'name' => 'Silver'],
                ['level' => 0, 'name' => 'Not a tier'],
                ['level' => 256, 'name' => 'Beyond a tier'],
            ];
        }
        public function vipPresentation(int $level): array { return ['perks' => ['level' => $level]]; }
        public function canBuyVipLevel(string $account, int $level): bool { return $level >= 2; }
        public function coinProducts(): array
        {
            // A product already answers with 'code': that is its own identifier
            // and the key a checkout form submits back.
            return [['code' => 'coin-pack-1', 'credit_type' => 'credit:1', 'price' => '500']];
        }
        public function currentVipStatus(string $account): array { return ['level' => 1, 'expires' => 0]; }
        public function accountBalances(string $account): array
        {
            $this->calls[] = ['accountBalances', $account];
            if ($this->balanceFails) throw new RuntimeException('wallet table is locked');
            return $this->balances;
        }
        public function getUserOrders(int $userId, int $limit): array
        {
            $this->calls[] = ['getUserOrders', $userId, $limit];
            return ['order-a' => ['token' => 'a']];
        }
        public function getAllOrders(int $limit): array { $this->calls[] = ['getAllOrders', $limit]; return [['token' => 'x']]; }
        public function findProduct(string $code) { return $code === 'coin-pack-1' ? ['code' => $code, 'credit_type' => 'credit:1'] : null; }
        public function createOrder(int $userId, string $account, string $code, string $gw, int $qty, $days): string { return 'tok-' . $code; }
        public function getOrderByTokenAndUser(string $token, int $userId) { return $token === 'mine' ? ['token' => $token] : null; }
        public function switchOrderGateway(string $token, string $gw, ?int $userId): bool { return $token === 'mine'; }
        public function completeVerifiedOrder(string $token, string $txn, string $gw): string { return 'ok-' . $txn; }
        public function vipDailyPrice(int $level) { return '150'; }
        public function vipDiscountPercent(int $days) { return '10'; }
        public function coinsDiscountPercent(int $m) { return '5'; }
        public function formatPrice($price, $currency = null): string { return (string)$price . ' ' . (string)($currency ?? $this->shopCurrency()); }
        public function currencyTitle(string $reference): string { return $this->accountCurrencyLabels()[$reference] ?? 'Unknown'; }
        public function siteBaseUrl(): string { return 'https://shop.invalid'; }
        public function paypalWebhookUrl() { return 'https://shop.invalid/paypal/webhook'; }
        public function paypalReturnUrl(): string { return 'https://shop.invalid/paypal/return'; }
        public function paypalCancelUrl(string $token): string { return 'https://shop.invalid/paypal/cancel/' . $token; }
        public function mercadopagoWebhookUrl() { return null; }
        public function mercadopagoReturnUrl(string $a, string $b) { return null; }
        public function tebexWebhookUrl() { return null; }
    };

    $gateway = new StoreGateway(static fn() => $store, null);

    // -- A store that is closed shows nothing --
    $store->active = false;
    $throws(static fn() => $gateway->presentation(), 'A closed store presents nothing', CommerceCoreException::class);
    $throws(static fn() => $gateway->catalog('Tester', 7), 'A closed store presents no catalog', CommerceCoreException::class);
    try {
        $gateway->presentation();
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'The store is currently unavailable, please try again later.', 'A closed store is refused with the sentence the store wrote');
        $check($error->errorCode() === CommerceCoreException::REJECTED, 'A closed store is a refusal a page can explain, not an outage');
    }
    $check($gateway->isActive() === false, 'A page can ask whether the store is open before it draws anything');
    $store->active = true;

    // -- What a store page needs, in one call --
    $presentation = $gateway->presentation();
    $check($presentation['active'] === true && $presentation['title'] === 'VIP Store', 'The store announces itself and that it is open');
    $check($presentation['durations'] === [30, 60, 90], 'A legacy duration list is normalised to whole days');
    $check($presentation['coin_max_multiplier'] === 3, 'A multiplier answered as a string becomes a number a page can use');
    $check($presentation['currencies'] === ['credit:1' => 'Vote Points', 'credit:2' => 'Goblin Coins'], 'Every coin wallet is labelled by its own reference');
    $check($presentation['currency_codes'] === ['credit:1' => null, 'credit:2' => null], 'A wallet that no registry binds reports nothing rather than an invented currency');
    $check(array_keys($presentation['gateways']) === ['paypal', 'tebex'], 'Payment methods stay keyed by the name a checkout page looks up');

    // -- A coin wallet carries the currency the registry binds it to --
    //
    // The store names its wallets as legacy `credit:<id>` references. The
    // registry is what knows which Commerce Core currency each one means, so
    // the store asks the currency contract instead of naming a table.
    require_once dirname(__DIR__) . '/Support/CurrencyContractDouble.php';
    $registry = new CommerceCoreCurrencyContractDouble();
    $registry->bound = ['credit:1' => 'POINTS'];
    $boundGateway = new StoreGateway(static fn() => $store, $registry);
    $boundPresentation = $boundGateway->presentation();
    $check($boundPresentation['currency_codes'] === ['credit:1' => 'POINTS', 'credit:2' => null],
        'A coin wallet is labelled with the Commerce Core currency the registry binds it to');
    $check($registry->asked === ['credit:1', 'credit:2'],
        'The registry is asked about every wallet, so no wallet carries a currency of its own');

    // -- A product keeps its own identifier and gains the currency it pays in --
    $catalog = $gateway->catalog('Tester', 7);
    $coin = $catalog['groups']['coins'][0];
    $check($coin['code'] === 'coin-pack-1', 'A product identifier is not overwritten by the currency it pays in');
    $check(array_key_exists('currency_code', $coin), 'A coin product states the currency it pays in separately from its own code');
    $vip = $catalog['groups']['vip'];
    $check(count($vip) === 4 && $vip[0]['locked'] === true && $vip[1]['locked'] === false, 'Every listed tier is shown, and a tier the account cannot buy is marked as locked');
    $check($vip[0]['perks'] === ['level' => 1], 'A tier carries the presentation the store gave for it');
    $check($catalog['vip'] === ['level' => 1, 'expires' => 0], 'The catalog answers with the account\'s own membership');
    $check($catalog['orders'] === [['token' => 'a']], 'Recent orders are always a list');

    // -- One unreadable wallet never hides the others --
    $balances = $gateway->balances('Tester');
    $check($balances === ['credit:1' => 1500, 'credit:2' => null], 'A wallet that cannot be read is reported as unavailable, not omitted');
    $store->balanceFails = true;
    $failed = $gateway->balances('Tester');
    $check($failed === ['credit:1' => null, 'credit:2' => null], 'One wallet table failing does not empty the whole balance panel');
    $store->balanceFails = false;

    // -- An order that belongs to somebody else is not an order --
    $check($gateway->order('mine', 7) === ['token' => 'mine'], 'The owner of an order can read it');
    $check($gateway->order('someone-elses', 7) === null, 'An order belonging to another account is reported as nothing');
    $check($gateway->switchOrderGateway('mine', 'tebex', 7) === true && $gateway->switchOrderGateway('someone-elses', 'tebex', 7) === false, 'Moving an order to another gateway follows the same ownership rule');

    // -- A page cannot ask for an unbounded list --
    $store->calls = [];
    $gateway->orders(7, 5000);
    $gateway->recentOrders(5000);
    $gateway->catalog('Tester', 7, 0);
    $limits = [
        array_values(array_filter($store->calls, static fn(array $c): bool => $c[0] === 'getUserOrders'))[0][2],
        array_values(array_filter($store->calls, static fn(array $c): bool => $c[0] === 'getAllOrders'))[0][1],
    ];
    $check($limits === [50, 250], 'A page cannot ask a store for an unbounded order list');

    // -- A tier list for administration, without an account --
    $check($gateway->vipTiers() === [1 => 'Bronze', 2 => 'Silver'], 'A level that is not a tier is never offered as one');

    // -- Legacy answers a page can use --
    $check($gateway->vipDailyPrice(1) === 150, 'A price answered as a string becomes a number');
    $check($gateway->vipDiscountPercent(30) === 10 && $gateway->coinsDiscountPercent(2) === 5, 'A discount answered as a string becomes a percentage');
    $check($gateway->shopCurrency() === 'WCOIN' && $gateway->currencySymbol() === 'W', 'The store names the currency and its symbol once');
    $check($gateway->currencyTitle('credit:2') === 'Goblin Coins' && $gateway->currencyTitle('credit:99') === 'Unknown', 'A wallet title is answered by reference');
    $check($gateway->canBuyVip('Tester', 1) === false && $gateway->canBuyVip('Tester', 3) === true, 'Whether a tier may be bought comes from the store');
    $check($gateway->vipStatus('Tester') === ['level' => 1, 'expires' => 0], 'Membership is answered for one account');
    $check($gateway->vipPresentation(4) === ['perks' => ['level' => 4]], 'A tier can be inspected even when it is not for sale');
    $check($gateway->currencyLabels() === ['credit:1' => 'Vote Points', 'credit:2' => 'Goblin Coins'], 'Labels are keyed by the wallet reference');
    $check($gateway->currencyCodes() === ['credit:1' => null, 'credit:2' => null], 'Every wallet is offered a currency binding, and an unbound one reports nothing');
    $check($gateway->product('coin-pack-1')['currency_code'] === null, 'A single product states its currency binding the same way the catalog does');
    $check($gateway->product('does-not-exist') === null, 'A product that is not for sale is reported as nothing');
    $check($gateway->createOrder(7, 'Tester', 'coin-pack-1', 'paypal', 1, null) === 'tok-coin-pack-1', 'An order is created behind the same door');
    $check($gateway->completeOrder('mine', 'txn-9', 'paypal') === 'ok-txn-9', 'A confirmed payment is completed behind the same door');

    // -- Only the checkout URLs that exist --
    $urls = $gateway->urls('tok-1');
    $check(!isset($urls['mercadopago_webhook']) && !isset($urls['tebex_webhook']), 'A checkout page is not handed a URL for a payment method this store does not offer');
    $check($urls['paypal_cancel'] === 'https://shop.invalid/paypal/cancel/tok-1', 'A return URL carries the order it belongs to');
    $check($urls['site'] === 'https://shop.invalid', 'The store still names itself to a checkout page');

    // -- A store that cannot be reached is an outage, not a page --
    $broken = new StoreGateway(static function (): object { throw new RuntimeException('could not connect to VIPShop'); }, null);
    try {
        $broken->isActive();
        $check(false, 'An unreachable store is reported');
    } catch (CommerceCoreException $error) {
        $check($error->errorCode() === CommerceCoreException::UNAVAILABLE, 'An unreachable store is an outage');
        $check(stripos($error->getMessage(), 'VIPShop') === false, 'The name of the store implementation is not shown to a player');
    }
};
