<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\ControlCenter;
use WebEngine\Backend\ControlCenter\WorkspaceCatalog;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    if(!defined('access'))define('access','admincp');
    $root = sys_get_temp_dir().'/omni-center-'.bin2hex(random_bytes(6));
    mkdir($root.'/modules',0700,true);
    $previousSession = $_SESSION ?? [];
    $previousContext = RequestContext::current();
    $admins = ['owner'=>100,'admin'=>50,'moderator'=>1];
    $repo = new Repository($root);
    $repo->save('webengine',['admins'=>$admins,'SQL_DB_PASS'=>'fixture-secret-never-render']);
    $template = dirname(__DIR__,3).'/admincp/views/control-center.php';
    foreach(['home','backend','backend_commerce','modules_manager','players','managenews','supporttickets','admincp_access'] as $id)file_put_contents($root.'/modules/'.$id.'.php','<?php throw new LogicException("Catalog must not include controllers.");');
    $catalog = new WorkspaceCatalog($root.'/modules');
    $center = new ControlCenter($repo,new SessionIdentity($repo),$catalog,$template);
    $server = ['REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'127.0.0.1'];
    $token = str_repeat('a',64);
    $session = static function(string $username) use ($token): array { return ['valid'=>true,'userid'=>1,'username'=>$username,'timeout'=>time(),
        'csrf_token'=>$token,'admincp_bound_ip'=>'127.0.0.1','admincp_verified_at'=>time(),'admincp_verified_user'=>$username]; };
    $legacyCalls = [];
    $legacy = static function(string $id) use (&$legacyCalls): void { $legacyCalls[] = $id; };
    $dispatch = static function(string $module, array $request, array $post = [], array $query = []) use ($center,$legacy): string {
        ob_start();
        try { $center->dispatch($module,$request,$post,'https://fixture.invalid/','https://fixture.invalid/admincp/',$legacy,$query); return ob_get_contents(); }
        finally { ob_end_clean(); }
    };
    $denied = static function(string $module,array $identity,array $request,array $post,int $status,string $label) use ($dispatch,$check,&$legacyCalls): void {
        $_SESSION = $identity; $before = count($legacyCalls);
        try { $dispatch($module,$request,$post); $check(false,$label); }
        catch(HttpException $error) { $check($error->status===$status,$label); }
        $check(count($legacyCalls)===$before,$label.' never reaches legacy controller.');
    };
    try {
        $kernel = new Kernel(dirname(__DIR__,3),$repo);
        $kernel->services()->replace('connections',static function(){throw new LogicException('Native Control Center must not resolve connections.');});
        $kernel->services()->replace('omniversal.sdk',static function(){throw new LogicException('Native directory must not resolve SDK gateways.');});
        $check($kernel->controlCenter()===$kernel->controlCenter(),'Control Center is a lazy shared kernel service.');
        foreach(['owner','admin','moderator'] as $username) {
            $_SESSION=$session($username);
            ob_start();
            try { $kernel->controlCenter()->dispatch('control_center',$server,[],'https://fixture.invalid/','https://fixture.invalid/admincp/',$legacy); $html=ob_get_contents(); }
            finally { ob_end_clean(); }
            $check(strpos($html,'OmniDragon Control Center')!==false,'Native landing renders for '.$username.' without database or SDK resolution.');
            $check(strpos($html,'fixture-secret-never-render')===false && strpos($html,$token)===false,'Native landing exposes no deployment secrets or session tokens.');
        }
        $check($legacyCalls===[],'Native landing bypasses legacy loader for all roles.');
        $ownerIds=array_column($catalog->available($admins,'owner'),'id');
        $moderatorIds=array_column($catalog->available($admins,'moderator'),'id');
        $check(in_array('admincp_access',$ownerIds,true)&&!in_array('website_settings',$ownerIds,true),'Catalog includes installed permitted pages and omits missing files.');
        $check(!in_array('backend',$moderatorIds,true)&&!in_array('admincp_access',$moderatorIds,true)&&in_array('managenews',$moderatorIds,true),'Moderator catalog respects existing role policy.');
        $check($catalog->available($admins,'unknown')===[],'Unknown users have no workspaces.');
        $check(AdminPolicy::allows($admins,'moderator','control_center','POST'),'Shell unlock and lock actions remain authorized before native dispatch.');
        $_SESSION=$session('owner');
        $context=RequestContext::current();
        $html=$dispatch('control_center',$server);
        $check(RequestContext::current()===$context,'Native rendering restores diagnostics context.');
        $check(strpos($html,'module=control_center')!==false && strpos($html,'Legacy compatibility adapter')!==false,'Native landing uses stable routes and truthful implementation labels.');
        $check(strpos($html,'website_settings')===false,'Missing workspace is not linked.');
        $dom = new DOMDocument();
        $beforeErrors = libxml_use_internal_errors(true);
        try { $dom->loadHTML('<!doctype html><html><body>'.$html.'</body></html>'); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($beforeErrors); }
        $xpath = new DOMXPath($dom);
        $check($xpath->query('//h1[@id="control-center-title"]')->length===1,'Native template has one accessible page heading.');
        $check($xpath->query('//*[@data-control-center-workspace]')->length===count($ownerIds),'Native template renders exactly the prepared permitted catalog.');
        $check($xpath->query('//script | //form[not(@method="get")]')->length===0,'Read-only native landing uses only GET search and no inline scripts or mutation controls.');
        $selected=$dispatch('control_center',$server,[],['workspace'=>'players','q'=>'accounts']);
        $check(strpos($selected,'id="workspace-players"')!==false && strpos($selected,'id="workspace-system"')===false,'Guarded rendering uses selected workspace and filtered pages.');
        $searched=$dispatch('control_center',$server,[],['q'=>'"><script>alert(1)</script>']);
        $check(strpos($searched,'<script>')===false && strpos($searched,'&lt;script&gt;')!==false && strpos($searched,'No permitted administration pages')!==false,'Search is escaped and empty results explain the permitted scope.');
        $check($legacyCalls===[],'Searching the native directory never invokes a legacy controller.');
        $dispatch('home',$server);
        $check($legacyCalls===['home'],'Legacy route and controller ID delegate unchanged exactly once.');
        $postServer=array_replace($server,['REQUEST_METHOD'=>'POST']);
        $dispatch('home',$postServer,['csrf_token'=>$token]);
        $check($legacyCalls===['home','home'],'Authorized legacy POST remains delegated with existing CSRF guard.');
        $denied('control_center',[],$server,[],401,'Anonymous request rejected.');
        $denied('control_center',$session('unknown'),$server,[],403,'Non-staff request rejected.');
        $denied('backend',$session('moderator'),$server,[],403,'Owner-only legacy page denied before adapter.');
        $denied('../home',$session('owner'),$server,[],400,'Traversal route rejected.');
        $denied('home',array_replace($session('owner'),['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]),$server,[],403,'Expired elevation never dispatches pending page.');
        $denied('home',array_replace($session('owner'),['admincp_bound_ip'=>'192.0.2.1']),$server,[],401,'Changed bound IP denied.');
        $denied('home',$session('owner'),$postServer,['csrf_token'=>'bad'],419,'Bad CSRF denied.');
        $denied('home',$session('owner'),array_replace($postServer,['HTTP_ORIGIN'=>'https://other.invalid']),['csrf_token'=>$token],403,'Cross-origin POST denied.');
        $denied('home',$session('owner'),array_replace($postServer,['HTTP_SEC_FETCH_SITE'=>'cross-site']),['csrf_token'=>$token],403,'Cross-site submission denied.');
        $denied('home',$session('owner'),array_replace($postServer,['CONTENT_LENGTH'=>2097153]),['csrf_token'=>$token],413,'Oversized form rejected.');
        $denied('home',$session('owner'),array_replace($server,['REQUEST_METHOD'=>'DELETE']),[],405,'Unsupported administration method rejected.');
        $denied('control_center',$session('owner'),$postServer,['csrf_token'=>$token],405,'Native landing does not mutate configuration.');
        $_SESSION=$session('owner');
        $head=$dispatch('control_center',array_replace($server,['REQUEST_METHOD'=>'HEAD']));
        $check(strpos($head,'Control Center')!==false,'HEAD uses the same guarded render path; HTTP server suppresses its body.');
        $throws(static function() use ($center,$server): void {
            $center->dispatch('home',$server,[],'https://fixture.invalid/','/admincp/',static function(string $id): void { throw new DomainException('adapter failure'); });
        },'Legacy failure propagates rather than being silently reported as success.',DomainException::class);
        $check(RequestContext::current()===$context,'Legacy adapter failure restores diagnostics context.');
        $source=file_get_contents(dirname(__DIR__,3).'/admincp/index.php');
        $check(strpos($source,'controlCenter()->dispatch($admincpModule')!==false,'Installed administration shell delegates through Control Center service.');
        $check(strpos($source,'<title>OmniDragon Administration</title>')!==false,'Shell title identifies the integrated administration.');
    } finally {
        $_SESSION=$previousSession; RequestContext::restore($previousContext);
        foreach(glob($root.'/modules/*') as $file)unlink($file);
        rmdir($root.'/modules');
        foreach(glob($root.'/*') as $file)unlink($file);
        rmdir($root);
    }
};