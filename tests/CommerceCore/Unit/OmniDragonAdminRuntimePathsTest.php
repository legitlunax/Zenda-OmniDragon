<?php
declare(strict_types=1);

return static function (callable $check,callable $throws): void {
    $root=dirname(__DIR__,3);
    $temporary=sys_get_temp_dir().'/omni-admin-paths-'.bin2hex(random_bytes(8));
    mkdir($temporary.'/cache',0700,true); mkdir($temporary.'/logs',0700); mkdir($temporary.'/config',0700);
    $paths=json_decode(file_get_contents($root.'/includes/config/writable.paths.json'),true);
    foreach ($paths as $path) if (strpos($path,'config/')===0) {
        if (!is_dir(dirname($temporary.'/'.$path))) mkdir(dirname($temporary.'/'.$path),0700,true);
        file_put_contents($temporary.'/'.$path,'owned fixture');
    }
    $manifest=$temporary.'/manifest.json'; file_put_contents($manifest,json_encode($paths));
    $script=<<<'PHP'
define('__PATH_INCLUDES__',$argv[1].'/');
define('WEBENGINE_WRITABLE_PATHS',$argv[1].'/manifest.json');
function loadJsonFile($path) { return json_decode(file_get_contents($path),true); }
try { require $argv[2]; echo 'PASS'; } catch (Throwable $error) { echo 'REFUSED: '.$error->getMessage(); }
PHP;
    $run=static function () use ($script,$temporary,$root): string {
        $process=proc_open([PHP_BINARY,'-r',$script,$temporary,$root.'/admincp/inc/check.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start runtime-path fixture.');
        fclose($pipes[0]); $output=stream_get_contents($pipes[1]); fclose($pipes[1]); $errors=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
        if ($status!==0 || $errors!=='') throw new RuntimeException('Runtime-path fixture failed: '.$errors);
        return $output;
    };
    try {
        $check($run()==='PASS','Fresh source snapshot with writable runtime roots does not require generated caches/logs.');
        $check(!file_exists($temporary.'/cache/news') && !file_exists($temporary.'/logs/php_errors.log'),'Administration validation does not create runtime artifacts or synthetic empty snapshots.');
        unlink($temporary.'/config/email.xml');
        $check(strpos($run(),'config/email.xml')!==false,'Missing required configuration still blocks administration.');
        file_put_contents($temporary.'/config/email.xml','owned fixture');
        rmdir($temporary.'/logs');
        $check(strpos($run(),'logs/')!==false,'Missing runtime log root still blocks administration.');
        mkdir($temporary.'/logs',0700);
        file_put_contents($temporary.'/cache/profiles','not a directory');
        $check(strpos($run(),'cache/profiles/guilds/')!==false,'A file blocking a runtime directory is not accepted as a writable destination.');
        unlink($temporary.'/cache/profiles');
        file_put_contents($manifest,json_encode(array_merge($paths,['cache/unknown-required.cache'])));
        $check(strpos($run(),'cache/unknown-required.cache')!==false,'Unknown missing paths are not silently exempted.');
        file_put_contents($manifest,json_encode($paths));
        mkdir($temporary.'/cache/news',0700); mkdir($temporary.'/cache/news/translations',0700);
        $check($run()==='PASS','Already-created generated directories remain supported.');
    } finally {
        $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
        rmdir($temporary);
    }
};