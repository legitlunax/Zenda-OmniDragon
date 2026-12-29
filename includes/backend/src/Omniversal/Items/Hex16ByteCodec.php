<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/** Conventional MuEMU 16-byte layout; width alone never proves server compatibility. */
final class Hex16ByteCodec implements ItemCodecInterface
{
    private bool $strict97k;
    public function __construct(bool $strict97k=false){$this->strict97k=$strict97k;}
    public function byteSize():int{return 16;}
    public function encode(array $item):string
    {
        $item=ItemFields::normalize($item,$this->strict97k?31:511,$this->strict97k?11:15);
        if(isset($item['raw']))$this->decode($item['raw']);
        if($this->strict97k)ItemFields::noModernOptions($item);
        $options=($item['level']<<3)|($item['skill']?128:0)|($item['luck']?4:0)|($item['additional']&3);
        $excellent=$item['excellent']|(($item['additional']&4)<<4)|(($item['index']&256)>>1);
        $sockets=$item['sockets']===[]?array_fill(0,5,255):$item['sockets'];
        return chr($item['index']&255).chr($options).chr($item['durability']).ItemFields::decimalToBytes($item['serial'],4)
            .chr($excellent).chr($item['ancient']).chr(($item['group']<<4)|($item['option380']?8:0))
            .chr($item['harmony']).pack('C*',...$sockets);
    }
    public function decode(string $binary):?array
    {
        $b=ItemFields::bytes($binary,16); if($binary===str_repeat(chr(255),16))return null;
        if(($b[9]&7)!==0)throw new \DomainException('Unsupported reserved item bits.');
        $item=['group'=>$b[9]>>4,'index'=>$b[0]+(($b[7]&128)<<1),'level'=>($b[1]>>3)&15,'durability'=>$b[2],
            'serial'=>ItemFields::bytesToDecimal(substr($binary,3,4)),'skill'=>($b[1]&128)!==0,'luck'=>($b[1]&4)!==0,
            'additional'=>($b[1]&3)+(($b[7]&64)>>4),'excellent'=>$b[7]&63,'ancient'=>$b[8],'harmony'=>$b[10],
            'option380'=>($b[9]&8)!==0,'sockets'=>array_slice($b,11,5),'raw'=>$binary];
        ItemFields::normalize($item,$this->strict97k?31:511,$this->strict97k?11:15);
        if($this->strict97k)ItemFields::noModernOptions($item);
        return $item;
    }
}
