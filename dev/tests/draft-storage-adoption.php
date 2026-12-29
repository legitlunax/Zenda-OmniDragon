<?php
declare(strict_types=1);
/**
 * Storage adoption: an activated draft owns the character storage container,
 * so a storage read and a storage write address the reviewed table and
 * columns. The discovery keeps measuring the database and no longer decides
 * the names.
 *
 * A container the draft cannot name completely stays with the discovery, and
 * a reviewed column that was never measured has no evidence, so the write
 * gate stays closed. The write gate is inspected directly, because a complete
 * write needs a live transaction and a proven offline account; the read path
 * runs against a recording database double.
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

/** A recording database double for the storage read path. */
final class OmniDragonStorageMockDb extends \dB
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

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft', 'draft-measured', 'draft-mixed', 'draft-partial'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated storage adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft storage adoption checks across five isolated authorities. Synthetic mapping and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'draft-measured', 'draft-mixed', 'draft-partial'], true)) {
    throw new RuntimeException('Unknown storage adoption mode.');
}

// The reviewed mapping an activated draft publishes. The values are the
// runtime constants of the published contract.
if ($mode === 'draft') {
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('_TBL_CHR_', 'Draft_Heroes');
    define('_CLMN_CHR_NAME_', 'DraftHero');
    define('_CLMN_CHR_ACCID_', 'DraftAccount');
    define('_CLMN_CHR_INV_', 'DraftInventory');
    define('_CLMN_CHR_ZEN_', 'DraftZen');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_CHR_' => 'MuOnline']);
} elseif ($mode === 'draft-measured') {
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('_TBL_CHR_', 'Discovered_Heroes');
    define('_CLMN_CHR_NAME_', 'DiscoveredHero');
    define('_CLMN_CHR_ACCID_', 'DiscoveredAccount');
    define('_CLMN_CHR_INV_', 'DiscoveredInventory');
    define('_CLMN_CHR_ZEN_', 'DiscoveredZen');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_CHR_' => 'Me_MuOnline']);
} elseif ($mode === 'draft-mixed') {
    // The draft reviews the same table, corrects the identity column and
    // keeps the measured payload column.
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('_TBL_CHR_', 'Discovered_Heroes');
    define('_CLMN_CHR_NAME_', 'DraftHero');
    define('_CLMN_CHR_ACCID_', 'DiscoveredAccount');
    define('_CLMN_CHR_INV_', 'DiscoveredInventory');
    define('_CLMN_CHR_ZEN_', 'DiscoveredZen');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_CHR_' => 'Me_MuOnline']);
} elseif ($mode === 'draft-partial') {
    // The draft reviews the table and the identity columns but not the
    // payload column, so it does not own the container.
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('_TBL_CHR_', 'Draft_Heroes');
    define('_CLMN_CHR_NAME_', 'DraftHero');
    define('_CLMN_CHR_ACCID_', 'DraftAccount');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_CHR_' => 'MuOnline']);
}

// Explicit reviewed membership, matching AutoDraftRuntime publication.
if (defined('WEBENGINE_GAME_AUTHORITY') && WEBENGINE_GAME_AUTHORITY === 'draft') {
    $published = [];
    foreach (['_CLMN_CHR_ACCID_', '_CLMN_CHR_INV_', '_CLMN_CHR_NAME_', '_CLMN_CHR_ZEN_', '_TBL_CHR_'] as $key) if (defined($key)) $published[$key] = constant($key);
    define('WEBENGINE_GAME_MAPPINGS', $published);
}

