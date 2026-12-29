<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\{AdapterFactory,MappingValidator,NativeSqlsrvConnection,ParameterBindings,PdoMssqlConnection,Presets};
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;

return static function(callable $check,callable $throws):void {
    // An in-memory SQL contract double. No installed bootstrap, connection, file or HTTP.
    $make=static function(array $settings):SqlConnectionInterface {
        return new class($settings) implements SqlConnectionInterface {
            public array $settings;
            public array $columns=[];
            public array $indexes=[];
            public array $procedures=[];
            public array $queries=[];
            public bool $active=false;
            public bool $metadataFailure=false;
            public bool $casFailure=false;
            public bool $currencyFailure=false;
            public bool $blocked=false;
            public bool $ambiguous=false;
            public bool $missing=false;
            public bool $missingStat=false;
            public bool $duplicateStat=false;
            public bool $vaultLocked=false;
            public bool $activity=false;
            public bool $stateValid=true;
            public int $lockResult=0;
            public ?array $serialRows=null;
            public $online=0;
            public $grace=120;
            public $serial='4294967295';
            public string $moduleDefinition='CREATE PROCEDURE [synthetic].[WZ_GetItemSerial] AS SELECT NEXT VALUE FOR [synthetic].[SerialSequence] AS ItemSerial;';
            public int $balance=100;
            public string $binary;
            public string $transport='pdo_sqlsrv';
            public int $engine=3;
            public function __construct(array $settings){
                $this->settings=MappingValidator::validate($settings);$this->binary=str_repeat("\xFF",120*$this->settings['item_bytes']);
                foreach($this->settings['mappings'] as $kind=>$map){
                    if($kind==='ext_warehouse'&&empty($map['enabled']))continue;
                    foreach($map as $key=>$name){
                if(in_array($key,['database','schema','table','slots','width','height','offset','enabled','normal_slots'],true)||$name===null)continue;
                        $type=in_array($key,['key','owner','personal_id'],true)?'varchar':($key==='binary'?'varbinary':($key==='disconnected_at'?'datetime':'int'));
                        $this->columns[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$name,'data_type'=>$type,'max_length'=>$key==='binary'?$map['slots']*$this->settings['item_bytes']:($key==='personal_id'?13:10),'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                    }
                    $keys=[$map['key']];if($kind==='ext_warehouse')$keys[]=$map['number'];
                    foreach($keys as $ordinal=>$name)$this->indexes[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$name,'index_id'=>1,'key_ordinal'=>$ordinal+1];
                }
                foreach($this->settings['currencies'] as $map){
                    foreach(['key'=>'varchar','column'=>'int'] as $key=>$type)$this->columns[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$map[$key],'data_type'=>$type,'max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                    $this->indexes[$map['database']][]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$map['key'],'index_id'=>1,'key_ordinal'=>1];
                }
                foreach(['serial'=>'game','disconnect_procedure'=>'account'] as $key=>$logical)$this->procedures[$logical][]=['schema_name'=>$this->settings[$key]['schema'],'procedure_name'=>$this->settings[$key]['procedure']];
            }
            public function driver():string{return $this->transport;}
            public function inTransaction():bool{return $this->active;}
            public function transaction(callable $operation){
                if($this->active)throw new LogicException('nested');$old=[$this->binary,$this->balance];$this->active=true;
                try{return $operation($this);}catch(Throwable $error){[$this->binary,$this->balance]=$old;throw $error;}finally{$this->active=false;}
            }
            public function execute(string $sql,array $params=[]):int{$this->queries[]=[$sql,$params];return 1;}
            public function fetchOne(string $sql,array $params=[]):?array{$rows=$this->fetchAll($sql,$params);if(count($rows)>1)throw new RuntimeException('ambiguous');return $rows[0]??null;}
            public function fetchAll(string $sql,array $params=[]):array{
                $this->queries[]=[$sql,$params];
                if(strpos($sql,'SERVERPROPERTY')!==false)return [['engine_edition'=>$this->engine,'database_name'=>$this->settings['game_database']]];
                if(strpos($sql,'module_definition')!==false)return empty($this->procedures['game'])?[]:[['module_definition'=>$this->moduleDefinition]];
                if(strpos($sql,'.sys.')!==false){
                    if($this->metadataFailure)throw new RuntimeException('private driver text');
                    $logical=strpos($sql,'['.$this->settings['account_database'].'].sys.')!==false?'account':'game';
                    if(strpos($sql,'procedure_name')!==false)return $this->procedures[$logical]??[];
                    if(strpos($sql,'key_ordinal')!==false)return $this->indexes[$logical]??[];
                    return $this->columns[$logical]??[];
                }
                if(strpos($sql,'@@TRANCOUNT')!==false)return [['transaction_count'=>$this->active?1:0,'transaction_state'=>$this->stateValid?1:-1]];
                if(strpos($sql,'sp_getapplock')!==false)return [['lock_result'=>$this->lockResult]];
                if(strpos($sql,'EXEC ')===0)return $this->serialRows??[[$this->settings['serial']['column']=>$this->serial]];
                if(strpos($sql,'AS account')!==false){$rows=$this->missing?[]:[['account'=>'Tester','blocked'=>$this->blocked?1:0,'personal_id'=>'1234567890123']];if($this->ambiguous)$rows[]=$rows[0];return $rows;}
                if(strpos($sql,'AS online')!==false){
                    if($this->missing||$this->missingStat)return [];
                    $rows=[['online'=>$this->online,'disconnected_seconds'=>$this->grace]];
                    if($this->duplicateStat)$rows[]=['online'=>1,'disconnected_seconds'=>0];
                    return $rows;
                }
                if(strpos($sql,' AS active')!==false)return $this->activity?[['active'=>'Hero']]:[];
                if(strpos($sql,'AS [name]')!==false)return $params[0]==='Tester'?[['name'=>'Hero','account'=>'Tester','blocked'=>0,'class'=>0,'level'=>400,'reset'=>0,'grand_reset'=>0]]:[];
                if(strpos($sql,'@changed TABLE (changed')!==false){
                    if($this->casFailure)return [['changed'=>0]];
                    $this->binary=hex2bin($params[0]);return [['changed'=>1]];
                }
                if(strpos($sql,'AS binary_hex')!==false)return [['binary_hex'=>bin2hex($this->binary),'binary_length'=>strlen($this->binary),'money'=>100,'vault_password'=>$this->vaultLocked?123:0,'character_blocked'=>0]];
                if(strpos($sql,'@changed TABLE (balance')!==false){if($this->currencyFailure)return [];$this->balance+=$params[0];return [['balance'=>$this->balance]];}
                if(strpos($sql,'AS balance')!==false)return [['balance'=>$this->balance]];
                throw new RuntimeException('Unexpected synthetic SQL.');
            }
        };
    };
    $settings=Presets::defaults('kayito97k');$settings['game_database']='SyntheticGame';$settings['account_database']='SyntheticAccount';$settings['enabled']=true;$settings['format_verified']=true;
    $settings['currencies']=['CREDITS'=>['table'=>'Wallet','key'=>'AccountID','column'=>'Balance','active'=>true]];
    $db=$make($settings);$trustedSerialContracts=[hash('sha256',$db->moduleDefinition)=>['profile'=>'kayito97k','bits'=>32,'result_column'=>'ItemSerial']];
    $adapter=AdapterFactory::create($db,$settings,$trustedSerialContracts);
    $check($adapter->diagnostics()['ok'],'verified native schema passes fresh diagnostics');
    $check($adapter->connection()===$db,'adapter retains the exact owning connection');
    $check($adapter->capabilities()['max_item_level']===11&&$adapter->capabilities()['max_item_index']===31,'classic capabilities use +11 and 32 identifiers');
    $check($adapter->capabilities()['serial_bytes']===4,'classic serial width is four bytes');
    $check($adapter->capabilities()['serial_generation']===true&&$adapter->diagnostics()['serial']['ok'],'trusted exact native allocator contract enables generation');
    $stock=AdapterFactory::create($db,$settings);
    $check($stock->diagnostics()['ok']&&!$stock->diagnostics()['serial']['ok'],'allocator verification does not lock existing storage or currency');
    $check($stock->capabilities()['serial_generation']===false,'default registry advertises allocation unavailable');
    $unsafeSettings=$settings;$unsafeSettings['allow_unreviewed_serial_allocator']=true;
    $unsafeAdapter=AdapterFactory::create($db,$unsafeSettings);
    $check($unsafeAdapter->capabilities()['serial_generation']&&!$unsafeAdapter->diagnostics()['serial']['ok'],'Capability permits unsafe allocation while contract remains unverified');
    $db->transaction(static function()use($unsafeAdapter,$check){$check($unsafeAdapter->serials()->next()==='4294967295','Override reaches existing allocator flow with valid response');});
    $throws(static function()use($unsafeAdapter){$unsafeAdapter->serials()->next();},'Unsafe override still requires owning transaction');
    foreach(['0','-1','4294967296','bad',null] as $invalidSerial){
        $db->serial=$invalidSerial;
        $throws(static function()use($db,$unsafeAdapter){$db->transaction(static function()use($unsafeAdapter){$unsafeAdapter->serials()->next();});},'Override does not bypass serial response validation');
    }
    $db->serial='4294967295';$db->lockResult=-1;
    $throws(static function()use($db,$unsafeAdapter){$db->transaction(static function()use($unsafeAdapter){$unsafeAdapter->serials()->next();});},'Override retains application lock failure');$db->lockResult=0;
    foreach([[],[['ItemSerial'=>'1'],['ItemSerial'=>'2']]] as $rows){
        $db->serialRows=$rows;
        $throws(static function()use($db,$unsafeAdapter){$db->transaction(static function()use($unsafeAdapter){$unsafeAdapter->serials()->next();});},'Override rejects absent or multiple serial result rows');
    }
    $db->serialRows=null;
    $db->stateValid=false;
    $throws(static function()use($db,$unsafeAdapter){$db->transaction(static function()use($unsafeAdapter){$unsafeAdapter->serials()->next();});},'Override still validates transaction state');$db->stateValid=true;
    $invalidOverride=$unsafeSettings;$invalidOverride['allow_unreviewed_serial_allocator']='1';
    $throws(static function()use($db,$invalidOverride){AdapterFactory::create($db,$invalidOverride);},'Adapter rejects unnormalized override flags');
    $disabled=$unsafeSettings;$disabled['enabled']=false;$disabledAdapter=AdapterFactory::create($db,$disabled);
    $throws(static function()use($db,$disabledAdapter){$db->transaction(static function()use($disabledAdapter){$disabledAdapter->serials()->next();});},'Override cannot enable disabled core');
    $unverified=$unsafeSettings;$unverified['format_verified']=false;$unverifiedAdapter=AdapterFactory::create($db,$unverified);
    $throws(static function()use($db,$unverifiedAdapter){$db->transaction(static function()use($unverifiedAdapter){$unverifiedAdapter->serials()->next();});},'Override cannot bypass format verification');
    $throws(static function()use($db,$stock){$db->transaction(static function()use($stock){$stock->serials()->next();});},'stock unreviewed allocator cannot generate new serials');
    $body=$db->moduleDefinition;$db->moduleDefinition.=' -- drift';
    $check(!$adapter->diagnostics()['serial']['ok'],'allocator body drift invalidates the trusted contract');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->serials()->next();});},'allocator drift blocks generation despite format verification');$db->moduleDefinition=$body;
    $posted=$settings;$posted['trusted_serial_contracts']=$trustedSerialContracts;$postedAdapter=AdapterFactory::create($db,$posted);
    $check(!$postedAdapter->capabilities()['serial_generation'],'posted settings cannot authorize allocator contracts');
    foreach([['profile'=>'muemu','bits'=>32,'result_column'=>'ItemSerial'],['profile'=>'kayito97k','bits'=>64,'result_column'=>'ItemSerial'],['profile'=>'kayito97k','bits'=>32,'result_column'=>'OtherColumn']] as $wrong){
        $wrongAdapter=AdapterFactory::create($db,$settings,[hash('sha256',$body)=>$wrong]);$check(!$wrongAdapter->diagnostics()['serial']['ok'],'allocator contract must match profile serial width and result column');
    }
    $check($adapter->storage('inventory')->layout()===['item_bytes'=>10,'slots'=>76,'width'=>8,'height'=>8,'offset'=>12],'native inventory dimensions');
    $check($adapter->storage('warehouse')->layout()['slots']===120,'native warehouse dimensions');
    $throws(static function()use($adapter){$adapter->storage('bad');},'unknown containers rejected');
    $throws(static function()use($adapter){$adapter->storage('ext_warehouse');},'extended warehouses require explicit activation');
    $throws(static function()use($adapter){$adapter->accounts()->find('x;DROP');},'account identifiers are validated as data');
    $check($adapter->accounts()->find('Tester')['personal_id_valid'],'personal identifier validated without exposing it');
    $check(!array_key_exists('personal_id',$adapter->accounts()->find('Tester')),'personal identifier never leaves repository');
    $db->blocked=true;$throws(static function()use($adapter){$adapter->accounts()->assertUsable('Tester');},'blocked accounts rejected');$db->blocked=false;
    $db->ambiguous=true;$throws(static function()use($adapter){$adapter->accounts()->find('Tester');},'ambiguous account rejected');$db->ambiguous=false;
    $db->missing=true;$check($adapter->accounts()->find('Tester')===null,'missing account returns null');$db->missing=false;
    $check($adapter->characters()->find('Tester','Hero')['account']==='Tester','character projection includes owner');
    $check($adapter->characters()->find('Other','Hero')===null,'character query includes account ownership');
    $throws(static function()use($adapter){$adapter->characters()->find('Tester','Hero',true);},'character row locks require transaction');
    $check($adapter->online()->isAccountOnline('Tester')===false,'confirmed offline account past grace accepted');
    $db->duplicateStat=true;
    $check($adapter->online()->isAccountOnline('Tester'),'An offline first row cannot hide an online duplicate status identity');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->online()->assertOffline('Tester');});},'Ambiguous status records block transactional offline authorization',DomainException::class);
    $db->duplicateStat=false;
    foreach([1,'1',null,'bad'] as $status){$db->online=$status;$check($adapter->online()->isAccountOnline('Tester'),'unknown or online states fail closed');}$db->online=0;
    foreach([0,59,-1,'bad'] as $seconds){$db->grace=$seconds;$check($adapter->online()->isAccountOnline('Tester'),'future or recent disconnect fails closed');}$db->grace=120;
    $db->grace=null;
    $check($adapter->online()->isAccountOnline('Tester'),'a null disconnect timestamp does not prove an offline account');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->online()->assertOffline('Tester');});},'A null disconnect timestamp blocks transactional offline authorization',DomainException::class);
    $db->grace=120;
    $db->missingStat=true;
    $check($adapter->online()->isAccountOnline('Tester'),'a missing connection record does not prove an offline account');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->online()->assertOffline('Tester');});},'A missing connection record blocks transactional offline authorization',DomainException::class);
    $db->missingStat=false;
    // A deployment whose game server never publishes a disconnect timestamp can
    // remove the wait with a zero grace period. The record still has to state an
    // explicit offline state, and its identity still has to be unambiguous.
    $noGraceSettings=array_replace($settings,['disconnect_grace_seconds'=>0]);
    $noGraceDb=$make($noGraceSettings);
    $noGraceAdapter=AdapterFactory::create($noGraceDb,$noGraceSettings,$trustedSerialContracts);
    $noGraceDb->grace=null;
    $check($noGraceAdapter->online()->isAccountOnline('Tester')===false,'without a grace period an explicit offline record authorizes the account');
    $noGraceDb->online=1;
    $check($noGraceAdapter->online()->isAccountOnline('Tester'),'without a grace period a connected record still blocks the account');
    $noGraceDb->online=0;$noGraceDb->missingStat=true;
    $check($noGraceAdapter->online()->isAccountOnline('Tester'),'without a grace period a missing record still blocks the account');
    $throws(static function()use($adapter){$adapter->online()->assertOffline('Tester');},'offline row locking requires transaction');
    $db->transaction(static function()use($adapter,$check){$adapter->online()->assertOffline('Tester');$check(true,'offline validation holds owning row locks');});
    $check(strpos(implode("\n",array_column($db->queries,0)),'[SyntheticAccount].[dbo].[MEMB_STAT]')!==false,'split account database uses same session qualified table');

    $base=$adapter->storage('warehouse')->read('Tester')['binary'];$replacement=substr_replace($base,str_repeat("\x01",10),0,10);
    $throws(static function()use($adapter,$base,$replacement){$adapter->storage('warehouse')->compareAndSwap('Tester',$base,$replacement);},'CAS requires caller transaction');
    $db->transaction(static function()use($adapter,$base,$replacement,$check){$adapter->storage('warehouse')->compareAndSwap('Tester',$base,$replacement);$check($adapter->storage('warehouse')->read('Tester')['binary']===$replacement,'CAS persisted exact raw binary');});
    $throws(static function()use($db,$adapter,$base,$replacement){$db->transaction(static function()use($adapter,$base,$replacement){$adapter->storage('warehouse')->compareAndSwap('Tester',$base,$replacement);});},'stale storage snapshot rejected');
    $db->casFailure=true;$throws(static function()use($db,$adapter,$replacement,$base){$db->transaction(static function()use($adapter,$replacement,$base){$adapter->storage('warehouse')->compareAndSwap('Tester',$replacement,$base);});},'zero-row CAS rejected');$db->casFailure=false;
    $check($db->binary===$replacement,'failed CAS retained original storage');
    $db->vaultLocked=true;$throws(static function()use($db,$adapter,$replacement,$base){$db->transaction(static function()use($adapter,$replacement,$base){$adapter->storage('warehouse')->compareAndSwap('Tester',$replacement,$base);});},'native vault password blocks storage mutation');$db->vaultLocked=false;
    $short=$db->binary;$db->binary='short';$throws(static function()use($adapter){$adapter->storage('warehouse')->read('Tester');},'truncated native blob rejected');$db->binary=$short;
    $throws(static function()use($adapter){$adapter->storage('warehouse')->read('Tester','Hero');},'warehouse identity excludes character');
    $throws(static function()use($adapter){$adapter->storage('warehouse')->read('Tester',null,2);},'primary vault rejects alternate number');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->storage('warehouse')->compareAndSwap('Tester','short','short');});},'CAS rejects both short blobs before SQL');
    $check($adapter->currencies()->balance('CREDITS','Tester')===100,'currency balance resolves account');
    $db->transaction(static function()use($adapter,$check){$check($adapter->currencies()->adjust('CREDITS','Tester',-60)===40,'conditional debit result');});
    $db->transaction(static function()use($adapter,$check){$check($adapter->currencies()->adjust('CREDITS','Tester',10)===50,'conditional bounded credit result');});
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',-51);});},'insufficient funds fail closed');
    $db->balance=2000000000;$throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',1);});},'Zen safety ceiling prevents overflow');$db->balance=50;
    $db->currencyFailure=true;$throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',-1);});},'lost conditional currency update rejected');$db->currencyFailure=false;
    $throws(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',1);},'currency writes require transaction');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',0);});},'zero currency mutation rejected');
    $throws(static function()use($adapter){$adapter->currencies()->balance('UNKNOWN','Tester');},'unknown currency rejected');
    $sql=implode("\n",array_column($db->queries,0));$check(strpos($sql,'OUTPUT INSERTED.[Balance] INTO @changed')!==false,'currency OUTPUT is compatible with enabled triggers');
    $check(strpos($sql,'AND [Balance]>=? AND [Balance]<=?')!==false,'debit and credit conditions remain in atomic UPDATE');
    $db->transaction(static function()use($adapter,$check){$check($adapter->serials()->next()==='4294967295','32-bit native serial kept exact');});
    foreach(['0','4294967296','1.2',1.2,null,'-1'] as $serial){$db->serial=$serial;$throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->serials()->next();});},'invalid native serial rejected');}$db->serial='1';
    $check(strpos(implode("\n",array_column($db->queries,0)),"@LockOwner='Transaction'")!==false,'serial allocation uses transaction-owned applock');
    $db->stateValid=false;$throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->serials()->next();});},'doomed transaction blocks serial operation');$db->stateValid=true;

    $db->metadataFailure=true;$check(!$adapter->diagnostics()['ok'],'metadata failures are read only');$db->metadataFailure=false;
    $original=$db->columns['game'];$fingerprint=$adapter->diagnostics()['fingerprint'];
    foreach($db->columns['game'] as &$column)if($column['column_name']==='Items')$column['max_length']=1920;unset($column);
    // Declared varbinary capacity is not a row's item format. Wider vendor DDL
    // remains compatible only while every stored blob matches the verified layout.
    $check($adapter->diagnostics()['ok'],'larger declared capacity accommodates the verified layout');
    $check($adapter->diagnostics()['fingerprint']!==$fingerprint,'capacity drift changes the diagnostic fingerprint');
    $check($adapter->storage('warehouse')->layout()['item_bytes']===10&&$adapter->storage('warehouse')->layout()['slots']===120,'larger capacity never changes the verified codec or slot count');
    $savedBinary=$db->binary;
    foreach([1190,1210,1920] as $length){
        $db->binary=str_repeat("\xFF",$length);
        $throws(static function()use($adapter){$adapter->storage('warehouse')->read('Tester');},'stored length '.$length.' cannot replace the verified 1200-byte layout');
        $throws(static function()use($db,$adapter,$savedBinary){$db->transaction(static function()use($adapter,$savedBinary){$adapter->storage('warehouse')->compareAndSwap('Tester',$savedBinary,$savedBinary);});},'CAS rejects row length drift before updating storage');
        $check(strlen($db->binary)===$length,'rejected CAS preserves the mismatched native blob');
    }
    $db->binary=$savedBinary;
    foreach($db->columns['game'] as &$column)if($column['column_name']==='Items')$column['max_length']=1190;unset($column);
    $check(!$adapter->diagnostics()['ok'],'insufficient binary capacity invalidates previous verification');
    $throws(static function()use($db,$adapter){$db->transaction(static function()use($adapter){$adapter->currencies()->adjust('CREDITS','Tester',1);});},'fresh diagnostics gate every mutation after schema drift');$db->columns['game']=$original;
    $indexes=$db->indexes['game'];$db->indexes['game']=[];$check(!$adapter->diagnostics()['ok'],'missing unique native keys disable writes');$db->indexes['game']=$indexes;
    $procedures=$db->procedures['game'];$db->procedures['game']=[];$check($adapter->diagnostics()['ok']&&!$adapter->diagnostics()['serial']['ok'],'missing serial procedure locks allocation independently of existing storage');$db->procedures['game']=$procedures;
    $db->engine=1;$check(!$adapter->diagnostics()['ok'],'non-MSSQL server rejected');$db->engine=3;
    $disabled=$settings;$disabled['enabled']=false;$disabledAdapter=AdapterFactory::create($make($disabled),$disabled);$throws(static function()use($disabledAdapter){$disabledAdapter->assertWritable();},'disabled core never authorizes writes');
    $unverified=$settings;$unverified['format_verified']=false;$check(!AdapterFactory::create($make($unverified),$unverified)->diagnostics()['ok'],'unverified format remains read only');
    foreach(['muemu','mudevs','spkmobile','custom'] as $profile){$preset=Presets::defaults($profile);$mapped=MappingValidator::validate($preset);$check($mapped['profile']===$profile,'every emulator preset validates');if($profile!=='muemu')$check(!$mapped['capabilities']['write_supported'],'unverified extended format has no writer');}
    $throws(static function(){MappingValidator::validate(['profile'=>'mysql']);},'unknown emulator rejected');
    $injected=$settings;$injected['mappings']['warehouse']['table']='warehouse;DROP';$throws(static function()use($injected){MappingValidator::validate($injected);},'schema identifier injection rejected');
    $bad=$settings;$bad['currencies']['CREDITS']['maximum']=2000000001;$throws(static function()use($bad){MappingValidator::validate($bad);},'currency ceiling cannot exceed 2 billion');
    $db->transport='sqlite';$throws(static function()use($db,$settings){AdapterFactory::create($db,$settings);},'non-MSSQL connection port rejected');$db->transport='pdo_sqlsrv';
    $throws(static function(){new PdoMssqlConnection(new PDO('sqlite::memory:'));},'PDO transport rejects SQLite');

    [$boundSql,$boundValues]=ParameterBindings::normalize("SELECT :key, ':hidden', [odd:column], \"quoted:column\", :key -- :comment\n/* :ignored /* :nested */ */ WHERE [x]=:second",['key'=>'safe','second'=>2]);
    $check($boundValues===['safe','safe',2],'repeated named placeholders create repeated native bindings');
    $check(substr_count($boundSql,'?')===3&&strpos($boundSql,"':hidden'")!==false&&strpos($boundSql,'[odd:column]')!==false,'quoted identifiers literals and nested comments remain untouched');
    $check(ParameterBindings::normalize('SELECT :value',[':value'=>null])===['SELECT ?',[null]],'leading-colon named key and null binding accepted');
    $check(ParameterBindings::normalize('SELECT ?,?',[true,3])===['SELECT ?,?',[true,3]],'positional binding types preserved');
    $check(ParameterBindings::normalize("SELECT 'it''s :literal', [a]]:b], '???'",[])===["SELECT 'it''s :literal', [a]]:b], '???'",[]],'escaped quoted tokens do not become bindings');
    foreach([
        ['SELECT :missing',[]],['SELECT ?',[]],['SELECT :a',['a'=>1,'extra'=>2]],['SELECT ?', [1,2]],
        ['SELECT :a,?', ['a'=>1]],['SELECT :a',[1]],['SELECT ?', ['a'=>1]],['SELECT :a',['a'=>1,':a'=>2]],
        ['SELECT ?',[2=>1]],["SELECT 'unterminated",[]],['SELECT /* unclosed',[]],['SELECT :a',['a'=>new stdClass()]],
    ] as $case)$throws(static function()use($case){ParameterBindings::normalize($case[0],$case[1]);},'invalid missing extra or mixed bindings rejected');

    // Exercise native driver prepare/binding, rowset draining, rollback and nesting without SQL.
    $native=(object)['active'=>false,'prepared'=>0,'freed'=>0,'rowsRead'=>0,'rolledBack'=>0,'queries'=>[]];
    $operations=[
        'prepare'=>static function($connection,$sql,$params)use($native){$native->prepared++;$native->queries[]=$sql;return (object)['sql'=>$sql,'params'=>$params,'read'=>false];},
        'execute'=>static function($statement){return true;},
        'fields'=>static function($statement){return strpos($statement->sql,'SELECT')===0?1:0;},
        'fetch'=>static function($statement,$kind)use($native){if($statement->read)return null;$statement->read=true;$native->rowsRead++;if(strpos($statement->sql,'@@TRANCOUNT')!==false)return ['transaction_count'=>$native->active?1:0,'transaction_state'=>1];return ['value'=>$statement->params[0]??1];},
        'next'=>static function($statement){return null;},'affected'=>static function($statement){return 1;},
        'free'=>static function($statement)use($native){$native->freed++;return true;},
        'begin'=>static function($connection)use($native){$native->active=true;return true;},
        'commit'=>static function($connection)use($native){$native->active=false;return true;},
        'rollback'=>static function($connection)use($native){$native->active=false;$native->rolledBack++;return true;},
    ];
    $transport=new NativeSqlsrvConnection(new stdClass(),$operations);
    $check($transport->fetchOne('SELECT ?', ['bound'])['value']==='bound','native sqlsrv transport uses bound values');
    $check($transport->fetchOne('SELECT :name', ['name'=>'named'])['value']==='named','native sqlsrv named placeholders normalized to native positional bindings');
    $check($transport->transaction(static function($session){return $session->fetchOne('SELECT ?', ['transaction'])['value'];})==='transaction','native owning transaction commits result');
    $check((bool)array_filter($native->queries,static function(string $sql):bool{return strpos($sql,'SET QUOTED_IDENTIFIER ON')!==false&&strpos($sql,'SET NUMERIC_ROUNDABORT OFF')!==false;}),'Native commerce writes restore the required SQL session options before beginning a transaction');
    $throws(static function()use($transport){$transport->transaction(static function(){throw new DomainException('synthetic');});},'native transaction rolls back thrown operation');
    $check($native->rolledBack===1&&!$transport->inTransaction(),'native rollback clears ownership');
    $throws(static function()use($transport){$transport->transaction(static function()use($transport){$transport->transaction(static function(){});});},'native nested transaction rejected');
    $check($native->prepared===$native->freed,'native statements are freed on all paths');
    $badOperations=$operations;$badOperations['execute']=static function(){throw new RuntimeException('password=private');};
    $failed=new NativeSqlsrvConnection(new stdClass(),$badOperations);
    try{$failed->fetchAll('SELECT ?', ['private']);$check(false,'native errors must throw');}catch(Throwable $error){$check(strpos($error->getMessage(),'private')===false,'native transport redacts driver messages');}

    // PDO doubles cover the installed ODBC path without acquiring any real connection.
    $pdo=new class extends PDO {
        public string $transport='odbc';public bool $active=false;public bool $allowNative=true;public bool $nativeSet=false;public bool $lateError=false;public bool $failProbe=false;
        public int $prepared=0;public int $closed=0;public int $rollbackCount=0;public array $lastBindings=[];public array $queries=[];
        public bool $failStatement=false;
        public function __construct(){}
        public function getAttribute($attribute):string{return $this->transport;}
        public function setAttribute($attribute,$value):bool{$this->nativeSet=$attribute===PDO::ATTR_EMULATE_PREPARES&&$value===false;return $this->allowNative;}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool{$this->active=true;return true;}
        public function commit():bool{$this->active=false;return true;}
        public function rollBack():bool{$this->active=false;$this->rollbackCount++;return true;}
        public function prepare($sql,$options=[]):PDOStatement{
            $this->prepared++;
            $this->queries[]=$sql;
            return new class($this,$sql) extends PDOStatement {
                private $owner;private string $sql;private int $set=0;private array $bindings=[];
                public function __construct($owner,string $sql){$this->owner=$owner;$this->sql=$sql;}
                public function bindValue($parameter,$value,$type=PDO::PARAM_STR):bool{$this->bindings[$parameter]=[$value,$type];$this->owner->lastBindings=$this->bindings;return true;}
                public function execute($params=null):bool{
                    if($this->owner->failStatement){$error=new PDOException('private SQL password and payload');$error->errorInfo=['22001',2628,'private driver details'];throw $error;}
                    if($this->owner->failProbe&&strpos($this->sql,'SELECT TOP 1 schema_id')===0)throw new RuntimeException('Synthetic private ODBC initialization failure');return true;
                }
                public function errorInfo():array{return $this->owner->lateError?['42000',547,'private constraint SQL']:['00000',null,null];}
                public function columnCount():int{return strpos($this->sql,'SELECT')===0?1:0;}
                public function fetchAll($how=PDO::FETCH_ASSOC,$className=null,$ctorArgs=null,...$args):array{if(strpos($this->sql,'@@TRANCOUNT')!==false)return [['transaction_count'=>$this->owner->active?1:0,'transaction_state'=>1]];return [['value'=>$this->bindings[1][0]??1]];}
                public function nextRowset():bool{if($this->set++===0&&strpos($this->sql,'BATCH')!==false)return true;return false;}
                public function errorCode():string{return $this->owner->lateError?'42000':'00000';}
                public function rowCount():int{return 1;}
                public function closeCursor():bool{$this->owner->closed++;return true;}
            };
        }
    };
    $pdoTransport=new PdoMssqlConnection($pdo);
    $check($pdoTransport->driver()==='pdo_odbc'&&!$pdo->nativeSet,'ODBC preserves native SQLPrepare without unsupported global attribute');
    $check($pdoTransport->fetchOne('SELECT :named',['named'=>'bound'])['value']==='bound','PDO named binding normalized');
    $pdoTransport->fetchOne('SELECT :number',[ 'number'=>7]);
    $check($pdo->lastBindings[1]===[7,PDO::PARAM_INT],'PDO integers use typed binding');
    $check($pdoTransport->transaction(static function($session){return $session->fetchOne('SELECT :x',['x'=>'committed'])['value'];})==='committed','PDO owning transaction returns committed result');
    $check((bool)array_filter($pdo->queries,static function(string $sql):bool{return strpos($sql,'SET QUOTED_IDENTIFIER ON')!==false&&strpos($sql,'SET NUMERIC_ROUNDABORT OFF')!==false;}),'PDO commerce writes restore the required SQL session options before beginning a transaction');
    $throws(static function()use($pdoTransport){$pdoTransport->transaction(static function(){throw new DomainException('synthetic');});},'PDO operation failure rolls back');
    $check($pdo->rollbackCount===1&&!$pdoTransport->inTransaction(),'PDO failure clears transaction ownership');
    $pdo->failProbe=true;$callbackRan=false;
    try{$pdoTransport->transaction(static function()use(&$callbackRan):void{$callbackRan=true;});$check(false,'ODBC initialization must fail');}
    catch(Throwable $error){$check(strpos($error->getMessage(),'private')===false,'ODBC initialization error does not expose transport text');}
    $check(!$callbackRan&&$pdo->rollbackCount===2&&!$pdoTransport->inTransaction(),'ODBC first-statement failure rolls back without running the save callback or retaining its transaction');
    $pdo->failProbe=false;
    $check($pdoTransport->transaction(static function(){return 'retry';})==='retry','A retry can open a clean PDO transaction after ODBC initialization failure');
    $pdo->lateError=true;$throws(static function()use($pdoTransport){$pdoTransport->execute('BATCH DDL');},'PDO execute checks late batch errors');$pdo->lateError=false;
    $check($pdo->prepared===$pdo->closed,'PDO statements close on success and failures');
    $pdo->failStatement=true;
    try{$pdoTransport->execute('INSERT synthetic VALUES (:value)',['value'=>'private binding']);$check(false,'Statement must fail');}
    catch(\ZendaMod\CommerceCore\Persistence\DatabaseOperationException $error){
        $check($error->diagnostic()===' SQLSTATE 22001. Database code 2628.','Only SQLSTATE and native number survive transport failures');
        $check(strpos($error->getMessage(),'private')===false&&$error->getPrevious()===null,'Transport does not retain SQL, credentials, bindings or the raw exception');
        $check(strpos($error->guidance(),'truncated')!==false,'Truncation provides actionable schema guidance');
    }
    $pdo->failStatement=false;$pdo->lateError=true;
    try{$pdoTransport->fetchAll('SELECT BATCH');$check(false,'Late read must fail');}
    catch(\ZendaMod\CommerceCore\Persistence\DatabaseOperationException $error){$check($error->diagnostic()===' SQLSTATE 42000. Database code 547.','Late rowset failures preserve safe diagnostics');}
    $pdo->lateError=false;
    $check($pdo->prepared===$pdo->closed,'Failed statements still close their cursors');
    $pdo->transport='sqlsrv';$sqlsrv=new PdoMssqlConnection($pdo);$check($pdo->nativeSet&&$sqlsrv->driver()==='pdo_sqlsrv','SQLSRV explicitly disables emulated prepares');
    $pdo->transport='dblib';$pdo->allowNative=false;$throws(static function()use($pdo){new PdoMssqlConnection($pdo);},'DBLIB cannot silently fall back to emulated prepares');
};
