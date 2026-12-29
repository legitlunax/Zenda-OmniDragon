<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Recipes;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Commerce\Contracts\WorkshopGateway;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Market\MarketService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Commerce\Recipes\RecipeRepository;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/** A recipe workbench: selection, escrow and outcome share one owning transaction. */
final class WorkshopService implements WorkshopGateway
{
    private DatabaseAdapterInterface $adapter;
    private ItemCatalogService $catalog;
    private StorageService $storage;
    private TransactionCoordinator $coordinator;
    private RecipeRepository $repository;
    private string $schema;
    private array $flags;
    private ?ItemCodecInterface $codec;
    private ?MultiWarehouseService $multiWarehouse;

    public function __construct(DatabaseAdapterInterface $adapter,ItemCatalogService $catalog,StorageService $storage,TransactionCoordinator $coordinator,RecipeRepository $repository,string $schema='dbo',array $subsystems=[],?ItemCodecInterface $codec=null,?MultiWarehouseService $multiWarehouse=null)
    {
        Sql::identifier($schema);$this->adapter=$adapter;$this->catalog=$catalog;$this->storage=$storage;$this->coordinator=$coordinator;$this->repository=$repository;$this->schema=$schema;$this->flags=$subsystems;$this->codec=$codec;$this->multiWarehouse=$multiWarehouse;
    }
    private function gate():void
    {
        if(empty($this->flags['recipes'])||empty($this->flags['economy'])||empty($this->flags['storage']))throw new \DomainException('The Workshop requires the recipe, economy and storage subsystems.');
        $this->storage->assertEnabled();
    }
    public function recipes():array
    {
        $this->gate();$available=[];$now=time();
        foreach($this->repository->list() as $summary){
            if(empty($summary['is_enabled']))continue;
            $recipe=$this->repository->get((int)$summary['id']);if(!$recipe)continue;
            try{$recipe=(new RecipeEngineService())->validate($recipe,$this->adapter->capabilities());}
            catch(\DomainException $error){continue;}
            if(!$recipe['is_enabled'])continue;
            $from=empty($recipe['active_from'])?null:(new \DateTimeImmutable($recipe['active_from'],new \DateTimeZone('UTC')))->getTimestamp();
            $until=empty($recipe['active_until'])?null:(new \DateTimeImmutable($recipe['active_until'],new \DateTimeZone('UTC')))->getTimestamp();
            if(($from!==null&&$now<$from)||($until!==null&&$now>=$until))continue;
            $available[]=$recipe;
        }
        return $available;
    }
    public function characters(string $account):array
    {
        $this->gate();Sql::account($account);$this->adapter->accounts()->assertUsable($account);
        return array_values(array_filter($this->adapter->characters()->listForAccount($account),static function(array $row):bool{return in_array($row['blocked']??0,[0,'0',false],true);}));
    }
    public function warehouse(string $account,int $vaultNumber=0):array
    {
        $this->gate();Sql::account($account);$this->adapter->accounts()->assertUsable($account);
        if($vaultNumber<0||$vaultNumber>1000)throw new \DomainException('Invalid warehouse vault number.');
        try{
            if($this->multiWarehouse!==null){
                $snapshot=$this->multiWarehouse->readVault($account,$vaultNumber,false);
                // The grid covers the region the account may use, so the
                // Workshop never offers an ingredient it may not touch.
                $grid=$this->multiWarehouse->grid($vaultNumber,$account);
                $inspection=$grid->inspect($snapshot['binary']);
            }else{
                $kind=($vaultNumber>0&&!empty($this->adapter->mapping()['mappings']['ext_warehouse']['enabled']))?'ext_warehouse':'warehouse';
                $snapshot=$this->adapter->storage($kind)->read($account,null,$vaultNumber,false);
                $inspection=$this->storage->grid($kind)->inspect($snapshot['binary']);
            }
        }catch(\DomainException $e){
            return ['width'=>8,'height'=>15,'vault_number'=>$vaultNumber,'items'=>[],'occupancy'=>[],'error'=>$e->getMessage()];
        }
        if(!empty($snapshot['locked']))throw new \DomainException('Unlock the warehouse before using the Workshop.');
        $items=[];
        foreach($inspection['anchors'] as $slot=>$anchor){
            $item=$anchor['item'];unset($item['raw']);$definition=$this->catalog->item($item['group'],$item['index']);$eligible=$item['serial']!=='0';
            $items[$slot]=array_merge(MarketService::formatItemDetails($item,$definition),['slot'=>(int)$slot,'x'=>$anchor['x'],'y'=>$anchor['y'],'width'=>$anchor['width'],'height'=>$anchor['height'],'is_eligible'=>$eligible,'ineligible_reason'=>$eligible?'':'Items without a verified server serial cannot enter the Workshop.','raw_item'=>$item]);
        }
        return ['width'=>$inspection['width'],'height'=>$inspection['height'],'vault_number'=>$vaultNumber,'items'=>$items,'occupancy'=>$inspection['occupancy'],'error'=>null];
    }
    public function vaults(string $account):array
    {
        $this->gate();Sql::account($account);
        if($this->multiWarehouse!==null){
            return $this->multiWarehouse->listVaults($account,false);
        }
        return ['active_vault'=>0,'vaults'=>[['vault_number'=>0,'label'=>'Primary Vault #0','is_active'=>true]]];
    }

