<?php
declare(strict_types=1);
/**
 * Warehouse adoption: an activated draft that names the warehouse containers
 * owns them, so a storage read and a storage write address the reviewed
 * table, the reviewed columns and the reviewed connection.
 *
 * The warehouse containers have no runtime constant, so the draft names them
 * explicitly. A draft that names no container keeps the discovered
 * containers, and the discovery keeps measuring the database without deciding
 * the names. A reviewed column that was never measured has no evidence, so the
 * write gate stays closed.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalStorageEngine;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;

/** A recording database double for the storage read path. */
final class OmniDragonWarehouseMockDb extends \dB
{
    public array $queries = [];
    public array $singleResults = [];

    public function __construct()
    {
        $this->ok = true;
        $this->dead = false;
    }

    public function fetchOneOrFail($sql, array $params = [])
    {
        $this->queries[] = ['sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->singleResults, true) as $pattern => $result) {
            if (strpos((string)$sql, $pattern) !== false) {
                return is_callable($result) ? $result($sql, $params) : $result;
            }
        }
        return null;
    }

    public function fetchAllOrFail($sql, array $params = [])
    {
        $this->queries[] = ['sql' => (string)$sql, 'params' => $params];
        return [];
    }

    public function executeOrFail($sql, array $params = [])
    {
        $this->queries[] = ['sql' => (string)$sql, 'params' => $params];
        return 1;
    }
}

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

/** The synthetic deployment every mode reads. */
$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
    'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '',
    'SQL_PDO_DRIVER' => 3];

/**
 * A reviewed draft contract.
 *
 * The warehouse containers have no runtime constant, so the draft names their
 * table and their roles explicitly by catalog keys. The character container
 * keeps the shared vocabulary, because the character table has a runtime
 * constant.
 */
$draftContract = static function (array $settings, string $declaration) use (&$checks): array {
    $mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret',
        '_CLMN_MEMBID_' => 'MemberId', '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected',
        '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero',
        '_TBL_WH_' => 'Draft_Warehouse', '_CLMN_WH_ACCOUNT_' => 'DraftAccount',
        '_CLMN_WH_ITEMS_' => 'DraftItems', '_CLMN_WH_MONEY_' => 'DraftMoney',
        '_CLMN_WH_PASSWORD_' => 'DraftPassword',
        '_TBL_EXWH_' => 'Draft_ExtWarehouse', '_CLMN_EXWH_ACCOUNT_' => 'DraftExtAccount',
        '_CLMN_EXWH_ITEMS_' => 'DraftExtItems', '_CLMN_EXWH_MONEY_' => 'DraftExtMoney',
        '_CLMN_EXWH_NUMBER_' => 'DraftExtNumber'];
    $group = static function (string $key, string $label, string $connection, array $columns): array {
        $owned = [];
        foreach ($columns as $column) $owned[$column] = ['label' => $column];
        return ['label' => $label, 'connection' => $connection, 'table' => ['key' => $key], 'columns' => $owned];
    };
    $catalog = [
        $group('_TBL_MI_', 'account', 'Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']),
        $group('_TBL_MS_', 'session', 'Me_MuOnline', ['_CLMN_CONNSTAT_']),
        $group('_TBL_CHR_', 'character', 'MuOnline', ['_CLMN_CHR_NAME_']),
        $group('_TBL_WH_', 'warehouse', 'MuOnline', ['_CLMN_WH_ACCOUNT_', '_CLMN_WH_ITEMS_', '_CLMN_WH_MONEY_', '_CLMN_WH_PASSWORD_']),
        $group('_TBL_EXWH_', 'ext_warehouse', 'MuOnline', ['_CLMN_EXWH_ACCOUNT_', '_CLMN_EXWH_ITEMS_', '_CLMN_EXWH_MONEY_', '_CLMN_EXWH_NUMBER_']),
    ];
    $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings,
        'catalog' => $catalog,
        'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
        'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1],
        'gens_rank_mode' => 'ordinal'];
    if ($declaration === 'containers') {
        $contract['storage'] = ['version' => 1, 'containers' => [
            'warehouse' => ['table' => '_TBL_WH_', 'account_id' => '_CLMN_WH_ACCOUNT_',
                'items' => '_CLMN_WH_ITEMS_', 'money' => '_CLMN_WH_MONEY_', 'password' => '_CLMN_WH_PASSWORD_'],
            'ext_warehouse' => ['table' => '_TBL_EXWH_', 'account_id' => '_CLMN_EXWH_ACCOUNT_',
                'items' => '_CLMN_EXWH_ITEMS_', 'money' => '_CLMN_EXWH_MONEY_', 'vault_number' => '_CLMN_EXWH_NUMBER_'],
        ]];
    } elseif ($declaration === 'foreign') {
        // The declared payload column belongs to another catalog group.
        $contract['storage'] = ['version' => 1, 'containers' => [
            'warehouse' => ['table' => '_TBL_WH_', 'account_id' => '_CLMN_WH_ACCOUNT_', 'items' => '_CLMN_CHR_NAME_'],
        ]];
    } elseif ($declaration === 'incomplete') {
        // The declared container does not name the role it cannot work without.
        $contract['storage'] = ['version' => 1, 'containers' => [
            'warehouse' => ['table' => '_TBL_WH_', 'account_id' => '_CLMN_WH_ACCOUNT_'],
        ]];
    }
    return $contract;
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft-plain', 'draft-declared', 'draft-measured', 'draft-invalid'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated warehouse adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft warehouse adoption checks across five isolated authorities. Synthetic mapping and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft-plain', 'draft-declared', 'draft-measured', 'draft-invalid'], true)) {
    throw new RuntimeException('Unknown warehouse adoption mode.');
}

