<?php
/** Paymentwall Digital Goods GET pingbacks; no player session or frontend boot. */
header('Content-Type: text/plain; charset=utf-8');
$reply=function(int $status,string $body){http_response_code($status);echo $body;exit;};
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');$reply(405,'GET required');}
require_once backend()->root().'/includes/payments/paymentwall/Gateway.php';
$cfg=backend()->config()->json('vipshop');
if(empty($cfg['paymentwall_secret_key']))$reply(503,'Webhook is not configured');
try{$params=VIPShopPaymentwall::parseQuery($_SERVER['QUERY_STRING']??'');}
catch(DomainException $error){$reply(400,'Invalid pingback parameters');}
if(!VIPShopPaymentwall::verify($params,$cfg))$reply(401,'Invalid signature');
$token=$params['goodsid']??'';
if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token))$reply(400,'Invalid order reference');
try{
    \WebEngine\Backend\Payments\Runtime::boot(false);
    backend()->services()->get('payments.shop')->paymentwallPingback($params);
    $reply(200,'OK');
}catch(Throwable $error){
    \WebEngine\Backend\Support\ErrorHandler::report($error,'payments.paymentwall','webhook','PAYMENT_CONFIRMATION_FAILED');
    $reply(503,'Payment could not be processed; retry required');
}
