<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/http-config.php';
$base=rtrim(webengineTestBaseUrl($argv[1]??null),'/');
if(!preg_match('~^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?(?:/[A-Za-z0-9_-]+)*$~D',$base)) throw new RuntimeException('HTTP tests are restricted to local development URLs.');
$checks=0;$cookie=tempnam(sys_get_temp_dir(),'webengine-backend-cookies-');
function httpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;}
function httpCall(string $path,string $method='GET',?string $body=null,array $headers=[]):array {
    global $base,$cookie;
    $h=curl_init($base.$path);$responseHeaders=[];
    curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_HEADERFUNCTION=>static function($h,string $line)use(&$responseHeaders):int{if(strpos($line,':')!==false){[$key,$value]=explode(':',$line,2);$responseHeaders[strtolower(trim($key))]=trim($value);}return strlen($line);}]);
    if($method==='HEAD')curl_setopt($h,CURLOPT_NOBODY,true);
    if($body!==null)curl_setopt($h,CURLOPT_POSTFIELDS,$body);
    $result=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);$error=curl_error($h);curl_close($h);
    if($result===false)throw new RuntimeException('Local HTTP request failed: '.$error);
    return ['status'=>$status,'body'=>$result,'headers'=>$responseHeaders,'json'=>json_decode($result,true)];
}
try {
    $home=httpCall('/');httpCheck($home['status']===200 && strpos(strtolower($home['body']),'<html')!==false,'Original homepage renders.');
    $login=httpCall('/login/');httpCheck($login['status']===200,'Original login remains available.');
    $health=httpCall('/api/v1/health');httpCheck($health['status']===200 && $health['json']['data']['status']==='ok','Versioned API health is valid JSON.');
    httpCheck(($health['headers']['content-type']??'')==='application/json; charset=utf-8','API content type includes UTF-8.');
    httpCheck(($health['headers']['x-content-type-options']??'')==='nosniff','API sets nosniff.');
    httpCheck(($health['headers']['cache-control']??'')==='no-store','Session/API responses are not publicly cached.');
    httpCheck(strlen($health['headers']['x-request-id']??'')===16,'API provides correlation ID.');
    $head=httpCall('/api/v1/health','HEAD');httpCheck($head['status']===200 && $head['body']==='','HEAD health check returns no body.');
    $session=httpCall('/api/v1/session');httpCheck($session['status']===200 && $session['json']['data']['user']===null && strlen($session['json']['data']['csrf_token'])===64,'Anonymous session contract.');
    preg_match('/name="csrf_token" value="([a-f0-9]{64})"/',$login['body'],$match);
    if(isset($match[1]))httpCheck($match[1]===$session['json']['data']['csrf_token'],'Website and API share the same session/CSRF token.');
    foreach(['/api/v1/me','/api/v1/me/characters','/api/v1/me/social-shares','/api/v1/admin/modules']as $path){$r=httpCall($path);httpCheck($r['status']===401 && isset($r['json']['error']['request_id']),'Private endpoint denies anonymous access: '.$path);}
    $socialDenied=httpCall('/api/v1/me/social-shares/claim','POST','{"campaign":"zendamu-community","platform":"facebook","shared":true}',['Content-Type: application/json']);httpCheck($socialDenied['status']===401,'Anonymous social claims cannot change a balance.');
    $method=httpCall('/api/v1/health','POST','{}',['Content-Type: application/json']);httpCheck($method['status']===405 && ($method['headers']['allow']??'')==='GET','Unsupported methods return JSON 405/Allow.');
    $invalid=httpCall('/api/v1/health','POST','{bad',['Content-Type: application/json']);httpCheck($invalid['status']===400 && isset($invalid['json']['error']),'Malformed JSON returns JSON 400.');
    $array=httpCall('/api/v1/health','POST','[]',['Content-Type: application/json']);httpCheck($array['status']===400,'JSON arrays are rejected for request bodies.');
    $missing=httpCall('/api/v1/does-not-exist');httpCheck($missing['status']===404 && isset($missing['json']['error']),'Unknown endpoint returns JSON 404.');
    $openapi=httpCall('/api/v1/openapi');httpCheck($openapi['status']===200 && $openapi['json']['openapi']==='3.0.3' && !isset($openapi['json']['paths']['/admin/modules/{id}']) && isset($openapi['json']['paths']['/admin/modules/family']['get']),'OpenAPI describes the read-only module inventory and no module write contract.');
    $events=httpCall('/api/v1/events');httpCheck($events['status']===200 && count($events['json']['data']['events'])>0 && isset($events['json']['data']['events'][0]['next_at']),'Existing calendar powers the API.');
    $eventData=$events['json']['data'];$eventState=$eventData['events'][0];
    httpCheck($eventData['active_window_seconds']===300&&strtotime($eventData['server_now'])!==false,'Calendar API exposes its server clock and exact active interval.');
    httpCheck(is_string($eventState['last_at'])&&is_string($eventState['active_until'])&&strtotime($eventState['active_until'])-strtotime($eventState['last_at'])===300,'Calendar dates serialize as ISO timestamps rather than DateTime objects.');
    httpCheck(is_bool($eventState['running'])&&$eventState['running']===(strtotime($eventData['server_now'])>=strtotime($eventState['last_at'])&&strtotime($eventData['server_now'])<strtotime($eventState['active_until'])),'Calendar API activity agrees with the five-minute window.');
    $online=httpCall('/api/online.php');httpCheck($online['status']===200 && is_int($online['json']['online']),'Legacy online endpoint preserves JSON shape and reads live MSSQL.');
    $status=httpCall('/api/v1/status');httpCheck($status['status']===200 && is_int($status['json']['data']['online']),'Versioned status reads live MSSQL.');
    foreach(['/includes/config/backend.json','/includes/backend/src/Kernel.php','/includes/cache/sessions/','/dev/tests/backend.php','/dev/sql/CHARACTER-MODULE-SETUP.md','/dev/logs/debug.log']as $path)httpCheck(httpCall($path)['status']===403,'Private artifact is denied: '.$path);
    foreach(['/dev/tools/db-update.php','/dev/tools/db-widen-tickets.php']as $path)httpCheck(httpCall($path)['status']===403,'Maintenance script is denied over HTTP: '.$path);
    echo 'PASS: '.$checks.' local HTTP checks, including live read-only MSSQL. No accounts or game data changed.'.PHP_EOL;
} finally { unlink($cookie); }
