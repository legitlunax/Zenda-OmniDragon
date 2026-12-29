<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\Hex32ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemFields;
use ZendaMod\CommerceCore\Domain\Items\ItemTxtParser;
use ZendaMod\CommerceCore\Domain\Items\ItemXmlParser;
use ZendaMod\CommerceCore\Domain\Items\ItemValidator;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemImageResolver;
use ZendaMod\CommerceCore\Domain\Market\MarketService;
use ZendaMod\CommerceCore\Domain\Storage\GridMapService;

// The runner supplies a local autoloader and assertions. No I/O occurs when this file is included.
return static function(callable $check,callable $throws):void{
    $base=ItemFields::normalize(['group'=>0,'index'=>0,'level'=>4,'durability'=>50,'serial'=>'16909060','skill'=>true,'luck'=>true,'additional'=>5,'excellent'=>1],31,11);
    $classic=new Hex10ByteCodec();$modern=new Hex16ByteCodec();$strict=new Hex16ByteCodec(true);
    $strip=static function(array $item):array{unset($item['raw']);ksort($item);return $item;};
    $check(strtoupper(bin2hex($classic->encode($base)))==='00A53201020304410000','Native golden item bytes');
    foreach([new Hex10ByteCodec(),new Hex16ByteCodec(),new Hex32ByteCodec()] as $codec){
        $check($codec->decode(str_repeat(chr(255),$codec->byteSize()))===null,'Codec canonical empty sentinel');
        foreach([0,1,$codec->byteSize()-1,$codec->byteSize()+1] as $length)$throws(static function()use($codec,$length):void{$codec->decode(str_repeat(chr(0),$length));},'Reject truncated/oversized item bytes');
    }
    foreach(['0','1','255','256','2147483647','4294967295','9223372036854775807','18446744073709551615'] as $serial){
        $bytes=ItemFields::decimalToBytes($serial,8);$check(ItemFields::bytesToDecimal($bytes)===$serial,'Unsigned decimal serial avoids float/integer conversion');
    }
    foreach(['-1','1.2','01','18446744073709551616','4294967296'] as $serial)$throws(static function()use($serial):void{ItemFields::decimalToBytes($serial,4);},'Reject invalid or overflowing serial');
    foreach(range(0,15) as $group)foreach([0,1,31] as $index)foreach([0,11] as $level){
        $item=$base;$item['group']=$group;$item['index']=$index;$item['level']=$level;
        $encoded=$classic->encode($item);$check($strip($classic->decode($encoded))===$strip($item),'Classic groups/index/level canonical round trip');
        $check($classic->encode($classic->decode($encoded))===$encoded,'Classic lossless binary transfer');
    }
    foreach(range(0,7) as $additional)foreach([0,1,32,63] as $excellent)foreach([false,true] as $skill)foreach([false,true] as $luck){
        $item=$base;$item['additional']=$additional;$item['excellent']=$excellent;$item['skill']=$skill;$item['luck']=$luck;
        $check($strip($classic->decode($classic->encode($item)))===$strip($item),'Classic option flags stay independent');
    }
    $starter=hex2bin('20001200000000000000');$decoded=$classic->decode($starter);
    $check($classic->encode($decoded)===$starter,'Native starter redundant group nibble stays lossless');
    $decoded['level']=7;$changed=$classic->decode($classic->encode($decoded));$check($changed['level']===7,'Changing decoded fields never blindly reuses raw bytes');
    foreach(['level'=>12,'index'=>32,'ancient'=>5,'harmony'=>1,'option380'=>true,'skill'=>1,'serial'=>'4294967296','unrepresented'=>1] as $key=>$value){
        $item=$base;$item[$key]=$value;$throws(static function()use($classic,$item):void{$classic->encode($item);},'Classic unsupported fields cannot be silently discarded');
    }
    foreach([8,9] as $position){$binary=$classic->encode($base);$binary[$position]=chr(240);$throws(static function()use($classic,$binary):void{$classic->decode($binary);},'Classic reserved extensions rejected');}
    foreach([0,255,256,511] as $index)foreach([0,15] as $group){
        $item=$base;$item['index']=$index;$item['group']=$group;$item['level']=15;$item['ancient']=9;$item['harmony']=77;$item['option380']=true;$item['sockets']=[0,1,200,254,255];$item['serial']='4294967295';
        $binary=$modern->encode($item);$check($strip($modern->decode($binary))===$strip($item),'MuEMU all represented option fields round trip');
        $check($modern->encode($modern->decode($binary))===$binary,'MuEMU binary transfer is lossless');
    }
    $strictItem=$base;$strictItem['sockets']=array_fill(0,5,255);$binary=$strict->encode($strictItem);
    $check(substr($binary,10)===chr(0).str_repeat(chr(255),5),'Strict 97k forces classic harmony/socket tail');
    $check($strict->encode($strict->decode($binary))===$binary,'Strict 97k transfer round trip');
    foreach(['level'=>12,'index'=>32,'harmony'=>1,'option380'=>true,'ancient'=>5,'sockets'=>[0,255,255,255,255]] as $key=>$value){$bad=$base;$bad[$key]=$value;$throws(static function()use($strict,$bad):void{$strict->encode($bad);},'Strict modern-width classic mode rejects modern mechanics');}
    $reserved=$modern->encode($base);$reserved[9]=chr(ord($reserved[9])|1);
    $throws(static function()use($modern,$reserved):void{$modern->decode($reserved);},'MuEMU reserved bits are not discarded');
    $badRaw=$base;$badRaw['raw']=$reserved;$throws(static function()use($modern,$badRaw):void{$modern->encode($badRaw);},'Unsupported raw extensions cannot be laundered by encoding');
    $opaque=new Hex32ByteCodec();$opaqueBytes=str_repeat(chr(0),32);
    $check($opaque->decode($opaqueBytes)===['opaque'=>true,'raw'=>$opaqueBytes],'Unknown extended bytes remain opaque');
    $throws(static function()use($opaque,$base):void{$opaque->encode($base);},'Unknown extended format is read-only');
    $throws(static function():void{new Hex32ByteCodec(['id'=>'muemu16-serial64-tailff-v1','evidence'=>'a form is not a deployment registration']);},'Unreviewed custom encoding cannot activate');
    $extended=new Hex32ByteCodec(['id'=>'muemu16-serial64-tailff-v1','verified_by_deployment'=>true,'evidence'=>'Synthetic authored layout contract']);
    foreach(['0','4294967295','4294967296','9223372036854775807','18446744073709551615'] as $serial){
        $item=$base;$item['serial']=$serial;$item['sockets']=array_fill(0,5,255);$binary=$extended->encode($item);
        $check($strip($extended->decode($binary))===$strip($item),'Explicit extended layout preserves64-bit serial');
        $check($extended->encode($extended->decode($binary))===$binary,'Explicit extended byte round trip');
    }
    foreach(['muemu16-serial64-tailff-v1','mudevs-s21-32byte-v1','modern32-serial64-tailff-v1'] as $layoutId){
        $reviewed=new Hex32ByteCodec(['id'=>$layoutId,'verified_by_deployment'=>true,'evidence'=>'Synthetic authored layout contract']);
        foreach(range(20,31) as $offset){
            $binary=$reviewed->encode($base);$binary[$offset]=chr(0);
            $throws(static function()use($reviewed,$binary):void{$reviewed->decode($binary);},'Unknown extended tail is rejected at '.$offset.' for '.$layoutId,DomainException::class);
            $withRaw=$base;$withRaw['raw']=$binary;
            $throws(static function()use($reviewed,$withRaw):void{$reviewed->encode($withRaw);},'Encoding cannot silently discard unknown extended tail bytes',DomainException::class);
            $check($opaque->decode($binary)===['opaque'=>true,'raw'=>$binary],'Unverified layout preserves the unknown item as opaque data');
        }
    }

    $nativeText="\xEF\xBB\xBF// Authored synthetic catalog\n0\n0 0 0 1 2 1 1 1 \"Kris // test\" 6 6 11 50 20 0 0 0 40 40 0 0 1 1 1 1 1 // row\nend\n14\n13 0 0 1 1 1 1 1 \"Bless\" 0 0\nend\n";
    $parser=new ItemTxtParser();$parsed=$parser->parse($nativeText,'kayito97k');
    $check(count($parsed['items'])===2&&$parsed['hash']===hash('sha256',$nativeText),'Explicit native import retains original file hash');
    $check($parsed['items']['0/0']['name']==='Kris // test'&&$parsed['items']['0/0']['max_durability']===20,'Quoted comment characters and native durability');
    $check($parsed['items']['0/0']['class_flags']===[1,1,1,1]&&count($parsed['items']['0/0']['raw_attributes']['tokens'])===26,'Classic class columns and raw preservation');
    $check($parsed['items']['14/13']['max_durability']===1&&$parsed['items']['14/13']['class_flags']===[],'Classic jewel section has no invented class columns');
    $sentinel=$parser->parse(str_replace('50 20 0','50 -1 0',$nativeText),'kayito97k');
    $check($sentinel['items']['0/0']['max_durability']===255&&$sentinel['items']['0/0']['raw_attributes']['tokens'][13]==='-1','Native durability sentinel preserves raw definition without negative byte bounds');
    foreach(["0\nend\n","0\n0 1 2 \"Name\"\nend\n","0\n0 0 0 1 2 1 1 1 \"unterminated\nend\n",str_replace('1 2 1','9 2 1',$nativeText),str_replace('end','',$nativeText),$nativeText."0\nend\n",str_replace('0 0 0 1 2','32 0 0 1 2',$nativeText)] as $bad)$throws(static function()use($parser,$bad):void{$parser->parse($bad,'kayito97k');},'Malformed or mismatched native item definitions fail closed');
    $compact="1\n0 2 3 0 0 0 \"Compact Item\" 10 0\nend\n";
    $check($parser->parse($compact,'classic97d')['items']['1/0']['width']===2,'Compact97d is an explicit separate profile');
    $custom="2\n5 \"Custom\" 2 4 30\nend\n";$mapping=['default'=>['index'=>0,'name'=>1,'width'=>2,'height'=>3,'slot'=>4,'max_durability'=>4]];
    $check($parser->parse($custom,'custom',$mapping)['items']['2/5']['raw_attributes']['tokens'][1]==='Custom','Custom import uses explicit mapped facts');
    $withoutSlot=$mapping;unset($withoutSlot['default']['slot']);$check($parser->parse($custom,'custom',$withoutSlot)['items']['2/5']['slot']===-1,'Custom mappings do not guess an unmapped equipment slot');
    foreach(['class_flags'=>'0,1','columns'=>'5','durability_default'=>256] as $key=>$value){$badMapping=$mapping;$badMapping['default'][$key]=$value;$throws(static function()use($parser,$custom,$badMapping):void{$parser->parse($custom,'custom',$badMapping);},'Invalid mapping type/bounds cannot silently omit item facts');}
    $throws(static function()use($parser,$custom):void{$parser->parse($custom,'mudevs');},'Unspecified modern vendor mapping stays unsupported');
    $xml='<ItemList><Section Index="0"><Item Index="1" Name="Sword" Width="2" Height="3" Durability="22" DW="1" DK="2" /></Section></ItemList>';
    $xmlParser=new ItemXmlParser();$xmlParsed=$xmlParser->parse($xml,'mudevs');
    $check($xmlParsed['items']['0/1']['width']===2&&$xmlParsed['items']['0/1']['class_flags']===[1,2,0,0,0,0,0],'Attribute XML profile maps dimensions and eligibility');
    $check($xmlParsed['items']['0/1']['raw_attributes']['attributes']['Name']==='Sword','XML source attributes preserved');
    $extendedXml=str_replace('/></Section>','><Mastery Value="7"/></Item></Section>',$xml);$check(strpos($xmlParser->parse($extendedXml,'mudevs')['items']['0/1']['raw_attributes']['xml'],'Mastery Value="7"')!==false,'Unknown extended XML child definitions are preserved as inert raw data');
    $louisText="12\n7 * 0 1 1 1 0 1 \"Twisting Slash\" 47 0 0 80\nend\n";
    $louisParsed=$parser->parse($louisText,'muemu');
    $check($louisParsed['items']['12/7']['slot']===-1&&$louisParsed['items']['12/7']['name']==='Twisting Slash','MuEMU/Louis * slot placeholder parses as -1 unequipped');
    $spkText="0\n1 0 0 1 3 1 1 1 \"Dagger\" 3 3 7 20 22 0 0 0 60 0 0 0 0 1 1 1 1 1 1 1 1\nend\n";
    $spkParsed=$parser->parse($spkText,'spkmobile');
    $check($spkParsed['items']['0/1']['slot']===0&&$spkParsed['items']['0/1']['name']==='Dagger','SPK Mobile profile parses item definitions');
    $modernXml='<ItemList><Section Index="16" Name="Muuns"><Item Index="1" Name="Muun Pet" Width="1" Height="2" Slot="236" Durability="255" DW="1" DK="1" GL="1" RW="1" SL="1" /></Section></ItemList>';
    $modernParsed=$xmlParser->parse($modernXml,'mudevs');
    $check($modernParsed['items']['16/1']['group']===16&&$modernParsed['items']['16/1']['slot']===236&&count($modernParsed['items']['16/1']['class_flags'])===16,'MuDevs Season 6-21 XML parses extended sections, slots, and modern classes');
    foreach(['<!DOCTYPE x [<!ENTITY file SYSTEM "file:///private">]><x/>','<!DOCTYPE x SYSTEM "https://invalid.example/catalog.dtd"><x/>','<?danger test?><ItemList/>','<ItemList><Item /></ItemList>',str_replace('Width="2"','Width="0"',$xml),str_replace('/></Section>','><Item Index="2"/></Item></Section>',$xml)] as $bad)$throws(static function()use($xmlParser,$bad):void{$xmlParser->parse($bad,'mudevs');},'Unsafe or malformed XML rejected without external reads');
    $check(ItemValidator::classEligible($parsed['items']['0/0'],0)&&ItemValidator::classEligible($parsed['items']['0/0'],48),'Native catalog promotion classes are usable');
    $check(!ItemValidator::classEligible($parsed['items']['0/0'],64)&&!ItemValidator::classEligible($parsed['items']['14/13'],0),'Missing eligibility is not invented');
    $throws(static function()use($base):void{ItemValidator::validate($base,['supported_options'=>[]]);},'Capabilities reject unsupported configured options');
    $repository=new class{
        public array $rows=[];public ?int $current=null;
        public function versions():array{return array_values($this->rows);}
        public function items(int $version,int $limit):array{return array_slice(array_values($this->rows[$version]['parsed']['items']),0,$limit);}
        public function import(array $parsed,string $tag,string $actor,string $ip):array{$id=count($this->rows)+1;return $this->rows[$id]=['id'=>$id,'tag'=>$tag,'parsed'=>$parsed,'actor'=>$actor];}
        public function activate(int $id,string $actor,string $ip):void{if(!isset($this->rows[$id]))throw new DomainException('Unknown catalog');$this->current=$id;}
        public function active():?array{return $this->current===null?null:$this->rows[$this->current];}
        public function item(int $group,int $index):?array{return $this->current===null?null:($this->rows[$this->current]['parsed']['items'][$group.'/'.$index]??null);}
        public function reviseItem(int $version,int $group,int $index,array $changes,string $tag,string $actor,string $ip):array{$copy=$this->rows[$version]['parsed'];$copy['items'][$group.'/'.$index]=array_replace($copy['items'][$group.'/'.$index],$changes);return $this->import($copy,$tag,$actor,$ip);}
    };
    $catalog=new ItemCatalogService($repository);$version=$catalog->importText($nativeText,'kayito97k','test-v1','owner','127.0.0.1');$catalog->activate($version['id'],'owner','127.0.0.1');
    $check(count($catalog->versions())===1&&count($catalog->items(1))===2&&$catalog->item(0,0)['name']==='Kris // test','Catalog delegates version import and activation through its persistence port');
    $check($catalog->active()['id']===1,'Catalog active metadata is supplied by repository');
    $revision=$catalog->reviseItem(1,0,0,['name'=>'Revised'],'test-v2','owner','127.0.0.1');$catalog->activate($revision['id'],'owner','127.0.0.1');
    $check($catalog->item(0,0)['name']==='Revised'&&$catalog->items(1)[0]['name']==='Kris // test','Catalog property revision creates a new immutable version through persistence');
    $throws(static function()use($catalog,$nativeText):void{$catalog->importText($nativeText,'kayito97k','../escape','owner','127.0.0.1');},'Invalid version tag rejected before persistence');
    $resolver=new ItemImageResolver(__DIR__.'/missing-synthetic-images','/items','/placeholder.png');$check($resolver->resolve(0,1)==='/placeholder.png'&&$resolver->resolve(-1,0)==='/placeholder.png','Missing or invalid item image resolves deterministic placeholder');
    $catDir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'zm-cat-test-'.bin2hex(random_bytes(4));
    @mkdir($catDir.DIRECTORY_SEPARATOR.'categories',0777,true);
    file_put_contents($catDir.DIRECTORY_SEPARATOR.'categories'.DIRECTORY_SEPARATOR.'0.svg','<svg></svg>');
    file_put_contents($catDir.DIRECTORY_SEPARATOR.'0_5.png','test');
    $catResolver=new ItemImageResolver($catDir,'/items','/placeholder.png');
    $check($catResolver->resolve(0,5)==='/items/0_5.png','Specific item image is resolved first');
    $check($catResolver->resolve(0,99)==='/items/categories/0.svg','Missing item image falls back to category default image');
    $check($catResolver->resolve(1,99)==='/placeholder.png','Missing item and missing category falls back to placeholder');
    $check($catResolver->resolve(0,5,false)==='/items/0_5.png','Artwork-only lookup retains the selected item image');
    $check($catResolver->resolve(0,99,false)==='' && $catResolver->resolve(1,99,false)==='',
        'Artwork-only lookup never substitutes category artwork or a generic item picture');
    $check($catResolver->resolve(-1,99,false)==='', 'Invalid artwork-only addresses have no image');
    $tooltipCatalog = new ItemCatalogService(new class {
        public function active(): ?array { return null; }
        public function item(int $group, int $index): ?array { return null; }
    });
    $tooltip = new \ZendaMod\CommerceCore\Domain\Items\ItemTooltipService($tooltipCatalog, $catResolver);
    $ownImage = $tooltip->buildPayload(['group' => 0, 'index' => 5]);
    $check($ownImage['image'] === '/items/0_5.png' && strpos($ownImage['html'], 'src="/items/0_5.png"') !== false,
        'Tooltip uses the image belonging to its exact item address');
    foreach ([0, 5, 6, 7, 8, 12, 14, 15] as $group) {
        $missingImage = $tooltip->buildPayload(['group' => $group, 'index' => 99]);
        $check($missingImage['image'] === '' && substr_count($missingImage['html'], '<img') === 1
            && strpos($missingImage['html'], 'mu-tt-category-icon') === false
            && strpos($missingImage['html'], 'src="' . htmlspecialchars($missingImage['image_asset']['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"') !== false
            && strpos($missingImage['html'], 'data-commerce-image') !== false,
            'Missing artwork renders one shared category/placeholder image, not a font icon: ' . $group);
    }
    @unlink($catDir.DIRECTORY_SEPARATOR.'categories'.DIRECTORY_SEPARATOR.'0.svg');
    @unlink($catDir.DIRECTORY_SEPARATOR.'0_5.png');
    @rmdir($catDir.DIRECTORY_SEPARATOR.'categories');
    @rmdir($catDir);

    // -- The item artwork has one owner --
    // The market service used to carry a second copy of the resolver's
    // lookup. The two copies did not agree: they looked for different
    // category files, they treated a symlinked picture differently and they
    // fell back to different files. A card, a tooltip, a warehouse row, the
    // webshop catalogue and the API could therefore show different pictures
    // for the same item.
    $deploymentArtwork=ItemImageResolver::deploymentDefault();
    foreach([[0,1],[0,500],[5,400],[12,300],[15,450]] as $pair){
        $check(MarketService::resolveItemImage($pair[0],$pair[1])===$deploymentArtwork->resolve($pair[0],$pair[1]),
            'The market service and the image resolver name the same picture: '.$pair[0].'/'.$pair[1]);
    }
    $itemsRoot=dirname(__DIR__,3);
    $marketSource=(string)file_get_contents($itemsRoot.'/includes/backend/src/Commerce/Domain/Market/MarketService.php');
    $check(strpos($marketSource,'ItemImageResolver::deploymentDefault()->resolve(')!==false,
        'The market service asks the one artwork owner instead of scanning the picture directory itself');
    $check(strpos((string)file_get_contents($itemsRoot.'/includes/backend/src/Commerce/ItemCommerceRuntime.php'),'ItemImageResolver::deploymentDefault(')!==false,
        'The core builds the deployment artwork resolver through the one factory');
    $check(strpos((string)file_get_contents($itemsRoot.'/includes/backend/src/Commerce/WorkshopPresenter.php'),'ItemImageResolver::deploymentDefault(')!==false,
        'The Workshop presenter builds the deployment artwork resolver through the one factory');

    $dimensions=static function(int $group,int $index):?array{
        if($group!==0||!in_array($index,[0,1,2],true))return null;return ['width'=>$index===1?2:1,'height'=>$index===1?3:($index===0?2:1)];
    };
    $warehouse=new GridMapService(8,15,0,10,$classic,$dimensions);$inventory=new GridMapService(8,8,12,10,$classic,$dimensions);
    $emptyWarehouse=str_repeat(chr(255),1200);$emptyInventory=str_repeat(chr(255),760);
    $check($warehouse->byteLength()===1200&&$inventory->byteLength()===760,'Classic warehouse and equipment+body storage bytes');
    $check($inventory->findAvailableSlot($emptyInventory,2,3)===12&&$warehouse->findAvailableSlot($emptyWarehouse,2,3)===0,'Bag offsets excluded from placement grid');
    $first=$inventory->add($emptyInventory,$base);$check($first['slot']===12&&count($inventory->inspect($first['binary'])['anchors'])===1,'Item occupies only its bag anchor binary');
    $check($inventory->findAvailableSlot($first['binary'],1,2)===13,'Two-dimensional footprint occupies future rows');
    $second=$base;$second['index']=1;$second['serial']='2';$second=$inventory->add($first['binary'],$second);
    $check($second['slot']===13&&$inventory->inspect($second['binary'])['occupancy'][2][2]===13,'Wide item reserves entire rectangle');
    $removed=$inventory->remove($second['binary'],12);$check($inventory->findAvailableSlot($removed['binary'],1,2)===12,'Removal releases original footprint');
    $check($removed['item']['serial']===$base['serial'],'Removal preserves original item and serial');
    foreach([11,14,76,-1] as $slot)$throws(static function()use($inventory,$second,$slot):void{$inventory->remove($second['binary'],$slot);},'Equipment/non-anchor/outside slot cannot be removed');
    $equipped=substr_replace($emptyInventory,$classic->encode($base),0,10);$check(count($inventory->inspect($equipped)['equipment'])===1&&$inventory->findAvailableSlot($equipped,1,2)===12,'Equipped slots do not consume bag rectangles');
    $overlap=substr_replace($first['binary'],$classic->encode($base),20*10,10);$throws(static function()use($inventory,$overlap):void{$inventory->inspect($overlap);},'Overlapping item anchors fail closed');
    $boundary=$base;$boundary['index']=1;$bad=substr_replace($emptyInventory,$classic->encode($boundary),19*10,10);$throws(static function()use($inventory,$bad):void{$inventory->inspect($bad);},'A wide item cannot cross a row boundary');
    $unknown=$base;$unknown['index']=3;$bad=substr_replace($emptyInventory,$classic->encode($unknown),12*10,10);$throws(static function()use($inventory,$bad):void{$inventory->inspect($bad);},'Unknown items never default to1x1');
    foreach([substr($emptyInventory,1),$emptyInventory.chr(255),str_repeat(chr(255),1216)] as $bad)$throws(static function()use($inventory,$bad):void{$inventory->inspect($bad);},'Truncated and different-width blobs rejected before splitting');
    $single=$base;$single['index']=2;$full=$emptyInventory;for($i=0;$i<64;$i++){$single['serial']=(string)($i+1);$full=$inventory->add($full,$single)['binary'];}
    $check($inventory->findAvailableSlot($full,1,1)===null,'All64 body slots can be filled without touching equipment');
    $throws(static function()use($inventory,$full,$single):void{$inventory->add($full,$single);},'Full bag rejects insertion');
};
