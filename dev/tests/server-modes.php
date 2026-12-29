<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Isolated Server Mode checks. Metadata is mocked; real SQL and configuration are never written. */
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\ServerModes;

final class ServerModeMetadataDatabase extends dB
{
    private array $rows;
    public array $queries=[];
    public function __construct(array $rows){$this->rows=$rows;$this->dead=false;}
    public function fetchAllOrFail($sql,array $params=[]):array
    {
        $this->queries[]=['sql'=>$sql,'params'=>$params];return $this->rows;
    }
}

function serverModeRegistrations():array
{
    return [
        'igcn'=>['name'=>'IGCN','file'=>'igcn.tables.php'],
        'xteam'=>['name'=>'X-Team / MuEmu / Louis','file'=>'xteam.tables.php'],
        'custom'=>['name'=>'Custom (IGCN Based)','file'=>'custom.tables.php'],
        'future-deployed'=>['name'=>'Verified deployment adapter','file'=>'future.tables.php'],
    ];
}
if(($argv[1]??'')==='--load-worker'){
    $modes=new ServerModes($argv[2],new Repository($argv[2].'/includes/config'),serverModeRegistrations());
    $GLOBALS['config']=['adapter_marker'=>'global-account-config'];
    $GLOBALS['webengine']=['adapter_marker'=>'global-webengine-registry'];
    $GLOBALS['lang']=['adapter_marker'=>'global-translation'];
    $custom=$modes->load($argv[3]);
    $conflict=false;
    if(($argv[4]??'')==='conflict'){
        try{$modes->load('igcn');}catch(DomainException $error){$conflict=true;}
    }
    echo json_encode([
        'table'=>defined('_TBL_MI_')?_TBL_MI_:null,
        'column'=>defined('_CLMN_USERNM_')?_CLMN_USERNM_:null,
        'classes'=>count($custom['character_class']??[]),
        'fixture'=>$custom['fixture']??null,
        'trusted'=>defined('_FIXTURE_TRUSTED_ADAPTER_')?_FIXTURE_TRUSTED_ADAPTER_:null,
        'global_config'=>$custom['global_config']??null,
        'global_webengine'=>$custom['global_webengine']??null,
        'global_lang'=>$custom['global_lang']??null,
        'conflict'=>$conflict,
    ],JSON_THROW_ON_ERROR);
    exit;
}
$checks=0;
function serverModeCheck(bool $ok,string $label):void
{
    global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;
}
function serverModeReject(callable $operation,string $label):void
{
    try{$operation();}catch(DomainException $error){serverModeCheck(true,$label);return;}
    throw new RuntimeException('FAIL: '.$label.' did not reject the operation.');
}
function serverModeMetadata(array $catalog):array
{
    $result=[];
    foreach($catalog as $group){
        $connection=$group['connection'];$table=$group['table']['value'];
        foreach($group['columns'] as $column)$result[$connection][]=['table_name'=>$table,'column_name'=>$column['value']];
    }
    return $result;
}
function serverModeFetcher(array $metadata,array &$calls):callable
{
    return static function(string $connection)use($metadata,&$calls):array{$calls[]=$connection;return $metadata[$connection]??[];};
}
function serverModeWorker(string $runtime,string $profile,bool $conflict=false):array
{
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--load-worker',$runtime,$profile,$conflict?'conflict':''],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Could not start isolated mapping worker.');
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    serverModeCheck($exit===0&&$err==='','Mapping worker completes without warnings: '.$err);
    return json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
