<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$apply=in_array('--apply',$argv,true);
if(!$apply){
    echo "Castle Siege installation plan (no database connection or changes):\n";
    echo "- Add four website tables: cycles, account awards, registration requests and administrative audit.\n";
    echo "- Register/update the existing Castle Siege task checksum and 60-second interval; retain its enabled/disabled status.\n";
    echo "- Preserve all emulator tables/procedures, native registrations, owners and player balances.\n";
    echo "Review CASTLESIEGE-SCHEMA.md and obtain approval before running: php dev/sql/install-castlesiege.php --apply\n";
    exit;
}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/config/webengine.tables.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Commerce\CreditCurrencies;
\WebEngine\Backend\Support\ErrorHandler::install($root);
try{
    $sql=file_get_contents(__DIR__.'/15 - WEBENGINE CASTLE SIEGE.sql');
    if($sql===false)throw new RuntimeException('Castle Siege migration is unavailable.');
    $config=new Repository($root.'/includes/config');$connections=new ConnectionProvider($config);
    $db=$connections->get('MuOnline');$wallet=new CreditCurrencies($db,$config->legacy());
    $db->transaction(static function()use($db,$wallet,$sql){$db->executeOrFail($sql);$wallet->assertTransactionActive();
        if(!(new \WebEngine\Backend\CastleSiege\SqlRepository($db,$wallet))->support()['ledger_ready'])throw new RuntimeException('Installed Castle Siege ledger metadata or unique indexes are incompatible.');});
    echo "Castle Siege website tables installed. Game state and player balances preserved.\n";
    // Setup only: the existing scheduler lives on the configured account database.
    $tasks=$connections->get('Me_MuOnline');$taskWallet=new CreditCurrencies($tasks,$config->legacy(),'Me_MuOnline');
    $table=$taskWallet->qualifiedTable('Me_MuOnline',ZendaWeb_CRON);$cron=$root.'/includes/cron/castle_siege.php';
    if(!is_file($cron))throw new RuntimeException('Castle Siege task is unavailable.');
    $tasks->transaction(static function()use($tasks,$table,$taskWallet,$cron){
        $rows=$tasks->fetchAllTypedOrFail('SELECT TOP 2 cron_id FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE CAST(cron_file_run AS varchar(260))=CAST(? AS varchar(260))',['castle_siege.php']);
        if(count($rows)>1)throw new RuntimeException('Duplicate Castle Siege scheduler tasks require review.');$row=$rows[0]??null;
        if(!$row)$tasks->executeTypedOrFail('INSERT INTO '.$table.' (cron_name,cron_file_run,cron_run_time,cron_status,cron_protected,cron_file_md5) VALUES (?,?,?,?,?,?)',['Castle Siege website sync','castle_siege.php',60,1,0,md5_file($cron)]);
        else $tasks->executeTypedOrFail('UPDATE '.$table.' SET cron_run_time=?,cron_file_md5=? WHERE cron_id=?',[60,md5_file($cron),(int)$row['cron_id']]);
        $taskWallet->assertTransactionActive();
    });
    echo "Castle Siege task checksum and 60-second interval saved; existing enabled/disabled status retained.\n";
}catch(Throwable $error){
    $reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','install','CASTLE_SIEGE_INSTALL_FAILED');
    fwrite(STDERR,'Castle Siege installation failed. Reference: '.$reference.". No raw SQL or credentials are printed.\n");exit(1);
}
