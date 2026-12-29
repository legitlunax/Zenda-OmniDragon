<?php
declare(strict_types=1);
// Included with synthetic signed documents and an owned private workspace only.
if(PHP_SAPI!=='cli'||!isset($temporary,$new,$license))exit(1);
require_once dirname(__DIR__,2).'/install/lib/SetupAccess.php';
$setupFixture=$temporary.'/setup-proof';mkdir($setupFixture.'/includes/config',0700,true);
$setupDocument=$new['document'];$setupHash=hash('sha256',$setupDocument);
$licensedAccess=new SetupAccess($setupFixture,$setupHash);
zmCheck($licensedAccess->usesLicense()&&$licensedAccess->state()===null&&!$licensedAccess->authorized(null),'licensed setup requires possession of the license file, not a public GET');
foreach(['invalid',true,[]] as $invalid)zmDenied(static function()use($setupFixture,$invalid){new SetupAccess($setupFixture,$invalid);},'malformed verified-license context rejected');
zmDenied(static function()use($licensedAccess){$licensedAccess->enable();},'licensed setup does not issue a second temporary key');
zmDenied(static function()use($licensedAccess){$licensedAccess->enablePermanent();},'licensed setup does not issue a second permanent key');
$legacyAccess=new SetupAccess($setupFixture);$legacyKey=$legacyAccess->enablePermanent();$legacyGrant=$legacyAccess->unlock($legacyKey);
zmCheck($licensedAccess->state()===null&&!$licensedAccess->authorized($legacyGrant),'legacy key grants cannot authorize commercial setup');
foreach([$legacyKey,$license['document'],'',str_repeat('x',16385)] as $wrong)zmDenied(static function()use($licensedAccess,$wrong){$licensedAccess->unlock($wrong);},'only the installed verified license document unlocks setup');
$setupGrant=$licensedAccess->unlock($setupDocument);
zmCheck($licensedAccess->authorized($setupGrant)&&$setupGrant['expires']===0,'existing commercial license unlocks a revocable permanent-credential session');
$setupState=$licensedAccess->state();$stored=file_get_contents($setupFixture.'/includes/config/setup-access.json');
zmCheck($setupState['hash']===$setupHash&&$setupState['credential']==='license'&&strpos($stored,$setupDocument)===false,'setup persists only the verified license hash and revocation state');
zmCheck(!$legacyAccess->authorized($setupGrant),'unlicensed source cannot reuse a commercial installer grant');
$idleGrant=$setupGrant;$idleGrant['last_seen']=time()-1800;zmCheck(!$licensedAccess->authorized($idleGrant),'license-based setup retains the idle timeout');
$lease=$licensedAccess->beginOperation($setupGrant);
try{zmDenied(static function()use($licensedAccess,$setupGrant){$licensedAccess->beginOperation($setupGrant);},'licensed setup serializes mutations');$licensedAccess->consumeOperation($lease,$setupGrant['hash']);}finally{flock($lease,LOCK_UN);fclose($lease);}
zmCheck(!$licensedAccess->authorized($setupGrant)&&$licensedAccess->state()['generation']!==$setupGrant['generation'],'licensed completion revokes previous browser sessions');
$reusedGrant=$licensedAccess->unlock($setupDocument);zmCheck($licensedAccess->authorized($reusedGrant),'same commercial license remains reusable for recovery');
zmDenied(static function()use($licensedAccess,$setupGrant){$licensedAccess->close($setupGrant);},'stale licensed session cannot close a later session');
$licensedAccess->close($reusedGrant);zmCheck(!$licensedAccess->authorized($reusedGrant),'web locking revokes licensed sessions');
$reusedGrant=$licensedAccess->unlock($setupDocument);$licensedAccess->disable();
zmCheck(!$licensedAccess->authorized($reusedGrant)&&$licensedAccess->state()['disabled']===true,'explicit server disable blocks license-based setup');
zmDenied(static function()use($licensedAccess,$setupDocument){$licensedAccess->unlock($setupDocument);},'disabled setup rejects even the correct license file');
$licensedAccess->enableLicense();$reusedGrant=$licensedAccess->unlock($setupDocument);zmCheck($licensedAccess->authorized($reusedGrant),'server re-enable uses the existing license without generating a key');
for($i=0;$i<10;$i++)zmDenied(static function()use($licensedAccess){$licensedAccess->unlock('wrong-file');},'incorrect license files consume the attempt budget');
zmDenied(static function()use($licensedAccess,$setupDocument){$licensedAccess->unlock($setupDocument);},'license setup throttling also applies to the matching file');
$renewedAccess=new SetupAccess($setupFixture,hash('sha256',$license['document']));
zmCheck(!$renewedAccess->authorized($reusedGrant),'changed installed license invalidates existing setup grants');
zmDenied(static function()use($renewedAccess,$setupDocument){$renewedAccess->unlock($setupDocument);},'previous license file cannot unlock a replaced license context');
$renewedGrant=$renewedAccess->unlock($license['document']);zmCheck($renewedAccess->authorized($renewedGrant),'new verified license context authorizes its matching document');
unset($licensedAccess,$renewedAccess,$legacyAccess);
