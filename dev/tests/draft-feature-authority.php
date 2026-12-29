<?php
declare(strict_types=1);
/** Isolated capability and limit authority. Each mode runs in its own process; constants cannot be redefined. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\Features;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$mode = (string)($argv[1] ?? '');

// The discovery registry is the legacy authority a legacy profile still shares.
CapabilityRegistry::setActive(new CapabilityRegistry(['flags' => ['declared_true' => false, 'registry_only' => true],
    'character_slots_count' => 7]));

if ($mode === 'legacy') {
    // A legacy server profile publishes the same constants without the marker.
    define('WEBENGINE_GAME_CAPABILITIES', ['declared_true' => true, 'declared_false' => false]);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 40]);
    $check(Features::supports('declared_false') === false, 'A legacy profile keeps its explicit capability veto.');
    $check(Features::supports('declared_true') === false, 'A legacy discovery registry still overrides a published capability.');
    $check(Features::supports('registry_only') === true, 'A legacy discovery registry still answers its own capability.');
    $check(Features::supports('undeclared') === true, 'A legacy profile still falls back to the default capability.');
    $check(Features::supports('undeclared', false) === false, 'A legacy profile still honours the caller default.');
    $check(Features::limit('guild_members') === 40, 'A legacy profile keeps its published limit.');
    $check(Features::limit('character_slots') === 7, 'A legacy profile still resolves the slot count from discovery.');
    $check(Features::limit('unknown_limit') === null, 'A legacy profile still reports an unknown limit as unset.');
    echo 'PASS: ' . $checks . " legacy capability authority checks. Synthetic constants and registry only.\n";
    exit;
}

if ($mode === 'draft') {
    // The activated draft publishes its capabilities, limits and the marker.
    define('WEBENGINE_GAME_CAPABILITIES', ['declared_true' => true, 'declared_false' => false]);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 25, 'character_slots' => 3]);
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    $check(Features::supports('declared_true') === true, 'A draft capability is not overridden by the discovery registry.');
    $check(Features::supports('declared_false') === false, 'A draft capability it disables stays unsupported.');
    $check(Features::supports('registry_only') === false, 'A capability the draft does not declare does not inherit the discovery registry.');
    $check(Features::supports('undeclared') === false, 'A capability the draft does not declare is not supported.');
    $check(Features::supports('undeclared', true) === false, 'A caller default cannot re-enable an undeclared draft capability.');
    $check(Features::limit('guild_members') === 25, 'The draft owns its published limit.');
    $check(Features::limit('character_slots') === 3, 'The draft limit wins over the discovery slot count.');
    echo 'PASS: ' . $checks . " draft capability authority checks. Synthetic constants and registry only.\n";
    exit;
}

if ($mode === 'draft-sparse') {
    define('WEBENGINE_GAME_CAPABILITIES', []);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 25]);
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    $check(Features::limit('character_slots') === null, 'A limit the draft does not declare does not inherit the discovery slot count.');
    $check(Features::supports('registry_only') === false, 'An empty draft capability set still denies every undeclared capability.');
    echo 'PASS: ' . $checks . " sparse draft authority checks. Synthetic constants and registry only.\n";
    exit;
}

// Parent: every mode runs in its own process so the published constants stay isolated.
$failed = [];
foreach (['legacy', 'draft', 'draft-sparse'] as $child) {
    $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated authority mode: ' . $child);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') $failed[] = $child . ': ' . trim($output . ' ' . $errors);
}
if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
echo "PASS: capability and limit authority modes passed in isolated processes. Synthetic constants and registry only.\n";
