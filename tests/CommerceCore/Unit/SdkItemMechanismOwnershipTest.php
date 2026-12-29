<?php
declare(strict_types=1);

return static function(callable $check, callable $throws): void {
    $root=dirname(__DIR__,3);
    $count=0;
    foreach (['Domain','Application'] as $area) {
        $base=$root.'/includes/backend/src/Commerce/'.$area;
        $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension()!=='php') continue;
            $relative=$area.'/'.str_replace('\\','/',substr($file->getPathname(),strlen($base)+1));
            $suffix=str_replace('/','\\',substr($relative,0,-4));
            $sdk='WebEngine\\Backend\\Commerce\\'.$suffix;
            $legacy='ZendaMod\\CommerceCore\\'.$suffix;
            // Exercise both load directions, including the exception and codec families.
            $first=($count%2===0)?$legacy:$sdk;
            $check(class_exists($first),'Transferred class loads: '.$first);
            $canonical=new ReflectionClass($sdk);
            $historical=new ReflectionClass($legacy);
            $check($canonical->getName()===$historical->getName(),'Legacy and SDK names have one type identity: '.$suffix);
            // A file may own the execution, or it may be a compatibility
            // forwarder to the Omniversal SDK that now owns it. What it may
            // never be is a second implementation.
            $own=(string)file_get_contents($file->getPathname());
            $forwarder=strpos($own,'class_alias(')!==false && strpos($own,'namespace ')===false;
            if ($forwarder) {
                $owner=realpath((string)$canonical->getFileName());
                $check($owner!==realpath($file->getPathname()),'Compatibility forwarder owns no execution: '.$suffix);
                $check(strpos(str_replace('\\','/',(string)$owner),'/includes/backend/src/Omniversal/')!==false,'Compatibility forwarder points at the Omniversal SDK owner: '.$suffix);
            } else {
                $check(realpath($canonical->getFileName())===realpath($file->getPathname()),'SDK file owns execution: '.$suffix);
            }
            $shim=(string)file_get_contents($root.'/includes/commerce-core/'.$relative);
            $check(strpos($shim,'class_alias(')!==false && strpos($shim,'namespace ')===false,'Old file cannot execute a second implementation: '.$suffix);
            ++$count;
        }
    }
    $check($count===49,'All 49 executable domain/application implementations transferred');
    $coordinatorClass=new ReflectionClass(\WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator::class);
    $coordinator=$coordinatorClass->newInstanceWithoutConstructor();
    $codecProperty=$coordinatorClass->getProperty('codec');$codecProperty->setAccessible(true);
    $identity=$coordinatorClass->getMethod('codecFingerprintIdentity');$identity->setAccessible(true);
    foreach (['Hex10ByteCodec','Hex16ByteCodec','Hex25ByteCodec','Hex32ByteCodec'] as $name) {
        $codecClass=new ReflectionClass('WebEngine\\Backend\\Commerce\\Domain\\Items\\'.$name);
        $codecProperty->setValue($coordinator,$codecClass->newInstanceWithoutConstructor());
        $check($identity->invoke($coordinator)==='ZendaMod\\CommerceCore\\Domain\\Items\\'.$name,'Pending deliveries retain their exact pre-transfer codec fingerprint identity: '.$name);
    }
    foreach (['includes/backend/src/Database/Universal/UniversalStorageEngine.php','includes/backend/src/Commerce/ItemCommerceRuntime.php'] as $path) {
        $source=(string)file_get_contents($root.'/'.$path);
        $check(strpos($source,'use ZendaMod\\CommerceCore\\Domain')===false,'Storage/runtime resolve SDK mechanisms directly: '.$path);
    }
    foreach (['admincp/modules/commerce_core.php','admincp/modules/commerce_core/context.php','admincp/inc/autodraft.php','modules/character-market.php','includes/backend/src/Character/PublicArmory.php','includes/backend/src/Database/Universal/CompatibilityDashboard.php','includes/backend/src/Modules/SystemModule.php'] as $path) {
        $source=(string)file_get_contents($root.'/'.$path);
        $check(strpos($source,"get('commerce.core')")===false,'Remaining consumer does not resolve legacy runtime: '.$path);
        $check(strpos($source,'omniversalSdk()->itemCommerce()')!==false,'Remaining consumer resolves SDK runtime: '.$path);
    }
};