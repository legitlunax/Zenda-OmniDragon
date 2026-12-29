<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 1) { fwrite(STDERR, "This synthetic fixture accepts no options.\n"); exit(2); }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Account\CredentialCreationException;
use WebEngine\Backend\Account\LegacyWorkflowRepository;
use WebEngine\Backend\Account\WorkflowRepository;
use WebEngine\Backend\Game\PasswordCodec;

$checks = 0;
function workflowRepositoryCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function workflowRepositoryFailure(callable $action): Throwable
{
    try { $action(); } catch (Throwable $error) { return $error; }
    throw new RuntimeException('FAIL: Expected synthetic persistence failure.');
}

/** Synthetic common-method delegate; no Account constructor, validation config or connection. */
final class WorkflowRepositoryAccount
{
    public array $calls = [];
    public $result;
    public ?Throwable $failure = null;
    public function __call($method, $arguments)
    {
        $this->calls[] = [$method, $arguments];
        if ($this->failure !== null) throw $this->failure;
        return $this->result;
    }
}

/** Distinct callback handle makes using the outer connection during a transaction fail. */
final class WorkflowRepositoryOwner
{
    public array $calls = [], $accounts = [];
    public $existing = null;
    public bool $writeResult = true;
    public ?Throwable $readFailure = null, $writeFailure = null;
    public function fetchOneOrFail($sql, $arguments)
    {
        $this->calls[] = ['lock', $sql, $arguments];
        if ($this->readFailure !== null) throw $this->readFailure;
        return $this->existing;
    }
    public function query($sql, $arguments)
    {
        $this->calls[] = ['write', $sql, $arguments];
        if ($this->writeFailure !== null) throw $this->writeFailure;
        if ($this->writeResult) $this->accounts[] = $arguments;
        return $this->writeResult;
    }
}
final class WorkflowRepositoryDatabase
{
    public array $calls = [];
    public $readResult = null;
    public bool $writeResult = true, $warning = false;
    public ?Throwable $readFailure = null, $writeFailure = null, $startFailure = null, $commitFailure = null;
    public int $transactions = 0, $commits = 0, $rollbacks = 0;
    public WorkflowRepositoryOwner $owner;
    public function __construct() { $this->owner = new WorkflowRepositoryOwner(); }
    public function query_fetch_single($sql, $arguments)
    {
        $this->calls[] = ['read', $sql, $arguments];
        if ($this->readFailure !== null) throw $this->readFailure;
        return $this->readResult;
    }
    public function query($sql, $arguments)
    {
        $this->calls[] = ['write', $sql, $arguments];
        if ($this->warning) trigger_error('Synthetic compatibility-write warning.', E_USER_WARNING);
        if ($this->writeFailure !== null) throw $this->writeFailure;
        return $this->writeResult;
    }
    public function transaction(callable $operation)
    {
        ++$this->transactions;
        if ($this->startFailure !== null) throw $this->startFailure;
        $before = $this->owner->accounts;
        try {
            $result = $operation($this->owner);
            if ($this->commitFailure !== null) throw $this->commitFailure;
            ++$this->commits;
            return $result;
        } catch (Throwable $error) {
            $this->owner->accounts = $before;
            ++$this->rollbacks;
            throw $error;
        }
    }
}

$account = new WorkflowRepositoryAccount();
$database = new WorkflowRepositoryDatabase();
$repository = new LegacyWorkflowRepository($account, $database, PasswordCodec::fromConfig([]));
workflowRepositoryCheck($repository instanceof WorkflowRepository && $account->calls === [] && $database->calls === [] && $database->transactions === 0,
    'Construction stores explicit dependencies without account, SQL or transaction work');
workflowRepositoryCheck(!defined('_TBL_MI_') && !defined('ZendaWeb_REGISTER_ACCOUNT') && !defined('ZendaWeb_PASSCHANGE_REQUEST'),
    'Unused workflow construction does not resolve table mappings');

$legacyCalls = [
    ['emailExists', ['account@example.test'], true],
    ['userExists', ['Player'], true],
    ['validateUser', ['player', 'SyntheticSecret'], false],
    ['retrieveUserIDbyEmail', ['account@example.test'], '007'],
    ['accountInformation', [7], ['Id' => 7, 'Username' => 'Player']],
    ['accountOnline', ['Player'], true],
    ['changePassword', [7, 'player', 'SyntheticSecret'], true],
    ['updateEmail', [7, 'new@example.test'], true],
    ['addPasswordChangeRequest', [7, 'SyntheticSecret', 123456], true],
    ['hasActivePasswordChangeRequest', [7], true],
    ['removePasswordChangeRequest', [7], true],
];
foreach ($legacyCalls as [$method, $arguments, $value]) {
    foreach ([$value, null] as $result) {
        $account->result = $result;
        $account->calls = [];
        workflowRepositoryCheck($repository->$method(...$arguments) === $result && $account->calls === [[$method, $arguments]],
            $method.' preserves the same common-object arguments and legacy result');
    }
}
$account->calls = [];
$account->result = null;
workflowRepositoryCheck($repository->validateUser([], null) === null && $account->calls === [['validateUser', [[], null]]],
    'Legacy input validation stays on common without new scalar coercion');
