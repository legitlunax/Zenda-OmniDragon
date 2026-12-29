<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

/** Explicit column profiles; never guesses a binary format from a text-file row. */
final class ItemTxtParser
{
    public function parse(string $contents,string $profile,array $mapping=[]):array
    {
        self::validateText($contents);
        if(!\WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary::isParserProfile($profile))throw new \DomainException('Unknown item parser profile.');
        if(in_array($profile,['custom','mudevs'],true)&&$mapping===[])throw new \DomainException('This item format requires an explicit column mapping.');
        $items=[];$group=null;$seen=[];$source=substr($contents,0,3)==="\xEF\xBB\xBF"?substr($contents,3):$contents;
        $maxGroup=in_array($profile,['kayito97k','classic97d'],true)?15:31;
        foreach(preg_split('/\r\n|\r|\n/',$source) as $lineNumber=>$line){
            $tokens=self::tokens($line);if($tokens===[])continue;
            if(count($tokens)===1&&strtolower($tokens[0])==='end'){
                if($group===null)throw new \DomainException('Unexpected item section terminator.');$group=null;continue;
            }
            if($group===null){
                if(count($tokens)!==1)throw new \DomainException('An item section number is required.');
                $group=self::integer($tokens[0],0,$maxGroup);
                if(isset($seen[$group]))throw new \DomainException('Duplicate item section.');$seen[$group]=true;continue;
            }
            $map=$this->mapping($profile,$group,$mapping);$item=$this->row($tokens,$group,$profile,$map);
            $key=$group.'/'.$item['index'];if(isset($items[$key]))throw new \DomainException('Duplicate catalog item.');
            $item['raw_attributes']=['tokens'=>$tokens,'line'=>$lineNumber+1,'profile'=>$profile];$items[$key]=$item;
            if(count($items)>32768)throw new \DomainException('The item catalog exceeds its size limit.');
        }
        if($group!==null)throw new \DomainException('The item section is not terminated.');
        if($items===[])throw new \DomainException('The item catalog is empty.');
        return ['profile'=>$profile,'hash'=>hash('sha256',$contents),'items'=>$items];
    }

