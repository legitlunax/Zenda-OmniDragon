<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Adapters\AdapterFactory;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Persistence\RecipeRepository;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;

return static function(callable $check,callable $throws):void{
    $defaults=Settings::defaults();$check(!Settings::validate([])['enabled'],'Clean settings leave all mutations disabled');
    foreach(['enabled','format_verified','allow_unreviewed_serial_allocator'] as $key){$invalid=$defaults;$invalid[$key]='1';$throws(static function()use($invalid){Settings::validate($invalid);},'String flags cannot enable the core');}
    $check(Settings::validate([])['allow_unreviewed_serial_allocator']===false,'Existing settings default serial override off');
    foreach(['item_bytes'=>25,'codec'=>'guessed-32','disconnect_grace_seconds'=>-1,'profile'=>'unknown','password'=>'secret','host'=>'remote'] as $key=>$value){$invalid=$defaults;$invalid[$key]=$value;$throws(static function()use($invalid){Settings::validate($invalid);},'Invalid or credential settings are rejected: '.$key);}
    $invalid=$defaults;$invalid['format_verified']=true;$throws(static function()use($invalid){Settings::validate($invalid);},'Format verification requires evidence');
    $approval=$defaults;$approval['format_verified']=true;$approval['format_evidence']='test';
    $throws(static function()use($approval){Settings::assertFormatApproval($approval);},'A format approval whose evidence is a placeholder is refused before it is saved');
    $approval['format_evidence']='Kayito 97k ten-byte layout verified against the live inventory column width.';
    $check(Settings::assertFormatApproval($approval)===null,'A format approval with substantive evidence is accepted');
    $check(Settings::assertFormatApproval($defaults)===null,'An unverified deployment needs no format evidence');
    $map=$defaults;$map['mappings']=['warehouse'=>['password'=>'pw'],'ext_warehouse'=>['password'=>null]];$check(Settings::validate($map)['mappings']===$map['mappings'],'Vault password column names are mappings, not stored credentials');
    $map['mappings']['warehouse']['password']='actual secret value';$throws(static function()use($map){Settings::validate($map);},'Vault mapping cannot smuggle credential text');
    $invalid=$defaults;$invalid['serial']=['credential'=>'private'];$throws(static function()use($invalid){Settings::validate($invalid);},'Nested credentials cannot enter configuration');
    foreach([0,2000000001,'100'] as $maximum){$invalid=$defaults;$invalid['currencies']=['ZEN'=>['maximum'=>$maximum,'active'=>true]];$throws(static function()use($invalid){Settings::validate($invalid);},'Currency bounds reject unsafe limits');}
    foreach(Presets::profiles() as $id=>$name){$preset=Presets::defaults($id);$input=array_intersect_key($preset,$defaults);$check(Settings::validate($input)['profile']===$id,'Every preset can be saved as a disabled draft: '.$id);}
    $check(StorageService::containerKey('inventory','Warrior',0)!==StorageService::containerKey('inventory','Wizard',0),'Escrow distinguishes each character inventory');
    $check(StorageService::containerKey('ext_warehouse',null,1)!==StorageService::containerKey('ext_warehouse',null,2),'Escrow distinguishes extended vaults');
    $check(StorageService::containerKey('warehouse',null,0)==='warehouse','Primary vault retains its historical escrow identity');
    $check(StorageService::containerKey('warehouse',null,1)==='vault:1','Indexed warehouse models have a numbered escrow identity');
    $check(StorageService::containerKey('warehouse',null,1)!==StorageService::containerKey('warehouse',null,2),'Indexed warehouse identities cannot collide across vault numbers');
    foreach(['warehouse','ext_warehouse'] as $kind){
        foreach([-1,1001] as $number)$throws(static function()use($kind,$number){StorageService::containerKey($kind,null,$number);},'Vault identity rejects out-of-range numbers');
        $throws(static function()use($kind){StorageService::containerKey($kind,'Hero',0);},'Account vault identity rejects a character');
    }
    $throws(static function(){StorageService::containerKey('ext_warehouse',null,1001);},'Vault bounds agree with the adapter');
    $temporary=sys_get_temp_dir().'/zm-core-config-'.bin2hex(random_bytes(8));mkdir($temporary,0700);
    try{
        $repository=new Repository($temporary);$calls=0;
        $core=new Bootstrap($repository,static function()use(&$calls){++$calls;throw new RuntimeException('No database in composition test');},$temporary);
        $check($calls===0,'Constructing the Core never opens a database');
        $kernel=new Kernel($temporary,$repository);$resolved=$kernel->services()->get('commerce.core');
        $check($resolved instanceof \WebEngine\Backend\Commerce\ItemCommerceRuntime,'Kernel lazily registers the SDK-owned runtime without a connection');
        $check($resolved===$kernel->omniversalSdk()->itemCommerce(),'Historical service ID and SDK share one runtime authority');
        $throws(static function()use($core){$core->connection();},'Explicit database resolution reports the injected failure');$check($calls===1,'Connection resolution is explicit');
    }finally{rmdir($temporary);}

    // DatabaseCompatibilityValidator verification
    $emptyDb = new class implements SqlConnectionInterface {
        public function driver(): string { return 'pdo_sqlsrv'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array { return []; }
        public function fetchOne(string $sql, array $params = []): ?array { return ['engine_edition' => 3, 'database_name' => 'MuOnline']; }
        public function execute(string $sql, array $params = []): int { return 0; }
        public function transaction(callable $operation) { return $operation($this); }
    };
    $validator = new \ZendaMod\CommerceCore\Domain\Diagnostics\DatabaseCompatibilityValidator($emptyDb);
    $activeSettings = Presets::defaults('kayito97k');
    $activeSettings['subsystems']['storage'] = true;
    $report = $validator->validate($activeSettings);
    $check($report['subsystems']['storage']['compatible'] === false, 'Storage subsystem reports incompatible against empty database metadata');
    $check($report['compatible'] === false, 'Overall compatibility fails when enabled subsystem is incompatible');
    $throws(static function () use ($validator, $activeSettings) {
        $validator->assertCompatible($activeSettings);
    }, 'assertCompatible throws DomainException when enabled storage subsystem lacks database tables');
};