$account->failure = new RuntimeException('Synthetic inherited-method failure.');
workflowRepositoryCheck(workflowRepositoryFailure(static fn() => $repository->accountInformation(7)) === $account->failure,
    'Inherited helper exceptions propagate as the original object');
$account->failure = null;
workflowRepositoryCheck($database->calls === [] && $database->transactions === 0, 'Common delegates do not obtain a new SQL connection or transaction');

foreach ([
    '_TBL_MI_' => 'FixtureAccounts', '_CLMN_MEMBID_' => 'Id', '_CLMN_USERNM_' => 'Username',
    '_CLMN_PASSWD_' => 'Password', '_CLMN_MEMBNAME_' => 'DisplayName', '_CLMN_SNONUMBER_' => 'Serial',
    '_CLMN_EMAIL_' => 'Email', '_CLMN_BLOCCODE_' => 'Blocked', '_CLMN_CTLCODE_' => 'Control',
    'ZendaWeb_REGISTER_ACCOUNT' => 'FixtureRegistration', 'ZendaWeb_PASSCHANGE_REQUEST' => 'FixturePasswordRequest',
] as $name => $value) define($name, $value);

$reads = [
    ['passwordChangeRequest', [7], 'SELECT * FROM FixturePasswordRequest WHERE user_id = ?'],
    ['registrationVerification', ['Player', 'synthetic-key'], 'SELECT * FROM FixtureRegistration WHERE registration_account = ? AND registration_key = ?'],
    ['registrationRequestByUsername', ['Player'], 'SELECT * FROM FixtureRegistration WHERE registration_account = ?'],
    ['registrationRequestByEmail', ['account@example.test'], 'SELECT * FROM FixtureRegistration WHERE registration_email = ?'],
];
foreach ($reads as [$method, $arguments, $sql]) {
    foreach ([['synthetic' => 'row'], null, false] as $result) {
        $database->calls = [];
        $database->readResult = $result;
        workflowRepositoryCheck($repository->$method(...$arguments) === $result && $database->calls === [['read', $sql, $arguments]],
            $method.' preserves the mapped query, positional values and raw result');
    }
}
$writes = [
    ['createRegistrationRequest', ['Player', 'already-encoded', 'account@example.test', 1609459200, '192.0.2.1', 'synthetic-key'],
        'INSERT INTO FixtureRegistration (registration_account,registration_password,registration_email,registration_date,registration_ip,registration_key) VALUES (?,?,?,?,?,?)'],
    ['deleteRegistrationRequest', ['Player'], 'DELETE FROM FixtureRegistration WHERE registration_account = ?'],
    ['insertSeasonOneAccount', ['Player'], "INSERT INTO VI_CURR_INFO (ends_days, chek_code, used_time, memb___id, memb_name, memb_guid, sno__numb, Bill_Section, Bill_Value, Bill_Hour, Surplus_Point, Surplus_Minute, Increase_Days) VALUES ('2005', '1', '1234', ?, '', '1', '7', '6', '3', '6', '6', '2020-01-01 00:00:00', '0')"],
];
foreach ($writes as [$method, $arguments, $sql]) {
    foreach ([true, false] as $result) {
        $database->calls = [];
        $database->writeResult = $result;
        workflowRepositoryCheck($repository->$method(...$arguments) === $result && $database->calls === [['write', $sql, $arguments]],
            $method.' preserves existing query/bindings and write success/failure');
    }
}
workflowRepositoryCheck($database->transactions === 0, 'Pending requests and Season 1 compatibility writes stay outside credential transactions');
$database->readFailure = new RuntimeException('Synthetic direct-read failure.');
workflowRepositoryCheck(workflowRepositoryFailure(static fn() => $repository->passwordChangeRequest(7)) === $database->readFailure,
    'Direct read exceptions propagate unchanged');
$database->readFailure = null;
$database->writeFailure = new RuntimeException('Synthetic direct-write failure.');
workflowRepositoryCheck(workflowRepositoryFailure(static fn() => $repository->deleteRegistrationRequest('Player')) === $database->writeFailure,
    'Direct write exceptions propagate unchanged');
$database->writeFailure = null;

