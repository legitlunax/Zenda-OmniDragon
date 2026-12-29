<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/http-config.php';
$base=webengineTestBaseUrl();$checks=0;
function seoHttp(string $path):array{global $base;$curl=curl_init($base.$path);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20]);$body=curl_exec($curl);$code=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);if($body===false)throw new RuntimeException('Request failed');return [$code,$body];}
function seoHttpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
// The sitemap is read first: it names the articles this installation publishes
// and the origin it publishes them under. Nothing about the origin is assumed.
[$status,$xml]=seoHttp('sitemap.xml');$dom=new DOMDocument();seoHttpCheck($status===200&&$dom->loadXML($xml),'Live sitemap is valid XML');
seoHttpCheck(strpos($xml,'usercp')===false,'Public sitemap excludes account routes');
preg_match_all('~<loc>[^<]*/news/(\d+)/</loc>~',$xml,$newsMatches);
$newsId=$newsMatches[1][0]??'';
seoHttpCheck($newsId!=='','Live sitemap publishes at least one article');
[$status,$home]=seoHttp('');$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($home);libxml_clear_errors();$xpath=new DOMXPath($dom);
$canonical=(string)$xpath->query('//link[@rel="canonical"]')->item(0)->getAttribute('href');
seoHttpCheck($canonical!=='','Homepage publishes a canonical origin');
preg_match_all('~<loc>([^<]+)</loc>~',$xml,$locationMatches);
foreach($locationMatches[1] as $location)seoHttpCheck(strpos($location,$canonical)===0,'Sitemap entry stays under the published origin: '.$location);
$titles=[];
foreach(['','downloads/','info/','news/'.$newsId.'/','login/'] as $page){[$code,$body]=seoHttp($page);seoHttpCheck($code===200,'Public page renders: '.$page);$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($body);libxml_clear_errors();$xpath=new DOMXPath($dom);
    seoHttpCheck($xpath->query('//title')->length===1&&$xpath->query('//link[@rel="canonical"]')->length===1,'Exactly one title and canonical');
    seoHttpCheck($xpath->query('//meta[@property="og:image"]')->length===1,'Sharing image present');
    $robots=$xpath->query('//meta[@name="robots"]')->item(0)->getAttribute('content');seoHttpCheck(strpos($robots,$page==='login/'?'noindex':'index')===0,'Correct indexing policy');
    if($page==='')seoHttpCheck($xpath->query('//*[contains(@class,"gb-home-intro")]')->length===0,'Homepage retains its existing compact layout');
    $titles[]=$xpath->query('//title')->item(0)->textContent;
}
seoHttpCheck(count(array_unique($titles))===count($titles),'Distinct page titles');
seoHttpCheck(strpos($xml,'news/'.$newsId.'/')!==false,'Sitemap publishes the rendered article');
[$status,$robots]=seoHttp('robots.txt');seoHttpCheck($status===200&&strpos($robots,'Sitemap: '.$canonical.'sitemap.xml')!==false,'Robots discovers the sitemap of this installation');
foreach(['unknownpage/','news/999999/'] as $missing){[$status,$body]=seoHttp($missing);seoHttpCheck($status===404,'Missing route returns real HTTP 404');}
echo "PASS: $checks live SEO HTTP checks. Public GET requests only.\n";
