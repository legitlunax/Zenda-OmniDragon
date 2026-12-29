<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Tasks;

/** Traffic-driven refreshes sharing the existing task definitions and intervals. */
final class Scheduler implements \WebEngine\Backend\Database\Universal\TaskGatewayInterface
{
    private const CACHE_TASKS = [
        'server_info.cache'=>'server_info.php', 'online_characters.cache'=>'online_characters.php',
        'castle_siege.cache'=>'castle_siege.php', 'character_country.cache'=>'character_country.php',
        'marketlist.cache'=>'marketlist.php', 'HuntPoints.cache'=>'hunt_ranking.php',
        'HuntPoints_wek.cache'=>'hunt_ranking_wek.php', 'goldenscore.cache'=>'rankings_golden.php',
        'rankings_top3bc.cache'=>'top3bc.php', 'rankings_top3cc.cache'=>'top3cc.php', 'rankings_top3ds.cache'=>'top3ds.php',
    ];
    private TaskRepository $repository;
    private string $taskDirectory;
    private string $cacheDirectory;
    private string $storage;
    private $executor;
    private $clock;
    private $reporter;
    private bool $running = false;
    private bool $forced = false;
    private ?array $schedule = null;

    /** The database may be a connection or a lazy factory, resolved only for a query. */
    public function __construct($database, string $taskDirectory, string $cacheDirectory, callable $executor, ?callable $clock=null, ?callable $reporter=null)
    {
        $this->repository=$database instanceof TaskRepository?$database:new TaskRepository($database);
        $this->taskDirectory=rtrim($taskDirectory,'/\\');
        $this->cacheDirectory=rtrim($cacheDirectory,'/\\');
        $this->storage=$this->cacheDirectory.'/automatic-tasks';
        $this->executor=$executor;
        $this->clock=$clock??static function():int{return time();};
        $this->reporter=$reporter;
    }

    private static function cacheTask(string $cache):?string
    {
        if(isset(self::CACHE_TASKS[$cache]))return self::CACHE_TASKS[$cache];
        return preg_match('/\Anewrankings_[a-zA-Z0-9_-]+\.cache\z/D',$cache)?'rankings.php':null;
    }
    public static function handlesCache(string $cache):bool { return self::cacheTask($cache)!==null; }
    public function isRunning():bool { return $this->running; }
    public function isForced():bool { return $this->running&&$this->forced; }

    /** Internal administration operations; transport authorization stays with AdminCP. */
    public function registeredTasks():array { return $this->repository->all(); }
    public function registeredTask(string $file):?array { return $this->repository->findByFile($file); }
    public function registerTask(string $name,string $file,int $interval):void
    {
        if(trim($name)===''||strlen($name)>255||preg_match('/[\x00-\x1f\x7f]/',$name))throw new \InvalidArgumentException('Invalid task name.');
        if($interval<1)throw new \InvalidArgumentException('Invalid task interval.');
        $path=$this->taskPath($file);
        if($path===null)throw new \DomainException('The deployed task file is unavailable.');
        if($this->repository->findByFile($file)!==null)throw new \DomainException('Task already exists.');
        $checksum=md5_file($path);
        if($checksum===false)throw new \RuntimeException('Could not inspect deployed task.');
        $this->repository->insert($name,$file,$interval,$checksum);
        $this->invalidate();
    }
    public function setTaskEnabled(int $id,bool $enabled):void { $this->repository->setEnabled($id,$enabled);$this->invalidate(); }
    public function setAllTasksEnabled(bool $enabled):void { $this->repository->setAllEnabled($enabled);$this->invalidate(); }
    public function resetTaskLastRun(int $id):void { $this->repository->resetLastRun($id);$this->invalidate(); }
    public function resetAllTaskLastRuns():void { $this->repository->resetAllLastRuns();$this->invalidate(); }
    public function deleteTask(int $id):void { $this->repository->delete($id);$this->invalidate(); }
    public function setTaskInterval(int $id,int $interval):void { $this->repository->setInterval($id,$interval);$this->invalidate(); }

    public function taskByFile(string $file):?array
    {
        foreach($this->tasks() as $task)if(($task['cron_file_run']??'')===$file)return $task;
        return null;
    }

