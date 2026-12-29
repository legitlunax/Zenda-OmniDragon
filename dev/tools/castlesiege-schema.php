<?php
declare(strict_types=1);
/** Explicit read-only metadata probe. No CMS bootstrap, stored-procedure calls or player rows. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.database.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
try {
    $config=new Repository($root.'/includes/config');
    $connections=new ConnectionProvider($config);
    $db=$connections->get('MuOnline');
    $tables=['MuCastle_DATA','MuCastle_REG_SIEGE','MuCastle_SIEGE_GUILDLIST','Guild','GuildMember','Character'];
    $columns=$db->fetchAllOrFail('SELECT t.name AS table_name,c.name AS column_name,ty.name AS data_type,c.max_length,c.is_nullable,c.is_identity FROM sys.tables t JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE t.name IN (?,?,?,?,?,?) ORDER BY t.name,c.column_id',$tables);
    $procedures=$db->fetchAllOrFail("SELECT p.name AS procedure_name,CONVERT(VARCHAR(MAX),m.definition) AS definition FROM sys.procedures p JOIN sys.sql_modules m ON m.object_id=p.object_id WHERE p.name LIKE 'WZ_CS[_]%' ORDER BY p.name");
    $extraTables=$db->fetchAllOrFail("SELECT name FROM sys.tables WHERE name LIKE '%Castle%' OR name LIKE '%Siege%' ORDER BY name");
    $report=['active_adapter'=>(string)($config->legacy()['server_files']??''),'columns'=>$columns,'native_procedures'=>$procedures,'castle_tables'=>$extraTables];
    $target=$root.'/dev/artifacts/castlesiege-schema-review.json';
    file_put_contents($target,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL,LOCK_EX);
    echo json_encode(['metadata_read_ok'=>true,'adapter'=>$report['active_adapter'],'columns'=>count($columns),'procedures'=>count($procedures),'report'=>'dev/artifacts/castlesiege-schema-review.json','player_rows_read'=>false,'database_writes'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $error) {
    fwrite(STDERR,"Castle Siege metadata unavailable. No game data or schema was changed.\n");exit(1);
}
