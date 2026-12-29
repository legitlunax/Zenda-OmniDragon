<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Only this connection's #temporary tables are written; no real identities or rewards. */
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.database.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Discord\Settings;
use WebEngine\Backend\Discord\Links;
$checks=0;
function discordSqlCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function discordSqlThrows(callable $operation,string $class,string $message):void{try{$operation();}catch(Throwable $error){discordSqlCheck($error instanceof $class,$message);return;}throw new RuntimeException('Expected exception: '.$message);}
$database=(new ConnectionProvider(new Repository($root.'/includes/config')))->get('Me_MuOnline');
$settings=new Settings(['client_id'=>'123456789012345678','client_secret'=>'fixture-secret','redirect_uri'=>'https://fixture.invalid/api/discord.php']);
$migration=file_get_contents($root.'/dev/sql/9 - WEBENGINE DISCORD LINKS.sql');
if(!is_string($migration)||!preg_match('/CREATE TABLE dbo\.ZendaWeb_DISCORD_LINKS \([\s\S]*?\n    \);/',$migration,$match))throw new RuntimeException('Discord schema fixture could not be extracted.');
$ddl=str_replace('dbo.ZendaWeb_DISCORD_LINKS','#discordLinks',$match[0]);
if(strpos($ddl,'dbo.')!==false||strpos($ddl,'CREATE TABLE #discordLinks')!==0)throw new RuntimeException('Unsafe Discord fixture schema.');
try {
    foreach([
        'CREATE TABLE #discordPoints (user_id INT PRIMARY KEY, username NVARCHAR(10), points INT NOT NULL, updated_at DATETIME DEFAULT GETDATE())',
        'CREATE TABLE #discordFailPoints (user_id INT PRIMARY KEY, username NVARCHAR(10), points INT NOT NULL CHECK(points = 0), updated_at DATETIME DEFAULT GETDATE())',
        $ddl,
    ] as $sql)if($database->db->exec($sql)===false)throw new RuntimeException('Could not create connection-local Discord fixtures.');
    $now=1900000000;$links=new Links($database,$settings,static function()use(&$now){return $now;},'#discordLinks','#discordPoints');
    $profile=['id'=>'234567890123456789','username'=>'mu_player','display_name'=>'MU Player','avatar_url'=>''];
    $database->executeOrFail('INSERT INTO #discordPoints (user_id, username, points) VALUES (?, ?, ?)',[7,'Fixture',9]);
    $first=$links->link(7,'Fixture',$profile);
    discordSqlCheck($first['awarded']===50&&$first['linked']&&(int)$database->fetchOneOrFail('SELECT points FROM #discordPoints WHERE user_id = 7')['points']===59,'SQL commits the permanent mapping and adds 50 to existing coins.');
    $saved=$database->fetchOneOrFail('SELECT * FROM #discordLinks WHERE user_id = 7');
    discordSqlCheck($links->link(7,'Fixture',$profile)['awarded']===0&&$database->fetchOneOrFail('SELECT * FROM #discordLinks WHERE user_id = 7')===$saved,'Identical repeated callbacks preserve the original row and reward.');
    discordSqlCheck((int)$database->fetchOneOrFail('SELECT points FROM #discordPoints WHERE user_id = 7')['points']===59,'Idempotent SQL linking does not credit twice.');
    $other=$profile;$other['id']='345678901234567890';
    discordSqlThrows(static function()use($links,$other){$links->link(7,'Fixture',$other);},DomainException::class,'Permanent MU identity cannot switch Discord accounts.');
    discordSqlThrows(static function()use($links,$profile){$links->link(8,'Second',$profile);},DomainException::class,'The same Discord identity cannot claim on a second MU account.');
    discordSqlThrows(static function()use($links,$other){$links->link(8,'fixture',$other);},DomainException::class,'Case variants cannot bypass the permanent MU username uniqueness.');
    discordSqlCheck($database->fetchOneOrFail('SELECT * FROM #discordPoints WHERE user_id = 8')===null,'Rejected identity reuse never creates a balance.');
    $public=$links->findForAccount('Fixture');
    discordSqlCheck($public['discord_username']==='mu_player'&&$public['profile_url']==='https://discord.com/users/'.$profile['id']&&!isset($public['username'],$public['user_id'],$public['awarded_points']),'SQL profile lookup returns only public Discord display details.');
    $failure=new Links($database,$settings,null,'#discordLinks','#discordFailPoints');
    discordSqlThrows(static function()use($failure,$other){$failure->link(9,'Failed',$other);},RuntimeException::class,'Actual SQL balance constraint failure aborts the link transaction.');
    discordSqlCheck($database->fetchOneOrFail('SELECT * FROM #discordLinks WHERE user_id = 9')===null&&$database->fetchOneOrFail('SELECT * FROM #discordFailPoints WHERE user_id = 9')===null,'SQL failure rolls back mapping, new ledger and one-time reward.');
    $database->executeOrFail('INSERT INTO #discordPoints (user_id, username, points) VALUES (?, ?, ?)',[10,'Full',2100000000]);
    discordSqlThrows(static function()use($links,$other){$links->link(10,'Full',$other);},DomainException::class,'Overflow cannot create an uncredited permanent mapping.');
    discordSqlCheck($database->fetchOneOrFail('SELECT * FROM #discordLinks WHERE user_id = 10')===null,'Balance capacity rejection leaves the account unlinked.');
    $differentReward=new Links($database,new Settings(['client_id'=>'123456789012345678','client_secret'=>'fixture-secret','redirect_uri'=>'https://fixture.invalid/api/discord.php','reward_points'=>80]),null,'#discordLinks','#discordPoints');
    discordSqlCheck($differentReward->state(7,'Fixture')['awarded_points']===50&&$differentReward->link(7,'Fixture',$profile)['awarded']===0,'Changing configured rewards does not rewrite the original reward or award it again.');

    // Database uniqueness protects against races even if a caller bypasses PHP checks.
    $insert='INSERT INTO #discordLinks (user_id, username, discord_id, discord_username, display_name, avatar_url, linked_at, awarded_points) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    foreach([[7,'Duplicate','456789012345678901'],[11,'fixture','456789012345678901'],[11,'Duplicate','234567890123456789']] as $identity)discordSqlThrows(static function()use($database,$insert,$identity,$now){$database->executeOrFail($insert,array_merge($identity,['other','Other','',$now,50]));},RuntimeException::class,'SQL uniqueness independently rejects duplicate MU ID, MU username or Discord ID.');
    discordSqlCheck((int)$database->fetchOneOrFail('SELECT COUNT(*) AS count FROM #discordLinks')['count']===1,'Rejected direct inserts preserve the sole original mapping.');
    discordSqlCheck(strpos($migration,'AFTER UPDATE, DELETE')!==false&&strpos($migration,'i.username COLLATE Latin1_General_BIN2 <> d.username COLLATE Latin1_General_BIN2')!==false&&strpos($migration,'OR i.discord_id <> d.discord_id')!==false&&strpos($migration,'OR i.awarded_points <> d.awarded_points')!==false&&strpos($migration,'ROLLBACK TRANSACTION')!==false,'Production trigger rejects deletion, reassignment or original-reward changes. SQL Server does not support DML triggers on local temporary tables.');
    echo "PASS: $checks SQL Discord link checks. Only connection-local temporary tables were written.\n";
} finally {
    foreach(['#discordLinks','#discordFailPoints','#discordPoints'] as $table)$database->query('DROP TABLE '.$table);
}
