<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Http\Url;
use WebEngine\Backend\PublicSite\Seo;

/**
 * The published origin of this installation.
 *
 * A site that lives in a subfolder must publish its own base path, and no
 * configuration may point the public metadata at somebody else's host. This
 * fixture owns that contract: the origin resolver, the two entry points that
 * publish it, the shipped configuration and the production tree.
 */

$root=str_replace('\\','/',dirname(__DIR__,2));
$checks=0;
function originCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}

/** A request as the web server hands it to the entry points. */
function originServer(string $host,string $scriptName,string $scriptFile):array{
    return ['HTTP_HOST'=>$host,'SCRIPT_NAME'=>$scriptName,'SCRIPT_FILENAME'=>$scriptFile];
}

// ---------------------------------------------------------------------------
// 1. The origin policy: the configured public URL wins, otherwise the origin
//    is detected from the request. The maintenance page is never an origin.
// ---------------------------------------------------------------------------
$rootServer=originServer('mu.example.com','/index.php',$GLOBALS['root'].'/index.php');
originCheck(Seo::origin(['website_public_url'=>'https://mu.example/game/'],$rootServer,$GLOBALS['root'])==='https://mu.example/game/','The configured public URL wins over the detected origin');
originCheck(Seo::origin([],$rootServer,$GLOBALS['root'])==='http://mu.example.com/','An absent public URL falls back to the detected origin');
originCheck(Seo::origin(['maintenance_page'=>'https://webenginecms.org/'],$rootServer,$GLOBALS['root'])==='http://mu.example.com/','The maintenance page is never published as the origin');
originCheck(Seo::origin(['website_public_url'=>'','maintenance_page'=>'https://webenginecms.org/'],$rootServer,$GLOBALS['root'])==='http://mu.example.com/','An empty public URL leaves the maintenance page out of the origin');
originCheck(Seo::base([],'https://fallback.example/')==='https://fallback.example/','Seo::base keeps its explicit fallback contract');
try{Seo::origin(['website_public_url'=>'https://bad.example/?x=1'],$rootServer,$GLOBALS['root']);throw new RuntimeException('A malformed public URL was accepted as an origin');}
catch(InvalidArgumentException $expected){++$checks;}

$httpsServer=$rootServer;$httpsServer['HTTPS']='on';
originCheck(Seo::origin([],$httpsServer,$GLOBALS['root'])==='https://mu.example.com/','A TLS request publishes an https origin');

// ---------------------------------------------------------------------------
// 2. An installation inside a subfolder keeps its own base path.
// ---------------------------------------------------------------------------
$deepRoot='C:/xampp/htdocs/root/folder1/folder2/website';
$deepServer=originServer('mu.example.com','/root/folder1/folder2/website/index.php',$deepRoot.'/index.php');
$deepBase=Seo::origin([],$deepServer,$deepRoot);
originCheck($deepBase==='http://mu.example.com/root/folder1/folder2/website/','A subfolder installation keeps its own base path');
$deepPath=rtrim((string)parse_url($deepBase,PHP_URL_PATH),'/');
originCheck($deepPath==='/root/folder1/folder2/website','The published base path carries the installation subfolder');
originCheck('Disallow: '.$deepPath.'/admincp/'==='Disallow: /root/folder1/folder2/website/admincp/','Private routes stay below the installation subfolder');
$deepApi=Url::fromServer($deepServer,$deepRoot);
originCheck($deepApi->api('v1/webshop')==='http://mu.example.com/root/folder1/folder2/website/api/v1/webshop','API routes stay below the installation subfolder');
originCheck($deepApi->admin()==='http://mu.example.com/root/folder1/folder2/website/admincp/','Administration routes stay below the installation subfolder');

