<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$website=dirname(__DIR__,2);
$private=dirname($website);
// Retain backups before each owner-source mutation; no keys or owner records are read.
function neutralWrite(string $path,string $text): void {
    global $private;
    if(file_get_contents($path)===$text)return;
    $backup=$private.'/backups/commercial-neutral-final/'.substr($path,strlen($private)+1);
    if(!is_file($backup)){if(!is_dir(dirname($backup)))mkdir(dirname($backup),0700,true);copy($path,$backup);}
    file_put_contents($path,$text);
}
$builder=$private.'/src/Builder.php';
$text=file_get_contents($builder);
$text=str_replace('ZendaMU license validation failed.','Website license validation failed.',$text);
neutralWrite($builder,$text);
$art=$private.'/defaults/private/branding';
if(!is_dir($art))mkdir($art,0700,true);
if(!is_file($art.'/logo.png'))copy($website.'/templates/default/favicon.png',$art.'/logo.png');
$manifestSource=$private.'/src/Manifest.php';
$text=file_get_contents($manifestSource);
$text=str_replace("if (strpos(\$relative,'private/php-runtime/')===0) continue;", "if (strpos(\$relative,'private/php-runtime/')===0 || strpos(\$relative,'private/branding/')===0) continue;",$text);
$needle='        ksort($entries);';
$addition="        \$entries['templates/default/img/logo.png']=['origin'=>'defaults','source'=>'private/branding/logo.png','mode'=>'editable','sha256'=>hash_file('sha256',ROOT.'/defaults/private/branding/logo.png')];\n";
if(strpos($text,$addition)===false)$text=str_replace($needle,$addition.$needle,$text);
neutralWrite($manifestSource,$text);
require $private.'/src/bootstrap.php';
// Report all changed sources before refreshing, without printing configuration contents.
$previous=\ZendaMU\Owner\Manifest::load();
$changed=[];
foreach($previous['files'] as $path=>$entry){
    try{\ZendaMU\Owner\Manifest::source($entry);}catch(Throwable $error){$changed[]=$path;}
}
$previousPath=$private.'/backups/commercial-neutral-final/previous-manifest.json';
if(!is_file($previousPath)) {
    $backupDirectory=dirname($previousPath);
    if(!is_dir($backupDirectory) && !mkdir($backupDirectory,0700,true) && !is_dir($backupDirectory))throw new RuntimeException('Cannot create the private manifest backup directory.');
    $previousJson=json_encode($previous,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    if(file_put_contents($previousPath,$previousJson,LOCK_EX)!==strlen($previousJson))throw new RuntimeException('Cannot preserve the previous release manifest.');
}
$next=\ZendaMU\Owner\Manifest::create();
\ZendaMU\Owner\Manifest::assertCleanConfigurations($private.'/defaults');
$audit=\ZendaMU\Owner\PackageRequirements::auditManifest($next);
foreach($next['files'] as $entry)\ZendaMU\Owner\Manifest::source($entry);
echo json_encode(['version'=>$next['cms_version'],'files'=>count($next['files']),'changed_sources'=>$changed,'added'=>array_values(array_diff(array_keys($next['files']),array_keys($previous['files']))),'removed'=>array_values(array_diff(array_keys($previous['files']),array_keys($next['files']))),'required'=>count($audit['required_files'])],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
