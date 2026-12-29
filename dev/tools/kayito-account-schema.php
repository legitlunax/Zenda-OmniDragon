<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicit schema in, reviewable SQL out. No connections, configurations or execution. */
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
$usage="Usage: php dev/tools/kayito-account-schema.php --plan [--schema PATH] [--source MuOnline97k] [--json] [--stdout]\nPlan only. Adds WEBENGINE account objects in the existing database; native table definitions stay unchanged. No SQL execution or installed configuration changes.\n";
if(count($argv)===1){echo $usage;exit;}
try{
    $schema=$root.'/dev/fixtures/kayito97k-live-schema.json';$source=null;$json=false;$stdout=false;$plan=false;$seen=[];
    for($index=1;$index<count($argv);++$index){
        $option=$argv[$index];if(isset($seen[$option]))throw new DomainException('Repeated option.');$seen[$option]=true;
        if($option==='--plan')$plan=true;
        elseif($option==='--json')$json=true;
        elseif($option==='--stdout')$stdout=true;
        elseif(in_array($option,['--schema','--source'],true)){
            if(!isset($argv[$index+1])||strpos($argv[$index+1],'--')===0)throw new DomainException('Option value is missing.');
            $value=$argv[++$index];if($option==='--schema')$schema=$value;else $source=$value;
        }else throw new DomainException('Only plan options are supported; SQL execution is unavailable.');
    }
    if(!$plan)throw new DomainException('Use --plan to generate reviewable SQL.');
    if(!is_file($schema)||filesize($schema)>2000000)throw new DomainException('Schema snapshot is unavailable or too large.');
    $snapshot=json_decode(file_get_contents($schema),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($snapshot))throw new DomainException('Invalid schema snapshot.');
    $result=\WebEngine\Backend\Game\KayitoAccountSchema::plan($snapshot,$source);
    $sql='-- Existing database: '.$result['database'].'; WebEngine account view: '.$result['account_view'].'; '.count($result['batches'])." reviewable batches.\n-- No SQL was executed. Native table DDL is absent.\n";
    foreach($result['batches'] as $batch)$sql.="\n-- Batch: ".$batch['id'].' / '.$batch['database']."\n".$batch['sql']."\nGO\n";
    if(!$stdout){
        $directory=$root.'/dev/artifacts';if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new RuntimeException('Could not create the owned plan directory.');
        $path=$directory.'/kayito-account-plan-'.substr($result['schema_hash'],0,12).'-'.bin2hex(random_bytes(4)).'.sql';
        if(file_put_contents($path,$sql,LOCK_EX)===false)throw new RuntimeException('Could not save the owned plan artifact.');$result['artifact_path']=$path;
    }
    if($json)echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
    elseif($stdout)echo $sql;
    else echo 'Saved WebEngine-only account objects in '.count($result['batches']).' reviewable batches: '.$result['artifact_path']."\nNo SQL was executed.\n";
}catch(Throwable $error){fwrite(STDERR,'Plan failed: '.$error->getMessage()."\n".$usage);exit(1);}
