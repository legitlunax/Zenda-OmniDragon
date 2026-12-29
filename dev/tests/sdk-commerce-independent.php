<?php
declare(strict_types=1);

// Deliberately do not load backend/autoload.php: this process refuses all legacy
// Commerce Core classes and loads only canonical SDK implementations.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{
    if(strpos($class,'ZendaMod\\CommerceCore\\')===0)throw new LogicException('Legacy execution dependency: '.$class);
    $prefix='WebEngine\\Backend\\';
    if(strpos($class,$prefix)!==0)return;
    $relative=substr($class,strlen($prefix));
    if(!preg_match('/^[A-Za-z0-9_\\\\]+$/D',$relative))return;
    $path=$root.'/includes/backend/src/'.str_replace('\\','/',$relative).'.php';
    if(is_file($path))require_once $path;
});
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$directory=sys_get_temp_dir().'/sdk-commerce-isolated-'.bin2hex(random_bytes(8));mkdir($directory,0700);
try {
    // The SDK tree is scanned as a whole: the item codecs, the codec contract
    // and the 2D packing engine moved into it, so the SDK must still compose
    // every one of its types without the legacy package.
    foreach (['Commerce','Database/Universal/Commerce','Omniversal'] as $area) {
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/includes/backend/src/'.$area,FilesystemIterator::SKIP_DOTS));
        foreach($iterator as $file){
            if($file->getExtension()!=='php')continue;
            $source=(string)file_get_contents($file->getPathname());
            if(!preg_match('/namespace\s+([^;]+);/',$source,$namespace)||!preg_match('/^(?:abstract |final )?(class|interface|trait)\s+(\w+)/m',$source,$type))continue;
            $name=trim($namespace[1]).'\\'.$type[2];
            $check(class_exists($name)||interface_exists($name)||trait_exists($name),'Canonical type loads independently: '.$name);
        }
    }
    $db=new class implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
        public array $reads=[];
        public function driver():string{return 'pdo_sqlsrv';}
        public function inTransaction():bool{return false;}
        public function fetchOne(string $sql,array $params=[]):?array{$this->reads[]=$sql;return null;}
        public function fetchAll(string $sql,array $params=[]):array{$this->reads[]=$sql;return [];}
        public function execute(string $sql,array $params=[]):int{throw new LogicException('No writes authorized by composition.');}
        public function transaction(callable $operation){throw new LogicException('No transaction authorized by composition.');}
    };
    $configuration=new \WebEngine\Backend\Config\Repository($directory);
    $configuration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]);
    // Commerce never works by itself: the isolated composition is given the
    // authority production requires, an activated universal draft.
    require_once __DIR__.'/Support/DraftAuthority.php';
    CommerceCoreDraftAuthority::activate($configuration);
    $providers=[];
    $features=new \WebEngine\Backend\Commerce\ItemCommerceFeatures(static function(string $id)use(&$providers):object{
        $providers[]=$id;
        if($id==='payments.shop')return new class{public function isActive():bool{return false;}};
        if($id==='community.rewards')return new class{public function isActive():bool{return false;}};
        if($id==='account.lottery')return new class{public function installed():bool{return false;}};
        if($id==='account.gift_codes')return new class{public function enabled():bool{return false;}};
        throw new RuntimeException('Synthetic unavailable provider.');
    });
    $runtime=new \WebEngine\Backend\Commerce\ItemCommerceRuntime($configuration,static function()use($db){return $db;},$root,'dbo',null,[],static function($api)use($features):void{$features->bind($api);});
    $check($db->reads===[]&&$providers===[],'SDK runtime construction is lazy.');
    $api=$runtime->api();
    // The commerce adapter is the one every commerce application is composed
    // from, so its configuration is the authority of all of them. The profile
    // preset names different tables, so an adapter that answered with the
    // preset could not be serving the activated draft.
    $adapter=$runtime->adapter();
    $adapterMapping=$adapter->mapping();
    $check($adapterMapping['mappings']['warehouse']['table']==='Vaults','The commerce adapter serves the vault table the activated draft carries.');
    $check($adapterMapping['mappings']['character']['table']==='Heroes','The commerce adapter serves the character table the activated draft carries.');
    $check($adapterMapping['mappings']['account']['table']==='SiteAccounts','The commerce adapter serves the account table the activated draft carries.');
    $check($adapterMapping['item_bytes']===16&&$adapterMapping['codec']==='muemu-16','The commerce adapter serves the item format the activated draft carries.');
    $check(\WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu')['mappings']['warehouse']['table']==='warehouse','The profile preset names a different vault table, so the adapter cannot be reading the preset.');
    $check($adapterMapping['mappings']['warehouse']['table']!==\WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu')['mappings']['warehouse']['table'],'The commerce adapter answers with the draft, not with the preset.');
    $check($runtime->webshopApplication() instanceof \WebEngine\Backend\Commerce\Contracts\WebshopApplicationInterface,'The Webshop application is composed from that adapter.');
    $check($runtime->marketApplication() instanceof \WebEngine\Backend\Commerce\Contracts\MarketApplicationInterface,'The Item Market application is composed from that adapter.');
    $check($runtime->workshopApplication() instanceof \WebEngine\Backend\Commerce\Contracts\WorkshopApplicationInterface,'The Workshop application is composed from that adapter.');
    $check($api===$runtime->api(),'One SDK API authority per runtime.');
    $check($api->features()===['store','rewards','lottery','gift_codes']&&$providers===[],'All bound commerce features compose without provider calls.');
    $check($api->store()->isActive()===false,'Disabled VIP store stays disabled.');
    $check($api->rewards()->isActive()===false,'Disabled Community Rewards stays disabled.');
    $check($api->lottery()->installed()===false,'Uninstalled lottery stays unavailable.');
    $check($api->giftCodes()->enabled()===false,'Disabled gift codes stay disabled.');
    $check($providers===['payments.shop','community.rewards','account.lottery','account.gift_codes'],'Each commerce feature resolves only its own provider on demand.');
    $workspace=new \WebEngine\Backend\Commerce\Admin\Workspace($runtime,static function()use($api){return $api;});
    $check($workspace->coreRoot()===$root,'SDK administration retains deployment root.');
    $check($runtime->galleryAssets() instanceof \WebEngine\Backend\Commerce\Media\GalleryAssetService,'Gallery import composes independently.');
    $check($runtime->itemImagePublisher() instanceof \WebEngine\Backend\Commerce\Media\ItemImagePublisher,'Publication composes independently.');
    $check($runtime->itemImageMaintenance() instanceof \WebEngine\Backend\Commerce\Media\ItemImageMaintenance,'Maintenance composes independently.');
    $seeds=require $root.'/includes/backend/src/Database/Universal/Commerce/Resources/webshop-seeds.php';
    $check(is_array($seeds['categories']??null)&&count($seeds['categories'])>0,'SDK owns Webshop seed definitions.');
    foreach(get_included_files() as $file)$check(stripos(str_replace('\\','/',$file),'/includes/commerce-core/')===false,'No legacy file included: '.$file);
    echo 'PASS: '.$checks.' independent SDK commerce composition checks. Synthetic services; legacy Commerce Core autoload refused.'.PHP_EOL;
} finally {
    foreach(scandir($directory) as $entry){if($entry!=='.'&&$entry!=='..')unlink($directory.'/'.$entry);}rmdir($directory);
}