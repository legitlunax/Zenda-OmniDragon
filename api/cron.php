<?php
// Optional compatibility endpoint; automatic refreshes require no calls to this URL.
define('access','api');
try {
    require dirname(__DIR__).'/includes/webengine.php';
    $configured=config('cron_api_key',true);$supplied=$_REQUEST['key']??null;
    if(!config('cron_api',true)||!is_string($configured)||$configured===''||!is_string($supplied)||!hash_equals($configured,$supplied))throw new RuntimeException('Cron endpoint is disabled or its key is invalid.');
    $runner=backend()->services()->get('tasks');$executed=[];
    if(isset($_GET['id'])) {
        $id=filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if($id===false||!$runner->runNow($id))throw new RuntimeException('Task unavailable or already running.');
        foreach($runner->tasks(true) as $task)if((int)$task['cron_id']===$id)$executed[]=$task['cron_file_run'];
    } else $executed=$runner->runDue(PHP_INT_MAX,20.0);
    http_response_code(200);header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode(['code'=>200,'message'=>'Tasks checked.','executed'=>$executed],JSON_THROW_ON_ERROR);
} catch(Throwable $error) {
    http_response_code(500);header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode(['code'=>500,'error'=>'Task request could not be completed.']);
}
