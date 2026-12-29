<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Container;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\ReadService;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\ModuleInterface;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Support\SafePath;
if(($argv[1] ?? '') === '--config-worker') {
    $repo = new Repository($argv[2]);
    for($i=0;$i<10;$i++) $repo->update('counter', static function(array $value): array { $value['count']++; return $value; });
    exit;
}
$checks = 0;
function backendCheck(bool $ok, string $label): void { global $checks; if(!$ok) throw new RuntimeException('FAIL: '.$label); $checks++; }
function backendThrows(callable $fn, string $class, string $label, ?int $status = null): void {
    try { $fn(); } catch(Throwable $e) { backendCheck($e instanceof $class && ($status === null || ($e instanceof Exception && $e->status === $status)), $label . ': '.get_class($e)); return; }
    throw new RuntimeException('FAIL: exception not thrown: '.$label);
}
function backendResponse(Kernel $k, string $method, string $path, int $status = 200, array $data = [], array $headers = []): Response {
    $r = $k->handle(new Request($method, $path, $data, $headers));
    backendCheck($r->status === $status, $method.' '.$path.' expected '.$status.' got '.$r->status); return $r;
}
function cleanupBackendTest(string $path): void {
    // This helper is called only with the unique directory created below.
    if(!is_dir($path)) return;
    foreach(new DirectoryIterator($path) as $item) if(!$item->isDot()) { if($item->isDir() && !$item->isLink()) cleanupBackendTest($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($path);
}
final class BackendFixtureModule implements ModuleInterface {
    private string $id;
    private array $dependencies;
    private $observer;
    public function __construct(string $id, array $dependencies=[], ?callable $observer=null) { $this->id=$id;$this->dependencies=$dependencies;$this->observer=$observer; }
    public function manifest():array{return ['id'=>$this->id,'name'=>$this->id,'version'=>'1.0.0','api_version'=>1,'required'=>false,'depends'=>$this->dependencies];}
    public function register(Kernel $k):void{if($this->observer)($this->observer)($this->id);}
}
$temporaryRoot = sys_get_temp_dir() . '/webengine-backend-test-' . bin2hex(random_bytes(8));
foreach(['/includes/config/modules','/includes/logs','/includes/cache','/modules/usercp'] as $directory) mkdir($temporaryRoot . $directory, 0700, true);
$repo = new Repository($temporaryRoot . '/includes/config');
try {
    $legacy = ['webengine_cms_installed'=>true,'system_active'=>true,'ip_block_system_enable'=>false,'admins'=>['root'=>100], 'SQL_USE_2_DB'=>false,'SQL_DB_HOST'=>'invalid-test-host','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'test','SQL_DB_2_NAME'=>'accounts','SQL_DB_USER'=>'test','SQL_DB_PASS'=>'test-secret','SQL_PDO_DRIVER'=>'0'];
    $repo->save('webengine', $legacy); $repo->save('backend', ['api'=>['requests_per_minute'=>10000]]);
    file_put_contents($temporaryRoot.'/includes/config/modules/login.xml', '<config><enable_session_timeout>1</enable_session_timeout><session_timeout>7200</session_timeout></config>');
    file_put_contents($temporaryRoot.'/includes/config/modules/usercp.reset.xml', '<config><active>1</active><cost>10</cost></config>');
    backendCheck($repo->xml('usercp.reset')['cost'] === '10', 'Legacy XML preserves string values.');
    backendCheck($repo->xml('missing') === null, 'Missing optional configuration returns null.');
    $repo->save('example', ['value'=>1]); $loaded=$repo->json('example');
    file_put_contents($temporaryRoot.'/includes/config/example.json', '{"value":2}');
    backendCheck($repo->json('example')['value'] === 1, 'Configuration caches within a request.');
    $repo->forget('example'); backendCheck($repo->json('example')['value'] === 2, 'Explicit invalidation reloads configuration.');
    $repo->update('example', static function(array $v): array { $v['other']='kept'; return $v; });
    backendCheck($repo->json('example')['value'] === 2 && $repo->json('example')['other'] === 'kept', 'Locked updates preserve unrelated values.');
    backendThrows(static function() use($repo): void { $repo->save('example', ['bad'=>"\xFF"]); }, JsonException::class, 'Invalid UTF-8 does not corrupt existing config.');
    backendCheck($repo->json('example')['value'] === 2, 'Previous configuration survives failed write.');
    foreach(['../webengine','..','/absolute','x/y',"bad\0name"] as $name) backendThrows(static function() use($repo,$name): void { $repo->json($name); }, InvalidArgumentException::class, 'Unsafe config name rejected.');
    file_put_contents($temporaryRoot.'/includes/config/broken.json', '{broken');
    backendThrows(static function() use($repo): void { $repo->json('broken'); }, RuntimeException::class, 'Invalid JSON fails explicitly.');
    file_put_contents($temporaryRoot.'/includes/config/modules/unsafe.xml', '<!DOCTYPE config [<!ENTITY x SYSTEM "file:///secret">]><config>&x;</config>');
    backendThrows(static function() use($repo): void { $repo->xml('unsafe'); }, RuntimeException::class, 'XML external entities are rejected.');
    putenv('WEBENGINE_SQL_DB_PASS=environment-only-secret');
    backendCheck($repo->legacy()['SQL_DB_PASS'] === 'environment-only-secret', 'Environment secret override is effective.');
    backendCheck($repo->legacyValue('SQL_DB_PASS') === 'environment-only-secret' && $repo->legacyValue('system_active') === true && $repo->legacyValue('missing_key', 'fallback') === 'fallback', 'Repository::legacyValue reflects env overrides and stored keys.');
    $repo->patchLegacy(['website_title'=>'Updated','SQL_DB_PASS'=>'environment-only-secret']);
    backendCheck($repo->json('webengine')['SQL_DB_PASS'] === 'test-secret', 'Admin settings writes do not persist environment secrets.'); putenv('WEBENGINE_SQL_DB_PASS');
    backendCheck($repo->legacyValue('SQL_DB_PASS') === 'test-secret', 'Repository::legacyValue reverts when env override is removed.');
    $repo->save('counter', ['count'=>0]); $workers=[];
    for($i=0;$i<3;$i++) {
        $pipes=[]; $process=proc_open([PHP_BINARY,__FILE__,'--config-worker',$temporaryRoot.'/includes/config'], [1=>['pipe','w'],2=>['pipe','w']], $pipes);
        if(!is_resource($process)) throw new RuntimeException('Could not start config worker.'); $workers[]=[$process,$pipes];
    }
    foreach($workers as [$process,$pipes]) { $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);backendCheck(proc_close($process)===0 && $err==='', 'Concurrent configuration writer completes.'); }
    $repo->forget('counter'); backendCheck($repo->json('counter')['count']===30, 'Concurrent updates do not lose changes.');
    $c=new Container();$calls=0;$c->set('example',static function()use(&$calls){$calls++;return new stdClass();});
    backendCheck($c->get('example')===$c->get('example') && $calls===1,'Dependency services resolve lazily once.');
    $c->set('cycle',static function(Container $c){return $c->get('cycle');});
    backendThrows(static function()use($c):void{$c->get('cycle');},LogicException::class,'Circular service dependency rejected.');
    $c->set('overridable',static function(){return 'original';});$c->replace('overridable',static function(){return 'custom';});
    backendCheck($c->get('overridable')==='custom','Unresolved services can be customized.');
    backendThrows(static function()use($c):void{$c->replace('overridable',static function(){return 'changed';});},LogicException::class,'Resolved services cannot change mid-request.');
    $db=dB::fromPdo(new PDO('sqlite::memory:'));backendCheck(!$db->dead && $db->ok,'Injectable PDO facade.');
    backendCheck($db->query('CREATE TABLE example (id INTEGER PRIMARY KEY, body TEXT NOT NULL)')===true,'Parameterless query succeeds.');
    backendCheck($db->query_fetch('SELECT * FROM example')===null,'Empty legacy reads remain null.');
    backendCheck($db->fetchAllOrFail('SELECT * FROM example')===[],'Empty strict reads are an empty array.');
    backendCheck($db->query('INSERT INTO example VALUES (?,?)',[1,"O'Reilly"])===true,'Bound values with quotes succeed.');
    backendCheck($db->query_fetch_single('SELECT * FROM example WHERE id=?',1)['body']==="O'Reilly",'Scalar legacy parameters supported.');
    backendCheck($db->query_fetch_single('SELECT * FROM example WHERE id=0')===null && $db->ok,'Absent single legacy row remains a successful null.');
    backendCheck($db->fetchOneOrFail('SELECT * FROM example WHERE id=0')===null && $db->ok,'Absent single strict row remains a successful null.');
    $db->executeOrFail('CREATE TABLE many_rows (id INTEGER PRIMARY KEY)');
    $db->executeOrFail('WITH RECURSIVE numbers(id) AS (SELECT 1 UNION ALL SELECT id+1 FROM numbers WHERE id<1000) INSERT INTO many_rows SELECT id FROM numbers');
    $visitedRows=0;
    $db->db->sqliteCreateFunction('observe_row',static function($id)use(&$visitedRows){++$visitedRows;return $id;},1);
    $first=$db->query_fetch_single('SELECT observe_row(id) AS id FROM many_rows');
    backendCheck((int)$first['id']===1 && $visitedRows<=2,'Legacy single-row read does not evaluate the entire result set (visited '.$visitedRows.' rows).');
    $visitedRows=0;
    backendCheck((int)$db->fetchOneOrFail('SELECT observe_row(id) AS id FROM many_rows')['id']===1 && $visitedRows<=2,'Strict single-row read does not evaluate the entire result set (visited '.$visitedRows.' rows).');
    backendCheck($db->query('INSERT INTO many_rows VALUES (1001)') && (int)$db->fetchOneOrFail('SELECT id FROM many_rows WHERE id=1001')['id']===1001,'Single-row reads release cursors before subsequent writes and reads.');
    backendCheck($db->query_fetch_single('SELECT * FROM missing')===null && !$db->ok && $db->error!==null,'Failed single legacy reads retain their failure state.');
    backendThrows(static function()use($db):void{$db->fetchOneOrFail('SELECT * FROM missing');},RuntimeException::class,'Failed single strict reads throw rather than return an absent row.');
    backendCheck($db->query('INSERT INTO missing VALUES (?)',['private-secret'])===false,'Failed legacy writes return false.');
    backendCheck(strpos($db->error,'private-secret')===false && strpos($db->error,'missing')===false,'Database errors exclude SQL and submitted secrets.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    backendCheck($db->query('SELECT * FROM missing')===false,'Legacy API handles PDO exception mode.');
    backendThrows(static function()use($db):void{$db->fetchAllOrFail('SELECT * FROM missing');},RuntimeException::class,'Strict reads throw on failures.');
    backendThrows(static function()use($db):void{$db->transaction(static function(dB $db):void{$db->query('INSERT INTO example VALUES (?,?)',[2,'rolled back']);$db->query('INSERT INTO missing VALUES (1)');});},RuntimeException::class,'Ignored failed write cannot commit through transaction helper.');
    backendCheck($db->fetchOneOrFail('SELECT * FROM example WHERE id=2')===null,'Failed transaction rolls back all writes.');
    $result=$db->transaction(static function(dB $db):string{$db->executeOrFail('INSERT INTO example VALUES (?,?)',[3,'committed']);return 'ok';});
    backendCheck($result==='ok' && $db->fetchOneOrFail('SELECT * FROM example WHERE id=3')['body']==='committed','Successful transaction commits.');
    $db->db->beginTransaction();backendThrows(static function()use($db):void{$db->transaction(static function():void{});},LogicException::class,'Externally owned transaction is not nested.');backendCheck($db->db->inTransaction(),'External transaction remains active.');$db->db->rollBack();
    $factoryCalls=0; $factory=static function()use(&$factoryCalls):dB{$factoryCalls++;return dB::fromPdo(new PDO('sqlite::memory:'));};
    $provider=new ConnectionProvider($repo,true,$factory);
    backendCheck($provider->get('MuOnline')===$provider->get('Me_MuOnline') && $factoryCalls===1,'Single-database aliases share an opt-in connection.');
    $provider->reset();backendCheck($provider->get('MuOnline') instanceof dB && $factoryCalls===2,'Connections can be reset.');
    backendThrows(static function()use($provider):void{$provider->get('unknown');},InvalidArgumentException::class,'Unknown database alias rejected.');
    $isolated=new ConnectionProvider($repo,false,$factory);backendCheck($isolated->get('MuOnline')!==$isolated->get('MuOnline'),'Legacy transaction isolation remains the default.');
    $taskKernel=new Kernel($temporaryRoot,$repo);$taskConnections=0;
    $taskKernel->services()->replace('connections',static function()use(&$taskConnections){$taskConnections++;throw new RuntimeException('Fixture database unavailable.');});
    mkdir($temporaryRoot.'/includes/cache/automatic-tasks',0700,true);
    file_put_contents($temporaryRoot.'/includes/cache/automatic-tasks/schedule.json',json_encode(['at'=>time(),'rows'=>[]]));
    $tasks=$taskKernel->services()->get('tasks');
    backendCheck($tasks->tasks()===[] && $tasks->runDue()===[] && $taskConnections===0,'The production scheduler registration serves a warm idle catalog without resolving database connections.');
    backendThrows(static function()use($tasks):void{$tasks->tasks(true);},RuntimeException::class,'A fresh task catalog resolves the required database.');
    backendCheck($taskConnections===1,'Scheduler database resolution waits until a query is required.');
    require dirname(__DIR__, 2).'/includes/config/xteam.tables.php';
    $gameDb=dB::fromPdo(new PDO('sqlite::memory:'));$gameDb->executeOrFail('CREATE TABLE MEMB_STAT (ConnectStat INTEGER)');$gameDb->executeOrFail('INSERT INTO MEMB_STAT VALUES (1),(0)');
    $gameDb->executeOrFail('CREATE TABLE Character (Name TEXT, AccountID TEXT, Class INTEGER, cLevel INTEGER, ResetCount INTEGER)');$gameDb->executeOrFail("INSERT INTO Character VALUES ('Mine','player',0,100,1),('Other','other',16,400,2)");
    $game=new ReadService(new ConnectionProvider($repo,true,static function()use($gameDb):dB{return $gameDb;}));
    backendCheck($game->online()===1,'Live online count uses account mapping.');
    backendCheck(count($game->characters('player'))===1 && $game->characters('player')[0]['name']==='Mine','Character reads enforce account ownership in SQL.');
    backendCheck($game->characters("player' OR 1=1 --")===[],'Character account input remains parameterized.');
    foreach(['news','login','usercp','usercp/reset'] as $id) file_put_contents($temporaryRoot.'/modules/'.$id.'.php','<?php // fixture');
    $k=new Kernel($temporaryRoot,$repo);$_SESSION=[];
    backendResponse($k,'GET','/health');backendResponse($k,'HEAD','/health');backendResponse($k,'GET','/me',401);backendResponse($k,'GET','/admin/modules',401);
    backendResponse($k,'GET','/admin/server-modes',401);
    backendResponse($k,'POST','/admin/server-modes/autodraft',401);
    foreach (['/admin/autodraft','/admin/autodraft/migrate','/admin/autodraft/check','/admin/autodraft/activate','/admin/autodraft/deactivate'] as $route) backendResponse($k, $route==='/admin/autodraft'?'GET':'POST', $route,401);
    backendResponse($k,'PUT','/admin/autodraft',401);
    backendResponse($k,'POST','/admin/autodraft/autoconfigure',401);
    backendResponse($k,'POST','/admin/autodraft/commerce',401);
    backendResponse($k,'GET','/unknown',404);$method=backendResponse($k,'POST','/health',405);backendCheck($method->headers['Allow']==='GET','Method mismatch supplies Allow header.');
    // Storage reads are session-scoped and never readable without an account.
    foreach(['/me/characters/DarkKnight/inventory','/me/characters/DarkKnight/equipment','/me/warehouse','/me/extended-warehouse','/storage/compatibility'] as $storageRoute){
        backendResponse($k,'GET',$storageRoute,401);
    }
    $session=backendResponse($k,'GET','/session')->payload['data'];backendCheck(strlen($session['csrf_token'])===64,'API session exposes a CSRF token.');
    $_SESSION=['valid'=>true,'username'=>'player','userid'=>1,'timeout'=>time(),'csrf_token'=>$session['csrf_token']];
    backendResponse($k,'GET','/me');backendResponse($k,'GET','/admin/modules',403);
    backendResponse($k,'GET','/admin/server-modes',403);
    backendResponse($k,'POST','/admin/server-modes/autodraft',403);
    backendResponse($k,'PUT','/admin/autodraft',403);
    backendResponse($k,'POST','/admin/autodraft/autoconfigure',403);
    backendResponse($k,'POST','/admin/autodraft/commerce',403);
    backendResponse($k,'POST','/admin/autodraft/activate',403);
    $storageRoutes=array_values(array_filter($k->router()->describe(),static function(array $route)use($k):bool{
        return in_array($route['path'],['/me/characters/{name}/inventory','/me/characters/{name}/equipment','/me/warehouse','/me/extended-warehouse','/storage/compatibility'],true) && $route['access']==='session';
    }));
    backendCheck(count($storageRoutes)===5,'Storage module registers inventory, equipment, warehouse, extended-warehouse and compatibility routes.');
    backendCheck(backendResponse($k,'GET','/storage/compatibility',503)->status===503,'Storage compatibility refuses to answer before the loaded database has been detected.');
    $_SESSION['username']='root';
    backendResponse($k,'GET','/admin/modules',403);
    backendResponse($k,'POST','/admin/server-modes/autodraft',403);
    $_SESSION['admincp_verified_at']=time();$_SESSION['admincp_verified_user']='root';backendResponse($k,'GET','/admin/modules');
    backendResponse($k,'PATCH','/admin/modules/events',404,['enabled'=>false]);
    $headers=['X-CSRF-Token'=>$session['csrf_token']];
    backendResponse($k,'POST','/admin/server-modes/autodraft',419,['id'=>'fixture','name'=>'Fixture','revision'=>'stale']);
    backendResponse($k,'PUT','/admin/autodraft',419,['revision'=>'stale','contract'=>[]]);
    backendResponse($k,'POST','/admin/autodraft/autoconfigure',419,['revision'=>'stale']);
    backendResponse($k,'POST','/admin/autodraft/commerce',419,['revision'=>'stale']);
    backendResponse($k,'POST','/admin/autodraft/autoconfigure',422,['revision'=>'stale'],$headers);
    backendResponse($k,'POST','/admin/autodraft/activate',419,['revision'=>'stale','confirm'=>true]);
    backendResponse($k,'PUT','/admin/autodraft',422,['revision'=>'stale','contract'=>'invalid'],$headers);
    backendResponse($k,'POST','/admin/server-modes/autodraft',422,['id'=>[],'name'=>'Fixture','revision'=>'stale'],$headers);
    $autoRoutes=array_values(array_filter($k->router()->describe(),static function(array $route):bool{return in_array($route['path'],['/admin/server-modes','/admin/server-modes/autodraft'],true)&&$route['access']==='admin';}));
    backendCheck(count($autoRoutes)===2,'Server-mode listing and autodraft creation use the owner-only admin policy.');
    backendResponse($k,'PATCH','/admin/modules/events',404,['enabled'=>'not-a-bool'],$headers);
    backendResponse($k,'PATCH','/admin/modules/system',404,['enabled'=>false],$headers);
    backendCheck(!method_exists($k->modules(),'toggle')&&!method_exists($k->modules(),'transition')&&!method_exists($k->modules(),'lifecycleState'),'Backend module enable/disable operations no longer exist.');
    $next=new Kernel($temporaryRoot,$repo);$next->bootApi();
    backendCheck(count(array_filter($next->router()->describe(),static function(array $route):bool{return $route['path']==='/events';}))===1,'A registered backend module always exposes its route.');
    backendResponse($next,'GET','/health');
    $auditLog=is_file($temporaryRoot.'/includes/logs/backend.jsonl')?(string)file_get_contents($temporaryRoot.'/includes/logs/backend.jsonl'):'';
    backendCheck(strpos($auditLog,'modules.toggle')===false&&strpos($auditLog,'modules.transition')===false,'No backend module availability change is audited.');
    backendCheck(!method_exists($k,'toggleLegacy'),'Website module enable/disable operations no longer exist.');
    backendCheck($k->legacyEnabled('usercp/reset'),'A website module is always available.');
    $websiteRoster=$k->legacyModules();
    backendCheck($websiteRoster!==[]&&count(array_filter($websiteRoster,static function(array $module):bool{return ($module['enabled']??false)!==true;}))===0,'Every website module is reported as active.');
    $websiteRequired=array_values(array_map(static function(array $module):string{return (string)$module['id'];},array_filter($websiteRoster,static function(array $module):bool{return !empty($module['required']);})));
    sort($websiteRequired);
    backendCheck($websiteRequired===['login','news','usercp'],'Essential website modules are still reported as required.');
    $repo->update('backend',static function(array $v):array{$v['modules']=['disabled'=>['usercp/reset'],'legacy_disabled'=>['usercp/reset']];return $v;});
    backendCheck($k->legacyEnabled('usercp/reset'),'A stored legacy availability list never disables a website module.');
    backendCheck(!isset($k->settings()['modules']['legacy_disabled'])&&!isset($k->settings()['modules']['disabled']),'Retired module lists are dropped from the settings read.');
    backendCheck(strpos((string)file_get_contents($temporaryRoot.'/includes/logs/backend.jsonl'),'legacy-module.toggle')===false,'No website module availability change is audited.');
    $admincpBackendSource=(string)file_get_contents(dirname(__DIR__,2).'/admincp/modules/backend.php');
    backendCheck(strpos($admincpBackendSource,'toggleLegacy')===false,'The administration surface offers no website module enable/disable control.');
    backendThrows(static function()use($k):void{$k->modules()->add(new BackendFixtureModule('system'));},LogicException::class,'Duplicate module IDs are rejected.');
    $order=[];$dependencyKernel=new Kernel($temporaryRoot,$repo);
    $observe=static function(string $id)use(&$order):void{$order[]=$id;};
    $dependencyKernel->modules()->add(new BackendFixtureModule('child',['parent'],$observe));
    $dependencyKernel->modules()->add(new BackendFixtureModule('parent',['game'],$observe));
    backendCheck(!method_exists($dependencyKernel->modules(),'toggle'),'A backend module cannot be disabled through the registry.');
    $dependencyKernel->bootApi();backendCheck($order===['parent','child'],'Module dependencies register before dependents.');
    $cycleKernel=new Kernel($temporaryRoot,$repo);$cycleKernel->modules()->add(new BackendFixtureModule('cycle-one',['cycle-two']));$cycleKernel->modules()->add(new BackendFixtureModule('cycle-two',['cycle-one']));
    backendThrows(static function()use($cycleKernel):void{$cycleKernel->bootApi();},LogicException::class,'Circular module dependencies are rejected.');
    mkdir($temporaryRoot.'/includes/backend/providers',0700,true);
    file_put_contents($temporaryRoot.'/includes/backend/providers/custom.php','<?php return static function($kernel):void{$kernel->services()->set("provider-marker",static function(){return "registered";});};');
    $providerKernel=new Kernel($temporaryRoot,$repo);backendCheck($providerKernel->services()->get('provider-marker')==='registered','Deployment providers customize website and API services.');
    $injectedSupport=new SupportTickets($gameDb,['active'=>true]);backendCheck($injectedSupport->isActive(),'Legacy support accepts injected connection/config without bootstrapping a database.');
    copy(dirname(__DIR__,2).'/includes/config/xteam.tables.php',$temporaryRoot.'/includes/config/xteam.tables.php');
    file_put_contents($temporaryRoot.'/includes/config/future.tables.php','<?php // verified deployment fixture');
    $repo->update('backend',static function(array $v):array{$v['game_profiles']['future']=['name'=>'Future season','file'=>'future.tables.php'];return $v;});
    backendCheck(isset($k->profiles(['xteam'=>['name'=>'XTeam','file'=>'xteam.tables.php']])['future']),'Additional game profiles register without editing core mappings.');
    backendThrows(static function()use($k):void{$k->legacyEnabled('../index');},InvalidArgumentException::class,'Module path traversal rejected.');
    backendThrows(static function()use($temporaryRoot):void{SafePath::file($temporaryRoot,'../config.php');},InvalidArgumentException::class,'Paths cannot escape their root.');
    $spoof=['REMOTE_ADDR'=>'127.0.0.1','HTTP_CF_CONNECTING_IP'=>'203.0.113.2','HTTP_X_FORWARDED_PROTO'=>'https'];
    backendCheck($k->normalizeProxy($spoof)===$spoof,'Untrusted forwarding headers do not change client IP or HTTPS.');
    $repo->update('backend',static function(array $v):array{$v['security']['trusted_proxies']=['127.0.0.1'];return $v;});
    backendCheck($k->normalizeProxy($spoof)['REMOTE_ADDR']==='203.0.113.2' && $k->normalizeProxy($spoof)['HTTPS']==='on','Explicit trusted proxies normalize forwarding headers.');
    $_SESSION['timeout']=time()-8000;backendResponse($k,'GET','/me',401);backendCheck(empty($_SESSION['valid']),'Expired sessions fail without redirecting JSON clients.');
    $_SESSION=['valid'=>true,'username'=>'root','userid'=>1,'timeout'=>time(),'admincp_bound_ip'=>'203.0.113.99'];
    // The API honors the AdminCP binding the same way the AdminCP does: the
    // administrator elevation is cleared and the website session survives.
    backendResponse($k,'GET','/admin/modules',401);backendCheck(!empty($_SESSION['valid'])&&empty($_SESSION['admincp_bound_ip'])&&empty($_SESSION['admincp_verified_at']),'API admin routes honor the existing AdminCP IP binding.');
    // Maintenance closes the website for members; an administrator keeps access.
    $_SESSION=['valid'=>true,'username'=>'member','userid'=>2,'timeout'=>time()];
    $repo->patchLegacy(['system_active'=>false]);backendResponse($k,'GET','/health',503);
    $repo->patchLegacy(['system_active'=>true]);
    $repo->update('backend',static function(array $v):array{$v['api']['enabled']=false;return $v;});backendResponse($k,'GET','/health',503);
    $limiter=new RateLimiter($temporaryRoot.'/includes/cache/test-limits');$limiter->consume('test',2,60);$limiter->consume('test',2,60);
    backendThrows(static function()use($limiter):void{$limiter->consume('test',2,60);},Exception::class,'Rate limiter blocks excess requests.',429);
    $genBefore=$repo->generation();$repo->save('backend',['api'=>['enabled'=>true,'requests_per_minute'=>450]]);
    backendCheck($repo->generation()>$genBefore&&$k->settings()['api']['requests_per_minute']===450,'Kernel::settings invalidates when Repository generation advances.');
    $repo->forget('backend');backendCheck($repo->generation()>$genBefore+1,'Repository::forget advances generation.');
    require_once dirname(__DIR__,2).'/includes/classes/phpmailer/autoload.php';
    backendCheck(!class_exists('PHPMailer\\PHPMailer\\PHPMailer',false),'PHPMailer autoloader does not eagerly load PHPMailer classes.');
    backendCheck(class_exists('PHPMailer\\PHPMailer\\PHPMailer',true),'PHPMailer autoloader loads PHPMailer on demand.');
    echo 'PASS: '.$checks.' isolated backend checks. No production configuration or game data changed.'.PHP_EOL;
} finally { putenv('WEBENGINE_SQL_DB_PASS'); cleanupBackendTest($temporaryRoot); }
