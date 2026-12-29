<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

/** Display-only VIP benefits shared by the store and exchange. */
final class VipPerks
{
    public const MAX_PERKS=100;
    public const MAX_LENGTH=500;
    public static function fromText(string $text): array
    {
        $lines=preg_split('/\R/u',$text);
        if($lines===false)throw new \DomainException('VIP perks must use valid UTF-8 text.');
        return self::normalize($lines);
    }
    public static function normalize(array $perks): array
    {
        $result=[];
        foreach($perks as $perk){
            if(!is_string($perk)||preg_match('//u',$perk)!==1)throw new \DomainException('Each VIP perk must be valid text.');
            $perk=trim($perk);if($perk==='')continue;
            if(strlen($perk)>self::MAX_LENGTH||preg_match('/[\x00-\x1f\x7f]/u',$perk))throw new \DomainException('Each VIP perk must be a single line of up to '.self::MAX_LENGTH.' bytes.');
            if(!in_array($perk,$result,true))$result[]=$perk;
            if(count($result)>self::MAX_PERKS)throw new \DomainException('Configure up to '.self::MAX_PERKS.' VIP perks per package.');
        }
        return $result;
    }
    public static function presentation(array $product): array
    {
        $description=is_string($product['description']??null)?trim($product['description']):'';
        $legacy=[];
        // Only a complete list of bracketed groups is treated as the old perk format.
        // Ordinary descriptions, nested parentheses and partial groups stay as text.
        if($description!==''&&preg_match('/\A(?:\s*\([^()]+\)\s*)+\z/u',$description)){
            preg_match_all('/\(([^()]+)\)/u',$description,$groups);
            $legacy=self::normalize($groups[1]);$description='';
        }
        if(array_key_exists('perks',$product)){
            if(!is_array($product['perks']))throw new \DomainException('VIP perks must be a list.');
            $perks=self::normalize($product['perks']);
        }else $perks=$legacy;
        return ['description'=>$description,'perks'=>$perks];
    }
}
