<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.cache.php';
$directory=sys_get_temp_dir().'/webengine-cache-manager-'.bin2hex(random_bytes(6));
mkdir($directory,0700);
define('__PATH_CACHE__',$directory.'/');
define('__PATH_GUILD_PROFILES_CACHE__',$directory.'/guild/');
define('__PATH_PLAYER_PROFILES_CACHE__',$directory.'/player/');
$checks=0;
function cacheManagerCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
try{
    foreach(['guild','player','sessions','automatic-tasks'] as $folder)mkdir($directory.'/'.$folder,0700);
    $preserved=['.htaccess','.gitignore','news.cache','downloads.cache','plugins.cache','blocked_ip.cache','notes.txt','sessions/sess_fixture','automatic-tasks/runner.lock','automatic-tasks/task-6.json','guild/.htaccess','player/.htaccess'];
    $deleted=['server_info.cache','newrankings_level.cache','newrankings_definitions.cache','universal-schema.cache.json','guild/Alpha.cache','player/Bravo.cache'];
    foreach(array_merge($preserved,$deleted) as $file)file_put_contents($directory.'/'.$file,'fixture');
    $manager=new CacheManager();
    cacheManagerCheck($manager->deleteAllCache()===count($deleted),'Full invalidation counts deleted generated files.');
    foreach($deleted as $file)cacheManagerCheck(!file_exists($directory.'/'.$file),'Generated cache removed: '.$file);
    foreach($preserved as $file)cacheManagerCheck(file_get_contents($directory.'/'.$file)==='fixture','Protected data preserved: '.$file);
    cacheManagerCheck($manager->deleteAllCache()===0,'Repeated full invalidation is safe.');
    cacheManagerCheck(is_array($manager->getCacheFileListAndData()),'Cache manager remains usable after full invalidation.');
    echo "PASS: $checks isolated cache manager checks. No installed cache changes.\n";
}finally{
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}
    rmdir($directory);
}