<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\OverviewSummary;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\MappedOverviewReads;
use WebEngine\Backend\Omniversal\OmniversalSdk;

return static function(callable $check, callable $throws): void {
    $directory=sys_get_temp_dir().'/overview-composition-'.bin2hex(random_bytes(6));
    mkdir($directory,0700,true);
    try{
        $config=new Repository($directory);
        $config->save('webengine',['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'Game',
            'SQL_DB_2_NAME'=>'Accounts','SQL_USE_2_DB'=>true,'SQL_USE_3_DB'=>true,'SQL_DB_3_NAME'=>'Site',
            'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $config->save('vip',['vip_database'=>'MuOnline','vip_table'=>'custom.VipRows','vip_id_col'=>'Owner',
            'vip_level_col'=>'Level','vip_expire_col'=>'Expiry','vip_user_id'=>'username']);
        $makeDb=static function(){return new class extends dB {
            public array $queries=[];
            public bool $fail=false;
            public bool $vip=true;
            public bool $guid=true;
            public bool $connection=true;
            public $count='8';
            public $rows=[];
            public int $closed=0;
            public function __construct(){}
            public function query($sql,$array=''){
                $this->queries[]=$sql;
                if($this->fail)throw new RuntimeException('private-driver-secret');
                if((!$this->vip&&strpos($sql,'VipRows')!==false)||(!$this->guid&&strpos($sql,'[Id]')!==false)||(!$this->connection&&strpos($sql,'ConnectTM')!==false))return false;
                return new class($this){private $db;public function __construct($db){$this->db=$db;}public function closeCursor(){++$this->db->closed;}};
            }
            public function query_fetch_single($sql,$array=''){
                $this->queries[]=$sql;if($this->fail)throw new RuntimeException('private-driver-secret');return ['result'=>$this->count];
            }
            public function query_fetch($sql,$array=''){
                $this->queries[]=$sql;if($this->fail)throw new RuntimeException('private-driver-secret');return $this->rows;
            }
        };};
        $handles=['MuOnline'=>$makeDb(),'Me_MuOnline'=>$makeDb(),'ZendaWeb'=>$makeDb()];$resolved=[];
        $provider=new ConnectionProvider($config,true,static function($name)use(&$resolved,$handles):dB{$resolved[]=$name;return $handles[$name];});
        $col=static function($name){return ['status'=>'matched','column'=>$name];};
        $mapping=['constants'=>['ZendaWeb_CRON'=>'CronRows'],'domains'=>[
            'account'=>['status'=>'matched','connection'=>'Me_MuOnline','table'=>'Users','schema'=>'auth','columns'=>[
                'username'=>$col('Login'),'member_guid'=>$col('Id'),'email'=>$col('Email'),'block_code'=>$col('Blocked')]],
            'online_status'=>['status'=>'matched','connection'=>'Me_MuOnline','table'=>'Sessions','columns'=>[
                'account_id'=>$col('Owner'),'connect_stat'=>$col('Connected')]],
            'character'=>['status'=>'matched','connection'=>'MuOnline','table'=>'Heroes','columns'=>[]],
            'guild'=>['status'=>'matched','connection'=>'MuOnline','table'=>'Clans','columns'=>[]],
        ]];
        $data=new UniversalDataAccess($provider,$mapping,new CapabilityRegistry(['flags'=>['account_guid'=>true]]));
        $mappingCalls=0;$reads=new MappedOverviewReads($provider,$config,static function()use($data,&$mappingCalls){++$mappingCalls;return $data;});
        $check(!$resolved&&$mappingCalls===0,'Mapped reader construction performs no mapping or connection resolution.');
        $unused=static function(){throw new LogicException('Unrelated SDK service resolved.');};
        $countsCalls=0;$directoryCalls=0;
        $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,
            static function()use($reads,&$countsCalls){++$countsCalls;return $reads;},
            static function()use($reads,&$directoryCalls){++$directoryCalls;return $reads;});
        $metadata=$sdk->architecture();
        $check($metadata['gateways']['overview_counts']===['configured'=>true,'resolved'=>false]&&$metadata['gateways']['overview_directory']===['configured'=>true,'resolved'=>false],'Overview metadata reports composition only, without resolving.');
        $check(!$resolved&&$mappingCalls===0,'SDK metadata remains query-free.');
        $admins=['owner'=>100,'moderator'=>1];$summary=new OverviewSummary();
        $throws(static function()use($summary,$sdk,$admins){$summary->directory($admins,'stranger',static function()use($sdk){return $sdk->overviewDirectory();});},'Denied SDK directory does not resolve gateway.',\WebEngine\Backend\Http\Exception::class);
        $check($directoryCalls===0&&!$resolved,'Denied SDK caller never resolves mapping or connection.');
        $throws(static function()use($summary,$sdk,$admins){$summary->counts($admins,'stranger',static function()use($sdk){return $sdk->overviewCounts();});},'Denied SDK counts do not resolve gateway.',\WebEngine\Backend\Http\Exception::class);
        $check($countsCalls===0&&!$resolved,'Denied count caller never resolves mapping or connection.');
        $check($sdk->overviewCounts()===$reads&&$sdk->overviewCounts()===$reads&&$countsCalls===1,'Count factory resolves once.');
        $check($sdk->overviewDirectory()===$reads&&$sdk->overviewDirectory()===$reads&&$directoryCalls===1,'Directory factory resolves once.');
        $check(!$resolved&&$mappingCalls===0,'Gateway resolution itself performs no reads.');
        $counts=$summary->counts($admins,'moderator',static function()use($sdk){return $sdk->overviewCounts();});
        foreach($counts as $count)$check($count===['state'=>'available','value'=>8],'Mapped counts preserve fixed integer result contract.');
        $account=$handles['Me_MuOnline'];$game=$handles['MuOnline'];$site=$handles['ZendaWeb'];
        $check($account->queries[0]==='SELECT COUNT(*) as result FROM [Accounts].[auth].[Users]','Account table, schema and connection come from existing authority.');
        $check(in_array('SELECT COUNT(*) as result FROM [Accounts].[dbo].[Sessions] WHERE [Connected] = 1',$account->queries,true),'Online retains exact mapped predicate.');
        $check(in_array('SELECT COUNT(*) as result FROM [Accounts].[auth].[Users] WHERE [Blocked] = 1',$account->queries,true),'Banned preserves = 1 predicate.');
        $check(in_array('SELECT COUNT(*) as result FROM [Game].[custom].[VipRows] WHERE [Level] > 0 AND [Expiry] > GETDATE()',$account->queries,true),'VIP uses configured destination on account session, not semantic VIP guess.');
        $check($game->queries===['SELECT COUNT(*) as result FROM [Game].[dbo].[Heroes]','SELECT COUNT(*) as result FROM [Game].[dbo].[Clans]'],'Game counts use game handle only.');
        $check($site->queries===['SELECT COUNT(*) as result FROM [Site].[dbo].[CronRows]'],'Task read uses site mapping without scheduler execution.');
        if(!defined('ZendaWeb_CRON')){
            $noTasks=$mapping;unset($noTasks['constants']['ZendaWeb_CRON']);
            $reader=new MappedOverviewReads($provider,$config,static function()use($provider,$noTasks){return new UniversalDataAccess($provider,$noTasks);});
            $before=count($site->queries);
            $check($reader->counts()['tasks']===['state'=>'unsupported','value'=>null]&&count($site->queries)===$before,'Absent website task mapping is unsupported and performs no task read.');
        }
        $row=['memb_guid'=>4,'memb___id'=>'<Player>','mail_addr'=>'private@example.invalid','bloc_code'=>2,'LastConnection'=>1704067200,'AccountLevel'=>3,'AccountExpireDate'=>null];
        $account->rows=[array_merge($row,['password'=>'secret']),$row];
        $before=count($game->queries);$result=$reads->directory();$sql=end($account->queries);
        $check($result['state']==='available'&&$result['rows']===[$row,$row],'Mapped directory preserves ordered duplicates and only seven fields.');
        $check(strpos($sql,'SELECT TOP 12 m.[Id] AS memb_guid')===0&&strpos($sql,'ORDER BY m.[Id] DESC')!==false,'Mapped directory retains bound and GUID order.');
        $check(strpos($sql,'FROM [Accounts].[auth].[Users] m LEFT JOIN [Accounts].[dbo].[Sessions]')!==false,'Cross-table qualification follows existing domain descriptors.');
        $check(strpos($sql,'v.[Owner] COLLATE DATABASE_DEFAULT = m.[Login] COLLATE DATABASE_DEFAULT')!==false,'VIP username owner uses mapped account column.');
        $check(count($game->queries)===$before,'Directory never resolves VIP destination as an independent game read.');
        $check($account->closed>=4,'All optional raw probe cursors are released.');
        $config->save('vip',['vip_database'=>'MuOnline','vip_table'=>'custom.VipRows','vip_id_col'=>'Owner',
            'vip_level_col'=>'Level','vip_expire_col'=>'Expiry','vip_user_id'=>'userid']);
        $result=$reads->directory();$sql=end($account->queries);
        $check($result['vip']==='available'&&strpos($sql,'v.[Owner] = m.[Id] ORDER BY')!==false,'Numeric VIP owner uses mapped GUID without string collation.');
        $withoutGuid=$mapping;unset($withoutGuid['domains']['account']['columns']['member_guid']);
        $reader=new MappedOverviewReads($provider,$config,static function()use($provider,$withoutGuid){return new UniversalDataAccess($provider,$withoutGuid);});
        $result=$reader->directory();$sql=end($account->queries);
        $check($result['order']==='name_asc'&&$result['vip']==='unverified'&&strpos($sql,'LEFT JOIN [Game].[custom].[VipRows]')===false,'Missing discovered GUID does not guess numeric VIP ownership or another profile GUID.');
        $config->save('vip',['vip_database'=>'MuOnline','vip_table'=>'custom.VipRows','vip_id_col'=>'Owner',
            'vip_level_col'=>'Level','vip_expire_col'=>'Expiry','vip_user_id'=>'username']);
        $noGuidCaps=new UniversalDataAccess($provider,$mapping,new CapabilityRegistry(['flags'=>['account_guid'=>false]]));
        $reader=new MappedOverviewReads($provider,$config,static function()use($noGuidCaps){return $noGuidCaps;});
        $check($reader->directory()['order']==='name_asc','Explicit account GUID capability denial is respected.');
        $account->rows=[];
        $check($reads->directory()['state']==='available'&&$reads->directory()['rows']===[],'Successful mapped empty result is distinct from failure.');
        $account->count=0;
        $check($reads->counts()['accounts']===['state'=>'available','value'=>0],'Mapped genuine zero stays available.');
        foreach([false,null,-1,'-1','1.5',true,[],str_repeat('9',40)] as $invalidCount){
            $account->count=$invalidCount;
            $check($reads->counts()['accounts']===['state'=>'unavailable','value'=>null],'Mapped invalid or overflowing count is unavailable, not zero.');
        }
        $account->count='8';
        $account->vip=false;$account->guid=false;$account->connection=false;
        $result=$reads->directory();$sql=end($account->queries);
        $check($result['state']==='available'&&$result['order']==='name_asc'&&$result['vip']==='unverified'&&$result['connection']==='unverified','Probe failure keeps fallback without inventing unsupported evidence.');
        $check(strpos($sql,'NULL AS LastConnection')!==false&&strpos($sql,'ORDER BY m.[Login] ASC')!==false,'Optional probe failure keeps legacy null/name fallback.');
        $check($reads->counts()['vip']===['state'=>'unavailable','value'=>null],'VIP probe failure is unavailable, never unsupported or zero.');
        $account->fail=true;$counts=$reads->counts();
        $check($counts['accounts']['state']==='unavailable'&&$counts['characters']['value']===8&&$counts['tasks']['value']===8,'Account outage stays isolated from game/site reads.');
        $result=$reads->directory();
        $check($result['state']==='unavailable'&&$result['rows']===[]&&strpos(json_encode($result),'secret')===false,'Mapped outage releases no private rows or driver errors.');
        $account->fail=false;$account->vip=true;$account->guid=true;$account->connection=true;
        $bad=$mapping;$bad['domains']['account']['status']='ambiguous';
        $calls=count($account->queries);
        $badReads=new MappedOverviewReads($provider,$config,static function()use($provider,$bad){return new UniversalDataAccess($provider,$bad);});
        $check($badReads->directory()['state']==='unavailable'&&count($account->queries)===$calls,'Ambiguous discovered domain never falls back to legacy table or queries.');
        $check($badReads->counts()['characters']['value']===8,'Ambiguous account does not disable independent character count.');
        foreach(['username','email','block_code'] as $missing){
            $bad=$mapping;unset($bad['domains']['account']['columns'][$missing]);
            $reader=new MappedOverviewReads($provider,$config,static function()use($provider,$bad){return new UniversalDataAccess($provider,$bad);});
            $check($reader->directory()['state']==='unavailable','Explicit required '.$missing.' gap fails closed rather than guessing.');
        }
        $bad=$mapping;$bad['domains']['account']['table']='Users;DROP';
        $reader=new MappedOverviewReads($provider,$config,static function()use($provider,$bad){return new UniversalDataAccess($provider,$bad);});
        $check($reader->directory()['state']==='unavailable','Unsafe mapped identifiers never reach SQL.');
        $throws(static function()use($data){$data->readDescriptor('account','_TBL_MI_','MEMB_INFO','Me_MuOnline',['password'=>['_CLMN_PASSWD_','memb__pwd']]);},'Internal descriptor respects explicit unmapped roles even when a fallback was supplied.',DomainException::class);
        foreach(['connection','schema'] as $key){
            $bad=$mapping;$bad['domains']['account'][$key]='unsafe;value';
            $reader=new MappedOverviewReads($provider,$config,static function()use($provider,$bad){return new UniversalDataAccess($provider,$bad);});
            $check($reader->directory()['state']==='unavailable','Invalid discovered '.$key.' fails closed without fallback.');
        }
        $kernel=new Kernel($directory,$config);$trapCalls=0;
        $kernel->services()->replace('connections',static function()use(&$trapCalls){++$trapCalls;throw new LogicException('Unexpected connection provider resolution.');});
        $kernel->services()->replace('universal.db',$unused);
        $check($kernel->omniversalSdk()===$kernel->universalSdk(),'Kernel SDK aliases retain shared Overview gateway state.');
        $report=$kernel->omniversalSdk()->architecture();
        $check($report['gateways']['overview_counts']['configured']&&$report['gateways']['overview_directory']['configured']&&$trapCalls===0,'Kernel SDK construction and metadata do not resolve DB provider.');
        $kernel->services()->replace('connections',static function()use($provider){return $provider;});
        $reader=$kernel->omniversalSdk()->overviewCounts();
        $check($reader===$kernel->omniversalSdk()->overviewDirectory(),'Kernel composes one lazy mapped service behind both reader contracts.');
        $check(!$kernel->omniversalSdk()->architecture()['gateways']['data']['resolved'],'Overview gateway construction does not resolve mapping/data gateway.');
        $kernel->services()->replace('universal.db',static function()use($data){return $data;});
        $check($kernel->omniversalSdk()->overviewCounts()->counts()['accounts']['value']===8,'Actual Kernel reader factory uses existing universal.db mapping service.');
        $check($kernel->omniversalSdk()->overviewDirectory()->directory()['state']==='available','Actual Kernel directory gateway executes with synthetic mapped handles.');
        // Logical alias fallback is tested independently of process-global profile constants.
        foreach([[false,false,'Game','Game'],[true,false,'Accounts','Accounts'],[true,true,'Accounts','Site']] as [$two,$three,$accountDb,$siteDb]){
            $config->save('webengine',['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'Game',
                'SQL_DB_2_NAME'=>'Accounts','SQL_USE_2_DB'=>$two,'SQL_USE_3_DB'=>$three,'SQL_DB_3_NAME'=>'Site',
                'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
            $check($data->readDescriptor('account','_TBL_MI_','MEMB_INFO','Me_MuOnline',[])['table']==='['.$accountDb.'].[auth].[Users]','Account qualification honors one/two/three-database settings.');
            $check($provider->qualifiedTable('ZendaWeb','CronRows')==='['.$siteDb.'].[dbo].[CronRows]','Site qualification honors one/two/three-database settings.');
        }
        foreach(['overviewCounts','overviewDirectory'] as $method){
            $missing=new OmniversalSdk($unused,$unused);
            $throws(static function()use($missing,$method){$missing->$method();},'Missing '.$method.' factory fails closed.',LogicException::class);
            $invalid=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,static function(){return new stdClass();},static function(){return new stdClass();});
            $throws(static function()use($invalid,$method){$invalid->$method();},'Invalid '.$method.' factory fails closed.',LogicException::class);
        }
    }finally{
        foreach(new DirectoryIterator($directory) as $file)if(!$file->isDot()&&$file->isFile())unlink($file->getPathname());
        rmdir($directory);
    }
};