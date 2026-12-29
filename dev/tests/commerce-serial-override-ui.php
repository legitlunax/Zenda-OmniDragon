<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','admincp');
require dirname(__DIR__,2).'/includes/backend/autoload.php';
require dirname(__DIR__,2).'/admincp/inc/configuration.php';
function admincp_base($module=''){return '/fixture/admincp/?module='.$module;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function message($type,$message){echo '<div>'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</div>';}

use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Application\WebshopApplication;

$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$render=static function(bool $enabled,bool $preview=false):string{
    $commerceActor='FixtureOwner';$commerceTab='setup';$commerceNotice=[];$commerceError=null;
    $saved=Settings::defaults();$saved['allow_unreviewed_serial_allocator']=$enabled;
    $values=$saved;if($preview)$values['allow_unreviewed_serial_allocator']=false;
    $commerceData=['settings'=>$values,'persisted_settings'=>$saved,'settings_source'=>$preview?'preview':'saved'];
    ob_start();
    try{require dirname(__DIR__,2).'/admincp/modules/commerce_core/workspace.php';return (string)ob_get_contents();}
    finally{ob_end_clean();}
};
set_error_handler(static function($level,$message,$file,$line):void{throw new ErrorException($message,0,$level,$file,$line);});
try{
    $strict=$render(false);$unsafe=$render(true);$preview=$render(true,true);
    $check(strpos($strict,'Format verification &amp; subsystem switches')!==false,'Activation section renders');
    $check(strpos($strict,'type="checkbox" id="allow_unreviewed_serial_allocator" name="allow_unreviewed_serial_allocator" value="1">')!==false,'Default checkbox is unchecked');
    $check(strpos($unsafe,'name="allow_unreviewed_serial_allocator" value="1" checked')!==false,'Saved unsafe checkbox renders checked');
    $check(strpos($strict,'name="allow_unreviewed_serial_allocator" value="0"')!==false,'Unchecked checkbox posts explicit false');
    $check(strpos($strict,'role="alert"')===false&&strpos($unsafe,'role="alert"')!==false,'Persistent danger warning follows saved override');
    $check(strpos($preview,'Unsafe serial concurrency override enabled.')!==false,'Unsaved preview cannot conceal active saved override');
    $check(strpos($unsafe,'changed procedure with an unknown fingerprint')!==false,'Warning explains procedure drift');
    $check(strpos($unsafe,'subsequent allocations')!==false,'Warning explains disabling override');
    // Exercise the real request normalizer without constructing live services.
    $app=(new ReflectionClass(WebshopApplication::class))->newInstanceWithoutConstructor();
    $request=$app->checkoutRequest(['order_type'=>'PACKAGE','package_id'=>'1','idempotency_key'=>'fixture-serial-override-001','allow_unreviewed_serial_allocator'=>true]);
    $check(!array_key_exists('allow_unreviewed_serial_allocator',$request),'Posted consumer option is discarded by checkout request normalization');
    echo 'PASS: '.$checks.' serial override UI and request checks. No installed settings or SQL.'.PHP_EOL;
}finally{restore_error_handler();}