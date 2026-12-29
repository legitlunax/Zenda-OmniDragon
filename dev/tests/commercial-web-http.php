<?php
declare(strict_types=1);
// Real protected entries. Valid-host Tebex checks use synthetic settings and stop before SQL.
if(PHP_SAPI!=='cli'||!isset($report,$temporary,$encoder))exit(1);
$website=$report['output'].'/website';$plain=$temporary.'/http-probe-source.php';$encoded=$website.'/probe-http.php';
$licensedHost=$report['domain'];
file_put_contents($plain,'<?php require_once __DIR__.\'/includes/commercial-license.php\'; echo "ENCRYPTED_HTTP_OK";');
$encoder->encode($plain,$encoded);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Cannot reserve encrypted HTTP fixture port.');$address=stream_socket_get_name($socket,false);fclose($socket);$process=null;$missingProcess=null;
try {
    $process=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','upload_tmp_dir='.$temporary,'-S',$address,'-t',$website,__DIR__.'/commercial-web-router.php'],[0=>['pipe','r'],1=>['file',$temporary.'/protected-http.log','a'],2=>['file',$temporary.'/protected-http.log','a']],$pipes,dirname(__DIR__,2),array_merge(getenv(),['ZENDAMU_COMMERCIAL_FIXTURE_WEBROOT'=>realpath($website)]));
    if(!is_resource($process))throw new RuntimeException('Cannot start encrypted HTTP fixture.');fclose($pipes[0]);
    $ready=false;for($i=0;$i<40;$i++){$probe=@fsockopen('127.0.0.1',(int)explode(':',$address)[1],$errno,$error,0.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000);}zmCheck($ready,'real protected HTTP fixture');
    $cookiePath=$temporary.'/encrypted-cookies-'.hash('sha256',$website).'.txt';
    $request=static function(string $path,string $host,$data=null,bool $upload=false,array $extraHeaders=[])use($address,$cookiePath):array{$curl=curl_init('http://'.$address.$path);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>5,CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>$cookiePath,CURLOPT_COOKIEJAR=>$cookiePath,CURLOPT_HTTPHEADER=>array_merge(['Host: '.$host,'X-Forwarded-Host: transferred.example'],$extraHeaders)]);if($data!==null)curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$upload||!is_array($data)?$data:http_build_query($data)]);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);return [$status,$body];};
    [$status,$body]=$request('/probe-http.php',$licensedHost);zmCheck($status===200&&$body==='ENCRYPTED_HTTP_OK','actual HTTP signed-domain acceptance');
    [$status,$body]=$request('/probe-http.php',$licensedHost.':8080');zmCheck($status===200&&$body==='ENCRYPTED_HTTP_OK','actual HTTP signed-domain acceptance with a request port');
    [$status,$body]=$request('/probe-http.php','www.'.$licensedHost);zmCheck($status===200&&$body==='ENCRYPTED_HTTP_OK','actual HTTP explicit WWW acceptance');
    foreach(['/probe-http.php','/index.php','/admincp/index.php','/api/guildmark.php','/api/online.php','/api/version.php','/api/v1/index.php','/api/payments/paypal.php','/api/payments/xsolla-webhook.php','/api/payments/tebex-webhook.php','/tebex/webhook/','/tebex/vipshop/webhook/','/tebex/vipshop/webhook/index.php','/install/index.php','/install/install.php'] as $path){[$status,$body]=$request($path,'not-authorized.invalid');zmCheck($status===403&&$body==='Website license validation failed.','alternate protected entry fails closed: '.$path);}
    $tebexConfigPath=$website.'/includes/config/vipshop.json';$cleanTebexConfig=file_get_contents($tebexConfigPath);
    try {
        $tebexConfig=json_decode($cleanTebexConfig,true,64,JSON_THROW_ON_ERROR);$tebexConfig['tebex_webhook_secret']='synthetic-tebex-http-only';file_put_contents($tebexConfigPath,json_encode($tebexConfig));
        $validationBody=json_encode(['id'=>'synthetic-tebex-validation','type'=>'validation.webhook','subject'=>[]]);
        $signature=hash_hmac('sha256',hash('sha256',$validationBody),$tebexConfig['tebex_webhook_secret']);
        foreach(['/api/payments/tebex-webhook.php','/tebex/webhook/','/tebex/vipshop/webhook/','/tebex/vipshop/webhook/index.php'] as $path) {
            [$status,$body]=$request($path,$licensedHost);zmCheck($status===405&&json_decode($body,true)===['error'=>'POST required'],'Tebex canonical/compatibility entry remains POST-only: '.$path);
            [$status,$body]=$request($path,$licensedHost,$validationBody,false,['Content-Type: application/json']);zmCheck($status===401&&json_decode($body,true)===['error'=>'Invalid signature'],'Tebex canonical/compatibility entry rejects unsigned synthetic validation: '.$path);
            [$status,$body]=$request($path,$licensedHost,$validationBody,false,['Content-Type: application/json','X-Signature: '.$signature]);zmCheck($status===200&&json_decode($body,true)===['id'=>'synthetic-tebex-validation'],'Tebex canonical/compatibility entry preserves the signed raw body without redirects or SQL: '.$path);
        }
    } finally {file_put_contents($tebexConfigPath,$cleanTebexConfig);}
    [$status,$body]=$request('/probe-http.php','sub.'.$licensedHost);zmCheck($status===403,'actual HTTP subdomain rejection');
    $csrfFrom=static function(string $html):string{if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$html,$m))throw new RuntimeException('Encrypted installer CSRF token missing.');return $m[1];};
    [$status,$html]=$request('/install/install.php',$licensedHost);zmCheck($status===200&&strpos($html,'Commercial license (.lic)')!==false&&strpos($html,'multipart/form-data')!==false&&strpos($html,'Setup access key')===false,'encrypted installer uses the existing license file instead of a separate setup key');$csrf=$csrfFrom($html);
    zmCheck(!is_file($website.'/includes/config/setup-access.json'),'installer GET does not grant or persist operator authorization');
    [$status,$html]=$request('/install/install.php',$licensedHost,['action'=>'unlock','license'=>new CURLFile($website.'/license.lic')],true);zmCheck(strpos($html,'This form expired.')!==false,'license upload requires native session CSRF');
    [$status,$html]=$request('/install/install.php',$licensedHost,['action'=>'unlock','csrf'=>$csrf]);zmCheck(strpos($html,'Select the license.lic file')!==false,'commercial setup cannot fall back to a legacy key or missing upload');
    $wrongLicense=$temporary.'/wrong-setup-license.lic';file_put_contents($wrongLicense,'synthetic-wrong-license');
    [$status,$html]=$request('/install/install.php',$licensedHost,['action'=>'unlock','csrf'=>$csrf,'license'=>new CURLFile($wrongLicense)],true);zmCheck(strpos($html,'Use the matching license.lic file')!==false,'encrypted installer rejects a different license file');
    file_put_contents($wrongLicense,str_repeat('x',16385));[$status,$html]=$request('/install/install.php',$licensedHost,['action'=>'unlock','csrf'=>$csrf,'license'=>new CURLFile($wrongLicense)],true);zmCheck(strpos($html,'Select the license.lic file')!==false,'oversized native license uploads are rejected');
    [$status,$html]=$request('/install/install.php',$licensedHost,['action'=>'unlock','csrf'=>$csrf,'license'=>new CURLFile($website.'/license.lic')],true,['Sec-Fetch-Site: cross-site']);zmCheck(strpos($html,'Cross-site setup requests')!==false,'cross-site matching-license uploads are rejected');
    [$status]=$request('/install/install.php',$licensedHost,['action'=>'unlock','csrf'=>$csrf,'license'=>new CURLFile($website.'/license.lic')],true);zmCheck($status===303,'native upload of the verified installed license unlocks encrypted setup');
    [$status,$html]=$request('/install/install.php',$licensedHost);zmCheck($status===200&&strpos($html,'Choose what to configure')!==false,'license-authenticated encrypted setup reaches its mode chooser without a database connection');$csrf=$csrfFrom($html);
    [$status]=$request('/install/install.php',$licensedHost,['action'=>'start','mode'=>'install','csrf'=>$csrf]);zmCheck($status===303,'licensed installer starts its existing workflow');
    [$status,$html]=$request('/install/install.php',$licensedHost);zmCheck($status===200&&strpos($html,'Server requirements')!==false,'licensed installer reaches environment checks without SQL or account mutations');$csrf=$csrfFrom($html);
    [$status]=$request('/install/install.php',$licensedHost,['action'=>'lock','csrf'=>$csrf]);zmCheck($status===303,'licensed installer retains explicit web locking');
    [$status,$html]=$request('/install/install.php',$licensedHost);zmCheck(strpos($html,'Commercial license (.lic)')!==false&&strpos($html,'Server requirements')===false,'locking revokes licensed installer grants');
    $setupStatus=\ZendaMU\Owner\Worker::executePhp('putenv('.var_export('ZENDAMU_LICENSE_HOST='.$licensedHost,true).'); $argv=["setup.php","status"]; require '.var_export($website.'/install/setup.php',true).';');
    zmCheck($setupStatus==="License-based setup ready. Browser sessions require the existing license.lic file.\n",'protected setup CLI recognizes license authorization without exposing a new key');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Cannot reserve missing-loader HTTP fixture port.');$missingAddress=stream_socket_get_name($socket,false);fclose($socket);
    $missingProcess=proc_open([PHP_BINARY,'-n','-d','display_errors=0','-d','log_errors=0','-S',$missingAddress,'-t',$website,__DIR__.'/commercial-web-router.php'],[0=>['pipe','r'],1=>['file',$temporary.'/missing-loader-http.log','a'],2=>['file',$temporary.'/missing-loader-http.log','a']],$missingPipes,dirname(__DIR__,2),array_merge(getenv(),['ZENDAMU_COMMERCIAL_FIXTURE_WEBROOT'=>realpath($website)]));
    if(!is_resource($missingProcess))throw new RuntimeException('Cannot start missing-loader HTTP fixture.');fclose($missingPipes[0]);
    $ready=false;for($i=0;$i<40;$i++){$probe=@fsockopen('127.0.0.1',(int)explode(':',$missingAddress)[1],$errno,$error,0.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000);}zmCheck($ready,'isolated HTTP runtime without native extensions');
    $curl=curl_init('http://'.$missingAddress.'/probe-http.php');curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'',CURLOPT_HTTPHEADER=>['Host: '.$licensedHost]]);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    zmCheck($status===200&&$body==='ENCRYPTED_HTTP_OK','licensed package executes over HTTP with PHP -n and bundled Ed25519, without PHPBolt or native Sodium');
} finally {if(is_resource($missingProcess)){proc_terminate($missingProcess);proc_close($missingProcess);}if(is_resource($process)){proc_terminate($process);proc_close($process);}if(is_file($encoded))unlink($encoded);if(is_file($plain))unlink($plain);}
