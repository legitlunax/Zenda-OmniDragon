<?php
require_once dirname(__DIR__).'/inc/actions.php';
echo '<h1 class="page-header">Automatic Tasks</h1>';
echo '<div class="alert alert-info">Tasks refresh automatically on website visits. No external cron calls are required. During idle periods, due tasks wait for the next visit.</div>';
echo '<p>The Rankings task checks all active rankings for expired snapshots. Set each ranking\'s refresh interval in <a href="'.admincp_e(admincp_base('rankings_manager')).'">Rankings Manager</a>. Run now rebuilds every active ranking; pause keeps the current snapshots.</p>';

try {
    $cronManager=new CronManager();
    $cronList=$cronManager->getCronList()??[];
    $intervals=$cronManager->getCommonIntervals();
    if(isset($_POST['action'])) {
        try {
            admincp_require_post(($_POST['action']??'')==='delete');
            $action=$_POST['action'];
            if(!is_string($action))throw new Exception('Invalid action.');
            if(in_array($action,['enable','disable','delete','reset','run','interval'],true)) {
                $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                if($id===false||!in_array($id,array_map(static function($task){return (int)$task['cron_id'];},$cronList),true))throw new Exception('Select an existing task.');
                $cronManager->setId($id);
            }
            switch($action) {
                case 'enable':$cronManager->enableCron();break;
                case 'disable':$cronManager->disableCron();break;
                case 'delete':$cronManager->deleteCron();break;
                case 'reset':$cronManager->resetCronLastRun();break;
                case 'run':
                    if(!$cronManager->runTask($id))throw new Exception('Task could not run. It may already be running; check its status and deployed file.');
                    message('success','Task completed.');break;
                case 'interval':
                    $interval=$_POST['cron_time']??null;
                    if(!is_scalar($interval)||!array_key_exists((string)$interval,$intervals))throw new Exception('Select a valid refresh interval.');
                    $cronManager->setInterval((int)$interval);$cronManager->updateInterval();break;
                case 'allenable':$cronManager->enableAll();break;
                case 'alldisable':$cronManager->disableAll();break;
                case 'allreset':$cronManager->resetAllLastRun();break;
                default:throw new Exception('Invalid action.');
            }
            $cronList=$cronManager->getCronList()??[];
        } catch(Exception $error) { message('error',$error->getMessage()); }
    }
    if(isset($_POST['submit'])) {
        try {
            admincp_require_post();
            $file=$_POST['cron_file']??null;$interval=$_POST['cron_time']??null;$name=$_POST['cron_name']??null;
            if(!$cronManager->taskAvailable($file))throw new Exception('Select an available task file.');
            if(!is_scalar($interval)||!array_key_exists((string)$interval,$intervals))throw new Exception('Select a valid refresh interval.');
            if(!is_string($name)||strlen(trim($name))<1||strlen($name)>120)throw new Exception('Enter a task name of up to 120 characters.');
            $cronManager->setName(trim($name));$cronManager->setFile($file);$cronManager->setInterval((int)$interval);$cronManager->addCron();
            message('success','Automatic task added.');$cronList=$cronManager->getCronList()??[];
        } catch(Exception $error) { message('error',$error->getMessage()); }
    }

    $labels=[
        'rankings.php'=>'Rankings snapshots (all active rankings)',
        'server_info.php'=>'Server statistics','online_characters.php'=>'Online characters','castle_siege.php'=>'Castle Siege',
        'character_country.php'=>'Character countries','account_country.php'=>'Account countries','temporal_bans.php'=>'Expired temporary bans',
        'marketlist.php'=>'Character marketplace','hunt_ranking.php'=>'HuntPoints ranking','hunt_ranking_wek.php'=>'Weekly HuntPoints ranking',
        'rankings_golden.php'=>'Golden ranking','top3bc.php'=>'Blood Castle podium','top3cc.php'=>'Chaos Castle podium','top3ds.php'=>'Devil Square podium',
        'lottery.php'=>'Lottery scheduled draws',
    ];
    echo '<div class="row"><div class="col-lg-3 col-md-4"><div class="card admin-config-card"><h3>Add task</h3>';
    echo '<form action="'.admincp_e(admincp_base('cronmanager')).'" method="post">'.csrf_field();
    echo '<div class="form-group"><label for="task-name">Name</label><input class="form-control" id="task-name" name="cron_name" maxlength="120" required></div>';
    echo '<div class="form-group"><label for="task-file">Task</label><select class="form-control" id="task-file" name="cron_file">';
    foreach(glob(__PATH_CRON__.'*.php')?:[] as $path) {
        $file=basename($path);if(!$cronManager->taskAvailable($file))continue;
        echo '<option value="'.admincp_e($file).'">'.admincp_e($labels[$file]??$file).'</option>';
    }
    echo '</select></div><div class="form-group"><label for="task-repeat">Refresh every</label><select class="form-control" id="task-repeat" name="cron_time">';
    foreach($intervals as $seconds=>$label)echo '<option value="'.(int)$seconds.'"'.((int)$seconds===300?' selected':'').'>'.admincp_e($label).'</option>';
    echo '</select></div><button class="btn btn-primary" type="submit" name="submit" value="1">Add task</button></form></div>';
    echo '<div class="card admin-config-card"><h3>All tasks</h3>';
    echo admincp_action_form('cronmanager',['action'=>'allenable'],'Enable all','btn btn-sm btn-default');
    echo admincp_action_form('cronmanager',['action'=>'alldisable'],'Pause all','btn btn-sm btn-default');
    echo admincp_action_form('cronmanager',['action'=>'allreset'],'Mark all due','btn btn-sm btn-default');
    echo '</div></div><div class="col-lg-9 col-md-8"><div class="card admin-config-card"><div class="table-responsive">';
    if(!$cronList)message('info','No tasks are configured. Add a task to start automatic refreshes.');
    else {
        echo '<table class="table table-hover"><thead><tr><th>Task</th><th>Refresh every</th><th>Last completed</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach($cronList as $task) {
            $id=(int)$task['cron_id'];$available=$cronManager->taskAvailable($task['cron_file_run']);$enabled=(int)$task['cron_status']===1;
            $state=$cronManager->getTaskState($id);
            $status=!$available?'Unavailable':(!$enabled?'Paused':(in_array($state['status']??'',['failed','stale-cache'],true)?'Retry pending':'Automatic'));
            echo '<tr><td>'.admincp_e($task['cron_name']).'<br><small>'.admincp_e($task['cron_file_run']).'</small></td>';
            echo '<td><form method="post" action="'.admincp_e(admincp_base('cronmanager')).'">'.csrf_field().'<input type="hidden" name="action" value="interval"><input type="hidden" name="id" value="'.$id.'"><select class="form-control" name="cron_time" aria-label="Refresh interval for '.admincp_e($task['cron_name']).'">';
            $current=(int)$task['cron_run_time'];
            if(!isset($intervals[$current]))echo '<option value="'.$current.'" selected>'.admincp_e(implode(':',sec_to_hms($current))).' (current)</option>';
            foreach($intervals as $seconds=>$label)echo '<option value="'.(int)$seconds.'"'.((int)$seconds===$current?' selected':'').'>'.admincp_e($label).'</option>';
            echo '</select><button class="btn btn-xs btn-default" type="submit">Save interval</button></form></td>';
            echo '<td>'.((int)$task['cron_last_run']>0?admincp_e(date('Y/m/d H:i',(int)$task['cron_last_run'])):'Never').'</td><td>'.admincp_e($status).'</td><td>';
            if($available)echo admincp_action_form('cronmanager',['action'=>'run','id'=>$id],'Run now','btn btn-xs btn-default');
            echo admincp_action_form('cronmanager',['action'=>$enabled?'disable':'enable','id'=>$id],$enabled?'Pause':'Enable','btn btn-xs '.($enabled?'btn-success':'btn-default'));
            echo admincp_action_form('cronmanager',['action'=>'delete','id'=>$id],'Delete','btn btn-xs btn-danger','Delete this automatic task');
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div></div></div></div>';
} catch(Exception $error) { message('error','Automatic tasks are unavailable. Check the database connection and task storage.'); }
