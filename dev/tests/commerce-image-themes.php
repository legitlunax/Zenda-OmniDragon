<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
use ZendaMod\CommerceCore\Domain\Items\ItemImageResolver;
use ZendaMod\CommerceCore\Admin\ItemImagePublisher;
$root=sys_get_temp_dir().'/commerce-theme-'.bin2hex(random_bytes(6));
$active=$root.'/templates/synthetic/img'; $default=$root.'/templates/default/img';
foreach ([$active.'/items',$active.'/itemgallery/categories',$default.'/items',$default.'/itemgallery/categories'] as $dir) mkdir($dir,0777,true);
define('__BASE_URL__','/sub/site/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/synthetic/');
define('__PATH_TEMPLATE_IMG__','/sub/site/templates/synthetic/img/');
$checks=0;
$check=static function(bool $ok,string $message)use(&$checks):void{if(!$ok)throw new RuntimeException($message);++$checks;};
try {
    file_put_contents($active.'/items/0_1.png','active'); file_put_contents($default.'/items/0_1.webp','default');
    file_put_contents($default.'/items/0_2.webp','fallback'); file_put_contents($default.'/itemgallery/categories/9.svg','shorts');
    file_put_contents($active.'/itemgallery/categories/0.svg','active category');
    $resolver=ItemImageResolver::deploymentDefault($root);
    $check(strpos($resolver->resolve(0,1),'/sub/site/templates/synthetic/img/items/0_1.png?v=')===0,'Active exact artwork wins over default format preference');
    $check(strpos($resolver->resolve(0,2),'/sub/site/templates/default/img/items/0_2.webp?v=')===0,'Default exact artwork precedes active category');
    $check(strpos($resolver->resolveCategory(9),'/sub/site/templates/default/img/itemgallery/categories/9.svg?v=')===0,'Default shorts fallback');
    $check(strpos($resolver->resolveCategory(0),'/sub/site/templates/synthetic/img/itemgallery/categories/0.svg?v=')===0,'Active category wins');
    $check(strpos($resolver->resolveCategory(-1),'data:image/svg+xml;base64,')===0,'Guaranteed placeholder without any generic file');
    $before=$resolver->resolve(0,1);
    // Exercise atomic publication/invalidation in a temporary tree only.
    $publisher=new ItemImagePublisher($active.'/items');
    $publisher->publishNormalized(0,1,['bytes'=>'update','extension'=>'png']);
    $check($resolver->resolve(0,1)!==$before,'Publisher invalidates the shared resolver, even same-size replacement');
    $check(file_get_contents($default.'/items/0_1.webp')==='default','Publication does not rewrite fallback trees');
    echo 'PASS: '.$checks." synthetic active/default theme, subdirectory and atomic publication checks. No installed data or HTTP.\n";
} finally {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($entries as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());} rmdir($root);
}