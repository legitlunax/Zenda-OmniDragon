<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicit SQL integration check. Only connection-local #temporary tables are written. */
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/classes/class.validator.php';
require_once $root.'/includes/classes/class.voteshop.php';
use WebEngine\Backend\SocialSharing\Campaigns;
use WebEngine\Backend\SocialSharing\Rewards;
use WebEngine\Backend\SocialSharing\Cooldown;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
function check_value($value){return $value!==null&&$value!=='';}
define('ZendaWeb_VOTESHOP_POINTS','#socialPoints');
$checks=0;
function sqlSocialCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function sqlSocialThrows(callable $fn,string $class,string $message):void{try{$fn();}catch(Throwable $error){sqlSocialCheck($error instanceof $class,$message);return;}throw new RuntimeException('No exception: '.$message);}
$repo=new Repository($root.'/includes/config');$db=(new ConnectionProvider($repo))->get('Me_MuOnline');
$now=1800000000;
$fixtureConfig=$repo->json('socialshares');$fixtureConfig['active']=true;$fixtureConfig['reward_points']=2;
$campaigns=new Campaigns($fixtureConfig);
$customConfig=$fixtureConfig;$customConfig['reward_points']=7;
$customCampaigns=new Campaigns($customConfig);
$migration=file_get_contents($root.'/dev/sql/8 - WEBENGINE SOCIAL SHARES.sql');
if($migration===false)throw new RuntimeException('Could not read social sharing migration.');
// Execute the actual installer SQL against this connection's temporary tables.
// OBJECT_ID and constraint catalogs must use tempdb; no dbo mutation is allowed.
$temporaryMigration=str_replace([
    "'dbo.ZendaWeb_VOTESHOP_POINTS'", "'dbo.ZendaWeb_SOCIAL_SHARES'",
    'dbo.ZendaWeb_VOTESHOP_POINTS', 'dbo.ZendaWeb_SOCIAL_SHARES', 'sys.check_constraints'
],[
    "'tempdb..#socialPoints'", "'tempdb..#socialHistory'",
    '#socialPoints', '#socialHistory', 'tempdb.sys.check_constraints'
],$migration);
if(preg_match('/\bdbo\s*\./i',$temporaryMigration)||preg_match('/\b(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|MERGE|TRUNCATE|DROP\s+TABLE)\b/i',$temporaryMigration))throw new RuntimeException('Unsafe temporary migration target.');
preg_match_all('/\b(?:CREATE|ALTER)\s+TABLE\s+([^\s(;]+)/i',$temporaryMigration,$migrationTargets);
if(!$migrationTargets[1]||array_unique($migrationTargets[1])!==['#socialHistory'])throw new RuntimeException('Migration must only alter the connection-local history table.');
$upgrade=static function()use($db,$temporaryMigration):void{if($db->db->exec($temporaryMigration)===false)throw new RuntimeException('Temporary schema migration failed.');};
try{
    // Direct execution keeps SQL Server temporary tables in the connection scope.
    // Preparing CREATE TABLE would scope them to sp_prepexec on the ODBC driver.
    foreach([
        'CREATE TABLE #socialPoints (user_id INT PRIMARY KEY, username NVARCHAR(10), points INT NOT NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE())',
        "CREATE TABLE #socialHistory (id BIGINT IDENTITY PRIMARY KEY, user_id INT, username NVARCHAR(10), campaign_id VARCHAR(64), platform VARCHAR(16), points INT NOT NULL CHECK(points = 2), claimed_at BIGINT, CONSTRAINT CK_ZendaWeb_SOCIAL_SHARES_platform CHECK(platform IN ('facebook','x','instagram','whatsapp','tiktok','telegram')), CONSTRAINT CK_socialHistory_existing_account CHECK(user_id > 0))",
        'CREATE TABLE #socialFail (id BIGINT IDENTITY PRIMARY KEY, user_id INT, username NVARCHAR(10), campaign_id VARCHAR(64), platform VARCHAR(16), points INT CHECK(points = 99), claimed_at BIGINT)'
    ] as $sql)if($db->db->exec($sql)===false)throw new RuntimeException('Could not create connection-local test tables.');
    $db->executeOrFail('INSERT INTO #socialPoints (user_id, username, points) VALUES (?, ?, ?)',[77,'Legacy',12]);
    $db->executeOrFail('INSERT INTO #socialHistory (user_id, username, campaign_id, platform, points, claimed_at) VALUES (?, ?, ?, ?, ?, ?)',[77,'Legacy','zendamu-community','facebook',2,$now-400]);
    $legacyClaim=$db->fetchOneOrFail('SELECT * FROM #socialHistory WHERE user_id = 77');
    $db->executeOrFail('INSERT INTO #socialHistory (user_id, username, campaign_id, platform, points, claimed_at) VALUES (?, ?, ?, ?, ?, ?)',[81,'OldInsta','zendamu-community','instagram',2,$now-100]);
    $db->executeOrFail('INSERT INTO #socialHistory (user_id, username, campaign_id, platform, points, claimed_at) VALUES (?, ?, ?, ?, ?, ?)',[82,'OldTikTok','zendamu-community','tiktok',2,$now-200]);
    $retiredClaims=$db->fetchAllOrFail('SELECT * FROM #socialHistory WHERE user_id IN (?, ?) ORDER BY id',[81,82]);
    $upgrade();
    sqlSocialCheck($db->fetchOneOrFail('SELECT * FROM #socialHistory WHERE user_id = 77')===$legacyClaim,'Schema upgrade preserves every original history field and identity.');
    sqlSocialCheck($db->fetchAllOrFail('SELECT * FROM #socialHistory WHERE user_id IN (?, ?) ORDER BY id',[81,82])===$retiredClaims,'Adding Reddit preserves every Instagram and TikTok history field and identity.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 77')['points']===12,'Schema upgrade preserves existing vote balances.');
    sqlSocialCheck((int)$db->fetchOneOrFail("SELECT COUNT(*) AS total FROM tempdb.sys.check_constraints WHERE parent_object_id = OBJECT_ID('tempdb..#socialHistory') AND name IN ('CK_ZendaWeb_SOCIAL_SHARES_platform','CK_socialHistory_existing_account')")['total']===2,'Upgrade replaces the known platform check and preserves the unrelated account check.');
    $platformConstraint=$db->fetchOneOrFail("SELECT definition, is_disabled, is_not_trusted FROM tempdb.sys.check_constraints WHERE parent_object_id = OBJECT_ID('tempdb..#socialHistory') AND name = 'CK_ZendaWeb_SOCIAL_SHARES_platform'");
    sqlSocialCheck($platformConstraint!==null&&stripos($platformConstraint['definition'],'reddit')!==false&&!(bool)$platformConstraint['is_disabled']&&!(bool)$platformConstraint['is_not_trusted'],'The upgraded platform constraint permits Reddit and remains enabled and trusted.');
    $pointConstraint=$db->fetchOneOrFail("SELECT is_disabled, is_not_trusted FROM tempdb.sys.check_constraints WHERE parent_object_id = OBJECT_ID('tempdb..#socialHistory') AND name = 'CK_ZendaWeb_SOCIAL_SHARES_points'");
    sqlSocialCheck($pointConstraint!==null&&!(bool)$pointConstraint['is_disabled']&&!(bool)$pointConstraint['is_not_trusted'],'Migrated reward range is named, enabled and checked against existing history.');
    $upgrade();
    sqlSocialCheck($db->fetchOneOrFail('SELECT * FROM #socialHistory WHERE user_id = 77')===$legacyClaim,'Re-running the installer remains idempotent and preserves old claims.');
    sqlSocialCheck($db->fetchAllOrFail('SELECT * FROM #socialHistory WHERE user_id IN (?, ?) ORDER BY id',[81,82])===$retiredClaims,'Repeated schema upgrades retain removed-platform history.');
    sqlSocialCheck((int)$db->fetchOneOrFail("SELECT COUNT(*) AS total FROM tempdb.sys.check_constraints WHERE parent_object_id = OBJECT_ID('tempdb..#socialHistory') AND name = 'CK_ZendaWeb_SOCIAL_SHARES_points'")['total']===1,'Repeated upgrade creates exactly one reward range check.');

    $customRewards=new Rewards($db,$customCampaigns,true,static function()use(&$now){return $now;},'#socialHistory','#socialPoints');
    $redditAward=$customRewards->claim(79,'Reddit','zendamu-community','reddit',true);
    sqlSocialCheck($redditAward['awarded']===7&&$redditAward['balance']===7&&$db->fetchOneOrFail('SELECT platform FROM #socialHistory WHERE user_id = 79')['platform']==='reddit','Reddit rewards write the configured amount through the migrated SQL constraint.');
    sqlSocialThrows(static function()use($customRewards){$customRewards->claim(79,'Reddit','zendamu-community','reddit',true);},Cooldown::class,'Reddit claims retain the per-account 24-hour cooldown.');
    foreach(['instagram','tiktok'] as $removed)sqlSocialThrows(static function()use($customRewards,$removed){$customRewards->claim(79,'Reddit','zendamu-community',$removed,true);},DomainException::class,'Removed platforms cannot create new SQL reward claims: '.$removed);
    sqlSocialThrows(static function()use($customRewards){$customRewards->claim(77,'Legacy','zendamu-community','facebook',true);},Cooldown::class,'A pre-upgrade two-coin claim still enforces its original cooldown.');
    $customAward=$customRewards->claim(77,'Legacy','zendamu-community','x',true);
    sqlSocialCheck($customAward['awarded']===7&&$customAward['balance']===19,'Configured seven-coin reward credits an existing ledger atomically.');
    sqlSocialCheck((int)$db->fetchOneOrFail("SELECT points FROM #socialHistory WHERE user_id = 77 AND platform = 'x'")['points']===7,'History records the configured amount at claim time.');
    sqlSocialThrows(static function()use($customRewards){$customRewards->claim(77,'Legacy','zendamu-community','x',true);},Cooldown::class,'Configured reward still enforces one claim per platform per 24 hours.');
    $customFailure=new Rewards($db,$customCampaigns,true,static function()use(&$now){return $now;},'#socialFail','#socialPoints');
    sqlSocialThrows(static function()use($customFailure){$customFailure->claim(77,'Legacy','zendamu-community','telegram',true);},RuntimeException::class,'Configured reward rolls back if history insertion fails.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 77')['points']===19,'Failed configured reward preserves the existing balance.');
    sqlSocialThrows(static function()use($customFailure){$customFailure->claim(78,'NewLegacy','zendamu-community','telegram',true);},RuntimeException::class,'Configured first reward rolls back on history failure.');
    sqlSocialCheck($db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 78')===null,'Failed configured reward removes its newly created ledger.');
    $now+=86000;
    sqlSocialCheck($customRewards->claim(77,'Legacy','zendamu-community','facebook',true)['balance']===26,'Legacy cooldown expires at exactly 24 hours using the new configured amount.');
    sqlSocialCheck($db->fetchOneOrFail('SELECT * FROM #socialHistory WHERE id = ?',[$legacyClaim['id']])===$legacyClaim,'New configured rewards do not rewrite old two-coin history.');
    $customState=$customRewards->state(77,'Legacy');
    sqlSocialCheck($customState['points']===7&&$customState['posts'][0]['points']===7,'State exposes the configured amount while retaining historical claim values.');

    foreach([0,-1,2100000001] as $invalidPoints)sqlSocialThrows(static function()use($db,$invalidPoints,$now){$db->executeOrFail('INSERT INTO #socialHistory (user_id, username, campaign_id, platform, points, claimed_at) VALUES (?, ?, ?, ?, ?, ?)',[88,'Range','zendamu-community','tiktok',$invalidPoints,$now]);},RuntimeException::class,'Migrated history rejects an out-of-range reward of '.$invalidPoints.'.');
    $db->executeOrFail('INSERT INTO #socialHistory (user_id, username, campaign_id, platform, points, claimed_at) VALUES (?, ?, ?, ?, ?, ?)',[88,'Range','zendamu-community','tiktok',2100000000,$now]);
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT points FROM #socialHistory WHERE user_id = 88')['points']===2100000000,'Migrated history accepts the configured upper reward bound.');

    $rewards=new Rewards($db,$campaigns,true,static function()use(&$now){return $now;},'#socialHistory','#socialPoints');
    $award=$rewards->claim(7,'Fixture','zendamu-community','facebook',true);
    sqlSocialCheck($award['balance']===2,'First claim creates and credits the temporary ledger.');
    sqlSocialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','zendamu-community','facebook',true);},Cooldown::class,'Duplicate cannot award in SQL.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT COUNT(*) AS total FROM #socialHistory WHERE user_id = 7')['total']===1,'Duplicate produces no second history record.');
    sqlSocialCheck($rewards->claim(7,'Fixture','zendamu-community','x',true)['balance']===4,'Platforms have independent daily rewards.');
    $failure=new Rewards($db,$campaigns,true,static function()use(&$now){return $now;},'#socialFail','#socialPoints');
    sqlSocialThrows(static function()use($failure){$failure->claim(7,'Fixture','zendamu-community','reddit',true);},RuntimeException::class,'Real SQL history constraint failure aborts reward.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 7')['points']===4,'SQL rollback preserves the old balance.');
    sqlSocialThrows(static function()use($failure){$failure->claim(8,'Second','zendamu-community','reddit',true);},RuntimeException::class,'Failure on first use aborts the transaction.');
    sqlSocialCheck($db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 8')===null,'SQL rollback removes a newly created ledger.');
    $now+=86399;sqlSocialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','zendamu-community','facebook',true);},Cooldown::class,'SQL cooldown remains enforced at its last second.');
    $now++;sqlSocialCheck($rewards->claim(7,'Fixture','zendamu-community','facebook',true)['balance']===6,'SQL claim becomes available at exactly 24 hours.');
    sqlSocialCheck(count($rewards->state(7,'Fixture')['history'])===3,'State reads back the successful claims only.');

    // Interleave a social claim after the legacy vote read and before its UPDATE.
    // This reproduces the stale-read case that formerly overwrote new coins.
    $interleaved=new class($db,$rewards){
        public bool $interleave=true;public $db;private $_dbHandle;private $rewards;
        public function __construct($db,$rewards){$this->db=$db->db;$this->_dbHandle=$db;$this->rewards=$rewards;}
        public function query_fetch_single($sql,$params){return $this->_dbHandle->query_fetch_single($sql,$params);}
        public function query($sql,$params){if($this->interleave&&strpos($sql,'UPDATE')===0){$this->interleave=false;$this->rewards->claim(7,'Fixture','zendamu-community','telegram',true);}return $this->_dbHandle->query($sql,$params);}
        public function transaction(callable $operation){return $this->_dbHandle->transaction($operation);}
        public function __call($name,array $args){return $this->_dbHandle->$name(...$args);}
    };
    $reflection=new ReflectionClass(VoteShop::class);$vote=$reflection->newInstanceWithoutConstructor();$property=$reflection->getProperty('_dbWeb');$property->setAccessible(true);$property->setValue($vote,$interleaved);
    sqlSocialCheck($vote->adjustPoints(7,'Fixture',1)===9,'A normal vote and interleaved social reward both survive.');
    sqlSocialCheck($vote->adjustPoints(7,'Fixture',-99)===0,'Existing negative balance clamp remains valid.');
    sqlSocialCheck($vote->adjustPoints(7,'Fixture',2100000001)===2100000000,'Existing upper balance clamp remains valid.');
    sqlSocialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','zendamu-community','reddit',true);},DomainException::class,'A capped balance cannot record an uncredited claim.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT COUNT(*) AS total FROM #socialHistory WHERE user_id = 7')['total']===4,'Failed capped reward creates no cooldown or history.');
    $db->executeOrFail('DROP TABLE #socialHistory');
    $upgrade();
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT COUNT(*) AS total FROM #socialHistory')['total']===0,'Fresh installer creates empty history without seeded claims.');
    sqlSocialCheck((int)$db->fetchOneOrFail('SELECT points FROM #socialPoints WHERE user_id = 77')['points']===26,'Fresh history installation also leaves existing ledgers unchanged.');
    sqlSocialCheck($customRewards->claim(9,'Fresh','zendamu-community','facebook',true)['balance']===7,'Fresh installer allows a configured seven-coin reward.');
    echo 'PASS: '.$checks." SQL social sharing checks. Only connection-local temporary tables were written.\n";
}finally{
    foreach(['#socialFail','#socialHistory','#socialPoints'] as $table)$db->query('DROP TABLE '.$table);
}
