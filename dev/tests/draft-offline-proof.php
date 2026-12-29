<?php
declare(strict_types=1);
/**
 * The legacy offline-account proof and the online status.
 *
 * The proof that an account is offline decides whether a character, an
 * inventory or a balance may be mutated, so it must be answerable and it
 * must fail closed. The status table and the column that links a row to an
 * account belong to the authority in force: an activated draft owns them
 * and refuses one it did not review, and a legacy installation keeps its
 * profile identifiers. An authority that cannot prove the offline state
 * must never report an offline account it never observed.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/includes/classes/class.validator.php';
require_once $root . '/includes/classes/class.common.php';
require_once $root . '/includes/classes/class.account.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach (['legacy', 'draft', 'incomplete'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated offline proof mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft offline proof checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft offline proof checks across three isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete'], true)) throw new RuntimeException('Unknown offline proof mode.');

function config($key, $return = false) { return $GLOBALS['offlineProofConfig'][$key] ?? null; }
function check_value($value) { return $value !== null && $value !== '' && $value !== false; }
final class Connection { public static function Database($logical) { return $GLOBALS['offlineProofDb']; } }

/** A recording database double for the offline proof. */
final class OfflineProofDatabase
{
    public dB $memory;
    public array $queries = [];
    public function __construct(dB $memory) { $this->memory = $memory; }
    private function sql(string $sql): string
    {
        $this->queries[] = $sql;
        return $sql;
    }
    public function query_fetch($sql, $params = []) { $rows = $this->memory->fetchAllOrFail($this->sql($sql), $params); return $rows ?: null; }
    public function query_fetch_single($sql, $params = []) { return $this->memory->fetchOneOrFail($this->sql($sql), $params); }
    public function query($sql, $params = []) { return $this->memory->executeOrFail($this->sql($sql), $params) >= 0; }
}

