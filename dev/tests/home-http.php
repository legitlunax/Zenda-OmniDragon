<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$checks=0;
function homeHttpCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function homeHttpDocument(string $url):DOMDocument{
    $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15]);$body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    homeHttpCheck($status===200,'HTTP page did not render: '.$url);
    $document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML($body);libxml_clear_errors();return $document;
}
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl();$doc=homeHttpDocument($base);$xpath=new DOMXPath($doc);
$newsCard='//article[contains(concat(" ",normalize-space(@class)," ")," gb-news-card ")]';
homeHttpCheck($xpath->query($newsCard)->length===1,'Homepage news card missing');
$storyLinks=$xpath->query($newsCard.'//a[contains(concat(" ",normalize-space(@class)," ")," gb-news-story ")]');
homeHttpCheck($storyLinks->length>0,'Homepage news card lists the latest stories');
foreach($storyLinks as $story){
    $href=$story->getAttribute('href');
    homeHttpCheck(strpos($href,$base.'news/')===0,'Homepage news stories open the article route');
    homeHttpCheck(trim(homeHttpDocument($href)->textContent)!=='','Homepage news story opens a readable article');
}
$eventsCard='//section[contains(concat(" ",normalize-space(@class)," ")," gb-events-card ")]';
homeHttpCheck($xpath->query($eventsCard.'[@data-home-events]')->length===1,'Homepage event calendar card missing');
$calendarLink=$xpath->query($eventsCard.'/header/a')->item(0);
homeHttpCheck($calendarLink!==null&&strpos($calendarLink->getAttribute('href'),'tab=events')!==false,'Homepage event card opens the merged information calendar');
$systemCards=$xpath->query('//section[contains(concat(" ",normalize-space(@class)," ")," gb-systems ")]//a[contains(concat(" ",normalize-space(@class)," ")," gb-system-card ")]');
homeHttpCheck($systemCards->length>0,'Homepage system cards are rendered');
foreach($systemCards as $systemCard)homeHttpCheck(strpos($systemCard->getAttribute('href'),$base)===0,'Homepage system cards use the configured routes');
$login=homeHttpDocument($base.'login/');$loginXpath=new DOMXPath($login);
homeHttpCheck($loginXpath->query('//input[@id="mu-remember-account" and @type="checkbox"]')->length===1,'Save-account option missing');
homeHttpCheck($loginXpath->query('//input[@name="webengineLogin_pwd" and @autocomplete="current-password"]')->length===1,'Browser password manager support missing');
$paletteCatalog=json_decode(file_get_contents(dirname(__DIR__,2).'/templates/default/css/palettes.json'),true);
$optionValues=[];foreach($xpath->query('//select[@id="mu-template-color"]/option') as $option)$optionValues[]=$option->getAttribute('value');
homeHttpCheck($optionValues===array_column($paletteCatalog,'id')&&count($optionValues)===9&&!array_intersect(['white','black','yellow','orange'],$optionValues),'Visitor palettes match the template catalog and exclude removed schemes');
$nav='//nav[@id="muex-navbar"]';
homeHttpCheck($xpath->query($nav.'//button[@id="muexExtrasToggle" and @aria-controls="muex-extras-menu" and @aria-expanded="false" and not(@onclick)]')->length===1,'Navigation has an accessible extras toggle');
homeHttpCheck($xpath->query($nav.'//div[@id="muex-extras-menu"]//a[contains(@class,"muex-btn-login") or contains(@class,"muex-btn-register")]')->length===0,'Account actions stay in the navbar and never inside the extras panel');
homeHttpCheck($xpath->query($nav.'//div[@id="muex-extras-menu"]//ul[@id="muex-extras-links"]')->length===1,'Extras panel owns the list of the absorbed navigation entries');
homeHttpCheck($xpath->query($nav.'//button[@aria-controls="muex-language-menu" and not(@data-toggle)]')->length===1,'Language menu uses the template navigation controller');
homeHttpCheck($xpath->query($nav.'//div[@id="muex-nav-links"]//a[@aria-current="page"]')->length===1,'Homepage has exactly one active navigation link');
foreach(['info/','downloads/','rankings/hall-of-honor/'] as $route){
    $navDoc=homeHttpDocument($base.$route);$navXpath=new DOMXPath($navDoc);
    $active=$navXpath->query($nav.'//div[@id="muex-nav-links"]//a[@aria-current="page"]');
    homeHttpCheck($active->length===1&&rtrim($active->item(0)->getAttribute('href'),'/')===$base.explode('/',$route)[0],'Active page reflects the main navigation route and nested ranking pages');
}
homeHttpCheck($xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," gb-welcome-online-meter ")]')->length===1,'Homepage keeps the server online meter');
homeHttpCheck($xpath->query('//section[contains(concat(" ",normalize-space(@class)," ")," gb-events-card ")]//article[@data-event-key]')->length>0,'Homepage event calendar lists the running schedule');
if(in_array('--browser-fixture',$argv,true)){
    $root=str_replace('\\','/',dirname(__DIR__,2));$assets=[];
    foreach($xpath->query('//link[@rel="stylesheet"]') as $stylesheet){
        $path=(string)parse_url($stylesheet->getAttribute('href'),PHP_URL_PATH);
        $basePath=rtrim((string)parse_url($base,PHP_URL_PATH),'/');
        if(strpos($path,$basePath.'/templates/default/css/')===0)$assets[]='file:///'.$root.substr($path,strlen($basePath));
    }
    $markup=str_replace($base.'templates/default/','file:///'.$root.'/templates/default/',$doc->saveHTML($xpath->query($nav)->item(0)));
    $data=['markup'=>$markup,'assets'=>$assets,'script'=>'file:///'.$root.'/templates/default/js/navigation.js','scripts'=>['file:///'.$root.'/templates/default/js/navigation.js','file:///'.$root.'/templates/default/js/navbar-overflow.js']];
    $fixture=__DIR__.'/runtime-navigation.html';
    file_put_contents($fixture,'<!doctype html><html><head><meta charset="utf-8"><title>Navigation checks pending</title></head><body><pre id="results"></pre><script id="fixtures" type="application/json">'.json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR).'</script><script src="navigation-browser.js"></script></body></html>');
    echo "Browser fixture: $fixture\n";
}
echo "PASS: $checks homepage and login HTTP checks. No account or game writes.\n";
