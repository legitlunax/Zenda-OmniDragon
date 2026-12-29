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
 * Overview directory projection: bounded seven-field rows, ordering, optional
 * capability evidence and fail-closed behaviour.
 * Exercised through the mapped SDK gateway that now owns the behaviour.
 */
return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-overview-directory-' . bin2hex(random_bytes(6));
    mkdir($root, 0700, true);
    try {
        $config = new Repository($root);
        $config->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameDb',
            'SQL_DB_2_NAME' => 'AccountDb', 'SQL_USE_2_DB' => true, 'SQL_USE_3_DB' => true, 'SQL_DB_3_NAME' => 'SiteDb',
            'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);
        $config->save('vip', ['vip_database' => 'MuOnline', 'vip_table' => 'Vip', 'vip_id_col' => 'VipOwner',
            'vip_level_col' => 'Level', 'vip_expire_col' => 'Expiry', 'vip_user_id' => 'username']);

        $account = new class extends dB {
            public array $queries = [];
            public $rows = [];
            public bool $fail = false;
            public bool $optional = true;
            public function __construct() {}
            public function query($sql, $array = '') {
                $this->queries[] = $sql;
                if ($this->fail) throw new \RuntimeException('private-driver-secret');
                if (!$this->optional && (strpos($sql, '[ConnectTM]') !== false || strpos($sql, '[Vip') !== false)) return false;
                return new class($this) {
                    private $db;
                    public function __construct($db) { $this->db = $db; }
                    public function closeCursor() { }
                };
            }
            public function query_fetch($sql, $array = '') {
                $this->queries[] = $sql;
                if ($this->fail) throw new \RuntimeException('private-driver-secret');
                return $this->rows;
            }
        };
        $provider = new ConnectionProvider($config, true, static function() use ($account): dB { return $account; });
        $col = static function($name) { return ['status' => 'matched', 'column' => $name]; };
        $mapping = [
            'domains' => [
                'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Members',
                    'columns' => ['username' => $col('Login'), 'email' => $col('Email'),
                        'block_code' => $col('Blocked'), 'member_guid' => $col('Id')]],
                'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Status',
                    'columns' => ['account_id' => $col('Owner'), 'connect_stat' => $col('ConnectStat')]],
            ]
        ];
        $caps = new CapabilityRegistry(['flags' => ['account_guid' => true]]);
        $data = new UniversalDataAccess($provider, $mapping, $caps);
        $reads = new MappedOverviewReads($provider, $config, static function() use ($data) { return $data; });
        $sdkFor = static function(MappedOverviewReads $reader): OmniversalSdk {
            $unused = static function() { throw new \LogicException('Unrelated SDK service resolved.'); };
            return new OmniversalSdk($unused, $unused, null, null, null, null, null, null,
                static function() use ($reader) { return $reader; },
                static function() use ($reader) { return $reader; });
        };
        $sdk = $sdkFor($reads);
        $sdk->overviewDirectory();
        $check(!$account->queries, 'Directory construction performs no SQL or schema probes.');

        $summary = new OverviewSummary();
        $admins = ['owner' => 100, 'admin' => 50, 'moderator' => 1];
        $resolved = 0;
        $factory = static function() use ($sdk, &$resolved) { ++$resolved; return $sdk->overviewDirectory(); };
        $throws(static function() use ($summary, $admins, $factory) {
            $summary->directory($admins, 'unknown', $factory);
        }, 'Directory denies before resolution.', \WebEngine\Backend\Http\Exception::class);
        $check($resolved === 0 && !$account->queries, 'Denied directory resolves no factory or connection.');

        $fields = ['memb_guid' => 9, 'memb___id' => '<Private>', 'mail_addr' => 'private@example.invalid', 'bloc_code' => 2,
            'LastConnection' => '2024-01-01 00:00:00', 'AccountLevel' => null, 'AccountExpireDate' => 1704067200];
        $account->rows = [array_merge($fields, ['password' => 'never-return', 'driver' => 'secret']), $fields];
        foreach (array_keys($admins) as $username) {
            $result = $summary->directory($admins, $username, $factory);
            $check($result['state'] === 'available' && $result['rows'] === [$fields, $fields],
                'All existing home staff retain allowlisted rows, order, duplicates and raw values.');
            $check($result['order'] === 'guid_desc' && $result['vip'] === 'available' && $result['connection'] === 'available',
                'Successful capability evidence and ordering are explicit.');
        }
        $sql = end($account->queries);
        $check(strpos($sql, 'SELECT TOP 12 m.[Id] AS memb_guid') === 0, 'Mapped GUID projection keeps bounded joined-row limit.');
        $check(strpos($sql, 'ORDER BY m.[Id] DESC') !== false, 'Mapped GUID sort is descending.');
        $check(strpos($sql, 'FROM [AccountDb].[dbo].[Members] m LEFT JOIN [AccountDb].[dbo].[Status]') !== false,
            'Directory uses mapped account connection and qualified tables.');
        $check(strpos($sql, 'v.[VipOwner] COLLATE DATABASE_DEFAULT = m.[Login] COLLATE DATABASE_DEFAULT') !== false,
            'Username VIP owner retains collation.');
        $check(strpos($sql, 's.[ConnectTM] AS LastConnection') !== false, 'Connection projection retains legacy ConnectTM.');
        $check(strpos($sql, 'DISTINCT') === false && strpos($sql, 'GROUP BY') === false && strpos($sql, 'GETDATE()') === false,
            'Directory does not deduplicate or apply active VIP predicate.');
        $check(strpos(json_encode($result), 'never-return') === false, 'Extra sensitive fields never cross projection.');

        // Numeric VIP ownership joins the mapped GUID without string collation.
        $config->save('vip', ['vip_database' => 'MuOnline', 'vip_table' => 'Vip', 'vip_id_col' => 'VipOwner',
            'vip_level_col' => 'Level', 'vip_expire_col' => 'Expiry', 'vip_user_id' => 'userid']);
        $sdk->overviewDirectory()->directory();
        $sql = end($account->queries);
        $check(strpos($sql, 'v.[VipOwner] = m.[Id] ORDER BY') !== false, 'Numeric VIP ownership never receives string collation.');

        // Missing optional evidence: no discovered GUID and no provable connection or VIP.
        $withoutGuid = $mapping;
        unset($withoutGuid['domains']['account']['columns']['member_guid']);
        $fallbackData = new UniversalDataAccess($provider, $withoutGuid, $caps);
        $fallbackSdk = $sdkFor(new MappedOverviewReads($provider, $config, static function() use ($fallbackData) {
            return $fallbackData;
        }));
        $account->optional = false;
        $result = $fallbackSdk->overviewDirectory()->directory();
        $sql = end($account->queries);
        $account->optional = true;
        $check($result['order'] === 'name_asc' && $result['vip'] === 'unverified' && $result['connection'] === 'unverified',
            'Failed optional probes do not promise absent-versus-outage knowledge.');
        $check(strpos($sql, 'NULL AS memb_guid') !== false && strpos($sql, 'ORDER BY m.[Login] ASC') !== false,
            'GUID-less mapped name order retained.');
        $check(strpos($sql, 'NULL AS LastConnection, NULL AS AccountLevel, NULL AS AccountExpireDate') !== false
            && substr_count($sql, 'LEFT JOIN') === 1, 'Missing optional evidence omits VIP join but keeps status join.');

        $account->rows = [];
        $check($sdk->overviewDirectory()->directory()['state'] === 'available'
            && $sdk->overviewDirectory()->directory()['rows'] === [], 'Empty is successful, not unavailable.');
        foreach ([false, null, 'bad', [false], [array_merge($fields, ['mail_addr' => new stdClass()])],
            [array_merge($fields, ['memb_guid' => false])]] as $bad) {
            $account->rows = $bad;
            $result = $sdk->overviewDirectory()->directory();
            $check($result['state'] === 'unavailable' && $result['rows'] === [],
                'Invalid result fails closed without partial private rows.');
        }
        $account->fail = true;
        $result = $sdk->overviewDirectory()->directory();
        $check($result['state'] === 'unavailable' && $result['rows'] === []
            && strpos(json_encode($result), 'private-driver') === false,
            'Thrown outage is unavailable without driver diagnostics.');
        $account->fail = false;
        $account->rows = array_fill(0, 13, $fields);
        $check(count($sdk->overviewDirectory()->directory()['rows']) === 12,
            'Projection remains bounded even with malformed oversized driver response.');
        $account->rows = [[]];
        $check($sdk->overviewDirectory()->directory()['rows'] === [array_fill_keys(array_keys($fields), null)],
            'Missing optional driver keys retain explicit nulls without warnings.');
        $throws(static function() use ($summary, $admins) {
            $summary->directory($admins, 'owner', static function() { return new stdClass(); });
        }, 'Wrong directory reader contract is rejected.', LogicException::class);
    } finally {
        foreach (new \DirectoryIterator($root) as $file) {
            if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        }
        rmdir($root);
    }
};
