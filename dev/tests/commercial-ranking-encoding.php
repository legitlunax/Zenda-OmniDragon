<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);
$commercialBootstrap = is_file(dirname($root).'/src/bootstrap.php')
    ? dirname($root).'/src/bootstrap.php'
    : 'C:/xampp/_references/ZendaMod/license/private/commercial/src/bootstrap.php';
require $commercialBootstrap;
$workspace=realpath(\ZendaMU\Owner\ROOT.'/workspaces');
$temporary=$workspace.'/branding-renderer-'.bin2hex(random_bytes(8));
mkdir($temporary,0700);
try {
    $encoder=new \ZendaMU\Owner\YakProEncoder();
    $output=$temporary.'/Renderer.php';
    $encoder->encode($root.'/includes/backend/src/Rankings/Renderer.php',$output,null);
    $encoder->verify($output);
    $code='require '.var_export($output,true).'; function message($type,$text){} $r=new \\WebEngine\\Backend\\Rankings\\Renderer(["eyebrow"=>"<script>alert(1)</script>","rankings"=>"Rankings","explore"=>"Explore"],"https://example.com/"); $r->listing(["definitions"=>[]]);';
    $html=\ZendaMU\Owner\Worker::executePhp($code);
    if(strpos($html,'<script>')!==false||strpos($html,'&lt;script&gt;')===false)throw new RuntimeException('Protected ranking identity is not escaped.');
    echo "PASS: actual obfuscated ranking renderer escapes configured identity.\n";
} finally {
    $target=realpath($temporary);
    if($target===false||strpos(str_replace('\\','/',$target),str_replace('\\','/',$workspace).'/')!==0)throw new RuntimeException('Unsafe fixture cleanup.');
    foreach(new DirectoryIterator($target) as $file){if($file->isDot())continue;if(!$file->isFile())throw new RuntimeException('Unexpected fixture directory.');unlink($file->getPathname());}
    rmdir($target);
}
