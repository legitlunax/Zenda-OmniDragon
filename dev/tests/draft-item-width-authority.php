<?php
declare(strict_types=1);
/**
 * Item width authority: an activated draft owns the binary cell width, and
 * the native Kayito decoder family may only be used when it agrees with the
 * published contract.
 *
 * The public armory and the native decoder are separate responsibilities:
 * the family choice stays with the deployment, the cell width with the
 * reviewed contract. Each mode runs in its own process because PHP constants
 * cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Character\Armory;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\InventoryFormats;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

$kayito = ['inventory_format' => 'kayito97k', 'inventory_bytes' => 760, 'item_bytes' => 10];
$other = ['inventory_format' => 'muemu', 'inventory_bytes' => 3776, 'item_bytes' => 16];

// The discovery inference for a sixteen byte family, with its measured columns.
$registry = static function (): CapabilityRegistry {
    return new CapabilityRegistry(['flags' => [], 'item_format' => ['item_bytes' => 16,
        'codec_family' => 'muemu-16', 'warehouse_bytes' => 3840, 'inventory_bytes' => 3776, 'layout_id' => null],
        'storage_readiness' => ['inventory' => ['offset' => 12, 'width' => 8, 'height' => 8, 'slots' => 240]]]);
};

$mode = (string)($argv[1] ?? '');
if ($mode === 'legacy') {
    CapabilityRegistry::setActive($registry());
    $metadata = Armory::runtimeMetadata($kayito);
    $check(($metadata['format']['codec'] ?? '') === 'kayito97k-10', 'A legacy profile keeps the native item codec.');
    $check(array_key_exists('layout_id', $metadata['format']) && $metadata['format']['layout_id'] === null,
        'A legacy profile keeps the native layout id unset.');
    $check((int)($metadata['geometry']['column_bytes'] ?? 0) === 760, 'A legacy profile keeps the native column size.');
    $check((int)InventoryFormats::layout($kayito)['item_bytes'] === 10, 'A legacy profile keeps the native cell width.');
    $discovered = Armory::runtimeMetadata($other);
    $check((int)($discovered['format']['item_bytes'] ?? 0) === 16, 'A legacy profile keeps the discovered item width.');
    $check(($discovered['format']['codec_family'] ?? '') === 'muemu-16', 'A legacy profile keeps the discovered item codec.');
    echo 'PASS: ' . $checks . " legacy item width checks. Synthetic registry only.\n";
    exit;
}

if ($mode === 'draft-published') {
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('WEBENGINE_GAME_ITEM_FORMAT', ['item_bytes' => 10, 'codec_family' => 'kayito97k-10', 'layout_id' => 'reviewed-layout']);
    CapabilityRegistry::setActive($registry());
    $metadata = Armory::runtimeMetadata($kayito);
    $check(($metadata['format']['codec'] ?? '') === 'kayito97k-10', 'The published item codec reaches the public armory.');
    $check(($metadata['format']['layout_id'] ?? '') === 'reviewed-layout', 'The published layout id reaches the public armory.');
    $check((int)($metadata['geometry']['column_bytes'] ?? 0) === 760, 'The native column size stays with the decoder family.');
    $check((int)InventoryFormats::layout($kayito)['item_bytes'] === 10, 'The native decoder keeps its ten byte cells.');
    $discovered = Armory::runtimeMetadata($other);
    $check((int)($discovered['format']['item_bytes'] ?? 0) === 10, 'The published item width reaches the public armory.');
    $check(($discovered['format']['codec_family'] ?? '') === 'kayito97k-10', 'The published item codec reaches the discovered path.');
    $check((int)($discovered['format']['warehouse_bytes'] ?? 0) === 3840, 'The measured column sizes stay with the discovery evidence.');
    echo 'PASS: ' . $checks . " published item width checks. Synthetic registry only.\n";
    exit;
}

if ($mode === 'draft-conflict') {
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('WEBENGINE_GAME_ITEM_FORMAT', ['item_bytes' => 16, 'codec_family' => 'muemu-16', 'layout_id' => null]);
    CapabilityRegistry::setActive($registry());
    $reject(static fn() => Armory::runtimeMetadata($kayito),
        'The public armory refuses a native family that contradicts the published width.');
    $reject(static fn() => InventoryFormats::layout($kayito),
        'The native decoder refuses a published width it cannot decode.');
    echo 'PASS: ' . $checks . " conflicting item width checks. Synthetic registry only.\n";
    exit;
}

if ($mode === 'draft-absent') {
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    CapabilityRegistry::setActive($registry());
    $metadata = Armory::runtimeMetadata($kayito);
    $check(($metadata['format']['codec'] ?? '') === 'kayito97k-10', 'A draft without an item format keeps the native item codec.');
    $check((int)InventoryFormats::layout($kayito)['item_bytes'] === 10, 'A draft without an item format keeps the native cell width.');
    $discovered = Armory::runtimeMetadata($other);
    $check((int)($discovered['format']['item_bytes'] ?? 0) === 16, 'A draft without an item format keeps the discovered item width.');
    echo 'PASS: ' . $checks . " absent item format checks. Synthetic registry only.\n";
    exit;
}

$failed = [];
foreach (['legacy', 'draft-published', 'draft-conflict', 'draft-absent'] as $child) {
    $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated item width mode: ' . $child);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
    ++$checks;
}
if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));

echo 'PASS: ' . $checks . " draft item width authority checks across four isolated authorities. Synthetic registry and no database.\n";
