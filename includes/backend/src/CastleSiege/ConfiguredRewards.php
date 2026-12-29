<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

use WebEngine\Backend\Commerce\ConfiguredRewardGateway;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\VipConfiguration;

/**
 * Existing currencies, offline checks and store VIP policy on the siege ledger's owning connection.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class ConfiguredRewards extends ConfiguredRewardGateway implements RewardGateway
{
    private array $vipSettings;
    private ?array $vip = null;

    public function __construct($db, CreditCurrencies $wallet, array $vip, array $shop)
    {
        parent::__construct($db, $wallet, $shop);
        $this->vipSettings = $vip;
    }

    /** VIP configuration cannot disable native reads or currency-only rewards. */
    private function vipMapping(): array
    {
        if ($this->vip === null) {
            $this->vip = VipConfiguration::resolve($this->shop, $this->vipSettings);
        }
        return $this->vip;
    }

    /** Call independently for members and masters; an empty list means no reward for that role. */
    public function normalize(array $rewards): array
    {
        $result = [];
        $seen = [];
        foreach ($rewards as $reward) {
            if (!is_array($reward)) {
                throw new \DomainException('Invalid Castle Siege reward.');
            }
            if (($reward['type'] ?? null) === 'currency') {
                $reference = $reward['reference'] ?? null;
                if (!is_string($reference)) {
                    throw new \DomainException('Select a configured currency.');
                }
                $definition = $this->wallet->inspect($reference);
                $destination = $this->destination($reference);
                $key = $definition['reference'];
                $result[] = [
                    'type' => 'currency',
                    'reference' => $key,
                    'title' => (string)$definition['title'],
                    'amount' => self::integer($reward['amount'] ?? null, 'Currency amount', 1, min(2000000000, $definition['maximum'])),
                    'owner_type' => $definition['owner_type'],
                    'destination' => $destination,
                ];
            } elseif (($reward['type'] ?? null) === 'vip') {
                $level = self::integer($reward['level'] ?? null, 'VIP level', 1, 255);
                $choices = $this->vipChoices();
                if (!isset($choices[$level])) {
                    throw new \DomainException('Select a configured VIP tier.');
                }
                $key = 'vip';
                $result[] = [
                    'type' => 'vip',
                    'level' => $level,
                    'days' => self::integer($reward['days'] ?? null, 'VIP days', 1, 3650),
                    'title' => $choices[$level],
                    'mapping' => $this->vipMapping(),
                ];
            } else {
                throw new \DomainException('Select a configured currency or VIP reward.');
            }
            if (isset($seen[$key])) {
                throw new \DomainException('Use each currency and VIP only once per role.');
            }
            $seen[$key] = true;
        }
        return $result;
    }

    public function player(string $account, bool $lock = false): array
    {
        return $this->basePlayer($account, $lock);
    }

    private static function expectedExpiry(?array $before, int $level, int $days, int $at, float $oldPrice, float $newPrice): int
    {
        $expiry = $before && !empty($before['expires']) ? strtotime((string)$before['expires']) : false;
        $current = (int)($before['level'] ?? 0);
        $extra = 0;
        if ($current > 0 && $level > $current && $expiry !== false && $expiry > $at && $oldPrice > 0 && $newPrice > 0) {
            $extra = (int)floor((($expiry - $at) / 86400) * ($oldPrice / $newPrice));
        }
        $base = $current === $level && $expiry !== false && $expiry > $at ? $expiry : $at;
        return $base + ($days + $extra) * 86400;
    }

    private function deliverVip(string $account, array $reward): void
    {
        if (!is_array($reward['mapping'] ?? null)) {
            throw new \RuntimeException('The reward VIP mapping snapshot is unavailable.');
        }
        $mapping = VipConfiguration::resolve([], $reward['mapping']);
        if ($mapping !== $this->vipMapping()) {
            throw new \DomainException('The reward VIP mapping has changed. Contact the administrator.');
        }
        $level = self::integer($reward['level'] ?? null, 'VIP level', 1, 255);
        $days = self::integer($reward['days'] ?? null, 'VIP days', 1, 3650);
        $identity = $this->wallet->lockAccount($account);
        $before = $this->vipRow($identity, $this->vip, true);
        if ($before && (int)$before['level'] > $level && !empty($before['expires']) && strtotime((string)$before['expires']) > time()) {
            throw new \DomainException('This reward cannot downgrade your active VIP. Claim after it expires or contact the administrator.');
        }
        $store = new \VIPShop($this->db, array_replace($this->shop, $mapping));
        $oldPrice = $store->vipDailyPrice((int)($before['level'] ?? 0));
        $newPrice = $store->vipDailyPrice($level);
        $started = time();
        $store->deliverVip($account, $level, $days);
        $finished = time();
        $startExpected = self::expectedExpiry($before, $level, $days, $started, $oldPrice, $newPrice);
        $endExpected = self::expectedExpiry($before, $level, $days, $finished, $oldPrice, $newPrice);
        $minimum = min($startExpected, $endExpected);
        $maximum = max($startExpected, $endExpected) + max(0, $finished - $started);
        $owner = $this->vip['vip_user_id'] === 'userid' ? $identity['user_id'] : $identity['username'];
        // Compare through the real destination type, including smalldatetime's minute rounding.
        $rows = $this->db->fetchAllOrFail(
            'SELECT TOP 2 ' . VipConfiguration::identifier($this->vip['vip_level_col']) . ' AS level FROM ' .
            $this->wallet->qualifiedTable($this->vip['vip_database'], $this->vip['vip_table']) . ' WHERE ' .
            VipConfiguration::identifier($this->vip['vip_id_col']) . '=? AND ' . VipConfiguration::identifier($this->vip['vip_expire_col']) .
            ' BETWEEN CAST(? AS varchar(19)) AND CAST(? AS varchar(19))',
            [$owner, date('Y-m-d H:i:s', $minimum), date('Y-m-d H:i:s', $maximum)]
        );
        if (count($rows) !== 1 || (int)$rows[0]['level'] !== $level) {
            throw new \RuntimeException('VIP reward was not persisted.');
        }
    }

    public function deliver(string $account, array $rewards, ?string $character): void
    {
        if (!$this->db->db->inTransaction()) {
            throw new \LogicException('Castle Siege rewards require the siege claim transaction.');
        }
        if (!$rewards) {
            throw new \RuntimeException('The saved Castle Siege reward is unavailable.');
        }
        $this->verifyOfflineDeliveryTarget($account, $character);
        foreach ($rewards as $reward) {
            if (!is_array($reward)) {
                throw new \RuntimeException('The saved Castle Siege reward is invalid.');
            }
            if (($reward['type'] ?? null) === 'currency') {
                $this->deliverCurrencyReward($account, $reward, 'castle_siege', $character);
            } elseif (($reward['type'] ?? null) === 'vip') {
                $this->deliverVip($account, $reward);
            } else {
                throw new \RuntimeException('The saved Castle Siege reward type is unavailable.');
            }
        }
        $this->wallet->assertTransactionActive();
    }
}