    public static function validateText(string $text):void
    {
        if($text===''||strlen($text)>8388608||strpos($text,"\0")!==false||!preg_match('//u',$text))throw new \DomainException('Upload a bounded UTF-8 item definition file.');
    }
    public static function integer($value,int $minimum,int $maximum):int
    {
        if(!is_string($value)||!preg_match('/^-?[0-9]{1,10}$/D',$value))throw new \DomainException('An item definition number is invalid.');
        $number=(int)$value;if($number<$minimum||$number>$maximum)throw new \DomainException('An item definition number is outside its bounds.');return $number;
    }
    private static function tokens(string $line):array
    {
        $tokens=[];$length=strlen($line);$i=0;
        if($length>16384)throw new \DomainException('An item definition line is too long.');
        while($i<$length){
            if(ctype_space($line[$i])){$i++;continue;}
            if($line[$i]==='/'&&isset($line[$i+1])&&$line[$i+1]==='/')break;
            $token='';
            if($line[$i]==='"'){
                $i++;$closed=false;
                while($i<$length){
                    if($line[$i]==='"'){$closed=true;$i++;break;}
                    if($line[$i]==='\\'&&isset($line[$i+1])&&in_array($line[$i+1],['"','\\'],true))$i++;
                    $token.=$line[$i++];
                }
                if(!$closed)throw new \DomainException('An item name has an unterminated quote.');
                if($i<$length&&!ctype_space($line[$i])&&substr($line,$i,2)!=='//')throw new \DomainException('Unexpected text after a quoted item value.');
            }else{
                while($i<$length&&!ctype_space($line[$i])&&substr($line,$i,2)!=='//')$token.=$line[$i++];
            }
            $tokens[]=$token;if(count($tokens)>256)throw new \DomainException('Too many item definition columns.');
        }
        return $tokens;
    }
    private function mapping(string $profile,int $group,array $custom):array
    {
        $map=$profile==='custom'?[]:['index'=>0,'slot'=>1,'width'=>3,'height'=>4,'name'=>8];
        if($profile==='classic97d')$map=['index'=>0,'width'=>1,'height'=>2,'name'=>6];
        if($profile==='kayito97k'){
            if($group<=5)$map+=['columns'=>26,'max_durability'=>13,'class_flags'=>[22,23,24,25]];
            elseif($group<=11)$map+=['columns'=>23,'max_durability'=>12,'class_flags'=>[19,20,21,22]];
            elseif($group===12)$map+=['columns'=>21,'max_durability'=>11,'class_flags'=>[17,18,19,20]];
            elseif($group===13)$map+=['columns'=>20,'max_durability'=>10,'class_flags'=>[16,17,18,19]];
            elseif($group===14)$map+=['columns'=>11,'durability_default'=>1,'class_flags'=>[]];
            else $map+=['columns'=>17,'class_flags'=>[13,14,15,16]];
        }
        // Modern/custom tails differ by vendor build: import only mapped facts, retain every raw field.
        if(isset($custom['default'])){$map=array_replace($map,$custom['default']);}
        if(isset($custom['sections'][(string)$group]))$map=array_replace($map,$custom['sections'][(string)$group]);
        if($custom!==[]&&!isset($custom['default'])&&!isset($custom['sections']))$map=array_replace($map,$custom);
        foreach($map as $key=>$position){
            if($key==='class_flags'){
                if(!is_array($position)||count($position)>32||array_values($position)!==$position)throw new \DomainException('Invalid item class column mapping.');
                foreach($position as $column)if(!is_int($column)||$column<0||$column>255)throw new \DomainException('Invalid item class column mapping.');
                continue;
            }
            if(in_array($key,['columns','durability_default'],true)){
                if(!is_int($position)||$position<($key==='columns'?1:0)||$position>($key==='columns'?256:255))throw new \DomainException('Invalid item parser bound.');continue;
            }
            if(!in_array($key,['index','slot','width','height','name','max_durability'],true)||!is_int($position)||$position<0||$position>255)throw new \DomainException('Invalid item column mapping.');
        }
        return $map;
    }
    private function row(array $tokens,int $group,string $profile,array $map):array
    {
        if(isset($map['columns'])&&count($tokens)!==$map['columns'])throw new \DomainException('The item row does not match the selected parser profile.');
        $value=static function(string $field)use($tokens,$map):string{
            if(!isset($map[$field])||!array_key_exists($map[$field],$tokens))throw new \DomainException('A required item definition column is missing.');return $tokens[$map[$field]];
        };
        $name=$value('name');if(trim($name)===''||preg_match('/[\x00-\x1F\x7F]/',$name)||mb_strlen($name,'UTF-8')>100)throw new \DomainException('Invalid item name.');
        $flags=[];foreach($map['class_flags']??[] as $position){if(!is_int($position)||!isset($tokens[$position]))throw new \DomainException('Missing class eligibility column.');$flags[]=self::integer($tokens[$position],0,5);}
        $durability=255;
        if(isset($map['max_durability'])&&array_key_exists($map['max_durability'],$tokens)){
            $rawDur=$tokens[$map['max_durability']];
            $durability=($rawDur==='*'||$rawDur===''||$rawDur==='-')?255:self::integer($rawDur,-1,255);
        }elseif(isset($map['durability_default'])){
            $durability=$map['durability_default'];
        }
        $slot=-1;
        if(isset($map['slot'])&&array_key_exists($map['slot'],$tokens)){
            $rawSlot=$tokens[$map['slot']];
            if($rawSlot!=='*'&&$rawSlot!==''&&$rawSlot!=='-'){
                $slot=self::integer($rawSlot,-1,255);
            }
        }
        return ['group'=>$group,'index'=>self::integer($value('index'),0,in_array($profile,['kayito97k','classic97d'],true)?31:511),
            'name'=>$name,'width'=>self::integer($value('width'),1,8),'height'=>self::integer($value('height'),1,30),
            'slot'=>$slot,
            'max_durability'=>$durability===-1?255:$durability,
            'max_level'=>in_array($profile,['kayito97k','classic97d'],true)?11:15,'class_flags'=>$flags];
    }
}
