<?php
declare(strict_types=1);
/**
 * Mutation adoption: an activated draft owns the identifiers a write
 * addresses, and the offline proof and the write it authorizes describe the
 * same schema.
 *
 * A draft that does not name every identifier a write needs does not own
 * that write: the discovery answers it exactly as it did before, and the two
 * authorities are never mixed inside one write.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;

/** A recording database double for the write path. */
final class OmniDragonMutationMockDb extends \dB
{
    public array $queries = [];
    public array $allResults = [];

    public function __construct()
    {
        $this->ok = true;
        $this->dead = false;
    }

    public function fetchAllOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'all', 'sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->allResults, true) as $pattern => $rows) {
            if (strpos((string)$sql, $pattern) !== false) return $rows;
        }
        return [];
    }

    public function fetchOneOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'one', 'sql' => (string)$sql, 'params' => $params];
        $rows = $this->fetchAllOrFail($sql, $params);
        return $rows[0] ?? null;
    }

    public function executeOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'exec', 'sql' => (string)$sql, 'params' => $params];
        return 1;
    }

    public function transaction(callable $operation)
    {
        return $operation($this);
    }
}

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft', 'draft-partial', 'draft-mixed'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated mutation adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft mutation adoption checks across four isolated authorities. Synthetic mapping and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'draft-partial', 'draft-mixed'], true)) {
    throw new RuntimeException('Unknown mutation adoption mode.');
}

// The reviewed mapping an activated draft publishes.
$draftMapping = [
    '_TBL_MI_' => 'Draft_Logins',
    '_CLMN_USERNM_' => 'DraftLogin',
    '_TBL_MS_' => 'Draft_Status',
    '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
    '_CLMN_CONNSTAT_' => 'DraftConnectStat',
    '_TBL_CHR_' => 'Draft_Heroes',
    '_CLMN_CHR_NAME_' => 'DraftHero',
    '_CLMN_CHR_ACCID_' => 'DraftAccount',
    '_CLMN_CHR_STAT_STR_' => 'DraftStrength',
    '_CLMN_CHR_ZEN_' => 'DraftZen',
];

if ($mode !== 'legacy') {
    $published = [];
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_MI_' => 'Me_MuOnline', '_TBL_MS_' => 'Me_MuOnline', '_TBL_CHR_' => 'MuOnline']);
    foreach ($draftMapping as $constant => $value) {
        // The partial mode reviews the character table but not the identity
        // of the account, so a write that needs the proof keeps the
        // discovery.
        if ($mode === 'draft-partial' && in_array($constant, ['_TBL_MI_', '_CLMN_USERNM_'], true)) continue;
        // The mixed mode reviews the identity of the account but not the
        // balance column of the character, so the balance stays with the
        // discovery and the write that mixes them is refused.
        if ($mode === 'draft-mixed' && $constant === '_CLMN_CHR_ZEN_') continue;
        define($constant, $value);
        $published[$constant] = $value;
    }
    define('WEBENGINE_GAME_MAPPINGS', $published);
}

