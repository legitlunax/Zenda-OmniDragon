<?php
declare(strict_types=1);
/** Isolated capability authority: an authoritative registry never inherits a global default. SQLite only. */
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
$directory = sys_get_temp_dir() . '/omni-capability-authority-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$previous = CapabilityRegistry::active();
try {
    $config = new Repository($directory);
    $db = dB::fromPdo(new PDO('sqlite::memory:'));
    $db->executeOrFail('CREATE TABLE Heroes (Hero TEXT, Owner TEXT, Job INTEGER, ExperienceLevel INTEGER, Rebirth INTEGER)');
    $db->executeOrFail("INSERT INTO Heroes VALUES ('Alpha','owner',16,120,3)");
    $aliases = [];
    $config->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
        'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);
    $provider = new ConnectionProvider($config, false, static function(string $name) use ($db, &$aliases): dB {
        $aliases[] = $name;
        return $db;
    });
    // A complete character domain: the reset column is mapped, so an allowed
    // capability returns stored values and a denied one returns zero.
    $mapping = ['domains' => ['character' => ['status' => 'matched', 'connection' => 'MuOnline', 'schema' => 'dbo',
        'table' => 'Heroes', 'columns' => [
            'name' => ['status' => 'matched', 'column' => 'Hero'],
            'account_id' => ['status' => 'matched', 'column' => 'Owner'],
            'class' => ['status' => 'matched', 'column' => 'Job'],
            'level' => ['status' => 'matched', 'column' => 'ExperienceLevel'],
            'resets' => ['status' => 'matched', 'column' => 'Rebirth'],
        ]]]];
    $resets = static function(CapabilityRegistry $registry) use ($provider, $mapping): int {
        $rows = (new UniversalDataAccess($provider, $mapping, $registry))->getAccountCharacterSummaries('owner');
        return (int)($rows[0]['resets'] ?? -1);
    };

    // The global registry allows resets. An authoritative registry must ignore it.
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags' => ['resets' => true, 'unreviewed' => true]]));
    // The authoritative phase must not even load the global fallback class.
    $trap = static function(string $class): void {
        if ($class === 'WebEngine\\Backend\\Game\\Features') {
            throw new LogicException('Forbidden fallback: ' . $class);
        }
    };
    spl_autoload_register($trap, true, true);
    try {
        $authoritative = new CapabilityRegistry(['flags' => [], 'authoritative' => true]);
        $check($authoritative->isAuthoritative(), 'An authoritative registry reports itself as authoritative.');
        $check(!(new CapabilityRegistry(['flags' => []]))->isAuthoritative(), 'A legacy registry is not authoritative.');
        $check($resets($authoritative) === 0,
            'An authoritative registry denies a capability it does not declare even when the global registry allows it.');
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => true], 'authoritative' => true])) === 3,
            'An authoritative registry applies a capability it declares.');
        $check($resets(new CapabilityRegistry(['flags' => ['resets' => false], 'authoritative' => true])) === 0,
            'An authoritative registry denies a capability it explicitly disables.');
        $check(!class_exists('WebEngine\\Backend\\Game\\Features', false),
            'An authoritative registry never loads the global capability fallback.');
        $check(!array_key_exists('authoritative', (new CapabilityRegistry(['flags' => [], 'authoritative' => true]))->toArray()),
            'The authoritative marker never changes the persisted registry payload.');
    } finally {
        spl_autoload_unregister($trap);
    }

    // Legacy callers keep the global default they always had.
    $check($resets(new CapabilityRegistry(['flags' => []])) === 3,
        'A legacy registry without an explicit statement keeps the global default.');

    // The legacy global veto is retained for callers that are not authoritative.
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags' => ['resets' => false]]));
    $check($resets(new CapabilityRegistry(['flags' => []])) === 0,
        'A legacy registry still honours a global capability veto.');
    $check($resets(new CapabilityRegistry(['flags' => ['resets' => true]])) === 3,
        'An explicit legacy registry statement still wins over the global veto.');
    $check(in_array('MuOnline', $aliases, true), 'Capability decisions read through the mapped logical connection.');
    echo 'PASS: ' . $checks . " capability authority checks. Synthetic registry and SQLite only; no installed configuration or game writes.\n";
} finally {
    CapabilityRegistry::setActive($previous);
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}
