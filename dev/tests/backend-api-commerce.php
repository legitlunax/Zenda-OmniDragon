<?php
declare(strict_types=1);
/** Real new/legacy controllers, synthetic services only. Never boot the installed site. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
require $root.'/admincp/inc/functions.php';
function config($key,$return=false){return $key==='admins'?['owner'=>100,'admin'=>50]:null;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="'.str_repeat('a',64).'">';}
function omniversalSdk(){return new class {
    public function itemCommerce(){++$GLOBALS['serviceCalls'];return new class {
        public function settings():array{return \ZendaMod\CommerceCore\Config\Settings::defaults();}
    };}
};}
function message($kind,$text){echo '<div>'.htmlspecialchars($text,ENT_QUOTES).'</div>';}
function backend(){return new class {public function services(){return $this;}public function get($id){
    ++$GLOBALS['serviceCalls'];if($id!=='commerce.core')throw new LogicException('Unexpected service resolution.');
    return new class {public function settings():array{return \ZendaMod\CommerceCore\Config\Settings::defaults();}};
}};}
$checks=0;$GLOBALS['serviceCalls']=0;
$check=static function(bool $ok,string $message)use(&$checks):void{if(!$ok)throw new RuntimeException($message);++$checks;};
$render=static function(string $route,string $actor='owner',bool $elevated=true,string $method='GET',array $post=[])use($root):string{
    // The warnings and diagnostics sections are SDK-owned now; the commerce
    // surface answers with a family member section.
    $_GET=['tab'=>'catalog','member'=>'commerceconfig'];$_POST=$post;$_SERVER['REQUEST_METHOD']=$method;
    $_SESSION=['username'=>$actor,'userid'=>1,'valid'=>true,'csrf_token'=>str_repeat('a',64)];
    if($elevated){$_SESSION['admincp_verified_at']=time();$_SESSION['admincp_verified_user']=$actor;}
    $GLOBALS['admin_module_workspace_rendering']=true;
    ob_start();try{require $root.'/admincp/modules/'.$route.'.php';return ob_get_contents();}finally{ob_end_clean();}
};
foreach(['backend_commerce','commerce_core'] as $route){
    $before=$GLOBALS['serviceCalls'];
    $html=$render($route,'admin');$check($GLOBALS['serviceCalls']===$before&&strpos($html,'Owner access')!==false,$route.' rejects non-owners before service resolution.');
    $html=$render($route,'owner',false);$check($GLOBALS['serviceCalls']===$before&&strpos($html,'Owner access')!==false,$route.' preserves elevation.');
    $html=$render($route,'owner',true,'POST',['csrf_token'=>'bad','commerce_complete'=>'1']);
    $check($GLOBALS['serviceCalls']===$before&&strpos($html,'security token')!==false,$route.' rejects invalid CSRF before services.');
    $html=$render($route);$check($GLOBALS['serviceCalls']>$before&&strpos($html,'OMNIDRAGON CONTROL CENTER / COMMERCE')!==false,$route.' reuses the commerce workspace.');
    $check(strpos($html,'module=backend_commerce')!==false&&strpos($html,'tab=omniversal')!==false,$route.' generates canonical links and Omniversal return path.');
}
foreach(['commerce_core&tab=recipes&version=7','modules_manager&config=commerce_core&tab=recipes&version=7'] as $legacy){
    $check(admincp_base($legacy)===admincp_base('backend_commerce&tab=recipes&version=7'),'Legacy links preserve selected tab and parameters.');
}
$check(!\WebEngine\Backend\Security\AdminPolicy::allows(config('admins'),'admin','backend_commerce'),'New route remains owner-only in the central policy.');
$GLOBALS['admin_module_workspace_rendering']=false;
ob_start();
require $root.'/admincp/modules/backend_commerce.php';
ob_end_clean();
$check($GLOBALS['admin_module_workspace_rendering']===false,'Adapter restores prior workspace context.');
echo "PASS: $checks Backend API commerce route, legacy compatibility and authorization checks. Synthetic services only.\n";