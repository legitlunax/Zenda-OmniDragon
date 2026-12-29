<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Pure unit/contract suites only. Live MSSQL is an explicit separate entry.
require dirname(__DIR__,2).'/includes/backend/autoload.php';
$options=array_slice($argv,1);
$filters=[];
foreach($options as $option){
    if(strpos($option,'--filter=')===0&&strlen($option)>9){$filters[]=substr($option,9);continue;}
    if(!in_array($option,['--workshop','--keep-going','--portable','--help'],true)){fwrite(STDERR,'Unknown option: '.$option.PHP_EOL);exit(1);}
}
if(in_array('--help',$options,true)){
    echo 'Usage: php '. __FILE__ .' [--workshop] [--filter=<name>] [--keep-going] [--portable]'.PHP_EOL;
    echo '--portable runs the self-contained unit baseline; four external-catalog suites remain unrun, not passed.'.PHP_EOL;
    echo '--keep-going reports every isolated suite failure and exits nonzero if any fail.'.PHP_EOL;
    exit(0);
}
$checks=0;$suites=0;$failures=[];
$check=static function(bool $condition,string $label)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$label);++$checks;};
$throws=static function(callable $work,string $label,string $type=Throwable::class)use($check):void{
    try{$work();}catch(Throwable $error){$check($error instanceof $type,$label.' (exception type)');return;}
    $check(false,$label.' (expected rejection)');
};
set_error_handler(static function($level,$message,$file,$line):void{throw new ErrorException($message,0,$level,$file,$line);});
try{
    $paths=in_array('--workshop',$argv,true)?array_map(static function(string $name):string{return __DIR__.'/Unit/'.$name;},[
        'AdaptersTest.php','RecipesTest.php','WorkshopTest.php','WorkshopExecutionTest.php','WorkshopPresentationTest.php'
    ]):glob(__DIR__.'/Unit/*Test.php');
    if($filters){
        $paths=array_values(array_filter($paths,static function(string $path)use($filters):bool{
            $base=basename($path);
            foreach($filters as $f)if(stripos($base,$f)!==false)return true;
            return false;
        }));
    }
    if(in_array('--portable',$options,true)) {
        $external=['CrossDatabaseUniversalCompatibilityTest.php','RankingSchemaTest.php','UniversalCompatibilityDashboardTest.php','UniversalSdkTest.php'];
        foreach($external as $name) echo 'NOT RUN [external schema catalog; required for full validation]: '.$name.PHP_EOL;
        $paths=array_values(array_filter($paths,static function(string $path)use($external):bool{return !in_array(basename($path),$external,true);}));
    }
    if(!$paths)throw new RuntimeException('No unit suites selected.');
    foreach($paths as $path){
        $before=$checks;
        try{
            $suite=require $path;if(!is_callable($suite))throw new RuntimeException('Invalid isolated suite: '.basename($path));
            $suite($check,$throws);++$suites;
            if(in_array('--keep-going',$options,true))echo 'PASS: '.basename($path).' ('.($checks-$before).' checks)'.PHP_EOL;
        }catch(Throwable $error){
            if(!in_array('--keep-going',$options,true))throw $error;
            $failures[]=basename($path);
            fwrite(STDERR,'FAIL: '.basename($path).': '.$error->getMessage().' at '.$error->getFile().':'.$error->getLine().PHP_EOL);
        }
    }
    if($failures){
        fwrite(STDERR,'FAILED: '.count($failures).' isolated suites; '.$suites.' passed. '.$checks.' successful assertions (including partial failed suites).'.PHP_EOL);
        exit(1);
    }
    echo 'PASS: '.$checks.' Commerce Core checks across '.$suites.' isolated suites. No installed bootstrap, SQL or HTTP.'.PHP_EOL;
}finally{restore_error_handler();}
