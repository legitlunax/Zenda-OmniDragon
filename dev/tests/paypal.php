<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/backend/autoload.php';
use WebEngine\Backend\Payments\PayPal\Gateway;
use WebEngine\Backend\Payments\MercadoPago\Client;
define('__PATH_LOGS__', sys_get_temp_dir().DIRECTORY_SEPARATOR);
function check_value($value) { return isset($value) && $value !== '' && $value !== []; }
$checks=0;
function paymentCheck($condition,$message) { global $checks; if(!$condition)throw new RuntimeException($message); ++$checks; }
function paymentReject(callable $fn,$message) { try {$fn();} catch(Throwable $e) {paymentCheck(true,$message); return;} throw new RuntimeException($message); }
class PaypalFixtureShop {
    public $row, $deliveries=0, $fail=false;
    function __construct() { $this->row=['order_token'=>str_repeat('a',64),'gateway'=>'paypal','price'=>'10.00','currency'=>'USD','delivered'=>0,'gateway_txn_id'=>'']; }
    function getOrderByToken($token) { return $token===$this->row['order_token']?$this->row:null; }
    function completeVerifiedOrder($token,$transaction,$gateway) {
        if($this->fail)throw new RuntimeException('Simulated database failure');
        paymentCheck($gateway==='paypal','Provider identity passed to atomic fulfillment');
        if($this->row['delivered'])return true;
        $this->row['delivered']=1; $this->row['gateway_txn_id']=$transaction; ++$this->deliveries; return true;
    }
}
$shop=new PaypalFixtureShop(); $token=$shop->row['order_token'];
foreach([
    ['missing','CAPTURE',10,'USD'],[$token,'',10,'USD'],[$token,'CAPTURE','invalid','USD'],
    [$token,'CAPTURE',9,'USD'],[$token,'CAPTURE',10,'ARS'],[$token,'CAPTURE',INF,'USD'],
] as $input) paymentCheck(Gateway::applyCapture($shop,...$input)===false,'Invalid capture never delivers');
paymentCheck($shop->deliveries===0,'Invalid captures leave order unchanged');
paymentCheck(Gateway::applyCapture($shop,$token,'CAPTURE',10,'usd'),'Valid provider capture delivers');
paymentCheck(Gateway::applyCapture($shop,$token,'CAPTURE',10,'USD') && $shop->deliveries===1,'Duplicate notification is idempotent');
paymentCheck(!Gateway::applyCapture($shop,$token,'OTHER',10,'USD'),'A second payment on an already delivered order requires review');
$shop=new PaypalFixtureShop(); $shop->fail=true;
paymentReject(function()use($shop,$token){Gateway::applyCapture($shop,$token,'CAPTURE',10,'USD');},'Fulfillment failure propagates for webhook retry');
paymentCheck($shop->deliveries===0,'Failure cannot acknowledge delivery');
$shop=new PaypalFixtureShop();
$unit=['custom_id'=>$token,'payments'=>['captures'=>[['id'=>'CAPTURE','status'=>'COMPLETED','amount'=>['value'=>'10.00','currency_code'=>'USD']]]]];
$calls=[]; $responses=[[200,['purchase_units'=>[$unit]]],[422,['details'=>[['issue'=>'ORDER_ALREADY_CAPTURED']]]],[200,['purchase_units'=>[$unit]]]];
$http=function(...$args)use(&$responses,&$calls){$calls[]=$args;return array_shift($responses);};
paymentCheck(Gateway::captureOrder($shop,'https://api-m.paypal.com','access','PAYPALORDER123',$http)==='delivered','Real JSON 422 already-captured response retrieves completed captures');
paymentCheck(count($calls)===3 && $calls[1][4]==='cap-PAYPALORDER123','Capture keeps its stable idempotency key');
paymentCheck($shop->deliveries===1,'Already-captured retry delivers once');
$shop=new PaypalFixtureShop(); $shop->fail=true; $calls=[];
$responses=[[200,['purchase_units'=>[$unit]]],[201,['status'=>'COMPLETED','purchase_units'=>[$unit]]]];
paymentCheck(Gateway::captureOrder($shop,'https://api-m.paypal.com','access','PAYPALORDER123',$http)==='captured','Browser return preserves pending-delivery outcome after fulfillment failure');
paymentCheck($shop->deliveries===0,'Captured provider payment does not imply delivered reward');
$shop=new PaypalFixtureShop(); $calls=[];
$responses=[[200,['purchase_units'=>[['custom_id'=>$token]]]],[422,['details'=>[['issue'=>'UNPROCESSABLE_ENTITY']]]]];
paymentCheck(Gateway::captureOrder($shop,'https://api-m.paypal.com','access','PAYPALORDER123',$http)==='failed' && count($calls)===2,'Other 422 errors cannot deliver');
$calls=[]; $responses=[[200,['purchase_units'=>[['custom_id'=>'foreign']]]]];
paymentCheck(Gateway::captureOrder($shop,'https://api-m.paypal.com','access','PAYPALORDER123',$http)==='failed' && count($calls)===1,'Foreign orders are never captured');
$shop->row['gateway']='tebex';
paymentCheck(!Gateway::applyCapture($shop,$token,'CAPTURE',10,'USD'),'Provider mismatch cannot deliver');
paymentReject(function(){Gateway::http('GET','https://example.com','secret');},'PayPal credentials cannot be sent to another host');
paymentReject(function(){Gateway::token('http://api-m.paypal.com','id','secret');},'PayPal token requests require TLS');
$mp=new Client('secret');
paymentReject(function()use($mp){$mp->request('GET','https://api.mercadopago.com.evil.example/v1/payments/1');},'Mercado Pago credentials cannot leave provider host');
paymentReject(function()use($mp){$mp->request('GET','https://user@api.mercadopago.com/v1/payments/1');},'Provider URL userinfo is rejected');
echo "PASS: $checks payment provider checks. No network requests, charges or game writes.\n";
