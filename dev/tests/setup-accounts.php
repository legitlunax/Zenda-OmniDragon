<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/install/lib/SetupAccounts.php';

$checks = 0;
function setupAccountCheck(bool $value, string $label): void
{ global $checks; if (!$value) throw new RuntimeException('FAIL: '.$label); $checks++; }
function setupAccountReject(callable $work, string $label, string $class = DomainException::class): void
{
    try { $work(); } catch (Throwable $error) { setupAccountCheck($error instanceof $class, $label); return; }
    throw new RuntimeException('Expected rejection: '.$label);
}

/** Synthetic MSSQL-shaped state; no PDO, installed config, bootstrap, accounts or SMTP. */
final class SetupAccountMemoryDb
{
    public object $state;
    public array $queries = [];
    public array $writes = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    public bool $failWrite = false;
    public bool $ignoreWrite = false;
    public bool $failCommit = false;
    public bool $failRead = false;
    public ?array $metadata = null;
    public bool $inside = false;
    public ?self $owner = null;
    public string $mode;
    public string $salt = 'fixture-salt';
    public function __construct(string $mode = 'none', ?object $state = null)
    {
        $this->mode = $mode;
        $this->state = $state ?? (object)['accounts'=>[['setup_id'=>7, 'setup_username'=>'OwnerOne', 'setup_blocked'=>0]], 'online'=>[['setup_online'=>0]], 'secret'=>'', 'secrets'=>[], 'column'=>['DATA_TYPE'=>in_array($mode, ['wzmd5','sha256'], true) ? 'binary' : 'varchar', 'CHARACTER_MAXIMUM_LENGTH'=>$mode === 'wzmd5' ? 16 : ($mode === 'sha256' ? 32 : ($mode === 'phpmd5' ? 32 : 10))], 'has_wzmd5'=>1];
        if ($state === null) {
            $this->state->secret = $this->encoded('OldSecret', 'OwnerOne');
            $this->state->secrets['OwnerOne'] = $this->state->secret;
        }
    }
    private function encoded(string $password, string $username): string
    {
        if ($this->mode === 'wzmd5') return 'wz:'.md5($password.$username);
        if ($this->mode === 'sha256') return '0x'.hash('sha256', $password.$username.$this->salt);
        return $this->mode === 'phpmd5' ? md5($password) : $password;
    }
    private function paramsSecret(array $params): string
    {
        if ($this->mode === 'wzmd5') return $this->encoded((string)$params[0], (string)$params[1]);
        if ($this->mode === 'sha256') return '0x'.(string)($params[0] ?? '').(string)($params[1] ?? '');
        return (string)$params[0];
    }
    public function fetchOneTypedOrFail(string $sql, array $params): ?array
    {
        $this->queries[] = [$sql, $params];
        if ($this->failRead) throw new RuntimeException('Synthetic read failure.');
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false) return $this->state->column;
        if (strpos($sql, 'OBJECT_ID') !== false) return ['has_wzmd5'=>$this->state->has_wzmd5];
        throw new LogicException('Unexpected metadata query.');
    }
    public function fetchAllTypedOrFail(string $sql, array $params): array
    {
        $this->queries[] = [$sql, $params];
        if ($this->failRead) throw new RuntimeException('Synthetic read failure.');
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false) {
            if ($this->metadata !== null) return $this->metadata;
            $rows = [];
            foreach (['MEMB_INFO'=>['memb_guid','memb___id','memb__pwd','bloc_code'], 'MEMB_STAT'=>['memb___id','ConnectStat']] as $table=>$names) foreach ($names as $name) {
                $metadata = $name === 'memb__pwd' ? $this->state->column : ['DATA_TYPE'=>in_array($name, ['memb_guid','bloc_code','ConnectStat'], true) ? 'int' : 'varchar', 'CHARACTER_MAXIMUM_LENGTH'=>10];
                $rows[] = ['TABLE_NAME'=>$table, 'COLUMN_NAME'=>$name] + $metadata;
            }
            return $rows;
        }
        if (strpos($sql, 'AS setup_online') !== false) return $this->state->online;
        if (strpos($sql, 'AS setup_username') !== false) {
            return array_values(array_filter($this->state->accounts, static function(array $row) use ($params): bool { return strcasecmp((string)$row['setup_username'], (string)$params[0]) === 0; }));
        }
        if (strpos($sql, 'AS setup_id') !== false) {
            $matches = [];
            foreach ($this->state->accounts as $row) {
                $expected = $this->state->secrets[$row['setup_username']] ?? $this->state->secret;
                if ((string)$row['setup_id'] === (string)$params[0] && $row['setup_username'] === $params[1] && $this->paramsSecret(array_slice($params, 2)) === $expected) $matches[] = ['setup_id'=>$row['setup_id']];
            }
            return $matches;
        }
        throw new LogicException('Unexpected account query.');
    }
    public function executeTypedOrFail(string $sql, array $params): int
    {
        if (!$this->inside) throw new LogicException('A password write requires its owning transaction.');
        $this->writes[] = [$sql, $params];
        if ($this->failWrite) throw new RuntimeException('Synthetic write failure.');
        if (strpos($sql, 'INSERT INTO') === 0) {
            $insertedUsername = (string)$params[0];
            $insertedSecret = $this->paramsSecret(array_slice($params, 1));
            if (!$this->ignoreWrite) {
                $this->state->secrets[$insertedUsername] = $insertedSecret;
            }
            $newId = count($this->state->accounts) + 10;
            $this->state->accounts[] = ['setup_id'=>$newId, 'setup_username'=>$insertedUsername, 'setup_blocked'=>0];
            return -1;
        }
        if (!$this->ignoreWrite) {
            $this->state->secret = $this->paramsSecret($params);
            $this->state->secrets['OwnerOne'] = $this->state->secret;
        }
        return -1; // ODBC/trigger row-count shape is intentionally not trusted.
    }
    public function transaction(callable $work): array
    {
        $before = clone $this->state;
        $this->owner = new self($this->mode, $this->state);
        $this->owner->inside = true;
        $this->owner->failWrite = $this->failWrite;
        $this->owner->ignoreWrite = $this->ignoreWrite;
        try {
            $result = $work($this->owner);
            if ($this->failCommit) throw new RuntimeException('Synthetic commit failure.');
            $this->commits++;
            return $result;
        } catch (Throwable $error) {
            foreach (get_object_vars($before) as $key=>$value) $this->state->$key = $value;
            $this->rollbacks++;
            throw $error;
        } finally { $this->owner->inside = false; }
    }
}

