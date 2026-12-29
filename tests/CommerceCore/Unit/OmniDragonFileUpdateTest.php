<?php
declare(strict_types=1);
use WebEngine\Backend\Config\FileUpdate;

return static function (callable $check, callable $throws): void {
    $root=sys_get_temp_dir().'/omni-file-update-'.bin2hex(random_bytes(8));
    mkdir($root,0700);
    $path=$root.'/settings.xml';
    $file=new FileUpdate($path);
    try {
        $throws(static function () use ($file): void { $file->replace('x','.owned-','write failed','replace failed'); }, 'Writes require the owning file lock.', LogicException::class);
        file_put_contents($path,'original');
        if (DIRECTORY_SEPARATOR !== '\\') chmod($path,0640);
        $saved=$file->withinLock(static function (FileUpdate $update): string {
            $update->replace('updated','.owned-','write failed','replace failed',true);
            return 'result';
        },'lock failed');
        $check($saved==='result' && file_get_contents($path)==='updated','The callback result and new file contents are preserved.');
        if (DIRECTORY_SEPARATOR !== '\\') { clearstatcache(true,$path); $check((fileperms($path)&0777)===0640,'Permission-preserving callers retain the existing mode.'); }
        $check((glob($root.'/.owned-*') ?: [])===[],'Successful replacement leaves no temporary files.');
        $throws(static function () use ($file): void {
            $file->withinLock(static function (): void { throw new DomainException('stale'); },'lock failed');
        },'A refused revision propagates.',DomainException::class);
        $probe=fopen($path.'.lock','c');
        try { $check(flock($probe,LOCK_EX|LOCK_NB),'Failure releases the actual filesystem lock.'); }
        finally { flock($probe,LOCK_UN); fclose($probe); }
        $check(file_get_contents($path)==='updated','A pre-write refusal preserves the stored contents.');
        mkdir($root.'/blocked');
        $blocked=new FileUpdate($root.'/blocked');
        $failure=null;
        try {
            $blocked->withinLock(static function (FileUpdate $update): void { $update->replace('cannot replace directory','.failed-','write failed','replace failed'); },'lock failed');
        } catch (Throwable $error) {
            // The standard unit error handler may convert the OS warning to an exception.
            $failure=$error;
        }
        $check($failure!==null && is_dir($root.'/blocked') && (glob($root.'/.failed-*') ?: [])===[],'Failed replacement preserves the target and cleans its temporary file.');
        // Independent processes contend for the real lock and update from the latest contents.
        $counter=$root.'/counter'; file_put_contents($counter,'0');
        $autoload=dirname(__DIR__,3).'/includes/backend/autoload.php';
        $code='require $argv[1]; $file=new WebEngine\\Backend\\Config\\FileUpdate($argv[2]); for($i=0;$i<5;$i++) $file->withinLock(static function($update)use($argv){$value=(int)file_get_contents($argv[2]);usleep(10000);$update->replace((string)($value+1),".counter-","write failed","replace failed");},"lock failed");';
        $workers=[];
        for ($i=0;$i<2;$i++) {
            $process=proc_open([PHP_BINARY,'-r',$code,$autoload,$counter],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
            if (!is_resource($process)) throw new RuntimeException('Cannot start concurrent file updater.');
            fclose($pipes[0]); $workers[]=[$process,$pipes];
        }
        foreach ($workers as [$process,$pipes]) {
            $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
            $errors=stream_get_contents($pipes[2]); fclose($pipes[2]);
            $check(proc_close($process)===0 && $output==='' && $errors==='','Concurrent updater completes without errors.');
        }
        $check(file_get_contents($counter)==='10','Competing read-modify-write operations lose no updates.');
        $check((glob($root.'/.counter-*') ?: [])===[],'Concurrent replacements leave no temporary files.');
    } finally {
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
        rmdir($root);
    }
};
