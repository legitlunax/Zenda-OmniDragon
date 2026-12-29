<?php
declare(strict_types=1);
/**
 * A commerce contract must be obtainable for a deployment's own schema.
 *
 * The universal draft is the sole mapping authority, so the identifiers come
 * from the draft. Two paths used to dead-end:
 *
 *  - the legacy import staged the legacy table names as they were, and the
 *    contract was then refused for conflicting with the discovered draft;
 *  - preparing a candidate demanded a legacy settings set, so a deployment
 *    that never configured the legacy commerce package could prepare none.
 *
 * This fixture proves that a draft with its own identifiers yields a complete
 * candidate, that a legacy import binds to the draft instead of conflicting
 * with it, that the activated draft then resolves the commerce contract, and
 * that an identifier that does not match the draft is still refused.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\Presets;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    if (!$ok) { $failures[] = $label; return; }
    ++$checks;
};

// A deployment whose discovered tables are NOT the profile defaults.
$site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_DB_2_NAME' => 'SyntheticAccounts', 'SQL_USE_2_DB' => true];
$commerce = Presets::defaults('muemu');
$commerce['mappings']['account']['table'] = 'SiteAccounts';
$commerce['mappings']['account']['key'] = 'LoginName';
$commerce['mappings']['status']['table'] = 'SessionState';
$commerce['mappings']['status']['key'] = 'LoginName';
$commerce['mappings']['character']['table'] = 'Heroes';
$commerce['mappings']['character']['owner'] = 'OwnerLogin';
$commerce['mappings']['warehouse']['table'] = 'Vaults';
$bindings = [
    'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
    'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
    'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
];
$contract = ['version' => 1, 'target' => AutoDraftRuntime::target($site), 'mappings' => [], 'catalog' => [],
    'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
    'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal'];
foreach ($bindings as $entity => [$table, $connection, $fields]) {
    $contract['mappings'][$table] = $commerce['mappings'][$entity]['table'];
    $columns = [];
    foreach ($fields as $field => $key) { $contract['mappings'][$key] = $commerce['mappings'][$entity][$field]; $columns[$key] = ['label' => $field]; }
    if ($entity === 'account') foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) { $contract['mappings'][$key] = $column; $columns[$key] = ['label' => $column]; }
    $contract['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
}
unset($contract['commerce']);

// 1. A candidate is prepared from the draft and the reviewed serial evidence.
$preset = Presets::defaults('muemu');
$candidate = null;
$refusal = '';
try {
    $candidate = CommerceCandidate::fromDraft($contract, ['serial' => $preset['serial']], $site);
} catch (\Throwable $error) {
    $refusal = $error->getMessage();
}
$check($candidate !== null, 'A draft and the reviewed serial evidence yield a complete commerce candidate: ' . $refusal);
if ($candidate !== null) {
    $check(($candidate['mappings']['character']['table'] ?? '') === 'Heroes',
        'The candidate takes the character table from the draft');
    $check(($candidate['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
        'The candidate takes the character owner column from the draft');
    $check(($candidate['mappings']['account']['table'] ?? '') === 'SiteAccounts',
        'The candidate takes the account table from the draft');
    $check(($candidate['mappings']['character']['database'] ?? '') === 'game',
        'The candidate takes the logical connection from the draft');
    $check(($candidate['mappings']['character']['schema'] ?? '') === 'dbo',
        'The candidate names the explicit schema');
    $check(isset($candidate['mappings']['character']['slots'], $candidate['mappings']['character']['width'],
        $candidate['mappings']['character']['height'], $candidate['mappings']['character']['offset']),
        'The candidate carries the reviewed geometry');
    $check(($candidate['format_verified'] ?? true) === false,
        'A prepared candidate is not a format approval');
    $check(($candidate['allow_unreviewed_serial_allocator'] ?? true) === false,
        'A prepared candidate never allows an unreviewed serial allocator');
    $check(($candidate['subsystems'] ?? null) === ['storage' => false, 'economy' => false, 'recipes' => false],
        'A prepared candidate keeps every subsystem switched off');
    $check(($candidate['enabled'] ?? true) === false, 'A prepared candidate never enables commerce');
}

// 1b. The serial evidence is an owner decision and is never inferred.
$serialRefusal = '';
try {
    CommerceCandidate::fromDraft($contract, [], $site);
} catch (\Throwable $error) {
    $serialRefusal = $error->getMessage();
}
$check($serialRefusal !== '', 'A candidate without the reviewed serial evidence is refused');
$check(strpos($serialRefusal, 'reviewed item serial evidence') !== false,
    'The refusal names the missing serial evidence: ' . $serialRefusal);

// 2. A legacy import binds to the draft instead of conflicting with it.
$directory = sys_get_temp_dir() . '/sdk-commerce-preparation-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repo = new Repository($directory);
    $site['game_autodraft']['draft'] = $contract;
    $repo->save('webengine', $site);
    $runtime = new AutoDraftRuntime($repo);

    // Legacy settings that name entirely different tables.
    $legacy = Presets::defaults('muemu');
    $legacy['mappings']['account']['table'] = 'LegacyAccounts';
    $legacy['mappings']['account']['key'] = 'LegacyLogin';
    $legacy['mappings']['status']['table'] = 'LegacyStatus';
    $legacy['mappings']['character']['table'] = 'LegacyHeroes';
    $legacy['mappings']['character']['owner'] = 'LegacyOwner';
    $legacy['mappings']['warehouse']['table'] = 'LegacyVaults';
    $legacy['format_verified'] = true;
    $legacy['format_evidence'] = 'Owner reviewed the legacy layout.';

    $staged = null;
    $importRefusal = '';
    try {
        $staged = CommerceGatewayFactory::stageLegacy($repo, $legacy, $runtime->revision());
    } catch (\Throwable $error) {
        $importRefusal = $error->getMessage();
    }
    $check($staged !== null, 'A legacy import binds to the draft instead of conflicting with it: ' . $importRefusal);
    if ($staged !== null) {
        $check(($staged['commerce']['mappings']['character']['table'] ?? '') === 'Heroes',
            'The imported contract takes the character table from the draft');
        $check(($staged['commerce']['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
            'The imported contract takes the character owner column from the draft');
        $check(($staged['commerce']['format_verified'] ?? false) === true,
            'A migration keeps the owner reviewed format approval it carried');
        $check(($staged['commerce']['format_evidence'] ?? '') === 'Owner reviewed the legacy layout.',
            'A migration keeps the owner reviewed format evidence');
        $check(($staged['commerce']['enabled'] ?? true) === false,
            'An import never enables commerce');
    }

    // 3. The activated draft then resolves the commerce contract.
    // The metadata the draft check reads: each mapped column carries the type
    // its role declares, and a blob column carries its declared geometry.
    $typeOf = static function (string $key): string {
        $binary = ['_CLMN_CHR_INV_', '_CLMN_CHR_MAGIC_L_', '_CLMN_CHR_QUEST_'];
        $numeric = ['_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_ZEN_', '_CLMN_MEMBID_',
            '_CLMN_CHR_RSTS_', '_CLMN_CHR_GRSTS_', '_CLMN_CONNSTAT_', '_CLMN_BLOCCODE_'];
        if (in_array($key, $binary, true)) return 'varbinary';
        if (in_array($key, $numeric, true)) return 'int';
        return 'varchar';
    };
    $geometry = [];
    foreach ($staged['commerce']['mappings'] as $entity => $map) {
        if (!is_array($map) || empty($map['binary'])) continue;
        $logical = ($map['database'] ?? '') === 'account' ? 'Me_MuOnline' : 'MuOnline';
        $geometry[$logical . '|' . $map['table'] . '|' . $map['binary']] = (int)$map['slots'] * (int)$staged['commerce']['item_bytes'];
    }
    $metadata = ['MuOnline' => [], 'Me_MuOnline' => []];
    $rows = [];
    foreach ($contract['catalog'] as $group) {
        $table = $contract['mappings'][$group['table']['key']];
        foreach ($group['columns'] as $key => $column) {
            $name = $contract['mappings'][$key];
            $identity = $group['connection'] . '|' . $table . '|' . $name;
            $rows[$identity] = ['connection' => $group['connection'], 'table_name' => $table, 'column_name' => $name,
                'data_type' => $typeOf($key), 'max_length' => $geometry[$identity] ?? 50];
        }
    }
    foreach ($staged['commerce']['mappings'] as $entity => $map) {
        if (!is_array($map)) continue;
        $logical = ($map['database'] ?? '') === 'account' ? 'Me_MuOnline' : 'MuOnline';
        foreach (['key', 'owner', 'blocked', 'personal_id', 'online', 'disconnected_at', 'class', 'level',
            'reset', 'grand_reset', 'binary', 'money', 'password', 'number'] as $field) {
            $name = $map[$field] ?? null;
            if (!is_string($name) || $name === '') continue;
            $identity = $logical . '|' . $map['table'] . '|' . $name;
            if (isset($rows[$identity])) continue;
            $rows[$identity] = ['connection' => $logical, 'table_name' => $map['table'], 'column_name' => $name,
                'data_type' => $field === 'binary' ? 'varbinary' : 'varchar',
                'max_length' => $field === 'binary' ? ((int)$map['slots'] * (int)$staged['commerce']['item_bytes']) : 50];
        }
    }
    foreach ($rows as $row) {
        $metadata[$row['connection']][] = ['table_name' => $row['table_name'], 'column_name' => $row['column_name'],
            'data_type' => $row['data_type'], 'max_length' => $row['max_length']];
    }
    $fetch = static function (string $connection) use (&$metadata): array { return $metadata[$connection] ?? []; };
    $runtime->activate($runtime->revision(), $fetch);
    $resolved = null;
    $runtimeRefusal = '';
    try {
        $resolved = CommerceGatewayFactory::settings($repo, []);
    } catch (\Throwable $error) {
        $runtimeRefusal = $error->getMessage();
    }
    $check($resolved !== null, 'The activated draft resolves the commerce contract: ' . $runtimeRefusal);
    if ($resolved !== null) {
        $check(($resolved['mappings']['character']['table'] ?? '') === 'Heroes',
            'The runtime uses the draft character table');
        $check(($resolved['game_database'] ?? '') === 'SyntheticGame',
            'The runtime uses the configured game database');
    }

    // 4. An identifier that does not match the draft is still refused.
    $conflicting = $contract;
    $conflicting['commerce'] = Presets::defaults('muemu');
    $conflictRefusal = '';
    try {
        CommerceGatewayFactory::fromContract($conflicting, $site);
    } catch (\DomainException $error) {
        $conflictRefusal = $error->getMessage();
    }
    $check($conflictRefusal !== '', 'A contract whose identifiers disagree with the draft is refused');
    $check(strpos($conflictRefusal, 'conflicts with the universal mapping') !== false,
        'The refusal names the conflicting identifier: ' . $conflictRefusal);
} finally {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) @rmdir($item->getPathname());
        else @unlink($item->getPathname());
    }
    @rmdir($directory);
}

if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . count($failures) . ' commerce contract preparation checks failed.' . PHP_EOL);
    foreach ($failures as $failure) fwrite(STDERR, '  - ' . $failure . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . $checks . ' commerce contract preparation checks. Synthetic settings; no SQL, HTTP or activation.';
echo PHP_EOL;
