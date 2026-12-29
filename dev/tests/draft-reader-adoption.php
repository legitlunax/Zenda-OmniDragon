<?php
declare(strict_types=1);
/**
 * Reader adoption: an activated draft owns the mapping it declares, so the
 * SDK reads the draft's tables, columns and connections instead of the
 * discovery inference.
 *
 * A domain the draft does not map stays silent, and the discovery answers it
 * exactly as it did before. The modes run in separate processes because PHP
 * constants cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

if ((string)($argv[1] ?? '') === 'boot') {
    $directory = (string)($argv[2] ?? '');
    $repository = new Repository($directory);
    $kernel = new \WebEngine\Backend\Kernel(dirname(__DIR__, 2), $repository);
    $kernel->loadGameConfiguration();
    echo json_encode(['connections' => PublishedAuthority::connections()], JSON_THROW_ON_ERROR);
    exit;
}

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated reader adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));

    // The activated draft publishes the logical connection of every table it
    // maps, so a reader never resolves a connection from the discovery.
    $directory = sys_get_temp_dir() . '/omni-reader-boot-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
            'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
        $mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret', '_CLMN_MEMBID_' => 'MemberId',
            '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected', '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero'];
        $catalog = [];
        foreach (['_TBL_MI_' => ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'],
            '_TBL_MS_' => ['_CLMN_CONNSTAT_'],
            '_TBL_CHR_' => ['_CLMN_CHR_NAME_']] as $table => $keys) {
            $columns = [];
            foreach ($keys as $key) $columns[$key] = ['label' => $key];
            $catalog[$table] = ['label' => $table, 'connection' => $table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
                'table' => ['key' => $table], 'columns' => $columns];
        }
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
            'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        $process = proc_open([PHP_BINARY, __FILE__, 'boot', $directory], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated reader boot.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') {
            throw new RuntimeException('FAIL: The isolated reader boot failed: ' . $output . $errors);
        }
        $published = json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
        $check(($published['connections']['_TBL_MI_'] ?? '') === 'Me_MuOnline',
            'The activated draft publishes the connection of the account table.');
        $check(($published['connections']['_TBL_CHR_'] ?? '') === 'MuOnline',
            'The activated draft publishes the connection of the character table.');
    } finally {
        foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
        @rmdir($directory);
    }

    echo 'PASS: ' . $checks . " draft reader adoption checks across two isolated authorities. Synthetic mapping and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if ($mode !== 'legacy' && $mode !== 'draft') throw new RuntimeException('Unknown reader adoption mode.');

if ($mode === 'draft') {
    // The reviewed mapping of an activated draft, published as the runtime
    // constants and the logical connection of every mapped table.
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('_TBL_MI_', 'Draft_Logins');
    define('_CLMN_USERNM_', 'DraftLogin');
    define('_TBL_CHR_', 'Draft_Heroes');
    define('_CLMN_CHR_NAME_', 'DraftHero');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_MI_' => 'Me_MuOnline', '_TBL_CHR_' => 'MuOnline']);
}

// Explicit reviewed membership, matching AutoDraftRuntime publication.
if (defined('WEBENGINE_GAME_AUTHORITY') && WEBENGINE_GAME_AUTHORITY === 'draft') {
    $published = [];
    foreach (['_CLMN_CHR_NAME_', '_CLMN_USERNM_', '_TBL_CHR_', '_TBL_MI_'] as $key) if (defined($key)) $published[$key] = constant($key);
    define('WEBENGINE_GAME_MAPPINGS', $published);
}

$directory = sys_get_temp_dir() . '/omni-reader-adoption-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433,
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);
    $provider = new ConnectionProvider($repository, false, static fn(string $logical) => throw new RuntimeException('No connection is opened by a descriptor read.'));

    // The discovery inference: a different table, a different column and a
    // different connection for the character domain.
    $column = static fn(string $name): array => ['status' => 'matched', 'column' => $name];
    $mapping = ['domains' => [
        'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Logins',
            'columns' => ['username' => $column('DiscoveredLogin')]],
        'character' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Heroes',
            'columns' => ['name' => $column('DiscoveredHero')]],
        'warehouse' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_Warehouse',
            'columns' => ['items' => $column('DiscoveredItems')]],
    ], 'constants' => ['_TBL_MI_' => 'Discovered_Logins', '_CLMN_USERNM_' => 'DiscoveredLogin']];
    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry());

    $account = $sdk->readDescriptor('account', '_TBL_MI_', 'MEMB_INFO', 'Me_MuOnline',
        ['username' => ['_CLMN_USERNM_', 'memb___id']]);
    $character = $sdk->readDescriptor('character', '_TBL_CHR_', 'Character', 'MuOnline',
        ['name' => ['_CLMN_CHR_NAME_', 'Name']]);

    if ($mode === 'draft') {
        $check(strpos((string)$account['table'], 'Draft_Logins') !== false,
            'The draft owns the table an SDK read resolves.');
        $check(strpos((string)$account['columns']['username'], 'DraftLogin') !== false,
            'The draft owns the column an SDK read resolves.');
        $check($account['connection'] === 'Me_MuOnline', 'The draft owns the connection an SDK read resolves.');
        $check(strpos((string)$character['table'], 'Draft_Heroes') !== false,
            'The draft owns the character table an SDK read resolves.');
        $check(strpos((string)$character['columns']['name'], 'DraftHero') !== false,
            'The draft owns the character column an SDK read resolves.');
        $check($character['connection'] === 'MuOnline',
            'The draft connection replaces the discovered connection.');
        $check(strpos((string)$account['table'], 'Discovered_') === false
            && strpos((string)$character['table'], 'Discovered_') === false,
            'No discovered identifier survives in a drafted read.');

        // A domain the draft does not map stays silent, and the discovery
        // answers it exactly as it did before.
        $warehouse = $sdk->readDescriptor('warehouse', '_TBL_MC_', 'MEMB_INFO', 'MuOnline',
            ['items' => ['_CLMN_MC_ITEMS_', 'Items']]);
        $check(strpos((string)$warehouse['table'], 'Discovered_Warehouse') !== false,
            'A domain the draft does not map keeps the discovered table.');
        $check($warehouse['connection'] === 'MuOnline',
            'A domain the draft does not map keeps the discovered connection.');

        // The draft replaces the discovery verdict for a domain it covers, so a
        // discovery gap no longer rejects a read the draft answers.
        $gap = $mapping;
        $gap['domains']['character']['status'] = 'missing';
        $gap['domains']['character']['columns'] = [];
        $gapped = new UniversalDataAccess($provider, $gap, new CapabilityRegistry());
        $covered = $gapped->readDescriptor('character', '_TBL_CHR_', 'Character', 'MuOnline',
            ['name' => ['_CLMN_CHR_NAME_', 'Name']]);
        $check(strpos((string)$covered['table'], 'Draft_Heroes') !== false,
            'The draft answers a domain the discovery reports as missing.');
    } else {
        $check(strpos((string)$account['table'], 'Discovered_Logins') !== false,
            'A legacy installation keeps the discovered table.');
        $check(strpos((string)$account['columns']['username'], 'DiscoveredLogin') !== false,
            'A legacy installation keeps the discovered column.');
        $check($character['connection'] === 'Me_MuOnline',
            'A legacy installation keeps the discovered connection.');
        $check(strpos((string)$account['table'], 'Draft_') === false,
            'A legacy installation never resolves a drafted identifier.');

        // The discovery gap still rejects a legacy read.
        $gap = $mapping;
        $gap['domains']['character']['status'] = 'missing';
        $gapped = new UniversalDataAccess($provider, $gap, new CapabilityRegistry());
        $reject(static fn() => $gapped->readDescriptor('character', '_TBL_CHR_', 'Character', 'MuOnline',
            ['name' => ['_CLMN_CHR_NAME_', 'Name']]),
            'A legacy read still fails closed on a discovery gap.');
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

if ($mode === 'draft') {
    echo 'PASS: ' . $checks . " draft reader adoption checks. Synthetic mapping and no database.\n";
    exit;
}
echo 'PASS: ' . $checks . " legacy reader checks. Synthetic mapping and no database.\n";
