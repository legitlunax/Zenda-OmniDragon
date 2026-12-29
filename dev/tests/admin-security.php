<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\AdminElevation;
use WebEngine\Backend\Security\AdminPin;
use WebEngine\Backend\Security\AdminRequest;
use WebEngine\Backend\Security\PluginManifest;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Exception as HttpException;
$checks=0;
function securityCheck(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;}
function securityReject(callable $operation,string $class,string $label,?int $status=null):void{
    try{$operation();}catch(Throwable $error){securityCheck($error instanceof $class&&($status===null||($error instanceof HttpException&&$error->status===$status)),$label);return;}throw new RuntimeException('Expected rejection: '.$label);
}
$admins=['owner'=>100,'admin'=>50,'moderator'=>1,'removed'=>0,'negative'=>-1,'invalid'=>'100oops'];
securityCheck(AdminPolicy::ownerLevel($admins)===100&&AdminPolicy::isOwner($admins,'owner'),'The configured owner keeps full access.');
foreach(['removed','negative','invalid','missing'] as $user)securityCheck(AdminPolicy::level($admins,$user)===0&&!AdminPolicy::allows($admins,$user,'home'),'Malformed and removed entries have no administrative permissions.');
foreach(['admincp_access','connection_settings','website_settings','vipshop','backend','plugins','plugin_install','cronmanager','creditsconfigs','navbar','usercp'] as $module){
    securityCheck(AdminPolicy::allows($admins,'owner',$module),'Owner may manage '.$module.'.');
    securityCheck(!AdminPolicy::allows($admins,'admin',$module)&&!AdminPolicy::allows($admins,'moderator',$module),'Lower roles cannot manage '.$module.' via a direct URL.');
}
foreach(['events','voteshop','socialshares','creditsmanager','editcharacter','banaccount','newrankings_manager'] as $module)securityCheck(AdminPolicy::allows($admins,'admin',$module)&&!AdminPolicy::allows($admins,'moderator',$module),'Administrator and moderator privileges differ for '.$module.'.');
foreach(['searchaccount','searchcharacter','supporttickets','addnews','managenews'] as $module)securityCheck(AdminPolicy::allows($admins,'moderator',$module),'Moderator may use '.$module.'.');
securityCheck(AdminPolicy::allows($admins,'moderator','accountinfo','GET')&&!AdminPolicy::allows($admins,'moderator','accountinfo','POST'),'Account viewing does not grant account editing.');
securityCheck(!AdminPolicy::allows($admins,'admin','future-plugin')&&AdminPolicy::allows($admins,'owner','future-plugin'),'New extension pages default to owner-only.');
securityCheck(!AdminPolicy::allows($admins,'owner','../index'),'Owner permissions do not bypass path validation.');
securityCheck(AdminPolicy::allows($admins,'admin','modules_manager')&&!AdminPolicy::allows($admins,'moderator','modules_manager'),'The module directory is available to administrators, while moderators remain restricted.');
foreach(['giftcodes','lottery','website_settings','vipshop','emaildelivery','newssettings'] as $module)securityCheck(AdminPolicy::allows($admins,'admin',$module)===in_array($module,['giftcodes','lottery'],true),'Module directory access does not change the selected module permission: '.$module);
securityCheck(AdminPolicy::isOwner(['legacy'=>7,'staff'=>1],'legacy'),'Installations without a level-100 account preserve their existing highest administrator.');
securityCheck(AdminRequest::module([])==='home'&&AdminRequest::module(['module'=>'vipshop'])==='vipshop','Routing chooses only the explicit query module.');
foreach([['module'=>['vipshop']],['module'=>'../index'],['module'=>'vipshop&delete=1']] as $query)securityReject(static function()use($query){AdminRequest::module($query);},HttpException::class,'Malformed administration routes fail safely.',400);
$token=str_repeat('a',64);$session=['valid'=>true,'username'=>'owner','csrf_token'=>$token,'admincp_verified_at'=>10000,'admincp_verified_user'=>'owner'];
securityCheck(AdminElevation::valid($session,10000+AdminElevation::LIFETIME-1)&&!AdminElevation::valid($session,10000+AdminElevation::LIFETIME),'Administrative elevation expires exactly when its lifetime ends.');
securityCheck(!AdminElevation::valid($session,9999),'Future elevation timestamps are rejected.');
$switched=$session;$switched['username']='other';securityCheck(!AdminElevation::valid($switched,10001),'Elevation cannot be transferred to another account.');
$_SESSION=$session;AdminElevation::clear();securityCheck(!AdminElevation::valid($_SESSION,10001)&&$_SESSION['valid']&&$_SESSION['username']==='owner','Locking administration preserves the player login.');
AdminElevation::grant(11000);securityCheck(AdminElevation::valid($_SESSION,11001)&&$_SESSION['csrf_token']!==$token&&strlen($_SESSION['csrf_token'])===64,'Password confirmation grants elevation and rotates the CSRF token.');
AdminRequest::guard(['REQUEST_METHOD'=>'GET'],[],[],'https://game.invalid/');securityCheck(true,'Read-only requests do not need a form token.');
AdminRequest::guard(['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://GAME.invalid:443','HTTP_SEC_FETCH_SITE'=>'same-origin'],['csrf_token'=>$token],$session,'https://game.invalid/');securityCheck(true,'Same-origin protected submissions are accepted.');
foreach([
    [['REQUEST_METHOD'=>'POST'],[],419],
    [['REQUEST_METHOD'=>'POST'],['csrf_token'=>[$token]],419],
    [['REQUEST_METHOD'=>'POST'],['csrf_token'=>'bad'],419],
    [['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://evil.invalid'],['csrf_token'=>$token],403],
    [['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'null'],['csrf_token'=>$token],403],
    [['REQUEST_METHOD'=>'POST','HTTP_SEC_FETCH_SITE'=>'cross-site'],['csrf_token'=>$token],403],
    [['REQUEST_METHOD'=>'POST','CONTENT_LENGTH'=>2097153],['csrf_token'=>$token],413],
    [['REQUEST_METHOD'=>'DELETE'],['csrf_token'=>$token],405]
] as $case)securityReject(static function()use($case,$session){AdminRequest::guard($case[0],$case[1],$session,'https://game.invalid/');},HttpException::class,'Malformed/cross-origin/oversized submissions cannot reach handlers.',$case[2]);
$headers=AdminRequest::headers('fixtureNonce');
securityCheck(strpos($headers['Cache-Control'],'no-store')!==false&&$headers['X-Frame-Options']==='DENY','Administrative responses cannot be cached or framed.');
securityCheck(strpos($headers['Content-Security-Policy'],"script-src 'self' 'nonce-fixtureNonce'")!==false&&strpos($headers['Content-Security-Policy'],"form-action 'self'")!==false&&strpos($headers['Content-Security-Policy'],"base-uri 'none'")!==false,'Scripts need a server nonce and form/base destinations are restricted.');
$manifest='<plugin><name>Fixture</name><author>Developer</author><version>1.0.0</version><folder>Fixture</folder><compatibility><webengine>1.2.5</webengine></compatibility><files><file>plugin.php</file><file>classes/class.fixture.php</file></files></plugin>';
securityCheck(PluginManifest::parse($manifest)['folder']==='Fixture','A deployed plugin can keep its existing manifest format.');
foreach(['','bad XML',str_repeat('x',262145),str_replace('Fixture</folder>','../Fixture</folder>',$manifest),str_replace('plugin.php','../index.php',$manifest),str_replace('plugin.php','https://evil.invalid/code.php',$manifest),'<!DOCTYPE plugin [<!ENTITY secret SYSTEM "file:///secret">]>'.$manifest] as $xml)securityReject(static function()use($xml){PluginManifest::parse($xml);},DomainException::class,'Untrusted XML and executable path escapes are rejected.');
$fixture=__DIR__.'/runtime-admin-security-'.bin2hex(random_bytes(6));mkdir($fixture);mkdir($fixture.'/Fixture');
try{
    file_put_contents($fixture.'/Fixture/plugin.php','<?php // fixture only');
    securityCheck(PluginManifest::file($fixture,'Fixture','plugin.php')===str_replace('\\','/',realpath($fixture.'/Fixture/plugin.php')),'Only an existing deployed file resolves.');
    securityCheck(PluginManifest::file($fixture,'Fixture','missing.php')===null,'Missing deployed files are not imported.');
    securityReject(static function()use($fixture){PluginManifest::file($fixture,'../Fixture','plugin.php');},DomainException::class,'Cached plugin folder traversal is rejected too.');
    $repo=new Repository($fixture);$repo->save('webengine',['admins'=>$admins]);$identity=new SessionIdentity($repo);
    $_SESSION=['valid'=>true,'userid'=>1,'username'=>'admin','timeout'=>time(),'csrf_token'=>$token,'admincp_verified_at'=>time(),'admincp_verified_user'=>'admin'];
    securityReject(static function()use($identity){$identity->guard(new Request('GET','/admin/modules'),'admin');},HttpException::class,'Configuration APIs enforce owner permissions.',403);
    $_SESSION['username']='owner';$_SESSION['admincp_verified_user']='owner';$_SESSION['admincp_verified_at']=time()-(AdminElevation::LIFETIME+1);
    securityReject(static function()use($identity){$identity->guard(new Request('GET','/admin/modules'),'admin');},HttpException::class,'Expired elevation also denies administration APIs.',403);
    securityCheck($identity->user()['username']==='owner','Expired administration leaves the player API signed in.');
    $_SESSION['admincp_verified_at']=time();$identity->guard(new Request('POST','/admin/modules',[],['x-csrf-token'=>$token]),'admin');securityCheck(true,'Owner API writes accept fresh elevation and a valid token.');
}finally{
    foreach(glob($fixture.'/*') as $path){if(is_dir($path)){foreach(glob($path.'/*') as $file)unlink($file);rmdir($path);}else unlink($path);}rmdir($fixture);
}
securityCheck(AdminPolicy::allows($admins,'moderator','admin_pin')&&AdminPolicy::allows($admins,'admin','admin_pin')&&!AdminPolicy::allows($admins,'removed','admin_pin'),'Any active administrator role may manage its own security PIN.');
$pinCfg=AdminPin::setForUser([],'owner','Abc!9#xZ','Abc!9#xZ');
securityCheck(AdminPin::isEnabled($pinCfg,'owner')&&AdminPin::verify('Abc!9#xZ',AdminPin::configuredHash($pinCfg,'owner'))&&!AdminPin::verify('wrong',AdminPin::configuredHash($pinCfg,'owner')),'Security PIN accepts letters, numbers and symbols and verifies against its hash.');
securityReject(static function()use($pinCfg){AdminPin::setForUser($pinCfg,'owner','New#1234','Mismatch#1234','Abc!9#xZ');},DomainException::class,'Mismatched PIN confirmation is rejected.');
securityReject(static function(){AdminPin::setForUser([],'owner','123','123');},DomainException::class,'Too-short security PINs are rejected.');
securityReject(static function()use($pinCfg){AdminPin::setForUser($pinCfg,'owner','New#1234','New#1234','wrong-pin');},DomainException::class,'Changing a PIN requires the current PIN.');
$pinCfg=AdminPin::setForUser($pinCfg,'owner','New#1234','New#1234','Abc!9#xZ');
securityCheck(AdminPin::verify('New#1234',AdminPin::configuredHash($pinCfg,'owner')),'Changing a PIN updates the stored hash.');
securityReject(static function()use($pinCfg){AdminPin::removeForUser($pinCfg,'owner','wrong-pin');},DomainException::class,'Removing your own PIN requires the current PIN.');
$pinCfg=AdminPin::removeForUser($pinCfg,'owner','New#1234');
securityCheck(!AdminPin::isEnabled($pinCfg,'owner')&&!isset($pinCfg['admin_pins']),'Removing the last PIN cleans up the configuration.');
$staffPinCfg=AdminPin::setForUser([],'moderator','Mod@2026!','Mod@2026!');
$staffPinCfg=AdminPin::removeForUser($staffPinCfg,'moderator',null,true);
securityCheck(!AdminPin::isEnabled($staffPinCfg,'moderator'),'Owner staff recovery can remove another administrator PIN.');
echo "PASS: $checks central administration security checks. Fixtures only; no installed configuration or database writes.\n";
