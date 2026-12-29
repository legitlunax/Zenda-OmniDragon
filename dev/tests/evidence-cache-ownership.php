<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The schema evidence cache belongs to the configuration it was produced under.
 *
 * The evidence of the universal schema is a measurement of one deployment. It
 * is published in the cache next to the configuration it was measured under,
 * so a fixture, a draft or an activation that works on another configuration
 * can never replace the evidence of the installed deployment with its own.
 *
 * This was not the case: the activation path published the evidence in the
 * cache of the root the server modes were constructed with, so a fixture that
 * paired the installed root with a temporary configuration replaced the
 * installed measurement with a foreign one.
 *
 * Synthetic only: a temporary configuration, sanitized schema facts, no
 * database, no HTTP and no write to the installed deployment.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
function evidenceCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

/** The same path, written the same way. */
function evidencePath(string $path): string {
    return str_replace('\\', '/', $path);
}

// --- 1. The cache is the sibling of the configuration it belongs to. ----------
$installed = new Repository($root . '/includes/config');
evidenceCheck(evidencePath($installed->cacheFile('universal-schema.cache.json'))
    === evidencePath($root . '/includes/cache/universal-schema.cache.json'),
    'The installed configuration owns the installed cache.');
evidenceCheck(evidencePath((new Repository($root . '/includes/config/modules'))->cacheFile('universal-schema.cache.json'))
    === evidencePath($root . '/includes/config/cache/universal-schema.cache.json'),
    'A configuration in another place owns its own cache.');

// --- 2. An activation of a temporary configuration never touches the
//        installed evidence. -----------------------------------------------
$installedCache = $root . '/includes/cache/universal-schema.cache.json';
$before = is_file($installedCache) ? hash_file('sha256', $installedCache) : null;
$beforeStamp = is_file($installedCache) ? filemtime($installedCache) : null;

$directory = sys_get_temp_dir() . '/omni-evidence-cache-' . bin2hex(random_bytes(8));
mkdir($directory . '/includes/config', 0700, true);
mkdir($directory . '/includes/cache', 0700, true);
register_shutdown_function(static function () use ($directory): void {
    foreach (scandir($directory . '/includes/config') ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') @unlink($directory . '/includes/config/' . $entry);
    }
    @rmdir($directory . '/includes/config');
    foreach (scandir($directory . '/includes/cache') ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') @unlink($directory . '/includes/cache/' . $entry);
    }
    @rmdir($directory . '/includes/cache');
    @rmdir($directory . '/includes');
    @rmdir($directory);
});

$repository = new Repository($directory . '/includes/config');
$repository->save('webengine', ['server_files' => 'xteam', 'SQL_DB_HOST' => 'synthetic', 'SQL_DB_PORT' => '1433',
    'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureGame', 'SQL_USE_2_DB' => false,
    'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10]);
$webengine = [];
require $root . '/includes/config/compatibility.php';
$registered = $webengine['file_compatibility'];

// The installed root with a temporary configuration: the pairing that used to
// publish synthetic evidence into the installed cache.
$modes = new ServerModes($root, $repository, $registered);
$facts = json_decode((string)file_get_contents($root . '/dev/fixtures/spk-schema.json'), true, 64, JSON_THROW_ON_ERROR);
$rows = [];
foreach ($facts['columns'] as $column) {
    $rows[] = ['table_name' => $column['table_name'], 'column_name' => $column['column_name'],
        'data_type' => $column['data_type'], 'max_length' => $column['max_length'], 'has_wzmd5' => false];
}
$fetch = static function (string $connection) use (&$rows): array { return $rows; };
$modes->activate('spk', $modes->revision(), $fetch);
evidenceCheck($modes->active() === 'spk', 'The synthetic profile activates.');

$after = is_file($installedCache) ? hash_file('sha256', $installedCache) : null;
$afterStamp = is_file($installedCache) ? filemtime($installedCache) : null;
evidenceCheck($before === $after && $beforeStamp === $afterStamp,
    'An activation of a temporary configuration leaves the installed evidence byte-identical.');

$ownCache = $directory . '/includes/cache/universal-schema.cache.json';
evidenceCheck(is_file($ownCache), 'The evidence is published in the cache of the configuration it was produced under.');
$envelope = json_decode((string)file_get_contents($ownCache), true);
evidenceCheck(is_array($envelope) && ($envelope['capabilities'] ?? null) !== null,
    'The published evidence carries the measured capabilities.');
evidenceCheck(($envelope['authority'] ?? 'x') === '',
    'Evidence produced without an activated contract is bound to no contract, and never to another one.');

// --- 3. The same rule holds for the manager the kernel serves. --------------
$source = (string)file_get_contents($root . '/includes/backend/src/Kernel.php');
evidenceCheck(strpos($source, "cacheFile('universal-schema.cache.json')") !== false,
    'The kernel resolves the evidence cache from the configuration it serves.');
foreach (['includes/backend/src/Game/ServerModes.php', 'admincp/modules/backend.php'] as $path) {
    $content = (string)file_get_contents($root . '/' . $path);
    evidenceCheck(strpos($content, "/includes/cache/universal-schema.cache.json'") === false,
        'No production path publishes evidence in a cache that belongs to another configuration: ' . $path);
}

echo 'PASS: ' . $checks . " evidence cache ownership checks. Temporary configuration and sanitized schema facts only; no database, HTTP or write to the installed deployment.\n";
