<?php
declare(strict_types=1);
// Included only by the synthetic commercial suite. No installed bootstrap/SQL is run.
if(PHP_SAPI!=='cli'||!isset($temporary))exit(1);
$packageManifest=ZendaMU\Owner\Manifest::load();
$packageAudit=ZendaMU\Owner\PackageRequirements::auditManifest($packageManifest);
zmCheck(in_array('includes/backend/resources/kayito97k-items.json',$packageAudit['required_files'],true),'native Kayito item facts are a required package dependency');
foreach(['includes/backend/resources/kayito97k-items.json','install/kayito.php'] as $kayitoDependency){
    $incomplete=$packageManifest;unset($incomplete['files'][$kayitoDependency]);
    zmDenied(static function()use($incomplete){ZendaMU\Owner\PackageRequirements::auditManifest($incomplete);},'missing Kayito dependency blocks publication: '.$kayitoDependency);
}
$readme= file_get_contents(ZendaMU\Owner\Manifest::source($packageManifest['files']['README.md']));
zmCheck(strpos($readme,'# OmniDragon CMS')!==false&&strpos($readme,'### Installing')!==false,'root README describes this website and its installation');
zmCheck(strpos($readme,'remove the entire `install/` directory')!==false&&strpos($readme,'same `license.lic` file')!==false,'README explains current installer access and mandatory installer removal');
$markdownFiles=[];
foreach ($packageManifest['files'] as $relative=>$entry) {
    zmCheck(!ZendaMU\Owner\Manifest::isDocumentation($relative),'extra documentation is excluded: '.$relative);
    if(strtolower(pathinfo($relative,PATHINFO_EXTENSION))==='md')$markdownFiles[]=$relative;
    zmCheck(stripos($relative,'zendamu')===false,'no installation-specific wordmark path is shipped');
    if($entry['origin']==='defaults' && in_array(strtolower(pathinfo($relative,PATHINFO_EXTENSION)),['json','xml','default'],true)) {
        zmCheck(stripos(file_get_contents(ZendaMU\Owner\Manifest::source($entry)),'zendamu')===false,'neutral package configuration: '.$relative);
    }
}
zmCheck($markdownFiles===['README.md'],'only the root README is shipped as Markdown guidance');
foreach(['LICENSE-WebEngine.txt','includes/backend/vendor/sodium_compat/LICENSE','includes/backend/vendor/random_compat/LICENSE','includes/classes/phpmailer/LICENSE','admincp/assets/libs/flot/LICENSE.txt'] as $notice)zmCheck(isset($packageManifest['files'][$notice]),'third-party legal notice is retained: '.$notice);
$extraDocs=$packageManifest;
$extraDocs['files']['install/README.md']=['origin'=>'website','source'=>'install/README.md','mode'=>'asset','sha256'=>hash_file('sha256',dirname(__DIR__,2).'/install/README.md')];
zmDenied(static function()use($extraDocs){ZendaMU\Owner\PackageRequirements::auditManifest($extraDocs);},'extra documentation in a frozen manifest blocks the build');
$neutralConfig=json_decode(file_get_contents(ZendaMU\Owner\Manifest::source($packageManifest['files']['includes/config/webengine.json'])),true);
zmCheck($neutralConfig['server_name']==='MU Online'&&$neutralConfig['website_public_url']===''&&$neutralConfig['website_logo_url']==='','fresh identity is neutral and canonical URL is not bound to an example domain');
foreach(['socialshares','voteshop'] as $module){
    $neutral=json_decode(file_get_contents(ZendaMU\Owner\Manifest::source($packageManifest['files']['includes/config/'.$module.'.json'])),true);
    zmCheck($neutral['active']===false,'sample rewards remain disabled: '.$module);
}
zmCheck($packageManifest['files']['templates/default/img/logo.png']['origin']==='defaults','commercial header logo comes from neutral assets, not installed artwork');
$paymentDefaults=json_decode(file_get_contents(ZendaMU\Owner\Manifest::source($packageManifest['files']['includes/config/vipshop.json'])),true);
foreach(['site_base_url','paypal_webhook_url','paypal_return_url','paypal_cancel_url','mercadopago_webhook_url','paymentwall_return_url','paymentwall_cancel_url','paymentwall_webhook_url','tebex_return_url','tebex_cancel_url','tebex_webhook_url'] as $field)zmCheck(($paymentDefaults[$field]??null)==='','fresh checkout cannot use example.com for '.$field);
zmCheck($packageAudit['admin_assets']===98,'all declared AdminCP styles are package dependencies');
zmCheck(count($packageAudit['unavailable_legacy_files'])===4,'pre-existing unused legacy dependencies are explicitly reported');
zmCheck(isset($packageManifest['files']['includes/backend/src/Payments/Runtime.php'])&&$packageManifest['files']['includes/backend/src/Payments/Runtime.php']['mode']==='protected','Runtime.php is application source, not an excluded runtime directory');
zmCheck(in_array('install/commerce.php',$packageAudit['required_files'],true),'Commerce Core install CLI is a required package dependency');
zmCheck(in_array('modules/usercp/itemmarket.php',$packageAudit['required_files'],true),'Player Item Market UserCP module is a required package dependency');
zmCheck(in_array('admincp/modules/commerce_core.php',$packageAudit['required_files'],true),'Commerce Core AdminCP module is a required package dependency');
zmCheck(in_array('admincp/css/components/admin-commerce-core.css',$packageAudit['required_files'],true),'Commerce Core setup stylesheet is a required package dependency');
zmCheck(in_array('includes/commerce-core/Domain/Diagnostics/SchemaAutoDetector.php',$packageAudit['required_files'],true),'SchemaAutoDetector is a required package dependency');
foreach(['README.md','templates/default/img/online.png','templates/default/img/offline.png','templates/default/img/flags/default.gif','templates/default/img/flags/ar.gif','includes/config/writable.paths.json','install/sql/ZendaWeb_BANS.sql','includes/config/modules/login.xml','includes/classes/class.account.php','includes/backend/vendor/sodium_compat/src/Compat.php','includes/backend/src/Payments/Runtime.php','includes/backend/src/Payments/PayPal/Gateway.php','install/commerce.php','modules/usercp/itemmarket.php','admincp/modules/commerce_core.php','includes/commerce-core/Domain/Diagnostics/SchemaAutoDetector.php','install/sql/16 - WEBENGINE COMMERCE CORE.sql'] as $omitted) {
    $incomplete=$packageManifest;unset($incomplete['files'][$omitted]);
    zmDenied(static function()use($incomplete){ZendaMU\Owner\PackageRequirements::auditManifest($incomplete);},'manifest omission blocks publication: '.$omitted);
}
$incompleteCommerce=$packageManifest;unset($incompleteCommerce['files']['admincp/css/components/admin-commerce-core.css']);
zmDenied(static function()use($incompleteCommerce){ZendaMU\Owner\PackageRequirements::auditManifest($incompleteCommerce);},'missing Commerce Core setup stylesheet blocks the manifest');
$filesystemFixture=$temporary.'/package-files';mkdir($filesystemFixture,0700,true);
foreach($packageAudit['required_files'] as $relative) {
    if(in_array($relative,$packageAudit['unavailable_legacy_files'],true))continue;
    $output=$filesystemFixture.'/'.$relative;if(!is_dir(dirname($output)))mkdir(dirname($output),0700,true);
    copy(ZendaMU\Owner\Manifest::source($packageManifest['files'][$relative]),$output);
}
$scaffold=ZendaMU\Owner\PackageRequirements::scaffold($filesystemFixture);
zmCheck($scaffold['empty_slots']===10,'eight empty cache slots and two empty logs are created without installed data');
zmCheck(is_dir($filesystemFixture.'/includes/plugins'),'empty customer plugin directory is created');
foreach(ZendaMU\Owner\PackageRequirements::writablePaths($filesystemFixture) as $relative)if(strpos($relative,'cache/')===0&&substr($relative,-6)==='.cache') {
    zmCheck(filesize($filesystemFixture.'/includes/'.$relative)===0&&filemtime($filesystemFixture.'/includes/'.$relative)===946684800,'cache slots contain no copied data and are stale: '.$relative);
}
zmCheck(ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit)['runtime_libraries']===2,'complete filesystem and bundled PHP dependencies pass verification');
$kayitoResource=$filesystemFixture.'/includes/backend/resources/kayito97k-items.json';
rename($kayitoResource,$kayitoResource.'.saved');
zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'missing Kayito item facts block the built package');
rename($kayitoResource.'.saved',$kayitoResource);
$commerceStyle=$filesystemFixture.'/admincp/css/components/admin-commerce-core.css';
rename($commerceStyle,$commerceStyle.'.saved');
zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'missing Commerce Core setup stylesheet blocks the built package');
rename($commerceStyle.'.saved',$commerceStyle);
mkdir($filesystemFixture.'/documentation');
file_put_contents($filesystemFixture.'/documentation/INSTALLATION.md','Synthetic extra guide');
zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'extra copied documentation blocks package publication');
unlink($filesystemFixture.'/documentation/INSTALLATION.md');rmdir($filesystemFixture.'/documentation');
foreach(['templates/default/img/online.png','templates/default/img/flags/ar.gif','includes/cache/news.cache','includes/config/modules/register.xml','includes/backend/vendor/sodium_compat/autoload.php','includes/backend/src/Payments/Runtime.php'] as $relative) {
    rename($filesystemFixture.'/'.$relative,$filesystemFixture.'/'.$relative.'.saved');
    zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'package omission blocks publication: '.$relative);
    rename($filesystemFixture.'/'.$relative.'.saved',$filesystemFixture.'/'.$relative);
}
rmdir($filesystemFixture.'/includes/plugins');
zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'missing plugin directory blocks publication');mkdir($filesystemFixture.'/includes/plugins');
$metadataPath=$filesystemFixture.'/includes/config/writable.paths.json';$metadata=file_get_contents($metadataPath);
foreach([['cache/','cache/'],['cache/../../private.json'],['config/../private.json'],['logs/secret.key'],['config/new.xml']] as $invalidPaths) {
    file_put_contents($metadataPath,json_encode($invalidPaths));
    zmDenied(static function()use($filesystemFixture){ZendaMU\Owner\PackageRequirements::scaffold($filesystemFixture);},'unsafe metadata or absent config cannot create runtime files');
}
file_put_contents($metadataPath,$metadata);
$libraryPath=$filesystemFixture.'/includes/backend/vendor/sodium_compat/src/Compat.php';$library=file_get_contents($libraryPath);file_put_contents($libraryPath,$library.'synthetic-tampering');
zmDenied(static function()use($filesystemFixture,$packageAudit){ZendaMU\Owner\PackageRequirements::verify($filesystemFixture,$packageAudit);},'tampered bundled runtime library blocks publication');file_put_contents($libraryPath,$library);

