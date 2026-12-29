<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Recording dB adapters and owned temporary JSON; no SQL connection or installed bootstrap.
$source=dirname(__DIR__,2);require $source.'/includes/backend/autoload.php';require $source.'/includes/config/xteam.tables.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\PublicSite\Profiles;
use WebEngine\Backend\Kernel;
$checks=0;
function profileCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
class ProfileRecordingDatabase extends dB
{
    public array $queries=[];
    public bool $fail=false;
    public $owner=['owner_account'=>'PrivateOwner'];
    public $guild=[['Admission'=>'approval','Members'=>17]];
    public function __construct(){}
    public function query_fetch_single($sql,$args=''){$this->queries[]=[$sql,$args];if($this->fail)throw new RuntimeException('Synthetic failure');return $this->owner;}
    public function query_fetch($sql,$args=''){$this->queries[]=[$sql,$args];if($this->fail)throw new RuntimeException('Synthetic failure');return $this->guild;}
    public function query($sql,$args=''){$this->queries[]=[$sql,$args];throw new RuntimeException('Public construction must never write or run DDL');}
}
class Connection{public static array $requests=[];public static function Database($name){self::$requests[]=$name;return $GLOBALS['profileDatabase'];}}
$temporary=sys_get_temp_dir().'/webengine-profile-read-'.bin2hex(random_bytes(8));mkdir($temporary.'/modules',0700,true);
try{
    $repository=new Repository($temporary);
    $repository->save('webengine',['server_name'=>'Fixture','SQL_DB_HOST'=>'invalid-fixture','SQL_DB_PORT'=>'0','SQL_DB_NAME'=>'memory','SQL_DB_2_NAME'=>'memory','SQL_DB_USER'=>'fixture','SQL_DB_PASS'=>'fixture','SQL_PDO_DRIVER'=>'0','SQL_USE_2_DB'=>false]);
    $repository->save('characterpanel',['actions'=>['addstats'=>['max_stats'=>42000]]]);$repository->save('guilds',['max_members'=>24]);
    $profileDatabase=new ProfileRecordingDatabase();$connections=0;$linked=[];
    $provider=new ConnectionProvider($repository,false,static function()use(&$connections,$profileDatabase){++$connections;return $profileDatabase;});
    $linkReader=new class{public array $accounts=[];public function findForAccount($owner){$this->accounts[]=$owner;return ['discord_display_name'=>'Public display','discord_user_id'=>'123'];}};
    $profiles=new Profiles($provider,$repository,static function()use($linkReader){return $linkReader;});
    profileCheck($connections===0&&$profiles->maximumStats()===42000,'Profile stat reads remain connection-free and use configured limits');
    $discord=$profiles->discord('Hero');
    profileCheck($discord===['discord_display_name'=>'Public display','discord_user_id'=>'123']&&$linkReader->accounts===['PrivateOwner'],'Discord resolution returns public link data without returning the character owner');
    profileCheck($profileDatabase->queries[0][1]===['Hero'],'Character ownership lookup uses a bound character name');
    $profileDatabase->owner=null;
    profileCheck($profiles->discord('Missing')===null&&count($linkReader->accounts)===1,'Missing ownership never reaches Discord links');
    $profileDatabase->fail=true;
    profileCheck($profiles->discord('Unavailable')===null,'Optional Discord failure does not break a profile');
    $profileDatabase->fail=false;
    $guild=$profiles->guild('Fixture',2);
    profileCheck($guild===['Admission'=>'approval','Members'=>17,'Capacity'=>24],'Guild read prepares saved admission, native member count and configured capacity');
    $query=end($profileDatabase->queries);
    profileCheck($query[1]===['Fixture']&&strpos($query[0],'[GuildMember]')!==false&&strpos($query[0],'[G_Master]')!==false,'Guild reads use mapped identifiers and a bound name');
    $profileDatabase->fail=true;
    profileCheck($profiles->guild('Unavailable',2)===['Admission'=>'open','Members'=>2,'Capacity'=>24],'Unavailable admission retains the existing fallback');
    $profileDatabase->fail=false;$profileDatabase->queries=[];
    $kernel=new Kernel($source,$repository);
    $first=$kernel->services()->get('rankings.reader');$second=$kernel->services()->get('rankings.reader');
    profileCheck($first===$second&&Connection::$requests===[],'Ticker and module resolve one request-owned ranking instance without eager connections');
    profileCheck($profileDatabase->queries===[],'Actual ranking construction performs no queries or table setup');
    echo 'PASS: '.$checks.' private-owner, optional profile, mapped guild and ranking-construction checks. Recording adapters only.'.PHP_EOL;
}finally{
    foreach(glob($temporary.'/*')?:[] as $file)if(is_file($file))unlink($file);
    rmdir($temporary.'/modules');rmdir($temporary);
}
