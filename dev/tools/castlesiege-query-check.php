<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Compile captured production native SELECTs as TOP 0. No native/player rows or SQL writes. */
if(count($argv)!==2||$argv[1]!=='--read-only'){
    echo "Usage: php dev/tools/castlesiege-query-check.php --read-only\n";
    echo "Default: no connection. Explicit read-only mode checks native schema and query compilation with TOP 0; no player records or database writes.\n";
    exit(count($argv)>1?1:0);
}
$root=dirname(__DIR__,2);
ob_start();
try{require $root.'/dev/tests/castle-siege-repository.php';$captured=$db->queries;}
finally{ob_end_clean();}
require_once $root.'/includes/classes/class.database.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Commerce\CreditCurrencies;
\WebEngine\Backend\Support\ErrorHandler::install($root);
try{
    $config=new Repository($root.'/includes/config');$connections=new ConnectionProvider($config);
    $actual=$connections->get('MuOnline');$wallet=new CreditCurrencies($actual,$config->legacy());
    $kernel=new \WebEngine\Backend\Kernel($root,$config);$kernel->serverModes()->load(strtolower((string)$config->legacy()['server_files']));
    $native=[
        'MuCastle_DATA'=>['_TBL_MUCASTLE_DATA_','MuOnline'], 'MuCastle_REG_SIEGE'=>['_TBL_MUCASTLE_RS_','MuOnline'],
        'MuCastle_SIEGE_GUILDLIST'=>['_TBL_MUCASTLE_SGL_','MuOnline'],'Guild'=>['_TBL_GUILD_','MuOnline'],
        'GuildMember'=>['_TBL_GUILDMEMB_','MuOnline'],'Character'=>['_TBL_CHR_','MuOnline'],'MEMB_INFO'=>['_TBL_MI_','Me_MuOnline'],
    ];
    $checks=[];$stage='native-query';
    foreach($captured as [$query,$parameters]){
        if(strpos($query,'SELECT TOP ')!==0||strpos($query,'WEBENGINE_')!==false)continue;
        foreach($native as $table=>$mapping)$query=str_replace('[FixtureMu].[dbo].['.$table.']',$wallet->qualifiedTable($mapping[1],defined($mapping[0])?(string)constant($mapping[0]):$table),$query);
        $query=preg_replace('/\bSELECT TOP [0-9]+\b/','SELECT TOP 0',$query);
        if(isset($checks[$query]))continue;
        $stage='native-query-'.(count($checks)+1);
        if(strpos($query,'FixtureMu')!==false||strpos($query,'SELECT TOP 0')!==0)throw new LogicException('Invalid read-only query projection.');
        $statement=$actual->db->prepare($query);
        if($statement)foreach($parameters as $index=>$parameter)$statement->bindValue($index+1,$parameter,is_int($parameter)?PDO::PARAM_INT:PDO::PARAM_STR);
        try{if(!$statement||!$statement->execute()){
            $info=$statement?$statement->errorInfo():$actual->db->errorInfo();
            $state=preg_match('/\A[A-Z0-9]{5}\z/D',(string)($info[0]??''))?$info[0]:'unknown';
            $reason='driver error';$message=(string)($info[2]??'');
            foreach(['syntax'=>'syntax','Invalid column'=>'column','Invalid object'=>'object','restricted data type'=>'type','Conversion failed'=>'conversion','parameter'=>'parameter','cursor'=>'cursor','collation'=>'collation'] as $match=>$label)if(stripos($message,$match)!==false)$reason=$label;
            if(is_numeric($info[1]??null))echo 'Native driver code: '.(int)$info[1].".\n";
            if($state==='22018'&&count(array_filter($parameters,'is_int'))===count($parameters)){
                $statement->closeCursor();$retry=$actual->db->prepare(str_replace('?','CAST(? AS int)',$query));
                try{if($retry&&$retry->execute($parameters)&&$retry->fetchAll(PDO::FETCH_ASSOC)===[])echo "Integer-predicate cast diagnostic passed; original query still rejected by the installed ODBC driver.\n";}
                finally{if($retry)$retry->closeCursor();}
                $typed=$actual->db->prepare($query);
                try{if($typed){foreach($parameters as $i=>$parameter)$typed->bindValue($i+1,$parameter,PDO::PARAM_INT);if($typed->execute()&&$typed->fetchAll(PDO::FETCH_ASSOC)===[])echo "Explicit integer binding diagnostic passed; default execute-array binding failed.\n";}}
                finally{if($typed)$typed->closeCursor();}
                $strings=$actual->db->prepare($query);
                try{if($strings&&$strings->execute(array_map('strval',$parameters))&&$strings->fetchAll(PDO::FETCH_ASSOC)===[])echo "Stable string parameter diagnostic passed with the existing execute-array API.\n";}
                finally{if($strings)$strings->closeCursor();}
            }
            throw new DomainException($stage.' / '.$state.' / '.$reason);
        }
            if($statement->fetchAll(PDO::FETCH_ASSOC)!==[])throw new LogicException('Read-only query unexpectedly returned records.');
        }finally{if($statement)$statement->closeCursor();}
        $checks[$query]=true;
    }
    $stage='metadata';$support=(new \WebEngine\Backend\CastleSiege\SqlRepository($actual,$wallet))->support();
    if(empty($support['native_ready']))throw new RuntimeException('Native metadata is incompatible.');
    echo 'Castle Siege native metadata and '.count($checks)." production query shapes compiled. Zero player rows; no database writes.\n";
    $calendar=$actual->fetchAllTypedOrFail('SELECT TOP 32 [MAP_SVR_GROUP] AS map_group,CONVERT(varchar(19),[SIEGE_START_DATE],120) AS cycle_start,CONVERT(varchar(19),[SIEGE_END_DATE],120) AS cycle_end FROM '.$wallet->qualifiedTable('MuOnline','MuCastle_DATA').' ORDER BY [MAP_SVR_GROUP]');
    foreach($calendar as $row)echo 'Native calendar: group '.(int)$row['map_group'].' / '.$row['cycle_start'].' / '.$row['cycle_end']."\n";
}catch(Throwable $error){
    if($error instanceof DomainException&&preg_match('/\Anative-query-[0-9]+ \/ (?:[A-Z0-9]{5}|unknown) \/ [a-z ]+\z/D',$error->getMessage()))fwrite(STDERR,$error->getMessage()."\n");
    $reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','query-check','CASTLE_SIEGE_QUERY_CHECK_FAILED');
    fwrite(STDERR,'Castle Siege read-only query check failed. Reference: '.$reference."\n");exit(1);
}
