<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

/** Attribute-only catalog reader: DTDs, entities, processing instructions and networking are forbidden. */
final class ItemXmlParser
{
    public function parse(string $contents,string $profile,array $mapping=[]):array
    {
        ItemTxtParser::validateText($contents);
        if(!in_array($profile,['muemu','mudevs','spkmobile','spk','custom'],true))throw new \DomainException('Unsupported XML item profile.');
        if(preg_match('/<!\s*(?:DOCTYPE|ENTITY)|<\?(?!xml(?:\s|\?>))/i',$contents))throw new \DomainException('XML entities and processing instructions are forbidden.');
        $previous=libxml_use_internal_errors(true);$document=new \DOMDocument();
        try{$loaded=$document->loadXML($contents,LIBXML_NONET|LIBXML_NOBLANKS);}finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        if(!$loaded||$document->doctype!==null)throw new \DomainException('Invalid item XML.');
        $map=array_replace(['group'=>'Section','index'=>'Index','name'=>'Name','width'=>'Width','height'=>'Height','slot'=>'Slot','max_durability'=>'Durability'],$mapping);
        foreach($map as $key=>$attribute)if(!in_array($key,['group','index','name','width','height','slot','max_durability'],true)||!is_string($attribute)||!preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/D',$attribute))throw new \DomainException('Invalid XML attribute mapping.');
        $items=[];
        $classes=['DW','DK','FE','MG','DL','SU','RF'];
        $modernClasses=['GL','RW','SL','GC','KM','LM','IK','AL','CS'];
        foreach($document->getElementsByTagName('Item') as $node){
            for($ancestor=$node->parentNode;$ancestor instanceof \DOMElement;$ancestor=$ancestor->parentNode)if($ancestor->tagName==='Item')throw new \DomainException('Nested item definitions are ambiguous.');
            $original=$document->saveXML($node);if(!is_string($original)||strlen($original)>65536)throw new \DomainException('An XML item definition is too large.');
            $raw=[];foreach($node->attributes as $attribute)$raw[$attribute->name]=$attribute->value;
            $get=static function(string $key)use($node,$map):string{
                if(!$node->hasAttribute($map[$key]))throw new \DomainException('A required XML item attribute is missing.');return $node->getAttribute($map[$key]);
            };
            $groupStr=$node->hasAttribute($map['group'])?$get('group'):($node->parentNode instanceof \DOMElement?$node->parentNode->getAttribute('Index'):'');
            $maxGroup=in_array($profile,['kayito97k','classic97d'],true)?15:31;
            $group=ItemTxtParser::integer($groupStr,0,$maxGroup);$index=ItemTxtParser::integer($get('index'),0,511);$key=$group.'/'.$index;
            if(isset($items[$key]))throw new \DomainException('Duplicate XML catalog item.');
            $name=$get('name');if(trim($name)===''||mb_strlen($name,'UTF-8')>100||preg_match('/[\x00-\x1F\x7F]/',$name))throw new \DomainException('Invalid item name.');
            $hasModern=false;
            foreach($modernClasses as $mc){if($node->hasAttribute($mc)){$hasModern=true;break;}}
            $classList=$hasModern?array_merge($classes,$modernClasses):$classes;
            $flags=[];foreach($classList as $class)$flags[]=$node->hasAttribute($class)?ItemTxtParser::integer($node->getAttribute($class),0,5):0;
            $slot=-1;
            if($node->hasAttribute($map['slot'])){
                $rawSlot=$get('slot');
                if($rawSlot!=='*'&&$rawSlot!==''&&$rawSlot!=='-')$slot=ItemTxtParser::integer($rawSlot,-1,255);
            }
            $maxDur=255;
            if($node->hasAttribute($map['max_durability'])){
                $rawDur=$get('max_durability');
                if($rawDur!=='*'&&$rawDur!==''&&$rawDur!=='-'){
                    $durVal=ItemTxtParser::integer($rawDur,-1,255);
                    $maxDur=$durVal===-1?255:$durVal;
                }
            }
            $items[$key]=['group'=>$group,'index'=>$index,'name'=>$name,'width'=>ItemTxtParser::integer($get('width'),1,8),'height'=>ItemTxtParser::integer($get('height'),1,30),
                'slot'=>$slot,
                'max_durability'=>$maxDur,
                'max_level'=>15,'class_flags'=>$flags,'raw_attributes'=>['attributes'=>$raw,'xml'=>$original,'parent'=>$node->parentNode instanceof \DOMElement?$node->parentNode->nodeName:'','profile'=>$profile]];
            if(count($items)>32768)throw new \DomainException('The item catalog exceeds its size limit.');
        }
        if($items===[])throw new \DomainException('The item XML catalog is empty.');
        return ['profile'=>$profile,'hash'=>hash('sha256',$contents),'items'=>$items];
    }
}
