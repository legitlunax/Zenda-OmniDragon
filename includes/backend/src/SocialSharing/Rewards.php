<?php
declare(strict_types=1);
namespace WebEngine\Backend\SocialSharing;

use WebEngine\Backend\Commerce\CommunityPointsTrait;
use WebEngine\Backend\Commerce\CreditCurrencies;

/**
 * A goodwill claim. The balance, history and 24-hour cooldown commit together.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class Rewards
{
    use CommunityPointsTrait;

    public const COOLDOWN_SECONDS = 86400;
    private $db;
    private Campaigns $campaigns;
    private bool $shopEnabled;
    private $clock;
    private string $historyTable;
    private string $pointsTable;

    public function __construct($db, Campaigns $campaigns, bool $shopEnabled = true, ?callable $clock = null, string $historyTable = 'dbo.ZendaWeb_SOCIAL_SHARES', string $pointsTable = 'dbo.ZendaWeb_VOTESHOP_POINTS', ?CreditCurrencies $currencies = null, string $pointsReference = '', string $pointsName = 'Vote Points')
    {
        // Table overrides are trusted constructor dependencies for isolated SQL tests.
        self::assertValidCommunityTables([$historyTable, $pointsTable], 'Invalid social sharing table.');
        $this->db = $db;
        $this->campaigns = $campaigns;
        $this->shopEnabled = $shopEnabled;
        $this->clock = $clock ?? static function () {
            return time();
        };
        $this->historyTable = $historyTable;
        $this->pointsTable = $pointsTable;
        $this->currencies = $currencies;
        $this->pointsReference = $pointsReference;
        $this->pointsName = $pointsName;
    }

    private function account(int $id, string $username): void
    {
        self::assertAccountIdentity($id, $username, 'Invalid account.');
    }

    public function state(int $id, string $username, string $language = 'en'): array
    {
        $this->account($id, $username);
        $now = (int)($this->clock)();
        if (!$this->shopEnabled || !$this->campaigns->enabled()) {
            return ['enabled' => false, 'posts' => [], 'history' => []];
        }
        $rows = $this->db->fetchAllOrFail('SELECT platform, MAX(claimed_at) AS last_at FROM ' . $this->historyTable . ' WHERE user_id = ? GROUP BY platform', [$id]);
        $last = [];
        foreach ($rows as $row) {
            $last[$row['platform']] = (int)$row['last_at'];
        }
        $posts = $this->campaigns->posts($language);
        $reward = $this->campaigns->rewardPoints();
        foreach ($posts as &$post) {
            $next = isset($last[$post['platform']]) ? $last[$post['platform']] + self::COOLDOWN_SECONDS : 0;
            $post['next_at'] = $next;
            $post['cooldown_left'] = max(0, $next - $now);
            $post['points'] = $reward;
        }
        unset($post);
        $history = $this->db->fetchAllOrFail('SELECT TOP 12 campaign_id, platform, points, claimed_at' . ($this->currencies !== null ? ', credit_reference, credit_name' : '') . ' FROM ' . $this->historyTable . ' WHERE user_id = ? ORDER BY id DESC', [$id]);
        return [
            'enabled' => true,
            'posts' => $posts,
            'history' => $history,
            'server_now' => $now,
            'cooldown_seconds' => self::COOLDOWN_SECONDS,
            'points' => $reward,
            'currency_name' => $this->currencyName(),
        ];
    }

    public function claim(int $id, string $username, string $campaign, string $platform, bool $confirmed): array
    {
        $this->account($id, $username);
        if (!$this->shopEnabled || !$this->campaigns->enabled()) {
            throw new \DomainException('Social sharing rewards are currently disabled.');
        }
        if (!$confirmed) {
            throw new \DomainException('Confirm that you shared the prepared post before claiming.');
        }
        if (!$this->campaigns->find($campaign, $platform)) {
            throw new \DomainException('This prepared post is unavailable.');
        }
        $reward = $this->campaigns->rewardPoints();
        return $this->db->transaction(function ($db) use ($id, $username, $campaign, $platform, $reward): array {
            $this->verifyLockedCommunityAccount($id, $username, 'Invalid account.');
            // The balance primary key also locks the missing-row range on first use.
            $points = $this->lockAndEnsurePointsRow($db, $id, $username, $this->pointsTable);
            $now = (int)($this->clock)();
            $last = $db->fetchOneOrFail('SELECT TOP 1 claimed_at FROM ' . $this->historyTable . ' WHERE user_id = ? AND platform = ? ORDER BY claimed_at DESC, id DESC', [$id, $platform]);
            if ($last !== null && $now < (int)$last['claimed_at'] + self::COOLDOWN_SECONDS) {
                throw new Cooldown((int)$last['claimed_at'] + self::COOLDOWN_SECONDS - $now);
            }
            $name = $this->currencyName();
            $next = $this->creditCommunityPoints($db, $id, $username, $this->pointsTable, $points, $reward, Campaigns::MAX_REWARD_POINTS, 'community_sharing');
            $columns = 'user_id, username, campaign_id, platform, points, claimed_at';
            $parameters = [$id, $username, $campaign, $platform, $reward, $now];
            $placeholders = '?, ?, ?, ?, ?, ?';
            if ($this->currencies !== null) {
                $columns .= ', credit_reference, credit_name';
                $placeholders .= ', ?, ?';
                $parameters[] = $this->pointsReference ?: null;
                $parameters[] = $name;
            }
            $db->executeOrFail('INSERT INTO ' . $this->historyTable . ' (' . $columns . ') VALUES (' . $placeholders . ')', $parameters);
            if ($this->currencies !== null) {
                $this->currencies->assertTransactionActive();
            }
            return [
                'awarded' => $reward,
                'balance' => $next,
                'platform' => $platform,
                'next_at' => $now + self::COOLDOWN_SECONDS,
                'currency_name' => $name,
            ];
        });
    }
}
