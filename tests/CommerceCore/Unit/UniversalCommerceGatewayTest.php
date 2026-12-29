<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\MssqlGateway;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

return static function(callable $check,callable $throws):void {
    $site=['SQL_DB_NAME'=>'SyntheticGame','SQL_DB_2_NAME'=>'SyntheticAccounts','SQL_USE_2_DB'=>true];
    $commerce=Presets::defaults('muemu');
    $commerce['mappings']['account']['table']='SiteAccounts';
    $commerce['mappings']['account']['key']='LoginName';
    $commerce['mappings']['status']['table']='SessionState';
    $commerce['mappings']['status']['key']='LoginName';
    $commerce['mappings']['character']['table']='Heroes';
    $commerce['mappings']['character']['owner']='OwnerLogin';
    $commerce['mappings']['warehouse']['table']='Vaults';
    $commerce['currencies']=['ZEN'=>['label'=>'Zen','database'=>'game','schema'=>'dbo','table'=>'Heroes','key'=>'Name','column'=>'Money','owner'=>'character','maximum'=>2000000000,'active'=>true]];
    $bindings=[
        'account'=>['_TBL_MI_','Me_MuOnline',['key'=>'_CLMN_USERNM_','blocked'=>'_CLMN_BLOCCODE_','personal_id'=>'_CLMN_SNONUMBER_']],
        'status'=>['_TBL_MS_','Me_MuOnline',['key'=>'_CLMN_MS_MEMBID_','online'=>'_CLMN_CONNSTAT_']],
        'character'=>['_TBL_CHR_','MuOnline',['key'=>'_CLMN_CHR_NAME_','owner'=>'_CLMN_CHR_ACCID_','class'=>'_CLMN_CHR_CLASS_','level'=>'_CLMN_CHR_LVL_','binary'=>'_CLMN_CHR_INV_','money'=>'_CLMN_CHR_ZEN_']],
    ];
    $contract=['version'=>1,'target'=>AutoDraftRuntime::target($site),'mappings'=>[],'catalog'=>[],
        'adapter'=>['name'=>'Synthetic universal','commerce_family'=>'unconfigured','capabilities'=>[]],
        'content'=>[],'capabilities'=>[],'limits'=>['character_slots'=>5],'gens_rank_mode'=>'ordinal'];
    foreach($bindings as $entity=>[$table,$connection,$fields]) {
        $contract['mappings'][$table]=$commerce['mappings'][$entity]['table'];
        $columns=[];
        foreach($fields as $field=>$key) { $contract['mappings'][$key]=$commerce['mappings'][$entity][$field]; $columns[$key]=['label'=>$field]; }
        if($entity==='account')foreach(['_CLMN_PASSWD_'=>'PasswordHash','_CLMN_MEMBID_'=>'AccountNumber'] as $key=>$column){$contract['mappings'][$key]=$column;$columns[$key]=['label'=>$column];}
        $contract['catalog'][$table]=['label'=>$entity,'connection'=>$connection,'table'=>['key'=>$table],'columns'=>$columns];
    }
    $contract['commerce']=$commerce;
    $contract['commerce']['currencies']['ZEN']['credit_config']='legacy-cannot-change-owner';
    $mapped=CommerceGatewayFactory::fromContract($contract,$site);
    $seed=$commerce;$seed['mappings']['character']['owner']='ObsoleteOwner';
    $seed['enabled']=true;$seed['format_verified']=true;$seed['format_evidence']='old proof';$seed['allow_unreviewed_serial_allocator']=true;
    $candidate=\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($contract,$seed,$site);
    $check($candidate['mappings']['character']['owner']==='OwnerLogin','Candidate uses draft identifiers instead of stale migration mappings');
    $check(!$candidate['format_verified'] && !$candidate['allow_unreviewed_serial_allocator'] && $candidate['format_evidence']==='','Candidate never imports approval authority');
    $check($candidate['enabled']===true,'Candidate keeps the owner business switch, so activating it does not close the commerce');
    $check(!array_filter($candidate['subsystems']),'Candidate disables every subsystem');
    $storageContract=$contract;
    $storageContract['mappings']['_TBL_WH_']='ReviewedVaults';
    $storageContract['mappings']['_CLMN_WH_ACCOUNT_ID_']='VaultOwner';
    $storageContract['mappings']['_CLMN_WH_ITEMS_']='VaultBlob';
    $storageContract['catalog']['_TBL_WH_']=['label'=>'Vault','connection'=>'Me_MuOnline','table'=>['key'=>'_TBL_WH_'],'columns'=>['_CLMN_WH_ACCOUNT_ID_'=>['label'=>'Owner'],'_CLMN_WH_ITEMS_'=>['label'=>'Items']]];
    $storageContract['storage']=['version'=>1,'containers'=>['warehouse'=>['table'=>'_TBL_WH_','account_id'=>'_CLMN_WH_ACCOUNT_ID_','items'=>'_CLMN_WH_ITEMS_']]];
    $storageCandidate=\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($storageContract,$seed,$site);
    $check($storageCandidate['mappings']['warehouse']['table']==='ReviewedVaults' && $storageCandidate['mappings']['warehouse']['database']==='account','Candidate translates named storage table and logical connection');
    $check($storageCandidate['mappings']['warehouse']['key']==='VaultOwner' && $storageCandidate['mappings']['warehouse']['binary']==='VaultBlob','Candidate translates storage roles without inventing item geometry');
    $badSeed=$seed;unset($badSeed['serial']);
    $throws(static function()use($contract,$badSeed,$site):void{\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($contract,$badSeed,$site);},'Candidate cannot synthesize missing serial evidence',DomainException::class);
    $check($mapped['game_database']==='SyntheticGame' && $mapped['account_database']==='SyntheticAccounts','SDK resolves logical databases from site configuration, not Commerce defaults');
    $check($mapped['mappings']['character']['owner']==='OwnerLogin','SDK preserves renamed owner mappings');
    $check(!isset($mapped['currencies']['ZEN']['credit_config']),'Legacy credit lookup cannot override SDK currency identity');
    $db=new class implements SqlConnectionInterface {
        public array $queries=[]; public bool $active=false; public int $transactions=0;
        public function driver():string{return 'pdo_sqlsrv';}
        public function inTransaction():bool{return $this->active;}
        public function fetchAll(string $sql,array $params=[]):array{
            $this->queries[]=[$sql,$params];
            if(strpos($sql,'[SiteAccounts]')!==false)return [['account'=>'Tester','blocked'=>0,'personal_id'=>'1234567']];
            if(strpos($sql,'[Heroes]')!==false)return [['name'=>'Hero','account'=>'Tester','blocked'=>0]];
            if(strpos($sql,'[SessionState]')!==false)return [['online'=>0,'disconnected_seconds'=>100]];
            return [];
        }
        public function fetchOne(string $sql,array $params=[]):?array{return ['transaction_count'=>$this->active?1:0,'transaction_state'=>1];}
        public function execute(string $sql,array $params=[]):int{throw new LogicException('No writes expected in this fixture.');}
        public function transaction(callable $operation){if($this->active)throw new LogicException('Nested transaction.');++$this->transactions;$this->active=true;try{return $operation($this);}finally{$this->active=false;}}
    };
    $gateway=CommerceGatewayFactory::create($db,$mapped);
    $check($gateway instanceof MssqlGateway && $gateway->connection()===$db,'Universal SDK gateway uses the exact injected owning session');
    $check($gateway->accounts()->find('Tester')['account']==='Tester','SDK account repository executes the mapped account read');
    $check($gateway->characters()->find('Tester','Hero')['name']==='Hero','SDK character repository executes the mapped owned read');
    $check(strpos($db->queries[0][0],'[SyntheticAccounts].[dbo].[SiteAccounts]')!==false,'Account SQL is qualified on the SDK account database');
    $check(strpos($db->queries[1][0],'[SyntheticGame].[dbo].[Heroes]')!==false && $db->queries[1][1]===['Tester','Hero'],'Character SQL uses the mapped owner and bound identities');
    $throws(static function()use($gateway):void{$gateway->online()->assertOffline('Tester');},'Offline mutation authorization requires the owning transaction',LogicException::class);
    $db->transaction(static function()use($gateway):void{$gateway->online()->assertOffline('Tester');});
    $check($db->transactions===1 && !$db->active,'SDK offline checks participate in one caller-owned transaction');
    $directoryCheck=dirname(__DIR__,3).'/includes/commerce-core';
    foreach (glob($directoryCheck.'/Adapters/Mssql*.php') ?: [] as $path) $check(strpos((string)file_get_contents($path),'class_alias(')!==false,'Commerce has no duplicate MSSQL repository implementation: '.basename($path));
    foreach(['MssqlAccountRepository','MssqlCharacterRepository','MssqlStorageContainer','MssqlCurrencyProvider','MssqlOnlineStatusVerifier','PdoMssqlConnection','NativeSqlsrvConnection'] as $class) {
        $reflection=new ReflectionClass('ZendaMod\\CommerceCore\\Adapters\\'.$class);
        $check(strpos(str_replace('\\','/',$reflection->getFileName()),'/backend/src/Database/Universal/Commerce/')!==false,'Legacy name resolves to SDK-owned implementation: '.$class);
    }
    $metadata=['MuOnline'=>[],'Me_MuOnline'=>[]];
    foreach($mapped['mappings'] as $entity=>$map) {
        if($entity==='ext_warehouse' && !$map['enabled'])continue;
        $logical=$map['database']==='account'?'Me_MuOnline':'MuOnline';
        foreach(['key','owner','class','level','reset','grand_reset','binary','money','blocked','personal_id','online','disconnected_at','password'] as $field) if(isset($map[$field])) $metadata[$logical][]=['table_name'=>$map['table'],'column_name'=>$map[$field],'data_type'=>$field==='binary'?'varbinary':'varchar','max_length'=>$field==='binary'?$map['slots']*$mapped['item_bytes']:50];
    }
    $fetch=static function(string $connection)use(&$metadata):array{return $metadata[$connection];};
    $check(CommerceGatewayFactory::inspect($contract,$site,$fetch)['ok'],'SDK checks the staged commerce tables and exact storage dimensions');
    $metadata['MuOnline']=array_values(array_filter($metadata['MuOnline'],static function(array $row):bool{return $row['table_name']!=='Vaults';}));
    $check(!CommerceGatewayFactory::inspect($contract,$site,$fetch)['ok'],'Missing vault table blocks the draft check');
    $bad=$contract;unset($bad['commerce']['mappings']['account']['key']);
    $throws(static function()use($bad,$site):void{CommerceGatewayFactory::fromContract($bad,$site);},'Missing explicit SQL fields never inherit profile defaults',DomainException::class);
    $bad=$contract;$bad['commerce']['currencies']='invalid';
    $throws(static function()use($bad,$site):void{CommerceGatewayFactory::fromContract($bad,$site);},'Malformed commerce collections are rejected before iteration',DomainException::class);
    $bad=$contract;$bad['commerce']['mappings']['character']['owner']='WrongOwner';
    $throws(static function()use($bad,$site):void{CommerceGatewayFactory::fromContract($bad,$site);},'Conflicting commerce owner cannot override universal mappings',DomainException::class);
    $bad=$contract;$bad['commerce']['mappings']['account']['database']='game';
    $throws(static function()use($bad,$site):void{CommerceGatewayFactory::fromContract($bad,$site);},'Conflicting account database is refused',DomainException::class);
    $other=$site;$other['SQL_DB_NAME']='WrongTarget';
    $throws(static function()use($contract,$other):void{CommerceGatewayFactory::fromContract($contract,$other);},'SDK rejects contracts from another database target',DomainException::class);
    $directory=sys_get_temp_dir().'/universal-commerce-sdk-'.bin2hex(random_bytes(8));mkdir($directory,0700);
    try {
        $repo=new Repository($directory);$site['game_autodraft']['draft']=$contract;$repo->save('webengine',$site);$runtime=new AutoDraftRuntime($repo);
        $revision=$runtime->revision();$staged=CommerceGatewayFactory::stageLegacy($repo,$commerce,$revision);
        $check(!$runtime->enabled() && !$staged['commerce']['enabled'],'Import stages an inactive contract without enabling commerce');
        $throws(static function()use($repo,$commerce,$revision):void{CommerceGatewayFactory::stageLegacy($repo,$commerce,$revision);},'Commerce import rejects stale revisions',DomainException::class);
        $active=$repo->json('webengine');$active['game_autodraft']['active']=$contract;$repo->save('webengine',$active);
        $legacy=$commerce;$legacy['mappings']['character']['owner']='InjectedOwner';$legacy['codec']='kayito97k-10';$legacy['currencies']=[];$legacy['enabled']=true;
        $resolved=CommerceGatewayFactory::settings($repo,$legacy);
        $check($resolved['mappings']['character']['owner']==='OwnerLogin' && $resolved['codec']==='muemu-16' && isset($resolved['currencies']['ZEN']),'Active universal contract exclusively owns mappings, codec and currency storage');
        // The draft owns the enable switch, so the legacy toggle can neither
        // open nor close a commerce the owner turned on.
        $enabledContract=$contract;$enabledContract['commerce']['enabled']=true;
        $active=$repo->json('webengine');$active['game_autodraft']['active']=$enabledContract;$repo->save('webengine',$active);
        $resolved=CommerceGatewayFactory::settings($repo,$legacy);
        $check($resolved['enabled']===true,'Commerce keeps the enable switch the activated draft carries');
        $legacy['enabled']=false;
        $resolved=CommerceGatewayFactory::settings($repo,$legacy);
        $check($resolved['enabled']===true,'A legacy toggle nobody can reach cannot close the commerce the owner enabled');
        $differentFormat=\ZendaMod\CommerceCore\Config\Settings::defaults();
        $repo->save('commerce-core',$differentFormat);
        $core=new \ZendaMod\CommerceCore\Bootstrap($repo,static function()use($db):SqlConnectionInterface{return $db;},dirname(__DIR__,3));
        $check($core->codec()->byteSize()===16,'Commerce codec uses the universal format rather than a conflicting module setting');
        $active['game_autodraft']['active']=$contract;unset($active['game_autodraft']['active']['commerce']);$repo->save('webengine',$active);
        $throws(static function()use($repo,$legacy):void{CommerceGatewayFactory::settings($repo,$legacy);},'Active autodraft with no commerce contract fails closed, without legacy fallback',DomainException::class);
        $setup = new \WebEngine\Backend\Database\Universal\Commerce\CommerceSetup($repo);
        $sdk = new \WebEngine\Backend\Omniversal\ServerModes(null, null, $setup);
        $snapshot = $sdk->commerceSetup();
        $check($snapshot['active']==='missing' && $snapshot['draft']==='configured', 'SDK reports active and staged commerce independently without constructing the blocked adapter');
        $check(!$snapshot['database_checked'] && !$snapshot['write_ready'], 'Configuration readiness never invents database or write approval');
        $before = $repo->json('webengine');
        $bad = $commerce; unset($bad['mappings']['account']['key']);
        $throws(static function()use($sdk,$bad,$snapshot):void{$sdk->stageCommerce($bad,$snapshot['revision']);}, 'Reviewed staging rejects incomplete mappings without filling defaults', DomainException::class);
        $check($repo->json('webengine')===$before, 'Incomplete staging leaves all configuration unchanged');
        $bad = $commerce; $bad['mappings']['character']['owner']='WrongOwner';
        $throws(static function()use($sdk,$bad,$snapshot):void{$sdk->stageCommerce($bad,$snapshot['revision']);}, 'Reviewed staging rejects conflicting owner mappings', DomainException::class);
        $check($repo->json('webengine')===$before, 'Conflicting staging leaves all configuration unchanged');
        $commerce['enabled']=true;
        $commerce['currencies']['ZEN']['label']='Reviewed Zen';
        $reviewed = $sdk->stageCommerce($commerce, $snapshot['revision']);
        $check(!$reviewed['commerce']['enabled'], 'Reviewed staging always disables the staged business mutation switch');
        $check($repo->json('webengine')['game_autodraft']['active']===$before['game_autodraft']['active'], 'Reviewed staging never changes the active contract');
        $throws(static function()use($sdk,$commerce,$snapshot):void{$sdk->stageCommerce($commerce,$snapshot['revision']);}, 'Reviewed staging rejects a stale revision', DomainException::class);
        $throws(static function()use($repo,$legacy):void{CommerceGatewayFactory::settings($repo,$legacy);}, 'Successful staging does not unlock runtime commerce before explicit activation', DomainException::class);
        $stored = $repo->json('webengine'); unset($stored['game_autodraft']['draft']); $repo->save('webengine',$stored);
        $snapshot=$sdk->commerceSetup();
        $check($snapshot['draft']==='absent','SDK reports a missing draft explicitly');
        $queriesBefore=count($db->queries);
        $inspectionSdk=new \WebEngine\Backend\Omniversal\ServerModes(null,null,new \WebEngine\Backend\Database\Universal\Commerce\CommerceSetup($repo,static function()use($db){return $db;}));
        foreach (['prepareCommerce','diagnoseCommerce','setupCommerce','prepareSerialContract'] as $operation) {
            $throws(static function()use($inspectionSdk,$operation,$snapshot):void{$inspectionSdk->$operation($snapshot['revision']);},'SDK '.$operation.' requires a complete draft before opening SQL',DomainException::class);
        }
        $check(count($db->queries)===$queriesBefore,'Missing draft operations never open SQL');
        $throws(static function()use($sdk,$commerce,$snapshot):void{$sdk->stageCommerce($commerce,$snapshot['revision']);}, 'Reviewed staging requires an existing universal draft', DomainException::class);
        $stored['game_autodraft']['draft']=$contract;$repo->save('webengine',$stored);
        $serialDb=new class implements SqlConnectionInterface {
            public string $definition='CREATE PROCEDURE dbo.WZ_GetItemSerial AS SELECT 7 AS ItemSerial';
            public int $reads=0;
            public function driver():string{return 'pdo_sqlsrv';}
            public function fetchAll(string $sql,array $params=[]):array{++$this->reads;return [];}
            public function fetchOne(string $sql,array $params=[]):?array{++$this->reads;return ['module_definition'=>$this->definition];}
            public function execute(string $sql,array $params=[]):int{throw new RuntimeException('Setup must not execute SQL writes.');}
            public function transaction(callable $operation){throw new RuntimeException('Setup must not begin business transactions.');}
            public function inTransaction():bool{return false;}
        };
        $inspectionSdk=new \WebEngine\Backend\Omniversal\ServerModes(null,null,new \WebEngine\Backend\Database\Universal\Commerce\CommerceSetup($repo,static function()use($serialDb){return $serialDb;}));
        $revision=(new AutoDraftRuntime($repo))->revision();$before=$repo->json('webengine');
        $serial=$inspectionSdk->prepareSerialContract($revision);
        $check(!$serial['approved'] && !$serial['serial_review']['ok'] && !$serial['saved'],'One-click serial preparation never approves an unknown fingerprint');
        $check($serial['serial_review']['definition_hash']===hash('sha256',$serialDb->definition),'Serial review identifies exact procedure text');
        $check($repo->json('webengine')===$before,'Serial contract preparation leaves active and draft unchanged');
        $report=$inspectionSdk->setupCommerce($revision);
        $check(!$report['complete'] && !$report['saved'] && $repo->json('webengine')===$before,'One-click setup refuses missing schema without persisting a candidate');
        $trusted=[hash('sha256',$serialDb->definition)=>['profile'=>$commerce['profile'],'bits'=>$commerce['serial']['bits'],'result_column'=>$commerce['serial']['column']]];
        $trustedSdk=new \WebEngine\Backend\Omniversal\ServerModes(null,null,new \WebEngine\Backend\Database\Universal\Commerce\CommerceSetup($repo,static function()use($serialDb){return $serialDb;},$trusted));
        $check($trustedSdk->prepareSerialContract($revision)['serial_review']['ok'],'SDK recognizes an existing exact reviewed serial contract without writing the registry');
        $serialDb->definition.=' changed';
        $check(!$trustedSdk->prepareSerialContract($revision)['serial_review']['ok'],'Changed procedure text immediately invalidates a trusted fingerprint');
        $reads=$serialDb->reads;
        $throws(static function()use($trustedSdk):void{$trustedSdk->prepareSerialContract(str_repeat('0',64));},'Stale serial inspection rejected before SQL',DomainException::class);
        $check($reads===$serialDb->reads,'Stale request never resolves the serial reader');
        $successful=$contract;
        $successful['commerce']['format_verified']=true;
        $successful['commerce']['format_evidence']='Synthetic reviewed 16-byte format fixture, not a production approval.';
        $successful['commerce']['subsystems']=['storage'=>true,'economy'=>true,'recipes'=>true];
        $stored['game_autodraft']['draft']=$successful;$repo->save('webengine',$stored);
        $settings=CommerceGatewayFactory::fromContract($successful,$repo->legacy());
        $catalogDb=new class($settings) implements SqlConnectionInterface {
            private array $settings;
            private array $columns=['account'=>[],'game'=>[]];
            private array $indexes=['account'=>[],'game'=>[]];
            public function __construct(array $settings){
                $this->settings=$settings;
                foreach($settings['mappings'] as $kind=>$map){
                    if($kind==='ext_warehouse' && empty($map['enabled']))continue;
                    foreach($map as $key=>$name){
                        if(in_array($key,['database','schema','table','slots','width','height','offset','enabled','normal_slots'],true)||$name===null)continue;
                        $type=in_array($key,['key','owner','personal_id'],true)?'varchar':($key==='binary'?'varbinary':($key==='disconnected_at'?'datetime':'int'));
                        $this->columns[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$name,'data_type'=>$type,'max_length'=>$key==='binary'?$map['slots']*$settings['item_bytes']:13,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                    }
                    $this->indexes[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$map['key'],'index_id'=>1,'key_ordinal'=>1];
                }
            }
            public function driver():string{return 'pdo_sqlsrv';}
            public function inTransaction():bool{return false;}
            public function execute(string $sql,array $params=[]):int{throw new RuntimeException('No DDL or gameplay writes allowed');}
            public function transaction(callable $operation){throw new RuntimeException('No SQL transaction expected');}
            public function fetchOne(string $sql,array $params=[]):?array{
                if(strpos($sql,'SERVERPROPERTY')!==false)return ['engine_edition'=>3,'database_name'=>$this->settings['game_database']];
                return null;
            }
            public function fetchAll(string $sql,array $params=[]):array{
                $logical=strpos($sql,'['.$this->settings['account_database'].'].sys.')!==false?'account':'game';
                if(strpos($sql,'procedure_name')!==false)return [];
                return strpos($sql,'key_ordinal')!==false?$this->indexes[$logical]:$this->columns[$logical];
            }
        };
        $successSdk=new \WebEngine\Backend\Omniversal\ServerModes(null,null,new \WebEngine\Backend\Database\Universal\Commerce\CommerceSetup($repo,static function()use($catalogDb){return $catalogDb;}));
        $revision=(new AutoDraftRuntime($repo))->revision();$activeBefore=$repo->json('webengine')['game_autodraft']['active'];
        $result=$successSdk->setupCommerce($revision);
        $check($result['complete'] && $result['saved'],'One-click SDK setup stages a verified schema candidate');
        $check(!$result['contract']['commerce']['enabled'] && !array_filter($result['contract']['commerce']['subsystems']),'Successful SDK setup stages disabled business and subsystem switches');
        $check($repo->json('webengine')['game_autodraft']['active']===$activeBefore,'Successful SDK setup cannot replace active authority');
        $check(!$result['validation']['serial']['contract_verified'],'Successful base setup does not invent missing serial contract approval');
        $revision=(new AutoDraftRuntime($repo))->revision();$before=$repo->json('webengine');
        $prepared=$successSdk->prepareCommerce($revision);
        $check(isset($prepared['validation']['compatible']) && !$prepared['saved'] && !$prepared['approved'],'SDK prepares a checked unsaved candidate without automatic approval');
        $check(!$prepared['commerce']['format_verified'] && !array_filter($prepared['commerce']['subsystems']),'Preparation clears format proof even when schema has passed setup');
        $check($repo->json('webengine')===$before,'Candidate preparation preserves both active and staged contracts byte for byte');
        $check($prepared['commerce']['serial']===$before['game_autodraft']['draft']['commerce']['serial'],'Preparation does not replace the explicit allocator contract');
        $stored=$before;unset($stored['game_autodraft']['draft']['commerce']);$repo->save('webengine',$stored);
        $repo->save('commerce-core',$before['game_autodraft']['draft']['commerce']);
        $revision=(new AutoDraftRuntime($repo))->revision();
        $prepared=$successSdk->prepareCommerce($revision);
        $check(!$prepared['saved'] && !isset($repo->json('webengine')['game_autodraft']['draft']['commerce']),'Missing draft commerce can use explicit file settings without silently staging');
        $repo->save('commerce-core',[]);
        // A missing seed is not a refusal and it is not an invention: the
        // deployment itself is the source, and the platform's own detection
        // proposes the contract for review. It stays unsaved and unapproved.
        $prepared=$successSdk->prepareCommerce($revision);
        $check(!$prepared['saved'] && !$prepared['approved'],'A missing seed proposes an unsaved, unapproved candidate');
        $check(($prepared['source']??'')==='the deployment detection','A missing seed detects the deployment instead of inventing profile settings');
        $check(!$prepared['commerce']['format_verified'],'The detected candidate claims no item format proof');
        $check($repo->json('webengine')===$stored,'The detected candidate preserves active and staged configuration');
        $throws(static function()use($successSdk):void{$successSdk->prepareCommerce(str_repeat('0',64));},'Stale preparation refuses before connection resolution',DomainException::class);
        $workspace=new \ZendaMod\CommerceCore\Admin\Workspace(new stdClass());
        $throws(static function()use($workspace):void{$workspace->approveSerialContract('owner','');},'Retired legacy serial approval cannot rewrite registry',DomainException::class);
        $throws(static function()use($workspace):void{$workspace->installSerialProcedure('owner','');},'Retired legacy installer cannot execute DDL',DomainException::class);
    } finally { foreach(glob($directory.'/*') ?: [] as $file)if(is_file($file))unlink($file);rmdir($directory); }
};