$map = ['_TBL_MI_'=>'MEMB_INFO', '_CLMN_MEMBID_'=>'memb_guid', '_CLMN_USERNM_'=>'memb___id', '_CLMN_PASSWD_'=>'memb__pwd', '_CLMN_BLOCCODE_'=>'bloc_code', '_TBL_MS_'=>'MEMB_STAT', '_CLMN_MS_MEMBID_'=>'memb___id', '_CLMN_CONNSTAT_'=>'ConnectStat'];
$settings = ['username_min_len'=>4, 'username_max_len'=>10, 'password_min_len'=>4, 'password_max_len'=>10, 'SQL_SHA256_SALT'=>'fixture-salt'];
foreach (['none','wzmd5','phpmd5','sha256'] as $mode) {
    $db = new SetupAccountMemoryDb($mode);
    $helper = new SetupAccounts($db, $map, $settings + ['SQL_PASSWORD_ENCRYPTION'=>$mode]);
    $helper->assertStorage();
    setupAccountCheck(!$db->writes && !$db->commits, 'Connection-step validation inspects mapped schema without writes: '.$mode);
    $queryCount = count($db->queries);
    $helper->validatePassword('NewSecret', 'NewSecret');
    setupAccountCheck(count($db->queries) === $queryCount && !$db->writes && !$db->commits, 'Final-step password validation is pure and opens no connection or transaction: '.$mode);
    $found = $helper->find('ownerone');
    setupAccountCheck($found === ['id'=>7,'username'=>'OwnerOne','blocked'=>false,'online'=>false], 'Canonical verified account may receive a config-only owner grant: '.$mode);
    setupAccountCheck(!$db->writes && !$db->commits, 'Identity recovery performs reads only: '.$mode);
    setupAccountCheck($helper->verify('ownerone','OldSecret') === $found, 'Credential verification uses canonical stored spelling: '.$mode);
    setupAccountReject(static function() use ($helper): void { $helper->verify('ownerone','BadSecret'); }, 'Incorrect credentials fail: '.$mode);
    setupAccountCheck($helper->resetPassword('ownerone','NewSecret','NewSecret') === $found && $db->commits === 1, 'Explicit reset commits and verifies even when native rowCount is -1: '.$mode);
    setupAccountCheck($db->owner !== $db && count($db->owner->writes) === 1 && !$db->writes, 'Every reset mutation uses the callback transaction owner: '.$mode);
    $write = $db->owner->writes[0];
    setupAccountCheck(strpos($write[0], 'NewSecret') === false && array_slice($write[1], -2) === [7,'OwnerOne'], 'Reset binds credentials and exact account identity: '.$mode);
    setupAccountCheck(strpos($db->owner->queries[0][0], 'UPDLOCK,HOLDLOCK') !== false && strpos($db->owner->queries[1][0], 'UPDLOCK,HOLDLOCK') !== false, 'Account and online state are locked in owning transaction: '.$mode);
    $before = $db->state->secret; $db->state->online = [['setup_online'=>1]];
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NextSecret','NextSecret'); }, 'Online account reset is refused: '.$mode);
    setupAccountCheck($db->state->secret === $before && !$db->owner->writes && $db->rollbacks === 1, 'Online refusal rolls back without writing: '.$mode);
    $db->state->online = [['setup_online'=>0]]; $db->state->accounts[] = $db->state->accounts[0];
    setupAccountReject(static function() use ($helper): void { $helper->find('ownerone'); }, 'Ambiguous account names cannot become administrators: '.$mode);
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NextSecret','NextSecret'); }, 'Ambiguous account reset is refused before mutation: '.$mode);
    array_pop($db->state->accounts); $db->ignoreWrite = true;
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NextSecret','NextSecret'); }, 'No-op password update is detected by verification: '.$mode);
    setupAccountCheck($db->state->secret === $before, 'Failed post-write verification restores previous secret: '.$mode);
    $db->ignoreWrite = false; $db->failWrite = true;
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NextSecret','NextSecret'); }, 'Write failure rolls back: '.$mode, RuntimeException::class);
    $db->failWrite = false; $db->failCommit = true;
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NextSecret','NextSecret'); }, 'Commit failure rolls back: '.$mode, RuntimeException::class);
    setupAccountCheck($db->state->secret === $before, 'Write/commit failures leave no changed password: '.$mode);
    $count = $db->commits + $db->rollbacks;
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NewSecret','Mismatch'); }, 'Confirmation mismatch fails before a transaction: '.$mode);
    setupAccountCheck($count === $db->commits + $db->rollbacks, 'Confirmation refusal opens no transaction: '.$mode);
    $db->state->column = ['DATA_TYPE'=>'int','CHARACTER_MAXIMUM_LENGTH'=>null];
    setupAccountReject(static function() use ($helper): void { $helper->resetPassword('ownerone','NewSecret','NewSecret'); }, 'Incompatible password schema is refused: '.$mode);

    $createDb = new SetupAccountMemoryDb($mode);
    $createHelper = new SetupAccounts($createDb, $map, $settings + ['SQL_PASSWORD_ENCRYPTION'=>$mode]);
    setupAccountCheck($createHelper->exists('ownerone') && !$createHelper->exists('missing'), 'Account existence checks recognize existing and absent accounts: '.$mode);
    $created = $createHelper->create('NewOwner', 'CreatePass', 'CreatePass', 'admin@example.test');
    setupAccountCheck($created === ['id'=>11, 'username'=>'NewOwner', 'blocked'=>false, 'online'=>false] && $createDb->commits === 1, 'New administrator account can be created during setup: '.$mode);
    setupAccountCheck($createHelper->exists('newowner') && $createHelper->verify('newowner', 'CreatePass') === $created, 'Newly created account can be verified with its password: '.$mode);
    setupAccountReject(static function() use ($createHelper): void { $createHelper->create('ownerone', 'CreatePass', 'CreatePass'); }, 'Creating duplicate account is rejected: '.$mode);
    setupAccountReject(static function() use ($createHelper): void { $createHelper->create('otheruser', 'CreatePass', 'MismatchPass'); }, 'Create confirmation mismatch fails: '.$mode);
    setupAccountReject(static function() use ($createHelper): void { $createHelper->create('otheruser', 'CreatePass', 'CreatePass', 'invalid-email'); }, 'Create invalid email fails: '.$mode);
    $createDb->failWrite = true;
    setupAccountReject(static function() use ($createHelper): void { $createHelper->create('failuser', 'CreatePass', 'CreatePass'); }, 'Create write failure rolls back: '.$mode, RuntimeException::class);
    $createDb->failWrite = false;
    setupAccountCheck(!$createHelper->exists('failuser'), 'Failed create leaves no account: '.$mode);
}
$db = new SetupAccountMemoryDb('wzmd5'); $db->state->has_wzmd5 = 0;
$helper = new SetupAccounts($db, $map, $settings + ['SQL_ENABLE_MD5'=>true]);
setupAccountReject(static function() use ($helper): void { $helper->assertPasswordStorage(); }, 'Legacy MD5 settings still require the scalar dbo.fn_md5 function.');
setupAccountCheck(!$db->writes && !$db->commits, 'Missing fn_md5 never causes a write.');
$db = new SetupAccountMemoryDb(); $helper = new SetupAccounts($db, $map, $settings);
$longPolicy = array_replace($settings, ['SQL_PASSWORD_ENCRYPTION'=>'none','password_min_len'=>4,'password_max_len'=>20]);
$capacityHelper = new SetupAccounts($db, $map, $longPolicy);
setupAccountCheck($capacityHelper->compatiblePasswordLimits() === ['password_max_len'=>10], 'Plain-text policy is capped by native metadata without changing SQL schema.');
$compatible = new SetupAccounts($db, $map, array_replace($longPolicy, $capacityHelper->compatiblePasswordLimits()));
$compatible->assertStorage();
setupAccountCheck(!$db->writes, 'Password capacity discovery and validation are read only.');
$hashedPolicy = new SetupAccounts($db, $map, array_replace($longPolicy, ['SQL_PASSWORD_ENCRYPTION'=>'phpmd5']));
setupAccountCheck($hashedPolicy->compatiblePasswordLimits() === [], 'Hash formats are never changed or shortened based on a text column.');
setupAccountReject(static function() use ($hashedPolicy): void { $hashedPolicy->assertPasswordStorage(); }, 'A 10-character column cannot store PHP MD5 hex.');
$tooSmallPolicy = new SetupAccounts($db, $map, array_replace($longPolicy, ['password_min_len'=>11]));
setupAccountReject(static function() use ($tooSmallPolicy): void { $tooSmallPolicy->compatiblePasswordLimits(); }, 'Native capacity below minimum requires an explicit policy review.');
$db->state->online = [['setup_online'=>null]];
setupAccountCheck($helper->find('ownerone')['online'], 'Unknown/null online state is treated as online.');
$db->state->accounts[0]['setup_blocked'] = 1;
setupAccountCheck($helper->find('ownerone')['blocked'] && $db->state->accounts[0]['setup_blocked'] === 1, 'Recovery exposes blocked status without silently unblocking.');
setupAccountReject(static function() use ($helper): void { $helper->find('missing'); }, 'A nonexisting account cannot receive administrator access.');
foreach (['','abc','toolongusername','Own_erOne',"OwnerOne\0"] as $username) setupAccountReject(static function() use ($helper, $username): void { $helper->find($username); }, 'Invalid usernames are rejected before SQL.');
setupAccountReject(static function() use ($helper): void { $helper->verify('ownerone', "Bad\nSecret"); }, 'Control characters are rejected in reset/login input.');
$bad = $map; $bad['_TBL_MI_'] = 'dbo.MEMB_INFO';
setupAccountReject(static function() use ($db, $bad, $settings): void { new SetupAccounts($db, $bad, $settings); }, 'SQL identifier expressions cannot enter a mapping.');
$db->failRead = true;
setupAccountReject(static function() use ($helper): void { $helper->find('ownerone'); }, 'Failed account reads cannot be accepted as a valid identity.', RuntimeException::class);
$db->failRead = false;
$db->metadata = [];
setupAccountReject(static function() use ($helper): void { $helper->assertStorage(); }, 'Connection-step validation refuses a missing account schema.');
$db->metadata = null;
$metadata = $db->fetchAllTypedOrFail('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS', []);
$metadata = array_values(array_filter($metadata, static function(array $row): bool { return $row['COLUMN_NAME'] !== 'ConnectStat'; }));
$db->metadata = $metadata;
setupAccountReject(static function() use ($helper): void { $helper->assertStorage(); }, 'Connection-step validation refuses a missing mapped online-status column.');
$db->metadata = null;
$metadata = $db->fetchAllTypedOrFail('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS', []);
foreach ($metadata as &$column) if ($column['TABLE_NAME'] === 'MEMB_STAT' && $column['COLUMN_NAME'] === 'memb___id') $column['CHARACTER_MAXIMUM_LENGTH'] = 6;
unset($column);
$db->metadata = $metadata;
setupAccountReject(static function() use ($helper): void { $helper->assertStorage(); }, 'Connection-step validation checks online username capacity as well as account capacity.');

