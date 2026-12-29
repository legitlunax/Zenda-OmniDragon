<?php
declare(strict_types=1);
/**
 * Profile export translation: a migrated draft names the storage containers
 * the schema evidence measured, so the storage path stops answering from the
 * discovery exactly like the profile-free draft does.
 *
 * The warehouse containers have no runtime constant, so the deployed adapter
 * cannot state them. The schema evidence can, so the migration translates the
 * containers it measured into the draft's own declaration. Without evidence
 * the export states no container and the storage path keeps the discovery.
 *
 * Synthetic schema and synthetic configuration only: no database, no HTTP,
 * no activation and no installed configuration change.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

$webengine = [];
require $root . '/includes/config/compatibility.php';
$registered = $webengine['file_compatibility'];

$settings = [
    'server_files' => 'kayito97k',
    'SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => '1433', 'SQL_DB_NAME' => 'FixtureGame',
    'SQL_DB_2_NAME' => 'FixtureGame', 'SQL_USE_2_DB' => false,
    'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
    'SQL_PASSWORD_ENCRYPTION' => 'wzmd5', 'SQL_ENABLE_MD5' => true,
    'SQL_SHA256_SALT' => 'fixture-salt-material',
    'username_max_len' => 10, 'password_max_len' => 10,
];

/**
 * The synthetic schema every mode discovers.
 *
 * The character table carries the same roles as the account warehouse - an
 * account identifier, a payload and a balance - so it must never be named
 * as a container, not even when the character domain itself does not resolve.
 */
$schema = static function (bool $warehouse, bool $items, bool $extWarehouse, bool $character = false, bool $vault = false): array {
    $column = static fn(string $table, string $name, string $type, int $length): array => [
        'table_name' => $table, 'column_name' => $name, 'data_type' => $type, 'max_length' => $length,
    ];
    $metadata = ['MuOnline' => [
        $column('MEMB_INFO', 'memb___id', 'varchar', 50), $column('MEMB_INFO', 'memb__pwd', 'varchar', 50),
        $column('MEMB_INFO', 'memb_guid', 'int', 50), $column('MEMB_INFO', 'mail_addr', 'varchar', 50),
        $column('MEMB_INFO', 'bloc_code', 'int', 50), $column('MEMB_INFO', 'sno__numb', 'int', 50),
        $column('MEMB_INFO', 'memb_name', 'varchar', 50),
        $column('MEMB_STAT', 'memb___id', 'varchar', 50), $column('MEMB_STAT', 'ConnectStat', 'int', 50),
        $column('MEMB_STAT', 'ServerName', 'varchar', 50), $column('MEMB_STAT', 'IP', 'varchar', 50),
        $column('MEMB_STAT', 'OnlineHours', 'int', 50),
        $column('AccountCharacter', 'Id', 'varchar', 50), $column('AccountCharacter', 'GameID1', 'varchar', 50),
        $column('AccountCharacter', 'GameID2', 'varchar', 50), $column('AccountCharacter', 'GameIDC', 'varchar', 50),
    ], 'Me_MuOnline' => []];
    if ($character) {
        // A character table without the character anchors: the character
        // domain does not resolve, and the table still carries the roles of
        // an account warehouse.
        $metadata['MuOnline'][] = $column('Character', 'Name', 'varchar', 50);
        $metadata['MuOnline'][] = $column('Character', 'AccountID', 'varchar', 50);
        $metadata['MuOnline'][] = $column('Character', 'Inventory', 'varbinary', 760);
        $metadata['MuOnline'][] = $column('Character', 'Money', 'int', 50);
    }
    if ($warehouse) {
        $metadata['MuOnline'][] = $column('warehouse', 'memb___id', 'varchar', 50);
        if ($items) $metadata['MuOnline'][] = $column('warehouse', 'Items', 'varbinary', 1920);
        $metadata['MuOnline'][] = $column('warehouse', 'Money', 'int', 50);
        $metadata['MuOnline'][] = $column('warehouse', 'pw', 'int', 50);
    }
    if ($extWarehouse) {
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'memb___id', 'varchar', 50);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Items', 'varbinary', 1920);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Money', 'int', 50);
        $metadata['MuOnline'][] = $column('ExtWarehouse', 'Number', 'int', 50);
    }
    if ($vault) {
        $metadata['MuOnline'][] = $column('T_Vault', 'memb___id', 'varchar', 50);
        $metadata['MuOnline'][] = $column('T_Vault', 'Items', 'varbinary', 1920);
        $metadata['MuOnline'][] = $column('T_Vault', 'Money', 'int', 50);
        $metadata['MuOnline'][] = $column('T_Vault', 'pw', 'int', 50);
    }
    return $metadata;
};