$data = ['username' => 'Player', 'password' => 'SyntheticSecret', 'name' => 'Player', 'serial' => '1111111111111', 'email' => 'account@example.test'];
$expressions = [
    'none' => ['?', ['SyntheticSecret']],
    'wzmd5' => ['[dbo].[fn_md5](?, ?)', ['SyntheticSecret', 'Player']],
    'phpmd5' => ['?', [md5('SyntheticSecret')]],
    'sha256' => ['CONVERT(binary(32), CAST(? AS varchar(32)) + CAST(? AS varchar(32)), 2)', [substr(hash('sha256', 'SyntheticSecretPlayersynthetic-salt'), 0, 32), substr(hash('sha256', 'SyntheticSecretPlayersynthetic-salt'), 32)]],
];
foreach ($expressions as $mode => [$expression, $encoded]) {
    $database = new WorkflowRepositoryDatabase();
    $repository = new LegacyWorkflowRepository($account, $database, PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION' => $mode, 'SQL_SHA256_SALT' => 'synthetic-salt']));
    $result = $repository->createCredentials($data);
    $values = array_merge(['Player'], $encoded, ['Player', '1111111111111', 'account@example.test']);
    $expected = [
        ['lock', 'SELECT TOP 1 Id FROM FixtureAccounts WITH (UPDLOCK,HOLDLOCK) WHERE Username = ?', ['Player']],
        ['write', 'INSERT INTO FixtureAccounts (Username, Password, DisplayName, Serial, Email, Blocked, Control) VALUES (?, '.$expression.', ?, ?, ?, 0, 0)', $values],
    ];
    workflowRepositoryCheck($result === null && $database->transactions === 1 && $database->commits === 1 && $database->rollbacks === 0,
        $mode.' credential creation preserves its single successful transaction');
    workflowRepositoryCheck($database->calls === [] && $database->owner->calls === $expected && $database->owner->accounts === [$values],
        $mode.' credential SQL/binding order and locking use the callback owning handle');
    workflowRepositoryCheck(strpos($database->owner->calls[1][1], 'SyntheticSecret') === false && strpos($database->owner->calls[1][1], 'synthetic-salt') === false,
        $mode.' inserts never interpolate password or salt into SQL');
}

foreach (['duplicate', 'empty_duplicate', 'false_insert', 'lock_failure', 'write_failure', 'start_failure', 'commit_failure'] as $scenario) {
    $database = new WorkflowRepositoryDatabase();
    $repository = new LegacyWorkflowRepository($account, $database, PasswordCodec::fromConfig([]));
    $original = new RuntimeException('Synthetic database failure.');
    if ($scenario === 'duplicate') $database->owner->existing = ['Id' => 7];
    if ($scenario === 'empty_duplicate') $database->owner->existing = [];
    if ($scenario === 'false_insert') $database->owner->writeResult = false;
    if ($scenario === 'lock_failure') $database->owner->readFailure = $original;
    if ($scenario === 'write_failure') $database->owner->writeFailure = $original;
    if ($scenario === 'start_failure') $database->startFailure = $original;
    if ($scenario === 'commit_failure') $database->commitFailure = $original;
    $error = workflowRepositoryFailure(static fn() => $repository->createCredentials($data));
    if (in_array($scenario, ['duplicate', 'empty_duplicate', 'false_insert'], true)) {
        $reason = $scenario === 'false_insert' ? CredentialCreationException::INSERT_FAILED : CredentialCreationException::DUPLICATE_ACCOUNT;
        workflowRepositoryCheck($error instanceof CredentialCreationException && $error->reason() === $reason,
            $scenario.' exposes only the stable credential failure reason');
        workflowRepositoryCheck(strpos($error->getMessage(), 'SyntheticSecret') === false && strpos($error->getMessage(), 'Player') === false,
            $scenario.' exception message omits synthetic credentials and identity');
    } else {
        workflowRepositoryCheck($error === $original, $scenario.' keeps the original database exception object');
    }
    workflowRepositoryCheck($database->transactions === 1 && $database->commits === 0 && $database->rollbacks === ($scenario === 'start_failure' ? 0 : 1) && $database->owner->accounts === [],
        $scenario.' preserves owning-transaction rollback without partial account writes');
    if (in_array($scenario, ['duplicate', 'empty_duplicate', 'lock_failure'], true)) {
        workflowRepositoryCheck(count($database->owner->calls) === 1 && $database->owner->calls[0][0] === 'lock',
            $scenario.' does not attempt credential insertion');
    }
}

$database = new WorkflowRepositoryDatabase();
$database->warning = true;
$database->writeResult = false;
$repository = new LegacyWorkflowRepository($account, $database, PasswordCodec::fromConfig([]));
$warningCount = 0;
$previousMask = error_reporting(E_ALL);
set_error_handler(static function($severity) use (&$warningCount) {
    if ((error_reporting() & $severity) !== 0) ++$warningCount;
    return true;
});
try {
    ob_start();
    try { $compatibilityResult = $repository->insertSeasonOneAccount('Player'); }
    finally { $output = ob_get_clean(); }
    workflowRepositoryCheck($compatibilityResult === false && $warningCount === 0 && $output === '' && $database->transactions === 0,
        'Season 1 write preserves warning suppression, false result and separate transaction timing');
} finally {
    restore_error_handler();
    error_reporting($previousMask);
}
$database->warning = false;
$database->writeFailure = new RuntimeException('Synthetic compatibility-write exception.');
workflowRepositoryCheck(workflowRepositoryFailure(static fn() => $repository->insertSeasonOneAccount('Player')) === $database->writeFailure,
    'Season 1 suppression does not swallow database exceptions');

echo "PASS: $checks Account workflow repository contracts. Synthetic dependencies only; no configuration, database or mail transport.\n";
