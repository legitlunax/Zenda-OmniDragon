<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;
use WebEngine\Backend\Commerce\Media\ItemImageMaintenance;
use WebEngine\Backend\Commerce\Media\ItemImagePublisher;

return static function(callable $check, callable $throws): void {
    $project=dirname(__DIR__,3);
    foreach (['ItemImagePublisher','ItemImageMaintenance'] as $name) {
        $canonical='WebEngine\\Backend\\Commerce\\Media\\'.$name;
        $legacy='ZendaMod\\CommerceCore\\Admin\\'.$name;
        $check(class_exists($legacy),'Historical artwork type loads: '.$name);
        $reflection=new ReflectionClass($canonical);
        $check($reflection->getName()===(new ReflectionClass($legacy))->getName(),'One artwork type identity: '.$name);
        $check(realpath($reflection->getFileName())===realpath($project.'/includes/backend/src/Commerce/Media/'.$name.'.php'),'SDK owns artwork execution: '.$name);
        $shim=(string)file_get_contents($project.'/includes/commerce-core/Admin/'.$name.'.php');
        $check(strpos($shim,'class_alias(')!==false&&strpos($shim,'namespace ')===false,'Historical artwork file is alias only: '.$name);
    }
    foreach (['includes/backend/src/Commerce/ItemCommerceRuntime.php','includes/backend/src/Omniversal/ItemCommerceInterface.php','includes/commerce-core/Bootstrap.php'] as $path) {
        $source=(string)file_get_contents($project.'/'.$path);
        $check(strpos($source,'Admin\\ItemImagePublisher')===false&&strpos($source,'Admin\\ItemImageMaintenance')===false,'Composition uses canonical artwork types: '.$path);
    }
    $check(strpos((string)file_get_contents($project.'/includes/backend/src/Commerce/Media/GalleryAssetService.php'),'new \\WebEngine\\Backend\\Commerce\\Media\\ItemImagePublisher(')!==false,'Gallery invokes the sole SDK publisher.');
    $root=sys_get_temp_dir().'/sdk-artwork-'.bin2hex(random_bytes(8));
    mkdir($root,0700);mkdir($root.'/public',0700);mkdir($root.'/managed',0700);
    $remove=static function(string $directory)use(&$remove):void{
        foreach(scandir($directory) as $entry){if($entry==='.'||$entry==='..')continue;$path=$directory.'/'.$entry;if(is_dir($path)&&!is_link($path))$remove($path);else unlink($path);}rmdir($directory);
    };
    try {
        $normalizer=new ItemImageNormalizer(64);
        $publisher=new ItemImagePublisher($root.'/public',$normalizer);
        $check($publisher->normalizer()===$normalizer&&$publisher->directory()===str_replace('\\','/',$root.'/public'),'Publisher retains the shared normalizer and normalized target path.');
        $check(scandir($root.'/public')===['.','..'],'Construction does not publish.');
        $image=imagecreatetruecolor(128,96);ob_start();imagejpeg($image,null,90);$jpeg=(string)ob_get_clean();imagedestroy($image);
        $normalized=$normalizer->normalize($jpeg,'jpg');
        $check(max($normalized['width'],$normalized['height'])===64,'Shared normalizer enforces configured edge.');
        $other=$normalized['extension']==='png'?'gif':'png';
        file_put_contents($root.'/public/2_3.'.$other,'old artwork');
        $published=$publisher->publish(2,3,$jpeg,'jpg');
        $check(file_get_contents($published['path'])===$normalized['bytes'],'Publisher stores normalized bytes, not the oversized original.');
        $check(!is_file($root.'/public/2_3.'.$other),'Successful publication removes shadowed raster artwork.');
        $check($published['bytes']===strlen($normalized['bytes'])&&$published['width']===$normalized['width'],'Publication reports actual normalized size.');
        $check(glob($root.'/public/.item-image-*')===[],'Publication cleans its temporary file.');
        $before=file_get_contents($published['path']);
        foreach([[-1,3],[256,3],[2,-1],[2,65536]] as [$group,$index]) {
            $throws(static function()use($publisher,$normalized,$group,$index){$publisher->publishNormalized($group,$index,$normalized);},'Out-of-range address refuses.',DomainException::class);
        }
        $throws(static function()use($publisher){$publisher->publishNormalized(2,3,['bytes'=>'bad','extension'=>'php']);},'Executable extension refuses.',DomainException::class);
        $throws(static function()use($publisher){$publisher->publish(2,3,'not an image','png');},'Undecodable artwork refuses.',DomainException::class);
        $throws(static function()use($root,$normalized){(new ItemImagePublisher($root.'/missing'))->publishNormalized(2,3,$normalized);},'Missing destination refuses.',RuntimeException::class);
        $check(file_get_contents($published['path'])===$before,'Refused publications preserve the previous artwork.');

        file_put_contents($root.'/public/4-5.jpg',$jpeg);
        file_put_contents($root.'/public/unrelated.jpg',$jpeg);
        file_put_contents($root.'/public/6_7.png','invalid');
        $calls=[];
        $maintenance=new ItemImageMaintenance($root.'/public',$root.'/managed',$normalizer,static function(int $group,int $index,string $bytes,string $extension)use(&$calls,$root):string{
            $calls[]=[$group,$index,$bytes,$extension];$filename=$group.'_'.$index.'-'.hash('sha256',$bytes).'.'.$extension;
            file_put_contents($root.'/managed/'.$filename,$bytes);return $filename;
        });
        $preview=$maintenance->normalizePublicImages();
        $check($preview['changed']===1&&$preview['scanned']===3,'Public preview reports eligible images, including unreadable candidates.');
        $check(file_get_contents($root.'/public/4-5.jpg')===$jpeg&&$calls===[],'Public preview neither writes nor updates managed aliases.');
        $applied=$maintenance->normalizePublicImages(true);
        $check($applied===$preview,'Public apply retains preview report semantics.');
        $check(file_get_contents($root.'/public/4-5.'.$normalized['extension'])===$normalized['bytes']&&!is_file($root.'/public/4-5.jpg'),'Public maintenance preserves historical hyphen address and removes superseded source.');
        $check(file_get_contents($root.'/public/unrelated.jpg')===$jpeg&&file_get_contents($root.'/public/6_7.png')==='invalid','Unrelated and undecodable public files remain intact.');
        $old='8_9-'.hash('sha256',$jpeg).'.png';file_put_contents($root.'/managed/'.$old,$jpeg);
        $preview=$maintenance->normalizeManagedImages();
        $check($preview['changed']===1&&$calls===[]&&is_file($root.'/managed/'.$old),'Managed preview leaves aliases and files intact.');
        (new ItemImageMaintenance($root.'/public',$root.'/managed',$normalizer))->normalizeManagedImages(true);
        $check(is_file($root.'/managed/'.$old),'No alias updater means no managed destruction.');
        $refusing=new ItemImageMaintenance($root.'/public',$root.'/managed',$normalizer,static function(){throw new RuntimeException('Synthetic alias refusal.');});
        $throws(static function()use($refusing){$refusing->normalizeManagedImages(true);},'Managed alias failure propagates.',RuntimeException::class);
        $check(is_file($root.'/managed/'.$old),'Failed managed update retains the old immutable file.');
        $applied=$maintenance->normalizeManagedImages(true);
        $check($applied===$preview&&count($calls)===1,'Managed apply delegates one normalized alias update.');
        $check($calls[0]===[8,9,$normalized['bytes'],$normalized['extension']],'Alias callback receives address and normalized bytes.');
        $check(!is_file($root.'/managed/'.$old)&&count(glob($root.'/managed/*'))===1,'Old managed file retires only after replacement exists.');
        $check($maintenance->normalizeManagedImages()['changed']===0,'Normalized managed artwork is stable on repeat.');
        $empty=new ItemImageMaintenance($root.'/absent-public',$root.'/absent-managed',$normalizer);
        $check($empty->normalizePublicImages()['scanned']===0&&$empty->normalizeManagedImages()['scanned']===0,'Absent maintenance directories report empty without creating assets.');
    } finally {$remove($root);}
};