<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\ItemCommerceRuntime;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\ItemCommerceInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use ZendaMod\CommerceCore\Bootstrap;

return static function(callable $check, callable $throws): void {
    $never = static function() { throw new RuntimeException('No installed connection is permitted.'); };
    $bare = new OmniversalSdk($never, $never);
    $throws(static function()use($bare):void{$bare->itemCommerce();},'Unconfigured item commerce refuses instead of resolving legacy Bootstrap',LogicException::class);
    $check(!$bare->architecture()['gateways']['item_commerce']['configured'],'SDK reports unconfigured runtime honestly');
    $directory=sys_get_temp_dir().'/sdk-item-runtime-'.bin2hex(random_bytes(8));mkdir($directory,0700);
    try {
        $repository=new Repository($directory);
        $kernel=new Kernel($directory,$repository);
        $kernel->services()->replace('commerce.core',$never);
        $runtime=$kernel->omniversalSdk()->itemCommerce();
        $check($runtime instanceof ItemCommerceRuntime && $runtime instanceof ItemCommerceInterface,'SDK resolves its own executable composition without the legacy core service');
        $check($runtime===$kernel->omniversalSdk()->itemCommerce(),'SDK runtime identity is stable');
        $check($kernel->omniversalSdk()->architecture()['gateways']['item_commerce']['resolved'],'Composition reports resolved runtime without claiming SQL readiness');
        $check($runtime->vocabulary()->groups()!==[],'Structural vocabulary remains connection free');
        $calls=0;
        $connection=static function()use(&$calls){++$calls;throw new RuntimeException('Injected offline refusal.');};
        $direct=new ItemCommerceRuntime($repository,$connection,$directory);
        $legacy=new Bootstrap($repository,$connection,$directory);
        $check($calls===0,'Both construction paths remain connection free');
        $check($direct->root()===$legacy->root() && $direct->schema()===$legacy->schema(),'Legacy compatibility delegates preserve deployment identity');
        $check($direct->vocabulary()->groups()===$legacy->vocabulary()->groups(),'Legacy delegates preserve structural behavior');
        foreach ([$direct,$legacy] as $entry) {
            foreach (['webshopApplication','marketApplication','workshopApplication','multiWarehouse','catalog'] as $operation) {
                $throws(static function()use($entry,$operation):void{$entry->$operation();},'Unavailable '.$operation.' refuses without synthetic success',RuntimeException::class);
            }
        }
        $check($calls===10,'Each explicit operation resolves only its owning injected session');
        foreach ((new ReflectionClass(Bootstrap::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isConstructor()) continue;
            $check(method_exists(ItemCommerceRuntime::class,$method->getName()),'SDK runtime preserves legacy public operation '.$method->getName());
        }
        $source=(string)file_get_contents(dirname(__DIR__,3).'/includes/commerce-core/Bootstrap.php');
        $check(strpos($source,'new Domain\\')===false && strpos($source,'new Application\\')===false,'Legacy Bootstrap cannot construct a competing domain/application mechanism');
        $root=dirname(__DIR__,3);
        foreach (['modules/usercp/webshop.php','modules/usercp/itemmarket.php','modules/usercp/workshop.php','includes/backend/src/Modules/CommerceModule.php'] as $file) {
            $source=(string)file_get_contents($root.'/'.$file);
            $check(strpos($source,'omniversalSdk()->itemCommerce()')!==false,'Consumer uses SDK item runtime: '.$file);
            $check(strpos($source,"get('commerce.core')")===false,'Consumer has no legacy core fallback: '.$file);
        }
    } finally { rmdir($directory); }
};