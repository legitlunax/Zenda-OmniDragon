<?php
declare(strict_types=1);
/**
 * Isolated credential authority: the password comparison and the account
 * control-code column each have one owner once a draft is activated.
 *
 * Each runtime mode runs in its own process; PHP constants cannot be
 * redefined, and the published constants decide which authority is in force.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Account\LegacyWorkflowRepository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PasswordCodec;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

$mode = (string)($argv[1] ?? '');

/** Synthetic credential owner; no Account constructor, validation or connection. */
final class CredentialOwner
{
    public array $calls = [];
    public function fetchOneOrFail($sql, $arguments) { $this->calls[] = ['lock', $sql, $arguments]; return null; }
    public function query($sql, $arguments) { $this->calls[] = ['write', $sql, $arguments]; return true; }
}
final class CredentialDatabase
{
    public CredentialOwner $owner;
    public int $transactions = 0;
    public function __construct() { $this->owner = new CredentialOwner(); }
    public function transaction(callable $callback) { $this->transactions++; return $callback($this->owner); }
}
final class CredentialAccount
{
    public function __call($method, $arguments) { return null; }
}

if ($mode !== '') {
    $mapped = $mode !== 'legacy-denied' && $mode !== 'draft-unmapped';
    $published = [];
    foreach (['_TBL_MI_' => 'FixtureAccounts', '_CLMN_MEMBID_' => 'Id', '_CLMN_USERNM_' => 'Username',
        '_CLMN_PASSWD_' => 'Password', '_CLMN_MEMBNAME_' => 'DisplayName', '_CLMN_SNONUMBER_' => 'Serial',
        '_CLMN_EMAIL_' => 'Email', '_CLMN_BLOCCODE_' => 'Blocked'] as $name => $value) { define($name, $value); $published[$name] = $value; }
    if ($mapped) { define('_CLMN_CTLCODE_', 'Control'); $published['_CLMN_CTLCODE_'] = 'Control'; }
    $granted = $mode !== 'legacy-denied' && $mode !== 'draft-mapped-denied';
    define('WEBENGINE_GAME_CAPABILITIES', ['account_control_code' => $granted, 'case_sensitive_password' => false]);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 40]);
    if (strpos($mode, 'draft-') === 0) define('WEBENGINE_GAME_AUTHORITY', 'draft');

    if (strpos($mode, 'draft-') === 0) define('WEBENGINE_GAME_MAPPINGS', $published);
    $database = new CredentialDatabase();
    $repository = new LegacyWorkflowRepository(new CredentialAccount(), $database, PasswordCodec::fromConfig([]));
    $repository->createCredentials(['username' => 'Player', 'password' => 'SyntheticSecret', 'name' => 'Player',
        'serial' => '1111111111111', 'email' => 'account@example.test']);
    $write = $database->owner->calls[1] ?? null;
    $check(is_array($write) && $write[0] === 'write', $mode.' performs exactly one credential write.');
    $withControl = 'INSERT INTO FixtureAccounts (Username, Password, DisplayName, Serial, Email, Blocked, Control) VALUES (?, ?, ?, ?, ?, 0, 0)';
    $withoutControl = 'INSERT INTO FixtureAccounts (Username, Password, DisplayName, Serial, Email, Blocked) VALUES (?, ?, ?, ?, ?, 0)';
    if ($mapped) {
        $check($write[1] === $withControl, $mode.' writes the mapped account control-code column.');
    } else {
        $check($write[1] === $withoutControl, $mode.' never references an account control-code column the mapping does not declare.');
    }
    $check(strpos($write[1], 'SyntheticSecret') === false, $mode.' never interpolates the credential into SQL.');
    echo 'PASS: ' . $checks . ' ' . $mode . " credential authority checks. Synthetic constants and no database.\n";
    exit;
}

// Parent: the contract rules are pure and need no published constants.
$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
    'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
$mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret', '_CLMN_MEMBID_' => 'MemberId',
    '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected', '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero'];
