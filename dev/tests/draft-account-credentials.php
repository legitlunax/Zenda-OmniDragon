<?php
declare(strict_types=1);
/**
 * The account credential workflows: the identifiers of the authority in force.
 *
 * The credential write and the credential delivery belong to the member
 * table. An activated draft owns its identifiers and refuses one it did
 * not review, and a legacy installation keeps its profile identifiers. The
 * address of an account decides where a new credential is delivered and it
 * is part of the key that verifies an address change, so a workflow that
 * cannot read it stops before it changes anything.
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
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated account credential mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft account credential checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft account credential checks across three isolated modes. Synthetic schema and configuration only; no database, HTTP, mail transport or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete'], true)) throw new RuntimeException('Unknown account credential mode.');

function config($key, $return = false) { return $GLOBALS['credentialConfig'][$key] ?? null; }
function check_value($value) { return $value !== null && $value !== '' && $value !== false; }
function lang($key, $return = true) { return $key; }
function loadConfigurations($module) { return $GLOBALS['credentialModules'][$module] ?? []; }
function message(...$arguments): void { $GLOBALS['credentialMessages'][] = $arguments; }
function redirect(...$arguments): void { $GLOBALS['credentialRedirects'][] = $arguments; }
function Encode($value) { return $value; }
function Decode($value) { return $value; }
function Encode_id($value) { return (string)$value; }
function Decode_id($value) { return (int)$value; }
class Connection { public static function Database($logical) { return $GLOBALS['credentialDb']; } }

/** The mail transport is a recorder: no provider, no socket, no delivery. */
class Email
{
    public $template = '';
    public $variables = [];
    public $addresses = [];
    public function setTemplate($template): void { $this->template = $template; }
    public function addVariable($name, $value): void { $this->variables[$name] = $value; }
    public function addAddress($address): void { $this->addresses[] = $address; }
    public function send(): void { $GLOBALS['credentialMail'][] = ['template'=>$this->template, 'variables'=>$this->variables, 'addresses'=>$this->addresses]; }
}

/** A recording database double for the credential workflows. */
final class CredentialDatabase extends dB
{
    public array $queries = [];
    public array $writes = [];
    public int $transactions = 0;
    private function sql(string $sql): string
    {
        // SQL Server presentation syntax the synthetic schema does not carry.
        $sql = preg_replace('/^SELECT TOP [0-9]+ /i', 'SELECT ', $sql);
        return str_replace(' WITH (UPDLOCK,HOLDLOCK)', '', $sql);
    }
    public function query($sql, $array = '') { $this->writes[] = [$sql, $array]; return parent::query($this->sql($sql), $array); }
    public function query_fetch($sql, $array = '') { $this->queries[] = $sql; return parent::query_fetch($this->sql($sql), $array); }
    public function query_fetch_single($sql, $array = '') { $this->queries[] = $sql; return parent::query_fetch_single($this->sql($sql), $array); }
    public function fetchOneOrFail($sql, array $params = array()) { $this->queries[] = $sql; return parent::fetchOneOrFail($this->sql($sql), $params); }
    public function transaction(callable $operation) { ++$this->transactions; return parent::transaction($operation); }
}

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_MEMBID_' => 'DraftId', '_CLMN_USERNM_' => 'DraftLogin',
    '_CLMN_PASSWD_' => 'DraftPassword', '_CLMN_MEMBNAME_' => 'DraftName', '_CLMN_SNONUMBER_' => 'DraftSerial',
    '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_BLOCCODE_' => 'DraftBlocked', '_CLMN_CTLCODE_' => 'DraftControl',
    '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnected', '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBNAME_',
    '_CLMN_SNONUMBER_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_', '_CLMN_CTLCODE_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_']]];
$legacyConstants = ['_TBL_MI_', '_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBNAME_',
    '_CLMN_SNONUMBER_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_', '_CLMN_CTLCODE_', '_TBL_MS_', '_CLMN_CONNSTAT_',
    '_CLMN_MS_MEMBID_'];

