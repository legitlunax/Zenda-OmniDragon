<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/classes/class.validator.php';require $root.'/includes/classes/class.news.php';
define('ZendaWeb_NEWS','FixtureNews');define('ZendaWeb_NEWS_TRANSLATIONS','FixtureTranslations');
define('__BASE_URL__','https://fixture.invalid/');
$checks=0;
function newsCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false&&$value!==[];}
function loadConfigurations($name){return ['news_short'=>false,'news_short_char_limit'=>100];}
function getInstalledLanguagesList(){return ['en','es','pt'];}
function loadCache($name){return $GLOBALS['cachedNewsFixture']??[['news_id'=>1]];}
function config($key,$unused=false){return $key==='language_switch_active';}
function mconfig($key){return ['active'=>true,'news_list_limit'=>10,'news_expanded'=>2,'news_short'=>$GLOBALS['newsShort']??false][$key]??null;}
function message(...$unused){}
function lang($key,$unused=false){return $key;}
final class NewsDatabaseFixture {
    public array $writes=[];
    public function query($sql,$params){$this->writes[]=[$sql,$params];return true;}
    public function query_fetch($sql,$params=[]){return [];}
}
final class Connection {public static function Database($name){return $GLOBALS['newsFixtureDb'];}}
$newsFixtureDb=new NewsDatabaseFixture();
$temporary=__DIR__.'/runtime-news-content-'.bin2hex(random_bytes(6));mkdir($temporary);define('__PATH_NEWS_TRANSLATIONS_CACHE__',$temporary.'/');define('__PATH_NEWS_CACHE__',$temporary.'/');
$article='<h2>Bienvenidos ✨</h2><p><strong>MU Online</strong> news.</p><a href="https://fixture.invalid/" target="_blank">Safe link</a><img src="https://fixture.invalid/banner.png" alt="Server" width="640"><table><tr><td colspan="2">Rewards</td></tr></table><script>alert(1)</script><style>body{display:none}</style><svg onload="alert(1)"></svg><iframe src="https://fixture.invalid/"></iframe><form action="/admincp/"><input name="csrf_token"></form><p onclick="alert(1)" style="color:red" data-action="delete">Safe text</p><a href="javascript:alert(1)">Bad link</a><img src="data:image/svg+xml,unsafe" onerror="alert(1)">';
function checkSanitizedArticle(string $html,string $context):void{
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    newsCheck($xpath->query('//h2|//strong|//table|//td[@colspan="2"]')->length===4,'Article formatting survives '.$context);
    newsCheck(strpos($html,'Bienvenidos ✨')!==false,'UTF-8 article text survives '.$context);
    newsCheck($xpath->query('//a[@href="https://fixture.invalid/" and @rel="noopener noreferrer"]')->length===1,'Safe external links retain protected new tabs: '.$context);
    newsCheck($xpath->query('//img[@src="https://fixture.invalid/banner.png" and @width="640"]')->length===1,'Safe artwork survives '.$context);
    newsCheck($xpath->query('//script|//style|//svg|//iframe|//form|//input')->length===0,'Active elements are removed before '.$context);
    newsCheck($xpath->query('//*[@onclick or @onerror or @onload or @data-action]')->length===0,'Active attributes are removed before '.$context);
    newsCheck($xpath->query('//p[@style="color:red"]')->length===1,'Validated CSS formatting survives '.$context);
    newsCheck($xpath->query('//a[starts-with(@href,"javascript:")]|//img[starts-with(@src,"data:")]')->length===0,'Unsafe URL schemes are removed before '.$context);
}
try{
    $sheetArticle='<style>.announcement, h2{color:#4ac7ff;padding:12px} .announcement > p:first-child{font-size:18px;text-align:center} #reward{font-weight:700} @media (max-width:600px){.announcement{padding:8px}} body{display:none} :root{color:red} @import url(https://tracker.invalid); .unsafe{color:red} .banner{background:url(https://tracker.invalid);position:fixed}</style><div class="announcement"><h2>Styled update</h2><p id="reward">Reward details</p></div>';
    $sheetClean=\WebEngine\Backend\Security\NewsContent::sanitize($sheetArticle);
    preg_match('/class="(we-news-[a-f0-9]{16})"/',$sheetClean,$scopeMatch);$scope=$scopeMatch[1]??'';
    newsCheck($scope!=='','Stylesheet content receives an article wrapper.');
    newsCheck(strpos($sheetClean,'.'.$scope.' .announcement,.'.$scope.' h2{color:#4ac7ff;padding:12px}')!==false,'Every selector in a comma-separated rule is scoped.');
    newsCheck(strpos($sheetClean,'.'.$scope.' .announcement > p:first-child{font-size:18px;text-align:center}')!==false,'Nested article selectors and formatting survive.');
    newsCheck(strpos($sheetClean,'.'.$scope.' #reward{font-weight:700}')!==false&&strpos($sheetClean,'id="reward"')!==false,'ID selectors retain their matching article elements.');
    newsCheck(strpos($sheetClean,'@media (max-width:600px){.'.$scope.' .announcement{padding:8px}}')!==false,'Responsive media rules remain scoped.');
    newsCheck(strpos($sheetClean,'body{')===false&&strpos($sheetClean,':root')===false&&strpos($sheetClean,'@import')===false&&strpos($sheetClean,'tracker.invalid')===false&&strpos($sheetClean,'position:fixed')===false,'Global selectors, imports and unsafe CSS are removed.');
    newsCheck(\WebEngine\Backend\Security\NewsContent::sanitize($sheetClean)===$sheetClean,'Scoped styles and wrappers remain stable when saved, edited and rendered again.');
    $otherSheet=\WebEngine\Backend\Security\NewsContent::sanitize('<style>.announcement{color:red}</style><p class="announcement">Other article</p>');
    newsCheck(strpos($otherSheet,$scope)===false,'Different article styles cannot target each other.');
    $sheetNews=new News();$sheetNews->addNews('Styled article',$sheetArticle,'Owner',0);
    newsCheck(base64_decode($newsFixtureDb->writes[0][1][3])===$sheetClean,'Publication stores working scoped styles.');
    $newsFixtureDb->writes=[];
    $shortMethod=new ReflectionMethod(News::class,'_getShortVersion');$shortMethod->setAccessible(true);
    $shortInput=\WebEngine\Backend\Security\NewsContent::sanitize('<style>.announcement{color:#4ac7ff}</style><p class="announcement">'.str_repeat('Adventure ',40).'</p>');
    $shortArticle=$shortMethod->invoke(new News(),$shortInput);
    newsCheck(strpos($shortArticle,'<style>')!==false&&strpos($shortArticle,'color:#4ac7ff')!==false&&strpos($shortArticle,'Adventure')!==false,'Short news retains its stylesheet and visible article text.');
    $shortText=preg_replace('~<style\b[^>]*>.*?</style>~is','',$shortArticle);
    newsCheck(mb_strwidth(strip_tags($shortText),'UTF-8')<=100,'Stylesheet source does not consume the news preview text limit.');
    $cssArticle='<div style="color:#4ac7ff;background-color:rgb(10,20,30);padding:12px 20px;border:1px solid #abc;border-radius:8px;display:flex;gap:10px;position:fixed;z-index:9999;background-image:url(https://tracker.invalid);font-size:expression(alert(1))"><p style="font-size:18px;text-align:center;font-weight:700;line-height:1.5;margin-top:10px">Styled news</p></div>';
    $cssClean=\WebEngine\Backend\Security\NewsContent::sanitize($cssArticle);
    foreach(['color:#4ac7ff','background-color:rgb(10,20,30)','padding:12px 20px','border:1px solid #abc','display:flex','gap:10px','font-size:18px','text-align:center','line-height:1.5'] as $allowed)newsCheck(strpos($cssClean,$allowed)!==false,'Supported CSS is retained: '.$allowed);
    foreach(['position','z-index','background-image','url(','expression('] as $blocked)newsCheck(strpos($cssClean,$blocked)===false,'Unsafe CSS is discarded: '.$blocked);
    newsCheck(\WebEngine\Backend\Security\NewsContent::sanitize($cssClean)===$cssClean,'CSS survives the repeated publication and display sanitizers.');
    foreach(['background:url(javascript:alert(1))','color:var(--secret)','color:r\\65 d','font-size:18px!important','padding:-100px','color:/*comment*/red','behavior:url(x)','--custom:red','font-family:Arial&quot; onmouseover=&quot;alert(1)'] as $blocked){
        $clean=\WebEngine\Backend\Security\NewsContent::sanitize('<p style="'.$blocked.'">Text</p>');
        newsCheck(strpos($clean,'style=')===false,'Malformed or unsupported CSS is removed: '.$blocked);
    }
    $news=new News();newsCheck($news->addNews('Valid title',$article,'Owner',0)===true,'Actual News service accepts supported HTML publication.');
    checkSanitizedArticle(base64_decode($newsFixtureDb->writes[0][1][3]),'article insert');
    newsCheck($news->editNews(1,'Valid title',$article,'Owner',0,'2026-10-03 12:00')===true,'Actual News service accepts supported HTML updates.');
    checkSanitizedArticle(base64_decode($newsFixtureDb->writes[1][1][1]),'article update');
    $translation=new News();$translation->setId(1);$translation->setLanguage('es');$translation->setTitle('Valid title');$translation->setContent($article);$translation->addNewsTransation();
    checkSanitizedArticle(base64_decode($newsFixtureDb->writes[2][1][3]),'translation insert');
    newsCheck(file_get_contents($temporary.'/news_1_es.cache')===base64_decode($newsFixtureDb->writes[2][1][3]),'Translation cache stores the same cleaned content as its database write.');
    $translation->setContent($article);$translation->updateNewsTransation();
    checkSanitizedArticle(base64_decode($newsFixtureDb->writes[3][1][1]),'translation update');
    newsCheck(file_get_contents($temporary.'/news_1_es.cache')===base64_decode($newsFixtureDb->writes[3][1][1]),'Updated translation cache preserves the cleaned content.');
    foreach([['invalid UTF-8',"\xff"],['oversized HTML',str_repeat('x',1048577)],['invalid type',[]]] as [$label,$bad]){
        $before=count($newsFixtureDb->writes);$failed=false;
        try{$news->addNews('Valid title',$bad,'Owner',0);}catch(Exception $error){$failed=true;}
        newsCheck($failed&&count($newsFixtureDb->writes)===$before,'Invalid content fails before a database write: '.$label);
    }
    $before=count($newsFixtureDb->writes);newsCheck($news->addNews('Valid title','<script>alert(1)</script>','Owner',0)===false&&count($newsFixtureDb->writes)===$before,'A script-only article cannot publish an empty cleaned result.');

    // Previously cached articles and translated titles are cleaned while rendered.
    $GLOBALS['cachedNewsFixture']=[['news_id'=>1,'news_title'=>base64_encode('<script>old-title()</script>'),'news_author'=>'<img src=x onerror=alert(1)>','news_date'=>1,'translations'=>['es'=>base64_encode('<script>translated-title()</script>')]]];
    file_put_contents($temporary.'/news_1.cache',$article);file_put_contents($temporary.'/news_1_es.cache',$article);
    foreach(['en','es'] as $locale)foreach([[false,null],[true,null],[true,'1']] as [$short,$requested]){
        $_SESSION=['language_display'=>$locale];$_GET=['subpage'=>$requested];$GLOBALS['newsShort']=$short;
        ob_start();require $root.'/modules/news.php';$html=ob_get_clean();
        $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
        newsCheck($xpath->query('//script|//style|//svg|//iframe|//form|//input')->length===0,'Existing cached active content cannot execute in the public news page.');
        newsCheck($xpath->query('//*[@onclick or @onerror or @onload]|//img[@src="x"]')->length===0,'Existing cached event handlers and author HTML cannot execute.');
        $title=$xpath->query('//h3/a')->item(0);newsCheck($title!==null&&strpos($title->textContent,$locale==='es'?'translated-title':'old-title')!==false,'The selected cached title displays as escaped text.');
        if($requested==='1')newsCheck($xpath->query('//h2|//strong|//table|//td[@colspan="2"]')->length===4,'Full articles preserve supported HTML formatting.');
        else{
            newsCheck($xpath->query('//article[@class="mu-news-row"]')->length===1,'News index uses compact article summaries.');
            newsCheck($xpath->query('//table|//td|//img')->length===0,'News previews omit full article markup and artwork.');
        }
    }
    newsCheck(file_get_contents($temporary.'/news_1.cache')===$article&&file_get_contents($temporary.'/news_1_es.cache')===$article,'Public rendering cleans old cached content without migrating or rewriting cache files.');
    foreach(['en','es'] as $locale){
        file_put_contents($temporary.'/news_1.cache',$sheetArticle);file_put_contents($temporary.'/news_1_es.cache',$sheetArticle);
        $_SESSION=['language_display'=>$locale];$_GET=['subpage'=>'1'];$GLOBALS['newsShort']=false;
        ob_start();require $root.'/modules/news.php';$styledPage=ob_get_clean();
        newsCheck(strpos($styledPage,$sheetClean)!==false,'Public '.$locale.' article renders its scoped stylesheet and matching markup.');
        newsCheck(strpos($styledPage,'body{display:none}')===false,'Global CSS cannot hide the site during public rendering.');
        $_GET=['subpage'=>null];ob_start();require $root.'/modules/news.php';$previewPage=ob_get_clean();
        newsCheck(strpos($previewPage,'Styled update')!==false&&strpos($previewPage,'Reward details')!==false,'News index displays the styled article as readable preview text.');
        newsCheck(strpos($previewPage,'<style>')===false&&strpos($previewPage,'color:#4ac7ff')===false,'Article CSS stays out of news index previews.');
    }
}finally{foreach(glob($temporary.'/*')?:[] as $file)unlink($file);rmdir($temporary);}
echo 'PASS: '.$checks." news publication security checks. Synthetic database and isolated development caches only.\n";