// ---------------------------------------------------------------------------
// 3. The entry points publish the resolved origin.
// ---------------------------------------------------------------------------
foreach(['robots.php','sitemap.php'] as $entry){
    $source=(string)file_get_contents($GLOBALS['root'].'/'.$entry);
    originCheck(strpos($source,'Seo::origin($config,$_SERVER,__DIR__)')!==false,$entry.' resolves the origin from the request and the installation root');
    originCheck(stripos($source,'maintenance_page')===false,$entry.' never treats the maintenance page as an origin');
    originCheck(strpos($source,"includes/backend/autoload.php")!==false,$entry.' loads the backend autoloader');
}

$installed=(array)json_decode((string)file_get_contents($GLOBALS['root'].'/includes/config/webengine.json'),true,64,JSON_THROW_ON_ERROR);
$expectedOrigin=Seo::origin($installed,$rootServer,$GLOBALS['root']);
$serverBackup=$_SERVER;
$_SERVER=originServer('mu.example.com','/robots.php',$GLOBALS['root'].'/robots.php');
ob_start();include $GLOBALS['root'].'/robots.php';$robotsOutput=(string)ob_get_clean();
$_SERVER=$serverBackup;
originCheck(strpos($robotsOutput,'Sitemap: '.$expectedOrigin.'sitemap.xml')!==false,'robots.txt publishes the resolved sitemap origin');
foreach(['admincp','api','includes','dev','install','tebex'] as $private){
    originCheck(strpos($robotsOutput,'Disallow: /'.$private.'/')!==false,'robots.txt keeps the private route rule for '.$private);
}
$installedMaintenance=(string)($installed['maintenance_page']??'');
if($installedMaintenance!==''&&rtrim($installedMaintenance,'/')!==rtrim($expectedOrigin,'/')){
    originCheck(strpos($robotsOutput,$installedMaintenance)===false,'robots.txt never advertises the maintenance page as the origin');
}

// ---------------------------------------------------------------------------
// 4. The shipped and installed configuration name no foreign host.
// ---------------------------------------------------------------------------
$forbiddenHosts=['zendamu.com','titans-mu.com','webenginecms.org','muengine.net','lautaroangelico.com'];
$configurationFiles=['includes/config/webengine.json','includes/config/webengine.json.default','includes/config/discordlink.json','includes/config/socialshares.json'];
foreach($configurationFiles as $file){
    $text=(string)file_get_contents($GLOBALS['root'].'/'.$file);
    preg_match_all('~https?://([a-z0-9.-]+)~i',$text,$matches);
    foreach($matches[1] as $host){
        $host=strtolower($host);
        foreach($forbiddenHosts as $forbidden){
            originCheck($host!==$forbidden&&substr($host,-(strlen($forbidden)+1))!=='.'.$forbidden,$file.' names no foreign host ('.$host.')');
        }
        originCheck($host!=='localhost'&&$host!=='127.0.0.1'&&!preg_match('/^(?:192\.168\.|10\.|172\.(?:1[6-9]|2\d|3[01])\.)/',$host),$file.' names no local host ('.$host.')');
    }
}
$shipped=(array)json_decode((string)file_get_contents($GLOBALS['root'].'/includes/config/webengine.json.default'),true,64,JSON_THROW_ON_ERROR);
originCheck(array_key_exists('website_public_url',$shipped),'The shipped configuration publishes the public website URL');
originCheck((string)($shipped['ip_game_server']??'')==='127.0.0.1','The shipped configuration keeps the game server on the loopback address');
originCheck((string)($shipped['maintenance_page']??'')!=='','The shipped configuration keeps a valid maintenance destination');
$discord=(array)json_decode((string)file_get_contents($GLOBALS['root'].'/includes/config/discordlink.json'),true,64,JSON_THROW_ON_ERROR);
originCheck((string)($discord['redirect_uri']??'')===''||filter_var((string)$discord['redirect_uri'],FILTER_VALIDATE_URL)!==false,'The Discord callback is either empty or an absolute URL');
$shares=(array)json_decode((string)file_get_contents($GLOBALS['root'].'/includes/config/socialshares.json'),true,64,JSON_THROW_ON_ERROR);
originCheck(empty($shares['active']),'Social sharing rewards stay disabled until an operator enables them');
foreach((array)($shares['campaigns']??[]) as $campaign){
    originCheck(strpos((string)($campaign['url']??''),'https://')===0,'Every social campaign links to an HTTPS destination');
    originCheck((string)($campaign['active']??'0')==='0'||$campaign['active']===false,'Every social campaign stays inactive until an operator enables it');
}

