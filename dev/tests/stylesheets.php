<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=str_replace('\\','/',dirname(__DIR__,2));$checks=0;
function styleCheck($condition,$message){global $checks;if(!$condition)throw new RuntimeException($message);++$checks;}
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file){
    if(!$file->isFile())continue;
    $path=str_replace('\\','/',$file->getPathname());
    if($file->getExtension()==='css')styleCheck((strpos($path,$root.'/templates/')===0||strpos($path,$root.'/admincp/')===0),'CSS outside templates or admincp: '.$path);
    if($file->getExtension()!=='php'||preg_match('~/(dev|phpmailer|recaptcha)/~',$path))continue;
    $source=file_get_contents($path);
    // A tag needs whitespace or > after its name; <style\\b in a news
    // parsing regex is source code, not an embedded stylesheet.
    styleCheck(!preg_match('/<style(?:\s|>)|\bstyle\s*=\s*(?:[\x22\x27]|\\\\[\x22\x27]|&quot;)/i',$source),'Embedded CSS in '.$path);
}
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl();
$request=function($url){$curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15]);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);return [$status,$body];};
foreach(['','login/','register/','downloads/','info/','newrankings/','tos/','ayuda/'] as $page){
    [$status,$html]=$request($base.$page);styleCheck($status===200,'Page did not render: '.$page);
    styleCheck(!preg_match('/<style\b|\bstyle\s*=\s*[\x22\x27]/i',$html),'Rendered inline CSS on '.$page);
    $dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($html);libxml_clear_errors();
    foreach((new DOMXPath($dom))->query('//link[@rel="stylesheet"]') as $link){$href=$link->getAttribute('href');styleCheck(strpos($href,$base.'templates/')===0,'Page stylesheet bypasses active template');[$code]=$request($href);styleCheck($code===200,'Stylesheet missing: '.$href);}
}
foreach(glob($root.'/templates/*',GLOB_ONLYDIR) as $themeDirectory){
    if(!is_file($themeDirectory.'/index.php'))continue;
    $theme=basename($themeDirectory);
    foreach(['css/vendor/fontawesome/webfonts/fa-solid-900.woff2','css/vendor/fonts/glyphicons-halflings-regular.woff2','js/style-data.js'] as $asset){[$status]=$request($base.'templates/'.$theme.'/'.$asset);styleCheck($status===200,'Template dependency missing: '.$theme.'/'.$asset);}
}
[$status,$css]=$request($base.'admincp/css/style.min.css');styleCheck($status===200 && strpos($css,'@charset')!==false,'Legacy admin CSS URL no longer resolves');
define('__BASE_URL__',$base);
ob_start();require $root.'/admincp/inc/stylesheets.php';$adminHead=ob_get_clean();
styleCheck(strpos($adminHead,'templates/')===false,'AdminCP assets depend on a website template');
$adminAssets=[];
foreach(['home','managenews','navbar','usercp','creditsconfigs','vipconfigs'] as $admincpModule){
    ob_start();require $root.'/admincp/inc/scripts.php';$adminScripts=ob_get_clean();
    $dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($adminHead.$adminScripts);libxml_clear_errors();
    foreach((new DOMXPath($dom))->query('//link[@href]|//script[@src]') as $asset){
        $url=$asset->getAttribute($asset->tagName==='link'?'href':'src');
        if(strpos($url,$base)!==0)$url=$base.'admincp/'.$url;
        styleCheck(strpos($url,$base.'admincp/')===0,'AdminCP asset outside admincp: '.$url);
        $adminAssets[$url]=true;
    }
}
foreach(array_keys($adminAssets) as $url){[$status]=$request($url);styleCheck($status===200,'AdminCP asset missing: '.$url);}
foreach(glob($root.'/admincp/css/vendor/nunito/*') as $font){[$status]=$request($base.'admincp/css/vendor/nunito/'.basename($font));styleCheck($status===200,'AdminCP font dependency missing: '.$font);}
[$status,$css]=$request($base.'admincp/styles.php?asset=css/style.min.css');styleCheck($status===200&&strpos($css,'@charset')!==false,'AdminCP compatibility endpoint failed');
[$status]=$request($base.'admincp/styles.php?asset=../includes/webengine.php');styleCheck($status===404,'AdminCP compatibility endpoint accepts unlisted assets');
echo "PASS: $checks stylesheet placement and live asset checks. No account or game writes.\n";
