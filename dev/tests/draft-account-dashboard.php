<?php
declare(strict_types=1);
/**
 * The account dashboard: the identifiers of the authority in force.
 *
 * The overview publishes the identity, the address and the blocked state
 * of an account, the balances its credits configurations identify it by,
 * and the connection log it reads. An activated draft owns those
 * identifiers and refuses one it did not review, and a legacy installation
 * keeps its profile identifiers.
 *
 * The block code decides whether the account is reported as blocked, so it
 * is refused when it cannot be read. The address is a detail of the
 * overview and is absent when the authority in force does not have it, but
 * a balance that identifies the account by its address is then unknown
 * rather than zero. The connection log is an optional table, so a
 * deployment without one has no history.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Account\AccountReadRepository;
use WebEngine\Backend\Account\CreditReadRepository;
use WebEngine\Backend\Account\Dashboard;
use WebEngine\Backend\Account\SqlConnectionHistoryReadRepository;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach (['legacy', 'draft', 'incomplete', 'incomplete_block', 'incomplete_history', 'incomplete_columns'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated account dashboard mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft account dashboard checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft account dashboard checks across six isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete', 'incomplete_block', 'incomplete_history', 'incomplete_columns'], true)) throw new RuntimeException('Unknown account dashboard mode.');

/** The account row of the authority in force. */
final class DashboardAccountDouble implements AccountReadRepository
{
    public array $row;
    public array $calls = [];
    public function __construct(array $row) { $this->row = $row; }
    public function accountInformation(int $userId) { $this->calls[] = ['account', $userId]; return $this->row; }
    public function accountOnline(string $username) { $this->calls[] = ['online', $username]; return true; }
    public function accountMembStat(string $username) { $this->calls[] = ['connection', $username]; return null; }
}

/** The credit configurations and their balances. */
final class DashboardCreditDouble implements CreditReadRepository
{
    public array $calls = [];
    public function configurations() {
        $base = ['config_display' => 1, 'config_user_col_id' => 'username'];
        return [
            $base + ['config_id' => 1, 'config_title' => 'Web Credits'],
            ['config_id' => 5, 'config_title' => 'Email Credits', 'config_display' => 1, 'config_user_col_id' => 'email'],
            ['config_id' => 6, 'config_title' => 'ID Credits', 'config_display' => 1, 'config_user_col_id' => 'userid'],
        ];
    }
    public function balance($configId, $identifier) { $this->calls[(int)$configId] = $identifier; return 150; }
}

/** The connection log read: a recorder, not a connection. */
final class DashboardHistoryDatabase
{
    public array $queries = [];
    public array $rows = [];
    public function query_fetch($sql, $params = []) { $this->queries[] = [$sql, $params]; return $this->rows; }
}

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_MEMBID_' => 'DraftId', '_CLMN_USERNM_' => 'DraftLogin',
    '_CLMN_PASSWD_' => 'DraftPassword', '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_BLOCCODE_' => 'DraftBlocked',
    '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnected',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero',
    '_TBL_CH_' => 'Draft_Connections', '_CLMN_CH_DATE_' => 'DraftSeenAt', '_CLMN_CH_SRVNM_' => 'DraftServer',
    '_CLMN_CH_IP_' => 'DraftAddress', '_CLMN_CH_STATE_' => 'DraftState', '_CLMN_CH_ACCID_' => 'DraftAccount',
    '_CLMN_CH_ID_' => 'DraftHistoryId'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_']],
    '_TBL_CH_' => ['MuOnline', ['_CLMN_CH_DATE_', '_CLMN_CH_SRVNM_', '_CLMN_CH_IP_', '_CLMN_CH_STATE_', '_CLMN_CH_ACCID_', '_CLMN_CH_ID_']]];
