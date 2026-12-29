<?php
declare(strict_types=1);
/** No installed configuration, HTTP, game databases or providers are loaded. */
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/install/lib/SetupConfig.php';
require_once $root.'/install/lib/SetupReadiness.php';
require_once $root.'/includes/classes/class.sitebranding.php';
use WebEngine\Backend\PublicSite\BrandAssets;
use WebEngine\Backend\PublicSite\Branding;
use WebEngine\Backend\Config\Repository;
$checks=0;
function wlCheck(bool $ok,string $label):void { if(!$ok)throw new RuntimeException($label);++$GLOBALS['checks']; }
function wlReject(callable $work,string $label):void { try{$work();}catch(Throwable $e){wlCheck(true,$label);return;}throw new RuntimeException($label); }
function wlRemove(string $path):void { if(is_dir($path)){foreach(scandir($path) as $name)if($name!=='.'&&$name!=='..')wlRemove($path.'/'.$name);rmdir($path);}elseif(file_exists($path))unlink($path); }
function config($key,$return=true){return $GLOBALS['publicSettings'][$key]??null;}
$temporary=sys_get_temp_dir().'/cms-brand-'.bin2hex(random_bytes(8));
mkdir($temporary.'/includes/config/private',0700,true);mkdir($temporary.'/assets',0700,true);
copy($root.'/assets/brand/.htaccess',$temporary.'/assets/.htaccess');
file_put_contents($temporary.'/includes/config/webengine.json',json_encode(['server_name'=>'Fixture','SQL_DB_PASS'=>'','custom'=>['keep'=>true]]));
file_put_contents($temporary.'/includes/config/private/environment.json',json_encode(['SQL_DB_PASS'=>'private-fixture']));
try {
    $repo=new Repository($temporary.'/includes/config');$assets=new BrandAssets($temporary.'/assets');$branding=new Branding($repo,$assets);
    foreach(['#aAbBcC'=>'#aabbcc',''=>'','#000000'=>'#000000'] as $input=>$expected)wlCheck(Branding::color($input)===$expected,'valid color');
    foreach(['red','#fff','#123456;','</style>',[],null] as $value)wlReject(static function()use($value){Branding::color($value);},'reject unsafe color');
    wlCheck(Branding::contrast('#ffffff')==='#000000'&&Branding::contrast('#000000')==='#ffffff','contrast selects readable text');
    $revision=$repo->revision();$before=file_get_contents($temporary.'/includes/config/webengine.json');
    $preview=$branding->prepare(['brand_accent'=>'#ffffff'],[]);
    wlCheck(file_get_contents($temporary.'/includes/config/webengine.json')===$before,'preview does not write');
    $branding->save($preview,$revision);
    wlCheck($repo->legacy()['brand_accent']==='#ffffff'&&$repo->legacy()['custom']===['keep'=>true],'atomic patch preserves buyer data');
    wlReject(static function()use($branding,$preview,$revision){$branding->save($preview,$revision);},'stale publish rejected');
    wlReject(static function()use($repo,$revision){$repo->patchLegacy(['server_name'=>'bad','SQL_DB_PASS'=>'bad'],$revision);},'stale normal settings rejected');
    wlCheck(json_decode(file_get_contents($temporary.'/includes/config/private/environment.json'),true)['SQL_DB_PASS']==='private-fixture','stale save cannot change secrets');
    foreach(['../a.png','logo.php',str_repeat('a',64).'.svg',str_repeat('a',64).'.png.php'] as $name)wlCheck(!BrandAssets::filename($name),'unsafe asset name');
    foreach([UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_PARTIAL,UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_EXTENSION] as $error)wlReject(static function()use($assets,$error){$assets->upload('logo',['error'=>$error,'size'=>1,'tmp_name'=>'not-an-upload']);},'PHP upload failure rejected');
    wlReject(static function()use($assets){$assets->upload('logo',['error'=>UPLOAD_ERR_OK,'size'=>1,'tmp_name'=>__FILE__,'type'=>'image/png','name'=>'safe.png']);},'local file cannot impersonate uploaded image');
    foreach(['<?php echo 1;', '<svg xmlns="http://www.w3.org/2000/svg"/>', str_repeat('x',BrandAssets::MAX_BYTES+1), 'GIF89a'] as $bytes)wlReject(static function()use($assets,$bytes){$assets->normalize('logo',$bytes);},'unsupported malformed or excessive image');
    wlReject(static function()use($assets){$assets->normalize('../logo','x');},'invalid purpose rejected');
    if(!extension_loaded('gd'))throw new RuntimeException('GD required to exercise raster tests.');
    $image=imagecreatetruecolor(32,32);ob_start();imagepng($image);$png=(string)ob_get_clean();imagedestroy($image);
    $normalized=$assets->normalize('favicon',$png.'<?php malicious_payload(); ?>');
    wlCheck(strpos($normalized['bytes'],'malicious_payload')===false,'trailing payload removed by re-encode');
    $published=$assets->publish($normalized);
    wlCheck(is_file($temporary.'/assets/'.$published['filename'])&&$published['width']===32,'valid immutable publication');
    wlCheck($assets->publish($normalized)===$published,'same content publication idempotent');
    $jpeg=imagecreatetruecolor(48,32);ob_start();imagejpeg($jpeg);$jpg=(string)ob_get_clean();imagedestroy($jpeg);
    wlCheck(substr($assets->normalize('logo',$jpg)['bytes'],0,8)==="\x89PNG\r\n\x1a\n",'JPEG rewritten as PNG');
    wlReject(static function()use($assets,$jpg){$assets->normalize('favicon',$jpg);},'favicon format allowlist');
    $wide=imagecreatetruecolor(600,2);ob_start();imagepng($wide);$widePng=(string)ob_get_clean();imagedestroy($wide);
    wlReject(static function()use($assets,$widePng){$assets->normalize('favicon',$widePng);},'favicon dimensions rejected');
    $big=imagecreatetruecolor(2049,2);ob_start();imagepng($big);$bigPng=(string)ob_get_clean();imagedestroy($big);
    wlReject(static function()use($assets,$bigPng){$assets->normalize('logo',$bigPng);},'logo dimensions rejected before decode');
    $different=$assets->normalize('logo',$jpg);
    wlCheck($different['filename']!==$normalized['filename'],'content change invalidates cache URL');
    $revision=$repo->revision();$prepared=$branding->prepare(['brand_accent'=>'#123456'],[]);$prepared['images']['logo']=$normalized;$branding->save($prepared,$revision);
    wlCheck($repo->legacy()['brand_assets']['logo']['filename']===$published['filename'],'published config references normalized asset');
    $retained=file_get_contents($temporary.'/includes/config/webengine.json');
    $badService=new Branding($repo,new BrandAssets($temporary.'/missing'));
    wlReject(static function()use($badService,$prepared,$repo){$badService->save($prepared,$repo->revision());},'replacement failure rejected');
    wlCheck(file_get_contents($temporary.'/includes/config/webengine.json')===$retained,'replacement failure retains published reference');
    $branding->save(['patch'=>['brand_assets'=>[],'brand_accent'=>''],'images'=>[]],$repo->revision());
    wlCheck(is_file($temporary.'/assets/'.$published['filename']),'reset does not delete potentially shared assets');
    $publicSettings=['brand_accent'=>'</style><script>x</script>','brand_assets'=>['logo'=>['filename'=>'../../secret']]];
    wlCheck(SiteBranding::asset('logo')===''&&SiteBranding::style()==='','unsafe public settings fail closed');
    $publicSettings=['server_name'=>'<script>bad</script>'];wlCheck(strpos(SiteBranding::html(),'<script>')===false,'identity escapes HTML');
    $setup=new SetupConfig($temporary);$setup->save(['webengine'=>['server_name'=>'New']],$setup->revisions());
    wlCheck($setup->readSecrets()['SQL_DB_PASS']==='private-fixture','setup preserves private password behind blank shared placeholder');
    $backups=glob($temporary.'/includes/config/setup-backups/*/environment.json');wlCheck(count($backups)===1&&json_decode(file_get_contents($backups[0]),true)['SQL_DB_PASS']==='private-fixture','private backup includes prior credentials');
    // A directory destination forces the second JSON rename to fail after the secret write.
    mkdir($temporary.'/includes/config/vipshop.json');
    $before=file_get_contents($temporary.'/includes/config/webengine.json');
    wlReject(static function()use($setup){$setup->save(['webengine'=>['SQL_DB_PASS'=>'replacement'],'vipshop'=>['x'=>true]],$setup->revisions());},'forced write failure');
    wlCheck($setup->readSecrets()['SQL_DB_PASS']==='private-fixture'&&file_get_contents($temporary.'/includes/config/webengine.json')===$before,'failed setup restores private secrets and shared config');
    $warnings=SetupReadiness::warnings([],['upload_max_filesize'=>'512K','post_max_size'=>'1M'],false,false);
    wlCheck(count($warnings)>=7,'readiness separates actionable deployment warnings');
    $source=file_get_contents($root.'/admincp/modules/website_branding.php');
    wlCheck(strpos($source,"admincp_allowed('website_settings'")!==false&&strpos($source,'csrf_validate()')!==false,'workspace policy and CSRF gates present (source check)');
    wlCheck(strpos(file_get_contents($root.'/install/install.php'),"\$mode === 'install' && !empty(\$current['webengine_cms_installed'])")!==false,'installed setup fresh-mode denial present (source check)');
} finally {wlRemove($temporary);}
echo "PASS: $checks isolated white-label checks; no installed settings or game SQL touched.\n";