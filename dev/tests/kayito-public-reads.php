<?php
declare(strict_types=1);
/** Sparse native Kayito catalog rebuilt in SQLite memory; owned caches/config only, no MSSQL or HTTP. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(count($argv)!==1)throw new RuntimeException('This offline fixture takes no arguments.');
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/kayito97k.tables.php';
require $root.'/includes/classes/class.validator.php';
require $root.'/includes/classes/class.character.php';
require $root.'/includes/classes/class.profiles.php';
require $root.'/includes/classes/class.newrankings.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\RankingPresets;
use WebEngine\Backend\Game\ReadService;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
$checks=0;
function kayitoReadCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function check_value($value):bool{return $value!==null&&$value!==''&&$value!==false;}
function config($key,$return=false){return $GLOBALS['kayitoReadWeb'][$key]??null;}
function custom($key){return $GLOBALS['custom'][$key]??null;}
function lang($key,$return=false){return $key;}
function loadCache($file){$path=__PATH_CACHE__.$file;return is_file($path)?json_decode(file_get_contents($path),true):[];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function csrf_validate(){return true;}
function admincp_allowed($module,$method){return false;}
function admincp_base($module){return 'https://fixture.invalid/admincp/?module='.$module;}
function message($type,$text){$GLOBALS['kayitoReadMessages'][]=[$type,$text];echo '<p>'.htmlspecialchars($text).'</p>';}
function backend(){return new class{
    public function services(){return $this;}
    public function get($key){
        // rankings_manager resolves the shared ranking reader instead of building its own instance.
        if($key==='rankings.reader')return new NewRankings();
        if($key!=='tasks')throw new RuntimeException('Unexpected fixture service.');
        return $this;
    }
    public function taskByFile($file){return null;}
};}
final class KayitoPublicDatabase {
    public dB $memory;
    public array $queries=[];
    public function __construct(dB $memory){$this->memory=$memory;}
    private function sql(string $sql):string{
        $this->queries[]=$sql;
        // Translate only SQL Server presentation/limit syntax; nonexistent columns still fail in SQLite.
        $sql=preg_replace('/^SELECT TOP [0-9]+ /i','SELECT ',$sql);
        return preg_replace('/CONVERT\(varchar\(max\),\s*([A-Za-z0-9_.\[\]]+),\s*2\)/i','hex($1)',$sql);
    }
    public function query_fetch($sql,$params=[]){$rows=$this->memory->fetchAllOrFail($this->sql($sql),$params);return $rows?:null;}
    public function query_fetch_single($sql,$params=[]){return $this->memory->fetchOneOrFail($this->sql($sql),$params);}
    public function query($sql,$params=[]){
        if(strpos($sql,'IF NOT EXISTS')===0)return true; // Real ranking constructor DDL is an offline no-op.
        if(strpos($sql,'INSERT INTO ZendaWeb_NEWRANKINGS')!==0)throw new RuntimeException('Unexpected fixture mutation.');
        return $this->memory->executeOrFail($sql,$params)>=0;
    }
}
class Connection{public static function Database($logical){if(!in_array($logical,['MuOnline','Me_MuOnline'],true))throw new RuntimeException('Unexpected connection.');return $GLOBALS['kayitoPublicDb'];}}
class common{
    public function accountOnline($account){$row=Connection::Database('Me_MuOnline')->query_fetch_single('SELECT ConnectStat FROM MEMB_STAT WHERE memb___id=?',[$account]);return $row&&(int)$row['ConnectStat']===1;}
}
function kayitoReadCleanup(string $path):void{
    foreach(new DirectoryIterator($path) as $entry)if(!$entry->isDot()){
        if($entry->isDir()&&!$entry->isLink())kayitoReadCleanup($entry->getPathname());else unlink($entry->getPathname());
    }
    rmdir($path);
}
$temporary=sys_get_temp_dir().'/webengine-kayito-reads-'.bin2hex(random_bytes(8));
foreach(['/includes/config/modules','/includes/cache/profiles/players','/includes/cache/profiles/guilds','/includes/logs'] as $directory)mkdir($temporary.$directory,0700,true);
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_CACHE__',$temporary.'/includes/cache/');
$previous=set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
try{
    $snapshot=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,64,JSON_THROW_ON_ERROR);
    $tables=[];$types=[];foreach($snapshot['columns'] as $column){
        $tables[$column['table_name']][]=$column['column_name'];
        $types[$column['table_name']][$column['column_name']]=in_array($column['sql_type'],['int','smallint','tinyint','bigint','bit'],true)?'INTEGER':(in_array($column['sql_type'],['varbinary','binary','image'],true)?'BLOB':'TEXT');
    }
    kayitoReadCheck(!in_array('Leadership',$tables['Character'],true)&&!isset($tables['MasterSkillTree'])&&!isset($tables['Gens_Rank']),'The reviewed native fixture has no invented modern progression.');
    $memory=dB::fromPdo(new PDO('sqlite::memory:'));
    foreach($tables as $table=>$columns){
        foreach(array_merge([$table],$columns) as $identifier)if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$identifier))throw new RuntimeException('Unsafe fixture schema identifier.');
        $parts=[];foreach($columns as $column)$parts[]='['.$column.'] '.($table==='ZendaWeb_NEWRANKINGS'&&$column==='id'?'INTEGER PRIMARY KEY':$types[$table][$column]);
        $memory->executeOrFail('CREATE TABLE ['.$table.'] ('.implode(',',$parts).')');
    }
    $inventory='0x'.str_repeat('FF',760);
    $memory->executeOrFail('INSERT INTO Character(AccountID,Name,Class,cLevel,ResetCount,GrandResetCount,Strength,Dexterity,Vitality,Energy,PkCount,PkLevel,Money,MapNumber,MapPosX,MapPosY,Inventory) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',['FixtureOne','KayitoHero',0,400,7,2,100,200,300,400,6,3,123456,0,125,126,$inventory]);
    $memory->executeOrFail('INSERT INTO Character(AccountID,Name,Class,cLevel,ResetCount,GrandResetCount) VALUES (?,?,?,?,?,?)',['FixtureTwo','OtherHero',16,300,3,1]);
    $memory->executeOrFail('INSERT INTO MEMB_STAT(memb___id,ConnectStat) VALUES (?,1),(?,0)',['FixtureOne','FixtureTwo']);
    $memory->executeOrFail('INSERT INTO Guild(Number,G_Name,G_Mark,G_Score,G_Master,G_Notice) VALUES (?,?,?,?,?,?)',[1,'Fixture','AB',250,'KayitoHero','Native guild']);
    $memory->executeOrFail('INSERT INTO GuildMember(Name,G_Name,G_Status) VALUES (?,?,?)',['KayitoHero','Fixture',128]);
    foreach(['RankingBloodCastle','RankingDevilSquare'] as $table)$memory->executeOrFail('INSERT INTO ['.$table.'](Name,Score) VALUES (?,?)',['KayitoHero',1234]);
    $kayitoPublicDb=new KayitoPublicDatabase($memory);
    $kayitoReadWeb=['server_files'=>'kayito97k','webengine_cms_installed'=>true,'system_active'=>true,'ip_block_system_enable'=>false,'admins'=>[],
        'SQL_USE_2_DB'=>false,'SQL_DB_HOST'=>'invalid-fixture','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'memory','SQL_DB_2_NAME'=>'memory','SQL_DB_USER'=>'fixture','SQL_DB_PASS'=>'fixture','SQL_PDO_DRIVER'=>'0'];
    $repository=new Repository($temporary.'/includes/config');$repository->save('webengine',$kayitoReadWeb);$repository->save('backend',['api'=>['requests_per_minute'=>10000]]);
    $provider=new ConnectionProvider($repository,true,static function()use($memory):dB{return $memory;});
    $read=new ReadService($provider);
    kayitoReadCheck($read->online()===1,'Backend online count uses the native account status table.');
    $mine=$read->characters('FixtureOne');
    kayitoReadCheck(count($mine)===1&&array_keys($mine[0])===['name','class','level','resets']&&$mine[0]['name']==='KayitoHero'&&(int)$mine[0]['resets']===7,'Backend account character shape and native reset counter are preserved.');
    kayitoReadCheck($read->characters("FixtureOne' OR 1=1 --")===[],'Account ownership input remains bound.');
    $kernel=new Kernel($temporary,$repository);$kernel->services()->replace('connections',static function()use($provider){return $provider;});$_SESSION=[];
    $response=$kernel->handle(new Request('GET','/status'));
    kayitoReadCheck($response->status===200&&$response->payload['data']===['online'=>1],'Real backend status route keeps its response envelope.');
    kayitoReadCheck($kernel->handle(new Request('GET','/me/characters'))->status===401,'Backend account route still requires the website session.');
    $_SESSION=['valid'=>true,'userid'=>123,'username'=>'FixtureOne','timeout'=>time()];$response=$kernel->handle(new Request('GET','/me/characters'));
    kayitoReadCheck($response->status===200&&$response->payload['data']===$mine,'Real backend account route returns only the session owner characters.');
    $profiles=new weProfiles();$profiles->setType('player');$profiles->setRequest('KayitoHero');$data=$profiles->data();
    kayitoReadCheck(count($data)===20&&$data[1]==='KayitoHero'&&$data[4]==='7'&&$data[11]==='2','Legacy public player cache retains its complete native shape.');
    kayitoReadCheck($data[9]==='0'&&$data[14]==='0'&&$data[12]==='Fixture'&&$data[13]==='1','Absent command/master fields are zero; native guild and online state remain available.');
    $profiles->setType('guild');$profiles->setRequest('Fixture');$guild=$profiles->data();
    kayitoReadCheck(count($guild)===8&&$guild[6]==='KayitoHero-128'&&$guild[7]==='','Guild cache retains native member roles without querying a missing alliance field.');
    $catalog=RankingPresets::generalColumns();
    foreach(['C.Leadership','M.MasterLevel','G.Family','G.Contribution'] as $key)kayitoReadCheck(!isset($catalog[$key]),'Unavailable native ranking column is omitted: '.$key);
    kayitoReadCheck(count(RankingPresets::filters())===4,'General ranking filters offer only available native values.');
    $presets=RankingPresets::definitions();
    kayitoReadCheck(!isset($presets['masterlevel'])&&!isset($presets['gens']),'Absent master and Gens rankings are unavailable.');
    kayitoReadCheck(array_keys(RankingPresets::eventDefinitions())===['bloodcastle','devilsquare'],'Only native Kayito event score tables are offered.');
    $service=new NewRankings();$id=0;
    file_put_contents(__PATH_CACHE__.'online_characters.cache',json_encode(['KayitoHero'],JSON_THROW_ON_ERROR));
    foreach($presets as $key=>$preset){
        if($key==='general')continue;
        $definition=['id'=>++$id,'title'=>$preset['name'],'slug'=>$key,'query_type'=>$preset['query_type']??'table','query_select'=>$preset['select'],'query_from'=>$preset['from'],'query_join'=>$preset['join'],'query_where'=>$preset['where'],'query_orderby'=>$preset['orderby'],'results_limit'=>25,'cache_ttl'=>300,'display_template'=>$preset['template'],'columns_definition'=>$preset['columns'],'is_active'=>1,'sort_order'=>$id];
        $columns=array_keys($definition);$memory->executeOrFail('INSERT INTO ZendaWeb_NEWRANKINGS('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')',array_values($definition));
        $rows=$service->fetchData($definition);
        kayitoReadCheck(count($rows)>=1,'The native sparse schema executes the '.$key.' ranking without absent tables/columns.');
        if($key==='onlineplayers')kayitoReadCheck(count($rows)===1&&$rows[0]['Name']==='KayitoHero','Online ranking retains the native cached online identity filter.');
        if(in_array($key,['bloodcastle','devilsquare'],true))kayitoReadCheck((int)$rows[0]['Score']===1234&&strpos($preset['select'],'Score_semanal')===false,'Native event ranking uses total score only: '.$key);
    }
    $general=$presets['general'];
    foreach($catalog as $key=>$column){
        $sql='SELECT '.RankingPresets::expression($column).' FROM '.$general['from'].' '.$general['join'];
        kayitoReadCheck(count($kayitoPublicDb->query_fetch($sql))===2,'General ranking column executes against the sparse native schema: '.$key);
    }
    $unsupported=['query_select'=>'C.Name,M.MasterLevel','query_from'=>'Character C','query_join'=>'LEFT JOIN MasterSkillTree M ON M.Name=C.Name','query_where'=>'','query_orderby'=>'M.MasterLevel DESC'];
    $saved=array_replace($definition,$unsupported,['id'=>++$id,'title'=>'Saved modern ranking','slug'=>'saved-modern']);
    $memory->executeOrFail('INSERT INTO ZendaWeb_NEWRANKINGS('.implode(',',array_keys($saved)).') VALUES ('.implode(',',array_fill(0,count($saved),'?')).')',array_values($saved));
    kayitoReadCheck(count($service->loadAllAdmin())===count($service->loadAll())+1&&$service->getBySlug('saved-modern')===null,'Saved unavailable modern rankings remain editable while public navigation hides them.');
    $before=count($kayitoPublicDb->queries);try{$service->fetchData($saved);throw new RuntimeException('Unavailable ranking was not rejected.');}catch(DomainException $expected){}
    kayitoReadCheck(count($kayitoPublicDb->queries)===$before,'An unavailable saved native ranking is rejected before querying the game database.');
    $_GET=['action'=>'add'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';$kayitoReadMessages=[];
    ob_start();try{require $root.'/admincp/modules/newrankings_manager.php';}finally{$html=ob_get_clean();}
    foreach(['bloodcastle','devilsquare','resets','grandresets','guilds'] as $key)kayitoReadCheck(strpos($html,'value="'.$key.'"')!==false,'Real AdminCP creation form offers '.$key.'.');
    foreach(['masterlevel','gens','chaoscastle','duel','gvg','tvt'] as $key)kayitoReadCheck(strpos($html,'value="'.$key.'"')===false,'Real AdminCP creation form omits unavailable '.$key.'.');
    kayitoReadCheck(strpos($html,'value="C.Leadership"')===false&&strpos($html,'value="M.MasterLevel"')===false,'Real AdminCP general ranking columns match the sparse schema.');
    $before=count($service->loadAllAdmin());$_POST=['save_ranking'=>'1','edit_id'=>'','ranking_type'=>'masterlevel'];$_SERVER['REQUEST_METHOD']='POST';
    ob_start();try{require $root.'/admincp/modules/newrankings_manager.php';}finally{ob_end_clean();}
    kayitoReadCheck(count($service->loadAllAdmin())===$before&&end($kayitoReadMessages)[0]==='error','Real AdminCP rejects an unavailable preset submitted by hand without creating a ranking.');
    echo 'PASS: '.$checks.' Kayito public/backend read checks. Native sparse SQLite schema and owned files only.'.PHP_EOL;
}finally{restore_error_handler();kayitoReadCleanup($temporary);}
