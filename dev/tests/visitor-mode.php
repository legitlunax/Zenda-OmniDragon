<?php
declare(strict_types=1);
/** Render real guest controllers with no backend access or installed data. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
define('access','index');
define('__BASE_URL__','https://visitor.invalid/sub/site/');
// A theme without the new partial must safely fall back to the default view.
define('__PATH_TEMPLATE_ROOT__',$root.'/dev/tests/missing-visitor-theme/');
function isLoggedIn(){return false;}
function redirect(...$args){throw new RuntimeException('Guest controller unexpectedly redirected.');}
function backend(){throw new RuntimeException('Visitor mode must not resolve account services or database connections.');}
set_error_handler(static function($level,$message,$file,$line){if(!(error_reporting()&$level))return false;throw new ErrorException($message,0,$level,$file,$line);});
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;};
$routes=[
    'market'=>'itemmarket','usercp/itemmarket'=>'itemmarket',
    'usercp/workshop'=>'workshop','usercp/vipshop'=>'vipshop','usercp/voteshop'=>'voteshop',
    'usercp/guilds'=>'guilds','lottery'=>'lottery','usercp/lottery'=>'lottery',
    'usercp/supporttickets'=>'supporttickets','battlepass'=>'battlepass',
];
foreach($routes as $route=>$module){
    foreach(['GET','HEAD','POST','DELETE'] as $method){
        $_SESSION=['language_display'=>'en'];
        $_GET=['tab'=>'manage','id'=>'999','character'=>'OtherPlayer','pay'=>str_repeat('a',64),'switch'=>'paypal'];
        $_POST=$method==='POST'?['market_action'=>'buy','lottery_action'=>'claim','lottery_id'=>'1','action'=>'delete','submit_discord_link'=>'1','submit_order'=>'1','product'=>'vip','gateway'=>'paypal','quantity'=>'1']:[];
        $_SERVER['REQUEST_METHOD']=$method;
        $before=$_SESSION;http_response_code(200);
        ob_start();require $root.'/modules/'.$route.'.php';$html=ob_get_clean();
        $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);$xpath=new DOMXPath($dom);
        $check($xpath->query('//section[@data-visitor-module="'.$module.'"]')->length===1,$route.' renders its visitor page on '.$method);
        $check($xpath->query('//h1')->length===1&&$xpath->query('//article')->length===3,$route.' has a heading and feature previews');
        $check($xpath->query('//form|//input|//textarea|//script')->length===0,$route.' exposes no actions, private forms or private fetch scripts');
        $check($xpath->query('//a[@href="'.__BASE_URL__.'login/"]')->length===1&&$xpath->query('//a[@href="'.__BASE_URL__.'register/"]')->length===1,$route.' auth links preserve the installation base path');
        $check($_SESSION===$before&&strpos($html,'OtherPlayer')===false,$route.' does not mutate sessions or reflect private query inputs');
        $blocked=!in_array($method,['GET','HEAD'],true);
        $check(http_response_code()===($blocked?403:200),$route.' rejects guest writes and permits guest reads');
        if($blocked)$check(strpos($html,'No changes have been made.')!==false,$route.' clearly explains blocked actions');
    }
}
$styles=file_get_contents($root.'/templates/default/inc/stylesheets.php');
foreach(['market','usercp-itemmarket','usercp-workshop','usercp-vipshop','usercp-voteshop','usercp-guilds','lottery','usercp-lottery','usercp-supporttickets','battlepass'] as $route){
    $check(strpos($styles,"'".$route."'")!==false,'Stylesheet routing includes '.$route);
}
$check(strpos($styles,"\$cssFiles[]='visitor-mode.css'")!==false,'Guest pages include shared responsive styling');
restore_error_handler();
echo 'PASS: '.$checks." visitor controller, privacy, action-blocking and base-path checks. No services, SQL or installed-data writes.\n";