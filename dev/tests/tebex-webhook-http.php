<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$cfg=json_decode(file_get_contents(dirname(__DIR__, 2).'/includes/config/vipshop.json'),true);
$secret=$cfg['tebex_webhook_secret']??'';
if($secret==='') throw new Exception('Configure webhook signing secret first.');
require_once __DIR__.'/http-config.php';
$base=rtrim(webengineTestBaseUrl($argv[1]??null),'/');
$count=0;
$send=function($event,$signed=true)use($secret,&$count,$base){
    $raw=json_encode($event); $headers=array('Content-Type: application/json');
    if($signed) $headers[]='X-Signature: '.hash_hmac('sha256',hash('sha256',$raw),$secret);
    $ch=curl_init($base.'/api/payments/tebex-webhook.php');
    curl_setopt_array($ch,array(CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$raw,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false));
    $body=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    $count++; return array($status,json_decode($body,true));
};
$event=array('id'=>'vipshop-validation-test','type'=>'validation.webhook','subject'=>array());
if($send($event)!==array(200,array('id'=>'vipshop-validation-test'))) throw new Exception('Signed validation failed');
if($send($event,false)[0]!==401) throw new Exception('Unsigned validation was not rejected');
$event['type']='payment.completed';
if($send($event)!==array(200,array('ignored'=>true))) throw new Exception('Unrelated purchase was not ignored');
// Random nonexistent order tests the full DB bootstrap without touching any player/order.
$event['subject']=array('custom'=>array('vipshop_order'=>bin2hex(random_bytes(32))));
$result=$send($event);
if($result[0]!==503 || !isset($result[1]['error'])) throw new Exception('Missing order must return JSON 503 for retry, without redirect');
echo $count." live local HTTP checks passed; no purchases delivered.\n";