$legacyConstants = ['_TBL_MI_', '_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_',
    '_TBL_MS_', '_CLMN_CONNSTAT_', '_TBL_CHR_', '_CLMN_CHR_NAME_', '_TBL_CH_', '_CLMN_CH_DATE_', '_CLMN_CH_SRVNM_',
    '_CLMN_CH_IP_', '_CLMN_CH_STATE_', '_CLMN_CH_ACCID_', '_CLMN_CH_ID_'];

$directory = sys_get_temp_dir() . '/omni-account-dashboard-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];

    // The identifiers of the authority in force.
    $map = [];
    if ($mode === 'legacy') {
        // The legacy profile that owns the connection log, so the history
        // read is exercised against real profile identifiers.
        require $root . '/includes/config/igcn.tables.php';
        foreach ($legacyConstants as $constant) if (defined($constant)) $map[$constant] = constant($constant);
    } else {
        $map = $draftMap;
        // The incomplete modes leave out one reviewed column each, so their
        // refusals and absences can be observed.
        if ($mode === 'incomplete') unset($map['_CLMN_EMAIL_']);
        if ($mode === 'incomplete_block') unset($map['_CLMN_BLOCCODE_']);
        if ($mode === 'incomplete_history') {
            unset($map['_TBL_CH_']);
            foreach (['_CLMN_CH_DATE_', '_CLMN_CH_SRVNM_', '_CLMN_CH_IP_', '_CLMN_CH_STATE_', '_CLMN_CH_ACCID_', '_CLMN_CH_ID_'] as $constant) unset($map[$constant]);
        }
        // The incomplete columns mode reviews the connection log but none of
        // its columns, so the read cannot name them.
        if ($mode === 'incomplete_columns') {
            foreach (['_CLMN_CH_DATE_', '_CLMN_CH_SRVNM_', '_CLMN_CH_IP_', '_CLMN_CH_STATE_', '_CLMN_CH_ACCID_', '_CLMN_CH_ID_'] as $constant) unset($map[$constant]);
        }
    }

    if ($mode !== 'legacy') {
        // The activated draft publishes the identifiers the overview reads.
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
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    }

    // The account row carries the identifiers of the authority in force.
    $row = [];
    foreach (['id' => '_CLMN_MEMBID_', 'username' => '_CLMN_USERNM_', 'password' => '_CLMN_PASSWD_',
        'email' => '_CLMN_EMAIL_', 'blocked' => '_CLMN_BLOCCODE_'] as $role => $constant) {
        $column = $map[$constant] ?? null;
        if ($column === null) continue;
        $row[$column] = ['id' => 42, 'username' => 'Fixture', 'password' => 'secret', 'email' => 'fixture@example.invalid', 'blocked' => 0][$role];
    }
    $row['reg_date'] = '2026-01-01 10:00:00';
    $accounts = new DashboardAccountDouble($row);
    $credits = new DashboardCreditDouble();
    $historyDatabase = new DashboardHistoryDatabase();
    $historyRow = [];
    foreach (['_CLMN_CH_DATE_' => '2026-10-01 08:30:00', '_CLMN_CH_SRVNM_' => 'Fixture server',
        '_CLMN_CH_IP_' => '192.0.2.10', '_CLMN_CH_STATE_' => 'Active', '_CLMN_CH_ACCID_' => 'Fixture',
        '_CLMN_CH_ID_' => 7] as $constant => $value) {
        if (!isset($map[$constant])) continue;
        $historyRow[$map[$constant]] = $value;
    }
    if ($historyRow !== []) $historyDatabase->rows = [$historyRow];
    $history = new SqlConnectionHistoryReadRepository(static function () use ($historyDatabase) { return $historyDatabase; });
    $dashboard = new Dashboard($accounts, static function () { return null; }, static function () use ($credits) { return $credits; },
        static function () { return null; }, $history);
    $display = ['show_online_status' => true, 'show_last_connection' => true, 'show_credits' => true];
    $features = ['shop' => false, 'vote' => false];

    $data = null;
    $error = '';
    try { $data = $dashboard->read(42, 'Fixture', $display, $features); }
    catch (\Exception $failure) { $error = $failure->getMessage(); }

    if ($mode === 'incomplete_block') {
        // The block code decides whether the account is reported as blocked,
        // so the overview refuses when it cannot be read.
        $check($data === null, 'The overview publishes nothing when the draft did not review the block code.');
        $check(strpos($error, 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The refusal names the column the draft did not review: '.$error);
        $check($credits->calls === [], 'The refused overview read no balance: '.json_encode($credits->calls));
        $check($historyDatabase->queries === [], 'The refused overview read no connection history.');
    } else {
        $check($error === '', 'The overview raises no error: '.$error);
        $check(is_array($data), 'The overview publishes the account.');
        $check($data['username'] === 'Fixture' && $data['id'] === 42, 'The overview publishes the identity of the account.');
        $check($data['blocked'] === false, 'The overview publishes the blocked state of the account.');
        $check($data['online'] === true, 'The overview publishes the online state of the account.');
        if ($mode === 'incomplete') {
            // The address is absent, and the balance that identifies the
            // account by its address is unknown rather than zero.
            $check($data['email'] === '', 'The overview publishes no address when the authority in force does not have one.');
            $check(!array_key_exists(5, $credits->calls), 'The address identified balance was not read with a guessed address.');
            $check(in_array('credit_balance', $data['unavailable'], true),
                'The address identified balance is reported as unavailable: '.json_encode($data['unavailable']));
            $check(array_key_exists(1, $credits->calls) && array_key_exists(6, $credits->calls),
                'The balances identified by the reviewed columns are still read: '.json_encode($credits->calls));
        } elseif (!in_array($mode, ['incomplete_history', 'incomplete_columns'], true)) {
            $check($data['email'] === 'fixture@example.invalid', 'The overview publishes the address of the account.');
            $check(($credits->calls[5] ?? null) === 'fixture@example.invalid', 'The address identified balance uses the address of the account: '.json_encode($credits->calls));
            $check(!in_array('credit_balance', $data['unavailable'], true), 'A read balance is not reported as unavailable.');
            $check($data['history'] !== null && (int)$data['history'][0]['date'] === strtotime('2026-10-01 08:30:00'),
                'The overview publishes the connection history: '.json_encode($data['history']));
            $check($data['history'][0]['server'] === 'Fixture server' && $data['history'][0]['ip'] === '192.0.2.10',
                'The overview publishes the connection detail of the authority in force: '.json_encode($data['history'][0]));
        }
        if (in_array($mode, ['incomplete_history', 'incomplete_columns'], true)) {
            // A deployment without a reviewed connection log, or without a
            // reviewed column of it, has no history.
            $check($data['history'] === null, 'The overview publishes no history without a reviewed connection log.');
            $check($historyDatabase->queries === [], 'The connection log was not read.');
            $check(!in_array('history', $data['unavailable'], true),
                'A deployment without a reviewed connection log reports no history instead of an error: '.json_encode($data['unavailable']));
        } elseif ($mode !== 'incomplete') {
            $sql = implode(' | ', array_map(static function (array $query): string { return $query[0]; }, $historyDatabase->queries));
            $check(strpos($sql, 'FROM '.$map['_TBL_CH_']) !== false, 'The connection log read addresses the table of the authority in force: '.$sql);
            $check(strpos($sql, $map['_CLMN_CH_DATE_']) !== false, 'The connection log read addresses the columns of the authority in force: '.$sql);
            $foreign = $mode === 'legacy'
                ? ['Draft_Connections', 'DraftServer', 'DraftAccount']
                : ['ConnectionHistory', 'ServerName', 'AccountID'];
            foreach ($foreign as $identifier) {
                $check(strpos($sql, $identifier) === false,
                    'The connection log read never addresses the identifier of the other authority: '.$identifier);
            }
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft account dashboard checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
