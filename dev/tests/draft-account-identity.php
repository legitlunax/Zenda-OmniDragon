<?php
declare(strict_types=1);
/**
 * The account identity: the member table reads the identifiers of the
 * authority in force.
 *
 * The login, the account lookup, the password write, the email column and
 * the block code all belong to the member table. An activated draft owns
 * that table and refuses a column it did not review, and a legacy
 * installation keeps its profile identifiers. A column that decides
 * something - whether an address is taken, whether an account may be
 * blocked - is refused when it cannot be read, because a guess could let
 * two accounts share an address or leave a blocked account unblocked.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/includes/classes/class.validator.php';
require_once $root . '/includes/classes/class.common.php';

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
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated account identity mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft account identity checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft account identity checks across three isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete'], true)) throw new RuntimeException('Unknown account identity mode.');

function config($key, $return = false) { return $GLOBALS['accountIdentityConfig'][$key] ?? null; }
function check_value($value) { return $value !== null && $value !== '' && $value !== false; }
function Encode($value) { return $value; }
function Encode_id($value) { return (string)$value; }
final class Connection { public static function Database($logical) { return $GLOBALS['accountIdentityDb']; } }

/** A recording database double for the account identity. */
final class AccountIdentityDatabase
{
    public dB $memory;
    public array $queries = [];
    public array $writes = [];
    public function __construct(dB $memory) { $this->memory = $memory; }
    private function sql(string $sql): string
    {
        $this->queries[] = $sql;
        return preg_replace('/^SELECT TOP [0-9]+ /i', 'SELECT ', $sql);
    }
    public function query_fetch($sql, $params = []) { $rows = $this->memory->fetchAllOrFail($this->sql($sql), $params); return $rows ?: null; }
    public function query_fetch_single($sql, $params = []) { return $this->memory->fetchOneOrFail($this->sql($sql), $params); }
    public function query($sql, $params = []) { $this->writes[] = [$sql, $params]; return $this->memory->executeOrFail($this->sql($sql), $params) >= 0; }
}

