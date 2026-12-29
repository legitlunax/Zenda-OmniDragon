<?php
declare(strict_types=1);
/** Restore the omitted class in a local YAK Pro package; no CMS/SQL/payment boot. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,3).'/src/bootstrap.php';

$target=realpath($argv[1]??''); $workspace=null;
try {
    $parent=str_replace('\\','/',realpath(\ZendaMU\Owner\WORKSPACE)).'/';
    $resolved=str_replace('\\','/',$target?:'').'/';
    if(!$target||is_link($argv[1])||strncasecmp($resolved,$parent,strlen($parent))!==0||$resolved===$parent)throw new RuntimeException('Select a nested package inside htdocs.');
    $metadata=json_decode(file_get_contents($target.'/build-info.json'),true,32,JSON_THROW_ON_ERROR);
    if(($metadata['encoder']['engine']??null)!=='YAK Pro'||!is_file($target.'/includes/commercial-license.php'))throw new RuntimeException('The target must be an existing YAK Pro commercial package.');
    $relative='includes/backend/src/Payments/Runtime.php'; $destination=$target.'/'.$relative;
    if(file_exists($destination)||is_link($destination))throw new RuntimeException('The payment runtime already exists; no file was overwritten.');
    $patch=realpath(dirname(__DIR__).'/artifacts').'/payment-runtime-fix.zip';
    if(file_exists($patch))throw new RuntimeException('The patch ZIP already exists; no artifact was overwritten.');
    $workspace=\ZendaMU\Owner\ROOT.'/workspaces/payment-repair-'.bin2hex(random_bytes(8));
    if(!mkdir($workspace,0700))throw new RuntimeException('Cannot create the isolated repair workspace.');
    $encoded=$workspace.'/Runtime.php';
    (new \ZendaMU\Owner\YakProEncoder())->encode(\ZendaMU\Owner\WEBSITE.'/'.$relative,$encoded,"require_once dirname(__DIR__, 4).'/includes/commercial-license.php';");
    $hash=hash_file('sha256',$encoded);
    $readme="Payment runtime packaging repair\n\nExtract this ZIP into the existing CMS root (the website folder on the affected installation). It adds includes/backend/src/Payments/Runtime.php. The file is YAK Pro protected and uses the existing domain license. Existing configuration, license and account/payment data are not replaced.\n\nThe generator is also corrected: future packages include the class and verify that it can be autoloaded before release.\n\nRuntime.php SHA-256: ".$hash."\n";
    $zip=new ZipArchive();
    if($zip->open($patch,ZipArchive::CREATE|ZipArchive::EXCL)!==true||!$zip->addFile($encoded,$relative)||!$zip->addFromString('PAYMENT-RUNTIME-FIX.txt',$readme)||!$zip->close())throw new RuntimeException('Cannot create the payment runtime patch ZIP.');
    $verify=new ZipArchive();
    if($verify->open($patch,ZipArchive::CHECKCONS)!==true||!hash_equals($hash,hash('sha256',$verify->getFromName($relative))))throw new RuntimeException('Patch ZIP integrity verification failed.');
    $verify->close();
    $handle=fopen($destination,'x');
    if(!$handle)throw new RuntimeException('Cannot exclusively create the missing class file.');
    try { $bytes=file_get_contents($encoded); if(fwrite($handle,$bytes)!==strlen($bytes))throw new RuntimeException('Cannot restore the complete class file.'); }
    finally { fclose($handle); }
    if(!hash_equals($hash,hash_file('sha256',$destination)))throw new RuntimeException('Restored class integrity check failed.');
    $code='<?php putenv('.var_export('ZENDAMU_LICENSE_HOST='.(string)$metadata['domain'],true).'); require '.var_export($target.'/includes/backend/autoload.php',true).'; echo class_exists("WebEngine\\\\Backend\\\\Payments\\\\Runtime")?"PAYMENT_RUNTIME_AUTOLOAD_OK":"FAILED";';
    $process=proc_open([PHP_BINARY,'-n','-d','display_errors=0','-d','log_errors=0'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Cannot verify the repaired package class.');
    fwrite($pipes[0],$code);fclose($pipes[0]);$result=stream_get_contents($pipes[1]);fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($process);
    if($exit!==0||$result!=='PAYMENT_RUNTIME_AUTOLOAD_OK')throw new RuntimeException('The repaired package cannot autoload its payment runtime.');
    echo json_encode(['restored'=>$relative,'autoload_verified'=>true,'patch'=>str_replace('\\','/',$patch),'sha256'=>$hash,'checkout_executed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
} finally {
    if($workspace!==null) {
        $owned=realpath(\ZendaMU\Owner\ROOT.'/workspaces');$cleanup=realpath($workspace);
        if(!$owned||!$cleanup||is_link($workspace)||strncasecmp(str_replace('\\','/',$cleanup),str_replace('\\','/',$owned).'/',strlen($owned)+1)!==0)throw new RuntimeException('Unsafe repair-workspace cleanup.');
        foreach(new DirectoryIterator($workspace) as $file){if($file->isDot())continue;if(!$file->isFile()||$file->isLink())throw new RuntimeException('Unexpected repair workspace entry.');unlink($file->getPathname());}rmdir($workspace);
    }
}
