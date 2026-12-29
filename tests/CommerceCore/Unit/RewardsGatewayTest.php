<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\RewardsGateway;
use ZendaMod\CommerceCore\Api\StoreGateway;

/**
 * Community Rewards behind one door.
 *
 * Four services answer this screen: the vote ledger, social sharing, the
 * Discord link and the store. A module used to call all four and merge four
 * payload shapes by hand; it now asks once and receives one shape.
 *
 * The properties proven here are the ones that make that safe: a missing or
 * broken optional part reports itself instead of taking the screen down, a
 * store that is down never hides the rewards, a deleted voting site cannot
 * break a vote log, and both the legacy wallet reference and the player-visible
 * currency code travel together so a coin cannot be shown under two identities.
 */
return static function (callable $check, callable $throws): void {

    /** The vote ledger, answering loosely like the legacy one does. */
    $vote = new class {
        public bool $active = true;
        public array $calls = [];
        public int $points = 0;
        public function isActive(): bool { return $this->active; }
        public function pointsName(): string { return 'Vote Points'; }
        public function pointsReference(): string { return 'credit:1'; }
        public function vipDurations(): array { return ['7', 30, '90']; }
        public function coinMaxMultiplier() { return '4'; }
        public function voteSites(bool $activeOnly = false): array
        {
            $sites = [['id' => 1, 'title' => 'TopG'], ['id' => 2, 'title' => 'VoteRU']];
            return $activeOnly ? $sites : $sites;
        }
        public function voteCooldownLeft(int $userId, int $siteId) { return $siteId === 1 ? '12' : 0; }
        public function vipRewards(): array { return [['level' => '1', 'name' => 'Bronze'], ['level' => 3, 'name' => 'Gold']]; }
        public function coinRewards(): array { return [['code' => 'points-1', 'credit_type' => 'credit:2', 'cost' => '100']]; }
        public function getAllVotes(int $limit): array { $this->calls[] = ['allVotes', $limit]; return [['id' => 1]]; }
        public function getAllRedemptions(int $limit): array { $this->calls[] = ['allRedemptions', $limit]; return [['id' => 2]]; }
        public function userPoints(int $userId, string $account) { return (string)$this->points; }
        public function getUserVotes(int $userId, int $limit): array { return [['vote_site' => 1], ['vote_site' => 99]]; }
        public function getUserRedemptions(int $userId, int $limit): array { return [['reward' => 'points-1']]; }
        public function currentVipStatus(string $account): array { return ['level' => 1]; }
        public function shopTitle(): string { return 'Community Shop'; }
        public function findVoteSite(int $id) { return $id === 1 ? ['id' => 1, 'title' => 'TopG'] : null; }
        public function findReward(string $code) { return $code === 'vip-1' ? ['code' => $code, 'kind' => 'vip'] : null; }
        public function registerVote(int $userId, string $account, int $siteId, ?string $ip): void { $this->points += 10; }
        public function redeem(int $userId, string $account, string $code, $days, int $multiplier): void { $this->points -= 100; }
        public function accountCurrencyLabels(): array { return ['credit:2' => 'Goblin Coins']; }
        public function accountBalances(string $account): array { return ['credit:2' => '50']; }
        public function coinMax() { return 4; }
    };

    $social = new class {
        public function state(int $userId, string $account, string $language): array { return ['campaigns' => []]; }
        public function claim(int $userId, string $account, string $campaign, string $platform, bool $confirmed): array
        {
            return ['claimed' => $confirmed, 'campaign' => $campaign];
        }
    };

    $discord = new class {
        public array $calls = [];
        public function state(int $userId, string $account): array { $this->calls[] = ['state']; return ['linked' => true]; }
    };

    /** The store, which owns money and every coin label. */
    $storeService = new class {
        public bool $broken = false;
        public function isActive(): bool { return true; }
        public function currentVipStatus(string $account): array { $this->assertUp(); return ['level' => 1, 'expires' => 0]; }
        public function accountCurrencyLabels(): array { $this->assertUp(); return ['credit:2' => 'Goblin Coins']; }
        public function accountBalances(string $account): array { $this->assertUp(); return ['credit:2' => 900]; }
        public function vipPresentation(int $level): array { $this->assertUp(); return ['perks' => ['level' => $level]]; }
        public function canBuyVipLevel(string $account, int $level): bool { $this->assertUp(); return $level >= 3; }
        public function currencyTitle(string $reference): string { $this->assertUp(); return 'Goblin Coins'; }
        public function shopCurrency(): string { $this->assertUp(); return 'GCOIN'; }
        public function currencySymbol(): string { $this->assertUp(); return 'G'; }
        public function formatPrice($price, $currency = null): string { $this->assertUp(); return '<' . $price . ' ' . (string)$currency . '>'; }
        public function vipDiscountPercent(int $days): int { $this->assertUp(); return 15; }
        public function coinsDiscountPercent(int $m): int { $this->assertUp(); return 5; }
        public function vipProducts(): array { return []; }
        public function coinProducts(): array { return []; }
        public function getUserOrders(int $u, int $l): array { return []; }
        public function vipDailyPrice(int $l) { return 0; }
        public function availableGateways(): array { return []; }
        public function shopTitle(): string { return 'VIP Store'; }
        public function vipDurations(): array { return []; }
        public function coinMaxMultiplier() { return 1; }
        public function discountSteps(string $k): array { return []; }
        private function assertUp(): void
        {
            if ($this->broken) throw new RuntimeException('the VIP store is unreachable');
        }
    };

    $store = new StoreGateway(static fn() => $storeService, null);
    $gateway = new RewardsGateway(static fn() => $vote, static fn() => $social, static fn() => $discord, null, $store);

    // -- A closed community shop shows nothing --
    $vote->active = false;
    $throws(static fn() => $gateway->state(7, 'Tester'), 'A closed Community Rewards screen renders nothing', CommerceCoreException::class);
    try {
        $gateway->state(7, 'Tester');
    } catch (CommerceCoreException $error) {
        $check($error->getMessage() === 'Community Rewards is currently unavailable, please try again later.', 'A closed reward screen is refused with the sentence the screen wrote');
        $check($error->errorCode() === CommerceCoreException::REJECTED, 'A closed reward screen is a refusal a page can explain');
    }
    $vote->active = true;

    // -- One screen, one shape --
    $state = $gateway->state(7, 'Tester', 'en');
    $check($state['active'] === true && $state['title'] === 'Community Shop', 'The screen announces itself and that it is open');
    $check($state['points_name'] === 'Vote Points' && $state['points_reference'] === 'credit:1', 'The points wallet is named by both the label and the reference that keys it');
    $check(array_key_exists('points_code', $state), 'The points wallet also carries the registry code a player sees');
    $check($state['points'] === 0 && is_int($state['points']), 'A balance answered as a string is a number the page can render');
    $check($state['durations'] === [7, 30, 90], 'Durations are whole days');
    $check($state['default_days'] === 30, 'The screen prefers a thirty day term when the shop offers one');
    $check($state['coin_max_multiplier'] === 4, 'A multiplier answered as a string is a number');

    $check($state['sites'][0]['cooldown_left'] === 12 && $state['sites'][1]['cooldown_left'] === 0, 'Every site carries the cooldown the player is actually in');
    $check($state['social'] === ['campaigns' => []] && $state['discord'] === ['linked' => true], 'The optional parts travel in the same payload as the ledger');
    $check(count($discord->calls) === 1, 'The Discord state is read once per screen, not once per row');
    $check($state['vip'] === ['level' => 1, 'expires' => 0], 'Membership comes from the store, so the two screens cannot disagree');
    $check($state['balances'] === ['credit:2' => 900], 'Coin balances come from the store');

    // -- The reward screen carries the currency the registry binds --
    //
    // The vote shop names its wallets as legacy `credit:<id>` references, so
    // the registry is what knows which Commerce Core currency a player sees.
    // This runs after the counters above, because it reads the screen again.
    require_once dirname(__DIR__) . '/Support/CurrencyContractDouble.php';
    $registry = new CommerceCoreCurrencyContractDouble();
    $registry->bound = ['credit:1' => 'POINTS', 'credit:2' => 'COINS'];
    $boundGateway = new RewardsGateway(static fn() => $vote, static fn() => $social, static fn() => $discord, $registry, $store);
    $check($boundGateway->state(7, 'Tester')['points_code'] === 'POINTS',
        'The points wallet carries the Commerce Core currency the registry binds it to');
    $check($boundGateway->coinRewards()[0]['currency_code'] === 'COINS',
        'A coin reward carries the Commerce Core currency the registry binds it to');

    // -- A thirty day term that is not offered --
    $shortVote = new class {
        public function isActive(): bool { return true; }
        public function voteSites(bool $a = false): array { return []; }
        public function voteCooldownLeft(int $u, int $s) { return 0; }
        public function vipRewards(): array { return []; }
        public function vipDurations(): array { return [7, 14]; }
        public function coinMaxMultiplier() { return 1; }
        public function coinRewards(): array { return []; }
        public function userPoints(int $u, string $a) { return 0; }
        public function getUserVotes(int $u, int $l): array { return []; }
        public function getUserRedemptions(int $u, int $l): array { return []; }
        public function shopTitle(): string { return 'Community Shop'; }
        public function pointsName(): string { return 'Vote Points'; }
        public function pointsReference(): string { return 'credit:1'; }
    };
    $short = new RewardsGateway(static fn() => $shortVote, null, null, null, null);
    $check($short->state(7, 'Tester')['default_days'] === 7, 'A shop that does not offer thirty days defaults to the first term it does offer');
    $noTerms = new class {
        public function isActive(): bool { return true; }
        public function voteSites(bool $a = false): array { return []; }
        public function voteCooldownLeft(int $u, int $s) { return 0; }
        public function vipRewards(): array { return []; }
        public function vipDurations(): array { return []; }
        public function coinMaxMultiplier() { return 1; }
        public function coinRewards(): array { return []; }
        public function userPoints(int $u, string $a) { return 0; }
        public function getUserVotes(int $u, int $l): array { return []; }
        public function getUserRedemptions(int $u, int $l): array { return []; }
        public function shopTitle(): string { return 'Community Shop'; }
        public function pointsName(): string { return 'Vote Points'; }
        public function pointsReference(): string { return 'credit:1'; }
    };
    $none = new RewardsGateway(static fn() => $noTerms, null, null, null, null);
    $check($none->state(7, 'Tester')['default_days'] === 30, 'A shop that offers no terms at all still answers with one');

    // -- A deleted voting site cannot break a vote log --
    $rows = $gateway->votes(7);
    $check($rows[0]['site_title'] === 'TopG', 'A vote carries the title of the site that earned it');
    $check($rows[1]['site_title'] === '', 'A vote whose site no longer exists is still shown, with no title rather than a broken row');

    // -- A store that is down never hides the rewards --
    $storeService->broken = true;
    $degraded = $gateway->state(7, 'Tester');
    $check(count($degraded['groups']['vip']) === 2, 'The rewards are still listed when the store cannot be reached');
    $check($degraded['groups']['vip'][0]['locked'] === false, 'A tier that cannot be checked is offered rather than shown as locked');
    $check($degraded['vip'] === [] && $degraded['balances'] === [], 'A store that is down leaves membership and balances empty instead of failing the screen');
    $check($gateway->currencyLabels() === [] && $gateway->currencyCodes() === [], 'A store that is down leaves the coin list empty rather than inventing one');
    $check($gateway->vipDiscountPercent(30) === 0 && $gateway->coinsDiscountPercent(2) === 0, 'A discount nobody can read is zero, not an invented offer');
    $check($gateway->shopCurrency() === '' && $gateway->currencySymbol() === '', 'A store that is down names no currency');
    $check($gateway->currencyTitle('credit:2') === 'credit:2', 'A coin nobody can name is shown by its own reference');
    $storeService->broken = false;

    // -- A part that is missing says so --
    $bare = new RewardsGateway(static fn() => $vote, null, null, null, null);
    $check($bare->socialState(7, 'Tester') === ['unavailable' => true], 'A screen without social sharing says it is unavailable');
    $check($bare->discordState(7, 'Tester') === ['unavailable' => true], 'A screen without the Discord link says it is unavailable');
    $check($bare->vipStatus('Tester') === [] && $bare->balances('Tester') === [], 'A screen without a store reports no membership and no balances');
    $check($bare->formatPrice(1234.5) === '1,234.50', 'A price is still formatted when there is no store to ask');
    $throws(static fn() => $bare->share(7, 'Tester', 'spring', 'facebook', true), 'Claiming a share with no social service is refused', CommerceCoreException::class);

    // -- Voting --
    $registered = $gateway->registerVote(7, 'Tester', 1);
    $check($registered['site_id'] === 1 && $registered['points'] === 10, 'A vote answers with the balance the player is left with');
    $check($registered['cooldown_left'] === 12, 'A vote answers with the cooldown it started');
    $throws(static fn() => $gateway->registerVote(7, 'Tester', 99), 'A vote for a site that is not there is refused', CommerceCoreException::class);
    $check($gateway->findVoteSite(1) === ['id' => 1, 'title' => 'TopG'], 'A voting site can be read by identifier, for the redirect');
    $check($gateway->findVoteSite(99) === null, 'A voting site that no longer exists is reported as nothing');

    // -- Spending --
    $vote->points = 500;
    $redeemed = $gateway->redeem(7, 'Tester', 'vip-1', 30, 1);
    $check($redeemed['reward']['code'] === 'vip-1' && $redeemed['points'] === 400, 'A redemption answers with the reward and the balance it left');
    $throws(static fn() => $gateway->redeem(7, 'Tester', 'not-a-reward'), 'Spending on a reward that is not offered is refused', CommerceCoreException::class);
    $check($gateway->share(7, 'Tester', 'spring', 'facebook', true) === ['claimed' => true, 'campaign' => 'spring'], 'A confirmed share is claimed behind the same door');

    // -- Coin rewards keep their own identifier --
    $coins = $gateway->coinRewards();
    $check($coins[0]['code'] === 'points-1' && array_key_exists('currency_code', $coins[0]), 'A coin reward keeps the code a form submits back and states its currency separately');

    // -- A page cannot ask for an unbounded list --
    $vote->calls = [];
    $gateway->allVotes(5000);
    $gateway->allRedemptions(5000);
    $check(array_column($vote->calls, 1) === [250, 250], 'A page cannot ask for an unbounded vote or redemption list');

    // -- A screen that cannot be reached is an outage --
    $broken = new RewardsGateway(static function (): object { throw new RuntimeException('ZendaWeb_VOTESHOP_POINTS is unavailable'); }, null, null, null, null);
    try {
        $broken->isActive();
        $check(false, 'An unreachable reward ledger is reported');
    } catch (CommerceCoreException $error) {
        $check($error->errorCode() === CommerceCoreException::UNAVAILABLE, 'An unreachable reward ledger is an outage');
        $check(stripos($error->getMessage(), 'ZendaWeb') === false, 'The name of a reward table is never shown to a player');
    }
};