// ---------------------------------------------------------------------------
// 5. The market mail templates carry no foreign artwork or community link.
// ---------------------------------------------------------------------------
foreach(['COMPRA_MARKET','PERSONAJE_ENMARKET','PERSONAJE_OUTMARKET','VENTA_MARKET'] as $template){
    $text=(string)file_get_contents($GLOBALS['root'].'/includes/emails/'.$template.'.txt');
    // The XHTML namespace is markup, not a destination.
    $destinations=preg_replace('~xmlns="http://www\.w3\.org/1999/xhtml"~','',$text);
    originCheck(!preg_match('~https?://~i',$destinations),$template.' references no remote asset or community link');
    originCheck(strpos($text,'{SERVER_NAME}')!==false,$template.' names the server instead of a foreign brand');
}

// ---------------------------------------------------------------------------
// 6. The API answers under the same public base URL as the web shell.
// ---------------------------------------------------------------------------
$apiBootstrap=(string)file_get_contents($GLOBALS['root'].'/api/bootstrap.php');
originCheck(strpos($apiBootstrap,'define(\'__BASE_URL__\'')!==false,'The API bootstrap publishes the installation base URL');
originCheck(strpos($apiBootstrap,'Url::fromServer(')!==false,'The API bootstrap derives the base URL from the request and the installation root');
originCheck(strpos($apiBootstrap,'if(!defined(\'__BASE_URL__\'))')!==false,'The API bootstrap never redefines an existing base URL');

// ---------------------------------------------------------------------------
// 7. The production tree names no foreign host and assumes no host root.
// ---------------------------------------------------------------------------
$skipDirectories=['dev/','tests/','docs/','node_modules/','license/','.git/','OmniDragon_UI_Kit/','mu-battlepass-sacrifice-ui-kit/','includes/config/setup-backups/','includes/backend/vendor/','includes/classes/phpmailer/'];
$skipFiles=['playwright.config.js'];
/** Upstream attribution and version checks stay, as upstream attribution must. */
$allowedUpstream=[
    'includes/classes/class.handler.php'=>['https://webenginecms.org/','http://version.webenginecms.org/1.0/blacklist.php'],
    'includes/classes/class.plugins.php'=>['http://version.webenginecms.org/1.0/plugin.php'],
    'admincp/inc/functions.php'=>['http://version.webenginecms.org/1.0/index.php'],
];
/** Reviewed, unreachable fallbacks. The rendered attribute always wins. */
$allowedRootLiterals=[
    'admincp/modules/commerce_core/webshop.php'=>["'/api/v1/webshop'"],
    'templates/default/inc/webshop.php'=>["'/api/v1/webshop'"],
];
$productionFiles=[];
$textExtensions=['php','js','css','html','htm','xml','txt','json','svg','md','po','twig'];
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($GLOBALS['root'],FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
    if(!$file->isFile())continue;
    $relative=str_replace('\\','/',substr($file->getPathname(),strlen($GLOBALS['root'])+1));
    $skip=false;
    foreach($skipDirectories as $directory)if(strpos($relative,$directory)===0){$skip=true;break;}
    if($skip)continue;
    if(in_array($relative,$skipFiles,true))continue;
    if(strtolower(pathinfo($relative,PATHINFO_EXTENSION))==='md')continue;
    if(!in_array(strtolower(pathinfo($relative,PATHINFO_EXTENSION)),$textExtensions,true))continue;
    $productionFiles[]=$relative;
}
originCheck(count($productionFiles)>1000,'The production sweep covers the installed tree');