// The new language-session default is exercised with synthetic phrases and API access only.
$handlerFixture=$temporary.'/handler-language';mkdir($handlerFixture.'/en',0700,true);file_put_contents($handlerFixture.'/en/language.php','<?php $lang=[];');
$handlerCode='define("__PATH_LANGUAGES__",'.var_export($handlerFixture.'/',true).');define("access","api");function check_value($value){return isset($value)&&$value!=="";}$_SESSION=[];$config=["language_default"=>"en","language_switch_active"=>true];set_error_handler(static function(){throw new RuntimeException("Unexpected language notice.");});require '.var_export(dirname(__DIR__,2).'/includes/classes/class.handler.php',true).';(new Handler())->loadPage();echo "NO_LANGUAGE_NOTICE";';
zmCheck(ZendaMU\Owner\Worker::executePhp($handlerCode)==='NO_LANGUAGE_NOTICE','empty language session no longer raises a bootstrap notice');

// Check every transitive runtime file, not just the entry-point autoloader.
$catalog=json_decode(file_get_contents($filesystemFixture.'/includes/backend/vendor/dependencies.json'),true);
foreach (array_keys($catalog['files']) as $relative) {
    zmCheck(is_file($filesystemFixture.'/includes/backend/vendor/'.$relative),'bundled runtime dependency: '.$relative);
}
zmCheck(!is_dir($filesystemFixture.'/includes/config/private/php-runtime'),'no obsolete native-loader setup is shipped');
zmCheck(!is_dir($filesystemFixture.'/license')&&!is_dir($filesystemFixture.'/dev'),'owner build tools remain excluded');
