<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\OverviewSummary;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Omniversal\MappedOverviewReads;
use WebEngine\Backend\Omniversal\OmniversalSdk;

/**
 * Profile parity for the single overview reader authority.
 * The retired transitional readers are frozen as expected values and statements;
 * the mapped SDK gateway must reproduce them for every profile and scenario.
 */
return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/overview-mapped-parity-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700, true);
    try {
        $config = new Repository($directory);
        $config->save('webengine', [
            'SQL_DB_HOST' => 'fixture',
            'SQL_DB_PORT' => 1433,
            'SQL_DB_NAME' => 'MuOnline',
            'SQL_DB_2_NAME' => 'Me_MuOnline',
            'SQL_USE_2_DB' => true,
            'SQL_USE_3_DB' => true,
            'SQL_DB_3_NAME' => 'ZendaWeb',
            'SQL_DB_USER' => '',
            'SQL_DB_PASS' => '',
            'SQL_PDO_DRIVER' => 3
        ]);

        $makeDb = static function(array $options = []) {
            return new class($options) extends dB {
                public array $queries = [];
                public bool $fail = false;
                public bool $hasVip = true;
                public bool $hasGuid = true;
                public bool $hasConnection = true;
                public $count = '15';
                public $rows = [];
                public int $closed = 0;
                public function __construct(array $opts = []) {
                    $this->hasVip = $opts['vip'] ?? true;
                    $this->hasGuid = $opts['guid'] ?? true;
                    $this->hasConnection = $opts['connection'] ?? true;
                    $this->rows = $opts['rows'] ?? [];
                    $this->count = $opts['count'] ?? '15';
                }
                public function query($sql, $array = '') {
                    $this->queries[] = $sql;
                    if ($this->fail) throw new \RuntimeException('private-driver-outage');
                    if (!$this->hasVip && (strpos($sql, 'Vip') !== false || strpos($sql, 'AccountLevel') !== false)) return false;
                    if (!$this->hasGuid && (strpos($sql, '[memb_guid]') !== false || strpos($sql, '[Id]') !== false)) return false;
                    if (!$this->hasConnection && strpos($sql, '[ConnectTM]') !== false) return false;
                    return new class($this) {
                        private $db;
                        public function __construct($db) { $this->db = $db; }
                        public function closeCursor() { ++$this->db->closed; }
                    };
                }
                public function query_fetch_single($sql, $array = '') {
                    $this->queries[] = $sql;
                    if ($this->fail) throw new \RuntimeException('private-driver-outage');
                    return ['result' => $this->count];
                }
                public function query_fetch($sql, $array = '') {
                    $this->queries[] = $sql;
                    if ($this->fail) throw new \RuntimeException('private-driver-outage');
                    return $this->rows;
                }
            };
        };

        // The SDK gateway is the only overview read entry point.
        $sdk = static function(MappedOverviewReads $reads): OmniversalSdk {
            $unused = static function() { throw new \LogicException('Unrelated SDK service resolved.'); };
            return new OmniversalSdk($unused, $unused, null, null, null, null, null, null,
                static function() use ($reads) { return $reads; },
                static function() use ($reads) { return $reads; });
        };

        // -------------------------------------------------------------
        // 1. VIP Configuration Precedence: defaults < XML < JSON
        // -------------------------------------------------------------
        mkdir($directory . '/modules', 0700, true);
        file_put_contents($directory . '/modules/vipshop.xml', '<config>
            <vip_database>MuOnline</vip_database>
            <vip_table>XmlVipTable</vip_table>
            <vip_id_col>XmlOwner</vip_id_col>
            <vip_level_col>XmlLevel</vip_level_col>
            <vip_expire_col>XmlExpire</vip_expire_col>
            <vip_user_id>username</vip_user_id>
        </config>');
        $config->save('vip', [
            'vip_table' => 'custom.JsonVipTable',
            'vip_level_col' => 'JsonLevel',
        ]);
        $resolvedVip = VipConfiguration::resolve($config->xml('vipshop') ?? [], $config->json('vip', []));
        $check($resolvedVip['vip_table'] === 'custom.JsonVipTable', 'VIP JSON overrides XML table definition');
        $check($resolvedVip['vip_level_col'] === 'JsonLevel', 'VIP JSON overrides XML level column');
        $check($resolvedVip['vip_id_col'] === 'XmlOwner', 'VIP XML provides unoverridden owner column');
        $check($resolvedVip['vip_expire_col'] === 'XmlExpire', 'VIP XML provides unoverridden expire column');
        $check($resolvedVip['vip_database'] === 'MuOnline', 'VIP XML database is preserved');

        // -------------------------------------------------------------
        // 2. Profile Parity: Kayito97k (Classic without GUID)
        // -------------------------------------------------------------
        $handles = [
            'MuOnline' => $makeDb(['vip' => true, 'guid' => false, 'connection' => true]),
            'Me_MuOnline' => $makeDb(['vip' => true, 'guid' => false, 'connection' => true]),
            'ZendaWeb' => $makeDb(['count' => '4'])
        ];
        $provider = new ConnectionProvider($config, true, static function($name) use ($handles): dB {
            return $handles[$name];
        });
        $col = static function($name) { return ['status' => 'matched', 'column' => $name]; };
        $kayitoMapping = [
            'constants' => ['ZendaWeb_CRON' => 'CronTasks'],
            'domains' => [
                'account' => [
                    'status' => 'matched',
                    'connection' => 'Me_MuOnline',
                    'table' => 'MEMB_INFO',
                    'columns' => [
                        'username' => $col('memb___id'),
                        'email' => $col('mail_addr'),
                        'block_code' => $col('bloc_code')
                    ]
                ],
                'online_status' => [
                    'status' => 'matched',
                    'connection' => 'Me_MuOnline',
                    'table' => 'MEMB_STAT',
                    'columns' => [
                        'account_id' => $col('memb___id'),
                        'connect_stat' => $col('ConnectStat')
                    ]
                ],
                'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Character', 'columns' => []],
                'guild' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Guild', 'columns' => []],
            ]
        ];
        $kayitoCaps = new CapabilityRegistry(['flags' => ['account_guid' => false]]);
        $kayitoData = new UniversalDataAccess($provider, $kayitoMapping, $kayitoCaps);

        $kayitoReads = new MappedOverviewReads($provider, $config, static function() use ($kayitoData) {
            return $kayitoData;
        });
        $kayitoSdk = $sdk($kayitoReads);

        // Test with numeric VIP ID (userid) on a GUID-less profile:
        // Must safely omit VIP join rather than crashing or guessing numeric column
        $config->save('vip', [
            'vip_database' => 'MuOnline',
            'vip_table' => 'custom.VipTable',
            'vip_id_col' => 'AccountID',
            'vip_level_col' => 'VipLevel',
            'vip_expire_col' => 'VipExpire',
            'vip_user_id' => 'userid'
        ]);
        $dirResult = $kayitoSdk->overviewDirectory()->directory();
        $check($dirResult['order'] === 'name_asc', 'Kayito97k: directory orders by account name ascending');
        $check($dirResult['vip'] === 'unverified', 'Kayito97k: userid VIP on GUID-less profile is safely unverified');
        $sql = end($handles['Me_MuOnline']->queries);
        $check(strpos($sql, 'NULL AS memb_guid') !== false, 'Kayito97k: projects NULL AS memb_guid');
        $check(strpos($sql, 'ORDER BY m.[memb___id] ASC') !== false, 'Kayito97k: orders by username ASC');
        $check(strpos($sql, 'LEFT JOIN [MuOnline].[custom].[VipTable]') === false, 'Kayito97k: omits VIP join when userid mapping lacks GUID');

        // Test with username VIP ID on Kayito97k:
        $config->save('vip', [
            'vip_database' => 'MuOnline',
            'vip_table' => 'custom.VipTable',
            'vip_id_col' => 'AccountName',
            'vip_level_col' => 'VipLevel',
            'vip_expire_col' => 'VipExpire',
            'vip_user_id' => 'username'
        ]);
        $dirResult = $kayitoSdk->overviewDirectory()->directory();
        $check($dirResult['vip'] === 'available', 'Kayito97k: username VIP joins successfully');
        $sql = end($handles['Me_MuOnline']->queries);
        $check(strpos($sql, 'v.[AccountName] COLLATE DATABASE_DEFAULT = m.[memb___id] COLLATE DATABASE_DEFAULT') !== false,
            'Kayito97k: username VIP owner joins on mapped username with collation');

        // -------------------------------------------------------------
        // 3. Profile Parity: DarksTeam 97d (Classic without VIP columns)
        // -------------------------------------------------------------
        $darksHandles = [
            'MuOnline' => $makeDb(['vip' => false, 'guid' => false, 'connection' => true]),
            'Me_MuOnline' => $makeDb(['vip' => false, 'guid' => false, 'connection' => true]),
            'ZendaWeb' => $makeDb(['count' => '0'])
        ];
        $darksProvider = new ConnectionProvider($config, true, static function($name) use ($darksHandles): dB {
            return $darksHandles[$name];
        });
        $darksData = new UniversalDataAccess($darksProvider, $kayitoMapping, $kayitoCaps);
        $darksReads = new MappedOverviewReads($darksProvider, $config, static function() use ($darksData) {
            return $darksData;
        });
        $darksSdk = $sdk($darksReads);

        $darksCounts = $darksSdk->overviewCounts()->counts();
        $check($darksCounts['vip']['state'] === 'unavailable', 'DarksTeam: VIP count is unavailable when probe fails');
        $check($darksCounts['accounts']['state'] === 'available' && $darksCounts['accounts']['value'] === 15,
            'DarksTeam: accounts count succeeds independently of missing VIP');
        $check($darksCounts['tasks']['state'] === 'available' && $darksCounts['tasks']['value'] === 0,
            'DarksTeam: genuine zero tasks count is available');

        $darksDir = $darksSdk->overviewDirectory()->directory();
        $check($darksDir['vip'] === 'unverified', 'DarksTeam: missing VIP columns produce unverified evidence');
        $darksSql = end($darksHandles['Me_MuOnline']->queries);
        $check(strpos($darksSql, 'NULL AS AccountLevel, NULL AS AccountExpireDate') !== false,
            'DarksTeam: directory projects null VIP columns when probe fails');
        $check(substr_count($darksSql, 'LEFT JOIN') === 1, 'DarksTeam: omits VIP join on missing schema');

        // -------------------------------------------------------------
        // 4. Profile Parity: MuDevS21 (Season 21 Contemporary with GUID)
        // -------------------------------------------------------------
        $s21Handles = [
            'MuOnline' => $makeDb(['vip' => true, 'guid' => true, 'connection' => true]),
            'Me_MuOnline' => $makeDb(['vip' => true, 'guid' => true, 'connection' => true]),
            'ZendaWeb' => $makeDb(['count' => '12'])
        ];
        $s21Provider = new ConnectionProvider($config, true, static function($name) use ($s21Handles): dB {
            return $s21Handles[$name];
        });
        $s21Mapping = $kayitoMapping;
        $s21Mapping['domains']['account']['columns']['member_guid'] = $col('memb_guid');
        $s21Caps = new CapabilityRegistry(['flags' => ['account_guid' => true]]);
        $s21Data = new UniversalDataAccess($s21Provider, $s21Mapping, $s21Caps);
        $s21Reads = new MappedOverviewReads($s21Provider, $config, static function() use ($s21Data) {
            return $s21Data;
        });
        $s21Sdk = $sdk($s21Reads);

        // MuDevS21 with numeric VIP:
        $config->save('vip', [
            'vip_database' => 'MuOnline',
            'vip_table' => 'MEMB_INFO',
            'vip_id_col' => 'memb_guid',
            'vip_level_col' => 'AccountLevel',
            'vip_expire_col' => 'AccountExpireDate',
            'vip_user_id' => 'userid'
        ]);
        $s21Dir = $s21Sdk->overviewDirectory()->directory();
        $check($s21Dir['order'] === 'guid_desc', 'MuDevS21: orders by GUID descending');
        $check($s21Dir['vip'] === 'available', 'MuDevS21: numeric VIP join succeeds with GUID');
        $s21Sql = end($s21Handles['Me_MuOnline']->queries);
        $check(strpos($s21Sql, 'm.[memb_guid] AS memb_guid') !== false, 'MuDevS21: projects mapped member_guid');
        $check(strpos($s21Sql, 'v.[memb_guid] = m.[memb_guid]') !== false, 'MuDevS21: joins on numeric GUID without collation');
        $check(strpos($s21Sql, 'ORDER BY m.[memb_guid] DESC') !== false, 'MuDevS21: sorts by GUID descending');

        // -------------------------------------------------------------
        // 5. Frozen Transitional Behaviour: mapped reader replaces the
        //    retired readers and must reproduce their values and statements.
        // -------------------------------------------------------------
        $s21Handles['Me_MuOnline']->count = '15';
        $s21Handles['MuOnline']->count = '15';
        $s21Handles['ZendaWeb']->count = '15';
        $mappedCountsResult = $s21Sdk->overviewCounts()->counts();

        foreach (['accounts', 'characters', 'guilds', 'online', 'vip', 'banned', 'tasks'] as $metric) {
            $check(isset($mappedCountsResult[$metric]), "Frozen metric $metric is present in the mapped counts");
            $check($mappedCountsResult[$metric]['state'] === 'available',
                "Frozen metric $metric keeps the legacy available state");
            $check($mappedCountsResult[$metric]['value'] === 15,
                "Frozen metric $metric keeps the legacy value");
        }

        // Frozen statements of the retired transitional count reader:
        $accountQueries = $s21Handles['Me_MuOnline']->queries;
        $gameQueries = $s21Handles['MuOnline']->queries;
        $siteQueries = $s21Handles['ZendaWeb']->queries;
        $check(in_array('SELECT COUNT(*) as result FROM [Me_MuOnline].[dbo].[MEMB_INFO]', $accountQueries, true),
            'Frozen accounts statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [Me_MuOnline].[dbo].[MEMB_STAT] WHERE [ConnectStat] = 1', $accountQueries, true),
            'Frozen online statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [MuOnline].[dbo].[MEMB_INFO] WHERE [AccountLevel] > 0 AND [AccountExpireDate] > GETDATE()', $accountQueries, true),
            'Frozen vip statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [Me_MuOnline].[dbo].[MEMB_INFO] WHERE [bloc_code] = 1', $accountQueries, true),
            'Frozen banned statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [MuOnline].[dbo].[Character]', $gameQueries, true),
            'Frozen characters statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [MuOnline].[dbo].[Guild]', $gameQueries, true),
            'Frozen guilds statement is unchanged');
        $check(in_array('SELECT COUNT(*) as result FROM [ZendaWeb].[dbo].[CronTasks]', $siteQueries, true),
            'Frozen tasks statement is unchanged');

        // Summary gatekeeper checks:
        $summary = new OverviewSummary();
        $admins = ['owner' => 100, 'admin' => 50, 'moderator' => 1];
        $countsFromSummary = $summary->counts($admins, 'admin', static function() use ($s21Sdk) {
            return $s21Sdk->overviewCounts();
        });
        $check(count($countsFromSummary) === 7, 'OverviewSummary delivers all 7 counts through gatekeeper');

        $dirFromSummary = $summary->directory($admins, 'moderator', static function() use ($s21Sdk) {
            return $s21Sdk->overviewDirectory();
        });
        $check($dirFromSummary['state'] === 'available', 'OverviewSummary delivers directory through gatekeeper');

    } finally {
        $clean = static function(string $dir) use (&$clean): void {
            foreach (new \DirectoryIterator($dir) as $item) {
                if ($item->isDot()) continue;
                if ($item->isDir()) $clean($item->getPathname());
                else unlink($item->getPathname());
            }
            rmdir($dir);
        };
        $clean($directory);
    }
};
