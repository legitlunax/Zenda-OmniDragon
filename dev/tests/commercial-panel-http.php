<?php
declare(strict_types=1);
// Included by commercial-licensing.php only, using its owned synthetic DB/keys.
if(PHP_SAPI!=='cli'||!isset($temporary,$store,$signer,$public))exit(1);
$store->run('DELETE FROM owner');$store->run('DELETE FROM attempts');
$store->build('B-20000101000000-0000000000000000',1,2,'failed',['reason'=>'Synthetic failure <script>fixture</script>']);
$setupToken=bin2hex(random_bytes(32));file_put_contents($temporary.'/panel-setup.token',$setupToken);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Cannot reserve panel fixture port.');
$address=stream_socket_get_name($socket,false);fclose($socket);
$process=null;$publicFixture=null;
try {
    $process=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-S',$address,'-t',$temporary,__DIR__.'/commercial-panel-router.php'],[0=>['pipe','r'],1=>['file',$temporary.'/http.log','a'],2=>['file',$temporary.'/http.log','a']],$pipes,dirname(__DIR__,2),array_merge(getenv(),['ZENDAMU_OWNER_STORAGE'=>realpath($temporary)]));
    if(!is_resource($process))throw new RuntimeException('Cannot start owned panel fixture.');fclose($pipes[0]);
    $ready=false;for($attempt=0;$attempt<40;$attempt++){ $probe=@fsockopen('127.0.0.1',(int)explode(':',$address)[1],$errno,$error,0.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000); }zmCheck($ready,'isolated panel server');
    $request=static function(string $query='',?array $data=null,array $extraHeaders=[])use($address,$temporary):array{
        $handle=curl_init('http://'.$address.'/license/panel/'.$query);$headers='';
        curl_setopt_array($handle,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>30,CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>$temporary.'/cookies.txt',CURLOPT_COOKIEJAR=>$temporary.'/cookies.txt',CURLOPT_HTTPHEADER=>$extraHeaders,CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$headers):int{$headers.=$line;return strlen($line);}]);
        if($data!==null)curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
        $body=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);curl_close($handle);
        if($body===false)throw new RuntimeException('Panel fixture request failed.');return [$status,$body,$headers];
    };
    $csrfFrom=static function(string $html):string{if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$html,$m))throw new RuntimeException('Panel CSRF token missing.');return $m[1];};
    $sameOrigin=['Origin: http://'.$address,'Sec-Fetch-Site: same-origin'];
    [$status,$body,$initialHeaders]=$request('?action=download&type=license&id=ZM-000001');zmCheck($status===403,'unauthenticated license download');
    [$status,$html,$headers]=$request();zmCheck($status===200&&strpos($html,'Configurar propietario')!==false,'first owner setup form');$csrf=$csrfFrom($html);
    zmCheck(stripos($initialHeaders,'HttpOnly')!==false&&stripos($initialHeaders,'SameSite=Strict')!==false&&stripos($headers,'Content-Security-Policy:')!==false,'native owner cookie/security headers');
    zmCheck(preg_match('/^Referrer-Policy:\s*same-origin\s*$/mi',$headers)===1,'native browser forms retain their same-origin Origin');
    [$status]=$request('', ['action'=>'setup','setup_token'=>$setupToken,'password'=>'synthetic-http-password','password_confirm'=>'synthetic-http-password']);zmCheck($status===403&&!$store->initialized(),'setup requires CSRF');
    [$status]=$request('', ['action'=>'setup','csrf'=>$csrf,'setup_token'=>$setupToken,'password'=>'synthetic-http-password','password_confirm'=>'synthetic-http-password'],['Origin: null','Sec-Fetch-Site: same-origin']);zmCheck($status===403&&!$store->initialized()&&is_file($temporary.'/panel-setup.token'),'null-origin setup rejected without consuming token');
    [$status,$html]=$request('', ['action'=>'setup','csrf'=>$csrf,'setup_token'=>'invalid','password'=>'synthetic-http-password','password_confirm'=>'synthetic-http-password']);zmCheck(!$store->initialized()&&strpos($html,'Clave local incorrecta')!==false,'setup requires private token');
    [$status]=$request('', ['action'=>'setup','csrf'=>$csrf,'setup_token'=>$setupToken,'password'=>'synthetic-http-password','password_confirm'=>'synthetic-http-password'],$sameOrigin);clearstatcache(true,$temporary.'/panel-setup.token');zmCheck($status===303&&$store->initialized()&&!is_file($temporary.'/panel-setup.token'),'same-origin setup consumes token and initializes owner');
    [$status,$html]=$request();zmCheck($status===200&&strpos($html,'Generate Obfuscated Website')!==false&&strpos($html,'Cerrar sesión')!==false,'authenticated dashboard');$csrf=$csrfFrom($html);
    zmCheck(strpos($html,'placeholder="cliente.com o localhost"')!==false&&strpos($html,'zenda.localhost')!==false,'owner form documents localhost license domains');
    zmCheck(strpos($html,'<details>')!==false&&strpos($html,'&lt;script&gt;fixture&lt;/script&gt;')!==false&&strpos($html,'Synthetic failure <script>')===false,'construction reports are available and escaped');
    [$status]=$request('',null,['Host: evil.example']);zmCheck($status===403,'host rebinding rejected');
    [$status]=$request('', ['action'=>'issue','csrf'=>$csrf,'customer'=>'Synthetic <client>','domain'=>'http-fixture.example','email'=>'','edition'=>'standard','notes'=>'<script>fixture</script>','www'=>'1'],['Origin: http://evil.example']);zmCheck($status===403,'cross-origin write rejected');
    [$status]=$request('', ['action'=>'issue','csrf'=>$csrf,'customer'=>'Synthetic <client>','domain'=>'http-fixture.example','email'=>'','edition'=>'standard','notes'=>'<script>fixture</script>','www'=>'1'],['Origin: http://'.$address,'Sec-Fetch-Site: cross-site']);zmCheck($status===403,'cross-site write rejected even with valid token and Origin');
    [$status]=$request('', ['action'=>'issue','csrf'=>$csrf,'customer'=>'Synthetic <client>','domain'=>'http-fixture.example','email'=>'','edition'=>'standard','notes'=>'<script>fixture</script>','www'=>'1'],$sameOrigin);zmCheck($status===303,'same-origin HTTP license issuance via real signing worker');
    [$status,$html]=$request();zmCheck(strpos($html,'Synthetic &lt;client&gt;')!==false&&strpos($html,'Synthetic <client>')===false,'customer output escaped');
    $httpLicense=$store->license('ZM-000003');
    [$status,$document]=$request('?action=download&type=license&id=ZM-000003');zmCheck($status===200&&\WebEngine\Backend\Licensing\LicenseVerifier::verify($document,$public,'www.http-fixture.example')['revision']===1,'authenticated signed export');
    [$status,$html]=$request('?edit=ZM-000003');zmCheck(strpos($html,'&lt;script&gt;fixture&lt;/script&gt;')!==false,'notes escaped');$csrf=$csrfFrom($html);
    [$status]=$request('', ['action'=>'reissue','csrf'=>$csrf,'id'=>'ZM-000003','customer'=>'Synthetic <client>','domain'=>'http-transferred.example','email'=>'','edition'=>'standard','notes'=>'','www'=>'1'],$sameOrigin);zmCheck($status===303&&(int)$store->license('ZM-000003')['revision']===2,'same-origin HTTP domain transfer reemits');
    zmCheck(\WebEngine\Backend\Licensing\LicenseVerifier::verify($document,$public,'http-fixture.example')['revision']===1,'previous signed export remains valid');
    [$status]=$request('', ['action'=>'reissue','csrf'=>$csrf,'id'=>'ZM-000003','customer'=>'Synthetic <client>','domain'=>'LOCALHOST.','email'=>'','edition'=>'standard','notes'=>'','www'=>''],$sameOrigin);zmCheck($status===303&&(int)$store->license('ZM-000003')['revision']===3,'owner panel can reissue a localhost license');
    [$status,$localDocument]=$request('?action=download&type=license&id=ZM-000003');zmCheck($status===200&&\WebEngine\Backend\Licensing\LicenseVerifier::verify($localDocument,$public,'localhost:8080')['domain']==='localhost','owner panel exports a signed localhost license');
    zmDenied(static function()use($localDocument,$public){\WebEngine\Backend\Licensing\LicenseVerifier::verify($localDocument,$public,'www.localhost');},'local HTTP export requires explicit WWW authorization');
    [$status]=$request('?action=download&type=zip&id=../../signing.key&build=bad');zmCheck($status===400,'download traversal rejected');
    if(isset($report['zip'])&&is_file($report['zip'])) {
        // The artifact comes from the real encrypted build above, never a simulated encoder result.
        $publicFixture=dirname(__DIR__,5).'/generated/.qa-'.bin2hex(random_bytes(12));mkdir($publicFixture,0700);
        $copy=$publicFixture.'/verified-package.zip';copy($report['zip'],$copy);$downloadReport=$report;$downloadReport['zip']=realpath($copy);
        $store->build($report['build'],1,2,'ready',$downloadReport);
        $url='http://localhost/license/generated/'.basename($publicFixture).'/verified-package.zip';$probe=curl_init($url);curl_setopt_array($probe,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>5]);$body=curl_exec($probe);$httpStatus=(int)curl_getinfo($probe,CURLINFO_RESPONSE_CODE);curl_close($probe);zmCheck($httpStatus===403,'real Apache denies completed ZIP');
        [$status,$body]=$request('?action=download&type=zip&id=ZM-000001&build='.$report['build']);zmCheck($status===200&&hash('sha256',$body)===$report['zip_sha256'],'authenticated ZIP download integrity');
        file_put_contents($copy,'tampered',FILE_APPEND);[$status]=$request('?action=download&type=zip&id=ZM-000001&build='.$report['build']);zmCheck($status===400,'tampered completed ZIP rejected');
    }
    [$status,$html]=$request();$csrf=$csrfFrom($html);[$status]=$request('', ['action'=>'logout','csrf'=>$csrf],$sameOrigin);zmCheck($status===303,'same-origin owner logout');
    [$status]=$request('?action=download&type=license&id=ZM-000003');zmCheck($status===403,'logout revokes download access');
    [$status,$html]=$request();$csrf=$csrfFrom($html);[$status]=$request('', ['action'=>'login','csrf'=>$csrf,'password'=>'synthetic-http-password'],$sameOrigin);zmCheck($status===303,'same-origin owner login after setup');
} finally {
    if(is_resource($process)){proc_terminate($process);proc_close($process);}
    if($publicFixture!==null){$resolved=realpath($publicFixture);$parent=realpath(dirname(__DIR__,5).'/generated');if(!$resolved||dirname($resolved)!==$parent||!preg_match('/^\.qa-[a-f0-9]{24}$/D',basename($resolved)))throw new RuntimeException('Unsafe download fixture cleanup.');foreach(glob($resolved.'/*') as $file)unlink($file);rmdir($resolved);}
}
