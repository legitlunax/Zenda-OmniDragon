<?php
declare(strict_types=1);
/** Existing password/common logic, login adapter and real PHP sessions over owned SQLite state. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
if (($argv[1] ?? '')==='') {
    $total=0;
    foreach (['none','phpmd5'] as $mode) {
        $process=proc_open([PHP_BINARY,__FILE__,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start login mode.');
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
        if ($status!==0 || $err!=='' || !preg_match('/PASS: (\d+) login checks/', $out,$match)) throw new RuntimeException($mode.': '.$out.$err);
        $total+=(int)$match[1];
    }
    echo 'PASS: '.$total." login checks across two credential modes. Owned SQLite/session files; no installed SQL, HTTP or mail.\n"; exit;
}
$mode=(string)$argv[1];
if (!in_array($mode,['none','phpmd5'],true)) throw new RuntimeException('Unknown password mode.');
require_once $root.'/includes/classes/class.validator.php';
require_once $root.'/includes/classes/class.common.php';
require_once $root.'/includes/classes/class.login.php';
use WebEngine\Backend\Account\LegacyLoginRepository;
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\LoginException;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Security\AdminElevation;
function config($key,$return=true) { return ['username_min_len'=>1,'username_max_len'=>10,'password_min_len'=>1,'password_max_len'=>10][$key] ?? null; }
function check_value($value) { return $value!==null && $value!=='' && $value!==false; }
function lang($key,$return=true) { return $key; }
function langf($key,$args) { return $key; }
function mconfig($key) { return $key==='max_login_attempts'?3:null; }
function message($type,$text): void { $GLOBALS['loginMessages'][]=[$type,$text]; }
function redirect(...$args): void { $GLOBALS['loginRedirects'][]=$args; }
function canAccessAdminCP($name): bool { return $GLOBALS['loginAdmin'] ?? false; }
foreach (['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_MEMBID_'=>'Id','_CLMN_PASSWD_'=>'Pass','ZendaWeb_FLA'=>'FailedLogins'] as $key=>$value) define($key,$value);
final class LoginFixtureDatabase
{
    public PDO $db;
    public array $queries=[];
    public function __construct() { $this->db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
    public function query_fetch($sql,$args=[]): ?array {
        $this->queries[]=[$sql,$args];
        $sql=preg_replace('/^SELECT TOP 2 /','SELECT ',$sql);
        $statement=$this->db->prepare($sql); $statement->execute($args);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: null;
    }
    public function query_fetch_single($sql,$args=[]): ?array { return $this->query_fetch($sql,$args)[0] ?? null; }
    public function query($sql,$args=[]): bool { $this->queries[]=[$sql,$args]; $statement=$this->db->prepare($sql); return $statement->execute($args); }
}
final class LoginFixtureCommon extends common
{
    public function __construct(LoginFixtureDatabase $database,PasswordCodec $codec) { $this->memuonline=$database; $this->_passwordCodec=$codec; }
}
$checks=0;
$check=static function (bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException($label); ++$checks; };
$temporary=sys_get_temp_dir().'/omni-login-'.bin2hex(random_bytes(8)); mkdir($temporary,0700);
try {
    $database=new LoginFixtureDatabase(); $pdo=$database->db;
    $pdo->exec('CREATE TABLE Logins (Id INT, Login TEXT COLLATE NOCASE, Pass TEXT, PrivateField TEXT)');
    $pdo->exec('CREATE TABLE FailedLogins (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, ip_address TEXT, unlock_timestamp INT, failed_attempts INT, timestamp INT)');
    $password='TestPass9'; $stored=$mode==='phpmd5'?md5($password):$password;
    $pdo->prepare('INSERT INTO Logins VALUES (?,?,?,?)')->execute([7,'Player',$stored,'private']);
    $accounts=new LoginFixtureCommon($database,PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>$mode],false));
    $credentials=new LoginCredentials(new LegacyLoginRepository($accounts));
    $numericPassword=$mode==='phpmd5'?md5('5678'):'5678';
    $pdo->prepare('INSERT INTO Logins VALUES (?,?,?,?)')->execute([9,'1234',$numericPassword,'private']);
    $check($credentials->verify(1234,5678)===['id'=>9,'username'=>'1234'],'Numeric scalar credentials retain legacy account auto-login coercion.');
    $principal=$credentials->verify('player',$password);
    $check($principal===['id'=>7,'username'=>'Player'],'Existing codec verifies credentials and returns canonical identity only.');
    $check($credentials->verify('Player','Wrong9')===null,'Wrong password does not produce a principal.');
    foreach ([['', $password],['Player',[]],['Missing',$password]] as $input) {
        $error=null; try { $credentials->verify($input[0],$input[1]); } catch (LoginException $caught) { $error=$caught; }
        $check($error!==null,'Missing identity or invalid input fails before session creation.');
    }
    $pdo->prepare('INSERT INTO Logins VALUES (?,?,?,?)')->execute([8,'Player',$stored,'other']);
    $check($credentials->verify('Player',$password)===null,'Ambiguous usernames cannot authenticate.');
    $pdo->exec('DELETE FROM Logins WHERE Id=8');
    $error=null; try { Session::authenticate(7,'Player',false); } catch (LogicException $caught) { $error=$caught; }
    $check($error!==null,'Session establishment requires an active PHP session.');

    $_SERVER['REMOTE_ADDR']='127.0.0.1';
    Session::start($_SERVER,$temporary,['persistent_session_days'=>1]);
    $_SESSION['csrf_token']='old-csrf';
    $_SESSION['admincp_verified_at']=time(); $_SESSION['admincp_verified_user']='PreviousAdmin';
    $_SESSION['admincp_bound_ip']='old-ip'; $_SESSION['admincp_rotated']=true;
    $before=$_SESSION; $oldId=session_id();
    $reflection=new ReflectionClass(login::class);
    $facade=$reflection->newInstanceWithoutConstructor(); $facade->common=$accounts; $facade->me=$database;
    $settings=$reflection->getProperty('_config'); $settings->setAccessible(true);
    $settings->setValue($facade,['max_login_attempts'=>3,'failed_login_timeout'=>15]);
    $GLOBALS['loginMessages']=[]; $GLOBALS['loginRedirects']=[];
    $facade->validateLogin('Player','Wrong9');
    $check($_SESSION===$before && session_id()===$oldId,'Failed login does not alter session identity or CSRF.');
    $check($facade->checkFailedLogins('127.0.0.1')===1 && count($GLOBALS['loginMessages'])===2,'Failed login records the attempt and retains error/warning responses.');
    $facade->validateLogin('player',$password);
    $check(session_id()!==$oldId && $_SESSION['csrf_token']!=='old-csrf' && strlen($_SESSION['csrf_token'])===64,'Successful login rotates session ID and CSRF token.');
    $check($_SESSION['valid'] && $_SESSION['userid']===7 && $_SESSION['username']==='Player','Existing login adapter uses the verified canonical principal.');
    $check(!AdminElevation::valid($_SESSION) && !isset($_SESSION['admincp_bound_ip'],$_SESSION['admincp_rotated']),'Ordinary login clears previous administrative elevation and binding.');
    $check($facade->checkFailedLogins('127.0.0.1')===null && end($GLOBALS['loginRedirects'])===[1,'usercp/'],'Success resets failed attempts and preserves the destination.');
    $check($_SESSION['session_cookie_lifetime']===86400,'Persistent-session policy is retained.');
    $GLOBALS['loginAdmin']=true; $normalId=session_id();
    $facade->validateLogin('Player',$password);
    $check(AdminElevation::valid($_SESSION) && $_SESSION['admincp_verified_user']==='Player' && session_id()!==$normalId,'Fresh administrator password login grants elevation after ID rotation.');
    // Lockout must run before another password query, including a correct password.
    for ($i=0;$i<3;$i++) $facade->validateLogin('Player','Wrong9');
    $queryCount=count($database->queries); $sessionBeforeLockout=$_SESSION; $denied=null;
    try { $facade->validateLogin('Player',$password); } catch (Exception $caught) { $denied=$caught; }
    $newQueries=array_slice($database->queries,$queryCount);
    $credentialQueries=array_filter($newQueries,static function ($query): bool { return strpos($query[0],'FROM Logins')!==false; });
    $check($denied!==null && $denied->getMessage()==='error_3' && $credentialQueries===[],'IP lockout rejects even valid credentials before account lookup.');
    $check($_SESSION===$sessionBeforeLockout,'Lockout cannot change the current session.');
    $facade->logout();
    $check($_SESSION===[] && session_status()!==PHP_SESSION_ACTIVE && end($GLOBALS['loginRedirects'])===[],'Existing logout destroys session authentication and keeps its redirect.');
    echo 'PASS: '.$checks." login checks.\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) Session::destroy();
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($temporary);
}
