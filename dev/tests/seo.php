<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\PublicSite\Seo;
$checks=0;
function seoCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
$web=['website_public_url'=>'https://mu.example/game/','server_name'=>'MU & Guilds','website_meta_description'=>'<b>A server</b>','server_info_season'=>'97d','server_info_exp'=>'100x','server_info_drop'=>'30%','player_profiles'=>true,'guild_profiles'=>true];
$news=[['news_id'=>'2','news_title'=>base64_encode('A <script>bad</script> title'),'news_date'=>1791046800]];
$home=Seo::build($web,[],'en','http://localhost/',$news);
$rankings=Seo::build($web,['page'=>'rankings','subpage'=>'top-resets'],'en','http://localhost/');
$oldRankings=Seo::build($web,['page'=>'newrankings','subpage'=>'top-resets'],'en','http://localhost/');
seoCheck($rankings['canonical']==='https://mu.example/game/rankings/top-resets/','Rankings uses the renamed public route');
seoCheck($oldRankings['canonical']===$rankings['canonical']&&$oldRankings['title']===$rankings['title'],'Old ranking route shares canonical metadata');
seoCheck(Seo::build($web,['page'=>'rankings'],'en','http://localhost/')['title']==='Rankings | MU & Guilds','Rankings title uses the renamed label');
$download=Seo::build($web,['page'=>'downloads','utm_source'=>'tracker'],'pt','http://localhost/',$news);
seoCheck($download['canonical']==='https://mu.example/game/downloads/','Canonical uses configured origin and ignores trackers');
seoCheck($download['title']!==$home['title']&&$download['description']!==$home['description'],'Route-specific titles and descriptions');
seoCheck($download['language']==='pt','Language follows rendered website language');
foreach(['usercp','login','register','forgotpassword','verifyemail','logout','unknown'] as $page)seoCheck(strpos(Seo::build($web,['page'=>$page],'en','http://localhost/')['robots'],'noindex')===0,'Private/unknown page excluded: '.$page);
foreach(['en'=>'Sign in','es'=>'Ingresar','pt'=>'Entrar'] as $locale=>$expected){
    $login=Seo::build($web,['page'=>'login'],$locale,'http://localhost/');
    seoCheck($login['title']===$expected.' | MU & Guilds','Login title is descriptive in '.$locale);
    seoCheck(strpos(Seo::head($login),'application/ld+json')===false,'Private title does not publish structured account data');
}
$account=Seo::build($web,['page'=>'usercp','subpage'=>'supporttickets','username'=>'private-name'],'es','http://localhost/');
seoCheck($account['title']==='Tickets de soporte | MU & Guilds'&&$account['robots']==='noindex, follow','Account service title remains private');
seoCheck(strpos(json_encode($account),'private-name')===false,'Account request data is never copied into metadata');
$article=Seo::build($web,['page'=>'news','subpage'=>'2'],'es','http://localhost/',$news);
seoCheck($article['article']!==null&&$article['canonical']==='https://mu.example/game/news/2/','News metadata uses actual cached article');
seoCheck(strpos(Seo::build($web,['page'=>'news','subpage'=>'999'],'en','http://localhost/',$news)['robots'],'noindex')===0,'Missing articles are not indexable');
seoCheck(Seo::build($web,['page'=>'profile','subpage'=>'guild','request'=>'req/Alpha'],'en','http://localhost/')['canonical']==='https://mu.example/game/profile/guild/req/Alpha/','Distinct public guild canonical');
$meta=Seo::head($article);$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML('<html><head>'.$meta.'</head></html>');libxml_clear_errors();$xpath=new DOMXPath($dom);
seoCheck($xpath->query('//title')->length===1&&$xpath->query('//link[@rel="canonical"]')->length===1,'One title and one canonical');
seoCheck($xpath->query('//meta[@property="og:image"]')->length===1&&$xpath->query('//meta[@name="twitter:card"]')->length===1,'Sharing cards include title, image and description');
$schema=json_decode($xpath->query('//script[@type="application/ld+json"]')->item(0)->textContent,true,64,JSON_THROW_ON_ERROR);
seoCheck($schema['@graph'][2]['@type']==='NewsArticle','News has valid JSON-LD');
seoCheck($xpath->query('//script[not(@type="application/ld+json")]')->length===0,'Metadata escapes article HTML');
$xml=Seo::sitemap($home['base'],['','news','downloads'],$news);$dom=new DOMDocument();seoCheck($dom->loadXML($xml),'Sitemap is valid XML');
seoCheck(strpos($xml,'usercp')===false&&strpos($xml,'news/2/')!==false,'Sitemap includes published news and public pages');
try{Seo::base(['website_public_url'=>'https://bad.example/?x=1'],'');throw new RuntimeException('Invalid URL allowed');}catch(InvalidArgumentException $expected){++$checks;}
echo "PASS: $checks SEO checks.\n";