$catalog = [];
foreach (['_TBL_MI_' => ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'],
    '_TBL_MS_' => ['_CLMN_CONNSTAT_'],
    '_TBL_CHR_' => ['_CLMN_CHR_NAME_']] as $table => $keys) {
    $columns = [];
    foreach ($keys as $key) $columns[$key] = ['label' => $key];
    $catalog[$table] = ['label' => $table, 'connection' => $table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
        'table' => ['key' => $table], 'columns' => $columns];
}
$contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
    'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
    'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];

// One comparison decision: a declared codec owns it, and a contradicting
// capability is ambiguous evidence that fails closed.
$declared = $contract;
$declared['codec'] = ['password' => ['mode' => 'none', 'case_sensitive' => true]];
$check(AutoDraftRuntime::validate($declared) === $declared, 'A declared codec without a comparison capability is a valid contract.');
$effective = AutoDraftRuntime::effectiveCapabilities($declared);
$check(($effective['case_sensitive_password'] ?? null) === true,
    'A declared codec publishes its own password comparison decision.');
$check(($effective['resets'] ?? null) === true, 'The published capability set keeps the declared capabilities.');

$agreeing = $declared;
$agreeing['capabilities']['case_sensitive_password'] = true;
$agreeing['adapter']['capabilities'] = $agreeing['capabilities'];
$check(AutoDraftRuntime::validate($agreeing) === $agreeing, 'A codec that agrees with the comparison capability is a valid contract.');

$contradiction = $declared;
$contradiction['capabilities']['case_sensitive_password'] = false;
$contradiction['adapter']['capabilities'] = $contradiction['capabilities'];
$reject(static fn() => AutoDraftRuntime::validate($contradiction),
    'A codec that contradicts the declared comparison capability is rejected.');

$undeclared = $contract;
$undeclared['capabilities']['case_sensitive_password'] = false;
$undeclared['adapter']['capabilities'] = $undeclared['capabilities'];
$check(AutoDraftRuntime::effectiveCapabilities($undeclared)['case_sensitive_password'] === false,
    'A contract without a codec keeps the declared comparison capability.');

// One schema fact: a granted account control code needs the mapped column.
$withColumn = $contract;
$withColumn['mappings']['_CLMN_CTLCODE_'] = 'ctl1_code';
$withColumn['catalog']['_TBL_MI_']['columns']['_CLMN_CTLCODE_'] = ['label' => 'Account control code'];
$withColumn['capabilities']['account_control_code'] = true;
$withColumn['adapter']['capabilities'] = $withColumn['capabilities'];
$check(AutoDraftRuntime::validate($withColumn) === $withColumn,
    'A granted account control code with its mapped column is a valid contract.');

$withoutColumn = $contract;
$withoutColumn['capabilities']['account_control_code'] = true;
$withoutColumn['adapter']['capabilities'] = $withoutColumn['capabilities'];
$reject(static fn() => AutoDraftRuntime::validate($withoutColumn),
    'A granted account control code without its mapped column is rejected.');

$denied = $contract;
$denied['mappings']['_CLMN_CTLCODE_'] = 'ctl1_code';
$denied['catalog']['_TBL_MI_']['columns']['_CLMN_CTLCODE_'] = ['label' => 'Account control code'];
$denied['capabilities']['account_control_code'] = false;
$denied['adapter']['capabilities'] = $denied['capabilities'];
$check(AutoDraftRuntime::validate($denied) === $denied,
    'A denied account control code keeps its mapped column as schema evidence.');

// The activation review compares the capabilities the draft would publish.
$review = AutoDraftRuntime::authorityReview($declared);
$check(in_array('case_sensitive_password', $review['capabilities']['granted'], true),
    'The review reports the comparison decision the draft would publish.');

$failed = [];
foreach (['legacy-mapped', 'legacy-denied', 'draft-mapped', 'draft-mapped-denied', 'draft-unmapped'] as $child) {
    $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated credential authority mode: ' . $child);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || trim($errors) !== '') $failed[] = $child . ': ' . trim($output . ' ' . $errors);
}
if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));

echo 'PASS: ' . $checks . " draft credential authority checks. Synthetic constants, contracts and no database.\n";
