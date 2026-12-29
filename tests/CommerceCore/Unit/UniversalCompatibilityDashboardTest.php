<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CompatibilityDashboard;
use WebEngine\Backend\Database\Universal\UniversalDatabaseManager;
use WebEngine\Backend\Database\Universal\DiscoveryEngine;
use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\CapabilityDetector;
use WebEngine\Backend\Database\Universal\SchemaCache;
use WebEngine\Backend\Modules\ExampleFutureModule;

return static function(callable $check, callable $throws): void {
    $root = dirname(__DIR__, 3);
    $reviewPath = (require $root.'/dev/fixtures/schema-review.php')();
    $check(is_file($reviewPath), 'Schema review artifact is available');

    $artifact = json_decode((string)file_get_contents($reviewPath), true);
    $check(is_array($artifact) && isset($artifact['databases']), 'Artifact contains databases');
    
    $dbByName = [];
    foreach ($artifact['databases'] as $db) {
        if (isset($db['database_name'])) {
            $dbByName[$db['database_name']] = $db;
        }
    }

    $tmpCache = sys_get_temp_dir() . '/compat_dash_test_' . bin2hex(random_bytes(6)) . '.json';
    $configRepo = new Repository($root . '/includes/config');
    $connections = new ConnectionProvider($configRepo, false);
    $manager = new UniversalDatabaseManager($connections, $configRepo, $tmpCache);
    $dashboard = new CompatibilityDashboard();

    // 1. Test Overview Generation across all 11 MSSQL Databases
    $expectedDatabases = [
        'DarksTeam', 'Kayito97k', 'MuDev99b', 'KGEmu', 'MatrixEmu',
        'MSPro', 'MuOnline31', 'MuOnline97D', 'SPK', 'ssemu', 'MuDevS21'
    ];

    $lastCatalog = null;
    foreach ($expectedDatabases as $dbName) {
        $check(isset($dbByName[$dbName]), "Database {$dbName} is cataloged");
        $dbData = $dbByName[$dbName];
        $cols = $dbData['columns'] ?? [];
        $check(!empty($cols), "{$dbName} has non-empty column metadata");

        $discovery = new DiscoveryEngine();
        $catalog = $discovery->fromMetadata([
            'MuOnline' => $cols,
            'Me_MuOnline' => $cols,
        ]);
        $lastCatalog = $catalog;

        $mapper = new SemanticMapper();
        $mapping = $mapper->map($catalog);
        $detector = new CapabilityDetector();
        $capabilities = $detector->detect($mapping, $catalog);

        // Populate temporary cache for manager to sync
        $cache = new SchemaCache($tmpCache);
        $cache->write((string)$catalog['fingerprint'], $mapping, $capabilities);

        $overview = $dashboard->getOverview($manager, $catalog);
        $check($overview['ready'] === true, "{$dbName}: Dashboard marks database ready");
        $expectedCommerceStatus = ($dbName === 'MuDevS21') ? 'mapped' : 'verified';
        $check($overview['modules']['item_market']['status'] === $expectedCommerceStatus, "{$dbName}: item_market is {$expectedCommerceStatus}");
        $check($overview['modules']['workshop']['status'] === $expectedCommerceStatus, "{$dbName}: workshop is {$expectedCommerceStatus}");
        $check(isset($overview['adapter_family']), "{$dbName}: Adapter family identified");
        $check(isset($overview['codec_probe']['status']) || isset($overview['codec']['status']), "{$dbName}: Missing commerce contract cannot crash the compatibility overview");
        $check(is_array($overview['modules']) && count($overview['modules']) === 12, "{$dbName}: All 12 modules present in compatibility matrix");

        // Verify specific module assertions per database family
        if ($dbName === 'DarksTeam') {
            $check($overview['modules']['vip_store']['status'] === 'mapped', 'DarksTeam: VIP account prerequisite mapped, not live certified');
            $check($overview['modules']['guilds']['status'] === 'mapped', 'DarksTeam: Guild prerequisites mapped with adaptive G_Level mapper');
            $check($overview['slot_count'] === 5, 'DarksTeam: 5 character slots detected');
        } elseif ($dbName === 'Kayito97k') {
            $check($overview['modules']['support_tickets']['status'] === 'mapped', 'Kayito97k: Support account prerequisite mapped, not live certified');
            $check($overview['item_format']['item_bytes'] === 10, 'Kayito97k: 10-byte item codec identified');
        } elseif (in_array($dbName, ['MSPro', 'MuOnline31', 'MuOnline97D'], true)) {
            $check($overview['slot_count'] === 10, "{$dbName}: 10 character slots dynamically detected");
            $check($overview['modules']['character_market']['features']['Slot Layout'] === '10 Character Slots', "{$dbName}: Character Market recognizes 10 slots");
        } elseif ($dbName === 'MuDevS21') {
            $check($overview['slot_count'] === 10, 'MuDevS21: 10 character slots detected');
            $check($overview['modules']['character_market']['features']['S21 Dual Identity'] === 'Synchronized (CharacterIndex)', 'MuDevS21: Season 21 dual-identity synchronized');
        }

        // Test Tab HTML Rendering
        $html = $dashboard->renderTab($overview, '?module=backend&tab=compatibility');
        $check(strpos($html, 'Universal Database Compatibility Matrix') !== false, "{$dbName}: Tab renders heading");
        $check(strpos($html, 'Future Module Developer Standard') !== false, "{$dbName}: Tab renders future module SDK documentation");
        $check(strpos($html, 'Rankings') !== false, "{$dbName}: Tab renders rankings module");
        $check(strpos($html, 'Re-Scan') !== false, "{$dbName}: Tab renders self-healing action");
        $check(strpos($html, 'guaranteed 100%') === false && strpos($html, '>Certified<') === false, "{$dbName}: Dashboard does not claim live certification");
        $check(strpos($html, 'UniversalDataAccessInterface') !== false && strpos($html, "'character_zen'") !== false, "{$dbName}: SDK example uses interface and explicit character currency");
    }

    // 2. Test Drift Detection & Self-Healing
    if ($lastCatalog !== null) {
        $manager->cache()->write('stale-hash-12345', ['ready' => true, 'adapter_family' => 'xteam'], []);
        $syncReport = $manager->sync($lastCatalog);
        $check($syncReport['drifted'] === true, 'Drift detected when cached catalog hash does not match live hash');
        $check($syncReport['fingerprint'] === (string)$lastCatalog['fingerprint'], 'Manager self-heals by updating to live fingerprint');
    }

    // 3. Test Future Module Developer Standard via ExampleFutureModule
    $futureModule = new ExampleFutureModule();

    // Verify module uses UniversalModuleTrait and has universalDb()
    $check(method_exists($futureModule, 'universalDb'), 'ExampleFutureModule exposes universalDb()');
    $check(method_exists($futureModule, 'assertAccountOffline'), 'ExampleFutureModule exposes assertAccountOffline()');
    $check(method_exists($futureModule, 'adjustCurrency'), 'ExampleFutureModule exposes adjustCurrency()');
    $check(method_exists($futureModule, 'supportsFeature'), 'ExampleFutureModule exposes supportsFeature()');

    $incomplete = $dashboard->getOverview($manager, ['MuOnline' => []]);
    $check(!$incomplete['ready'], 'Empty catalog cannot be reported ready');
    foreach ($incomplete['modules'] as $module) {
        $check(!in_array($module['status'], ['verified', 'mapped'], true), 'Missing prerequisites never produce compatible status');
    }
    $incompleteHtml = $dashboard->renderTab($incomplete, '?module=backend&tab=compatibility');
    $check(strpos($incompleteHtml, 'Mapping Incomplete') !== false, 'Failed rescan is visibly incomplete, not auto-healed');

    // Clean up temporary cache
    if (is_file($tmpCache)) {
        @unlink($tmpCache);
    }
};
