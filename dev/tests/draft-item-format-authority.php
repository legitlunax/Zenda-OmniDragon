<?php
declare(strict_types=1);
/**
 * Isolated item format authority: the activated draft owns the item codec and
 * width, and the discovery inference stays evidence.
 *
 * Each mode runs in its own process; the published constants decide which
 * authority is in force and PHP constants cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};
$mode = (string)($argv[1] ?? '');

if ($mode === 'legacy' || $mode === 'draft-declared' || $mode === 'draft-absent') {
    if ($mode !== 'legacy') {
        define('WEBENGINE_GAME_AUTHORITY', 'draft');
        if ($mode === 'draft-declared') {
            define('WEBENGINE_GAME_ITEM_FORMAT', ['item_bytes' => 10, 'codec_family' => 'kayito97k-10', 'layout_id' => null]);
        }
    }
    // The discovery inference for a 16-byte family, with its measured columns.
    $registry = new CapabilityRegistry(['flags' => [], 'item_format' => ['item_bytes' => 16,
        'codec_family' => 'extended_16byte', 'warehouse_bytes' => 3840, 'inventory_bytes' => 3776, 'layout_id' => null]]);
    $format = $registry->itemFormat();
    if ($mode === 'draft-declared') {
        $check((int)$format['item_bytes'] === 10, 'The activated draft owns the item width.');
        $check($format['codec_family'] === 'kayito97k-10', 'The activated draft owns the item codec.');
        $check((int)$format['warehouse_bytes'] === 3840 && (int)$format['inventory_bytes'] === 3776,
            'The measured column sizes stay with the discovery evidence.');
        $persisted = $registry->toArray();
        $check((int)$persisted['item_format']['item_bytes'] === 16 && $persisted['item_format']['codec_family'] === 'extended_16byte',
            'The persisted registry payload keeps the discovery evidence unchanged.');
    } else {
        $check((int)$format['item_bytes'] === 16, 'A legacy installation keeps the discovered item width.');
        $check($format['codec_family'] === 'extended_16byte', 'A legacy installation keeps the discovered item codec.');
        $check((int)$registry->toArray()['item_format']['item_bytes'] === 16,
            'A legacy installation keeps the persisted discovery item format.');
    }
    echo 'PASS: ' . $checks . ' ' . $mode . " item format authority checks. Synthetic constants and registry only.\n";
    exit;
}

if ($mode === 'boot') {
    $directory = (string)($argv[2] ?? '');
    $repository = new Repository($directory);
    $kernel = new \WebEngine\Backend\Kernel($directory, $repository);
    $kernel->loadGameConfiguration();
    echo json_encode(['declared' => defined('WEBENGINE_GAME_ITEM_FORMAT'),
        'format' => defined('WEBENGINE_GAME_ITEM_FORMAT') ? constant('WEBENGINE_GAME_ITEM_FORMAT') : null], JSON_THROW_ON_ERROR);
    exit;
}

// Parent: the pure contract rules need no published constants.
$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
    'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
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

$absent = AutoDraftRuntime::itemFormatContract($contract);
$check($absent === ['declared' => false, 'item_bytes' => null, 'codec' => null, 'layout_id' => null],
    'A contract without a commerce section declares no item format.');

$declared = $contract;
$declared['commerce'] = ['item_bytes' => 10, 'codec' => 'kayito97k-10', 'codec_layout' => ['id' => 'kayito97k-10']];
$resolved = AutoDraftRuntime::itemFormatContract($declared);
$check($resolved === ['declared' => true, 'item_bytes' => 10, 'codec' => 'kayito97k-10', 'layout_id' => 'kayito97k-10'],
    'A contract declares its reviewed item width, codec and layout.');

$invalidWidth = $declared;
$invalidWidth['commerce']['item_bytes'] = 7;
$reject(static fn() => AutoDraftRuntime::itemFormatContract($invalidWidth),
    'An unsupported item width is rejected.');
$invalidCodec = $declared;
$invalidCodec['commerce']['codec'] = 'Invalid Codec';
$reject(static fn() => AutoDraftRuntime::itemFormatContract($invalidCodec),
    'An invalid item codec is rejected.');

// The activated runtime publishes the declared item format for every storage consumer.
$directory = sys_get_temp_dir() . '/omni-item-format-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', $settings);
    $stored = $repository->json('webengine');
    $stored['game_autodraft']['active'] = $declared;
    $repository->save('webengine', $stored);
    $process = proc_open([PHP_BINARY, __FILE__, 'boot', $directory], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated item format boot.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') throw new RuntimeException('FAIL: The isolated item format boot failed: ' . $output . $errors);
    $published = json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
    $check(($published['declared'] ?? false) === true, 'The activated draft publishes its item format.');
    $check((int)($published['format']['item_bytes'] ?? 0) === 10, 'The published item format carries the reviewed width.');
    $check(($published['format']['codec_family'] ?? '') === 'kayito97k-10', 'The published item format carries the reviewed codec.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

$failed = [];
foreach (['legacy', 'draft-declared', 'draft-absent'] as $child) {
    $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated item format mode: ' . $child);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') $failed[] = $child . ': ' . trim($output . ' ' . $errors);
}
if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));

echo 'PASS: ' . $checks . " draft item format authority checks. Synthetic contracts, registry and no database.\n";
