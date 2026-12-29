<?php
declare(strict_types=1);
/** Customer CLI planning on recording catalog facades and owned entry files; no SQL connection/execution. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(count($argv)!==1)throw new RuntimeException('This offline fixture takes no arguments.');
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Game\KayitoInstallerPlan;
$checks=0;
function kayitoInstallerCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function kayitoInstallerReject(callable $call,string $label):void{try{$call();}catch(DomainException $expected){kayitoInstallerCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
final class KayitoInstallerCatalog {
    public array $snapshot,$queries=[];public int $closes=0;public string $database;public bool $executeFails=false;
    public function __construct(array $snapshot){$this->snapshot=$snapshot;$this->database=$snapshot['database'];}
    public function prepare(string $sql){
        if(strpos($sql,'SELECT ')!==0||preg_match('/\b(?:INSERT|UPDATE|DELETE|MERGE|CREATE|ALTER|DROP|EXEC)\b/i',$sql)||strpos($sql,'dbo.Character')!==false||strpos($sql,'dbo.MEMB_INFO')!==false)throw new RuntimeException('Non-catalog SQL attempted.');
        $this->queries[]=$sql;
        if(strpos($sql,'SELECT DB_NAME()')===0)$rows=[['database_name'=>$this->database,'collation_name'=>$this->snapshot['collation']]];
        elseif(strpos($sql,'FROM sys.tables')!==false&&strpos($sql,'LEFT JOIN sys.default_constraints')!==false)$rows=$this->snapshot['columns'];
        else throw new RuntimeException('Unreviewed catalog query.');
        return new KayitoInstallerCatalogStatement($this,$rows);
    }
}
final class KayitoInstallerCatalogStatement {
    private KayitoInstallerCatalog $owner;private array $rows;
    public function __construct($owner,$rows){$this->owner=$owner;$this->rows=$rows;}
    public function execute(){return !$this->owner->executeFails;}
    public function fetchAll($mode){return $this->rows;}
    public function closeCursor(){++$this->owner->closes;return true;}
}
function kayitoInstallerCleanup(string $path):void{
    foreach(new DirectoryIterator($path) as $entry)if(!$entry->isDot()){
        if($entry->isDir()&&!$entry->isLink())kayitoInstallerCleanup($entry->getPathname());else unlink($entry->getPathname());
    }rmdir($path);
}
$snapshot=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
$driver=$snapshot;
foreach($driver['columns'] as $index=>&$column){
    foreach(['max_length','precision','scale'] as $key)$column[$key]=(string)$column[$key];
    foreach(['is_nullable','is_identity','is_computed'] as $key)$column[$key]=$index%2===0?($column[$key]?'1':'0'):$column[$key];
}unset($column);
$catalog=new KayitoInstallerCatalog($driver);$calls=[];$secret='synthetic-password-never-print';
$factory=static function($dsn,$user,$password)use($catalog,&$calls){$calls[]=[$dsn,$user,$password];return $catalog;};
$environment=static function(string $key)use($secret){return ['KAYITO_SQL_HOST'=>'localhost','KAYITO_SQL_PORT'=>'1433','KAYITO_SQL_USER'=>'fixture','KAYITO_SQL_PASSWORD'=>$secret][$key]??false;};
$options=KayitoInstallerPlan::arguments(['--plan','--source','MuOnline97k']);
$temporary=sys_get_temp_dir().'/webengine-kayito-plan-'.bin2hex(random_bytes(8));
foreach(['/install','/includes/backend','/includes/config'] as $directory)mkdir($temporary.$directory,0700,true);
try{
    kayitoInstallerCheck(KayitoInstallerPlan::arguments([])===null&&KayitoInstallerPlan::arguments(['--help'])===null,'Default/help is a connection-free usage request.');
    $plan=KayitoInstallerPlan::build($options,[], $factory,$environment);$sql=KayitoInstallerPlan::sql($plan);
    kayitoInstallerCheck(count($calls)===1&&$calls[0]===['odbc:Driver={SQL Server};Server=localhost,1433;Database=MuOnline97k;','fixture',$secret],'PDO ODBC receives a validated source DSN with separate credentials.');
    kayitoInstallerCheck(count($catalog->queries)===2&&$catalog->closes===2,'Inspection performs two fixed catalog reads and closes both cursors.');
    kayitoInstallerCheck(($plan['database']??($plan['source_database']??''))==='MuOnline97k'&&strpos($sql,'ZendaWeb_KAYITO_ACCOUNTS')!==false,'Customer planning supplies website-only account identity objects inside the requested game database.');
    kayitoInstallerCheck(stripos($sql,'CREATE DATABASE')===false&&!preg_match('/(?:CREATE|ALTER|DROP)\s+TABLE\s+(?:dbo\.)?\[?MEMB_INFO\]?/i',$sql)&&strpos($sql,'WebEngine97k')===false,'Generated review SQL creates no separate database and never changes native account table definitions.');
    kayitoInstallerCheck(strpos($sql,$secret)===false&&strpos($sql,'odbc:')===false&&strpos($sql,'fixture')===false,'SQL output contains neither credentials nor the connection DSN.');
    kayitoInstallerCheck(substr_count($sql,"\nGO\n")===count($plan['batches'])&&strpos($sql,'This command did not execute this SQL.')!==false,'Printed SQL preserves reviewable batch boundaries and plan-only status.');
    $normalized=KayitoInstallerPlan::inspect(new KayitoInstallerCatalog($driver),'MuOnline97k');
    foreach($normalized['columns'] as $column){
        if($column['table_name']!=='MEMB_INFO')continue;
        kayitoInstallerCheck(is_int($column['max_length'])&&is_bool($column['is_nullable'])&&array_key_exists('default_definition',$column)&&array_key_exists('collation_name',$column),'Native account type/default/collation facts survive PDO normalization: '.$column['column_name']);
    }
    foreach([['--apply'],['--plan','--password',$secret],['--source','MuOnline97k'],['--plan','--plan'],['--plan','--source'],['--plan','--website','WebEngine97k'],['--plan','--source','master'],['--plan','--source','Native;DROP TABLE X'],['--plan','--source','Native with spaces']] as $arguments)kayitoInstallerReject(static function()use($arguments){KayitoInstallerPlan::arguments($arguments);},'Unsupported, unsafe or incomplete CLI request rejects before SQL connection.');
    foreach(['KAYITO_SQL_HOST'=>'localhost;PWD='.$secret,'KAYITO_SQL_PORT'=>'65536','KAYITO_SQL_USER'=>"fixture\nprivate",'KAYITO_SQL_PASSWORD'=>''] as $key=>$value){
        $before=count($calls);$invalid=static function(string $name)use($environment,$key,$value){return $name===$key?$value:$environment($name);};
        kayitoInstallerReject(static function()use($options,$factory,$invalid){KayitoInstallerPlan::build($options,[],$factory,$invalid);},'Invalid DSN/credential option is rejected before the PDO factory.');
        kayitoInstallerCheck(count($calls)===$before,'Invalid connection settings cannot initiate a SQL connection.');
    }
    $wrong=new KayitoInstallerCatalog($driver);$wrong->database='OtherDatabase';
    kayitoInstallerReject(static function()use($wrong){KayitoInstallerPlan::inspect($wrong,'MuOnline97k');},'A connection to an unrelated database cannot generate native views.');
    kayitoInstallerCheck(count($wrong->queries)===1&&$wrong->closes===1,'Wrong-database rejection stops before reading its column catalog.');
    $failed=new KayitoInstallerCatalog($driver);$failed->executeFails=true;
    try{KayitoInstallerPlan::inspect($failed,'MuOnline97k');throw new DomainException('Unexpected catalog success.');}catch(RuntimeException $expected){kayitoInstallerCheck($failed->closes===1&&count($failed->queries)===1,'Failed metadata execution releases its cursor and stops inspection.');}
    foreach(['is_identity'=>'unexpected','default_definition'=>['unsafe'],'collation_name'=>['unsafe'],'max_length'=>'8001'] as $key=>$value){
        $bad=$driver;$bad['columns'][0][$key]=$value;
        kayitoInstallerReject(static function()use($bad){KayitoInstallerPlan::inspect(new KayitoInstallerCatalog($bad),'MuOnline97k');},'Malformed native catalog values do not produce partial SQL.');
    }
    $installed=['SQL_DB_HOST'=>'fixture-host','SQL_DB_PORT'=>1434,'SQL_DB_USER'=>'installed-user','SQL_DB_PASS'=>'installed-only-secret'];$installedCatalog=new KayitoInstallerCatalog($driver);$installedConnection=[];
    KayitoInstallerPlan::build($options,$installed,static function($dsn,$user,$password)use($installedCatalog,&$installedConnection){$installedConnection=[$dsn,$user,$password];return $installedCatalog;},static function($name){return false;});
    kayitoInstallerCheck($installedConnection===['odbc:Driver={SQL Server};Server=fixture-host,1434;Database=MuOnline97k;','installed-user','installed-only-secret'],'Installed connection settings are read without changing their database configuration.');
    // Actual entry runs in an owned package skeleton. Every plan attempt below rejects before PDO.
    copy($root.'/install/kayito.php',$temporary.'/install/kayito.php');
    file_put_contents($temporary.'/includes/backend/autoload.php','<?php require_once '.var_export($root.'/includes/backend/autoload.php',true).';');
    $run=static function(array $arguments)use($temporary):array{
        $pipes=[];$process=proc_open(array_merge([PHP_BINARY,$temporary.'/install/kayito.php'],$arguments),[1=>['pipe','w'],2=>['pipe','w']],$pipes,$temporary,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not start isolated customer entry.');
        $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($process),$out,$error];
    };
    file_put_contents($temporary.'/includes/config/webengine.json','{invalid synthetic-private-config');
    [$code,$out,$error]=$run([]);kayitoInstallerCheck($code===0&&$error===''&&strpos($out,'KAYITO_SQL_PASSWORD')!==false,'Actual customer entry defaults to usage without reading installed credentials.');
    [$code,$out,$error]=$run(['--apply']);kayitoInstallerCheck($code===1&&$out===''&&strpos($error,'Only --plan')!==false,'Actual entry exposes no SQL apply mode.');
    [$code,$out,$error]=$run(['--plan']);kayitoInstallerCheck($code===1&&$out===''&&strpos($error,'synthetic-private-config')===false&&strpos($error,'Could not inspect the native catalog')!==false,'Actual entry sanitizes configuration failures without printing private exception details.');
    $environmentBefore=[];foreach(['KAYITO_SQL_HOST','KAYITO_SQL_PORT','KAYITO_SQL_USER','KAYITO_SQL_PASSWORD'] as $key){$environmentBefore[$key]=getenv($key);putenv($key.'='.($key==='KAYITO_SQL_HOST'?'invalid;private-host':($key==='KAYITO_SQL_PASSWORD'?$secret:'fixture')));}
    try{
        file_put_contents($temporary.'/includes/config/webengine.json','{}');[$code,$out,$error]=$run(['--plan','--source','MuOnline97k']);
        kayitoInstallerCheck($code===1&&$out===''&&strpos($error,$secret)===false&&strpos($error,'private-host')===false,'Actual entry rejects invalid connection settings with no partial SQL or credential echo.');
    }finally{foreach($environmentBefore as $key=>$value)putenv($value===false?$key:$key.'='.$value);}
    echo 'PASS: '.$checks.' Kayito customer installer plan checks. Recording metadata facade, owned entry files; no SQL.'.PHP_EOL;
}finally{kayitoInstallerCleanup($temporary);}
