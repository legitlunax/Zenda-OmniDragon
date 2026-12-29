<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
require_once dirname(__DIR__).'/fixtures/currency-directory-sdk.php';
require_once dirname(__DIR__,2).'/admincp/inc/module-config.php';
$checks=0;
function adminConfigCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function adminConfigReject(callable $operation,string $message):void{try{$operation();}catch(DomainException $error){adminConfigCheck(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function csrf_validate(){return $GLOBALS['fixtureCsrf']??true;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function message($type,$message){$GLOBALS['fixtureMessages'][]=[$type,$message];}
function check_value($value){return $value!==null&&$value!=='';}
function admincp_allowed($module,$method='GET'){return false;}
function config($key,$return=false){return $key==='admins'?['Owner'=>100,'Moderator'=>1]:null;}
function loadConfig($name){return [];}
function backend(){return new class{
    public function config(){return new class{public function json($name,$default=[]){return $default;}};}
    public function omniversalSdk(){++$GLOBALS['fixtureDirectoryResolutions'];return currencyDirectoryFixtureSdk(static function(){if($GLOBALS['fixtureDirectoryFailure']??false)throw new RuntimeException('Private driver detail');return (new CurrencyRowsFixture())->showConfigs();},null,static function(){
        ++$GLOBALS['fixtureWriterResolutions'];$database=new DefinitionWriteFixture();
        return new \WebEngine\Backend\Omniversal\CurrencyDefinitions($database,static function($db,int $id,?array $replacement):void{
            (new \WebEngine\Backend\Commerce\CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts'],'ZendaWeb'))->assertDefinitionChangeAllowed($id,$replacement);
        });
    },static function(){return new \WebEngine\Backend\Omniversal\SchemaCatalog(static function($alias){return new FixtureSchemaDatabase($alias);});},static function(){return new \WebEngine\Backend\Omniversal\VipSettings($GLOBALS['vipRepository'],static function($alias){++$GLOBALS['vipInspectionCalls'];return new class{public function fetchAllOrFail($sql,array $params=[]):array{if($GLOBALS['vipReadFailure']??false)throw new RuntimeException('Private driver detail');return [['COLUMN_NAME'=>'memb___id','DATA_TYPE'=>'varchar'],['COLUMN_NAME'=>'AccountLevel','DATA_TYPE'=>'int'],['COLUMN_NAME'=>'AccountExpireDate','DATA_TYPE'=>'datetime']];}};});});}
    public function logger(){return new class{public function audit(...$args){if($GLOBALS['vipAuditFailure']??false)throw new RuntimeException('Audit unavailable');$GLOBALS['vipAudits'][]=$args;}};}
    public function services(){return $this;}public function get($id){if($id==='rankings.reader')return new NewRankings();if($id!=='tasks')throw new RuntimeException('Unexpected fixture service.');return $this;}public function taskByFile($file){return null;}};}
$GLOBALS['fixtureDirectoryResolutions']=0;
$GLOBALS['fixtureWriterResolutions']=0;
class CurrencyRowsFixture{
    private array $values=[];
    public function showConfigs($single=false){return [['config_id'=>1,'config_title'=>'Coins <script>bad()</script>','config_database'=>'MuOnline','config_table'=>'CashShopData','config_credits_col'=>'WCoinC','config_user_col'=>'AccountID','config_user_col_id'=>'username','config_checkonline'=>1,'config_display'=>1]];}
    public function __call($name,$args){if(strpos($name,'setConfig')===0){$this->values[$name]=$args[0];return;}if(in_array($name,['saveConfig','editConfig','deleteConfig'],true)){$GLOBALS['fixtureWrites'][]=['action'=>$name,'values'=>$this->values];return true;}throw new RuntimeException('Unexpected credit fixture method.');}
}
class DefinitionWriteFixture{
    public bool $active=false;
    public function transaction(callable $work){if($this->active)throw new LogicException('Nested transaction');$this->active=true;$before=$GLOBALS['fixtureWrites'];try{$result=$work($this);return $result;}catch(Throwable $error){$GLOBALS['fixtureWrites']=$before;throw $error;}finally{$this->active=false;}}
    public function query($sql,array $params=[]){if(strpos($sql,'INSERT INTO')!==0&&!$this->active)throw new LogicException('Write outside transaction');if($GLOBALS['fixtureWriteFailure']??false)return false;$GLOBALS['fixtureWrites'][]=['action'=>$sql,'values'=>$params];return true;}
    public function fetchAllOrFail($sql,array $params=[]){if(strpos($sql,'UPDLOCK,HOLDLOCK')!==false&&!$this->active)throw new LogicException('Policy lock outside transaction');if(isset($params[0])&&$params[0]!==1)return [];return (new CurrencyRowsFixture())->showConfigs();}
    public function fetchOneOrFail($sql,array $params=[]){if(strpos($sql,'OBJECT_ID')!==false)return ['object_id'=>!empty($GLOBALS['fixtureObligation'])&&strpos($params[0],'VIPSHOP_ORDERS')!==false?1:null];return !empty($GLOBALS['fixtureObligation'])?['credits_type'=>'credit:1']:null;}
}
class FixtureSchemaDatabase{
    private string $alias;
    public function __construct(string $alias='MuOnline'){$this->alias=$alias;}
    public function fetchAllOrFail($sql,array $params=[]):array{
        $GLOBALS['fixtureSchemaReads'][]=$this->alias;
        if(($GLOBALS['fixtureSchemaFailure']??'')===$this->alias)throw new RuntimeException('Private schema driver detail');
        if(($GLOBALS['fixtureSchemaEmpty']??'')===$this->alias)return [];
        return $this->query_fetch($sql);
    }
    public function query_fetch($sql){if(strpos($sql,'FROM sys.tables')===false)throw new RuntimeException('Only schema metadata is permitted.');return [['schema_name'=>'dbo','table_name'=>'CashShopData','column_name'=>'AccountID'],['schema_name'=>'dbo','table_name'=>'CashShopData','column_name'=>'WCoinC'],['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Name'],['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Money']];}
}
class Connection{public static function Database($alias){return new FixtureSchemaDatabase();}}
class NewRankings{
    public function getById($id){return $id===1?['id'=>1,'title'=>'Existing','slug'=>'existing','query_type'=>'table','query_select'=>'Name, cLevel','query_from'=>'CustomCharacterView','query_join'=>'','query_where'=>'cLevel >= 400','query_orderby'=>'cLevel DESC, Name ASC','results_limit'=>25,'cache_ttl'=>300,'display_template'=>'character_simple','columns_definition'=>'[]','is_active'=>1,'sort_order'=>0]:null;}
    public function loadAllAdmin(){return [$this->getById(1)];}
    public function __call($name,$args){if(!in_array($name,['create','update','delete','toggleActive'],true))throw new RuntimeException('Unexpected ranking fixture method.');$GLOBALS['fixtureWrites'][]=['action'=>$name,'values'=>$args];return true;}
}

if(($argv[1]??'')==='--worker'){
    $module=$argv[2];$scenario=$argv[3];$_GET=[];$_POST=[];$_SESSION=['username'=>in_array($scenario,['denied','denied-get'],true)?'Moderator':'Owner'];$_SERVER['REQUEST_METHOD']='GET';$GLOBALS['fixtureWrites']=$GLOBALS['fixtureMessages']=[];
    $GLOBALS['fixtureDirectoryFailure']=$scenario==='read-failure';$GLOBALS['fixtureWriteFailure']=$scenario==='write-failure';$GLOBALS['fixtureObligation']=in_array($scenario,['used-delete','used-edit','used-cosmetic'],true);
    if($module==='vipconfigs'){
        if($scenario==='denied')$_SERVER['REQUEST_METHOD']='POST';
        $temporary=sys_get_temp_dir().'/vip-admin-'.bin2hex(random_bytes(6));mkdir($temporary);$GLOBALS['vipRepository']=new \WebEngine\Backend\Config\Repository($temporary);$GLOBALS['vipInspectionCalls']=0;$GLOBALS['vipAudits']=[];
        try{
            $mapping=\WebEngine\Backend\Commerce\VipConfiguration::resolve([],[]);
            if(in_array($scenario,['save','csrf','stale','invalid-column','read-failure','audit-failure'],true)){
                $_SERVER['REQUEST_METHOD']='POST';$_POST=$mapping+['save_vip'=>'1','vip_version'=>hash('sha256',json_encode($mapping))];
                $GLOBALS['fixtureCsrf']=$scenario!=='csrf';$GLOBALS['vipReadFailure']=$scenario==='read-failure';$GLOBALS['vipAuditFailure']=$scenario==='audit-failure';
                if($scenario==='stale')$_POST['vip_version']='stale';if($scenario==='invalid-column')$_POST['vip_level_col']='Missing';
            }
            ob_start();require dirname(__DIR__,2).'/admincp/modules/vipconfigs.php';$html=ob_get_clean();
            echo json_encode(['html'=>$html,'resolutions'=>$GLOBALS['fixtureDirectoryResolutions'],'schema_reads'=>$GLOBALS['fixtureSchemaReads']??[],'writes'=>$GLOBALS['fixtureWrites'],'messages'=>$GLOBALS['fixtureMessages'],'saved'=>is_file($temporary.'/vip.json'),'inspection_calls'=>$GLOBALS['vipInspectionCalls'],'audits'=>$GLOBALS['vipAudits']],JSON_THROW_ON_ERROR);
        }finally{foreach(glob($temporary.'/*')?:[] as $path)unlink($path);rmdir($temporary);}exit;
    }
    if(strpos($scenario,'legacy-')===0){
        require dirname(__DIR__,2).'/includes/classes/class.credits.php';
        $legacy=(new ReflectionClass(CreditSystem::class))->newInstanceWithoutConstructor();
        $values=['_configId'=>1,'_configTitle'=>'My Coins','_configDatabase'=>'MuOnline','_configTable'=>'CashShopData','_configCreditsCol'=>'WCoinC','_configUserCol'=>'AccountID','_configUserColId'=>'username','_configCheckOnline'=>1,'_configDisplay'=>1];
        foreach($values as $name=>$value){$property=new ReflectionProperty(CreditSystem::class,$name);$property->setAccessible(true);$property->setValue($legacy,$value);}
        $method=['legacy-create'=>'saveConfig','legacy-update'=>'editConfig','legacy-delete'=>'deleteConfig'][$scenario];$legacy->$method();
        echo json_encode(['writes'=>$GLOBALS['fixtureWrites'],'writer_resolutions'=>$GLOBALS['fixtureWriterResolutions']],JSON_THROW_ON_ERROR);exit;
    }
    if($module==='creditsconfigs'){
        $post=['new_submit'=>'1','new_title'=>'My coins','new_database'=>'MuOnline','new_table'=>'CashShopData','new_credits_column'=>'WCoinC','new_user_column'=>'AccountID','new_user_column_id'=>'username','new_checkonline'=>'1','new_display'=>'1'];
        if($scenario==='get-delete')$_GET=['delete'=>'1'];
        if(in_array($scenario,['save','invalid-sql','csrf','write-failure','read-failure','denied'],true))$_POST=$post;
        if($scenario==='invalid-sql'){$_POST['new_table']='__custom__';$_POST['new_table_custom']='CashShopData; DROP TABLE MEMB_INFO';}
        if($scenario==='delete')$_POST=['delete_credit'=>'1','admin_confirm'=>'1'];
        if($scenario==='unconfirmed')$_POST=['delete_credit'=>'1'];
        if($scenario==='used-delete')$_POST=['delete_credit'=>'1','admin_confirm'=>'1'];
        if(in_array($scenario,['edit','used-edit','used-cosmetic','missing-target'],true)){
            foreach($post as $key=>$value)if(strpos($key,'new_')===0)$_POST['edit_'.substr($key,4)]=$value;
            $_POST['edit_id']=$scenario==='missing-target'?'99':'1';$_POST['edit_credits_column']='__custom__';$_POST['edit_credits_column_custom']='OtherCoin';
            if($scenario==='used-cosmetic'){$_POST['edit_credits_column']='WCoinC';$_POST['edit_title']='Renamed Coins';}
        }
    }else{
        $post=['save_ranking'=>'1','edit_id'=>'','ranking_type'=>'general','title'=>'Custom levels','slug'=>'custom-levels','results_limit'=>'25','cache_ttl'=>'300','sort_order'=>'0','is_active'=>'1','gen_columns'=>['C.Name','C.cLevel'],'query_where'=>'','query_orderby'=>\WebEngine\Backend\Game\RankingPresets::definitions()['general']['orderby']];
        if($scenario==='get-delete')$_GET=['action'=>'delete','id'=>'1'];
        if(in_array($scenario,['save','invalid-sql','invalid-column','csrf','saved-custom'],true))$_POST=$post;
        if($scenario==='invalid-sql')$_POST['query_where']='1=1; DELETE FROM Character';
        if($scenario==='invalid-column')$_POST['gen_columns']=['C.Name','C.cLevel; DROP TABLE Character'];
        if($scenario==='saved-custom'){$_POST['edit_id']='1';$_POST['ranking_type']='saved';}
        if($scenario==='delete')$_POST=['ranking_action'=>'delete','ranking_id'=>'1','admin_confirm'=>'1'];
        if($scenario==='unconfirmed')$_POST=['ranking_action'=>'delete','ranking_id'=>'1'];
    }
    if($_POST)$_SERVER['REQUEST_METHOD']='POST';$GLOBALS['fixtureCsrf']=$scenario!=='csrf';
    ob_start();require dirname(__DIR__,2).'/admincp/modules/'.$module.'.php';$html=ob_get_clean();
    echo json_encode(['writes'=>$GLOBALS['fixtureWrites'],'messages'=>$GLOBALS['fixtureMessages'],'html'=>$html,'directory_resolutions'=>$GLOBALS['fixtureDirectoryResolutions'],'writer_resolutions'=>$GLOBALS['fixtureWriterResolutions']],JSON_THROW_ON_ERROR);exit;
}

foreach(['addstats','buyzen','clearpk','clearskilltree','contact','downloads','email','forgotpassword','login','myaccount','myemail','mypassword','newrankings','news','profiles','register','reset','resetstats','unstick','vote','marketchar','castlesiege'] as $module){
    $schema=admincp_module_schema($module);$input=$current=[];
    foreach($schema as $name=>$rule){$value='1';if($rule['type']==='text')$value=$rule['key']==='default_ranking'?'existing':'Example';if($rule['type']==='email')$value='fixture@example.invalid';if($rule['type']==='identifier')$value=$rule['key']==='tabla_moneda'?'dbo.CashShopData':'WCoinC';if($rule['type']==='secret')$value='';if($rule['key']==='session_timeout')$value='3600';$input[$name]=$value;$current[$rule['key']]=$rule['type']==='secret'?'fixture-secret':$value;}
    if($module==='castlesiege'){$input['setting_stage_startday']=['Monday'];$input['setting_stage_endday']=['Sunday'];$input['setting_stage_starttime']=['12:30'];$input['setting_stage_endtime']=['23:59'];}
    $validated=admincp_validate_module_post($module,$input,$current);
    adminConfigCheck(count($validated)>=count($schema),'The '.$module.' form validates all declared fields.');
    $bad=$input;$first=array_key_first($schema);$bad[$first]='2';adminConfigReject(static function()use($module,$bad,$current){admincp_validate_module_post($module,$bad,$current);},'Module toggles accept only enabled or disabled.');
}
$email=['setting_1'=>'1','setting_2'=>'fixture@example.invalid','setting_3'=>'Fixture','setting_4'=>'1','setting_5'=>'smtp.example.invalid','setting_6'=>'587','setting_7'=>'fixture','setting_8'=>''];
adminConfigCheck(admincp_validate_module_post('email',$email,['smtp_pass'=>'original-secret'])['setting_8']==='original-secret','Blank SMTP password preserves the saved secret.');
$email['setting_8_clear']='1';adminConfigCheck(admincp_validate_module_post('email',$email,['smtp_pass'=>'original-secret'])['setting_8']==='','Explicit clearing removes the SMTP password.');
$email['setting_6']='65536';adminConfigReject(static function()use($email){admincp_validate_module_post('email',$email);},'SMTP ports must be in the network port range.');
adminConfigReject(static function(){admincp_sql_identifier('Coins;DELETE FROM Character','Table',true);},'SQL statements are rejected as identifiers.');
adminConfigCheck(admincp_sql_identifier('[dbo].[CustomCoins]','Table',true)==='[dbo].[CustomCoins]','Qualified custom mappings remain available.');
$select=admincp_credit_select('credit_config','99');adminConfigCheck(strpos($select,'value="99" selected')!==false&&strpos($select,'&lt;script&gt;')!==false,'Credit selectors escape titles and retain saved missing IDs.');
$creditPost=['setting_1'=>'1','setting_2'=>'0','setting_3'=>'99','setting_4'=>'0'];
adminConfigCheck(admincp_validate_module_post('clearpk',$creditPost,['credit_config'=>'99'])['setting_3']==='99','A saved missing currency remains valid without silently selecting a different target.');
adminConfigReject(static function()use($creditPost){admincp_validate_module_post('clearpk',$creditPost,['credit_config'=>'1']);},'A newly submitted unknown currency is refused.');
$before=$GLOBALS['fixtureDirectoryResolutions'];$creditPost['setting_3']='0';admincp_validate_module_post('clearpk',$creditPost);
adminConfigCheck($GLOBALS['fixtureDirectoryResolutions']===$before,'Explicit no-currency validation does not resolve the private directory.');
$GLOBALS['fixtureDirectoryFailure']=true;
foreach(['select','validate-saved'] as $operation){
    try{if($operation==='select')admincp_credit_select('credit_config','99');else{$creditPost['setting_3']='99';admincp_validate_module_post('clearpk',$creditPost,['credit_config'=>'99']);}throw new LogicException('Expected directory refusal.');}
    catch(RuntimeException $error){adminConfigCheck($error->getMessage()==='Currency directory is unavailable. Please try again.','A failed SDK read refuses '.$operation.' rather than treating failure as an empty directory or trusting a saved ID.');}
}
$GLOBALS['fixtureDirectoryFailure']=false;
$before=$GLOBALS['fixtureDirectoryResolutions'];$GLOBALS['fixtureCsrf']=false;$_SERVER['REQUEST_METHOD']='POST';
try{admincp_require_post();admincp_validate_module_post('clearpk',$creditPost);throw new LogicException('Expected token refusal.');}catch(Exception $error){adminConfigCheck($GLOBALS['fixtureDirectoryResolutions']===$before&&strpos($error->getMessage(),'Invalid request token')!==false,'CSRF guard refuses before currency validation resolves the SDK.');}
$GLOBALS['fixtureCsrf']=true;$_SERVER['REQUEST_METHOD']='GET';
$catalog=admincp_database_catalog();adminConfigCheck(isset($catalog['MuOnline']['CashShopData']['WCoinC'])&&isset($catalog['Me_MuOnline']['Character']['Money']),'Both database aliases provide current table and column choices from read-only schema metadata.');
$GLOBALS['fixtureSchemaFailure']='MuOnline';$catalog=admincp_database_catalog();
adminConfigCheck(isset($catalog['MuOnline']['GameShop_Data']['WCoinC'])&&!isset($catalog['Me_MuOnline']['GameShop_Data']),'Failed game discovery retains administration hints without replacing discovered account metadata.');
$GLOBALS['fixtureSchemaFailure']='';$GLOBALS['fixtureSchemaEmpty']='Me_MuOnline';$catalog=admincp_database_catalog();
adminConfigCheck(isset($catalog['Me_MuOnline']['MEMB_INFO']['MemberPoints'])&&!isset($catalog['MuOnline']['MEMB_INFO']),'Successful empty discovery retains the same administration fallback choices.');
$GLOBALS['fixtureSchemaEmpty']='';

$worker=static function(string $module,string $scenario):array{
    $process=proc_open([PHP_BINARY,__FILE__,'--worker',$module,$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));
    if(!is_resource($process))throw new RuntimeException('Could not run admin fixture.');fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
    if($status!==0||$error!=='')throw new RuntimeException('Admin fixture failed: '.$error);return json_decode($output,true,512,JSON_THROW_ON_ERROR);
};
foreach(['creditsconfigs','newrankings_manager'] as $module){
    foreach(['get-delete','csrf','invalid-sql','unconfirmed'] as $scenario){$result=$worker($module,$scenario);adminConfigCheck(!$result['writes'],'The real '.$module.' page rejects '.$scenario.' without writes.');}
    $result=$worker($module,'save');adminConfigCheck(count($result['writes'])===1,'The real '.$module.' page can save a valid selected configuration.');
    $result=$worker($module,'delete');adminConfigCheck(count($result['writes'])===1,'The real '.$module.' page accepts a confirmed POST delete.');
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($result['html']);libxml_clear_errors();$dom=new DOMXPath($doc);
    foreach($dom->query('//form[@method="post"]') as $form)adminConfigCheck($dom->query('.//input[@name="csrf_token"]',$form)->length===1,'Every mutation form retains exactly one security token.');
    adminConfigCheck($dom->query('//script')->length===0&&!preg_match('/\bon(?:click|change|submit)=/',$result['html']),'Configuration interfaces have no injected scripts or inline event handlers.');
}
foreach(['used-delete','used-edit','missing-target','write-failure','read-failure','denied','denied-get'] as $scenario){$result=$worker('creditsconfigs',$scenario);adminConfigCheck(!$result['writes'],'Currency definitions refuse '.$scenario.' without durable writes.');if(in_array($scenario,['denied','denied-get'],true))adminConfigCheck($result['directory_resolutions']===0&&$result['writer_resolutions']===0,'Role denial occurs before private SDK resolution: '.$scenario);}
foreach(['csrf','unconfirmed','invalid-sql'] as $scenario){$result=$worker('creditsconfigs',$scenario);adminConfigCheck($result['writer_resolutions']===0,'Invalid mutation never resolves the writer: '.$scenario);}
$result=$worker('creditsconfigs','edit');adminConfigCheck(count($result['writes'])===1&&$result['writes'][0]['values']['id']===1&&$result['writes'][0]['values']['creditscol']==='OtherCoin','Definition edits preserve exact target and normalized custom column.');
$result=$worker('creditsconfigs','used-cosmetic');adminConfigCheck(count($result['writes'])===1&&$result['writes'][0]['values']['title']==='Renamed Coins','Existing obligations still permit a title-only update that preserves the destination.');
foreach(['legacy-create','legacy-update','legacy-delete'] as $scenario){$result=$worker('creditsconfigs',$scenario);adminConfigCheck(count($result['writes'])===1&&$result['writer_resolutions']===1,'Legacy mutation method delegates to canonical typed writer: '.$scenario);}
foreach(['denied','denied-get'] as $scenario){$result=$worker('vipconfigs',$scenario);adminConfigCheck($result['resolutions']===0&&$result['schema_reads']===[]&&$result['writes']===[]&&count($result['messages'])===1,'VIP page denies before private discovery for '.$scenario);}
$result=$worker('vipconfigs','get');adminConfigCheck(strpos($result['html'],'name="vip_version"')!==false&&$result['schema_reads']===['MuOnline','Me_MuOnline']&&$result['writes']===[],'Authorized VIP GET renders versioned mapping controls using SDK-discovered choices without writes.');
foreach(['csrf','stale','invalid-column','read-failure'] as $scenario){$result=$worker('vipconfigs',$scenario);adminConfigCheck(!$result['saved']&&$result['audits']===[]&&$result['messages'][0][0]==='error','VIP SDK refuses invalid administration save without persistence/audit: '.$scenario);if($scenario==='csrf')adminConfigCheck($result['inspection_calls']===0,'CSRF refusal precedes VIP save-time schema inspection.');}
$result=$worker('vipconfigs','save');adminConfigCheck($result['saved']&&count($result['audits'])===1&&$result['messages'][0][0]==='success','VIP page saves through canonical SDK and audits afterward.');
$result=$worker('vipconfigs','audit-failure');adminConfigCheck($result['saved']&&$result['messages'][0][0]==='error','Audit failure preserves existing save-before-audit outcome, not a claimed rollback.');
$result=$worker('newrankings_manager','invalid-column');adminConfigCheck(!$result['writes'],'Unsupported ranking columns are rejected before creating a query.');
$result=$worker('newrankings_manager','saved-custom');$definition=$result['writes'][0]['values'][1];adminConfigCheck($definition['query_from']==='CustomCharacterView'&&$definition['query_where']==='cLevel >= 400'&&$definition['query_orderby']==='cLevel DESC, Name ASC','Editing a saved custom ranking preserves its valid existing query exactly.');
echo "PASS: $checks typed admin configuration and real mutation checks. Synthetic services only; no live SQL or configuration writes.\n";
