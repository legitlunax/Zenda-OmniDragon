<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * Community Rewards behind one door.
 *
 * Three services answer this screen today: the vote ledger, the social sharing
 * campaigns and the Discord link. A module used to call all three and then
 * merge three payload shapes by hand. It now asks once and receives one shape,
 * so a new campaign or a new link provider is a change inside the gateway.
 */
final class RewardsGateway extends BoundGateway
{
    // Which Commerce Core currency a legacy credit:<id> wallet reference means
    // is owned once for every feature that names a wallet the legacy way.
    use TranslatesWalletReferences;

    private ?StoreGateway $store;

    /**
     * @param callable():object $factory Resolves the vote ledger.
     * @param callable|null $social Resolves the social sharing rewards.
     * @param callable|null $discord Resolves the Discord link state reader.
     */
    public function __construct(
        callable $factory,
        ?callable $social = null,
        ?callable $discord = null,
        ?CurrencyGatewayInterface $currencies = null,
        ?StoreGateway $store = null,
        string $feature = 'rewards'
    ) {
        parent::__construct($factory, $feature);
        $this->socialFactory = $social;
        $this->discordFactory = $discord;
        $this->bindCurrencyRegistry($currencies);
        $this->store = $store;
    }

    /** @var callable|null */
    private $socialFactory;
    /** @var callable|null */
    private $discordFactory;
    private ?object $social = null;
    private ?object $discord = null;

    protected function unavailableMessage(): string
    {
        return 'Community Rewards is currently unavailable, please try again later.';
    }

    /** Whether votes and redemptions are currently accepted. */
    public function isActive(): bool
    {
        return $this->guard(function (): bool {
            return (bool)$this->service()->isActive();
        });
    }

    /** The player visible name of the points currency. */
    public function pointsName(): string
    {
        return $this->guard(function (): string {
            return (string)$this->service()->pointsName();
        });
    }

    /** The legacy wallet reference the points are denominated in. */
    public function pointsReference(): string
    {
        return $this->guard(function (): string {
            return (string)$this->service()->pointsReference();
        });
    }

    /** The selectable VIP durations, in days. */
    public function vipDurations(): array
    {
        return $this->guard(function (): array {
            return array_values(array_map([$this, 'integer'], (array)$this->service()->vipDurations()));
        });
    }

    /** The largest coin multiplier a player may redeem. */
    public function coinMaxMultiplier(): int
    {
        return $this->guard(function (): int {
            return $this->integer($this->service()->coinMaxMultiplier(), 1);
        });
    }
    /**
     * Every voting site, active or not.
     *
     * Administration needs the sites an administrator maintains, not the ones a
     * player currently sees, so this is separate from the player state.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sites(bool $activeOnly = false): array
    {
        return $this->guard(function () use ($activeOnly): array {
            return array_values((array)$this->service()->voteSites($activeOnly));
        });
    }

    /** The VIP tiers the community shop sells. */
    public function vipRewards(): array
    {
        return $this->guard(function (): array {
            $vips = array_values((array)$this->service()->vipRewards());
            foreach ($vips as $index => $vip) {
                $vip = array_replace($vip, $this->vipPresentation((int)($vip['level'] ?? 0)));
                $vips[$index] = $vip;
            }
            return $vips;
        });
    }

    /** The coin bundles the community shop sells. */
    public function coinRewards(): array
    {
        return $this->guard(function (): array {
            $coins = array_values((array)$this->service()->coinRewards());
            foreach ($coins as $index => $coin) {
                $coins[$index]['currency_code'] = $this->walletCurrencyCode((string)($coin['credit_type'] ?? ''));
            }
            return $coins;
        });
    }

    /** The most recent votes across every account. */
    public function allVotes(int $limit = 50): array
    {
        return $this->guard(function () use ($limit): array {
            return array_values((array)$this->service()->getAllVotes(max(1, min(250, $limit))));
        });
    }

    /** The most recent redemptions across every account. */
    public function allRedemptions(int $limit = 50): array
    {
        return $this->guard(function () use ($limit): array {
            return array_values((array)$this->service()->getAllRedemptions(max(1, min(250, $limit))));
        });
    }
    /** The points balance of one player, and the currency it is denominated in. */
    public function points(int $userId, string $account): int
    {
        return $this->guard(function () use ($userId, $account): int {
            return $this->integer($this->service()->userPoints($userId, $account));
        });
    }

    /**
     * The recent votes of one player, each carrying its site title.
     *
     * A template never has to resolve a site itself: the ledger row and the
     * site it belongs to arrive together, so a deleted site cannot break a log.
     */
    public function votes(int $userId, int $limit = 10): array
    {
        return $this->guard(function () use ($userId, $limit): array {
            $titles = [];
            foreach ((array)$this->service()->voteSites(false) as $site) {
                if (isset($site['id'])) {
                    $titles[(int)$site['id']] = (string)($site['title'] ?? '');
                }
            }
            $rows = [];
            foreach (array_values((array)$this->service()->getUserVotes($userId, max(1, $limit))) as $row) {
                $id = (int)($row['vote_site'] ?? 0);
                $row['site_title'] = $titles[$id] ?? '';
                $rows[] = $row;
            }
            return $rows;
        });
    }

