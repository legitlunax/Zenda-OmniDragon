<?php
declare(strict_types=1);
/** CLI fixtures render real controllers with isolated configuration and a read-only fake database. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
if(($argv[1]??'')==='--worker'){
    require_once $root.'/includes/backend/autoload.php';
    require_once dirname(__DIR__).'/fixtures/currency-directory-sdk.php';
    define('access','admincp');define('__BASE_URL__','http://localhost/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
    define('__PATH_ADMINCP_MODULES__',$root.'/admincp/modules/');define('__PATH_ADMINCP_INC__',$root.'/admincp/inc/');define('__PATH_CLASSES__',$root.'/includes/classes/');
    $fixture=__DIR__.'/runtime-module-render-'.bin2hex(random_bytes(6));mkdir($fixture);mkdir($fixture.'/modules');
    define('__PATH_CONFIGS__',$fixture.'/');define('__PATH_MODULE_CONFIGS__',$fixture.'/modules/');
    require $root.'/includes/config/webengine.tables.php';require $root.'/includes/config/xteam.tables.php';
    foreach(['downloads','profiles','newrankings','marketchar','login','register','forgotpassword','usercp.myaccount','usercp.myemail','usercp.mypassword','contact'] as $module)copy($root.'/includes/config/modules/'.$module.'.xml',$fixture.'/modules/'.$module.'.xml');
    copy($root.'/includes/config/castlesiege.json',$fixture.'/castlesiege.json');
    copy($root.'/includes/config/characterpanel.json',$fixture.'/characterpanel.json');
    $repository=new WebEngine\Backend\Config\Repository($fixture);$messages=[];
    $repository->save('webengine',['SQL_DB_NAME'=>'Fixture','admins'=>['Owner'=>100,'Admin'=>50,'Moderator'=>1]]);
    $repository->save('guilds',['creation_enabled'=>false,'recruitment_enabled'=>true]);
    $repository->save('vipshop',['active'=>true]);
    $repository->save('giftcode',['active'=>true]);$repository->save('lottery',['active'=>true]);
    $repository->save('events',['active'=>true,'timezone'=>'America/Argentina/Buenos_Aires','homepage_limit'=>6,'events'=>[
        ['active'=>true,'name'=>'Blood Castle','category'=>'event','icon'=>'fa-shield-halved','art'=>'blood','times'=>['12:00','20:00']],
        ['active'=>true,'name'=>'Golden Invasion','category'=>'invasion','icon'=>'fa-dragon','art'=>'golden','times'=>['18:30']]]]);
    $repository->save('voteshop',['active'=>true,'shop_title'=>'Community Rewards','points_name'=>'Community Coins','vip_rewards'=>[],'coin_rewards'=>[],'vote_sites'=>[['title'=>'Vote for ZendaMu','url'=>'https://example.invalid/vote','points'=>5,'active'=>true]]]);
    $repository->save('socialshares',['active'=>true,'reward_points'=>10,'campaigns'=>[]]);
    $repository->save('discordlink',['active'=>false,'reward_points'=>10,'client_id'=>'','client_secret'=>'fixture-saved-secret','redirect_uri'=>'']);
    $_SESSION=['username'=>$argv[4]??'Owner','userid'=>1];$_GET=['module'=>'modules_manager','config'=>$argv[2]];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
    function isLoggedIn(){return true;}
    function admincp_allowed($module){return \WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)$_SESSION['username'],$module);}
    function admincp_base($module=''){return __PATH_ADMINCP_HOME__.($module===''?'':'?module='.$module);}
    function enabledisableCheckboxes($name,$checked,$yes,$no){echo '<div class="radio"><label class="radio"><input type="radio" name="'.$name.'" value="1"'.($checked?' checked':'').'>'.$yes.'</label><label class="radio"><input type="radio" name="'.$name.'" value="0"'.($checked?'':' checked').'>'.$no.'</label></div>';}
    function config($key,$return=false){return $GLOBALS['repository']->legacy()[$key]??null;}
    $lang=[];require $root.'/includes/languages/en/language.php';
    function lang($key,$return=true){$value=$GLOBALS['lang'][$key]??$key;if($return)return $value;echo $value;}
    function weekDaySelectOptions($selected='Monday'){$html='';foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)$html.='<option value="'.$day.'"'.($day===$selected?' selected':'').'>'.$day.'</option>';return $html;}
    function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}function csrf_validate(){return ($GLOBALS['fixtureMode']??'')==='save';}
    function check_value($value){return $value!==null&&$value!=='';}
    function loadConfig($name){return $GLOBALS['repository']->json($name);}
    function custom($key){return $GLOBALS['custom'][$key]??[];}
    class CreditSystem{public function showConfigs(){return [];}}
    function loadModuleConfigs($name){$GLOBALS['mconfig']=$GLOBALS['repository']->xml($name);}
    function mconfig($key){return $GLOBALS['mconfig'][$key]??null;}
    function message($type,$text){$GLOBALS['messages'][]=[$type,$text];echo '<div class="alert alert-'.$type.'">'.htmlspecialchars($text,ENT_QUOTES).'</div>';}
    function getDownloadsList(){return [['download_id'=>1,'download_title'=>'ZendaMu game client','download_description'=>'Install and start your adventure.','download_link'=>'https://example.invalid/client.zip','download_size'=>850,'download_type'=>1]];}
    class NewRankings{public function loadAll(){return [['slug'=>'levels','title'=>'Character levels'],['slug'=>'resets','title'=>'Resets']];}}
    class VoteShop{public function pointsName(){return 'Community Coins';}public function getAllVotes(...$args){return [];}public function getAllRedemptions(...$args){return [];}}
    class ModuleFixtureDatabase{
        public function fetchAllOrFail($sql,$params=[]){return [];}
        public function query_fetch($sql,$params=[]){return [];}
        public function query(){throw new RuntimeException('Unexpected database write.');}
    }
    class Connection{public static function Database($alias){return new ModuleFixtureDatabase();}}
    function backend(){return new class{
        public function omniversalSdk(){return currencyDirectoryFixtureSdk(static function(){return (new CreditSystem())->showConfigs();},null,null,null,null,static function(){return new \WebEngine\Backend\Omniversal\Events(new EventCalendar());});}
        public function config(){return $GLOBALS['repository'];}
        public function services(){return new class{public function get($name){
            if($name==='public.content')return new \WebEngine\Backend\PublicSite\Content($GLOBALS['repository'],$GLOBALS['root']);
            if($name==='calendar')return new EventCalendar();
            if($name==='community.rewards')return new VoteShop();
            if($name==='rankings.reader')return new NewRankings();
            if($name==='castle.siege')return new class{
                public function adminView():array{return ['settings'=>\WebEngine\Backend\CastleSiege\Settings::load($GLOBALS['repository']->json('castlesiege',[])),
                    'support'=>['native_ready'=>false,'ledger_ready'=>false,'diagnostics'=>[]],'choices'=>['currency'=>[],'vip'=>[]],
                    'participants'=>[],'native_registrations'=>[],'registrations'=>[],'history'=>[],'audit'=>[]];}
                public function configure(...$args):void{throw new LogicException('Unexpected fixture configuration write.');}
                public function synchronize(...$args):void{throw new LogicException('Unexpected fixture synchronization.');}
                public function reviewRegistration(...$args):void{throw new LogicException('Unexpected fixture registration.');}
            };
            if(!in_array($name,['account.gift_codes','account.lottery'],true))throw new RuntimeException('Unexpected fixture service.');
            return new class($name){
                private string $name;public function __construct(string $name){$this->name=$name;}
                public function installed():bool{return true;}public function enabled():bool{return true;}
                public function vipRequiresOffline():bool{return true;}
                public function catalog(int $page=1):array{return $this->name==='account.lottery'?['rows'=>[],'total'=>0]:[];}
                public function choices():array{return ['credit:1'=>'Fixture currency'];}public function vipChoices():array{return [1=>'Bronze'];}
            };
        }};}
        public function logger(){return new class{public function audit(...$args){}};}
    };}
    require $root.'/admincp/inc/module-workspace.php';
    try{
        $id=$argv[2];$mode=$argv[3]??'workspace';
        $GLOBALS['fixtureMode']=$mode;
        if($mode==='csrf'){
            $_POST=[$id==='marketchar'?'save_character':($id==='guilds'?'save_guilds':($id==='events'?'save_events':($id==='socialshares'?'save_social':($id==='discordlink'?'save_discord':'submit_changes'))))=>'1'];
            if(in_array($id,['halloffame','hallofhonor'],true))$_POST=['save_ranking_hall'=>'1','active'=>'0','show_in_rankings'=>'0'];
            $_SERVER['REQUEST_METHOD']='POST';
        }
        if($mode==='save'){
            $_SERVER['REQUEST_METHOD']='POST';
            $_POST=$id==='guilds'?['save_guilds'=>'1','creation_enabled'=>'0','recruitment_enabled'=>'0']:
                ['save_social'=>'1','social_active'=>'1','reward_points'=>'10','campaigns'=>[['id'=>'test-campaign','title'=>'Test campaign','url'=>'https://example.invalid/','active'=>'1','posts'=>[]]]];
            if($id==='forgotpassword')$_POST=['submit_changes'=>'1','setting_1'=>'0','setting_2'=>'12','setting_3'=>'0'];
        }
        if($mode==='method'){$_POST=['submit_changes'=>'1','setting_1'=>'0'];$_SERVER['REQUEST_METHOD']='GET';}
        if($id==='malformed')$_GET['config']=['login'];
        $before=[];foreach(array_merge(glob($fixture.'/*.json'),glob($fixture.'/modules/*.xml')) as $path)$before[substr($path,strlen($fixture)+1)]=file_get_contents($path);
        ob_start();
        if(($argv[5]??'')!=='')include __PATH_ADMINCP_MODULES__.$argv[5].'.php';
        elseif($mode==='routed')include __PATH_ADMINCP_MODULES__.'modules_manager.php';
        elseif($mode==='alias')include __PATH_ADMINCP_MODULES__.'accountservices.php';
        elseif($id==='directory')adminmodules_directory(adminmodules_available());
        elseif($mode==='baseline'){$GLOBALS['admin_module_workspace_rendering']=true;$item=adminmodules_catalog()[$id];include __PATH_ADMINCP_MODULES__.(!empty($item['dedicated'])?'':'mconfig/').$id.'.php';}
        else adminmodules_render($id);
        $html=ob_get_clean();
        if(in_array($mode,['csrf','method'],true))foreach($before as $file=>$contents)if(file_get_contents($fixture.'/'.$file)!==$contents)throw new RuntimeException('Denied request changed fixture settings.');
        $changed=[];foreach($before as $file=>$contents)if(file_get_contents($fixture.'/'.$file)!==$contents)$changed[]=$file;
        echo json_encode(['html'=>$html,'messages'=>$messages,'changed'=>$changed],JSON_THROW_ON_ERROR);
    }finally{
        foreach(glob($fixture.'/modules/*') as $path)unlink($path);rmdir($fixture.'/modules');
        foreach(glob($fixture.'/*') as $path)unlink($path);rmdir($fixture);
    }
    exit;
}

$run=static function($id,$mode,$actor='Owner',$route=''){
    $pipes=[];$process=proc_open([PHP_BINARY,'-d','short_open_tag=1',__FILE__,'--worker',$id,$mode,$actor,$route],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    if($code!==0||trim($err)!=='')throw new RuntimeException('Module fixture '.$id.' failed: '.$err);
    return json_decode($out,true,512,JSON_THROW_ON_ERROR);
};
$checks=0;$views=[];
function moduleCheck($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function adminAccountFixtureIds(){return ['login','register','forgotpassword','myaccount','myemail','mypassword','contact'];}
function moduleDom($html){$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();return new DOMXPath($doc);}
function moduleControls($dom){
    $result=[];
    foreach($dom->query('//form') as $form){$fields=[];foreach($dom->query('.//input[@name]|.//select[@name]|.//textarea[@name]|.//button[@name]',$form) as $field)$fields[]=$field->tagName.'|'.$field->getAttribute('name').'|'.$field->getAttribute('type').'|'.$field->getAttribute('value');sort($fields);$result[]=$fields;}
    return $result;
}
foreach(['login','register','forgotpassword','myaccount','myemail','mypassword','contact','downloads','publiccontent','profiles','rankings','halloffame','hallofhonor','castlesiege','guilds','marketchar','events','voteshop','socialshares','discordlink','giftcodes','lottery'] as $id){
    $original=$run($id,'baseline');$redesign=$run($id,'workspace');$dom=moduleDom($redesign['html']);
    moduleCheck(moduleControls(moduleDom($original['html']))===moduleControls($dom),'Original field names, values, forms and submit actions are preserved: '.$id);
    moduleCheck($dom->query('//*[@data-module-workspace]')->length===1,'Exactly one workspace wraps '.$id);
    if(in_array($id,adminAccountFixtureIds(),true)){
        $alias=$run($id,'alias');$canonical=$run($id,'routed');
        moduleCheck(moduleControls(moduleDom($alias['html']))===moduleControls($dom),'Account alias retains the canonical controller fields: '.$id);
        moduleCheck(moduleControls(moduleDom($canonical['html']))===moduleControls($dom),'Canonical routing retains account controller fields: '.$id);
        moduleCheck(moduleDom($alias['html'])->query('//nav[@aria-label="Module configuration"]//a[not(contains(@href,"module=modules_manager"))]')->length===0,'Account alias navigation targets the canonical workspace: '.$id);
        moduleCheck(moduleDom($alias['html'])->query('//nav[@aria-label="Module configuration"]//a')->length===7,'Alias keeps account-only navigation: '.$id);
    }
    moduleCheck($dom->query('//nav[@aria-label="Module configuration"]//a[@aria-current="page"]')->length===1,'Selected module is identified: '.$id);
    moduleCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Every mutation form retains its CSRF token: '.$id);
    $csrf=$run($id,'csrf');moduleCheck(count(array_filter($csrf['messages'],static function($message){return $message[0]==='error'&&strpos($message[1],'request token')!==false;}))>0,'CSRF rejection still works in the wrapped controller: '.$id);
    $views[$id]=$redesign['html'];
}
$directory=$run('directory','workspace');$dom=moduleDom($directory['html']);
foreach(['modules_manager','accountservices'] as $route){
    $savedAccount=$run('forgotpassword','save','Owner',$route);
    moduleCheck($savedAccount['changed']===['modules/forgotpassword.xml'],'Account save changes only its destination through '.$route);
    foreach(['csrf','method'] as $mode){
        $denied=$run('forgotpassword',$mode,'Owner',$route);
        moduleCheck($denied['changed']===[]&&strpos($denied['html'],'Invalid request token')!==false,'Account mutation rejects '.$mode.' via '.$route);
    }
    foreach(['Admin','Moderator','Unknown'] as $actor){
        $denied=$run('forgotpassword','save',$actor,$route);
        moduleCheck($denied['changed']===[]&&moduleDom($denied['html'])->query('//form')->length===0&&strpos($denied['html'],'Access denied')!==false,'Account configuration rejects '.$actor.' via '.$route);
    }
    $invalid=$run('malformed','routed','Owner',$route);
    moduleCheck($invalid['changed']===[]&&moduleDom($invalid['html'])->query('//form')->length===0,'Malformed selection cannot dispatch a controller: '.$route);
}
$outside=$run('guilds','alias');
moduleCheck(moduleDom($outside['html'])->query('//form')->length===0,'Account alias does not dispatch unrelated Family members.');
moduleCheck($dom->query('//a[@data-module-card]')->length===28,'Directory assimilates seven account services alongside the existing twenty-one members.');
foreach(['giftcodes','lottery'] as $id){
    moduleCheck($dom->query('//a[@data-module-card and contains(@href,"config='.$id.'")]')->length===1,'Reward feature appears as a normal module card: '.$id);
    moduleCheck(moduleDom($views[$id])->query('//h1')->length===1,'Embedded reward module has one workspace heading: '.$id);
    moduleCheck(moduleDom($run($id,'routed','Admin')['html'])->query('//*[@data-module-workspace="'.$id.'"]')->length===1,'Administrator can open the reward module through its directory route: '.$id);
}
$adminDirectory=moduleDom($run('directory','workspace','Admin')['html']);
moduleCheck($dom->query('//a[@data-module-card and contains(@href,"config=publiccontent")]')->length===1,'Owner directory exposes the Public content module.');
moduleCheck($adminDirectory->query('//a[@data-module-card and contains(@href,"config=publiccontent")]')->length===0,'Other staff do not inherit owner-only public configuration access.');
moduleCheck(strpos($run('publiccontent','routed','Admin')['html'],'Access denied')!==false,'Direct Module settings request enforces Public content ownership.');
moduleCheck($adminDirectory->query('//a[@data-module-card and (contains(@href,"config=giftcodes") or contains(@href,"config=lottery"))]')->length===2,'Administrator directory retains both reward modules.');
moduleCheck($adminDirectory->query('//a[@data-module-card and (contains(@href,"config=profiles") or contains(@href,"config=vipshop") or contains(@href,"config=discordlink"))]')->length===0,'Administrator directory hides owner-only modules.');
moduleCheck($adminDirectory->query('//a[contains(@href,"config=login") or contains(@href,"config=register") or contains(@href,"config=myemail")]')->length===0,'Administrator directory hides owner-only account settings.');
moduleCheck($adminDirectory->query('//footer//a[contains(@href,"module=character")]')->length===1,'Administrator directory retains the permitted character settings link.');
foreach(['profiles','vipshop','email','news','login','halloffame','hallofhonor','guilds'] as $id){
    $rejected=$run($id,'routed','Admin');
    moduleCheck(moduleDom($rejected['html'])->query('//form|//*[@data-module-workspace]')->length===0&&strpos($rejected['html'],'Access denied.')!==false,'Directory routing blocks owner-only controller bypass: '.$id);
}
moduleCheck($dom->query('//a[contains(@href,"config=vipshop")]')->length===1,'VIP Store remains accessible through its existing route.');
moduleCheck(strpos($views['discordlink'],'fixture-saved-secret')===false,'Saved credentials are never rendered.');
$saved=$run('guilds','save');moduleCheck(strpos($saved['html'],'module-status is-disabled')!==false&&count(array_filter($saved['messages'],static function($message){return $message[0]==='success';}))===1,'Status badges reflect a successful controller save immediately.');
$saved=$run('socialshares','save');moduleCheck(strpos($saved['html'],'data-module-workspace="socialshares"')!==false&&moduleDom($saved['html'])->query('//nav[@aria-label="Module configuration"]//a[@aria-current="page"]')->length===1,'Campaign controller variables cannot replace the selected workspace identity after saving.');
$views['directory']=$directory['html'];
if(($argv[1]??'')==='--render'){
    $destination=$argv[2]??'';if(!is_dir($destination))throw new RuntimeException('Provide an existing fixture output directory.');
    $css=['style.min.css','components/shared.css','components/admin-inline.css','components/admin-configuration.css','components/admin-gaming.css','components/admin-palette.css','components/admin-module-workspace.css'];
    foreach($views as $id=>$markup){
        $assets='';foreach($css as $file)$assets.='<link rel="stylesheet" href="file:///'.str_replace('\\','/',$root).'/admincp/css/'.$file.'">';
        $scripts='';foreach(['configuration.js','configuration-commerce.js','module-workspace.js'] as $file)$scripts.='<script src="file:///'.str_replace('\\','/',$root).'/admincp/js/'.$file.'"></script>';
        $snapshot='<script>window.moduleFormSnapshot=function(){return Array.from(document.forms).map(function(form){return Array.from(form.elements).filter(function(control){return control.name;}).map(function(control){return [control.tagName,control.name,control.type,control.value,control.checked||false];}).sort(function(a,b){return JSON.stringify(a).localeCompare(JSON.stringify(b));});});};window.moduleOriginalForms=moduleFormSnapshot();</script>';
        file_put_contents($destination.'/'.$id.'.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$assets.'</head><body class="admincp-compact"><div id="main-wrapper"><div class="page-wrapper"><div class="container-fluid"><div class="row"><div class="col-12">'.$markup.'</div></div></div></div></div>'.$snapshot.$scripts.'</body></html>');
    }
    file_put_contents($destination.'/checks.html','<!doctype html><html><head><meta charset="utf-8"></head><body><pre id="result">RUNNING</pre><div id="frames"></div><script src="file:///'.str_replace('\\','/',$root).'/dev/tests/admin-module-workspace-ui.js"></script></body></html>');
}
echo "PASS: $checks real module controller, field preservation, route, secret and CSRF checks. Isolated fixtures; no live configuration or database writes.\n";
