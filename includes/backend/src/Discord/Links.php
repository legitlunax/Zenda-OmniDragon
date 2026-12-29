<?php
declare(strict_types=1);
namespace WebEngine\Backend\Discord;

use WebEngine\Backend\Commerce\CommunityPointsTrait;
use WebEngine\Backend\Commerce\CreditCurrencies;

/**
 * Permanent verified identities; the mapping and one-time reward commit together.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class Links
{
    use CommunityPointsTrait;

    private $db;
    private Settings $settings;
    private $clock;
    private string $table;
    private string $points;

    public function __construct($db, Settings $settings, ?callable $clock = null, string $linkTable = 'dbo.ZendaWeb_DISCORD_LINKS', string $pointsTable = 'dbo.ZendaWeb_VOTESHOP_POINTS', ?CreditCurrencies $currencies = null, string $pointsReference = '', string $pointsName = 'Vote Points')
    {
        self::assertValidCommunityTables([$linkTable, $pointsTable], 'Invalid Discord link storage.');
        $this->db = $db;
        $this->settings = $settings;
        $this->clock = $clock ?? static function () {
            return time();
        };
        $this->table = $linkTable;
        $this->points = $pointsTable;
        $this->currencies = $currencies;
        $this->pointsReference = $pointsReference;
        $this->pointsName = $pointsName;
    }

    private static function account(int $id, string $username): void
    {
        self::assertAccountIdentity($id, $username, 'Invalid game account.');
    }

    private static function publicIdentity(array $row): array
    {
        return [
            'discord_username' => $row['discord_username'],
            'display_name' => $row['display_name'],
            'profile_url' => 'https://discord.com/users/' . $row['discord_id'],
            'avatar_url' => $row['avatar_url'] ?? '',
        ];
    }

    public function findForAccount(string $username): ?array
    {
        if (!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D', $username)) {
            return null;
        }
        $row = $this->db->fetchOneOrFail('SELECT discord_id, discord_username, display_name, avatar_url FROM ' . $this->table . ' WHERE username = ?', [$username]);
        return $row === null ? null : self::publicIdentity($row);
    }

    public function state(int $id, string $username): array
    {
        self::account($id, $username);
        $row = $this->db->fetchOneOrFail('SELECT * FROM ' . $this->table . ' WHERE user_id = ? AND username = ?', [$id, $username]);
        return array_merge([
            'enabled' => $this->settings->enabled(),
            'configured' => $this->settings->configured(),
            'linked' => $row !== null,
            'reward_points' => $this->settings->rewardPoints(),
            'currency_name' => $this->currencyName(),
            'awarded_currency_name' => $row['credit_name'] ?? 'Points',
            'discord_username' => '',
            'display_name' => '',
            'profile_url' => '',
            'avatar_url' => '',
            'linked_at' => $row === null ? 0 : (int)$row['linked_at'],
            'awarded_points' => $row === null ? 0 : (int)$row['awarded_points'],
        ], $row === null ? [] : self::publicIdentity($row));
    }

    /** Called exclusively with Client::verifiedProfile() output, never request fields. */
    public function link(int $id, string $username, array $profile): array
    {
        self::account($id, $username);
        if (!$this->settings->enabled() || !$this->settings->configured()) {
            throw new \DomainException('Discord linking is unavailable.');
        }
        $discord = $profile['id'] ?? null;
        if (!is_string($discord) || !preg_match('/\A[1-9][0-9]{16,19}\z/D', $discord) || !Client::validName($profile['username'] ?? null) || !Client::validName($profile['display_name'] ?? null)) {
            throw new \DomainException('Invalid verified Discord identity.');
        }
        $avatar = (string)($profile['avatar_url'] ?? '');
        if ($avatar !== '' && !preg_match('~\Ahttps://cdn\.discordapp\.com/avatars/' . preg_quote($discord, '~') . '/(?:a_)?[a-f0-9]{32}\.png\?size=128\z~D', $avatar)) {
            throw new \DomainException('Invalid Discord avatar.');
        }
        $reward = $this->settings->rewardPoints();
        $awarded = $this->db->transaction(function ($db) use ($id, $username, $discord, $profile, $avatar, $reward): int {
            $this->verifyLockedCommunityAccount($id, $username, 'Invalid game account.');
            $existing = $db->fetchOneOrFail('SELECT * FROM ' . $this->table . ' WITH (UPDLOCK, HOLDLOCK) WHERE user_id = ? OR username = ?', [$id, $username]);
            if ($existing !== null) {
                if ((int)$existing['user_id'] !== $id || strcasecmp($existing['username'], $username) !== 0 || $existing['discord_id'] !== $discord) {
                    throw new \DomainException('This game account already has a permanent Discord link.');
                }
                return 0;
            }
            $other = $db->fetchOneOrFail('SELECT user_id FROM ' . $this->table . ' WITH (UPDLOCK, HOLDLOCK) WHERE discord_id = ?', [$discord]);
            if ($other !== null) {
                throw new \DomainException('This Discord account is already permanently linked to another game account.');
            }
            $points = $this->lockAndEnsurePointsRow($db, $id, $username, $this->points);
            $name = $this->currencyName();
            $this->creditCommunityPoints($db, $id, $username, $this->points, $points, $reward, Settings::MAX_REWARD_POINTS, 'community_discord');
            $columns = 'user_id, username, discord_id, discord_username, display_name, avatar_url, linked_at, awarded_points';
            $parameters = [$id, $username, $discord, $profile['username'], $profile['display_name'], $avatar, (int)($this->clock)(), $reward];
            $placeholders = '?, ?, ?, ?, ?, ?, ?, ?';
            if ($this->currencies !== null) {
                $columns .= ', credit_reference, credit_name';
                $placeholders .= ', ?, ?';
                $parameters[] = $this->pointsReference ?: null;
                $parameters[] = $name;
            }
            $db->executeOrFail('INSERT INTO ' . $this->table . ' (' . $columns . ') VALUES (' . $placeholders . ')', $parameters);
            if ($this->currencies !== null) {
                $this->currencies->assertTransactionActive();
            }
            return $reward;
        });
        return array_merge($this->state($id, $username), ['awarded' => $awarded]);
    }
}
