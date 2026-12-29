<?php
declare(strict_types=1);
/**
 * The schema cache envelope is bound to the contract it was produced under.
 *
 * Evidence produced for another contract is not served for this one, so a
 * cache that belongs to a superseded draft cannot answer a read as if it
 * were current. A rescan binds the cache to the contract in force.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\SchemaCache;
use WebEngine\Backend\Database\Universal\UniversalDatabaseManager;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$metadata = [
    'Me_MuOnline' => [
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_ID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1, 'database_name' => 'FixtureAccount'],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Pwd', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Guid', 'data_type' => 'int', 'max_length' => 4, 'is_identity' => 1],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Email', 'data_type' => 'varchar', 'max_length' => 50],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Block', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Sno', 'data_type' => 'char', 'max_length' => 18],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Name', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'AccountStatus', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'AccountStatus', 'column_name' => 'IsOnline', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'AccountStatus', 'column_name' => 'GameServer', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'AccountStatus', 'column_name' => 'ClientIP', 'data_type' => 'varchar', 'max_length' => 15],
    ],
    'MuOnline' => [
        ['table_name' => 'AccountCharacters', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1, 'database_name' => 'FixtureGame'],
        ['table_name' => 'AccountCharacters', 'column_name' => 'SelectedChar', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot1', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot2', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot3', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot4', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot5', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Char_Name', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'Custom_Characters', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharClass', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharLevel', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharZen', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'StatPoints', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Strength', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Agility', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Vitality', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Energy', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Command', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Reset_Total', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'GrandReset_Total', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Inventory', 'data_type' => 'varbinary', 'max_length' => 760],
        ['table_name' => 'Custom_Characters', 'column_name' => 'MapId', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'PosX', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'PosY', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'RuudMoney', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Warehouse', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'Warehouse', 'column_name' => 'VaultItems', 'data_type' => 'varbinary', 'max_length' => 1200],
        ['table_name' => 'Warehouse', 'column_name' => 'Zen', 'data_type' => 'int', 'max_length' => 4],
    ],
];

$directory = sys_get_temp_dir() . '/omni-cache-binding-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
mkdir($directory . '/cache', 0700, true);
try {
    $config = new Repository($directory);
    $settings = ['server_files' => 'xteam', 'SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => '1433',
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
    $config->save('webengine', $settings);
    $cacheFile = $directory . '/cache/universal-schema.cache.json';

    // A legacy profile has no contract, so its evidence carries no authority.
    $check(AutoDraftRuntime::cacheAuthority($config) === '',
        'A legacy profile has no cached-evidence authority.');

    // The envelope records the authority it was produced under.
    $cache = new SchemaCache($cacheFile);
    $cache->write('fingerprint-a', ['domains' => []], ['flags' => []], [], 'authority-a');
    $envelope = $cache->read();
    $check(($envelope['authority'] ?? '') === 'authority-a',
        'The envelope records the authority it was produced under.');
    $check($cache->read(null, 'authority-a') !== null,
        'Evidence produced under an authority is served for that authority.');
    $check($cache->read(null, 'authority-b') === null,
        'Evidence produced under another authority is not served.');
    $check($cache->authorityMismatch('authority-b') === true && $cache->authorityMismatch('authority-a') === false,
        'A foreign authority is reported as a mismatch.');

    // An envelope written before the binding existed belongs to no contract,
    // which is the legacy profile.
    $legacyFile = $directory . '/cache/legacy-schema.cache.json';
    file_put_contents($legacyFile, (string)json_encode(['version' => 1, 'fingerprint' => 'legacy',
        'updated_at' => '2026-01-01T00:00:00+00:00', 'manual_overrides' => [], 'mapping' => [], 'capabilities' => []]));
    $legacyCache = new SchemaCache($legacyFile);
    $check($legacyCache->read(null, '') !== null,
        'An envelope written before the binding belongs to the legacy profile.');
    $check($legacyCache->read(null, 'draft-revision') === null,
        'An envelope written before the binding is not served to a draft.');

    // The active contract is the authority of the evidence in force.
    $contract = ['version' => 1, 'target' => str_repeat('a', 64), 'mappings' => ['_TBL_MI_' => 'Custom_Accounts'],
        'catalog' => [], 'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [], 'capabilities' => [], 'limits' => [], 'gens_rank_mode' => 'ordinal'];
    $config->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
    $authority = AutoDraftRuntime::cacheAuthority($config);
    $check($authority === Repository::revisionOf($contract),
        'The active contract is the authority of the evidence in force.');

    // A scan binds the cache to the contract in force.
    $provider = new ConnectionProvider($config, false, static fn(string $logical) => throw new RuntimeException('No database connection is opened by a synthetic scan.'));
    $manager = new UniversalDatabaseManager($provider, $config, $cacheFile);
    $report = $manager->sync($metadata);
    $written = (new SchemaCache($cacheFile))->read();
    $check(($written['authority'] ?? '') === $authority,
        'A scan binds the cache to the contract in force.');
    $check(($written['fingerprint'] ?? '') === (string)$report['fingerprint'],
        'The bound envelope keeps the scanned schema fingerprint.');

    // Evidence from another contract is not served, even when the schema
    // fingerprint is the same.
    $foreign = new SchemaCache($cacheFile);
    $foreign->write((string)$report['fingerprint'], ['domains' => ['character' => ['status' => 'matched', 'table' => 'Foreign_Characters', 'columns' => []]]],
        ['flags' => []], [], 'another-contract');
    $bound = new UniversalDatabaseManager($provider, $config, $cacheFile);
    $sdk = $bound->dataAccess();
    $check($sdk->mapping() === [],
        'Evidence from another contract is not served to the SDK.');

    // A rescan binds the envelope back to the contract in force.
    $rescanned = new UniversalDatabaseManager($provider, $config, $cacheFile);
    $again = $rescanned->sync($metadata);
    $rebound = (new SchemaCache($cacheFile))->read();
    $check(($rebound['authority'] ?? '') === $authority,
        'A rescan binds the envelope back to the contract in force.');
    $check(($again['from_cache'] ?? true) === false,
        'A foreign envelope is detected instead of reused.');

    // An envelope that belongs to the contract in force is served.
    $matching = new UniversalDatabaseManager($provider, $config, $cacheFile);
    $served = $matching->dataAccess();
    $check($served->mapping() !== [],
        'An envelope that belongs to the contract in force is served.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    foreach (glob($directory . '/cache/*') ?: [] as $file) @unlink($file);
    @rmdir($directory . '/cache');
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft cache binding checks. Synthetic schema and no database.\n";
