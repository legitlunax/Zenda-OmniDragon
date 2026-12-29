<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * The VIP Store behind one door.
 *
 * A module asks for the catalog, an order or a balance. It never reads the
 * store configuration file, never names a payment gateway and never builds a
 * checkout request. The store keeps owning money and order persistence; this
 * gateway owns the payload and the error boundary.
 */
final class StoreGateway extends BoundGateway
{
    // Which Commerce Core currency a legacy credit:<id> wallet reference means
    // is owned once for every feature that names a wallet the legacy way.
    use TranslatesWalletReferences;

    public function __construct(callable $factory, ?CurrencyGatewayInterface $currencies = null, string $feature = 'store')
    {
        parent::__construct($factory, $feature);
        $this->bindCurrencyRegistry($currencies);
    }

    protected function unavailableMessage(): string
    {
        return 'The store is currently unavailable, please try again later.';
    }

    /** Whether the store currently accepts orders. */
    public function isActive(): bool
    {
        return $this->guard(function (): bool {
            return (bool)$this->service()->isActive();
        });
    }

    /**
     * Everything a store page needs to draw itself.
     *
     * @return array<string,mixed>
     */
    public function presentation(): array
    {
        return $this->guard(function (): array {
            $store = $this->service();
            if (!$store->isActive()) {
                throw new \DomainException($this->unavailableMessage());
            }
            $currencies = [];
            $codes = [];
            foreach ((array)$store->accountCurrencyLabels() as $reference => $title) {
                $currencies[(string)$reference] = (string)$title;
                $codes[(string)$reference] = $this->walletCurrencyCode((string)$reference);
            }
            return [
                'active' => true,
                'title' => (string)$store->shopTitle(),
                'currency' => (string)$store->shopCurrency(),
                'symbol' => (string)$store->currencySymbol(),
                'durations' => array_map([$this, 'integer'], (array)$store->vipDurations()),
                'coin_max_multiplier' => $this->integer($store->coinMaxMultiplier(), 1),
                'discounts' => [
                    'vip' => array_values((array)$store->discountSteps('vip')),
                    'coins' => array_values((array)$store->discountSteps('coins')),
                ],
                'currencies' => $currencies,
                // Each coin points at its Commerce Core currency when the legacy
                // wallet is bound, so one currency has exactly one identity.
                'currency_codes' => $codes,
                // Kept keyed by gateway code: a checkout page looks a method
                // up by its own name, and that name is the configuration key.
                'gateways' => (array)$store->availableGateways(),
            ];
        });
    }

    /**
     * The catalog as one account sees it, with its VIP status and balances.
     *
     * @return array<string,mixed>
     */
    public function catalog(string $account, int $userId, int $orderLimit = 15): array
    {
        return $this->guard(function () use ($account, $userId, $orderLimit): array {
            $store = $this->service();
            if (!$store->isActive()) {
                throw new \DomainException($this->unavailableMessage());
            }
            $vips = array_values((array)$store->vipProducts());
            foreach ($vips as $index => $vip) {
                $level = $this->integer($vip['level'] ?? 0);
                $vip = array_replace($vip, (array)$store->vipPresentation($level));
                $vip['locked'] = !$store->canBuyVipLevel($account, $level);
                $vips[$index] = $vip;
            }
            $coins = array_values((array)$store->coinProducts());
            foreach ($coins as $index => $coin) {
                // Not 'code': a product already uses that for its own identifier,
                // which is what a checkout form submits back.
                $coins[$index]['currency_code'] = $this->walletCurrencyCode((string)($coin['credit_type'] ?? ''));
            }
            return $this->compact([
                'presentation' => $this->presentation(),
                'groups' => ['vip' => $vips, 'coins' => $coins],
                'vip' => (array)$store->currentVipStatus($account),
                'balances' => $this->balances($account),
                'orders' => array_values((array)$store->getUserOrders($userId, max(1, min(50, $orderLimit)))),
            ]);
        });
    }

