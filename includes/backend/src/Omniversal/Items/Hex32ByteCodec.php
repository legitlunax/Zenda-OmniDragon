<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/** Unknown 32-byte vendor formats are opaque. Only reviewed deployment layouts can write. */
final class Hex32ByteCodec implements ItemCodecInterface
{
    private ?array $layout;
    public function __construct(?array $layout=null)
    {
        if($layout!==null){
            // This is an authored deployment contract, never a user-supplied JSON verification flag.
            $validIds = ['muemu16-serial64-tailff-v1', 'mudevs-s21-32byte-v1', 'modern32-serial64-tailff-v1'];
            $id = (string)($layout['id'] ?? '');
            if(!in_array($id, $validIds, true) || ($layout['verified_by_deployment']??false)!==true
                || !is_string($layout['evidence']??null) || trim($layout['evidence'])==='')throw new \DomainException('An evidenced deployment layout is required for extended item encoding.');
        }
        $this->layout=$layout;
    }
    public function byteSize():int{return 32;}
    public function writable():bool{return $this->layout!==null;}
    public function encode(array $item):string
    {
        if(!$this->writable())throw new \DomainException('The extended vendor layout is unverified and read-only.');
        $item=ItemFields::normalize($item,511,15,8);if(isset($item['raw']))$this->decode($item['raw']);$serial=ItemFields::decimalToBytes($item['serial'],8);
        $base=$item; $base['serial']=ItemFields::bytesToDecimal(substr($serial,0,4)); unset($base['raw']);
        return (new Hex16ByteCodec())->encode($base).substr($serial,4,4).str_repeat(chr(255),12);
    }
    public function decode(string $binary):?array
    {
        ItemFields::bytes($binary,32); if($binary===str_repeat(chr(255),32))return null;
        if(!$this->writable())return ['opaque'=>true,'raw'=>$binary];
        // These reviewed writers emit a fixed FF tail. Accepting unknown bytes
        // here would silently discard vendor state on the next encode.
        if(substr($binary,20,12)!==str_repeat(chr(255),12))throw new \DomainException('The extended item tail does not match its reviewed layout.');
        $item=(new Hex16ByteCodec())->decode(substr($binary,0,16));
        if($item===null)throw new \DomainException('An occupied extended item has an empty base.');
        $item['serial']=ItemFields::bytesToDecimal(substr($binary,3,4).substr($binary,16,4)); $item['raw']=$binary;
        return $item;
    }
}
