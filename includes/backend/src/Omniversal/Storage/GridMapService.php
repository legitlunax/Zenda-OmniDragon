<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Storage;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/** Pure storage planning. The owning repository must lock and CAS the complete original blob. */
final class GridMapService
{
    private int $width;private int $height;private int $offset;private int $itemBytes;private int $slots;
    private ?int $boundaryRow;
    private ItemCodecInterface $codec;private $catalog;
    /**
     * @param int $slots Total cells in the container. A vendor container may keep
     *        trailing reserved cells past the addressable grid; they are preserved
     *        byte for byte and never receive an item.
     * @param int|null $boundaryRow The row that separates the normal region from
     *        the extension region. An item may not cross it, because native
     *        placement across that boundary is not established.
     */
    public function __construct(int $width,int $height,int $offset,int $itemBytes,ItemCodecInterface $codec,callable $catalog,?int $slots=null,?int $boundaryRow=null)
    {
        $slots=$slots??($offset+$width*$height);
        if($width<1||$width>16||$height<1||$height>60||$offset<0||$offset>64||$itemBytes!==$codec->byteSize()||$slots<$offset+$width*$height)throw new \DomainException('Invalid storage grid layout.');
        if($boundaryRow!==null&&($boundaryRow<1||$boundaryRow>$height))throw new \DomainException('Invalid storage grid boundary.');
        $this->width=$width;$this->height=$height;$this->offset=$offset;$this->itemBytes=$itemBytes;$this->slots=$slots;$this->boundaryRow=$boundaryRow;$this->codec=$codec;$this->catalog=$catalog;
    }
    public function byteLength():int{return $this->slots*$this->itemBytes;}
    /** The row that separates the normal region from the extension region, when there is one. */
    public function boundaryRow():?int{return $this->boundaryRow;}
    /** Cells the addressable grid covers; the remaining cells are reserved. */
    public function gridCells():int{return $this->offset+$this->width*$this->height;}
    public function validateDimensions(int $width,int $height):void
    {
        if($width<1||$height<1||$width>$this->width||$height>$this->height)throw new \DomainException('The item dimensions do not fit this storage grid.');
    }
    private function definition(array $item):array
    {
        if(!isset($item['group'],$item['index'])||!is_int($item['group'])||!is_int($item['index']))throw new \DomainException('The item layout is opaque and cannot be placed.');
        $definition=($this->catalog)($item['group'],$item['index']);
        if(!is_array($definition)||!isset($definition['width'],$definition['height'])||!is_int($definition['width'])||!is_int($definition['height']))throw new \DomainException('A verified catalog dimension is required for every stored item.');
        $this->validateDimensions($definition['width'],$definition['height']);return $definition;
    }
    public function inspect(string $binary):array
    {
        if(strlen($binary)!==$this->byteLength())throw new \DomainException('The storage blob is truncated or has an unsupported layout.');
        $occupancy=array_fill(0,$this->height,array_fill(0,$this->width,null));$anchors=[];$equipment=[];
        for($slot=0,$count=$this->offset+$this->width*$this->height;$slot<$count;$slot++){
            $item=$this->codec->decode(substr($binary,$slot*$this->itemBytes,$this->itemBytes));if($item===null)continue;
            $definition=$this->definition($item);
            if($slot<$this->offset){$equipment[$slot]=$item;continue;}
            $body=$slot-$this->offset;$x=$body%$this->width;$y=intdiv($body,$this->width);
            if($x+$definition['width']>$this->width||$y+$definition['height']>$this->height)throw new \DomainException('A stored item crosses its storage boundary.');
            for($dy=0;$dy<$definition['height'];$dy++)for($dx=0;$dx<$definition['width'];$dx++){
                if($occupancy[$y+$dy][$x+$dx]!==null)throw new \DomainException('Stored items overlap.');
                $occupancy[$y+$dy][$x+$dx]=$slot;
            }
            $anchors[$slot]=['item'=>$item,'width'=>$definition['width'],'height'=>$definition['height'],'x'=>$x,'y'=>$y];
        }
        return ['occupancy'=>$occupancy,'anchors'=>$anchors,'equipment'=>$equipment,'width'=>$this->width,'height'=>$this->height,'offset'=>$this->offset];
    }
    private function find(array $map,int $width,int $height):?int
    {
        $this->validateDimensions($width,$height);
        for($y=0;$y<=$this->height-$height;$y++)for($x=0;$x<=$this->width-$width;$x++){
            if($this->crossesBoundary($y,$height))continue;
            $free=true;for($dy=0;$dy<$height&&$free;$dy++)for($dx=0;$dx<$width;$dx++)if($map['occupancy'][$y+$dy][$x+$dx]!==null){$free=false;break;}
            if($free)return $this->offset+$y*$this->width+$x;
        }
        return null;
    }
    /**
     * Whether a footprint would cross the boundary between the normal region
     * and the extension region.
     *
     * The two regions are separate areas. Native placement across the
     * boundary is not established, so this platform does not place an item
     * across it.
     */
    private function crossesBoundary(int $row,int $height):bool
    {
        if($this->boundaryRow===null)return false;
        return $row<$this->boundaryRow&&$row+$height>$this->boundaryRow;
    }
    public function findAvailableSlot(string $binary,int $width,int $height):?int{return $this->find($this->inspect($binary),$width,$height);}
    public function add(string $binary,array $item):array
    {
        $map=$this->inspect($binary);$encoded=$this->codec->encode($item);$decoded=$this->codec->decode($encoded);
        if($decoded===null)throw new \DomainException('Cannot place an empty item.');$definition=$this->definition($decoded);
        $slot=$this->find($map,$definition['width'],$definition['height']);if($slot===null)throw new \DomainException('The storage grid is full.');
        $next=substr_replace($binary,$encoded,$slot*$this->itemBytes,$this->itemBytes);$this->inspect($next);
        return ['binary'=>$next,'slot'=>$slot,'item'=>$decoded];
    }
    /** Place a frozen delivery only at its preflighted bag anchor; never overwrite occupied cells. */
    public function addAt(string $binary,array $item,int $slot):array
    {
        $map=$this->inspect($binary);$encoded=$this->codec->encode($item);$decoded=$this->codec->decode($encoded);
        if($decoded===null)throw new \DomainException('Cannot place an empty item.');$definition=$this->definition($decoded);
        if($slot<$this->offset||$slot>=$this->offset+$this->width*$this->height)throw new \DomainException('Invalid fixed delivery slot.');
        $body=$slot-$this->offset;$x=$body%$this->width;$y=intdiv($body,$this->width);
        if($x+$definition['width']>$this->width||$y+$definition['height']>$this->height)throw new \DomainException('The fixed delivery slot does not fit this item.');
        if($this->crossesBoundary($y,$definition['height']))throw new \DomainException('An item may not cross the boundary between the warehouse and its extension.');
        for($dy=0;$dy<$definition['height'];$dy++)for($dx=0;$dx<$definition['width'];$dx++)if($map['occupancy'][$y+$dy][$x+$dx]!==null)throw new \DomainException('The reserved delivery space is occupied.');
        $next=substr_replace($binary,$encoded,$slot*$this->itemBytes,$this->itemBytes);$this->inspect($next);
        return ['binary'=>$next,'slot'=>$slot,'item'=>$decoded];
    }
    public function remove(string $binary,int $slot):array
    {
        $map=$this->inspect($binary);if(!isset($map['anchors'][$slot]))throw new \DomainException('Only a bag item anchor may be removed.');
        $next=substr_replace($binary,str_repeat(chr(255),$this->itemBytes),$slot*$this->itemBytes,$this->itemBytes);
        return ['binary'=>$next,'slot'=>$slot,'item'=>$map['anchors'][$slot]['item']];
    }
}
