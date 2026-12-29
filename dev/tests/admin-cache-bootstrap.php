<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 2);
$directory = sys_get_temp_dir().'/webengine-cache-bootstrap-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
mkdir($directory.'/cache', 0700);
define('__PATH_INCLUDES__', $directory.'/');
define('__PATH_CACHE__', $directory.'/cache/');
define('__PATH_GUILD_PROFILES_CACHE__', $directory.'/cache/guild/');
define('__PATH_PLAYER_PROFILES_CACHE__', $directory.'/cache/player/');
define('WEBENGINE_WRITABLE_PATHS', $root.'/includes/config/writable.paths.json');
require_once $root.'/includes/classes/class.cache.php';
$paths = ['cache/castle_siege.cache', 'cache/character_country.cache', 'cache/online_characters.cache', 'cache/server_info.cache'];
function loadJsonFile($file) { global $paths; return $paths; }
$checks = 0;
try {
    require $root.'/admincp/inc/check.php';
    if($configError !== []) throw new RuntimeException('Missing generated snapshots blocked AdminCP.');
    ++$checks;
    foreach($paths as $path) {
        if(file_exists($directory.'/'.$path)) throw new RuntimeException('Bootstrap created a false cache hit.');
        ++$checks;
    }
    foreach(['cache/news.cache', 'cache/blocked_ip.cache', 'cache/plugins.cache'] as $generated) {
        $paths = [$generated];
        require $root.'/admincp/inc/check.php';
        if($configError !== [] || file_exists($directory.'/'.$generated)) throw new RuntimeException('Absent source-snapshot cache blocked startup or was fabricated.');
        ++$checks;
    }
    foreach(['config/webengine.json', 'cache/unknown-required.cache'] as $required) {
        $paths = [$required];
        try { require $root.'/admincp/inc/check.php'; }
        catch(Exception $expected) { ++$checks; continue; }
        throw new RuntimeException('Required file accepted as optional: '.$required);
    }
    // Exercise actual invalidation and bootstrap together, without installed state.
    mkdir(__PATH_GUILD_PROFILES_CACHE__, 0700);
    mkdir(__PATH_PLAYER_PROFILES_CACHE__, 0700);
    $paths = ['cache/castle_siege.cache', 'cache/character_country.cache', 'cache/online_characters.cache', 'cache/server_info.cache', 'cache/news.cache'];
    foreach($paths as $path) file_put_contents($directory.'/'.$path, 'fixture');
    require $root.'/admincp/inc/check.php';
    if($configError !== []) throw new RuntimeException('Populated snapshots blocked AdminCP.');
    ++$checks;
    $manager = new CacheManager();
    if($manager->deleteAllCache() !== 4) throw new RuntimeException('Expected four generated snapshots to be invalidated.');
    ++$checks;
    require $root.'/admincp/inc/check.php';
    if($configError !== []) throw new RuntimeException('Real invalidation blocked AdminCP bootstrap.');
    ++$checks;
    foreach(array_slice($paths, 0, 4) as $path) {
        if(file_exists($directory.'/'.$path)) throw new RuntimeException('Bootstrap recreated a false cache hit after invalidation.');
        ++$checks;
    }
    if(file_get_contents($directory.'/cache/news.cache') !== 'fixture') throw new RuntimeException('Invalidation changed protected content.');
    ++$checks;
    if($manager->deleteAllCache() !== 0) throw new RuntimeException('Repeated invalidation was not idempotent.');
    ++$checks;
    require $root.'/admincp/inc/check.php';
    if($configError !== []) throw new RuntimeException('Repeated invalidation blocked AdminCP.');
    ++$checks;
    foreach(array_slice($paths, 0, 4) as $path) file_put_contents($directory.'/'.$path, 'regenerated');
    require $root.'/admincp/inc/check.php';
    if($configError !== []) throw new RuntimeException('Regenerated snapshots blocked AdminCP.');
    ++$checks;
    foreach(array_slice($paths, 0, 4) as $path) {
        if(file_get_contents($directory.'/'.$path) !== 'regenerated') throw new RuntimeException('Bootstrap changed a regenerated snapshot.');
        ++$checks;
    }
    foreach($paths as $path) unlink($directory.'/'.$path);
    rmdir(__PATH_GUILD_PROFILES_CACHE__);
    rmdir(__PATH_PLAYER_PROFILES_CACHE__);
    rmdir($directory.'/cache');
    $paths = ['cache/server_info.cache'];
    $missingDirectoryRejected = false;
    try { require $root.'/admincp/inc/check.php'; }
    catch(Exception $expected) { ++$checks; $missingDirectoryRejected = true; }
    if(!$missingDirectoryRejected) throw new RuntimeException('Missing cache directory accepted.');
    echo "PASS: $checks isolated AdminCP cache bootstrap checks.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file) {
        if($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($directory);
}