$directory = sys_get_temp_dir() . '/omni-profile-translation-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', $settings);
    $modes = new ServerModes($root, $repository, $registered);
    $runtime = new AutoDraftRuntime($repository);

    // Without evidence the export states no storage container, and the
    // storage path keeps the discovery exactly like the profile it replaces.
    $plain = $modes->exportAutoDraft('kayito97k');
    $check(!array_key_exists('storage', $plain), 'An export without evidence states no storage container.');
    $check(!isset($plain['mappings']['_TBL_WH_']), 'An export without evidence states no warehouse mapping.');
    $profileKeys = [];
    foreach ($plain['catalog'] as $group) {
        $profileKeys[$group['table']['key']] = true;
        foreach ($group['columns'] as $key=>$_) $profileKeys[$key] = true;
    }
    $check(count($plain['mappings']) === count($profileKeys),
        'An export without evidence carries the deployed adapter mappings only.');
    $check(array_diff_key($plain['mappings'], $profileKeys) === [],
        'An export without evidence names no identifier the deployed adapter does not name.');

    // The evidence names the containers the deployed adapter cannot state.
    $evidence = $schema(true, true, true);
    $migrated = $modes->exportAutoDraft('kayito97k', $evidence);
    $declaration = $migrated['storage']['containers'] ?? [];
    $check(isset($declaration['warehouse'], $declaration['ext_warehouse']),
        'The migrated draft names the storage containers the evidence measured.');
    $check(($migrated['storage']['version'] ?? null) === 1, 'The migrated draft states the storage contract version.');
    $check(($migrated['mappings'][$declaration['warehouse']['table']] ?? '') === 'warehouse',
        'The named warehouse carries the measured table.');
    $check(($migrated['mappings'][$declaration['warehouse']['items']] ?? '') === 'Items',
        'The named warehouse carries the measured payload column.');
    $check(($migrated['mappings'][$declaration['ext_warehouse']['table']] ?? '') === 'ExtWarehouse',
        'The named extended warehouse carries the measured table.');
    $check(($migrated['mappings'][$declaration['ext_warehouse']['vault_number']] ?? '') === 'Number',
        'The named extended warehouse carries the measured vault column.');
    $check(isset($migrated['catalog'][$declaration['warehouse']['table']]),
        'The named warehouse owns a catalog group.');
    $check(AutoDraftRuntime::validate($migrated) === $migrated, 'The migrated contract validates.');
    $resolved = AutoDraftRuntime::storageContract($migrated);
    $check(($resolved['containers']['warehouse']['table'] ?? '') === 'warehouse',
        'The migrated draft resolves the reviewed warehouse table.');
    $check(($resolved['containers']['warehouse']['columns']['items'] ?? '') === 'Items',
        'The migrated draft resolves the reviewed warehouse payload column.');
    $check(($resolved['containers']['ext_warehouse']['columns']['vault_number'] ?? '') === 'Number',
        'The migrated draft resolves the reviewed vault column.');

    // The character table carries the roles of an account warehouse, so it is
    // never named as a container - not even when the character domain itself
    // does not resolve.
    $characterOnly = $modes->exportAutoDraft('kayito97k', $schema(false, true, false, true));
    $check(!isset($characterOnly['storage']['containers']['warehouse']),
        'The character table is never named as the account warehouse.');
    $check(!isset($characterOnly['storage']['containers']['ext_warehouse']),
        'The character table is never named as the extended warehouse.');
    $check(!isset($characterOnly['mappings']['_TBL_WH_']),
        'A schema without a warehouse produces no warehouse mapping.');

    // A container the evidence did not measure completely keeps the
    // discovery, and the export still succeeds.
    $partial = $modes->exportAutoDraft('kayito97k', $schema(true, false, true));
    $check(!isset($partial['storage']['containers']['warehouse']),
        'An incomplete warehouse is not named by the migrated draft.');
    $check(isset($partial['storage']['containers']['ext_warehouse']),
        'A complete extended warehouse is still named by the migrated draft.');
    $check(AutoDraftRuntime::validate($partial) === $partial, 'The partially translated contract validates.');

    // The activation check verifies the named container against the installed
    // schema, so a container the schema no longer has refuses the activation.
    $runtime->stage($migrated, $runtime->revision());
    $fetch = static function (string $connection) use ($evidence): array { return $evidence[$connection] ?? []; };
    $report = $runtime->check($fetch);
    $groups = [];
    foreach (($report['groups'] ?? []) as $group) $groups[$group['key'] ?? ''] = $group['status'] ?? '';
    $check(($groups['_TBL_WH_'] ?? '') === 'matched',
        'The activation check verifies the container the migrated draft names.');
    $drifted = $evidence;
    $drifted['MuOnline'] = array_values(array_filter($drifted['MuOnline'],
        static function (array $row): bool { return $row['table_name'] !== 'warehouse'; }));
    $driftFetch = static function (string $connection) use ($drifted): array { return $drifted[$connection] ?? []; };
    $driftReport = $runtime->check($driftFetch);
    $driftGroups = [];
    foreach (($driftReport['groups'] ?? []) as $group) $driftGroups[$group['key'] ?? ''] = $group['status'] ?? '';
    $check(($driftGroups['_TBL_WH_'] ?? '') !== 'matched',
        'A named container the schema no longer has refuses the activation.');
    $check(($driftReport['ok'] ?? true) === false, 'The drifted schema fails the activation check.');

    // A container column that belongs to another catalog group is refused
    // instead of being stored as a valid contract.
    $broken = $migrated;
    $broken['storage']['containers']['warehouse']['items'] = '_CLMN_CHR_NAME_';
    $reject(static fn() => AutoDraftRuntime::validate($broken),
        'A container column that belongs to another catalog group is refused.');

    // The migration measures the container the deployed runtime addressed, so
    // a stored discovery correction names the same warehouse the runtime read.
    $repository->save('webengine', array_replace($settings,
        ['universal_database' => ['manual_overrides' => ['domain.warehouse.table' => 'T_Vault']]]));
    $corrected = $modes->exportAutoDraft('kayito97k', $schema(true, true, true, false, true));
    $correctedDeclaration = $corrected['storage']['containers'] ?? [];
    $check(($corrected['mappings'][$correctedDeclaration['warehouse']['table'] ?? ''] ?? '') === 'T_Vault',
        'The migration measures the container the deployed runtime addressed.');
    $repository->save('webengine', $settings);
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft profile translation checks. Synthetic schema and configuration only; no database, HTTP or activation.\n";
