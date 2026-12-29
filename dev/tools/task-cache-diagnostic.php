<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','cron');
require dirname(__DIR__,2).'/includes/webengine.php';
$checks=[
    ['accounts','Me_MuOnline','SELECT COUNT(*) AS total FROM '._TBL_MI_],
    ['characters','MuOnline','SELECT COUNT(*) AS total FROM '._TBL_CHR_],
    ['guilds','MuOnline','SELECT COUNT(*) AS total FROM '._TBL_GUILD_],
    ['online','Me_MuOnline','SELECT COUNT(*) AS total FROM '._TBL_MS_.' WHERE '._CLMN_CONNSTAT_.' = 1'],
    ['online account columns','Me_MuOnline','SELECT TOP 0 '._CLMN_MS_MEMBID_.', '._CLMN_MS_IP_.' FROM '._TBL_MS_],
    ['active character columns','MuOnline','SELECT TOP 0 '._CLMN_GAMEIDC_.', '._CLMN_AC_ID_.' FROM '._TBL_AC_],
    ['character owner columns','MuOnline','SELECT TOP 0 '._CLMN_CHR_NAME_.', '._CLMN_CHR_ACCID_.' FROM '._TBL_CHR_],
    ['country columns','Me_MuOnline','SELECT TOP 0 account, country FROM '.ZendaWeb_ACCOUNT_COUNTRY],
];
foreach($checks as [$label,$alias,$sql]) {
    try {
        $connection=Connection::Database($alias);
        $statement=$connection->db->query($sql);
        if($statement===false){$info=$connection->db->errorInfo();echo $label.': failed state '.($info[0]??'?').' code '.($info[1]??'?').PHP_EOL;}
        else {echo $label.': OK'.PHP_EOL;$statement->closeCursor();}
    } catch(PDOException $error) { $info=$error->errorInfo;echo $label.': failed state '.($info[0]??'?').' code '.($info[1]??'?').PHP_EOL; }
}
foreach(['SELECT cron_id FROM '.ZendaWeb_CRON.' WHERE cron_file_run = ?','SELECT cron_id FROM '.ZendaWeb_CRON.' WHERE CAST(cron_file_run AS VARCHAR(260)) = ?'] as $index=>$sql) {
    $database=Connection::Database('Me_MuOnline');$statement=$database->db->prepare($sql);
    if($statement&&$statement->execute(['server_info.php']))echo 'Task filename comparison '.$index.': OK'.PHP_EOL;
    else {$info=$statement?$statement->errorInfo():$database->db->errorInfo();echo 'Task filename comparison '.$index.': failed state '.($info[0]??'?').' code '.($info[1]??'?').PHP_EOL;}
    if($statement)$statement->closeCursor();
}
// Schema names only; no account, IP, character, credential or purchase values are printed.
foreach(['Me_MuOnline','MuOnline'] as $alias) {
    $database=Connection::Database($alias);
    $columns=$database->query_fetch("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME IN ('MEMB_STAT','AccountCharacter','Character','ZendaWeb_ACCOUNT_COUNTRY','ZendaWeb_CRON') ORDER BY TABLE_NAME,ORDINAL_POSITION");
    $tables=[];foreach((array)$columns as $column)$tables[$column['TABLE_NAME']][]=$column['COLUMN_NAME'];
    echo $alias.' schema: '.json_encode($tables,JSON_THROW_ON_ERROR).PHP_EOL;
}
