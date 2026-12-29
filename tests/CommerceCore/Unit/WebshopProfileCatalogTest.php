<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Webshop\ProfileCatalog;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Config\GameplayProfiles;
use ZendaMod\CommerceCore\Adapters\Presets;
require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

return static function (callable $check, callable $throws): void {
    $items = new ItemCatalogService(new class {
        public bool $ready = true;
        public function active(): ?array { return ['id' => 1]; }
        public function item(int $group, int $index): ?array { return ['name' => 'Deployed item ' . $group . ':' . $index]; }
    });
    $caps = Presets::defaults('muemu')['capabilities'];
    $settings = GameplayProfiles::webshop('s6', ['profile_level'=>'11','profile_exc'=>'2','profile_additional'=>'16','profile_sockets'=>'0'], $caps);
    $plan = ProfileCatalog::plan('s6', $settings, $caps, $items);
    $check(count($plan['products']) > 0 && count($plan['packages']) === 2, 'Profile plans products and complete starter packages.');
    foreach ($plan['packages'] as $package) foreach ($package['items'] as $member) {
        $check($member['item_level'] === 11 && $member['item_additional'] === 4 && $member['item_excellent'] === 3,
            'Package contents follow the chosen limits, not seed +15/full-excellent defaults.');
    }
    $missing = new ItemCatalogService(new class {
        public function active(): ?array { return ['id'=>1]; }
        public function item(int $group, int $index): ?array { return $group === 7 ? null : ['name'=>'Available']; }
    });
    $check(ProfileCatalog::plan('s6', $settings, $caps, $missing)['packages'] === [], 'A missing armor member skips the whole package.');
    $wideSettings = GameplayProfiles::webshop('s6', ['profile_level'=>'15','profile_exc'=>'6','profile_additional'=>'28','profile_sockets'=>'0'], $caps);
    $variantOptions = ['profile_catalog_mode'=>'fixed','profile_variant_levels'=>'11,13,15,11','profile_variant_exc'=>'0,2,6'];
    $variantPlan = ProfileCatalog::plan('s6', $wideSettings, $caps, $items, $variantOptions);
    $check(count($variantPlan['packages']) === 18, 'Three levels and three Excellent counts create nine distinct variants of each starter package.');
    $skus=[];
    foreach($variantPlan['products'] as $product){
        $check(!isset($skus[$product['sku']])&&strlen($product['sku'])<=64,'Variant SKUs are unique and bounded.');$skus[$product['sku']]=true;
        if(!empty($product['is_stackable']))continue;
        $check($product['min_level']===$product['item_level']&&$product['max_level']===$product['item_level']
            &&$product['min_exc_options']===$product['max_exc_options']&&$product['item_excellent']===$product['allowed_exc_mask'],
            'Fixed variants lock the purchased level and Excellent vector rather than only changing labels.');
    }
    foreach([['profile_variant_levels'=>'16'],['profile_variant_exc'=>'7'],['profile_variant_levels'=>['11']],['profile_variant_exc'=>'1,,2'],['profile_catalog_source'=>'unknown']] as $bad){
        $throws(static function()use($wideSettings,$caps,$items,$variantOptions,$bad):void{ProfileCatalog::plan('s6',$wideSettings,$caps,$items,array_replace($variantOptions,$bad));},'Invalid variant request is rejected before writes.',DomainException::class);
    }
    $equipmentItems = new ItemCatalogService(new class {
        public function active():?array{return ['id'=>8];}
        public function items(int $version,int $limit):array{
            if($version!==8||$limit!==0)throw new RuntimeException('Full active catalog required.');
            return [['item_group'=>0,'item_index'=>250,'name'=>'Custom sword','max_level'=>13,'class_flags'=>[0,1],'max_durability'=>70],
                ['item_group'=>7,'item_index'=>2,'name'=>'Custom helm','max_level'=>15,'class_flags'=>[1,0],'max_durability'=>60],
                ['item_group'=>12,'item_index'=>1,'name'=>'Wing'],['item_group'=>4,'item_index'=>7,'name'=>'Arrow'],
                ['item_group'=>0,'item_index'=>512,'name'=>'Out of range']];
        }
        public function item(int $group,int $index):?array{return ['name'=>'Deployed '.$group.':'.$index,'max_level'=>$group===0?13:15];}
    });
    $equipmentOptions=array_replace($variantOptions,['profile_catalog_source'=>'equipment']);
    $equipmentPlan=ProfileCatalog::plan('97d',$wideSettings,$caps,$equipmentItems,$equipmentOptions);
    $check(count($equipmentPlan['products'])===15&&$equipmentPlan['packages']===[]&&$equipmentPlan['skipped']===3,
        'Full active catalog includes custom equipment regardless of era, excludes unsafe categories, and skips variants above item limits.');
    foreach($equipmentPlan['products'] as $product)$check(!$product['allow_skill']&&!$product['allow_ancient']&&!$product['allow_harmony']&&!$product['max_sockets']&&$product['class_mask']>0,
        'Inferred equipment retains class eligibility and never guesses Skill or advanced-option compatibility.');
    $validator=new \ZendaMod\CommerceCore\Domain\Items\ItemCompatibilityValidator($equipmentItems,['capabilities'=>$caps]);
    foreach($equipmentPlan['products'] as $product){
        $vector=['group'=>$product['item_group'],'index'=>$product['item_index'],'level'=>$product['item_level'],'excellent'=>$product['item_excellent'],'additional'=>$product['item_additional']];
        $check($validator->validate($vector,$product)['valid'],'Every generated fixed equipment variant passes the checkout compatibility validator.');
        $check(!$validator->validate(array_replace($vector,['level'=>$vector['level']-1]),$product)['valid'],'Checkout rejects a level different from the fixed variant.');
        $check(!$validator->validate(array_replace($vector,['excellent'=>$vector['excellent']===0?1:0]),$product)['valid'],'Checkout rejects an Excellent vector different from the fixed variant.');
    }
    $oversized=new ItemCatalogService(new class {
        public function active():?array{return ['id'=>1];}
        public function items(int $version,int $limit):array{
            $rows=[];for($group=0;$group<5;++$group)for($index=0;$index<450;++$index)$rows[]=['item_group'=>$group,'item_index'=>$index,'name'=>'Equipment','max_level'=>15];return $rows;
        }
        public function item(int $group,int $index):?array{return ['name'=>'Equipment','max_level'=>15];}
    });
    $throws(static function()use($wideSettings,$caps,$oversized):void{ProfileCatalog::plan('s6',$wideSettings,$caps,$oversized,['profile_catalog_source'=>'equipment']);},
        'Oversized catalog loads fail instead of silently truncating the active import.',DomainException::class);
    $inactive = new ItemCatalogService(new class { public function active(): ?array { return null; } });
    $throws(static function () use ($settings,$caps,$inactive): void { ProfileCatalog::plan('s6',$settings,$caps,$inactive); }, 'Active catalog required.', DomainException::class);
    $db = new class implements SqlConnectionInterface {
        use CommerceCoreSyntheticCatalog;
        public bool $active = false;
        public bool $failAudit = false;
        public bool $failCommit = false;
        public array $audit = [];
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return $this->active; }
        public function fetchAll(string $sql,array $params=[]): array {
            $rows=$this->catalogRead($sql,$params);
            if($rows===null)throw new RuntimeException('Unexpected profile fixture read.');
            return $rows;
        }
        public function fetchOne(string $sql,array $params=[]): ?array { return $this->fetchAll($sql,$params)[0]??null; }
        public function execute(string $sql,array $params=[]): int {
            if(!$this->active)throw new RuntimeException('Write outside transaction.');
            if(strpos($sql,'ZendaWeb_audit_logs')!==false){if($this->failAudit)throw new RuntimeException('Injected audit failure.');$this->audit[]=$params;return 1;}
            $count=$this->catalogWrite($sql,$params);
            if($count===null)throw new RuntimeException('Unexpected profile fixture write.');
            return $count;
        }
        public function transaction(callable $operation) {
            if($this->active)throw new LogicException('Nested transaction.');
            $before=[$this->catalogProducts,$this->catalogPackages,$this->catalogMembers,$this->catalogListings,$this->audit];
            $this->active=true;
            try{$result=$operation();if($this->failCommit)throw new RuntimeException('Injected commit failure.');return $result;}catch(Throwable $error){[$this->catalogProducts,$this->catalogPackages,$this->catalogMembers,$this->catalogListings,$this->audit]=$before;throw $error;}finally{$this->active=false;}
        }
    };
    $db->catalogInstalled=true;
    $catalog=new GlobalItemCatalog($db,'dbo',$items);
    $load=static function(int $price=100)use($db,$catalog,$plan):array {
        return $db->transaction(static function()use($db,$catalog,$plan,$price):array{return ProfileCatalog::apply($db,'dbo',$catalog,$plan,'ZEN',$price,'Owner','127.0.0.1');});
    };
    $db->failAudit=true;
    try{$load();throw new LogicException('Audit failure not injected.');}catch(RuntimeException $error){$check($error->getMessage()==='Injected audit failure.','Audit failure rejects the whole catalog load.');}
    $check($db->catalogProducts===[]&&$db->catalogPackages===[]&&$db->catalogMembers===[]&&$db->catalogListings===[], 'Failure rolls back every definition, member and listing.');
    $db->failAudit=false;
    $counts=$load();
    $check($counts['products']===count($plan['products'])&&$counts['packages']===2&&$counts['listings']===$counts['products']+2,'Creates real global definitions and Webshop listings.');
    foreach($db->catalogListings as $listing){
        $expected=100;
        if($listing['target_kind']==='package'){$quantity=0;foreach($db->catalogMembers as $member)if($member['package_id']===$listing['target_id'])$quantity+=$member['quantity'];$expected=100*$quantity;}
        $check($listing['currency_code']==='ZEN'&&$listing['price']===$expected&&$listing['is_enabled']===1,'New sale listing uses selected currency and quantity-based price.');
    }
    $before=[$db->catalogProducts,$db->catalogPackages,$db->catalogMembers,$db->catalogListings];
    $counts=$load(200);
    $check($counts['products']===0&&$counts['packages']===0&&$counts['listings']===0,'Reload creates no duplicates.');
    $check([$db->catalogProducts,$db->catalogPackages,$db->catalogMembers,$db->catalogListings]===$before,'Reload never rewrites existing prices or definitions.');
    $variantLoad=static function()use($db,$catalog,$variantPlan):array{return $db->transaction(static function()use($db,$catalog,$variantPlan):array{return ProfileCatalog::apply($db,'dbo',$catalog,$variantPlan,'ZEN',150,'Owner','127.0.0.1');});};
    $variantCounts=$variantLoad();
    $check($variantCounts['products']>0&&$variantCounts['packages']===18,'New level/Excellent configurations coexist with existing starter products and packages.');
    $snapshot=[$db->catalogProducts,$db->catalogPackages,$db->catalogMembers,$db->catalogListings];
    $repeat=$variantLoad();
    $check($repeat['products']===0&&$repeat['packages']===0&&$repeat['listings']===0&&$snapshot===[$db->catalogProducts,$db->catalogPackages,$db->catalogMembers,$db->catalogListings],
        'Repeated identical variants preserve definitions, prices and stock without duplication.');

    $root=sys_get_temp_dir().'/webshop-profile-catalog-'.bin2hex(random_bytes(6));
    mkdir($root.'/includes/config/modules',0700,true);
    $path=\ZendaMod\CommerceCore\Config\WebshopSettings::path($root);
    try{
        $db->seedCatalog();
        $core=new class($root,$caps,$items,$db){
            private string $root;private array $caps;private ItemCatalogService $items;private SqlConnectionInterface $db;
            public function __construct($root,$caps,$items,$db){$this->root=$root;$this->caps=$caps;$this->items=$items;$this->db=$db;}
            public function root():string{return $this->root;}
            public function settings():array{return ['currencies'=>['ZEN'=>['active'=>true]]];}
            public function adapter(){return new class($this->caps){private array $caps;public function __construct($caps){$this->caps=$caps;}public function capabilities():array{return $this->caps;}};}
            public function catalog():ItemCatalogService{return $this->items;}
            public function connection():SqlConnectionInterface{return $this->db;}
            public function schema():string{return 'dbo';}
        };
        $initial=array_replace(\ZendaMod\CommerceCore\Config\WebshopSettings::defaults(),['active'=>'0','shop_title'=>'Keep my store']);
        \ZendaMod\CommerceCore\Config\WebshopSettings::write($path,$initial);
        $loader=new \ZendaMod\CommerceCore\Admin\ConfigProfilesWorkspace($core);
        $input=['commerce_action'=>'load_webshop_profile','config_profile'=>'s6','confirm'=>'1','profile_create_catalog'=>'1',
            'profile_level'=>'11','profile_exc'=>'2','profile_additional'=>'16','profile_sockets'=>'0','profile_base_price'=>'100','profile_currency'=>'ZEN'];
        $db->failCommit=true;
        $throws(static function()use($loader,$input):void{$loader->dispatch($input,'Owner','127.0.0.1');},'Commit failure rejects profile action.',RuntimeException::class);
        $check(\ZendaMod\CommerceCore\Config\WebshopSettings::read($path)===$initial,'Failed commit restores the previous settings file.');
        $check($db->catalogProducts===[]&&$db->catalogPackages===[]&&$db->catalogListings===[],'Failed profile action leaves no catalog entries.');
        $db->failCommit=false;
        $notice=$loader->dispatch($input,'Owner','127.0.0.1');
        $saved=\ZendaMod\CommerceCore\Config\WebshopSettings::read($path);
        $check(count($db->catalogProducts)>0&&count($db->catalogPackages)===2&&count($db->catalogListings)>2,'Confirmed profile action creates global definitions and sale listings.');
        $check($saved['maker_base_price']==='100'&&$saved['active']==='0'&&$saved['shop_title']==='Keep my store','Profile saves pricing while preserving store activation and branding.');
        $check(strpos($notice['message'],'2 packages')!==false&&strpos($notice['message'],'enabled Webshop listings')!==false,'Profile notice reports created catalog and listing counts.');
        $count=count($db->catalogListings);
        $loader->dispatch($input,'Owner','127.0.0.1');
        $check(count($db->catalogListings)===$count,'Full loader reload is idempotent.');
    }finally{
        if(is_file($path))unlink($path);
        rmdir($root.'/includes/config/modules');rmdir($root.'/includes/config');rmdir($root.'/includes');rmdir($root);
    }
};