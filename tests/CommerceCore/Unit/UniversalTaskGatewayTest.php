<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\TaskGatewayInterface;
use WebEngine\Backend\Database\Universal\Tasks\Scheduler;
use WebEngine\Backend\Database\Universal\Tasks\TaskRepository;
use WebEngine\Backend\Database\Universal\UniversalSdk;
use WebEngine\Backend\Kernel;

return static function(callable $check, callable $throws): void {
    if(!defined('ZendaWeb_CRON'))define('ZendaWeb_CRON','ZendaWeb_CRON');
    $root=sys_get_temp_dir().'/universal-tasks-'.bin2hex(random_bytes(8));
    mkdir($root.'/tasks',0700,true);mkdir($root.'/cache',0700,true);
    file_put_contents($root.'/tasks/custom.php','<?php return true;');
    $db=new class {
        public array $queries=[];
        public $rows=[];
        public bool $write=true;
        public function query_fetch($sql,$params=[]){$this->queries[]=[$sql,$params];return $this->rows;}
        public function query_fetch_single($sql,$params=[]){$this->queries[]=[$sql,$params];return $this->rows[0]??null;}
        public function query($sql,$params=[]){$this->queries[]=[$sql,$params];if($this->write)$this->rows[0]['cron_last_run']=$params[0];return $this->write;}
    };
    $remove=static function(string $directory)use(&$remove):void{
        foreach(new DirectoryIterator($directory) as $file){if($file->isDot())continue;if($file->isDir()&&!$file->isLink())$remove($file->getPathname());else unlink($file->getPathname());}
        rmdir($directory);
    };
    try {
        $connections=0;$repository=new TaskRepository(static function()use($db,&$connections){++$connections;return $db;});
        $check($connections===0&&$db->queries===[],'Task persistence construction is lazy.');
        $throws(static function()use($repository):void{$repository->find(0);},'Invalid task ID is rejected.',InvalidArgumentException::class);
        $throws(static function()use($repository):void{$repository->recordCompletion(1,-1);},'Invalid completion is rejected.',InvalidArgumentException::class);
        $check($connections===0,'Invalid commands never acquire a connection.');
        $check($repository->all()===[]&&$connections===1,'Task catalog resolves website connection once.');
        $check($repository->find(7)===null,'Missing task is not synthesized.');
        $db->rows=false;
        $throws(static function()use($repository):void{$repository->all();},'Catalog read failure propagates.',RuntimeException::class);
        $db->rows=[['cron_id'=>7,'cron_file_run'=>'custom.php','cron_status'=>1,'cron_run_time'=>60,'cron_last_run'=>null]];
        $now=time();$calls=[];$reports=[];
        $scheduler=new Scheduler($repository,$root.'/tasks',$root.'/cache',static function($path)use(&$calls){$calls[]=$path;return true;},static function()use($now){return $now;},static function($error)use(&$reports){$reports[]=$error;});
        $resolutions=0;$unused=static function(){throw new LogicException('Unrelated service resolved.');};
        $sdk=new UniversalSdk($unused,$unused,null,null,null,static function()use($scheduler,&$resolutions){++$resolutions;return $scheduler;});
        $check($resolutions===0,'Task gateway factory is lazy.');
        $check($sdk->tasks()===$scheduler&&$sdk->tasks()===$scheduler&&$resolutions===1,'One SDK-owned scheduler per request.');
        $check($sdk->tasks()->runDue()===['custom.php'],'SDK runs a due registered deployed task.');
        $check($calls===[realpath($root.'/tasks/custom.php')]&&$reports===[],'SDK task executor receives canonical deployed path.');
        [$sql,$params]=end($db->queries);
        $check($params===[$now,7]&&strpos($sql,'SET cron_last_run = ? WHERE cron_id = ?')!==false,'Completion binds timestamp and task identity.');
        $check($sdk->tasks()->runDue()===[]&&count($calls)===1,'Shared state prevents duplicate unexpired execution.');
        $db->write=false;
        $check(!$sdk->tasks()->runNow(7)&&count($reports)===1,'Completion failure cannot report success.');
        $check(($scheduler->state(7)['status']??'')==='failed'&&!$scheduler->isRunning(),'Failed command releases runner and records retry state.');
        $db->write=true;$db->rows[0]['cron_file_run']='../outside.php';
        $before=count($calls);
        $check(!$scheduler->runNow(7)&&count($calls)===$before,'Latest unsafe filename never reaches executor.');
        $check(is_a('WebEngine\\Backend\\Tasks\\Scheduler',Scheduler::class,true),'Historical scheduler name aliases SDK implementation.');
        $missing=new UniversalSdk($unused,$unused);
        $throws(static function()use($missing):void{$missing->tasks();},'Missing task gateway fails closed.',LogicException::class);
        $invalid=new UniversalSdk($unused,$unused,null,null,null,static function(){return new stdClass();});
        $throws(static function()use($invalid):void{$invalid->tasks();},'Invalid task gateway fails closed.',LogicException::class);
        $config=new Repository($root.'/config');$kernel=new Kernel($root,$config);
        $kernel->services()->replace('connections',$unused);
        $production=$kernel->universalSdk()->tasks();
        $check($production instanceof TaskGatewayInterface&&$production===$kernel->services()->get('tasks'),'Production legacy task service delegates to same SDK-owned instance without database access.');
        $sourceRoot=dirname(__DIR__,3);
        $legacy=(string)file_get_contents($sourceRoot.'/includes/backend/src/Tasks/Scheduler.php');
        $check(strpos($legacy,'class_alias(')!==false&&!preg_match('/class Scheduler|SELECT |UPDATE /',$legacy),'Legacy scheduler contains no implementation or SQL.');
        $source=(string)file_get_contents($sourceRoot.'/includes/backend/src/Database/Universal/Tasks/Scheduler.php');
        $check(!preg_match('/->(?:query|query_fetch|query_fetch_single)\s*\(|SELECT |UPDATE /',$source),'Scheduler cannot bypass typed SDK task persistence.');
        $kernelSource=(string)file_get_contents($sourceRoot.'/includes/backend/src/Kernel.php');
        $check(strpos($kernelSource,"return \$this->omniversalSdk()->tasks();")!==false,'Kernel compatibility service routes through canonical SDK.');
    } finally { $remove($root); }
};