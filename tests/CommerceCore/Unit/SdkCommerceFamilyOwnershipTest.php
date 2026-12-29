<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\ApprovalReview;

return static function(callable $check,callable $throws):void {
    $root=dirname(__DIR__,3);
    $types=[
        'Admin\\AdminFeatureWorkspace'=>'Commerce\\Admin\\AdminFeatureWorkspace',
        'Admin\\ComponentReadiness'=>'Commerce\\Admin\\ComponentReadiness',
        'Admin\\ConfigProfilesWorkspace'=>'Commerce\\Admin\\ConfigProfilesWorkspace',
        'Admin\\FeatureWorkspace'=>'Commerce\\Admin\\FeatureWorkspace',
        'Admin\\GlobalCatalogWorkspace'=>'Commerce\\Admin\\GlobalCatalogWorkspace',
        'Admin\\WebshopWorkspace'=>'Commerce\\Admin\\WebshopWorkspace',
        'Admin\\Workspace'=>'Commerce\\Admin\\Workspace',
        'Admin\\MediaService'=>'Commerce\\Media\\MediaService',
        'Admin\\GalleryAssetService'=>'Commerce\\Media\\GalleryAssetService',
    ];
    foreach(['AuditLogger','CredentialVault','Guard','UploadSanitizer'] as $name)$types['Security\\'.$name]='Commerce\\Security\\'.$name;
    foreach(['Custom'=>'CustomMssqlAdapter','Kayito97k'=>'Kayito97kAdapter','MuDevs'=>'MuDevsAdapter','MuEmu'=>'MuEmuAdapter','SpkMobile'=>'SpkMobileAdapter'] as $area=>$name)$types['Adapters\\'.$area.'\\'.$name]='Database\\Universal\\Commerce\\Profiles\\'.$area.'\\'.$name;
    $types['Adapters\\AdapterFactory']='Database\\Universal\\Commerce\\AdapterFactory';
    foreach($types as $old=>$new){
        $historical='ZendaMod\\CommerceCore\\'.$old;$canonical='WebEngine\\Backend\\'.$new;
        $check(class_exists($historical),'Historical commerce type loads: '.$old);
        $sdk=new ReflectionClass($canonical);$legacy=new ReflectionClass($historical);
        $check($sdk->getName()===$legacy->getName(),'Exactly one commerce type identity: '.$old);
        $check(realpath($sdk->getFileName())===realpath($root.'/includes/backend/src/'.str_replace('\\','/',$new).'.php'),'SDK owns implementation: '.$old);
        $shim=(string)file_get_contents($root.'/includes/commerce-core/'.str_replace('\\','/',$old).'.php');
        $check(strpos($shim,'class_alias(')!==false&&strpos($shim,'namespace ')===false,'Legacy file is identity only: '.$old);
    }
    foreach(['Commerce','Database/Universal/Commerce'] as $area){
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/includes/backend/src/'.$area,FilesystemIterator::SKIP_DOTS));
        foreach($iterator as $file){if($file->getExtension()!=='php')continue;$source=(string)file_get_contents($file->getPathname());
            $check(strpos($source,'ZendaMod\\CommerceCore\\')===false,'SDK source does not resolve a legacy type: '.$file->getFilename());
        }
    }
    $seeds=require $root.'/includes/backend/src/Database/Universal/Commerce/Resources/webshop-seeds.php';
    $check($seeds===(require $root.'/includes/commerce-core/Resources/webshop-seeds.php'),'Historical seed entry point returns sole SDK definitions.');
    $directory=sys_get_temp_dir().'/sdk-inert-records-'.bin2hex(random_bytes(8));
    mkdir($directory.'/includes/commerce-core/Resources',0700,true);
    $file=$directory.'/includes/commerce-core/Resources/serial-allocators-dynamic.php';
    file_put_contents($file,'<?php throw new LogicException("Generated registry must never execute.");');
    try{
        $records=ApprovalReview::inertRecords($directory);
        $check(count($records)===1&&$records[0]['present']===true&&$records[0]['entries']===null,'Inert reporting observes presence without executing generated PHP.');
        $check($records[0]['grants']==='nothing','Historical records grant no write authority.');
    }finally{unlink($file);rmdir(dirname($file));rmdir($directory.'/includes/commerce-core');rmdir($directory.'/includes');rmdir($directory);}
    $process=proc_open([PHP_BINARY,$root.'/dev/tests/sdk-commerce-independent.php'],[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['pipe','w'],2=>['redirect',1]],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Independent SDK validation process could not start.');
    $output=stream_get_contents($pipes[1]);fclose($pipes[1]);$status=proc_close($process);
    $check($status===0&&strpos($output,'PASS: ')===0,'Independent SDK process refuses legacy autoload and composes commerce: '.$output);
};