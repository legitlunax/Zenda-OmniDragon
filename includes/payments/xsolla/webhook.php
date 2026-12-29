<?php
/** Xsolla callbacks never use a browser session or return-page authorization. */
use WebEngine\Backend\Payments\Xsolla\Settings;
use WebEngine\Backend\Payments\Xsolla\Protocol;
use WebEngine\Backend\Payments\Xsolla\WebhookException;
$requestId=bin2hex(random_bytes(16));
\WebEngine\Backend\Support\RequestContext::start('payments.xsolla','webhook',$requestId);
header('X-Request-ID: '.$requestId);
header('Content-Type: application/json; charset=utf-8');
$phase='received';$notificationType=null;
$log=static function(string $severity,string $errorId,?Throwable $error=null)use($requestId):void {
    try { backend()->logger()->log($severity,$errorId,['module'=>'payments.xsolla','operation'=>'webhook','request_id'=>$requestId],$error); } catch(Throwable $ignored) {}
};
$audit=static function(string $action,array $context=[])use($requestId):void {
    // Only adapter-owned enums enter the audit context; never forward webhook fields.
    try { backend()->logger()->audit($action,null,$requestId,['request_id'=>$requestId]+$context); } catch(Throwable $ignored) {}
};
$log('info','XSOLLA_WEBHOOK_RECEIVED');
$reply=static function(int $status,string $code,string $message)use($requestId):void {
    http_response_code($status);echo json_encode(['error'=>['code'=>$code,'message'=>$message],'request_id'=>$requestId]);exit;
};
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    $log('warning','XSOLLA_WEBHOOK_METHOD_REJECTED');
    $audit('xsolla_webhook_rejected',['phase'=>$phase,'code'=>'INVALID_PARAMETER']);
    header('Allow: POST');$reply(405,'INVALID_PARAMETER','POST required');
}
try {
    $settings=Settings::load(backend()->root());
    if($settings->secret()===''||$settings->projectId()<1){
        $log('warning','XSOLLA_WEBHOOK_UNAVAILABLE');
        $audit('xsolla_webhook_retry',['phase'=>$phase,'code'=>'INTERNAL_SERVER_ERROR']);
        $reply(503,'INTERNAL_SERVER_ERROR','Webhook is unavailable');
    }
    $raw=\WebEngine\Backend\Payments\Endpoint::body(static function()use($log,$audit,$phase):void {
        $log('warning','XSOLLA_WEBHOOK_INVALID_PAYLOAD');
        $audit('xsolla_webhook_rejected',['phase'=>$phase,'code'=>'INVALID_PARAMETER','outcome'=>'invalid_payload_size']);
    });
    $headers=function_exists('getallheaders')?getallheaders():[];
    $authorization=Protocol::authorization($_SERVER,is_array($headers)?$headers:[]);
    Protocol::authenticate($raw,$authorization,$settings->secret());
    $phase='authenticated';$log('info','XSOLLA_WEBHOOK_AUTHENTICATED');
    $event=Protocol::json($raw);
    $notificationType=in_array($event['notification_type'],['user_validation','payment','order_paid','refund','partial_refund','order_canceled','ps_declined','dispute'],true)?$event['notification_type']:'unsupported';
    $phase='processing';
    \WebEngine\Backend\Payments\Runtime::boot(false);
    $outcome=backend()->services()->get('payments.shop')->xsolla()->handleRaw($raw,$authorization,$requestId);
    // Fulfillment has committed. Log failures must never turn this acknowledgment into a retry.
    $loggedOutcome=in_array($outcome,['user_validated','duplicate','awaiting_evidence','awaiting_order','sandbox_fulfilled','fulfilled','canceled','cancellation_retained','refund_review','chargeback_ignored','already_fulfilled','declined','unmatched_decline','dispute_ignored'],true)?$outcome:'unknown';
    $log('info','XSOLLA_WEBHOOK_PROCESSED');
    $audit('xsolla_webhook_processed',['notification_type'=>$notificationType,'outcome'=>$loggedOutcome]);
    http_response_code(204);
} catch(WebhookException $error) {
    $code=$error->xsollaCode();
    $log('warning',$code==='INVALID_SIGNATURE'?'XSOLLA_WEBHOOK_INVALID_SIGNATURE':($phase==='authenticated'?'XSOLLA_WEBHOOK_INVALID_PAYLOAD':'XSOLLA_WEBHOOK_REJECTED'));
    $loggedCode=in_array($code,['INVALID_SIGNATURE','INVALID_PARAMETER','INVALID_USER','INCORRECT_INVOICE','INCORRECT_AMOUNT'],true)?$code:'UNKNOWN';
    $context=['phase'=>$phase,'code'=>$loggedCode];
    if($notificationType!==null)$context['notification_type']=$notificationType;
    $audit('xsolla_webhook_rejected',$context);
    $reply(400,$error->xsollaCode(),$error->getMessage());
} catch(Throwable $error) {
    $log('error','PAYMENT_CONFIRMATION_FAILED',$error);
    $context=['phase'=>$phase,'code'=>'INTERNAL_SERVER_ERROR'];
    if($notificationType!==null)$context['notification_type']=$notificationType;
    $audit('xsolla_webhook_retry',$context);
    $reply(503,'INTERNAL_SERVER_ERROR','Payment processing temporarily unavailable; retry required');
}
exit;