    /**
     * The whole community rewards screen for one player.
     *
     * An optional part that is missing or broken reports itself as unavailable
     * instead of failing the whole screen: the vote ledger still renders.
     *
     * @return array<string,mixed>
     */
    public function state(int $userId, string $account, string $language = 'en'): array
    {
        return $this->guard(function () use ($userId, $account, $language): array {
            $vote = $this->service();
            if (!$vote->isActive()) {
                throw new \DomainException($this->unavailableMessage());
            }
            $sites = array_values((array)$vote->voteSites(true));
            foreach ($sites as $index => $site) {
                $site['cooldown_left'] = $this->integer($vote->voteCooldownLeft($userId, $site['id'] ?? 0));
                $sites[$index] = $site;
            }
            $vips = array_values((array)$vote->vipRewards());
            foreach ($vips as $index => $vip) {
                $vip = array_replace($vip, $this->vipPresentation((int)$vip['level']));
                $vip['locked'] = !$this->canBuyVip($account, (int)$vip['level']);
                $vips[$index] = $vip;
            }
            $durations = array_values(array_map([$this, 'integer'], (array)$vote->vipDurations()));

            $state = [
                'active' => true,
                'title' => (string)$vote->shopTitle(),
                'points' => $this->points($userId, $account),
                'points_name' => (string)$vote->pointsName(),
                // Both identities are reported: the legacy reference keys the
 // wallet list, the registry code is the player visible currency.
                'points_reference' => (string)$vote->pointsReference(),
                'points_code' => $this->walletCurrencyCode((string)$vote->pointsReference()),
                'durations' => $durations,
                'default_days' => in_array(30, $durations, true) ? 30 : ($durations[0] ?? 30),
                'coin_max_multiplier' => $this->integer($vote->coinMaxMultiplier(), 1),
                'sites' => $sites,
                'groups' => ['vip' => $vips, 'coins' => array_values((array)$vote->coinRewards())],
                'votes' => $this->votes($userId, 10),
                'redemptions' => array_values((array)$vote->getUserRedemptions($userId, 10)),
                'vip' => $this->vipStatus($account),
                'balances' => $this->balances($account),
            ];
            return array_merge($state, [
                'social' => $this->socialState($userId, $account, $language),
                'discord' => $this->discordState($userId, $account),
            ]);
        });
    }

    /** The VIP membership of one account, or an empty status when unavailable. */
    public function vipStatus(string $account): array
    {
        return $this->guard(function () use ($account): array {
            try {
                return $this->store === null ? [] : $this->store->vipStatus($account);
            } catch (\Throwable $error) {
                return [];
            }
        });
    }

    /** The coin balances shown next to the points balance. */
    public function balances(string $account): array
    {
        return $this->guard(function () use ($account): array {
            try {
                return $this->store === null ? [] : $this->store->balances($account);
            } catch (\Throwable $error) {
                return [];
            }
        });
    }

    /**
     * The label of every coin wallet, keyed by wallet reference.
     *
     * The wallet list comes from the store, so the vote shop and the VIP store
     * can never disagree about what a coin is called.
     *
     * @return array<string,string>
     */
    public function currencyLabels(): array
    {
        return $this->guard(function (): array {
            try {
                return $this->store === null ? [] : $this->store->currencyLabels();
            } catch (\Throwable $error) {
                return [];
            }
        });
    }

    /**
     * The Commerce Core currency code of every coin wallet, keyed by reference.
     *
     * @return array<string,string|null>
     */
    public function currencyCodes(): array
    {
        return $this->guard(function (): array {
            try {
                return $this->store === null ? [] : $this->store->currencyCodes();
            } catch (\Throwable $error) {
                return [];
            }
        });
    }

    /**
     * One voting site by identifier, or null.
     *
     * A vote redirects to the site it just credited, so the caller needs the
     * destination as well as the new balance.
     */
    public function findVoteSite(int $id): ?array
    {
        return $this->guard(function () use ($id): ?array {
            $site = $this->service()->findVoteSite($id);
            return is_array($site) ? $site : null;
        });
    }

    /**
     * Money and currency labels, owned by the store.
     *
     * A reward is paid in store coins, so the reward screen formats prices
     * exactly the way the store does instead of keeping its own formatter.
     */
    public function formatPrice($price, $currency = null): string
    {
        return $this->guard(function () use ($price, $currency): string {
            try {
                return $this->store === null ? number_format((float)$price, 2) : $this->store->formatPrice($price, $currency);
            } catch (\Throwable $error) {
                return number_format((float)$price, 2);
            }
        });
    }

    /** The player visible title of one coin wallet. */
    public function currencyTitle(string $reference): string
    {
        return $this->guard(function () use ($reference): string {
            try {
                return $this->store === null ? $reference : $this->store->currencyTitle($reference);
            } catch (\Throwable $error) {
                return $reference;
            }
        });
    }

    /** The discount percent that applies to a VIP duration, 0 when none does. */
    public function vipDiscountPercent(int $days): int
    {
        return $this->guard(function () use ($days): int {
            try {
                return $this->store === null ? 0 : $this->store->vipDiscountPercent($days);
            } catch (\Throwable $error) {
                return 0;
            }
        });
    }

