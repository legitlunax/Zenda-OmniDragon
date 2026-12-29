<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/** Stock Kayito: 16 groups of 32, 32-bit serial, and no modern option fields. */
final class Hex10ByteCodec implements ItemCodecInterface
{
    public function byteSize():int { return 10; }
    public function encode(array $item):string
    {
        $item=ItemFields::normalize($item,31,11); ItemFields::noModernOptions($item);
        $number=$item['group']*32+$item['index'];
        $options=($item['level']<<3)|($item['skill']?128:0)|($item['luck']?4:0)|($item['additional']&3);
        $excellent=$item['excellent']|(($item['additional']&4)<<4)|(($number&256)>>1);
        $groupByte=$item['group'];
        if(isset($item['raw'])){
            $original=$this->decode($item['raw']);
            // Some native starter items omit the redundant low group nibble. Preserve that
            // known native representation, while rebuilding every mutable item property.
            if($original!==null&&$original['group']===$item['group'])$groupByte=ord($item['raw'][9]);
        }
        return chr($number&255).chr($options).chr($item['durability']).ItemFields::decimalToBytes($item['serial'],4)
            .chr($excellent).chr(0).chr($groupByte);
    }
    public function decode(string $binary):?array
    {
        $b=ItemFields::bytes($binary,10);
        if($binary===str_repeat(chr(255),10) || ($b[0]===255 && ($b[7]&128)!==0 && ($b[9]&240)===240))return null;
        $number=$b[0]+(($b[7]&128)<<1); $group=intdiv($number,32);
        if($b[8]!==0 || ($b[9]!==0 && $b[9]!==$group) || (($b[1]>>3)&15)>11)throw new \DomainException('Unsupported native item extensions or level.');
        return ['group'=>$group,'index'=>$number%32,'level'=>($b[1]>>3)&15,'durability'=>$b[2],
            'serial'=>ItemFields::bytesToDecimal(substr($binary,3,4)),'skill'=>($b[1]&128)!==0,'luck'=>($b[1]&4)!==0,
            'additional'=>($b[1]&3)+(($b[7]&64)>>4),'excellent'=>$b[7]&63,'ancient'=>0,'harmony'=>0,
            'option380'=>false,'sockets'=>[],'raw'=>$binary];
    }
}
