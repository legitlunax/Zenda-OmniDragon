<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
require_once dirname(__DIR__).'/fixtures/currency-directory-sdk.php';
use WebEngine\Backend\Config\Repository;
define('access','admincp');
$fixture=__DIR__.'/runtime-admin-extra-'.bin2hex(random_bytes(6));mkdir($fixture);
define('__PATH_CONFIGS__',$fixture.'/');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
$repository=new Repository($fixture);$checks=0;$errors=[];$csrfValid=true;
function extraCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function config($key,$return=false){return ['admins'=>['owner'=>100,'moderator'=>1],'server_files'=>'xteam'][$key]??null;}
function loadConfig($name){return $GLOBALS['repository']->json($name);}
function isLoggedIn(){return true;}function canAccessAdminCP($username){return true;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function csrf_validate(){return $GLOBALS['csrfValid'];}
function check_value($value){return $value!==null&&$value!=='';}
function message($type,$text){$GLOBALS['errors'][]=[$type,$text];}
function enabledisableCheckboxes($name,$value,$yes,$no){echo '<input name="'.htmlspecialchars($name).'" value="'.($value?'1':'0').'">';}
function admincp_base($module=''){return __PATH_ADMINCP_HOME__.($module===''?'':'?module='.$module);}
class CreditSystem{public function showConfigs(){return [['config_id'=>1,'config_title'=>'HuntPoints'],['config_id'=>2,'config_title'=>'<script>literal</script>']];}}
class ExtraSupport{public function adminCounts(){return ['total'=>0,'open_count'=>0,'closed_count'=>0];}public function getAllTickets(...$args){return [];}public function replyMinLength(): int { return 4; }public function replyMaxLength(): int { return 4000; }public function isActive(): bool { return true; }}
class ExtraKernel{
    public function omniversalSdk(){return currencyDirectoryFixtureSdk(static function(){return (new CreditSystem())->showConfigs();},static function(){return new \WebEngine\Backend\Omniversal\ApiPolicy($GLOBALS['repository'],new \WebEngine\Backend\Support\Logger($GLOBALS['fixture'].'/audit.log'));},null,null,null,null,static function(){
        $database=new class{public function fetchAllOrFail($sql,array $params=[]):array{return [];}};
        return new \WebEngine\Backend\Omniversal\Commerce(new \WebEngine\Backend\Commerce\CreditCurrencies($database,$GLOBALS['repository']->legacy()));
    });}
    public function universal(){++$GLOBALS['extraUniversalCalls'];throw new LogicException('No compatibility discovery permitted in this fixture.');}
    public function config(){return $GLOBALS['repository'];}
    public function connections(){return new class{public function get($n){return new class{public function query_fetch($q,$p=[]){return [];}public function query_fetch_single($q,$p=[]){return null;}public function fetchAllOrFail($q,$p=[]){return [];}public function fetchOneOrFail($q,$p=[]){return null;}};}};}
    public function services(){return new class{public function get($name){return new ExtraSupport();}};}
    public function settings(){return array_replace_recursive(require dirname(__DIR__,2).'/includes/backend/defaults.php',$GLOBALS['repository']->json('backend',[]));}
    public function modules(){return new class{public function all(){return [];}};}
    public function legacyModules(){return [];}
}
function backend(){return new ExtraKernel();}
function extraDom(string $html):DOMXPath{$document=new DOMDocument();$old=libxml_use_internal_errors(true);$document->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($document);}
function extraCharacter(array $post=[]):string{
    $GLOBALS['errors']=[];$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    $GLOBALS['custom']=['map_list'=>[0=>'Lorencia',3=>'Noria'],'character_class'=>[0=>['Dark Wizard'],1=>['Soul Master'],16=>['Dark Knight'],32=>['Elf']]];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/character.php';return ob_get_clean();
}
try{
    $_SESSION=['username'=>'owner','userid'=>1];$_GET=[];
    $configuration=['active'=>true,'actions'=>[],'classchange'=>['allowed_classes'=>[0,16]],'deployment_extension'=>['keep'=>'yes']];
    foreach(['addstats','resetstats','reset','grandreset','clearpk','unstick','rename','classchange'] as $action)$configuration['actions'][$action]=['active'=>true,'zen_cost'=>0,'credit_config'=>1,'credit_cost'=>0];
    $configuration['actions']['unstick']+=['map'=>0,'x'=>125,'y'=>125];$configuration['actions']['reset']+=['maximum_resets'=>1000,'keep_stats'=>true];
    $configuration['actions']['clearskilltree']=['active'=>true,'zen_cost'=>0,'credit_config'=>1,'credit_cost'=>0,'required_level'=>400,'required_master_level'=>1];
    $repository->save('webengine',['SQL_DB_NAME'=>'MuOnline','server_files'=>'xteam']);
    $repository->save('characterpanel',$configuration);$html=extraCharacter();$dom=extraDom($html);
    extraCheck($dom->query('//details')->length===11,'Nine character services, character market and available classes have expandable sections.');
    extraCheck($dom->query('//select[@name="unstick_map"]/option[@value="3"]')->length===1,'Maps show their known names rather than requiring numeric codes.');
    extraCheck($dom->query('//input[@name="allowed_classes[]" and @value="32"]')->length===1&&$dom->query('//input[@name="allowed_classes[]" and @value="1"]')->length===0,'Classes are selectable by name and exclude unconfigured evolutions.');
    // A draft without reviewed display content carries neutral numeric labels.
    // The administration publishes the standard class name instead.
    $GLOBALS['custom']=['map_list'=>[0=>'Lorencia'],'character_class'=>[0=>['Class 0'],16=>['Class 16'],32=>['Class 32']]];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/character.php';$placeholderHtml=ob_get_clean();$placeholderDom=extraDom($placeholderHtml);
    extraCheck($placeholderDom->query('//label[contains(text(),"Dark Wizard")]')->length===1&&$placeholderDom->query('//label[contains(text(),"Dark Knight")]')->length===1&&strpos($placeholderHtml,'Class 0')===false,'Neutral numeric class labels are published as the standard class names.');
    extraCheck(strpos($html,'&lt;script&gt;literal&lt;/script&gt;')!==false&&$dom->query('//script[not(@src)]')->length===0,'Credit configuration names cannot inject scripts.');
    extraCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Character configuration has a form token.');
    $post=['save_character'=>'1','active'=>'1','allowed_classes'=>['0','32']];
    foreach($configuration['actions'] as $action=>$settings)foreach($settings as $name=>$value)$post[$action.'_'.$name]=is_bool($value)?($value?'1':'0'):(string)$value;
    $post['unstick_map']='3';extraCharacter($post);$saved=$repository->json('characterpanel');
    extraCheck($saved['actions']['unstick']['map']===3&&$saved['classchange']['allowed_classes']===[0,32],'The real controller saves selected map/class values.');
    extraCheck($saved['deployment_extension']===$configuration['deployment_extension'],'Character settings preserve extension data.');
    $before=file_get_contents($fixture.'/characterpanel.json');
    foreach([['allowed_classes',['999']],['allowed_classes','0,32'],['unstick_x','256'],['unstick_map','255'],['reset_maximum_resets','-1'],['rename_credit_cost','1e9'],['active','true']] as $invalid){$bad=$post;$bad[$invalid[0]]=$invalid[1];extraCharacter($bad);extraCheck(file_get_contents($fixture.'/characterpanel.json')===$before,'Invalid classes, coordinates, costs and flags do not rewrite settings.');}
    $csrfValid=false;extraCharacter($post);extraCheck(file_get_contents($fixture.'/characterpanel.json')===$before,'Character CSRF rejection leaves settings untouched.');$csrfValid=true;
    $repository->save('supporttickets',['active'=>true,'module_title'=>'Fixture','max_open_tickets'=>3,'reply_min_length'=>4,'reply_max_length'=>4000,'categories'=>['General'],'extension'=>'keep']);
    $_POST=[];$_GET=[];$_SERVER['REQUEST_METHOD']='GET';ob_start();require dirname(__DIR__,2).'/admincp/modules/supporttickets.php';$supportHtml=ob_get_clean();$supportDom=extraDom($supportHtml);
    extraCheck($supportDom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Support configuration includes its missing token.');
    extraCheck($supportDom->query('//input[@type="number" and @name="setting_max_open"]')->length===1,'Support limits use bounded numeric controls.');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['setting_active'=>'1','setting_title'=>'Help desk','setting_max_open'=>'5','setting_min_len'=>'4','setting_max_len'=>'1000','setting_categories'=>"General\nPayments\nGeneral"];
    supportticketsSaveChanges();$supportSaved=$repository->json('supporttickets');
    extraCheck($supportSaved['categories']===['General','Payments']&&$supportSaved['max_open_tickets']===5&&$supportSaved['extension']==='keep','Support saves bounded values, deduplicated categories and extension data.');
    $supportBefore=file_get_contents($fixture.'/supporttickets.json');
    foreach([['setting_max_open','0'],['setting_max_open','101'],['setting_min_len','1001'],['setting_categories',str_repeat('x',65)]] as $invalid){$valid=$_POST;$_POST[$invalid[0]]=$invalid[1];try{supportticketsSaveChanges();throw new RuntimeException('Expected validation.');}catch(DomainException $error){extraCheck(file_get_contents($fixture.'/supporttickets.json')===$supportBefore,'Invalid support configuration cannot write partial changes.');}$_POST=$valid;}
    $supportCanConfigure=false;try{supportticketsSaveChanges();throw new RuntimeException('Expected permission rejection.');}catch(DomainException $error){extraCheck(file_get_contents($fixture.'/supporttickets.json')===$supportBefore,'Support moderators cannot change system configuration.');}
    $GLOBALS['extraUniversalCalls']=0;
    $_POST=[];$_SERVER['REQUEST_METHOD']='GET';ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';$backendDom=extraDom(ob_get_clean());
    extraCheck($GLOBALS['extraUniversalCalls']===0,'Opening the control center never resolves compatibility discovery.');
    extraCheck($backendDom->query('//select[@name="api_max_body"]/option')->length===4&&$backendDom->query('//select[@name="database_shared"]')->length===1,'Backend settings expose readable request-size and connection choices.');
    extraCheck($backendDom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Backend configuration retains protected forms.');
    extraCheck($backendDom->query('//h1[normalize-space(.)="OmniDragon Control Center"]')->length===1,'OmniDragon Control Center replaces the AdminCP interface.');
    extraCheck($backendDom->query('//*[@id="pane-omniversal" and contains(@class,"is-active")]')->length===1,'Omniversal is prioritized without JavaScript.');
    foreach(['OmniDragon Control Center','OmniDragon API','OmniDragon Family'] as $component)extraCheck($backendDom->query('//*[@id="pane-omniversal"]//h3[normalize-space(.)="'.$component.'"]')->length===1,'Omniversal landing separates responsibility: '.$component);
    extraCheck($backendDom->query('//details[contains(@class,"admin-backend-overview") and not(@open)]//div[contains(@class,"admin-backend-status-strip")]')->length===1,'System summary is collapsed by default.');
    extraCheck($backendDom->query('//*[@id="pane-api"]//details[contains(@class,"admin-backend-advanced") and not(@open)]//select[@name="database_shared"]')->length===1,'Connection reuse is inside collapsed advanced settings.');
    extraCheck($backendDom->query('//*[@id="pane-api"]//details//textarea[@name="trusted_proxies"]')->length===1,'Proxy controls remain available in advanced settings.');
    extraCheck($backendDom->query('//*[@id="pane-api"]//details//*[@name="api_enabled" or @name="api_max_body" or @name="api_requests"]')->length===0,'Routine API controls are not collapsed.');
    extraCheck($backendDom->query('//details[contains(@class,"admin-backend-overview")]//*[@role="tabpanel"]')->length===0,'System summary never wraps the settings panels.');
    extraCheck($backendDom->query('//*[@role="tabpanel"]')->length===7&&$backendDom->query('//*[@role="tablist"]//*[@role="tab"]')->length===7,'Omniversal, OmniDragon and existing backend sections remain available.');
    extraCheck($backendDom->query('//*[@id="pane-api"]//form[.//select[@name="api_enabled"] and .//select[@name="database_shared"] and .//textarea[@name="trusted_proxies"] and .//button[@name="save_backend_settings"]]')->length===1,'Advanced fields submit with the original protected API form.');
    $_GET=['tab'=>'database'];$admincpModule='connection_settings';
    ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';$connectionDom=extraDom(ob_get_clean());
    extraCheck($connectionDom->query('//h1[normalize-space(.)="Connection settings"]')->length===1,'Connection settings retains its own page title.');
    extraCheck($connectionDom->query('//*[@id="pane-database" and contains(@class,"is-active")]')->length===1,'Connection route keeps the database panel active without JavaScript.');
    $admincpModule='backend';$_GET=['tab'=>'compatibility'];$_POST=[];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';$inspectDom=extraDom(ob_get_clean());
    extraCheck($GLOBALS['extraUniversalCalls']===0&&$inspectDom->query('//form[.//input[@name="sdk_inspect"] and .//input[@name="csrf_token"]]')->length===1,'Compatibility GET exposes a protected opt-in form without querying databases.');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['sdk_inspect'=>'compatibility'];$csrfValid=false;
    ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';ob_end_clean();
    extraCheck($GLOBALS['extraUniversalCalls']===0,'Rejected diagnostic CSRF never resolves the database manager.');
    $csrfValid=true;$_SESSION['username']='moderator';
    ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';ob_end_clean();
    extraCheck($GLOBALS['extraUniversalCalls']===0,'Non-owner diagnostic POST never resolves the database manager.');
    $_SESSION['username']='owner';
    ob_start();require dirname(__DIR__,2).'/admincp/modules/backend.php';$failedInspection=ob_get_clean();
    extraCheck($GLOBALS['extraUniversalCalls']===1&&strpos($failedInspection,'Database diagnostics are unavailable')!==false,'Authorized diagnostic POST resolves once and safely handles unavailable composition.');
}finally{foreach(glob($fixture.'/*') as $file)unlink($file);rmdir($fixture);}
echo "PASS: $checks character, support and backend configuration checks. Fixtures only; no database writes.\n";
