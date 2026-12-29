<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Storage;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CoreSchema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\EscrowRepository;

/** Account-locked CAS placement and escrow. No GameServer table is created or altered. */
final class StorageService
{
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    private string $schema;
    private bool $enabled;
    public function __construct(DatabaseAdapterInterface $adapter,ItemCodecInterface $codec,ItemCatalogService $catalog,string $schema='dbo',bool $enabled=false)
    {$this->adapter=$adapter;$this->codec=$codec;$this->catalog=$catalog;$this->schema=$schema;$this->enabled=$enabled;Sql::identifier($schema);}
    public function assertEnabled():void
    {
        if(!$this->enabled)throw new \DomainException('Core storage is disabled.');
        CoreSchema::assertReady($this->adapter->connection(),$this->schema);
        $this->adapter->assertWritable();
        if($this->codec->byteSize()!==($this->adapter->storage('warehouse')->layout()['item_bytes']??0))throw new \DomainException('Codec and adapter widths do not agree.');
        if(!$this->catalog->active())throw new \DomainException('Activate a verified item catalog before using storage.');
    }
    public function grid(string $kind):GridMapService
    {
        $layout=$this->adapter->storage($kind)->layout();
        return new GridMapService($layout['width'],$layout['height'],$layout['offset'],$layout['item_bytes'],$this->codec,function(int $group,int $index):?array{return $this->catalog->item($group,$index);},isset($layout['slots'])?(int)$layout['slots']:null);
    }
    /**
     * The grid of a storage container, limited to the region the account may use.
     *
     * The legacy storage-kind path reads the same container as the
     * multi-warehouse service, so it obeys the same rule: the cells past the
     * accessible region keep their bytes and never receive an item. An item
     * may not cross the boundary between the normal region and the extension
     * region either.
     */
    public function accessibleGrid(string $kind,string $account,int $number=0):GridMapService
    {
        if($kind==='inventory')return $this->grid($kind);
        $access=new WarehouseAccess($this->adapter,$this->adapter->connection());
        $region=$access->accessibleRegion($account,$number);
        $boundary=null;
        if((int)$region['extension_slots']>0)$boundary=intdiv((int)$region['normal_slots'],(int)$region['width']);
        return new GridMapService((int)$region['width'],(int)$region['height'],(int)$region['offset'],(int)$region['item_bytes'],$this->codec,function(int $group,int $index):?array{return $this->catalog->item($group,$index);},(int)$region['physical_slots'],$boundary);
    }
    public function lockAccount(string $account):void
    {
        $this->escrow()->lockAccount($account);
        $this->adapter->accounts()->assertUsable($account,true);$this->adapter->online()->assertOffline($account,true);
    }
    public function reserve(string $account,string $kind,int $slot,string $module,?string $character=null,int $number=0,int $ttl=600):array
    {
        $this->assertEnabled();Sql::text($module,30,'owning module');
        if($ttl<30||$ttl>2592000)throw new \DomainException('Invalid escrow lifetime.');
        return $this->adapter->connection()->transaction(function()use($account,$kind,$slot,$module,$character,$number,$ttl):array{
            return $this->reserveInTransaction($account,$kind,$slot,$module,$character,$number,$ttl);
        });
    }
    /** The caller owns commit/rollback on this adapter's existing transaction. */
    public function reserveInTransaction(string $account,string $kind,int $slot,string $module,?string $character=null,int $number=0,int $ttl=600):array
    {
        if(!$this->adapter->connection()->inTransaction())throw new \LogicException('Escrow reservation requires the owning transaction.');
        $this->assertEnabled();Sql::text($module,30,'owning module');
        if($ttl<30||$ttl>2592000)throw new \DomainException('Invalid escrow lifetime.');
        $resolvedKind=$this->resolveContainerKind($kind,$number);
        $this->lockAccount($account);$container=$this->adapter->storage($resolvedKind);$snapshot=$container->read($account,$character,$number,true);$this->vault($snapshot);
        $removed=$this->accessibleGrid($resolvedKind,$account,$number)->remove($snapshot['binary'],$slot);$item=$removed['item'];
        if(!isset($item['serial'])||(string)$item['serial']==='0')throw new \DomainException('Items without a verified serial cannot enter escrow.');
        $container->compareAndSwap($account,$snapshot['binary'],$removed['binary'],$character,$number);
        $saved=['id'=>$this->escrow()->reserve($account,$character,strtoupper($resolvedKind),self::containerKey($resolvedKind,$character,$number),$number,$slot,(string)$item['serial'],$this->codec->encode($item),$module,$ttl)];
        Audit::record($this->adapter->connection(),$this->schema,$account,'','ITEM_RESERVE','reservation:'.$saved['id'],[],['module'=>$module,'source'=>$resolvedKind,'vault_number'=>$number,'slot'=>$slot]);
        return ['id'=>(int)$saved['id'],'item'=>$item,'source'=>$resolvedKind,'vault_number'=>$number,'slot'=>$slot];
    }
    public function transfer(string $account,string $from,int $slot,string $to,?string $fromCharacter=null,?string $toCharacter=null,int $fromNumber=0,int $toNumber=0):array
    {
        $this->assertEnabled();
        $resolvedFrom=$this->resolveContainerKind($from,$fromNumber);
        $resolvedTo=$this->resolveContainerKind($to,$toNumber);
        if($resolvedFrom===$resolvedTo&&self::containerKey($resolvedFrom,$fromCharacter,$fromNumber)===self::containerKey($resolvedTo,$toCharacter,$toNumber))throw new \DomainException('Choose different source and destination containers.');
        return $this->adapter->connection()->transaction(function()use($account,$resolvedFrom,$slot,$resolvedTo,$fromCharacter,$toCharacter,$fromNumber,$toNumber):array{
            $this->lockAccount($account);$source=$this->adapter->storage($resolvedFrom);$target=$this->adapter->storage($resolvedTo);
            $old=$source->read($account,$fromCharacter,$fromNumber,true);$next=$target->read($account,$toCharacter,$toNumber,true);$this->vault($old);$this->vault($next);
            $removed=$this->accessibleGrid($resolvedFrom,$account,$fromNumber)->remove($old['binary'],$slot);$added=$this->accessibleGrid($resolvedTo,$account,$toNumber)->add($next['binary'],$removed['item']);
            $source->compareAndSwap($account,$old['binary'],$removed['binary'],$fromCharacter,$fromNumber);
            $this->adapter->online()->assertOffline($account,true);
            $target->compareAndSwap($account,$next['binary'],$added['binary'],$toCharacter,$toNumber);
            Audit::record($this->adapter->connection(),$this->schema,$account,'','ITEM_TRANSFER','storage',[],['from'=>$resolvedFrom,'to'=>$resolvedTo,'source_slot'=>$slot,'target_slot'=>$added['slot']]);
            return ['slot'=>$added['slot'],'item'=>$removed['item'],'from'=>$resolvedFrom,'to'=>$resolvedTo];
        });
    }
    /** Delivery is called only by the owning ledger transaction; serials are never reallocated. */
    public function deliverInTransaction(string $account,string $kind,string $binary,?string $character=null,int $number=0,?int $exactSlot=null):int
    {
        $this->assertEnabled();$this->lockAccount($account);
        $item=$this->codec->decode($binary);if($item===null)throw new \DomainException('Cannot deliver an empty item.');
        $resolvedKind=$this->resolveContainerKind($kind,$number);
        $container=$this->adapter->storage($resolvedKind);$snapshot=$container->read($account,$character,$number,true);$this->vault($snapshot);
        $grid=$this->accessibleGrid($resolvedKind,$account,$number);$added=$exactSlot===null?$grid->add($snapshot['binary'],$item):$grid->addAt($snapshot['binary'],$item,$exactSlot);
        $this->adapter->online()->assertOffline($account,true);
        $container->compareAndSwap($account,$snapshot['binary'],$added['binary'],$character,$number);
        return $added['slot'];
    }
    /**
     * Prove both outcome paths fit before a Workshop roll. Success reserves conservative
     * per-pool rectangles; selected outputs later use those exact anchors from the outbox.
     */
    public function planWorkshopInTransaction(string $account,array $plan,array $sourceSlots,int $vaultNumber=0):array
    {
        if(!$this->adapter->connection()->inTransaction())throw new \LogicException('Workshop capacity requires the owning transaction.');
        $this->assertEnabled();$this->lockAccount($account);
        $pending=$this->escrow()->hasQueuedWarehouseItemsForUpdate($account);
        if($pending)throw new \DomainException('Receive your queued warehouse items before starting another Workshop mix.');
        $resolvedKind=$this->resolveContainerKind('warehouse',$vaultNumber);
        $snapshot=$this->adapter->storage($resolvedKind)->read($account,null,$vaultNumber,true);$this->vault($snapshot);$grid=$this->accessibleGrid($resolvedKind,$account,$vaultNumber);$map=$grid->inspect($snapshot['binary']);
        $ingredients=$plan['ingredients'];$matched=$plan['matched'];$failureBinary=$snapshot['binary'];$successBinary=$snapshot['binary'];$failure=[];$returns=[];
        if(count($sourceSlots)!==count($ingredients)||count(array_unique($sourceSlots,SORT_REGULAR))!==count($sourceSlots))throw new \DomainException('Workshop ingredients require distinct original warehouse slots.');
        foreach($ingredients as $index=>$item){
            $slot=$sourceSlots[$index]??null;if(!is_int($slot))throw new \DomainException('The Workshop source slot is invalid.');
            if(!isset($matched[$index])||$matched[$index]['behavior']!=='BURN'){
                $definition=$this->catalog->item($item['group'],$item['index']);if(!$definition)throw new \DomainException('A Workshop return is absent from the active catalog.');
                // Original level bounds cover every possible KEEP/downgrade return without rolling.
                // Native durability is preserved by the same exemption as escrow delivery validation.
                unset($definition['max_durability']);ItemValidator::validate($item,$this->adapter->capabilities(),$definition);
                $failureBinary=$grid->addAt($failureBinary,$item,$slot)['binary'];$failure[$index]=$slot;
            }
            if(!isset($matched[$index])){$successBinary=$grid->addAt($successBinary,$item,$slot)['binary'];$returns[$index]=$slot;}
        }
        $occupancy=$grid->inspect($successBinary)['occupancy'];$poolSlots=[];
        $boundary=$grid->boundaryRow();
        foreach($plan['pools'] as $pool=>$options){
            $width=0;$height=0;$quantity=0;
            foreach($options as $option){
                if(isset($option['rules']['currency']))continue;$item=$option['planned_item'];$definition=$this->catalog->item($item['group'],$item['index']);
                if(!$definition)throw new \DomainException('A Workshop output is absent from the active catalog.');
                $grid->validateDimensions($definition['width'],$definition['height']);$width=max($width,$definition['width']);$height=max($height,$definition['height']);$quantity=max($quantity,$option['rules']['quantity']);
            }
            $poolSlots[$pool]=[];
            for($i=0;$i<$quantity;$i++){
                $found=null;
                for($y=0;$y<=$map['height']-$height&&$found===null;$y++)for($x=0;$x<=$map['width']-$width;$x++){
                    if($boundary!==null&&$y<$boundary&&$y+$height>$boundary)continue;
                    $free=true;for($dy=0;$dy<$height&&$free;$dy++)for($dx=0;$dx<$width;$dx++)if($occupancy[$y+$dy][$x+$dx]!==null){$free=false;break;}
                    if(!$free)continue;$found=$map['offset']+$y*$map['width']+$x;
                    for($dy=0;$dy<$height;$dy++)for($dx=0;$dx<$width;$dx++)$occupancy[$y+$dy][$x+$dx]=$found;
                    break;
                }
                if($found===null)throw new \DomainException('Your warehouse needs more free space for every possible Workshop result.');
                $poolSlots[$pool][]=$found;
            }
        }
        return ['success'=>['pools'=>$poolSlots,'returns'=>$returns],'failure'=>$failure];
    }
    public function restore(int $reservation,string $account,string $module,string $actor,string $ip):array
    {
        $this->assertEnabled();
        return $this->adapter->connection()->transaction(function()use($reservation,$account,$module,$actor,$ip):array{
            $this->lockAccount($account);
            $row=$this->escrow()->findOwnedForUpdate($reservation,$account,$module);
            if(!$row)throw new \DomainException('The reservation is missing or belongs to another operation.');
            $binary=hex2bin($row['binary_hex']);if($binary===false)throw new \RuntimeException('Stored reservation data is invalid.');
            $slot=$this->deliverInTransaction($account,strtolower($row['source_type']),$binary,$row['character_name'],(int)$row['vault_number']);
            $this->escrow()->deleteOwned($reservation,$account,$module);
            Audit::record($this->adapter->connection(),$this->schema,$actor,$ip,'ITEM_RESTORE','reservation:'.$reservation,[],['slot'=>$slot]);return ['slot'=>$slot];
        });
    }
    private function escrow():EscrowRepository
    {
        return new EscrowRepository($this->adapter->connection(),$this->schema);
    }
    private function resolveContainerKind(string $kind,int $number):string
    {
        if($kind==='warehouse'&&$number>0&&!empty($this->adapter->mapping()['mappings']['ext_warehouse']['enabled'])){
            return 'ext_warehouse';
        }
        return $kind;
    }
    private function vault(array $snapshot):void{if(!empty($snapshot['locked']))throw new \DomainException('Unlock the vault in game before using Core storage.');}
    public static function containerKey(string $kind,?string $character,int $number):string
    {
        if(!in_array($kind,['inventory','warehouse','ext_warehouse'],true)||$number<0||$number>1000)throw new \DomainException('Invalid storage container.');
        if($kind==='inventory'){if($character===null)throw new \DomainException('Choose an owned character.');Sql::text($character,10,'character');return 'character:'.strtoupper($character);}
        if($character!==null)throw new \DomainException('Account vaults do not take a character identity.');
        return ($kind==='warehouse'&&$number===0)?'warehouse':'vault:'.$number;
    }
}
