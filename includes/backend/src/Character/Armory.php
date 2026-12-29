<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\ItemCodecFramework;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Api\ItemGateway;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/** One read-only decoder/presenter for live profiles and immutable sale snapshots. */
final class Armory
{
    private ItemCodecFramework $codecs;
    private ItemTooltipService $tooltips;
    private ?ItemGateway $items;
    public function __construct(ItemTooltipService $tooltips,?ItemCodecFramework $codecs=null,?ItemGateway $items=null)
    {
        $this->tooltips=$tooltips;$this->codecs=$codecs??new ItemCodecFramework();$this->items=$items;
    }
    /** Public equipment reads use CommerceCore's configured codec, not registry boot order.
     * Bag validation remains mandatory for sales but cannot hide valid public equipment.
     */
    public function decodeEquipment(string $hex,ItemCodecInterface $codec,array $layout):array
    {
        $hex=InventorySnapshot::normalizeHex($hex);$bytes=$codec->byteSize();
        $offset=$layout['offset']??null;
        if($bytes<1||!is_int($offset)||$offset<12||$offset>64||strlen($hex)<$offset*$bytes*2||(isset($layout['item_bytes'])&&(int)$layout['item_bytes']!==$bytes))throw new \DomainException('Equipment layout is unavailable.');
        $items=[];
        for($slot=0;$slot<$offset;$slot++){
            $raw=hex2bin(substr($hex,$slot*$bytes*2,$bytes*2));
            $props=$codec->decode($raw);
            if($props===null)continue;
            $payload=$this->payload($props);
            $items[$slot]=['payload'=>$payload,'level'=>(int)$props['level'],'excellent'=>!empty($props['excellent']),'ancient'=>!empty($props['ancient']),'width'=>(int)$payload['dimensions']['width'],'height'=>(int)$payload['dimensions']['height']];
        }
        return ['items'=>$items,'offset'=>$offset,'count'=>$offset,'width'=>8,'height'=>0,'labels'=>$this->codecs->describeEquipmentSlots($offset)];
    }
    private function payload(array $props):array
    {
        // Only canonical item properties cross the CommerceCore gateway. Neither
        // raw bytes nor the real serial may reach a public tooltip or payload.
        $props=array_intersect_key($props,array_flip(['group','index','level','durability','skill','luck','additional','excellent','ancient','harmony','option380','sockets']));
        $props['serial']='0';
        $payload=$this->items?$this->items->tooltip($props):$this->tooltips->buildPayload($props);
        unset($payload['serial']);
        return $payload;
    }
    public static function commerceMetadata(array $settings):array
    {
        $layout=$settings['mappings']['character']??[];
        $codec=$settings['codec']??'';
        $bytes=ItemCodecFramework::byteWidthForCodec($codec);
        if(($settings['item_bytes']??null)!==$bytes)throw new \DomainException('Inventory codec does not match the configured item size.');
        foreach(['offset','width','height','slots'] as $key)if(!isset($layout[$key])||!is_int($layout[$key]))throw new \DomainException('Snapshot geometry is unavailable in CommerceCore settings.');
        if($layout['offset']<12||$layout['offset']>64||$layout['width']!==8||$layout['height']<1||$layout['slots']<1||$layout['slots']>1024)throw new \DomainException('Snapshot geometry is invalid in CommerceCore settings.');
        return ['version'=>1,'format'=>['codec'=>$codec,'layout_id'=>$settings['codec_layout']['id']??null],
            'geometry'=>['offset'=>$layout['offset']??null,'width'=>$layout['width']??null,'height'=>$layout['height']??null,'slots'=>$layout['slots']??null,'item_bytes'=>$bytes],'stats'=>[]];
    }
    public static function runtimeMetadata(array $adapter=[]):array
    {
        $registry=CapabilityRegistry::active();
        // An activated draft owns the item codec and the binary cell width.
        // The native Kayito family is a decoder choice, not a second format
        // authority: it may only be used when it agrees with the published
        // contract, and it never overrides one that disagrees.
        $published=PublishedAuthority::itemFormat();
        if(PublishedAuthority::isDraft()&&$published!==null){
            $bytes=(int)($published['item_bytes']??0);
            $codec=(string)($published['codec_family']??'');
            if(($adapter['inventory_format']??'')==='kayito97k'){
                // The native decoder family only understands ten byte cells.
                if($bytes!==10||$codec!=='kayito97k-10')throw new \DomainException('The published item format does not match the native inventory decoder.');
                return ['version'=>1,'format'=>['codec'=>$codec,'layout_id'=>$published['layout_id']??null],'geometry'=>['offset'=>12,'width'=>8,'height'=>8,'column_bytes'=>760],'stats'=>[]];
            }
            if(!$registry)throw new \DomainException('Inventory format has not been verified for this server.');
            return ['version'=>1,'format'=>$registry->itemFormat(),'geometry'=>$registry->storageReadiness('inventory'),'stats'=>[]];
        }
        if(($adapter['inventory_format']??'')==='kayito97k')return ['version'=>1,'format'=>['codec'=>'kayito97k-10','layout_id'=>null],'geometry'=>['offset'=>12,'width'=>8,'height'=>8,'column_bytes'=>760],'stats'=>[]];
        if(!$registry)throw new \DomainException('Inventory format has not been verified for this server.');
        return ['version'=>1,'format'=>$registry->itemFormat(),'geometry'=>$registry->storageReadiness('inventory'),'stats'=>[]];
    }
    public function decode(string $hex,array $metadata):array
    {
        $hex=InventorySnapshot::normalizeHex($hex);
        $format=$metadata['format']??[];$geometry=$metadata['geometry']??[];
        $codec=$format['codec']??$format['codec_family']??'';
        if(!is_string($codec)||$codec==='')throw new \DomainException('Inventory codec is unavailable.');
        $bytes=ItemCodecFramework::byteWidthForCodec($codec);
        $offset=$geometry['offset']??null;$width=$geometry['width']??null;
        if(!is_int($offset)||$offset<12||$offset>64||$width!==8||strlen($hex)%($bytes*2)!==0)throw new \DomainException('Inventory geometry is not verified.');
        $physicalCount=intdiv(strlen($hex),$bytes*2);
        $count=self::snapshotSlots($hex,$geometry,$bytes,$physicalCount,$offset);
        $items=[];$occupied=[];
        foreach(str_split($hex,$bytes*2) as $slot=>$raw){
            $props=$this->codecs->decodeItem($raw,$codec,$format['layout_id']??null);
            if($props===null)continue;
            if(!empty($props['opaque']))throw new \DomainException('Inventory item format is unverified.');
            // Serial/raw bytes stay server-side; the tooltip needs presentation properties only.
            unset($props['serial'],$props['raw'],$props['raw_hex']);
            $payload=$this->payload($props);
            $w=(int)$payload['dimensions']['width'];$h=(int)$payload['dimensions']['height'];
            if($slot>=$offset){
                $cell=$slot-$offset;$x=$cell%$width;$y=intdiv($cell,$width);
                if($w<1||$h<1||$x+$w>$width||$y+$h>intdiv($count-$offset,$width))throw new \DomainException('Inventory item dimensions exceed the bag.');
                for($dy=0;$dy<$h;$dy++)for($dx=0;$dx<$w;$dx++){
                    $position=($y+$dy)*$width+$x+$dx;
                    if(isset($occupied[$position]))throw new \DomainException('Inventory contains overlapping items.');
                    $occupied[$position]=true;
                }
            }
            $items[$slot]=['payload'=>$payload,'level'=>(int)$props['level'],'excellent'=>!empty($props['excellent']),'ancient'=>!empty($props['ancient']),'width'=>$w,'height'=>$h];
        }
        return ['items'=>$items,'offset'=>$offset,'count'=>$count,'width'=>$width,'height'=>intdiv($count-$offset,$width),'labels'=>$this->codecs->describeEquipmentSlots($offset)];
    }
    public static function validateSnapshot(string $hex,array $metadata):void
    {
        $hex=InventorySnapshot::normalizeHex($hex);$framework=new ItemCodecFramework();
        $format=$metadata['format']??[];$geometry=$metadata['geometry']??[];
        $codec=$format['codec']??$format['codec_family']??'';$bytes=ItemCodecFramework::byteWidthForCodec($codec);
        $offset=$geometry['offset']??null;$width=$geometry['width']??null;
        if(!is_int($offset)||$offset<12||$offset>64||$width!==8||strlen($hex)%($bytes*2)!==0)throw new \DomainException('Snapshot geometry is unavailable.');
        $count=intdiv(strlen($hex),$bytes*2);
        self::snapshotSlots($hex,$geometry,$bytes,$count,$offset);
        foreach(str_split($hex,$bytes*2) as $slot){
            $item=$framework->decodeItem($slot,$codec,$format['layout_id']??null);
            if(!empty($item['opaque']))throw new \DomainException('Inventory item format is unverified.');
        }
    }
    /** Only explicitly configured trailing reserved cells may sit outside the bag. */
    private static function snapshotSlots(string $hex,array $geometry,int $bytes,int $count,int $offset):int
    {
        if($count<=$offset||$count>1024)throw new \DomainException('Snapshot does not match the inventory layout.');
        if(isset($geometry['slots'])&&$geometry['slots']!==$count)throw new \DomainException('Snapshot does not match the configured inventory size.');
        if(isset($geometry['slots'],$geometry['height'])){
            $height=$geometry['height'];
            if(!is_int($height)||$height<1)throw new \DomainException('Snapshot bag height is unavailable.');
            $usable=$offset+8*$height;$reserved=$count-$usable;
            if($reserved<0||$reserved>7||($reserved>0&&substr($hex,$usable*$bytes*2)!==str_repeat('FF',$reserved*$bytes)))throw new \DomainException('Snapshot reserved cells do not match the inventory layout.');
            return $usable;
        }
        if(($count-$offset)%8!==0)throw new \DomainException('Snapshot does not match the inventory layout.');
        return $count;
    }
    private static function esc($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    public function slot(?array $item,string $label,string $extra=''):string
    {
        $class='armory-slot '.$extra;
        if(!$item)return '<div class="'.self::esc($class).' is-empty" aria-label="'.self::esc($label.': empty').'"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><small>'.self::esc($label).'</small></div>';
        $class.=$item['ancient']?' is-ancient':($item['excellent']?' is-excellent':'');
        if($item['level']>=13)$class.=' is-high-level';
        $payload=$item['payload'];$asset=$payload['image_asset']??[];$image=$asset['url']??$payload['image']??'';
        $fallback=' data-commerce-image data-commerce-category="'.self::esc($asset['category_url']??'').'" data-commerce-placeholder="'.self::esc($asset['placeholder_url']??'').'"';
        return '<button type="button" class="'.self::esc($class).'" data-mu-tooltip aria-label="'.self::esc($label.': '.$payload['title_text']).'"><img src="'.self::esc($image).'"'.$fallback.' alt="'.self::esc($payload['title_text']).'" loading="lazy">'.($item['level']>0?'<b class="armory-level">+'.(int)$item['level'].'</b>':'').$payload['html'].'</button>';
    }
    public function equipment(array $view,string $portrait=''):string
    {
        $html='<div class="armory-paperdoll" aria-label="Equipped items">';
        if($portrait!=='')$html.='<img class="armory-silhouette" src="'.self::esc($portrait).'" alt="" aria-hidden="true">';
        foreach([7,2,8,9,0,3,1,5,4,6,10,11] as $slot)$html.=$this->slot($view['items'][$slot]??null,$view['labels'][$slot]??('Slot '.$slot),'armory-position-'.$slot);
        $html.='</div>';
        if($view['offset']>12){
            $html.='<section class="armory-extended" aria-label="Additional equipped items"><h3>Additional Equipment</h3><div class="armory-extended-grid">';
            for($slot=12;$slot<$view['offset'];$slot++)$html.=$this->slot($view['items'][$slot]??null,$view['labels'][$slot]??('Slot '.$slot),'armory-position-'.$slot);
            $html.='</div></section>';
        }
        return $html;
    }
    public function preview(array $view):string
    {
        $html='<div class="exchange-gear">';
        foreach([0,1,7,3,9] as $slot)$html.=$this->slot($view['items'][$slot]??null,$view['labels'][$slot]??('Slot '.$slot));
        return $html.'</div>';
    }
    public function bag(array $view):string
    {
        $html='<div class="armory-bag" style="--bag-rows:'.(int)$view['height'].'" aria-label="Included inventory">';
        for($cell=0;$cell<$view['count']-$view['offset'];$cell++)$html.='<span class="armory-bag-cell" style="grid-column:'.($cell%8+1).';grid-row:'.(intdiv($cell,8)+1).'" aria-hidden="true"></span>';
        foreach($view['items'] as $slot=>$item){
            if($slot<$view['offset'])continue;
            $cell=$slot-$view['offset'];
            $html.='<div class="armory-bag-item" style="grid-column:'.($cell%8+1).' / span '.$item['width'].';grid-row:'.(intdiv($cell,8)+1).' / span '.$item['height'].'">'.$this->slot($item,'Inventory item').'</div>';
        }
        return $html.'</div>';
    }
    public static function attributes(array $stats,int $maximum):string
    {
        $html='<section class="armory-attributes"><h2>Attributes</h2>';
        foreach(['Strength'=>'Strength','Dexterity'=>'Agility','Vitality'=>'Vitality','Energy'=>'Energy','Leadership'=>'Command'] as $key=>$label){
            if($key==='Leadership'&&(((int)($stats['Class']??0)&240)!==64))continue;
            $value=max(0,(int)($stats[$key]??0));$percent=min(100,$value/max(1,$maximum)*100);
            $html.='<div class="armory-attribute"><span>'.self::esc($label).'</span><strong>'.number_format($value).'</strong><progress max="100" value="'.$percent.'" aria-label="'.self::esc($label).'"></progress></div>';
        }
        return $html.'</section>';
    }
}
