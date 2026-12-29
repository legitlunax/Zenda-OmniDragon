<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Reviewed isolation: only synthetic keys/licenses, private owned temporary SQLite/files,
// real YAK Pro probes, and optional private builds with inert Apache denial probes.
require dirname(__DIR__,3).'/src/bootstrap.php';
use WebEngine\Backend\Licensing\Domain;
use WebEngine\Backend\Licensing\LicenseVerifier;
use WebEngine\Backend\Http\Url;
use ZendaMU\Owner\Store;
use ZendaMU\Owner\Signer;
use ZendaMU\Owner\YakProEncoder;
use ZendaMU\Owner\Builder;
use ZendaMU\Owner\Manifest;
use ZendaMU\Owner\Worker;
$checks=0;
function zmCheck(bool $ok,string $label): void { global $checks; if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++; }
function zmDenied(callable $call,string $label): void { try{$call();}catch(Throwable $e){zmCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label); }
function zmCleanup(string $path): void {
    $root=realpath(ZendaMU\Owner\ROOT.'/workspaces');$target=realpath($path);
    if(!$target||!$root||strncasecmp(str_replace('\\','/',$target),str_replace('\\','/',$root).'/',strlen($root)+1)!==0)throw new RuntimeException('Unsafe test cleanup.');
    foreach(new DirectoryIterator($path) as $file){if($file->isDot())continue;if($file->isDir()&&!$file->isLink())zmCleanup($file->getPathname());else unlink($file->getPathname());}rmdir($path);
}
$temporary=ZendaMU\Owner\ROOT.'/workspaces/test-'.bin2hex(random_bytes(12));mkdir($temporary,0700,true);
try {
    $signer=new Signer($temporary);$signer->initialize();$public=$signer->publicKey();$store=new Store($temporary);
    $input=['customer'=>'Synthetic compatibility fixture','email'=>'','domain'=>'Example.COM.','www'=>true,'edition'=>'standard','notes'=>'Synthetic fixture; not a customer license.'];
    $license=$store->issue($input,$signer);zmCheck($license['id']==='ZM-000001','sequential identity');
    $valid=LicenseVerifier::verify($license['document'],$public,'EXAMPLE.COM:443');zmCheck($valid['domain']==='example.com'&&$valid['permanent']===true,'normalization and perpetual policy');
    zmCheck(LicenseVerifier::verify($license['document'],$public,'www.example.com')['id']===$license['id'],'explicit WWW');
    foreach(['otherexample.com','sub.example.com','example.net','example.com.evil.net','https://example.com','example.com:0','example.com:65536','example.com@evil.net','example.com/',''] as $host)zmDenied(static function()use($license,$public,$host){LicenseVerifier::verify($license['document'],$public,$host);},'host rejected');
    zmCheck(Domain::normalize(' LOCALHOST. ')==='localhost'&&Domain::requestHost('LOCALHOST:8080')==='localhost','localhost normalization and request ports');
    foreach(['127.0.0.1','::1','localhost:8080','http://localhost','localhost/path','localhost@evil.com','*.localhost','-bad.com','a..com','*.example.com','foo/bar.com',str_repeat('a',64).'.com'] as $domain)zmDenied(static function()use($domain){Domain::normalize($domain);},'domain rejected');
    mkdir($temporary.'/localhost-licenses');$localStore=new Store($temporary.'/localhost-licenses');
    $localInput=$input;$localInput['domain']='LOCALHOST.';$localInput['www']=false;
    $localLicense=$localStore->issue($localInput,$signer);
    zmCheck(LicenseVerifier::verify($localLicense['document'],$public,'localhost:8080')['domain']==='localhost','signed localhost license accepts its exact host with a request port');
    foreach(['www.localhost','sub.localhost','localhost.evil.com','127.0.0.1','example.com','localhost:0','localhost:65536'] as $host)zmDenied(static function()use($localLicense,$public,$host){LicenseVerifier::verify($localLicense['document'],$public,$host);},'localhost license rejects other hosts');
    zmDenied(static function()use($license,$public){LicenseVerifier::verify($license['document'],$public,'localhost');},'commercial DNS license does not automatically authorize localhost');
    $localInput['www']=true;$localLicense=$localStore->issue($localInput,$signer,$localLicense['id']);
    zmCheck(LicenseVerifier::verify($localLicense['document'],$public,'www.localhost')['revision']===2,'localhost WWW alias requires a signed reissue');
    $localInput['domain']='zenda.localhost';$localInput['www']=false;$localSubdomain=$localStore->issue($localInput,$signer);
    zmCheck(LicenseVerifier::verify($localSubdomain['document'],$public,'zenda.localhost')['domain']==='zenda.localhost','signed localhost subdomain is accepted');
    zmDenied(static function()use($localSubdomain,$public){LicenseVerifier::verify($localSubdomain['document'],$public,'localhost');},'localhost subdomain license does not authorize its parent');
    zmDenied(static function()use($license,$public){LicenseVerifier::verify('', $public,'example.com');},'missing license');
    $envelope=json_decode($license['document'],true);$signature=base64_decode($envelope['signature']);$signature[0]=chr(ord($signature[0])^1);$envelope['signature']=base64_encode($signature);
    zmDenied(static function()use($envelope,$public){LicenseVerifier::verify(json_encode($envelope),$public,'example.com');},'modified signature');
    $payload=$valid;$payload['domain']='attacker.com';$envelope=json_decode($license['document'],true);$envelope['payload']=base64_encode(LicenseVerifier::canonical($payload));
    zmDenied(static function()use($envelope,$public){LicenseVerifier::verify(json_encode($envelope),$public,'attacker.com');},'modified payload');
    zmDenied(static function()use($license,$public){LicenseVerifier::verify($license['document'],$public,'example.com','enterprise');},'wrong edition');
    zmDenied(static function()use($license,$public){LicenseVerifier::verify($license['document'],$public,'example.com',null,'ZM-000002');},'wrong identity');
    foreach(['format'=>2,'product'=>'another-cms','revision'=>'1','permanent'=>false,'allow_www'=>1,'issued_at'=>'2026-02-30T10:00:00Z'] as $key=>$value) { $invalid=$valid;$invalid[$key]=$value;zmDenied(static function()use($invalid){LicenseVerifier::canonical($invalid);},'typed format rejected'); }
    $extra=$valid;$extra['expires']='2030-01-01';zmDenied(static function()use($extra){LicenseVerifier::canonical($extra);},'unrecognized expiry format');
    $unaliased=$input;$unaliased['www']=false;$unaliased['domain']='separate.example';$second=$store->issue($unaliased,$signer);zmCheck($second['id']==='ZM-000002','next identity');
    zmDenied(static function()use($second,$public){LicenseVerifier::verify($second['document'],$public,'www.separate.example');},'WWW not automatic');
    $transferred=$input;$transferred['domain']='transferred.example';$new=$store->issue($transferred,$signer,$license['id']);zmCheck((int)$new['revision']===2,'new revision');
    zmCheck(LicenseVerifier::verify($license['document'],$public,'example.com')['revision']===1,'old offline emission remains valid');
    zmCheck(count($store->query('SELECT * FROM emissions'))===3,'emission history');
    $store->setup('synthetic-long-password-917');zmCheck($store->initialized(),'owner initialized');
    zmDenied(static function()use($store){$store->setup('second-password-long');},'setup cannot overwrite owner');
    zmCheck($store->login('synthetic-long-password-917','127.0.0.1'),'owner password accepted');
    for($i=0;$i<5;$i++)zmCheck(!$store->login('wrong','127.0.0.1'),'bad owner password rejected');
    zmCheck(!$store->login('synthetic-long-password-917','127.0.0.1'),'throttle applies even to valid password');
    $url=Url::fromServer(['HTTP_HOST'=>'localhost:8080','SCRIPT_NAME'=>'/cms/admincp/index.php','SCRIPT_FILENAME'=>'C:/xampp/htdocs/admincp/index.php'],'C:/xampp/htdocs');
    zmCheck($url->base()==='http://localhost:8080/cms/','subdirectory URL');
    zmCheck($url->module('register','',[],true)==='http://localhost:8080/cms/index.php?page=register','query compatibility');
    zmCheck($url->module('register')==='http://localhost:8080/cms/register/','clean route');
    zmCheck($url->admin('home',['q'=>'a b'])==='http://localhost:8080/cms/admincp/?module=home&q=a%20b','admin queries');
    zmCheck($url->api('v1/health')==='http://localhost:8080/cms/api/v1/health','API base');
    zmCheck(Url::fromServer(['HTTP_HOST'=>'example.com','HTTPS'=>'on','SCRIPT_NAME'=>'/index.php','SCRIPT_FILENAME'=>'/var/www/site/index.php'],'/var/www/site')->base()==='https://example.com/','Linux/HTTPS URL');
    foreach(['//evil.com','../private','https://evil.com',"\nheader"] as $path)zmDenied(static function()use($url,$path){$url->path($path);},'unsafe internal URL');
    foreach(['../secret','/absolute','x/../secret','x\\secret'] as $path)zmDenied(static function()use($path){Manifest::path($path);},'manifest traversal');
    $encoder=new YakProEncoder();
    $selfTestCode='require '.var_export($commercialBootstrap,true).'; echo json_encode((new \\ZendaMU\\Owner\\YakProEncoder())->selfTest('.var_export($temporary.'/encoder',true).'));';
    zmCheck(json_decode(Worker::executePhp($selfTestCode),true)['passed']===10,'real YAK Pro execution cases including nested include returns and namespace guards');
    $runtimeSource=$temporary.'/missing-loader-source.php';$runtimeEncoded=$temporary.'/missing-loader-encoded.php';
    file_put_contents($runtimeSource,'<?php echo "UNEXPECTED_APPLICATION_EXECUTION";');
    $encoder->encode($runtimeSource,$runtimeEncoded);
    $runtimeProcess=proc_open([PHP_BINARY,'-n',$runtimeEncoded],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$runtimePipes,$temporary,null,['bypass_shell'=>true]);
    if(!is_resource($runtimeProcess))throw new RuntimeException('Cannot start isolated missing-loader fixture.');
    fclose($runtimePipes[0]);$runtimeOutput=stream_get_contents($runtimePipes[1]);fclose($runtimePipes[1]);$runtimeError=stream_get_contents($runtimePipes[2]);fclose($runtimePipes[2]);$runtimeExit=proc_close($runtimeProcess);
    zmCheck($runtimeExit===0&&$runtimeOutput==='UNEXPECTED_APPLICATION_EXECUTION'&&$runtimeError==='','YAK Pro output executes on PHP -n with no runtime loader or build tools');
    $vectorPublic=hex2bin('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a');
    $vectorSignature=hex2bin('e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e065224901555fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b');
    zmCheck(sodium_crypto_sign_verify_detached($vectorSignature,'',$vectorPublic),'independent RFC 8032 Ed25519 verification vector');
    $vectorKey=hex2bin('9d61b19deffd5a60ba844af492ec2cc44449c5697b326919703bac031cae7f60').$vectorPublic;
    zmCheck(sodium_crypto_sign_detached('',$vectorKey)===$vectorSignature,'independent RFC 8032 Ed25519 signing vector');
    zmCheck(Worker::call('status')['available']===true,'private worker has real encoder');
    zmDenied(static function(){Worker::call('arbitrary-command');},'arbitrary worker operation');
    Manifest::assertCleanConfigurations(ZendaMU\Owner\ROOT.'/defaults');zmCheck(true,'clean configuration scan');
    mkdir($temporary.'/dirty');file_put_contents($temporary.'/dirty/payment.json','{"client_secret":"synthetic-secret"}');
    zmDenied(static function()use($temporary){Manifest::assertCleanConfigurations($temporary.'/dirty');},'secret-bearing defaults rejected');
    require __DIR__.'/commercial-setup-access.php';
    require __DIR__.'/commercial-package.php';
    if(in_array('--build',$argv,true)) {
        mkdir($temporary.'/output');
        $report=(new Builder($store,$signer,$encoder,$temporary.'/output'))->generate($new['id'],'http://localhost/');
        zmCheck($report['obfuscated']>100&&$report['original_unchanged']===true,'real full isolated build');
        zmCheck($report['guard_tests']===10,'protected entry, core, Commerce and API gate tests');
        zmCheck($report['payment_runtime_tests']===1,'actual protected payment runtime is included and autoloaded without invoking a checkout');
        zmCheck($report['installer_tests']===17,'all protected installer schema groups including Commerce can be prepared without SQL');
        zmCheck($report['admin_preflight_tests']===1&&$report['runtime_scaffold']['empty_slots']===10,'actual protected AdminCP filesystem preflight passes before ZIP publication');
        zmCheck($report['package_dependencies']['runtime_libraries']===2&&$report['package_dependencies']['admin_assets']===98,'generated ZIP includes and verifies the bundled PHP dependencies and AdminCP assets');
        zmCheck($report['package_dependencies']['runtime_files']===111&&$report['zip_runtime_tests']===1,'all transitive runtime files and the extracted ZIP license are verified without native extensions');
        $runtimeCheck=json_decode(Worker::executePhp('require '.var_export($report['output'].'/website/includes/config/private/check-runtime.php',true).';'),true);
        zmCheck($runtimeCheck['ready']===true&&$runtimeCheck['runtime_loader_required']===false&&$runtimeCheck['build_tools_required']===false,'shipped standalone runtime checker passes without build tools or native license extensions');
        foreach(Manifest::CORE_SCHEMA_FILES as $name)zmCheck(is_file($report['output'].'/website/install/sql/'.$name),'required core SQL definitions are shipped');
        zmCheck(is_file($report['zip'])&&hash_file('sha256',$report['zip'])===$report['zip_sha256'],'verified ZIP');
        $genericContext=Worker::executePhp('putenv("ZENDAMU_LICENSE_HOST="); putenv('.var_export('WEBSITE_LICENSE_HOST='.$report['domain'],true).'); require '.var_export($report['output'].'/website/includes/commercial-license.php',true).'; echo "GENERIC_CONTEXT_OK";');
        zmCheck($genericContext==='GENERIC_CONTEXT_OK','generic CLI license context works without the legacy variable');
        $kayitoCode='putenv('.var_export('WEBSITE_LICENSE_HOST='.$report['domain'],true).'); require '.var_export($report['output'].'/website/includes/backend/autoload.php',true).'; echo json_encode(\\WebEngine\\Backend\\Game\\InventoryFormats::itemMetadata(1,0));';
        $kayitoItem=json_decode(Worker::executePhp($kayitoCode),true);
        zmCheck(is_array($kayitoItem)&&($kayitoItem['name']??null)==='Small Axe','actual protected Kayito decoder reads the shipped native item resource');
        $kayitoHelp=Worker::executePhp('putenv('.var_export('WEBSITE_LICENSE_HOST='.$report['domain'],true).'); $argv=["kayito.php","--help"]; require '.var_export($report['output'].'/website/install/kayito.php',true).';');
        zmCheck(strpos($kayitoHelp,'--plan --source MuOnline97k')!==false&&strpos($kayitoHelp,'without applying it')!==false,'protected customer Kayito planner exposes its metadata-only setup help without SQL');
        $headerCode='putenv('.var_export('WEBSITE_LICENSE_HOST='.$report['domain'],true).'); define("access",true); define("__PATH_TEMPLATE_IMG__","https://example.com/templates/default/img/"); function config($key,$return=false){return null;} require '.var_export($report['output'].'/website/templates/default/inc/header.php',true).';';
        $neutralHeader=Worker::executePhp($headerCode);
        zmCheck(stripos($neutralHeader,'zendamu')===false&&strpos($neutralHeader,'/img/logo.png?v=')!==false,'actual packaged header uses neutral template logo');
        $logoSize=getimagesize($report['output'].'/website/templates/default/img/logo.png');
        zmCheck(is_array($logoSize)&&strpos($neutralHeader,'width="'.$logoSize[0].'" height="'.$logoSize[1].'"')!==false,'packaged logo dimensions reserve the correct layout space');
        zmCheck(!is_dir($report['output'].'/website/license')&&!is_dir($report['output'].'/website/dev'),'private tools excluded');
        foreach(['bootstrap','routes','tebex'] as $directory)zmCheck(!is_dir($report['output'].'/website/'.$directory),'unused or relocated root folder is excluded: '.$directory);
        zmCheck(is_dir($report['output'].'/website/includes/plugins')&&is_file($report['output'].'/website/README.md')&&!is_dir($report['output'].'/website/documentation'),'plugin directory and root README are shipped without a documentation folder');
        $documentationZip=new ZipArchive();zmCheck($documentationZip->open($report['zip'])===true,'documentation audit opens the actual customer ZIP');
        $zipMarkdown=[];
        for($zipIndex=0;$zipIndex<$documentationZip->numFiles;$zipIndex++){
            $zipEntry=$documentationZip->getNameIndex($zipIndex);
            zmCheck(!Manifest::isDocumentation($zipEntry),'customer ZIP has no additional guide or example: '.$zipEntry);
            if(strtolower(pathinfo($zipEntry,PATHINFO_EXTENSION))==='md')$zipMarkdown[]=$zipEntry;
        }
        $documentationZip->close();
        zmCheck($zipMarkdown===['README.md'],'actual ZIP contains only the single root Markdown README');
        zmCheck(!is_file($report['output'].'/website/includes/config/private/php-runtime/php.ini')&&!is_file($report['output'].'/website/includes/config/private/php-runtime/php_bolt.dll'),'installed ini and unlicensed loader redistribution are excluded');
        require __DIR__.'/commercial-web-http.php';
        echo json_encode(['isolated_build'=>['obfuscated'=>$report['obfuscated'],'editable'=>$report['editable'],'zip_bytes'=>$report['zip_bytes'],'guard_tests'=>$report['guard_tests'],'http_denials'=>$report['http_denials']]],JSON_UNESCAPED_SLASHES)."\n";
    }
    if(in_array('--localhost-build',$argv,true)) {
        mkdir($temporary.'/localhost-output');
        $localReport=(new Builder($localStore,$signer,$encoder,$temporary.'/localhost-output'))->generate($localLicense['id'],'http://localhost/');
        zmCheck($localReport['domain']==='localhost'&&$localReport['guard_tests']===10&&$localReport['original_unchanged']===true,'full protected localhost build preserves source and verifies all entry gates');
        zmCheck($localReport['installer_tests']===17,'localhost build prepares all installer schemas including Commerce without SQL');
        zmCheck($localReport['payment_runtime_tests']===1,'localhost build includes and autoloads the actual protected payment runtime');
        (static function(array $report)use($temporary,$encoder):void{require __DIR__.'/commercial-web-http.php';})($localReport);
    }
    if(in_array('--http',$argv,true))require __DIR__.'/commercial-panel-http.php';
    echo 'PASS: '.$checks.' commercial licensing/owner/URL/encoder checks. Synthetic identities and private isolated files only.'."\n";
} finally { unset($localStore,$store,$signer);zmCleanup($temporary); }
