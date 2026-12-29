<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!in_array('--apply',$argv,true)){echo "Usage: php dev/sql/install-lottery.php --apply\nAdds lottery tables and registers the existing automatic task. No player rewards are issued.\n";exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/config/webengine.tables.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Commerce\CreditCurrencies;
try{
    $config=new Repository($root.'/includes/config');$connections=new ConnectionProvider($config);$db=$connections->get('MuOnline');$wallet=new CreditCurrencies($db,$config->legacy());
    $sql=file_get_contents(__DIR__.'/14 - WEBENGINE LOTTERY.sql');if($sql===false)throw new RuntimeException('Lottery migration is unavailable.');
    $db->transaction(static function()use($db,$wallet,$sql){$db->executeOrFail($sql);$wallet->assertTransactionActive();});
    echo "Lottery tables installed. Existing player accounts and balances preserved.\n";
    // The scheduler belongs to the account database; this setup operation is separate from reward delivery.
    $tasks=$connections->get('Me_MuOnline');$taskWallet=new CreditCurrencies($tasks,$config->legacy(),'Me_MuOnline');$table=$taskWallet->qualifiedTable('Me_MuOnline',ZendaWeb_CRON);
    $tasks->transaction(static function()use($tasks,$table,$taskWallet,$root){
        $row=$tasks->fetchOneOrFail('SELECT cron_id FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE CAST(cron_file_run AS VARCHAR(260))=?',['lottery.php']);
        if(!$row)$tasks->executeOrFail('INSERT INTO '.$table.' (cron_name,cron_file_run,cron_run_time,cron_status,cron_protected,cron_file_md5) VALUES (?,?,?,?,?,?)',['Lottery draws','lottery.php',60,1,0,md5_file($root.'/includes/cron/lottery.php')]);
        $taskWallet->assertTransactionActive();
    });
    echo "Lottery automatic task registered (60 seconds). Existing task settings preserved.\n";
    // Schedule snapshots expire within 30 seconds; avoid deleting shared scheduler files here.
}catch(Throwable $error){fwrite(STDERR,"Lottery installation failed. Check the database connection, permissions and backend diagnostic reference.\n");exit(1);}
