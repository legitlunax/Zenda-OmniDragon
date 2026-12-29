<?php
declare(strict_types=1);
use WebEngine\Backend\Omniversal\SchemaCatalog;
use WebEngine\Backend\Omniversal\SchemaCatalogInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;

return static function(callable $check,callable $throws):void {
    $db=new class {public $result=[];public array $queries=[];public function fetchAllOrFail($sql,array $params=[]){$this->queries[]=[$sql,$params];return $this->result;}};
    $connections=[];$reader=new SchemaCatalog(static function($alias)use(&$connections,$db){$connections[]=$alias;return $db;});
    $check($connections===[],'Catalog construction opens no connection.');
    $check($reader->tables('MuOnline')===[],'Genuine empty discovery returns no guessed tables.');
    $check($connections===['MuOnline']&&strpos($db->queries[0][0],'WHERE t.is_ms_shipped=0 ORDER BY s.name,t.name,c.column_id')!==false&&$db->queries[0][1]===[],'Discovery uses selected role, user tables and schema/table/column order.');
    $db->result=[['schema_name'=>'dbo','table_name'=>'Characters','column_name'=>'Name'],['schema_name'=>'dbo','table_name'=>'Characters','column_name'=>'Level'],['schema_name'=>'rewards','table_name'=>'Members','column_name'=>'UserKey'],['schema_name'=>'custom','table_name'=>'Coins & <labels>','column_name'=>'Value With Space']];
    $expected=['Characters'=>['Name'=>'Name','Level'=>'Level'],'rewards.Members'=>['UserKey'=>'UserKey'],'custom.Coins & <labels>'=>['Value With Space'=>'Value With Space']];
    $check($reader->tables('Me_MuOnline')===$expected,'Discovery preserves order, non-dbo qualification and actual unusual identifiers without inferring mappings.');
    $db->result=[];$check($reader->tables('Me_MuOnline')===[],'Catalog is fresh per call, not a stale metadata cache.');
    foreach(['ZendaWeb','Other','MuOnline;DROP',''] as $alias){$before=count($connections);$throws(static function()use($reader,$alias){$reader->tables($alias);},'Unknown role refuses before resolution.',DomainException::class);$check(count($connections)===$before,'Invalid role opens no connection.');}
    foreach([false,null,'bad',[null],[[]],[['schema_name'=>'dbo','table_name'=>'X','column_name'=>'']]] as $invalid){$db->result=$invalid;$throws(static function()use($reader){$reader->tables('MuOnline');},'Malformed strict results refuse instead of appearing empty.',RuntimeException::class);}
    $failed=new SchemaCatalog(static function(){throw new RuntimeException('Private host credentials');});
    try{$failed->tables('MuOnline');throw new LogicException('Expected refusal');}catch(RuntimeException $error){$check($error->getMessage()==='Schema catalog is unavailable. Please try again.'&&$error->getPrevious()!==null,'Failure exposes safe text and preserves private cause.');}
    $invalid=new SchemaCatalog(static function(){return new stdClass();});$throws(static function()use($invalid){$invalid->tables('MuOnline');},'Strict reader contract is required.',RuntimeException::class);
    $unused=static function(){throw new LogicException('Unrelated gateway resolved');};$sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['schema_catalog']['configured'],'Missing factory is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->schemaCatalog();},'Missing factory fails closed.',LogicException::class);
    $calls=0;$factory=static function()use(&$calls,$reader){return ++$calls===1?new stdClass():$reader;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['schema_catalog']['resolved'],'SDK inspection never resolves schema discovery.');
    $throws(static function()use($sdk){$sdk->schemaCatalog();},'Invalid factory type fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['schema_catalog']['resolved'],'Wrong factory type never claims readiness.');
    $check($sdk->schemaCatalog()===$reader&&$sdk->schemaCatalog()===$reader&&$calls===2,'Valid retry caches one typed catalog.');
    $directory=sys_get_temp_dir().'/omniversal-schema-'.bin2hex(random_bytes(6));mkdir($directory,0700,true);
    try{
        foreach(['single','account','website'] as $mode){
            $config=new Repository($directory);$config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture','SQL_USE_2_DB'=>$mode!=='single','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_3_DB'=>$mode==='website','SQL_DB_3_NAME'=>'WebFixture','SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
            $database=new class extends dB {public function __construct(){}public function fetchAllOrFail($sql,array $params=[]):array{return [];}};
            $opened=[];$provider=new ConnectionProvider($config,false,static function($logical)use(&$opened,$database){$opened[]=$logical;return $database;});$kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});
            $sdk=$kernel->omniversalSdk();$catalog=$sdk->schemaCatalog();$check($opened===[]&&$catalog instanceof SchemaCatalogInterface,'Kernel and catalog resolution remain connection-free: '.$mode);
            $catalog->tables('MuOnline');$catalog->tables('Me_MuOnline');
            $check($opened===['MuOnline',$mode==='single'?'MuOnline':'Me_MuOnline'],'Game/account discovery routes without resolving website database: '.$mode);
        }
        $source=file_get_contents(dirname(__DIR__,3).'/admincp/inc/module-config.php');$body=substr($source,strpos($source,'function admincp_database_catalog'));
        $check(strpos($body,'->schemaCatalog()->tables($alias)')!==false&&strpos($body,'Connection::Database')===false&&strpos($body,'FROM sys.tables')===false,'Administration delegates metadata SQL to SDK, retaining only UI fallback hints.');
        foreach(['creditsconfigs','vipconfigs'] as $page){$source=file_get_contents(dirname(__DIR__,3).'/admincp/modules/'.$page.'.php');$check(strpos($source,'AdminPolicy::allows')<strpos($source,'admincp_database_catalog()'),'Page role denial precedes private discovery: '.$page);}
    }finally{foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);}
};