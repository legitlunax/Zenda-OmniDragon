<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Diagnostics\DatabaseCompatibilityValidator;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaAutoDetector;
use ZendaMod\CommerceCore\Migrations\Migrator;
use WebEngine\Backend\Config\Repository;

return static function(callable $check, callable $throws): void {
    $db = new class implements SqlConnectionInterface {
        public array $columns = [];
        public array $queries = [];
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array {
            $this->queries[] = $sql;
            return strpos($sql, 'AS data_type') !== false ? $this->columns : [];
        }
        public function fetchOne(string $sql, array $params = []): ?array {
            return ['engine_edition' => 3, 'database_name' => 'CustomGame'];
        }
        public function execute(string $sql, array $params = []): int {
            throw new RuntimeException('Auto-detection must never write to the database.');
        }
        public function transaction(callable $operation) {
            throw new RuntimeException('Auto-detection must not open a mutation transaction.');
        }
    };
    $settings = array_intersect_key(Presets::defaults('custom'), Settings::defaults());
    $settings['game_database'] = 'CustomGame';
    $settings['account_database'] = 'CustomAccounts';
    $settings['item_bytes'] = 16;
    $settings['codec'] = 'muemu-16';
    $settings['enabled'] = true;
    $settings['format_verified'] = true;
    $settings['format_evidence'] = 'Evidence for the previous configuration';
    $settings['subsystems'] = ['storage' => true, 'economy' => true, 'recipes' => true];
    $settings['mappings']['character'] = array_replace($settings['mappings']['character'], [
        'schema' => 'game', 'table' => 'Heroes', 'key' => 'HeroName', 'owner' => 'Login',
        'binary' => 'BagData', 'slots' => 118, 'offset' => 14, 'width' => 8, 'height' => 13,
    ]);
    $settings['mappings']['account']['personal_id'] = null;
    $settings['serial'] = ['schema' => 'game', 'procedure' => 'AllocateSerial', 'column' => 'SerialValue', 'argument' => 7, 'bits' => 32];
    $settings['disconnect_procedure'] = ['schema' => 'auth', 'procedure' => 'DisconnectAccount'];
    $settings['currencies']['GEMS'] = ['database' => 'account', 'schema' => 'wallet', 'table' => 'Balances',
        'key' => 'Login', 'column' => 'Gems', 'owner' => 'account', 'maximum' => 100000, 'active' => true];
    $settings['offline_activity'] = [['schema' => 'game', 'table' => 'IdleHeroes', 'key' => 'HeroName', 'owner' => 'character']];
    $db->columns = [['schema_name' => 'game', 'table_name' => 'Heroes', 'column_name' => 'BagData',
        'data_type' => 'varbinary', 'max_length' => 1888, 'is_nullable' => 0, 'is_identity' => 0,
        'is_computed' => 0, 'precision' => 0, 'scale' => 0]];
    $report = (new SchemaAutoDetector($db))->detect($settings);
    $next = $report['settings'];
    $check($report['draft'] && !$next['enabled'] && !array_filter($next['subsystems']), 'Auto-configuration always produces a disabled draft, even from active settings.');
    $check(!$next['format_verified'] && $next['format_evidence'] === '', 'Auto-detection cannot reuse previous format verification.');
    $check($next['profile'] === 'custom' && $next['item_bytes'] === 16 && $next['codec'] === 'muemu-16', 'Custom item format hints are not replaced by preset guesses.');
    $check($next['mappings'] === $settings['mappings'], 'Custom schemas, tables, columns and nonstandard storage layouts survive detection.');
    $check($next['serial'] === $settings['serial'] && $next['disconnect_procedure'] === $settings['disconnect_procedure'], 'Custom procedure contracts survive draft creation.');
    $check($next['currencies'] === $settings['currencies'], 'Unresolved custom currencies remain in the draft for diagnostics.');
    $check($next['offline_activity'] === $settings['offline_activity'], 'Custom offline activity mappings survive detection.');
    $check(!$report['ok'] && !$report['validation']['compatible'] && $report['validation']['errors'], 'Missing required personal-ID mappings produce an incompatible report instead of an exception.');
    $check((bool)array_filter($db->queries, static function(string $sql): bool {
        return strpos($sql, '[CustomAccounts].sys.') !== false;
    }), 'Split custom account databases are inspected through qualified MSSQL catalog reads.');

    $validator = new DatabaseCompatibilityValidator($db);
    $throws(static function() use ($validator, $settings): void { $validator->assertCompatible($settings); }, 'Invalid drafts still fail activation.');
    $db->columns = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Inventory', 'data_type' => 'varbinary', 'max_length' => 3776],
        ['schema_name' => 'dbo', 'table_name' => 'CustomAttackOffline', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10],
    ];
    $report = (new SchemaAutoDetector($db))->detect(Settings::defaults());
    $layout = $report['settings']['mappings']['character'];
    $check($layout['offset'] + $layout['width'] * $layout['height'] === $layout['slots'], 'Unknown blob capacities do not generate structurally invalid grids.');
    $check($report['settings']['offline_activity'][0]['owner'] === 'character', 'Detected offline activity includes the required owner contract.');
    $check(!$report['ok'], 'Unknown or incomplete MSSQL schemas are not reported as compatible.');

    // MuOnline(MuDevsS21) database support verification
    $mudevsDb = new class implements SqlConnectionInterface {
        public array $queries = [];
        public array $columns = [];
        public array $indexes = [];
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array {
            $this->queries[] = $sql;
            if (strpos($sql, 'AS data_type') !== false) return $this->columns;
            if (strpos($sql, 'sys.indexes') !== false) return $this->indexes;
            if (strpos($sql, 'sys.databases') !== false) return [['name' => 'MuOnline(MuDevsS21)'], ['name' => 'SPK'], ['name'=>'SPK'], ['name'=>'MASTER'], ['name'=>'tempdb'], ['name'=>''], ['name'=>null]];
            return [];
        }
        public function fetchOne(string $sql, array $params = []): ?array {
            if (strpos($sql, 'DB_NAME()') !== false) return ['engine_edition' => 3, 'database_name' => 'MuOnline(MuDevsS21)', 'current_db' => 'MuOnline(MuDevsS21)'];
            if (strpos($sql, 'DB_ID') !== false) return ['db_id' => 7];
            return ['engine_edition' => 3, 'database_name' => 'MuOnline(MuDevsS21)'];
        }
        public function execute(string $sql, array $params = []): int { return 0; }
        public function transaction(callable $operation) { return $operation($this); }
    };
    $mudevsDb->columns = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Class', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'cLevel', 'data_type' => 'smallint', 'max_length' => 2, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 5, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'ResetCount', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'MasterResetCount', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Money', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'CtlCode', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Inventory', 'data_type' => 'varbinary', 'max_length' => 3456, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'Money', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'Items', 'data_type' => 'varbinary', 'max_length' => 3840, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'pw', 'data_type' => 'smallint', 'max_length' => 2, 'is_nullable' => 1, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 5, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'memb___id', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'bloc_code', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'sno__numb', 'data_type' => 'varchar', 'max_length' => 18, 'is_nullable' => 1, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'memb___id', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'ConnectStat', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'DisConnectTM', 'data_type' => 'datetime', 'max_length' => 8, 'is_nullable' => 1, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 23, 'scale' => 3],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'WCoinC', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'WCoinP', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'GoblinPoint', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
    ];
    $mudevsDb->indexes = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Name', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'memb___id', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'memb___id', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
    ];
    $mudevsDetector = new SchemaAutoDetector($mudevsDb);
    // Explicit Season 21 storage geometry, not a 32-byte expectation inferred
    // from a database name. These remain synthetic metadata-only proposals.
    foreach($mudevsDb->columns as &$column){
        if($column['column_name']==='Inventory')$column['max_length']=5975;
        if($column['column_name']==='Items')$column['max_length']=6000;
    }unset($column);
    $mudevsReport = $mudevsDetector->detect(['game_database' => 'MuOnline(MuDevsS21)']);
    $check($mudevsReport['profile'] === 'mudevs', 'MuOnline(MuDevsS21) database name infers the mudevs profile.');
    $check($mudevsReport['item_bytes'] === 25 && $mudevsReport['codec'] === 'mudevs-25', 'Explicit Season 21 geometry proposes the 25-byte codec.');
    $check($mudevsReport['settings']['serial']['bits'] === 32, 'Serial mapping agrees with the proposed 25-byte codec contract.');
    $check(!$mudevsReport['settings']['format_verified']&&$mudevsReport['settings']['format_evidence']===''&&$mudevsReport['settings']['codec_layout']===[],'MuDevs discovery cannot fabricate verification or attach a 32-byte layout to a 25-byte codec.');
    $check((bool)array_filter($mudevsDb->queries, static function(string $sql): bool {
        return strpos($sql, '[MuOnline(MuDevsS21)].sys.') !== false;
    }), 'MuOnline(MuDevsS21) database name is safely bracket-quoted in catalog queries.');
    $check(isset($mudevsReport['settings']['currencies']['WCOIN']), 'MuOnline(MuDevsS21) CashShopData WCoinC is auto-detected.');
    $check(isset($mudevsReport['settings']['currencies']['GOBLIN']), 'MuOnline(MuDevsS21) CashShopData GoblinPoint is auto-detected.');
    $mudevsDbDatabases = $mudevsDetector->discoverDatabases();
    $check(in_array('MuOnline(MuDevsS21)', $mudevsDbDatabases, true), 'discoverDatabases includes MuOnline(MuDevsS21).');
    $check($mudevsDbDatabases===['MuOnline(MuDevsS21)','SPK'],'Database discovery deduplicates user databases without vendor exclusions or system databases.');

    // SPK database support verification
    $spkDb = new class implements SqlConnectionInterface {
        public array $queries = [];
        public array $columns = [];
        public array $indexes = [];
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array {
            $this->queries[] = $sql;
            if (strpos($sql, 'AS data_type') !== false) return $this->columns;
            if (strpos($sql, 'sys.indexes') !== false) return $this->indexes;
            if (strpos($sql, 'sys.databases') !== false) return [['name' => 'SPK']];
            return [];
        }
        public function fetchOne(string $sql, array $params = []): ?array {
            if (strpos($sql, 'DB_NAME()') !== false) return ['engine_edition' => 3, 'database_name' => 'SPK', 'current_db' => 'SPK'];
            if (strpos($sql, 'DB_ID') !== false) return ['db_id' => 8];
            return ['engine_edition' => 3, 'database_name' => 'SPK'];
        }
        public function execute(string $sql, array $params = []): int { return 0; }
        public function transaction(callable $operation) { return $operation($this); }
    };
    $spkDb->columns = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Class', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'cLevel', 'data_type' => 'smallint', 'max_length' => 2, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 5, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'ResetCount', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'MasterResetCount', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Money', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'CtlCode', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Inventory', 'data_type' => 'varbinary', 'max_length' => 3456, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'Money', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'Items', 'data_type' => 'varbinary', 'max_length' => 3840, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'memb___id', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'bloc_code', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'sno__numb', 'data_type' => 'varchar', 'max_length' => 18, 'is_nullable' => 1, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'memb___id', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'ConnectStat', 'data_type' => 'tinyint', 'max_length' => 1, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 3, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'DisConnectTM', 'data_type' => 'datetime', 'max_length' => 8, 'is_nullable' => 1, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 23, 'scale' => 3],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 0, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'WC', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'WP', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'WG', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'RD', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AT', 'data_type' => 'int', 'max_length' => 4, 'is_nullable' => 0, 'is_identity' => 0, 'is_computed' => 0, 'precision' => 10, 'scale' => 0],
    ];
    $spkDb->indexes = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Name', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'memb___id', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_STAT', 'column_name' => 'memb___id', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
    ];
    $spkDetector = new SchemaAutoDetector($spkDb);
    $spkReport = $spkDetector->detect(['game_database' => 'SPK']);
    $check($spkReport['profile'] === 'spkmobile', 'SPK database name infers the spkmobile profile.');
    $check($spkReport['item_bytes'] === 32 && $spkReport['codec'] === 'custom-32', 'SPK detects 32-byte item width and custom-32 codec.');
    $check((bool)array_filter($spkDb->queries, static function(string $sql): bool {
        return strpos($sql, '[SPK].sys.') !== false;
    }), 'SPK database name is bracket-quoted in catalog queries.');
    $check(isset($spkReport['settings']['currencies']['RUUD']), 'SPK CashShopData RD is auto-detected as RUUD.');
    $check(isset($spkReport['settings']['currencies']['AT']), 'SPK CashShopData AT is auto-detected.');
    $spkDbDatabases = $spkDetector->discoverDatabases();
    $check(in_array('SPK', $spkDbDatabases, true), 'discoverDatabases includes SPK.');

    // Test live SPK schema with 3776-byte inventory, memb_guid primary key, and unindexed MEMB_STAT
    $spkLiveCols = $spkDb->columns;
    foreach ($spkLiveCols as &$c) {
        if ($c['table_name'] === 'Character' && $c['column_name'] === 'Inventory') {
            $c['max_length'] = 3776;
        }
    }
    unset($c);
    $spkDbLive = clone $spkDb;
    $spkDbLive->columns = $spkLiveCols;
    $spkDbLive->indexes = [
        ['schema_name' => 'dbo', 'table_name' => 'Character', 'column_name' => 'Name', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'warehouse', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
        ['schema_name' => 'dbo', 'table_name' => 'MEMB_INFO', 'column_name' => 'memb_guid', 'index_id' => 1, 'key_ordinal' => 1], // SPK PK on memb_guid
        // MEMB_STAT has NO indexes in live SPK
        ['schema_name' => 'dbo', 'table_name' => 'CashShopData', 'column_name' => 'AccountID', 'index_id' => 1, 'key_ordinal' => 1],
    ];
    $spkLiveDetector = new SchemaAutoDetector($spkDbLive);
    $spkLiveReport = $spkLiveDetector->detect(['game_database' => 'SPK']);
    $charLayout = $spkLiveReport['settings']['mappings']['character'];
    $check($charLayout['slots'] === 118 && $charLayout['offset'] === 22 && $charLayout['height'] === 12, 'SPK 3776B inventory maps to 118 slots (8x12 grid + 22 equip).');
    $check(!$spkLiveReport['settings']['format_verified']&&$spkLiveReport['settings']['format_evidence']==='','SPK metadata cannot certify a deployment item format.');
    $check(!$spkLiveReport['settings']['enabled']&&!array_filter($spkLiveReport['settings']['subsystems']),'SPK auto-detection leaves every mutation subsystem disabled.');
    $spkLiveVal = $spkLiveReport['validation'] ?? [];
    $diagChecks = [];
    foreach ($spkLiveVal['diagnostics']['checks'] ?? [] as $dc) { $diagChecks[$dc['code']] = $dc['ok']; }
    $check(!empty($diagChecks['account.unique']), 'SPK MEMB_INFO with memb_guid PK passes account.unique.');
    $check(!empty($diagChecks['status.unique']), 'SPK MEMB_STAT passes status.unique.');
    $check(!empty($diagChecks['character.binary']), 'SPK 3776B Inventory passes character.binary.');
    $check(empty($diagChecks['format.writer']), 'Unverified SPK draft does not authorize its proposed writer.');
    $check(empty($diagChecks['format.verified']), 'SPK format verification remains blocked until deployment review.');
    $check(!empty($spkLiveVal['compatible']), 'Synthetic SPK metadata can be structurally compatible while writer verification remains blocked.');

    // Exercise the real facade and settings repository, not a fake autoConfigure method.
    // Every file belongs to this temporary root; all SQL is recorded in memory.
    $persistence = new class implements SqlConnectionInterface {
        public array $columns = [];
        public array $indexes = [];
        public array $coreColumns = [];
        public array $coreIndexes = [];
        public array $versions = [];
        public array $writes = [];
        public array $audits = [];
        public ?string $stored = null;
        public bool $coreExists = false;
        public bool $active = false;
        public bool $failAudit = false;
        public bool $failTransaction = false;
        public function __construct() {
            $preset = Presets::defaults('kayito97k');
            foreach ($preset['mappings'] as $kind => $mapping) {
                if ($kind === 'ext_warehouse') continue;
                foreach ($mapping as $field => $name) {
                    if (in_array($field, ['database','schema','table','slots','width','height','offset','enabled','normal_slots'], true) || $name === null) continue;
                    $type = in_array($field, ['key','owner','personal_id'], true) ? 'varchar' : ($field === 'binary' ? 'varbinary' : ($field === 'disconnected_at' ? 'datetime' : 'int'));
                    $this->columns[] = ['schema_name'=>'dbo','table_name'=>$mapping['table'],'column_name'=>$name,'data_type'=>$type,
                        'max_length'=>$field === 'binary' ? $mapping['slots'] * 10 : ($field === 'personal_id' ? 13 : 10),
                        'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                }
                $this->indexes[] = ['schema_name'=>'dbo','table_name'=>$mapping['table'],'column_name'=>$mapping['key'],'index_id'=>1,'key_ordinal'=>1];
            }
            $types = [
                'ZendaWeb_core_migrations'=>'version:varchar checksum:char', 'ZendaWeb_core_config'=>'config_key:varchar config_value:nvarchar',
                'ZendaWeb_item_catalog_versions'=>'id:int is_active:bit', 'ZendaWeb_item_catalog'=>'id:int version_id:int width:tinyint height:tinyint item_group:tinyint item_index:smallint',
                'ZendaWeb_item_locks'=>'id:bigint account_id:varchar source_type:varchar container_key:varchar slot_index:smallint item_serial:decimal item_binary:varbinary',
                'ZendaWeb_currencies'=>'code:varchar', 'ZendaWeb_transactions'=>'id:bigint idempotency_key:varchar request_hash:char account_id:varchar status:varchar payload:nvarchar',
                'ZendaWeb_delivery_queue'=>'id:bigint transaction_id:bigint delivery_key:varchar status:varchar item_binary:varbinary payload:nvarchar',
                'ZendaWeb_recipes'=>'id:int code:varchar', 'ZendaWeb_recipe_components'=>'id:int recipe_id:int', 'ZendaWeb_audit_logs'=>'id:bigint actor_id:varchar',
            ];
            foreach ($types as $table => $fields) foreach (explode(' ', $fields) as $field) {
                [$name,$type] = explode(':', $field);
                $this->coreColumns[] = ['table_name'=>$table,'column_name'=>$name,'type_name'=>$type,'max_length'=>64,'precision'=>20,'scale'=>0];
            }
            $keys = [
                'ZendaWeb_core_migrations'=>[['version']], 'ZendaWeb_core_config'=>[['config_key']], 'ZendaWeb_item_catalog_versions'=>[['id']],
                'ZendaWeb_item_catalog'=>[['id'],['version_id','item_group','item_index']],
                'ZendaWeb_item_locks'=>[['id'],['account_id','source_type','container_key','slot_index'],['item_serial']],
                'ZendaWeb_currencies'=>[['code']], 'ZendaWeb_transactions'=>[['id'],['idempotency_key']], 'ZendaWeb_delivery_queue'=>[['id'],['delivery_key']],
                'ZendaWeb_recipes'=>[['id'],['code']], 'ZendaWeb_recipe_components'=>[['id']], 'ZendaWeb_audit_logs'=>[['id']],
            ];
            foreach ($keys as $table => $sets) foreach ($sets as $id => $fields) foreach ($fields as $ordinal => $name)
                $this->coreIndexes[] = ['table_name'=>$table,'index_id'=>$id+1,'column_name'=>$name,'key_ordinal'=>$ordinal+1,'is_disabled'=>0,'is_hypothetical'=>0,'has_filter'=>0];
        }
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return $this->active; }
        public function fetchAll(string $sql, array $params = []): array {
            if (strpos($sql, '.sys.') !== false) {
                if (strpos($sql, 'sys.indexes') !== false) return $this->indexes;
                if (strpos($sql, 'sys.columns') !== false) return $this->columns;
                return [];
            }
            if (strpos($sql, 'SELECT version,checksum') === 0) return $this->versions;
            if (strpos($sql, 'AS type_name') !== false) return $this->coreColumns;
            if (strpos($sql, 'is_hypothetical') !== false) return $this->coreIndexes;
            throw new RuntimeException('Unexpected synthetic read.');
        }
        public function fetchOne(string $sql, array $params = []): ?array {
            if (strpos($sql, 'OBJECT_ID') !== false) return ['object_id'=>$this->coreExists ? 1 : null];
            if (strpos($sql, 'SELECT config_value') === 0) return $this->stored === null ? null : ['config_value'=>$this->stored];
            if (strpos($sql, 'SERVERPROPERTY') !== false) return ['engine_edition'=>3,'database_name'=>'SyntheticGame'];
            throw new RuntimeException('Unexpected synthetic singleton read.');
        }
        public function execute(string $sql, array $params = []): int {
            if (!$this->active) throw new LogicException('Synthetic writes require their transaction owner.');
            $this->writes[] = $sql;
            if (strpos($sql, 'ZendaWeb_core_config]') !== false) $this->stored = $params['value'];
            elseif (strpos($sql, 'ZendaWeb_audit_logs]') !== false) {
                if ($this->failAudit) throw new RuntimeException('Synthetic private audit failure');
                $this->audits[] = $params;
            } else throw new RuntimeException('Unexpected synthetic write.');
            return 1;
        }
        public function transaction(callable $operation) {
            if ($this->failTransaction) throw new RuntimeException('Synthetic private transaction failure');
            if ($this->active) throw new LogicException('Nested synthetic transaction.');
            $before = [$this->stored,$this->audits];$this->active = true;
            try { return $operation($this); }
            catch (Throwable $error) { [$this->stored,$this->audits] = $before;throw $error; }
            finally { $this->active = false; }
        }
    };
    $directory = sys_get_temp_dir().'/zm-auto-configure-'.bin2hex(random_bytes(8));
    if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create owned configuration fixture.');
    try {
        $repository = new Repository($directory);
        $repository->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]);
        $makeCore = static function() use ($directory,$persistence): Bootstrap {
            return new Bootstrap(new Repository($directory),static function() use ($persistence): SqlConnectionInterface { return $persistence; },$directory);
        };
        $core = $makeCore();
        $preview = $core->autoDetect();
        $check($preview['ok'] && !$persistence->writes && !is_file($directory.'/commerce-core.json'),'Real facade auto-detect succeeds without saving configuration or executing SQL writes.');
        $saved = $core->autoConfigure('Owner','127.0.0.1');
        $fresh = $makeCore()->settings();
        $check($fresh === $saved['settings'] && !$fresh['enabled'] && !array_filter($fresh['subsystems']) && !$fresh['format_verified'],'Auto-configure persists its disabled draft before migrations and a fresh facade loads it.');
        $check(!$persistence->writes && $saved['migrated'] === [],'Saving a draft before migrations performs no SQL mutation or automatic schema creation.');

        // A writable metadata connection does not establish configuration write access.
        $before = file_get_contents($directory.'/commerce-core.json');
        unlink($directory.'/commerce-core.json.lock');mkdir($directory.'/commerce-core.json.lock',0700);
        $check($core->autoDetect()['ok'],'Metadata compatibility can remain successful when the configuration save path is unavailable.');
        try { $core->autoConfigure('Owner','127.0.0.1');$check(false,'Unavailable configuration path must reject a draft save.'); }
        catch (DomainException $error) {
            $check(strpos($error->getMessage(),'disabled draft could not be saved') !== false && strpos($error->getMessage(),$directory) === false && $error->getPrevious() !== null,'Auto-configure identifies the failed save stage with safe permission guidance and retains its internal cause.');
        }
        $check(file_get_contents($directory.'/commerce-core.json') === $before,'A failed pre-migration save preserves the previous draft.');
        rmdir($directory.'/commerce-core.json.lock');

        $persistence->coreExists = true;
        $check($core->autoDetect()['ok'],'Native mapping compatibility is separate from pending Commerce Core migrations.');
        try { $core->autoConfigure('Owner','127.0.0.1');$check(false,'Partial Core installation must reject database persistence.'); }
        catch (DomainException $error) { $check(strpos($error->getMessage(),'matching Commerce Core migrations') !== false,'Pending Core migrations provide the precise readiness error without bypassing audited persistence.'); }
        $check(!$persistence->writes,'Incomplete Core migrations cannot trigger settings or audit writes.');
        foreach ((new Migrator($persistence))->plan() as $migration) $persistence->versions[] = ['version'=>$migration['version'],'checksum'=>$migration['checksum']];
        $saved = $core->autoConfigure('Owner','127.0.0.1');
        $check(count($persistence->audits) === 1 && $makeCore()->settings() === $saved['settings'],'An installed Core saves settings and mandatory audit on one transaction and reloads its exact draft.');
        $persistence->failAudit = true;$stored = $persistence->stored;
        try { $core->autoConfigure('Owner','127.0.0.1');$check(false,'Audit failure must reject an installed draft save.'); }
        catch (DomainException $error) { $check(strpos($error->getMessage(),'disabled draft could not be saved') !== false && strpos($error->getMessage(),'private') === false,'Database persistence errors identify the save stage without exposing driver or audit text.'); }
        $check($persistence->stored === $stored && count($persistence->audits) === 1 && !$persistence->active,'Failed settings audit rolls back the database draft and releases its transaction.');
        $persistence->failAudit = false;$persistence->failTransaction = true;
        try { $core->autoConfigure('Owner','127.0.0.1',true);$check(false,'Migration transport failure must reject configuration.'); }
        catch (DomainException $error) { $check(strpos($error->getMessage(),'could not apply the Commerce Core migrations') !== false && strpos($error->getMessage(),'private') === false,'Optional migration failures have distinct safe setup guidance.'); }
    } finally {
        foreach (['webengine.json','webengine.json.lock','commerce-core.json','commerce-core.json.lock'] as $name) {
            $path = $directory.'/'.$name;
            if (is_file($path)) unlink($path);
            elseif (is_dir($path)) rmdir($path);
        }
        rmdir($directory);
    }
};
