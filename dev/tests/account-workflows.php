<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';
// Real Account/common with memory-only persistence, delivery, presentation and login boundaries.
foreach (['_TBL_MI_' => 'FixtureAccounts', '_CLMN_MEMBID_' => 'Id', '_CLMN_USERNM_' => 'Username',
    '_CLMN_PASSWD_' => 'Password', '_CLMN_MEMBNAME_' => 'DisplayName', '_CLMN_SNONUMBER_' => 'Serial',
    '_CLMN_EMAIL_' => 'Email', '_CLMN_BLOCCODE_' => 'Blocked', '_CLMN_CTLCODE_' => 'Control',
    '_TBL_MS_' => 'FixtureOnline', '_CLMN_MS_MEMBID_' => 'OnlineAccount', '_CLMN_CONNSTAT_' => 'Connected',
    'ZendaWeb_REGISTER_ACCOUNT' => 'FixtureRegistration', 'ZendaWeb_PASSCHANGE_REQUEST' => 'FixturePasswordRequests',
    '__BASE_URL__' => 'https://fixture.invalid/'] as $name => $value) define($name, $value);
$checks = 0; $workflowEvents = []; $workflowNotices = [];
function workflowCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function workflowError(callable $operation, string $expected, string $label): void {
    try { $operation(); } catch (Exception $error) {
        workflowCheck($error->getMessage() === $expected, $label); return;
    }
    throw new RuntimeException('FAIL: '.$label.' did not fail');
}
function config($key, $return = false) { return $GLOBALS['workflowConfig'][$key] ?? null; }
function loadConfigurations($module) { return $GLOBALS['workflowModules'][$module] ?? null; }
function check_value($value): bool { return $value !== null && $value !== '' && $value !== false; }
function lang($key, $return = true) {
    if (($GLOBALS['workflowPresentation']['helper'] ?? '') === 'translation' && strpos((string)$key, 'success_') === 0) {
        $GLOBALS['workflowEvents'][] = ['presentation-failure','translation'];
        throw $GLOBALS['workflowPresentation']['error'];
    }
    return $key;
}
// These compatibility helpers are identity functions in the installed source.
function Encode($value) { return $value; } function Decode($value) { return $value; }
function Encode_id($value) { return $value; } function Decode_id($value) { return $value; }
function message(...$arguments): void {
    $GLOBALS['workflowEvents'][] = ['message', $arguments];
    if (($GLOBALS['workflowPresentation']['helper'] ?? '') === 'message' && ($arguments[0] ?? '') === 'success') {
        $GLOBALS['workflowEvents'][] = ['presentation-failure','message'];
        throw $GLOBALS['workflowPresentation']['error'];
    }
}
function redirect(...$arguments): void { $GLOBALS['workflowEvents'][] = ['redirect', $arguments]; }
class Connection {
    public static function Database($name) {
        $GLOBALS['workflowConnections'][] = $name;
        if ($name === 'MuOnline') return new WorkflowRejectGameDb();
        if ($name !== 'Me_MuOnline') throw new LogicException('Unexpected connection name.');
        return $GLOBALS['workflowDb'];
    }
}
final class WorkflowRejectGameDb {
    public function __call($method, $arguments) { throw new LogicException('Credential workflows must use the account connection.'); }
}
class Email {
    private string $template = ''; private array $variables = [], $addresses = [];
    public function setTemplate($template): void { $this->template = $template; }
    public function addVariable($name, $value): void { $this->variables[$name] = $value; }
    public function addAddress($address): void { $this->addresses[] = $address; }
    public function send() {
        $GLOBALS['workflowEvents'][] = ['mail', $this->template, $this->variables, $this->addresses];
        if ($GLOBALS['workflowMail'] === 'error') throw $GLOBALS['workflowMailError'];
        if ($GLOBALS['workflowMail'] === 'throw') throw new Exception('SYNTHETIC_MAIL_FAILURE');
        return $GLOBALS['workflowMail'] !== 'false';
    }
}
class login {
    public function validateLogin($username, $password): void {
        $GLOBALS['workflowEvents'][] = ['login', [$username, $password]];
        if ($GLOBALS['workflowLoginFails']) throw new Exception('SYNTHETIC_LOGIN_FAILURE');
    }
}
final class WorkflowHookAccount extends Account {
    public function generatePasswordChangeVerificationURL($id, $code) {
        $GLOBALS['workflowEvents'][] = ['hook','password-link',[$id,$code]];
        return 'https://fixture.invalid/override/password-link';
    }
    public function generateAccountRecoveryCode($id, $username) {
        $GLOBALS['workflowEvents'][] = ['hook','recovery-code',[$id,$username]];
        return 'SYNTHETIC_OVERRIDE_RECOVERY_KEY';
    }
}
final class WorkflowMemoryDb {
    public array $accounts = [], $pending = [], $requests = [], $reads = [], $writes = [];
    public bool $online = false, $failCommit = false, $hideInitialUser = false;
    public string $failWrite = '', $failRead = '';
    public int $transactions = 0, $commits = 0, $rollbacks = 0;
    private function matchingAccounts(string $column, $value): array {
        return array_values(array_filter($this->accounts, static function (array $row) use ($column, $value): bool {
            return $column === 'Id' ? (string)$row[$column] === (string)$value : strcasecmp((string)$row[$column], (string)$value) === 0;
        }));
    }
    private function recordRead(string $sql, array $args): void { $this->reads[] = [$sql, $args]; $GLOBALS['workflowEvents'][] = ['read', $sql, $args]; }
    public static function credential(string $sql, array $args): string {
        if (strpos($sql, 'fn_md5') !== false) return 'wz:'.$args[0].':'.$args[1];
        if (strpos($sql, 'CONVERT(binary(32)') !== false) return hex2bin(strpos((string)$args[0], '0x') === 0 ? substr((string)$args[0], 2) : ((string)$args[0] . (string)($args[1] ?? '')));
        return (string)$args[0];
    }
    public function query_fetch(string $sql, array $args = []) {
        $this->recordRead($sql, $args);
        if ($this->failRead !== '' && strpos($sql, $this->failRead) !== false) return false;
        if (strpos($sql, 'SELECT TOP 2 Id, Username FROM FixtureAccounts WHERE Username = ?') === 0) return array_slice($this->matchingAccounts('Username', $args[0]), 0, 2);
        throw new LogicException('Unmodeled account list query.');
    }
    public function query_fetch_single(string $sql, array $args = []) {
        $this->recordRead($sql, $args);
        if ($this->failRead !== '' && strpos($sql, $this->failRead) !== false) return null;
        if (strpos($sql, 'FixtureRegistration') !== false) {
            foreach ($this->pending as $row) {
                $column = strpos($sql, 'WHERE registration_email = ?') !== false ? 'registration_email' : 'registration_account';
                if ($row[$column] !== $args[0]) continue;
                if (strpos($sql, 'AND registration_key = ?') !== false && $row['registration_key'] !== $args[1]) continue;
                return $row;
            }
            return null;
        }
        if (strpos($sql, 'FixturePasswordRequests') !== false) return $this->requests[(string)$args[0]] ?? null;
        if (strpos($sql, 'FixtureOnline') !== false) return $this->online ? ['Connected' => 1] : null;
        if (strpos($sql, 'AND Password = ') !== false) {
            foreach ($this->matchingAccounts('Id', $args[0]) as $row) if (hash_equals($row['Password'], self::credential($sql, array_slice($args, 1)))) return ['Id' => $row['Id']];
            return null;
        }
        if (strpos($sql, 'FixtureAccounts') !== false) {
            if ($this->hideInitialUser && strpos($sql, 'SELECT * FROM FixtureAccounts WHERE Username = ?') === 0) { $this->hideInitialUser = false; return null; }
            $column = strpos($sql, 'WHERE Email = ?') !== false ? 'Email' : (strpos($sql, 'WHERE Username = ?') !== false ? 'Username' : 'Id');
            return $this->matchingAccounts($column, $args[0])[0] ?? null;
        }
        throw new LogicException('Unmodeled account single-row query.');
    }
    public function fetchOneOrFail(string $sql, array $args = []) {
        if ($this->failRead !== '' && strpos($sql, $this->failRead) !== false) throw new RuntimeException('SYNTHETIC_READ_FAILURE');
        return $this->query_fetch_single($sql, $args);
    }
    public function query(string $sql, array $args = []) {
        $this->writes[] = [$sql, $args]; $GLOBALS['workflowEvents'][] = ['write', $sql, $args];
        if ($this->failWrite !== '' && strpos($sql, $this->failWrite) !== false) return false;
        if (strpos($sql, 'INSERT INTO FixtureAccounts') === 0) {
            $offset = strpos($sql, 'fn_md5') !== false ? 3 : 2;
            $this->accounts[] = ['Id' => count($this->accounts) + 1, 'Username' => $args[0], 'Password' => self::credential($sql, array_slice($args, 1)),
                'DisplayName' => $args[$offset], 'Serial' => $args[$offset + 1], 'Email' => $args[$offset + 2]];
        } elseif (strpos($sql, 'UPDATE FixtureAccounts SET Password = ') === 0) {
            $id = $args[count($args) - 2]; $username = $args[count($args) - 1];
            foreach ($this->accounts as &$row) if ((string)$row['Id'] === (string)$id && $row['Username'] === $username) $row['Password'] = self::credential($sql, array_slice($args, 0, -2));
            unset($row);
        } elseif (strpos($sql, 'UPDATE FixtureAccounts SET Email = ') === 0) {
            foreach ($this->accounts as &$row) if ((string)$row['Id'] === (string)$args[1]) $row['Email'] = $args[0];
            unset($row);
        } elseif (strpos($sql, 'INSERT INTO FixtureRegistration') === 0) {
            $this->pending[$args[0]] = array_combine(['registration_account','registration_password','registration_email','registration_date','registration_ip','registration_key'], $args);
        } elseif (strpos($sql, 'DELETE FROM FixtureRegistration') === 0) {
            unset($this->pending[$args[0]]);
        } elseif (strpos($sql, 'INSERT INTO FixturePasswordRequests') === 0) {
            $this->requests[(string)$args[0]] = array_combine(['user_id','new_password','auth_code','request_date'], $args);
        } elseif (strpos($sql, 'DELETE FROM FixturePasswordRequests') === 0) {
            unset($this->requests[(string)$args[0]]);
        } elseif (strpos($sql, 'INSERT INTO VI_CURR_INFO ') !== 0) throw new LogicException('Unmodeled account write.');
        return true;
    }
    public function transaction(callable $operation) {
        $before = [$this->accounts, $this->pending, $this->requests]; ++$this->transactions; $GLOBALS['workflowEvents'][] = ['begin'];
        try {
            $result = $operation($this);
            if ($this->failCommit) throw new RuntimeException('SYNTHETIC_COMMIT_FAILURE');
            ++$this->commits; $GLOBALS['workflowEvents'][] = ['commit']; return $result;
        } catch (Throwable $error) {
            [$this->accounts, $this->pending, $this->requests] = $before;
            ++$this->rollbacks; $GLOBALS['workflowEvents'][] = ['rollback']; throw $error;
        }
    }
}
function workflowReset(bool $existing = true): Account {
    $GLOBALS['workflowConfig'] = ['username_min_len' => 4, 'username_max_len' => 10, 'password_min_len' => 4, 'password_max_len' => 32,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_SHA256_SALT' => 'fixture-salt', 'SQL_ENABLE_MD5' => false,
        'error_reporting' => false, 'server_files' => 'igcn', 'season_1_support' => false];
    $GLOBALS['workflowModules'] = ['register' => ['verify_email' => false, 'send_welcome_email' => false, 'automatic_login' => false, 'verification_timelimit' => 1],
        'usercp.mypassword' => ['change_password_request_timeout' => 1], 'usercp.myemail' => ['require_verification' => false],
        'forgotpassword' => ['recovery_request_timeout' => 1, 'legacy_recovery_code' => 0]];
    $GLOBALS['workflowDb'] = new WorkflowMemoryDb(); $GLOBALS['workflowEvents'] = []; $GLOBALS['workflowConnections'] = [];
    $GLOBALS['workflowMail'] = 'true'; $GLOBALS['workflowMailError'] = new Error('SYNTHETIC_MAIL_ENGINE_ERROR'); $GLOBALS['workflowLoginFails'] = false;
    $GLOBALS['workflowPresentation'] = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
    if ($existing) $GLOBALS['workflowDb']->accounts[] = ['Id' => 1, 'Username' => 'Player', 'Password' => 'Old!secret', 'DisplayName' => 'Player', 'Serial' => '1111111111111', 'Email' => 'player@example.test'];
    return new Account();
}
function workflowEvents(string $type): array { return array_values(array_filter($GLOBALS['workflowEvents'], static fn(array $event): bool => $event[0] === $type)); }
function workflowEffects(): array { return array_values(array_filter(array_column($GLOBALS['workflowEvents'], 0), static fn(string $type): bool => !in_array($type, ['read'], true))); }
function workflowPending(string $username = 'Verify', string $email = 'verify@example.test', ?int $date = null): array {
    return ['registration_account' => $username, 'registration_password' => 'Verify!secret', 'registration_email' => $email,
        'registration_date' => $date ?? time(), 'registration_ip' => '192.0.2.1', 'registration_key' => 'synthetic-key'];
}
function workflowRequest(?int $date = null): array { return ['user_id' => 1, 'new_password' => 'Next!secret', 'auth_code' => 123456, 'request_date' => $date ?? time()]; }
/** A pending recovery request: the delivered token, and no stored password. */
function workflowRecoveryRequest(string $token = 'R0123456789abcdef0123456789abcdef', ?int $date = null): array { return ['user_id' => 1, 'new_password' => '', 'auth_code' => $token, 'request_date' => $date ?? time()]; }
// Legacy empty EVS rows can emit notices; capture severity locally without exposing messages or paths.
$oldTimezone = date_default_timezone_get(); date_default_timezone_set('UTC');
set_error_handler(static function (int $severity): bool { $GLOBALS['workflowNotices'][] = $severity; return true; });
try {
    foreach ([['', 'Good!secret', 'Good!secret', 'new@example.test', 'error_4'], ['Ab', 'Good!secret', 'Good!secret', 'new@example.test', 'error_5'],
        ['Bad_User', 'Good!secret', 'Good!secret', 'new@example.test', 'error_6'], ['NewUser', 'x', 'x', 'new@example.test', 'error_7'],
        ['NewUser', 'Good!secret', 'Other!secret', 'new@example.test', 'error_8'], ['NewUser', 'Good!secret', 'Good!secret', 'bad-email', 'error_9']] as $case) {
        $account = workflowReset(false); workflowError(static function () use ($account, $case) { $account->registerAccount(...array_slice($case, 0, 4)); }, $case[4], 'Registration validation keeps its translated failure');
        workflowCheck($GLOBALS['workflowDb']->reads === [] && $GLOBALS['workflowDb']->writes === [] && workflowEvents('mail') === [], 'Invalid registration does not read/write/send mail');
    }
    $account = workflowReset(); workflowError(static fn() => $account->registerAccount('Player','Good!secret','Good!secret','new@example.test'), 'error_10', 'Existing username rejects registration');
    workflowCheck($GLOBALS['workflowDb']->transactions === 0 && $GLOBALS['workflowDb']->writes === [], 'Known duplicate performs no transaction/write');
    $account = workflowReset(); $GLOBALS['workflowDb']->hideInitialUser = true;
    workflowError(static fn() => $account->registerAccount('Player','Good!secret','Good!secret','new@example.test'), 'error_10', 'Race-time duplicate is rechecked under lock');
    workflowCheck($GLOBALS['workflowDb']->rollbacks === 1 && count($GLOBALS['workflowDb']->accounts) === 1, 'Locked duplicate preserves existing credentials and rolls back');
    foreach (['write', 'commit'] as $failure) {
        $account = workflowReset(false); $db = $GLOBALS['workflowDb'];
        if ($failure === 'write') $db->failWrite = 'INSERT INTO FixtureAccounts'; else $db->failCommit = true;
        workflowError(static fn() => $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test'), $failure === 'write' ? 'error_22' : 'SYNTHETIC_COMMIT_FAILURE', 'Registration failure preserves original error mapping');
        workflowCheck($db->accounts === [] && $db->rollbacks === 1 && workflowEvents('mail') === [] && workflowEvents('message') === [], 'Registration mutation failure rolls back before delivery/success');
    }
    $account = workflowReset(false); $workflowModules['register']['send_welcome_email'] = true; $workflowConfig['season_1_support'] = true;
    $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test'); $db = $GLOBALS['workflowDb'];
    workflowCheck($workflowConnections === ['Me_MuOnline'] && $db->commits === 1 && $db->accounts[0] === ['Id'=>1,'Username'=>'NewUser','Password'=>'Good!secret','DisplayName'=>'NewUser','Serial'=>'1111111111111','Email'=>'new@example.test'], 'Registration retains account connection, fields and default serial');
    workflowCheck($db->writes[0] === ['INSERT INTO FixtureAccounts (Username, Password, DisplayName, Serial, Email, Blocked, Control) VALUES (?, ?, ?, ?, ?, 0, 0)', ['NewUser','Good!secret','NewUser','1111111111111','new@example.test']], 'Registration SQL and bindings match the legacy contract');
    workflowCheck(strpos(end($db->reads)[0], 'WITH (UPDLOCK,HOLDLOCK)') !== false && end($db->reads)[1] === ['NewUser'], 'Registration lock query binds only the requested username');
    workflowCheck(workflowEffects() === ['begin','write','commit','write','mail','message','redirect'], 'Registration commits before season support/welcome/success/delayed redirect');
    workflowCheck(workflowEvents('mail')[0] === ['mail','WELCOME_EMAIL',['{USERNAME}'=>'NewUser'],['new@example.test']] && workflowEvents('redirect') === [['redirect',[2,'login/',5]]], 'Welcome recipient/template and five-second login redirect are preserved');
    $account = workflowReset(); $account->registerAccount('NewUser','Good!secret','Good!secret','player@example.test');
    workflowCheck(count($workflowDb->accounts) === 2, 'Immediate registration retains its existing shared-email allowance');
    foreach ([false,true] as $loginFailure) {
        $account = workflowReset(false); $workflowModules['register']['automatic_login'] = true; $workflowLoginFails = $loginFailure;
        $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test');
        workflowCheck(workflowEvents('login') === [['login',['NewUser','Good!secret']]], 'Automatic login receives the submitted credentials after commit');
        workflowCheck(workflowEvents('redirect') === ($loginFailure ? [['redirect',[1,'login/']]] : []), 'Automatic-login outcome retains immediate fallback redirect only on failure');
    }
    foreach ([false,true] as $debug) {
        workflowReset(false); $workflowConfig['error_reporting'] = $debug; $account = new Account(); $workflowMail = 'throw'; $workflowModules['register']['send_welcome_email'] = true;
        if ($debug) workflowError(static fn() => $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test'), 'SYNTHETIC_MAIL_FAILURE', 'Debug welcome failure propagates after account creation');
        else $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test');
        workflowCheck(count($workflowDb->accounts) === 1 && $workflowDb->commits === 1 && count(workflowEvents('message')) === ($debug ? 0 : 1), 'Welcome failure preserves committed account and mode-dependent success');
    }
    $account = workflowReset(false); $workflowModules['register']['verify_email'] = true; $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test');
    $pending = $workflowDb->pending['Verify']; $mail = workflowEvents('mail')[0];
    workflowCheck($workflowDb->accounts === [] && $workflowDb->transactions === 0 && $pending['registration_password'] === 'Verify!secret' && $pending['registration_ip'] === '192.0.2.1', 'EVS stores the identity-encoded pending payload without account creation');
    workflowCheck($mail[1] === 'WELCOME_EMAIL_VERIFICATION' && $mail[2]['{LINK}'] === 'https://fixture.invalid/verifyemail/?op=2&user=Verify&key='.$pending['registration_key'] && $mail[3] === ['verify@example.test'], 'EVS uses the existing verification route and pending key');
    workflowCheck(workflowEvents('message') === [['message',['success','success_18']]] && workflowEvents('redirect') === [], 'EVS reports verification sent without login/redirect');
    foreach (['username','email'] as $duplicate) {
        $account = workflowReset(false); $workflowModules['register']['verify_email'] = true;
        $workflowDb->pending['Pending'] = workflowPending($duplicate === 'username' ? 'Verify' : 'Pending', 'verify@example.test');
        workflowError(static fn() => $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test'), $duplicate === 'username' ? 'error_10' : 'error_11', 'Active pending '.$duplicate.' blocks EVS reuse');
        workflowCheck(workflowEvents('mail') === [] && count($workflowDb->pending) === 1, 'Active pending duplicate is retained without mail');
    }
    $account = workflowReset(false); $workflowModules['register']['verify_email'] = true; $workflowDb->pending['Verify'] = workflowPending('Verify','verify@example.test',time()-7200);
    $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test');
    workflowCheck($workflowDb->pending['Verify']['registration_date'] > time()-10 && strpos($workflowDb->writes[0][0], 'DELETE FROM FixtureRegistration') === 0, 'Expired pending registration is cleared before replacement');
    $account = workflowReset(false); $workflowModules['register']['verify_email'] = true; $workflowDb->failWrite = 'INSERT INTO FixtureRegistration';
    workflowError(static fn() => $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test'), 'error_23', 'Pending registration write failure retains error_23');
    workflowCheck(workflowDbIsEmpty() && workflowEvents('mail') === [], 'Failed pending insert sends no verification mail');
    foreach (['throw','false'] as $mailMode) {
        $account = workflowReset(false); $workflowModules['register']['verify_email'] = true; $workflowMail = $mailMode;
        $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test');
        workflowCheck(count($workflowDb->pending) === 1 && workflowEvents('message') === [['message',['success','success_18']]], 'Non-debug EVS mail outcome preserves pending row and success notice');
    }
    $account = workflowReset(false); $workflowDb->pending['Verify'] = workflowPending('Verify','verify@example.test',time()-7200);
    workflowError(static fn() => $account->verifyRegistrationProcess('Verify','wrong-key'), 'error_25', 'Registration verification requires matching account and key');
    $account->verifyRegistrationProcess('Verify','synthetic-key');
    workflowCheck(count($workflowDb->accounts) === 1 && $workflowDb->pending === [] && $workflowDb->commits === 1, 'Verification retains existing acceptance of old pending rows and creates once');
    workflowCheck(workflowEffects() === ['begin','write','commit','write','message','redirect'] && workflowEvents('redirect') === [['redirect',[2,'login/',5]]], 'Verified signup commits before pending deletion and delayed redirect');
    workflowError(static fn() => $account->verifyRegistrationProcess('Verify','synthetic-key'), 'error_25', 'Deleted verification token cannot create an additional account');
    $account = workflowReset(false); $workflowDb->pending['Verify'] = workflowPending(); $workflowDb->failWrite = 'DELETE FROM FixtureRegistration';
    $account->verifyRegistrationProcess('Verify','synthetic-key');
    workflowCheck(count($workflowDb->pending) === 1 && count($workflowDb->accounts) === 1, 'Legacy ignored pending-delete failure preserves the created account');
    workflowError(static fn() => $account->verifyRegistrationProcess('Verify','synthetic-key'), 'error_10', 'Repeated retained verification cannot overwrite existing credentials');

    foreach ([['Wrong!secret','Next!secret','Next!secret','error_13'], ['Old!secret','x','x','error_7'], ['Old!secret','Next!secret','Mismatch!secret','error_8']] as $case) {
        $account = workflowReset(); workflowError(static fn() => $account->changePasswordProcess(1,'Player',$case[0],$case[1],$case[2]), $case[3], 'Password-change validation retains its failure');
        workflowCheck($workflowDb->writes === [] && workflowEvents('mail') === [], 'Rejected password change has no mutation/delivery');
    }
    $account = workflowReset(); $workflowDb->online = true;
    workflowError(static fn() => $account->changePasswordProcess(1,'Player','Old!secret','Next!secret','Next!secret'), 'error_14', 'Online account cannot request direct password change');
    workflowCheck($workflowDb->writes === [], 'Online rejection happens before update');
    $account = workflowReset(); workflowError(static fn() => $account->changePasswordProcess(9,'Player','Old!secret','Next!secret','Next!secret'), 'error_23', 'Wrong account ID cannot change another matching username');
    $account = workflowReset(); $workflowMail = 'throw'; $account->changePasswordProcess(1,'player','Old!secret','Next!secret','Next!secret');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Next!secret' && $workflowDb->writes[0] === ['UPDATE FixtureAccounts SET Password = ? WHERE Id = ? AND Username = ?', ['Next!secret',1,'Player']], 'Password update binds ID and canonical account spelling');
    workflowCheck(workflowEvents('mail')[0][1] === 'CHANGE_PASSWORD' && workflowEvents('message') === [['message',['success','success_2']]], 'Direct password notification failure is swallowed after mutation');
    $account = workflowReset(); $workflowDb->failWrite = 'UPDATE FixtureAccounts SET Password';
    workflowError(static fn() => $account->changePasswordProcess(1,'Player','Old!secret','Next!secret','Next!secret'), 'error_23', 'Direct password update failure retains error_23');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && workflowEvents('mail') === [], 'Failed direct update sends no notification');
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRequest();
    workflowError(static fn() => $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1'), 'error_19', 'Active verification request blocks another request');
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRequest(time()-7200);
    $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1'); $request = $workflowDb->requests['1']; $mail = workflowEvents('mail')[0];
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && $request['new_password'] === 'Next!secret' && $request['auth_code'] >= 111111 && $request['auth_code'] <= 999999, 'Verified change records a bounded authorization code without early password mutation');
    workflowCheck(workflowEffects() === ['write','write','mail','message'] && $mail[1] === 'CHANGE_PASSWORD_EMAIL_VERIFICATION' && $mail[2]['{LINK}'] === 'https://fixture.invalid/verifyemail/?op=1&uid=1&ac='.$request['auth_code'] && $mail[2]['{EXPIRATION_TIME}'] === 1, 'Expired request is deleted before new request/mail, preserving URL and timeout');
    foreach ([false,true] as $debug) {
        workflowReset(); $workflowConfig['error_reporting'] = $debug; $account = new Account(); $workflowMail = 'throw';
        workflowError(static fn() => $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1'), $debug ? 'SYNTHETIC_MAIL_FAILURE' : 'error_20', 'Password-request mail failure preserves mode-dependent mapping');
        workflowCheck(count($workflowDb->requests) === 1 && $workflowDb->accounts[0]['Password'] === 'Old!secret' && workflowEvents('message') === [], 'Failed request delivery retains the request and old password');
    }
    $account = workflowReset(); $workflowDb->failWrite = 'INSERT INTO FixturePasswordRequests';
    workflowError(static fn() => $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1'), 'error_21', 'Password-request insert failure preserves error_21');
    foreach (['expired','wrong-code','online','write'] as $failure) {
        $account = workflowReset(); $workflowDb->requests['1'] = workflowRequest($failure === 'expired' ? time()-7200 : time());
        if ($failure === 'online') $workflowDb->online = true;
        if ($failure === 'write') $workflowDb->failWrite = 'UPDATE FixtureAccounts SET Password';
        workflowError(static fn() => $account->changePasswordVerificationProcess(1,$failure === 'wrong-code' ? 999999 : 123456), ['expired'=>'error_26','wrong-code'=>'error_27','online'=>'error_14','write'=>'error_29'][$failure], 'Verification rejects '.$failure.' before completing change');
        workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1 && workflowEvents('mail') === [], 'Failed verification keeps original credentials and request');
    }
    foreach ([false,true] as $debug) {
        workflowReset(); $workflowConfig['error_reporting'] = $debug; $account = new Account(); $workflowDb->requests['1'] = workflowRequest(); $workflowMail = 'throw';
        if ($debug) workflowError(static fn() => $account->changePasswordVerificationProcess(1,123456), 'SYNTHETIC_MAIL_FAILURE', 'Debug verification notification fails before request cleanup');
        else $account->changePasswordVerificationProcess(1,123456);
        workflowCheck($workflowDb->accounts[0]['Password'] === 'Next!secret' && count($workflowDb->requests) === ($debug ? 1 : 0) && count(workflowEvents('message')) === ($debug ? 0 : 1), 'Verified password mail failure preserves mutation/cleanup/success ordering');
    }
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRequest(); $workflowDb->failWrite = 'DELETE FROM FixturePasswordRequests'; $account->changePasswordVerificationProcess(1,123456);
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Next!secret' && count($workflowDb->requests) === 1 && workflowEvents('message') === [['message',['success','success_5']]], 'Legacy ignored request-delete failure retains verified success');

    // Recovery is a single-use one-time link: the member chooses the new
    // password and no password is ever sent to an address.
    foreach ([['bad-email','192.0.2.1'],['player@example.test','not-an-ip']] as $case) {
        $account = workflowReset(); workflowError(static fn() => $account->passwordRecoveryProcess($case[0],$case[1]), 'error_30', 'Recovery request retains generic invalid identity/IP failure');
        workflowCheck($workflowDb->writes === [] && workflowEvents('mail') === [], 'Rejected recovery request sends no mail or mutation');
    }
    // An unknown address has the same public outcome as a known one, so the
    // form cannot be used to discover which addresses are registered.
    $account = workflowReset(); $account->passwordRecoveryProcess('missing@example.test','192.0.2.1');
    workflowCheck($workflowDb->writes === [] && workflowEvents('mail') === [] && workflowEvents('message') === [['message',['success','success_6']]], 'Unknown recovery address keeps the same public outcome and sends nothing');
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
    $mail = workflowEvents('mail')[0]; $pending = $workflowDb->requests['1'] ?? null;
    $token = is_array($pending) ? (string)$pending['auth_code'] : '';
    $dailyKey = md5('1Player'.date('m-d-Y'));
    workflowCheck($mail[1] === 'PASSWORD_RECOVERY_REQUEST' && $mail[3] === ['player@example.test'], 'Recovery request is delivered to the account address');
    workflowCheck(is_array($pending) && $pending['new_password'] === '' && $token !== '' && $token !== $dailyKey, 'Recovery request stores a pending single-use token and no password');
    workflowCheck($mail[2]['{LINK}'] === 'https://fixture.invalid/forgotpassword/?ui=1&key='.$token, 'Recovery link carries the account id and the delivered token');
    workflowCheck(strpos($mail[2]['{LINK}'],'player@example.test') === false && strpos($mail[2]['{LINK}'],$dailyKey) === false, 'Recovery link never carries the address or the derived daily key');
    workflowCheck(workflowEvents('message') === [['message',['success','success_6']]], 'Recovery request keeps success_6');
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1'); $firstToken = (string)$workflowDb->requests['1']['auth_code'];
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1'); $secondToken = (string)$workflowDb->requests['1']['auth_code'];
    workflowCheck($firstToken !== '' && $secondToken !== '' && $firstToken !== $secondToken, 'Every recovery request draws a new token');
    $account = workflowReset(); $workflowMail = 'throw'; workflowError(static fn() => $account->passwordRecoveryProcess('player@example.test','192.0.2.1'), 'error_23', 'Recovery request mail failure retains generic mapping');
    workflowCheck(count($workflowDb->requests) === 0, 'A recovery request that was never delivered leaves no pending token');
    foreach ([['bad-id','player@example.test','wrong-key'], [1,'player@example.test','wrong-key']] as $case) {
        $account = workflowReset(); $workflowDb->requests['1'] = workflowRecoveryRequest();
        workflowError(static fn() => $account->passwordRecoveryVerificationProcess(...$case), 'error_31', 'Recovery completion rejects an invalid ID or key');
        workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1, 'Rejected recovery completion has no mutation and keeps the pending request');
    }
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRecoveryRequest('Rnotthetoken');
    workflowError(static fn() => $account->passwordRecoveryVerificationProcess(1,'','Ranotherkey'), 'error_31', 'Recovery completion rejects a token that does not match');
    workflowCheck(count($workflowDb->requests) === 1, 'A wrong token never cancels the pending recovery');
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
    $token = (string)$workflowDb->requests['1']['auth_code'];
    $recovery = $account->passwordRecoveryVerificationProcess(1,'',$token);
    workflowCheck(is_array($recovery) && $recovery['user_id'] == 1 && $recovery['username'] === 'Player' && $recovery['legacy'] === false, 'A delivered token opens the recovery for its own account');
    $account->passwordRecoveryCompleteProcess(1,'',$token,'Member!secret','Member!secret');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Member!secret' && count($workflowDb->requests) === 0, 'Recovery completion writes the member chosen password and consumes the request');
    workflowCheck(count(workflowEvents('mail')) === 1 && workflowEvents('mail')[0][1] === 'PASSWORD_RECOVERY_REQUEST', 'Recovery never sends a second mail and never emails a password');
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
    $token = (string)$workflowDb->requests['1']['auth_code'];
    $account->passwordRecoveryCompleteProcess(1,'',$token,'Member!secret','Member!secret');
    workflowError(static fn() => $account->passwordRecoveryCompleteProcess(1,'',$token,'Other!secret','Other!secret'), 'error_31', 'A consumed recovery link cannot be replayed');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Member!secret', 'A replayed recovery link never changes the password again');
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRecoveryRequest('Rexpiredtoken', time()-7200);
    workflowError(static fn() => $account->passwordRecoveryVerificationProcess(1,'','Rexpiredtoken'), 'error_31', 'An expired recovery request is refused');
    workflowCheck(count($workflowDb->requests) === 0, 'An expired recovery request is removed so its token cannot be replayed');
    $account = workflowReset(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
    $token = (string)$workflowDb->requests['1']['auth_code'];
    workflowError(static fn() => $account->passwordRecoveryCompleteProcess(1,'',$token,'ab','ab'), 'error_7', 'Recovery enforces the reviewed password length');
    workflowError(static fn() => $account->passwordRecoveryCompleteProcess(1,'',$token,'Member!secret','Member!other'), 'error_8', 'Recovery requires the confirmation to match');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1, 'A rejected new password leaves the account and the pending request untouched');
    $account = workflowReset(); $workflowDb->requests['1'] = workflowRequest();
    workflowError(static fn() => $account->passwordRecoveryCompleteProcess(1,'','123456','Member!secret','Member!secret'), 'error_31', 'A password change request is never completed through the recovery path');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1, 'A password change request survives the recovery path untouched');
    // The derived daily code is reproducible from public data, so it is refused
    // unless the operator explicitly enables the compatibility mode.
    $account = workflowReset(); workflowError(static fn() => $account->passwordRecoveryVerificationProcess(1,'player@example.test',$dailyKey), 'error_31', 'The derived daily code is refused by default');
    $account = workflowReset(); $workflowModules['forgotpassword']['legacy_recovery_code'] = 1;
    $legacy = $account->passwordRecoveryVerificationProcess(1,'player@example.test',$dailyKey);
    workflowCheck(is_array($legacy) && $legacy['legacy'] === true, 'The derived daily code is accepted only in the compatibility mode');
    $account->passwordRecoveryCompleteProcess(1,'player@example.test',$dailyKey,'Member!secret','Member!secret');
    workflowCheck($workflowDb->accounts[0]['Password'] === 'Member!secret' && count($workflowDb->requests) === 0, 'The compatibility mode still lets the member choose the password');
    $account = workflowReset(); $workflowModules['forgotpassword']['legacy_recovery_code'] = 1;
    workflowError(static fn() => $account->passwordRecoveryVerificationProcess(1,'missing@example.test',$dailyKey), 'error_31', 'The compatibility mode still requires the address of the account');

    foreach ([[1,'bad-email','192.0.2.1'],[1,'next@example.test','bad-ip'],[999,'next@example.test','192.0.2.1']] as $case) {
        $account = workflowReset(); workflowError(static fn() => $account->changeEmailAddress(...$case), 'error_21', 'Email change validates new address/IP/account');
        workflowCheck($workflowDb->writes === [] && workflowEvents('mail') === [], 'Rejected email change has no side effects');
    }
    $account = workflowReset(); workflowError(static fn() => $account->changeEmailAddress(1,'player@example.test','192.0.2.1'), 'error_11', 'Existing email is not reusable through the email-change path');
    $account = workflowReset(); $account->changeEmailAddress(1,'next@example.test','192.0.2.1');
    workflowCheck($workflowDb->writes === [['UPDATE FixtureAccounts SET Email = ? WHERE Id = ?', ['next@example.test',1]]] && $workflowDb->accounts[0]['Email'] === 'next@example.test' && workflowEvents('message') === [] && workflowEvents('mail') === [], 'Unverified email change binds ID/new email and leaves messages to controller');
    $account = workflowReset(); $workflowModules['usercp.myemail']['require_verification'] = true; $account->changeEmailAddress(1,'next@example.test','192.0.2.1'); $mail = workflowEvents('mail')[0];
    $emailKey = md5(md5('Player').md5('player@example.test').md5((string)strtotime(date('m/d/Y 23:59'))).md5('next@example.test'));
    workflowCheck($workflowDb->writes === [] && $mail[1] === 'CHANGE_EMAIL_VERIFICATION' && $mail[3] === ['player@example.test'] && $mail[2]['{NEW_EMAIL}'] === 'next@example.test', 'Verified email request is delivered to old address before mutation');
    workflowCheck($mail[2]['{LINK}'] === 'https://fixture.invalid/verifyemail/?op=3&uid=1&email=next@example.test&key='.$emailKey, 'Email verification preserves daily digest and current query route');
    workflowError(static fn() => $account->changeEmailVerificationProcess(1,'next@example.test','wrong-key'), 'error_21', 'Incorrect email key cannot mutate');
    $yesterdayKey = md5(md5('Player').md5('player@example.test').md5((string)strtotime(date('m/d/Y 23:59',time()-86400))).md5('next@example.test'));
    workflowError(static fn() => $account->changeEmailVerificationProcess(1,'next@example.test',$yesterdayKey), 'error_21', 'Email verification keeps current-day key lifetime');
    $account->changeEmailVerificationProcess(1,'next@example.test',$emailKey);
    workflowCheck($workflowDb->accounts[0]['Email'] === 'next@example.test' && count($workflowDb->writes) === 1, 'Matching email verification updates exactly the intended account');
    foreach ([false,true] as $debug) {
        workflowReset(); $workflowConfig['error_reporting'] = $debug; $account = new Account(); $workflowModules['usercp.myemail']['require_verification'] = true; $workflowMail = 'throw';
        workflowError(static fn() => $account->changeEmailAddress(1,'next@example.test','192.0.2.1'), $debug ? 'SYNTHETIC_MAIL_FAILURE' : 'error_21', 'Email-request mail failure retains mode-dependent error');
        workflowCheck($workflowDb->accounts[0]['Email'] === 'player@example.test' && $workflowDb->writes === [], 'Email-request delivery failure never changes stored address');
    }
    workflowReset(); $account = new WorkflowHookAccount();
    $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1');
    workflowCheck(workflowEvents('hook') === [['hook','password-link',[1,$workflowDb->requests['1']['auth_code']]]], 'Password request uses the inherited Account URL override with original arguments');
    workflowCheck(workflowEvents('mail')[0][2]['{LINK}'] === 'https://fixture.invalid/override/password-link', 'Overridden password URL reaches the original mail variable');
    // The delivered token is drawn independently of the account, so the
    // request no longer calls the inherited key hook. The compatibility mode
    // still does, and it still owns the key it accepts.
    workflowReset(); $account = new WorkflowHookAccount(); $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
    workflowCheck(workflowEvents('hook') === [], 'Recovery request draws its own token and never the inherited key hook');
    workflowCheck(workflowEvents('mail')[0][2]['{LINK}'] === 'https://fixture.invalid/forgotpassword/?ui=1&key='.$workflowDb->requests['1']['auth_code'], 'Recovery request link carries the delivered token on the existing route');
    workflowReset(); $account = new WorkflowHookAccount(); $workflowModules['forgotpassword']['legacy_recovery_code'] = 1; $account->passwordRecoveryVerificationProcess(1,'player@example.test','SYNTHETIC_OVERRIDE_RECOVERY_KEY');
    workflowCheck(workflowEvents('hook') === [['hook','recovery-code',[1,'Player']]] && $workflowDb->accounts[0]['Password'] === 'Old!secret', 'Compatibility verification reuses the inherited key hook and changes no password yet');
    workflowReset(); $account = new WorkflowHookAccount(); $workflowModules['forgotpassword']['legacy_recovery_code'] = 1;
    workflowError(static fn() => $account->passwordRecoveryVerificationProcess(1,'player@example.test',md5('1Player'.date('m-d-Y'))), 'error_31', 'Overridden recovery key cannot be bypassed by the default algorithm');
    // Old catches handle Exceptions only. Engine Errors must retain identity and already completed writes.
    foreach (['welcome','evs','verified-registration','direct-password','password-request','password-verification','recovery-request','email-request'] as $scenario) {
        $account = workflowReset(!in_array($scenario,['welcome','evs','verified-registration'],true));
        $workflowMail = 'error'; $expectedError = $workflowMailError;
        if ($scenario === 'welcome' || $scenario === 'verified-registration') $workflowModules['register']['send_welcome_email'] = true;
        if ($scenario === 'evs') $workflowModules['register']['verify_email'] = true;
        if ($scenario === 'verified-registration') $workflowDb->pending['Verify'] = workflowPending();
        if ($scenario === 'password-verification') $workflowDb->requests['1'] = workflowRequest();
        if ($scenario === 'email-request') $workflowModules['usercp.myemail']['require_verification'] = true;
        try {
            switch ($scenario) {
                case 'welcome': $account->registerAccount('NewUser','Good!secret','Good!secret','new@example.test'); break;
                case 'evs': $account->registerAccount('Verify','Verify!secret','Verify!secret','verify@example.test'); break;
                case 'verified-registration': $account->verifyRegistrationProcess('Verify','synthetic-key'); break;
                case 'direct-password': $account->changePasswordProcess(1,'Player','Old!secret','Next!secret','Next!secret'); break;
                case 'password-request': $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1'); break;
                case 'password-verification': $account->changePasswordVerificationProcess(1,123456); break;
                case 'recovery-request': $account->passwordRecoveryProcess('player@example.test','192.0.2.1'); break;
                case 'email-request': $account->changeEmailAddress(1,'next@example.test','192.0.2.1'); break;
            }
            workflowCheck(false, 'Engine Error must propagate: '.$scenario);
        } catch (Error $error) { workflowCheck($error === $expectedError, 'Mail engine Error retains its identity: '.$scenario); }
        workflowCheck(count(workflowEvents('mail')) === 1 && workflowEvents('message') === [] && workflowEvents('redirect') === [], 'Engine Error interrupts before success/redirect: '.$scenario);
        switch ($scenario) {
            case 'welcome': workflowCheck(count($workflowDb->accounts) === 1 && $workflowDb->commits === 1, 'Welcome engine Error retains committed signup'); break;
            case 'evs': workflowCheck($workflowDb->accounts === [] && count($workflowDb->pending) === 1, 'EVS engine Error retains only pending request'); break;
            case 'verified-registration': workflowCheck(count($workflowDb->accounts) === 1 && $workflowDb->pending === [] && $workflowDb->commits === 1, 'Verified signup engine Error occurs after creation/pending deletion'); break;
            case 'direct-password': workflowCheck($workflowDb->accounts[0]['Password'] === 'Next!secret', 'Direct notification engine Error retains changed password'); break;
            case 'password-request': workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1, 'Request engine Error retains old password/pending authorization'); break;
            case 'password-verification': workflowCheck($workflowDb->accounts[0]['Password'] === 'Next!secret' && count($workflowDb->requests) === 1, 'Verification engine Error precedes request cleanup'); break;
            case 'recovery-request': workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1, 'Recovery request engine Error retains the undelivered pending token'); break;
            case 'email-request': workflowCheck($workflowDb->accounts[0]['Email'] === 'player@example.test' && $workflowDb->writes === [], 'Email-request engine Error does not mutate address'); break;
        }
    }
    // These three legacy mail catches included success translation/rendering after delivery.
    foreach (['password-request','recovery-request','recovery-complete'] as $scenario) {
        foreach (['translation','message'] as $helper) foreach (['exception','error'] as $kind) foreach ([false,true] as $debug) {
            workflowReset(); $workflowConfig['error_reporting'] = $debug; $account = new Account();
            $original = $kind === 'exception' ? new Exception('SYNTHETIC_PRESENTATION_FAILURE') : new Error('SYNTHETIC_PRESENTATION_ENGINE_ERROR');
            $workflowPresentation = ['helper'=>$helper,'error'=>$original];
            if ($scenario === 'recovery-complete') $workflowDb->requests['1'] = workflowRecoveryRequest();
            try {
                if ($scenario === 'password-request') $account->changePasswordProcess_verifyEmail(1,'Player','Old!secret','Next!secret','Next!secret','192.0.2.1');
                elseif ($scenario === 'recovery-request') $account->passwordRecoveryProcess('player@example.test','192.0.2.1');
                else $account->passwordRecoveryCompleteProcess(1,'','R0123456789abcdef0123456789abcdef','Member!secret','Member!secret');
                workflowCheck(false, 'Success presentation failure must propagate');
            } catch (Throwable $error) {
                if ($kind === 'error') workflowCheck($error === $original, 'Success '.$helper.' engine Error retains identity: '.$scenario);
                else {
                    $expected = $debug ? 'SYNTHETIC_PRESENTATION_FAILURE' : ($scenario === 'password-request' ? 'error_20' : 'error_23');
                    workflowCheck(get_class($error) === Exception::class && $error !== $original && $error->getMessage() === $expected,
                        'Success '.$helper.' Exception retains legacy mode-dependent replacement: '.$scenario);
                }
            }
            $expectedEffects = $scenario === 'password-request' ? ['write','mail'] : ($scenario === 'recovery-request' ? ['write','write','mail'] : ['write','write']);
            if ($helper === 'message') $expectedEffects[] = 'message';
            $expectedEffects[] = 'presentation-failure';
            workflowCheck(workflowEffects() === $expectedEffects && count(workflowEvents('mail')) === ($scenario === 'recovery-complete' ? 0 : 1)
                && count(workflowEvents('presentation-failure')) === 1 && workflowEvents('redirect') === [],
                'Presentation failure performs no additional mutation/delivery/cleanup/redirect: '.$scenario);
            if ($scenario === 'password-request') workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1,
                'Failed request success presentation retains persisted authorization and old password');
            elseif ($scenario === 'recovery-request') workflowCheck($workflowDb->accounts[0]['Password'] === 'Old!secret' && count($workflowDb->requests) === 1,
                'Failed recovery-request success presentation retains original credentials and the undelivered token');
            else workflowCheck($workflowDb->accounts[0]['Password'] === 'Member!secret' && count($workflowDb->requests) === 0,
                'Failed recovery-complete success presentation retains the chosen password and the consumed request');
        }
    }
    echo "PASS: $checks account workflow mutation/delivery/order contracts. Memory-only DB/mail/login; no installed bootstrap or data.\n";
} finally { restore_error_handler(); date_default_timezone_set($oldTimezone); }
function workflowDbIsEmpty(): bool { return $GLOBALS['workflowDb']->accounts === [] && $GLOBALS['workflowDb']->pending === [] && $GLOBALS['workflowDb']->requests === []; }
