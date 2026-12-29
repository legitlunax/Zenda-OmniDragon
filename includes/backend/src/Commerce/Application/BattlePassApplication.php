<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Application;

use WebEngine\Backend\Commerce\Config\BattlePassSettings;
use WebEngine\Backend\Commerce\Contracts\BattlePassApplicationInterface;
use WebEngine\Backend\Commerce\Domain\BattlePass\BattlePassService;

/**
 * Shared application coordinator for the OmniDragon BattlePass module.
 *
 * Normalizes public and administrative submissions, generates idempotency keys,
 * and delegates domain execution to BattlePassService.
 */
final class BattlePassApplication implements BattlePassApplicationInterface
{
    private BattlePassService $service;

    public function __construct(?BattlePassService $service = null, ?string $root = null)
    {
        if ($service === null && function_exists('omniversalSdk')) {
            try {
                $service = omniversalSdk()->itemCommerce()->battlepass();
            } catch (\Throwable $e) {
                $service = null;
            }
        }
        $this->service = $service ?? new BattlePassService(
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            'dbo',
            null
        );
    }

    public function service(): BattlePassService
    {
        return $this->service;
    }

    public function hydratedConfiguration(): array
    {
        return $this->service->hydratedConfig();
    }

    public function playerState(string $account): array
    {
        $account = self::cleanAccount($account);
        return $this->service->playerState($account);
    }

    public function unlockElite(string $account, array $input, string $actorIp = '127.0.0.1'): array
    {
        $account = self::cleanAccount($account);
        $input['idempotency_key'] = self::cleanIdempotencyKey($input['idempotency_key'] ?? null, 'bp_unlock_' . $account);
        return $this->service->unlockElite($account, $input, $actorIp);
    }

    public function sacrifice(string $account, array $input, string $actorIp = '127.0.0.1'): array
    {
        $account = self::cleanAccount($account);
        $character = trim((string)($input['character'] ?? ''));
        if ($character === '' || strlen($character) > 32) {
            throw new \DomainException('Select one of your characters.');
        }

        $sourceType = strtolower(trim((string)($input['source_type'] ?? $input['type'] ?? '')));
        if (!in_array($sourceType, BattlePassSettings::SACRIFICE_KEYS, true)) {
            throw new \DomainException('Select a valid sacrifice source (exp, resets, or grand_resets).');
        }

        $units = isset($input['units']) ? (int)$input['units'] : 0;
        if ($units < 1 || $units > 100000) {
            throw new \DomainException('Enter a valid sacrifice unit amount.');
        }

        $input['character'] = $character;
        $input['source_type'] = $sourceType;
        $input['units'] = $units;
        $input['idempotency_key'] = self::cleanIdempotencyKey(
            $input['idempotency_key'] ?? null,
            'bp_sac_' . $account . '_' . $character . '_' . $sourceType . '_' . $units . '_' . microtime(true)
        );

        return $this->service->sacrifice(
            $account,
            $input,
            $actorIp
        );
    }

    public function claimReward(string $account, array $input, string $actorIp = '127.0.0.1'): array
    {
        $account = self::cleanAccount($account);
        $claimAll = !empty($input['claim_all']);
        $tier = isset($input['tier']) ? (int)$input['tier'] : 0;
        $track = strtolower(trim((string)($input['track'] ?? 'free')));
        if (!$claimAll && ($tier < 1 || $tier > 100)) {
            throw new \DomainException('Select a valid BattlePass tier to claim.');
        }
        if (!$claimAll && !in_array($track, ['free', 'elite'], true)) {
            throw new \DomainException('Select a valid BattlePass reward track (free or elite).');
        }

        $vaultId = null;
        if (isset($input['vault_id']) && $input['vault_id'] !== '' && $input['vault_id'] !== null && $input['vault_id'] !== 'auto') {
            $vaultId = max(0, min(1000, (int)$input['vault_id']));
        }

        $input['claim_all'] = $claimAll;
        $input['tier'] = $tier;
        $input['track'] = $track;
        $input['vault_id'] = $vaultId;
        $input['idempotency_key'] = self::cleanIdempotencyKey(
            $input['idempotency_key'] ?? null,
            'bp_claim_' . $account . '_' . ($claimAll ? 'all' : ($tier . '_' . $track))
        );

        return $this->service->claimReward(
            $account,
            $input,
            $actorIp
        );
    }

    public function previewRewardTooltip(array $input): array
    {
        return $this->service->hydrateReward($input);
    }

    /**
     * Saves updated BattlePass configuration and returns the normalized configuration.
     *
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    public function saveSettings(array $settings): array
    {
        return BattlePassSettings::save($settings);
    }

    /**
     * Admin action to adjust a player's BattlePass XP or Elite status.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function adminAdjustAccount(string $account, array $input, string $adminActor = 'admin', string $actorIp = '127.0.0.1'): array
    {
        $account = self::cleanAccount($account);
        $xpDelta = (int)($input['xp_delta'] ?? 0);
        $setElite = null;
        if (array_key_exists('set_elite', $input) && $input['set_elite'] !== '' && $input['set_elite'] !== null) {
            $setElite = (bool)$input['set_elite'];
        }
        return $this->service->adminAdjustAccount($account, $xpDelta, $setElite, $adminActor, $actorIp);
    }

    /**
     * Returns recent BattlePass transaction logs.
     *
     * @return array<int,array<string,mixed>>
     */
    public function adminRecentLogs(int $limit = 50, ?string $accountFilter = null): array
    {
        return $this->service->adminRecentLogs($limit, $accountFilter);
    }

    private static function cleanAccount(string $account): string
    {
        $account = trim($account);
        if ($account === '' || strlen($account) > 32) {
            throw new \DomainException('A valid account username is required.');
        }
        return $account;
    }

    /**
     * @param mixed $raw
     */
    private static function cleanIdempotencyKey($raw, string $fallbackSeed): string
    {
        if (is_string($raw)) {
            $trimmed = preg_replace('/[^A-Za-z0-9_\-:.]/', '', trim($raw));
            if (is_string($trimmed) && strlen($trimmed) >= 6 && strlen($trimmed) <= 96) {
                return $trimmed;
            }
        }
        return substr('bp_' . hash('sha256', $fallbackSeed . '_' . random_bytes(8)), 0, 48);
    }
}