$directory = sys_get_temp_dir() . '/omni-warehouse-adoption-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $contract = null;
    if ($mode === 'legacy') {
        $repository->save('webengine', $settings);
    } else {
        $declaration = $mode === 'draft-plain' ? 'none' : ($mode === 'draft-invalid' ? 'foreign' : 'containers');
        $contract = $draftContract($settings, $declaration);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        if ($mode === 'draft-invalid') {
            // A declaration that names a column of another catalog group is
            // refused before the draft can be activated.
            $reject(static fn() => (new AutoDraftRuntime($repository))->load(),
                'A declaration that names a column of another group is refused.');
            $check(PublishedAuthority::storage() === null, 'A refused declaration publishes no storage authority.');
            // A container that does not name the role it cannot work without
            // is refused as well.
            $incomplete = $draftContract($settings, 'incomplete');
            $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $incomplete]]));
            $reject(static fn() => (new AutoDraftRuntime($repository))->load(),
                'A container that does not name its required roles is refused.');
            echo 'PASS: ' . $checks . ' warehouse adoption checks. Synthetic mapping and no database.' . PHP_EOL;
            exit;
        }
        // The activated draft publishes its reviewed decisions, including the
        // storage containers it names.
        (new AutoDraftRuntime($repository))->load();
    }

    $game = new OmniDragonWarehouseMockDb();
    $account = new OmniDragonWarehouseMockDb();
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($game, $account): \dB {
        return $logical === 'Me_MuOnline' ? $account : $game;
    });

    // The discovery inference: another table, another column and another
    // connection for the warehouse containers.
    $column = static fn(string $name, string $type, ?int $length = null): array => [
        'status' => 'matched', 'column' => $name, 'data_type' => $type, 'max_length' => $length,
    ];
    // The discovery measures the reviewed identifiers only in the measured
    // mode. In the declared mode it measured another table, so the reviewed
    // column has no evidence at all.
    $measured = $mode === 'draft-measured';
    $warehouseTable = $measured ? 'Draft_Warehouse' : 'Discovered_Warehouse';
    $itemsColumn = $measured ? 'DraftItems' : 'DiscoveredItems';
    $mapping = ['domains' => [
        'warehouse' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => $warehouseTable,
            'columns' => ['account_id' => $column($measured ? 'DraftAccount' : 'DiscoveredAccount', 'nvarchar', 10),
                'items' => $column($itemsColumn, 'varbinary', 3840),
                'money' => $column($measured ? 'DraftMoney' : 'DiscoveredMoney', 'int', 4),
                'password' => $column($measured ? 'DraftPassword' : 'DiscoveredPassword', 'int', 4)]],
        'ext_warehouse' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_ExtWarehouse',
            'columns' => ['account_id' => $column('DiscoveredExtAccount', 'nvarchar', 10),
                'items' => $column('DiscoveredExtItems', 'varbinary', 3840),
                'money' => $column('DiscoveredExtMoney', 'int', 4),
                'vault_number' => $column('DiscoveredExtNumber', 'int', 4)]],
    ], 'constants' => []];

    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(['item_format' => [
        'item_bytes' => 16, 'codec_family' => 'muemu-16', 'inventory_bytes' => 3776,
        'warehouse_bytes' => 3840, 'layout_id' => null]]));
    $engine = $sdk->storage();

    $row = ['id_val' => 'tester', 'account_id' => 'tester', 'money' => 500, 'vault_pw' => 0,
        'hex_blob' => strtoupper(bin2hex(str_repeat("\xFF", 3840)))];
    $game->singleResults = ['FROM [Discovered_Warehouse]' => $row, 'FROM [Draft_Warehouse]' => $row,
        'FROM [Discovered_ExtWarehouse]' => $row, 'FROM [Draft_ExtWarehouse]' => $row];
    $account->singleResults = $game->singleResults;

    $lastSql = static function (OmniDragonWarehouseMockDb $db): string {
        $queries = $db->queries;
        $last = end($queries);
        return (string)($last['sql'] ?? '');
    };
    $resolveSpec = static function (UniversalStorageEngine $storage, string $type): array {
        $method = new ReflectionMethod(UniversalStorageEngine::class, 'resolveContainerSpec');
        $method->setAccessible(true);
        return $method->invoke($storage, ['type' => $type, 'account' => 'tester']);
    };
    $writeGate = static function (UniversalStorageEngine $storage, array $spec): void {
        $method = new ReflectionMethod(UniversalStorageEngine::class, 'assertContainerWritable');
        $method->setAccessible(true);
        $method->invoke($storage, 'tester', $spec);
    };

    $warehouse = $engine->getAccountWarehouse('tester');
    $check(is_array($warehouse), 'The warehouse container resolves and reads.');
    $warehouseSql = $lastSql(count($account->queries) > 0 ? $account : $game);
    $spec = $resolveSpec($engine, 'warehouse');

    if ($mode === 'legacy') {
        $check(strpos($warehouseSql, '[Discovered_Warehouse]') !== false,
            'A legacy installation reads the discovered warehouse table.');
        $check(strpos($warehouseSql, 'Draft_') === false,
            'A legacy installation never resolves a drafted identifier.');
        $check(count($account->queries) === 1 && count($game->queries) === 0,
            'A legacy installation reads the discovered connection.');
        $check(($spec['authority'] ?? '') === 'discovery',
            'A legacy installation keeps the discovery as the container authority.');
        $check(($spec['geometry']['status'] ?? '') === 'verified',
            'A legacy installation keeps the measured column geometry.');
        $writeGate($engine, $spec);
        $check(true, 'A legacy installation keeps the discovered write ownership.');
    } elseif ($mode === 'draft-plain') {
        // The draft says nothing about the warehouse containers, so they keep
        // the discovery exactly as they were.
        $check(PublishedAuthority::storage() === null,
            'A draft that names no storage container publishes no storage authority.');
        $check(strpos($warehouseSql, '[Discovered_Warehouse]') !== false,
            'A draft that names no storage container keeps the discovered warehouse table.');
        $check(strpos($warehouseSql, 'Draft_') === false,
            'A draft that names no storage container never resolves a drafted identifier.');
        $check(($spec['authority'] ?? '') === 'discovery',
            'A draft that names no storage container keeps the discovery as its authority.');
    } elseif ($mode === 'draft-declared') {
        $published = PublishedAuthority::storage();
        $check(is_array($published), 'The activated draft publishes the reviewed storage authority.');
        $check(($published['containers']['warehouse']['table'] ?? '') === 'Draft_Warehouse'
            && ($published['containers']['warehouse']['columns']['items'] ?? '') === 'DraftItems',
            'The published storage authority names the reviewed table and the reviewed payload column.');
        $check(strpos($warehouseSql, '[Draft_Warehouse]') !== false,
            'The draft owns the warehouse table a storage read addresses.');
        $check(strpos($warehouseSql, '[DraftItems]') !== false,
            'The draft owns the warehouse column a storage read addresses.');
        $check(strpos($warehouseSql, 'Discovered_') === false,
            'No discovered identifier survives in a drafted warehouse container.');
        $check(count($game->queries) === 1 && count($account->queries) === 0,
            'The draft owns the connection a storage read addresses.');
        $check(($spec['authority'] ?? '') === 'draft',
            'The draft is the container authority for the container it names.');
        // The discovery never measured the reviewed column, so the geometry
        // stays unverified and the write path stays closed.
        $check(($spec['geometry']['status'] ?? '') !== 'verified',
            'A reviewed column that was never measured keeps the geometry unverified.');
        $check(($warehouse['write_ready'] ?? true) === false,
            'A reviewed column that was never measured keeps the write path closed.');
        $reject(static fn() => $writeGate($engine, $spec),
            'A drafted warehouse without measured evidence refuses the write.');

        // The extended warehouse is named by the same declaration.
        $extended = $engine->getExtendedWarehouse('tester', 1);
        $check(is_array($extended), 'The extended warehouse container resolves and reads.');
        $extendedSql = $lastSql($game);
        $check(strpos($extendedSql, '[Draft_ExtWarehouse]') !== false,
            'The draft owns the extended warehouse table a storage read addresses.');
        $check(strpos($extendedSql, '[DraftExtNumber]') !== false,
            'The draft owns the extended warehouse vault column a storage read addresses.');
    } else {
        // The discovery measured the reviewed column in the reviewed table,
        // so the geometry stays verified and the write path stays open.
        $check(strpos($warehouseSql, '[Draft_Warehouse]') !== false,
            'A reviewed warehouse still reads the reviewed table.');
        $check(($spec['authority'] ?? '') === 'draft',
            'The draft is the container authority for the container it names.');
        $check(($spec['geometry']['status'] ?? '') === 'verified',
            'The measured reviewed column keeps the geometry verified.');
        $writeGate($engine, $spec);
        $check(true, 'A reviewed container with measured evidence keeps the write path open.');
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . ' warehouse adoption checks in the ' . $mode . ' authority. Synthetic mapping and no database.' . PHP_EOL;
