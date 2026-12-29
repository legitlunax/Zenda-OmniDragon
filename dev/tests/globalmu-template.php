<?php
declare(strict_types=1);
/** Actual GlobalMu shell/controller with owned configuration, recording services and no CMS bootstrap/SQL/HTTP. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$source=dirname(__DIR__,2);
require $source.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\PublicSite\Content;
use WebEngine\Backend\Support\RequestContext;

function gmCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$GLOBALS['gmChecks'];}
function backend(){return $GLOBALS['gmBackend'];}
function config($key,$return=false){$value=backend()->config()->legacy()[$key]??null;if($return)return $value;echo $value;}
function webengineConfigs():array{return backend()->config()->legacy();}
function isLoggedIn():bool{return !empty($GLOBALS['gmSignedIn']);}
function csrf_field():string{return '<input type="hidden" name="csrf_token" value="synthetic-csrf">';}
function canAccessAdminCP($name):bool{return false;}
function check_value($value):bool{return $value!==null&&$value!=='';}
function lang($key,$return=false){$value=$GLOBALS['lang'][$key]??$key;if($return)return $value;echo $value;}
function loadCache($name):array{
    if($name==='downloads.cache')return [['download_type'=>1,'download_title'=>'Synthetic game client','download_description'=>'A synthetic client for visual review.','download_size'=>1024,'download_link'=>'https://downloads.invalid/client.zip']];
    if($name!=='news.cache')throw new LogicException('Unexpected cache read');return gmNews(4);
}
function mconfig($key):bool{if(!in_array($key,['active','show_client_downloads','show_patch_downloads','show_tool_downloads'],true))throw new LogicException('Unexpected module setting');return true;}
function message($type,$text):void{throw new LogicException('Unexpected module message: '.$type);}
function loadConfig($name):array{
    if($name==='usercp')return [['active'=>true,'link'=>'usercp/myaccount','phrase'=>'myaccount','icon'=>'','newtab'=>false,'type'=>'internal','visibility'=>'user']];
    if($name!=='navbar')throw new LogicException('Unexpected configuration read: '.$name);
    $rows=[];foreach(['home'=>'','info'=>'info/','downloads'=>'downloads/','rankings'=>'rankings/','events'=>'events/'] as $phrase=>$route)$rows[]=['active'=>true,'type'=>'internal','link'=>$route,'phrase'=>$phrase,'visibility'=>'always','newtab'=>false,'icon'=>''];return $rows;
}
function gmNews(int $limit):array{
    if(!empty($GLOBALS['gmEmpty']))return [];
    $rows=[];for($i=1;$i<=4;++$i)$rows[]=['news_id'=>$i,'news_title'=>base64_encode('Realm update <'.$i.'>'),'news_author'=>'Editor & team','news_date'=>1792150000-$i*86400,'thumbnail'=>__PATH_TEMPLATE_IMG__.'globalmu/news-default.webp'];return array_slice($rows,0,$limit);
}
class Connection{public static function Database($name){throw new LogicException('Database access forbidden in GlobalMu fixture');}}
final class GmServices{
    public array $calls=[];
    public function get($name){$this->calls[]=$name;switch($name){
        case 'public.content':return $GLOBALS['gmContent'];
        case 'public.shell':return new class{public function read($uri,$base):array{return ['online_players'=>17,'is_homepage'=>empty($GLOBALS['gmModule'])];}};
        case 'public.ticker':return new class{public function leaders():array{return !empty($GLOBALS['gmEmpty'])?[]:[['title'=>'Levels','slug'=>'levels','name'=>'Leader <one>','guild'=>false,'fame'=>false]];}};
        case 'public.home-events':return new class{
            public function read():array{
                $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
                $definitions=!empty($GLOBALS['gmFestival'])?[['Chaos Castle','chaos'],['Blood Castle','blood'],['Devil Square','devil'],['Golden Invasion','golden'],['Kundun','kundun'],['White Wizard','wizard'],['Skeleton Invasion','skeleton'],['Red Dragon','dragon']]:[['Chaos <event>','chaos']];
                $events=[];
                if(empty($GLOBALS['gmEmpty']))foreach($definitions as $index=>$definition){
                    $running=!empty($GLOBALS['gmFestival'])&&$index===0;
                    $events[]=['name'=>$definition[0],'category'=>'event','times'=>['20:00'],'art'=>$definition[1],'icon'=>'fa-bolt','running'=>$running,'last'=>$now->modify($running?'-1 minute':'-1 day'),'next'=>$now->modify('+'.($index+2).' hours'),'active_until'=>$now->modify($running?'+4 minutes':'-1 day +5 minutes')];
                }
                return ['config'=>['timezone'=>'UTC'],'page_size'=>6,'now'=>$now,'active_seconds'=>300,'events'=>$events];
            }
        };
        case 'public.home-rankings':return new class{public function read():array{return ['groups'=>[],'limit'=>10];}};
        case 'localization.visitor':return new class{public function select(&$session,$cookies,$server,$detect,$language,$active,$base):string{return $session['language_display']??$language;}};
    }throw new LogicException('Unexpected service '.$name);}
}
final class GmBackend{
    public GmServices $catalog;private Repository $repository;
    public function __construct(Repository $repository){$this->repository=$repository;$this->catalog=new GmServices();}
    public function config():Repository{return $this->repository;}
    public function services():GmServices{return $this->catalog;}
}
require $source.'/includes/classes/class.handler.php';
final class GmHandler extends Handler{
    public function loadModule($page='news',$subpage='home'){
        gmCheck(in_array($page,['usercp','info','login','downloads'],true),'Selected route reaches module dispatch');
        if($page==='info'){
            global $custom;
            echo '<div id="gm-fixture-module">';require dirname(__DIR__,2).'/modules/info.php';echo '</div>';
        }elseif(in_array($page,['login','downloads'],true)){
            require dirname(__DIR__,2).'/modules/'.$page.'.php';
        }else echo '<section id="gm-fixture-module"><h1>Account fixture</h1></section>';
    }
}
function gmRender(string $mode,string $locale='en'):string{
    $GLOBALS['gmEmpty']=$mode==='empty';$GLOBALS['gmModule']=['page'=>'info','account'=>'usercp','login'=>'login','downloads'=>'downloads'][$mode]??'';$GLOBALS['gmSignedIn']=in_array($mode,['account','member'],true);
    $GLOBALS['gmFestival']=$mode==='festival';
    $GLOBALS['config']=webengineConfigs();$GLOBALS['lang']=[];$GLOBALS['custom']=[];$GLOBALS['tSettings']=[];
    $_SESSION=['language_display'=>$locale,'username'=>'SyntheticAccount'];$_COOKIE=[];$_POST=[];$_SERVER['REMOTE_ADDR']='192.0.2.1';
    $_GET=['page'=>$GLOBALS['gmModule']?:'news','subpage'=>$GLOBALS['gmModule']==='usercp'?'myaccount':''];$_REQUEST=$_GET;
    $_SERVER['REQUEST_URI']='/sub/'.($GLOBALS['gmModule']?($GLOBALS['gmModule'].'/'):'' );
    backend()->catalog->calls=[];RequestContext::start('globalmu.fixture','render');
    ob_start();try{(new GmHandler())->loadPage();return ob_get_contents();}finally{ob_end_clean();}
}
function gmDom(string $html):DOMXPath{$document=new DOMDocument();$previous=libxml_use_internal_errors(true);$document->loadHTML($html,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($previous);return new DOMXPath($document);}
function gmCheckout(string $view):string{
    $order=['username'=>'Synthetic <account>','product_name'=>'Synthetic package','price'=>10,'currency'=>'USD'];$token='synthetic-token';
    $shop=new class{public function formatPrice($amount,$currency):string{return $amount.' '.$currency;}};
    $settings=new class{public function sandbox():bool{return false;}};$paymentwallEmail='';$paymentwallEmailError='';
    ob_start();try{require __PATH_TEMPLATE_ROOT__.'inc/commerce/'.$view.'.php';return ob_get_contents();}finally{ob_end_clean();}
}
function gmClean(string $directory,string $owner):void{
    $resolved=realpath($directory);$root=realpath($owner);if(!$resolved||!$root||($resolved!==$root&&strpos($resolved,$root.DIRECTORY_SEPARATOR)!==0))throw new LogicException('Cleanup escaped owned fixture');
    foreach(new DirectoryIterator($directory) as $file)if(!$file->isDot()){if($file->isDir()&&!$file->isLink())gmClean($file->getPathname(),$owner);else unlink($file->getPathname());}rmdir($directory);
}
$temporary=sys_get_temp_dir().'/webengine-globalmu-'.bin2hex(random_bytes(8));mkdir($temporary.'/config/modules',0700,true);
define('access','index');define('__BASE_URL__','https://globalmu-fixture.invalid/sub/');define('__WEBENGINE_VERSION__','synthetic');
define('__PATH_TEMPLATES__',$source.'/templates/');define('__PATH_TEMPLATE_ROOT__',__PATH_TEMPLATES__.'GlobalMu/');define('__PATH_TEMPLATE__',__BASE_URL__.'templates/GlobalMu/');
define('__PATH_TEMPLATE_IMG__',__PATH_TEMPLATE__.'img/');define('__PATH_TEMPLATE_CSS__',__PATH_TEMPLATE__.'css/');define('__PATH_TEMPLATE_JS__',__PATH_TEMPLATE__.'js/');
define('__PATH_LANGUAGES__',$source.'/includes/languages/');
$gmChecks=0;
set_error_handler(static function($severity,$message,$file,$line):void{if(error_reporting()&$severity)throw new ErrorException($message,0,$severity,$file,$line);});
try{
    $repository=new Repository($temporary.'/config');
    $repository->save('webengine',['server_name'=>'Synthetic Realm']);$gmBackend=new GmBackend($repository);
    $settings=Content::defaults();$settings['news_limit']=2;$settings['cards']=['guilds_panel','vip','vote','support','calendar','rankings_system'];
    $settings['promotions']=[['locale'=>'en','area'=>'hero_heading','text'=>'Forge your <legend>'],['locale'=>'en','area'=>'hero_text','text'=>'A realm shaped by administrators & players.'],['locale'=>'en','area'=>'systems_title','text'=>'Chosen systems'],['locale'=>'en','area'=>'footer_tag','text'=>'Custom footer tagline'],['locale'=>'en','area'=>'community_heading','text'=>'Our community']];
    $settings['commands']=[['command'=>'/fixture','en'=>'Configured command description','es'=>'Comando configurado','pt'=>'Comando configurado']];
    $repository->save('webengine',['website_template'=>'similar','server_name'=>'Synthetic Realm','server_info_season'=>'Season fixture','server_info_exp'=>'75x','server_info_drop'=>'37%','maximum_online'=>250,'language_default'=>'en','language_switch_active'=>true,'language_auto_detect'=>false,'template_color_scheme'=>'gold','website_title'=>'Synthetic Realm | MU Online','website_meta_description'=>'Synthetic realm description','social_link_discord'=>'https://community.invalid/invite','public_content'=>Content::validate($settings)]);
    $rawHash=hash_file('sha256',$temporary.'/config/webengine.json');
    $gmBackend=new GmBackend($repository);$gmContent=new Content($repository,$source,'gmNews');
    gmCheck($repository->legacy()['website_template']==='GlobalMu'&&$repository->json('webengine')['website_template']==='similar','Old Similar selection resolves to GlobalMu while stored configuration stays unchanged');
    gmCheck(!is_dir($source.'/templates/similar')&&is_file(__PATH_TEMPLATE_ROOT__.'index.php'),'Only the merged GlobalMu template remains installed');
    foreach(['home','empty','member','festival','page','account'] as $mode)foreach(['en','es','pt'] as $locale){
        $html=gmRender($mode,$locale);$xpath=gmDom($html);
        gmCheck($xpath->query('/html')->item(0)->getAttribute('lang')===$locale,'Shell language: '.$mode.' '.$locale);
        gmCheck($xpath->query('//body[contains(@class,"globalmu-body")]')->length===1&&$xpath->query('//main[@id="content"]')->length===1,'GlobalMu shell and main landmark render once: '.$mode);
        gmCheck(strpos($html,'templates/similar/')===false&&strpos($html,'globalmuar.com')===false&&strpos($html,'GlobalMu/GlobalMu')===false,'Runtime contains no retired template, captured host or mirror paths');
        gmCheck($xpath->query('//link[contains(@href,"globalmu.css?v=")]')->length===1,'Merged stylesheet loads with cache version');
        $calls=backend()->catalog->calls;
        gmCheck(in_array('public.content',$calls,true)&&in_array('public.shell',$calls,true)&&in_array('public.ticker',$calls,true),'Handler prepares content, shell and ticker for GlobalMu');
        $home=in_array($mode,['home','empty','member','festival'],true);
        gmCheck(in_array('public.home-events',$calls,true)===$home,'Only home routes resolve event data');
        gmCheck($xpath->query('//section[@class="gm-hero"]')->length===($home?1:0),'Hero belongs to the homepage only');
        if($home){
            gmCheck($xpath->query('//a[contains(@class,"gb-news-story")]')->length===($mode==='empty'?0:2),'Configured homepage news count and empty state');
            $rendered=[];foreach($xpath->query('//a[contains(concat(" ",normalize-space(@class)," ")," gb-system-card ")]') as $node)foreach($settings['cards'] as $key)if(strpos($node->getAttribute('class'),'gb-system-'.$key)!==false)$rendered[]=$key;
            gmCheck($rendered===$settings['cards'],'Saved cards render once in their saved order');
            gmCheck(strpos($html,'17 / 250')!==false&&strpos($html,'75x')!==false&&strpos($html,'37%')!==false,'Hero uses real prepared counters and configured rates');
            gmCheck($xpath->query('//nav[@data-gm-hub-nav]/a')->length===4,'Home has one local destination for each configured hub section');
            gmCheck($xpath->query('//link[contains(@href,"globalmu-hub.css?v=")]')->length===1&&$xpath->query('//script[contains(@src,"globalmu-hub.js?v=")]')->length===1,'Hub assets load once on home routes');
            foreach($xpath->query('//nav[@data-gm-hub-nav]/a') as $anchor)gmCheck($xpath->query('//*[@id="'.substr($anchor->getAttribute('href'),1).'"]')->length===1,'Every home dock anchor has exactly one destination');
            $steps=$xpath->query('//nav[contains(@class,"gb-new-player-links")]/a');
            gmCheck($steps->length===3&&strpos($steps->item(0)->getAttribute('href'),$mode==='member'?'usercp/myaccount/':'register/')!==false,'The journey starts at the current visitor account destination');
            gmCheck($xpath->query('//*[@id="gm-realm-community"]//img[contains(@src,"citadel-fellowship-v1.webp")]')->length===1,'Community uses original local fellowship artwork');
            gmCheck($xpath->query('//*[@data-gm-clock and @data-zone="UTC"]')->length===1,'Realm clock receives the configured event timezone and server epoch');
            if($mode==='festival')gmCheck($xpath->query('//*[@data-event-key]')->length===8&&$xpath->query('//nav[contains(@class,"gb-events-pager")]')->length===1,'Busy schedule preserves all configured encounter cards and its existing pager');
            if($locale==='en')gmCheck(strpos($html,'Forge your &lt;legend&gt;')!==false&&strpos($html,'administrators &amp; players.')!==false&&strpos($html,'Custom footer tagline')!==false,'Admin hero and footer promotions are escaped and rendered');
        }else{
            gmCheck($xpath->query('//link[contains(@href,"globalmu-hub.css")] | //script[contains(@src,"globalmu-hub.js")]')->length===0,'Hub assets stay off account and information routes');
            gmCheck($xpath->query('//*[@id="gm-fixture-module"]')->length===1,'Full-width module renders without missing sidebar includes');
            if($mode==='page'){
                gmCheck(strpos($html,'/fixture')!==false&&strpos($html,$locale==='en'?'Configured command description':'Comando configurado')!==false,'Actual information module uses configured commands and locale descriptions');
                gmCheck($xpath->query('//link[starts-with(@href,"'.__PATH_TEMPLATE_CSS__.'components/info.css?v=")]')->length===1,'Information component stylesheet loads once from the selected template and subfolder base URL');
                gmCheck($xpath->query('//*[@data-zi-tab]')->length===6&&$xpath->query('//*[@data-zi-panel]')->length===6,'Information page keeps all six configured tab panels');
            }
        }
        $ids=[];foreach($xpath->query('//*[@id]') as $node){gmCheck(!isset($ids[$node->getAttribute('id')]),'No duplicate IDs');$ids[$node->getAttribute('id')]=true;}
    }
    gmCheck(hash_file('sha256',$temporary.'/config/webengine.json')===$rawHash,'Rendering and alias resolution do not write configuration');
    $savedFixture=$repository->json('webengine');$quietContent=$settings;$quietContent['cards']=[];
    $repository->patchLegacy(['social_link_discord'=>'','public_content'=>Content::validate($quietContent)]);
    $quiet=gmDom(gmRender('empty'));
    gmCheck($quiet->query('//nav[@data-gm-hub-nav]/a')->length===2&&$quiet->query('//*[@id="gm-realm-community" or @id="gm-realm-systems"]')->length===0,'Hidden systems and an absent community invitation produce no dead hub destinations');
    $repository->save('webengine',$savedFixture);
    $repository->patchLegacy(['website_template'=>'GlobalMu']);gmCheck($repository->json('webengine')['website_template']==='GlobalMu','Saving the merged theme persists its canonical name');
    foreach(['inc/commerce/checkout.php','inc/item-market.php','inc/character-market.php','inc/workshop.php','inc/workshop/item-card.php','css/workshop.css','js/workshop.js','css/components/info.css','css/components/usercp-myaccount.css'] as $file)gmCheck(is_file(__PATH_TEMPLATE_ROOT__.$file),'Merged theme retains functional feature asset '.$file);
    foreach(['paymentwall-email','xsolla-checkout'] as $view){$checkout=gmCheckout($view);$checkoutDom=gmDom($checkout);
        gmCheck($checkoutDom->query('//link[starts-with(@href,"'.__PATH_TEMPLATE_CSS__.'")]')->length===2&&strpos($checkout,'templates/default/')===false,'Checkout styles and scheme belong to GlobalMu: '.$view);
        gmCheck($checkoutDom->query('//html[@data-theme-color="gold"]')->length===1&&$checkoutDom->query('//script[contains(@src,"preferences.js?v=") and @data-scope="/sub/"]')->length===1,'Standalone checkout honors the configured scheme and visitor preference scope: '.$view);
        gmCheck(strpos($checkout,'Synthetic &lt;account&gt;')!==false&&$checkoutDom->query('//input[@name="csrf_token"]')->length===1,'Checkout keeps escaped account identity and CSRF: '.$view);
    }
    $mode=($argv[1]??'')==='--preview'?($argv[2]??'home'):null;
    if($mode!==null){if(!in_array($mode,['home','empty','member','festival','page','account','login','downloads','xsolla','paymentwall'],true))throw new InvalidArgumentException('Unknown synthetic preview mode');$html=in_array($mode,['xsolla','paymentwall'],true)?gmCheckout($mode==='xsolla'?'xsolla-checkout':'paymentwall-email'):gmRender($mode,$argv[3]??'en');$html=str_replace('<head>','<head><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src \'self\' data:; font-src \'self\' data:; style-src \'self\' \'unsafe-inline\'; script-src \'self\' \'unsafe-inline\'; connect-src \'none\'; form-action \'none\'; base-uri \'none\'">',$html);echo str_replace(__BASE_URL__,'/',$html);}
    else echo 'PASS: '.$gmChecks.' GlobalMu alias/controller/view checks. Owned configuration only; no CMS bootstrap, HTTP or SQL.'.PHP_EOL;
}finally{restore_error_handler();gmClean($temporary,$temporary);}
