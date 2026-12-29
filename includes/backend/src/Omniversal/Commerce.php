<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\ShopOptions;
use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Commerce\VipPerks;

/**
 * Names the shared economy's operations.
 *
 * The currency service owns the definitions, the balances, the reference
 * protection and the locking contract; the shop options own the price
 * ladder; the VIP configuration owns the entitlement mapping. The gateway
 * repeats none of them and never answers for a missing economy.
 */
final class Commerce implements CommerceInterface
{
    private ?CreditCurrencies $wallet;
    private $usageFactory;

    public function __construct(?CreditCurrencies $wallet = null, ?callable $usageFactory = null)
    {
        $this->wallet = $wallet;
        $this->usageFactory = $usageFactory;
    }

    /** Wallet operations refuse without a wallet; private usage may have its own reader. */
    private function economy(): CreditCurrencies
    {
        if ($this->wallet === null) throw new \LogicException('Commerce mechanism is unavailable.');
        return $this->wallet;
    }

    public function catalog(bool $accountOnly = true): array
    {
        return $this->economy()->catalog($accountOnly);
    }

    public function choices(bool $accountOnly = true): array
    {
        return $this->economy()->choices($accountOnly);
    }

    public function balance($reference, string $username, ?string $character = null): int
    {
        return $this->economy()->balance($reference, $username, $character);
    }

    public function balanceForOwner($reference, $owner): int
    {
        return $this->economy()->balanceForOwner($reference, $owner);
    }

    public function balanceSnapshot($reference, string $username, ?string $character = null, bool $lock = false): array
    {
        return $this->economy()->balanceSnapshot($reference, $username, $character, $lock);
    }

    public function currency($reference): array
    {
        return $this->economy()->inspect($reference);
    }

    public function usage($reference): array
    {
        if ($this->usageFactory !== null) {
            // A fresh reader avoids retaining definitions across administrative changes.
            $reader = ($this->usageFactory)();
            if (!$reader instanceof CreditCurrencies) throw new \LogicException('Currency usage reader has an invalid contract.');
            return $reader->usage($reference);
        }
        return $this->economy()->usage($reference);
    }

    public function entitlements(array $product): array
    {
        $this->economy();
        return VipPerks::presentation($product);
    }

    public function vipMapping(array $shop, array $vip): array
    {
        $this->economy();
        return VipConfiguration::resolve($shop, $vip);
    }

    public function vipDurations(array $configuration): array
    {
        $this->economy();
        return ShopOptions::vipDurations($configuration);
    }

    public function coinLimit(array $configuration): int
    {
        $this->economy();
        return ShopOptions::coinMaxMultiplier($configuration);
    }
}
