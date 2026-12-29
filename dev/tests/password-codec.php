<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Admin\PlayerEditor;
$checks=0;
function passwordCheck(bool $ok,string $label):void { global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks; }
function passwordDenied(callable $action,string $label):void { try{$action();}catch(DomainException $error){passwordCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label); }
foreach(['_TBL_MI_'=>'FixtureAccounts','_CLMN_MEMBID_'=>'Id','_CLMN_USERNM_'=>'Username','_CLMN_PASSWD_'=>'Password','_CLMN_MEMBNAME_'=>'DisplayName','_CLMN_SNONUMBER_'=>'Serial','_CLMN_EMAIL_'=>'Email','_CLMN_BLOCCODE_'=>'Blocked','_CLMN_CTLCODE_'=>'Control','_TBL_MS_'=>'FixtureOnline','_CLMN_MS_MEMBID_'=>'OnlineAccount','_CLMN_CONNSTAT_'=>'Connected','ZendaWeb_REGISTER_ACCOUNT'=>'FixtureVerification'] as $key=>$value)define($key,$value);
$GLOBALS['passwordConfig']=['username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>32];
function config($key,$return=false){return $GLOBALS['passwordConfig'][$key]??null;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function lang($key,$return=false){return $key;}
function loadConfigurations($module){return ['verify_email'=>false,'send_welcome_email'=>false,'automatic_login'=>false];}
function message(...$args){}
function redirect(...$args){}
function Decode($value){return base64_decode($value);}
class Connection { public static function Database($name){return $GLOBALS['passwordDb'];} }

/** Models credential storage and SQL boundaries; it never opens a real database. */
final class PasswordMemoryDb
{
    public array $accounts=[],$reads=[],$writes=[];
    public ?array $verification=null;
    public bool $failRead=false,$failWrite=false,$failCommit=false,$online=false;
    public int $transactions=0,$commits=0,$rollbacks=0;
    public function query_fetch($sql,$args=[]){
        $this->reads[]=[$sql,$args];if($this->failRead)return false;
        return array_values(array_filter($this->accounts,static fn($row)=>strcasecmp($row['Username'],(string)$args[0])===0));
    }
    public function query_fetch_single($sql,$args=[]){
        $this->reads[]=[$sql,$args];if($this->failRead)return null;
        if(strpos($sql,'FixtureVerification')!==false)return $this->verification;
        if(strpos($sql,'FixtureOnline')!==false)return $this->online?['Connected'=>1]:null;
        if(strpos($sql,'AND Password = ')!==false){foreach($this->accounts as $row)if((string)$row['Id']===(string)$args[0]&&hash_equals($row['Password'],self::storedValue($sql,array_slice($args,1))))return ['Id'=>$row['Id']];return null;}
        foreach($this->accounts as $row)if(strcasecmp($row['Username'],(string)$args[0])===0)return $row;
        return null;
    }
    public function fetchOneOrFail($sql,$args=[]){if($this->failRead)throw new RuntimeException('Injected database read failure');return $this->query_fetch_single($sql,$args);}
    public static function storedValue(string $sql,array $args):string {
        if(strpos($sql,'fn_md5')!==false)return 'wz:'.$args[0].':'.$args[1];
        if(strpos($sql,'CONVERT(binary(32)')!==false)return hex2bin((string)$args[0].(string)($args[1]??''));
        return (string)$args[0];
    }
    public function query($sql,$args=[]){
        if($this->failWrite)return false;$this->writes[]=[$sql,$args];
        if(strpos($sql,'INSERT INTO FixtureAccounts')===0){$offset=strpos($sql,'fn_md5')!==false?3:(strpos($sql,'CONVERT(binary(32)')!==false?3:2);$this->accounts[]=['Id'=>count($this->accounts)+1,'Username'=>$args[0],'Password'=>self::storedValue($sql,array_slice($args,1)),'Email'=>$args[$offset+2]];}
        if(strpos($sql,'UPDATE FixtureAccounts')===0){$offset=strpos($sql,'fn_md5')!==false?2:(strpos($sql,'CONVERT(binary(32)')!==false?2:1);foreach($this->accounts as &$row)if((string)$row['Id']===(string)$args[$offset]&&$row['Username']===$args[$offset+1])$row['Password']=self::storedValue($sql,$args);unset($row);}
        return true;
    }
    public function transaction(callable $operation){$before=$this->accounts;++$this->transactions;try{$result=$operation($this);if($this->failCommit)throw new RuntimeException('Injected commit failure');++$this->commits;return $result;}catch(Throwable $error){$this->accounts=$before;++$this->rollbacks;throw $error;}}
}

passwordCheck(PasswordCodec::fromConfig([])->mode()==='none','Old plaintext installations retain their format');
passwordCheck(PasswordCodec::fromConfig(['SQL_ENABLE_MD5'=>true])->mode()==='wzmd5','Legacy MD5 remains Webzen MD5');
passwordCheck(PasswordCodec::fromConfig(['SQL_ENABLE_MD5'=>true,'SQL_PASSWORD_ENCRYPTION'=>'none'])->mode()==='none','Explicit mode overrides the legacy flag');
foreach(['',false,[], 'bcrypt','sha256;DROP TABLE'] as $bad)passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>$bad]),'Unknown modes fail closed');
passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256']),'SHA256 requires a configured salt');
passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>"bad\0salt"]),'NUL salts rejected');
$h=hash('sha256','Päss!wordPlayerfixture-salt');
$value=PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>'fixture-salt'])->sqlValue('Päss!word','Player');
passwordCheck($value===['sql'=>'CONVERT(binary(32), CAST(? AS varchar(32)) + CAST(? AS varchar(32)), 2)','params'=>[substr($h,0,32),substr($h,32)]],'SHA256 matches upstream bytes and declares hex input type for ODBC');
passwordCheck(strpos($value['sql'],'fixture-salt')===false,'Hash expression never interpolates secrets');
PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>'fixture-salt'])->assertStorage(['DATA_TYPE'=>'binary','CHARACTER_MAXIMUM_LENGTH'=>32]);passwordCheck(true,'SHA256 binary32 storage is supported');
passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>'fixture-salt'])->assertStorage(['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>64]),'SHA256 cannot be enabled against a text password column');
passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'phpmd5'])->assertStorage(['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>10]),'PHP MD5 cannot be truncated into a legacy varchar10 column');
passwordDenied(fn()=>PasswordCodec::fromConfig([])->assertStorage(['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>10],32),'Plaintext limits cannot exceed the account column capacity');
passwordDenied(fn()=>PasswordCodec::fromConfig(['SQL_ENABLE_MD5'=>true])->assertStorage(['DATA_TYPE'=>'binary','CHARACTER_MAXIMUM_LENGTH'=>32]),'Fixed binary padding cannot silently change Webzen MD5 storage');

foreach(['none','wzmd5','phpmd5','sha256'] as $mode){
    $GLOBALS['passwordConfig']=array_replace($GLOBALS['passwordConfig'],['SQL_PASSWORD_ENCRYPTION'=>$mode,'SQL_SHA256_SALT'=>'fixture-salt']);
    $db=new PasswordMemoryDb();$GLOBALS['passwordDb']=$db;$account=new Account();
    $account->registerAccount('Player','S3cr!et','S3cr!et','player@example.test');
    passwordCheck(count($db->accounts)===1&&$db->commits===1,'Registration commits '.$mode.' credentials');
    passwordCheck(strpos($db->reads[count($db->reads)-1][0],'UPDLOCK,HOLDLOCK')!==false,'Registration absence check is serialized for '.$mode);
    passwordCheck($account->validateUser('player','S3cr!et')===true,'Login uses the stored account spelling for '.$mode);
    passwordCheck($account->validateUser('Player','WrongSecret')===false,'Wrong password rejected for '.$mode);
    passwordCheck($account->changePassword(1,'Player','N3w!secret')===true&&$account->validateUser('Player','N3w!secret')===true,'Password change and login share '.$mode.' codec');
    $before=$db->accounts;$account->changePassword(999,'Player','N3w!secret');passwordCheck($db->accounts===$before,'Password change binds account ID for '.$mode);
    $db->verification=['registration_account'=>'Verify','registration_password'=>base64_encode('V3r!secret'),'registration_email'=>'verify@example.test'];
    $account->verifyRegistrationProcess('Verify','fixture-key');passwordCheck($account->validateUser('Verify','V3r!secret')===true,'Verified signup uses '.$mode.' codec');
    $before=$db->accounts;try{$account->verifyRegistrationProcess('Verify','fixture-key');throw new LogicException('Duplicate expected');}catch(Exception $error){if($error instanceof LogicException)throw $error;}
    passwordCheck($db->accounts===$before,'Repeated verification cannot create duplicate '.$mode.' account');
    $db->accounts[]=$db->accounts[0];$readCount=count($db->reads);passwordCheck($account->validateUser('Player','N3w!secret')===false&&count($db->reads)===$readCount+1,'Ambiguous username rejected before password comparison for '.$mode);
    array_pop($db->accounts);$db->failRead=true;passwordCheck($account->validateUser('Player','N3w!secret')===false,'Database read failures cannot authenticate for '.$mode);$db->failRead=false;
    $db->failWrite=true;$before=$db->accounts;try{$account->registerAccount('Failed','S3cr!et','S3cr!et','failed@example.test');throw new LogicException('Failure expected');}catch(Exception $error){if($error instanceof LogicException)throw $error;}
    passwordCheck($db->accounts===$before&&$db->rollbacks>0,'Failed registration writes roll back for '.$mode);
}
$db=new PasswordMemoryDb();$GLOBALS['passwordDb']=$db;$GLOBALS['passwordConfig']['SQL_PASSWORD_ENCRYPTION']='none';$common=new common();$db->online=true;
// The offline proof resolves its identifiers from the authority in force and
// brackets them, so a mapping constant name can never reach the SQL.
passwordCheck($common->accountOnline('Player')===true&&strpos(end($db->reads)[0],'[OnlineAccount] = ?')!==false,'Online checks use the mapped online account column');
$GLOBALS['passwordConfig']['SQL_PASSWORD_ENCRYPTION']='sha256';unset($GLOBALS['passwordConfig']['SQL_SHA256_SALT']);passwordDenied(fn()=>new Account(),'Missing SHA256 salt blocks account writes before database use');

final class PasswordPdo
{
    public array $accounts=[['Id'=>1,'Username'=>'Player','Password'=>'old']];public array $writes=[];public bool $active=false,$failWrite=false;public int $rollbacks=0;
    private array $before=[];
    public function prepare($sql){return new PasswordStatement($this,$sql);}
    public function beginTransaction(){$this->before=$this->accounts;$this->active=true;return true;}
    public function commit(){$this->active=false;return true;}
    public function inTransaction(){return $this->active;}
    public function rollBack(){$this->accounts=$this->before;$this->active=false;++$this->rollbacks;return true;}
    public function execute(string $sql,array $args):array{
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){$rows=[];if($args[1]==='FixtureAccounts')foreach(['Id','Username','Password'] as $column)$rows[]=['COLUMN_NAME'=>$column,'DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>128,'IS_NULLABLE'=>'NO'];return $rows;}
        if(strpos($sql,'FixtureOnline')!==false)return [['online'=>0]];
        if(strpos($sql,'SELECT ')===0)return $this->accounts;
        if($this->failWrite)throw new RuntimeException('Injected write failure');$this->writes[]=[$sql,$args];$id=$args[count($args)-1];foreach($this->accounts as &$row)if((string)$row['Id']===(string)$id)$row['Password']=PasswordMemoryDb::storedValue($sql,$args);unset($row);return [];
    }
}
final class PasswordStatement
{
    private PasswordPdo $pdo;private string $sql;private array $rows=[];
    public function __construct(PasswordPdo $pdo,string $sql){$this->pdo=$pdo;$this->sql=$sql;}
    public function execute(array $args):bool{$this->rows=$this->pdo->execute($this->sql,$args);return true;}
    public function fetchAll($style):array{return $this->rows;}
    public function closeCursor():void{}
}
foreach(['none','wzmd5','phpmd5','sha256'] as $mode){
    $pdo=new PasswordPdo();$cfg=['SQL_PASSWORD_ENCRYPTION'=>$mode,'SQL_SHA256_SALT'=>'fixture-salt','password_max_len'=>32,'SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'Accounts'];
    $editor=new PlayerEditor($pdo,$cfg,[],[],[]);$editor->password('player','N3w!secret');
    $encoded=PasswordCodec::fromConfig($cfg)->sqlValue('N3w!secret','Player');passwordCheck($pdo->accounts[0]['Password']===PasswordMemoryDb::storedValue($encoded['sql'],$encoded['params']),'Admin reset matches '.$mode.' canonical account encoding');
    passwordCheck(strpos($pdo->writes[0][0],'WHERE [Id]=?')!==false,'Admin resets target the account ID for '.$mode);
    if($mode==='wzmd5')passwordCheck(strpos($pdo->writes[0][0],'[Accounts].[dbo].[fn_md5]')!==false,'Webzen hash function follows the separate account database');
    $pdo->accounts[]=$pdo->accounts[0];$writes=count($pdo->writes);passwordDenied(fn()=>$editor->password('Player','N3w!secret'),'Ambiguous Admin reset rejected');passwordCheck(count($pdo->writes)===$writes,'Ambiguous Admin resets do not write');
}

$directory=__DIR__.'/runtime-password-'.bin2hex(random_bytes(5));mkdir($directory);$prior=getenv('WEBENGINE_SQL_SHA256_SALT');
try{
    file_put_contents($directory.'/webengine.json',json_encode(['SQL_PASSWORD_ENCRYPTION'=>'sha256','SQL_SHA256_SALT'=>'stored-salt','SQL_ENABLE_MD5'=>true]));
    putenv('WEBENGINE_SQL_SHA256_SALT=external-fixture-salt');$repo=new Repository($directory);
    passwordCheck($repo->legacy()['SQL_SHA256_SALT']==='external-fixture-salt','External salt overrides stored config');
    $repo->patchLegacy(['SQL_SHA256_SALT'=>'attempted-overwrite','website_title'=>'Fixture']);
    $stored=$repo->json('webengine');passwordCheck($stored['SQL_SHA256_SALT']==='stored-salt'&&$stored['SQL_ENABLE_MD5']===true,'Saving does not persist external salt or migrate the legacy flag');
}finally{
    putenv($prior===false?'WEBENGINE_SQL_SHA256_SALT':'WEBENGINE_SQL_SHA256_SALT='.$prior);
    $resolved=realpath($directory);$parent=realpath(__DIR__);if($resolved===false||strpos($resolved,$parent.DIRECTORY_SEPARATOR)!==0)throw new RuntimeException('Unsafe fixture cleanup.');
    foreach(['webengine.json','webengine.json.lock'] as $file)if(is_file($resolved.DIRECTORY_SEPARATOR.$file))unlink($resolved.DIRECTORY_SEPARATOR.$file);if(is_dir($resolved.DIRECTORY_SEPARATOR.'private')){foreach(new DirectoryIterator($resolved.DIRECTORY_SEPARATOR.'private') as $entry)if(!$entry->isDot()&&$entry->isFile())unlink($entry->getPathname());rmdir($resolved.DIRECTORY_SEPARATOR.'private');}rmdir($resolved);}
echo "PASS: $checks password format, credential flow, duplicate identity and secret configuration checks. No live database writes.\n";
