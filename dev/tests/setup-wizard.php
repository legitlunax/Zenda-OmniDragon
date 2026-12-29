<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Actual wizard requests run only against an owned temporary installation and this fake database. */
final class SetupWizardDatabaseFixture
{
    public static array $state = [];
    public $db;
    public bool $dead = false;
    private string $catalogDatabase;
    private bool $active = false;
    public function __construct($host, $port, $database, $username, $password, $driver)
    {
        if (!in_array($host, ['fixture-host', 'fixture-other'], true) || !in_array($database, ['FixtureGame', 'FixtureWeb'], true)) throw new LogicException('Only the synthetic wizard connection is allowed.');
        $this->db = $this;
        $this->catalogDatabase = $database;
        ++self::$state['connections'];
    }
    private static function columns(array $types): array
    {
        $columns = [];
        foreach ($types as $name=>$type) $columns[] = ['name'=>$name, 'type'=>$type, 'precision'=>10, 'scale'=>0, 'computed'=>0, 'identity_col'=>0, 'nullable'=>0, 'default_id'=>0];
        return $columns;
    }
    private static function metadata(): array
    {
        $metadata = [
            'FixtureWeb.dbo.'.(self::$state['account_table'] ?? 'MEMB_INFO')=>self::columns(['memb_guid'=>'int', 'memb___id'=>'varchar', 'memb__pwd'=>'varchar', 'bloc_code'=>'int', 'mail_addr'=>'varchar']),
            'FixtureWeb.dbo.MEMB_STAT'=>self::columns(['memb___id'=>'varchar', 'ConnectStat'=>'int']),
            'FixtureWeb.dbo.ZendaWeb_CREDITS_CONFIG'=>self::columns(['config_id'=>'int', 'config_title'=>'varchar', 'config_database'=>'varchar', 'config_table'=>'varchar', 'config_credits_col'=>'varchar', 'config_user_col'=>'varchar', 'config_user_col_id'=>'varchar', 'config_checkonline'=>'tinyint', 'config_display'=>'tinyint']),
            'FixtureWeb.dbo.ZendaWeb_VOTESHOP_POINTS'=>self::columns(['user_id'=>'int', 'points'=>'int']),
            'FixtureGame.dbo.CashShopData'=>self::columns(['AccountID'=>'varchar', 'WCoinC'=>'int', 'WCoinP'=>'int', 'GoblinPoint'=>'int']),
            'FixtureGame.dbo.Character'=>self::columns(array_merge(['Name'=>'varchar', 'AccountID'=>'varchar'], !empty(self::$state['universal_schema']) ? ['cLevel'=>'int','Class'=>'int','Inventory'=>'varbinary','Strength'=>'int','Dexterity'=>'int','Vitality'=>'int','Energy'=>'int','Money'=>'int','LevelUpPoint'=>'int'] : [], (self::$state['ruud_supported'] ?? true) ? ['Ruud'=>'int'] : [])),
            'FixtureGame.dbo.AccountCharacter'=>self::columns(['Id'=>'varchar','GameIDC'=>'varchar','GameID1'=>'varchar','GameID2'=>'varchar','GameID3'=>'varchar','GameID4'=>'varchar','GameID5'=>'varchar']),
        ];
        if (empty(self::$state['universal_schema'])) unset($metadata['FixtureGame.dbo.AccountCharacter']);
        return $metadata;
    }
    public function fetchAllOrFail(string $sql, array $parameters = []): array
    {
        ++self::$state['reads'];
        if (strpos($sql, 'AS table_name') !== false && strpos($sql, 'sys.views') !== false) {
            if ($parameters !== ['dbo']) throw new LogicException('Invalid synthetic discovery query.');
            if (!empty(self::$state['fail_metadata'])) throw new RuntimeException('Synthetic SQL credential: SyntheticOnly');
            self::$state['metadata_databases'][] = $this->catalogDatabase;
            $rows = [];
            foreach (self::metadata() as $qualified=>$columns) {
                $prefix = $this->catalogDatabase.'.dbo.';
                if (strpos($qualified, $prefix) !== 0) continue;
                $table = substr($qualified, strlen($prefix));
                foreach ($columns as $column) {
                    if (($table.'.'.$column['name']) === (self::$state['missing_mapping'] ?? null)) continue;
                    $rows[] = ['table_name'=>$table, 'column_name'=>$column['name'], 'data_type'=>$column['type'], 'max_length'=>10, 'is_nullable'=>0, 'has_wzmd5'=>0];
                }
            }
            return $rows;
        }
        if (strpos($sql, 'sys.columns') !== false) {
            if (!preg_match('/FROM \[([^\]]+)\]\.sys\.columns/', $sql, $match) || count($parameters) !== 2) throw new LogicException('Invalid synthetic metadata query.');
            return self::metadata()[$match[1].'.'.$parameters[0].'.'.$parameters[1]] ?? [];
        }
        if (strpos($sql, 'SELECT * FROM [FixtureWeb].[dbo].[ZendaWeb_CREDITS_CONFIG]') === 0) return self::$state['currencies'];
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false && strpos($sql, 'TABLE_NAME IN') !== false) {
            $rows = [];
            foreach (array_slice($parameters, 1) as $table) foreach (self::metadata()[$this->catalogDatabase.'.dbo.'.$table] ?? [] as $column) $rows[] = ['TABLE_NAME'=>$table, 'COLUMN_NAME'=>$column['name'], 'DATA_TYPE'=>$column['type'], 'CHARACTER_MAXIMUM_LENGTH'=>10];
            return $rows;
        }
        if (strpos($sql, 'AS setup_username') !== false) {
            $target = (string)($parameters[0] ?? '');
            if (strcasecmp($target, 'OwnerOne') === 0) return [['setup_id'=>77, 'setup_username'=>'OwnerOne', 'setup_blocked'=>self::$state['blocked']]];
            foreach (self::$state['created_accounts'] ?? [] as $row) {
                if (strcasecmp($row['setup_username'], $target) === 0) return [$row];
            }
            return [];
        }
        if (strpos($sql, 'AS setup_online') !== false) return [['setup_online'=>self::$state['online']]];
        if (strpos($sql, 'AS setup_id') !== false && count($parameters) === 3) {
            if ($parameters[0] === 77 && $parameters[1] === 'OwnerOne' && $parameters[2] === self::$state['password']) return [['setup_id'=>77]];
            foreach (self::$state['created_accounts'] ?? [] as $row) {
                if ((string)$parameters[0] === (string)$row['setup_id'] && $parameters[1] === $row['setup_username'] && $parameters[2] === self::$state['password']) return [['setup_id'=>$row['setup_id']]];
            }
            return [];
        }
        throw new LogicException('Synthetic wizard rejects unsupported SQL and player reads.');
    }
    public function fetchAllTypedOrFail(string $sql, array $parameters = []): array { return $this->fetchAllOrFail($sql, $parameters); }
    public function setDiagnosticConnection($name): void { if (!in_array($name, ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'], true)) throw new LogicException('Invalid synthetic diagnostic connection.'); }
    public function fetchOneTypedOrFail(string $sql, array $parameters = []): ?array
    {
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false && count($parameters) === 3 && $parameters[2] === 'memb__pwd') return ['DATA_TYPE'=>'varchar', 'CHARACTER_MAXIMUM_LENGTH'=>10];
        $rows = $this->fetchAllOrFail($sql, $parameters);
        return $rows[0] ?? null;
    }
    public function executeOrFail(string $sql, array $parameters = []): int
    {
        if (!$this->active) throw new LogicException('Synthetic writes require transaction ownership.');
        if ($sql === 'DELETE FROM [FixtureWeb].[dbo].[ZendaWeb_CREDITS_CONFIG] WHERE config_id = ?' && count($parameters) === 1) {
            if (!empty(self::$state['fail_delete'])) return 0;
            foreach (self::$state['currencies'] as $index=>$row) if ($row['config_id'] === $parameters[0]) {
                array_splice(self::$state['currencies'], $index, 1);
                self::$state['currency_deletes'] = (self::$state['currency_deletes'] ?? 0) + 1;
                return 1;
            }
            return 0;
        }
        if (strpos($sql, 'INSERT INTO [FixtureWeb].[dbo].[ZendaWeb_CREDITS_CONFIG] ') === 0 && count($parameters) === 8) {
            $fields = ['config_title', 'config_database', 'config_table', 'config_credits_col', 'config_user_col', 'config_user_col_id', 'config_checkonline', 'config_display'];
            $ids = array_column(self::$state['currencies'], 'config_id');
            self::$state['currency_identity'] = max(self::$state['currency_identity'] ?? 0, $ids ? max($ids) : 0) + 1;
            self::$state['currencies'][] = array_merge(['config_id'=>self::$state['currency_identity']], array_combine($fields, $parameters));
            ++self::$state['currency_writes'];
            return 1;
        }
        if (strpos($sql, 'INSERT INTO [dbo].[MEMB_INFO] ') === 0 && count($parameters) >= 3) {
            $newId = 88;
            $newUsername = (string)$parameters[0];
            self::$state['password'] = (string)$parameters[1];
            self::$state['created_accounts'][] = ['setup_id'=>$newId, 'setup_username'=>$newUsername, 'setup_blocked'=>0];
            self::$state['account_creates'] = (self::$state['account_creates'] ?? 0) + 1;
            return 1;
        }
        if (strpos($sql, 'UPDATE [dbo].[MEMB_INFO] SET [memb__pwd] = ? ') === 0 && count($parameters) === 3 && $parameters[1] === 77 && $parameters[2] === 'OwnerOne') {
            self::$state['password'] = $parameters[0];
            ++self::$state['password_writes'];
            return 1;
        }
        throw new LogicException('Synthetic wizard permits only explicit definition registration and selected-account credential reset.');
    }
    public function executeTypedOrFail(string $sql, array $parameters = []): int { return $this->executeOrFail($sql, $parameters); }
    public function inTransaction(): bool { return $this->active; }
    public function transaction(callable $work)
    {
        if ($this->active) throw new LogicException('Nested synthetic transaction.');
        $before = self::$state;
        $this->active = true;
        try { return $work($this); }
        catch (Throwable $error) { $identity = self::$state['currency_identity'] ?? 0; self::$state = $before; self::$state['currency_identity'] = $identity; throw $error; }
        finally { $this->active = false; }
    }
}

if (($argv[1] ?? '') === '--worker') {
    $fixtureRoot = $argv[2] ?? '';
    $request = json_decode((string)file_get_contents($fixtureRoot.'/request.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach (['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT','SQL_ENABLE_MD5'] as $key) putenv('WEBENGINE_'.$key);
    SetupWizardDatabaseFixture::$state = $request['database'];
    class_alias(SetupWizardDatabaseFixture::class, 'dB');
    $_SERVER['REQUEST_METHOD'] = $request['method'];
    $_SERVER['SCRIPT_NAME'] = '/install/install.php';
    if (!empty($request['cross_site'])) $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    $_POST = $request['post'];
    $_GET = $request['get'] ?? [];
    if (!is_dir($fixtureRoot.'/includes/cache/setup-sessions')) mkdir($fixtureRoot.'/includes/cache/setup-sessions', 0700, true);
    session_save_path($fixtureRoot.'/includes/cache/setup-sessions');
    session_name('WebEngineReusableSetup');
    session_id($request['session_id']);
    session_start();
    $_SESSION = $request['session'];
    session_write_close();
    session_id($request['session_id']);
    ob_start();
    register_shutdown_function(static function () use ($fixtureRoot): void {
        $html = ob_get_clean();
        file_put_contents($fixtureRoot.'/result.json', json_encode(['html'=>$html, 'session'=>$_SESSION ?? [], 'database'=>SetupWizardDatabaseFixture::$state, 'error'=>error_get_last()], JSON_THROW_ON_ERROR));
    });
    require $fixtureRoot.'/install/install.php';
    exit;
}

$checks = 0;
function setupWizardCheck(bool $pass, string $message): void { global $checks; if (!$pass) throw new RuntimeException($message); ++$checks; }
function setupWizardRemove(string $path): void
{
    if (is_dir($path)) { foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) setupWizardRemove($entry->getPathname()); rmdir($path); }
    else unlink($path);
}
$sourceRoot = dirname(__DIR__, 2);
$fixtureRoot = sys_get_temp_dir().'/webengine-setup-wizard-'.bin2hex(random_bytes(8));
mkdir($fixtureRoot, 0700);
try {
    foreach (['install/lib', 'install/sql/custom', 'includes/config', 'includes/cache/setup-sessions', 'includes/logs', 'includes/backend/src/Game', 'includes/backend/src/Config', 'includes/backend/src/Support', 'includes/backend/src/Database'] as $directory) mkdir($fixtureRoot.'/'.$directory, 0700, true);
    foreach (['install/install.php', 'install/loader.php', 'install/definitions.php', 'includes/setup-maintenance.php', 'includes/config/webengine.tables.php', 'includes/backend/src/Game/PasswordCodec.php'] as $file) copy($sourceRoot.'/'.$file, $fixtureRoot.'/'.$file);
    foreach (glob($sourceRoot.'/install/lib/*.php') as $file) copy($file, $fixtureRoot.'/install/lib/'.basename($file));
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot.'/includes/backend/src/Database/Universal', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $relative = substr($file->getPathname(), strlen($sourceRoot.'/includes/backend/src/Database/Universal') + 1);
        $target = $fixtureRoot.'/includes/backend/src/Database/Universal/'.$relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        copy($file->getPathname(), $target);
    }
    foreach (['Game/ServerModes.php','Game/DraftCreator.php','Game/AutoDraftRuntime.php','Game/PublishedAuthority.php','Game/UniversalDraftCreator.php','Game/CharacterClasses.php','Game/StorageContractTranslation.php','Game/Schema.php','Database/Universal/DiscoveryEngine.php','Database/Universal/SemanticMapper.php','Database/CatalogMetadata.php','Database/ConnectionProvider.php','Config/Repository.php','Support/SafePath.php'] as $relative) copy($sourceRoot.'/includes/backend/src/'.$relative, $fixtureRoot.'/includes/backend/src/'.$relative);
    // The draft runtime validates a declared item format against the codec
    // catalog, so the isolated package ships that catalog too.
    mkdir($fixtureRoot.'/includes/backend/src/Commerce/Domain/Items', 0700, true);
    copy($sourceRoot.'/includes/backend/src/Commerce/Domain/Items/ItemCodecCatalog.php', $fixtureRoot.'/includes/backend/src/Commerce/Domain/Items/ItemCodecCatalog.php');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot.'/includes/backend/src/Omniversal', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
        $relative = substr($file->getPathname(), strlen($sourceRoot.'/includes/backend/src/Omniversal') + 1);
        $target = $fixtureRoot.'/includes/backend/src/Omniversal/'.$relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        copy($file->getPathname(), $target);
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot.'/install/sql', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || !in_array(strtolower($file->getExtension()), ['txt', 'sql', 'json'], true)) continue;
        $relative = substr($file->getPathname(), strlen($sourceRoot.'/install/sql') + 1);
        $target = $fixtureRoot.'/install/sql/'.$relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        copy($file->getPathname(), $target);
    }
    copy($sourceRoot.'/includes/backend/autoload.php', $fixtureRoot.'/includes/backend/autoload.php');
    file_put_contents($fixtureRoot.'/includes/backend/legacy-map.php', '<?php return [];');
    file_put_contents($fixtureRoot.'/includes/.htaccess', "Require all denied\n");
    file_put_contents($fixtureRoot.'/includes/config/compatibility.php', '<?php $webengine["file_compatibility"]=["fixture"=>["name"=>"Fixture profile", "file"=>"fixture.tables.php"]];');
    $mappings = ['_TBL_MI_'=>'MEMB_INFO', '_CLMN_MEMBID_'=>'memb_guid', '_CLMN_USERNM_'=>'memb___id', '_CLMN_PASSWD_'=>'memb__pwd', '_CLMN_BLOCCODE_'=>'bloc_code', '_CLMN_EMAIL_'=>'mail_addr', '_TBL_MS_'=>'MEMB_STAT', '_CLMN_MS_MEMBID_'=>'memb___id', '_CLMN_CONNSTAT_'=>'ConnectStat', '_TBL_CHR_'=>'Character', '_CLMN_CHR_NAME_'=>'Name', '_CLMN_CHR_ACCID_'=>'AccountID'];
    $mappingSource = "<?php\n";
    foreach ($mappings as $key=>$value) $mappingSource .= "webengine_define_game_mapping('".$key."', '".$value."');\n";
    file_put_contents($fixtureRoot.'/includes/config/fixture.tables.php', $mappingSource);
    $base = ['webengine_cms_installed'=>true, 'SQL_DB_HOST'=>'fixture-host', 'SQL_DB_PORT'=>'1433', 'SQL_DB_NAME'=>'FixtureGame', 'SQL_DB_2_NAME'=>'FixtureWeb', 'SQL_USE_2_DB'=>true, 'SQL_DB_USER'=>'fixture-user', 'SQL_DB_PASS'=>'SyntheticOnly', 'SQL_PDO_DRIVER'=>'3', 'SQL_PASSWORD_ENCRYPTION'=>'none', 'SQL_SHA256_SALT'=>'', 'server_files'=>'fixture', 'username_min_len'=>4, 'username_max_len'=>10, 'password_min_len'=>4, 'password_max_len'=>10, 'server_name'=>'Fixture server', 'website_title'=>'Fixture website', 'admins'=>['OldOwner'=>100, 'SupportOne'=>50], 'custom_setting'=>['preserve'=>true]];
    foreach (['webengine'=>$base, 'vipshop'=>['coins'=>[['code'=>'existing', 'name'=>'Existing store coins', 'credit_type'=>'wcoinc', 'amount'=>1000, 'price'=>3.5]]], 'voteshop'=>['coin_rewards'=>[['code'=>'existing', 'name'=>'Existing reward coins', 'credit_type'=>'wcoinp', 'amount'=>10, 'cost'=>50]]]] as $name=>$configuration) file_put_contents($fixtureRoot.'/includes/config/'.$name.'.json', json_encode($configuration, JSON_THROW_ON_ERROR));
    file_put_contents($fixtureRoot.'/includes/config/webengine.json.default', json_encode($base, JSON_THROW_ON_ERROR));
    require_once $sourceRoot.'/install/lib/SetupAccess.php';
    $access = new SetupAccess($fixtureRoot, null, true);
    $sessionId = bin2hex(random_bytes(16));
    $state = ['session'=>['csrf'=>str_repeat('a', 64)], 'database'=>['connections'=>0, 'reads'=>0, 'currencies'=>[], 'currency_writes'=>0, 'password_writes'=>0, 'password'=>'OldPass1', 'blocked'=>0, 'online'=>0, 'history'=>[['credits_type'=>'credit:2', 'amount'=>999]]]];
    $request = static function (string $method, array $post = [], bool $crossSite = false, array $get = []) use ($fixtureRoot, $sessionId, &$state): array {
        if ($method === 'POST' && !array_key_exists('csrf', $post)) $post['csrf'] = $state['session']['csrf'] ?? '';
        file_put_contents($fixtureRoot.'/request.json', json_encode(['method'=>$method, 'post'=>$post, 'get'=>$get, 'cross_site'=>$crossSite, 'session_id'=>$sessionId, 'session'=>$state['session'], 'database'=>$state['database']], JSON_THROW_ON_ERROR));
        $pipes = [];
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $fixtureRoot], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Could not start synthetic setup worker.');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0 || $stdout !== '' || $stderr !== '') throw new RuntimeException('Synthetic wizard worker failed; output withheld.');
        $state = json_decode((string)file_get_contents($fixtureRoot.'/result.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($state['error'] !== null) throw new RuntimeException('Synthetic wizard worker raised a PHP error; details withheld.');
        return $state;
    };
    $verifyOwnership = static function () use ($fixtureRoot, &$state, $request, $access): void {
        file_put_contents($fixtureRoot.'/includes/config/'.SetupAccess::OWNERSHIP_FILENAME, $access->ownershipDocument($state['session']['ownership_challenge']));
        $request('POST', ['action'=>'verify_ownership']);
    };
    $locked = $request('GET');
    setupWizardCheck(strpos($locked['html'], 'Verify webserver ownership') !== false && $state['database']['connections'] === 0, 'Locked wizard renders ownership verification without installed runtime or database.');
    $firstChallenge=$state['session']['ownership_challenge'];
    $download=$request('POST',['action'=>'download_ownership']);
    setupWizardCheck($download['html']===$access->ownershipDocument($firstChallenge)&&!isset($state['session']['grant']),'download returns only the session proof and does not authorize');
    $request('GET');
    setupWizardCheck($state['session']['ownership_challenge']['token']!==$firstChallenge['token'],'locked page reload rotates the challenge');
    file_put_contents($fixtureRoot.'/includes/config/setup-ownership.txt',$access->ownershipDocument($firstChallenge));
    $staleProof=$request('POST',['action'=>'verify_ownership']);
    setupWizardCheck(!isset($state['session']['grant'])&&strpos($staleProof['html'],'does not match')!==false,'previous page proof is rejected');
    unlink($fixtureRoot.'/includes/config/setup-ownership.txt');
    $csrfDenied=$request('POST',['action'=>'download_ownership','csrf'=>'invalid']);
    setupWizardCheck(strpos($csrfDenied['html'],'This form expired')!==false,'download requires CSRF');
    $legacyDenied=$request('POST',['action'=>'unlock','key'=>str_repeat('a',64)]);
    setupWizardCheck(!isset($state['session']['grant'])&&strpos($legacyDenied['html'],'Verify a new ownership')!==false,'legacy web unlock action cannot bypass ownership');
    setupWizardCheck(strpos($locked['html'], 'setup.php enable') === false && strpos($locked['html'], 'Run from the website root') === false && strpos($locked['html'], 'server command line') === false && strpos($locked['html'], 'Windows/XAMPP') === false, 'Public setup screen never asks visitors to run shell commands.');
    $bad = $request('POST', ['action'=>'verify_ownership']);
    setupWizardCheck(strpos($bad['html'], 'Upload the downloaded') !== false && !isset($state['session']['grant']), 'Missing server ownership file cannot unlock recovery.');
    $verifyOwnership();
    setupWizardCheck(isset($state['session']['grant']) && $state['database']['connections'] === 0, 'Valid filesystem ownership unlocks without a database.');
    $home = $request('GET');
    setupWizardCheck(strpos($home['html'], 'Choose what to configure') !== false && $state['database']['connections'] === 0, 'Unlocked mode chooser stays isolated from application bootstrap.');
    $request('POST', ['action'=>'start', 'mode'=>'recovery']);
    setupWizardCheck($state['session']['wizard']['step'] === 1 && $state['session']['wizard']['mode'] === 'recovery', 'Recovery mode starts the proper wizard step.');
    $requirements = $request('GET');
    setupWizardCheck(strpos($requirements['html'], 'Server requirements') !== false && $state['database']['connections'] === 0, 'Requirement review does not contact databases.');
    $request('POST', ['action'=>'requirements']);
    setupWizardCheck($state['session']['wizard']['step'] === 2, 'Ready fixture environment can continue.');
    $connectionView = $request('GET');
    setupWizardCheck(strpos($connectionView['html'], 'SyntheticOnly') === false && strpos($connectionView['html'], 'name="SQL_DB_PASS" value=""') !== false, 'Saved synthetic SQL secret is not rendered.');
    $connections = ['action'=>'connections', 'SQL_DB_HOST'=>'fixture-host', 'SQL_DB_PORT'=>'1433', 'SQL_DB_NAME'=>'FixtureGame', 'SQL_DB_2_NAME'=>'FixtureWeb', 'SQL_DB_USER'=>'fixture-user', 'SQL_DB_PASS'=>'', 'SQL_PDO_DRIVER'=>'3', 'SQL_PASSWORD_ENCRYPTION'=>'none', 'SQL_USE_2_DB'=>'1', 'server_files'=>'fixture'];
    // Reproduce an already-open wizard created after the old sensitive-data scrub.
    $blankLimits = ['username_min_len'=>'', 'username_max_len'=>'', 'password_min_len'=>'', 'password_max_len'=>''];
    $state['session']['wizard']['base'] = array_replace($state['session']['wizard']['base'], $blankLimits);
    $request('POST', array_replace($connections, $blankLimits));
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['settings']['password_min_len'] === 4 && $state['session']['wizard']['settings']['password_max_len'] === 10, 'Step 3 accepts blank limits from a previously scrubbed wizard and stages valid defaults.');
    $request('POST', ['action'=>'back']);
    $request('POST', array_replace($connections, ['password_min_len'=>'4','password_max_len'=>'20']));
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['settings']['password_max_len'] === 10 && $state['session']['wizard']['patch']['password_max_len'] === 10, 'Connection step fits a 20-character plain-text policy to the native varchar(10) column.');
    $capacityView = $request('GET');
    setupWizardCheck(strpos($capacityView['html'], 'maximum password length was limited to 10') !== false, 'Native password limit adjustment is visibly explained.');
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['settings']['SQL_DB_PASS'] === 'SyntheticOnly', 'Connection validation retains blank saved password.');
    $schemaView = $request('GET');
    setupWizardCheck(strpos($schemaView['html'], 'Website schemas &amp; tasks') !== false || strpos($schemaView['html'], 'Website schemas & tasks') !== false, 'Schema selection renders all bundled choices.');
    setupWizardCheck(!preg_match('/name="schemas\[\]"[^>]*checked/', $schemaView['html']), 'Recovery selects no schema mutations by default.');
    setupWizardCheck(strpos($schemaView['html'], 'Register the current automatic tasks and enable them') !== false, 'The automatic task option states that it registers and enables the tasks.');
    $request('POST', ['action'=>'schemas']);
    setupWizardCheck($state['session']['wizard']['step'] === 4 && $state['database']['currency_writes'] === 0, 'Existing schemas can be skipped without writes.');
    // The universal draft step is the administration console, inside the wizard.
    $draftView = $request('GET');
    setupWizardCheck(strpos($draftView['html'], '<h1>Universal draft</h1>') !== false, 'The universal draft step renders its own workspace.');
    foreach (array('Easy Setup / AutoConfigure', 'Commerce safety mode', 'Mapping corrections (optional)', 'Advanced contract editor / optional legacy import', 'Review &amp; activate') as $section) setupWizardCheck(strpos($draftView['html'], $section) !== false, 'The universal draft step offers '.$section.'.');
    setupWizardCheck(strpos($draftView['html'], 'I reviewed the behavior, mappings and target; confirm activation or explicit legacy rollback.') !== false, 'The universal draft step states the reviewed confirmation.');
    setupWizardCheck(strpos($draftView['html'], 'name="autodraft_action"') !== false && strpos($draftView['html'], 'name="mapping_overrides[_TBL_MI_]"') !== false, 'The universal draft step offers its own actions and the mapping corrections.');
    setupWizardCheck(strpos($draftView['html'], 'name="action" value="autodraft_continue"') !== false && strpos($draftView['html'], 'Continue to website currencies') !== false, 'The universal draft step offers the button that continues to the next step.');
    $revision = '';
    if (preg_match('/name="revision" value="([a-f0-9]{64})"/', $draftView['html'], $revisionMatch)) $revision = $revisionMatch[1];
    setupWizardCheck($revision !== '', 'The universal draft step publishes the revision of the staged configuration.');
    $state['database']['universal_schema'] = true;
    $request('POST', ['action'=>'autodraft', 'autodraft_action'=>'autoconfigure', 'commerce_mode'=>'unsafe', 'revision'=>$revision]);
    $prepared = $state['session']['wizard']['settings']['game_autodraft'] ?? null;
    setupWizardCheck(is_array($prepared) && isset($prepared['active']) && !empty($prepared['active']['mappings']), 'AutoConfigure prepares and activates the universal draft from the confirmed connections.');
    setupWizardCheck(($state['session']['wizard']['patch']['game_autodraft']['active'] ?? null) !== null, 'The prepared contract is staged for the final configuration save.');
    setupWizardCheck(strpos(implode(' ', (array)($state['session']['wizard']['autodraft_result']['warnings'] ?? array())), 'Commerce migrations') !== false, 'The reviewed activation applies the pending commerce core migrations, exactly as the administration console does.');
    $draftAfter = $request('GET');
    setupWizardCheck(strpos($draftAfter['html'], 'Standalone contract active') !== false, 'The step reports the standalone contract as active.');
    // The reviewed activation never posts the whole contract back.
    $activateForm = ''; $editorForm = '';
    foreach (explode('</form>', $draftAfter['html']) as $formChunk) {
        if (strpos($formChunk, 'value="activate"') !== false) $activateForm = $formChunk;
        if (strpos($formChunk, 'name="contract_json"') !== false) $editorForm = $formChunk;
    }
    setupWizardCheck($activateForm !== '' && strpos($activateForm, 'name="contract_json"') === false, 'The reviewed activation posts no contract payload.');
    setupWizardCheck($editorForm !== '' && strpos($editorForm, 'value="activate"') === false && strpos($editorForm, 'value="save"') !== false, 'The contract editor owns the contract payload on its own.');
    if (preg_match('/name="revision" value="([a-f0-9]{64})"/', $draftAfter['html'], $revisionMatch)) $revision = $revisionMatch[1];
    $unconfirmed = $request('POST', ['action'=>'autodraft', 'autodraft_action'=>'activate', 'revision'=>$revision]);
    setupWizardCheck(strpos($unconfirmed['html'], 'Confirm that you reviewed') !== false, 'Activation requires the reviewed confirmation.');
    $request('POST', ['action'=>'autodraft', 'autodraft_action'=>'check', 'revision'=>$revision]);
    setupWizardCheck(isset($state['session']['wizard']['autodraft_check']), 'The database check reports the prepared contract against the database.');
    $request('POST', ['action'=>'autodraft_continue']);$currencyView = $request('GET');
    foreach (['WCoin / WCoinC', 'WCoinP', 'GoblinPoint', 'Ruud', 'Community Points'] as $label) setupWizardCheck(strpos($currencyView['html'], $label) !== false, 'Requested currency '.$label.' renders.');
    setupWizardCheck(!preg_match('/name="currency\[[^\]]+\]\[selected\]"[^>]*checked/', $currencyView['html']), 'Recovery selects no currencies by default.');
    $invalidCsrf = $request('POST', ['action'=>'currencies', 'csrf'=>'invalid']);
    setupWizardCheck(strpos($invalidCsrf['html'], 'This form expired.') !== false && $state['session']['wizard']['step'] === 5 && $state['database']['currency_writes'] === 0, 'CSRF rejection prevents step transition and writes.');
    $crossSite = $request('POST', ['action'=>'currencies'], true);
    setupWizardCheck(strpos($crossSite['html'], 'Cross-site setup requests are not accepted.') !== false && $state['session']['wizard']['step'] === 5, 'Cross-site authenticated setup submission is rejected.');
    $points = ['selected'=>'1', 'config_title'=>'Zenda Point', 'config_database'=>'Me_MuOnline', 'config_table'=>'ZendaWeb_VOTESHOP_POINTS', 'config_credits_col'=>'points', 'config_user_col'=>'user_id', 'config_user_col_id'=>'userid', 'config_display'=>'1', 'existing_id'=>''];
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['points'=>$points]]);
    setupWizardCheck($state['session']['wizard']['step'] === 6 && $state['database']['currency_writes'] === 0, 'Currency review creates a plan without registering definitions.');
    $review = $request('GET');
    setupWizardCheck(strpos($review['html'], 'Review & recover administrator access') !== false && strpos($review['html'], 'Zenda Point') !== false, 'Final review includes the prepared currency destination.');
    setupWizardCheck(strpos($review['html'], 'name="create_account"') !== false && strpos($review['html'], 'name="email"') !== false, 'Step 5 review renders create account option and email input.');
    $finish = ['action'=>'finish', 'confirm'=>'1', 'admin'=>'ownerone', 'server_name'=>'Recovered server', 'website_title'=>'Recovered website', 'system_active'=>'1'];
    $invalidAdmin = $request('POST', array_merge($finish, ['admin'=>['invalid']]));
    setupWizardCheck(strpos($invalidAdmin['html'], 'Invalid form value.') !== false && $state['database']['currency_writes'] === 0 && $state['database']['password_writes'] === 0, 'Malformed administrator fields render a controlled error before mutations.');
    foreach (['server_name'=>'', 'website_title'=>str_repeat('x', 121)] as $field=>$invalid) {
        $invalidTitle = $request('POST', array_merge($finish, [$field=>$invalid]));
        setupWizardCheck(strpos($invalidTitle['html'], 'Enter a website title and server name') !== false && $state['database']['currency_writes'] === 0 && $state['database']['password_writes'] === 0, 'Invalid final title is rejected before currency registration.');
    }
    $missingAccount = $request('POST', array_merge($finish, ['admin'=>'brandnew']));
    setupWizardCheck(strpos($missingAccount['html'], 'The administrator account must exist exactly once') !== false && $state['database']['currency_writes'] === 0, 'Non-existing account is rejected when create option is not selected.');
    $missingPass = $request('POST', array_merge($finish, ['admin'=>'brandnew', 'create_account'=>'1']));
    setupWizardCheck(strpos($missingPass['html'], 'Enter a password to create the administrator account.') !== false && $state['database']['currency_writes'] === 0, 'Creating an account requires a password.');
    $mismatchPass = $request('POST', array_merge($finish, ['admin'=>'brandnew', 'create_account'=>'1', 'password'=>'NewPass1', 'password_confirm'=>'Mismatch']));
    setupWizardCheck(strpos($mismatchPass['html'], 'The new passwords do not match.') !== false && $state['database']['currency_writes'] === 0, 'Password mismatch on creation is rejected.');
    $state['database']['blocked'] = 1;
    $blocked = $request('POST', $finish);
    setupWizardCheck(strpos($blocked['html'], 'This account is blocked.') !== false && $state['database']['currency_writes'] === 0, 'Blocked account recovery performs no registration or configuration save.');
    $state['database']['blocked'] = 0;
    $state['database']['online'] = 1;
    $onlineReset = $request('POST', array_merge($finish, ['password'=>'NewPass1', 'password_confirm'=>'NewPass1']));
    setupWizardCheck(strpos($onlineReset['html'], 'Log this account out') !== false && $state['database']['currency_writes'] === 0 && $state['database']['password_writes'] === 0, 'Online credential reset is rejected before every mutation.');
    $state['database']['online'] = 0;
    $completed = $request('POST', $finish);
    setupWizardCheck(strpos($completed['html'], 'Access restored. Setup locked.') !== false && $state['session'] === [] && !is_file($fixtureRoot.'/includes/config/setup-ownership.txt'), 'Successful recovery consumes the proof file and closes the session.');
    setupWizardCheck($state['database']['currency_writes'] === 1 && $state['database']['password_writes'] === 0 && $state['database']['password'] === 'OldPass1', 'Requested points definition is created while optional password stays intact.');
    $saved = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true, 512, JSON_THROW_ON_ERROR);
    setupWizardCheck($saved['admins'] === ['OldOwner'=>100, 'SupportOne'=>50, 'OwnerOne'=>100] && $saved['custom_setting'] === ['preserve'=>true], 'Canonical recovered Owner is added while custom settings and administrators survive.');
    $savedSecrets=json_decode((string)file_get_contents($fixtureRoot.'/includes/config/private/environment.json'),true,512,JSON_THROW_ON_ERROR);
    setupWizardCheck($saved['server_name'] === 'Recovered server' && $saved['SQL_DB_PASS'] === '' && $savedSecrets['SQL_DB_PASS'] === 'SyntheticOnly', 'Reviewed names save and preserve credentials in private storage.');
    $pointsConfig = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/voteshop.json'), true, 512, JSON_THROW_ON_ERROR);
    setupWizardCheck($pointsConfig['points_credit_config'] === 'credit:1' && $pointsConfig['coin_rewards'][0]['credit_type'] === 'wcoinp', 'Community points bind to the new ID without rewriting saved reward packages.');
    setupWizardCheck(count(glob($fixtureRoot.'/includes/config/setup-backups/*/webengine.json')) === 1, 'Recovery creates the private configuration backup.');
    $after = $request('GET');
    setupWizardCheck(strpos($after['html'], 'Verify webserver ownership') !== false, 'Completed setup requires a new ownership file to run again.');
    $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', $connections);
    $request('POST', ['action'=>'schemas']);
    $points['existing_id'] = '1';
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['points'=>$points]]);
    setupWizardCheck($state['session']['wizard']['currency_plan']['entries']['points']['operation'] === 'preserve' && $state['session']['wizard']['currency_plan']['entries']['points']['reference'] === 'credit:1', 'A second setup reviews the same saved currency ID.');
    $reset = $request('POST', array_merge($finish, ['password'=>'NewPass1', 'password_confirm'=>'NewPass1']));
    setupWizardCheck(strpos($reset['html'], 'Access restored. Setup locked.') !== false && $state['database']['password_writes'] === 1 && $state['database']['password'] === 'NewPass1', 'An explicitly requested offline credential reset completes through the actual final step.');
    setupWizardCheck($state['database']['currency_writes'] === 1 && count($state['database']['currencies']) === 1, 'Repeated setup preserves the original currency definition without duplicate insertion.');
    $resaved = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true, 512, JSON_THROW_ON_ERROR);
    setupWizardCheck($resaved['admins'] === $saved['admins'] && count(glob($fixtureRoot.'/includes/config/setup-backups/*/webengine.json')) === 2, 'Repeated recovery keeps administrator identities and backs up each configuration save.');
    $storeBefore = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/vipshop.json'), true, 512, JSON_THROW_ON_ERROR);
    $communityBefore = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/voteshop.json'), true, 512, JSON_THROW_ON_ERROR);
    $storeBefore['coins'][0]['credit_type'] = 'credit:2';
    $communityBefore['coin_rewards'][0]['credit_type'] = 'credit:2';
    $communityBefore['points_credit_config'] = 'credit:2';
    file_put_contents($fixtureRoot.'/includes/config/vipshop.json', json_encode($storeBefore, JSON_THROW_ON_ERROR));
    file_put_contents($fixtureRoot.'/includes/config/voteshop.json', json_encode($communityBefore, JSON_THROW_ON_ERROR));
    $request('GET');
    $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', array_merge($connections, ['SQL_DB_HOST'=>'fixture-other']));
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$currencyView = $request('GET');
    $alert = '';
    if (preg_match('/<div class="notice error"[^>]*>(.*?)<\/div>/s', $currencyView['html'], $match)) $alert = strip_tags($match[1]);
    setupWizardCheck(strpos($currencyView['html'], 'Future store & reward bindings') !== false && strpos($currencyView['html'], 'credit:2') !== false, 'Stale saved references are visible before any new ID is allocated. Step '.($state['session']['wizard']['step'] ?? 'locked').'; '.$alert);
    $wcoin = ['selected'=>'1', 'config_title'=>'WCoinC', 'config_database'=>'MuOnline', 'config_table'=>'CashShopData', 'config_credits_col'=>'WCoinC', 'config_user_col'=>'AccountID', 'config_user_col_id'=>'username', 'config_checkonline'=>'1', 'config_display'=>'1', 'existing_id'=>''];
    $wcoinp = array_replace($wcoin, ['config_title'=>'WCoinP', 'config_credits_col'=>'WCoinP']);
    $ruud = array_replace($wcoin, ['config_title'=>'Ruud', 'config_table'=>'Character', 'config_credits_col'=>'Ruud', 'config_user_col'=>'Name', 'config_user_col_id'=>'character']);
    $currencies = ['wcoinc'=>$wcoin, 'wcoinp'=>$wcoinp, 'points'=>$points];
    $request('POST', ['action'=>'autodraft_continue']);
    $invalidBinding = $request('POST', ['action'=>'currencies', 'currency'=>$currencies, 'bindings'=>['vipshop'=>[0=>'unknown']]]);
    setupWizardCheck($state['session']['wizard']['step'] === 5 && $state['database']['currency_writes'] === 1 && strpos($invalidBinding['html'], 'role="alert"') !== false, 'Invalid selected preset binding is rejected before registration.');
    setupWizardCheck(!preg_match('/name="currency\[(ruud|goblinpoint)\]\[selected\]"[^>]*checked/', $invalidBinding['html']), 'Unselected compatible currencies stay unchecked after a binding validation error.');
    $request('POST', ['action'=>'autodraft_continue']);
    $characterBinding = $request('POST', ['action'=>'currencies', 'currency'=>array_merge($currencies, ['ruud'=>$ruud]), 'bindings'=>['points'=>'ruud']]);
    setupWizardCheck($state['session']['wizard']['step'] === 5 && $state['database']['currency_writes'] === 1 && strpos($characterBinding['html'], 'role="alert"') !== false, 'Character Ruud cannot become an account-only future reward binding.');
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>$currencies]);
    $untouchedConfiguration = [];
    foreach (['webengine', 'vipshop', 'voteshop'] as $name) $untouchedConfiguration[$name] = hash_file('sha256', $fixtureRoot.'/includes/config/'.$name.'.json');
    $state['database']['fail_delete'] = true;
    $unbound = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    $state['database']['fail_delete'] = false;
    $stillUntouched = true;
    foreach ($untouchedConfiguration as $name=>$revision) if ($revision !== hash_file('sha256', $fixtureRoot.'/includes/config/'.$name.'.json')) $stillUntouched = false;
    setupWizardCheck(strpos($unbound['html'], 'Could not skip a reserved currency ID.') !== false && $state['session']['wizard']['step'] === 6 && $state['database']['currency_writes'] === 1 && $state['database']['password_writes'] === 1 && $stillUntouched, 'An injected reserved-ID cleanup failure rolls back definitions and prevents configuration writes.');
    $request('POST', ['action'=>'back']);
    setupWizardCheck($state['session']['wizard']['step'] === 5 && $state['session']['wizard']['settings']['SQL_DB_HOST'] === 'fixture-other' && $state['session']['wizard']['currencies']['wcoinp']['config_credits_col'] === 'WCoinP', 'Back to currencies retains staged settings and mappings for correction.');
    // Currencies -> Server Mode -> schemas -> connections: the Server Mode
    // review step sits between the schemas and the currencies.
    $request('POST', ['action'=>'back']);
    $request('POST', ['action'=>'back']);
    $request('POST', ['action'=>'back']);
    $revisitConnections = $request('GET');
    setupWizardCheck($state['session']['wizard']['step'] === 2 && strpos($revisitConnections['html'], 'name="SQL_DB_HOST" value="fixture-other"') !== false, 'Previous connection form renders the staged connection instead of the original saved value.');
    $request('POST', array_merge($connections, ['SQL_DB_HOST'=>'fixture-other']));
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['currencies'] === [] && $state['session']['wizard']['bindings'] === [] && !isset($state['session']['wizard']['currency_plan']) && !isset($state['session']['wizard']['reference_status']), 'Revalidating connections clears dependent currency and binding plans.');
    $request('POST', ['action'=>'schemas']);
    $bindings = ['vipshop'=>[0=>'wcoinp'], 'voteshop'=>[0=>'wcoinc'], 'points'=>'points'];
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>$currencies, 'bindings'=>$bindings]);
    setupWizardCheck($state['session']['wizard']['step'] === 6 && $state['session']['wizard']['connection_changed'], 'Changed connection and explicit future binding choices reach final review.');
    foreach ($state['session']['wizard']['reference_status'] as $status) setupWizardCheck(!$status['available'], 'Reference status remains the pre-registration snapshot.');
    $review = $request('GET');
    $unconfirmed = $request('POST', $finish);
    setupWizardCheck(strpos($unconfirmed['html'], 'Review saved currency references') !== false && $state['database']['currency_writes'] === 1, 'Changed database identity requires the final currency review acknowledgement.');
    $completed = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck(strpos($completed['html'], 'Access restored. Setup locked.') !== false && $state['database']['currency_writes'] === 3, 'Explicit reviewed future bindings complete without rewriting the existing definition.');
    $boundStore = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/vipshop.json'), true, 512, JSON_THROW_ON_ERROR);
    $boundCommunity = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/voteshop.json'), true, 512, JSON_THROW_ON_ERROR);
    $expectedStore = $storeBefore; $expectedStore['coins'][0]['credit_type'] = 'credit:4';
    foreach (['cashshop_table'=>'CashShopData', 'cashshop_id_col'=>'AccountID', 'cashshop_coin_col_wcoinc'=>'WCoinC', 'cashshop_coin_col_wcoinp'=>'WCoinP'] as $field=>$value) if (!isset($expectedStore[$field])) $expectedStore[$field] = $value;
    $expectedCommunity = $communityBefore; $expectedCommunity['coin_rewards'][0]['credit_type'] = 'credit:3'; $expectedCommunity['points_credit_config'] = 'credit:1';
    setupWizardCheck($boundStore === $expectedStore && $boundCommunity === $expectedCommunity, 'Only chosen future references and missing native defaults change; package prices, amounts and costs remain unchanged.');
    setupWizardCheck($state['database']['history'] === [['credits_type'=>'credit:2', 'amount'=>999]] && $state['database']['password_writes'] === 1, 'Saved history and credentials remain unchanged during future currency rebinding.');
    $request('GET');
    $verifiedHash = hash('sha256', $state['session']['ownership_challenge']['token']);
    $verifyOwnership();
    $permanentGrant = $state['session']['grant'];
    setupWizardCheck($permanentGrant['expires'] === 0, 'Verified ownership grants remain subject to idle timeout rather than challenge expiry.');
    $request('POST', ['action'=>'start', 'mode'=>'recovery']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', array_merge($connections, ['SQL_DB_HOST'=>'fixture-other']));
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies']);
    $permanentComplete = $request('POST', $finish);
    setupWizardCheck(strpos($permanentComplete['html'],'Access restored. Setup locked.') !== false && $state['session'] === [], 'Permanent recovery completion closes the browser session.');
    setupWizardCheck($access->state()['expires'] === 0 && $access->state()['hash'] === $verifiedHash && !$access->authorized($permanentGrant), 'Actual final step retains only the used proof hash and revokes prior grants.');
    setupWizardCheck($state['database']['currency_writes'] === 3 && $state['database']['password_writes'] === 1, 'Permanent access does not introduce unselected currency or password writes.');
    $request('GET');
    $verifyOwnership();
    setupWizardCheck(isset($state['session']['grant']) && $state['session']['grant']['generation'] !== $permanentGrant['generation'], 'A fresh ownership file unlocks a later setup with a new generation.');
    $reusedPermanentGrant = $state['session']['grant'];
    $request('POST', ['action'=>'lock']);
    setupWizardCheck($state['session'] === [] && !$access->authorized($reusedPermanentGrant), 'Actual web lock revokes ownership sessions.');
    $request('GET');
    $verifyOwnership();
    setupWizardCheck(isset($state['session']['grant']), 'A new ownership proof is required after explicit web locking.');
    $state['database']['ruud_supported'] = false;
    $state['database']['currencies'][] = array_merge(['config_id'=>91], $ruud);
    $optionalStore = $boundStore;
    $optionalStore['coins'][] = ['name'=>'Unsupported Ruud', 'credit_type'=>'credit:91', 'amount'=>100, 'price'=>1, 'enabled'=>true];
    $optionalStore['coins'][] = ['name'=>'Legacy Ruud', 'credit_type'=>'ruud', 'amount'=>100, 'price'=>1, 'enabled'=>false];
    $optionalStore['coins'][] = ['name'=>'Missing optional currency', 'credit_type'=>'credit:500', 'amount'=>100, 'price'=>1, 'enabled'=>false];
    $optionalCommunity = $boundCommunity;
    $optionalCommunity['coin_rewards'][] = ['name'=>'Unsupported Ruud reward', 'credit_type'=>'credit:91', 'amount'=>1, 'cost'=>50, 'enabled'=>true];
    foreach (['vipshop'=>$optionalStore, 'voteshop'=>$optionalCommunity] as $name=>$configuration) file_put_contents($fixtureRoot.'/includes/config/'.$name.'.json', json_encode($configuration, JSON_THROW_ON_ERROR));
    $optionalWrites = $state['database']['currency_writes'];
    $optionalDefinitions = $state['database']['currencies'];
    $installedAttempt=$request('POST', ['action'=>'start', 'mode'=>'install']);
    setupWizardCheck(strpos($installedAttempt['html'],'Confirm fresh installation')!==false&&!isset($state['session']['wizard']), 'Installed websites require explicit confirmation before fresh installation.');
    $request('POST', ['action'=>'start', 'mode'=>'install', 'confirm_fresh'=>'1']);
    setupWizardCheck($state['session']['wizard']['mode']==='install'&&$state['session']['wizard']['base']['custom_setting']===['preserve'=>true], 'Confirmed fresh installation works on an installed site while preserving buyer configuration.');
    $request('POST', ['action'=>'requirements']);
    $request('POST', $connections);
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$unsupportedView = $request('GET');
    setupWizardCheck(!preg_match('/name="currency\[ruud\]\[selected\]"[^>]*checked/', $unsupportedView['html']), 'An unsupported Ruud preset is unchecked on the first install form.');
    $request('POST', ['action'=>'autodraft_continue']);
    $unsupportedSelection = $request('POST', ['action'=>'currencies', 'currency'=>['ruud'=>$ruud]]);
    setupWizardCheck($state['session']['wizard']['step'] === 5 && strpos($unsupportedSelection['html'], 'The currency table or selected columns are unavailable.') !== false && $state['database']['currency_writes'] === $optionalWrites, 'Explicitly selected unsupported currencies still require valid metadata before any write.');
    $uncheckedRuud = ['config_title'=>['invalid'], 'config_table'=>'missing'];
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['wcoinc'=>$wcoin, 'ruud'=>$uncheckedRuud]]);
    setupWizardCheck($state['session']['wizard']['step'] === 6 && array_keys($state['session']['wizard']['currency_plan']['entries']) === ['wcoinc'], 'Unchecked unsupported mappings are ignored while the selected account currency reaches review.');
    $request('POST', ['action'=>'back']);
    $partialView = $request('GET');
    setupWizardCheck(preg_match('/name="currency\[wcoinc\]\[selected\]"[^>]*checked/', $partialView['html']) === 1 && !preg_match('/name="currency\[(wcoinp|goblinpoint|ruud|points)\]\[selected\]"[^>]*checked/', $partialView['html']), 'Back navigation retains exactly the submitted partial selection, including unchecked supported currencies.');
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['wcoinc'=>$wcoin, 'ruud'=>$uncheckedRuud]]);
    $optionalComplete = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck(strpos($optionalComplete['html'], 'Access restored. Setup locked.') !== false && $state['database']['currency_writes'] === $optionalWrites && $state['database']['currencies'] === $optionalDefinitions, 'Installation with a changed connection and unselected unsupported Ruud completes without registering it.');
    foreach (['vipshop'=>$optionalStore, 'voteshop'=>$optionalCommunity] as $name=>$configuration) setupWizardCheck(json_decode((string)file_get_contents($fixtureRoot.'/includes/config/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR) === $configuration, 'Optional saved '.$name.' references, package settings and amounts remain intact.');
    $request('GET');
    $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', array_merge($connections, ['SQL_DB_HOST'=>'fixture-other']));
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['ruud'=>$uncheckedRuud]]);
    setupWizardCheck($state['session']['wizard']['step'] === 6 && $state['session']['wizard']['currency_plan']['entries'] === [], 'An empty currency selection reaches review even with saved unavailable references.');
    $request('POST', ['action'=>'back']);
    $emptyView = $request('GET');
    setupWizardCheck(!preg_match('/name="currency\[[^\]]+\]\[selected\]"[^>]*checked/', $emptyView['html']), 'All currencies stay unchecked when returning after an empty selection.');
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies']);
    $emptyComplete = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck(strpos($emptyComplete['html'], 'Access restored. Setup locked.') !== false && $state['database']['currency_writes'] === $optionalWrites && $state['database']['currencies'] === $optionalDefinitions && $state['database']['password_writes'] === 1, 'Installation with no selected currencies completes without currency or credential writes.');
    setupWizardCheck($state['database']['history'] === [['credits_type'=>'credit:2', 'amount'=>999]], 'Optional-currency setup keeps historical destinations unchanged.');
    $state['database']['currencies'] = []; $state['database']['currency_identity'] = 0;
    $allOptionalStore = $optionalStore;
    foreach (['Ruud','WCoinC','WCoinP','GoblinPoint','Vote Point','Custom currency'] as $index=>$name) $allOptionalStore['coins'][] = ['name'=>$name, 'credit_type'=>'credit:'.($index+1), 'amount'=>100, 'price'=>1, 'enabled'=>true];
    file_put_contents($fixtureRoot.'/includes/config/vipshop.json', json_encode($allOptionalStore, JSON_THROW_ON_ERROR));
    $request('GET');
     $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', $connections);
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['wcoinc'=>$wcoin, 'ruud'=>$uncheckedRuud]]);
    $allOptionalComplete = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck(strpos($allOptionalComplete['html'], 'Access restored. Setup locked.') !== false && count($state['database']['currencies']) === 1 && $state['database']['currencies'][0]['config_id'] === 7 && $state['database']['currency_deletes'] === 6, 'A fresh installation skips copied Ruud, WCoinC, WCoinP, GoblinPoint, points and custom IDs automatically without requiring future bindings.');
    foreach (['vipshop'=>$allOptionalStore, 'voteshop'=>$optionalCommunity] as $name=>$configuration) setupWizardCheck(json_decode((string)file_get_contents($fixtureRoot.'/includes/config/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR) === $configuration, 'Automatic ID skipping retains all saved '.$name.' package references and settings.');
    setupWizardCheck($state['database']['history'] === [['credits_type'=>'credit:2', 'amount'=>999]] && $state['database']['password_writes'] === 1, 'Automatic ID skipping leaves historical destinations and credentials unchanged.');
    $state['database']['currencies'] = []; $state['database']['currency_identity'] = 0;
    $request('GET');
     $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', $connections);
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['wcoinp'=>$wcoinp]]);
    setupWizardCheck(!$state['session']['wizard']['connection_changed'], 'The same connection can still need registration after optional definitions are absent.');
    $maintenanceFinish = $finish; unset($maintenanceFinish['system_active']);
    $maintenanceComplete = $request('POST', $maintenanceFinish);
    setupWizardCheck(strpos($maintenanceComplete['html'], 'Access restored. Setup locked.') !== false && count($state['database']['currencies']) === 1 && $state['database']['currencies'][0]['config_id'] === 7 && $state['database']['currencies'][0]['config_credits_col'] === 'WCoinP' && $state['database']['currency_deletes'] === 12, 'Copied optional IDs are skipped for other selected currencies even with an unchanged connection and maintenance enabled.');

    $request('GET');
     $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']);
    $request('POST', ['action'=>'requirements']);
    $request('POST', $connections);
    $request('POST', ['action'=>'schemas']);
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies', 'currency'=>['wcoinp'=>$wcoinp]]);
    $newAdminFinish = array_merge($finish, [
        'admin' => 'newadmin',
        'create_account' => '1',
        'password' => 'AdminPass',
        'password_confirm' => 'AdminPass',
        'email' => 'newadmin@fixture.test',
        'currency_review' => '1'
    ]);
    $newAdminComplete = $request('POST', $newAdminFinish);
    setupWizardCheck(strpos($newAdminComplete['html'], 'Access restored. Setup locked.') !== false && !empty($state['database']['account_creates']), 'Setup completes and creates a new administrator account when requested.');
    $newAdminSaved = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true, 512, JSON_THROW_ON_ERROR);
    setupWizardCheck(($newAdminSaved['admins']['newadmin'] ?? null) === 100, 'Newly created administrator is granted Owner access in configuration.');

    // The normal form exercises the real discovery helper against the two owned databases.
    $request('GET');  $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'reconfigure']); $request('POST', ['action'=>'requirements']);
    $automaticConnectionView = $request('GET');
    setupWizardCheck(strpos($automaticConnectionView['html'], 'name="server_files"') === false && strpos($automaticConnectionView['html'], 'value="universal" selected') !== false && strpos($automaticConnectionView['html'], 'name="universal_behavior"') !== false, 'The normal connection form defaults to a standalone universal draft without a server profile selector.');
    setupWizardCheck(strpos($automaticConnectionView['html'], 'Keep saved configuration') !== false && strpos($automaticConnectionView['html'], 'name="SQL_USE_2_DB"') !== false, 'Saved-configuration recovery and split account/game connection controls remain available.');
    $autoConnections = $connections; unset($autoConnections['server_files']); $autoConnections['SQL_DB_HOST'] = 'fixture-other';
    $beforeDetection = hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json');
    $beforeDetectionWrites = $state['database']['currency_writes'];
    $beforeDetectionPasswordWrites = $state['database']['password_writes'];
    $state['database']['missing_mapping'] = 'MEMB_INFO.mail_addr';
    $incompleteDetection = $request('POST', $autoConnections);
    setupWizardCheck($state['session']['wizard']['step'] === 2 && empty($state['session']['wizard']['detection']['ready']) && strpos($incompleteDetection['html'], 'Database compatibility report') !== false && strpos($incompleteDetection['html'], 'Missing') !== false, 'Missing required mappings keep the real auto-detection workflow on connections with a useful report.');
    setupWizardCheck(hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json') === $beforeDetection && $state['database']['currency_writes'] === $beforeDetectionWrites && $state['database']['password_writes'] === $beforeDetectionPasswordWrites, 'Incomplete detection cannot save configuration, currency definitions or credentials.');
    setupWizardCheck(strpos($incompleteDetection['html'], 'name="SQL_DB_HOST" value="fixture-other"') !== false && strpos($incompleteDetection['html'], 'SyntheticOnly') === false && $state['session']['wizard']['settings']['SQL_DB_PASS'] === 'SyntheticOnly', 'Rejected detection preserves staged connection fields while password inputs stay blank.');
    setupWizardCheck(array_slice($state['database']['metadata_databases'], -2) === ['FixtureGame','FixtureWeb'], 'Discovery reads the configured game and separate account catalogs only.');
    unset($state['database']['missing_mapping']); $state['database']['fail_metadata'] = true;
    $failedDetection = $request('POST', $autoConnections);
    setupWizardCheck($state['session']['wizard']['step'] === 2 && strpos($failedDetection['html'], 'Database discovery failed.') !== false && strpos($failedDetection['html'], 'SyntheticOnly') === false && hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json') === $beforeDetection, 'Metadata connection failures stay on connections with a safe error and unchanged configuration.');
    unset($state['database']['fail_metadata']);
    file_put_contents($fixtureRoot.'/includes/config/compatibility.php', '<?php $webengine["file_compatibility"]=["fixture"=>["name"=>"Fixture profile", "file"=>"fixture.tables.php"], "fixture-alt"=>["name"=>"Fixture alternate", "file"=>"fixture.tables.php"]];');
    $ambiguousDetection = $request('POST', $autoConnections);
    setupWizardCheck($state['session']['wizard']['step'] === 2 && $state['session']['wizard']['detection']['base'] === '' && count($state['session']['wizard']['detection']['candidates']) === 2 && strpos($ambiguousDetection['html'], 'Automatic detection needs a base adapter.') !== false, 'Equal adapter evidence requires an explicit advanced choice instead of choosing an arbitrary scheme.');
    $savedProfileCount = count($state['session']['wizard']['base']['server_modes']['profiles'] ?? []);
    $state['database']['account_table'] = 'CustomAccounts';
    $request('POST', array_merge($autoConnections, ['mapping_mode'=>'detect', 'detection_base'=>'fixture']));
    $detectedProfile = $state['session']['wizard']['settings']['server_files'] ?? '';
    setupWizardCheck($state['session']['wizard']['step'] === 3 && !empty($state['session']['wizard']['detection']['ready']) && $state['session']['wizard']['mappings']['_TBL_MI_'] === 'CustomAccounts' && strpos($detectedProfile, 'detected-') === 0, 'Explicit adapter behavior and renamed account metadata stage a committed custom mapping for the selected split databases.');
    setupWizardCheck(hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json') === $beforeDetection && count($state['session']['wizard']['patch']['server_modes']['profiles']) === $savedProfileCount + 1 && $state['session']['wizard']['patch']['server_modes']['profiles'][$detectedProfile]['overrides'] === ['_TBL_MI_'=>'CustomAccounts'], 'Detected compatibility remains session-only until final save and contains only the inferred table override.');
    $abandonedProfile = $detectedProfile;
    $request('POST', ['action'=>'back']); $state['database']['account_table'] = 'AlternateAccounts';
    $request('POST', array_merge($autoConnections, ['mapping_mode'=>'detect', 'detection_base'=>'fixture']));
    $detectedProfile = $state['session']['wizard']['settings']['server_files'] ?? '';
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $detectedProfile !== $abandonedProfile && count($state['session']['wizard']['patch']['server_modes']['profiles']) === $savedProfileCount + 1 && !isset($state['session']['wizard']['patch']['server_modes']['profiles'][$abandonedProfile]), 'Changing detection targets discards abandoned generated profiles instead of accumulating them in the final patch.');
    $request('POST', ['action'=>'back']);
    $request('POST', array_merge($autoConnections, ['mapping_mode'=>'detect', 'detection_base'=>'fixture']));
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['patch']['server_files'] === $detectedProfile && isset($state['session']['wizard']['patch']['server_modes']['profiles'][$detectedProfile]), 'Repeating detection after Back retains the complete current generated record for final save.');
    $autoSchemaView = $request('GET');
    setupWizardCheck(strpos($autoSchemaView['html'], 'Automatically configured compatibility') !== false && strpos($autoSchemaView['html'], 'AlternateAccounts') !== false, 'The schema step retains a reviewable report for the staged custom mapping.');
    $state['database']['missing_mapping'] = 'Character.AccountID';
    $staleSchemaDetection = $request('POST', ['action'=>'schemas']);
    setupWizardCheck($state['session']['wizard']['step'] === 3 && strpos($staleSchemaDetection['html'], 'Retest database discovery.') !== false && $state['database']['currency_writes'] === $beforeDetectionWrites, 'Fresh mapping validation rejects drift before website schema changes.');
    unset($state['database']['missing_mapping']); $request('POST', ['action'=>'schemas']);
    $state['database']['missing_mapping'] = 'Character.AccountID';
    $request('POST', ['action'=>'autodraft_continue']);
    $staleCurrencyDetection = $request('POST', ['action'=>'currencies']);
    setupWizardCheck($state['session']['wizard']['step'] === 5 && strpos($staleCurrencyDetection['html'], 'Retest database discovery.') !== false, 'Currency review revalidates the exact detected mapping.');
    unset($state['database']['missing_mapping']); $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies']);
    $state['database']['missing_mapping'] = 'Character.AccountID';
    $staleFinalDetection = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck($state['session']['wizard']['step'] === 6 && strpos($staleFinalDetection['html'], 'Retest database discovery.') !== false && hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json') === $beforeDetection && $state['database']['currency_writes'] === $beforeDetectionWrites && $state['database']['password_writes'] === $beforeDetectionPasswordWrites, 'Final mapping drift prevents configuration, currency and credential mutations.');
    unset($state['database']['missing_mapping']);
    $autoComplete = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    $autoSaved = json_decode((string)file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true, 512, JSON_THROW_ON_ERROR);
    setupWizardCheck(strpos($autoComplete['html'], 'Access restored. Setup locked.') !== false && $autoSaved['server_files'] === $detectedProfile && $autoSaved['server_modes']['profiles'][$detectedProfile]['overrides'] === ['_TBL_MI_'=>'AlternateAccounts'] && $autoSaved['server_modes']['profiles'][$detectedProfile]['activated'] === true && !isset($autoSaved['server_modes']['profiles'][$abandonedProfile]), 'Final review saves only the current discovered custom compatibility mapping without a separate schema selector.');
    setupWizardCheck($state['database']['currency_writes'] === $beforeDetectionWrites && $state['database']['password_writes'] === $beforeDetectionPasswordWrites && $state['database']['history'] === [['credits_type'=>'credit:2','amount'=>999]], 'Automatic compatibility changes leave unselected currencies, credentials and historical destinations intact.');
    $request('GET');  $verifyOwnership();
    $request('POST', ['action'=>'start', 'mode'=>'recovery']); $request('POST', ['action'=>'requirements']);
    $keepMetadataReads = count($state['database']['metadata_databases']);
    $request('POST', array_merge($autoConnections, ['mapping_mode'=>'keep']));
    setupWizardCheck($state['session']['wizard']['step'] === 3 && $state['session']['wizard']['settings']['server_files'] === $detectedProfile && $state['session']['wizard']['mappings']['_TBL_MI_'] === 'AlternateAccounts' && !isset($state['session']['wizard']['detection']) && count($state['database']['metadata_databases']) === $keepMetadataReads, 'Keep saved mappings preserves a committed renamed mapping without rerunning automatic discovery.');
    if (in_array('--browser-fixtures', $argv, true)) {
        $previewRoot = $sourceRoot.'/dev/artifacts/setup-preview-'.bin2hex(random_bytes(8));
        mkdir($previewRoot.'/assets', 0700, true);
        copy($sourceRoot.'/install/assets/setup.css', $previewRoot.'/assets/setup.css');
        foreach (['locked'=>$locked, 'connections'=>$automaticConnectionView, 'detection-incomplete'=>$incompleteDetection, 'detection-ambiguous'=>$ambiguousDetection, 'detection-ready'=>$autoSchemaView, 'universal-draft'=>$draftView, 'currencies'=>$currencyView, 'review'=>$review, 'complete'=>$completed] as $name=>$snapshot) file_put_contents($previewRoot.'/'.$name.'.html', $snapshot['html']);
        echo 'Browser fixtures: '.str_replace('\\', '/', $previewRoot)."\n";
    }
    // A fresh standalone path can complete without any compatibility registry or vendor mapping file.
    $request('POST', ['action'=>'back']); $request('POST', ['action'=>'back']); $request('POST', ['action'=>'back']);
    $state['session']['wizard']['step'] = 2;
    $state['database']['universal_schema'] = true;
    $state['database']['account_table'] = 'MEMB_INFO';
    unlink($fixtureRoot.'/includes/config/compatibility.php');
    unlink($fixtureRoot.'/includes/config/fixture.tables.php');
    $behavior = ['adapter'=>['name'=>'Reviewed synthetic game','commerce_family'=>'xteam'], 'content'=>[], 'capabilities'=>[], 'limits'=>['character_slots'=>5], 'gens_rank_mode'=>'ordinal'];
    $universalConnections = array_merge($autoConnections, ['mapping_mode'=>'universal','universal_behavior'=>'']);
    $universalView = $request('POST', $universalConnections);
    setupWizardCheck($state['session']['wizard']['step']===3 && isset($state['session']['wizard']['settings']['game_autodraft']['active']), 'Standalone setup discovers and stages a contract with no registry or vendor mapping files.');
    $request('POST', ['action'=>'schemas']);
    setupWizardCheck($state['session']['wizard']['step']===4, 'Standalone schema review uses exact contract validation.');
    $request('POST', ['action'=>'autodraft_continue']);$request('POST', ['action'=>'currencies']);
    setupWizardCheck($state['session']['wizard']['step']===6, 'Standalone currency review reaches final commit without a profile catalog.');
    $beforeUniversalSave = hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json');
    $state['database']['missing_mapping'] = 'Character.Name';
    $driftView = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    setupWizardCheck($state['session']['wizard']['step']===6 && hash_file('sha256', $fixtureRoot.'/includes/config/webengine.json')===$beforeUniversalSave && strpos($driftView['html'], 'Standalone configuration validation failed')!==false, 'Fresh standalone mapping drift blocks final configuration commit.');
    unset($state['database']['missing_mapping']);
    $universalComplete = $request('POST', array_merge($finish, ['currency_review'=>'1']));
    $universalSaved = json_decode(file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true);
    setupWizardCheck(strpos($universalComplete['html'], 'Access restored. Setup locked.')!==false && ($universalSaved['game_autodraft']['active']['provenance']['source'] ?? '')==='universal-discovery', 'Final standalone setup saves the reviewed contract without creating a profile.');
    $request('GET'); $verifyOwnership();
    $beforeCleanupConnections = $state['database']['connections'];
    file_put_contents($fixtureRoot.'/includes/config/webengine.json', '{broken');
    $brokenView = $request('GET');
    setupWizardCheck(strpos($brokenView['html'], 'Open sensitive-data cleanup &amp; maintenance') !== false, 'Visible cleanup link survives broken configuration.');
    $maintenance = $request('GET', [], false, ['maintenance'=>'1']);
    setupWizardCheck(strpos($maintenance['html'], 'name="clear_confirmation"') !== false && strpos($maintenance['html'], 'Configuration is invalid') === false && $state['database']['connections'] === $beforeCleanupConnections, 'Dedicated cleanup screen bypasses malformed configuration and SQL.');
    $badCleanup = $request('POST', ['action'=>'clear_sensitive', 'clear_confirmation'=>'wrong'], false, ['maintenance'=>'1']);
    setupWizardCheck(isset($state['session']['grant']) && strpos($badCleanup['html'], 'Type CLEAR SENSITIVE DATA to confirm') !== false && !is_file($fixtureRoot.'/includes/config/setup-maintenance.lock'), 'Invalid confirmation retains authorization and makes no changes.');
    $request('POST', ['action'=>'clear_sensitive', 'clear_confirmation'=>'CLEAR SENSITIVE DATA'], false, ['maintenance'=>'1']);
    $clearedConfig = json_decode(file_get_contents($fixtureRoot.'/includes/config/webengine.json'), true);
    setupWizardCheck($state['database']['connections'] === $beforeCleanupConnections && !$clearedConfig['system_active'] && !$clearedConfig['webengine_cms_installed'] && is_file($fixtureRoot.'/includes/config/setup-maintenance.lock') && empty($state['session']['grant']), 'Confirmed cleanup locks website and setup without any database connection.');
    $afterCleanup = $request('GET', [], false, ['maintenance'=>'cleared']);
    setupWizardCheck(strpos($afterCleanup['html'], 'website is locked in maintenance mode before database startup') !== false && strpos($afterCleanup['html'], 'Verify webserver ownership') !== false, 'Cleanup redirect clearly confirms maintenance and offers fresh ownership verification.');
    echo 'PASS: '.$checks." actual setup wizard request checks. Temporary root and synthetic SQL only; no installed configuration or HTTP.\n";
} finally { setupWizardRemove($fixtureRoot); }
