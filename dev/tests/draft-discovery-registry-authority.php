<?php
declare(strict_types=1);
/**
 * Isolated discovery-registry authority: an activated draft is not overruled
 * by the schema discovery registry.
 *
 * Each mode runs in its own process; the published constants decide which
 * authority is in force and PHP constants cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$mode = (string)($argv[1] ?? '');

// Parent: every mode runs in its own process so the published constants stay isolated.
if ($mode === '') {
    $failed = [];
    foreach (['draft-denies', 'draft-grants', 'draft-agrees', 'legacy'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated discovery registry mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || trim($errors) !== '') $failed[] = $child . ': ' . trim($output . ' ' . $errors);
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo "PASS: discovery registry authority modes passed in isolated processes. Synthetic registry and SQLite only.\n";
    exit;
}

// The draft publishes its capabilities and the authority marker. A legacy
// profile publishes the same constants without the marker.
if ($mode === 'draft-denies' || $mode === 'draft-grants' || $mode === 'draft-agrees') {
    define('WEBENGINE_GAME_CAPABILITIES', ['resets' => $mode !== 'draft-denies', 'granted' => true]);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 40]);
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
}

$directory = sys_get_temp_dir() . '/omni-discovery-registry-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$previous = CapabilityRegistry::active();
try {
    $config = new Repository($directory);
    $db = dB::fromPdo(new PDO('sqlite::memory:'));
    $db->executeOrFail('CREATE TABLE Heroes (Hero TEXT, Owner TEXT, Job INTEGER, ExperienceLevel INTEGER, Rebirth INTEGER)');
    $db->executeOrFail("INSERT INTO Heroes VALUES ('Alpha','owner',16,120,3)");
    $config->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
        'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);
    $provider = new ConnectionProvider($config, false, static function(string $name) use ($db): dB { return $db; });
    // A complete character domain: an allowed capability returns the stored
    // reset count and a denied one returns zero.
    $mapping = ['domains' => ['character' => ['status' => 'matched', 'connection' => 'MuOnline', 'schema' => 'dbo',
        'table' => 'Heroes', 'columns' => [
            'name' => ['status' => 'matched', 'column' => 'Hero'],
            'account_id' => ['status' => 'matched', 'column' => 'Owner'],
            'class' => ['status' => 'matched', 'column' => 'Job'],
            'level' => ['status' => 'matched', 'column' => 'ExperienceLevel'],
            'resets' => ['status' => 'matched', 'column' => 'Rebirth'],
        ]]]];
    $resets = static function(?CapabilityRegistry $registry) use ($provider, $mapping): int {
        $rows = (new UniversalDataAccess($provider, $mapping, $registry))->getAccountCharacterSummaries('owner');
        return (int)($rows[0]['resets'] ?? -1);
    };

    if ($mode === 'draft-denies') {
        // Discovery evidence grants the capability; the activated draft denies
        // it. The draft is the authority, so the read is denied.
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => true]])) === 0,
            'A discovery registry cannot grant a capability the activated draft denies.');
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => false]])) === 0,
            'A discovery registry that agrees with the draft denies the capability.');
        $check($resets(new CapabilityRegistry(['flags' => []])) === 0,
            'A discovery registry without a statement cannot grant a capability the draft denies.');
    } elseif ($mode === 'draft-grants') {
        // The draft grants the capability, but the runtime mapping is still the
        // discovery mapping. A discovery denial fails closed instead of
        // querying a mapping the draft did not declare.
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => false]])) === 0,
            'A discovery registry may still deny a capability the activated draft grants.');
        $check($resets(new CapabilityRegistry(['flags' => []])) === 3,
            'A discovery registry without a statement keeps the activated draft decision.');
    } elseif ($mode === 'draft-agrees') {
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => true]])) === 3,
            'A discovery registry that agrees with the activated draft applies the capability.');
        // The opt-in draft reader owns an authoritative registry and is unchanged.
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => true], 'authoritative' => true])) === 3,
            'An authoritative registry applies the capability it declares.');
        $check($resets(new CapabilityRegistry(['flags' => [], 'authoritative' => true])) === 0,
            'An authoritative registry denies a capability it does not declare.');
    } else {
        // A legacy installation keeps the discovery decision it always had.
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => true]])) === 3,
            'A legacy installation keeps the discovery registry decision.');
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => false]])) === 0,
            'A legacy installation keeps the discovery registry veto.');
        $check($resets(new CapabilityRegistry(['flags' => []])) === 3,
            'A legacy installation keeps the global capability default.');
    }
    echo 'PASS: ' . $checks . ' ' . $mode . " discovery registry authority checks. Synthetic registry and SQLite only.\n";
} finally {
    CapabilityRegistry::setActive($previous);
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

