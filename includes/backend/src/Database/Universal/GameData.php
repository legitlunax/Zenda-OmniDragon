<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Ownership-scoped module API over the reviewed binary storage engine. */
final class GameData implements GameDataInterface
{
    private UniversalStorageEngine $storage;
    public function __construct(UniversalStorageEngine $storage) { $this->storage=$storage; }
    public static function container(string $account, array $container): array
    {
        if (trim($account)==='' || strlen($account)>50 || preg_match('/[\x00-\x1f\x7f]/',$account)) throw new \InvalidArgumentException('A valid storage account is required.');
        if (array_diff(array_keys($container),['type','character','vault_id'])) throw new \InvalidArgumentException('Only logical container descriptors are accepted.');
        $type=$container['type']??null;
        if (!in_array($type,['inventory','equipment','warehouse','ext_warehouse'],true)) throw new \InvalidArgumentException('Unsupported logical storage container.');
        if (in_array($type,['inventory','equipment'],true)) {
            if (!is_string($container['character']??null) || trim($container['character'])==='' || isset($container['vault_id'])) throw new \InvalidArgumentException('Choose an owned character container.');
        } elseif (isset($container['character'])) throw new \InvalidArgumentException('Warehouses do not take a character identity.');
        if ($type==='ext_warehouse') {
            if (!is_int($container['vault_id']??null) || $container['vault_id']<1) throw new \InvalidArgumentException('Choose a positive extended vault number.');
        } elseif (isset($container['vault_id'])) throw new \InvalidArgumentException('Only extended warehouses take a vault number.');
        $container['account']=$account;
        return $container;
    }
    public static function dimensions(array $dimensions, callable $resolver): callable
    {
        $validate=static function(array $value):array {
            if (!is_int($value['w']??null)||!is_int($value['h']??null)||$value['w']<1||$value['w']>8||$value['h']<1||$value['h']>15) throw new \DomainException('Reviewed item dimensions are required.');
            return $value;
        };
        $validate($dimensions);
        return static function(array $item)use($validate,$resolver):array {
            $value=$resolver($item);
            if (!is_array($value)) throw new \DomainException('Item dimensions are unavailable.');
            return $validate($value);
        };
    }
    public function inventory(string $account, string $character): ?array
    {
        self::container($account,['type'=>'inventory','character'=>$character]);
        return $this->storage->getCharacterInventory($character,$account);
    }
    public function warehouse(string $account, int $vault = 0): ?array
    {
        if ($vault<0) throw new \InvalidArgumentException('Invalid warehouse number.');
        self::container($account,$vault===0?['type'=>'warehouse']:['type'=>'ext_warehouse','vault_id'=>$vault]);
        return $vault===0?$this->storage->getAccountWarehouse($account):$this->storage->getExtendedWarehouse($account,$vault);
    }
    public function item(string $account, array $container, int $slot): ?array
    { return $this->storage->readItem(self::container($account,$container),$slot); }
    public function transaction(string $account, callable $operation)
    { return $this->storage->gameDataTransaction($account,$operation); }
    public function addItem(string $account, array $target, $item, ?int $slot, array $dimensions, callable $dimensionResolver): array
    { return $this->transaction($account,static function(GameDataWriterInterface $tx)use($target,$item,$slot,$dimensions,$dimensionResolver):array{return $tx->addItem($target,$item,$slot,$dimensions,$dimensionResolver);}); }
    public function removeItem(string $account, array $source, int $slot, string $expectedSerial): array
    { return $this->transaction($account,static function(GameDataWriterInterface $tx)use($source,$slot,$expectedSerial):array{return $tx->removeItem($source,$slot,$expectedSerial);}); }
    public function moveItem(string $account, array $source, int $slot, array $target, ?int $targetSlot, array $dimensions, callable $dimensionResolver): array
    { return $this->transaction($account,static function(GameDataWriterInterface $tx)use($source,$slot,$target,$targetSlot,$dimensions,$dimensionResolver):array{return $tx->moveItem($source,$slot,$target,$targetSlot,$dimensions,$dimensionResolver);}); }
}