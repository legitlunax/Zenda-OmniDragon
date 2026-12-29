<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

/**
 * Shared validation and transactional points crediting for community engagement
 * modules (Discord account linking, Social Sharing rewards).
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
trait CommunityPointsTrait
{
    private ?CreditCurrencies $currencies;
    private string $pointsReference;
    private string $pointsName;

    protected static function assertValidCommunityTables(array $tables, string $errorMessage): void
    {
        foreach ($tables as $table) {
            if (!preg_match('/\A(?:dbo\.[A-Za-z0-9_]+|#[A-Za-z0-9_]+)\z/D', (string)$table)) {
                throw new \InvalidArgumentException($errorMessage);
            }
        }
    }

    protected static function assertAccountIdentity(int $id, string $username, string $errorMessage = 'Invalid account.'): void
    {
        if ($id < 1 || $id > 2147483647 || !preg_match('/\A[A-Za-z0-9_]{1,10}\z/D', $username)) {
            throw new \DomainException($errorMessage);
        }
    }

    protected function currencyName(): string
    {
        if ($this->pointsReference === '') {
            return $this->pointsName;
        }
        if ($this->currencies === null) {
            throw new \LogicException('Community currency service is unavailable.');
        }
        $config = $this->currencies->resolve($this->pointsReference);
        if (($config['config_user_col_id'] ?? '') === 'character') {
            throw new \DomainException('Community rewards require an account currency.');
        }
        return (string)$config['config_title'];
    }

    protected function verifyLockedCommunityAccount(int $id, string $username, string $errorMessage): void
    {
        if ($this->currencies !== null) {
            $account = $this->currencies->lockAccount($username);
            if ((int)$account['user_id'] !== $id) {
                throw new \DomainException($errorMessage);
            }
        }
    }

    protected function lockAndEnsurePointsRow($db, int $id, string $username, string $pointsTable): int
    {
        $balance = $db->fetchOneOrFail('SELECT points FROM ' . $pointsTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ?', [$id]);
        if ($balance === null) {
            $db->executeOrFail('INSERT INTO ' . $pointsTable . ' (user_id, username, points) VALUES (?, ?, 0)', [$id, $username]);
            return 0;
        }
        return (int)$balance['points'];
    }

    protected function creditCommunityPoints($db, int $id, string $username, string $pointsTable, int $points, int $reward, int $maxRewardPoints, string $source): int
    {
        if ($this->pointsReference !== '') {
            if ($reward > 0 || $source === 'community_sharing') {
                return (int)$this->currencies->adjust($this->pointsReference, $username, $reward, $source);
            }
            return $points;
        }
        if ($points < 0 || $points > $maxRewardPoints - $reward) {
            throw new \DomainException('The vote balance cannot receive this reward.');
        }
        $db->executeOrFail('UPDATE ' . $pointsTable . ' SET points = points + ?, updated_at = GETDATE() WHERE user_id = ?', [$reward, $id]);
        return $points + $reward;
    }
}