foreach($productionFiles as $relative){
    $text=(string)@file_get_contents($GLOBALS['root'].'/'.$relative);
    if($text==='')continue;
    // Attribution and licence blocks are documentation, not deployment decisions.
    $scannable=preg_replace('~/\*.*?\*/~s','',$text);
    preg_match_all('~https?://[a-z0-9.-]+(?::\d+)?(?:/[^\s"\'<>()\[\]]*)?~i',$scannable,$matches);
    foreach($matches[0] as $url){
        $host=strtolower((string)preg_replace('~^https?://~i','',$url));
        $host=preg_replace('~[/?#].*$~','',$host);
        $allowed=in_array($url,$allowedUpstream[$relative]??[],true);
        foreach($forbiddenHosts as $forbidden){
            if($host!==$forbidden&&substr($host,-(strlen($forbidden)+1))!=='.'.$forbidden)continue;
            originCheck($allowed,$relative.' publishes no foreign host ('.$url.')');
        }
        if($allowed)continue;
        originCheck($host!=='localhost'&&$host!=='127.0.0.1'&&$host!=='0.0.0.0'&&!preg_match('/^(?:192\.168\.|10\.|172\.(?:1[6-9]|2\d|3[01])\.)/',$host),$relative.' publishes no local host ('.$url.')');
    }
}

// ---------------------------------------------------------------------------
// 8. No production URL assumes the host root.
// ---------------------------------------------------------------------------
/**
 * Third-party front-end bundles carry their own asset paths; they are not this
 * project's decisions. The native control center is a separate, opt-in
 * document root with its own /api/v1, so it owns its host root as well.
 */
$vendorFrontEnd=[
    'admincp/assets/','admincp/js/plugins/','admincp/js/pages/',
    'admincp/css/bootstrap.css','admincp/css/bootstrap.min.css','admincp/css/sb-admin-2.css',
    'admincp/css/style.css','admincp/css/style.min.css',
    'admincp/css/icons/','admincp/css/plugins/','admincp/css/vendor/',
    'admincp/js/bootstrap.js','admincp/js/bootstrap.min.js','admincp/js/ckeditor.js','admincp/js/jquery-1.11.0.js',
    'admincp/js/jquery-ui.min.js','admincp/js/jquery.ui.touch-punch-improved.js','admincp/js/sb-admin-2.js',
    'admincp/js/waves.js',
    'templates/default/css/vendor/','templates/default/img/',
    'native/',
];
foreach($productionFiles as $relative){
    $extension=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
    if(!in_array($extension,['php','js','css','html','htm','txt'],true))continue;
    $vendor=false;
    foreach($vendorFrontEnd as $vendorPath)if(strpos($relative,$vendorPath)===0){$vendor=true;break;}
    if($vendor)continue;
    $text=(string)@file_get_contents($GLOBALS['root'].'/'.$relative);
    if($text==='')continue;
    $scannable=preg_replace('~/\*.*?\*/~s','',$text);
    $allowed=$allowedRootLiterals[$relative]??[];
    if(preg_match_all('~(?:href|src|action)\s*=\s*["\'](/(?!/)[^"\']*)~i',$scannable,$matches)){
        foreach($matches[0] as $literal){
            $permitted=false;
            foreach($allowed as $candidate)if(strpos($literal,$candidate)!==false)$permitted=true;
            originCheck($permitted,$relative.' assumes no host root ('.$literal.')');
        }
    }
    if(preg_match_all('~(?:fetch|url)\(\s*["\'](/(?!/)[^"\']*)~i',$scannable,$matches)){
        foreach($matches[0] as $literal){
            $permitted=false;
            foreach($allowed as $candidate)if(strpos($literal,$candidate)!==false)$permitted=true;
            originCheck($permitted,$relative.' assumes no host root ('.$literal.')');
        }
    }
}

echo 'PASS: '.$checks." public origin checks. Configuration and source only; no HTTP, SQL or provider access.".PHP_EOL;
