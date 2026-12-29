<?php
declare(strict_types=1);
/** Production views and request adapters with in-memory services; no CMS bootstrap, SQL or network. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/classes/class.guilds.php';
use WebEngine\Backend\CastleSiege\Settings;
use WebEngine\Backend\Rankings\Renderer;

define('access','admincp'); define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CLASSES__',$root.'/includes/classes/'); define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');
set_error_handler(static function($severity,$message,$file,$line) { if (!(error_reporting() & $severity)) return false; throw new ErrorException($message,0,$severity,$file,$line); });
$checks=0; $csrfValid=true; $uiActor='Owner'; $uiSettings=Settings::defaults(); $uiSettings['rewards_enabled']=true;
$uiSettings['member_rewards']=[['type'=>'currency','reference'=>'credit:1','title'=>'Coins','amount'=>100]];
$uiSettings['master_rewards']=[['type'=>'vip','level'=>1,'days'=>7]];
function siegeUiCheck(bool $value,string $label):void { global $checks; if (!$value) throw new RuntimeException('FAIL: '.$label); ++$checks; }
function siegeUiDom(string $html):DOMXPath { $dom=new DOMDocument(); $old=libxml_use_internal_errors(true); $dom->loadHTML('<?xml encoding="UTF-8"><main>'.$html.'</main>');libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($dom); }
function config($key,$return=false) { return $key==='admins'?['Owner'=>100,'Admin'=>50,'Mod'=>1]:true; }
function isLoggedIn() { return true; }
function loadConfig($key) { return $key==='castlesiege'?$GLOBALS['uiSettings']:[]; }
function csrf_validate() { return $GLOBALS['csrfValid']; }
function csrf_field() { return '<input type="hidden" name="csrf_token" value="fixture-token">'; }
function message($type,$text) { echo '<p class="alert alert-'.$type.'">'.$text.'</p>'; }
function admincp_base($module='') { return __BASE_URL__.'admincp/?module='.$module; }
function custom($key) { return [0=>['Wizard']]; }
function getPlayerClassAvatar($class,$html=false) { return '/fixture-avatar.png'; }
function returnGuildLogo($mark,$size=40) { return '<img src="/fixture-mark.png" width="'.(int)$size.'" alt="">'; }
function backend() { return new class {
    public function services() { return $this; }
    public function get($id) { if($id==='castle.siege')return $GLOBALS['uiService'];if($id==='legacy.guilds')return $GLOBALS['uiGuilds'];throw new LogicException('Unexpected fixture dependency.'); }
    public function legacyEnabled($name) { return true; }
}; }
final class SiegeUiGuilds extends Guilds {
    public bool $hasCharacter=true;
    public function __construct() {}
    public function config($key) { return ['recruitment_enabled'=>true,'creation_enabled'=>false,'native_writes_enabled'=>true,'dataserver_restart_required'=>false][$key]??0; }
    public function characters($user) { return $this->hasCharacter?[['Name'=>'Hero','Class'=>0,'cLevel'=>400,'G_Name'=>'']]:[]; }
    public function home($user,$character,$before=0) { return null; }
    public function inbox($user,$character) { return []; }
    public function act($user,$character,$action,$input=[]) { throw new LogicException('Castle actions must not enter native guild writes.'); }
}
final class SiegeUiService {
    public array $calls=[],$public,$guild,$admin;
    public array $adminPageCalls=[];
    public function __construct() {
        $now=1791748800;$owner=['guild_id'=>1,'guild_name'=>'Victory','master_name'=>'Master','mark'=>str_repeat('B',64),'member_count'=>20,'side'=>1,'is_primary'=>true,'alliance'=>[['guild_name'=>'Allies','master_name'=>'AllyMaster','mark'=>str_repeat('A',64)]]];
        $this->public=['enabled'=>true,'ready'=>true,'ledgers_ready'=>true,'now'=>$now,'owner'=>$owner,'state'=>['name'=>'ended','verified'=>true,'observed_at'=>$now],
            'next_battle'=>['start_ts'=>$now+86400,'end_ts'=>$now+90000],'registration'=>['start_ts'=>$now-86400,'end_ts'=>$now-3600,'open'=>false,'min_level'=>200,'min_members'=>20],
            'schedule'=>[['title'=>'Battle','start_ts'=>$now+86400,'end_ts'=>$now+90000]],'defenders'=>[$owner],'attackers'=>[],'participants'=>[$owner],'registered_guilds'=>[],
            'history'=>['rows'=>[['event_label'=>'2026-10-05 / 2026-10-12','guild_name'=>'Victory','master_name'=>'Master','state'=>'verified','verified_at'=>$now]],'total'=>1,'page'=>1],
            'statistics'=>[['guild_name'=>'Victory','wins'=>3]],'rewards'=>['enabled'=>true,'member'=>$GLOBALS['uiSettings']['member_rewards'],'master'=>$GLOBALS['uiSettings']['master_rewards']],
            'benefits'=>'Owner benefit <script>unsafe()</script>','rules'=>'Play fairly.','message'=>'Ready for battle.','timezone'=>'UTC',
            'tax'=>['treasury'=>'1234567','chaos'=>3,'store'=>2,'hunt'=>300000]];
        $this->guild=['ready'=>true,'enabled'=>true,'rewards_enabled'=>true,'registration'=>['can_register'=>true,'status'=>null,'reason'=>''],'awards'=>[
            ['id'=>7,'event_label'=>'Castle Siege 2026-10-11','guild_name'=>'Victory','role'=>'member','status'=>'available','claimable'=>true,'expires_at'=>time()+86400,'rewards'=>$GLOBALS['uiSettings']['member_rewards']],
            ['id'=>8,'event_label'=>'Previous Castle Siege','guild_name'=>'Victory','role'=>'master','status'=>'claimed','claimable'=>false,'claimed_at'=>time()-3600,'rewards'=>$GLOBALS['uiSettings']['master_rewards']],
            ['id'=>9,'event_label'=>'Expired Castle Siege','guild_name'=>'Victory','role'=>'member','status'=>'available','claimable'=>false,'expires_at'=>time()-3600,'rewards'=>$GLOBALS['uiSettings']['member_rewards']],
        ]];
        $this->admin=['settings'=>$GLOBALS['uiSettings'],'support'=>['native_ready'=>true,'ledger_ready'=>true],'choices'=>['currency'=>['credit:1'=>'Coins','credit:2'=>'Character points'],'vip'=>[1=>'Bronze',2=>'Silver']],
            'participants'=>[$owner+['side'=>1]],'native_registrations'=>[$owner],'registrations'=>[['id'=>2,'guild_name'=>'Attacker','character'=>'AttackerGM','created_at'=>$now,'status'=>'pending']],
            'history'=>$this->public['history']['rows'],'audit'=>[['created_at'=>$now,'actor'=>'Owner','event'=>'settings_changed','details'=>[]]]];
    }
    public function publicView(int $page=1):array { return $this->public; }
    public function guildView(int $id,string $user,?string $character):array { $this->calls[]=['view',$id,$user,$character];return $this->guild; }
    public function claim(int $id,string $user,int $award,?string $character):void { $this->calls[]=['claim',$id,$user,$award,$character];throw new DomainException('Fixture stopped before persistence.'); }
    public function requestRegistration(int $id,string $user,string $character):void { $this->calls[]=['register',$id,$user,$character];throw new DomainException('Fixture stopped before persistence.'); }
    public function adminView(int $registrationPage=1,int $historyPage=1,int $auditPage=1):array {
        $this->adminPageCalls[]=[$registrationPage,$historyPage,$auditPage];$view=$this->admin;
        foreach(['registration_pagination'=>$registrationPage,'history_pagination'=>$historyPage,'audit_pagination'=>$auditPage] as $key=>$page)$view[$key]=['page'=>$page,'pages'=>5,'total'=>250];
        return $view;
    }
    public function configure(array $input,string $actor):void { $this->calls[]=['configure',$input,$actor];throw new DomainException('Fixture stopped before persistence.'); }
    public function synchronize(string $actor='system'):array { $this->calls[]=['sync',$actor];throw new DomainException('Fixture stopped before persistence.'); }
    public function reviewRegistration(int $id,string $status,string $note,string $actor):void { $this->calls[]=['review',$id,$status,$note,$actor];throw new DomainException('Fixture stopped before persistence.'); }
}
$uiService=new SiegeUiService();$uiGuilds=new SiegeUiGuilds();
function siegeUiPublic(string $language='en'):string { global $root;$_SESSION=['language_display'=>$language];ob_start();require $root.'/modules/castlesiege.php';return ob_get_clean(); }
function siegeUiGuild(string $language='en',array $post=[],?string $character='Hero'):string {
    global $root;$_SESSION=['username'=>'Player','userid'=>11,'language_display'=>$language,'csrf_token'=>'fixture-token'];$GLOBALS['lang']['guilds']=require $root.'/includes/languages/'.$language.'/guilds.php';
    $_GET=['tab'=>'castlesiege','character'=>$character??''];$_POST=$post?($post+['csrf_token'=>'fixture-token']):[];$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';ob_start();require $root.'/modules/usercp/guilds.php';return ob_get_clean();
}
function siegeUiAdmin(string $actor='Owner',array $post=[],array $query=[]):string { global $root;$_SESSION=['username'=>$actor];$_GET=$query;$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';ob_start();require $root.'/admincp/modules/mconfig/castlesiege.php';return ob_get_clean(); }
foreach(['en'=>'The battle for the throne','es'=>'La batalla por el trono','pt'=>'A batalha pelo trono'] as $locale=>$title) {
    $html=siegeUiPublic($locale);$dom=siegeUiDom($html);
    siegeUiCheck(strpos($html,$title)!==false,'Public copy follows selected language '.$locale);
    siegeUiCheck($dom->query('//*[@data-siege-deadline="'.($uiService->public['now']+86400).'"]')->length===1,'Countdown receives real prepared server timestamp '.$locale);
    siegeUiCheck(strpos($html,'Victory')!==false&&strpos($html,'Master')!==false&&strpos($html,'Allies')!==false,'Native owner/master/alliance rendered '.$locale);
    siegeUiCheck(strpos($html,'3</strong>')!==false,'Verified native history statistics rendered '.$locale);
    siegeUiCheck($dom->query('//*[@data-castle-tax]')->length===1&&$dom->query('//*[@data-castle-tax-field]')->length===4&&strpos($html,'1234567')!==false,'Native tax and exact treasury values preserved '.$locale);
    siegeUiCheck($dom->query('//script')->length===0&&strpos($html,'&lt;script&gt;unsafe()&lt;/script&gt;')!==false,'Administrator prose escaped, no inline scripts '.$locale);
    siegeUiCheck($dom->query('//a[contains(@href,"tab=castlesiege")]')->length===1,'Public reward CTA opens guild Castle Siege tab '.$locale);
    siegeUiCheck($dom->query('//*[@data-castle-siege and @data-siege-refresh]')->length===1,'Public dashboard opts into read-only refresh '.$locale);
    siegeUiCheck($dom->query('//section[contains(@class,"cs-guide")]//li')->length===4,'Localized siege guide explains native registration and final ownership '.$locale);
    $guild=siegeUiGuild($locale);$guildDom=siegeUiDom($guild);
    siegeUiCheck($guildDom->query('//input[@name="action" and @value="siege_claim"]')->length===1,'Only claimable award has claim form '.$locale);
    siegeUiCheck($guildDom->query('//input[@name="action" and @value="siege_register"]')->length===1,'Native registration request form '.$locale);
    siegeUiCheck($guildDom->query('//form[@method="post" and not(.//input[@name="csrf_token"])]')->length===0,'Guild commands carry existing CSRF '.$locale);
    siegeUiCheck($guildDom->query('//input[@name="user_id" or @name="username" or @name="role" or @name="amount"]')->length===0,'Claim forms do not supply account, role or rewards '.$locale);
    siegeUiCheck($guildDom->query('//nav[contains(@class,"wg-tabs")]/a[@aria-current="page" and contains(@href,"tab=castlesiege")]')->length===1,'Guild Castle tab preserves native AJAX navigation '.$locale);
}
$uiService->guild['registration']['enabled']=false;$optional=siegeUiGuild();
siegeUiCheck(siegeUiDom($optional)->query('//input[@name="action" and @value="siege_register"]')->length===0&&strpos($optional,'Guardsman NPC')!==false,'Disabled website requests retain native NPC guidance without an application form');
$uiService->guild['registration']['enabled']=true;
$uiService->public['registered_guilds']=[['guild_name'=>'MarksGuy','master_name'=>'MarkMaster','marks'=>12345,'give_up'=>true]];
$marks=siegeUiPublic();siegeUiCheck(strpos($marks,'12,345')!==false&&strpos($marks,'Withdrawn')!==false,'Public native registrations show marks and withdrawal status');$uiService->public['registered_guilds']=[];
$uiService->public['ready']=false;$uiService->public['owner']=null;$uiService->public['ledgers_ready']=false;
$empty=siegeUiPublic();siegeUiCheck(strpos($empty,'No owner confirmed')!==false&&strpos($empty,'temporarily unavailable')!==false,'Missing native owner/ledger displayed truthfully without installation instructions');
siegeUiCheck(siegeUiDom($empty)->query('//*[@data-castle-tax]')->length===0,'Unavailable native tax data is not displayed');
$uiService->public['ready']=true;$savedTax=$uiService->public['tax'];unset($uiService->public['tax']['hunt']);siegeUiCheck(siegeUiDom(siegeUiPublic())->query('//*[@data-castle-tax]')->length===0,'Incomplete tax source does not invent zero values');$uiService->public['tax']=$savedTax;
$uiService->public['history']['page']=2;$uiService->public['history']['pages']=4;
siegeUiCheck(siegeUiDom(siegeUiPublic('es'))->query('//nav[contains(@class,"cs-history-pages")]/a')->length===2,'Complete history exposes accessible previous/next pages');
$uiService->public['history']['page']=1;$uiService->public['history']['pages']=1;
$uiService->public['enabled']=false;siegeUiCheck(strpos(siegeUiPublic(),'data-castle-siege')===false,'Disabled public module has no dashboard');$uiService->public['enabled']=true;
$uiGuilds->hasCharacter=false;$noCharacter=siegeUiGuild('en',[],null);siegeUiCheck(strpos($noCharacter,'siege_claim')!==false,'Account prize remains available after all characters are removed');$uiGuilds->hasCharacter=true;
$csrfValid=false;$before=count($uiService->calls);siegeUiGuild('en',['action'=>'siege_claim','award_id'=>'7','character'=>'Hero']);siegeUiCheck(count(array_filter(array_slice($uiService->calls,$before),static function($call){return $call[0]==='claim';}))===0,'Invalid guild CSRF rejects claim before service mutation');$csrfValid=true;
$before=count($uiService->calls);siegeUiGuild('en',['action'=>'siege_claim','award_id'=>'7 OR 1=1','character'=>'Hero']);siegeUiCheck(count(array_filter(array_slice($uiService->calls,$before),static function($call){return $call[0]==='claim';}))===0,'Malformed award identity cannot reach claim service');
$before=count($uiService->calls);siegeUiGuild('en',['action'=>'siege_claim','award_id'=>'7','character'=>'Hero','userid'=>'99','username'=>'Other','role'=>'master','amount'=>'999999']);$commands=array_values(array_filter(array_slice($uiService->calls,$before),static function($call){return $call[0]==='claim';}));siegeUiCheck($commands===[['claim',11,'Player',7,'Hero']],'Claim forwards only trusted account identity and selected owned character');
$before=count($uiService->calls);siegeUiGuild('en',['action'=>'siege_claim','award_id'=>'7','character'=>'Foreign']);siegeUiCheck(count(array_filter(array_slice($uiService->calls,$before),static function($call){return $call[0]==='claim';}))===0,'Foreign character rejected before claim service');
$uiSettings['active']=false;$disabled=siegeUiGuild();siegeUiCheck(siegeUiDom($disabled)->query('//nav[contains(@class,"wg-tabs")]//a[contains(@href,"tab=castlesiege")]')->length===0,'Disabled module hidden from guild navigation');$uiSettings['active']=true;
$renderer=new Renderer(['players'=>'Players','guilds'=>'Guilds','hall'=>'Hall of Fame'],'https://fixture.invalid/');
foreach([false,true] as $enabled){ob_start();$renderer->menu(['definitions'=>[],'guild_slug'=>'guilds','current_slug'=>'castlesiege','castle_enabled'=>$enabled]);$menu=ob_get_clean();siegeUiCheck(siegeUiDom($menu)->query('//a[contains(@href,"rankings/castlesiege/")]')->length===($enabled?1:0),'Rankings Castle menu observes module visibility');}
$admin=siegeUiAdmin();$adminDom=siegeUiDom($admin);
siegeUiCheck($adminDom->query('//*[@data-siege-observer]')->length===1&&strpos($admin,'castlesiege-sync.php --run')!==false,'Admin shows observation health and the independent minute observer command');
siegeUiCheck($adminDom->query('//select[@name="website_requests_enabled"]')->length===1,'Admin exposes optional website applications');
foreach(['signs','qualification','preparation'] as $phaseName)siegeUiCheck($adminDom->query('//*[@name="phase_schedule['.$phaseName.'][start_time]"]')->length===1&&$adminDom->query('//*[@name="phase_schedule['.$phaseName.'][end_time]"]')->length===1,'Admin exposes explicit optional native phase boundaries '.$phaseName);
siegeUiCheck($adminDom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Every Admin mutation uses CSRF');
foreach(['active','rewards_enabled','map_group','timezone','battle_day','battle_time','registration_start_day','registration_start_time','registration_end_day','registration_end_time','min_level','min_members','claim_days','rules','benefits','message'] as $field)siegeUiCheck($adminDom->query('//*[@name="'.$field.'"]')->length===1,'Admin exposes native typed setting '.$field);
siegeUiCheck($adminDom->query('//select[contains(@name,"_rewards[") and contains(@name,"[kind]") and not(ancestor::template)]')->length===2,'One saved member and master reward row, no fixed empty slots');
siegeUiCheck($adminDom->query('//button[@data-siege-add-reward and @type="button"]')->length===2,'Both roles have native Add reward buttons');
siegeUiCheck($adminDom->query('//button[@data-siege-remove-reward and @type="button" and not(ancestor::template)]')->length===2,'Saved rows have non-submit Remove reward controls');
siegeUiCheck($adminDom->query('//input[@name="member_rewards_expected_count" and @value="1"]')->length===1&&$adminDom->query('//input[@name="master_rewards_expected_count" and @value="1"]')->length===1,'Expected row counts precede large reward submissions');
$ids=[];foreach($adminDom->query('//*[@id and not(ancestor::template)]') as $node){$id=$node->getAttribute('id');siegeUiCheck(!isset($ids[$id]),'Unique native reward/setting ID '.$id);$ids[$id]=true;}
foreach($adminDom->query('//*[@data-siege-label and not(ancestor::template)]') as $label)siegeUiCheck($adminDom->query('//*[@id="'.$label->getAttribute('for').'" and not(ancestor::template)]')->length===1,'Reward labels reference one unique control');
$uiService->admin['registrations'][]=['id'=>3,'guild_name'=>'Attacker2','character'=>'AttackerGM2','created_at'=>time(),'status'=>'pending'];$multipleReviewDom=siegeUiDom(siegeUiAdmin());$reviewIds=[];foreach($multipleReviewDom->query('//select[@name="status"]') as $reviewSelect){$id=$reviewSelect->getAttribute('id');siegeUiCheck(!isset($reviewIds[$id]),'Multiple registration reviews have unique decision IDs');$reviewIds[$id]=true;}array_pop($uiService->admin['registrations']);
siegeUiCheck(strpos($admin,'Approval does not insert or modify')!==false,'Website approvals explicitly retain native game registration');
$paged=siegeUiAdmin('Owner',[],['siege_registration_page'=>'2','siege_history_page'=>'3','siege_audit_page'=>'4']);
siegeUiCheck(end($uiService->adminPageCalls)===[2,3,4],'Independent validated Admin page parameters reach service');
$pagedDom=siegeUiDom($paged);siegeUiCheck($pagedDom->query('//nav[@class="siege-admin-pagination"]')->length===3&&$pagedDom->query('//nav[@class="siege-admin-pagination"]/a')->length===6,'Registration, history and audit expose accessible previous and next links');
foreach($pagedDom->query('//nav[@class="siege-admin-pagination"]/a') as $pageLink){$query=[];parse_str((string)parse_url($pageLink->getAttribute('href'),PHP_URL_QUERY),$query);siegeUiCheck(($query['module']??'')==='modules_manager'&&($query['config']??'')==='castlesiege'&&isset($query['siege_registration_page'],$query['siege_history_page'],$query['siege_audit_page']),'Admin pagination preserves native route and other independent pages');}
foreach(['-1','0','42949670',['2'],'2 OR 1=1'] as $badPage){$before=count($uiService->adminPageCalls);siegeUiAdmin('Owner',[],['siege_audit_page'=>$badPage]);siegeUiCheck(count($uiService->adminPageCalls)===$before,'Invalid Admin pagination rejected before native/ledger read');}
foreach(['Admin','Mod'] as $actor)siegeUiCheck(strpos(siegeUiAdmin($actor),'Access denied.')!==false,'Owner-only admin permission retained '.$actor);
$csrfValid=false;$before=count($uiService->calls);siegeUiAdmin('Owner',['siege_action'=>'synchronize']);siegeUiCheck(count($uiService->calls)===$before,'Invalid admin CSRF rejects synchronization');$csrfValid=true;
function siegeUiConfigPost(array $changes=[]):array {
    $input=$GLOBALS['uiSettings'];foreach(['active','rewards_enabled','show_widget'] as $key)$input[$key]=$input[$key]?'1':'0';
    return array_replace($input,['siege_action'=>'configure','member_rewards_expected_count'=>'1','master_rewards_expected_count'=>'1','member_rewards'=>[['kind'=>'credit:1','amount'=>'120']],'master_rewards'=>[['kind'=>'vip','level'=>'2','days'=>'14']]],$changes);
}
$before=count($uiService->calls);siegeUiAdmin('Owner',siegeUiConfigPost());$command=$uiService->calls[$before];siegeUiCheck($command[0]==='configure'&&$command[1]['member_rewards']===[['type'=>'currency','reference'=>'credit:1','amount'=>'120']]&&$command[1]['master_rewards']===[['type'=>'vip','level'=>'2','days'=>'14']],'Dynamic Admin controls pass canonical role reward structures');
$many=array_fill(0,12,['kind'=>'credit:1','amount'=>'120']);$before=count($uiService->calls);siegeUiAdmin('Owner',siegeUiConfigPost(['member_rewards_expected_count'=>'12','member_rewards'=>$many]));siegeUiCheck(count($uiService->calls)===$before+1&&count($uiService->calls[$before][1]['member_rewards'])===12,'Controller has no fixed ten-row reward cap');
foreach([
    ['member_rewards_expected_count'=>'2'],
    ['member_rewards_expected_count'=>null],
    ['master_rewards'=>[]],
    ['member_rewards'=>[1=>['kind'=>'credit:1','amount'=>'120']]],
    ['member_rewards'=>[['kind'=>'credit:1']]],
    ['master_rewards'=>[['kind'=>'vip','level'=>'2']]],
    ['member_rewards'=>[['kind'=>['credit:1'],'amount'=>'120']]],
    ['rules'=>null],
] as $invalid) {
    $post=siegeUiConfigPost($invalid);if(array_key_exists('rules',$invalid))unset($post['rules']);
    $before=count($uiService->calls);siegeUiAdmin('Owner',$post);siegeUiCheck(count($uiService->calls)===$before,'Truncated, sparse or malformed dynamic rewards cannot partially save');
}
$savedMember=$uiService->admin['settings']['member_rewards'];$savedMaster=$uiService->admin['settings']['master_rewards'];
$uiService->admin['settings']['member_rewards']=[];$uiService->admin['settings']['master_rewards']=[];$blankDom=siegeUiDom(siegeUiAdmin());siegeUiCheck($blankDom->query('//*[@data-siege-reward and not(ancestor::template)]')->length===2,'Empty roles each receive one initial blank row');
$uiService->admin['settings']['member_rewards']=array_fill(0,12,$savedMember[0]);$loadedDom=siegeUiDom(siegeUiAdmin());siegeUiCheck($loadedDom->query('//*[@data-siege-reward and not(ancestor::template)]')->length===13,'Every saved row renders without fixed cap');
$uiService->admin['settings']['member_rewards']=$savedMember;$uiService->admin['settings']['master_rewards']=$savedMaster;
$before=count($uiService->calls);siegeUiAdmin('Owner',['siege_action'=>'review','registration_id'=>'2','status'=>'approved','note'=>'Accepted']);siegeUiCheck($uiService->calls[$before]===['review',2,'approved','Accepted','Owner'],'Website review delegates trusted actor and validated decision');
siegeUiCheck(strpos(file_get_contents($root.'/modules/usercp/guilds.php'),"header('Location: '.\$url('castlesiege'),true,303)")!==false,'Successful guild commands return through existing PRG redirect');
if(($argv[1]??'')==='--render'){
    $destination=$argv[2]??'';if(!is_dir($destination))throw new RuntimeException('Provide an existing synthetic render directory.');
    $uiService=new SiegeUiService();
    foreach(['public'=>siegeUiPublic('es'),'guild'=>siegeUiGuild('es'),'admin'=>siegeUiAdmin()] as $name=>$markup){
        $assets=$name==='admin'?['admincp/css/style.min.css','admincp/css/components/admin-configuration.css','admincp/css/components/admin-gaming.css','admincp/css/components/admin-palette.css','admincp/css/components/admin-castlesiege.css']:['templates/default/css/vendor/bootstrap-3.4.1.css','templates/default/css/muex-theme.css','templates/default/css/newrankings.css','templates/default/css/guilds.css','templates/default/css/components/castlesiege.css'];
        $head='';foreach($assets as $asset)$head.='<link rel="stylesheet" href="file:///'.str_replace('\\','/',$root).'/'.$asset.'">';
        if($name==='public')$head.='<script src="file:///'.str_replace('\\','/',$root).'/templates/default/js/castlesiege.js" defer></script>';
        if($name==='admin')$head.='<script src="file:///'.str_replace('\\','/',$root).'/admincp/js/castlesiege-rewards.js" defer></script>';
        file_put_contents($destination.'/'.$name.'.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$head.'</head><body class="'.($name==='admin'?'admincp-compact':'').'">'.$markup.'</body></html>');
    }
}
echo "PASS: $checks Castle Siege localized views, native data, claims, ownership, CSRF and AdminCP checks. In-memory fixtures only.\n";
