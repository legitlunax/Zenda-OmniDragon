<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\CommandGateway;
use WebEngine\Backend\Database\Universal\CommandGatewayInterface;
use WebEngine\Backend\Database\Universal\UniversalSdk;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Security\SessionIdentity;

return static function(callable $check, callable $throws): void {
    $directory=sys_get_temp_dir().'/universal-command-'.bin2hex(random_bytes(8));
    mkdir($directory,0700,true);
    $hadSession=array_key_exists('_SESSION',$GLOBALS);
    $session=$_SESSION??[];
    try {
        $config=new Repository($directory);
        $config->save('webengine',['admins'=>['owner'=>100,'operator'=>1]]);
        $router=new Router();$executed=[];
        foreach(['public','session','admin'] as $access){
            foreach(['GET','POST'] as $method){
                $router->add($method,'/commands/'.$access,static function(Request $request)use(&$executed,$access):Response{
                    $executed[]=[$request->method,$access];return Response::data(['access'=>$access]);
                },$access);
            }
        }
        $gateway=new CommandGateway($router,new SessionIdentity($config));
        $resolutions=0;
        $unused=static function(){throw new LogicException('Command dispatch must not resolve database services.');};
        $sdk=new UniversalSdk($unused,$unused,null,null,static function()use($gateway,&$resolutions){++$resolutions;return $gateway;});
        $check($resolutions===0,'SDK command composition is lazy.');
        $check($sdk->commands()===$gateway&&$sdk->commands()===$gateway&&$resolutions===1,'SDK resolves one typed gateway.');
        $reject=static function(Request $request,int $status,string $label)use($gateway,&$executed,$check):void{
            $before=$executed;
            try{$gateway->dispatch($request);}catch(HttpException $error){
                $check($error->status===$status,$label.' status');
                $check($executed===$before,$label.' cannot execute a handler');return;
            }
            $check(false,$label.' must be refused');
        };
        $_SESSION=[];
        $check($gateway->dispatch(new Request('GET','/commands/public'))->status===200,'Public reads dispatch through SDK.');
        $reject(new Request('POST','/commands/public'),419,'Public mutation retains CSRF guard');
        $reject(new Request('GET','/commands/session'),401,'Anonymous session command');
        $reject(new Request('POST','/commands/admin',['access'=>'public','admin'=>true,'username'=>'owner']),401,'Request body cannot select privilege');
        $reject(new Request('GET','/missing'),404,'Unregistered command');
        $reject(new Request('DELETE','/commands/public'),405,'Unregistered method');
        $check($gateway->dispatch(new Request('HEAD','/commands/public'))->status===200,'HEAD retains registered GET semantics.');
        $_SESSION=['valid'=>true,'userid'=>7,'username'=>'player','timeout'=>time(),'csrf_token'=>'fixture-token'];
        $check($gateway->dispatch(new Request('GET','/commands/session'))->payload['data']['access']==='session','Authenticated read is allowed.');
        $reject(new Request('POST','/commands/session',[],['x-csrf-token'=>'wrong']),419,'Invalid CSRF');
        $check($gateway->dispatch(new Request('POST','/commands/session',[],['x-csrf-token'=>'fixture-token']))->status===200,'Authenticated mutation requires valid CSRF.');
        $reject(new Request('GET','/commands/admin'),403,'Player cannot administer');
        $_SESSION['username']='operator';
        $reject(new Request('GET','/commands/admin'),403,'Nonowner admin cannot use owner APIs');
        $_SESSION['username']='owner';$_SESSION['admincp_rotated']=true;
        $reject(new Request('GET','/commands/admin'),403,'Owner requires elevation');
        $_SESSION['admincp_verified_at']=time();$_SESSION['admincp_verified_user']='owner';
        $check($gateway->dispatch(new Request('GET','/commands/admin'))->status===200,'Elevated owner command succeeds.');
        $reject(new Request('GET','/commands/admin',[],[],[],'192.0.2.50'),401,'Administrative IP binding');
        $router->add('GET','/invalid',static function()use(&$executed):Response{$executed[]='invalid';return Response::data([]);},'unknown');
        $before=$executed;
        $throws(static function()use($gateway):void{$gateway->dispatch(new Request('GET','/invalid'));},'Unknown route policy fails closed.',LogicException::class);
        $check($executed===$before,'Unknown policy cannot reach handler.');
        $router->add('GET','/failure',static function():Response{throw new DomainException('Fixture failure.');});
        $throws(static function()use($gateway):void{$gateway->dispatch(new Request('GET','/failure'));},'Handler failures propagate, never become success.',DomainException::class);
        $unconfigured=new UniversalSdk($unused,$unused);
        $throws(static function()use($unconfigured):void{$unconfigured->commands();},'Unconfigured command boundary fails closed.',LogicException::class);
        $invalid=new UniversalSdk($unused,$unused,null,null,static function(){return new stdClass();});
        $throws(static function()use($invalid):void{$invalid->commands();},'Invalid gateway contract fails closed.',LogicException::class);
        $kernel=new Kernel($directory,$config);
        $production=$kernel->universalSdk()->commands();
        $check($production instanceof CommandGatewayInterface&&$production===$kernel->universalSdk()->commands(),'Production kernel composes one SDK command boundary without database discovery.');
        $kernel->router()->add('GET','/fixture',static function():Response{return Response::data('sdk-command');});
        $check($production->dispatch(new Request('GET','/fixture'))->payload['data']==='sdk-command','Production gateway uses deployment router.');
        $source=(string)file_get_contents(dirname(__DIR__,3).'/includes/backend/src/Kernel.php');
        $check(strpos($source,'$this->omniversalSdk()->commands()->dispatch($request)')!==false,'Production handle delegates dispatch to canonical SDK.');
        $check(!preg_match('/->router\(\)->dispatch\s*\(/',$source),'Kernel has no direct router dispatch bypass.');
    } finally {
        if($hadSession)$_SESSION=$session;else unset($GLOBALS['_SESSION']);
        foreach(new DirectoryIterator($directory) as $file)if(!$file->isDot()&&$file->isFile())unlink($file->getPathname());
        rmdir($directory);
    }
};