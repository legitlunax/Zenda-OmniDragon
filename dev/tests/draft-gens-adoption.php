<?php
declare(strict_types=1);
/**
 * Gens adoption: an activated draft that declares the Gens relationship owns
 * the Gens read, and the reviewed read stays closed without approved
 * relationship evidence.
 *
 * A draft that declares nothing about Gens keeps the read exactly as it was,
 * because the draft says nothing about it. The modes run in separate
 * processes because PHP constants cannot be redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\GensReadApproval;
use WebEngine\Backend\Game\PublishedAuthority;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

/** The synthetic deployment every mode reads. */
$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
    'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '',
    'SQL_PDO_DRIVER' => 3];

/**
 * A reviewed draft contract.
 *
 * The Gens relationship is declared explicitly: the source table and its key,
 * the character table and its key, and the rank semantics with one ordered
 * tie-breaker. The tie-breaker is the numeric key, so the reviewed order
 * differs from the legacy name-then-key order on purpose.
 */
$draftContract = static function (array $settings, bool $declaresGens, bool $approvesGensRead): array {
    $mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret',
        '_CLMN_MEMBID_' => 'MemberId', '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected',
        '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero', '_CLMN_CHR_CHARIDX_' => 'HeroIndex',
        '_TBL_GENS_' => 'Factions', '_CLMN_GENS_NAME_' => 'Member', '_CLMN_GENS_CHARIDX_' => 'MemberIndex',
        '_CLMN_GENS_TYPE_' => 'Side', '_CLMN_GENS_POINT_' => 'Score'];
    $group = static function (string $key, string $label, string $connection, array $columns): array {
        $owned = [];
        foreach ($columns as $column) $owned[$column] = ['label' => $column];
        return ['label' => $label, 'connection' => $connection, 'table' => ['key' => $key], 'columns' => $owned];
    };
    $catalog = [
        $group('_TBL_MI_', 'account', 'Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']),
        $group('_TBL_MS_', 'session', 'Me_MuOnline', ['_CLMN_CONNSTAT_']),
        $group('_TBL_CHR_', 'character', 'MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_CHARIDX_']),
        $group('_TBL_GENS_', 'gens', 'MuOnline', ['_CLMN_GENS_NAME_', '_CLMN_GENS_CHARIDX_', '_CLMN_GENS_TYPE_', '_CLMN_GENS_POINT_']),
    ];
    $capabilities = ['resets' => true, 'gens' => true];
    if ($declaresGens) $capabilities['gens_read'] = $approvesGensRead;
    $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings,
        'catalog' => $catalog,
        'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
        'content' => [], 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1],
        'gens_rank_mode' => 'ordinal'];
    if ($declaresGens) {
        $contract['gens_read'] = ['version' => 1, 'layout' => 'joined',
            'source' => ['table' => '_TBL_GENS_', 'lookup_key' => '_CLMN_GENS_CHARIDX_',
                'family' => '_CLMN_GENS_TYPE_', 'contribution' => '_CLMN_GENS_POINT_'],
            'character' => ['table' => '_TBL_CHR_', 'lookup_key' => '_CLMN_CHR_CHARIDX_', 'name' => '_CLMN_CHR_NAME_'],
            'rank' => ['mode' => 'ordinal', 'tie_breakers' => ['_CLMN_GENS_CHARIDX_']]];
    }
    return $contract;
};

/**
 * The synthetic schema.
 *
 * The legacy query addresses the unqualified tables and the reviewed plan
 * addresses the reviewed schema, so both are present with the same rows. Two
 * Gens rows share one family and one contribution, so the legacy order (name
 * then key) and the reviewed order (the declared key) disagree on the rank.
 */
$fixtureDatabase = static function (): dB {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("ATTACH DATABASE ':memory:' AS dbo");
    foreach (['', 'dbo.'] as $schema) {
        $pdo->exec('CREATE TABLE ' . $schema . 'Heroes (Hero TEXT, HeroIndex INTEGER, Clan INTEGER, Merit INTEGER)');
        $pdo->exec("INSERT INTO " . $schema . "Heroes VALUES ('Alpha',12,1,12000),('Beta',22,1,12000)");
        $pdo->exec('CREATE TABLE ' . $schema . 'Factions (Member TEXT, MemberIndex INTEGER, Side INTEGER, Score INTEGER)');
        $pdo->exec("INSERT INTO " . $schema . "Factions VALUES ('Alpha',12,1,12000),('Zeta',11,1,12000)");
    }
    return dB::fromPdo($pdo);
};

