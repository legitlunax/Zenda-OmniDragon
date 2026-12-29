<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.guilds.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Security\AdminPolicy;
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CLASSES__',$root.'/includes/classes/');define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');
$fixture=__DIR__.'/runtime-guild-settings-'.bin2hex(random_bytes(6));mkdir($fixture);
$repository=new Repository($fixture);$csrfValid=true;$checks=0;$messages=[];
function guildSettingsCheck(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);++$checks;}
function csrf_validate(){return $GLOBALS['csrfValid'];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function message($type,$text){$GLOBALS['messages'][]=[$type,$text];}
function isLoggedIn(){return true;}
function custom($key){return [0=>['Dark Wizard']];}
function getPlayerClassAvatar($class,$unused){return 'fixture-avatar.jpg';}
function backend(){return new class{
    function config(){return $GLOBALS['repository'];}
    function services(){return $this;}
    function get($id){return $GLOBALS['guildView'];}
};}
function guildSettingsDom(string $html):DOMXPath{
    $dom=new DOMDocument();$old=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($dom);
}
function guildSettingsAdmin(array $post=[]):string{
    $_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$GLOBALS['messages']=[];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/guilds.php';return ob_get_clean();
}
class GuildSettingsView extends Guilds {
    public $settings,$member=false;
    function __construct(array $settings){$this->settings=$settings;}
    function config($key){return $this->settings[$key]??($key==='recruitment_enabled');}
    function characters($account){return [['Name'=>'Hero','Class'=>0,'cLevel'=>400,'G_Name'=>$this->member?'Alpha':'']];}
    function home($account,$name,$before=0){
        if(!$this->member)return null;
        return ['master'=>true,'guild'=>['Number'=>1,'G_Name'=>'Alpha','G_Master'=>'Hero','Mark'=>str_repeat('B',64),'G_Score'=>10,'GuildPoint'=>2,'G_Notice'=>'','G_Rival'=>0],
            'settings'=>['Admission'=>'open','Description'=>'','Bulletin'=>''],'members'=>[['Name'=>'Hero','G_Status'=>128,'cLevel'=>400,'ResetCount'=>1]],'chat'=>[
                ['Id'=>2,'CharacterName'=>'Hero','AccountId'=>'fixture','Body'=>'<script>hello</script>','CreatedAt'=>'2026-10-03 12:01:00'],
                ['Id'=>1,'CharacterName'=>'Ally','AccountId'=>'ally','Body'=>'Welcome','CreatedAt'=>'2026-10-03 12:00:00']
            ],'relations'=>[],'audit'=>[],
            'requests'=>[['Id'=>1,'CharacterName'=>'Candidate','Kind'=>'request','Note'=>'','ExpiresAt'=>'2026-10-10']]];
    }
    function inbox($account,$name){return [['Id'=>2,'GuildId'=>1,'GuildName'=>'Alpha','Kind'=>'invite','Note'=>'','ExpiresAt'=>'2026-10-10'],['Id'=>3,'GuildId'=>1,'GuildName'=>'Alpha','Kind'=>'request','Note'=>'','ExpiresAt'=>'2026-10-10']];}
    function directory($query,$page){return [['Number'=>1,'G_Name'=>'Alpha','G_Master'=>'Master','Mark'=>str_repeat('B',64),'Admission'=>'open','Description'=>'','Members'=>2,'G_Score'=>10]];}
}
function guildSettingsPanel(string $tab,array $settings,bool $member=false,string $language='en'):DOMXPath{
    $GLOBALS['guildView']=new GuildSettingsView($settings);$GLOBALS['guildView']->member=$member;
    $GLOBALS['lang']['guilds']=require dirname(__DIR__,2).'/includes/languages/'.$language.'/guilds.php';
    $_SESSION=['username'=>'fixture','language_display'=>$language];$_GET=['tab'=>$tab,'character'=>'Hero'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
    ob_start();require dirname(__DIR__,2).'/modules/usercp/guilds.php';return guildSettingsDom(ob_get_clean());
}
class GuildSettingsNoDatabase {
    public $calls=0;
    function beginTransaction(){++$this->calls;throw new LogicException('Enabled action reached transaction boundary');}
}
try{
    $settings=json_decode(file_get_contents($root.'/includes/config/guilds.json'),true,64,JSON_THROW_ON_ERROR);
    $settings['extension']=['preserve'=>true];$repository->save('guilds',$settings);
    $dom=guildSettingsDom(guildSettingsAdmin());
    foreach(['creation_enabled','recruitment_enabled'] as $key)guildSettingsCheck($dom->query('//select[@name="'.$key.'"]/option')->length===2,'Admin exposes enabled/disabled '.$key);
    guildSettingsCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Admin form carries CSRF');
    foreach([[false,false],[true,false],[false,true],[true,true]] as [$creation,$recruitment]){
        guildSettingsAdmin(['save_guilds'=>'1','creation_enabled'=>$creation?'1':'0','recruitment_enabled'=>$recruitment?'1':'0']);
        $saved=$repository->json('guilds');
        guildSettingsCheck($saved['creation_enabled']===$creation&&$saved['recruitment_enabled']===$recruitment,'Switches save independently as booleans');
        guildSettingsCheck(array_diff_key($saved,array_flip(['creation_enabled','recruitment_enabled']))===array_diff_key($settings,array_flip(['creation_enabled','recruitment_enabled'])),'Unrelated guild configuration is preserved');
    }
    $post=['save_guilds'=>'1','creation_enabled'=>'0','recruitment_enabled'=>'0'];$before=file_get_contents($fixture.'/guilds.json');
    foreach([['creation_enabled'=>'true'],['recruitment_enabled'=>['0']],['recruitment_enabled'=>'2']] as $invalid){guildSettingsAdmin(array_replace($post,$invalid));guildSettingsCheck(file_get_contents($fixture.'/guilds.json')===$before,'Malformed flags cannot save');}
    guildSettingsAdmin(['save_guilds'=>'1','creation_enabled'=>'0']);guildSettingsCheck(file_get_contents($fixture.'/guilds.json')===$before,'Missing switch cannot silently disable features');
    $csrfValid=false;guildSettingsAdmin($post);guildSettingsCheck(file_get_contents($fixture.'/guilds.json')===$before,'Invalid CSRF cannot save');$csrfValid=true;
    foreach(['moderator'=>1,'admin'=>50] as $user=>$level)guildSettingsCheck(!AdminPolicy::allows(['owner'=>100,$user=>$level],$user,'guilds','POST'),'System configuration keeps owner-only authorization');
    guildSettingsCheck(AdminPolicy::allows(['owner'=>100],'owner','guilds','POST'),'Owner can configure guilds');
    $service=(new ReflectionClass(Guilds::class))->newInstanceWithoutConstructor();$db=new GuildSettingsNoDatabase();
    foreach(['cfg'=>$settings,'pdo'=>$db] as $property=>$value){$p=new ReflectionProperty(Guilds::class,$property);$p->setAccessible(true);$p->setValue($service,$value);}
    $cfg=new ReflectionProperty(Guilds::class,'cfg');$cfg->setAccessible(true);
    foreach(['create','join','request','invite','accept'] as $action){
        $cfg->setValue($service,array_replace($settings,['creation_enabled'=>false,'recruitment_enabled'=>false]));
        try{$service->act('fixture','Hero',$action,[]);throw new RuntimeException('Disabled action was allowed');}catch(DomainException $error){guildSettingsCheck($db->calls===0,'Disabled '.$action.' rejects direct POST before database writes');}
    }
    foreach(['create','join','request','invite','accept','reject','cancel','chat','settings'] as $action){
        $cfg->setValue($service,array_replace($settings,['creation_enabled'=>$action==='create','recruitment_enabled'=>in_array($action,['join','request','invite','accept'],true)]));
        $calls=$db->calls;
        try{$service->act('fixture','Hero',$action,[]);}catch(LogicException $error){guildSettingsCheck($db->calls===$calls+1,'Independent toggles preserve allowed '.$action);}
    }
    $legacy=$settings;unset($legacy['recruitment_enabled']);$cfg->setValue($service,$legacy);guildSettingsCheck($service->config('recruitment_enabled')===true,'Legacy installations retain recruitment');
    foreach(['en','es','pt'] as $language){
        foreach(['home'=>4,'manage'=>4] as $tab=>$count){
            $dom=guildSettingsPanel($tab,$settings,true,$language);
            guildSettingsCheck($dom->query('//*[@role="tablist"]/*[@role="tab"]')->length===$count,'Modular '.$tab.' tabs in '.$language);
            guildSettingsCheck($dom->query('//*[@data-module-panel]')->length===$count,'Each tab has a separate module');
            foreach($dom->query('//*[@role="tab"]') as $button)guildSettingsCheck($dom->query('//*[@id="'.$button->getAttribute('aria-controls').'"]')->length===1,'Tab references its unique panel');
        }
        $dom=guildSettingsPanel('chat',$settings,true,$language);
        guildSettingsCheck($dom->query('//*[@id="wg-chat-log"]/*[@data-message-id]')->item(0)->getAttribute('data-message-id')==='1','Chat renders oldest to newest');
        guildSettingsCheck($dom->query('//*[contains(@class,"wg-message-own")]')->length===1,'Own messages have separate bubble styling');
        guildSettingsCheck($dom->query('//script')->length===0,'Chat escapes message HTML');
        guildSettingsCheck($dom->query('//*[@data-chat-control]')->length===2,'Chat window includes minimize and maximize');
        guildSettingsCheck($dom->query('//*[@id="wg-chat-log"]/following-sibling::*//textarea[@id="wg-message"]')->length===1,'Composer stays below conversation');
        guildSettingsCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length===1,'Chat commands retain CSRF; only character GET is exempt');
        guildSettingsCheck($dom->query('//textarea[@id="wg-message"]')->item(0)->getAttribute('maxlength')==='500','Composer retains server message limit');
        $disabled=array_replace($settings,['creation_enabled'=>false,'recruitment_enabled'=>false]);
        foreach(['home','create','directory','inbox','manage'] as $tab){
            $dom=guildSettingsPanel($tab,$disabled,$tab==='manage',$language);
            guildSettingsCheck($dom->query('//form/input[@name="action" and (@value="create" or @value="join" or @value="request" or @value="invite" or @value="accept")]')->length===0,'Disabled actions hidden in '.$tab.' '.$language);
            if($tab==='inbox')guildSettingsCheck($dom->query('//form/input[@name="action" and (@value="reject" or @value="cancel")]')->length===2,'Pending items remain dismissible');
            if($tab==='manage')guildSettingsCheck($dom->query('//form/input[@name="action" and @value="settings"]')->length===1,'Guild notices remain configurable');
        }
        foreach(['create'=>'create','directory'=>'join','inbox'=>'accept','manage'=>'invite'] as $tab=>$action){
            $dom=guildSettingsPanel($tab,array_replace($settings,['creation_enabled'=>true,'recruitment_enabled'=>true]),$tab==='manage',$language);
            guildSettingsCheck($dom->query('//form/input[@name="action" and @value="'.$action.'"]')->length>0,'Enabled '.$action.' visible in '.$language);
        }
    }
}finally{foreach(glob($fixture.'/*') as $file)unlink($file);rmdir($fixture);}
echo "PASS: $checks guild AdminCP, independent feature switches, backend guards and translated panel checks. No game writes.\n";