$directory = sys_get_temp_dir() . '/omni-account-identity-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'kayito97k', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];
    $GLOBALS['accountIdentityConfig'] = $settings;

    // The synthetic member table carries the identifiers of the authority in
    // force, so a read that addresses a guessed column cannot find a row.
    $memberTable = 'MEMB_INFO';
    $memberColumns = ['username' => 'memb___id', 'password' => 'memb__pwd', 'member_id' => 'memb_guid',
        'email' => 'mail_addr', 'block_code' => 'bloc_code'];
    if ($mode !== 'legacy') {
        $memberTable = 'Draft_Accounts';
        $memberColumns = ['username' => 'DraftLogin', 'password' => 'DraftPassword', 'member_id' => 'DraftMemberId',
            'email' => 'DraftEmail', 'block_code' => 'DraftBlock'];
    }

    $memory = dB::fromPdo(new PDO('sqlite::memory:'));
    $quote = static function (string $name): string { return '['.$name.']'; };
    $definition = [$quote($memberColumns['username']).' TEXT', $quote($memberColumns['password']).' TEXT',
        $quote($memberColumns['member_id']).' INTEGER', $quote($memberColumns['email']).' TEXT',
        $quote($memberColumns['block_code']).' INTEGER'];
    $memory->executeOrFail('CREATE TABLE '.$quote($memberTable).' ('.implode(', ', $definition).')');
    $memory->executeOrFail('INSERT INTO '.$quote($memberTable).' VALUES (?,?,?,?,?)',
        ['Player', 'Secret1', 7, 'player@example.invalid', 0]);
    $GLOBALS['accountIdentityDb'] = new AccountIdentityDatabase($memory);

    if ($mode !== 'legacy') {
        // The activated draft publishes the identifiers of the member table.
        $mappings = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
            '_CLMN_MEMBID_' => 'DraftMemberId', '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_BLOCCODE_' => 'DraftBlock',
            '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
            '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero'];
        // The incomplete mode leaves out the two columns that decide
        // something, so their refusal can be observed.
        if ($mode === 'incomplete') {
            unset($mappings['_CLMN_EMAIL_'], $mappings['_CLMN_BLOCCODE_']);
        }
        $groups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_']],
            '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_']],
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
        require $root . '/includes/config/xteam.tables.php';
    }

    $common = new common();
    // Every operation is asked on its own, so one refusal does not hide the
    // answer of another.
    $answers = [];
    $calls = [
        'exists' => function () use ($common) { return $common->userExists('Player'); },
        'login' => function () use ($common) { return $common->validateUser('Player', 'Secret1'); },
        'wrong' => function () use ($common) { return $common->validateUser('Player', 'wrong'); },
        'id' => function () use ($common) { return $common->retrieveUserID('Player'); },
        'information' => function () use ($common) { return $common->accountInformation(7); },
        'email_exists' => function () use ($common) { return $common->emailExists('player@example.invalid'); },
        'id_by_email' => function () use ($common) { return $common->retrieveUserIDbyEmail('player@example.invalid'); },
        'email_update' => function () use ($common) { return $common->updateEmail(7, 'new@example.invalid'); },
        'block' => function () use ($common) { return $common->blockAccount(7); },
        'addresses' => function () use ($common) { return $common->retrieveAccountIPs('Player'); },
    ];
    foreach ($calls as $name => $call) {
        try { $answers[$name] = ['value'=>$call(), 'error'=>'']; }
        catch (\Throwable $error) { $answers[$name] = ['value'=>null, 'error'=>$error->getMessage()]; }
    }
    $sql = implode(' | ', $GLOBALS['accountIdentityDb']->queries);
    $writes = implode(' | ', array_map(function (array $write): string { return $write[0]; }, $GLOBALS['accountIdentityDb']->writes));

    if ($mode === 'incomplete') {
        // The two columns that decide something are refused, and the login
        // keeps working.
        foreach (['email_exists', 'id_by_email'] as $name) {
            $check($answers[$name]['error'] !== '',
                'The '.$name.' operation refuses when the draft did not review the email column: '.$answers[$name]['error']);
            $check(strpos($answers[$name]['error'], 'does not review the mapping: _CLMN_EMAIL_') !== false,
                'The refusal of the '.$name.' operation names the column the draft did not review: '.$answers[$name]['error']);
        }
        foreach (['email_update' => '_CLMN_EMAIL_', 'block' => '_CLMN_BLOCCODE_'] as $name => $column) {
            $check($answers[$name]['error'] !== '',
                'The '.$name.' operation refuses when the draft did not review the column: '.$answers[$name]['error']);
            $check(strpos($answers[$name]['error'], 'does not review the mapping: '.$column) !== false,
                'The refusal of the '.$name.' operation names the column the draft did not review: '.$answers[$name]['error']);
        }
        foreach (['exists', 'login', 'wrong', 'id', 'information'] as $name) {
            $check($answers[$name]['error'] === '',
                'The '.$name.' operation still answers when the draft did not review the email column: '.$answers[$name]['error']);
        }
        $check($answers['login']['value'] === true, 'The login still authenticates the account of the draft.');
        $check($answers['wrong']['value'] === false, 'The login still refuses a wrong password.');
        // The refused operations wrote nothing.
        $check($writes === '', 'The refused operations wrote nothing: '.$writes);
    } else {
        foreach ($answers as $name => $answer) {
            $check($answer['error'] === '', 'The '.$name.' operation raises no error: '.$answer['error']);
        }
        $check($answers['exists']['value'] === true, 'The account of the member table exists.');
        $check($answers['login']['value'] === true, 'The login authenticates the account.');
        $check($answers['wrong']['value'] === false, 'The login refuses a wrong password.');
        $check((int)$answers['id']['value'] === 7, 'The account identifier is the one of the member table.');
        $check(is_array($answers['information']['value']), 'The account information is readable.');
        $check($answers['email_exists']['value'] === true, 'The address of the account exists.');
        $check((int)$answers['id_by_email']['value'] === 7, 'The account is found by its address.');
        $check($answers['email_update']['value'] === true, 'The address of the account is changed.');
        $check($answers['block']['value'] === true, 'The account is blocked.');
        $check($answers['addresses']['value'] === null, 'A deployment without a login log reports no addresses.');
        // The reads and the writes address the identifiers of the authority
        // in force.
        $check(strpos($sql, $memberTable) !== false, 'The identity reads address the member table of the authority in force.');
        $check(strpos($sql, $memberColumns['username']) !== false,
            'The identity reads address the username column of the authority in force.');
        $check(strpos($writes, $memberColumns['email']) !== false,
            'The address write addresses the email column of the authority in force.');
        $check(strpos($writes, $memberColumns['block_code']) !== false,
            'The block write addresses the block column of the authority in force.');
        $foreign = $mode === 'legacy'
            ? ['Draft_Accounts', 'DraftLogin', 'DraftPassword', 'DraftMemberId']
            : ['MEMB_INFO', 'memb___id', 'memb__pwd', 'memb_guid'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql.$writes, $identifier) === false,
                'The identity never addresses the identifier of the other authority: '.$identifier);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft account identity checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
