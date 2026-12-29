<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Actual Handler public entry, synthetic template/catalog, injected country/cookie dependencies. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/classes/class.handler.php';
use WebEngine\Backend\Localization\Catalog;
use WebEngine\Backend\Localization\CountryLookup;
use WebEngine\Backend\Localization\VisitorLanguage;
$owned=sys_get_temp_dir().'/webengine-visitor-entry-'.bin2hex(random_bytes(8));mkdir($owned,0700,true);
define('access','index');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_LANGUAGES__',$owned.'/languages/');define('__PATH_TEMPLATES__',$owned.'/templates/');
function backend(){return new class{public function services(){return $this;}public function get($id){if($id!=='localization.visitor')throw new LogicException('Unexpected service.');++$GLOBALS['resolutions'];return $GLOBALS['visitor'];}};}
function isLoggedIn(){return false;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
$checks=0;$calls=0;$cookies=[];$resolutions=0;
function entryCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function entryRender():string{ob_start();try{(new Handler())->loadPage();}finally{$html=ob_get_clean();}return $html;}
function entryCleanup(string $path,string $owner):void{
    $resolved=realpath($path);$base=realpath($owner);if($resolved===false||$base===false||($resolved!==$base&&strpos($resolved,$base.DIRECTORY_SEPARATOR)!==0))throw new LogicException('Unsafe cleanup.');
    foreach(new DirectoryIterator($path) as $item){if($item->isDot())continue;if($item->isDir()&&!$item->isLink())entryCleanup($item->getPathname(),$owner);else unlink($item->getPathname());}rmdir($path);
}
try{
    foreach(['en'=>'English','es'=>'Español','ja'=>'日本語'] as $locale=>$text){mkdir(__PATH_LANGUAGES__.$locale,0700,true);file_put_contents(__PATH_LANGUAGES__.$locale.'/language.php','<?php $lang=[];');file_put_contents(__PATH_LANGUAGES__.$locale.'/interface.json',json_encode(['legacy'=>['selected'=>$text]],JSON_THROW_ON_ERROR));}
    mkdir(__PATH_TEMPLATES__.'fixture',0700,true);file_put_contents(__PATH_TEMPLATES__.'fixture/index.php','<?php echo $lang["selected"];');
    $lookup=new CountryLookup($owned.'/geo',static function($ip)use(&$calls){++$calls;return ['success'=>true,'country_code'=>'JP'];});
    $visitor=new VisitorLanguage(new Catalog(__PATH_LANGUAGES__),$lookup,['10.0.0.2'],static function($name,$value,$options)use(&$cookies){$cookies[]=[$name,$value,$options];});
    $config=['website_template'=>'fixture','language_default'=>'es','language_switch_active'=>true];$_SESSION=[];$_COOKIE=[];$_SERVER=['REMOTE_ADDR'=>'1.1.1.1'];$lang=[];
    entryCheck(entryRender()==='日本語'&&$_SESSION['language_display']==='ja'&&$calls===1,'First public request detects country before loading phrases; setting defaults on');
    $_SERVER=['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'ES'];entryCheck(entryRender()==='日本語'&&$calls===1,'Automatic choice remains stable within a session');
    entryCheck((new Handler())->switchLanguage('es')===true&&count($cookies)===1,'Existing language switch writes the persistent preference');
    entryCheck(entryRender()==='Español'&&!$_SESSION['language_auto'],'Manual session choice survives a different visitor country');
    $_SESSION=[];$_COOKIE=[VisitorLanguage::COOKIE=>'es'];entryCheck(entryRender()==='Español'&&$calls===1,'A new session restores the manual language without geolocation');
    $_SESSION=[];$_COOKIE=[];$_SERVER=['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'DE'];entryCheck(entryRender()==='English','Unsupported country falls back to English instead of configured Spanish');
    $_SESSION=[];$_SERVER=['REMOTE_ADDR'=>'127.0.0.1','HTTP_CF_IPCOUNTRY'=>'JP'];entryCheck(entryRender()==='English'&&$calls===1,'Failed country detection and untrusted headers safely use English');
    $_SESSION=[];$config['language_auto_detect']=false;entryCheck(entryRender()==='Español'&&$calls===1,'Turning off country detection uses the configured language');
    $config['language_switch_active']=false;$_SESSION=['language_display'=>'ja'];$before=$resolutions;entryCheck(entryRender()==='Español'&&$resolutions===$before,'Turning off the visitor selector retains the established configured-language behavior without country lookup');
    echo 'PASS: '.$checks.' actual visitor language entry/loaded phrase/cookie contracts. Synthetic public entry only.'.PHP_EOL;
}finally{entryCleanup($owned,$owned);}
