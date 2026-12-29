<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/http-config.php';
$base=rtrim(webengineTestBaseUrl(),'/');$checks=0;
function adminHttpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;}
foreach(['/admincp/','/admincp/?module=vipshop'] as $path){
    $curl=curl_init($base.$path);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15]);
    $response=curl_exec($curl);if($response===false)throw new RuntimeException('Local HTTP check failed.');$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    adminHttpCheck(in_array($status,[301,302,303],true),'Anonymous users are redirected before module execution.');
    adminHttpCheck(stripos($response,'Cache-Control: no-store')!==false&&stripos($response,'X-Frame-Options: DENY')!==false,'Private headers cover anonymous/redirect responses too.');
    preg_match('/Content-Security-Policy:([^\r\n]+)/i',$response,$match);adminHttpCheck(isset($match[1])&&preg_match("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/",$match[1])===1,'Live administration sends a nonce-based script policy.');
}
foreach(['/admincp/modules/vipshop.php','/admincp/modules/mconfig/login.php','/admincp/inc/security.php','/admincp/inc/functions.php','/dev/tests/admin-security.php'] as $path){$curl=curl_init($base.$path);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15]);curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);adminHttpCheck($status===403,'Private administration/diagnostic entry points are blocked: '.$path);}
foreach(['/admincp/js/configuration.js','/admincp/css/components/admin-configuration.css'] as $path){$curl=curl_init($base.$path);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);$body=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);adminHttpCheck($status===200&&strlen((string)$body)>100,'Local configuration assets load.');}
echo "PASS: $checks read-only AdminCP HTTP checks. No login, mutation or payment requests.\n";
