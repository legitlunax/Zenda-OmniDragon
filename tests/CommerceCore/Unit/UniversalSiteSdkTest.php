<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalSdk;
use WebEngine\Backend\Account\UniversalConnectionHistoryReadRepository;
use WebEngine\Backend\Kernel;

return static function(callable $check,callable $throws):void {
    $directory=sys_get_temp_dir().'/universal-site-sdk-'.bin2hex(random_bytes(8));
    mkdir($directory,0700,true);
    try {
        $config=new Repository($directory);
        $config->save('webengine',['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
            'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        // Execute the actual parameterized projection against in-memory rows. Only TOP syntax is translated.
        $pdo=new class('sqlite::memory:') extends PDO {
            public array $queries=[];
            #[\ReturnTypeWillChange]
            public function prepare($query,$options=[]){
                $this->queries[]=$query;
                if(preg_match('/^SELECT TOP (\d+) /',$query,$match))$query=preg_replace('/^SELECT TOP \d+ /','SELECT ',$query).' LIMIT '.$match[1];
                return parent::prepare($query,$options);
            }
        };
        $db=dB::fromPdo($pdo);
        $db->executeOrFail('CREATE TABLE LoginEvents (EventNumber INTEGER, LoginOwner TEXT, Moment TEXT, Realm TEXT, Address TEXT, EventState TEXT, PrivateHardware TEXT)');
        $db->executeOrFail("INSERT INTO LoginEvents VALUES (1,'owner','2026-10-01','RealmA','192.0.2.1','0','secret-a'),(2,'other','2026-10-02','RealmB','192.0.2.2','1','secret-b'),(3,'owner','2026-10-03','RealmC','192.0.2.3','1','secret-c')");
        $connections=[];
        $provider=new ConnectionProvider($config,false,static function($name)use($db,&$connections):dB{$connections[]=$name;return $db;});
        $column=static function(string $name):array{return ['status'=>'matched','column'=>$name];};
        $mapping=['domains'=>['connection_history'=>['status'=>'matched','table'=>'LoginEvents','connection'=>'Me_MuOnline','columns'=>[
            'id'=>$column('EventNumber'),'account_id'=>$column('LoginOwner'),'date'=>$column('Moment'),
            'server_name'=>$column('Realm'),'ip'=>$column('Address'),'state'=>$column('EventState'),'hwid'=>$column('PrivateHardware')]]]];
        $data=new UniversalDataAccess($provider,$mapping,new CapabilityRegistry());
        $dataCalls=0;$historyCalls=0;
        $sdk=new UniversalSdk(static function()use($data,&$dataCalls){++$dataCalls;return $data;},static function()use($data,&$historyCalls){++$historyCalls;return $data;});
        $check($dataCalls===0&&$historyCalls===0&&$connections===[],'SDK API construction does not resolve mappings or open connections.');
        $reader=new UniversalConnectionHistoryReadRepository($sdk);
        $check($historyCalls===0,'Account adapter construction remains lazy.');
        $expected=[['date'=>'2026-10-03','server'=>'RealmC','ip'=>'192.0.2.3','state'=>'1'],['date'=>'2026-10-01','server'=>'RealmA','ip'=>'192.0.2.1','state'=>'0']];
        $check($reader->recent('owner')===$expected,'Account application reads renamed history through the normalized SDK API.');
        $check($connections===['Me_MuOnline'],'History uses its mapped account logical connection.');
        $check($dataCalls===0&&$historyCalls===1,'Using one API does not resolve unrelated data services.');
        $check($sdk->connectionHistory()===$data&&$historyCalls===1,'Typed API is resolved once.');
        $check($sdk->data()===$data&&$sdk->data()===$data&&$dataCalls===1,'Generic data API shares the injected runtime gateway.');
        $check($data->getConnectionHistory('owner',1)===[$expected[0]],'History limit and descending identity ordering execute correctly.');
        $check($data->getConnectionHistory("owner' OR 1=1 --")===[],'History account scope is parameterized.');
        $check($data->getConnectionHistory('missing')===[],'Supported empty history is not an unavailable feature.');
        $check(strpos(json_encode($expected),'secret')===false&&count($expected[0])===4,'Private history projection has exactly four fields.');
        $last=end($pdo->queries);
        $check(strpos($last,'PrivateHardware')===false&&strpos($last,'LoginOwner')!==false,'SDK selects no hardware identifier or account identity in results.');
        foreach([0,101] as $limit)$throws(static function()use($data,$limit):void{$data->getConnectionHistory('owner',$limit);},'Reject unsafe history limits.',InvalidArgumentException::class);
        $throws(static function()use($data):void{$data->getConnectionHistory(' ');},'Reject empty account.',InvalidArgumentException::class);
        foreach(['id','account_id'] as $required){
            $bad=$mapping;unset($bad['domains']['connection_history']['columns'][$required]);$before=count($connections);
            $unsafe=new UniversalDataAccess($provider,$bad);
            $throws(static function()use($unsafe):void{$unsafe->getConnectionHistory('owner');},'Incomplete required history mapping fails closed.',DomainException::class);
            $check(count($connections)===$before,'Incomplete history mapping fails before connection acquisition.');
        }
        foreach(['ambiguous','missing'] as $status){
            $bad=$mapping;$bad['domains']['connection_history']['status']=$status;$unsafe=new UniversalDataAccess($provider,$bad);
            $throws(static function()use($unsafe):void{$unsafe->getConnectionHistory('owner');},'Explicit unresolved history mapping is not silently hidden.',DomainException::class);
        }
        $bad=$mapping;$bad['domains']['connection_history']['connection']='OtherDatabase';$unsafe=new UniversalDataAccess($provider,$bad);
        $throws(static function()use($unsafe):void{$unsafe->getConnectionHistory('owner');},'Unknown connection cannot fall back to another target.',DomainException::class);
        $bad=$mapping;$bad['domains']['connection_history']['table']='LoginEvents; DROP';$unsafe=new UniversalDataAccess($provider,$bad);
        $throws(static function()use($unsafe):void{$unsafe->getConnectionHistory('owner');},'Reject malicious mapped identifiers.',DomainException::class);
        $sparse=$mapping;foreach(['date','server_name','ip','state'] as $role)unset($sparse['domains']['connection_history']['columns'][$role]);
        $sparseData=new UniversalDataAccess($provider,$sparse);
        $check($sparseData->getConnectionHistory('owner',1)===[['date'=>null,'server'=>'','ip'=>'','state'=>'']],'Sparse optional fields do not consult unrelated profile constants.');
        $absent=new UniversalDataAccess($provider,['domains'=>['character'=>['status'=>'matched']]]);$before=count($connections);
        $check($absent->getConnectionHistory('owner')===null&&count($connections)===$before,'Undiscovered optional history stays unsupported without a connection.');
        $invalid=new UniversalSdk(static function(){return new stdClass();},static function(){return new stdClass();});
        $throws(static function()use($invalid):void{$invalid->data();},'SDK rejects invalid data factories.',LogicException::class);
        $throws(static function()use($invalid):void{$invalid->connectionHistory();},'SDK rejects invalid typed reader factories.',LogicException::class);
        $kernel=new Kernel($directory,$config);
        $kernel->services()->replace('universal.db',static function()use($data):UniversalDataAccess{return $data;});
        $production=$kernel->universalSdk();
        $check($kernel->services()->get('universal.sdk')===$production,'Kernel exposes one SDK API entry point.');
        $check($production->data()===$kernel->universalDb(),'SDK and legacy data entry share the same authoritative gateway.');
        $check($production->gameData() instanceof \WebEngine\Backend\Database\Universal\GameDataInterface
            && $production->gameData()===$production->gameData(),'Production kernel exposes one lazy game-data API.');
        $check((new UniversalConnectionHistoryReadRepository($production))->recent('owner')===$expected,'Production SDK wiring reaches mapped history.');
        $root=dirname(__DIR__,3);
        foreach(['/includes/backend/src/Account/SqlConnectionHistoryReadRepository.php','/includes/backend/src/Account/UniversalConnectionHistoryReadRepository.php'] as $path){
            $source=(string)file_get_contents($root.$path);
            $check(!preg_match('/SELECT |->(?:query_fetch|fetchAllOrFail|prepare)\(/',$source),'Account adapter has no SQL: '.$path);
        }
        $db->executeOrFail('DROP TABLE LoginEvents');
        $throws(static function()use($reader):void{$reader->recent('owner');},'History transport failure is not fabricated as empty data.');
    } finally {
        foreach(new DirectoryIterator($directory) as $file)if(!$file->isDot()&&$file->isFile())unlink($file->getPathname());
        rmdir($directory);
    }
};