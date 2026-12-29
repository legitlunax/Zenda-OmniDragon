<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface;
use ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Contracts\StorageContainerInterface;
use ZendaMod\CommerceCore\Domain\Economy\TransactionCoordinator;
use ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Recipes\WorkshopService;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Migrations\Migrator;
use ZendaMod\CommerceCore\Persistence\RecipeRepository;

return static function(callable $check,callable $throws):void{
    // All game state, SQL, account ownership and currencies below are synthetic memory.
    // Transactions reject nesting and restore every mutable store on failure.
    $make=static function(array $reward,int $rate=10000):array{
        $db=new class implements SqlConnectionInterface{
            public bool $active=false;public bool $failQueue=false;public bool $locked=false;
            public string $binary;public array $recipes=[];public array $components=[];public array $transactions=[];public array $queue=[];public array $locks=[];public array $audits=[];
            public array $balances=['CREDITS'=>100,'REWARD'=>0];public array $definitions=['CREDITS'=>['active'=>true,'maximum'=>2000000000],'REWARD'=>['active'=>true,'maximum'=>2000000000]];
            public array $versions=[];private array $columns=[];private array $indexes=[];public int $serial=1000;private int $lockId=0;
            public function __construct(){
                $this->binary=str_repeat(chr(255),80);
                $types=['ZendaWeb_core_migrations'=>'version:varchar checksum:char','ZendaWeb_core_config'=>'config_key:varchar config_value:nvarchar','ZendaWeb_item_catalog_versions'=>'id:int is_active:bit',
                    'ZendaWeb_item_catalog'=>'id:int version_id:int width:tinyint height:tinyint item_group:tinyint item_index:smallint',
                    'ZendaWeb_item_locks'=>'id:bigint account_id:varchar source_type:varchar container_key:varchar slot_index:smallint item_serial:decimal item_binary:varbinary',
                    'ZendaWeb_currencies'=>'code:varchar','ZendaWeb_transactions'=>'id:bigint idempotency_key:varchar request_hash:char account_id:varchar status:varchar payload:nvarchar',
                    'ZendaWeb_delivery_queue'=>'id:bigint transaction_id:bigint delivery_key:varchar status:varchar item_binary:varbinary payload:nvarchar','ZendaWeb_recipes'=>'id:int code:varchar','ZendaWeb_recipe_components'=>'id:int recipe_id:int','ZendaWeb_audit_logs'=>'id:bigint actor_id:varchar'];
                foreach($types as $table=>$fields)foreach(explode(' ',$fields) as $field){[$name,$type]=explode(':',$field);$this->columns[]=['table_name'=>$table,'column_name'=>$name,'type_name'=>$type,'max_length'=>64,'precision'=>20,'scale'=>0];}
                $keys=['ZendaWeb_core_migrations'=>[['version']],'ZendaWeb_core_config'=>[['config_key']],'ZendaWeb_item_catalog_versions'=>[['id']],'ZendaWeb_item_catalog'=>[['id'],['version_id','item_group','item_index']],
                    'ZendaWeb_item_locks'=>[['id'],['account_id','source_type','container_key','slot_index'],['item_serial']],'ZendaWeb_currencies'=>[['code']],'ZendaWeb_transactions'=>[['id'],['idempotency_key']],
                    'ZendaWeb_delivery_queue'=>[['id'],['delivery_key']],'ZendaWeb_recipes'=>[['id'],['code']],'ZendaWeb_recipe_components'=>[['id']],'ZendaWeb_audit_logs'=>[['id']]];
                foreach($keys as $table=>$sets)foreach($sets as $id=>$fields)foreach($fields as $ordinal=>$name)$this->indexes[]=['table_name'=>$table,'index_id'=>$id+1,'column_name'=>$name,'key_ordinal'=>$ordinal+1,'is_disabled'=>0,'is_hypothetical'=>0,'has_filter'=>0];
            }
            public function driver():string{return 'synthetic';}
            public function inTransaction():bool{return $this->active;}
            public function fetchAll(string $sql,array $p=[]):array{
                if(strpos($sql,'SELECT version,checksum')===0)return $this->versions;
                if(strpos($sql,'FROM sys.tables')!==false)return strpos($sql,'sys.indexes')!==false?$this->indexes:$this->columns;
                if(strpos($sql,'[ZendaWeb_recipe_components]')!==false)return $this->components[$p['id']]??[];
                if(strpos($sql,'[ZendaWeb_recipes]')!==false)return array_values($this->recipes);
                if(strpos($sql,'[ZendaWeb_delivery_queue]')!==false){$rows=[];foreach($this->queue as $id=>$row)if($row['transaction_id']===$p['id']&&(!isset($p['account'])||$row['account_id']===$p['account'])){
                    if(strpos($sql,'SELECT id FROM')===0){if($row['status']==='PENDING')$rows[]=['id'=>$id];}else $rows[]=$row;
                }return $rows;}
                throw new RuntimeException('Unexpected synthetic fetchAll.');
            }
            public function fetchOne(string $sql,array $p=[]):?array{
                if(strpos($sql,'OBJECT_ID')!==false)return ['object_id'=>1];
                if(strpos($sql,'sp_getapplock')!==false)return ['lock_result'=>0];
                if(strpos($sql,'[ZendaWeb_recipes]')!==false)return $this->recipes[$p['id']]??null;
                if(strpos($sql,'[ZendaWeb_transactions]')!==false){
                    if(strpos($sql,'INSERT INTO')===0){$id=count($this->transactions)+1;$this->transactions[$id]=['id'=>$id,'account_id'=>$p['account'],'module'=>$p['module'],'request_hash'=>$p['hash'],'key'=>$p['key'],'status'=>'INITIATED','payload'=>$p['payload']];return ['id'=>$id];}
                    if(strpos($sql,'COUNT_BIG')!==false){$uses=0;foreach($this->transactions as $row)if($row['account_id']===$p['account']&&$row['module']===$p['module']&&in_array($row['status'],['DEBITED','COMPLETED'],true))++$uses;return ['account_uses'=>$uses,'character_uses'=>$uses];}
                    if(isset($p['key'])){foreach($this->transactions as $row)if($row['key']===$p['key'])return $row;return null;}
                    return $this->transactions[$p['id']]??null;
                }
                if(strpos($sql,'[ZendaWeb_item_locks]')!==false){
                    if(strpos($sql,'INSERT INTO')===0){$id=++$this->lockId;$this->locks[$id]=['id'=>$id,'account_id'=>$p['account'],'module'=>$p['module'],'source_type'=>$p['source'],'character_name'=>$p['character'],'vault_number'=>$p['number'],'slot_index'=>$p['slot'],'binary_hex'=>$p['binary']];return ['id'=>$id];}
                    $row=$this->locks[$p['id']]??null;return $row&&$row['account_id']===$p['account']&&$row['module']===$p['module']?$row:null;
                }
                if(strpos($sql,'[ZendaWeb_delivery_queue]')!==false){
                    if(strpos($sql,'SELECT TOP (1)')===0){foreach($this->queue as $row)if($row['account_id']===$p['account']&&$row['delivery_type']==='ITEM'&&$row['target_container']==='WAREHOUSE'&&in_array($row['status'],['PENDING','DEAD_LETTER'],true))return ['id'=>$row['id']];return null;}
                    if(strpos($sql,'COUNT_BIG')!==false){$remaining=0;foreach($this->queue as $row)if($row['transaction_id']===$p['transaction']&&$row['status']!=='DELIVERED')++$remaining;return ['remaining'=>$remaining];}
                    return $this->queue[$p['id']]??null;
                }
                throw new RuntimeException('Unexpected synthetic fetchOne.');
            }
            public function execute(string $sql,array $p=[]):int{
                if(strpos($sql,'[ZendaWeb_delivery_queue]')!==false){
                    if(strpos($sql,'INSERT INTO')===0){if($this->failQueue)throw new RuntimeException('Synthetic queue failure.');$id=count($this->queue)+1;$this->queue[$id]=['id'=>$id,'transaction_id'=>$p['transaction'],'account_id'=>$p['account'],'target_container'=>$p['target'],'target_character'=>$p['character'],'vault_number'=>$p['number'],'delivery_type'=>$p['type'],'currency_code'=>$p['code'],'amount'=>$p['amount'],'binary_hex'=>$p['binary'],'payload'=>$p['payload'],'status'=>'PENDING','attempts'=>0];return 1;}
                    $id=$p['id'];if(isset($p['attempts'])){$this->queue[$id]['attempts']=$p['attempts'];$this->queue[$id]['status']=$p['status'];}else $this->queue[$id]['status']='DELIVERED';return 1;
                }
                if(strpos($sql,'[ZendaWeb_transactions]')!==false){if(isset($p['payload']))$this->transactions[$p['id']]['payload']=$p['payload'];else $this->transactions[$p['id']]['status']=$p['status']??'COMPLETED';return 1;}
                if(strpos($sql,'[ZendaWeb_item_locks]')!==false){$found=isset($this->locks[$p['id']]);unset($this->locks[$p['id']]);return $found?1:0;}
                if(strpos($sql,'[ZendaWeb_audit_logs]')!==false){$this->audits[]=$p;return 1;}
                throw new RuntimeException('Unexpected synthetic execute.');
            }
            public function transaction(callable $op){
                if($this->active)throw new LogicException('Synthetic transactions cannot be nested.');
                $saved=[$this->binary,$this->balances,$this->transactions,$this->queue,$this->locks,$this->audits];$this->active=true;
                try{return $op($this);}catch(Throwable $error){[$this->binary,$this->balances,$this->transactions,$this->queue,$this->locks,$this->audits]=$saved;throw $error;}finally{$this->active=false;}
            }
        };
        foreach((new Migrator($db))->plan() as $migration)$db->versions[]=['version'=>$migration['version'],'checksum'=>$migration['checksum']];
        $codec=new Hex10ByteCodec();$base=['group'=>0,'index'=>0,'level'=>3,'durability'=>40,'serial'=>'77','skill'=>true,'luck'=>false,'excellent'=>2];$db->binary=substr_replace($db->binary,$codec->encode($base),0,10);
        $db->recipes[1]=['id'=>1,'code'=>'workshop_fixture','name'=>'Synthetic Workshop','base_success_rate'=>$rate,'max_success_rate'=>10000,'failure_behavior'=>'BURN','active_from'=>null,'active_until'=>null,'is_enabled'=>1,'restrictions'=>'{}'];
        $db->components[1]=[['role'=>'INGREDIENT','rules_json'=>json_encode(['id'=>'base','group'=>0,'index'=>0]),'weight'=>1],['role'=>'CURRENCY','rules_json'=>'{"code":"CREDITS","amount":10}','weight'=>1],['role'=>'REWARD','rules_json'=>json_encode($reward),'weight'=>1]];
        $adapter=new class($db) implements DatabaseAdapterInterface{
            private $db;public function __construct($db){$this->db=$db;}
            public function connection():SqlConnectionInterface{return $this->db;}
            public function profile():string{return 'kayito97k';}public function capabilities():array{return ['max_item_level'=>11,'max_item_index'=>31,'serial_bytes'=>4,'supported_options'=>['skill','luck','additional','excellent']];}
            public function mapping():array{return [];}public function diagnostics():array{return ['ok'=>true];}public function assertWritable():void{}
            public function accounts():AccountRepositoryInterface{return new class implements AccountRepositoryInterface{public function find(string $id,bool $lock=false):?array{return ['id'=>$id];}public function assertUsable(string $id,bool $lock=false):array{return ['id'=>$id];}};}
            public function characters():CharacterRepositoryInterface{return new class implements CharacterRepositoryInterface{public function find(string $account,string $character,bool $lock=false):?array{return $account==='CcOne'&&$character==='CcHero'?['name'=>$character,'account'=>$account,'class'=>0,'level'=>100,'blocked'=>0]:null;}public function listForAccount(string $account):array{return [['name'=>'CcHero','blocked'=>0],['name'=>'Banned','blocked'=>1]];}};}
            public function online():OnlineStatusVerifierInterface{return new class implements OnlineStatusVerifierInterface{public function isAccountOnline(string $account,bool $lock=false):bool{return false;}public function assertOffline(string $account,bool $lock=true):void{}};}
            public function currencies():CurrencyProviderInterface{return new class($this->db) implements CurrencyProviderInterface{
                private $db;public function __construct($db){$this->db=$db;}public function definitions():array{return $this->db->definitions;}
                public function balance(string $code,string $account,?string $character=null,bool $lock=false):int{return $this->db->balances[$code]??0;}
                public function adjust(string $code,string $account,int $amount,?string $character=null):int{if(!$this->db->active)throw new LogicException('Currency requires transaction.');$next=$this->db->balances[$code]+$amount;if($next<0||$next>$this->db->definitions[$code]['maximum'])throw new DomainException('Synthetic currency capacity.');return $this->db->balances[$code]=$next;}
            };}
            public function serials():ItemSerialProviderInterface{return new class($this->db) implements ItemSerialProviderInterface{private $db;public function __construct($db){$this->db=$db;}public function next():string{return (string)++$this->db->serial;}public function maxSerial():string{return '4294967295';}};}
            public function storage(string $kind):StorageContainerInterface{return new class($this->db) implements StorageContainerInterface{
                private $db;public function __construct($db){$this->db=$db;}public function kind():string{return 'warehouse';}public function layout():array{return ['width'=>4,'height'=>2,'offset'=>0,'item_bytes'=>10];}
                public function read(string $account,?string $character=null,int $number=0,bool $lock=false):array{return ['binary'=>$this->db->binary,'locked'=>$this->db->locked];}
                public function compareAndSwap(string $account,string $old,string $next,?string $character=null,int $number=0):void{if(!$this->db->active||$old!==$this->db->binary)throw new RuntimeException('Synthetic CAS conflict.');$this->db->binary=$next;}
            };}
        };
        $catalogRepository=new class{public array $missing=[];public array $definitions=[];public function active():?array{return ['id'=>1,'tag'=>'fixture'];}public function item(int $group,int $index):?array{if(isset($this->missing[$group.':'.$index]))return null;return array_replace(['group'=>$group,'index'=>$index,'name'=>'Synthetic Kris','width'=>1,'height'=>1,'max_level'=>11,'max_durability'=>255],$this->definitions[$group.':'.$index]??[]);}};
        $catalog=new ItemCatalogService($catalogRepository);$flags=['storage'=>true,'economy'=>true,'recipes'=>true,'market'=>false];$storage=new StorageService($adapter,$codec,$catalog,'dbo',true);$economy=new TransactionCoordinator($adapter,$codec,$catalog,'dbo',$flags);
        $workshop=new WorkshopService($adapter,$catalog,$storage,$economy,new RecipeRepository($db,'dbo',$adapter->capabilities()),'dbo',$flags,$codec);
        return [$db,$workshop,$storage,$economy,$codec,$catalogRepository];
    };

    [$db,$workshop,$storage,$economy,$codec]=$make(['currency'=>['code'=>'REWARD','amount'=>25]]);
    $throws(static function()use($storage){$storage->reserveInTransaction('CcOne','warehouse',0,'workshop');},'Scoped escrow requires an owning transaction.',LogicException::class);
    $throws(static function()use($economy){$economy->executeRecipeInTransaction('outside-tx','CcOne',1,[1],'workshop','CcHero');},'Scoped recipe requires an owning transaction.',LogicException::class);
    $check(count($workshop->recipes())===1&&count($workshop->warehouse('CcOne')['items'])===1,'Workshop reads recipes and warehouse with market disabled.');
    $check(array_column($workshop->characters('CcOne'),'name')===['CcHero'],'Workshop lists available owned characters.');
    $db->recipes[2]=array_replace($db->recipes[1],['id'=>2,'is_enabled'=>0]);$db->components[2]=$db->components[1];
    $db->recipes[3]=array_replace($db->recipes[1],['id'=>3,'active_from'=>'2099-01-01 00:00:00']);$db->components[3]=$db->components[1];
    $check(array_column($workshop->recipes(),'id')===[1],'Disabled and future recipes stay out of the player list.');
    $result=$workshop->execute('recycle-test-1','CcOne',1,[0],'CcHero');
    $check($result['status']==='DEBITED'&&$result['outcome']['success']===true,'Recycling freezes a successful pending outcome.');
    $check($db->locks===[]&&$codec->decode(substr($db->binary,0,10))===null&&$db->balances['CREDITS']===90,'Consumed items and debit commit together without orphan reservations.');
    $check(count($db->queue)===1&&$db->queue[1]['delivery_type']==='CURRENCY'&&$db->queue[1]['binary_hex']===null&&$db->queue[1]['amount']===25&&$db->queue[1]['target_character']==='CcHero','Recycling enqueues bounded currency for the selected owner.');
    $receipt=$workshop->results('CcOne',$result['id']);
    $check($receipt['items']===[]&&$receipt['currencies']===[['delivery_id'=>1,'status'=>'PENDING','code'=>'REWARD','amount'=>25]],'Recycling receipt reads the frozen currency result before delivery.');
    $check($workshop->execute('recycle-test-1','CcOne',1,[0],'CcHero')===$result&&$db->balances['CREDITS']===90,'Exact replay uses frozen outcome after selected slot is empty.');
    $throws(static function()use($workshop){$workshop->execute('recycle-test-1','CcOne',1,[1],'CcHero');},'Changed replay selection is rejected.',DomainException::class);
    $economy->deliver($result['id']);$economy->deliver($result['id']);
    $check($db->balances['REWARD']===25&&$db->transactions[1]['status']==='COMPLETED','Currency outbox delivery is applied exactly once.');
    $check($workshop->deliver('CcOne',$result['id'])['status']==='COMPLETED','Owned Workshop receipt safely retries completed delivery.');
    $check($workshop->results('CcOne',$result['id'])['currencies'][0]['status']==='DELIVERED','Frozen currency receipt retains its delivered output.');
    $throws(static function()use($workshop,$result){$workshop->deliver('Other',$result['id']);},'Workshop delivery refuses another account receipt.',DomainException::class);
    $throws(static function()use($workshop,$result){$workshop->results('Other',$result['id']);},'Workshop results refuse another account receipt.',DomainException::class);
    $savedPayload=$db->transactions[1]['payload'];$withoutMarker=json_decode($savedPayload,true);unset($withoutMarker['workshop_request']);$db->transactions[1]['payload']=json_encode($withoutMarker);
    $throws(static function()use($workshop,$result){$workshop->deliver('CcOne',$result['id']);},'Workshop delivery refuses a non-Workshop recipe ledger.',DomainException::class);$db->transactions[1]['payload']=$savedPayload;
    $check($workshop->execute('recycle-test-1','CcOne',1,[0],'CcHero')['status']==='COMPLETED','Replay reports completed delivery without a second roll.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['source'=>'base','set'=>['luck'=>true],'increment'=>['level'=>1]]);
    $result=$workshop->execute('upgrade-test-1','CcOne',1,[0],'CcHero',['base'=>0]);$output=$codec->decode(hex2bin($db->queue[1]['binary_hex']));
    $check($output['serial']!=='77'&&$output['serial']==='1001'&&$output['level']===4&&$output['luck']&&$output['skill']&&$output['excellent']===2,'Inherited upgrade preserves properties and allocates one fresh serial.');
    $receipt=$workshop->results('CcOne',$result['id']);$canonical=$output;unset($canonical['raw']);
    $check($receipt['items']===[['delivery_id'=>1,'status'=>'PENDING','item'=>$canonical,'kind'=>'reward','vault_number'=>0]],'Receipt exposes exact frozen upgraded stats and vault without raw bytes.');
    $check(json_decode($db->queue[1]['payload'],true)['target_slot']===0,'Queue freezes the Workshop warehouse anchor.');
    $throws(static function()use($workshop){$workshop->execute('upgrade-test-1','CcOne',1,[0],'CcHero');},'Bindings are part of durable replay identity.',DomainException::class);
    $economy->deliver($result['id']);$stored=$codec->decode(substr($db->binary,0,10));
    $check($stored['serial']===$output['serial']&&$stored['level']===4,'Retry delivery preserves the frozen generated serial and upgrade.');
    $db->binary=str_repeat(chr(255),80);
    $check($workshop->results('CcOne',$result['id'])['items'][0]===['delivery_id'=>1,'status'=>'DELIVERED','item'=>$canonical,'kind'=>'reward','vault_number'=>0],'Delivered result remains the original frozen item and vault after live warehouse contents change.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['source'=>'base','merge'=>['sources'=>['donor'],'same_item'=>true,'fields'=>['excellent'=>'or']]]);
    $db->components[1][]=['role'=>'INGREDIENT','rules_json'=>json_encode(['id'=>'donor','group'=>0,'index'=>0]),'weight'=>1];
    $main=['group'=>0,'index'=>0,'level'=>7,'durability'=>70,'serial'=>'88','skill'=>false,'luck'=>true,'excellent'=>4];$db->binary=substr_replace($db->binary,$codec->encode($main),10,10);
    $fusion=$workshop->execute('fusion-bind-test','CcOne',1,[1,0],'CcHero',['donor'=>0,'base'=>1]);$output=$codec->decode(hex2bin($db->queue[1]['binary_hex']));
    $check($output['level']===7&&$output['luck']&&!$output['skill']&&$output['excellent']===6,'Explicit source binding preserves chosen main item despite ascending reservation order.');
    $check($workshop->execute('fusion-bind-test','CcOne',1,[0,1],'CcHero',['base'=>1,'donor'=>0])===$fusion,'Slot and binding key order normalize to the same durable Workshop request.');
    $check($db->locks===[]&&$codec->decode(substr($db->binary,0,10))===null&&$codec->decode(substr($db->binary,10,10))===null,'Fusion consumes both bound items in one transaction.');

    [$db,$workshop,$storage,$economy,$codec,$catalog]=$make(['source'=>'base','set'=>['index'=>1]],0);$catalog->missing['0:1']=true;$before=$db->binary;
    $throws(static function()use($workshop){$workshop->execute('catalog-test-1','CcOne',1,[0],'CcHero');},'Transformed output must exist in the active catalog.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->locks===[]&&$db->transactions===[]&&$db->queue===[],'Impossible transformed catalog output rejects before a guaranteed failure can burn or debit.');

    [$db,$workshop]=$make(['currency'=>['code'=>'REWARD','amount'=>25]]);$before=$db->binary;$db->failQueue=true;
    $throws(static function()use($workshop){$workshop->execute('rollback-test-1','CcOne',1,[0],'CcHero');},'Outbox failure aborts Workshop execution.',RuntimeException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->locks===[]&&$db->transactions===[]&&$db->queue===[]&&$db->audits===[],'Outbox failure restores selected items, currencies, ledger and audit.');
    $db->failQueue=false;$workshop->execute('rollback-test-1','CcOne',1,[0],'CcHero');$check($db->balances['CREDITS']===90&&count($db->queue)===1,'Same request can safely retry after rollback.');

    [$db,$workshop]=$make(['currency'=>['code'=>'REWARD','amount'=>25]],0);$before=$db->binary;$db->definitions['REWARD']['active']=false;
    $throws(static function()use($workshop){$workshop->execute('inactive-test-1','CcOne',1,[0],'CcHero');},'Inactive reward currency is rejected before consumption.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->transactions===[],'Unavailable currency preserves selected items and costs.');
    $db->definitions['REWARD']['active']=true;$db->definitions['REWARD']['maximum']=40;
    $db->components[1][2]['rules_json']=json_encode(['currency'=>['code'=>'REWARD','amount'=>25],'quantity'=>2]);
    $throws(static function()use($workshop){$workshop->execute('capacity-test-1','CcOne',1,[0],'CcHero');},'Configured reward quantity must fit its currency maximum before a guaranteed failure.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->transactions===[],'Invalid aggregate currency reward never charges or burns ingredients.');
    $throws(static function()use($workshop){$workshop->execute('owner-test-1','CcOne',1,[0],'Other');},'Unowned Workshop character is rejected.',DomainException::class);
    $throws(static function()use($workshop){$workshop->execute('binding-test-1','CcOne',1,[0],'CcHero',['unknown'=>0]);},'Unknown ingredient binding is rejected.',DomainException::class);
    $throws(static function()use($workshop){$workshop->execute('binding-test-2','CcOne',1,[0],'CcHero',['base'=>1]);},'Binding must reference a selected anchor.',DomainException::class);
    $check($db->binary===$before&&$db->locks===[],'Invalid ownership and binding leave no reservations.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['item'=>['group'=>0,'index'=>1]],0);$db->recipes[1]['failure_behavior']='KEEP';
    $failed=$workshop->execute('failure-test-1','CcOne',1,[0],'CcHero');$returned=$codec->decode(hex2bin($db->queue[1]['binary_hex']));
    $check(!$failed['outcome']['success']&&$returned['serial']==='77'&&$returned['level']===3&&$db->serial===1000,'Failed KEEP recipe returns original item serial without a reward.');
    $economy->deliver($failed['id']);$check($codec->decode(substr($db->binary,0,10))['serial']==='77','Failed recipe return reaches its original warehouse.');
    $check($workshop->results('CcOne',$failed['id'])['items'][0]['kind']==='return'&&json_decode($db->queue[1]['payload'],true)['target_slot']===0,'Failure receipt identifies an unchanged return at the original warehouse anchor.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['item'=>['group'=>0,'index'=>1],'quantity'=>2],0);
    for($slot=1;$slot<8;$slot++)$db->binary=substr_replace($db->binary,$codec->encode(['group'=>0,'index'=>0,'serial'=>(string)(200+$slot)]),$slot*10,10);$before=$db->binary;
    $throws(static function()use($workshop){$workshop->execute('full-capacity-test','CcOne',1,[0],'CcHero');},'All possible outputs must fit before even a certain failure can roll.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->serial===1000&&$db->transactions===[]&&$db->locks===[]&&$db->queue===[],'Capacity rejection restores escrow and never allocates a serial or debits currency.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['source'=>'base','increment'=>['level'=>1]]);
    for($slot=1;$slot<8;$slot++)$db->binary=substr_replace($db->binary,$codec->encode(['group'=>0,'index'=>0,'serial'=>(string)(300+$slot)]),$slot*10,10);$untouched=substr($db->binary,10);
    $result=$workshop->execute('freed-slot-test','CcOne',1,[0],'CcHero',['base'=>0]);$workshop->deliver('CcOne',$result['id']);
    $check($codec->decode(substr($db->binary,0,10))['level']===4&&substr($db->binary,10)===$untouched,'A full warehouse can upgrade using the space released by its selected ingredient without overwrites.');

    [$db,$workshop,$storage,$economy,$codec,$catalog]=$make(['item'=>['group'=>0,'index'=>1]],0);$catalog->definitions['0:1']=['width'=>2,'height'=>2];
    foreach([1,3,5,7] as $slot)$db->binary=substr_replace($db->binary,$codec->encode(['group'=>0,'index'=>0,'serial'=>(string)(400+$slot)]),$slot*10,10);$before=$db->binary;
    $throws(static function()use($workshop){$workshop->execute('fragmented-test','CcOne',1,[0],'CcHero');},'Fragmented free cells cannot masquerade as enough space for a multi-cell result.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->queue===[],'Fragmentation rejection leaves all original warehouse items and balances intact.');

    foreach([0,10000] as $rate){
        [$db,$workshop,$storage,$economy,$codec,$catalog]=$make(['source'=>'base','set'=>['level'=>1]],$rate);$catalog->definitions['0:0']=['max_level'=>2];$db->recipes[1]['failure_behavior']='KEEP';$before=$db->binary;
        $throws(static function()use($workshop,$rate){$workshop->execute('invalid-return-'.$rate,'CcOne',1,[0],'CcHero');},'An impossible original KEEP return rejects before either certain success or failure.',DomainException::class);
        $check($db->binary===$before&&$db->balances['CREDITS']===100&&$db->serial===1000&&$db->transactions===[]&&$db->locks===[],'Catalog return bounds cannot create outcome-dependent rollback or a free retry.');
    }
    [$db,$workshop,$storage,$economy,$codec,$catalog]=$make(['currency'=>['code'=>'REWARD','amount'=>25]],0);$catalog->definitions['0:0']=['max_durability'=>20];$db->recipes[1]['failure_behavior']='KEEP';
    $result=$workshop->execute('native-durability-return','CcOne',1,[0],'CcHero');$workshop->deliver('CcOne',$result['id']);
    $check($codec->decode(substr($db->binary,0,10))['durability']===40,'Preflight keeps the existing native-durability exemption for original escrow returns.');

    [$db,$workshop,$storage,$economy,$codec,$catalog]=$make(['item'=>['group'=>0,'index'=>1]]);$catalog->definitions['0:1']=['width'=>2,'height'=>1];$db->recipes[1]['restrictions']='{"allow_extra_ingredients":true}';
    $extra=['group'=>0,'index'=>2,'serial'=>'88','level'=>5,'excellent'=>4];$db->binary=substr_replace($db->binary,$codec->encode($extra),10,10);
    $result=$workshop->execute('optional-space-test','CcOne',1,[0,1],'CcHero');
    $check(json_decode($db->queue[1]['payload'],true)['target_slot']===2&&json_decode($db->queue[2]['payload'],true)['target_slot']===1,'Success reserves unmatched optional returns at original anchors before placing reward rectangles.');
    $receipt=$workshop->results('CcOne',$result['id']);$check(array_column($receipt['items'],'kind')===['reward','return']&&$receipt['items'][1]['item']['serial']==='88','Successful receipt distinguishes a crafted reward from an unmatched optional return.');
    $workshop->deliver('CcOne',$result['id']);
    $check($codec->decode(substr($db->binary,10,10))['serial']==='88'&&$codec->decode(substr($db->binary,20,10))['index']===1,'Fixed-slot delivery preserves optional items and places a multi-cell reward without overlap.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['source'=>'base','increment'=>['level'=>1]]);$result=$workshop->execute('queued-space-test','CcOne',1,[0],'CcHero');$frozen=$db->queue[1]['binary_hex'];
    $newBase=['group'=>0,'index'=>0,'serial'=>'88'];$db->binary=substr_replace($db->binary,$codec->encode($newBase),10,10);$before=$db->binary;
    $throws(static function()use($workshop){$workshop->execute('queued-next-test','CcOne',1,[1],'CcHero');},'Another mix cannot overlap pending warehouse deliveries.',DomainException::class);
    $check($db->binary===$before&&$db->balances['CREDITS']===90&&count($db->transactions)===1&&$db->locks===[],'Pending-output rejection preserves new ingredients and the original committed receipt.');
    $check($workshop->execute('queued-space-test','CcOne',1,[0],'CcHero')===$result,'The original request can replay while its exact output space is pending.');
    $occupant=['group'=>0,'index'=>0,'serial'=>'99'];$db->binary=substr_replace($db->binary,$codec->encode($occupant),0,10);$blocked=$workshop->deliver('CcOne',$result['id']);
    $check($blocked['status']==='DEBITED'&&$db->queue[1]['status']==='PENDING'&&$db->queue[1]['binary_hex']===$frozen&&$codec->decode(substr($db->binary,0,10))['serial']==='99','A later occupant defers the frozen exact-slot output without overwrite, relocation or a new serial.');
    $check($workshop->results('CcOne',$result['id'])['items'][0]['item']['serial']==='1001','Pending receipt still displays its actual frozen output while warehouse space is blocked.');
    $db->binary=substr_replace($db->binary,str_repeat(chr(255),10),0,10);$workshop->deliver('CcOne',$result['id']);$workshop->deliver('CcOne',$result['id']);
    $check($codec->decode(substr($db->binary,0,10))['serial']==='1001'&&$codec->decode(substr($db->binary,10,10))['serial']==='88'&&$db->serial===1001,'Retry after space is freed delivers the same frozen serial exactly once and preserves unrelated items.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['source'=>'base']);$db->binary=substr_replace($db->binary,substr($db->binary,0,10),10,10);$before=$db->binary;
    $db->components[1][0]['rules_json']=json_encode(['id'=>'base','group'=>0,'index'=>0]);$db->components[1][]=['role'=>'INGREDIENT','rules_json'=>json_encode(['id'=>'donor','group'=>0,'index'=>0]),'weight'=>1];
    $throws(static function()use($workshop){$workshop->execute('duplicate-native-test','CcOne',1,[0,1],'CcHero');},'Duplicated native serials cannot enter one Workshop outcome.',DomainException::class);
    $check($db->binary===$before&&$db->locks===[]&&$db->transactions===[]&&$db->balances['CREDITS']===100,'Duplicate-serial rejection restores both source slots and all costs.');

    [$db,$workshop,$storage,$economy,$codec]=$make(['item'=>['group'=>0,'index'=>1]],0);$db->recipes[1]['failure_behavior']='KEEP';
    $db->locks[1]=['id'=>1,'account_id'=>'CcOne','module'=>'workshop','source_type'=>'INVENTORY','character_name'=>'CcHero','vault_number'=>0,'slot_index'=>12,'binary_hex'=>bin2hex(substr($db->binary,0,10))];
    $throws(static function()use($db,$economy){$db->transaction(static function()use($economy){return $economy->executeRecipeInTransaction('warehouse-only-test','CcOne',1,[1],'workshop','CcHero');});},'Workshop refuses escrow from character inventory.',DomainException::class);
    $check($db->transactions===[]&&$db->balances['CREDITS']===100&&isset($db->locks[1]),'Warehouse-only enforcement does not consume a foreign-container reservation.');
    $db->locks[1]['module']='legacy_fixture';$legacy=$economy->executeRecipe('legacy-inventory-test','CcOne',1,[1],'legacy_fixture','CcHero');
    $check($legacy['status']==='DEBITED'&&$db->queue[1]['target_container']==='INVENTORY'&&$db->queue[1]['target_character']==='CcHero'&&!isset(json_decode($db->queue[1]['payload'],true)['target_slot']),'Generic recipe inventory-return behavior remains available outside the Workshop.');
};
