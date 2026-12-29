<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments {
    // The browser boot is synthetic; the actual checkout handler and shop methods run below.
    final class Runtime {public static function boot(bool $browser):void{if(!$browser)throw new \RuntimeException('Unexpected webhook boot.');}}
}
namespace {
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');define('ZendaWeb_VIPSHOP_ORDERS','fixture_orders');
function isLoggedIn(){return true;}
function csrf_validate(){return ($GLOBALS['scenario']??'')!=='csrf';}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function canAccessAdminCP($name){return $name==='GameUser';}
function check_value($value){return $value!==null&&$value!=='';}
class CheckoutFixtureDatabase{
    public function fetchOneOrFail($sql,$params){
        if(strpos($sql,'fixture_orders')===false)throw new \RuntimeException('Account information must never be required.');
        return ($params[0]??null)===str_repeat('a',64)&&($params[1]??null)===33?$GLOBALS['fixtureOrder']:null;
    }
}
class CheckoutFixtureShop extends \VIPShop {
    public function __construct(){parent::__construct(new CheckoutFixtureDatabase(),$GLOBALS['fixtureCfg']);}
    public function paymentwallCheckout($token,$userid,array $profile=[]):string{
        $url=parent::paymentwallCheckout($token,$userid,$profile);parse_str(parse_url($url,PHP_URL_QUERY),$params);
        $GLOBALS['receipt']=['email'=>$params['email'],'recipient'=>$params['uid'],'amount'=>$params['amount'],'test_mode'=>$params['test_mode']??'0'];
        return $url;
    }
}
function backend(){return new class{public function root(){return dirname(__DIR__,2);}public function services(){return new class{public function get($service){if($service!=='payments.shop')throw new \RuntimeException('Unexpected service.');return new CheckoutFixtureShop();}};}};}
if(($argv[1]??'')==='--worker'){
    $GLOBALS['scenario']=$scenario=$argv[2];$GLOBALS['receipt']=null;
    $GLOBALS['fixtureCfg']=['active'=>true,'currency'=>'USD','site_base_url'=>__BASE_URL__,'gateways'=>['paymentwall'=>true,'paypal'=>false,'mercadopago'=>false,'test'=>false],
        'paymentwall_project_key'=>'fixture-key','paymentwall_secret_key'=>'fixture-secret','paymentwall_widget'=>'p1_1','paymentwall_test_mode'=>$scenario==='sandbox',
        'paypal_client_id'=>'','paypal_client_secret'=>'','paypal_email'=>'','mercadopago_access_token'=>''];
    $GLOBALS['fixtureOrder']=['order_token'=>str_repeat('a',64),'user_id'=>33,'username'=>'GameUser','product_name'=>'VIP Bronze','gateway'=>'paymentwall','status'=>'pending','delivered'=>0,'price'=>'4.00','currency'=>'USD'];
    if($scenario==='paid')$GLOBALS['fixtureOrder']['status']='paid';
    $_SESSION=['userid'=>$scenario==='owner'?34:33,'username'=>'GameUser'];$_GET=['token'=>str_repeat('a',64)];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
    if(in_array($scenario,['success','sandbox','invalid','csrf'],true)){$_SERVER['REQUEST_METHOD']='POST';$_POST=['payment_email'=>$scenario==='invalid'?'<script>bad</script>':'buyer@example.invalid'];}
    ini_set('log_errors','0');ob_start();
    register_shutdown_function(static function(){echo json_encode(['html'=>ob_get_clean(),'receipt'=>$GLOBALS['receipt'],'error'=>$_SESSION['vipshop_paymentwall_error']??null],JSON_THROW_ON_ERROR);});
    require $root.'/includes/payments/paymentwall/checkout.php';exit;
}
$checks=0;
function checkoutCheck($ok,$message){global $checks;if(!$ok)throw new \RuntimeException($message);$checks++;}
$run=static function($scenario){
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--worker',$scenario],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    $unexpected=preg_replace('/^VIPShop Paymentwall checkout failed: [^\r\n]*\r?\n/m','',$err);
    if($code!==0||trim($unexpected)!=='')throw new \RuntimeException('Checkout worker failed: '.$err);
    return json_decode($out,true,512,JSON_THROW_ON_ERROR);
};
$get=$run('get');$doc=new \DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($get['html']);libxml_clear_errors();$dom=new \DOMXPath($doc);
checkoutCheck(!$get['error']&&!$get['receipt'],'Accounts without email can open the payment email step.');
checkoutCheck($dom->query('//form[@method="post"]//input[@name="payment_email" and @value=""]')->length===1,'Players choose an email instead of inheriting an account email or placeholder.');
checkoutCheck($dom->query('//form//input[@name="csrf_token"]')->length===1,'Receipt submission is protected by CSRF.');
checkoutCheck(strpos($get['html'],'GameUser')!==false&&strpos($get['html'],"won't be saved")!==false,'The page identifies the game recipient and explains email handling.');
foreach(['success'=>'0','sandbox'=>'1'] as $scenario=>$test){$result=$run($scenario);checkoutCheck(!$result['error']&&$result['receipt']===['email'=>'buyer@example.invalid','recipient'=>'GameUser','amount'=>'4.00','test_mode'=>$test],'Actual '.$scenario.' checkout accepts an independently entered receipt email.');}
$invalid=$run('invalid');checkoutCheck(!$invalid['receipt']&&!$invalid['error']&&strpos($invalid['html'],'Enter a valid email for this payment.')!==false,'Invalid receipt input shows a correctable form error.');
checkoutCheck(strpos($invalid['html'],'<script>bad</script>')===false,'The form escapes invalid email input.');
foreach(['csrf','owner','paid'] as $scenario){$result=$run($scenario);checkoutCheck($result['error']!==null&&!$result['receipt'],'The real handler blocks '.$scenario.' without creating checkout.');}
echo "PASS: $checks real Paymentwall email-step, ownership, CSRF and redirect checks. No live account or payment writes.\n";
}