$root = sys_get_temp_dir().'/webengine-setup-account-'.bin2hex(random_bytes(8));
mkdir($root.'/includes/config', 0700, true);
try {
    $source = "<?php\nthrow new RuntimeException('Mapping files must never execute in setup.');\n";
    foreach ($map as $key=>$value) $source .= "webengine_define_game_mapping('$key', '$value');\n";
    // Keep the trusted mapping's real grouping; MEMBER_INFO fields precede MEMBER_STAT.
    file_put_contents($root.'/includes/config/test.tables.php', $source);
    $registered = ['test'=>['file'=>'test.tables.php'], 'upgrade'=>['file'=>'test.tables.php','legacy_bases'=>['test']]];
    $config = ['server_files'=>'test'];
    setupAccountCheck(SetupAccounts::mappings($root, $config, $registered) === $map, 'Mapping catalogs are parsed as literals without executing PHP.');
    setupAccountCheck(!defined('_TBL_MI_') && !function_exists('webengine_define_game_mapping') && !function_exists('backend'), 'Setup account helper does not bootstrap the site or define global game maps.');
    $profile = ['base'=>'test','activated'=>true,'overrides'=>['_TBL_MI_'=>'LiveAccounts'], 'draft'=>['_TBL_MI_'=>'PendingAccounts']];
    $config = ['server_files'=>'custom-test','server_modes'=>['profiles'=>['custom-test'=>$profile]]];
    setupAccountCheck(SetupAccounts::mappings($root, $config, $registered)['_TBL_MI_'] === 'LiveAccounts', 'Recovery uses committed overrides and ignores a pending draft.');
    $config['server_files'] = 'upgrade'; $config['server_modes']['profiles']['upgrade'] = $profile;
    setupAccountCheck(SetupAccounts::mappings($root, $config, $registered)['_TBL_MI_'] === 'LiveAccounts', 'Registered upgrades preserve supported historical base adapters.');
    $config['server_files'] = 'custom-test'; $config['server_modes']['profiles']['custom-test']['activated'] = false;
    setupAccountReject(static function() use ($root, $config, $registered): void { SetupAccounts::mappings($root, $config, $registered); }, 'Unactivated custom drafts cannot be used for recovery.');
    $config['server_modes']['profiles']['custom-test']['activated'] = true;
    $config['server_modes']['profiles']['custom-test']['overrides'] = ['_CLMN_USERNM_'=>'memb_guid'];
    setupAccountReject(static function() use ($root, $config, $registered): void { SetupAccounts::mappings($root, $config, $registered); }, 'Committed columns may not collide.');
    $config['server_modes']['profiles']['custom-test']['overrides'] = ['_CLMN_UNKNOWN_'=>'Unknown'];
    setupAccountReject(static function() use ($root, $config, $registered): void { SetupAccounts::mappings($root, $config, $registered); }, 'Unknown committed mapping keys fail safely.');
    $config['server_modes']['profiles']['custom-test']['overrides'] = [];
    $registered['test']['file'] = '../outside.php';
    setupAccountReject(static function() use ($root, $config, $registered): void { SetupAccounts::mappings($root, $config, $registered); }, 'Mapping files cannot escape includes/config.');
} finally {
    unlink($root.'/includes/config/test.tables.php'); rmdir($root.'/includes/config'); rmdir($root.'/includes'); rmdir($root);
}
echo "PASS: $checks setup account/recovery checks. Synthetic accounts and temporary mapping source only; no installed configuration or database writes.\n";
