<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl();$root=dirname(__DIR__,2);$checks=0;
function experienceCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function experienceRead(string $path):array{
    global $base;$headers=[];$curl=curl_init($base.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15,CURLOPT_HEADERFUNCTION=>static function($curl,string $line)use(&$headers):int{if(strpos($line,':')!==false){[$key,$value]=explode(':',$line,2);$headers[strtolower(trim($key))]=trim($value);}return strlen($line);}]);
    $body=curl_exec($curl);$code=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    experienceCheck($code===200&&is_string($body),'Page or asset must load: '.$path);
    return [$body,$headers];
}
foreach(['','login/','register/','downloads/','events/','info/','rankings/'] as $route){
    [$html,$headers]=experienceRead($route);
    experienceCheck(strpos($headers['cache-control']??'','no-store')!==false,'Session HTML must not enter shared caches');
    experienceCheck(($headers['x-content-type-options']??'')==='nosniff'&&($headers['x-frame-options']??'')==='SAMEORIGIN','Public HTML receives defensive headers');
    $dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($html);libxml_clear_errors();$xpath=new DOMXPath($dom);
    experienceCheck($xpath->query('//a[@class="mu-skip-link" and @href="#content"]')->length===1&&$xpath->query('//*[@id="content" and @tabindex="-1"]')->length===1,'Keyboard shortcut has a focusable destination');
    experienceCheck($xpath->query('//main')->length===1,'Public page has exactly one main content landmark');
    experienceCheck($xpath->query('//button[@id="backToTop" and @aria-label and @hidden and not(@onclick)]')->length===1,'Back-to-top is labelled and initially unfocusable');
    experienceCheck(strpos($html,'connect.facebook.net')===false&&strpos($html,'ism-2.2')===false&&strpos($html,'cdn.jsdelivr.net/npm/@widgetbot')===false,'Unused and on-demand integrations do not block initial page load');
    $scripts=$xpath->query('//script[contains(@src,"/js/vendor/")]');experienceCheck($scripts->length===2,'Both public vendor scripts are hosted locally');
    foreach($scripts as $script){$url=$script->getAttribute('src');$file=$root.'/templates/default/js/vendor/'.basename((string)parse_url($url,PHP_URL_PATH));[$algorithm,$hash]=explode('-',$script->getAttribute('integrity'),2);experienceCheck(hash_equals($hash,base64_encode(hash_file($algorithm,$file,true))),'Script integrity agrees with the shipped file');}
    if($route===''){
        // Signing in and registering moved beside the homepage form; only the
        // download shortcut remains in the list below it.
        experienceCheck($xpath->query('//h1')->length===1&&$xpath->query('//nav[contains(@class,"gb-new-player-links")]/a')->length===1,'Homepage has one heading and the download shortcut below the login form');
        experienceCheck($xpath->query('//*[@data-home-events and @data-server-now and @data-event-zone]')->length===1,'Homepage uses the authoritative schedule');
        experienceCheck($xpath->query('//*[@id="gb-home-events"]/article[@data-event-key]')->length>0,'Homepage event identities bind live updates');
    }
}
foreach(['templates/default/js/site-experience.js','templates/default/js/vendor/jquery-3.7.1.min.js','templates/default/css/site-experience.css','templates/default/img/zenda-blue-citadel.webp'] as $asset){
    [$body,$headers]=experienceRead($asset);experienceCheck(($headers['cache-control']??'')==='public, max-age=3600','Only static assets use the new cache policy');
}
$manifest=json_decode(file_get_contents($root.'/dev/artwork-manifest.json'),true);
foreach($manifest as $original=>$entry){$before=$root.'/templates/default/img/'.$original;$after=$root.'/templates/default/img/'.$entry['webp'];$a=getimagesize($before);$b=getimagesize($after);experienceCheck($a[0]===$b[0]&&$a[1]===$b[1]&&$b[2]===IMAGETYPE_WEBP,'Optimized artwork retains source dimensions');experienceCheck(filesize($after)<filesize($before),'Optimized artwork must actually be smaller');}
define('access','test');
$siteCopyKeys=[];foreach(['en','es','pt'] as $locale){$_SESSION=['language_display'=>$locale];include $root.'/templates/default/inc/site-copy.php';$siteCopyKeys[$locale]=array_keys($siteCopy);experienceCheck(!in_array('',$siteCopy,true),'Shared UI translations are complete: '.$locale);}experienceCheck($siteCopyKeys['en']===$siteCopyKeys['es']&&$siteCopyKeys['en']===$siteCopyKeys['pt'],'Shared UI translations cover the same keys in every language');
echo "PASS: $checks public experience, cache policy, dependency integrity, translations and artwork checks. No account writes.\n";