    /**
     * The coin balances of an account, keyed by wallet reference.
     *
     * A wallet that cannot be read is null rather than absent, so a page can
     * show that one coin is unavailable instead of silently hiding it.
     *
     * @return array<string,int|null>
     */
    public function balances(string $account): array
    {
        return $this->guard(function () use ($account): array {
            $store = $this->service();
            $result = [];
            foreach ((array)$store->accountCurrencyLabels() as $reference => $title) {
                $reference = (string)$reference;
                $result[$reference] = null;
                try {
                    $balance = $store->accountBalances($account)[$reference] ?? null;
                    $result[$reference] = $balance === null ? null : $this->integer($balance);
                } catch (\Throwable $error) {
                    // One unavailable wallet never hides the others.
                }
            }
            return $result;
        });
    }

    /**
     * The label of every coin wallet, keyed by wallet reference.
     *
     * @return array<string,string>
     */
    public function currencyLabels(): array
    {
        return $this->guard(function (): array {
            $result = [];
            foreach ((array)$this->service()->accountCurrencyLabels() as $reference => $title) {
                $result[(string)$reference] = (string)$title;
            }
            return $result;
        });
    }

    /**
     * The Commerce Core currency code of every coin wallet, keyed by reference.
     *
     * A reference that is not bound in Commerce Core reports null instead of
     * inventing a currency.
     *
     * @return array<string,string|null>
     */
    public function currencyCodes(): array
    {
        return $this->guard(function (): array {
            $result = [];
            foreach (array_keys((array)$this->service()->accountCurrencyLabels()) as $reference) {
                $reference = (string)$reference;
                $result[$reference] = $this->walletCurrencyCode($reference);
            }
            return $result;
        });
    }

    /** The VIP membership of one account. */
    public function vipStatus(string $account): array
    {
        return $this->guard(function () use ($account): array {
            return (array)$this->service()->currentVipStatus($account);
        });
    }

    /**
     * Whether one account may still buy a VIP level.
     *
     * A player holding a higher tier cannot buy a lower one until it expires.
     */
    public function canBuyVip(string $account, int $level): bool
    {
        return $this->guard(function () use ($account, $level): bool {
            return (bool)$this->service()->canBuyVipLevel($account, $level);
        });
    }

    /** Display metadata for one VIP level, including tiers that are not for sale. */
    public function vipPresentation(int $level): array
    {
        return $this->guard(function () use ($level): array {
            return (array)$this->service()->vipPresentation($level);
        });
    }

    /**
     * The VIP tiers this store sells, keyed by level.
     *
     * Administration needs the tier list without an account: a gift code or a
     * lottery prize picks a tier before any player exists.
     *
     * @return array<int,string> level => title
     */
    public function vipTiers(): array
    {
        return $this->guard(function (): array {
            $result = [];
            foreach ((array)$this->service()->vipProducts() as $vip) {
                $level = $this->integer($vip['level'] ?? 0);
                if ($level < 1 || $level > 255) {
                    continue;
                }
                $result[$level] = (string)($vip['name'] ?? ('VIP ' . $level));
            }
            return $result;
        });
    }
    /** The price of one VIP tier for one number of days. */
    public function vipDailyPrice(int $level): int
    {
        return $this->guard(function () use ($level): int {
            return $this->integer($this->service()->vipDailyPrice($level));
        });
    }

    /** The discount percent that applies to a VIP duration, 0 when none does. */
    public function vipDiscountPercent(int $days): int
    {
        return $this->guard(function () use ($days): int {
            return $this->integer($this->service()->vipDiscountPercent($days));
        });
    }

    /** The discount percent that applies to a coin multiplier, 0 when none does. */
    public function coinsDiscountPercent(int $multiplier): int
    {
        return $this->guard(function () use ($multiplier): int {
            return $this->integer($this->service()->coinsDiscountPercent($multiplier));
        });
    }

    /** Format a price the way this store displays money. */
    public function formatPrice($price, $currency = null): string
    {
        return $this->guard(function () use ($price, $currency): string {
            return (string)$this->service()->formatPrice($price, $currency);
        });
    }

