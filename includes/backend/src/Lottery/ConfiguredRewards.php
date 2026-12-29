<?php
declare(strict_types=1);
namespace WebEngine\Backend\Lottery;

use WebEngine\Backend\Character\ServiceRepository;
use WebEngine\Backend\Commerce\ConfiguredRewardGateway;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\VipConfiguration;

/**
 * Adapter to established account, wallet, offline and store VIP behavior. No second wallet.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class ConfiguredRewards extends ConfiguredRewardGateway implements RewardGateway
{
    private array $vip;

    public function __construct($db, CreditCurrencies $wallet, array $vip, array $shop)
    {
        parent::__construct($db, $wallet, $shop);
        $this->vip = VipConfiguration::resolve([], $vip);
    }

    public function choices(): array
    {
        $choices = parent::choices();
        try {
            $reference = $this->wallet->legacyReference('wcoinp', $this->shop);
            if (isset($choices[$reference]) && strcasecmp($choices[$reference], 'WCoinP') !== 0) {
                $choices[$reference] .= ' (WCoinP)';
            }
        } catch (\DomainException $ignored) {
            /* Custom currencies still use their own configured titles. */
        }
        return $choices;
    }

    public function normalize(array $rewards): array
    {
        if (!$rewards || count($rewards) > 10) {
            throw new \DomainException('Each prize needs one to ten rewards.');
        }
        $result = [];
        $seen = [];
        foreach ($rewards as $reward) {
            if (!is_array($reward)) {
                throw new \DomainException('Invalid reward.');
            }
            if (($reward['type'] ?? null) === 'currency') {
                $reference = $reward['reference'] ?? '';
                if (!is_string($reference)) {
                    throw new \DomainException('Select a configured currency.');
                }
                $definition = $this->wallet->inspect($reference);
                $key = $reference;
                $result[] = [
                    'type' => 'currency',
                    'reference' => $definition['reference'],
                    'title' => (string)($this->choices()[$definition['reference']] ?? $definition['title']),
                    'amount' => Rules::integer($reward['amount'] ?? null, 'Currency amount', 1, min(2000000000, $definition['maximum'])),
                    'owner_type' => $definition['owner_type'],
                    'destination' => $this->destination($reference),
                ];
            } elseif (($reward['type'] ?? null) === 'vip') {
                $level = Rules::integer($reward['level'] ?? null, 'VIP level', 1, 255);
                $choices = $this->vipChoices();
                if (!isset($choices[$level])) {
                    throw new \DomainException('Select a configured VIP reward tier.');
                }
                $key = 'vip';
                $result[] = [
                    'type' => 'vip',
                    'level' => $level,
                    'days' => Rules::integer($reward['days'] ?? null, 'VIP days', 1, 3650),
                    'title' => $choices[$level],
                    'mapping' => $this->vip,
                ];
            } else {
                throw new \DomainException('Select a currency or VIP reward.');
            }
            if (isset($seen[$key])) {
                throw new \DomainException('Use each currency and VIP only once per prize.');
            }
            $seen[$key] = true;
        }
        return $result;
    }

    public function player(string $account, bool $lock = false): array
    {
        $player = $this->basePlayer($account, $lock);
        $vip = $this->vipRow($player, $this->vip, $lock);
        $expires = $vip && !empty($vip['expires']) ? strtotime((string)$vip['expires']) : false;
        $player['vip_level'] = $expires !== false && $expires > time() ? (int)$vip['level'] : 0;

        $chrTable = $this->characters->table(ServiceRepository::mapping('_TBL_CHR_', 'Character')) . ($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '');
        $accCol = ServiceRepository::mappedId('_CLMN_CHR_ACCID_', 'AccountID');
        $fields = [];
        foreach ([
            'name' => ['_CLMN_CHR_NAME_', 'Name'],
            'level' => ['_CLMN_CHR_LVL_', 'cLevel'],
            'resets' => ['_CLMN_CHR_RSTS_', 'ResetCount'],
            'grand_resets' => ['_CLMN_CHR_GRSTS_', 'MasterResetCount'],
            'blocked' => ['_CLMN_CHR_BLOCK_', 'CtlCode'],
        ] as $alias => $mapping) {
            $fields[] = ServiceRepository::mappedId($mapping[0], $mapping[1]) . ' AS ' . ServiceRepository::id($alias);
        }
        try {
            $player['characters'] = $this->db->fetchAllOrFail('SELECT ' . implode(',', $fields) . ' FROM ' . $chrTable . ' WHERE ' . $accCol . '=?', [$account]);
        } catch (\Throwable $e) {
            try {
                $fallbackFields = [
                    ServiceRepository::mappedId('_CLMN_CHR_NAME_', 'Name') . ' AS [name]',
                    ServiceRepository::mappedId('_CLMN_CHR_LVL_', 'cLevel') . ' AS [level]',
                    ServiceRepository::mappedId('_CLMN_CHR_RSTS_', 'ResetCount') . ' AS [resets]',
                    '0 AS [grand_resets]',
                    ServiceRepository::mappedId('_CLMN_CHR_BLOCK_', 'CtlCode') . ' AS [blocked]',
                ];
                $player['characters'] = $this->db->fetchAllOrFail('SELECT ' . implode(',', $fallbackFields) . ' FROM ' . $chrTable . ' WHERE ' . $accCol . '=?', [$account]);
            } catch (\Throwable $e2) {
                $fallbackFields = [
                    ServiceRepository::mappedId('_CLMN_CHR_NAME_', 'Name') . ' AS [name]',
                    ServiceRepository::mappedId('_CLMN_CHR_LVL_', 'cLevel') . ' AS [level]',
                    '0 AS [resets]',
                    '0 AS [grand_resets]',
                    ServiceRepository::mappedId('_CLMN_CHR_BLOCK_', 'CtlCode') . ' AS [blocked]',
                ];
                $player['characters'] = $this->db->fetchAllOrFail('SELECT ' . implode(',', $fallbackFields) . ' FROM ' . $chrTable . ' WHERE ' . $accCol . '=?', [$account]);
            }
        }
        return $player;
    }

    public function deliver(string $account, array $rewards, ?string $character): void
    {
        if (!$this->db->db->inTransaction()) {
            throw new \LogicException('Lottery rewards require the lottery transaction.');
        }
        $this->verifyOfflineDeliveryTarget($account, $character);
        foreach ($rewards as $reward) {
            if ($reward['type'] === 'currency') {
                $this->deliverCurrencyReward($account, $reward, 'lottery', $character);
            } elseif ($reward['type'] === 'vip') {
                $mapping = VipConfiguration::resolve([], $reward['mapping'] ?? []);
                if ($mapping !== $this->vip) {
                    throw new \DomainException('The reward VIP mapping has changed. Contact the administrator.');
                }
                $identity = $this->wallet->lockAccount($account);
                $before = $this->vipRow($identity, $mapping, true);
                if ($before && (int)$before['level'] > (int)$reward['level'] && !empty($before['expires']) && strtotime((string)$before['expires']) > time()) {
                    throw new \DomainException('This prize cannot downgrade your active VIP. Claim after it expires or contact the administrator.');
                }
                // The store keeps renewals, upgrade price conversion and downgrade protection consistent.
                $store = new \VIPShop($this->db, array_replace($this->shop, $mapping));
                $started = time();
                $store->deliverVip($account, (int)$reward['level'], (int)$reward['days']);
                $after = $this->vipRow($identity, $mapping, true);
                if (!$after || (int)$after['level'] !== (int)$reward['level'] || strtotime((string)$after['expires']) < $started + (int)$reward['days'] * 86400 - 2) {
                    throw new \RuntimeException('VIP reward was not persisted.');
                }
            } else {
                throw new \RuntimeException('The saved reward type is unavailable.');
            }
        }
        $this->wallet->assertTransactionActive();
    }
}
