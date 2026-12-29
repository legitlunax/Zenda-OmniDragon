<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
define('__PATH_ADMINCP_MODULES__',dirname(__DIR__,2).'/admincp/modules/');
function config($key,$return=false){return $key==='admins'?['owner'=>100,'admin'=>50,'moderator'=>1]:null;}
function check_value($value){return $value!==null&&$value!=='';}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
require_once dirname(__DIR__,2).'/admincp/inc/functions.php';
$checks=0;
function navCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;}
function navRender(string $username,string $current='events',bool $legacyOnly=false,string $view='',string $moduleConfig='',array $directoryQuery=[]):DOMXPath{
    $_GET=$view!==''?['view'=>$view]:[];
    if($moduleConfig!=='')$_GET['config']=$moduleConfig;
    $_GET += $directoryQuery;
    $_SESSION=['username'=>$username];$admincpModule=$current;
    $playerLinks=['searchaccount'=>'Accounts','accountsfromip'=>'By IP','onlineaccounts'=>'Online','searchcharacter'=>'Characters','character'=>'Services','searchban'=>'Bans','banaccount'=>'Ban account','blockedips'=>'IP blocks','creditsmanager'=>'Balances','accountinfo'=>'','editcharacter'=>''];
    if(!$legacyOnly)$playerLinks=['players'=>'Player manager']+$playerLinks;
    $admincpSidebar=[['Players',$playerLinks,'fa fa-user'],['Website',['website_settings'=>'Settings','admincp_access'=>'Access','creditsconfigs'=>'Currencies','addnews'=>'Publish','managenews'=>'News'],'fas fa-cogs'],['Activity',['events'=>'Calendar','supporttickets'=>'Tickets','latestbans'=>'Missing legacy page'],'fas fa-calendar']];
    $admincpSidebar[]=['Backend',['admincp_access'=>'Staff','connection_settings'=>'Database','backend'=>'API','cachemanager'=>'Cache','cronmanager'=>'Tasks','phrases'=>'Language'],'fas fa-server'];
    $admincpSidebar[]=['Modules',['modules_manager'=>'Module settings','giftcodes'=>'Gift Codes','lottery'=>'Lottery','character'=>'Character Services','guilds'=>'Guilds','marketchar'=>'Market'],'fas fa-cubes'];
    $admincpSidebar[]=['Community Rewards',['voteshop'=>'Rewards','socialshares'=>'Sharing','discordlink'=>'Discord'],'fas fa-gift'];
    $admincpSidebar[]=['Website',['website_settings'=>'Website settings','navbar'=>'Navigation','usercp'=>'Account Panel'],'fas fa-globe'];
    $extra_admincp_sidebar=[['Plugin',[['<script>alert(1)</script>','newrankings_manager'],['Unsafe path','../index'],['Plugin settings','modules_manager&config=newrankings'],['Legacy accounts','searchaccount&account=player']]]];
    ob_start();require dirname(__DIR__,2).'/admincp/inc/navigation.php';$html=ob_get_clean();
    $document=new DOMDocument();$before=libxml_use_internal_errors(true);$document->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($before);
    $xpath=new DOMXPath($document);
    navCheck($xpath->query('//*[@id="admin-workspace-directory"]')->length===1,'Shared workspace directory renders.');
    navCheck($xpath->query('//*[@id="admin-workspace-directory"]//a[contains(@href,"module=control_center")]')->length===0,'No duplicate directory landing.');
    if($username==='moderator')navCheck($xpath->query('//*[@id="admin-workspace-system"]')->length===0,'Restricted directory group remains hidden.');
    foreach($xpath->query('//*[@id="admin-workspace-directory"]') as $node)$node->parentNode->removeChild($node);
    return $xpath;
}
$owner=navRender('owner');
foreach([
    ['modules_manager','news','website'],['modules_manager','email','system'],
    ['modules_manager','vipshop','commerce'],['modules_manager','commerce_core','commerce'],
    ['accountservices','email','system'],['commerce_core','','commerce'],['newrankings_manager','','website'],
] as [$route,$config,$workspace]) {
    $context=navRender('owner',$route,false,'',$config);
    navCheck($context->query('//nav[@aria-label="Administration workspace breadcrumb"]/a[contains(@href,"admin-workspace-'.$workspace.'")]')->length===1,'Reviewed compatibility wrapper displays correct workspace: '.$route.' / '.$config);
}
navCheck(navRender('admin','modules_manager',false,'','news')->query('//nav[@aria-label="Administration workspace breadcrumb"]')->length===0,'Owner-only News configuration does not inherit administrator publishing breadcrumb.');
navCheck(navRender('owner','accountservices',false,'','unknown')->query('//nav[@aria-label="Administration workspace breadcrumb"]')->length===0,'Unknown account-service selector stays unmapped.');
navCheck(navRender('owner','modules_manager',false,'','newrankings')->query('//nav[@aria-label="Administration workspace breadcrumb"]')->length===0,'Rankings configuration is not mislabeled as the rankings manager.');
foreach(['players'=>'Players','editnews'=>'Website','backend'=>'System'] as $route=>$workspaceLabel) {
    $context=navRender('owner',$route);
    navCheck($context->query('//nav[@aria-label="Administration workspace breadcrumb"]/a[normalize-space(.)="'.$workspaceLabel.'"]')->length===1,'Legacy route displays its reviewed task workspace: '.$route);
}
$context=navRender('owner','players',false,'','',['account'=>'private-account','id'=>'17']);
navCheck($context->query('//nav[@aria-label="Administration workspace breadcrumb"]/a[contains(@href,"admin-workspace-players") and not(contains(@href,"private-account")) and not(contains(@href,"id=17"))]')->length===1,'Breadcrumb links contain no player detail/query data.');
navCheck(navRender('moderator','editcharacter')->query('//nav[@aria-label="Administration workspace breadcrumb"]')->length===0,'Denied detail route does not inherit allowed parent navigation.');
navCheck(navRender('owner','modules_manager',false,'','unknown-config')->query('//nav[@aria-label="Administration workspace breadcrumb"]')->length===0,'Unknown configuration is not mislabeled as the Family directory.');
navCheck(navRender('owner','modules_manager',false,'','profiles')->query('//nav[@aria-label="Administration workspace breadcrumb"]/a[contains(@href,"admin-workspace-website")]')->length===1,'Selected configuration maps to its exact catalog workspace.');
foreach (['control_center','managenews','players'] as $route) {
    $unified=navRender('owner',$route,false,'','',['shell'=>'control_center']);
    navCheck($unified->query('//header[contains(@class,"admin-shell-header")]')->length===1,'One integrated AdminCP shell: '.$route);
    navCheck($unified->query('//aside')->length===0,'No alternate shell: '.$route);
    navCheck($unified->query('//a[contains(@href,"shell=")]')->length===0,'No shell switches: '.$route);
    navCheck($unified->query('//form[.//button[@name="admincp_lock"] and .//input[@name="csrf_token"]]')->length===1,'Protected lock remains: '.$route);
}
navCheck($owner->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=control_center")]')->length===0,'No standalone Control Center tab.');
navCheck($owner->query('//header//b[contains(.,"OmniDragon") and contains(.,"Administration")]')->length===1,'Integrated administration branding.');
navCheck($owner->query('//nav[@aria-label="Administration"]')->length===1,'Navigation is exposed as a labeled horizontal list of links.');
navCheck($owner->query('//aside | //*[@id="sidebarnav"] | //*[contains(concat(" ",normalize-space(@class)," ")," collapse ")]')->length===0,'Administration navigation has no collapsed sidebar or dropdown containers.');
navCheck($owner->query('//a[contains(@href,"module=website_settings")]')->length===1&&$owner->query('//a[contains(@href,"module=backend")]')->length===1,'Owner configuration pages and Backend API are directly accessible.');
navCheck($owner->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=creditsconfigs")]')->length===0&&$owner->query('//a[contains(@href,"module=addnews")]')->length===0&&$owner->query('//a[contains(@href,"module=managenews")]')->length===1,'Currencies is grouped under Backend and publishing under News.');
navCheck($owner->query('//nav[@aria-label="Module tools"]/a[@aria-current="page" and contains(@href,"module=modules_manager")]')->length===1,'Events selects Module settings.');
navCheck($owner->query('//a[contains(@href,"module=accountinfo") or contains(@href,"module=latestbans")]')->length===0,'Hidden detail routes and missing legacy pages stay out of navigation.');
navCheck($owner->query('//a[contains(@href,"module=newrankings_manager")]')->length===1,'Installed plugin navigation remains available.');
navCheck($owner->query('//a[contains(@href,"module=modules_manager") and contains(@href,"config=newrankings")]')->length===1,'Plugin links retain their configuration parameters.');
navCheck($owner->query('//script')->length===0&&$owner->query('//a[contains(@href,"../index")]')->length===0,'Plugin labels are escaped and malformed paths rejected.');
navCheck($owner->query('//form[@method="post" and .//input[@name="csrf_token"] and .//button[@name="admincp_lock"]]')->length===1,'The existing lock action retains its protected form.');
navCheck($owner->query('//a[@target="_blank" and @rel="noopener"]')->length===1,'The website link opens safely.');
$admin=navRender('admin');
navCheck($admin->query('//a[contains(@href,"module=website_settings") or contains(@href,"module=admincp_access") or contains(@href,"module=newrankings_manager")]')->length===0,'Administrator navigation respects owner-only settings and extensions.');
navCheck($admin->query('//nav[@aria-label="Administration"]/a[@title="OmniDragon Family"]')->length===1,'Administrator module tools remain visible.');
$moderator=navRender('moderator');
navCheck($moderator->query('//a[contains(@href,"module=events") or contains(@href,"module=editcharacter")]')->length===0,'Moderator navigation does not expose restricted editing pages.');
navCheck($moderator->query('//a[contains(@href,"module=players")]')->length===1&&$moderator->query('//a[contains(@href,"module=supporttickets")]')->length===1,'Moderator player management and support tools remain directly visible.');
$playerAliases=['searchaccount','accountsfromip','onlineaccounts','searchcharacter','searchban','banaccount','blockedips','creditsmanager','accountinfo','editcharacter'];
foreach(['owner','admin','moderator'] as $role){
    $navigation=navRender($role);
    navCheck($navigation->query('//a[contains(@href,"module=players")]')->length===1,$role.' has exactly one Player manager link.');
    navCheck(trim($navigation->query('//a[contains(@href,"module=players")]')->item(0)->textContent)==='Zenda Editor',$role.' retains the Zenda Editor panel entry.');
    foreach($playerAliases as $alias){
        navCheck($navigation->query('//nav//a[contains(@href,"module='.$alias.'")]')->length===0,$role.' has no duplicate '.$alias.' entry.');
        $active=navRender($role,$alias);
        navCheck($active->query('//a[contains(@href,"module='.$alias.'")]')->length===0,$role.' never restores removed WebEngine route '.$alias.'.');
    }
    $legacy=navRender($role,'searchcharacter',true);
    navCheck($legacy->query('//a[contains(@href,"module=searchcharacter")]')->length===0,$role.' cannot revive removed WebEngine navigation from an older sidebar.');
}
$indexSource=file_get_contents(dirname(__DIR__,2).'/admincp/index.php');
navCheck(preg_match('/\$admincpSidebar = array\((.*?)\r?\n\);/s',$indexSource,$sidebarDefinition)===1,'The live AdminCP sidebar configuration is available.');
preg_match_all("/([\"'])([a-zA-Z0-9_-]+)\\1\\s*=>\\s*([\"'])(.*?)\\3/",$sidebarDefinition[1],$sidebarEntries,PREG_SET_ORDER);
$liveLinks=[];
foreach($sidebarEntries as $entry)if($entry[4]!=='')$liveLinks[]=$entry[2];
navCheck(count(array_keys($liveLinks,'players',true))===1,'The live sidebar declares exactly one Player manager entry.');
foreach($playerAliases as $alias)navCheck(!in_array($alias,$liveLinks,true),'The live sidebar hides the legacy '.$alias.' entry.');
foreach(['managenews','creditsconfigs','admincp_access','connection_settings','website_settings','modules_manager','guilds','navbar','usercp','backend','cachemanager','cronmanager','phrases','marketchar','vipshop','voteshop','socialshares','discordlink','supporttickets','events'] as $module){
    navCheck(in_array($module,$liveLinks,true),'The live sidebar retains the separate '.$module.' module.');
}
foreach(['plugins','plugin_install'] as $module)navCheck(!in_array($module,$liveLinks,true),'The live sidebar omits the '.$module.' entry.');
navCheck(!in_array('addnews',$liveLinks,true),'Publish is available within News instead of a separate main tab.');
foreach(['owner','admin','moderator'] as $role)foreach(['addnews','managenews','editnews','addnewstranslation','editnewstranslation'] as $current){
    $dom=navRender($role,$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=managenews")]')->length===1&&$dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=addnews")]')->length===0,'News and Publish share one main tab: '.$role.' / '.$current);
    navCheck($dom->query('//a[contains(@href,"module=managenews") and @aria-current="page"]')->length===1,'News stays selected on '.$current.' for '.$role);
}

$backendTabs=['backend'=>'Omniversal SDK','backend_commerce'=>'Commerce','admincp_access'=>'Staff','connection_settings'=>'Database','cachemanager'=>'Cache','cronmanager'=>'Tasks','phrases'=>'Language','creditsconfigs'=>'Currencies','vipconfigs'=>'VIP','emaildelivery'=>'Email Delivery'];
foreach($backendTabs as $current=>$label){
    $dom=navRender('owner',$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="Architecture"]')->length===1,'Backend modules consolidate into one main navigation tab: '.$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="Architecture" and @aria-current="location"]')->length===1,'Backend area stays active on '.$current);
    navCheck($dom->query('//nav[@aria-label="Backend modules"]/a')->length===11,'Owner sees Backend tools including Quality Audit: '.$current);
    navCheck($dom->query('//nav[@aria-label="Backend modules"]/a[@aria-current="page"]')->length===1,'Exactly one Backend sub-tab is selected: '.$current);
    foreach($backendTabs as $module=>$text){
        $link=$dom->query('//nav[@aria-label="Backend modules"]/a[@href="'.admincp_base($module).'"]');
        navCheck($link->length===1&&trim($link->item(0)->textContent)===$text,'Backend retains its module route and label: '.$module);
    }
}
foreach(['admin','moderator'] as $role){
    $dom=navRender($role,'phrases');
    navCheck($dom->query('//nav[@aria-label="Backend modules"]/a')->length===1,'Restricted roles see only permitted Backend sub-tabs: '.$role);
    navCheck($dom->query('//nav[@aria-label="Backend modules"]/a[@aria-current="page" and contains(@href,"module=phrases")]')->length===1,'Language remains accessible to '.$role);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="Architecture" and contains(@href,"module=phrases")]')->length===1,'Backend opens the first permitted module for '.$role);
}
navCheck(navRender('owner','events')->query('//nav[@aria-label="Backend modules"]')->length===0,'Backend sub-tabs appear only within the Backend area.');
foreach([['commerce_core',''],['modules_manager','commerce_core']] as [$legacyRoute,$legacyConfig]){
    $legacyDom=navRender('owner',$legacyRoute,false,'',$legacyConfig);
    navCheck($legacyDom->query('//nav[@aria-label="Backend modules"]/a[@aria-current="page" and contains(@href,"module=backend_commerce")]')->length===1,'Legacy Commerce entry selects Backend API commerce: '.$legacyRoute);
    navCheck($legacyDom->query('//nav[@aria-label="Module tools"]')->length===0,'Legacy Commerce entry does not render the old Modules navigation.');
}
foreach(['modules_manager','giftcodes','lottery','accountservices','character','guilds','marketchar','events','voteshop','vipshop'] as $current){
    $dom=navRender('owner',$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="OmniDragon Family" and @aria-current="location"]')->length===1,'Modules stays selected on '.$current);
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a')->length===2,'Modules contains the shared Family workspace and distinct Character Services.');
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a[contains(@href,"module=giftcodes") or contains(@href,"module=lottery")]')->length===0,'Gift Codes and Lottery are normal module cards rather than sub-tabs.');
    $selectedTab=in_array($current,['accountservices','guilds','marketchar','events','voteshop','vipshop','giftcodes','lottery'],true)?'modules_manager':$current;
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a[@aria-current="page" and contains(@href,"module='.$selectedTab.'")]')->length===1,'Module sub-tab selection follows '.$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=character") or contains(@href,"module=guilds") or contains(@href,"module=marketchar")]')->length===0,'Moved settings have no separate owner main tabs.');
}
$dom=navRender('admin','character');
navCheck($dom->query('//nav[@aria-label="Module tools"]/a')->length===2,'Administrator sees Module settings and Character Services.');
navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="OmniDragon Family" and contains(@href,"module=modules_manager")]')->length===1,'Administrator Modules opens the permitted module directory.');
navCheck(navRender('moderator','home')->query('//nav[@aria-label="Administration"]/a[@title="OmniDragon Family"]')->length===0,'Moderator cannot see restricted module settings.');
$dom=navRender('owner','players',false,'services');
navCheck($dom->query('//nav[@aria-label="Module tools"]/a[@aria-current="page" and contains(@href,"module=character")]')->length===1,'Legacy Player Manager services bookmarks select Modules / Character Services.');
foreach(['owner'=>3,'admin'=>2] as $role=>$count)foreach(['voteshop','socialshares','discordlink'] as $current){
    if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),$role,$current))continue;
    $dom=navRender($role,$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="OmniDragon Family" and @aria-current="location"]')->length===1,'Community Rewards is grouped under the active Modules tab: '.$role.' / '.$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=socialshares") or contains(@href,"module=discordlink")]')->length===0,'Sharing and Discord have no separate main tabs.');
    navCheck($dom->query('//nav[@aria-label="Community Rewards modules"]/a')->length===$count,'Community Rewards sub-tabs preserve role permissions.');
    navCheck($dom->query('//nav[@aria-label="Community Rewards modules"]/a[@aria-current="page" and contains(@href,"module='.$current.'")]')->length===1,'Community Rewards selects the requested sub-tab: '.$current);
}
navCheck(navRender('moderator','home')->query('//a[@title="Community Rewards"]')->length===0,'Moderator does not see restricted Community Rewards tools.');
navCheck(navRender('owner','home')->query('//nav[@aria-label="Community Rewards modules"]')->length===0,'Community Rewards sub-tabs appear only within that area.');
foreach(['website_settings','navbar','usercp'] as $current){
    $dom=navRender('owner',$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@title="Website" and @aria-current="location"]')->length===1,'Website stays selected on '.$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=navbar") or contains(@href,"module=usercp")]')->length===0,'Navigation and Account Panel have no separate main tabs.');
    navCheck($dom->query('//nav[@aria-label="Website modules"]/a')->length===2,'Website has settings and one assimilated menu workspace.');
    $selected=$current==='usercp'?'navbar':$current;
    navCheck($dom->query('//nav[@aria-label="Website modules"]/a[@aria-current="page" and contains(@href,"module='.$selected.'")]')->length===1,'Website selects the canonical sub-tab.');
    navCheck($dom->query('//nav[@aria-label="Website modules"]/a[contains(@href,"module=usercp")]')->length===0,'Account Panel is selected inside Navigation & menus, not a second page.');
}
foreach(['admin','moderator'] as $role)navCheck(navRender($role,'home')->query('//a[@title="Website"]')->length===0,'Website settings preserve owner-only access: '.$role);
foreach(['events','voteshop','vipshop'] as $current){
    $dom=navRender('owner',$current);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[contains(@href,"module=events") or contains(@href,"module=voteshop") or contains(@href,"module=vipshop")]')->length===0,'Moved modules have no separate main tabs.');
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a[contains(@href,"module=events") or contains(@href,"module=voteshop") or contains(@href,"module=vipshop")]')->length===0,'Moved modules are cards rather than Module sub-tabs.');
}
$dom=navRender('owner','modules_manager',false,'','voteshop');
navCheck($dom->query('//nav[@aria-label="Community Rewards modules"]/a[@aria-current="page" and contains(@href,"module=voteshop")]')->length===1,'Embedded Community Rewards retains its Sharing and Discord navigation.');
foreach(admincfg_account_services() as $moduleConfig){
    $dom=navRender('owner','modules_manager',false,'',$moduleConfig);
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a[@aria-current="page" and contains(@href,"module=modules_manager")]')->length===1,'Existing account module bookmark selects the shared Family workspace: '.$moduleConfig);
    navCheck($dom->query('//nav[@aria-label="Module tools"]/a[contains(@href,"module=accountservices")]')->length===0,'No duplicate Account Services sub-tab: '.$moduleConfig);
}
foreach(['modules_manager','accountservices'] as $route){
    $dom=navRender('owner',$route,false,'','email');
    navCheck($dom->query('//nav[@aria-label="Backend modules"]/a[@aria-current="page" and contains(@href,"module=emaildelivery")]')->length===1,'Legacy email settings selects Backend / Email Delivery: '.$route);
    navCheck($dom->query('//nav[@aria-label="Module tools"]')->length===0,'Legacy email settings has no Modules sub-navigation: '.$route);
}
foreach([['newssettings',''],['modules_manager','news']] as [$route,$moduleConfig]){
    $dom=navRender('owner',$route,false,'',$moduleConfig);
    navCheck($dom->query('//nav[@aria-label="Administration"]/a[@aria-current="page" and contains(@href,"module=managenews")]')->length===1,'News Settings selects the main News tab: '.$route);
    navCheck($dom->query('//nav[@aria-label="Module tools"]')->length===0,'News Settings is outside the Modules sub-tabs.');
}
require_once dirname(__DIR__,2).'/admincp/inc/news-ui.php';
foreach(['giftcodes','lottery'] as $module){
    foreach(['owner','admin','moderator'] as $role){
        $dom=navRender($role,$module);
        navCheck($dom->query('//nav//a[contains(@href,"module=giftcodes") or contains(@href,"module=lottery")]')->length===0,'Reward modules have no navbar entries, including older sidebar definitions: '.$role.' / '.$module);
    }
    $GLOBALS['admin_module_workspace_rendering']=true;
    navCheck(admincp_base($module.'&history=17')===__PATH_ADMINCP_HOME__.'?module=modules_manager&config='.$module.'&history=17','Embedded reward links retain their module workspace and parameters: '.$module);
    $GLOBALS['admin_module_workspace_rendering']=false;
    navCheck(admincp_base($module.'&history=17')===__PATH_ADMINCP_HOME__.'?module='.$module.'&history=17','Legacy direct reward links remain compatible: '.$module);
}
foreach(['owner','admin','moderator'] as $role){
    $_SESSION=['username'=>$role];ob_start();admin_news_heading('News Settings','News configuration','newssettings');$html=ob_get_clean().'</section>';
    $document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML($html);libxml_clear_errors();$dom=new DOMXPath($document);
    navCheck($dom->query('//nav[@aria-label="News workspace"]/a[contains(@href,"module=managenews") and contains(@href,"news_action=settings")]')->length===($role==='owner'?1:0),'Canonical News Settings preserves owner-only access: '.$role);
}
echo "PASS: $checks compact administration navigation checks. No database or configuration writes.\n";
