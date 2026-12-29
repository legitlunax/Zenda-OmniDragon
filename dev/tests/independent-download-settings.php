<?php
declare(strict_types=1);
/** Clean-package proof of the actual production download-settings route and writer. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--worker') {
    $root=dirname(__DIR__,2);
    $package=sys_get_temp_dir().'/omni-clean-package-'.bin2hex(random_bytes(8));
    mkdir($package,0700);
    $files=require $root.'/native/sources.php';
    try {
        foreach ($files as $file) {
            $target=$package.'/'.$file;
            if (!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
            if (!copy($root.'/'.$file,$target)) throw new RuntimeException('Cannot copy package dependency.');
        }
        mkdir($package.'/native',0700);
        copy($root.'/native/bootstrap.php',$package.'/native/bootstrap.php');
        copy($root.'/native/sources.php',$package.'/native/sources.php');
        copy(__FILE__,$package.'/check.php');
        $process=proc_open([PHP_BINARY,$package.'/check.php','--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$package,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start clean package.');
        fclose($pipes[0]); $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
        if ($status!==0 || $errors!=='' || !preg_match('/PASS: [1-9][0-9]* clean-package checks/', $output)) throw new RuntimeException($output.$errors);
        echo $output;
    } finally {
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
        rmdir($package);
    }
    exit;
}
if (!is_file(__DIR__.'/includes/backend/src/Modules/DownloadSettingsRoutes.php')) throw new RuntimeException('Worker requires the owned clean package.');
// The same bounded production loader is used by the native public entry.
require __DIR__.'/native/bootstrap.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Account\SqlLoginRepository;
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\SqlLoginAttempts;
use WebEngine\Backend\Modules\LoginRoutes;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Security\AdminElevation;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Modules\DownloadSettingsRoutes;
use WebEngine\Backend\Omniversal\DownloadSettings;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\Logger;
$checks=0;
$check=static function (bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException($label); ++$checks; };
mkdir(__DIR__.'/state',0700);
$config=new Repository(__DIR__.'/state');
$config->save('webengine',['admins'=>['Owner'=>100,'Staff'=>50]]);
mkdir(__DIR__.'/state/modules',0700);
$loginXml='<settings><active>1</active><max_login_attempts>3</max_login_attempts><failed_login_timeout>15</failed_login_timeout></settings>';
file_put_contents(__DIR__.'/state/modules/login.xml',$loginXml);
$identity=new SessionIdentity($config);
$router=new Router(); $resolved=0;
$factory=static function () use ($config,&$resolved): DownloadSettings {
    ++$resolved;
    return new DownloadSettings($config,new Logger(__DIR__.'/state/audit.log'),__DIR__.'/state/downloads.xml');
};
DownloadSettingsRoutes::register($router,$identity,$config,$factory);
$dispatch=static function (Request $request) use ($router,$identity) { return $router->dispatch($request,[$identity,'guard']); };
$session=static function (string $user='Owner'): array { return ['valid'=>true,'userid'=>1,'username'=>$user,'timeout'=>time(),
    'csrf_token'=>'owned-test-csrf','admincp_rotated'=>true,'admincp_bound_ip'=>'127.0.0.1',
    'admincp_verified_at'=>time(),'admincp_verified_user'=>$user]; };
$reject=static function (Request $request,int $status) use ($dispatch,$check,&$resolved): void {
    $before=$resolved;
    try { $dispatch($request); $check(false,'Request must reject.'); }
    catch (Exception $error) { $check($error->status===$status,'Expected denial status.'); }
    $check($resolved===$before,'Denial precedes service resolution.');
};
$_SESSION=[]; $reject(new Request('GET','/admin/download-settings'),401);
$_SESSION=$session('Staff'); $reject(new Request('GET','/admin/download-settings'),403);
$_SESSION=$session(); $_SESSION['admincp_verified_at']=time()-(AdminElevation::LIFETIME+1); $reject(new Request('GET','/admin/download-settings'),403);
$_SESSION=$session(); $_SESSION['admincp_bound_ip']='127.0.0.2'; $reject(new Request('GET','/admin/download-settings'),401);
// Real credential lookup from an owned database, followed by the production session transition.
// The adapter translates SQL Server TOP syntax only; it is not a second verifier.
$database=new class {
    public PDO $db;
    public array $queries=[];
    public bool $failWrites=false;
    public function __construct() { $this->db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
    public function query_fetch($sql,$args=[]) {
        $this->queries[]=[$sql,$args];
        $statement=$this->db->prepare(preg_replace('/^SELECT TOP 2 /','SELECT ',$sql));
        $statement->execute($args); return $statement->fetchAll(PDO::FETCH_ASSOC) ?: null;
    }
    public function query_fetch_single($sql,$args=[]) { return $this->query_fetch($sql,$args)[0] ?? null; }
    public function query($sql,$args=[]) {
        $this->queries[]=[$sql,$args];
        if ($this->failWrites) return false;
        $statement=$this->db->prepare($sql); return $statement->execute($args);
    }
};
$database->db->exec('CREATE TABLE ReviewedAccounts (Identity INT, Login TEXT COLLATE NOCASE, Password TEXT)');
$database->db->exec('CREATE TABLE FailedLogins (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, ip_address TEXT, unlock_timestamp INT, failed_attempts INT, timestamp INT)');
$database->db->prepare('INSERT INTO ReviewedAccounts VALUES (?,?,?)')->execute([7,'Owner','Synthetic9']);
$mapping=['_TBL_MI_'=>'ReviewedAccounts','_CLMN_MEMBID_'=>'Identity','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Password'];
$credentials=new LoginCredentials(new SqlLoginRepository($database,PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'none'],false),$mapping,
    ['case_sensitive_password'=>false,'website_account_identity'=>false]));
$attempts=new SqlLoginAttempts($database,'FailedLogins',3,15);
LoginRoutes::register($router,$identity,$config,$credentials,$attempts,new RateLimiter(__DIR__.'/state/limits'));
$_SESSION=[];
Session::start(['HTTP_HOST'=>'fixture.invalid','REMOTE_ADDR'=>'127.0.0.1'],__DIR__.'/state');
$anonymousId=session_id();
$initial=$dispatch(new Request('GET','/session'))->payload['data'];
$check($initial['user']===null && strlen($initial['csrf_token'])===64,'Anonymous session endpoint supplies the login CSRF token.');
$token=$initial['csrf_token'];
$login=static function ($name,$password,string $ip='127.0.0.1') use ($dispatch) {
    return $dispatch(new Request('POST','/login',['username'=>$name,'password'=>$password],['x-csrf-token'=>$_SESSION['csrf_token']],[],$ip));
};
$accountReads=static function () use ($database): int {
    return count(array_filter($database->queries,static function ($query): bool { return strpos($query[0],'FROM [ReviewedAccounts]')!==false; }));
};
$before=$accountReads();
$reject(new Request('POST','/login',['username'=>'Owner','password'=>'Synthetic9']),419);
$reject(new Request('GET','/login'),405);
$check($accountReads()===$before && session_id()===$anonymousId,'CSRF and method denial precede credential lookup and session changes.');
try { $login('Owner',[]); $check(false,'Malformed password must reject.'); }
catch (Exception $error) { $check($error->status===422,'Native channel requires string credentials.'); }
$check($accountReads()===$before,'Malformed credentials never reach the account connection.');
try { $login('Owner','Incorrect9'); $check(false,'Wrong password must reject.'); }
catch (Exception $error) { $failure=[$error->status,$error->getMessage()]; $check($failure===[401,'Invalid username or password.'],'Wrong password returns a bounded response.'); }
$check($attempts->count('127.0.0.1')===1 && session_id()===$anonymousId && empty($_SESSION['valid']) && $_SESSION['csrf_token']===$token,'Wrong password records a persistent IP failure without authenticating.');
try { $login('Missing','Synthetic9'); $check(false,'Unknown user must reject.'); }
catch (Exception $error) { $check([$error->status,$error->getMessage()]===$failure,'Unknown and wrong credentials have the same public failure.'); }
$check($attempts->count('127.0.0.1')===1,'Unknown accounts do not create legacy failure rows.');
for ($i=0;$i<2;$i++) {
    try { $login('Owner','Incorrect9'); $check(false,'Wrong password must reject.'); }
    catch (Exception $error) { $check($error->status===401,'Further wrong password records a failure.'); }
}
Session::clearAuthentication(); $identity->csrf(); $before=$accountReads();
try { $login('Owner','Synthetic9'); $check(false,'Locked IP cannot authenticate.'); }
catch (Exception $error) { $check($error->status===429,'IP lockout survives anonymous session rotation.'); }
$check($accountReads()===$before && empty($_SESSION['valid']),'Locked IP is rejected before even a correct-password lookup.');
$database->db->prepare('UPDATE FailedLogins SET unlock_timestamp=? WHERE ip_address=?')->execute([time()-1,'127.0.0.1']);
$beforeId=session_id(); $token=$_SESSION['csrf_token'];
$authenticated=$login('owner','Synthetic9')->payload['data'];
$check($authenticated['user']===['id'=>7,'username'=>'Owner','admin'=>true],'Native POST login returns canonical verified identity.');
$check(session_id()!==$beforeId && $authenticated['csrf_token']!==$token,'Native POST login rotates the real session ID and CSRF token.');
$check($attempts->count('127.0.0.1')===null && AdminElevation::valid($_SESSION),'Expired lockout clears and fresh owner credentials grant elevation.');
$check(!isset($_SESSION['admincp_bound_ip'],$_SESSION['admincp_rotated']),'A new login clears prior administrative binding.');
// A persistent limiter also covers unknown accounts, across fresh limiter/session instances.
for ($i=0;$i<10;$i++) {
    try { $login('Missing','Synthetic9','127.0.0.3'); $check(false,'Unknown user must reject.'); }
    catch (Exception $error) { $check($error->status===401,'Unknown-account attempts consume the IP limiter.'); }
}
Session::clearAuthentication(); $identity->csrf();
$otherRouter=new Router();
LoginRoutes::register($otherRouter,$identity,$config,$credentials,new SqlLoginAttempts($database,'FailedLogins',3,15),new RateLimiter(__DIR__.'/state/limits'));
$before=$accountReads();
try { $otherRouter->dispatch(new Request('POST','/login',['username'=>'Owner','password'=>'Synthetic9'],['x-csrf-token'=>$_SESSION['csrf_token']],[],'127.0.0.3'),[$identity,'guard']); $check(false,'IP limiter must reject.'); }
catch (Exception $error) { $check($error->status===429 && (int)($error->headers['Retry-After']??0)>0,'Fresh channel instances retain the ten-attempt/fifteen-minute IP budget.'); }
$check($accountReads()===$before && empty($_SESSION['valid']),'IP limiter rejects before credential queries after anonymous session reset.');
// Disabled login and persistence failures cannot turn into authenticated sessions.
file_put_contents(__DIR__.'/state/modules/login.xml',str_replace('<active>1</active>','<active>0</active>',$loginXml)); $config->forget('login');
$before=count($database->queries);
try { $login('Owner','Synthetic9','127.0.0.4'); $check(false,'Disabled login must reject.'); }
catch (Exception $error) { $check($error->status===403,'Native channel respects the existing login enable flag.'); }
$check(count($database->queries)===$before,'Disabled login acquires no credential or attempt storage.');
file_put_contents(__DIR__.'/state/modules/login.xml',$loginXml); $config->forget('login');
$database->failWrites=true;
try { $login('Owner','Incorrect9','127.0.0.4'); $check(false,'Attempt persistence failure must reject.'); }
catch (RuntimeException $error) { $check($error->getMessage()==='Could not save login attempt.','Failed attempt writes fail closed.'); }
try { $login('Owner','Synthetic9','127.0.0.4'); $check(false,'Attempt reset failure must reject.'); }
catch (RuntimeException $error) { $check($error->getMessage()==='Could not clear login attempts.','Failed attempt reset cannot establish a session.'); }
$check(empty($_SESSION['valid']),'Storage errors cannot authenticate.'); $database->failWrites=false;
$database->db->prepare('INSERT INTO ReviewedAccounts VALUES (?,?,?)')->execute([8,'Spaced',' Space9 ']);
$regular=$login('Spaced',' Space9 ','127.0.0.4')->payload['data'];
$check($regular['user']===['id'=>8,'username'=>'Spaced','admin'=>false] && !AdminElevation::valid($_SESSION),'Passwords retain whitespace and non-admin login clears elevation.');
$reject(new Request('GET','/admin/download-settings'),403);
$authenticated=$login('Owner','Synthetic9','127.0.0.4')->payload['data'];
$check($authenticated['csrf_token']===$_SESSION['csrf_token'],'Success returns the newly authenticated CSRF token.');
$first=$dispatch(new Request('GET','/admin/download-settings'))->payload['data'];
$csrf=$_SESSION['csrf_token'];
$check(is_string($first['revision']),'Read produces revision.');
$body=['active'=>true,'show_client_downloads'=>true,'show_patch_downloads'=>true,'show_tool_downloads'=>false,'show_apk_downloads'=>false,'revision'=>$first['revision']];
$reject(new Request('PUT','/admin/download-settings',$body),419);
$saved=$dispatch(new Request('PUT','/admin/download-settings',$body,['x-csrf-token'=>$csrf]))->payload['data'];
$check($saved['show_patch_downloads'] && !$saved['show_tool_downloads'] && $saved['revision']!==$first['revision'],'Real writer persists new settings.');
$check($dispatch(new Request('GET','/admin/download-settings'))->payload['data']===$saved,'Fresh service reads persisted state.');
try { $dispatch(new Request('PUT','/admin/download-settings',$body,['x-csrf-token'=>$csrf])); $check(false,'Stale write must reject.'); }
catch (Exception $error) { $check($error->status===422,'Existing stale-revision contract is preserved.'); }
$check($dispatch(new Request('GET','/admin/download-settings'))->payload['data']===$saved,'Stale write cannot overwrite state.');
$check(is_file(__DIR__.'/state/audit.log'),'Production audit writer executed.');
foreach (get_included_files() as $file) $check(strpos(realpath($file),realpath(__DIR__).DIRECTORY_SEPARATOR)===0,'No dependency outside the clean package.');
$check(!function_exists('backend') && !defined('access') && !class_exists('Connection',false),'No legacy host bootstrap or globals.');
$reject(new Request('POST','/logout'),419);
$reject(new Request('GET','/logout'),405);
$logout=$dispatch(new Request('POST','/logout',[],['x-csrf-token'=>$_SESSION['csrf_token']]));
$check($logout->payload===['data'=>['user'=>null]] && $_SESSION===[] && session_status()!==PHP_SESSION_ACTIVE,'POST logout destroys the real session after CSRF validation.');
$reject(new Request('GET','/admin/download-settings'),401);
echo 'PASS: '.$checks." clean-package checks; real session guard, routes, XML persistence, revision and audit. Native login/logout routes, CSRF, lockout and throttling use owned SQLite/session/files; live SQL Server and browser transport are not exercised.\n";