/** The column metadata the reviewed requirements inspect. */
$fixtureMetadata = static function (): array {
    return ['MuOnline' => [
        ['schema_name' => 'dbo', 'table_name' => 'Heroes', 'column_name' => 'Hero', 'data_type' => 'varchar', 'max_length' => 20],
        ['schema_name' => 'dbo', 'table_name' => 'Heroes', 'column_name' => 'HeroIndex', 'data_type' => 'int', 'max_length' => 4],
        ['schema_name' => 'dbo', 'table_name' => 'Factions', 'column_name' => 'Member', 'data_type' => 'varchar', 'max_length' => 20],
        ['schema_name' => 'dbo', 'table_name' => 'Factions', 'column_name' => 'MemberIndex', 'data_type' => 'int', 'max_length' => 4],
        ['schema_name' => 'dbo', 'table_name' => 'Factions', 'column_name' => 'Side', 'data_type' => 'int', 'max_length' => 4],
        ['schema_name' => 'dbo', 'table_name' => 'Factions', 'column_name' => 'Score', 'data_type' => 'int', 'max_length' => 4],
    ]];
};

/** The supplied key and collation evidence of the reviewed relationship. */
$fixtureEvidence = static function (array $contract, array $metadata): array {
    return ['version' => 1, 'scope' => 'gens_read_supplied_evidence',
        'contract_revision' => Repository::revisionOf($contract), 'target' => $contract['target'],
        'connection' => 'MuOnline', 'metadata_revision' => Repository::revisionOf($metadata),
        'unique_keys' => [
            ['schema' => 'dbo', 'table' => 'Factions', 'name' => 'UQ_Factions_MemberIndex', 'columns' => ['MemberIndex'],
                'is_unique' => true, 'is_disabled' => false, 'has_filter' => false, 'complete' => true],
            ['schema' => 'dbo', 'table' => 'Factions', 'name' => 'UQ_Factions_Order',
                'columns' => ['Side', 'Score', 'MemberIndex'], 'is_unique' => true, 'is_disabled' => false,
                'has_filter' => false, 'complete' => true],
            ['schema' => 'dbo', 'table' => 'Heroes', 'name' => 'UQ_Heroes_HeroIndex', 'columns' => ['HeroIndex'],
                'is_unique' => true, 'is_disabled' => false, 'has_filter' => false, 'complete' => true],
            ['schema' => 'dbo', 'table' => 'Heroes', 'name' => 'UQ_Heroes_Hero', 'columns' => ['Hero'],
                'is_unique' => true, 'is_disabled' => false, 'has_filter' => false, 'complete' => true],
        ],
        'collations' => [
            ['schema' => 'dbo', 'table' => 'Heroes', 'column' => 'Hero', 'collation' => 'Latin1_General_CI_AS'],
        ]];
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft-plain', 'draft-reviewed', 'draft-denied'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated Gens adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft Gens adoption checks across four isolated authorities. Synthetic schema and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft-plain', 'draft-reviewed', 'draft-denied'], true)) {
    throw new RuntimeException('Unknown Gens adoption mode.');
}

