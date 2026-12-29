<?php
header('Content-Type: application/json; charset=utf-8');
$reply=static function(int $status,string $result):void{http_response_code($status);echo json_encode(['result'=>$result]);exit;};
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');$reply(405,'POST required');}
$body=\WebEngine\Backend\Payments\Endpoint::body();
$cfg=backend()->config()->json('vipshop');
if(empty($cfg['stripe_webhook_secret']))$reply(503,'Webhook is not configured');
try {
    $signature=$_SERVER['HTTP_STRIPE_SIGNATURE']??'';
    if(!is_string($signature))throw new DomainException('Invalid signature.');
    $event=\WebEngine\Backend\Payments\Stripe\Gateway::event($body,$signature,$cfg['stripe_webhook_secret'],!empty($cfg['stripe_test_mode']));
} catch(DomainException $error) { $reply(400,'Invalid Stripe event or signature'); }
if(!in_array($event['type'],['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.async_payment_failed','checkout.session.expired','charge.refunded','charge.dispute.created'],true))$reply(200,'ignored');
try {
    \WebEngine\Backend\Payments\Runtime::boot(false);
    $reply(200,backend()->services()->get('payments.shop')->stripeEvent($event));
} catch(Throwable $error) {
    \WebEngine\Backend\Support\ErrorHandler::report($error,'payments.stripe','webhook','PAYMENT_CONFIRMATION_FAILED');
    $reply(503,'Payment could not be processed; retry required');
}