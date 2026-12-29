<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalDataAccessInterface;
use WebEngine\Backend\Modules\ExampleFutureModule;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/universal-sdk-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700, true);
    $db = new class extends \dB {
        public bool $inTx = false;
        public array $queries = [];
        public array $status = [['online' => 0, 'disconnected_seconds' => 60]];
        public array $accounts = [['account_id' => 'tester']];
        public array $activity = [];
        public int $balance = 100;
        public int $affected = 1;
        public bool $missingCurrency = false;
        public bool $duplicateCurrency = false;
        public bool $failRead = false;
        public bool $failWrite = false;
        public array $stats = [['stat_0' => 20, 'stat_1' => 30]];
        public int $commits = 0;
        public int $rollbacks = 0;
        public function __construct() { $this->ok = true; }
        public function transaction(callable $operation) {
            if ($this->inTx) throw new LogicException('Nested transaction.');
            $old = $this->balance;
            $this->inTx = true;
            try { $result = $operation($this); ++$this->commits; return $result; }
            catch (Throwable $error) { $this->balance = $old; ++$this->rollbacks; throw $error; }
            finally { $this->inTx = false; }
        }
        public function fetchAllOrFail($sql, array $params = []) {
            if (!$this->inTx) throw new LogicException('SDK query outside transaction.');
            $this->queries[] = [$sql, $params];
            if ($this->failRead) throw new RuntimeException('Synthetic read failure.');
            if (strpos($sql, ' AS account_id') !== false) return $this->accounts;
            if (strpos($sql, ' AS online') !== false) return $this->status;
            if (strpos($sql, ' AS active') !== false) return $this->activity;
            if (strpos($sql, ' AS [stat_0]') !== false) return $this->stats;
            if (strpos($sql, ' AS balance') !== false) {
                if ($this->missingCurrency) return [];
                $rows = [['balance' => $this->balance]];
                return $this->duplicateCurrency ? array_merge($rows, $rows) : $rows;
            }
            throw new RuntimeException('Unexpected SDK query.');
        }
        public function fetchOneOrFail($sql, array $params = []) {
            $this->queries[] = [$sql, $params];
            return ['name' => 'Hero', 'account_id' => 'tester', 'class' => 0, 'resets' => 3];
        }
        public function executeOrFail($sql, array $params = []) {
            if (!$this->inTx) throw new LogicException('SDK write outside transaction.');
            $this->queries[] = [$sql, $params];
            $this->balance = $params[0];
            if ($this->failWrite) throw new RuntimeException('Synthetic write failure.');
            return $this->affected;
        }
    };
    try {
        $config = new Repository($directory);
        $config->save('webengine', [
            'SQL_DB_HOST' => 'synthetic', 'SQL_DB_PORT' => '1433', 'SQL_DB_NAME' => 'GameFixture',
            'SQL_USE_2_DB' => true, 'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 2,
        ]);
        $handles = [];
        $provider = new ConnectionProvider($config, false, static function($logical) use ($db, &$handles) { $handles[] = $logical; return $db; });
        $column = static function(string $name): array { return ['status' => 'matched', 'column' => $name]; };
        $mapping = ['domains' => [
            'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_INFO', 'columns' => ['username' => $column('memb___id')]],
            'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_STAT', 'columns' => ['account_id' => $column('memb___id'), 'connect_stat' => $column('ConnectStat'), 'disconnected_at' => $column('DisConnectTM')]],
            'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Character', 'columns' => ['name' => $column('Name'), 'account_id' => $column('AccountID')]],
            'legacy_credits' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_CREDITS', 'columns' => ['account_id' => $column('memb___id')]],
        ], 'currencies' => [
            'character_zen' => ['scope' => 'character', 'connection' => 'MuOnline', 'table' => 'Character', 'identifier_column' => 'Name', 'value_column' => 'Money'],
            'credits' => ['scope' => 'account', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_CREDITS', 'identifier_column' => 'memb___id', 'value_column' => 'credits'],
        ], 'offline_systems' => []];
        $make = static function(array $map, array $policy = []) use ($provider): UniversalDataAccess {
            return new UniversalDataAccess($provider, $map, new CapabilityRegistry(['flags' => ['leadership' => false]]), null, $policy);
        };
        $sdk = $make($mapping);
        $statMapping = $mapping;
        $statMapping['domains']['character']['columns']['strength'] = $column('Strength');
        $statMapping['domains']['character']['columns']['levelup_points'] = $column('LevelUpPoint');
        $statSdk = $make($statMapping);
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50]); }, 'Stat writes require explicit owner', InvalidArgumentException::class);
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester', false); }, 'Stat writes cannot bypass offline authorization', InvalidArgumentException::class);
        foreach ([[], [['online' => 1]], [['online' => 0], ['online' => 0]], [['online' => 0, 'disconnected_seconds' => 1]]] as $status) {
            $db->status = $status;
            $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Unsafe status blocks stat writes', DomainException::class);
        }
        $db->status = [['online' => 0, 'disconnected_seconds' => 60]];
        foreach ([[], [['stat_0' => 20], ['stat_0' => 20]]] as $rows) {
            $db->stats = $rows;
            $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Missing or ambiguous owned character blocks stats', DomainException::class);
        }
        $db->stats = [['stat_0' => 20, 'stat_1' => 30]];
        $check($statSdk->updateCharacterStats('Hero', ['strength' => 50, 'levelup_points' => 10], 'tester'), 'Owned stat update succeeds in transaction');
        $statQuery = end($db->queries);
        $check(strpos($statQuery[0], '[GameFixture].[dbo].[Character]') !== false && strpos($statQuery[0], '[Name] = ? AND [AccountID] = ? AND [Strength] = ? AND [LevelUpPoint] = ?') !== false && $statQuery[1] === [50, 10, 'Hero', 'tester', 20, 30], 'Stat CAS binds qualified table, owner and prior values');
        foreach ([0, 2] as $affected) {
            $db->affected = $affected;
            $before = $db->balance;
            $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Stat CAS mismatch rolls back', DomainException::class);
            $check($db->balance === $before && !$db->inTx, 'Failed stat mutation releases and restores transaction');
        }
        $db->affected = 1;
        $db->failWrite = true;
        $before = $db->balance;
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Stat driver write failure rolls back', RuntimeException::class);
        $check($db->balance === $before && !$db->inTx, 'Stat write failure restores mutation and releases transaction');
        $db->failWrite = false;
        foreach ([[], ['strength' => -1], ['strength' => '50'], ['unknown' => 1]] as $invalidValues) {
            $throws(static function() use ($statSdk, $invalidValues) { $statSdk->updateCharacterStats('Hero', $invalidValues, 'tester'); }, 'Invalid stat assignments reject before write', InvalidArgumentException::class);
        }
        foreach ([null, -1, 'invalid', '9223372036854775808'] as $invalid) {
            $db->stats = [['stat_0' => $invalid]];
            $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Invalid prior stat rejects mutation', DomainException::class);
        }
        $db->stats = [['stat_0' => 20, 'stat_1' => 30]];
        $statActivity = $statMapping;
        $statActivity['offline_systems'] = [['connection' => 'MuOnline', 'table' => 'OfflineAttack', 'key' => 'AccountID', 'owner' => 'account']];
        $statActivitySdk = $make($statActivity);
        $db->activity = [['active' => 'tester']];
        $throws(static function() use ($statActivitySdk) { $statActivitySdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Offline gameplay blocks stat mutation', DomainException::class);
        $db->activity = [];
        $db->failRead = true;
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Stat SQL failure propagates with rollback', RuntimeException::class);
        $check(!$db->inTx, 'Stat SQL failure releases transaction');
        $db->failRead = false;
        $unmapped = $statMapping;
        unset($unmapped['domains']['character']['columns']['account_id']);
        $unmappedSdk = $make($unmapped);
        $throws(static function() use ($unmappedSdk) { $unmappedSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Unmapped stat ownership fails closed', DomainException::class);
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['leadership' => 50], 'tester'); }, 'Stat writer preserves unsupported leadership rejection', DomainException::class);
        $db->inTx = true;
        $throws(static function() use ($statSdk) { $statSdk->updateCharacterStats('Hero', ['strength' => 50], 'tester'); }, 'Stat writes reject caller transaction', LogicException::class);
        $check($db->inTx, 'Stat nesting rejection preserves caller transaction');
        $db->inTx = false;
        $db->balance = 100;
        $db->commits = 0;
        $db->queries = [];
        $handles = [];
        $check($sdk instanceof UniversalDataAccessInterface, 'Concrete data access implements the SDK interface');
        $module = new ExampleFutureModule();
        $module->setUniversalDataAccess($sdk);
        $result = $module->claimDailyBonus('tester', 'Hero', 25);
        $check($result['new_zen_balance'] === 125 && $result['character'] === 'Hero', 'SDK example credits the selected character');
        $check($db->commits === 2, 'Preflight and mutation each own their completed transaction');
        $updates = array_values(array_filter($db->queries, static function(array $q): bool { return strpos($q[0], 'UPDATE ') === 0; }));
        $check(count($updates) === 1 && $updates[0][1] === [125, 'Hero', 'tester', 100], 'Currency CAS binds new balance, character, owning account and old balance');
        $check(strpos($updates[0][0], '[GameFixture].[dbo].[Character]') !== false, 'SDK uses qualified game table');
        $check(count(array_filter($db->queries, static function(array $q): bool { return strpos($q[0], '[AccountFixture].[dbo].[MEMB_STAT] WITH (UPDLOCK,HOLDLOCK,ROWLOCK)') !== false; })) === 2, 'Status is locked and rechecked on the mutation session');
        $check($handles !== [] && count(array_filter($handles, static function($logical): bool { return $logical !== 'MuOnline'; })) === 0, 'Account/game authorization uses no separate account connection');
        $throws(static function() use ($module) { $module->claimDailyBonus('tester', 'Hero', -10); }, 'Example rejects negative rewards', InvalidArgumentException::class);
        foreach ([[], [['online' => 0], ['online' => 1]], [['online' => null]], [['online' => 2]], [['online' => 'garbage']], [['online' => 1]], [['online' => 0]], [['online' => 0, 'disconnected_seconds' => -1]], [['online' => 0, 'disconnected_seconds' => 4]]] as $status) {
            $db->status = $status;
            $before = $db->balance;
            $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'character_zen', 5, 'Hero'); }, 'Incomplete/active/ambiguous status rejects mutation', DomainException::class);
            $check($db->balance === $before && !$db->inTx, 'Rejected offline authorization leaves balance unchanged');
        }
        $db->status = [['online' => 0, 'disconnected_seconds' => 60]];
        foreach ([[], [['account_id' => 'tester'], ['account_id' => 'tester']]] as $accounts) {
            $db->accounts = $accounts;
            $throws(static function() use ($sdk) { $sdk->assertAccountOffline('tester'); }, 'Missing or duplicate account identity fails closed', DomainException::class);
        }
        $db->accounts = [['account_id' => 'tester']];
        $db->missingCurrency = true;
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'character_zen', 1, 'OtherHero'); }, 'Wrong-owner currency cannot be credited', DomainException::class);
        $db->missingCurrency = false;
        $db->duplicateCurrency = true;
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'credits', 1); }, 'Ambiguous currency owner cannot be credited', DomainException::class);
        $db->duplicateCurrency = false;
        foreach ([0, 2] as $affected) {
            $db->affected = $affected;
            $before = $db->balance;
            $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'character_zen', 1, 'Hero'); }, 'CAS mismatch or multi-row update rolls back', DomainException::class);
            $check($db->balance === $before, 'Failed write restores prior balance');
        }
        $db->affected = 1;
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'credits', -1000); }, 'Insufficient balance rejects debit', DomainException::class);
        $db->balance = PHP_INT_MAX;
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'credits', 1); }, 'Integer overflow rejected before SQL mutation', DomainException::class);
        $db->balance = 100;
        $check($sdk->adjustCurrencyOffline('tester', 'credits', -25) === 75, 'Account-scoped debit uses the safe SDK transaction');
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'character_zen', 1); }, 'Character-scoped currency requires a character', InvalidArgumentException::class);
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'unknown', 1); }, 'Unknown currency rejected', DomainException::class);
        $db->failRead = true;
        $throws(static function() use ($sdk) { $sdk->assertAccountOffline('tester'); }, 'Driver failure propagates without offline authorization', RuntimeException::class);
        $db->failRead = false;

        $withoutTimestamp = $mapping;
        unset($withoutTimestamp['domains']['online_status']['columns']['disconnected_at']);
        $noTimeSdk = $make($withoutTimestamp);
        $throws(static function() use ($noTimeSdk) { $noTimeSdk->assertAccountOffline('tester'); }, 'Default grace requires mapped disconnect timestamp', DomainException::class);
        $db->status = [['online' => '0']];
        $make($withoutTimestamp, ['disconnect_grace_seconds' => 0])->assertAccountOffline('tester');
        $check(true, 'Explicit zero grace permits timestamp-free verified status');
        $db->status = [['online' => 0, 'disconnected_seconds' => 60]];
        $activityMap = $mapping;
        $activityMap['offline_systems'] = [['connection' => 'MuOnline', 'table' => 'CustomAttack', 'key' => 'Name', 'owner' => 'character', 'active_column' => 'IsActive']];
        $activitySdk = $make($activityMap);
        $db->activity = [['active' => 'Hero']];
        $throws(static function() use ($activitySdk) { $activitySdk->adjustCurrencyOffline('tester', 'character_zen', 10, 'Hero'); }, 'Active offline attack blocks SDK write', DomainException::class);
        $db->activity = [];
        $activitySdk->assertAccountOffline('tester');
        $last = end($db->queries);
        $check(strpos($last[0], 'COLLATE DATABASE_DEFAULT') !== false && strpos($last[0], 'IS NULL') !== false, 'Activity query handles collation and does not treat null active flags as safe');
        unset($activityMap['offline_systems'][0]['key']);
        $badActivitySdk = $make($activityMap);
        $throws(static function() use ($badActivitySdk) { $badActivitySdk->assertAccountOffline('tester'); }, 'Unmapped activity ownership fails closed', DomainException::class);
        $check($db->rollbacks > 10 && !$db->inTx, 'Rejected SDK operations release owned transactions');

        $badOwner = $mapping;
        $badOwner['currencies']['credits']['identifier_column'] = 'memb_guid';
        $badOwnerSdk = $make($badOwner);
        $throws(static function() use ($badOwnerSdk) { $badOwnerSdk->adjustCurrencyOffline('tester', 'credits', 1); }, 'Numeric or unreviewed currency identity is not treated as username', DomainException::class);
        $badOwner['currencies']['character_zen']['table'] = 'AnotherCharacterTable';
        $badOwnerSdk = $make($badOwner);
        $throws(static function() use ($badOwnerSdk) { $badOwnerSdk->adjustCurrencyOffline('tester', 'character_zen', 1, 'Hero'); }, 'Character ownership mapping cannot authorize another table', DomainException::class);
        $db->inTx = true;
        $throws(static function() use ($sdk) { $sdk->adjustCurrencyOffline('tester', 'credits', 1); }, 'SDK does not commit or roll back a caller-owned transaction', LogicException::class);
        $check($db->inTx, 'Rejected nesting preserves the caller transaction');
        $db->inTx = false;

        // Actual discovery output must carry safety mappings, not just table names.
        $metadata = ['MuOnline' => []];
        foreach ([
            'MEMB_INFO' => ['memb___id' => 'varchar', 'memb__pwd' => 'varchar', 'mail_addr' => 'varchar'],
            'MEMB_STAT' => ['memb___id' => 'varchar', 'ConnectStat' => 'int', 'DisConnectTM' => 'datetime'],
            'Character' => ['Name' => 'varchar', 'AccountID' => 'varchar', 'CustomAttackOffline' => 'int'],
            'CustomStore' => ['Name' => 'varchar', 'IsActive' => 'int'],
        ] as $table => $columns) {
            foreach ($columns as $name => $type) $metadata['MuOnline'][] = ['table_name' => $table, 'column_name' => $name, 'data_type' => $type, 'max_length' => 50];
        }
        $discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
        $mapper = new \WebEngine\Backend\Database\Universal\SemanticMapper();
        $discovered = $mapper->map($discovery->fromMetadata($metadata));
        $check(($discovered['domains']['online_status']['columns']['disconnected_at']['column'] ?? null) === 'DisConnectTM', 'Discovery maps disconnect timestamp for SDK grace');
        $check(($discovered['offline_systems']['custom_store']['owner'] ?? null) === 'character' && ($discovered['offline_systems']['custom_store']['active_column'] ?? null) === 'IsActive', 'Discovery maps offline store owner and active flag');
        $check(($discovered['offline_systems']['character_customattackoffline']['key'] ?? null) === 'AccountID', 'Discovery includes inline character offline activity flags');

        // Exercise real mapped column variations from all eleven offline schema snapshots.
        $artifact = json_decode((string)file_get_contents((require dirname(__DIR__, 3).'/dev/fixtures/schema-review.php')()), true, 512, JSON_THROW_ON_ERROR);
        $families = ['DarksTeam', 'Kayito97k', 'MuDev99b', 'KGEmu', 'MatrixEmu', 'MSPro', 'MuOnline31', 'MuOnline97D', 'SPK', 'ssemu', 'MuDevS21'];
        foreach ($artifact['databases'] as $database) {
            if (!in_array($database['database_name'], $families, true)) continue;
            $map = $mapper->map($discovery->fromMetadata(['MuOnline' => $database['columns']]));
            // The currency mutation is tested without asserting activity is absent:
            // separately test unresolved activity denies rather than authorizes.
            $activities = $map['offline_systems'];
            $map['offline_systems'] = [];
            $db->status = [['online' => 0]];
            $db->balance = 100;
            $mappedSdk = $make($map, ['disconnect_grace_seconds' => 0]);
            $check($mappedSdk->adjustCurrencyOffline('tester', 'character_zen', 10, 'Hero') === 110, $database['database_name'] . ': mapped character currency supports owned SDK mutation');
            $queries = array_values(array_filter($db->queries, static function(array $q): bool { return strpos($q[0], 'UPDATE ') === 0; }));
            $query = end($queries);
            $owner = $map['domains']['character']['columns']['account_id']['column'];
            $check(strpos($query[0], '[' . $owner . '] = ?') !== false && $query[1][2] === 'tester', $database['database_name'] . ': SDK binds actual mapped owner column');
            if ($activities) {
                $map['offline_systems'] = $activities;
                $mappedSdk = $make($map, ['disconnect_grace_seconds' => 0]);
                $db->activity = [['active' => 'Hero']];
                $throws(static function() use ($mappedSdk) { $mappedSdk->adjustCurrencyOffline('tester', 'character_zen', 10, 'Hero'); }, $database['database_name'] . ': discovered active or unresolved activity prevents mutation', DomainException::class);
                $db->activity = [];
            }
        }
    } finally {
        foreach (new DirectoryIterator($directory) as $file) if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        rmdir($directory);
    }
};