    /** The player visible title of one coin wallet. */
    public function currencyTitle(string $reference): string
    {
        return $this->guard(function () use ($reference): string {
            return (string)$this->service()->currencyTitle($reference);
        });
    }

    /** The currency a checkout page should show money in. */
    public function shopCurrency(): string
    {
        return $this->guard(function (): string {
            return (string)$this->service()->shopCurrency();
        });
    }

    /** The symbol that precedes a formatted price. */
    public function currencySymbol(): string
    {
        return $this->guard(function (): string {
            return (string)$this->service()->currencySymbol();
        });
    }

    /** One product by code, VIP or coins, or null. */
    public function product(string $code): ?array
    {
        return $this->guard(function () use ($code): ?array {
            $product = $this->service()->findProduct($code);
            if (!is_array($product)) {
                return null;
            }
            if (isset($product['credit_type'])) {
                $product['currency_code'] = $this->walletCurrencyCode((string)$product['credit_type']);
            }
            return $product;
        });
    }

    /** Create a checkout order and return its token. */
    public function createOrder(
        int $userId,
        string $account,
        string $productCode,
        string $gateway,
        int $quantity = 1,
        $vipDays = null
    ): string {
        return $this->guard(function () use ($userId, $account, $productCode, $gateway, $quantity, $vipDays): string {
            return (string)$this->service()->createOrder($userId, $account, $productCode, $gateway, $quantity, $vipDays);
        });
    }

    /** One order of one user, or null when the token belongs to somebody else. */
    public function order(string $token, int $userId): ?array
    {
        return $this->guard(function () use ($token, $userId): ?array {
            $order = $this->service()->getOrderByTokenAndUser($token, $userId);
            return is_array($order) ? $order : null;
        });
    }

    /** Move an order to another payment gateway. False when it is too late. */
    public function switchOrderGateway(string $token, string $gateway, ?int $userId = null): bool
    {
        return $this->guard(function () use ($token, $gateway, $userId): bool {
            return (bool)$this->service()->switchOrderGateway($token, $gateway, $userId);
        });
    }

    /** The recent orders of one user. */
    public function orders(int $userId, int $limit = 15): array
    {
        return $this->guard(function () use ($userId, $limit): array {
            return array_values((array)$this->service()->getUserOrders($userId, max(1, min(50, $limit))));
        });
    }

    /**
     * The most recent orders across every account.
     *
     * Administration needs a listing that is not scoped to one buyer. It is a
     * read, so it belongs on the same door as everything else.
     */
    public function recentOrders(int $limit = 50): array
    {
        return $this->guard(function () use ($limit): array {
            return array_values((array)$this->service()->getAllOrders(max(1, min(250, $limit))));
        });
    }

    /**
     * Complete or replay an order whose payment has been confirmed.
     *
     * The gateway still decides: a token that was already delivered is never
     * delivered twice.
     */
    public function completeOrder(string $token, string $gatewayTransaction, string $gateway): string
    {
        return $this->guard(function () use ($token, $gatewayTransaction, $gateway): string {
            return (string)$this->service()->completeVerifiedOrder($token, $gatewayTransaction, $gateway);
        });
    }
    /** The public URLs a checkout page needs. */
    public function urls(string $orderToken = ''): array
    {
        return $this->guard(function () use ($orderToken): array {
            $store = $this->service();
            return $this->compact([
                'site' => $store->siteBaseUrl(),
                'paypal_webhook' => $store->paypalWebhookUrl(),
                'paypal_return' => $store->paypalReturnUrl(),
                'paypal_cancel' => $store->paypalCancelUrl($orderToken),
                'mercadopago_webhook' => $store->mercadopagoWebhookUrl(),
                'mercadopago_return' => $store->mercadopagoReturnUrl('', $orderToken),
                'tebex_webhook' => $store->tebexWebhookUrl(),
            ]);
        });
    }

}