$runtime=__DIR__.'/runtime-server-modes-'.bin2hex(random_bytes(6));
mkdir($runtime.'/includes/config',0700,true);
foreach(['igcn.tables.php','xteam.tables.php','custom.tables.php'] as $file)copy($root.'/includes/config/'.$file,$runtime.'/includes/config/'.$file);
file_put_contents($runtime.'/includes/config/future.tables.php',"<?php define('_FIXTURE_TRUSTED_ADAPTER_','loaded'); \$custom=['fixture'=>'preserved','global_config'=>\$config['adapter_marker']??null,'global_webengine'=>\$webengine['adapter_marker']??null,'global_lang'=>\$lang['adapter_marker']??null];");
$repo=new Repository($runtime.'/includes/config');
$initial=[
    'server_files'=>'xteam','SQL_USE_2_DB'=>true,'SQL_DB_PASS'=>'fixture-secret-never-rendered',
    'website_title'=>'Existing website','admins'=>['owner'=>100],'preserved_extension'=>['setting'=>17],
];
$repo->save('webengine',$initial);
$modes=new ServerModes($runtime,$repo,serverModeRegistrations());
try{
    serverModeCheck($modes->active()==='xteam','Current server adapter remains selected.');
    $profiles=$modes->profiles();
    foreach(['xteam','igcn','custom','mudevs-s21','igcn-s21','mspro','future-deployed'] as $profile)serverModeCheck(isset($profiles[$profile]),'Registered or future draft is listed: '.$profile);
    $draft=$modes->draft('mudevs-s21');
    serverModeCheck($draft['base']==='xteam'&&$draft['mappings']===[],'MUDevs S21 starts as an unverified editable X-Team-based draft.');
    serverModeCheck($modes->draft('igcn-s21')['base']==='igcn','IGCN S21 starts from the IGCN base.');
    serverModeCheck($repo->json('webengine')===$initial,'Listing future profiles does not persist or activate them.');
    $msproMetadata = serverModeMetadata($modes->catalog('mspro'));
    $msproMetadata['MuOnline'][] = ['table_name'=>'MSPro Extra Objects', 'column_name'=>'Unused-Field'];
    $msproCalls = [];
    serverModeCheck($modes->check('mspro', serverModeFetcher($msproMetadata, $msproCalls))['ok'], 'MSPRO profile checking validates its exact required mappings despite unmappable auxiliary objects.');
    $modes->activate('mspro', $modes->revision(), serverModeFetcher($msproMetadata, $msproCalls));
    $msproLoaded = serverModeWorker($runtime, 'mspro');
    serverModeCheck($modes->active() === 'mspro' && $msproLoaded['table'] === 'MEMB_INFO' && $msproLoaded['column'] === 'memb___id', 'Reviewed synthetic MSPRO mappings activate and load through the common browser/API loader.');
    $repo->save('webengine', $initial);
    $modes = new ServerModes($runtime, $repo, serverModeRegistrations());
    serverModeReject(static function()use($modes){$modes->load('igcn-s21');},'An unactivated future draft cannot load at runtime.');
    $deployed=serverModeRegistrations();$deployed['mudevs-s21']=['name'=>'Verified MUDevs deployment','file'=>'future.tables.php'];
    $deployedModes=new ServerModes($runtime,$repo,$deployed);
    serverModeCheck($deployedModes->profiles()['mudevs-s21']['name']==='Verified MUDevs deployment'&&$deployedModes->profiles()['mudevs-s21']['base']==='mudevs-s21','A trusted deployed vendor adapter replaces its preparation template.');
    foreach(['xteam'=>'mudevs-s21','igcn'=>'igcn-s21'] as $base=>$preparation){
        $legacyOnly=serverModeRegistrations();$legacyOnly[$base]=['name'=>'Legacy deployed '.$base,'file'=>'future.tables.php'];
        $legacyModes=new ServerModes($runtime,$repo,$legacyOnly);$legacyProfiles=$legacyModes->profiles();
        serverModeCheck(isset($legacyProfiles[$base])&&!$legacyProfiles[$base]['editable']&&!isset($legacyProfiles[$preparation]),'An uncataloged deployed '.$base.' replacement remains usable without generating an invalid preparation draft.');
    }
    $catalog=$modes->catalog('xteam');
    serverModeCheck(count($catalog)>5,'Existing schema is exposed as grouped tables and columns.');
    $allKeys=[];$connections=[];
    foreach($catalog as $group){
        serverModeCheck(isset($group['label'],$group['connection'],$group['table']['key'],$group['table']['default'],$group['table']['value'],$group['columns']),'Mapping group contains editable identifiers and connection metadata.');
        $allKeys[]=$group['table']['key'];$connections[]=$group['connection'];
        foreach($group['columns'] as $key=>$column){$allKeys[]=$key;serverModeCheck(isset($column['default'],$column['value'],$column['label']),'Mapping column includes default, current and label.');}
    }
    serverModeCheck(in_array('_TBL_MI_',$allKeys,true)&&in_array('_CLMN_USERNM_',$allKeys,true),'Account mappings are configurable.');
    serverModeCheck(count($allKeys)===count(array_unique($allKeys)),'Each identifier has a single catalog entry.');
    serverModeCheck(in_array('MuOnline',$connections,true)&&in_array('Me_MuOnline',$connections,true),'Catalog distinguishes game and account database connections.');
    $revision=$modes->revision();
    $overrides=['_TBL_MI_'=>'Season21Members','_CLMN_USERNM_'=>'AccountName'];ksort($overrides);
    $modes->saveDraft('mudevs-s21','MUDevs S21 draft','xteam','Verify the vendor schema before activation.',$overrides,$revision);
    serverModeCheck($modes->active()==='xteam','Saving a future draft never switches the live adapter.');
    serverModeCheck($modes->draft('mudevs-s21')['mappings']===$overrides,'Draft table and column changes are retained.');
    serverModeCheck($modes->revision()!==$revision,'A Server Mode edit invalidates stale revisions.');
    $stored=$repo->json('webengine');
    foreach(['SQL_DB_PASS','website_title','admins','preserved_extension'] as $key)serverModeCheck($stored[$key]===$initial[$key],'Server Mode preserves unrelated setting '.$key.'.');
    serverModeCheck(empty($stored['server_modes']['profiles']['mudevs-s21']['activated']),'An unverified draft is not marked activated.');
    serverModeReject(static function()use($modes,$revision){$modes->saveDraft('mudevs-s21','Stale','xteam','',[],$revision);},'Stale draft writes are rejected.');
    serverModeCheck($repo->json('webengine')===$stored,'A stale draft write preserves the newer settings.');
    foreach(['../escape','UPPER','bad_name','','1profile'] as $id)serverModeReject(static function()use($modes,$id){$modes->saveDraft($id,'Invalid','xteam','',[],$modes->revision());},'Unsafe or invalid profile ID is rejected.');
    serverModeReject(static function()use($modes){$modes->saveDraft('new-s21','Unknown base','../../secret.php','',[],$modes->revision());},'An arbitrary path cannot become a base adapter.');
    serverModeReject(static function()use($modes){$modes->saveDraft('new-s21','Unknown base','unknown','',[],$modes->revision());},'An unknown base adapter is rejected.');
    serverModeReject(static function()use($modes){$modes->saveDraft('xteam','Replaced base','igcn','',[],$modes->revision());},'A registered adapter cannot silently change its base.');
    serverModeReject(static function()use($modes){$modes->saveDraft('mudevs-s21','Bad key','xteam','',['_NOT_A_GAME_MAPPING_'=>'anything'],$modes->revision());},'Unknown mapping keys are rejected.');
    serverModeReject(static function()use($modes){$modes->saveDraft('mudevs-s21','Duplicate column','xteam','',['_CLMN_USERNM_'=>'memb__pwd'],$modes->revision());},'Two logical columns cannot resolve to the same physical column within a table.');
    serverModeReject(static function()use($modes){$modes->saveDraft('mudevs-s21','Duplicate column casing','xteam','',['_CLMN_USERNM_'=>'MEMB__PWD'],$modes->revision());},'Duplicate column mappings are rejected case-insensitively.');
    foreach(['Members;DROP TABLE MEMB_INFO','dbo.Members','[Members]','a-b','a b',str_repeat('a',129),'',[],null] as $identifier)serverModeReject(static function()use($modes,$identifier){$modes->saveDraft('mudevs-s21','Invalid identifier','xteam','',['_TBL_MI_'=>$identifier],$modes->revision());},'Unsafe, oversized or non-scalar SQL identifiers are rejected.');
    serverModeCheck($repo->json('webengine')===$stored,'Rejected identifiers and adapters never mutate configuration.');
    $missingCalls=[];
    $report=$modes->check('mudevs-s21',serverModeFetcher([],$missingCalls));
    serverModeCheck($report['ok']===false&&count($report['groups'])===count($modes->catalog('mudevs-s21')),'Missing schema returns a per-group unsuccessful report.');
    serverModeCheck($repo->json('webengine')===$stored&&$modes->active()==='xteam','A read-only schema check never activates a draft.');
    serverModeReject(static function()use($modes){$modes->activate('mudevs-s21',$modes->revision(),static function(string $connection):array{return [];});},'Activation requires every mapped table and column.');
    serverModeCheck($repo->json('webengine')===$stored,'Failed schema validation leaves live configuration intact.');
    $failureSecret='fixture-sensitive-database-driver-detail';
    try{$modes->activate('mudevs-s21',$modes->revision(),static function(string $connection)use($failureSecret):array{throw new RuntimeException($failureSecret);});throw new RuntimeException('FAIL: Database failure was not rejected.');}
    catch(DomainException $error){serverModeCheck(strpos($error->getMessage(),$failureSecret)===false,'Database failures expose a generic message without driver secrets.');}
    serverModeCheck($repo->json('webengine')===$stored,'Database failure cannot activate or partially save a mode.');
    $metadata=serverModeMetadata($modes->catalog('mudevs-s21'));$calls=[];
    $report=$modes->check('mudevs-s21',serverModeFetcher($metadata,$calls));
    serverModeCheck($report['ok']===true,'Matching metadata accepts an edited draft.');
    serverModeCheck(count($calls)===count(array_unique($calls)),'Each logical database is queried once per schema check.');
    $calls=[];$modes->activate('mudevs-s21',$modes->revision(),serverModeFetcher($metadata,$calls));
    serverModeCheck($modes->active()==='mudevs-s21'&&count($calls)>0,'Activation performs a fresh database check before selecting the mode.');
    $live=$repo->json('webengine');
    serverModeCheck($live['server_modes']['profiles']['mudevs-s21']['overrides']===$overrides&&$live['server_modes']['profiles']['mudevs-s21']['activated']===true,'Successful activation commits the selected mode and immutable live mapping together.');
    $loaded=serverModeWorker($runtime,'mudevs-s21',true);
    serverModeCheck($loaded['table']==='Season21Members'&&$loaded['column']==='AccountName'&&$loaded['classes']>0,'Runtime loads activated table overrides while preserving class configuration.');
    serverModeCheck($loaded['conflict']===true,'Runtime refuses to silently switch constants after a different mode is loaded.');
    $modes->saveDraft('mudevs-s21','MUDevs S21 draft','xteam','New revision pending verification.',['_TBL_MI_'=>'NextMembers'],$modes->revision());
    $pending=$repo->json('webengine');
    serverModeCheck($pending['server_modes']['profiles']['mudevs-s21']['overrides']===$overrides,'Editing an active profile does not change its live mappings.');
    $loaded=serverModeWorker($runtime,'mudevs-s21');
    serverModeCheck($loaded['table']==='Season21Members'&&$loaded['column']==='AccountName','Checkout and website boot continue using the verified mapping while draft changes are pending.');
    $metadata=serverModeMetadata($modes->catalog('mudevs-s21'));
    foreach($metadata as &$rows)foreach($rows as &$row){$row['table_name']=strtolower($row['table_name']);$row['column_name']=strtolower($row['column_name']);}unset($rows,$row);
    $calls=[];serverModeCheck($modes->check('mudevs-s21',serverModeFetcher($metadata,$calls))['ok']===false,'Metadata matching rejects case mismatches conservatively for case-sensitive SQL Server deployments.');
    $partial=serverModeMetadata($modes->catalog('mudevs-s21'));
    foreach($partial as &$rows){foreach($rows as $index=>$row)if($row['table_name']==='NextMembers'&&$row['column_name']==='memb___id'){unset($rows[$index]);break;}}unset($rows);
    $calls=[];serverModeCheck($modes->check('mudevs-s21',serverModeFetcher($partial,$calls))['ok']===false,'A missing required column is detected even when its table exists.');
    $modes->saveDraft('future-local','Future local mode','xteam','Draft for a future verified schema.',[],$modes->revision());
    serverModeCheck(isset($modes->profiles()['future-local'])&&$modes->active()==='mudevs-s21','A new local profile can be added without modifying PHP or selecting it live.');
    $external=serverModeWorker($runtime,'future-deployed');
    serverModeCheck($external['fixture']==='preserved'&&$external['trusted']==='loaded','Trusted registered PHP adapters preserve their original runtime behavior.');
    serverModeCheck($external['global_config']==='global-account-config'&&$external['global_webengine']==='global-webengine-registry'&&$external['global_lang']==='global-translation','Trusted legacy adapters retain access to bootstrap configuration, registry and translation globals.');
    serverModeReject(static function()use($modes){$modes->saveDraft('future-deployed','Rewrite trusted adapter','xteam','',[],$modes->revision());},'Admin mappings cannot overwrite a deployed PHP adapter.');
    $before=$modes->revision();$concurrentRepo=new Repository($runtime.'/includes/config');
    $concurrentRepo->patchLegacy(['website_title'=>'A concurrent Website Settings edit','SQL_DB_PASS'=>'latest-stored-secret']);
    $repo->forget('webengine');
    serverModeCheck($modes->revision()===$before,'Unrelated Website Settings edits do not invalidate a Server Mode revision.');
    $modes->saveDraft('future-local','Future local mode','xteam','Saved after concurrent website settings.',[],$before);
    serverModeCheck($repo->json('webengine')['website_title']==='A concurrent Website Settings edit'&&$repo->legacy()['SQL_DB_PASS']==='latest-stored-secret','Locked Server Mode updates preserve concurrent unrelated settings and credentials.');    $latest=$repo->json('webengine');
    serverModeReject(static function()use($modes,$before){$modes->activate('future-local',$before,static function(string $connection):array{throw new RuntimeException('Metadata must not run for a stale form.');});},'A stale activation is rejected before database access.');
    serverModeCheck($repo->json('webengine')===$latest,'A stale activation cannot overwrite a newer draft.');
    $beforeSelection=$modes->revision();$modes->selectRegistered('future-deployed',$beforeSelection);
    serverModeCheck($modes->active()==='future-deployed','An existing noneditable deployed adapter can still be selected.');
    serverModeCheck($repo->json('webengine')['server_modes']===$latest['server_modes'],'Selecting a deployed adapter preserves all saved drafts and verified mappings.');
    serverModeReject(static function()use($modes,$beforeSelection){$modes->selectRegistered('future-deployed',$beforeSelection);},'Stale deployed-adapter selection is rejected.');
    foreach(['xteam','mudevs-s21','not-installed'] as $profile)serverModeReject(static function()use($modes,$profile){$modes->selectRegistered($profile,$modes->revision());},'Editable or unknown profiles cannot bypass schema validation using deployed-adapter selection.');
    $beforeDeletion=$repo->json('webengine');
    serverModeCheck($modes->profiles()['future-local']['deletable'],'A saved unactivated custom draft offers deletion.');
    foreach(['xteam','igcn','custom','future-deployed','mudevs-s21','igcn-s21'] as $profile){
        serverModeCheck(!$modes->profiles()[$profile]['deletable'],'Registered defaults and preparation profiles never offer deletion: '.$profile);
        serverModeReject(static function()use($modes,$profile){$modes->deleteDraft($profile,$modes->revision());},'Default or deployed profile cannot be deleted: '.$profile);
    }
    serverModeReject(static function()use($modes){$modes->deleteDraft('not-saved',$modes->revision());},'An unknown draft cannot be deleted.');
    serverModeReject(static function()use($modes){$modes->deleteDraft('../escape',$modes->revision());},'Invalid deletion IDs are rejected.');
    serverModeCheck($repo->json('webengine')===$beforeDeletion,'Rejected deletions preserve configuration.');
    $stale=$modes->revision();$concurrentRepo->forget('webengine');
    $concurrentModes=new ServerModes($runtime,$concurrentRepo,serverModeRegistrations());
    $concurrentModes->saveDraft('keep-local','Keep this profile','igcn','Independent draft',[],$concurrentModes->revision());
    serverModeReject(static function()use($modes,$stale){$modes->deleteDraft('future-local',$stale);},'Deletion rejects a form saved before another profile was created.');
    $repo->forget('webengine');$beforeDeletion=$repo->json('webengine');
    $activeFixture=$beforeDeletion;$activeFixture['server_files']='future-local';$repo->save('webengine',$activeFixture);
    serverModeCheck(!$modes->profiles()['future-local']['deletable'],'Even an unactivated draft is protected when referenced as active.');
    serverModeReject(static function()use($modes){$modes->deleteDraft('future-local',$modes->revision());},'Active profile cannot be deleted by a direct service call.');
    serverModeCheck($repo->json('webengine')===$activeFixture,'Active deletion failure leaves configuration intact.');
    $committedFixture=$beforeDeletion;$committedFixture['server_modes']['profiles']['future-local']['activated']=true;$repo->save('webengine',$committedFixture);
    serverModeCheck(!$modes->profiles()['future-local']['deletable'],'An inactive committed custom profile is not an unactivated draft.');
    serverModeReject(static function()use($modes){$modes->deleteDraft('future-local',$modes->revision());},'Previously activated custom profiles cannot be deleted as drafts.');
    $repo->save('webengine',$beforeDeletion);$deleteRevision=$modes->revision();
    serverModeCheck($modes->deleteDraft('future-local',$deleteRevision)==='future-deployed','Deletion returns the unchanged active profile for redirect.');
    $expectedDeletion=$beforeDeletion;unset($expectedDeletion['server_modes']['profiles']['future-local']);
    serverModeCheck($repo->json('webengine')===$expectedDeletion&&!isset($modes->profiles()['future-local']),'Deletion removes only the chosen saved record and preserves every unrelated setting and profile.');
    serverModeCheck($modes->revision()!==$deleteRevision,'Deletion invalidates previously rendered Server Mode forms.');
    serverModeReject(static function()use($modes,$deleteRevision){$modes->deleteDraft('future-local',$deleteRevision);},'A repeated stale deletion is rejected.');
    serverModeReject(static function()use($modes){$modes->deleteDraft('future-local',$modes->revision());},'A repeated deletion with a current revision is rejected because the draft is gone.');
    serverModeCheck($repo->json('webengine')===$expectedDeletion,'Duplicate deletion cannot remove another draft or change the active mapping.');
    $limitStored=$repo->json('webengine');$limitStored['server_modes']['profiles']=[];
    for($i=0;$i<32;$i++)$limitStored['server_modes']['profiles']['limit-'.$i]=['name'=>'Limit fixture '.$i,'base'=>'xteam','notes'=>'','draft'=>[],'overrides'=>[],'activated'=>false];
    $repo->save('webengine',$limitStored);$atLimit=new ServerModes($runtime,$repo,serverModeRegistrations());
    serverModeReject(static function()use($atLimit){$atLimit->saveDraft('limit-overflow','Too many','xteam','',[],$atLimit->revision());},'Saving a new draft cannot exceed the 32-profile limit.');
    $limitMetadataCalled=false;
    serverModeReject(static function()use($atLimit,&$limitMetadataCalled){$atLimit->activate('igcn-s21',$atLimit->revision(),static function(string $connection)use(&$limitMetadataCalled):array{$limitMetadataCalled=true;return [];});},'Activating an unsaved virtual profile cannot create a 33rd saved profile.');
    serverModeCheck(!$limitMetadataCalled&&$repo->json('webengine')===$limitStored,'Profile-limit activation failure leaves settings intact and runs no database check.');
    $atLimit->deleteDraft('limit-31',$atLimit->revision());
    $atLimit->saveDraft('replacement-draft','Replacement','xteam','',[],$atLimit->revision());
    serverModeCheck(count($repo->json('webengine')['server_modes']['profiles'])===32&&!isset($atLimit->profiles()['limit-31'])&&isset($atLimit->profiles()['replacement-draft']),'Deleting a draft frees a slot at the saved-profile limit.');
    $metadata=serverModeMetadata($atLimit->catalog('limit-0'));$calls=[];
    $atLimit->activate('limit-0',$atLimit->revision(),serverModeFetcher($metadata,$calls));
    serverModeCheck($atLimit->active()==='limit-0'&&count($repo->json('webengine')['server_modes']['profiles'])===32,'An existing saved profile can still pass validation and activate at the profile limit.');
    $repo->patchLegacy([
        'SQL_DB_HOST'=>'fixture.invalid','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'OldGame','SQL_DB_2_NAME'=>'OldAccounts',
        'SQL_DB_USER'=>'fixture-user','SQL_DB_PASS'=>'old-fixture-password','SQL_PDO_DRIVER'=>'2','SQL_USE_2_DB'=>true,
    ]);
    $factoryTargets=[];$factoryConnections=[];
    $sharedProvider=new ConnectionProvider($repo,true,static function(string $logical,array $settings)use($metadata,&$factoryTargets,&$factoryConnections):dB{
        $database=$settings[$logical==='Me_MuOnline'?'SQL_DB_2_NAME':'SQL_DB_NAME'];
        $factoryTargets[]=['logical'=>$logical,'database'=>$database,'password'=>$settings['SQL_DB_PASS']];
        $freshTarget=in_array($database,['NewGame','NewAccounts'],true)&&$settings['SQL_DB_PASS']==='new-fixture-password';
        $connection=new ServerModeMetadataDatabase($freshTarget?($metadata[$logical]??[]):[]);
        $factoryConnections[]=$connection;return $connection;
    });
    $oldGame=$sharedProvider->get('MuOnline');$oldAccounts=$sharedProvider->get('Me_MuOnline');
    serverModeCheck(count($factoryTargets)===2,'Both shared database connections are primed against the old target.');
    $revisionBeforeDatabaseChange=$atLimit->revision();$externalRepo=new Repository($runtime.'/includes/config');
    $externalRepo->patchLegacy(['SQL_DB_NAME'=>'NewGame','SQL_DB_2_NAME'=>'NewAccounts','SQL_DB_PASS'=>'new-fixture-password']);
    serverModeCheck($repo->legacy()['SQL_DB_NAME']==='OldGame','The current request still holds cached connection settings before activation.');
    $atLimit->activate('limit-0',$revisionBeforeDatabaseChange,$atLimit->metadataFetcher($sharedProvider));
    serverModeCheck(count($factoryTargets)===4,'Activation creates fresh connections after reloading configuration under the update lock.');
    $freshTargets=array_slice($factoryTargets,2);$freshDatabases=array_column($freshTargets,'database');sort($freshDatabases);
    serverModeCheck($freshDatabases===['NewAccounts','NewGame']&&array_unique(array_column($freshTargets,'password'))===['new-fixture-password'],'Activation validates the latest database targets and credentials from another session.');
    serverModeCheck($oldGame->queries===[]&&$oldAccounts->queries===[],'Cached connections to the old databases cannot satisfy the activation check.');
    foreach(array_slice($factoryConnections,2) as $connection)serverModeCheck(count($connection->queries)===1&&$connection->queries[0]['params']===['dbo']&&strpos($connection->queries[0]['sql'],'sys.tables')!==false,'The fresh connection receives one read-only dbo metadata query.');
    serverModeCheck($repo->json('webengine')['SQL_DB_NAME']==='NewGame'&&$repo->legacy()['SQL_DB_PASS']==='new-fixture-password','Activation preserves the concurrent database configuration after successful validation.');    foreach(['includes/webengine.php','includes/backend/src/Payments/Runtime.php','api/bootstrap.php'] as $path){
        $source=file_get_contents($root.'/'.$path);
        serverModeCheck((bool)preg_match('/loadGameConfiguration\(/',$source),'Boot path uses the shared autodraft/legacy configuration loader: '.$path);
    }
    echo 'PASS: '.$checks." Server Mode checks. Mocked SQL metadata; isolated configuration only.\n";
}finally{
    $fixtureRoot=realpath($runtime);$workspaceTests=realpath(__DIR__);
    if($fixtureRoot===false||strpos($fixtureRoot,$workspaceTests.DIRECTORY_SEPARATOR)!==0)throw new RuntimeException('Unsafe fixture cleanup target.');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtureRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry){$resolved=$entry->getRealPath();if($resolved===false||strpos($resolved,$fixtureRoot.DIRECTORY_SEPARATOR)!==0)throw new RuntimeException('Unsafe fixture cleanup entry.');if($entry->isDir())rmdir($resolved);else unlink($resolved);}
    rmdir($fixtureRoot);
}