    /** The discount percent that applies to a coin multiplier, 0 when none does. */
    public function coinsDiscountPercent(int $multiplier): int
    {
        return $this->guard(function () use ($multiplier): int {
            try {
                return $this->store === null ? 0 : $this->store->coinsDiscountPercent($multiplier);
            } catch (\Throwable $error) {
                return 0;
            }
        });
    }

    /** The currency a price is shown in. */
    public function shopCurrency(): string
    {
        return $this->guard(function (): string {
            try {
                return $this->store === null ? '' : $this->store->shopCurrency();
            } catch (\Throwable $error) {
                return '';
            }
        });
    }

    /** The symbol that precedes a formatted price. */
    public function currencySymbol(): string
    {
        return $this->guard(function (): string {
            try {
                return $this->store === null ? '' : $this->store->currencySymbol();
            } catch (\Throwable $error) {
                return '';
            }
        });
    }

    /**
     * Register a vote and credit the configured points.
     *
     * @return array<string,mixed>
     */
    public function registerVote(int $userId, string $account, int $siteId, ?string $ip = null): array
    {
        return $this->guard(function () use ($userId, $account, $siteId, $ip): array {
            $vote = $this->service();
            $site = $vote->findVoteSite($siteId);
            if (!is_array($site)) {
                throw new \DomainException('This voting site is not available.');
            }
            $vote->registerVote($userId, $account, $siteId, $ip);
            return $this->compact([
                'site_id' => $siteId,
                'points' => $this->points($userId, $account),
                'cooldown_left' => $this->integer($vote->voteCooldownLeft($userId, $siteId)),
            ]);
        });
    }

    /**
     * Spend points on a VIP or coin reward.
     *
     * @return array<string,mixed>
     */
    public function redeem(int $userId, string $account, string $code, $vipDays = null, int $multiplier = 1): array
    {
        return $this->guard(function () use ($userId, $account, $code, $vipDays, $multiplier): array {
            $vote = $this->service();
            $reward = $vote->findReward($code);
            if (!is_array($reward)) {
                throw new \DomainException('Select an available reward.');
            }
            $vote->redeem($userId, $account, $code, $vipDays, $multiplier);
            return [
                'reward' => $reward,
                'points' => $this->points($userId, $account),
            ];
        });
    }

    /**
     * Claim a social sharing reward.
     *
     * @return array<string,mixed>
     */
    public function share(int $userId, string $account, string $campaign, string $platform, bool $confirmed): array
    {
        return $this->guard(function () use ($userId, $account, $campaign, $platform, $confirmed): array {
            return (array)$this->socialService()->claim($userId, $account, $campaign, $platform, $confirmed);
        });
    }

    /** The social sharing part of the screen, or a safe unavailable marker. */
    public function socialState(int $userId, string $account, string $language = 'en'): array
    {
        return $this->guard(function () use ($userId, $account, $language): array {
            try {
                return (array)$this->socialService()->state($userId, $account, $language);
            } catch (\Throwable $error) {
                return ['unavailable' => true];
            }
        });
    }

    /** The Discord link part of the screen, or a safe unavailable marker. */
    public function discordState(int $userId, string $account): array
    {
        return $this->guard(function () use ($userId, $account): array {
            try {
                if ($this->discordFactory === null) {
                    return ['unavailable' => true];
                }
                if ($this->discord === null) {
                    $service = ($this->discordFactory)();
                    $this->discord = is_object($service) ? $service : null;
                }
                if ($this->discord === null) {
                    return ['unavailable' => true];
                }
                return (array)$this->discord->state($userId, $account);
            } catch (\Throwable $error) {
                try {
                    if (function_exists('backend') && is_object(backend()) && method_exists(backend(), 'logger')) {
                        backend()->logger()->error(bin2hex(random_bytes(8)), $error);
                    }
                } catch (\Throwable $ignored) {
                }
                return ['unavailable' => true];
            }
        });
    }

    private function socialService(): object
    {
        if ($this->social === null) {
            if ($this->socialFactory === null) {
                throw new \DomainException('Social sharing rewards are unavailable.');
            }
            $service = ($this->socialFactory)();
            if (!is_object($service)) {
                throw new \DomainException('Social sharing rewards are unavailable.');
            }
            $this->social = $service;
        }
        return $this->social;
    }

    /**
     * VIP display metadata, taken from the store when it is available.
     *
     * The vote ledger sells VIP tiers but does not own their presentation, so
     * the store answers that. A store that is down must not hide the rewards.
     */
    private function vipPresentation(int $level): array
    {
        try {
            return $this->store === null ? [] : $this->store->vipPresentation($level);
        } catch (\Throwable $error) {
            return [];
        }
    }

    /** A locked VIP tier is still listed; it just cannot be redeemed yet. */
    private function canBuyVip(string $account, int $level): bool
    {
        try {
            return $this->store === null ? true : $this->store->canBuyVip($account, $level);
        } catch (\Throwable $error) {
            return true;
        }
    }

}