$directory = sys_get_temp_dir() . '/omni-gens-adoption-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $contract = null;
    if ($mode !== 'legacy') {
        $declares = $mode !== 'draft-plain';
        $approves = $mode !== 'draft-denied';
        $contract = $draftContract($settings, $declares, $approves);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        // The activated draft publishes its reviewed decisions, including the
        // Gens relationship it declares.
        (new AutoDraftRuntime($repository))->load();
    } else {
        $repository->save('webengine', $settings);
    }
    $database = $fixtureDatabase();
    $resolved = [];
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($database, &$resolved): dB {
        $resolved[] = $logical;
        return $database;
    });
    // The discovery inference: another table, another column and another
    // connection for the Gens domain.
    $mapping = ['constants' => ['_TBL_GENS_' => 'Factions', '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero',
        '_CLMN_GENS_NAME_' => 'Member', '_CLMN_GENS_TYPE_' => 'Side', '_CLMN_GENS_POINT_' => 'Score',
        '_GENS_RANK_MODE_' => 'ordinal'], 'domains' => ['gens' => ['status' => 'matched',
            'connection' => 'Me_MuOnline', 'table' => 'Factions']]];
    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(['flags' => ['gens' => true]]));

    if ($mode === 'legacy') {
        $check(PublishedAuthority::gensRead() === null, 'A legacy installation publishes no Gens read authority.');
        $check($sdk->getGensInfo('Alpha') === ['family' => 1, 'rank' => 1, 'contribution' => 12000],
            'A legacy installation keeps the legacy Gens read.');
        $check(end($resolved) === 'Me_MuOnline', 'A legacy installation keeps the discovered Gens connection.');
        $check($sdk->getGensInfo('Unknown') === null, 'A successful-empty lookup remains null.');
    } elseif ($mode === 'draft-plain') {
        // The draft says nothing about Gens, so the Gens read stays exactly as
        // it was and the draft publishes no Gens authority.
        $check(PublishedAuthority::gensRead() === null, 'A draft that declares no Gens read publishes no Gens authority.');
        $check($sdk->getGensInfo('Alpha') === ['family' => 1, 'rank' => 1, 'contribution' => 12000],
            'A draft that declares no Gens read keeps the legacy Gens read.');
        $check(end($resolved) === 'MuOnline', 'The draft owns the connection the legacy Gens read resolves.');
    } elseif ($mode === 'draft-reviewed') {
        $published = PublishedAuthority::gensRead();
        $check(is_array($published), 'The activated draft publishes the reviewed Gens authority.');
        $check(($published['scope'] ?? '') === 'gens_read_authority' && ($published['connection'] ?? '') === 'MuOnline',
            'The published Gens authority names its scope and its reviewed connection.');
        $check(($published['plan']['source']['table'] ?? '') === 'Factions'
            && ($published['plan']['character']['table'] ?? '') === 'Heroes',
            'The published Gens authority names the reviewed tables.');
        $check(($published['plan']['rank']['mode'] ?? '') === 'ordinal'
            && ($published['plan']['rank']['tie_breakers'] ?? []) === ['MemberIndex'],
            'The published Gens authority names the reviewed rank semantics.');

        $metadata = $fixtureMetadata();
        $evidence = $fixtureEvidence($contract, $metadata);
        $approval = GensReadApproval::fromEvidence($contract, $metadata, $evidence);
        $approved = $sdk->withGensReadApproval($approval);
        $check($approved->getGensInfo('Alpha') === ['family' => 1, 'rank' => 2, 'contribution' => 12000],
            'The draft owns the relationship and the rank semantics the Gens read addresses.');
        $check(end($resolved) === 'MuOnline', 'The reviewed Gens read resolves the reviewed connection.');
        $check($approved->getGensInfo('Unknown') === null, 'The reviewed Gens read keeps the successful-empty result.');
        $check($approved->getGensInfo("Alpha' OR 1=1 --") === null, 'The reviewed Gens read stays parameterized.');

        // A declaration is not evidence: without approved relationship
        // evidence the reviewed read stays closed and resolves no connection.
        $before = count($resolved);
        $check($sdk->getGensInfo('Alpha') === null, 'The reviewed Gens read stays closed without approved evidence.');
        $check(count($resolved) === $before, 'The closed reviewed Gens read resolves no connection.');

        // Evidence that belongs to another draft is refused instead of being
        // used for this one.
        $other = $contract;
        $other['limits']['character_slots'] = 5;
        $otherEvidence = $fixtureEvidence($other, $metadata);
        $stale = GensReadApproval::fromEvidence($other, $metadata, $otherEvidence);
        $before = count($resolved);
        $reject(static function () use ($sdk, $stale): void { $sdk->withGensReadApproval($stale)->getGensInfo('Alpha'); },
            'Evidence of another draft is refused.');
        $check(count($resolved) === $before, 'The refused Gens read resolves no connection.');

        // Evidence that does not satisfy the reviewed requirements never
        // becomes an approval.
        $incomplete = $fixtureEvidence($contract, $metadata);
        array_pop($incomplete['unique_keys']);
        $reject(static function () use ($contract, $metadata, $incomplete): void {
            GensReadApproval::fromEvidence($contract, $metadata, $incomplete);
        }, 'Incomplete relationship evidence never becomes an approval.');
    } else {
        // The draft declares the relationship but does not approve the read,
        // so the read is not served even with matching evidence.
        $published = PublishedAuthority::gensRead();
        $check(is_array($published) && ($published['capabilities']['gens_read'] ?? false) === false,
            'The published Gens authority carries the draft capability decision.');
        $metadata = $fixtureMetadata();
        $evidence = $fixtureEvidence($contract, $metadata);
        $approval = GensReadApproval::fromEvidence($contract, $metadata, $evidence);
        $before = count($resolved);
        $check($sdk->withGensReadApproval($approval)->getGensInfo('Alpha') === null,
            'A draft that does not approve the Gens read never serves it.');
        $check(count($resolved) === $before, 'The denied Gens read resolves no connection.');
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . ' Gens adoption checks. Synthetic schema and no database.' . PHP_EOL;
