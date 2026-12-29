<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Bundled text plus owned temporary catalogs/cache; injected country transport and cookie writer. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Localization\Catalog;
use WebEngine\Backend\Localization\Editor;
use WebEngine\Backend\Localization\CountryLookup;
use WebEngine\Backend\Localization\VisitorLanguage;
use WebEngine\Backend\PublicSite\Seo;
$checks=0;
function localeCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function localeReject(callable $operation,string $label):void{try{$operation();}catch(DomainException $error){localeCheck(true,$label);return;}throw new RuntimeException('Accepted '.$label);}
function localeCleanup(string $path,string $owner):void{
    $resolved=realpath($path);$base=realpath($owner);if($resolved===false||$base===false||($resolved!==$base&&strpos($resolved,$base.DIRECTORY_SEPARATOR)!==0))throw new RuntimeException('Cleanup escaped its owned root.');
    foreach(new DirectoryIterator($path) as $item){if($item->isDot())continue;if($item->isDir()&&!$item->isLink())localeCleanup($item->getPathname(),$owner);else unlink($item->getPathname());}rmdir($path);
}
$real=new Catalog($root.'/includes/languages');$base=Catalog::flatten($real->installed('en'));
require_once $root.'/includes/classes/class.newrankings.php';
$rankingReflection=new ReflectionClass(NewRankings::class);$rankingCopy=$rankingReflection->getMethod('_guildCopy');$rankingCopy->setAccessible(true);$ranking=$rankingReflection->newInstanceWithoutConstructor();
localeCheck(count($base)>2200,'Full website catalog includes legacy and modern module phrases');
foreach(['en','es','ru','cn','ja','vi','pt','hi'] as $locale){
    $_SESSION=['language_display'=>$locale];
    localeCheck($rankingCopy->invoke($ranking)===$real->group('guild-center',$locale),'Actual guild ranking dictionary accepts the selected language: '.$locale);
    $installed=$real->installed($locale);$missing=0;
    foreach($base as $row){$value=Catalog::value($installed,$row['path']);localeCheck(is_string($value),'Bundled phrase exists: '.$locale.' '.implode('/',$row['path']));
        Catalog::compatible($row['source'],$value);localeCheck(strpos($value,'▁')===false,'No tokenizer artifact: '.$locale);}
    localeCheck($real->group('public',$locale)['navigation']['register']!==''&&$real->group('guilds',$locale)!==[],'Public and guild dictionaries resolve: '.$locale);
    $fullBundle=$real->bundle($locale);
    localeCheck($real->rawGroup('legacy',$locale)===$fullBundle['legacy']&&$real->rawGroup('guilds',$locale)===$fullBundle['guilds'],'Raw groups match full bundle: '.$locale);
    $meta=Seo::build(['website_public_url'=>'https://fixture.invalid/','server_name'=>'Fixture'],['page'=>'downloads'],$locale,'https://fixture.invalid/');
    localeCheck($meta['language']===$locale&&$meta['html_language']===Catalog::locales()[$locale][2]&&strpos(Seo::head($meta),'og:locale')!==false,'Localized metadata and HTML language: '.$locale);
}
localeCheck($real->group('public','fr')===$real->group('public','en'),'Unavailable visitor language falls back to English');
localeCheck($real->group('public','cn')['navigation']['login']==='登录'&&$real->group('public','ja')['navigation']['language']==='言語','Chinese and Japanese main navigation terminology is reviewed');
localeCheck($real->group('characterpanel','vi')['Character']==='Nhân vật'&&$real->group('characterpanel','hi')['Character']==='पात्र','Game character terminology is localized rather than a text character');

