<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Security\Session;
$directory=__DIR__.'/runtime-sessions-'.bin2hex(random_bytes(6));mkdir($directory.'/includes/config/modules',0700,true);
file_put_contents($directory.'/includes/config/webengine.json','{"admins":[]}');
file_put_contents($directory.'/includes/config/modules/login.xml','<settings><enable_session_timeout>0</enable_session_timeout><session_timeout>3600</session_timeout><persistent_session_days>365</persistent_session_days></settings>');
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException($error);
$address=stream_socket_get_name($socket,false);fclose($socket);
$process=proc_open([PHP_BINARY,'-S',$address,'-t',$directory,__DIR__.'/session-router.php'],[0=>['pipe','r'],1=>['file',$directory.'/server.log','a'],2=>['file',$directory.'/server.log','a']],$pipes,dirname(__DIR__,2),array_merge(getenv(),['WEBENGINE_SESSION_TEST_ROOT'=>$directory]));
if(!is_resource($process))throw new RuntimeException('Could not start session test server');fclose($pipes[0]);
$checks=0;$jar=$directory.'/cookies.txt';
function sessionCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
$request=static function(string $path,bool $restart=false,?string $replay=null,?string $post=null)use($address,$jar):array{
    $curl=curl_init('http://'.$address.$path);$headers=[];
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_COOKIESESSION=>$restart,CURLOPT_HEADERFUNCTION=>static function($curl,$line)use(&$headers){$headers[]=$line;return strlen($line);}]);
    if($replay!==null){curl_setopt($curl,CURLOPT_COOKIEFILE,'');curl_setopt($curl,CURLOPT_COOKIE,$replay);}
    if($post!==null){curl_setopt($curl,CURLOPT_POST,true);curl_setopt($curl,CURLOPT_POSTFIELDS,$post);}
    $body=curl_exec($curl);$code=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    return [$code,json_decode((string)$body,true),implode('',$headers)];
};
try{
    for($attempt=0;$attempt<40;++$attempt){$probe=@fsockopen(explode(':',$address)[0],(int)explode(':',$address)[1]);if($probe){fclose($probe);break;}usleep(50000);}
    sessionCheck(!Session::expired(['timeout'=>0],['enable_session_timeout'=>0],99999999),'Disabled inactivity expiry permits long idle periods');
    sessionCheck(!Session::expired(['timeout'=>100],['enable_session_timeout'=>1,'session_timeout'=>300],3699),'Enabled timeout has a minimum one hour');
    sessionCheck(Session::expired(['timeout'=>100],['enable_session_timeout'=>1,'session_timeout'=>300],3701),'Enabled timeout expires after one hour');
    [$status,$data,$headers]=$request('/');sessionCheck($status===200&&is_array($data)&&!$data['authenticated'],'Anonymous isolated session (HTTP '.$status.', response '.gettype($data).')');
    sessionCheck(stripos($headers,'HttpOnly')!==false&&stripos($headers,'SameSite=Lax')!==false,'Session cookie cannot be read by JavaScript');
    sessionCheck(stripos($headers,'path=/')!==false&&strpos($headers,'WESESSID_')!==false,'Session has its own cookie name and scope');
    [$status,$data,$headers]=$request('/login');sessionCheck($status===200&&$data['authenticated'],'Session remains valid after two hours without activity');
    sessionCheck(preg_match('/Max-Age=(\d+)/i',$headers,$expiry)&&((int)$expiry[1])>=31535000,'Successful login issues persistent one-year cookie');
    preg_match('/Set-Cookie:\s*([^=;]+)=([^;]+)/i',$headers,$cookie);$replay=$cookie[1].'='.$cookie[2];
    sessionCheck(count(glob($directory.'/includes/cache/sessions/sess_*'))===1,'Session data lives in private website cache');
    [$status,$data]=$request('/',true);sessionCheck($status===200&&$data['authenticated'],'Login survives simulated browser restart');
    [$status,$data]=$request('/expire');sessionCheck($status===200&&!$data['authenticated']&&strlen($data['csrf_token'])===64,'Optional inactivity expiry leaves a fresh login session');
    $expiredCsrf=$data['csrf_token'];[$status,$data]=$request('/');sessionCheck($data['csrf_token']===$expiredCsrf,'Fresh anonymous CSRF survives the next request');
    file_put_contents($directory.'/includes/config/modules/login.xml','<settings><enable_session_timeout>0</enable_session_timeout><persistent_session_days>365</persistent_session_days></settings>');
    [$status,$data,$headers]=$request('/login');preg_match('/Set-Cookie:\s*([^=;]+)=([^;]+)/i',$headers,$cookie);$replay=$cookie[1].'='.$cookie[2];
    [$status,$data,$headers]=$request('/logout');sessionCheck(!$data['authenticated']&&stripos($headers,'Max-Age=0')!==false,'Manual logout clears the browser cookie');
    [$status,$data]=$request('/',false,$replay);sessionCheck($status===200&&!$data['authenticated'],'Destroyed session cannot be restored by replaying its cookie');
    $oldCsrf=$data['csrf_token'];
    $cookieLines=file($jar,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);$currentCookie=null;
    foreach($cookieLines as $line){$fields=explode("\t",$line);if(count($fields)===7&&strpos($fields[5],'WESESSID_')===0)$currentCookie=$fields[5].'='.$fields[6];}
    sessionCheck(is_string($currentCookie),'Fixture jar contains the anonymous website cookie');
    $name=explode('=',$currentCookie,2)[0];
    [$status,$data,$headers]=$request('/register',false,$name.'=missing-fixture-session; '.$currentCookie.'; unrelated_fixture=leave-me');
    sessionCheck($status===200&&!$data['authenticated']&&$data['csrf_token']!==$oldCsrf,'Conflicting cookies recover to a fresh anonymous identity');
    sessionCheck(preg_match('/Set-Cookie:.*Max-Age=0; path=\/register(?:;|\r)/i',$headers)===1&&preg_match('/Set-Cookie:.*Max-Age=0; path=\/(?:;|\r)/i',$headers)===1,'Recovery expires shadowing page and root cookie scopes: '.preg_replace('/(Set-Cookie:\s*[^=;]+)=([^;]*)/i','$1=<redacted>',$headers));
    sessionCheck(strpos($headers,'unrelated_fixture')===false,'Recovery leaves unrelated site cookies alone');
    $freshCsrf=$data['csrf_token'];[$status,$data]=$request('/register');
    sessionCheck($data['csrf_token']===$freshCsrf,'The recovered token persists without manually clearing the browser jar');
    [$status,$data]=$request('/csrf-check',false,null,'csrf_token='.$oldCsrf);
    sessionCheck($status===419&&!$data['accepted'],'A stale form token is rejected after cookie recovery');
    [$status,$data]=$request('/csrf-check',false,null,'csrf_token='.$freshCsrf);
    sessionCheck($status===200&&$data['accepted'],'A refreshed form token passes the existing server guard');
    foreach(['','csrf_token=wrong','csrf_token%5B%5D='.$freshCsrf] as $post){[$status,$data]=$request('/csrf-check',false,null,$post);sessionCheck($status===419&&!$data['accepted'],'Missing, wrong and array-shaped tokens remain rejected');}
    [$status,$data,$headers]=$request('/login');preg_match('/Set-Cookie:\s*([^=;]+)=([^;]+)/i',$headers,$cookie);$same=$cookie[1].'='.$cookie[2];
    $sameCsrf=$data['csrf_token'];[$status,$data,$headers]=$request('/register',false,$same.'; '.$same);
    sessionCheck($data['authenticated']&&$data['csrf_token']===$sameCsrf,'Duplicate copies of the same identity preserve an authenticated session');
    [$status,$data,$headers]=$request('/nested/scopes',false,$name.'=missing-fixture-session; '.$same);
    sessionCheck(!$data['authenticated'],'Conflicting identities are not selected by cookie order');
    sessionCheck(strpos($headers,'domain=www.fixture.test')!==false&&strpos($headers,'domain=fixture.test')!==false&&strpos($headers,'path=/legacy/')!==false&&strpos($headers,'path=/nested/')!==false,'Recovery clears inherited and www/parent domain and path scopes');
    $replacementLines=array_values(array_filter(explode("\r\n",$headers),static function(string $line):bool{return stripos($line,'Set-Cookie:')===0&&stripos($line,'Max-Age=0')===false;}));
    sessionCheck(count($replacementLines)>=1&&stripos(end($replacementLines),'domain=')===false,'Replacement session cookie is explicitly host-only');
    $scopeCsrf=$data['csrf_token'];[$status,$data]=$request('/');sessionCheck($data['csrf_token']===$scopeCsrf,'Host-only replacement survives the next request');
    [$status,$data,$headers]=$request('/https');sessionCheck(stripos($headers,'secure')!==false,'HTTPS cookies use Secure');
    echo "PASS: $checks isolated session policy and cookie checks. No real accounts or databases used.\n";
    if(in_array('--browser',$argv,true)){
        echo 'ISOLATED_BROWSER_FIXTURE=http://'.$address."/auth-login\n";
        echo "Press Enter to stop and remove this synthetic fixture.\n";fgets(STDIN);
    }
}finally{
    proc_terminate($process);proc_close($process);
    if(strpos(str_replace('\\','/',realpath($directory)),str_replace('\\','/',__DIR__).'/runtime-sessions-')!==0)throw new RuntimeException('Unsafe fixture cleanup path.');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($directory);
}
