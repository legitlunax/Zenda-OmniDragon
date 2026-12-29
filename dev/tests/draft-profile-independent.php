<?php
declare(strict_types=1);
/**
 * Profile independence: the affected operations run with the profile lookup
 * unavailable.
 *
 * The activated draft is the sole compatibility authority, so the operations
 * it owns must not need a server profile. The profile authority classes are
 * trapped in the autoloader: an operation that resolves a decision from the
 * profile, from the profile catalog or from the discovery scanner fails the
 * process instead of answering.
 *
 * The configuration has no server profile at all - no selection, no stored
 * profile and no compatibility registry - and the draft publishes renamed
 * identifiers, so a resolved identifier can only come from the draft.
 *
 * Synthetic configuration and a recording database double only: no installed
 * SQL Server, no installed configuration, no HTTP and no activation.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Game\RankingPresets;
use WebEngine\Backend\Game\ReadService;
use WebEngine\Backend\Kernel;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every mode runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['operations', 'grace'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated profile independence mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft profile independence checks across two isolated modes. Synthetic configuration and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['operations', 'grace'], true)) throw new RuntimeException('Unknown profile independence mode.');

/**
 * The profile authority. An affected operation must never need it.
 *
 * The legacy feature table is not trapped: under a draft it only reads the
 * published capabilities, which are the draft's own decisions.
 */
$trap = static function (string $class): void {
    if (in_array($class, [
        'WebEngine\\Backend\\Game\\ServerModes',
        'WebEngine\\Backend\\Game\\UniversalDraftCreator',
        'WebEngine\\Backend\\Database\\Universal\\UniversalDatabaseManager',
        'WebEngine\\Backend\\Database\\Universal\\DiscoveryEngine',
    ], true)) throw new LogicException('Forbidden profile lookup: ' . $class);
};
spl_autoload_register($trap, true, true);

/** A recording database double for the data paths. */
final class OmniDragonProfileIndependentMockDb extends \dB
{
    public array $queries = [];
    public array $allResults = [];
    public array $oneResults = [];

    public function __construct()
    {
        $this->ok = true;
        $this->dead = false;
    }

    public function fetchAllOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'all', 'sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->allResults, true) as $pattern => $rows) {
            if (strpos((string)$sql, $pattern) !== false) return $rows;
        }
        return [];
    }

    public function fetchOneOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'one', 'sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->oneResults, true) as $pattern => $row) {
            if (strpos((string)$sql, $pattern) !== false) return $row;
        }
        $rows = $this->fetchAllOrFail($sql, $params);
        return $rows[0] ?? null;
    }

    public function executeOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'exec', 'sql' => (string)$sql, 'params' => $params];
        return 1;
    }

    public function transaction(callable $operation)
    {
        return $operation($this);
    }
}

