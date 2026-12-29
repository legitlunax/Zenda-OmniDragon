<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

// Encode display copies; source artwork is never overwritten.
$root=dirname(__DIR__,2);
$images=$root.'/templates/default/img/';
$apply=in_array('--apply',$argv,true);
if(!extension_loaded('gd')||!function_exists('imagewebp'))throw new RuntimeException('GD WebP support is required.');
$manifest=[];
foreach(glob($images.'*.png') as $source) {
    if(filesize($source)<500000)continue;
    $destination=substr($source,0,-4).'.webp';
    if($apply) {
        $image=imagecreatefrompng($source);
        if(!$image)throw new RuntimeException('Cannot read '.basename($source));
        if(!imageistruecolor($image))imagepalettetotruecolor($image);
        imagealphablending($image,true);imagesavealpha($image,true);
        if(!imagewebp($image,$destination,84))throw new RuntimeException('Cannot encode '.basename($source));
        imagedestroy($image);
        clearstatcache(true,$destination);
        $size=getimagesize($destination);
        if(!$size||$size[2]!==IMAGETYPE_WEBP||filesize($destination)>=filesize($source))throw new RuntimeException('Invalid optimization: '.basename($source));
    }
    if(is_file($destination))$manifest[basename($source)]=['webp'=>basename($destination),'original_bytes'=>filesize($source),'optimized_bytes'=>filesize($destination)];
}
if($apply)file_put_contents($root.'/dev/artwork-manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL);
$before=array_sum(array_column($manifest,'original_bytes'));$after=array_sum(array_column($manifest,'optimized_bytes'));
echo count($manifest).' images: '.$before.' -> '.$after.' bytes'.($before?' ('.round((1-$after/$before)*100,1).'% smaller)':'').PHP_EOL;
if(!$apply)echo "Pass --apply to rebuild display copies. Original PNGs remain intact.\n";