    public function tasks(bool $fresh=false):array
    {
        $now=$this->now();
        // Cache readers and shutdown maintenance share this catalog within a request.
        $snapshot=$fresh?[]:($this->schedule??$this->read('schedule.json'));
        if(!$fresh&&isset($snapshot['at'],$snapshot['rows'])&&is_int($snapshot['at'])&&is_array($snapshot['rows'])&&$snapshot['at']<=$now&&$now-$snapshot['at']<30){
            $this->schedule=$snapshot;
            if(!empty($snapshot['unavailable']))throw new \RuntimeException('Could not load automatic tasks.');
            return $snapshot['rows'];
        }
        try { $rows=$this->repository->all(); }
        catch(\Throwable $error){$this->schedule=['at'=>$now,'rows'=>[],'unavailable'=>true];$this->write('schedule.json',$this->schedule);throw $error;}
        $this->schedule=['at'=>$now,'rows'=>$rows];
        $this->write('schedule.json',$this->schedule);
        return $rows;
    }

    public function invalidate():void
    {
        $this->schedule=null;
        $file=$this->storage.'/schedule.json';
        if(is_file($file))@unlink($file);
    }

    /**
     * Keep the catalog snapshot after a task ran. Dropping it forced the next
     * visitor to read the task catalog from the database, which put a login in
     * the path of every page view. The recorded run time is updated so the
     * finished task is not started again from the snapshot.
     */
    private function refreshSchedule(int $id):void
    {
        if($this->schedule===null||!isset($this->schedule['rows'])||!is_array($this->schedule['rows']))return;
        foreach($this->schedule['rows'] as $index=>$row){
            if((int)($row['cron_id']??0)===$id)$this->schedule['rows'][$index]['cron_last_run']=$this->now();
        }
        $this->schedule['at']=$this->now();
        try { $this->write('schedule.json',$this->schedule); } catch(\Throwable $ignored) { }
    }

    public function state(int $id):array { return $id>0?$this->read('task-'.$id.'.json'):[]; }

    public function refreshCache(string $cache,bool $invalid=false):bool
    {
        if($this->running||!self::handlesCache($cache))return false;
        try {
            foreach($this->tasks() as $task) {
                if(($task['cron_file_run']??'')===self::cacheTask($cache)&&$this->due($task,$cache,$invalid))return $this->execute((int)$task['cron_id'],false,$cache,$invalid);
            }
        } catch(\Throwable $error) { $this->report($error); }
        return false;
    }

    public function runDue(int $limit=2,float $budget=1.0):array
    {
        if($this->running)return [];
        $completed=[];$started=microtime(true);$attempts=0;
        try {
            $tasks=$this->tasks();
            usort($tasks,static function(array $a,array $b):int{return (int)($a['cron_last_run']??0)<=>(int)($b['cron_last_run']??0);});
            foreach($tasks as $task) {
                if($attempts>=max(1,$limit)||microtime(true)-$started>=max(0.01,$budget))break;
                if(!$this->due($task))continue;
                ++$attempts;
                if($this->execute((int)($task['cron_id']??0),false))$completed[]=$task['cron_file_run'];
            }
        } catch(\Throwable $error) { $this->report($error); }
        return $completed;
    }

    public function runNow(int $id):bool { return $id>0&&$this->execute($id,true); }

    private function due(array $task,?string $cache=null,bool $invalid=false):bool
    {
        if((int)($task['cron_status']??0)!==1||(int)($task['cron_id']??0)<1)return false;
        $now=$this->now();$state=$this->state((int)$task['cron_id']);
        if((int)($state['retry_at']??0)>$now)return false;
        // Rankings validates its own per-definition lifetime and query hash.
        if($invalid&&$cache!==null&&self::cacheTask($cache)==='rankings.php')return true;
        $interval=max(60,(int)($task['cron_run_time']??300));
        if($cache!==null) {
            $path=$this->cacheDirectory.'/'.$cache;clearstatcache(true,$path);
            $modified=is_file($path)?filemtime($path):false;
            if($modified===false||$modified>$now||$now-$modified>=$interval)return true;
        }
        $last=(int)($task['cron_last_run']??0);
        return $last<=0||$last>$now||$now-$last>=$interval;
    }