$directory = sys_get_temp_dir() . '/omni-offline-proof-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'kayito97k', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];
    $GLOBALS['offlineProofConfig'] = $settings;

    // The synthetic status table carries the identifiers of the authority in
    // force, so a proof that addresses a guessed column cannot read a row.
    $statusTable = 'MEMB_STAT';
    $statusColumns = ['account' => 'memb___id', 'connect_stat' => 'ConnectStat',
        'server' => 'ServerName', 'address' => 'IP'];
    if ($mode !== 'legacy') {
        $statusTable = 'Draft_Status';
        $statusColumns = ['account' => 'DraftStatusAccount', 'connect_stat' => 'DraftConnectStat',
            'server' => 'DraftServerName', 'address' => 'DraftAddress'];
    }

    $memory = dB::fromPdo(new PDO('sqlite::memory:'));
    $quote = static function (string $name): string { return '['.$name.']'; };
    $memory->executeOrFail('CREATE TABLE '.$quote($statusTable).' ('
        .$quote($statusColumns['account']).' TEXT, '.$quote($statusColumns['connect_stat']).' INTEGER, '
        .$quote($statusColumns['server']).' TEXT, '.$quote($statusColumns['address']).' TEXT)');
    $memory->executeOrFail('INSERT INTO '.$quote($statusTable).' VALUES (?,?,?,?)', ['Online', 1, 'ServerA', '10.0.0.1']);
    $memory->executeOrFail('INSERT INTO '.$quote($statusTable).' VALUES (?,?,?,?)', ['Offline', 0, 'ServerA', '10.0.0.2']);
    $GLOBALS['offlineProofDb'] = new OfflineProofDatabase($memory);

    if ($mode !== 'legacy') {
        // The activated draft publishes the identifiers of the status table.
        $mappings = ['_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
            '_CLMN_MEMBID_' => 'DraftMemberId', '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
            '_CLMN_MS_GS_' => 'DraftServerName', '_CLMN_MS_IP_' => 'DraftAddress',
            '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero'];
        // The incomplete mode leaves out the column that links a status row
        // to an account, so the proof cannot be answered.
        if ($mode !== 'incomplete') $mappings['_CLMN_MS_MEMBID_'] = 'DraftStatusAccount';
        $groups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']],
            '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_MS_MEMBID_', '_CLMN_CONNSTAT_', '_CLMN_MS_GS_', '_CLMN_MS_IP_']],
            '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_']]];
        $catalog = [];
        foreach ($groups as $table=>$group) {
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($mappings[$key])) $groupColumns[$key] = ['label'=>$key];
            $catalog[$table] = ['label'=>$table, 'connection'=>$group[0], 'table'=>['key'=>$table], 'columns'=>$groupColumns];
        }
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
            'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    } else {
        // A legacy installation keeps its profile identifiers.
        require $root . '/includes/config/kayito97k.tables.php';
    }

    $common = new common();
    $account = new Account();
    // Every operation is asked on its own, so one refusal does not hide the
    // answer of another.
    $answers = [];
    $calls = [
        'online' => function () use ($common) { return $common->accountOnline('Online'); },
        'offline' => function () use ($common) { return $common->accountOnline('Offline'); },
        'stat' => function () use ($common) { return $common->accountMembStat('Offline'); },
        'servers' => function () use ($account) { return $account->getServerList(); },
        'count' => function () use ($account) { return $account->getOnlineAccountCount(); },
        'list' => function () use ($account) { return $account->getOnlineAccountList(); },
    ];
    foreach ($calls as $name => $call) {
        try { $answers[$name] = ['value'=>$call(), 'error'=>'']; }
        catch (\Throwable $error) { $answers[$name] = ['value'=>null, 'error'=>$error->getMessage()]; }
    }
    $sql = implode(' | ', $GLOBALS['offlineProofDb']->queries);

    if ($mode === 'incomplete') {
        // The proof cannot be answered and it fails closed: the account is
        // never reported offline, because it was never observed.
        foreach (['online', 'offline', 'stat', 'list'] as $name) {
            $check($answers[$name]['error'] !== '',
                'The '.$name.' operation refuses when the draft did not review the account link: '.$answers[$name]['error']);
            $check(strpos($answers[$name]['error'], 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
                'The refusal of the '.$name.' operation names the column the draft did not review: '.$answers[$name]['error']);
        }
        // The operations that do not need the account link keep working.
        $check($answers['servers']['error'] === '' && $answers['servers']['value'] === ['ServerA'],
            'The server list still answers when the draft reviewed the server name.');
        $check($answers['count']['error'] === '' && (int)$answers['count']['value'] === 1,
            'The online count still answers when the draft reviewed the connect status.');
        // The proof issued no read that could have reported an offline
        // account, because it refused before the read.
        $check(strpos($sql, '[DraftStatusAccount]') === false,
            'The refused proof never addressed the account link of a guessed column.');
    } else {
        foreach ($answers as $name => $answer) {
            $check($answer['error'] === '', 'The '.$name.' operation raises no error: '.$answer['error']);
        }
        $check($answers['online']['value'] === true, 'An account with a connection status of one is online.');
        $check(!$answers['offline']['value'], 'An account without a connection status of one is offline.');
        $check(is_array($answers['stat']['value']) && ($answers['stat']['value'][$statusColumns['account']] ?? null) === 'Offline',
            'The status row of an offline account is readable.');
        $check($answers['servers']['value'] === ['ServerA'], 'The server list reports the servers of the status table.');
        $check((int)$answers['count']['value'] === 1, 'The online count reports the connected accounts.');
        $check(is_array($answers['list']['value']) && count($answers['list']['value']) === 1,
            'The online account list reports the connected accounts.');
        $check(($answers['list']['value'][0][$statusColumns['account']] ?? null) === 'Online',
            'The online account list names the connected account.');
        // The reads address the identifiers of the authority in force.
        $check(strpos($sql, '['.$statusTable.']') !== false, 'The proof addresses the status table of the authority in force.');
        $check(strpos($sql, '['.$statusColumns['account'].']') !== false,
            'The proof addresses the account link of the authority in force.');
        $foreign = $mode === 'legacy'
            ? ['[Draft_Status]', '[DraftStatusAccount]', '[DraftConnectStat]']
            : ['[MEMB_STAT]', '[memb___id]', '[ConnectStat]'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql, $identifier) === false,
                'The proof never addresses the identifier of the other authority: '.$identifier);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft offline proof checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