$directory = sys_get_temp_dir() . '/omni-profile-independent-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    // The deployment names no server profile at all: the legacy selection,
    // the stored profile records and the compatibility registry are absent.
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10];

    // The reviewed mapping the activated draft publishes. Every value is
    // renamed, so an identifier that resolves to a profile constant can never
    // be mistaken for a drafted one.
    $mappings = [
        '_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
        '_CLMN_MEMBID_' => 'DraftMemberId',
        // The grace mode renames the measured status table, so the
        // disconnect grace can no longer be proven for the write.
        '_TBL_MS_' => $mode === 'grace' ? 'Draft_Renamed_Status' : 'Draft_Status',
        '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
        '_CLMN_CONNSTAT_' => 'DraftConnectStat', '_TBL_AC_' => 'Draft_AccountCharacters',
        '_CLMN_AC_ID_' => 'DraftAccountCharacterId', '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero',
        '_CLMN_CHR_ACCID_' => 'DraftAccount', '_CLMN_CHR_CLASS_' => 'DraftClass', '_CLMN_CHR_LVL_' => 'DraftLevel',
        '_CLMN_CHR_RSTS_' => 'DraftResets', '_CLMN_CHR_ZEN_' => 'DraftZen', '_CLMN_CHR_INV_' => 'DraftInventory',
        '_CLMN_CHR_STAT_STR_' => 'DraftStrength', '_TBL_WH_' => 'Draft_Warehouse',
        '_CLMN_WH_ACCOUNT_ID_' => 'DraftVaultAccount', '_CLMN_WH_ITEMS_' => 'DraftVaultItems',
        '_CLMN_WH_MONEY_' => 'DraftVaultMoney', '_CLMN_WH_PASSWORD_' => 'DraftVaultPassword',
    ];
    $groups = [
        '_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']],
        '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_MS_MEMBID_', '_CLMN_CONNSTAT_']],
        '_TBL_AC_' => ['Me_MuOnline', ['_CLMN_AC_ID_']],
        '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_',
            '_CLMN_CHR_RSTS_', '_CLMN_CHR_ZEN_', '_CLMN_CHR_INV_', '_CLMN_CHR_STAT_STR_']],
        '_TBL_WH_' => ['MuOnline', ['_CLMN_WH_ACCOUNT_ID_', '_CLMN_WH_ITEMS_', '_CLMN_WH_MONEY_', '_CLMN_WH_PASSWORD_']],
    ];
    $catalog = [];
    foreach ($groups as $table=>$group) {
        $columns = [];
        foreach ($group[1] as $key) $columns[$key] = ['label'=>$key];
        $catalog[$table] = ['label'=>$table, 'connection'=>$group[0], 'table'=>['key'=>$table], 'columns'=>$columns];
    }
    $capabilities = ['resets' => true, 'gens' => false, 'master_progression' => false, 'leadership' => false];
    $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
        'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
        'content' => ['character_class' => [0 => ['Class 0']]], 'capabilities' => $capabilities,
        'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal',
        'storage' => ['version' => 1, 'containers' => ['warehouse' => [
            'table' => '_TBL_WH_', 'account_id' => '_CLMN_WH_ACCOUNT_ID_', 'items' => '_CLMN_WH_ITEMS_',
            'money' => '_CLMN_WH_MONEY_', 'password' => '_CLMN_WH_PASSWORD_']]]];
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));

    // The profile authority is genuinely unavailable in this process.
    $stored = $repository->json('webengine');
    $check(!isset($stored['server_files']), 'The configuration names no server profile.');
    $check(!isset($stored['server_modes']), 'The configuration keeps no stored server profile.');
    try {
        new \WebEngine\Backend\Game\ServerModes($root, $repository, []);
        throw new RuntimeException('The profile authority was reachable.');
    } catch (LogicException $error) {
        $check(strpos($error->getMessage(), 'Forbidden profile lookup') !== false,
            'The profile authority cannot be reached in this process.');
    }

    // The runtime publishes the draft, and only the draft.
    $kernel = new Kernel($directory, $repository);
    $content = $kernel->loadGameConfiguration();
    $check(PublishedAuthority::isDraft(), 'The activated draft is the published authority.');
    $check(constant('_TBL_CHR_') === 'Draft_Heroes', 'The draft publishes the character table.');
    $check(constant('_TBL_WH_') === 'Draft_Warehouse', 'The draft publishes the warehouse table.');
    $check(constant('_TBL_MS_') === $mappings['_TBL_MS_'], 'The draft publishes the status table.');
    $check(constant('_CLMN_CHR_NAME_') === 'DraftHero', 'The draft publishes the character name column.');
    $check($content === $contract['content'], 'The draft publishes the display content.');

    // Without the activated draft the runtime would reach the profile
    // authority, which this process does not have. The trap proves it.
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['draft' => $contract]]));
    $fallback = '';
    try { (new Kernel($directory, $repository))->loadGameConfiguration(); }
    catch (LogicException $error) { $fallback = $error->getMessage(); }
    $check(strpos($fallback, 'Forbidden profile lookup') !== false,
        'Without an activated draft the runtime reaches the profile authority.');
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));

    $game = new OmniDragonProfileIndependentMockDb();
    $account = new OmniDragonProfileIndependentMockDb();
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($game, $account): \dB {
        return $logical === 'Me_MuOnline' ? $account : $game;
    });

    // The discovery measurement: other tables and other columns. It is
    // evidence about the schema, never a second answer to an identifier.
    $column = static fn(string $name, string $type = 'int', ?int $length = 4): array => [
        'status' => 'matched', 'column' => $name, 'data_type' => $type, 'max_length' => $length];
    $mapping = ['domains' => [
        'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Logins',
            'schema' => 'dbo', 'database' => 'FixtureAccount',
            'columns' => ['username' => $column('DiscoveredLogin', 'varchar', 10)]],
        // The disconnect grace is a measurement, so it belongs to the table
        // the status read addresses. The draft reviewed the measured table,
        // so the measurement still applies.
        'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Draft_Status',
            'schema' => 'dbo', 'database' => 'FixtureAccount',
            'columns' => ['account_id' => $column('DraftStatusAccount', 'varchar', 10),
                'connect_stat' => $column('DraftConnectStat'), 'disconnected_at' => $column('DisconnectedAt')]],
        'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_Heroes',
            'schema' => 'dbo', 'database' => 'FixtureGame',
            'columns' => ['name' => $column('DiscoveredHero', 'varchar', 10),
                'account_id' => $column('DiscoveredAccount', 'varchar', 10),
                'class' => $column('DiscoveredClass'), 'level' => $column('DiscoveredLevel'),
                'resets' => $column('DiscoveredResets'), 'zen' => $column('DiscoveredZen'),
                'inventory' => $column('DiscoveredInventory', 'varbinary', 3776),
                'strength' => $column('DiscoveredStrength')]],
        'warehouse' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_Warehouse',
            'schema' => 'dbo', 'database' => 'FixtureGame',
            'columns' => ['account_id' => $column('DiscoveredVaultAccount', 'varchar', 10),
                'items' => $column('DiscoveredVaultItems', 'varbinary', 1920),
                'money' => $column('DiscoveredVaultMoney'), 'password' => $column('DiscoveredVaultPassword')]],
    ], 'constants' => [], 'currencies' => [], 'offline_systems' => []];

    $rows = ['id_val' => 'Hero', 'account_id' => 'tester', 'money' => 500, 'vault_pw' => 0,
        'hex_blob' => strtoupper(bin2hex(str_repeat("\xFF", 1920)))];
    $game->allResults = [' AS [stat_0]' => [['stat_0' => 1000]], ' AS online' => [['online' => 0, 'disconnected_seconds' => 600]],
        ' AS account_id' => [['account_id' => 'tester']], ' AS balance' => [['balance' => 500]],
        'FROM [Draft_Heroes]' => [['name' => 'Hero', 'class' => 16, 'level' => 120, 'resets' => 3]]];
    $account->allResults = $game->allResults;
    $game->oneResults = ['FROM [Draft_Warehouse]' => $rows, 'FROM [Draft_Heroes]' => $rows];
    $account->oneResults = $game->oneResults;

    $runtime = new AutoDraftRuntime($repository);

    // The SDK read path runs against the draft alone.
    $service = ReadService::fromActiveDraft($provider, $runtime);
    $summaries = $service->characters('tester');
    $check($summaries === [['name' => 'Hero', 'class' => 16, 'level' => 120, 'resets' => 3]],
        'The SDK read answers from the draft.');
    $readSql = '';
    foreach ($game->queries as $query) if (strpos($query['sql'], ' AS [name]') !== false) $readSql = $query['sql'];
    $check(strpos($readSql, '[Draft_Heroes]') !== false, 'The SDK read addresses the drafted character table.');
    $check(strpos($readSql, '[DraftHero]') !== false, 'The SDK read addresses the drafted character column.');
    $check(strpos($readSql, 'Discovered_') === false, 'No discovered identifier survives in a drafted read.');

    // The storage read addresses the container the draft names.
    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(['item_format' => [
        'item_bytes' => 16, 'codec_family' => 'muemu-16', 'inventory_bytes' => 3776,
        'warehouse_bytes' => 1920, 'layout_id' => null]]), null, ['disconnect_grace_seconds' => 5]);
    $warehouse = $sdk->storage()->getAccountWarehouse('tester');
    $check(is_array($warehouse), 'The storage read answers from the draft.');
    $storageSql = '';
    foreach ($game->queries as $query) if (strpos($query['sql'], 'FROM [Draft_Warehouse]') !== false) $storageSql = $query['sql'];
    $check(strpos($storageSql, '[DraftVaultItems]') !== false, 'The storage read addresses the drafted payload column.');
    $check(strpos($storageSql, 'Discovered_') === false, 'No discovered identifier survives in a drafted storage read.');
    $inventory = $sdk->getCharacterInventory('Hero', 'tester');
    $check(is_array($inventory), 'The character inventory read answers from the draft.');
    $inventorySql = '';
    foreach ($game->queries as $query) if (strpos($query['sql'], 'FROM [Draft_Heroes]') !== false) $inventorySql = $query['sql'];
    $check(strpos($inventorySql, '[DraftInventory]') !== false, 'The character inventory read addresses the drafted payload column.');

    // The write path proves the offline state and writes the drafted table.
    $writeSql = '';
    $proofSql = '';
    $updated = false;
    $refusal = '';
    try { $updated = $sdk->updateCharacterStats('Hero', ['strength' => 1500], 'tester'); }
    catch (DomainException $error) { $refusal = $error->getMessage(); }
    foreach ($game->queries as $query) {
        if ($query['type'] === 'exec' && strpos($query['sql'], 'UPDATE') !== false) $writeSql = $query['sql'];
        if (strpos($query['sql'], ' AS account_id') !== false) $proofSql = $query['sql'];
    }
    if ($mode === 'grace') {
        $check($updated === false && strpos($refusal, 'grace column') !== false,
            'A draft that renames the measured status table stops the write.');
    } else {
        $check($updated === true, 'The character stat write succeeds without a profile.');
        $check(strpos($writeSql, '[Draft_Heroes]') !== false, 'The write addresses the drafted character table.');
        $check(strpos($writeSql, '[DraftStrength]') !== false, 'The write addresses the drafted character column.');
        $check(strpos($writeSql, 'Discovered_') === false, 'No discovered identifier survives in a drafted write.');
        $check(strpos($proofSql, '[Draft_Logins]') !== false, 'The offline proof addresses the drafted account table.');
    }

    // The ranking preset resolves the drafted identifiers without a profile
    // and without a discovery scan.
    $columns = RankingPresets::generalColumns($mapping);
    $check(($columns['C.Name'][2] ?? '') === 'C.[DraftHero]', 'The ranking preset addresses the drafted character name column.');
    $check(($columns['C.Class'][2] ?? '') === 'C.[DraftClass]', 'The ranking preset addresses the drafted character class column.');
    $check(($columns['C.cLevel'][2] ?? '') === 'C.[DraftLevel]', 'The ranking preset addresses the drafted character level column.');
    $check(($columns['C.Strength'][2] ?? '') === 'C.[DraftStrength]', 'The ranking preset addresses the drafted character strength column.');
    $preset = json_encode($columns, JSON_THROW_ON_ERROR);
    $check(strpos($preset, 'Discovered_') === false, 'No discovered identifier survives in a drafted ranking preset.');

    // The reader refuses a draft that changed under it, so an operation never
    // mixes two revisions.
    $changed = $contract;
    $changed['mappings']['_CLMN_CHR_LVL_'] = 'DraftOtherLevel';
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $changed]]));
    $failed = false;
    try { $service->characters('tester'); } catch (\Throwable $error) { $failed = true; }
    $check($failed, 'A reader refuses an active draft that changed under it.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft profile independence checks. Synthetic configuration and a recording database double only; no database, HTTP or activation.\n";