$temporary=sys_get_temp_dir().'/webengine-localization-'.bin2hex(random_bytes(8));mkdir($temporary,0700,true);
try{
    foreach(['en','es','ja'] as $locale){mkdir($temporary.'/'.$locale);file_put_contents($temporary.'/'.$locale.'/language.php','<?php $lang=[];');}
    $english=['legacy'=>['hello'=>'Hello %s','ordered'=>'%s has %d points','markup'=>'Use <strong>%s</strong> safely.','named'=>'Welcome {name} to %server%.'],'public'=>['navigation'=>['login'=>'Log In']]];
    for($i=0;$i<65;++$i)$english['legacy']['row_'.$i]='Phrase '.$i;
    file_put_contents($temporary.'/en/interface.json',json_encode($english,JSON_THROW_ON_ERROR));
    file_put_contents($temporary.'/es/interface.json',json_encode(['legacy'=>['hello'=>'Hola %s']],JSON_THROW_ON_ERROR));
    $catalog=new Catalog($temporary);$editor=new Editor($catalog);$view=$editor->view('es');
    localeCheck(count($view['rows'])===30&&$view['pagination']['pages']===3&&$view['stats']['fallback']===69,'Editor paginates source phrases and reports actual fallback coverage');
    localeCheck($editor->view('es','','Phrase 6')['pagination']['total']===6,'Search matches IDs and phrase values');
    localeCheck($editor->view('es','public')['pagination']['total']===1&&$editor->view('es','','','fallback')['pagination']['total']===69,'Group and fallback filters apply before pagination');
    $flat=Catalog::flatten($english);$ids=[];foreach($flat as $id=>$row)$ids[end($row['path'])]=$id;
    $version=$catalog->revision('es');$editor->save('es',$version,[$ids['hello']=>'Bienvenido %s']);
    localeCheck($catalog->group('legacy','es')['hello']==='Bienvenido %s','Saving writes a data-only override consumed by the runtime');
    localeCheck($catalog->group('legacy','es')['hello']==='Bienvenido %s','Cached rendered group returns consistent override value');
    localeCheck($editor->view('es','','','overridden')['pagination']['total']===1,'Edited translations have their own filter');
    localeReject(static function()use($editor,$version,$ids){$editor->save('es',$version,[$ids['hello']=>'Otro %s']);},'Stale editor cannot overwrite a newer translation');
    $before=file_get_contents($temporary.'/es/overrides.json');
    foreach(['Missing placeholder','Bad %d','<script>%s</script>','<strong onclick="bad()">%s</strong>',"Bad\0%s",str_repeat('x',16385),''] as $bad){
        localeReject(static function()use($editor,$catalog,$ids,$bad){$editor->save('es',$catalog->revision('es'),[$ids['hello']=>$bad]);},'Invalid format/HTML/UTF-8/length is rejected');
        localeCheck(file_get_contents($temporary.'/es/overrides.json')===$before,'Rejected edit preserves the previous catalog');
    }
    localeReject(static function()use($editor,$catalog,$ids){$editor->save('es',$catalog->revision('es'),[$ids['hello']=>'Hola %s',$ids['ordered']=>'%d puntos de %s']);},'Mixed valid and invalid batch cannot partially save');
    localeCheck(file_get_contents($temporary.'/es/overrides.json')===$before,'Multi-row validation is atomic');
    $editor->save('es',$catalog->revision('es'),[$ids['markup']=>'Usar <strong>%s</strong> con cuidado.',$ids['named']=>'%server% da la bienvenida a {name}.']);
    localeCheck($catalog->group('legacy','es')['markup']==='Usar <strong>%s</strong> con cuidado.','Original markup and positional formats remain supported');
    $editor->save('es',$catalog->revision('es'),[$ids['hello']=>'ignored'],[$ids['hello']=>'1']);
    localeCheck($catalog->group('legacy','es')['hello']==='Hola %s','Restoring a phrase removes its override and restores the bundled translation');
    $editor->save('en',$catalog->revision('en'),[$ids['row_0']=>'Edited English']);
    localeCheck($catalog->group('legacy','ja')['row_0']==='Edited English','Missing translations fall back to the edited English source');
    $editor->save('ja',$catalog->revision('ja'),[$ids['row_0']=>'Edited English']);
    localeCheck($editor->view('ja','','','overridden')['pagination']['total']===0,'Saving unchanged fallback text does not create a false translation');
    foreach(['../en','EN','en/..','not-installed'] as $invalid)localeReject(static function()use($editor,$invalid){$editor->view($invalid);},'Language paths cannot escape the installed inventory');
    localeReject(static function()use($editor){$editor->view('es','unknown');},'Unknown phrase groups rejected');
    localeReject(static function()use($editor,$catalog){$editor->save('es',$catalog->revision('es'),[str_repeat('a',64)=>'Unknown']);},'Client cannot introduce arbitrary phrase keys');

    $calls=[];$now=100000;$response=['success'=>true,'country_code'=>'AR'];
    $lookup=new CountryLookup($temporary.'/geo',static function(string $ip)use(&$calls,&$response):array{$calls[]=$ip;return $response;},static function()use(&$now):int{return $now;});
    foreach(['127.0.0.1','::1','10.0.0.1','bad-ip','https://example.test'] as $ip)localeCheck($lookup->lookup($ip)===null,'Private/reserved/invalid addresses never reach geolocation');
    localeCheck($calls===[],'Invalid visitor inputs cause no network request');
    localeCheck($lookup->lookup('8.8.8.8')==='AR'&&$lookup->lookup('8.8.8.8')==='AR'&&count($calls)===1,'Country-only results cache for repeated visitors');
    $response=['success'=>true,'country_code'=>'JP'];$now+=604801;
    localeCheck($lookup->lookup('8.8.8.8')==='JP'&&count($calls)===2,'Expired country cache refreshes through the injected transport');
    $response=['success'=>false,'country_code'=>'IN'];
    localeCheck($lookup->lookup('8.8.4.4')===null&&$lookup->lookup('8.8.4.4')===null&&count($calls)===3,'Failed lookups receive a short negative cache and never guess a country');
    $cookies=[];$visitor=new VisitorLanguage($real,$lookup,['10.0.0.2'],static function($name,$value,$options)use(&$cookies):void{$cookies[]=[$name,$value,$options];},static function():int{return 1000;});
    foreach(['AR'=>'es','ES'=>'es','BR'=>'pt','PT'=>'pt','RU'=>'ru','CN'=>'cn','JP'=>'ja','VN'=>'vi','IN'=>'hi','DE'=>'en','US'=>'en'] as $country=>$expected){
        $session=[];$selected=$visitor->select($session,[],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>$country]);
        localeCheck($selected===$expected&&$session['language_auto']===true,'First visitor country selection: '.$country);
    }
    $session=[];$response=['success'=>true,'country_code'=>'AR'];$now+=3601;
    localeCheck($visitor->select($session,[],['REMOTE_ADDR'=>'1.1.1.1','HTTP_CF_IPCOUNTRY'=>'JP'])==='es','Untrusted peers cannot spoof the edge country header');
    $before=count($calls);$session=[];localeCheck($visitor->select($session,[],['REMOTE_ADDR'=>'127.0.0.1','HTTP_CF_IPCOUNTRY'=>'RU'])==='en'&&count($calls)===$before,'Spoofed headers on local requests fall back without HTTP');
    $session=[];$visitor->select($session,[],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'JP']);
    localeCheck($visitor->choose('hi',$session,['HTTPS'=>'on'],'https://fixture.invalid/realm/'),'A visitor can manually select another supported language');
    $cookie=end($cookies);localeCheck($cookie[0]===VisitorLanguage::COOKIE&&$cookie[1]==='hi'&&$cookie[2]===['expires'=>31537000,'path'=>'/realm/','secure'=>true,'httponly'=>true,'samesite'=>'Lax'],'Manual preference cookie is persistent, scoped, secure and SameSite');
    $session=[];$before=count($calls);localeCheck($visitor->select($session,[VisitorLanguage::COOKIE=>'hi'],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'CN'])==='hi'&&count($calls)===$before,'Saved manual choice wins over the visitor country without a new lookup');
    $session=['language_display'=>'ja'];$before=count($cookies);localeCheck($visitor->select($session,[],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'BR'])==='ja'&&count($cookies)===$before+1,'Legacy manual session choices are preserved and receive a preference cookie');
    $before=$session;localeCheck(!$visitor->choose('../en',$session,[],'/')&&$session===$before,'Invalid manual selections cannot mutate session preferences');
    $session=[];localeCheck($visitor->select($session,[],['REMOTE_ADDR'=>'127.0.0.1'],false,'es')==='es','Explicitly disabling automatic detection retains the configured language');
    localeCheck($visitor->select($session,[],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'IN'],true,'es')==='hi','Enabling country detection re-evaluates an earlier configured automatic selection');
    $session=[];localeCheck($visitor->select($session,[VisitorLanguage::COOKIE=>'ja'],[],true,'es',false)==='es','Disabled visitor switching retains the established configured-language policy');
    $limited=new VisitorLanguage($catalog,$lookup,['10.0.0.2'],static function():void{});$session=[];
    localeCheck($limited->select($session,[],['REMOTE_ADDR'=>'10.0.0.2','HTTP_CF_IPCOUNTRY'=>'CN'])==='en','A country language absent from an installation falls back to English');
    $session=[];localeCheck($visitor->select($session,[VisitorLanguage::COOKIE=>['hi']],['REMOTE_ADDR'=>'127.0.0.1'])==='en','Malformed preference cookies are ignored safely');
    $state=json_decode(file_get_contents($temporary.'/geo/visitor-language.json'),true,32,JSON_THROW_ON_ERROR);
    localeCheck(strpos(json_encode($state),'8.8.8.8')===false&&count($state)<=2000,'Country cache retains hashed identities and bounded country-only records');
    $response=['success'=>true,'country_code'=>'VN'];
    localeCheck($lookup->lookup('2001:4860:4860::8888')==='VN','Public IPv6 visitors use the same validated lookup and country cache');
    $throwingCalls=0;$failed=new CountryLookup($temporary.'/failed',static function()use(&$throwingCalls){++$throwingCalls;throw new RuntimeException('Synthetic transport outage');});
    localeCheck($failed->lookup('9.9.9.9')===null&&$throwingCalls===1,'Transport exceptions cannot break page language selection');
    mkdir($temporary.'/quota/language-rate',0700,true);file_put_contents($temporary.'/quota/language-rate/'.hash('sha256','country-lookups').'.json',json_encode(['start'=>time(),'hits'=>900],JSON_THROW_ON_ERROR));
    $quotaCalls=0;$quota=new CountryLookup($temporary.'/quota',static function()use(&$quotaCalls){++$quotaCalls;return ['success'=>true,'country_code'=>'IN'];});
    localeCheck($quota->lookup('9.9.9.9')===null&&$quotaCalls===0,'Exhausted lookup budget falls back without contacting a provider');
}finally{localeCleanup($temporary,$temporary);}
echo "PASS: $checks localization/catalog/editor/country/preference checks. Owned files and injected transports only.\n";