$directory = sys_get_temp_dir() . '/omni-account-credentials-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
define('__BASE_URL__', 'https://fixture.invalid/');
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10, 'username_min_len' => 4, 'password_min_len' => 4];
    $GLOBALS['credentialConfig'] = $settings;
    $GLOBALS['credentialModules'] = [
        'register' => ['verify_email' => false, 'send_welcome_email' => true, 'automatic_login' => false, 'verification_timelimit' => 1],
        'usercp.mypassword' => ['change_password_request_timeout' => 1],
        'usercp.myemail' => ['require_verification' => true]];
    $GLOBALS['credentialMail'] = [];
    $GLOBALS['credentialMessages'] = [];
    $GLOBALS['credentialRedirects'] = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.1';

    // The identifiers of the authority in force.
    $map = [];
    if ($mode === 'legacy') {
        require $root . '/includes/config/xteam.tables.php';
        foreach ($legacyConstants as $constant) if (defined($constant)) $map[$constant] = constant($constant);
    } else {
        $map = $draftMap;
        // The incomplete mode leaves out the address the credential mail is
        // addressed to, so its refusal can be observed.
        if ($mode === 'incomplete') unset($map['_CLMN_EMAIL_']);
    }

    // The synthetic member table carries the identifiers of the authority
    // in force, so a write that addresses a guessed column cannot succeed
    // by accident.
    $memory = new PDO('sqlite::memory:');
    $memory->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $quote = static function (string $name): string { return '['.$name.']'; };
    $memberTable = $map['_TBL_MI_'];
    $memberColumns = ['id' => '_CLMN_MEMBID_', 'username' => '_CLMN_USERNM_', 'password' => '_CLMN_PASSWD_',
        'name' => '_CLMN_MEMBNAME_', 'serial' => '_CLMN_SNONUMBER_', 'email' => '_CLMN_EMAIL_',
        'blocked' => '_CLMN_BLOCCODE_', 'control' => '_CLMN_CTLCODE_'];
    $definition = [];
    $player = [];
    foreach ($memberColumns as $role => $constant) {
        $column = $map[$constant] ?? null;
        if ($column === null) continue;
        $definition[] = $quote($column).' '.(in_array($role, ['id', 'blocked', 'control'], true) ? 'INTEGER' : 'TEXT');
        $player[$column] = ['id' => 7, 'username' => 'Player', 'password' => 'Old!secret', 'name' => 'Player',
            'serial' => '1111111111111', 'email' => 'player@example.test', 'blocked' => 0, 'control' => 0][$role];
    }
    $memory->exec('CREATE TABLE '.$quote($memberTable).' ('.implode(', ', $definition).')');
    $statement = $memory->prepare('INSERT INTO '.$quote($memberTable).' ('.implode(',', array_map($quote, array_keys($player)))
        .') VALUES ('.implode(',', array_fill(0, count($player), '?')).')');
    $statement->execute(array_values($player));
    $statusTable = $map['_TBL_MS_'];
    $statusDefinition = [];
    $status = [];
    foreach (['connected' => '_CLMN_CONNSTAT_', 'account' => '_CLMN_MS_MEMBID_'] as $role => $constant) {
        $column = $map[$constant] ?? null;
        if ($column === null) continue;
        $statusDefinition[] = $quote($column).' '.($role === 'connected' ? 'INTEGER' : 'TEXT');
        $status[$column] = $role === 'connected' ? 0 : 'Player';
    }
    $memory->exec('CREATE TABLE '.$quote($statusTable).' ('.implode(', ', $statusDefinition).')');
    $statement = $memory->prepare('INSERT INTO '.$quote($statusTable).' ('.implode(',', array_map($quote, array_keys($status)))
        .') VALUES ('.implode(',', array_fill(0, count($status), '?')).')');
    $statement->execute(array_values($status));
    $GLOBALS['credentialDb'] = new CredentialDatabase('', '', '', '', '', 0, $memory);

    if ($mode !== 'legacy') {
        // The activated draft publishes the identifiers the workflows read.
        $catalog = [];
        foreach ($draftGroups as $table => $group) {
            if (!isset($map[$table])) continue;
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($map[$key])) $groupColumns[$key] = ['label' => $key];
            $catalog[$table] = ['label' => $table, 'connection' => $group[0], 'table' => ['key' => $table], 'columns' => $groupColumns];
        }
        $capabilities = ['resets' => true, 'account_control_code' => true, 'case_sensitive_password' => false];
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $map, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
            'content' => [], 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    }

    $database = $GLOBALS['credentialDb'];
    $account = new Account();
    $answers = [];
    $calls = [
        'register' => function () use ($account) { $account->registerAccount('NewUser', 'Good!sec', 'Good!sec', 'new@example.test'); },
        'change_password' => function () use ($account) { $account->changePasswordProcess(7, 'Player', 'Old!secret', 'New!secret', 'New!secret'); },
        'change_email' => function () use ($account) { $account->changeEmailAddress(7, 'changed@example.test', '192.0.2.1'); },
    ];
    foreach ($calls as $name => $call) {
        // A refusal is an exception. A fatal error is not caught here, so a
        // mode that still reaches an undefined constant stops with it.
        try { $call(); $answers[$name] = ['error' => '']; }
        catch (\Exception $error) { $answers[$name] = ['error' => $error->getMessage()]; }
    }
    $mail = $GLOBALS['credentialMail'];
    $sql = implode(' | ', $database->queries);
    $writes = implode(' | ', array_map(static function (array $write): string { return $write[0]; }, $database->writes));

    if ($mode === 'incomplete') {
        // Every workflow that needs the address refuses before it writes,
        // and the account that already exists is untouched.
        foreach (['register', 'change_password', 'change_email'] as $name) {
            $check($answers[$name]['error'] !== '', 'The '.$name.' workflow refuses when the draft did not review the address column.');
            $check(strpos($answers[$name]['error'], 'does not review the mapping: _CLMN_EMAIL_') !== false,
                'The refusal of the '.$name.' workflow names the column the draft did not review: '.$answers[$name]['error']);
        }
        $check($writes === '', 'The refused workflows wrote nothing: '.$writes);
        $check($mail === [], 'The refused workflows sent no mail: '.json_encode($mail));
        $check($database->transactions === 0, 'The refused workflows opened no transaction.');
        $row = $database->query_fetch_single('SELECT * FROM '.$quote($memberTable));
        $check(is_array($row) && (string)$row[$map['_CLMN_MEMBID_']] === '7', 'The existing account is untouched.');
        $check(is_array($row) && (string)$row[$map['_CLMN_PASSWD_']] === 'Old!secret', 'The existing credential is untouched.');
    } else {
        foreach ($answers as $name => $answer) {
            $check($answer['error'] === '', 'The '.$name.' workflow raises no error: '.$answer['error']);
        }
        // The registration writes the credential row of the authority in force.
        $created = $database->query_fetch_single('SELECT * FROM '.$quote($memberTable).' WHERE '.$quote($map['_CLMN_USERNM_']).' = ?', ['NewUser']);
        $check(is_array($created), 'The registration created the credential row.');
        $check(is_array($created) && (string)$created[$map['_CLMN_MEMBNAME_']] === 'NewUser', 'The registration wrote the member name of the authority in force.');
        $check(is_array($created) && (string)$created[$map['_CLMN_SNONUMBER_']] === '1111111111111', 'The registration wrote the serial of the authority in force.');
        $check(is_array($created) && (string)$created[$map['_CLMN_EMAIL_']] === 'new@example.test', 'The registration wrote the address of the authority in force.');
        $check(is_array($created) && (int)$created[$map['_CLMN_BLOCCODE_']] === 0, 'The registration wrote the block code of the authority in force.');
        $check(count($mail) === 3, 'The three workflows delivered their mail: '.json_encode($mail));
        $check($mail[0]['template'] === 'WELCOME_EMAIL' && $mail[0]['addresses'] === ['new@example.test'],
            'The welcome mail is addressed to the submitted address: '.json_encode($mail[0]));
        $check($mail[1]['template'] === 'CHANGE_PASSWORD' && $mail[1]['addresses'] === ['player@example.test'],
            'The new credential is delivered to the address of the account: '.json_encode($mail[1]));
        $check($mail[2]['template'] === 'CHANGE_EMAIL_VERIFICATION' && $mail[2]['addresses'] === ['player@example.test'],
            'The address change is verified at the current address of the account: '.json_encode($mail[2]));
        // The password change wrote the credential of the authority in force.
        $changed = $database->query_fetch_single('SELECT * FROM '.$quote($memberTable).' WHERE '.$quote($map['_CLMN_USERNM_']).' = ?', ['Player']);
        $check(is_array($changed) && (string)$changed[$map['_CLMN_PASSWD_']] === 'New!secret', 'The password change wrote the credential of the authority in force.');
        // The writes address the identifiers of the authority in force.
        $check(strpos($writes, 'INSERT INTO '.$memberTable) !== false, 'The credential write addresses the member table of the authority in force.');
        $check(strpos($writes, $map['_CLMN_EMAIL_']) !== false, 'The credential write addresses the address column of the authority in force.');
        $check(strpos($writes, $map['_CLMN_MEMBNAME_']) !== false, 'The credential write addresses the member name of the authority in force.');
        $check(strpos($sql, $map['_CLMN_CONNSTAT_']) !== false, 'The offline proof addresses the status table of the authority in force.');
        $foreign = $mode === 'legacy'
            ? ['Draft_Accounts', 'DraftLogin', 'DraftPassword', 'DraftEmail', 'DraftName', 'DraftSerial', 'Draft_Status']
            : ['MEMB_INFO', 'memb___id', 'memb__pwd', 'mail_addr', 'memb_name', 'sno__numb', 'MEMB_STAT'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql.$writes, $identifier) === false,
                'The workflows never address the identifier of the other authority: '.$identifier);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft account credential checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP, mail transport or activation.\n";
