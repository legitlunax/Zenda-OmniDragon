<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__, 2);
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl($argv[1]??null);
$checks=0;
function paymentHttpCheck($ok,$message) { global $checks; if(!$ok)throw new RuntimeException($message); ++$checks; }
$send=function($path,$method='GET',$body=null,$headers=[])use($base){
    $curl=curl_init($base.$path);
    curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,
        CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers]);
    if($body!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,$body);
    $raw=curl_exec($curl); if($raw===false)throw new RuntimeException('HTTP check failed: '.curl_error($curl));
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE); $size=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);curl_close($curl);
    return [$status,substr($raw,0,$size),substr($raw,$size)];
};
foreach(['api/payments/','api/vipshop/'] as $prefix){
    foreach(['paypal','mercadopago'] as $provider){
        $reply=$send($prefix.$provider.'.php'); paymentHttpCheck($reply[0]===400,'Missing checkout reference: '.$prefix.$provider);
        paymentHttpCheck(stripos($reply[1],'Cache-Control: no-store')!==false,'Payment response cannot be cached');
        paymentHttpCheck($send($prefix.$provider.'.php','DELETE')[0]===405,'Unsupported method rejected');
    }
    $reply=$send($prefix.'mercadopago.php','POST','{}',['Content-Type: application/json']);
    paymentHttpCheck($reply[0]===400,'Malformed Mercado Pago callback is rejected');
    paymentHttpCheck(stripos($reply[1],'Set-Cookie:')===false && stripos($reply[1],'Location:')===false,'Callback has no browser session or redirect');
    $reply=$send($prefix.'paypal.php','POST','');
    paymentHttpCheck($reply[0]===200 && stripos($reply[1],'Set-Cookie:')===false,'Empty PayPal callback has no browser session or outbound request');
    $reply=$send($prefix.'tebex.php');
    paymentHttpCheck($reply[0]===302 && stripos($reply[1],'login/')!==false,'Tebex checkout retains login guard');
}
$cfg=json_decode(file_get_contents($root.'/includes/config/vipshop.json'),true);
$secret=$cfg['tebex_webhook_secret']??'';
foreach(['paypal','mercadopago','tebex-webhook'] as $provider) {
    paymentHttpCheck($send('api/payments/'.$provider.'.php','POST',str_repeat('x',1048577),['Content-Type: application/json'])[0]===413,'Oversized provider payload rejected');
}
foreach(['api/payments/tebex-webhook.php','tebex/vipshop/webhook/'] as $path){
    paymentHttpCheck($send($path)[0]===405,'Tebex webhook is POST only');
    $event=['id'=>'cms-refactor-validation','type'=>'validation.webhook','subject'=>[]];$body=json_encode($event);
    paymentHttpCheck($send($path,'POST',$body,['Content-Type: application/json'])[0]===($secret===''?503:401),'Unsigned Tebex callback rejected');
    if($secret!==''){
        $signature='X-Signature: '.hash_hmac('sha256',hash('sha256',$body),$secret);
        $reply=$send($path,'POST',$body,['Content-Type: application/json',$signature]);
        paymentHttpCheck($reply[0]===200 && json_decode($reply[2],true)===['id'=>$event['id']],'Signed Tebex validation works');
        paymentHttpCheck(stripos($reply[1],'Set-Cookie:')===false,'Tebex validation opens no session');
        $event['type']='payment.completed';$event['subject']=['custom'=>['vipshop_order'=>bin2hex(random_bytes(32))]];$body=json_encode($event);
        $reply=$send($path,'POST',$body,['Content-Type: application/json','X-Signature: '.hash_hmac('sha256',hash('sha256',$body),$secret)]);
        paymentHttpCheck($reply[0]===503 && isset(json_decode($reply[2],true)['error']),'Missing local order retries without redirect or delivery');
    }
}
foreach(['api/paypal.php','api/mercadopago.php','api/paymentwall.php','api/mercadopago/index.php'] as $path){
    $reply=$send($path); paymentHttpCheck(!is_file($root.'/'.$path) && $reply[0]!==200,'Removed demo/donation endpoint cannot execute');
}
paymentHttpCheck($send('includes/payments/paypal/checkout.php')[0]===403,'Private payment implementation is blocked over HTTP');
echo "PASS: $checks payment HTTP checks. No charges or purchases delivered.\n";
