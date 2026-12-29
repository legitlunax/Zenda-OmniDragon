<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl($argv[1]??null);$checks=0;
function pwHttpCheck($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$send=function($path,$method='GET')use($base){
    $curl=curl_init($base.$path);curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false]);
    $raw=curl_exec($curl);if($raw===false)throw new RuntimeException(curl_error($curl));
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$headerSize=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);curl_close($curl);
    return [$status,substr($raw,0,$headerSize),substr($raw,$headerSize)];
};
$cfg=json_decode(file_get_contents(dirname(__DIR__,2).'/includes/config/vipshop.json'),true);
foreach(['api/payments/','api/vipshop/'] as $prefix){
    $reply=$send($prefix.'paymentwall.php');pwHttpCheck($reply[0]===302&&stripos($reply[1],'login/')!==false,'Checkout requires login.');
    pwHttpCheck(stripos($reply[1],'Cache-Control: no-store')!==false,'Checkout cannot be cached.');
    pwHttpCheck($send($prefix.'paymentwall.php','POST')[0]===302,'Submitting an email still requires login.');
    foreach(['DELETE'] as $method)pwHttpCheck($send($prefix.'paymentwall.php',$method)[0]===405,'Checkout rejects unsupported method.');
    $reply=$send($prefix.'paymentwall-webhook.php?goodsid='.str_repeat('a',64).'&uid=Fixture&type=0&ref=b123&sign_version=3');
    pwHttpCheck($reply[0]===(empty($cfg['paymentwall_secret_key'])?503:401),'Unsigned pingback is rejected without attempting delivery.');
    pwHttpCheck(stripos($reply[1],'Set-Cookie:')===false&&stripos($reply[1],'Location:')===false,'Pingback has no browser session or redirect.');
    pwHttpCheck(stripos($reply[1],'Cache-Control: no-store')!==false&&stripos($reply[1],'Content-Type: text/plain')!==false,'Pingback response uses uncached plain text.');
    pwHttpCheck($send($prefix.'paymentwall-webhook.php','POST')[0]===405,'Paymentwall pingback uses GET only.');
}
if(!empty($cfg['paymentwall_secret_key'])){
    require_once dirname(__DIR__,2).'/includes/payments/paymentwall/Gateway.php';
    // A random nonexistent order exercises real backend boot/SQL without fulfilling any purchase.
    $token=bin2hex(random_bytes(32));
    $event=['uid'=>'WebhookProbe','goodsid'=>$token,'type'=>'0','ref'=>'b-probe-'.bin2hex(random_bytes(8)),
        'sign_version'=>'3','slength'=>'','speriod'=>'','pw_amount'=>'1.00','pw_currency'=>'USD'];
    $event['sig']=VIPShopPaymentwall::signature($event,$cfg['paymentwall_secret_key']);
    $log=dirname(__DIR__,2).'/includes/logs/php_errors.log';
    clearstatcache(true,$log);$offset=is_file($log)?filesize($log):0;
    $reply=$send('api/payments/paymentwall-webhook.php?'.http_build_query($event,'','&',PHP_QUERY_RFC3986));
    pwHttpCheck($reply[0]===503&&$reply[2]==='Payment could not be processed; retry required','Signed unknown-order probe returns a retryable response.');
    pwHttpCheck(stripos($reply[1],'Set-Cookie:')===false&&stripos($reply[1],'Location:')===false,'Authenticated pingback boots without a browser session or redirect.');
    $handle=fopen($log,'rb');if(!$handle)throw new RuntimeException('Cannot inspect webhook probe log.');
    fseek($handle,$offset);$newLog=stream_get_contents($handle);fclose($handle);
    pwHttpCheck(strpos($newLog,'order='.$token.' Paymentwall order not found.')!==false,'Real runtime, service resolution and database lookup reach the unknown-order guard.');
}
pwHttpCheck($send('includes/payments/paymentwall/webhook.php')[0]===403,'Private implementation cannot be called directly.');
echo "PASS: $checks Paymentwall adapter, session guard, unsigned and read-only signed webhook HTTP checks. No purchases or live payments.\n";
