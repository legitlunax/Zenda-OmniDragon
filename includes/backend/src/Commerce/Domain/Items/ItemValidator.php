<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

final class ItemValidator
{
    public static function validate(array $item,array $capabilities,?array $definition=null):array
    {
        $item=ItemFields::normalize($item,(int)($capabilities['max_item_index']??511),(int)($capabilities['max_item_level']??15),(int)($capabilities['serial_bytes']??4));
        $supported=$capabilities['supported_options']??['skill','luck','additional','excellent','ancient','harmony','option380','sockets'];
        if(!is_array($supported))throw new \DomainException('The item option capabilities are invalid.');
        foreach(['skill','luck','additional','excellent','ancient','harmony','option380','sockets'] as $key){
            $used=$key==='sockets'?($item[$key]!==[]&&$item[$key]!==array_fill(0,5,255)):(bool)$item[$key];
            if($used&&!in_array($key,$supported,true))throw new \DomainException('The selected emulator does not support this item option.');
        }
        if($definition!==null){
            if((int)($definition['group']??$definition['item_group']??-1)!==$item['group'] || (int)($definition['index']??$definition['item_index']??-1)!==$item['index'])throw new \DomainException('The item does not match its catalog definition.');
            if(isset($definition['max_level'])&&$item['level']>(int)$definition['max_level'])throw new \DomainException('The catalog item level limit was exceeded.');
            if(isset($definition['max_durability'])&&$item['durability']>(int)$definition['max_durability'])throw new \DomainException('The catalog durability limit was exceeded.');
        }
        return $item;
    }
    /**
     * The rules a catalogue product's own item must satisfy.
     *
     * A product states the item it sells, so the level limit of the item's
     * own catalogue entry gates it: an item may not be given a level above
     * the level that entry allows. The durability limit does not gate it,
     * because a product states the durability it wants and a native
     * durability belongs to an item that already exists. The paths that
     * preserve such a durability are exempt for the same reason.
     *
     * The delivery path and the catalogue preview both call this, so the
     * operator and the buyer are told the same thing about the same item.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed> $capabilities
     * @param array<string,mixed> $definition
     * @return array<string,mixed>
     */
    public static function validateProductItem(array $item,array $capabilities,array $definition):array
    {
        unset($definition['max_durability']);
        return self::validate($item,$capabilities,$definition);
    }
    public static function classEligible(array $definition,int $class):bool
    {
        $families=[0=>[0,1],1=>[0,2],2=>[0,3],3=>[0,4],16=>[1,1],17=>[1,2],18=>[1,3],19=>[1,4],32=>[2,1],33=>[2,2],34=>[2,3],35=>[2,4],48=>[3,1],50=>[3,3],51=>[3,4],64=>[4,1],66=>[4,3],67=>[4,4],80=>[5,1],81=>[5,2],82=>[5,3],83=>[5,4],96=>[6,1],98=>[6,3],99=>[6,4]];
        if(!isset($families[$class]))return false;
        [$family,$rank]=$families[$class];$flags=$definition['class_flags']??[];
        if(is_string($flags))$flags=json_decode($flags,true);
        $required=$flags[$family]??0;
        return is_int($required)&&$required>0&&$required<=$rank;
    }
}
