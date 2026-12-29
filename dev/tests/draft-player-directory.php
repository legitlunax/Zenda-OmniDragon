<?php
declare(strict_types=1);
/**
 * The admin player directory: the identifiers of the authority in force.
 *
 * The directory searches accounts, characters, connection addresses, online
 * accounts and bans, and every one of those searches states facts about the
 * accounts it lists: the owning account of a character, the level and the
 * class of a character, the blocked state of an account, the address an
 * account connects from. An activated draft owns those identifiers and
 * refuses one it did not review, so the directory can never state a fact it
 * read from a guessed column. A legacy installation keeps its profile
 * identifiers.
 *
 * The address and the server are details of an account, so they are absent
 * when the authority in force does not have them and are left out of the
 * result. The address is the predicate of the address view, so that view
 * refuses without it instead of searching every account.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Admin\PlayerDirectory;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$modes = ['legacy', 'draft', 'incomplete_block', 'incomplete_character', 'incomplete_details', 'incomplete_status'];
if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach ($modes as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated player directory mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft player directory checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . ' draft player directory checks across ' . count($modes) . " isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown player directory mode.');

/** The directory read: a recorder, not a connection. */
final class DirectoryReadDouble
{
    public array $queries = [];
    public array $rows = [];
    public function fetchAllOrFail(string $sql, array $params): array { $this->queries[] = [$sql, $params]; return $this->rows; }
}

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftId', '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_BLOCCODE_' => 'DraftBlocked',
    '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnected', '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
    '_CLMN_MS_IP_' => 'DraftAddress', '_CLMN_MS_GS_' => 'DraftServer',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftOwner',
    '_CLMN_CHR_CLASS_' => 'DraftClass', '_CLMN_CHR_LVL_' => 'DraftLevel'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_', '_CLMN_MS_IP_', '_CLMN_MS_GS_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_']]];

$directory = null;
$game = new DirectoryReadDouble();
$accounts = new DirectoryReadDouble();
$directory = new PlayerDirectory($game, $accounts);

/** The outcome of one search: the result, or the refusal that replaced it. */
$search = static function (string $kind, string $term = '') use ($directory): array {
    try { return ['result' => $directory->search($kind, $term, 1), 'error' => '']; }
    catch (\Throwable $failure) { return ['result' => null, 'error' => $failure->getMessage()]; }
};
/** The SQL the last search sent to its connection. */
$sent = static function (string $kind) use ($game, $accounts): string {
    $db = ($kind === 'character') ? $game : $accounts;
    $last = end($db->queries);
    return $last === false ? '' : (string)$last[0];
};

