<?php
declare(strict_types=1);
/**
 * Storage translation: the profile-free draft creator names the storage
 * containers it discovered, so a migrated draft carries the reviewed
 * identifiers of its warehouse instead of leaving them to the discovery.
 *
 * The warehouse containers have no runtime constant, so the shared role
 * vocabulary cannot name them. The creator states them explicitly by catalog
 * key, and the activation check verifies them against the installed schema.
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
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Game\UniversalDraftCreator;

/** A recording database double for the storage read path. */
final class OmniDragonTranslationMockDb extends \dB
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
    // Parent: every mode runs in its own process, because PHP constants cannot
    // be redefined.
    $failed = [];
    foreach (['translated', 'missing', 'partial', 'drift'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated storage translation mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft storage translation checks across four isolated modes. Synthetic schema and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['translated', 'missing', 'partial', 'drift'], true)) {
    throw new RuntimeException('Unknown storage translation mode.');
}

/** The synthetic schema every mode discovers. */
$schema = static function (bool $warehouse, bool $extWarehouse, bool $items): array {
    $column = static fn(string $table, string $name, string $type, int $length): array => [
        'table_name' => $table, 'column_name' => $name, 'data_type' => $type, 'max_length' => $length,
    ];
    $metadata = ['MuOnline' => [
        $column('AccountCharacter', 'Id', 'varchar', 50), $column('AccountCharacter', 'GameID1', 'varchar', 50),
        $column('AccountCharacter', 'GameID2', 'varchar', 50), $column('AccountCharacter', 'GameIDC', 'varchar', 50),
        $column('Character', 'Name', 'varchar', 50), $column('Character', 'AccountID', 'varchar', 50),
        $column('Character', 'Class', 'int', 50), $column('Character', 'Money', 'int', 50),
        $column('Character', 'cLevel', 'int', 50), $column('Character', 'RESETS', 'int', 50),
        $column('Character', 'Strength', 'int', 50), $column('Character', 'Dexterity', 'int', 50),
        $column('Character', 'Vitality', 'int', 50), $column('Character', 'Energy', 'int', 50),
        $column('Character', 'LevelUpPoint', 'int', 50), $column('Character', 'Inventory', 'varbinary', 3776),
    ], 'Me_MuOnline' => [
        $column('MEMB_INFO', 'memb___id', 'varchar', 50), $column('MEMB_INFO', 'memb__pwd', 'varchar', 50),
        $column('MEMB_INFO', 'memb_guid', 'int', 50), $column('MEMB_STAT', 'memb___id', 'varchar', 50),
        $column('MEMB_STAT', 'ConnectStat', 'int', 50), $column('MEMB_STAT', 'ServerName', 'varchar', 50),
    ]];
    if ($warehouse) {
        $metadata['MuOnline'][] = $column('warehouse', 'memb___id', 'varchar', 50);
        if ($items) $metadata['MuOnline'][] = $column('warehouse', 'Items', 'varbinary', 1920);
        $metadata['MuOnline'][] = $column('warehouse', 'Money', 'int', 50);
        $metadata['MuOnline'][] = $column('warehouse', 'pw', 'int', 50);
    }
    if ($extWarehouse) {
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'memb___id', 'varchar', 50);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Items', 'varbinary', 1920);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Money', 'int', 50);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Number', 'int', 50);
    }
    return $metadata;
};

