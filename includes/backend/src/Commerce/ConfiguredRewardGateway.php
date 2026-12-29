<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Character\ServiceRepository;

/**
 * Shared base gateway for configured currency and VIP rewards across game events
 * (Castle Siege, Lottery) with strict offline checks and schema-mapped persistence.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
abstract class ConfiguredRewardGateway implements RewardGatewayInterface
{
    protected $db;
    protected CreditCurrencies $wallet;
    protected ServiceRepository $characters;
    protected array $shop;

    public function __construct($db, CreditCurrencies $wallet, array $shop)
    {
        $this->db = $db;
        $this->wallet = $wallet;
        $this->shop = $shop;
        $this->characters = new ServiceRepository($db, $wallet);
    }

    protected static function integer($value, string $label, int $min, int $max): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string)$value) || (float)$value < $min || (float)$value > $max) {
            throw new \DomainException($label . ' must be between ' . $min . ' and ' . $max . '.');
        }
        return (int)$value;
    }

    public function choices(): array
    {
        return $this->wallet->choices(false);
    }

    public function vipChoices(): array
    {
        $result = [];
        foreach ($this->shop['vips'] ?? [] as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $level = (int)($tier['level'] ?? 0);
            if ($level >= 1 && $level <= 255) {
                $result[$level] = (string)($tier['name'] ?? ('VIP ' . $level));
            }
        }
        return $result;
    }

    protected function destination(string $reference): array
    {
        $config = $this->wallet->resolve($reference);
        $destination = [];
        foreach (['config_database', 'config_table', 'config_credits_col', 'config_user_col', 'config_user_col_id'] as $field) {
            $destination[$field] = $config[$field];
        }
        return $destination;
    }

    public function characters(string $account): array
    {
        return $this->characters->characters($account);
    }

    protected function basePlayer(string $account, bool $lock = false): array
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,10}$/D', $account)) {
            throw new \DomainException('Invalid account.');
        }
        if ($lock) {
            $this->wallet->lockAccount($account);
        }
        $userCol = ServiceRepository::mappedId('_CLMN_USERNM_', 'memb___id');
        $guidCol = ServiceRepository::mappedId('_CLMN_MEMBID_', 'memb_guid');
        $blocCol = ServiceRepository::mappedId('_CLMN_BLOCCODE_', 'bloc_code');
        $miTable = $this->characters->table(ServiceRepository::mapping('_TBL_MI_', 'MEMB_INFO'), true);

        try {
            $rows = $this->db->fetchAllOrFail(
                'SELECT TOP 2 ' . $guidCol . ' AS user_id,' . $userCol . ' AS username,' . $blocCol . ' AS blocked FROM ' . $miTable . ($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '') . ' WHERE ' . $userCol . '=?',
                [$account]
            );
        } catch (\Throwable $e) {
            $rows = $this->db->fetchAllOrFail(
                'SELECT TOP 2 1 AS user_id,' . $userCol . ' AS username,' . $blocCol . ' AS blocked FROM ' . $miTable . ($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '') . ' WHERE ' . $userCol . '=?',
                [$account]
            );
        }
        if (count($rows) !== 1) {
            throw new \DomainException('Account ownership is ambiguous.');
        }
        $player = $rows[0];
        $player['user_id'] = self::integer($player['user_id'], 'Account ID', 1, 2147483647);
        $player['blocked'] = !in_array($player['blocked'], [0, '0'], true);
        return $player;
    }

    protected function vipRow(array $identity, array $mapping, bool $lock = false): ?array
    {
        $owner = $mapping['vip_user_id'] === 'userid'
            ? (empty($identity['user_id']) ? $identity['username'] : $identity['user_id'])
            : $identity['username'];
        try {
            $rows = $this->db->fetchAllOrFail(
                'SELECT TOP 2 ' . VipConfiguration::identifier($mapping['vip_level_col']) . ' AS level,' .
                VipConfiguration::identifier($mapping['vip_expire_col']) . ' AS expires FROM ' .
                $this->wallet->qualifiedTable($mapping['vip_database'], $mapping['vip_table']) . ($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '') .
                ' WHERE ' . VipConfiguration::identifier($mapping['vip_id_col']) . '=?',
                [$owner]
            );
        } catch (\Throwable $e) {
            // Delivery must distinguish an absent row from an unreadable tier.
            // Otherwise a failed locked read can bypass downgrade protection.
            if ($lock) {
                throw $e;
            }
            return null;
        }
        if (count($rows) > 1) {
            throw new \DomainException('VIP ownership is ambiguous.');
        }
        return $rows[0] ?? null;
    }

    protected function verifyOfflineDeliveryTarget(string $account, ?string $character): void
    {
        $this->characters->offline($account);
        if ($character !== null) {
            $row = $this->characters->character($character, $account);
            $control = ServiceRepository::mapping('_CLMN_CHR_BLOCK_', 'CtlCode');
            if (!empty($row[$control])) {
                throw new \DomainException('Select an available character that is not blocked or listed for sale.');
            }
        }
    }

    protected function deliverCurrencyReward(string $account, array $reward, string $source, ?string $character): void
    {
        if (!is_array($reward['destination'] ?? null)) {
            throw new \RuntimeException('The reward currency snapshot is unavailable.');
        }
        $this->wallet->assertSavedDestination($reward['reference'] ?? null, $reward['destination']);
        $this->wallet->adjust(
            $reward['reference'],
            $account,
            self::integer($reward['amount'] ?? null, 'Currency amount', 1, 2000000000),
            $source,
            $character
        );
    }
}

