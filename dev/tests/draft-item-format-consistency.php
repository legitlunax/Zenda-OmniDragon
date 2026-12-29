<?php
declare(strict_types=1);
/**
 * Declared item format consistency: the binary cell width and the item codec
 * are two expressions of one fact, so a contract that states them
 * differently is rejected before it can be activated.
 *
 * The cell width has one owner, the codec catalog of the CommerceCore
 * package, so a contract, a setting and a decoder cannot disagree about the
 * width of one codec.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\ItemCodecFramework;
use WebEngine\Backend\Game\AutoDraftRuntime;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Domain\Items\ItemCodecCatalog;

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
    echo json_encode(['declared' => defined('WEBENGINE_GAME_ITEM_FORMAT'),
        'format' => defined('WEBENGINE_GAME_ITEM_FORMAT') ? constant('WEBENGINE_GAME_ITEM_FORMAT') : null], JSON_THROW_ON_ERROR);
    exit;
}

// The catalog owns the codec vocabulary and the cell width of every codec.
$check(ItemCodecCatalog::normalize('legacy_10byte') === 'kayito97k-10', 'The ten byte family has one canonical identifier.');
$check(ItemCodecCatalog::normalize('extended_16byte') === 'muemu-16', 'The sixteen byte family has one canonical identifier.');
$check(ItemCodecCatalog::normalize('s21_25byte') === 'mudevs-25', 'The twenty five byte family has one canonical identifier.');
$check(ItemCodecCatalog::normalize('modern_32byte') === 'custom-32', 'The thirty two byte family has one canonical identifier.');
$check(ItemCodecCatalog::normalize('  Unknown Codec ') === 'unknown codec', 'An unknown identifier is not guessed.');
$check(ItemCodecCatalog::width('kayito97k-10') === 10 && ItemCodecCatalog::width('muemu-16') === 16
    && ItemCodecCatalog::width('mudevs-25') === 25 && ItemCodecCatalog::width('custom-32') === 32,
    'Every supported codec reports its own cell width.');
$check(ItemCodecCatalog::isKnown('legacy_10byte') && !ItemCodecCatalog::isKnown('unknown codec'),
    'A supported alias is known and an unknown identifier is not.');
$reject(static fn() => ItemCodecCatalog::width('unknown codec'), 'An unsupported codec has no cell width.');

// The framework and the catalog are one owner, not two copies of a table.
foreach (['kayito97k-10', 'muemu-16', 'mudevs-25', 'custom-32', 'legacy_10byte', 'extended_16byte', 'modern_32byte'] as $codec) {
    $check(ItemCodecFramework::byteWidthForCodec($codec) === ItemCodecCatalog::width($codec),
        'The codec framework reads the catalog width: ' . $codec);
    $check(ItemCodecFramework::normalizeCodecId($codec) === ItemCodecCatalog::normalize($codec),
        'The codec framework reads the catalog identifier: ' . $codec);
}

// The reviewed commerce settings reject a mismatched pair with the same owner.
$check(Settings::validate([])['item_bytes'] === 10, 'The commerce defaults stay valid.');
$reject(static fn() => Settings::validate(['item_bytes' => 10, 'codec' => 'muemu-16']),
    'The commerce settings reject a mismatched codec and width.');
$check(Settings::validate(['item_bytes' => 16, 'codec' => 'muemu-16'])['codec'] === 'muemu-16',
    'The commerce settings accept a matching codec and width.');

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

// A contract without a commerce section declares no item format.
$check(AutoDraftRuntime::itemFormatContract($contract) ===
    ['declared' => false, 'item_bytes' => null, 'codec' => null, 'layout_id' => null],
    'A contract without a commerce section declares no item format.');

// A consistent declaration is accepted and reported in the canonical vocabulary.
$declared = $contract;
$declared['commerce'] = ['item_bytes' => 16, 'codec' => 'muemu-16'];
$check(AutoDraftRuntime::itemFormatContract($declared) ===
    ['declared' => true, 'item_bytes' => 16, 'codec' => 'muemu-16', 'layout_id' => null],
    'A consistent declared item format is accepted.');
$alias = $contract;
$alias['commerce'] = ['item_bytes' => 10, 'codec' => 'legacy_10byte', 'codec_layout' => ['id' => 'reviewed-layout']];
$resolved = AutoDraftRuntime::itemFormatContract($alias);
$check($resolved['codec'] === 'kayito97k-10', 'A declared alias is reported in its canonical spelling.');
$check($resolved['layout_id'] === 'reviewed-layout', 'The declared layout id is reported.');

// A contradictory declaration is ambiguous evidence and fails closed.
$contradiction = $contract;
$contradiction['commerce'] = ['item_bytes' => 10, 'codec' => 'muemu-16'];
$reject(static fn() => AutoDraftRuntime::validate($contradiction),
    'A contradictory declared item format is rejected by validation.');
$reject(static fn() => AutoDraftRuntime::itemFormatContract($contradiction),
    'A contradictory declared item format is rejected when it is read.');
$unknown = $contract;
$unknown['commerce'] = ['item_bytes' => 10, 'codec' => 'mystery-8'];
$reject(static fn() => AutoDraftRuntime::validate($unknown), 'An unknown declared item codec is rejected.');
$untyped = $contract;
$untyped['commerce'] = ['item_bytes' => '10', 'codec' => 'kayito97k-10'];
$reject(static fn() => AutoDraftRuntime::validate($untyped), 'An untyped declared item width is rejected.');
$unbounded = $contract;
$unbounded['commerce'] = ['item_bytes' => 12, 'codec' => 'kayito97k-10'];
$reject(static fn() => AutoDraftRuntime::validate($unbounded), 'A width that no codec implements is rejected.');

// The contradiction is rejected before the draft can be persisted, so it can
// never reach an activated runtime.
$directory = sys_get_temp_dir() . '/omni-item-format-consistency-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', $settings);
    $runtime = new AutoDraftRuntime($repository);
    $reject(static fn() => $runtime->stage($contradiction, $runtime->revision()),
        'A contradictory draft cannot be staged.');
    $check(!isset($repository->json('webengine')['game_autodraft']['draft']),
        'The rejected draft was never stored.');
    $runtime->stage($declared, $runtime->revision());
    $check(isset($repository->json('webengine')['game_autodraft']['draft']),
        'A consistent draft can be staged.');

    // The activated runtime publishes the canonical identifier, so every
    // consumer of the published format speaks one vocabulary.
    $aliasContract = $declared;
    $aliasContract['commerce'] = ['item_bytes' => 10, 'codec' => 'legacy_10byte'];
    $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $aliasContract]]));
    $process = proc_open([PHP_BINARY, __FILE__, 'boot', $directory], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated item format boot.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || trim($errors) !== '') {
        throw new RuntimeException('FAIL: The isolated item format boot failed: ' . $output . $errors);
    }
    $published = json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
    $check(($published['declared'] ?? false) === true, 'The activated draft publishes its item format.');
    $check(($published['format']['codec_family'] ?? '') === 'kayito97k-10',
        'The published item format carries the canonical identifier.');
    $check((int)($published['format']['item_bytes'] ?? 0) === 10,
        'The published item format carries the reviewed width.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft item format consistency checks. Synthetic contracts and no database.\n";