$settings = ['server_files' => 'xteam', 'SQL_DB_HOST' => 'synthetic', 'SQL_DB_PORT' => '1433',
    'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureGame', 'SQL_USE_2_DB' => false,
    'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10,
    'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
$behavior = ['adapter' => ['name' => 'Universal schema configuration', 'commerce_family' => 'unconfigured'],
    'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1],
    'gens_rank_mode' => 'ordinal'];

$directory = sys_get_temp_dir() . '/omni-storage-translation-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', $settings);
    $runtime = new AutoDraftRuntime($repository);
    $creator = new UniversalDraftCreator();

    if ($mode === 'missing') {
        // The schema has no warehouse at all, so the draft names no container
        // and the discovery keeps answering it.
        $result = $creator->create($schema(false, false, true), $settings, $behavior);
        $check($result['complete'], 'The creator completes a schema without a warehouse.');
        $check(!isset($result['contract']['storage']), 'A schema without a warehouse produces no storage declaration.');
        $check(!isset($result['contract']['mappings']['_TBL_WH_']), 'A schema without a warehouse produces no warehouse mapping.');
        echo 'PASS: ' . $checks . ' storage translation checks. Synthetic schema and no database.' . PHP_EOL;
        exit;
    }

    if ($mode === 'partial') {
        // The warehouse exists without the payload column, so it cannot be
        // named completely and keeps the discovery.
        $result = $creator->create($schema(true, false, false), $settings, $behavior);
        $check($result['complete'], 'The creator completes a schema with an incomplete warehouse.');
        $check(!isset($result['contract']['storage']), 'An incomplete warehouse produces no storage declaration.');
        $check(!isset($result['contract']['mappings']['_TBL_WH_']), 'An incomplete warehouse produces no warehouse mapping.');
        $warnings = implode(' ', $result['warnings']);
        $check(strpos($warnings, 'warehouse container was not detected completely') !== false,
            'An incomplete warehouse is reported to the reviewer.');
        echo 'PASS: ' . $checks . ' storage translation checks. Synthetic schema and no database.' . PHP_EOL;
        exit;
    }

    // The complete schema: the creator names both containers.
    $metadata = $schema(true, true, true);
    $result = $creator->create($metadata, $settings, $behavior);
    $check($result['complete'], 'The creator completes a schema with both containers.');
    $contract = $result['contract'];
    $check(is_array($contract), 'The creator returns a contract.');
    $declaration = $contract['storage']['containers'] ?? [];
    $check(isset($declaration['warehouse'], $declaration['ext_warehouse']),
        'The creator names the storage containers it discovered.');
    $check(($contract['mappings'][$declaration['warehouse']['table']] ?? '') === 'warehouse',
        'The named warehouse carries the discovered table.');
    $check(($contract['mappings'][$declaration['warehouse']['items']] ?? '') === 'Items',
        'The named warehouse carries the discovered payload column.');
    $check(($contract['mappings'][$declaration['ext_warehouse']['table']] ?? '') === 'ExtWarehouse',
        'The named extended warehouse carries the discovered table.');
    $check(isset($contract['catalog'][$declaration['warehouse']['table']]),
        'The named warehouse owns a catalog group.');
    $check($contract['catalog'][$declaration['warehouse']['table']]['connection'] === 'MuOnline',
        'The named warehouse owns its logical connection.');
    $check(AutoDraftRuntime::validate($contract) === $contract, 'The translated contract validates.');
    $resolved = AutoDraftRuntime::storageContract($contract);
    $check(($resolved['containers']['warehouse']['columns']['items'] ?? '') === 'Items',
        'The declaration resolves the reviewed payload column.');

    if ($mode === 'drift') {
        // The activation check verifies the named container against the
        // installed schema, so a container the schema no longer has refuses
        // the activation instead of failing at runtime.
        $runtime->stage($contract, $runtime->revision());
        $drifted = $metadata;
        $drifted['MuOnline'] = array_values(array_filter($drifted['MuOnline'],
            static function (array $row): bool { return $row['table_name'] !== 'warehouse'; }));
        $fetch = static function (string $connection) use ($drifted): array { return $drifted[$connection] ?? []; };
        $check($runtime->check(static function (string $connection) use ($metadata): array { return $metadata[$connection] ?? []; })['ok'] === true,
            'The unchanged schema passes the activation check.');
        $report = $runtime->check($fetch);
        $check($report['ok'] === false, 'A named container the schema no longer has refuses the activation.');
        $groups = [];
        foreach (($report['groups'] ?? []) as $group) $groups[$group['key'] ?? ''] = $group['status'] ?? '';
        $check(($groups['_TBL_WH_'] ?? '') !== 'matched',
            'The activation check reports the container that the schema no longer has.');
        echo 'PASS: ' . $checks . ' storage translation checks. Synthetic schema and no database.' . PHP_EOL;
        exit;
    }

    // The activated draft publishes the named containers, and the storage
    // path addresses them.
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
    (new AutoDraftRuntime($repository))->load();
    $published = PublishedAuthority::storage();
    $check(is_array($published), 'The activated draft publishes the named storage containers.');
    $check(($published['containers']['warehouse']['table'] ?? '') === 'warehouse',
        'The published container names the reviewed table.');

    $game = new OmniDragonTranslationMockDb();
    $account = new OmniDragonTranslationMockDb();
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($game, $account): \dB {
        return $logical === 'Me_MuOnline' ? $account : $game;
    });
    $sdk = new UniversalDataAccess($provider, ['domains' => $result['domains']], new CapabilityRegistry(['item_format' => [
        'item_bytes' => 16, 'codec_family' => 'muemu-16', 'inventory_bytes' => 3776,
        'warehouse_bytes' => 1920, 'layout_id' => null]]));
    $engine = $sdk->storage();
    $row = ['id_val' => 'tester', 'account_id' => 'tester', 'money' => 500, 'vault_pw' => 0,
        'hex_blob' => strtoupper(bin2hex(str_repeat("\xFF", 1920)))];
    $game->singleResults = ['FROM [warehouse]' => $row, 'FROM [ExtWarehouse]' => $row];
    $account->singleResults = $game->singleResults;

    $warehouse = $engine->getAccountWarehouse('tester');
    $check(is_array($warehouse), 'The translated warehouse container resolves and reads.');
    $queries = $game->queries;
    $last = end($queries);
    $sql = (string)($last['sql'] ?? '');
    $check(strpos($sql, '[warehouse]') !== false && strpos($sql, '[Items]') !== false,
        'The translated warehouse read addresses the reviewed table and payload column.');
    $spec = new ReflectionMethod(\WebEngine\Backend\Database\Universal\UniversalStorageEngine::class, 'resolveContainerSpec');
    $spec->setAccessible(true);
    $resolvedSpec = $spec->invoke($engine, ['type' => 'warehouse', 'account' => 'tester']);
    $check(($resolvedSpec['authority'] ?? '') === 'draft',
        'The draft is the container authority for the container it names.');
    $check(($resolvedSpec['geometry']['status'] ?? '') === 'verified',
        'The measured reviewed column keeps the geometry verified.');
    $extended = $engine->getExtendedWarehouse('tester', 1);
    $check(is_array($extended), 'The translated extended warehouse container resolves and reads.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . ' storage translation checks. Synthetic schema and no database.' . PHP_EOL;
