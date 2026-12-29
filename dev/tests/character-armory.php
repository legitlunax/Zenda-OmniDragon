<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Character\Armory;
use WebEngine\Backend\Character\InventorySnapshot;
use WebEngine\Backend\Character\PublicArmory;
use WebEngine\Backend\Database\Universal\ItemCodecFramework;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
$checks=0;
function armoryCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function armoryReject(callable $operation,string $label):void{try{$operation();}catch(DomainException $expected){armoryCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
$catalog=new ItemCatalogService(new class{
    public function item(int $group,int $index):array{return ['name'=>'Test <Sword>','width'=>$group===0?2:1,'height'=>$group===0?3:1,'max_durability'=>100,'raw_attributes'=>[]];}
});
$armory=new Armory(new ItemTooltipService($catalog));$codecs=new ItemCodecFramework();
foreach([['kayito97k-10',null,10,12,76],['muemu-16',null,16,12,76],['custom-32','muemu16-serial64-tailff-v1',32,22,118]] as [$codec,$layout,$bytes,$offset,$slots]){
    $metadata=['format'=>['codec'=>$codec,'layout_id'=>$layout],'geometry'=>['offset'=>$offset,'width'=>8]];
    $blob=str_repeat(chr(255),$slots*$bytes);
    $level=$bytes===10?11:15;
    $item=$codecs->encodeItem(['group'=>0,'index'=>0,'level'=>$level,'durability'=>70,'serial'=>'1','skill'=>true,'luck'=>true,'additional'=>4,'excellent'=>1,'ancient'=>0,'harmony'=>0,'sockets'=>[],'option380'=>false],$codec,$layout);
    $blob=substr_replace($blob,$item,0,$bytes);$blob=substr_replace($blob,$item,$offset*$bytes,$bytes);
    $view=$armory->decode(bin2hex($blob),$metadata);
    armoryCheck($view['offset']===$offset&&count($view['items'])===2,$codec.' uses mapped bag offset');
    armoryCheck($view['items'][0]['level']===$level,$codec.' decodes item options');
    $publicView=$armory->decodeEquipment(bin2hex($blob),$codecs->resolveCodec($codec,$layout),['offset'=>$offset,'item_bytes'=>$bytes]);
    armoryCheck(count($publicView['items'])===1&&$publicView['items'][0]['level']===$level,$codec.' public equipment uses the configured CommerceCore codec');
    $html=$armory->equipment($view).$armory->bag($view);
    armoryCheck(strpos($html,'data-mu-tooltip')!==false&&strpos($html,'Test &lt;Sword&gt;')!==false,$codec.' reuses tooltip and escapes names');
    armoryCheck(strpos($html,'grid-column:1 / span 2;grid-row:1 / span 3')!==false,$codec.' respects multi-cell geometry');
    armoryCheck(strpos($html,'Serial:')===false,$codec.' does not publish serial');
    $listing=['inventory_snapshot'=>strtoupper(bin2hex($blob)),'inventory_sha256'=>InventorySnapshot::digest(bin2hex($blob))];
    InventorySnapshot::assertMatches($listing,bin2hex($blob));
    armoryCheck(true,$codec.' accepts unchanged snapshot');
    armoryReject(static function()use($listing,$blob){InventorySnapshot::assertMatches($listing,bin2hex(substr_replace($blob,chr(1),0,1)));},$codec.' rejects inventory changes');
    $overlap=substr_replace($blob,$item,($offset+1)*$bytes,$bytes);
    armoryReject(static function()use($armory,$overlap,$metadata){$armory->decode(bin2hex($overlap),$metadata);},$codec.' rejects overlapping bag items');
}
armoryReject(static function(){InventorySnapshot::assertMatches([],str_repeat('FF',760));},'Legacy purchase fails closed');
armoryReject(static function(){InventorySnapshot::normalizeHex('not hex');},'Malformed hex rejected');
armoryCheck(substr_count(PublicArmory::crest(str_repeat('F',64)),'<rect ')===64,'Guild crest renders 64 pixels');
armoryCheck(substr_count(PublicArmory::crest('0x'.str_repeat('F',64)),'<rect ')===64,'Guild crest handles 0x prefix');
armoryCheck(PublicArmory::crest('<svg onload=alert(1)>')==='','Unsafe crest rejected');
$strength=Armory::attributes(['Class'=>64,'Strength'=>99999],32767);
armoryCheck(strpos($strength,'Command')!==false&&strpos($strength,'value="100"')!==false,'Command shown for DL and bars clamp safely');
$codec=new \ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec();
$equipmentItem=$codec->encode(['group'=>0,'index'=>0,'level'=>13,'durability'=>70,'serial'=>'123456']);
$equipmentBlob=$equipmentItem.str_repeat(chr(255),11*16).str_repeat(chr(0),1);
// A vendor-padded/bad bag must not erase valid equipped items on public profiles.
\WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive(null);
$equipment=$armory->decodeEquipment(bin2hex($equipmentBlob),$codec,['offset'=>12]);
armoryCheck(count($equipment['items'])===1,'Public equipment does not depend on capability registry or bag geometry');
$equipmentHtml=$armory->equipment($equipment);
armoryCheck(strpos($equipmentHtml,'data-commerce-image')!==false&&strpos($equipmentHtml,'data-commerce-placeholder=')!==false,'Profile items use CommerceCore image fallback contract');
armoryCheck(strpos($equipmentHtml,'Serial:')===false&&strpos($equipmentHtml,'123456')===false,'Public equipment hides the real serial');
armoryReject(static function()use($armory,$codec){$armory->decodeEquipment('FF',$codec,['offset'=>12]);},'Truncated equipment fails closed');
armoryReject(static function()use($armory,$codec,$equipmentBlob){$armory->decodeEquipment(bin2hex($equipmentBlob),$codec,['offset'=>0]);},'Unknown equipment geometry fails closed');
armoryReject(static function()use($armory,$codec,$equipmentBlob){$armory->decodeEquipment(bin2hex($equipmentBlob),$codec,['offset'=>12,'item_bytes'=>32]);},'Mismatched CommerceCore layout and codec fail closed');
$badEquipment=substr_replace($equipmentBlob,chr(7),9,1);
armoryReject(static function()use($armory,$codec,$badEquipment){$armory->decodeEquipment(bin2hex($badEquipment),$codec,['offset'=>12]);},'Invalid equipped item is not guessed');
$adapter=new class implements \ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface{
    public function capabilities():array{return ['max_item_index'=>511,'max_item_level'=>15,'serial_bytes'=>4];}
    public function profile():string{return 'fixture';}
    public function mapping():array{return [];}
    public function diagnostics():array{return [];}
    public function assertWritable():void{throw new RuntimeException('Public equipment must never write.');}
    public function connection():\ZendaMod\CommerceCore\Contracts\SqlConnectionInterface{throw new RuntimeException('Unexpected database access.');}
    public function accounts():\ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface{throw new RuntimeException('Unexpected account access.');}
    public function characters():\ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface{throw new RuntimeException('Unexpected character access.');}
    public function storage(string $kind):\ZendaMod\CommerceCore\Contracts\StorageContainerInterface{throw new RuntimeException('Unexpected storage access.');}
    public function currencies():\ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface{throw new RuntimeException('Unexpected currency access.');}
    public function serials():\ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface{throw new RuntimeException('Unexpected serial allocation.');}
    public function online():\ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface{throw new RuntimeException('Unexpected status access.');}
};
$tooltip=new ItemTooltipService($catalog);
$gateway=new \ZendaMod\CommerceCore\Api\ItemGateway($adapter,$codec,$catalog,$tooltip);
$integratedArmory=new Armory($tooltip,null,$gateway);
$integratedView=$integratedArmory->decodeEquipment(bin2hex($equipmentBlob),$codec,['offset'=>12,'item_bytes'=>16]);
armoryCheck(count($integratedView['items'])===1,'Actual CommerceCore item gateway accepts canonical equipment fields');
armoryCheck(strpos($integratedArmory->equipment($integratedView),'Serial:')===false,'CommerceCore gateway cannot leak public item serials');
$integratedSnapshot=$equipmentItem.str_repeat(chr(255),75*16);
$integratedView=$integratedArmory->decode(bin2hex($integratedSnapshot),['format'=>['codec'=>'muemu-16'],'geometry'=>['offset'=>12,'width'=>8]]);
armoryCheck(count($integratedView['items'])===1,'Actual CommerceCore gateway accepts snapshot framework output without transport metadata');
$settings=\ZendaMod\CommerceCore\Adapters\Presets::defaults('muemu');
$metadata=Armory::commerceMetadata($settings);
Armory::validateSnapshot(str_repeat('FF',108*16),$metadata);
armoryCheck($metadata['geometry']['offset']===12,'Configured CommerceCore geometry works without discovery cache');
$badSettings=$settings;$badSettings['item_bytes']=32;
armoryReject(static function()use($badSettings){Armory::commerceMetadata($badSettings);},'Mismatched configured byte size rejected');
$badSettings=$settings;unset($badSettings['mappings']['character']['offset']);
armoryReject(static function()use($badSettings){Armory::validateSnapshot(str_repeat('FF',108*16),Armory::commerceMetadata($badSettings));},'Missing configured geometry still fails closed');
armoryReject(static function()use($metadata){Armory::validateSnapshot(str_repeat('FF',76*16),$metadata);},'Configured physical inventory size is enforced');
$modern=Armory::commerceMetadata(\ZendaMod\CommerceCore\Adapters\Presets::defaults('mudevs'));
$modernHex=str_repeat('FF',239*25);
Armory::validateSnapshot($modernHex,$modern);
$modernView=$armory->decode($modernHex,$modern);
armoryCheck($modernView['offset']===12&&$modernView['height']===28&&$modernView['count']===236,'Season 21 reserved cells are not displayed as bag cells');
armoryReject(static function()use($modern,$modernHex){Armory::validateSnapshot(substr_replace($modernHex,'00',236*50,2),$modern);},'Occupied reserved cells rejected rather than hidden');
$previousErrors=libxml_use_internal_errors(true);
$doc=new DOMDocument();$doc->loadHTML($equipmentHtml);$xpath=new DOMXPath($doc);
armoryCheck($xpath->query('//*[contains(@class,"armory-paperdoll")]/*[contains(@class,"armory-position-")]')->length===12,'Classic paperdoll has exactly twelve positioned slots');
$extendedView=$equipment;$extendedView['offset']=22;$extendedView['labels']=$codecs->describeEquipmentSlots(22);
$doc->loadHTML($armory->equipment($extendedView));$xpath=new DOMXPath($doc);
armoryCheck($xpath->query('//*[contains(@class,"armory-extended-grid")]/*')->length===10,'Modern extra equipment uses a separate grid');
$mockDb=new class{
    public $hex;
    public function fetchOneOrFail($sql,array $params=[]){return ['inventory_hex'=>$this->hex];}
};
$mockDb->hex='0F18FF'.str_repeat('FF',75*16-3);
$publicArmoryTest=new PublicArmory($mockDb);
$resHex=$publicArmoryTest->inventory('Hero');
armoryCheck(strpos($resHex,'0F18FF')===0&&strlen($resHex)%2===0,'Leading zero byte in inventory hex is preserved without truncation');
$mockDb->hex='0x0F18FF'.str_repeat('FF',75*16-3);
$resHex2=$publicArmoryTest->inventory('Hero');
armoryCheck(strpos($resHex2,'0F18FF')===0&&strlen($resHex2)%2===0,'0x prefix is cleanly removed without stripping leading zero byte');
$mockDb->hex='';
$resHex3=$publicArmoryTest->inventory('Hero');
armoryCheck(strlen($resHex3)===76*32&&substr_count($resHex3,'F')===76*32,'Empty inventory hex returns safe padded slots');
$mockDb->hex=null;
$resHex4=$publicArmoryTest->inventory('Hero');
armoryCheck(strlen($resHex4)===76*32&&substr_count($resHex4,'F')===76*32,'NULL inventory hex returns safe padded slots');

libxml_clear_errors();libxml_use_internal_errors($previousErrors);
if(in_array('--browser-fixture',$argv,true)){
    $directory=sys_get_temp_dir().'/character-armory-layout-'.bin2hex(random_bytes(6));mkdir($directory);
    $styles=file_get_contents($root.'/templates/default/css/character-armory.css');
    $html='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>'.$styles.'body{margin:0;background:#0b0f17;font-family:Arial;padding:12px}main{max-width:620px;margin:auto}button{font:inherit}</style></head><body><main class="character-profile-armory"><section class="armory-card"><h2>Equipped Armory</h2>'.$armory->equipment($extendedView).'</section></main><script>
    const doll=document.querySelector(".armory-paperdoll"), slots=[...doll.querySelectorAll(".armory-slot")], bounds=slots.map(s=>s.getBoundingClientRect());
    const overlaps=bounds.some((a,i)=>bounds.some((b,j)=>i<j&&a.left<b.right&&a.right>b.left&&a.top<b.bottom&&a.bottom>b.top));
    const overflow=document.documentElement.scrollWidth>innerWidth;
    document.body.dataset.layoutCheck=slots.length===12&&!overlaps&&!overflow?"PASS":"FAIL";
    </script></body></html>';
    file_put_contents($directory.'/profile.html',$html);echo 'PREVIEW: '.$directory.PHP_EOL;
}
echo 'PASS: '.$checks.' shared armory and snapshot checks. No installed database access.'.PHP_EOL;