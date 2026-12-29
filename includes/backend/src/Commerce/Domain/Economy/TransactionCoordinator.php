<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Economy;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Commerce\Domain\Recipes\RecipeEngineService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CoreSchema;
use WebEngine\Backend\Commerce\Recipes\RecipeRepository;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/** Ledger + transactional outbox. Durable debit commits with frozen delivery, never alone. */
final class TransactionCoordinator
{
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    private StorageService $storage;
    private string $schema;
    private array $flags;
    private \WebEngine\Backend\Database\Universal\Commerce\Persistence\EconomyRepository $persistence;
    public function __construct(DatabaseAdapterInterface $adapter,ItemCodecInterface $codec,ItemCatalogService $catalog,string $schema='dbo',array $subsystems=[])
    {
        Sql::identifier($schema);$this->adapter=$adapter;$this->codec=$codec;$this->catalog=$catalog;$this->schema=$schema;$this->flags=$subsystems;
        $this->persistence=new \WebEngine\Backend\Database\Universal\Commerce\Persistence\EconomyRepository($adapter->connection(),$schema);
        $this->storage=new StorageService($adapter,$codec,$catalog,$schema,!empty($subsystems['storage']));
    }
    private function db(){return $this->adapter->connection();}
    private function gate():void{if(empty($this->flags['economy']))throw new \DomainException('Core economy is disabled.');CoreSchema::assertReady($this->db(),$this->schema);$this->adapter->assertWritable();}
    private function fingerprint():string
    {
        return hash('sha256',Sql::json([$this->adapter->profile(),$this->adapter->mapping(),$this->adapter->capabilities(),$this->adapter->currencies()->definitions(),$this->codecFingerprintIdentity(),$this->codec->byteSize(),$this->catalog->active()]));
    }
    /** Keep durable queued-delivery fingerprints stable across implementation ownership transfer. */
    private function codecFingerprintIdentity():string
    {
        $class=get_class($this->codec);
        // The fingerprint of a queued delivery names the codec that produced it.
        // The codec implementations moved to the Omniversal SDK, but a delivery
        // that is already queued must keep the identity it was signed with, so
        // the historical names stay exactly as they were.
        $historical=[
            \WebEngine\Backend\Omniversal\Items\Hex10ByteCodec::class=>'ZendaMod\\CommerceCore\\Domain\\Items\\Hex10ByteCodec',
            \WebEngine\Backend\Omniversal\Items\Hex16ByteCodec::class=>'ZendaMod\\CommerceCore\\Domain\\Items\\Hex16ByteCodec',
            \WebEngine\Backend\Omniversal\Items\Hex25ByteCodec::class=>'ZendaMod\\CommerceCore\\Domain\\Items\\Hex25ByteCodec',
            \WebEngine\Backend\Omniversal\Items\Hex32ByteCodec::class=>'ZendaMod\\CommerceCore\\Domain\\Items\\Hex32ByteCodec',
        ];
        return $historical[$class]??$class;
    }
    /** $deliveries: ITEM (item,target,character?,number?) or CURRENCY (code,amount,character?). */
    public function submit(string $idempotencyKey,string $account,string $module,array $costs,array $deliveries,?string $character=null):array
    {
        $this->gate();Sql::account($account);self::key($idempotencyKey);Sql::text($module,30,'module');
        $costs=self::costs($costs);$deliveries=$this->validateDeliveries($deliveries);
        $request=['account'=>$account,'module'=>$module,'costs'=>$costs,'deliveries'=>$deliveries,'character'=>$character];
        $hash=hash('sha256',Sql::json($request));
        $replay=$this->persistence->findReplay($idempotencyKey);
        if($replay){$this->sameRequest($replay,$account,$module,$hash);return self::state($replay);}
        return $this->db()->transaction(function()use($idempotencyKey,$account,$module,$costs,$deliveries,$character,$hash):array{
            $this->storage->lockAccount($account);
            $old=$this->ledger($idempotencyKey);
            if($old){$this->sameRequest($old,$account,$module,$hash);return self::state($old);}
            if($character!==null&&!$this->adapter->characters()->find($account,$character,true))throw new \DomainException('Choose an owned character.');
            $payload=['costs'=>$costs,'character'=>$character,'fingerprint'=>$this->fingerprint(),'delivery_count'=>count($deliveries)];
            $created=$this->persistence->insertTransaction($idempotencyKey,$hash,$account,$module,Sql::json($payload));
            $id=(int)($created['id']??0);if(!$id)throw new \RuntimeException('Could not initialize the transaction.');
            foreach($costs as $code=>$amount)$this->adapter->currencies()->adjust($code,$account,-$amount,$character);
            foreach($deliveries as $index=>$delivery)$this->enqueue($id,$account,$idempotencyKey.':'.$index,$delivery,$payload['fingerprint']);
            $this->persistence->markDebited($id);
            Audit::record($this->db(),$this->schema,$account,'','TRANSACTION_DEBIT','transaction:'.$id,[],['module'=>$module,'costs'=>$costs,'deliveries'=>count($deliveries)]);
            return ['id'=>$id,'status'=>'DEBITED','account'=>$account,'module'=>$module];
        });
    }
    private function ledger(string $key):?array{return $this->persistence->findReplayForUpdate($key);}
    private function sameRequest(array $old,string $account,string $module,string $hash):void
    {
        if(!hash_equals((string)$old['request_hash'],$hash)||$old['account_id']!==$account||$old['module']!==$module)throw new \DomainException('The idempotency key belongs to a different request.');
    }
    private static function state(array $row):array{return ['id'=>(int)$row['id'],'status'=>$row['status'],'account'=>$row['account_id'],'module'=>$row['module']];}
    private static function key(string $key):void{if(!preg_match('/\A[A-Za-z0-9_.:-]{8,64}\z/D',$key))throw new \DomainException('Use an 8–64 character idempotency key.');}
    private static function costs(array $costs):array
    {
        if(count($costs)>10)throw new \DomainException('Too many currencies in one transaction.');
        foreach($costs as $code=>$amount)if(!is_string($code)||!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D',$code)||!is_int($amount)||$amount<1||$amount>2000000000)throw new \DomainException('Currency amounts must be positive bounded integers.');
        ksort($costs);return $costs;
    }
    private function validateDeliveries(array $deliveries):array
    {
        if(!$deliveries||count($deliveries)>100)throw new \DomainException('Define between 1 and 100 deliveries.');
        $result=[];
        foreach($deliveries as $delivery){
            if(!is_array($delivery))throw new \DomainException('Invalid delivery.');$type=$delivery['type']??'ITEM';
            $character=$delivery['character']??null;if($character!==null)Sql::text($character,10,'delivery character');
            if($type==='CURRENCY'){
                $cost=self::costs([$delivery['code']??''=>$delivery['amount']??null]);
                $result[]=['type'=>'CURRENCY','code'=>array_key_first($cost),'amount'=>reset($cost),'character'=>$character];
            }elseif($type==='ITEM'){
                $this->storage->assertEnabled();$target=strtolower((string)($delivery['target']??'warehouse'));$number=$delivery['number']??0;
                if(!is_int($number))throw new \DomainException('Invalid vault number.');StorageService::containerKey($target,$character,$number);
                if(!is_array($delivery['item']??null)||isset($delivery['item']['raw'])||isset($delivery['item']['hex']))throw new \DomainException('Define generated item properties without imported binary data.');
                $item=$delivery['item'];if(isset($item['serial'])&&(string)$item['serial']!=='0')throw new \DomainException('New item serials are allocated by the server.');$item['serial']='0';
                $definition=$this->catalog->item((int)($item['group']??-1),(int)($item['index']??-1));if(!$definition)throw new \DomainException('The item is missing from the active catalog.');
                $item=ItemValidator::validate($item,$this->adapter->capabilities(),$definition);
                $result[]=['type'=>'ITEM','target'=>$target,'character'=>$character,'number'=>$number,'item'=>$item];
            }else throw new \DomainException('Unsupported delivery type.');
        }return $result;
    }
    private function enqueue(int $transaction,string $account,string $key,array $delivery,string $fingerprint):void
    {
        $binary=null;$target='CURRENCY';$container='';$payload=['fingerprint'=>$fingerprint];
        if($delivery['type']==='ITEM'){
            $item=$delivery['item'];
            if(empty($delivery['escrow_return']))$item['serial']=$this->adapter->serials()->next();
            $binary=bin2hex($this->codec->encode($item));
            $target=strtoupper($delivery['target']);$container=StorageService::containerKey($delivery['target'],$delivery['character'],$delivery['number']);
            if(array_key_exists('target_slot',$delivery)){
                if(!in_array($target,['WAREHOUSE','EXT_WAREHOUSE'],true)||$delivery['character']!==null||!is_int($delivery['number'])||$delivery['number']<0||!is_int($delivery['target_slot'])||$delivery['target_slot']<0)throw new \DomainException('Invalid fixed Workshop delivery.');
                $payload['target_slot']=$delivery['target_slot'];
                $payload['output_kind']=!empty($delivery['escrow_return'])?'return':'reward';
            }
        }
        $this->persistence->enqueue($transaction,hash('sha256',$key),$account,$target,$container,$delivery['character'],$delivery['number']??0,$delivery['type'],$binary,$delivery['code']??null,$delivery['amount']??null,Sql::json($payload));
    }
    public function deliver(int $transaction):array
    {
        $this->gate();if($transaction<1)throw new \DomainException('Invalid transaction.');
        $rows=$this->persistence->pendingDeliveries($transaction);
        $result=[];foreach($rows as $row)$result[]=$this->deliverOne((int)$row['id']);return $result;
    }
    /** Atomically consumes owned escrow, evaluates once and freezes its result in the outbox. */
    public function executeRecipe(string $key,string $account,int $recipeId,array $reservationIds,string $reservationModule,string $character,array $ingredientBindings=[]):array
    {
        $this->gate();$this->storage->assertEnabled();
        if(empty($this->flags['recipes']))throw new \DomainException('Core recipes are disabled.');
        self::key($key);Sql::account($account);Sql::text($reservationModule,30,'reservation module');Sql::text($character,10,'character');
        if($recipeId<1||!$reservationIds||count($reservationIds)>240||count(array_unique($reservationIds,SORT_REGULAR))!==count($reservationIds))throw new \DomainException('Choose distinct owned ingredient reservations.');
        foreach($reservationIds as $id)if(!is_int($id)||$id<1)throw new \DomainException('Invalid ingredient reservation.');sort($reservationIds,SORT_NUMERIC);
        $ingredientBindings=self::ingredientBindings($ingredientBindings);$request=[$account,$recipeId,$reservationIds,$reservationModule,$character];if($ingredientBindings)$request[]=$ingredientBindings;
        $module='recipe:'.$recipeId;$hash=hash('sha256',Sql::json($request));
        $replay=$this->persistence->findReplay($key);
        if($replay){$this->sameRequest($replay,$account,$module,$hash);$state=self::state($replay);$state['outcome']=Sql::decode($replay['payload'])['outcome']??null;return $state;}
        return $this->db()->transaction(function()use($key,$account,$recipeId,$reservationIds,$reservationModule,$character,$ingredientBindings):array{
            return $this->executeRecipeInTransaction($key,$account,$recipeId,$reservationIds,$reservationModule,$character,$ingredientBindings);
        });
    }
    /** Evaluate and freeze escrow using the caller's transaction on this adapter's connection. */
    public function executeRecipeInTransaction(string $key,string $account,int $recipeId,array $reservationIds,string $reservationModule,string $character,array $ingredientBindings=[]):array
    {
        if(!$this->db()->inTransaction())throw new \LogicException('Recipe execution requires the owning transaction.');
        $this->gate();$this->storage->assertEnabled();
        if(empty($this->flags['recipes']))throw new \DomainException('Core recipes are disabled.');
        self::key($key);Sql::account($account);Sql::text($reservationModule,30,'reservation module');
        $character = trim($character);
        if($character===''){
            $list=$this->adapter->characters()->listForAccount($account);
            foreach($list as $c){
                $cName = trim((string)($c['name'] ?? $c['Name'] ?? ''));
                if(empty($c['blocked']) && $cName !== ''){
                    $character = $cName;
                    break;
                }
            }
        }
        $owned = null;
        if($character !== ''){
            Sql::text($character, 32, 'character');
            $owned = $this->adapter->characters()->find($account, $character, true);
            if(!$owned)throw new \DomainException('Choose an owned recipe character.');
        }
        if($recipeId<1||!$reservationIds||count($reservationIds)>240||count(array_unique($reservationIds,SORT_REGULAR))!==count($reservationIds))throw new \DomainException('Choose distinct owned ingredient reservations.');
        foreach($reservationIds as $id)if(!is_int($id)||$id<1)throw new \DomainException('Invalid ingredient reservation.');sort($reservationIds,SORT_NUMERIC);
        $ingredientBindings=self::ingredientBindings($ingredientBindings);$request=[$account,$recipeId,$reservationIds,$reservationModule,$character];if($ingredientBindings)$request[]=$ingredientBindings;
        $module='recipe:'.$recipeId;$hash=hash('sha256',Sql::json($request));
        $this->storage->lockAccount($account);$old=$this->ledger($key);
        if($old){$this->sameRequest($old,$account,$module,$hash);$state=self::state($old);$state['outcome']=Sql::decode($old['payload'])['outcome']??null;return $state;}
        $exists=$this->persistence->findRecipeForUpdate($recipeId);
        if(!$exists)throw new \DomainException('Recipe not found.');
        $recipe=(new RecipeRepository($this->db(),$this->schema,$this->adapter->capabilities()))->get($recipeId);
        $hasCharRestrictions = isset($recipe['restrictions']['classes'])
            || isset($recipe['restrictions']['min_level'])
            || isset($recipe['restrictions']['max_level'])
            || !empty($recipe['restrictions']['character_limit']);
        if($hasCharRestrictions && !$owned)throw new \DomainException('Choose an owned recipe character.');
        $capacityPlan=null;$sourceSlots=[];$workshopVaultNumber=0;
        $engine=new RecipeEngineService(null,function(array $item):void{
            $definition=$this->catalog->item($item['group'],$item['index']);
            if(!$definition)throw new \DomainException('A configured recipe output is absent from the active catalog.');
            ItemValidator::validate($item,$this->adapter->capabilities(),$definition);
        },$reservationModule==='workshop'?function(array $plan)use($account,&$sourceSlots,&$capacityPlan,&$workshopVaultNumber):void{
            $capacityPlan=$this->storage->planWorkshopInTransaction($account,$plan,$sourceSlots,$workshopVaultNumber);
        }:null);
        $recipe=$engine->validate($recipe,$this->adapter->capabilities());$currencyDefinitions=$this->adapter->currencies()->definitions();
        $rows=[];$ingredients=[];
        foreach($reservationIds as $idx => $id){
            $row=$this->persistence->findIngredientForUpdate($id,$account,$reservationModule);
            if(!$row)throw new \DomainException('An ingredient reservation expired or is not owned by this operation.');
            if($reservationModule==='workshop'){
                if($idx===0)$workshopVaultNumber=(int)($row['vault_number']??0);
                if(!in_array($row['source_type'],['WAREHOUSE','EXT_WAREHOUSE'],true)||$row['character_name']!==null||(int)$row['vault_number']!==$workshopVaultNumber||!isset($row['slot_index']))throw new \DomainException('Workshop ingredients must come from the selected warehouse vault.');
                $sourceSlots[]=(int)$row['slot_index'];
            }
            $binary=hex2bin($row['binary_hex']);$item=$binary!==false?$this->codec->decode($binary):null;
            if(!$item)throw new \RuntimeException('The reserved item is invalid.');$rows[]=$row;$ingredients[]=$item;
        }
        $balances=[];foreach($recipe['components'] as $component)if($component['role']==='CURRENCY'){$code=$component['rules']['code'];$balances[$code]=$this->adapter->currencies()->balance($code,$account,$character,true);}
        foreach($recipe['components'] as $component)if($component['role']==='REWARD'){
            $rules=$component['rules'];
            if(isset($rules['currency'])){
                $currency=$rules['currency'];$definition=$currencyDefinitions[$currency['code']]??null;
                if(!$definition||empty($definition['active'])||$currency['amount']>intdiv((int)($definition['maximum']??2000000000),$rules['quantity']))throw new \DomainException('A recipe reward currency is unavailable or exceeds its limit.');
                continue;
            }
            if(isset($rules['source']))continue;
            $item=$rules['item']??null;if(!is_array($item))throw new \DomainException('Invalid configured recipe reward.');
            $definition=$this->catalog->item($item['group'],$item['index']);
            if(!$definition)throw new \DomainException('A configured recipe reward is absent from the active catalog.');
            ItemValidator::validate($item,$this->adapter->capabilities(),$definition);
        }
        // The account application lock serializes usage-limit checks with ledger creation.
        $usage=$this->persistence->recipeUsageForUpdate($character,$account,$module);
        $context=['capabilities'=>$this->adapter->capabilities(),'class'=>(int)($owned['class']??$owned['Class']??-1),'character_level'=>(int)($owned['level']??$owned['cLevel']??-1),'account_uses'=>(int)($usage['account_uses']??0),'character_uses'=>(int)($usage['character_uses']??0),'ingredient_bindings'=>$ingredientBindings];
        $outcome=$engine->evaluate($recipe,$ingredients,$balances,$context);$deliveries=[];$poolOffsets=[];
        $rewardTarget=($workshopVaultNumber>0&&!empty($this->adapter->mapping()['mappings']['ext_warehouse']['enabled']))?'ext_warehouse':'warehouse';
        foreach($outcome['rewards'] as $reward){
            if(isset($reward['currency'])){
                $currency=$reward['currency'];$amounts=self::costs([$currency['code']??''=>$currency['amount']??null]);$code=array_key_first($amounts);$amount=reset($amounts);
                $definition=$currencyDefinitions[$code]??null;
                if(!$definition||empty($definition['active'])||$amount>(int)($definition['maximum']??2000000000))throw new \DomainException('A recipe reward currency is unavailable or exceeds its limit.');
                $deliveries[]=['type'=>'CURRENCY','code'=>$code,'amount'=>$amount,'character'=>$character !== '' ? $character : null];
            }else{
                $item=$reward['item'];unset($item['raw']);$item['serial']='0';
                $delivery=['type'=>'ITEM','target'=>$rewardTarget,'character'=>null,'number'=>$workshopVaultNumber,'item'=>$item];
                if($capacityPlan!==null){$pool=$reward['pool'];$offset=$poolOffsets[$pool]??0;$slot=$capacityPlan['success']['pools'][$pool][$offset]??null;if(!is_int($slot))throw new \RuntimeException('The Workshop output space plan is incomplete.');$delivery['target_slot']=$slot;$poolOffsets[$pool]=$offset+1;}
                $deliveries[]=$delivery;
            }
        }
        $consumed=array_flip($outcome['consumed']);$returns=[];
        foreach($outcome['failures'] as $failure)if($failure['item']!==null)$returns[$failure['ingredient_index']]=$failure['item'];
        // Unmatched optional ingredients are returned unchanged, never silently burned.
        foreach($ingredients as $index=>$item)if(!isset($consumed[$index]))$returns[$index]=$item;
        foreach($returns as $index=>$item){
            $source=$rows[$index];$delivery=['type'=>'ITEM','target'=>strtolower($source['source_type']),'character'=>$source['character_name'],'number'=>(int)$source['vault_number'],'item'=>$item,'escrow_return'=>true];
            if($capacityPlan!==null){$slot=$outcome['success']?($capacityPlan['success']['returns'][$index]??null):($capacityPlan['failure'][$index]??null);if(!is_int($slot))throw new \RuntimeException('The Workshop return space plan is incomplete.');$delivery['target_slot']=$slot;}
            $deliveries[]=$delivery;
        }
        // Validate the evaluated destination, including transformed/inherited items, before any debit.
        foreach($deliveries as &$delivery)if($delivery['type']==='ITEM'){
            $definition=$this->catalog->item($delivery['item']['group'],$delivery['item']['index']);if(!$definition)throw new \DomainException('A recipe output is absent from the active catalog.');
            if(!empty($delivery['escrow_return']))unset($definition['max_durability']);
            $delivery['item']=ItemValidator::validate($delivery['item'],$this->adapter->capabilities(),$definition);
        }unset($delivery);
        $fingerprint=$this->fingerprint();$payload=['costs'=>$outcome['costs'],'character'=>$character !== '' ? $character : null,'fingerprint'=>$fingerprint,'recipe_id'=>$recipeId,'outcome'=>['success'=>$outcome['success'],'effective_rate'=>$outcome['effective_rate'],'roll'=>$outcome['roll']],'delivery_count'=>count($deliveries),'escrow_consumed'=>true];
        $insert=$this->persistence->insertTransaction($key,$hash,$account,$module,Sql::json($payload));
        $id=(int)($insert['id']??0);if(!$id)throw new \RuntimeException('Could not record the recipe outcome.');
        foreach($outcome['costs'] as $code=>$amount)$this->adapter->currencies()->adjust($code,$account,-$amount,$character !== '' ? $character : null);
        foreach($deliveries as $index=>$delivery)$this->enqueue($id,$account,$key.':'.$index,$delivery,$fingerprint);
        foreach($reservationIds as $reservation)if($this->persistence->deleteIngredient($reservation)!==1)throw new \RuntimeException('An ingredient reservation changed.');
        $status=$deliveries?'DEBITED':'COMPLETED';$this->persistence->setRecipeStatus($status,$id);
        Audit::record($this->db(),$this->schema,$account,'','RECIPE_EXECUTE','transaction:'.$id,[],['recipe'=>$recipeId,'success'=>$outcome['success'],'effective_rate'=>$outcome['effective_rate'],'roll'=>$outcome['roll']]);
        return ['id'=>$id,'status'=>$status,'account'=>$account,'module'=>$module,'outcome'=>$payload['outcome']];
    }
    private static function ingredientBindings(array $bindings):array
    {
        if(count($bindings)>128)throw new \DomainException('Too many recipe ingredient bindings.');
        foreach($bindings as $name=>$index)if(!is_string($name)||!preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,29}\z/D',$name)||!is_int($index)||$index<0||$index>239)throw new \DomainException('Invalid recipe ingredient binding.');
        ksort($bindings);return $bindings;
    }
    private function deliverOne(int $id):array
    {
        $seed=$this->persistence->deliverySeed($id);if(!$seed)throw new \DomainException('Delivery not found.');
        try{
            return $this->db()->transaction(function()use($id,$seed):array{
                $this->gate();$this->storage->lockAccount($seed['account_id']);
                $ledger=$this->persistence->deliveryLedgerForUpdate((int)$seed['transaction_id']);
                $row=$this->persistence->deliveryForUpdate($id);
                if(!$ledger||!$row)throw new \RuntimeException('The delivery ledger is missing.');
                if($row['status']==='DELIVERED')return ['id'=>$id,'status'=>'DELIVERED'];
                if($ledger['status']!=='DEBITED'||$row['status']!=='PENDING')throw new \DomainException('The delivery is not pending.');
                $payload=Sql::decode($row['payload']);
                if(!hash_equals((string)($payload['fingerprint']??''),$this->fingerprint()))throw new \DomainException('Delivery configuration changed; restore its original mappings before retrying.');
                if($row['target_character']!==null&&!$this->adapter->characters()->find($row['account_id'],$row['target_character'],true))throw new \DomainException('The delivery character is no longer owned by this account.');
                if($row['delivery_type']==='ITEM'){
                    $binary=hex2bin((string)$row['binary_hex']);if($binary===false)throw new \RuntimeException('Invalid queued item.');
                    $slot=$payload['target_slot']??null;
                    if(array_key_exists('target_slot',$payload)&&(!is_int($slot)||$slot<0||!in_array($row['target_container'],['WAREHOUSE','EXT_WAREHOUSE'],true)||$row['target_character']!==null||(int)$row['vault_number']<0))throw new \RuntimeException('Invalid fixed Workshop delivery.');
                    $this->storage->deliverInTransaction($row['account_id'],strtolower($row['target_container']),$binary,$row['target_character'],(int)$row['vault_number'],$slot);
                }else $this->adapter->currencies()->adjust($row['currency_code'],$row['account_id'],(int)$row['amount'],$row['target_character']);
                $this->persistence->markDelivered($id);
                $remaining=$this->persistence->remainingDeliveries((int)$seed['transaction_id']);
                if((int)($remaining['remaining']??1)===0)$this->persistence->markCompleted((int)$seed['transaction_id']);
                Audit::record($this->db(),$this->schema,$row['account_id'],'','DELIVERY_COMPLETE','delivery:'.$id,[],['transaction'=>(int)$seed['transaction_id']]);
                return ['id'=>$id,'status'=>'DELIVERED'];
            });
        }catch(\Throwable $failure){
            // A failed delivery transaction has rolled back. Preserve payload and record a safe code.
            $status=$this->recordFailure($id,$seed['account_id']);return ['id'=>$id,'status'=>$status,'error'=>'DELIVERY_DEFERRED'];
        }
    }
    private function recordFailure(int $id,string $account):string
    {
        return $this->db()->transaction(function()use($id,$account):string{
            $row=$this->persistence->failureForUpdate($id);
            if(!$row||$row['status']!=='PENDING')return $row['status']??'MISSING';
            $attempts=min(255,(int)$row['attempts']+1);$status=$attempts>=6?'DEAD_LETTER':'PENDING';$delay=(int)min(3600,30*(2**min($attempts,7)));
            $this->persistence->deferDelivery($attempts,$status,$delay,$id);
            Audit::record($this->db(),$this->schema,$account,'','DELIVERY_DEFERRED','delivery:'.$id,[],['attempts'=>$attempts,'status'=>$status]);
            return $status;
        });
    }
    private function tableExists(string $name):bool
    {
        if($this->db()->driver()==='synthetic')return true;
        $row=$this->persistence->tableMetadata($name);
        return !empty($row['object_id']);
    }
    public function queue():array{if(!$this->tableExists('ZendaWeb_delivery_queue'))return [];return $this->persistence->queue();}
    public function history():array{if(!$this->tableExists('ZendaWeb_transactions'))return [];return $this->persistence->history();}
    public function retry(int $id,string $actor,string $ip):array
    {
        $this->gate();if($id<1)throw new \DomainException('Invalid delivery.');
        $seed=$this->persistence->deliverySeed($id);if(!$seed)throw new \DomainException('Delivery not found.');
        $this->db()->transaction(function()use($id,$actor,$ip,$seed):void{
            $this->storage->lockAccount($seed['account_id']);
            $ledger=$this->persistence->retryLedgerForUpdate((int)$seed['transaction_id']);
            if(!$ledger||$ledger['status']!=='DEBITED')throw new \DomainException('Only debited transactions can retry delivery.');
            $row=$this->persistence->retryDeliveryForUpdate($id);
            if(!$row||$row['status']==='DELIVERED')throw new \DomainException('Choose an undelivered queue entry.');
            $this->persistence->resetDelivery($id);
            Audit::record($this->db(),$this->schema,$actor,$ip,'DELIVERY_RETRY','delivery:'.$id,$row,['status'=>'PENDING']);
        });return $this->deliverOne($id);
    }
    public function refund(int $transaction,string $actor,string $ip):array
    {
        $this->gate();$seed=$this->persistence->refundSeed($transaction);if(!$seed)throw new \DomainException('Transaction not found.');
        return $this->db()->transaction(function()use($transaction,$actor,$ip,$seed):array{
            $this->storage->lockAccount($seed['account_id']);
            $row=$this->persistence->refundLedgerForUpdate($transaction);
            if($row['status']==='COMPENSATED')return self::state($row);
            if($row['status']!=='DEBITED')throw new \DomainException('Only undelivered debited transactions can be refunded.');
            $delivered=$this->persistence->deliveredCountForUpdate($transaction);
            if((int)($delivered['delivered']??1)>0)throw new \DomainException('Partly or fully delivered transactions require manual reconciliation.');
            $payload=Sql::decode($row['payload']);if(!hash_equals((string)$payload['fingerprint'],$this->fingerprint()))throw new \DomainException('Restore the original currency mappings before refunding.');
            if(!empty($payload['escrow_consumed']))throw new \DomainException('Recipe outcomes require escrow reconciliation and cannot receive a currency-only refund.');
            foreach($payload['costs'] as $code=>$amount)$this->adapter->currencies()->adjust($code,$row['account_id'],(int)$amount,$payload['character']);
            $this->persistence->compensateDeliveries($transaction);
            $this->persistence->markCompensated($transaction);
            Audit::record($this->db(),$this->schema,$actor,$ip,'TRANSACTION_REFUND','transaction:'.$transaction,[],['costs'=>$payload['costs']]);$row['status']='COMPENSATED';return self::state($row);
        });
    }
}
