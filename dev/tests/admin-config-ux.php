<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Isolated AdminCP configuration checks; all configuration and database writes are faked. */
$root=dirname(__DIR__,2);
define('access','admincp');
define('__BASE_URL__','https://fixture.example.test/');
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/admincp/inc/configuration.php';
$checks=0;
function cfgCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function cfgThrows(callable $call,string $message):void{try{$call();}catch(DomainException $error){cfgCheck(true,$message);return;}throw new RuntimeException('FAIL: '.$message);}
final class AdminConfigMemory
{
    public array $data;public int $writes=0;
    public function __construct(array $data){$this->data=$data;}
    public function json(string $name):array{return $this->data[$name]??[];}
    public function forget(?string $name=null):void{}
    public function revision():string{return \WebEngine\Backend\Config\Repository::revisionOf($this->json('webengine'));}
    public function legacy():array{return $this->json('webengine');}
    public function xml(string $name):array{return ['active'=>'1'];}
    public function update(string $name,callable $change):array{$new=$change($this->json($name));$this->data[$name]=$new;$this->writes++;return $new;}
    public function patchLegacy(array $values,?string $revision=null):void{$this->update('webengine',static function($old)use($values,$revision){if($revision!==null)\WebEngine\Backend\Config\Repository::assertRevision($old,$revision);return array_replace($old,$values);});}
}
function backend(){return new class{public function config(){return $GLOBALS['cfgRepo'];}public function services(){return $this;}public function get($id){if($id!=='public.content')throw new RuntimeException('Unexpected service');return new class {public function settings(){return \WebEngine\Backend\PublicSite\Content::defaults();}};}};}
function config($name,$return=true){return $GLOBALS['cfgRepo']->legacy()[$name]??null;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-csrf">';}
function csrf_validate(){return ($_POST['csrf_token']??null)==='fixture-csrf';}
function message($type,$text){echo '<div class="alert alert-'.admincfg_escape($type).'">'.$text.'</div>';}
function admincp_base($module=''){return 'admin/?module='.$module;}
class dB
{
    public bool $dead;
    public function __construct(...$arguments){$GLOBALS['cfgConnections'][]=$arguments;$this->dead=$GLOBALS['cfgFailConnection']??false;}
}
class Connection
{
    public static function Database($name){return new class{public function query_fetch($sql){$GLOBALS['cfgMetadataQueries'][]=$sql;return [['name'=>'FixtureGame'],['name'=>'FixtureAccounts'],['name'=>'OtherGame']];}};}
}
$runtime=__DIR__.'/runtime-admin-config-'.bin2hex(random_bytes(5));
$files=[
    'templates/default/index.php'=>'<?php',
    'templates/alternate/index.php'=>'<?php',
    'templates/GlobalMu/index.php'=>'<?php',
    'templates/default/img/icons/account.png'=>'fixture',
    'templates/default/img/icons/usercp_default.png'=>'fixture',
    'languages/en/language.php'=>"<?php \$lang=['menu_txt_1'=>'Home','menu_txt_24'=>'Events','menu_txt_lottery'=>'Lottery','usercp_menu_txt_1'=>'My Account','character_menu_title'=>'Character panel'];",
    'languages/es/language.php'=>'<?php',
    'languages/pt/language.php'=>'<?php',
    'modules/events.php'=>'<?php',
    'modules/lottery.php'=>'<?php',
    'modules/newrankings.php'=>'<?php',
    'modules/usercp/myaccount.php'=>'<?php',
    'modules/usercp/character.php'=>'<?php',
    'admin/modules/mconfig/fixture_extension.php'=>"<?php echo 'SAFE_INSTALLED_MODULE';",
    'admin/modules/events.php'=>'<?php',
];
mkdir($runtime,0700,true);
foreach($files as $relative=>$content){$path=$runtime.'/'.$relative;if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,$content);}
mkdir($runtime.'/templates/incomplete',0700,true);mkdir($runtime.'/languages/incomplete',0700,true);
define('__PATH_TEMPLATES__',$runtime.'/templates/');
define('__PATH_LANGUAGES__',$runtime.'/languages/');
define('__PATH_MODULES__',$runtime.'/modules/');
define('__PATH_ADMINCP_MODULES__',$runtime.'/admin/modules/');
$GLOBALS['cfgFixture']=[
    'webengine'=>[
        'system_active'=>true,'website_template'=>'default','language_default'=>'en','language_switch_active'=>true,'server_files'=>'xteam',
        'maintenance_page'=>'https://example.test/maintenance','server_name'=>'Fixture MU','website_title'=>'Fixture title',
        'website_meta_description'=>'Fixture description','website_meta_keywords'=>'MU, game','website_forum_link'=>'',
        'social_link_facebook'=>'','social_link_instagram'=>'','social_link_discord'=>'','server_info_season'=>'Season 6',
        'server_info_exp'=>'100x','server_info_masterexp'=>'50x','server_info_drop'=>'30%','maximum_online'=>'300','color_template'=>'#a70f00',
        'ip_game_server'=>'localhost','port_game_server'=>'55901','username_min_len'=>'4','username_max_len'=>'10','password_min_len'=>'4','password_max_len'=>'10',
        'player_profiles'=>true,'guild_profiles'=>true,'plugins_system_enable'=>true,'ip_block_system_enable'=>true,'cron_api'=>true,
        'cron_api_key'=>'fixture-hidden-cron-secret','error_reporting'=>false,'language_debug'=>false,
        'SQL_DB_HOST'=>'localhost','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'FixtureGame','SQL_DB_2_NAME'=>'FixtureAccounts','SQL_DB_USER'=>'fixture',
        'SQL_DB_PASS'=>'fixture-hidden-db-secret','SQL_USE_2_DB'=>true,'SQL_PDO_DRIVER'=>'3','SQL_ENABLE_MD5'=>false,
        'admins'=>['owner'=>100,'moderator'=>1,'custom'=>73],
    ],
    'navbar'=>[
        ['active'=>true,'type'=>'internal','phrase'=>'menu_txt_1','icon'=>'<i class="fas fa-home"></i>','link'=>'','visibility'=>'always','newtab'=>false,'order'=>10,'plugin_metadata'=>'preserve-me'],
        ['active'=>true,'type'=>'external','phrase'=>'menu_txt_24','icon'=>'<i class="fa-solid fa-calendar-days"></i>','link'=>'https://example.test/community?x=1&y=2','visibility'=>'always','newtab'=>true,'order'=>20],
    ],
    'usercp'=>[
        ['active'=>true,'type'=>'internal','phrase'=>'usercp_menu_txt_1','icon'=>'account.png','link'=>'usercp/myaccount','visibility'=>'user','newtab'=>false,'order'=>10],
        ['active'=>false,'type'=>'internal','phrase'=>'custom_phrase','icon'=>'fa-solid fa-gift','link'=>'usercp/custom-service?mode=fast','visibility'=>'user','newtab'=>false,'order'=>20],
    ],
];
function cfgRender(string $module,array $get=[],array $post=[],?array $data=null):array
{
    global $root;$GLOBALS['cfgRepo']=new AdminConfigMemory($data??$GLOBALS['cfgFixture']);$GLOBALS['cfgConnections']=[];
    $_GET=$get;$_POST=$post;$_SESSION=['username'=>'owner'];$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    $webengine=['file_compatibility'=>['xteam'=>['name'=>'XTeam / MuEmu'],'igcn'=>['name'=>'IGCN']]];
    ob_start();include $root.'/admincp/modules/'.$module.'.php';$html=ob_get_clean();
    return [$html,$GLOBALS['cfgRepo']];
}
function cfgDom(string $html):DOMXPath
{
    $document=new DOMDocument();$prior=libxml_use_internal_errors(true);$document->loadHTML('<?xml encoding="UTF-8"><main>'.$html.'</main>');libxml_clear_errors();libxml_use_internal_errors($prior);return new DOMXPath($document);
}
function cfgPost(string $html,int $index=0):array
{
    $xpath=cfgDom($html);$form=$xpath->query('//form')->item($index);$post=[];
    foreach($xpath->query('.//input|.//select|.//textarea',$form) as $control){$name=$control->getAttribute('name');if($name==='')continue;
        if($control->tagName==='select'){$options=$xpath->query('./option[@selected]',$control);$selected=$options->length?$options->item(0):$xpath->query('./option',$control)->item(0);$post[$name]=$selected?$selected->getAttribute('value'):'';}
        elseif($control->tagName==='textarea')$post[$name]=$control->textContent;else $post[$name]=$control->getAttribute('value');
    }return $post;
}
try{
    cfgCheck(admincfg_integer('0','Order',0,100)===0,'Zero remains a valid menu order.');
    cfgCheck(admincfg_integer('65535','Port',1,65535)===65535,'Port upper bound is accepted.');
    foreach(['1.5','-1','65536','1e3',[],true] as $bad)cfgThrows(static function()use($bad){admincfg_integer($bad,'Port',1,65535);},'Invalid port is rejected.');
    foreach(['javascript:alert(1)','data:text/html,test','//example.test','https://user:password@example.test/',"https://example.test/\r\nx",[]] as $bad)cfgThrows(static function()use($bad){admincfg_url($bad,'URL',true);},'Unsafe external URL is rejected.');
    cfgCheck(admincfg_url('http://localhost/site','URL',true)==='http://localhost/site','Local HTTP URLs remain supported.');
    cfgCheck(admincfg_url('https://example.test/?x=1&y=2','URL')==='https://example.test/?x=1&y=2','Safe URL query is retained.');
    foreach(['../config','/admin','//example.test','https://example.test','%2e%2e/config','usercp\\myaccount',[]] as $bad)cfgThrows(static function()use($bad){admincfg_internal_link($bad);},'Unsafe internal path is rejected.');
    cfgCheck(admincfg_internal_link('usercp/custom-service?mode=fast#section')==='usercp/custom-service?mode=fast#section','Custom safe internal paths are retained.');
    foreach(['<img src=x onerror=alert(1)>','<i onclick="x" class="fas fa-home"></i>','<i class="fas fa-home"></i><script>x</script>'] as $bad)cfgThrows(static function()use($bad){admincfg_menu_icon($bad,'navbar');},'Executable menu icon markup is rejected.');
    cfgCheck(admincfg_menu_icon('fas fa-home','navbar')==='<i class="fas fa-home"></i>','Icon classes become safe navbar markup.');
    cfgCheck(admincfg_menu_icon('account.png','usercp')==='account.png','Existing template image icons stay supported.');
    cfgCheck(admincfg_secret('','original','Password')==='original','Empty secret preserves the existing value.');
    cfgThrows(static function(){admincfg_secret([],'original','Password');},'Array secrets are rejected.');
    $secrets=['secret'=>['type'=>'secret','label'=>'Password']];
    cfgCheck(admincfg_validate($secrets,['secret'=>'','secret_clear'=>'1'],['secret'=>'original'])['secret']==='','Explicit secret clearing is supported.');
    cfgThrows(static function()use($secrets){admincfg_validate($secrets,['secret'=>[],'secret_clear'=>'1']);},'Clearing does not bypass secret scalar validation.');
    $choice=['mode'=>['type'=>'choice','choices'=>['one'=>'One'],'allow_saved'=>true]];
    cfgCheck(admincfg_validate($choice,['mode'=>'custom'],['mode'=>'custom'])['mode']==='custom','An unchanged custom saved choice remains valid.');
    cfgThrows(static function()use($choice){admincfg_validate($choice,['mode'=>'unknown'],['mode'=>'custom']);},'Unknown newly submitted choice is rejected.');
    $escaped=admincfg_select('name" onclick="x',['<script>'=>'<b>Label</b>'],'<script>');
    cfgCheck(strpos($escaped,'<script>')===false&&strpos($escaped,'<b>Label</b>')===false,'Select names, values and labels are escaped.');
    $admins=['owner'=>100,'moderator'=>1,'custom'=>73];
    cfgCheck(admincfg_admin_accounts(['moderator'=>'0'],$admins,'owner')===['owner'=>100,'custom'=>73],'Explicit removal preserves other administrator levels.');
    cfgCheck(admincfg_admin_accounts([],$admins,'owner')===$admins,'Omitted accounts are preserved.');
    foreach([['owner'=>'0'],['owner'=>'50']] as $change)cfgThrows(static function()use($change,$admins){admincfg_admin_accounts($change,$admins,'owner');},'Owner cannot accidentally remove or downgrade their own access.');
    cfgThrows(static function()use($admins){admincfg_admin_accounts([],$admins,'owner','Owner','50');},'Duplicate usernames differing only in case are rejected.');
    cfgThrows(static function()use($admins){admincfg_admin_accounts([],$admins,'owner','bad/name','50');},'Invalid new administrator username is rejected.');
    cfgThrows(static function()use($admins){admincfg_admin_accounts([],$admins,'owner','newadmin','0');},'New administrator cannot have removal level zero.');
    cfgThrows(static function(){admincfg_admin_accounts([],['owner'=>73],'owner','newadmin','100');},'Adding a higher-level owner cannot silently remove current owner access.');
    cfgCheck(admincfg_admin_accounts(['owner'=>'100'],['owner'=>73],'owner','newadmin','100')===['owner'=>100,'newadmin'=>100],'Existing custom owner can explicitly retain ownership when adding a higher-level owner.');
    foreach(['navbar','usercp','website_settings','connection_settings','admincp_access'] as $module){
        [$html,$repo]=cfgRender($module);$xpath=cfgDom($html);
        cfgCheck($repo->writes===0,'Reading '.$module.' does not save configuration.');
        cfgCheck($xpath->query('//form[@method="post"]')->length>0,$module.' has a POST form.');
        foreach($xpath->query('//form[@method="post"]') as $form)cfgCheck($xpath->query('.//input[@name="csrf_token"]',$form)->length===1,$module.' form carries exactly one CSRF token.');
        cfgCheck(strpos($html,'fixture-hidden-db-secret')===false&&strpos($html,'fixture-hidden-cron-secret')===false,$module.' hides stored secrets.');
    }
    [$html,$repo]=cfgRender('navbar',['delete'=>'0']);$xpath=cfgDom($html);
    cfgCheck($repo->writes===0&&count($repo->json('navbar'))===2,'GET delete cannot mutate navigation.');
    cfgCheck($xpath->query('//select[contains(@name,"phrase")]/option[contains(.,"Home")]')->length>0,'Menu phrase selector shows readable translated labels.');
    cfgCheck($xpath->query('//select[@name="page"]/option[@value="events"]')->length>0,'Menu page selector discovers installed events page.');
    cfgCheck($xpath->query('//select[@name="page"]/option[@value="lottery"]')->length>0,'Navbar page selector discovers standalone Lottery.');
    cfgCheck($xpath->query('//select[@name="phrase"]/option[@value="menu_txt_lottery"]')->length>0,'Navbar offers the translated Lottery label.');
    cfgCheck(strpos($html,'fa-solid fa-ticket')!==false,'Navbar offers the Lottery ticket icon.');
    $lotteryEntry=admincfg_menu_element(['type'=>'internal','page'=>'lottery','phrase'=>'menu_txt_lottery','icon'=>'fa-solid fa-ticket','visibility'=>'user','active'=>'1','newtab'=>'0','order'=>'60','group'=>'extras'],'navbar');
    cfgCheck($lotteryEntry['link']==='lottery'&&$lotteryEntry['group']==='extras'&&$lotteryEntry['visibility']==='user','Lottery is configurable as a signed-in Navbar Extras entry.');
    cfgCheck($xpath->query('//a[contains(@href,"delete=")]')->length===0,'Menu deletion is offered only as a POST button.');
    $ids=[];foreach($xpath->query('//*[@id]') as $element)$ids[]=$element->getAttribute('id');
    cfgCheck(count($ids)===count(array_unique($ids)),'Menu card controls use unique IDs.');
    $home=cfgPost($html);$home['action']='save';[$after,$repo]=cfgRender('navbar',[],$home);
    cfgCheck($repo->writes===1&&$repo->json('navbar')[0]['link']==='','Home entry with ID zero saves correctly.');
    cfgCheck($repo->json('navbar')[0]['plugin_metadata']==='preserve-me','Menu save preserves existing extension metadata.');
    $bad=$home;$bad['type']='external';$bad['external_url']='javascript:alert(1)';[, $repo]=cfgRender('navbar',[],$bad);
    cfgCheck($repo->writes===0,'Unsafe external menu URL is rejected before saving.');
    $bad=$home;$bad['csrf_token']='invalid';[, $repo]=cfgRender('navbar',[],$bad);cfgCheck($repo->writes===0,'Invalid CSRF prevents menu saves.');
    [, $repo]=cfgRender('navbar',[],['csrf_token'=>'fixture-csrf','action'=>'delete','id'=>'0']);cfgCheck($repo->writes===1&&count($repo->json('navbar'))===1&&isset($repo->json('navbar')[1]),'POST deletion preserves remaining stable entry IDs.');
    // Every navigation entry owns a server side neon tone and a menu group chosen by the administrator.
    cfgCheck($xpath->query('//select[@name="glow"]')->length>0,'Menu editor offers the glow colour selector.');
    cfgCheck($xpath->query('//select[@name="group"]')->length>0,'Menu editor offers the menu group selector.');
    $glowPalette=\WebEngine\Backend\PublicSite\Presentation::instance()->navbarGlow()['palette'];
    cfgCheck($glowPalette!==[]&&array_keys(admincfg_glow_choices())===array_merge([''],$glowPalette),'Glow choices follow the configured server palette and keep the automatic tone.');
    cfgThrows(static function(){admincfg_glow_color('red');},'An invalid glow colour is rejected.');
    cfgCheck(admincfg_glow_color('#A78BFA')==='#a78bfa','The chosen glow colour is kept.');
    cfgCheck(admincfg_glow_color('')===''&&admincfg_glow_color('', '#4ac7ff')==='#4ac7ff','An automatic glow keeps the stored tone.');
    $glowEntry=$home;$glowEntry['glow']='#a78bfa';$glowEntry['group']='extras';[, $repo]=cfgRender('navbar',[],$glowEntry);
    cfgCheck(($repo->json('navbar')[0]['glow']??'')==='#a78bfa'&&($repo->json('navbar')[0]['group']??'')==='extras','Menu save stores the administrator glow colour and menu group.');
    [$html]=cfgRender('usercp');$custom=cfgPost($html,1);$custom['action']='save';[, $repo]=cfgRender('usercp',[],$custom);
    cfgCheck($repo->json('usercp')[1]['link']==='usercp/custom-service?mode=fast'&&$repo->json('usercp')[1]['icon']==='fa-solid fa-gift','Unchanged custom account links and icons survive a save.');
    [$canonical]=cfgRender('navbar',['menu'=>'usercp']);[$alias]=cfgRender('usercp',['menu'=>'navbar']);
    [$publicMenuFixture]=cfgRender('navbar');
    $GLOBALS['menuWorkspaceBrowserFixtures']=['navbar'=>$publicMenuFixture,'usercp'=>$canonical];
    cfgCheck($canonical===$alias,'Account Panel alias forces the same canonical editor despite query override.');
    $menuDom=cfgDom($canonical);
    cfgCheck($menuDom->query('//nav[@aria-label="Menu configuration"]/a')->length===2,'One workspace offers both menu destinations.');
    cfgCheck($menuDom->query('//select[@name="group" or @name="glow"]')->length===0,'Account panel does not acquire public-only menu fields.');
    cfgCheck($menuDom->query('//form[not(contains(@action,"module=navbar") and contains(@action,"menu=usercp"))]')->length===0,'All account-menu forms POST to the canonical selected destination.');
    $save=cfgPost($canonical,1);$save['action']='save';
    [, $repo]=cfgRender('navbar',['menu'=>'usercp'],$save);
    cfgCheck($repo->writes===1&&$repo->json('navbar')===$GLOBALS['cfgFixture']['navbar'],'Canonical account save never changes public navigation.');
    cfgCheck($repo->json('usercp')[1]['link']==='usercp/custom-service?mode=fast','Canonical account save preserves custom destinations.');
    $save['csrf_token']='bad';[, $repo]=cfgRender('navbar',['menu'=>'usercp'],$save);
    cfgCheck($repo->writes===0,'Canonical account-menu writes retain CSRF rejection.');
    foreach([[], '../navbar', 'unknown'] as $badMenu) {
        http_response_code(200);[, $repo]=cfgRender('navbar',['menu'=>$badMenu],$home);
        cfgCheck(http_response_code()===400&&$repo->writes===0,'Malformed menu selector fails before configuration writes.');
    }
    foreach(['moderator','custom','missing'] as $actor) {
        $GLOBALS['cfgRepo']=new AdminConfigMemory($GLOBALS['cfgFixture']);
        $_SESSION=['username'=>$actor];$_GET=['menu'=>'usercp'];$_POST=$home;$_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
        ob_start();require $root.'/admincp/modules/navbar.php';$denied=ob_get_clean();
        cfgCheck(http_response_code()===403&&$GLOBALS['cfgRepo']->writes===0&&strpos($denied,'<form')===false,'Lower-role direct canonical entry rejects before menu resolution: '.$actor);
    }
    http_response_code(200);
    [$html]=cfgRender('website_settings');$xpath=cfgDom($html);
    cfgCheck($xpath->query('//form[contains(@class,"public-content-editor")]')->length===0,'Public content is removed from the Website Settings form.');
    cfgCheck($xpath->query('//a[contains(@href,"config=publiccontent")]')->length===1,'Website Settings links to the dedicated Module settings panel.');
    $paletteIds=array_column(\WebEngine\Backend\PublicSite\Palettes::all(),'id');$renderedPalettes=[];
    foreach($xpath->query('//select[@name="template_color_scheme"]/option') as $option)$renderedPalettes[]=$option->getAttribute('value');
    cfgCheck($renderedPalettes===$paletteIds,'Default scheme offers exactly the public website palettes.');
    cfgCheck($xpath->query('//select[@name="template_color_scheme"]/option[@value="blue" and @selected]')->length===1,'Older configurations default to blue instead of their unused legacy hex accent.');
    cfgCheck($xpath->query('//input[@name="color_template"]')->length===0,'The obsolete raw accent picker is replaced by color schemes.');
    $palettePost=cfgPost($html);$palettePost['template_color_scheme']='gold';[, $paletteRepo]=cfgRender('website_settings',[],$palettePost);
    cfgCheck($paletteRepo->writes===1&&$paletteRepo->legacy()['template_color_scheme']==='gold','The selected color scheme persists through the actual settings form.');
    $palettePost['template_color_scheme']='invalid-scheme';[, $paletteRepo]=cfgRender('website_settings',[],$palettePost);cfgCheck($paletteRepo->writes===0,'Unknown color schemes are rejected without saving.');
    cfgCheck($xpath->query('//select[@name="website_template"]/option')->length===3,'Template selector lists complete installed templates only.');
    cfgCheck($xpath->query('//select[@name="website_template"]/option[@value="GlobalMu"]')->length===1,'The merged GlobalMu template is discoverable in Website Settings.');
    $globalMuPost=cfgPost($html);$globalMuPost['website_template']='GlobalMu';[, $globalMuRepo]=cfgRender('website_settings',[],$globalMuPost);
    cfgCheck($globalMuRepo->writes===1&&$globalMuRepo->legacy()['website_template']==='GlobalMu','The actual Website Settings form accepts and saves GlobalMu.');
    cfgCheck($xpath->query('//select[@name="language_default"]/option')->length===3,'Language selector lists installed language folders only.');
    cfgCheck($xpath->query('//select[@name="server_files"]')->length===0,'Server Mode is not editable from Website Settings.');
    cfgCheck($xpath->query('//a[contains(@href,"module=backend#server-mode")]')->length===1,'Website Settings links to Backend Server Mode.');
    $website=cfgPost($html);$website['website_template']='alternate';$website['maximum_online']='';[, $repo]=cfgRender('website_settings',[],$website);
    cfgCheck($repo->writes===1&&$repo->legacy()['website_template']==='alternate'&&$repo->legacy()['maximum_online']==='','Valid typed website settings save and optional capacity may be blank.');
    cfgCheck($repo->legacy()['cron_api_key']==='fixture-hidden-cron-secret','Website settings do not overwrite a blank secret.');
    $bad=$website;$bad['username_min_len']='10';$bad['username_max_len']='4';[$badHtml,$repo]=cfgRender('website_settings',[],$bad);
    cfgCheck($repo->writes===0&&cfgDom($badHtml)->query('//form[contains(@class,"website-settings-form")]')->length===1,'Invalid account length range preserves configuration and retry form.');
    $bad=$website;$bad['website_template']='../../includes';[, $repo]=cfgRender('website_settings',[],$bad);cfgCheck($repo->writes===0,'Template traversal is rejected.');
    [$html]=cfgRender('connection_settings');$connection=cfgPost($html);$xpath=cfgDom($html);
    cfgCheck($xpath->query('//select[@name="SQL_DB_NAME"]/option[@value="OtherGame"]')->length===1,'Database selector offers read-only discovered databases.');
    cfgCheck($xpath->query('//input[@name="SQL_DB_PASS" and @type="password" and @value=""]')->length===1,'Database password is hidden and never populated.');
    [, $repo]=cfgRender('connection_settings',[],$connection);
    cfgCheck($repo->writes===1&&count($GLOBALS['cfgConnections'])===2,'Both configured databases are checked before saving.');
    cfgCheck($repo->legacy()['SQL_DB_PASS']==='fixture-hidden-db-secret','Blank database password preserves current credential.');
    cfgCheck($xpath->query('//select[@name="SQL_PASSWORD_ENCRYPTION"]/option')->length===4,'All official game password formats are selectable.');
    cfgCheck($xpath->query('//input[@name="SQL_SHA256_SALT" and @type="password" and @value=""]')->length===1,'Game password salt is hidden and never populated.');
    $saltFixture=$GLOBALS['cfgFixture'];$saltFixture['webengine']['SQL_PASSWORD_ENCRYPTION']='sha256';$saltFixture['webengine']['SQL_SHA256_SALT']='fixture-hidden-game-salt';
    $saltPost=$connection;$saltPost['SQL_PASSWORD_ENCRYPTION']='sha256';$saltPost['SQL_SHA256_SALT']='';
    [$saltHtml,$repo]=cfgRender('connection_settings',[],$saltPost,$saltFixture);
    cfgCheck($repo->writes===1&&$repo->legacy()['SQL_SHA256_SALT']==='fixture-hidden-game-salt'&&strpos($saltHtml,'fixture-hidden-game-salt')===false,'Blank salt preserves its hidden existing value.');
    [, $repo]=cfgRender('connection_settings',[],$saltPost);cfgCheck($repo->writes===0&&count($GLOBALS['cfgConnections'])===0,'Missing SHA256 salt rejects changes before checking connections.');
    $saltPost['SQL_PASSWORD_ENCRYPTION']='bcrypt';[, $repo]=cfgRender('connection_settings',[],$saltPost);cfgCheck($repo->writes===0,'Unknown password format never saves.');
    $missingSaltFixture=$saltFixture;unset($missingSaltFixture['webengine']['SQL_SHA256_SALT']);[$missingSaltHtml]=cfgRender('connection_settings',[],[],$missingSaltFixture);
    cfgCheck(cfgDom($missingSaltHtml)->query('//form//input[@name="SQL_SHA256_SALT"]')->length===1,'Missing salt can be repaired through the connection form.');
    $customDb=$connection;$customDb['SQL_DB_NAME']='__custom__';$customDb['SQL_DB_NAME_custom']='NewDeployment';[, $repo]=cfgRender('connection_settings',[],$customDb);
    cfgCheck($repo->writes===1&&$repo->legacy()['SQL_DB_NAME']==='NewDeployment','Custom database name supports another server deployment.');
    $bad=$connection;$bad['SQL_DB_HOST']='localhost;Trusted_Connection=1';[, $repo]=cfgRender('connection_settings',[],$bad);
    cfgCheck($repo->writes===0&&count($GLOBALS['cfgConnections'])===0,'Connection-string separators are rejected before testing a connection.');
    $GLOBALS['cfgFailConnection']=true;[$failedHtml,$repo]=cfgRender('connection_settings',[],$connection);$GLOBALS['cfgFailConnection']=false;
    cfgCheck($repo->writes===0&&cfgDom($failedHtml)->query('//form')->length===1,'Failed connectivity preserves current configuration and retry form.');
    [, $repo]=cfgRender('admincp_access',[],['csrf_token'=>'fixture-csrf','levels'=>['owner'=>'50']]);cfgCheck($repo->writes===0,'Access page enforces owner protection before writes.');
    [$html,$repo]=cfgRender('modules_manager',['config'=>'../../includes/webengine']);
    cfgCheck(strpos($html,'SAFE_INSTALLED_MODULE')===false&&$repo->writes===0,'Module manager rejects traversal without loading any module.');
    [$html]=cfgRender('modules_manager',['config'=>'fixture_extension']);cfgCheck(strpos($html,'SAFE_INSTALLED_MODULE')!==false,'Module manager loads a selected installed configuration only.');

    // Schema-Driven Configuration Engine, LookupRegistry, SchemaRenderer, and SchemaHandler checks
    $lookups = admincfg_lookup_registry();
    $maps = $lookups->resolveOptions('lookup:maps');
    cfgCheck(isset($maps['0'], $maps['6']) && strpos($maps['0'], 'Lorencia') !== false && strpos($maps['6'], 'Arena') !== false, 'LookupRegistry maps raw Map IDs to human-readable labels.');
    $classes = $lookups->resolveOptions('lookup:classes');
    cfgCheck(isset($classes['0'], $classes['16']) && strpos($classes['0'], 'Dark Wizard') !== false && strpos($classes['16'], 'Dark Knight') !== false, 'LookupRegistry maps Character Class IDs to canonical titles.');
    $perms = $lookups->resolveOptions('lookup:operator_permissions');
    cfgCheck(isset($perms[1], $perms[16]) && \WebEngine\Backend\Config\LookupRegistry::encodeBitmask(['1', '2', '4', '8', '16'], $perms) === 31, 'Bitmask encoder serializes permission checkbox selections to integer 31.');
    cfgCheck(\WebEngine\Backend\Config\LookupRegistry::decodeBitmask(31, $perms) === [1, 2, 4, 8, 16], 'Bitmask decoder decomposes integer 31 into individual permission bit flags.');

    $schemaReg = admincfg_schema_registry();
    $presets = $schemaReg->presets();
    cfgCheck(isset($presets['development'], $presets['production_classic'], $presets['high_rate_speed']), 'SchemaRegistry exposes Development, Production Classic, and High-Rate Speed presets.');
    $grouped = $schemaReg->grouped();
    cfgCheck(isset($grouped['Rates & Progression'], $grouped['Events & Drops'], $grouped['Security & Access'], $grouped['Network & Database']), 'SchemaRegistry groups settings into logical categories and sections.');

    $renderer = admincfg_schema_renderer($lookups);
    $wsHtml = $renderer->renderWorkspace($schemaReg, ['drop_system_enabled' => false, 'moderator_permission_mask' => 21], ['csrf_field' => csrf_field(), 'revision' => 'a'.str_repeat('0', 63)]);
    $wsDom = cfgDom($wsHtml);
    cfgCheck($wsDom->query('//nav[@role="tablist"]//a[@data-schema-tab]')->length === 5, 'SchemaRenderer renders All Categories + 4 category visual tabs.');
    cfgCheck($wsDom->query('//select[@data-config-preset-select]/option')->length === 4, 'SchemaRenderer renders Preset Quick-Loader selector.');
    cfgCheck($wsDom->query('//div[@data-field-id="global_item_drop_rate" and @hidden]')->length === 1, 'SchemaRenderer hides dependent fields when depends_on parent switch is disabled.');
    cfgCheck($wsDom->query('//div[@data-bitmask-group="moderator_permission_mask"]//output[contains(.,"Bitmask = 21")]')->length === 1, 'SchemaRenderer pre-computes and displays bitwise permission sum.');
    cfgCheck($wsDom->query('//span[contains(@class,"admin-unit-badge") and contains(.,"multiplier x")]')->length === 1, 'SchemaRenderer appends human unit badges to numeric range fields.');
    cfgCheck($wsDom->query('//span[contains(@class,"admin-impact-badge") and contains(@class,"is-danger")]')->length === 1, 'SchemaRenderer highlights destructive settings with danger impact badges.');

    $handler = new \WebEngine\Backend\Config\SchemaHandler($lookups);
    $validSubmission = [
        'server_exp_rate' => '500',
        'primary_reward_currency' => 'wcoinc',
        'drop_system_enabled' => '0',
        'global_item_drop_rate' => '999', // Ignored and replaced with safe fallback because drop_system_enabled == 0
        'pvp_drop_type' => '0',
        'default_respawn_map_id' => '6',
        'allowed_class_evolutions' => ['0', '16', '32'],
        'moderator_permission_mask' => ['1', '4', '16'],
        'session_inactivity_timeout' => '7200',
        'ip_blacklist_cidrs' => '192.0.2.10, 198.51.100.0/24',
        'game_server_port' => '55901',
        'reset_clear_inventory_mode' => '0',
        'server_announcement_banner' => 'Season 6 Speed Event',
    ];
    $validated = $handler->validate($schemaReg, $validSubmission, ['global_item_drop_rate' => 35]);
    cfgCheck($validated['server_exp_rate'] === 500 && $validated['drop_system_enabled'] === false && $validated['global_item_drop_rate'] === 35, 'SchemaHandler preserves current/default value for inactive depends_on child settings.');
    cfgCheck($validated['moderator_permission_mask'] === 21 && $validated['ip_blacklist_cidrs'] === ['192.0.2.10', '198.51.100.0/24'], 'SchemaHandler serializes bitmask array to integer 21 and normalizes tag_input list.');
    cfgThrows(static function () use ($handler, $schemaReg, $validSubmission) {
        $bad = $validSubmission;
        $bad['reset_clear_inventory_mode'] = '1'; // Missing impact confirmation
        $handler->validate($schemaReg, $bad, ['reset_clear_inventory_mode' => false]);
    }, 'SchemaHandler rejects unconfirmed high-impact destructive setting changes.');
    $confirmedDestructive = $validSubmission;
    $confirmedDestructive['reset_clear_inventory_mode'] = '1';
    $confirmedDestructive['reset_clear_inventory_mode_impact_confirm'] = '1';
    cfgCheck($handler->validate($schemaReg, $confirmedDestructive, ['reset_clear_inventory_mode' => false])['reset_clear_inventory_mode'] === true, 'SchemaHandler accepts destructive setting change when explicitly confirmed.');
    if(in_array('--preview',$argv,true)){
        [$previewHtml]=cfgRender('website_settings');$previewCss='';$base='file:///'.str_replace('\\','/',$root).'/admincp/css/';
        foreach(['style.min.css','components/shared.css','components/admin-configuration.css','components/admin-website.css','components/admin-palette.css'] as $sheet)$previewCss.='<link rel="stylesheet" href="'.$base.$sheet.'">';
        $previewPath=sys_get_temp_dir().'/webengine-color-settings-'.bin2hex(random_bytes(8)).'.html';
        file_put_contents($previewPath,'<!doctype html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$previewCss.'<body class="admincp-compact"><main style="padding:20px">'.$previewHtml.'</main></body>');
        echo 'Preview: '.$previewPath.PHP_EOL;
    }
    echo 'PASS: '.$checks." AdminCP configuration UX checks. No real configuration or database writes.\n";
}finally{
    // Every deletion is confined to the verified absolute fixture directory.
    $fixtureRoot=realpath($runtime);$workspaceTests=realpath(__DIR__);
    if($fixtureRoot===false||strpos($fixtureRoot,$workspaceTests.DIRECTORY_SEPARATOR)!==0)throw new RuntimeException('Unsafe fixture cleanup target.');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtureRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry){$resolved=$entry->getRealPath();if($resolved===false||strpos($resolved,$fixtureRoot.DIRECTORY_SEPARATOR)!==0)throw new RuntimeException('Unsafe fixture cleanup entry.');if($entry->isDir())rmdir($resolved);else unlink($resolved);}
    rmdir($fixtureRoot);
}
