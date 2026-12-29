<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Domain\Items\ItemImageResolver;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/commerce-assets-' . bin2hex(random_bytes(6));
    mkdir($root . '/templates/default/img/items/2', 0777, true);
    mkdir($root . '/templates/default/img/itemgallery/categories', 0777, true);
    $items = $root . '/templates/default/img/items';
    $categories = $root . '/templates/default/img/itemgallery/categories';
    try {
        file_put_contents($items . '/0_1.png', 'png');
        file_put_contents($items . '/1-2.webp', 'webp');
        file_put_contents($items . '/2/3.gif', 'gif');
        file_put_contents($categories . '/9.svg', '<svg>shorts</svg>');
        file_put_contents($categories . '/default.svg', '<svg>generic</svg>');
        $resolver = ItemImageResolver::deploymentDefault($root);
        foreach ([[0,1,'0_1.png'],[1,2,'1-2.webp'],[2,3,'2/3.gif']] as [$g,$i,$file]) {
            $asset = $resolver->asset($g,$i);
            $check($asset['exact'] && $asset['source']==='legacy' && strpos($asset['url'],$file.'?v=')!==false, 'Legacy metadata matches string API: '.$file);
            $check($asset['url']===$resolver->resolve($g,$i), 'String and structured APIs agree');
        }
        $category=$resolver->asset(9,511);
        $check(!$category['exact'] && $category['source']==='category' && strpos($category['url'],'/9.svg?v=')!==false, 'Category 9 is representation, not exact artwork');
        $check($resolver->resolve(9,511,false)==='', 'Exact-only tooltips omit fallback');
        $check($resolver->asset(8,511)['source']==='placeholder', 'Missing category uses generic asset');
        $check($resolver->asset(-1,0,'/override.png')['source']==='placeholder', 'Assignment cannot validate an invalid address');
        $check($resolver->asset(0,1,'/assigned.png')['source']==='assigned', 'Explicit safe assignment precedes existing legacy art');
        $check($resolver->asset(0,1,'javascript:alert(1)')['source']==='legacy', 'Unsafe assignment is rejected');
        $before=$resolver->asset(0,1)['url'];
        file_put_contents($items.'/0_1.png','new'); $resolver->invalidate();
        $check($resolver->asset(0,1)['url']!==$before, 'Same-size replacement invalidates URL');
        $digest=hash('sha256','mapped'); $filename='3_4-'.$digest.'.png'; file_put_contents($items.'/'.$filename,'mapped');
        $mapped=new ItemImageResolver($items,'/items','/generic.svg',static function()use($digest,$filename):array{return ['sha256'=>$digest,'filename'=>$filename];});
        $check($mapped->asset(3,4)['source']==='published','Verified mappings precede legacy files');
        file_put_contents($items.'/'.$filename,'tampered');
        $check(!$mapped->asset(3,4)['exact'],'Mapped integrity is reverified');
        unlink($items.'/'.$filename);
        unlink($categories.'/default.svg');
        $resolver=ItemImageResolver::deploymentDefault($root.'/missing');
        $check(strpos($resolver->resolve(-1,-1),'data:image/svg+xml;base64,')===0,'No asset tree still has a self-contained placeholder');
    } finally {
        foreach ([$items.'/0_1.png',$items.'/1-2.webp',$items.'/2/3.gif',$categories.'/9.svg',$categories.'/default.svg'] as $file) if(is_file($file))unlink($file);
        foreach ([$items.'/2',$items,$categories,dirname($categories),dirname($items),$root.'/templates/default',$root.'/templates',$root] as $dir) if(is_dir($dir))rmdir($dir);
    }
};