$directory_path = sys_get_temp_dir() . '/omni-player-directory-' . bin2hex(random_bytes(8));
mkdir($directory_path, 0700);
try {
    $repository = new Repository($directory_path);
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];

    if ($mode === 'legacy') {
        // The legacy profile owns the identifiers of a deployment that has
        // no draft, so the directory reads the profile columns.
        require $root . '/includes/config/xteam.tables.php';
        $repository->save('webengine', $settings);
    } else {
        $map = $draftMap;
        // The incomplete modes leave out one reviewed mapping each, so the
        // refusals and the absences can be observed.
        if ($mode === 'incomplete_block') unset($map['_CLMN_BLOCCODE_']);
        if ($mode === 'incomplete_character') unset($map['_CLMN_CHR_ACCID_']);
        if ($mode === 'incomplete_details') {
            unset($map['_CLMN_EMAIL_']);
            unset($map['_CLMN_MS_IP_']);
            unset($map['_CLMN_MS_GS_']);
        }
        if ($mode === 'incomplete_status') unset($map['_CLMN_MS_MEMBID_']);

        // The activated draft publishes the identifiers the directory reads.
        $catalog = [];
        foreach ($draftGroups as $table => $group) {
            if (!isset($map[$table])) continue;
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($map[$key])) $groupColumns[$key] = ['label' => $key];
            $catalog[$table] = ['label' => $table, 'connection' => $group[0], 'table' => ['key' => $table], 'columns' => $groupColumns];
        }
        $capabilities = ['resets' => true, 'case_sensitive_password' => false];
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $map, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
            'content' => [], 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    }

    $expected = $mode === 'legacy'
        ? ['account' => 'memb___id', 'email' => 'mail_addr', 'blocked' => 'bloc_code', 'online' => 'ConnectStat',
            'ip' => 'IP', 'server' => 'ServerName', 'name' => 'Name', 'owner' => 'AccountID', 'level' => 'cLevel', 'class' => 'Class',
            'table' => 'MEMB_INFO', 'character' => 'Character', 'status' => 'MEMB_STAT']
        : ['account' => 'DraftLogin', 'email' => 'DraftEmail', 'blocked' => 'DraftBlocked', 'online' => 'DraftConnected',
            'ip' => 'DraftAddress', 'server' => 'DraftServer', 'name' => 'DraftHero', 'owner' => 'DraftOwner', 'level' => 'DraftLevel', 'class' => 'DraftClass',
            'table' => 'Draft_Accounts', 'character' => 'Draft_Heroes', 'status' => 'Draft_Status'];

    // The account view states the identity, the address, the blocked state,
    // the connection state, the address and the server of every account.
    $outcome = $search('account', 'Example');
    $sql = $sent('account');
    if ($mode === 'incomplete_block') {
        // The blocked state decides what the directory reports, so the view
        // refuses when the draft did not review it.
        $check($outcome['result'] === null, 'The account view publishes nothing without a reviewed blocked state.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The refusal names the blocked state the draft did not review: ' . $outcome['error']);
        $check($accounts->queries === [], 'The refused account view read no account.');
    } elseif ($mode === 'incomplete_status') {
        // The status table is joined on the account, so the view refuses
        // without the column the join names.
        $check($outcome['result'] === null, 'The account view publishes nothing without a reviewed status account.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The refusal names the status account the draft did not review: ' . $outcome['error']);
        $check($accounts->queries === [], 'The refused account view read no account.');
    } elseif ($mode === 'incomplete_details') {
        // The address and the server are details, so they are absent from
        // the result instead of being read from a guessed column.
        $check($outcome['error'] === '', 'The account view raises no error without its details: ' . $outcome['error']);
        $check(strpos($sql, 'AS email') === false, 'The absent address is not projected: ' . $sql);
        $check(strpos($sql, 'AS ip') === false, 'The absent address is not projected: ' . $sql);
        $check(strpos($sql, 'AS server') === false, 'The absent server is not projected: ' . $sql);
        $check(strpos($sql, 'mail_addr') === false && strpos($sql, 'ServerName') === false && strpos($sql, '[IP]') === false,
            'No guessed column reaches the account read: ' . $sql);
        $check(strpos($sql, 'AS account') !== false && strpos($sql, 'AS blocked') !== false && strpos($sql, 'AS online') !== false,
            'The reviewed facts are still projected: ' . $sql);
    } else {
        $check($outcome['error'] === '', 'The account view raises no error: ' . $outcome['error']);
        $check(strpos($sql, '[' . $expected['account'] . '] AS account') !== false, 'The account view reads the reviewed account column: ' . $sql);
        $check(strpos($sql, '[' . $expected['blocked'] . '] AS blocked') !== false, 'The account view reads the reviewed blocked state: ' . $sql);
        $check(strpos($sql, '[' . $expected['online'] . '] AS online') !== false, 'The account view reads the reviewed connection state: ' . $sql);
        $check(strpos($sql, '[' . $expected['email'] . '] AS email') !== false, 'The account view reads the reviewed address: ' . $sql);
        $check(strpos($sql, '[' . $expected['ip'] . '] AS ip') !== false, 'The account view reads the reviewed connection address: ' . $sql);
        $check(strpos($sql, '[' . $expected['server'] . '] AS server') !== false, 'The account view reads the reviewed server: ' . $sql);
        $check(strpos($sql, 'dbo.[' . $expected['table'] . ']') !== false, 'The account view reads the reviewed account table: ' . $sql);
        $check(strpos($sql, 'dbo.[' . $expected['status'] . ']') !== false, 'The account view reads the reviewed status table: ' . $sql);
        if ($mode !== 'legacy') {
            $check(strpos($sql, 'memb___id') === false && strpos($sql, 'MEMB_INFO') === false,
                'The account view names no other profile column: ' . $sql);
        }
    }

    // The character view states the name, the owning account, the level and
    // the class of every character it lists.
    $outcome = $search('character', 'Hero');
    $sql = $sent('character');
    if ($mode === 'incomplete_character') {
        $check($outcome['result'] === null, 'The character view publishes nothing without a reviewed owning account.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_CHR_ACCID_') !== false,
            'The refusal names the owning account the draft did not review: ' . $outcome['error']);
        $check($game->queries === [], 'The refused character view read no character.');
    } else {
        $check($outcome['error'] === '', 'The character view raises no error: ' . $outcome['error']);
        $check(strpos($sql, '[' . $expected['name'] . '] AS name') !== false, 'The character view reads the reviewed name: ' . $sql);
        $check(strpos($sql, '[' . $expected['owner'] . '] AS account') !== false, 'The character view reads the reviewed owning account: ' . $sql);
        $check(strpos($sql, '[' . $expected['level'] . '] AS level') !== false, 'The character view reads the reviewed level: ' . $sql);
        $check(strpos($sql, '[' . $expected['class'] . '] AS class') !== false, 'The character view reads the reviewed class: ' . $sql);
        $check(strpos($sql, 'dbo.[' . $expected['character'] . ']') !== false, 'The character view reads the reviewed character table: ' . $sql);
        if ($mode !== 'legacy') {
            $check(strpos($sql, 'AccountID') === false && strpos($sql, 'cLevel') === false,
                'The character view names no other profile column: ' . $sql);
        }
    }

    // The ban view states the current access of every banned account, so it
    // refuses without a reviewed blocked state.
    $outcome = $search('bans', '_');
    if ($mode === 'incomplete_block') {
        $check($outcome['result'] === null, 'The ban view publishes nothing without a reviewed blocked state.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The ban refusal names the blocked state the draft did not review: ' . $outcome['error']);
    } else {
        $check($outcome['error'] === '', 'The ban view raises no error: ' . $outcome['error']);
        $check(strpos($sent('bans'), '[' . $expected['blocked'] . '] AS blocked') !== false,
            'The ban view reads the reviewed blocked state: ' . $sent('bans'));
        $check(strpos($sent('bans'), 'ZendaWeb_BAN_LOG') !== false, 'The ban view reads the ban history of the deployment: ' . $sent('bans'));
    }

    // The address view searches by the connection address, so it refuses
    // without a reviewed address instead of searching every account. It
    // also states the blocked state of every account it lists.
    $outcome = $search('ip', '192.0.2.10');
    if ($mode === 'incomplete_details') {
        $check($outcome['result'] === null, 'The address view publishes nothing without a reviewed connection address.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_MS_IP_') !== false,
            'The refusal names the connection address the draft did not review: ' . $outcome['error']);
    } elseif ($mode === 'incomplete_block') {
        $check($outcome['result'] === null, 'The address view publishes nothing without a reviewed blocked state.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The address refusal names the blocked state the draft did not review: ' . $outcome['error']);
    } elseif ($mode === 'incomplete_status') {
        $check($outcome['result'] === null, 'The address view publishes nothing without a reviewed status account.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The address refusal names the status account the draft did not review: ' . $outcome['error']);
    } else {
        $check($outcome['error'] === '', 'The address view raises no error: ' . $outcome['error']);
        $check(strpos($sent('ip'), '[' . $expected['ip'] . ']=CAST(? AS VARCHAR(45))') !== false,
            'The address view searches the reviewed connection address: ' . $sent('ip'));
    }

    // The online view reports the connection state of the accounts it lists.
    $outcome = $search('online', 'Example');
    if ($mode === 'incomplete_block') {
        $check($outcome['result'] === null, 'The online view publishes nothing without a reviewed blocked state.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The online refusal names the blocked state the draft did not review: ' . $outcome['error']);
    } elseif ($mode === 'incomplete_status') {
        $check($outcome['result'] === null, 'The online view publishes nothing without a reviewed status account.');
        $check(strpos($outcome['error'], 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The online refusal names the status account the draft did not review: ' . $outcome['error']);
    } else {
        $check($outcome['error'] === '', 'The online view raises no error: ' . $outcome['error']);
        $check(strpos($sent('online'), '[' . $expected['online'] . ']=1') !== false,
            'The online view filters the reviewed connection state: ' . $sent('online'));
        if ($mode === 'incomplete_details') {
            $check(strpos($sent('online'), 'AS email') === false && strpos($sent('online'), 'AS ip') === false
                && strpos($sent('online'), 'AS server') === false,
                'The online view leaves out the details the authority in force does not have: ' . $sent('online'));
        }
    }

    echo 'PASS: ' . $checks . " draft player directory checks. Synthetic schema and configuration only; no database, HTTP or activation.\n";
} finally {
    foreach (glob($directory_path . '/*') ?: [] as $leftover) @unlink($leftover);
    @rmdir($directory_path);
}