    /**
     * The warehouse slot range this deployment really has.
     *
     * A consumer validates a slot selection against this instead of repeating
     * a count that belongs to some other deployment. Reading it here keeps one
     * answer for the page, the domain and the storage it reads from.
     *
     * @return array{min:int,max:int}
     */
    public function slotBounds():array
    {
        $slots=$this->multiWarehouse!==null
            ?(int)($this->multiWarehouse->vaultLayout()['slots']??120)
            :(int)($this->adapter->storage('warehouse')->layout()['slots']??120);
        $slots=max(1,$slots);
        return ['min'=>0,'max'=>$slots-1];
    }
    public function itemDefinition(int $group,int $index):?array
    {
        if($group<0||$group>15||$index<0||$index>(int)($this->adapter->capabilities()['max_item_index']??511))return null;
        return $this->catalog->item($group,$index);
    }
    private function replay(array $row,string $account,int $recipe,string $request):array
    {
        $payload=Sql::decode($row['payload']);
        if($row['account_id']!==$account||$row['module']!=='recipe:'.$recipe||!hash_equals((string)($payload['workshop_request']??''),$request))throw new \DomainException('The idempotency key belongs to a different Workshop request.');
        return ['id'=>(int)$row['id'],'status'=>$row['status'],'account'=>$account,'module'=>$row['module'],'outcome'=>$payload['outcome']??null];
    }
    private function receipt(string $account,int $transaction):array
    {
        Sql::account($account);if($transaction<1)throw new \DomainException('Invalid Workshop receipt.');
        $row=$this->adapter->connection()->fetchOne('SELECT id,account_id,module,status,payload = CAST(payload AS VARCHAR(MAX)) FROM '.Sql::table($this->schema,'ZendaWeb_transactions').' WHERE id=:id AND account_id=:account',['id'=>$transaction,'account'=>$account]);
        if(!$row||$row['account_id']!==$account||!preg_match('/\Arecipe:[1-9][0-9]*\z/D',(string)$row['module']))throw new \DomainException('Workshop receipt not found.');
        $payload=Sql::decode($row['payload']);if(!is_string($payload['workshop_request']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$payload['workshop_request']))throw new \DomainException('Workshop receipt not found.');
        return ['row'=>$row,'payload'=>$payload];
    }
    /** Read the committed outbox, including already delivered items, never current warehouse contents. */
    public function results(string $account,int $transaction):array
    {
        $this->gate();$receipt=$this->receipt($account,$transaction);$items=[];$currencies=[];
        $rows=$this->adapter->connection()->fetchAll('SELECT id,delivery_type,status,target_container,target_character,vault_number,currency_code,amount,payload = CAST(payload AS VARCHAR(MAX)),CONVERT(varchar(128),item_binary,2) AS binary_hex FROM '.Sql::table($this->schema,'ZendaWeb_delivery_queue').' WHERE transaction_id=:id AND account_id=:account ORDER BY id',['id'=>$transaction,'account'=>$account]);
        foreach($rows as $row){
            if(!in_array($row['status']??null,['PENDING','DELIVERED','DEAD_LETTER'],true))throw new \RuntimeException('The Workshop output status is invalid.');
            $entry=['delivery_id'=>(int)$row['id'],'status'=>$row['status']];
            if($row['delivery_type']==='ITEM'){
                if($this->codec===null)throw new \LogicException('A Workshop result codec is required.');
                if(!in_array($row['target_container'],['WAREHOUSE','EXT_WAREHOUSE'],true)||$row['target_character']!==null||(int)$row['vault_number']<0)throw new \RuntimeException('The Workshop item destination is invalid.');
                $hex=$row['binary_hex']??null;
                if(!is_string($hex)||strlen($hex)!==$this->codec->byteSize()*2||!ctype_xdigit($hex))throw new \RuntimeException('The frozen Workshop item is invalid.');
                $item=$this->codec->decode(hex2bin($hex));if($item===null)throw new \RuntimeException('The frozen Workshop item is empty.');
                $metadata=Sql::decode($row['payload']);$kind=$metadata['output_kind']??(($receipt['payload']['outcome']['success']??null)===false?'return':'item');
                if(!in_array($kind,['reward','return','item'],true))throw new \RuntimeException('The Workshop output kind is invalid.');
                unset($item['raw']);$entry['item']=$item;$entry['kind']=$kind;$entry['vault_number']=(int)$row['vault_number'];$items[]=$entry;
            }elseif($row['delivery_type']==='CURRENCY'){
                $code=$row['currency_code']??null;$amount=$row['amount']??null;
                if(!is_string($code)||!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D',$code)||!is_numeric($amount)||(string)(int)$amount!==(string)$amount||(int)$amount<1||(int)$amount>2000000000)throw new \RuntimeException('The frozen Workshop currency is invalid.');
                $entry['code']=$code;$entry['amount']=(int)$amount;$currencies[]=$entry;
            }else throw new \RuntimeException('The Workshop output type is invalid.');
        }
        return ['id'=>$transaction,'status'=>$receipt['row']['status'],'outcome'=>$receipt['payload']['outcome']??null,'items'=>$items,'currencies'=>$currencies];
    }
    /** Retry the frozen owned receipt; ingredients and outcome are never evaluated again. */
    public function deliver(string $account,int $transaction):array
    {
        $this->gate();$receipt=$this->receipt($account,$transaction);$row=$receipt['row'];$payload=$receipt['payload'];
        $db=$this->adapter->connection();if($db->inTransaction())throw new \LogicException('Workshop delivery requires a committed receipt.');
        $query='SELECT id,account_id,module,status,payload = CAST(payload AS VARCHAR(MAX)) FROM '.Sql::table($this->schema,'ZendaWeb_transactions').' WHERE id=:id AND account_id=:account';
        $deliveries=$this->coordinator->deliver($transaction);$updated=$db->fetchOne($query,['id'=>$transaction,'account'=>$account]);
        if(!$updated)throw new \RuntimeException('The Workshop receipt is missing.');
        return ['id'=>$transaction,'status'=>$updated['status'],'account'=>$account,'module'=>$row['module'],'outcome'=>$payload['outcome']??null,'deliveries'=>$deliveries];
    }
    public function execute(string $key,string $account,int $recipeId,array $slots,string $character='',array $bindings=[],int $vaultNumber=0):array
    {
        $this->gate();Sql::account($account);
        if($vaultNumber<0||$vaultNumber>1000)throw new \DomainException('Invalid warehouse vault number.');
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
        if($character !== ''){
            Sql::text($character, 32, 'character');
        }
        if(!preg_match('/\A[A-Za-z0-9_.:-]{8,64}\z/D',$key))throw new \DomainException('Use an 8–64 character idempotency key.');
        if($recipeId<1||!$slots||count($slots)>240||count(array_unique($slots,SORT_REGULAR))!==count($slots))throw new \DomainException('Choose distinct warehouse item slots.');
        foreach($slots as $slot)if(!is_int($slot)||$slot<0||$slot>959)throw new \DomainException('Invalid warehouse item slot.');sort($slots,SORT_NUMERIC);
        if(count($bindings)>128||count(array_unique($bindings,SORT_REGULAR))!==count($bindings))throw new \DomainException('Choose distinct ingredient bindings.');
        foreach($bindings as $name=>$slot){RecipeRewardRules::identifier($name);if(!is_int($slot)||!in_array($slot,$slots,true))throw new \DomainException('Bind ingredients to selected warehouse items.');}ksort($bindings);
        $requestParts=[$account,$recipeId,$slots,$character,$bindings];if($vaultNumber>0)$requestParts[]=$vaultNumber;
        $request=hash('sha256',Sql::json($requestParts));$table=Sql::table($this->schema,'ZendaWeb_transactions');$db=$this->adapter->connection();
        $query='SELECT id,account_id,module,status,payload = CAST(payload AS VARCHAR(MAX)) FROM '.$table;
        $old=$db->fetchOne($query.' WHERE idempotency_key=:key',['key'=>$key]);if($old)return $this->replay($old,$account,$recipeId,$request);
        return $db->transaction(function()use($db,$query,$table,$key,$account,$recipeId,$slots,$character,$request,$bindings,$vaultNumber):array{
            $this->storage->lockAccount($account);
            $old=$db->fetchOne($query.' WITH (UPDLOCK,HOLDLOCK) WHERE idempotency_key=:key',['key'=>$key]);if($old)return $this->replay($old,$account,$recipeId,$request);
            $owned = null;
            if($character !== ''){
                $owned=$this->adapter->characters()->find($account,$character,true);
                if(!$owned||!in_array($owned['blocked']??0,[0,'0',false],true))throw new \DomainException('Choose an available owned Workshop character.');
            }
            $exists=$db->fetchOne('SELECT id FROM '.Sql::table($this->schema,'ZendaWeb_recipes').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$recipeId]);
            $recipe=$exists?$this->repository->get($recipeId):null;if(!$recipe)throw new \DomainException('Recipe not found.');
            $hasCharRestrictions = isset($recipe['restrictions']['classes'])
                || isset($recipe['restrictions']['min_level'])
                || isset($recipe['restrictions']['max_level'])
                || !empty($recipe['restrictions']['character_limit']);
            if($hasCharRestrictions && !$owned)throw new \DomainException('Choose an available owned Workshop character.');
            $identified=[];foreach($recipe['components'] as $component)if($component['role']==='INGREDIENT'&&isset($component['rules']['id']))$identified[$component['rules']['id']]=$component['rules'];
            foreach($bindings as $name=>$slot)if(!isset($identified[$name])||(int)($identified[$name]['quantity']??1)!==1)throw new \DomainException('Bind only identified single-item ingredients.');
            $reservations=[];
            foreach($slots as $slot)$reservations[]=$this->storage->reserveInTransaction($account,'warehouse',$slot,'workshop',null,$vaultNumber)['id'];
            $indices=[];foreach($bindings as $name=>$slot)$indices[$name]=array_search($slot,$slots,true);
            $result=$this->coordinator->executeRecipeInTransaction($key,$account,$recipeId,$reservations,'workshop',$character,$indices);
            $ledger=$db->fetchOne($query.' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$result['id']]);
            if(!$ledger)throw new \RuntimeException('The Workshop outcome ledger is missing.');
            $payload=Sql::decode($ledger['payload']);$payload['workshop_request']=$request;
            if($db->execute('UPDATE '.$table.' SET payload=:payload,updated_at=SYSUTCDATETIME() WHERE id=:id',['id'=>$result['id'],'payload'=>Sql::json($payload)])!==1)throw new \RuntimeException('Could not freeze the Workshop request.');
            return $result;
        });
    }
}