$directory = sys_get_temp_dir() . '/omni-mutation-adoption-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $repository->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433,
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3]);

    $game = new OmniDragonMutationMockDb();
    $account = new OmniDragonMutationMockDb();
    $provider = new ConnectionProvider($repository, false, static function (string $logical) use ($game, $account): \dB {
        return $logical === 'Me_MuOnline' ? $account : $game;
    });

    // The discovery inference: other tables and other columns.
    $column = static fn(string $name): array => ['status' => 'matched', 'column' => $name, 'data_type' => 'int', 'max_length' => 4];
    $mapping = ['domains' => [
        'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Logins',
            'schema' => 'dbo', 'database' => 'FixtureAccount',
            'columns' => ['username' => $column('DiscoveredLogin')]],
        'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'Discovered_Status',
            'schema' => 'dbo', 'database' => 'FixtureAccount',
            'columns' => ['account_id' => $column('DiscoveredStatusAccount'), 'connect_stat' => $column('DiscoveredConnectStat'),
                'disconnected_at' => $column('DisconnectedAt')]],
        'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Discovered_Heroes',
            'schema' => 'dbo', 'database' => 'FixtureGame',
            'columns' => ['name' => $column('DiscoveredHero'), 'account_id' => $column('DiscoveredAccount'),
                'strength' => $column('DiscoveredStrength'), 'zen' => $column('DiscoveredZen')]],
    ], 'currencies' => ['character_zen' => ['code' => 'character_zen', 'label' => 'Character Zen', 'scope' => 'character',
        'connection' => 'MuOnline', 'table' => 'Discovered_Heroes', 'identifier_column' => 'DiscoveredHero',
        'value_column' => 'DiscoveredZen']], 'constants' => [], 'offline_systems' => []];

    $sdk = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(), null, ['disconnect_grace_seconds' => 0]);
    $game->allResults = [' AS [stat_0]' => [['stat_0' => 1000]], ' AS online' => [['online' => 0]],
        ' AS account_id' => [['account_id' => 'tester']], ' AS balance' => [['balance' => 500]]];
    $account->allResults = $game->allResults;

    $updated = $sdk->updateCharacterStats('Hero', ['strength' => 1500], 'tester');
    $check($updated === true, 'The character stat write succeeds.');
    $statSql = '';
    foreach ($game->queries as $query) if ($query['type'] === 'exec') $statSql = $query['sql'];
    $proofSql = '';
    // The proof and the write share one session, so the cross database
    // account table is read through the game connection.
    foreach ($game->queries as $query) if (strpos($query['sql'], ' AS account_id') !== false) $proofSql = $query['sql'];

    if ($mode === 'legacy') {
        $check(strpos($statSql, '[Discovered_Heroes]') !== false, 'A legacy installation writes the discovered character table.');
        $check(strpos($statSql, '[DiscoveredStrength]') !== false, 'A legacy installation writes the discovered character column.');
        $check(strpos($statSql, 'Draft_') === false, 'A legacy installation never resolves a drafted identifier.');
        $check(strpos($proofSql, '[Discovered_Logins]') !== false, 'A legacy installation proves offline on the discovered account table.');
    } elseif ($mode === 'draft') {
        $check(strpos($statSql, '[Draft_Heroes]') !== false, 'The draft owns the character table a write addresses.');
        $check(strpos($statSql, '[DraftStrength]') !== false, 'The draft owns the character column a write addresses.');
        $check(strpos($statSql, 'Discovered_') === false, 'No discovered identifier survives in a drafted write.');
        $check(strpos($proofSql, '[Draft_Logins]') !== false, 'The draft owns the account table the offline proof addresses.');
        $balance = $sdk->adjustCurrencyOffline('tester', 'character_zen', 100, 'Hero');
        $check($balance === 600, 'The reviewed balance write runs.');
        $balanceSql = '';
        foreach ($game->queries as $query) if ($query['type'] === 'exec' && strpos($query['sql'], 'UPDATE') !== false) $balanceSql = $query['sql'];
        $check(strpos($balanceSql, '[DraftZen]') !== false, 'The draft owns the balance column a currency write addresses.');
        $check(strpos($balanceSql, '[Draft_Heroes]') !== false, 'The draft owns the balance table a currency write addresses.');
        // The disconnect grace column is a measurement of the schema, so it
        // stays with the discovery and must be a column the discovery
        // measured in the table the write addresses.
        $graced = new UniversalDataAccess($provider, $mapping, new CapabilityRegistry(), null, ['disconnect_grace_seconds' => 5]);
        $reject(static fn() => $graced->updateCharacterStats('Hero', ['strength' => 1500], 'tester'),
            'A grace column that was not measured in the reviewed table stops the write.');
    } elseif ($mode === 'draft-partial') {
        $check(strpos($statSql, '[Discovered_Heroes]') !== false,
            'A draft that does not name the proof identity does not own the write.');
        $check(strpos($statSql, '[DraftStrength]') === false,
            'A write never mixes a reviewed column with an inferred table.');
        $check(strpos($proofSql, '[Discovered_Logins]') !== false,
            'The offline proof keeps the discovery answer with the write.');
    } elseif ($mode === 'draft-mixed') {
        $check(strpos($statSql, '[Draft_Heroes]') !== false, 'The draft owns the character table a write addresses.');
        $reject(static fn() => $sdk->adjustCurrencyOffline('tester', 'character_zen', 100, 'Hero'),
            'A balance that the draft does not review never mixes with the reviewed table.');
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " mutation adoption checks in the " . $mode . " authority. Synthetic mapping and no database.\n";
