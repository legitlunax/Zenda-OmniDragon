<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Actual wizard requests, copied trusted code and a strict memory catalog. No SQL or CMS bootstrap. */
final class KayitoSetupWizardStatement
{
    private KayitoSetupWizardDatabase $owner;private string $sql;private array $rows=[];
    public function __construct(KayitoSetupWizardDatabase $owner,string $sql){$this->owner=$owner;$this->sql=$sql;}
    public function execute(array $args=[]):bool{$this->rows=$this->owner->catalogRead($this->sql);return true;}
    public function fetchAll($unused):array{return $this->rows;}
    public function closeCursor():void{++KayitoSetupWizardDatabase::$state['closed_cursors'];}
}
final class KayitoSetupWizardDatabase
{
    public static array $state=[];public $db;public bool $dead=false;private bool $active=false;private string $database;
    public function __construct($host,$port,$database,$user,$password,$driver)
    {
        if($host!=='fixture-host'||!in_array($database,['MuOnline97k','OtherFixture'],true)||$user!=='fixture-user')throw new LogicException('Only isolated wizard connections are allowed.');
        $this->database=$database;$this->db=$this;++self::$state['connections'];
    }
    public function prepare(string $sql):KayitoSetupWizardStatement{return new KayitoSetupWizardStatement($this,$sql);}
    public function catalogRead(string $sql):array
    {
        ++self::$state['catalog_reads'];
        if(strpos($sql,'SELECT DB_NAME() AS database_name')===0)return [['database_name'=>$this->database,'collation_name'=>self::$state['snapshot']['collation']]];
        if(strpos($sql,'FROM sys.tables t JOIN sys.schemas s')!==false&&strpos($sql,'default_constraints')!==false)return self::$state['snapshot']['columns'];
        throw new LogicException('Raw wizard transport allows only two fixed native catalog SELECTs.');
    }
    private static function columns(string $table):array
    {
        $columns=[];foreach(self::$state['snapshot']['columns'] as $column)if($column['table_name']===$table)$columns[$column['column_name']]=$column;
        if($table==='ZendaWeb_KAYITO_ACCOUNTS'&&isset(self::$state['objects'][$table])){
            $columns=self::columns('MEMB_INFO');$columns['memb_guid']=['sql_type'=>'int','max_length'=>4,'is_nullable'=>true,'is_identity'=>false,'is_computed'=>false];
        }
        foreach(self::$state['objects'][$table]['columns']??[] as $name)if(!isset($columns[$name]))$columns[$name]=['sql_type'=>'int','max_length'=>4,'is_nullable'=>false,'is_identity'=>false,'is_computed'=>false];
        return $columns;
    }
    public function fetchAllOrFail(string $sql,array $args=[]):array
    {
        ++self::$state['reads'];
        if(strpos($sql,'FROM (SELECT object_id,name,schema_id FROM sys.tables UNION ALL SELECT object_id,name,schema_id FROM sys.views)')!==false){
            if($args!==['dbo'])throw new LogicException('Wizard discovery may read only the fixed dbo catalog projection.');
            ++self::$state['detection_reads'];$tables=[];$rows=[];
            foreach(self::$state['snapshot']['columns'] as $column)$tables[$column['table_name']]=true;
            if(isset(self::$state['objects']['ZendaWeb_KAYITO_ACCOUNTS']))$tables['ZendaWeb_KAYITO_ACCOUNTS']=true;
            foreach($tables as $table=>$_)foreach(self::columns($table) as $name=>$column)$rows[]=['table_name'=>$table,'column_name'=>$name,'data_type'=>$column['sql_type'],'max_length'=>$column['max_length'],'is_nullable'=>$column['is_nullable']?1:0,'has_wzmd5'=>false];
            return $rows;
        }
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){
            $tables=strpos($sql,'TABLE_NAME IN')!==false?array_slice($args,1):[$args[1]??''];$rows=[];
            foreach($tables as $table)foreach(self::columns($table) as $name=>$column){
                if(isset($args[2])&&strpos($sql,'COLUMN_NAME = ?')!==false&&$name!==$args[2])continue;
                $rows[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$name,'DATA_TYPE'=>$column['sql_type'],'CHARACTER_MAXIMUM_LENGTH'=>$column['max_length']];
            }return $rows;
        }
        if(strpos($sql,'sys.columns')!==false){
            $rows=[];foreach(self::columns($args[1]??'') as $name=>$column)$rows[]=['name'=>$name,'type'=>$column['sql_type'],'precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>$column['is_nullable']?1:0,'default_id'=>0];return $rows;
        }
        if(strpos($sql,'ZendaWeb_CREDITS_CONFIG')!==false&&strpos($sql,'SELECT *')===0)return [];
        if(strpos($sql,'AS setup_username')!==false){
            ++self::$state['account_reads'];
            if(!isset(self::$state['objects']['ZendaWeb_KAYITO_ACCOUNTS']))throw new LogicException('Missing website view cannot read an owner.');
            if(strcasecmp((string)($args[0]??''),'OwnerOne')!==0)return [];
            return [['setup_id'=>self::$state['owner_id'],'setup_username'=>'OwnerOne','setup_blocked'=>self::$state['blocked']]];
        }
        if(strpos($sql,'AS setup_online')!==false)return [['setup_online'=>self::$state['online']]];
        if(strpos($sql,'AS setup_id')!==false)return (string)($args[0]??'')===(string)self::$state['owner_id']&&($args[1]??null)==='OwnerOne'&&($args[2]??null)===self::$state['password']?[['setup_id'=>self::$state['owner_id']]]:[];
        throw new LogicException('Unreviewed wizard read was rejected.');
    }
    public function fetchAllTypedOrFail(string $sql,array $args=[]):array{return $this->fetchAllOrFail($sql,$args);}
    public function fetchOneTypedOrFail(string $sql,array $args=[]):?array
    {
        if(strpos($sql,'EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT')===0){
            if(!isset(self::$state['objects']['ZendaWeb_KAYITO_ENSURE_ACCOUNT'])||($args[0]??null)!=='OwnerOne')throw new LogicException('Only the selected synthetic owner can receive a website identity.');
            if(self::$state['owner_id']===null){self::$state['owner_id']=77;++self::$state['identity_writes'];}return ['memb_guid'=>self::$state['owner_id']];
        }
        if(strpos($sql,'OBJECT_ID(')!==false){
            $name=substr((string)($args[0]??''),4);$type=$args[1]??'U';if(!in_array($type,['U','V','P','TR'],true))$type='U';
            $actual=self::$state['objects'][$name]['type']??null;
            if($actual===null){foreach(self::$state['snapshot']['columns'] as $column)if($column['table_name']===$name){$actual='U';break;}}
            return ['object_id'=>$actual===$type||($actual==='V'&&strpos($sql,'COALESCE')!==false)?1:null];
        }
        if(strpos($sql,'COL_LENGTH(')!==false){$name=substr($args[0],4);return ['column_length'=>isset(self::columns($name)[$args[1]])?4:null];}
        return $this->fetchAllOrFail($sql,$args)[0]??null;
    }
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->fetchOneTypedOrFail($sql,$args);}
    public function executeOrFail(string $sql,array $args=[]):int
    {
        if(!$this->active)throw new LogicException('Wizard mutation requires its owning connection transaction.');
        if(strpos($sql,'UPDATE [dbo].[ZendaWeb_KAYITO_ACCOUNTS] SET [memb__pwd]')===0){self::$state['password']=$args[0];++self::$state['password_writes'];return 1;}
        if(preg_match_all('/\b(?:ALTER|CREATE)\s+TABLE\s+(?:\[?dbo\]?\.)?\[?([A-Za-z_][A-Za-z0-9_]*)/i',$sql,$tables)){
            foreach($tables[1] as $table)if(stripos($table,'WEBENGINE_')!==0 && stripos($table,'ZendaWeb_')!==0)throw new LogicException('Wizard tried native schema mutation: '.$table);
        }
        if(preg_match('/^\s*USE\b|\b(?:CREATE|DROP)\s+DATABASE\b|\bDROP\s+TABLE\b|\bTRUNCATE\s+TABLE\b/im',$sql))throw new LogicException('Wizard changed its supplied database.');
        self::$state['writes'][]=$sql;
        preg_match_all('/\bCREATE\s+(?:OR\s+ALTER\s+)?(TABLE|VIEW|PROCEDURE|TRIGGER)\s+(?:\[?dbo\]?\.)?\[?((?:WEBENGINE_|ZendaWeb_)[A-Za-z0-9_]+)\]?/i',$sql,$objects,PREG_SET_ORDER);
        foreach($objects as $object){
            $name=$object[2];$type=['TABLE'=>'U','VIEW'=>'V','PROCEDURE'=>'P','TRIGGER'=>'TR'][strtoupper($object[1])];$columns=[];
            if($type==='U'){
                $offset=strpos($sql,$object[0])+strlen($object[0]);$body=substr($sql,$offset);
                preg_match_all('/(?:^|[,\r\n(])\s*\[([A-Za-z_][A-Za-z0-9_]*)\]\s*\[?(?:int|tinyint|bigint|smallint|bit|varchar|nvarchar|char|text|datetime2?|decimal|float)/i',$body,$fields);$columns=array_unique($fields[1]);
            }
            self::$state['objects'][$name]=['type'=>$type,'columns'=>array_values($columns)];
        }
        return 1;
    }
    public function executeTypedOrFail(string $sql,array $args=[]):int{return $this->executeOrFail($sql,$args);}
    public function inTransaction():bool{return $this->active;}
    public function transaction(callable $work)
    {
        if($this->active)throw new LogicException('Nested wizard transaction.');$before=self::$state;$this->active=true;
        try{return $work($this);}catch(Throwable $error){self::$state=$before;throw $error;}finally{$this->active=false;}
    }
}
if(($argv[1]??'')==='--worker'){
    $fixture=$argv[2]??'';$request=json_decode(file_get_contents($fixture.'/request.json'),true,512,JSON_THROW_ON_ERROR);
    if(!isset($request['database']['snapshot']))$request['database']['snapshot']=json_decode(file_get_contents($fixture.'/snapshot.json'),true,512,JSON_THROW_ON_ERROR);
    foreach(['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT','SQL_ENABLE_MD5'] as $key)putenv('WEBENGINE_'.$key);
    foreach($request['environment']??[] as $key=>$value)putenv('WEBENGINE_'.$key.'='.$value);
    KayitoSetupWizardDatabase::$state=$request['database'];class_alias(KayitoSetupWizardDatabase::class,'dB');
    $_SERVER['REQUEST_METHOD']=$request['method'];$_SERVER['SCRIPT_NAME']='/install/install.php';$_POST=$request['post'];
    session_save_path($fixture.'/includes/cache/setup-sessions');session_name('WebEngineReusableSetup');session_id($request['session_id']);session_start();$_SESSION=$request['session'];session_write_close();session_id($request['session_id']);
    ob_start();register_shutdown_function(static function()use($fixture):void{$html=ob_get_clean();$dbState=KayitoSetupWizardDatabase::$state;unset($dbState['snapshot']);file_put_contents($fixture.'/result.json',json_encode(['html'=>$html,'session'=>$_SESSION??[],'database'=>$dbState,'error'=>error_get_last()],JSON_THROW_ON_ERROR));});
    require $fixture.'/install/install.php';exit;
}
$checks=0;
function kayitoWizardCheck(bool $condition,string $label):void{global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);++$checks;}
function kayitoWizardRemove(string $path):void
{
    if(is_dir($path)&&!is_link($path)){foreach(new FilesystemIterator($path,FilesystemIterator::SKIP_DOTS) as $entry)kayitoWizardRemove($entry->getPathname());rmdir($path);}else unlink($path);
}
$source=dirname(__DIR__,2);$fixture=sys_get_temp_dir().'/webengine-kayito-wizard-'.bin2hex(random_bytes(8));
if(!mkdir($fixture,0700))throw new RuntimeException('Could not create owned wizard fixture.');
try{
    foreach(['install/lib','install/sql','includes/config','includes/cache/setup-sessions','includes/logs','includes/backend/src/Game','includes/backend/src/Config','includes/backend/src/Support','includes/backend/src/Database','includes/backend/src/Database/Universal','includes/backend/src/Omniversal/Commerce'] as $path)mkdir($fixture.'/'.$path,0700,true);
    foreach(['install/install.php','install/loader.php','install/definitions.php','includes/setup-maintenance.php','includes/config/webengine.tables.php','includes/config/compatibility.php'] as $file)copy($source.'/'.$file,$fixture.'/'.$file);
    foreach(['kayito97k','igcn','xteam','custom','spk','igcn-s21','mudevs-s21'] as $name)copy($source.'/includes/config/'.$name.'.tables.php',$fixture.'/includes/config/'.$name.'.tables.php');
    foreach(glob($source.'/install/lib/*.php') as $file)copy($file,$fixture.'/install/lib/'.basename($file));
    foreach(['Features','PasswordCodec','KayitoAccountSchema','KayitoInstallerPlan','ServerModes','DraftCreator','AutoDraftRuntime','PublishedAuthority'] as $name)copy($source.'/includes/backend/src/Game/'.$name.'.php',$fixture.'/includes/backend/src/Game/'.$name.'.php');
    copy($source.'/includes/backend/src/Config/Repository.php',$fixture.'/includes/backend/src/Config/Repository.php');
    copy($source.'/includes/backend/src/Support/SafePath.php',$fixture.'/includes/backend/src/Support/SafePath.php');
    copy($source.'/includes/backend/src/Database/CatalogMetadata.php',$fixture.'/includes/backend/src/Database/CatalogMetadata.php');
    copy($source.'/includes/backend/src/Database/Universal/SemanticMapper.php',$fixture.'/includes/backend/src/Database/Universal/SemanticMapper.php');
    copy($source.'/includes/backend/src/Omniversal/Commerce/CommerceMode.php',$fixture.'/includes/backend/src/Omniversal/Commerce/CommerceMode.php');
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/install/sql',FilesystemIterator::SKIP_DOTS)) as $file){if(!$file->isFile()||!in_array(strtolower($file->getExtension()),['txt','sql','json'],true))continue;$relative=substr($file->getPathname(),strlen($source.'/install/sql')+1);$target=$fixture.'/install/sql/'.$relative;if(!is_dir(dirname($target)))mkdir(dirname($target),0700,true);copy($file->getPathname(),$target);}
    file_put_contents($fixture.'/includes/backend/autoload.php', '<?php require_once __DIR__."/src/Database/CatalogMetadata.php"; spl_autoload_register(static function(string $class):void{$prefix="WebEngine\\\\Backend\\\\";$files=["Game\\\\Features"=>"Game/Features","Game\\\\PasswordCodec"=>"Game/PasswordCodec","Game\\\\KayitoAccountSchema"=>"Game/KayitoAccountSchema","Game\\\\KayitoInstallerPlan"=>"Game/KayitoInstallerPlan","Game\\\\ServerModes"=>"Game/ServerModes","Game\\\\DraftCreator"=>"Game/DraftCreator","Game\\\\AutoDraftRuntime"=>"Game/AutoDraftRuntime","Database\\\\Universal\\\\SemanticMapper"=>"Database/Universal/SemanticMapper","Omniversal\\\\Commerce\\\\CommerceMode"=>"Omniversal/Commerce/CommerceMode","Config\\\\Repository"=>"Config/Repository","Support\\\\SafePath"=>"Support/SafePath"];if(strpos($class,$prefix)!==0)throw new LogicException("Unreviewed wizard class.");$relative=substr($class,strlen($prefix));if(!isset($files[$relative]))throw new LogicException("Unreviewed wizard backend class.");require_once __DIR__."/src/".$files[$relative].".php";});');
    file_put_contents($fixture.'/includes/.htaccess',"Require all denied\n");
    $base=['webengine_cms_installed'=>false,'SQL_DB_HOST'=>'fixture-host','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'MuOnline97k','SQL_DB_2_NAME'=>'MuOnline97k','SQL_USE_2_DB'=>false,'SQL_DB_USER'=>'fixture-user','SQL_DB_PASS'=>'SyntheticOnly','SQL_PDO_DRIVER'=>'3','SQL_PASSWORD_ENCRYPTION'=>'none','SQL_SHA256_SALT'=>'','server_files'=>'kayito97k','username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>10,'server_name'=>'Fixture server','website_title'=>'Fixture website','admins'=>['PreviousOwner'=>100],'custom_setting'=>['keep'=>true],'server_modes'=>['profiles'=>['named-97k'=>['name'=>'Native named profile','base'=>'kayito97k','notes'=>'','draft'=>[],'overrides'=>[],'activated'=>true]]]];
    foreach(['webengine'=>$base,'vipshop'=>[],'voteshop'=>[]] as $name=>$data)file_put_contents($fixture.'/includes/config/'.$name.'.json',json_encode($data,JSON_THROW_ON_ERROR));
    file_put_contents($fixture.'/includes/config/webengine.json.default',json_encode($base,JSON_THROW_ON_ERROR));
    require_once $source.'/install/lib/SetupAccess.php';$access=new SetupAccess($fixture,null,true);$sessionId=bin2hex(random_bytes(16));
    copy($source.'/dev/fixtures/kayito97k-live-schema.json',$fixture.'/snapshot.json');
    $snapshot=json_decode(file_get_contents($fixture.'/snapshot.json'),true,512,JSON_THROW_ON_ERROR);
    $state=['session'=>['csrf'=>str_repeat('a',64)],'database'=>['snapshot'=>$snapshot,'objects'=>[],'connections'=>0,'reads'=>0,'catalog_reads'=>0,'detection_reads'=>0,'closed_cursors'=>0,'account_reads'=>0,'writes'=>[],'owner_id'=>null,'identity_writes'=>0,'password_writes'=>0,'password'=>'OldPass1','online'=>0,'blocked'=>0]];
    $nativeDatabase=$state['database'];
    $request=static function(string $method,array $post=[],array $environment=[])use($fixture,$sessionId,$snapshot,&$state):array{
        if($method==='POST'&&!isset($post['csrf']))$post['csrf']=$state['session']['csrf']??'';
        $currentSnapshot=$state['database']['snapshot'];
        $dbPayload=$state['database'];
        if($currentSnapshot===$snapshot)unset($dbPayload['snapshot']);
        file_put_contents($fixture.'/request.json',json_encode(['method'=>$method,'post'=>$post,'environment'=>$environment,'session_id'=>$sessionId,'session'=>$state['session'],'database'=>$dbPayload],JSON_THROW_ON_ERROR));
        $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--worker',$fixture],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Could not run isolated wizard request.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
        if($code!==0||$out!==''||$err!=='')throw new RuntimeException('Isolated wizard worker failed: '.$code.' / '.substr($err,0,200));
        $state=json_decode(file_get_contents($fixture.'/result.json'),true,512,JSON_THROW_ON_ERROR);$state['database']['snapshot']=$currentSnapshot;if($state['error']!==null)throw new RuntimeException('Wizard PHP error: '.($state['error']['message']??'unknown'));return $state;
    };
    $verifyOwnership=static function()use($request,$access,$fixture,&$state):void{
        file_put_contents($fixture.'/includes/config/'.SetupAccess::OWNERSHIP_FILENAME,$access->ownershipDocument($state['session']['ownership_challenge']));
        $request('POST',['action'=>'verify_ownership']);
    };
    $request('GET');$verifyOwnership();$request('POST',['action'=>'start','mode'=>'install']);$request('POST',['action'=>'requirements']);
    $connections=['action'=>'connections','SQL_DB_HOST'=>'fixture-host','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'MuOnline97k','SQL_DB_2_NAME'=>'MuOnline97k','SQL_DB_USER'=>'fixture-user','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>'3','SQL_PASSWORD_ENCRYPTION'=>'none','server_files'=>'kayito97k'];
    $before=$state['database'];$request('POST',$connections);
    kayitoWizardCheck(($state['session']['wizard']['step']??null)===3,'Fresh native database reaches schema step without missing website UID');
    kayitoWizardCheck($state['database']['writes']===[]&&$state['database']['identity_writes']===0&&$state['database']['account_reads']===0,'Connection validation reads only metadata and writes nothing');
    kayitoWizardCheck(!isset($state['database']['objects']['ZendaWeb_KAYITO_ACCOUNTS'])&&!in_array('memb_guid',array_column(array_filter($snapshot['columns'],static function($row){return $row['table_name']==='MEMB_INFO';}),'column_name'),true),'Fresh fixture keeps native account schema sparse');
    kayitoWizardCheck(isset($state['session']['wizard']['kayito_snapshot'])&&$state['database']['catalog_reads']===2&&$state['database']['closed_cursors']===2,'Connections capture two reviewed catalog projections with cursor cleanup');
    $view=$request('GET');kayitoWizardCheck(preg_match('/name="schemas\[\]"[^>]*value="kayito-accounts"[^>]*checked/',$view['html'])===1,'Fresh schema form selects Kayito account addon');
    kayitoWizardCheck(strpos($view['html'],'Kayito website account identities')!==false,'Schema step describes the website-owned addon');
    $request('POST',['action'=>'schemas']);kayitoWizardCheck($state['session']['wizard']['step']===3&&$state['database']['writes']===[],'Unchecked required addon cannot advance a fresh native database');
    $request('POST',['action'=>'schemas','schemas'=>['core']]);
    kayitoWizardCheck($state['session']['wizard']['step']===4,'Core selection installs its Kayito addon dependency before advancing');
    $draftView=$request('GET');
    kayitoWizardCheck(strpos($draftView['html'],'Universal draft')!==false,'The universal draft step renders its own workspace');
    kayitoWizardCheck(strpos($draftView['html'],'name="autodraft_action"')!==false,'The universal draft step offers its own actions');
    kayitoWizardCheck(strpos($draftView['html'],'name="mapping_overrides[')!==false,'The universal draft step renders the mapping corrections editor');
    kayitoWizardCheck(strpos($draftView['html'],'Easy Setup / AutoConfigure')!==false&&strpos($draftView['html'],'Review &amp; activate')!==false,'The universal draft step offers Easy Setup and the reviewed activation');
    kayitoWizardCheck(array_keys($state['session']['wizard']['schema_results'])===['kayito-accounts','core'],'Actual schema POST applies addon before core');
    foreach(['ZendaWeb_KAYITO_SETTINGS'=>'U','ZendaWeb_KAYITO_ACCOUNT_IDS'=>'U','ZendaWeb_KAYITO_ACCOUNTS'=>'V','ZendaWeb_KAYITO_ENSURE_ACCOUNT'=>'P','ZendaWeb_KAYITO_ACCOUNTS_INSERT'=>'TR','ZendaWeb_KAYITO_ACCOUNTS_UPDATE'=>'TR','ZendaWeb_KAYITO_ACCOUNTS_DELETE'=>'TR'] as $name=>$type)kayitoWizardCheck(($state['database']['objects'][$name]['type']??null)===$type,'Schema POST installs verified '.$name);
    kayitoWizardCheck($state['database']['snapshot']===$snapshot&&$state['database']['owner_id']===null&&$state['database']['identity_writes']===0&&$state['database']['password_writes']===0,'Schema application changes only website objects without native data or bulk identity writes');
    $request('POST',['action'=>'autodraft_continue']);$request('POST',['action'=>'currencies']);kayitoWizardCheck($state['session']['wizard']['step']===6,'No requested currency mutations reach owner review');
    $request('POST',['action'=>'finish','confirm'=>'1','admin'=>'ownerone','server_name'=>'Ready Kayito','website_title'=>'Ready website','system_active'=>'1']);
    kayitoWizardCheck($state['session']===[]&&$state['database']['owner_id']===77&&$state['database']['identity_writes']===1,'Later owner lookup lazily assigns website identity and completes setup');
    kayitoWizardCheck($state['database']['password']==='OldPass1'&&$state['database']['password_writes']===0,'Unrequested owner password remains unchanged');
    $saved=json_decode(file_get_contents($fixture.'/includes/config/webengine.json'),true,512,JSON_THROW_ON_ERROR);kayitoWizardCheck($saved['admins']['OwnerOne']===100&&$saved['custom_setting']===['keep'=>true],'Canonical owner grant preserves unrelated settings');
    $locked=$request('GET');
    kayitoWizardCheck(strpos($locked['html'],'Verify webserver ownership')!==false,'Locked wizard requires new ownership file after completion');
    $verifyOwnership();$request('POST',['action'=>'start','mode'=>'recovery']);$request('POST',['action'=>'requirements']);
    $request('POST',array_replace($connections,['server_files'=>'named-97k']));
    kayitoWizardCheck($state['session']['wizard']['step']===3&&isset($state['session']['wizard']['kayito_snapshot']),'Saved named Kayito base uses native bootstrap path');
    $writes=count($state['database']['writes']);$request('POST',['action'=>'schemas']);kayitoWizardCheck($state['session']['wizard']['step']===4&&count($state['database']['writes'])===$writes,'Already installed account addon permits unchecked recovery without schema writes');
    $request('POST',['action'=>'autodraft_continue']);$request('POST',['action'=>'currencies']);$request('POST',['action'=>'finish','confirm'=>'1','admin'=>'ownerone','password'=>'NewPass1','password_confirm'=>'NewPass1','server_name'=>'Ready Kayito','website_title'=>'Ready website','system_active'=>'1','currency_review'=>'1']);
    kayitoWizardCheck($state['session']===[]&&$state['database']['password']==='NewPass1'&&$state['database']['password_writes']===1,'Explicit requested owner password reset works with native website identity');
    $lockedAfterSecondFinish=$request('GET');
    kayitoWizardCheck(strpos($lockedAfterSecondFinish['html'],'Verify webserver ownership')!==false,'Second finished setup requires new ownership file');
    $verifyOwnership();$request('POST',['action'=>'start','mode'=>'reconfigure']);$request('POST',['action'=>'requirements']);$count=$state['database']['connections'];
    $request('POST',array_replace($connections,['SQL_USE_2_DB'=>'1','SQL_DB_2_NAME'=>'OtherFixture']));kayitoWizardCheck($state['session']['wizard']['step']===2&&$state['database']['connections']===$count,'Mismatching separate account database is rejected before connection');
    $request('POST',array_replace($connections,['SQL_USE_2_DB'=>'1']),['SQL_DB_2_NAME'=>'OtherFixture']);kayitoWizardCheck($state['session']['wizard']['step']===2&&$state['database']['connections']===$count,'Effective environment mismatch is rejected before connection');
    // A fresh owned session/database now exercises the actual automatic installer path.
    $request('POST',['action'=>'restart']);
    file_put_contents($fixture.'/includes/config/webengine.json',json_encode($base,JSON_THROW_ON_ERROR));
    $originalConfiguration=file_get_contents($fixture.'/includes/config/webengine.json');
    $state['database']=$nativeDatabase;
    $request('POST',['action'=>'start','mode'=>'install']);$request('POST',['action'=>'requirements']);
    $automatic=$connections;unset($automatic['server_files']);$automatic['mapping_mode']='detect';
    $request('POST',$automatic);
    kayitoWizardCheck(($state['session']['wizard']['step']??null)===3&&($state['session']['wizard']['mapping_mode']??null)==='detect','Automatic native metadata discovery reaches schema review without an explicit profile');
    $detection=$state['session']['wizard']['detection'];
    kayitoWizardCheck($detection['ready']&&$detection['base']==='kayito97k'&&$detection['pending_account_addon'],'Automatic report stages native Kayito with only its website account addon pending');
    kayitoWizardCheck($state['session']['wizard']['mappings']['_TBL_MI_']==='ZendaWeb_KAYITO_ACCOUNTS'&&$state['session']['wizard']['mappings']['_TBL_VIP_']==='ZendaWeb_KAYITO_ACCOUNTS','Automatic mapping retains the real website view destination for account and VIP fields');
    kayitoWizardCheck($state['database']['detection_reads']===1&&$state['database']['catalog_reads']===2,'Automatic setup deduplicates its shared logical connection and separately reviews native addon metadata');
    kayitoWizardCheck(file_get_contents($fixture.'/includes/config/webengine.json')===$originalConfiguration&&$state['database']['writes']===[]&&$state['database']['account_reads']===0&&$state['database']['identity_writes']===0,'Discovery stages its result in session without settings, schema, identity or account writes');
    $automaticView=$request('GET');
    kayitoWizardCheck(strpos($automaticView['html'],'Database compatibility report')!==false&&strpos($automaticView['html'],'website account identity view is pending')!==false,'Schema review renders the staged automatic report and pending addon explanation');
    $state['database']['snapshot']['columns']=array_values(array_filter($snapshot['columns'],static function(array $column):bool{return $column['table_name']!=='Character'||$column['column_name']!=='Name';}));
    $request('POST',['action'=>'schemas','schemas'=>['core']]);
    kayitoWizardCheck($state['session']['wizard']['step']===3&&$state['database']['writes']===[],'Fresh native game-schema drift is rejected before any requested addon batch');
    kayitoWizardCheck(file_get_contents($fixture.'/includes/config/webengine.json')===$originalConfiguration,'Failed pre-schema validation preserves the original configuration byte for byte');
    $state['database']['snapshot']=$snapshot;
    $readsBeforeAddon=$state['database']['detection_reads'];
    $request('POST',['action'=>'schemas','schemas'=>['core']]);
    kayitoWizardCheck($state['session']['wizard']['step']===4&&array_keys($state['session']['wizard']['schema_results'])===['kayito-accounts','core'],'Automatic schema flow installs the required account addon before the selected core schema');
    kayitoWizardCheck($state['database']['detection_reads']===$readsBeforeAddon+2,'Schema POST validates native fields before setup and revalidates the full account view after setup');
    kayitoWizardCheck(isset($state['database']['objects']['ZendaWeb_KAYITO_ACCOUNTS'])&&$state['database']['owner_id']===null&&$state['database']['identity_writes']===0,'Completed addon metadata permits full validation without creating account identities');
    $request('POST',['action'=>'autodraft_continue']);
    $request('POST',['action'=>'currencies']);
    kayitoWizardCheck($state['session']['wizard']['step']===6,'Automatic setup requires full detected mappings before advancing to final owner review');
    $websiteView=$state['database']['objects']['ZendaWeb_KAYITO_ACCOUNTS'];unset($state['database']['objects']['ZendaWeb_KAYITO_ACCOUNTS']);
    $finish=['action'=>'finish','confirm'=>'1','currency_review'=>'1','admin'=>'ownerone','server_name'=>'Automatic Kayito','website_title'=>'Automatic website','system_active'=>'1'];
    $request('POST',$finish);
    kayitoWizardCheck($state['session']['wizard']['step']===6&&$state['database']['identity_writes']===0&&$state['database']['account_reads']===0,'Missing final account view rejects finish before owner lookup or lazy identity creation');
    kayitoWizardCheck(file_get_contents($fixture.'/includes/config/webengine.json')===$originalConfiguration,'Final catalog drift prevents saving staged mappings or any other configuration');
    $state['database']['objects']['ZendaWeb_KAYITO_ACCOUNTS']=$websiteView;
    $request('POST',$finish);
    kayitoWizardCheck($state['session']===[]&&$state['database']['owner_id']===77&&$state['database']['identity_writes']===1,'Restored exact metadata permits the automatic flow to finish and assign only the selected synthetic owner identity');
    $automaticSaved=json_decode(file_get_contents($fixture.'/includes/config/webengine.json'),true,512,JSON_THROW_ON_ERROR);
    $detectedProfile=$automaticSaved['server_modes']['profiles'][$automaticSaved['server_files']]??[];
    kayitoWizardCheck($automaticSaved['server_files']!=='kayito97k'&&($detectedProfile['base']??null)==='kayito97k'&&($detectedProfile['activated']??false)&&$automaticSaved['server_modes']['profiles']['named-97k']===$base['server_modes']['profiles']['named-97k']&&$automaticSaved['admins']['OwnerOne']===100,'Only final review persists its own detected profile while preserving existing saved custom profiles');
    kayitoWizardCheck($automaticSaved['custom_setting']===$base['custom_setting']&&$state['database']['snapshot']===$snapshot&&$state['database']['password_writes']===0,'Automatic completion preserves unrelated configuration, native metadata and unrequested account passwords');
    echo 'PASS: '.$checks.' actual Kayito setup-wizard request checks. Synthetic metadata/state; no SQL, installed settings or transports.'.PHP_EOL;
}finally{kayitoWizardRemove($fixture);}
