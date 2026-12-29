<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\OverviewSummary;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Omniversal\MappedOverviewReads;
use WebEngine\Backend\Omniversal\OmniversalSdk;

/**
 * Overview count surface: aggregate IDs, state/value contract, qualified
 * statements, per-connection isolation and failure containment.
 * Exercised through the mapped SDK gateway that now owns the behaviour.
 */
return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-overview-counts-' . bin2hex(random_bytes(6));
    mkdir($root, 0700, true);
    try {
        $config = new Repository($root);
        $config->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'Game',
            'SQL_DB_2_NAME' => 'Accounts', 'SQL_USE_2_DB' => true, 'SQL_USE_3_DB' => true, 'SQL_DB_3_NAME' => 'Site',
            'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);
        $config->save('vip', ['vip_database' => 'MuOnline', 'vip_table' => 'VIP', 'vip_id_col' => 'VipOwner',
            'vip_level_col' => 'Level', 'vip_expire_col' => 'Expire', 'vip_user_id' => 'username']);

        $connection = static function() {
            return new class extends dB {
                public array $queries = [];
                public array $counts = [];
                public $value = '23';
                public bool $fail = false;
                public bool $vip = true;
                public function __construct() {}
                public function query($sql, $array = '') {
                    $this->queries[] = $sql;
                    if ($this->fail) throw new \RuntimeException('secret-driver-connection-message');
                    if (!$this->vip && strpos($sql, '[Vip') !== false) return false;
                    return new class($this) {
                        private $db;
                        public function __construct($db) { $this->db = $db; }
                        public function closeCursor() { }
                    };
                }
                public function query_fetch_single($sql, $array = '') {
                    $this->queries[] = $sql;
                    $this->counts[] = $sql;
                    if ($this->fail) throw new \RuntimeException('secret-driver-connection-message');
                    return ['result' => $this->value];
                }
                public function query_fetch($sql, $array = '') {
                    $this->queries[] = $sql;
                    return [];
                }
            };
        };
        $account = $connection();
        $game = $connection();
        $site = $connection();
        $handles = ['MuOnline' => $game, 'Me_MuOnline' => $account, 'ZendaWeb' => $site];
        $provider = new ConnectionProvider($config, true, static function($name) use ($handles): dB {
            return $handles[$name];
        });
        $col = static function($name) { return ['status' => 'matched', 'column' => $name]; };
        $mapping = [
            'constants' => ['ZendaWeb_CRON' => 'Cron'],
            'domains' => [
                'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_INFO',
                    'columns' => ['username' => $col('Login'), 'email' => $col('Email'), 'block_code' => $col('bloc_code')]],
                'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_STAT',
                    'columns' => ['account_id' => $col('Owner'), 'connect_stat' => $col('ConnectStat')]],
                'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Character', 'columns' => []],
                'guild' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Guild', 'columns' => []],
            ]
        ];
        $caps = new CapabilityRegistry(['flags' => ['account_guid' => false]]);
        $data = new UniversalDataAccess($provider, $mapping, $caps);
        $reads = new MappedOverviewReads($provider, $config, static function() use ($data) { return $data; });
        $sdkFor = static function(MappedOverviewReads $reader): OmniversalSdk {
            $unused = static function() { throw new \LogicException('Unrelated SDK service resolved.'); };
            return new OmniversalSdk($unused, $unused, null, null, null, null, null, null,
                static function() use ($reader) { return $reader; },
                static function() use ($reader) { return $reader; });
        };
        $sdk = $sdkFor($reads);

        $check(!$account->queries && !$game->queries && !$site->queries, 'Constructing overview count reader never executes reads.');
        $sdk->overviewCounts();
        $check(!$account->queries && !$game->queries && !$site->queries, 'Resolving the SDK count gateway never executes reads.');

        $summary = new OverviewSummary();
        $admins = ['owner' => 100, 'admin' => 50, 'moderator' => 1];
        $resolutions = 0;
        $factory = static function() use ($sdk, &$resolutions) { ++$resolutions; return $sdk->overviewCounts(); };
        $throws(static function() use ($summary, $admins, $factory): void {
            $summary->counts($admins, 'unknown', $factory);
        }, 'Unauthorized summary is rejected before reader resolution.', \WebEngine\Backend\Http\Exception::class);
        $check($resolutions === 0 && !$account->queries, 'Denied summary does not resolve/read data.');

        foreach (['owner', 'admin', 'moderator'] as $username) {
            $counts = $summary->counts($admins, $username, $factory);
            $check(array_keys($counts) === ['accounts', 'characters', 'guilds', 'online', 'vip', 'banned', 'tasks'],
                'Summary preserves seven aggregate IDs for ' . $username);
            foreach ($counts as $count) {
                $check($count === ['state' => 'available', 'value' => 23],
                    'Count normalization returns only state and integer value.');
            }
        }

        $check($account->counts[0] === 'SELECT COUNT(*) as result FROM [Accounts].[dbo].[MEMB_INFO]',
            'Accounts preserve the mapped qualified table and predicate.');
        $check($account->counts[1] === 'SELECT COUNT(*) as result FROM [Accounts].[dbo].[MEMB_STAT] WHERE [ConnectStat] = 1',
            'Online preserves account connection and exact legacy predicate.');
        $check($account->counts[2] === 'SELECT COUNT(*) as result FROM [Game].[dbo].[VIP] WHERE [Level] > 0 AND [Expire] > GETDATE()',
            'VIP retains active expiry and level predicate on the configured destination.');
        $check($account->counts[3] === 'SELECT COUNT(*) as result FROM [Accounts].[dbo].[MEMB_INFO] WHERE [bloc_code] = 1',
            'Banned count preserves exact blocked value.');
        $check($game->counts[0] === 'SELECT COUNT(*) as result FROM [Game].[dbo].[Character]'
            && $game->counts[1] === 'SELECT COUNT(*) as result FROM [Game].[dbo].[Guild]',
            'Game-only counts retain game connection.');
        $check($site->counts[0] === 'SELECT COUNT(*) as result FROM [Site].[dbo].[Cron]',
            'Task count uses site connection without executing scheduler.');

        $account->fail = true;
        $counts = $sdk->overviewCounts()->counts();
        $check($counts['accounts'] === ['state' => 'unavailable', 'value' => null] && $counts['characters']['value'] === 23,
            'Account outage is isolated from other connections and never fabricated as zero.');
        $check(strpos(json_encode($counts), 'secret-driver') === false, 'Driver errors never leak through summary results.');
        $account->fail = false;

        foreach ([false, null, -1, '-1', '3.5', true, [], str_repeat('9', 40)] as $bad) {
            $account->value = $bad;
            $check($sdk->overviewCounts()->counts()['accounts'] === ['state' => 'unavailable', 'value' => null],
                'Invalid or overflowing count fails closed.');
        }
        $account->value = 0;
        $check($sdk->overviewCounts()->counts()['accounts'] === ['state' => 'available', 'value' => 0],
            'Real zero remains distinct from outage.');

        // Absent optional mappings: no task destination and no provable VIP evidence.
        $account->vip = false;
        $noTasks = $mapping;
        unset($noTasks['constants']['ZendaWeb_CRON']);
        $noTaskData = new UniversalDataAccess($provider, $noTasks, $caps);
        $noTaskSdk = $sdkFor(new MappedOverviewReads($provider, $config, static function() use ($noTaskData) {
            return $noTaskData;
        }));
        $before = count($account->counts);
        $siteBefore = count($site->counts);
        $optional = $noTaskSdk->overviewCounts()->counts();
        $check($optional['vip'] === ['state' => 'unavailable', 'value' => null]
            && $optional['tasks'] === ['state' => 'unsupported', 'value' => null],
            'Absent optional mappings stay explicit and never fabricate availability or zero.');
        $check(count($account->counts) - $before === 3 && count($site->counts) === $siteBefore,
            'Absent optional mappings perform no VIP or task count query.');
        $account->vip = true;

        foreach (array_merge($account->counts, $game->counts, $site->counts) as $sql) {
            $check(strpos($sql, 'SELECT COUNT(*) as result FROM ') === 0, 'Adapter issues only aggregate SELECT reads.');
        }

        $throws(static function() use ($summary, $admins): void {
            $summary->counts($admins, 'owner', static function() { return new stdClass(); });
        }, 'Invalid reader contract is rejected.', LogicException::class);
    } finally {
        foreach (new \DirectoryIterator($root) as $file) {
            if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        }
        rmdir($root);
    }
};
