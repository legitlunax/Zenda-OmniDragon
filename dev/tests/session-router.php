<?php
declare(strict_types=1);
// Isolated PHP test server only; Apache cannot execute this fixture.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$root=getenv('WEBENGINE_SESSION_TEST_ROOT');
if(!$root||strpos(str_replace('\\','/',realpath($root)),str_replace('\\','/',__DIR__).'/runtime-sessions-')!==0){http_response_code(403);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Exception;
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/templates/default/js/auth-session.js'){
    header('Content-Type: application/javascript');readfile(dirname(__DIR__,2).'/templates/default/js/auth-session.js');exit;
}
if($path==='/https')$_SERVER['HTTPS']='on';
if($path==='/nested/scopes'){
    // Synthetic hosting settings only; no actual production hostname or cookies.
    $_SERVER['HTTP_HOST']='www.fixture.test';
    ini_set('session.cookie_domain','.fixture.test');ini_set('session.cookie_path','/legacy/');
}
$repo=new Repository($root.'/includes/config');
Session::start($_SERVER,$root,$repo->xml('login')??[]);
if($path==='/https')Session::renew(null,true);
$identity=new SessionIdentity($repo);
if(in_array($path,['/auth-login','/auth-register'],true)){
    // Actual form controllers with synthetic credential/account boundaries only.
    define('__BASE_URL__','http://'.$_SERVER['HTTP_HOST'].'/');
    function isLoggedIn():bool{return false;}
    function check_value($value):bool{return $value!==null&&$value!==''&&$value!==false;}
    function mconfig($key){if($key==='active')return true;throw new \LogicException('Unexpected fixture setting.');}
    function lang($key,$return=true){return $key;}
    function csrf_field():string{return '<input type="hidden" name="csrf_token" value="'.$GLOBALS['identity']->csrf().'">';}
    function csrf_validate():bool{
        try{$GLOBALS['identity']->guard(new Request('POST','/auth',$_POST),'public');return true;}
        catch(Exception $e){return false;}
    }
    function message($type,$text):void{echo '<p class="alert">'.htmlspecialchars($text,ENT_QUOTES,'UTF-8').'</p>';}
    class login{public function validateLogin($name,$password):void{message('success','FIXTURE_LOGIN_OK');}}
    class Account{public function registerAccount(...$args):void{message('success','FIXTURE_REGISTER_OK');}}
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html><body data-fixture-cookie-name="'.session_name().'">';
    require dirname(__DIR__,2).'/modules/'.($path==='/auth-login'?'login':'register').'.php';
    echo '</body></html>';exit;
}
if($path==='/login'){
    Session::authenticate(123,'Fixture',false);
    $_SESSION['timeout']=time()-7201;
}
if($path==='/logout')Session::destroy();
if($path==='/expire'){
    $_SESSION['timeout']=time()-3601;
    file_put_contents($root.'/includes/config/modules/login.xml','<settings><enable_session_timeout>1</enable_session_timeout><session_timeout>3600</session_timeout><persistent_session_days>365</persistent_session_days></settings>');
    $repo->forget('login');
}
header('Content-Type: application/json');
if($path==='/fixture-reset'){Session::clearAuthentication();Session::renew(0,true);}
$authenticated=$identity->user()!==null;
if($path==='/api/v1/session'){
    header('Cache-Control: no-store');echo json_encode(['data'=>['csrf_token'=>$identity->csrf()]]);exit;
}
if($path==='/csrf-check'){
    try{$identity->guard(new Request('POST','/csrf-check',$_POST),'public');echo json_encode(['accepted'=>true]);}
    catch(Exception $e){http_response_code($e->status);echo json_encode(['accepted'=>false]);}
    exit;
}
echo json_encode(['authenticated'=>$authenticated,'csrf_token'=>session_status()===PHP_SESSION_ACTIVE?$identity->csrf():null]);
