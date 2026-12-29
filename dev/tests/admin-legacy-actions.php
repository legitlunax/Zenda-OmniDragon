<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/classes/class.validator.php';require $root.'/admincp/inc/actions.php';
$checks=0;$changes=[];$messages=[];$csrfGood=true;$online=true;
function legacyCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false&&$value!==[];}
function csrf_validate(){return $GLOBALS['csrfGood'];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="synthetic-token">';}
function admincp_base($module){return 'https://fixture.invalid/admincp/?module='.$module;}
function lang($key,$unused=false){return $key;}
function message($type,$text,$unused=null){$GLOBALS['messages'][]=[$type,$text];}
function redirect(...$unused){}
function loadModuleConfigs(...$unused){}
function getInstalledLanguagesList(){return ['en','es','pt'];}
function config($key,$unused=false){return ['admins'=>['FixtureAdmin'=>$GLOBALS['fixtureRole']??100,'Owner'=>100],'plugins_system_enable'=>true,'SQL_USE_2_DB'=>false,'language_default'=>'en','server_files'=>'xteam'][$key]??false;}
function sec_to_hms($seconds){return [0,5,0];}
function readableFileSize($size,$unused=2){return (string)$size.' bytes';}
function changed($action,$data=[]){$GLOBALS['changes'][]=[$action,$data];return true;}
final class LegacyDatabase {
    public function query($sql,$params=[]){return changed('sql',[$sql,$params]);}
    public function query_fetch($sql,$params=[]){return strpos($sql,'GuildMission')!==false?[['Mission'=>'known','Count'=>10,'Reward'=>20]]:[];}
    public function query_fetch_single($sql,$params=[]){if(strpos($sql,'MasterLevel')!==false)return !empty($GLOBALS['fixtureNoMaster'])?null:['MasterLevel'=>0,'MasterExp'=>0,'MasterPoints'=>0];if(strpos($sql,'AccountStatus')!==false)return ['Online'=>0,'Server'=>'<script>unsafe()</script>'];return null;}
}
final class Connection {public static function Database($name){return $GLOBALS['dB'];}}
final class LegacyCommon {
    public function blockIpAddress(...$args){return changed('block-ip',$args);}
    public function unblockIpAddress(...$args){return changed('unblock-ip',$args);}
    public function retrieveBlockedIPs(){return [['id'=>1,'block_ip'=>'<img src=x>','block_by'=>'<script>unsafe()</script>','block_date'=>1]];}
    public function retrieveUserID($name){return 1;}
    public function userExists($name){return true;}
    public function accountOnline($name){$GLOBALS['checkedAccount']=$name;return $GLOBALS['online'];}
    public function accountInformation($id){return ['Id'=>1,'Username'=>'Owner','Email'=>'"><script>unsafe()</script>','Blocked'=>0];}
    public function changePassword(...$args){return changed('password',$args);}
    public function emailExists($email){return false;}
    public function updateEmail(...$args){return changed('email',$args);}
}
final class Account {public function retrieveUserID($name){return 1;}}
final class Character {
    public function CharacterExists($name){return true;}
    public function CharacterData($name){return ['Name'=>'SafeChar','Account'=>'Owner','Class'=>0,'Level'=>400,'Zen'=>0,'Points'=>0,'Pk'=>3,'Strength'=>0,'Dexterity'=>0,'Vitality'=>0,'Energy'=>0,'Command'=>0];}
    public function AccountCharacter($name){return ['<script>unsafe()</script>'];}
}
final class CronManager {
    public function getCronList(){return [['cron_id'=>1,'cron_name'=>'<img src=x>','cron_file_run'=>'fixture.php','cron_run_time'=>300,'cron_last_run'=>0,'cron_status'=>1]];}
    public function setId($id){}
    public function taskAvailable($file){return is_string($file)&&basename($file)===$file&&strtolower(pathinfo($file,PATHINFO_EXTENSION))==='php'&&$file!=='cron.php'&&dirname(realpath(__PATH_CRON__.$file)?:'')===realpath(__PATH_CRON__);}
    public function getTaskState($id){return [];}
    public function runTask($id){return changed('cron-run');}
    public function updateInterval(){return changed('cron-interval');}
    public function enableCron(){changed('cron-enable');}
    public function disableCron(){changed('cron-disable');}
    public function deleteCron(){changed('cron-delete');}
    public function resetCronLastRun(){changed('cron-reset');}
    public function enableAll(){changed('cron-enable-all');}
    public function disableAll(){changed('cron-disable-all');}
    public function resetAllLastRun(){changed('cron-reset-all');}
    public function getCommonIntervals(){return [300=>'Five minutes'];}
    public function getCronApiUrl($id=null){return 'https://fixture.invalid/api/cron?key=synthetic';}
    public function setName($name){}
    public function setFile($file){}
    public function setInterval($time){}
    public function addCron(){changed('cron-add');}
}
final class CacheManager {
    public function getCacheFileListAndData($type=''){return [['file'=>'safe.cache','size'=>1,'edit'=>'<script>unsafe()</script>','write'=>1]];}
    public function setFile($file){}
    public function clearCacheData(){changed('cache-clear');}
    public function deleteGuildCache(){changed('cache-guild');}
    public function deletePlayerCache(){changed('cache-player');}
    public function deleteAllCache(){changed('cache-all');return 3;}
}
final class Plugins {
    public function updatePluginStatus(...$args){changed('plugin-status',$args);}
    public function uninstallPlugin(...$args){return changed('plugin-delete',$args);}
    public function rebuildPluginsCache(){return changed('plugin-cache');}
    public function retrieveInstalledPlugins(){return [['id'=>1,'name'=>'<img src=x>','author'=>'<script>unsafe()</script>','version'=>'1','compatibility'=>'1','install_date'=>1,'status'=>1]];}
    public function importPlugin($files){changed('plugin-import');}
}
final class News {
    public function isNewsDirWritable(){return true;}
    public function removeNews($id){return changed('news-delete');}
    public function cacheNews(){return changed('news-cache');}
    public function updateNewsCacheIndex(){return changed('news-index');}
    public function setId($id){}
    public function setLanguage($language){}
    public function setTitle($title){}
    public function setContent($content){}
    public function addNewsTransation(){return changed('translation-add');}
    public function updateNewsTransation(){return changed('translation-update');}
    public function deleteNewsTranslation(){return changed('translation-delete');}
    public function retrieveNews(){return [['news_id'=>1,'news_title'=>'<script>unsafe()</script>','news_author'=>'<img src=x>','news_date'=>1]];}
    public function getNewsTranslationsDataList(){return [['news_id'=>1,'news_title'=>base64_encode('<script>unsafe()</script>'),'news_language'=>'es']];}
    public function loadNewsData($id){return ['news_id'=>1,'news_title'=>'Valid title','news_author'=>'Owner','news_content'=>'</textarea><script>unsafe()</script>','news_date'=>1];}
    public function loadNewsTranslationData(){return ['news_id'=>1,'news_language'=>'es','news_title'=>base64_encode('Valid title'),'news_content'=>base64_encode('</textarea><script>unsafe()</script>')];}
    public function checkTitle($title){return strlen($title)>=4;}
    public function checkContent($content){return strlen($content)>=4;}
    public function addNews(...$args){return changed('news-add',$args);}
    public function editNews(...$args){return changed('news-edit',$args);}
}
final class CreditSystem {
    public function setConfigId($id){}
    public function setIdentifier($id){}
    public function addCredits($amount){changed('credit-add');}
    public function subtractCredits($amount){changed('credit-subtract');}
    public function buildSelectInput(...$unused){return '<select name="creditsconfig"><option value="1">Coins</option></select>';}
    public function getLogs(){return [['log_inadmincp'=>1,'log_transaction'=>'add','log_config'=>'<script>unsafe()</script>','log_identifier'=>'<img src=x>','log_credits'=>1,'log_date'=>1,'log_module'=>'<script>unsafe()</script>','log_ip'=>'<img src=x>']];}
}
$definitions=['ZendaWeb_CRON'=>'Crons','ZendaWeb_BAN_LOG'=>'BanLog','ZendaWeb_BANS'=>'Bans','_TBL_MI_'=>'Accounts','_CLMN_BLOCCODE_'=>'Blocked','_CLMN_USERNM_'=>'Username','_CLMN_MEMBID_'=>'Id','_CLMN_EMAIL_'=>'Email','_TBL_MS_'=>'AccountStatus','_CLMN_MS_MEMBID_'=>'Username','_CLMN_CONNSTAT_'=>'Online','_CLMN_MS_GS_'=>'Server','_TBL_CHR_'=>'Characters','_CLMN_CHR_NAME_'=>'Name','_CLMN_CHR_ACCID_'=>'Account','_CLMN_CHR_CLASS_'=>'Class','_CLMN_CHR_LVL_'=>'Level','_CLMN_CHR_ZEN_'=>'Zen','_CLMN_CHR_LVLUP_POINT_'=>'Points','_CLMN_CHR_PK_LEVEL_'=>'Pk','_CLMN_CHR_STAT_STR_'=>'Strength','_CLMN_CHR_STAT_AGI_'=>'Dexterity','_CLMN_CHR_STAT_VIT_'=>'Vitality','_CLMN_CHR_STAT_ENE_'=>'Energy','_CLMN_CHR_STAT_CMD_'=>'Command','_TBL_MASTERLVL_'=>'MasterLevel','_CLMN_ML_NAME_'=>'Name','_CLMN_ML_LVL_'=>'MasterLevel','_CLMN_ML_EXP_'=>'MasterExp','_CLMN_ML_POINT_'=>'MasterPoints'];
foreach($definitions as $name=>$value)define($name,$value);
$common=new LegacyCommon();$dB=new LegacyDatabase();$dB2=$dB;$custom=['character_class'=>[0=>['Wizard','DW']]];
$_SESSION=['username'=>'FixtureAdmin'];
$temporary=__DIR__.'/runtime-admin-actions-'.bin2hex(random_bytes(6));mkdir($temporary);define('__PATH_CRON__',$temporary.'/');
file_put_contents($temporary.'/fixture.php','<?php changed("cron-run");');
file_put_contents($temporary.'/temporal_bans.php','<?php // synthetic scheduler');
function legacyRender(string $module,array $get=[],array $post=[],bool $validCsrf=true,string $method='GET'):string {
    global $common,$dB,$dB2,$custom;
    $GLOBALS['changes']=[];$GLOBALS['messages']=[];$GLOBALS['csrfGood']=$validCsrf;
    $_SERVER['REQUEST_METHOD']=$method;
    $_GET=$get+array_fill_keys(['u','id','name','language','action','unblock','delete','cache'],null);
    $_POST=$post+array_fill_keys(['submit','submit_block','ip_address','news_submit','news_language','news_title','news_content','editaccount_submit','editaccount_sendmail','characteredit_submit','submit_ban','creditsconfig','identifier','credits','transaction'],null);
    $_REQUEST=array_merge($_GET,$_POST);$_FILES=['file'=>['error'=>UPLOAD_ERR_OK]];
    ob_start();try{require dirname(__DIR__,2).'/admincp/modules/'.$module.'.php';}catch(Exception $error){message('error',$error->getMessage());}
    return ob_get_clean();
}
try {
    // Canonical workspace and compatibility entries execute the same editor/writer.
    $newsActions=['create'=>'addnews','edit'=>'editnews','translate'=>'addnewstranslation','edit-translation'=>'editnewstranslation'];
    $newsPost=['news_submit'=>'1','news_id'=>'1','news_language'=>'es','news_title'=>'Valid title','news_author'=>'Owner','news_content'=>'<p>Safe</p>','news_date'=>'2026-10-29 12:00'];
    foreach($newsActions as $action=>$alias) {
        $get=['id'=>'1','language'=>'es'];
        $aliasHtml=legacyRender($alias,$get);$canonicalHtml=legacyRender('managenews',$get+['news_action'=>$action]);
        legacyCheck($aliasHtml===$canonicalHtml,'Canonical/alias editor markup parity: '.$action);
        legacyCheck(strpos($canonicalHtml,'news_action='.$action)!==false,'Editor submits to the canonical action: '.$action);
        legacyRender($alias,$get,$newsPost,true,'POST');$aliasChanges=$GLOBALS['changes'];
        legacyRender('managenews',$get+['news_action'=>$action],$newsPost,true,'POST');
        legacyCheck($aliasChanges===$GLOBALS['changes']&&count($aliasChanges)>0,'Canonical/alias mutation parity: '.$action);
        foreach([['POST',false],['GET',true]] as [$method,$csrf]) {
            legacyRender('managenews',$get+['news_action'=>$action],$newsPost,$csrf,$method);
            legacyCheck(!$GLOBALS['changes'],'Canonical editor denies invalid method/token: '.$action.' / '.$method);
        }
        legacyRender('managenews',['news_action'=>$action,'id'=>[],'language'=>'unknown'],$newsPost,true,'POST');
        legacyCheck($action==='create'||!$GLOBALS['changes'],'Malformed article selection cannot mutate: '.$action);
    }
    foreach([[], '../news', 'unknown'] as $action) {
        http_response_code(200);legacyRender('managenews',['news_action'=>$action],$newsPost,true,'POST');
        legacyCheck(http_response_code()===400&&!$GLOBALS['changes'],'Unknown/malformed workspace action fails before effects.');
    }
    foreach([0,1,50] as $level) {
        $GLOBALS['fixtureRole']=$level;
        foreach(['managenews','newssettings'] as $route) {
            http_response_code(200);legacyRender($route,['news_action'=>'settings'],['submit_changes'=>'1'],true,'POST');
            legacyCheck(http_response_code()===403&&!$GLOBALS['changes'],'Settings denied before handler resolution: '.$route.' / '.$level);
        }
    }
    $GLOBALS['fixtureRole']=1;
    $html=legacyRender('addnews',['news_action'=>'settings']);
    legacyCheck(strpos($html,'Publish article')!==false,'Legacy alias cannot be repurposed by an action query.');
    $GLOBALS['fixtureRole']=100;http_response_code(200);
    // Unified player editors, moderation and balances are covered by admin-players,
    // admin-player-hub, admin-player-moderation and admin-player-balances fixtures.
    $pages=['cronmanager','cachemanager','plugins','plugin_install','managenews','addnews','editnews','addnewstranslation','editnewstranslation'];
    foreach($pages as $page){
        $html=legacyRender($page,['id'=>'1','name'=>'SafeChar','language'=>'es','action'=>'delete','delete'=>'1','deletetranslation'=>'1','cache'=>'1','unblock'=>'1','enable'=>'1','uninstall'=>'1']);
        legacyCheck(!$GLOBALS['changes'],'GET cannot mutate '.$page);
        $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
        legacyCheck($xpath->query('//form[translate(@method,"POST","post")="post" and not(.//input[@name="csrf_token"])]')->length===0,'Every POST form has CSRF: '.$page);
        legacyCheck($xpath->query('//script|//img')->length===0,'Database text and HTML sources are escaped: '.$page);
    }
    $actions=[['cronmanager',['action'=>'disable','id'=>'1']],['cachemanager',['action'=>'clear','file'=>'safe.cache','admin_confirm'=>'1']],['plugins',['action'=>'disable','id'=>'1']],['plugin_install',['submit'=>'1']],['managenews',['delete'=>'1','admin_confirm'=>'1']],['addnewstranslation',['news_submit'=>'1','news_id'=>'1','news_language'=>'es','news_title'=>'Valid title','news_content'=>'<p>Safe</p>']],['editnewstranslation',['news_submit'=>'1','news_id'=>'1','news_language'=>'es','news_title'=>'Valid title','news_content'=>'<p>Safe</p>']]];
    foreach($actions as [$page,$post]){
        legacyRender($page,['id'=>'1','language'=>'es'],$post,false,'POST');legacyCheck(!$GLOBALS['changes'],'Invalid CSRF cannot mutate '.$page);
        legacyRender($page,['id'=>'1','language'=>'es'],$post,true,'GET');legacyCheck(!$GLOBALS['changes'],'Spoofed GET cannot execute POST action '.$page);
        legacyRender($page,['id'=>'1','language'=>'es'],$post,true,'POST');legacyCheck((bool)$GLOBALS['changes'],'Valid protected POST still works: '.$page);
    }
    foreach([['addnews',['news_submit'=>'1','news_title'=>'Valid title','news_author'=>'Owner','news_content'=>'<p>Safe</p>']],['editnews',['news_submit'=>'1','news_title'=>'Valid title','news_author'=>'Owner','news_content'=>'<p>Safe</p>','news_date'=>'2026-10-03 12:00']]] as [$page,$post]){
        legacyRender($page,['id'=>'1'],$post,false,'POST');legacyCheck(!$GLOBALS['changes'],'HTML news save rejects invalid CSRF: '.$page);
        legacyRender($page,['id'=>'1'],$post,true,'GET');legacyCheck(!$GLOBALS['changes'],'HTML news save requires POST: '.$page);
        legacyRender($page,['id'=>'1'],$post,true,'POST');legacyCheck((bool)$GLOBALS['changes'],'Protected HTML news save remains available: '.$page);
        $bad=$post;$bad['news_title']=[];legacyRender($page,['id'=>'1'],$bad,true,'POST');legacyCheck(!$GLOBALS['changes'],'Malformed HTML news fields cannot publish: '.$page);
    }
    foreach([['cronmanager',['action'=>'delete','id'=>'1']],['plugins',['action'=>'uninstall','id'=>'1']],['managenews',['delete'=>'1']]] as [$page,$post]){legacyRender($page,[],$post,true,'POST');legacyCheck(!$GLOBALS['changes'],'Destructive action needs server-checked confirmation: '.$page);}
    $html=legacyRender('cachemanager');
    legacyCheck(strpos($html,'admin_confirm')===false&&strpos($html,'deleteallcache')!==false,'Cache manager offers full deletion without confirmation checkboxes.');
    foreach(['clear','deleteguildcache','deleteplayercache','deleteallcache'] as $action){
        $post=['action'=>$action,'file'=>'safe.cache'];
        legacyRender('cachemanager',[],$post,false,'POST');legacyCheck(!$GLOBALS['changes'],'Cache action rejects invalid CSRF: '.$action);
        legacyRender('cachemanager',[],$post,true,'GET');legacyCheck(!$GLOBALS['changes'],'Cache action rejects GET: '.$action);
        legacyRender('cachemanager',[],$post,true,'POST');legacyCheck((bool)$GLOBALS['changes'],'Cache action works in one click: '.$action);
    }

} finally {foreach(glob($temporary.'/*')?:[] as $file)unlink($file);rmdir($temporary);}
echo 'PASS: '.$checks." legacy AdminCP action checks. Synthetic services only; no real database or configuration writes.\n";
