<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicit operational command for Task Scheduler; never installed or invoked by a fixture. */
if(count($argv)!==2||$argv[1]!=='--run'){
    echo "Usage: php dev/tools/castlesiege-sync.php --run\n";
    echo "Schedule every minute after approved installation. Observes native siege state and saves website evidence; never claims rewards or changes the game event.\n";
    exit(count($argv)>1?1:0);
}
$root=dirname(__DIR__,2);
$lock=fopen($root.'/includes/cache/castlesiege-sync.lock','c');
if($lock===false){fwrite(STDERR,"Castle Siege synchronization lock unavailable.\n");exit(1);}
if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);echo "Castle Siege synchronization already running.\n";exit;}
try{
    $kernel=require $root.'/includes/backend/bootstrap.php';
    \WebEngine\Backend\Support\ErrorHandler::install($root);
    require_once $root.'/includes/config/webengine.tables.php';
    $kernel->serverModes()->load(strtolower((string)$kernel->config()->legacy()['server_files']));
    $timezoneFile=$root.'/includes/config/timezone.php';
    if(is_file($timezoneFile))require $timezoneFile;
    $service=$kernel->services()->get('castle.siege');
    $view=$service->publicView();
    if(empty($view['enabled']))echo "Castle Siege module disabled; nothing synchronized.\n";
    else{$result=$service->synchronize('scheduler');echo 'Castle Siege website synchronization: '.$result['state'].". No rewards delivered.\n";}
}catch(Throwable $error){
    $reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','cli-sync','CASTLE_SIEGE_SYNC_FAILED');
    fwrite(STDERR,'Castle Siege synchronization failed. Reference: '.$reference."\n");$failed=true;
}finally{flock($lock,LOCK_UN);fclose($lock);}
exit(!empty($failed)?1:0);
