<?php
declare(strict_types=1);
/** CLI-only native checks. Every schema, account and reward write uses a fresh guarded test database. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (count($argv) !== 1) { fwrite(STDERR, 'Usage: php dev/tests/season21-sql.php'.PHP_EOL); exit(2); }
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/config/webengine.tables.php';
require_once $root.'/includes/classes/class.characterpanel.php';
require_once $root.'/includes/classes/class.vipshop.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\ServerModes;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Admin\PlayerEditor;
define('access', 'fixture');
date_default_timezone_set('UTC');
function check_value($value): bool { return $value !== null && $value !== ''; }
function backend() {
    return new class {
        public function config() {
            return new class { public function legacy(): array { return $GLOBALS['season21SqlWeb']; } };
        }
    };
}
$checks = 0;
function s21SqlCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;
}
function s21SqlReject(callable $operation, string $label): void {
    try { $operation(); } catch (Throwable $expected) { s21SqlCheck(true, $label); return; }
    throw new RuntimeException('FAIL: '.$label);
}
function s21SqlId(string $name): string {
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D', $name)) throw new RuntimeException('Unsafe test identifier.');
    return '['.$name.']';
}
function s21SqlDatabase(string $name, array $connection): string {
    if (!preg_match('/\ASeason21SqlTest_[a-f0-9]{16}\z/D', $name)
        || strcasecmp($name, (string)$connection['SQL_DB_NAME']) === 0
        || strcasecmp($name, (string)($connection['SQL_DB_2_NAME'] ?? '')) === 0)
        throw new RuntimeException('Refusing a database outside the generated Season 21 test prefix.');
    return s21SqlId($name);
}
function s21SqlConnect(array $settings, string $database): dB {
    $db = new dB($settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $database,
        $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']);
    if ($db->dead) throw new RuntimeException('SQL Server test connection unavailable.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}
/** Reconstruct reviewed schema facts; never execute vendor DDL text or arbitrary default expressions. */
function s21SqlCreateTable(dB $db, string $name, array $table): void {
    $types = ['bigint','int','smallint','tinyint','bit','real','money','datetime','smalldatetime','varchar','char','varbinary'];
    $parts = []; $known = [];
    foreach ($table['columns'] as $column) {
        $type = $column['type'];
        if (!in_array($type, $types, true) || !is_bool($column['nullable'])) throw new RuntimeException('Unreviewed schema fact.');
        $key = $column['name']; $known[$key] = true; $size = $column['size'] ?? '';
        if (in_array($type, ['varchar','char','varbinary'], true)) {
            if (!is_string($size) || !preg_match('/\A\(([1-9][0-9]{0,3})\)\z/D', $size, $match) || (int)$match[1] > 8000)
                throw new RuntimeException('Unreviewed schema column size.');
        } elseif ($size !== '') throw new RuntimeException('Unexpected schema column size.');
        $definition = s21SqlId($key).' '.$type.$size;
        if ($column['identity'] !== null) {
            $identity = $column['identity'];
            if (!in_array($type, ['int','bigint'], true) || !is_int($identity['seed']) || !is_int($identity['increment']) || $identity['seed'] < 1 || $identity['increment'] < 1)
                throw new RuntimeException('Unreviewed schema identity.');
            $definition .= ' IDENTITY('.$identity['seed'].','.$identity['increment'].')';
        }
        $definition .= $column['nullable'] ? ' NULL' : ' NOT NULL';
        if ($column['default'] !== null) {
            // Supplied relevant defaults are only integer scalars (including the -1 identity sentinel).
            $scalar = trim((string)$column['default'], '() ');
            if (!preg_match('/\A-?[0-9]{1,10}\z/D', $scalar)) throw new RuntimeException('Unreviewed schema default.');
            $definition .= ' DEFAULT ('.$scalar.')';
        }
        $parts[] = $definition;
    }
    if ($table['primary_key']) {
        foreach ($table['primary_key'] as $column) if (!isset($known[$column])) throw new RuntimeException('Unknown primary key field.');
        $parts[] = 'PRIMARY KEY ('.implode(',', array_map('s21SqlId', $table['primary_key'])).')';
    }
    $db->db->exec('CREATE TABLE dbo.'.s21SqlId($name).' ('.implode(',', $parts).')');
}
function s21SqlOrder(dB $db, int $userId, string $username, string $type): string {
    $token = bin2hex(random_bytes(32));
    $db->executeOrFail('INSERT INTO dbo.'.s21SqlId(ZendaWeb_VIPSHOP_ORDERS).' (order_token,user_id,username,product_type,product_name,credits_type,credits_amount,vip_level,vip_days,gateway,status,delivered) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$token,$userId,$username,$type,'Offline Season 21 test',$type === 'coins' ? 'credit:1' : null,$type === 'coins' ? 1000 : null,$type === 'vip' ? 3 : null,$type === 'vip' ? 30 : null,'test','pending',0]);
    return $token;
}
$connection = (new Repository($root.'/includes/config'))->legacy();
$fixture = json_decode(file_get_contents($root.'/dev/fixtures/mudevs-s21-schema.json'), true, 64, JSON_THROW_ON_ERROR);
$database = 'Season21SqlTest_'.bin2hex(random_bytes(8)); $guard = bin2hex(random_bytes(16));
$quoted = s21SqlDatabase($database, $connection);
$temporary = sys_get_temp_dir().'/webengine-season21-sql-'.bin2hex(random_bytes(8));
mkdir($temporary.'/includes/config', 0700, true); mkdir($temporary.'/logs', 0700);
define('WEBENGINE_DATABASE_ERRORLOG', $temporary.'/logs/database.log');
define('__PATH_LOGS__', $temporary.'/logs/');
$created = false; $server = null; $db = null; $failure = null; $phase = 'connect';
try {
    $server = s21SqlConnect($connection, (string)$connection['SQL_DB_NAME']);
    $phase = 'create isolated database';
    $server->db->exec('CREATE DATABASE '.$quoted); $created = true;
    $db = s21SqlConnect($connection, $database);
    $db->executeOrFail("EXEC sys.sp_addextendedproperty @name=N'WebEngineSeason21SqlTest',@value=?", [$guard]);
    $db->db->exec('SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
    $phase = 'build vendor schema from sanitized facts';
    foreach ($fixture['tables'] as $name=>$table) s21SqlCreateTable($db, $name, $table);
    foreach (['mudevs-s21.tables.php','season21-content.php'] as $file) copy($root.'/includes/config/'.$file, $temporary.'/includes/config/'.$file);
    $web = ['server_files'=>'mudevs-s21','SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>$database,
        'SQL_PASSWORD_ENCRYPTION'=>'none','password_min_len'=>4,'password_max_len'=>10];
    $GLOBALS['season21SqlWeb'] = $web;
    $repository = new Repository($temporary.'/includes/config'); $repository->save('webengine', $web);
    $modes = new ServerModes($temporary, $repository, ['mudevs-s21'=>['name'=>'MUDevs S21','file'=>'mudevs-s21.tables.php','validate_password_storage'=>true]]);
    $metadata = static function(string $logical) use ($db): array {
        if (!in_array($logical, ['MuOnline','Me_MuOnline'], true)) throw new RuntimeException('Unexpected logical connection.');
        return $db->fetchAllOrFail("SELECT t.name AS table_name,c.name AS column_name,ty.name AS data_type,c.max_length AS max_length,c.is_nullable AS is_nullable,c.is_identity AS is_identity FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE s.name='dbo'");
    };
    $phase = 'native adapter validation';
    s21SqlCheck($modes->check('mudevs-s21', $metadata)['ok'], 'All MUDevs adapter fields validate against native SQL metadata.');
    $custom = $modes->load('mudevs-s21');
    s21SqlCheck(count($custom['character_class']) === 76, 'Native loader supplies the complete shared class catalog.');
    $phase = 'native keys and defaults';
    foreach (['CoinUser','VipUser'] as $username) {
        $db->executeOrFail('INSERT INTO dbo.MEMB_INFO(memb___id,memb__pwd,memb_name,sno__numb,bloc_code,ctl1_code,mail_addr) VALUES (?,?,?,?,?,?,?)',
            [$username,'S21pass!7',$username,'1111111111111','0','0',$username.'@fixture.invalid']);
        $db->executeOrFail('INSERT INTO dbo.MEMB_STAT(memb___id,ConnectStat) VALUES (?,0)', [$username]);
        $db->executeOrFail('INSERT INTO dbo.AccountCharacter(Id) VALUES (?)', [$username]);
        $db->executeOrFail('INSERT INTO dbo.CashShopData(AccountID) VALUES (?)', [$username]);
    }
    $account = $db->fetchOneOrFail('SELECT * FROM dbo.MEMB_INFO WHERE memb___id=?', ['CoinUser']);
    s21SqlCheck((int)$account['memb_guid'] > 0 && (int)$account['AccountLevel'] === 0, 'New accounts receive their vendor identity and VIP defaults.');
    $slots = $db->fetchOneOrFail('SELECT * FROM dbo.AccountCharacter WHERE Id=?', ['CoinUser']);
    s21SqlCheck((int)$slots['AccountIndex'] > 0, 'Account character records receive their identity automatically.');
    for ($slot=1; $slot<=10; $slot++) s21SqlCheck((int)$slots['CharacterIndex_'.$slot] === -1, 'Unused character identity retains the vendor sentinel: '.$slot);
    s21SqlReject(static function() use ($db) { $db->executeOrFail('INSERT INTO dbo.CashShopData(AccountID) VALUES (?)', ['CoinUser']); }, 'Native Cash Shop primary key rejects duplicate wallets.');
    $db->executeOrFail('INSERT INTO dbo.Character(AccountID,Name,Class,cLevel,Strength,Dexterity,Vitality,Energy,Leadership,LevelUpPoint,Money) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        ['CoinUser','S21Hero',255,1750,26,18,19,20,0,5,5000000]);
    $character = $db->fetchOneOrFail('SELECT * FROM dbo.Character WHERE Name=?', ['S21Hero']);
    s21SqlCheck((int)$character['CharacterIndex'] > 0 && (int)$character['PkLevel'] === 3, 'Characters receive their identity and PK defaults.');
    $db->executeOrFail('INSERT INTO dbo.MasterSkillTree(Name,CharacterIndex) VALUES (?,?)', ['S21Hero',$character['CharacterIndex']]);
    $db->executeOrFail('INSERT INTO dbo.EnhanceSkillTree(Name,CharacterIndex) VALUES (?,?)', ['S21Hero',$character['CharacterIndex']]);
    $db->executeOrFail('INSERT INTO dbo.Gens_Rank(Name,Family,CharacterIndex) VALUES (?,?,?)', ['S21Hero',1,$character['CharacterIndex']]);
    s21SqlReject(static function() use ($db,$character) { $db->executeOrFail('INSERT INTO dbo.MasterSkillTree(Name,CharacterIndex) VALUES (?,?)', ['OtherName',$character['CharacterIndex']]); }, 'Master tree primary key enforces the actual character identity.');
    $phase = 'native password encoding';
    $db->db->exec('CREATE TABLE dbo.Season21Passwords(Username varchar(10) PRIMARY KEY,PlainPassword varchar(10),Md5Password char(32),ShaPassword binary(32))');
    $db->executeOrFail('INSERT INTO dbo.Season21Passwords(Username) VALUES (?)', ['CodecUser']);
    foreach (['none'=>'PlainPassword','phpmd5'=>'Md5Password','sha256'=>'ShaPassword'] as $mode=>$column) {
        $codec = PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>$mode,'SQL_SHA256_SALT'=>'offline-fixture-salt']);
        $storage = $db->fetchOneOrFail("SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dbo' AND TABLE_NAME='Season21Passwords' AND COLUMN_NAME=?", [$column]);
        $codec->assertStorage($storage, 10);
        foreach (['S21pass!7','newP@ss8'] as $password) {
            $phase = 'native '.$mode.' password write';
            $encoded = $codec->sqlValue($password, 'CodecUser');
            $db->executeOrFail('UPDATE dbo.Season21Passwords SET '.s21SqlId($column).'='.$encoded['sql'].' WHERE Username=CAST(? AS varchar(10))', array_merge($encoded['params'], ['CodecUser']));
            $phase = 'native '.$mode.' password match';
            $match = $db->fetchOneOrFail('SELECT Username FROM dbo.Season21Passwords WHERE Username=CAST(? AS varchar(10)) AND '.s21SqlId($column).'='.$encoded['sql'], array_merge(['CodecUser'], $encoded['params']));
            s21SqlCheck(is_array($match), 'Native password writes and matching reads agree: '.$mode);
            $wrong = $codec->sqlValue('Wrong123', 'CodecUser');
            s21SqlCheck($db->fetchOneOrFail('SELECT Username FROM dbo.Season21Passwords WHERE Username=CAST(? AS varchar(10)) AND '.s21SqlId($column).'='.$wrong['sql'], array_merge(['CodecUser'], $wrong['params'])) === null, 'Native credentials reject the wrong password: '.$mode);
        }
    }
    $plainStorage = $db->fetchOneOrFail("SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='MEMB_INFO' AND COLUMN_NAME='memb__pwd'");
    PasswordCodec::fromConfig($web)->assertStorage($plainStorage, 10);
    s21SqlReject(static function() use ($plainStorage) { PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>'fixture'])->assertStorage($plainStorage); }, 'The supplied varchar(10) account schema cannot activate binary SHA256 credentials.');
    $phase = 'native mapped character services';
    $shopConfiguration = ['active'=>true,'vip_database'=>'Me_MuOnline','vip_table'=>'MEMB_INFO','vip_id_col'=>'memb___id',
        'vip_level_col'=>'AccountLevel','vip_expire_col'=>'AccountExpireDate','vip_user_id'=>'username','vips'=>[['level'=>3,'name'=>'Gold','days'=>30,'price'=>30]]];
    $editor = new PlayerEditor($db->db, $web, $shopConfiguration, [], $custom['character_class']);
    $progression = $editor->group('progression', 'CoinUser', 'S21Hero'); $input = [];
    foreach ($progression['fields'] as $key=>$definition) $input[$key] = (string)($progression['row'][$definition['column']] ?? 0);
    $input['level'] = '1751'; $input['resets'] = '31';
    $editor->save('CoinUser', 'S21Hero', 'progression', $input, $progression['version']);
    $edited = $db->fetchOneOrFail('SELECT cLevel,ResetCount FROM dbo.Character WHERE Name=?', ['S21Hero']);
    s21SqlCheck((int)$edited['cLevel'] === 1751 && (int)$edited['ResetCount'] === 31, 'Admin player edits use the MUDevs progression columns.');
    $db->db->exec('CREATE TABLE dbo.ZendaWeb_CHARACTER_ACTIONS(RequestID varchar(48) PRIMARY KEY,AccountID varchar(10),CharacterName varchar(10),Action varchar(20),NewName varchar(10),CreatedAt datetime)');
    $characterConfig = (new Repository($root.'/includes/config'))->json('characterpanel');
    foreach ($characterConfig['actions'] as &$action) { $action['credit_cost']=0; $action['reward_credits']=0; $action['zen_cost']=0; } unset($action);
    $characterConfig['actions']['reset']['active']=true; $characterConfig['actions']['reset']['required_level']=400;
    $panel = new CharacterPanel($db, $characterConfig, $custom['character_class'], $web);
    $request = bin2hex(random_bytes(24)); $panel->execute('CoinUser', (int)$account['memb_guid'], 'S21Hero', 'reset', [], $request);
    $reset = $db->fetchOneOrFail('SELECT cLevel,ResetCount FROM dbo.Character WHERE Name=?', ['S21Hero']);
    s21SqlCheck((int)$reset['cLevel'] === 1 && (int)$reset['ResetCount'] === 32, 'Character reset works on the vendor fixture and advances exactly once.');
    s21SqlReject(static function() use ($panel,$account,$request) { $panel->execute('CoinUser', (int)$account['memb_guid'], 'S21Hero', 'reset', [], $request); }, 'Character action replay does not reset a second time.');
    $phase = 'native payment reward destinations';
    $db->db->exec('CREATE TABLE dbo.'.s21SqlId(ZendaWeb_CREDITS_CONFIG).' (config_id int PRIMARY KEY,config_title varchar(50),config_database varchar(20),config_table varchar(128),config_credits_col varchar(128),config_user_col varchar(128),config_user_col_id varchar(20),config_checkonline int,config_display int)');
    $db->db->exec('CREATE TABLE dbo.'.s21SqlId(ZendaWeb_CREDITS_LOGS).' (log_id int IDENTITY PRIMARY KEY,log_config varchar(50),log_identifier varchar(320),log_credits int,log_transaction varchar(20),log_date int,log_inadmincp int,log_module varchar(50),log_ip varchar(45))');
    $db->db->exec('CREATE TABLE dbo.'.s21SqlId(ZendaWeb_VIPSHOP_ORDERS).' (order_id int IDENTITY PRIMARY KEY,order_token varchar(64) UNIQUE,user_id int,username varchar(10),product_type varchar(20),product_name varchar(100),credits_type varchar(50),credits_amount int,vip_level int,vip_days int,gateway varchar(20),status varchar(20),delivered bit,gateway_txn_id varchar(128),paid_at datetime,updated_at datetime)');
    $db->executeOrFail('INSERT INTO dbo.'.s21SqlId(ZendaWeb_CREDITS_CONFIG)." VALUES (1,'Fixture WCoin C','MuOnline','CashShopData','WCoinC','AccountID','username',0,1)");
    $shop = new VIPShop($db, $shopConfiguration);
    $coinToken = s21SqlOrder($db, (int)$account['memb_guid'], 'CoinUser', 'coins');
    $shop->completeVerifiedOrder($coinToken, 'offline-coin-transaction', 'test');
    $shop->completeVerifiedOrder($coinToken, 'offline-coin-transaction', 'test');
    $wallet = $db->fetchOneOrFail('SELECT WCoinC FROM dbo.CashShopData WHERE AccountID=?', ['CoinUser']);
    $logs = $db->fetchOneOrFail('SELECT COUNT(*) AS credits FROM dbo.'.s21SqlId(ZendaWeb_CREDITS_LOGS).' WHERE log_identifier=?', ['CoinUser']);
    s21SqlCheck((int)$wallet['WCoinC'] === 1000 && (int)$logs['credits'] === 1, 'Native paid order credits MUDevs WCoin and its ledger once.');
    $otherToken = s21SqlOrder($db, (int)$account['memb_guid'], 'CoinUser', 'coins');
    s21SqlReject(static function() use ($shop,$otherToken) { $shop->completeVerifiedOrder($otherToken, 'offline-coin-transaction', 'test'); }, 'A provider transaction cannot deliver another order.');
    $vipAccount = $db->fetchOneOrFail('SELECT memb_guid FROM dbo.MEMB_INFO WHERE memb___id=?', ['VipUser']);
    $vipToken = s21SqlOrder($db, (int)$vipAccount['memb_guid'], 'VipUser', 'vip');
    $shop->completeVerifiedOrder($vipToken, 'offline-vip-transaction', 'test');
    $vip = $db->fetchOneOrFail('SELECT AccountLevel,AccountExpireDate FROM dbo.MEMB_INFO WHERE memb___id=?', ['VipUser']);
    s21SqlCheck((int)$vip['AccountLevel'] === 3 && abs(strtotime($vip['AccountExpireDate'])-time()-30*86400) < 65, 'Native paid VIP uses MUDevs account level and expiration.');
    $shop->completeVerifiedOrder($vipToken, 'offline-vip-transaction', 'test');
    $vipDuplicate = $db->fetchOneOrFail('SELECT AccountExpireDate FROM dbo.MEMB_INFO WHERE memb___id=?', ['VipUser']);
    s21SqlCheck($vipDuplicate['AccountExpireDate'] === $vip['AccountExpireDate'], 'Duplicate VIP payment does not extend membership again.');
    $phase = 'verify test boundaries';
    s21SqlCheck($database !== $connection['SQL_DB_NAME'] && $database !== ($connection['SQL_DB_2_NAME'] ?? ''), 'Every operation stayed in the generated test database.');
} catch (Throwable $error) {
    $failure = $phase.': '.($error instanceof PDOException ? 'Native SQL operation failed.' : $error->getMessage());
    if ($db && strpos($phase, 'sha256 password') !== false) {
        // Synthetic diagnostic only: no configured account or password enters this probe.
        try {
            $probe = $db->db->prepare('UPDATE dbo.Season21Passwords SET ShaPassword=CONVERT(binary(32), CAST(? AS varchar(66)), 1) WHERE Username=?');
            $probe->execute(['0x'.hash('sha256', 'OfflineProbe'),'CodecUser']);
            $probe->closeCursor();
        } catch (PDOException $diagnostic) {
            $failure .= ' Synthetic conversion diagnostic: '.($diagnostic->errorInfo[0] ?? 'unknown').' '.($diagnostic->errorInfo[1] ?? 'unknown').' '.($diagnostic->errorInfo[2] ?? '');
        }
        $hex = hash('sha256', 'OfflineProbe');
        $probes = [
            'literal-owner'=>['UPDATE dbo.Season21Passwords SET ShaPassword=CONVERT(binary(32),CAST(? AS varchar(66)),1) WHERE Username=\'CodecUser\'', ['0x'.$hex]],
            'declare'=>['DECLARE @h varchar(66)=?; UPDATE dbo.Season21Passwords SET ShaPassword=CONVERT(binary(32),@h,1) WHERE Username=?', ['0x'.$hex,'CodecUser']],
            'cte'=>['WITH h AS (SELECT CAST(? AS varchar(66)) AS hash) UPDATE p SET ShaPassword=CONVERT(binary(32),h.hash,1) FROM dbo.Season21Passwords p CROSS JOIN h WHERE Username=?', ['0x'.$hex,'CodecUser']],
            'split'=>['UPDATE dbo.Season21Passwords SET ShaPassword=CONVERT(binary(32),CAST(? AS varchar(32))+CAST(? AS varchar(32)),2) WHERE Username=?', [substr($hex,0,32),substr($hex,32),'CodecUser']],
            'hashbytes'=>["UPDATE dbo.Season21Passwords SET ShaPassword=HASHBYTES('SHA2_256',CAST(? AS varchar(max))) WHERE Username=?", ['OfflineProbe','CodecUser']],
        ];
        foreach ($probes as $name=>$probe) {
            try {
                $statement = $db->db->prepare($probe[0]); $statement->execute($probe[1]); $statement->closeCursor();
                $failure .= ' '.$name.'=PASS';
            } catch (PDOException $diagnostic) { $failure .= ' '.$name.'='.($diagnostic->errorInfo[0] ?? 'unknown'); }
        }
    }
} finally {
    if ($created && $server) {
        try {
            if ($db && $db->db->inTransaction()) { try { $db->db->rollBack(); } catch (Throwable $rolledBack) {} }
            $quoted = s21SqlDatabase($database, $connection);
            $marker = $server->fetchOneOrFail('SELECT CAST(value AS varchar(128)) AS guard FROM '.$quoted.".sys.extended_properties WHERE class=0 AND name='WebEngineSeason21SqlTest'");
            if (!is_array($marker) || !hash_equals($guard, (string)$marker['guard'])) throw new RuntimeException('Disposable database ownership marker does not match; refusing cleanup.');
            $server->db->exec('USE [master]');
            $server->db->exec('ALTER DATABASE '.$quoted.' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
            $server->db->exec('DROP DATABASE '.$quoted);
        } catch (Throwable $cleanup) {
            $failure = ($failure ? $failure.' ' : '').'Cleanup refused or failed for '.$database.'.';
        }
    }
    $cleanDir = static function(string $dir) use(&$cleanDir): void {
        foreach(scandir($dir) ?: [] as $entry) {
            if($entry === '.' || $entry === '..') continue;
            $path = $dir . '/' . $entry;
            is_dir($path) ? $cleanDir($path) : unlink($path);
        }
        rmdir($dir);
    };
    if (is_dir($temporary)) $cleanDir($temporary);
}
if ($failure !== null) { fwrite(STDERR, 'FAIL: '.$failure.PHP_EOL); exit(1); }
echo 'PASS: '.$checks.' native Season 21 MSSQL checks; guarded disposable database removed; no live reward or configuration writes.'.PHP_EOL;