    private function execute(int $id,bool $force,?string $cache=null,bool $invalid=false):bool
    {
        if($this->running||$id<1)return false;
        // Resolve the online dependency before taking the non-reentrant runner lock.
        // Its own enabled status, interval and retry policy still apply.
        foreach($this->tasks() as $scheduled) {
            if((int)($scheduled['cron_id']??0)===$id&&($scheduled['cron_file_run']??'')==='rankings.php') {
                $this->refreshCache('online_characters.cache');
                break;
            }
        }
        $this->ensureStorage();
        $lock=fopen($this->storage.'/runner.lock','c');
        if($lock===false)return false;
        if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);return false;}
        $this->running=true;$this->forced=$force;$attempted=false;
        try {
            // Recheck after acquiring the lock: another visitor may already have run or disabled it.
            $task=$this->repository->find($id);
            if(!is_array($task)||(!$force&&!$this->due($task,$cache,$invalid)))return false;
            $attempted=true;$now=$this->now();
            $path=$this->taskPath($task['cron_file_run']??null);
            if($path===null)throw new \RuntimeException('The deployed task file is unavailable.');
            $level=ob_get_level();ob_start();
            try { $result=($this->executor)($path); }
            finally { while(ob_get_level()>$level)ob_end_clean(); }
            if($result===false)throw new \RuntimeException('The task could not complete.');
            $this->repository->recordCompletion($id,$this->now());
            $expected=$cache??(array_search($task['cron_file_run'],self::CACHE_TASKS,true)?:null);
            // The producer checks every dynamic snapshot against its own TTL.
            // The task interval is a polling interval, not a ranking's lifetime.
            if($expected!==null&&self::cacheTask($expected)==='rankings.php')$expected=null;
            $stale=false;
            if($expected!==null) {
                $output=$this->cacheDirectory.'/'.$expected;clearstatcache(true,$output);
                $modified=is_file($output)?filemtime($output):false;
                $stale=$modified===false||$modified>$this->now()||$this->now()-$modified>=max(60,(int)$task['cron_run_time']);
            }
            $this->write('task-'.$id.'.json',['last_attempt'=>$now,'last_success'=>$this->now(),'status'=>$stale?'stale-cache':'completed','retry_at'=>$stale?$this->now()+60:0]);
            $this->refreshSchedule($id);
            return true;
        } catch(\Throwable $error) {
            if($attempted) {
                $state=$this->state($id);
                try { $this->write('task-'.$id.'.json',['last_attempt'=>$this->now(),'last_success'=>(int)($state['last_success']??0),'status'=>'failed','retry_at'=>$this->now()+60]); } catch(\Throwable $ignored) { }
                $this->report($error);
            }
            return false;
        } finally { $this->running=false;$this->forced=false;flock($lock,LOCK_UN);fclose($lock); }
    }

    private function taskPath($file):?string
    {
        if(!is_string($file)||!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]*\.php\z/D',$file)||strtolower($file)==='cron.php')return null;
        $base=realpath($this->taskDirectory);$path=realpath($this->taskDirectory.'/'.$file);
        if($base===false||$path===false||!is_file($path)||dirname($path)!==$base)return null;
        return $path;
    }

    private function now():int { return (int)($this->clock)(); }
    private function ensureStorage():void
    {
        if(!is_dir($this->storage)&&!@mkdir($this->storage,0700,true)&&!is_dir($this->storage))throw new \RuntimeException('Task state storage is unavailable.');
    }
    private function read(string $name):array
    {
        $file=$this->storage.'/'.$name;
        if(!is_file($file))return [];
        $data=json_decode((string)@file_get_contents($file),true);
        return is_array($data)?$data:[];
    }
    private function write(string $name,array $data):void
    {
        $this->ensureStorage();$target=$this->storage.'/'.$name;$temporary=tempnam($this->storage,'.task-');
        if($temporary===false)throw new \RuntimeException('Task state storage is unavailable.');
        try {
            $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            if(file_put_contents($temporary,$json,LOCK_EX)!==strlen($json)||!rename($temporary,$target))throw new \RuntimeException('Could not save task state.');
        } finally { if(is_file($temporary))unlink($temporary); }
    }
    private function report(\Throwable $error):void
    {
        if($this->reporter!==null)try { ($this->reporter)($error); } catch(\Throwable $ignored) { }
    }
}