$directory = sys_get_temp_dir() . '/omni-storage-adoption-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433,
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);

    $game = new OmniDragonStorageMockDb();
    $account = new OmniDragonStorageMockDb();
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($game, $account): \dB {
        return $logical === 'Me_MuOnline' ? $account : $game;
    });

    // The discovery inference: another table, another identity column and
    // another connection for the character domain.
    $column = static fn(string $name, string $type, ?int $length = null): array => [
        'status' => 'matched', 'column' => $name, 'data_type' => $type, 'max_length' => $length,
    ];
    $mapping = ['domains' => [
        'character' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Heroes',
            'columns' => ['name' => $column('DiscoveredHero', 'nvarchar', 10),
                'account_id' => $column('DiscoveredAccount', 'nvarchar', 10),
                'inventory' => $column('DiscoveredInventory', 'varbinary', 3776),
                'zen' => $column('DiscoveredZen', 'int', 4)]],
        'warehouse' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_Warehouse',
            'columns' => ['account_id' => $column('DiscoveredAccount', 'nvarchar', 10),
                'items' => $column('DiscoveredItems', 'varbinary', 3840),
                'money' => $column('DiscoveredMoney', 'int', 4),
                'password' => $column('DiscoveredPassword', 'int', 4)]],
    ], 'constants' => []];

    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(['item_format' => [
        'item_bytes' => 16, 'codec_family' => 'muemu-16', 'inventory_bytes' => 3776,
        'warehouse_bytes' => 3840, 'layout_id' => null]]));
    $engine = $sdk->storage();

    $row = ['id_val' => 'Hero', 'account_id' => 'tester', 'money' => 500, 'vault_pw' => 0,
        'hex_blob' => strtoupper(bin2hex(str_repeat("\xFF", 3776)))];
    $game->singleResults = ['FROM [Discovered_Warehouse]' => $row, 'FROM [Draft_Warehouse]' => $row,
        'FROM [Discovered_Heroes]' => $row, 'FROM [Draft_Heroes]' => $row];
    $account->singleResults = $game->singleResults;

    $lastSql = static function (OmniDragonStorageMockDb $db): string {
        $queries = $db->queries;
        $last = end($queries);
        return (string)($last['sql'] ?? '');
    };
    $resolveSpec = static function (UniversalStorageEngine $storage): array {
        $method = new ReflectionMethod(UniversalStorageEngine::class, 'resolveContainerSpec');
        $method->setAccessible(true);
        return $method->invoke($storage, ['type' => 'inventory', 'character' => 'Hero', 'account' => 'tester']);
    };
    $writeGate = static function (UniversalStorageEngine $storage, array $spec): void {
        $method = new ReflectionMethod(UniversalStorageEngine::class, 'assertContainerWritable');
        $method->setAccessible(true);
        $method->invoke($storage, 'tester', $spec);
    };

    $inventory = $engine->getCharacterInventory('Hero', 'tester');
    $check(is_array($inventory), 'The character container resolves and reads.');
    $characterSql = $lastSql(count($account->queries) > 0 ? $account : $game);
    $spec = $resolveSpec($engine);

    if ($mode === 'legacy') {
        $check(strpos($characterSql, '[Discovered_Heroes]') !== false,
            'A legacy installation reads the discovered character table.');
        $check(strpos($characterSql, '[DiscoveredHero]') !== false,
            'A legacy installation reads the discovered character column.');
        $check(strpos($characterSql, 'Draft_') === false,
            'A legacy installation never resolves a drafted identifier.');
        $check(count($account->queries) === 1 && count($game->queries) === 0,
            'A legacy installation reads the discovered connection.');
        $check(($spec['authority'] ?? '') === 'discovery',
            'A legacy installation keeps the discovery as the container authority.');
        $check(($spec['geometry']['status'] ?? '') === 'verified',
            'A legacy installation keeps the measured column geometry.');
        $writeGate($engine, $spec);
        $check(true, 'A legacy installation keeps the discovered write ownership.');
    } elseif ($mode === 'draft') {
        $check(strpos($characterSql, '[Draft_Heroes]') !== false,
            'The draft owns the character table a storage read addresses.');
        $check(strpos($characterSql, '[DraftHero]') !== false,
            'The draft owns the character column a storage read addresses.');
        $check(strpos($characterSql, 'Discovered_') === false,
            'No discovered identifier survives in a drafted container.');
        $check(count($game->queries) === 1 && count($account->queries) === 0,
            'The draft owns the connection a storage read addresses.');
        $check(($spec['authority'] ?? '') === 'draft',
            'The draft is the container authority for the container it maps.');
        $check(($spec['geometry']['status'] ?? '') !== 'verified',
            'A reviewed column that was never measured keeps the geometry unverified.');
        $check(($inventory['write_ready'] ?? true) === false,
            'A reviewed column that was never measured keeps the write path closed.');
        $reject(static fn() => $writeGate($engine, $spec),
            'A drafted container without measured evidence refuses the write.');
    } elseif ($mode === 'draft-measured') {
        $check(strpos($characterSql, '[Discovered_Heroes]') !== false,
            'A reviewed container reads the reviewed table.');
        $check(($spec['authority'] ?? '') === 'draft',
            'The draft is the container authority for the container it maps.');
        $check(($spec['geometry']['status'] ?? '') === 'verified',
            'The measured column keeps the geometry verified.');
        $writeGate($engine, $spec);
        $check(true, 'A reviewed container with measured evidence keeps the write path open.');
    } elseif ($mode === 'draft-mixed') {
        $check(strpos($characterSql, '[DraftHero]') !== false,
            'A reviewed correction reaches the storage read.');
        $check(strpos($characterSql, '[DiscoveredInventory]') !== false,
            'The measured payload column reaches the storage read.');
        $check(($spec['geometry']['status'] ?? '') === 'verified',
            'The measured payload column keeps the geometry verified.');
        $reject(static fn() => $writeGate($engine, $spec),
            'A reviewed column without measured evidence refuses the write.');
    } elseif ($mode === 'draft-partial') {
        $check(strpos($characterSql, '[Discovered_Heroes]') !== false,
            'A draft that cannot name the container keeps the discovered table.');
        $check(strpos($characterSql, 'Draft_') === false,
            'A partially reviewed container is never mixed with the draft.');
        $check(($spec['authority'] ?? '') === 'discovery',
            'A partially reviewed container keeps the discovery as its authority.');
        $writeGate($engine, $spec);
        $check(true, 'A partially reviewed container keeps the discovered write ownership.');
    }

    // A container the draft cannot name keeps the discovery, under every
    // authority.
    $engine->getAccountWarehouse('tester');
    $warehouseSql = $lastSql($game);
    $check(strpos($warehouseSql, '[Discovered_Warehouse]') !== false,
        'A container the draft cannot name keeps the discovered table.');
    $check(strpos($warehouseSql, 'Draft_Warehouse') === false,
        'No drafted identifier reaches a container the draft cannot name.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " storage adoption checks in the " . $mode . " authority. Synthetic mapping and no database.\n";
