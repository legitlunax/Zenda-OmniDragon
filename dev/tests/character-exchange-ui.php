<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
define('access','index');define('__BASE_URL__','https://fixture.invalid/');
use WebEngine\Backend\Character\Armory;
use WebEngine\Backend\Character\InventorySnapshot;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
function custom($key){return [0=>['Dark Wizard'],16=>['Dark Knight'],32=>['Fairy Elf'],48=>['Magic Gladiator'],64=>['Dark Lord']];}
function getPlayerClassAvatar($class,$unused){return 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" fill="#263d56"/><text x="32" y="42" font-size="36" text-anchor="middle" fill="#e7bd75">H</text></svg>');}
function csrf_field(){return '<input name="csrf_token" value="fixture">';}
function message($type,$text){echo '<p>'.$text.'</p>';}
$esc=static function($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');};$tr=static function($s){return $s;};
$armory=new Armory(new ItemTooltipService(new ItemCatalogService(new class{public function item(int $group,int $index){return null;}})));
$metadata=['format'=>['codec'=>'muemu-16','layout_id'=>null],'geometry'=>['offset'=>12,'width'=>8],'stats'=>['Class'=>0,'cLevel'=>400,'ResetCount'=>7,'Strength'=>100]];
$codec=new \WebEngine\Backend\Database\Universal\ItemCodecFramework();
$item=$codec->encodeItem(['group'=>0,'index'=>0,'level'=>13,'durability'=>100,'serial'=>'1234'],'muemu-16');
$hex=strtoupper(bin2hex($item.str_repeat(chr(255),1200)));
$listing=['id'=>1,'character_name'=>'Hero','seller'=>'Seller','Class'=>0,'price'=>123,'currency_title'=>'Tokens','inventory_snapshot'=>$hex,'inventory_sha256'=>InventorySnapshot::digest($hex),'snapshot_metadata'=>json_encode($metadata),'created_at'=>'2030-01-01'];
$marketBrowse=['rows'=>[$listing],'has_more'=>false];$page=1;$filters=['class'=>'','min_resets'=>'','max_resets'=>'','currency'=>'','sort'=>'newest'];$query='';
$marketUrl=__BASE_URL__.'character-market/';$marketCurrency=['reference'=>'credit:1','title'=>'Tokens'];$marketConfig=[];$telemetry=['active'=>1,'volume'=>[]];$maximum=32767;
$_SESSION=[];$checks=0;
foreach(['','Buyer'] as $account){
    $characters=[];$current=null;$myListing=null;$marketActiveListings=[];$marketPastSales=[];$purchases=[];
    $marketForm=static function($action,$id=null){echo '<input name="market_action" value="'.$action.'"><input name="request_id" value="fixture">';};
    ob_start();require $root.'/templates/default/inc/character-exchange.php';$html=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    foreach(['//article[contains(@class,"exchange-card")]'=>1,'//*[@data-inspect-armory]'=>1,'//form[@data-exchange-filter]'=>1,'//dialog[@id="exchange-inspection-dialog"]'=>1] as $queryPath=>$expected){if($xpath->query($queryPath)->length!==$expected)throw new RuntimeException('Render failed: '.$queryPath);++$checks;}
    if($account==='Buyer'&&$xpath->query('//input[@name="confirm_purchase"]')->length!==1)throw new RuntimeException('Missing purchase confirmation.');
    if($account===''&&strpos($html,'Sign in to buy')===false)throw new RuntimeException('Guest action missing.');
    ++$checks;
}
$view=$armory->decode($hex,$metadata);
$previewDirectory=null;
if(in_array('--browser-fixture',$argv,true)){
    $previewDirectory=sys_get_temp_dir().'/character-exchange-preview-'.bin2hex(random_bytes(6));mkdir($previewDirectory);
}
foreach(['','Buyer'] as $account){
    foreach(['browse','sell','history','guide'] as $marketTab){
        ob_start();require $root.'/templates/default/inc/character-exchange.php';$tabHtml=ob_get_clean();
        $doc=new DOMDocument();$doc->loadHTML($tabHtml);$xpath=new DOMXPath($doc);
        if($xpath->query('//nav[contains(@class,"exchange-tabs")]/a')->length!==4||$xpath->query('//a[@aria-current="page"]')->length!==1)throw new RuntimeException('Tab navigation failed: '.$marketTab);++$checks;
        $cards=$xpath->query('//article[contains(@class,"exchange-card")]')->length;
        if(($marketTab==='browse'&&$cards!==1)||($marketTab!=='browse'&&$cards!==0))throw new RuntimeException('Tab content separation failed.');++$checks;
        if($marketTab==='sell'&&$account==='Buyer'&&$xpath->query('//input[@name="tab" and @value="sell"]')->length!==1)throw new RuntimeException('Character selection loses sell tab.');
        if($marketTab!=='browse'&&$xpath->query('//form[@data-exchange-filter]')->length!==0)throw new RuntimeException('Browse filters leak into another tab.');++$checks;
        if($previewDirectory!==null&&$account==='Buyer'){
            $styles='';foreach(['vendor/bootstrap-3.4.1.css','character-market.css','item-market.css','character-armory.css','character-exchange.css'] as $sheet)$styles.='<style>'.file_get_contents($root.'/templates/default/css/'.$sheet).'</style>';
            $frame='<style>body{margin:0;background:#090f19;color:#e2e8f0;font-family:Arial,sans-serif;padding:24px}main{max-width:1160px;margin:auto}.btn-primary{background:#3479b7;border-color:#4789c5}a{color:#83bdf0}</style>';
            $script='<script>'.file_get_contents($root.'/templates/default/js/commerce-images.js').file_get_contents($root.'/templates/default/js/item-market.js').file_get_contents($root.'/templates/default/js/character-exchange.js').'</script>';
            file_put_contents($previewDirectory.'/'.$marketTab.'.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$styles.$frame.'</head><body><main>'.$tabHtml.'</main>'.$script.'</body></html>');
        }
    }
}
$marketTab='browse';$account='';$marketBrowse['rows']=[];
ob_start();require $root.'/templates/default/inc/character-exchange.php';$emptyHtml=ob_get_clean();
if(strpos($emptyHtml,'No characters match your filters')===false)throw new RuntimeException('Empty state missing.');++$checks;
$listing['character_name']='<script>alert(1)</script>';$marketBrowse['rows']=[$listing];
ob_start();require $root.'/templates/default/inc/character-exchange.php';$escapedHtml=ob_get_clean();
if(strpos($escapedHtml,'<script>alert(1)</script>')!==false||strpos($escapedHtml,'&lt;script&gt;')===false)throw new RuntimeException('Character name is not escaped.');++$checks;
ob_start();require $root.'/templates/default/inc/armory-inspection.php';$html=ob_get_clean();
if(strpos($html,'role="tablist"')===false||substr_count($html,'armory-bag-cell')!==64)throw new RuntimeException('Inspection grid or tabs missing.');++$checks;
if($previewDirectory!==null)echo 'PREVIEW: '.$previewDirectory.PHP_EOL;
echo 'PASS: '.$checks.' standalone exchange template checks. No installed bootstrap or database.'.PHP_EOL;