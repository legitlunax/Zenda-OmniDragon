<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

/**
 * The player profile shows the inventory the SDK serves.
 *
 * The profile page is the one place where a character, its equipment and its
 * statistics meet. Its inventory is decoded by the commerce core service, and
 * that service is the SDK runtime the universal draft configures - so the
 * equipment a visitor sees comes from the container the draft names, decoded
 * with the codec and the layout the draft carries.
 *
 * Two modes run in separate processes, because a mode declares classes the
 * other one must not:
 *
 *   synthetic - the page with a synthetic profile reader, proving the page,
 *               the armory and the inventory the SDK runtime serves;
 *   draft     - the page with the real profile reader, reading a deployment
 *               whose tables and columns are the ones the activated draft
 *               publishes. The reader and the page are then proved together.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration.
 */
$root=dirname(__DIR__,2);

// The parent runs the modes as isolated children.
if((string)($argv[1]??'')===''){
    require $root.'/includes/backend/autoload.php';
    $checks=0;$failed=[];
    foreach(['synthetic','draft','guild'] as $mode){
        $process=proc_open([PHP_BINARY,__FILE__,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Cannot start the isolated player profile mode: '.$mode);
        fclose($pipes[0]);
        $output=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($process)!==0||trim($errors)!==''){$failed[]=$mode.': '.trim($output.' '.$errors);continue;}
        if(!preg_match('/PASS: (\d+) player profile and inventory checks/',$output,$reported)){$failed[]=$mode.': the mode did not report its checks.';continue;}
        $checks+=(int)$reported[1];
    }
    if($failed!==[])throw new RuntimeException('FAIL: '.implode(' | ',$failed));
    echo 'PASS: '.$checks." player profile, guild profile and inventory checks across three isolated modes. Synthetic deployment; the inventory comes from the SDK runtime the draft configures.\n";
    exit;
}
$mode=(string)($argv[1]??'');
if(!in_array($mode,['synthetic','draft','guild'],true))throw new RuntimeException('Unknown player profile mode.');

require $root.'/includes/backend/autoload.php';
require $root.'/dev/tests/Support/DraftAuthority.php';
require $root.'/dev/tests/Support/DraftCommerce.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Commerce\ItemCommerceRuntime;

$checks=0;
function profileCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

// The deployment the profile page reads from.
define('access','index');
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');
define('__PATH_TEMPLATE_IMG__',__BASE_URL__.'templates/default/img/');
define('__PATH_TEMPLATE_CSS__',__BASE_URL__.'templates/default/css/');
define('__PATH_TEMPLATE_JS__',__BASE_URL__.'templates/default/js/');

// The item the character carries in its equipment slots.
$codec=new \WebEngine\Backend\Database\Universal\ItemCodecFramework();
$equipment=$codec->encodeItem(['group'=>12,'index'=>0,'level'=>15,'durability'=>100,'serial'=>'778899','ancient'=>2],'muemu-16');
$inventoryHex=strtoupper(bin2hex($equipment.str_repeat(chr(255),108*16-16)));

// The site vocabulary the page and the template read.
function lang(string $key,bool $raw=false):string{return $key;}
function config(string $key,bool $raw=false){
    if($key==='character_avatars_dir')return 'avatars';
    if($key==='guild_profiles')return true;
    return $GLOBALS['profileConfig'][$key]??null;
}
function loadModuleConfigs(string $module):void{$GLOBALS['mconfig']=$GLOBALS['profileModuleConfig'];}
function mconfig(string $key){return $GLOBALS['mconfig'][$key]??null;}
function custom(string $key){return $GLOBALS['custom'][$key]??[];}
function check_value($value):bool{return !empty($value);}
function message(string $type,string $text):void{$GLOBALS['profileMessages'][]=['type'=>$type,'text'=>$text];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function csrf_token(){return 'fixture-token';}
function csrf_validate():bool{return true;}
function isLoggedIn():bool{return true;}
function redirect($one,$two):void{throw new RuntimeException('Unexpected redirect in the profile fixture.');}

$GLOBALS['profileConfig']=['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'SyntheticGame','SQL_DB_2_NAME'=>'SyntheticAccount',
    'SQL_USE_2_DB'=>false,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3,'SQL_PASSWORD_ENCRYPTION'=>'none',
    'SQL_ENABLE_MD5'=>false,'SQL_SHA256_SALT'=>'','server_files'=>'xteam','error_reporting'=>false,
    'username_max_len'=>10,'password_max_len'=>10];
$GLOBALS['custom']=[
    'character_class'=>[12=>['Dark Knight','darkknight.png','avatar.png'],16=>['Fairy Elf','fairyelf.png','avatar.png']],
    'map_list'=>[1=>'Lorencia'],
];
// The module configuration the profile page reads. The inventory and the
// statistics are published; the online status is not.
$GLOBALS['profileModuleConfig']=['active'=>1,'inventario'=>1,'stats'=>1,'online'=>0,'guild'=>1];
$GLOBALS['mconfig']=[];

// The commerce connection the SDK runtime composes its commerce core with.
$commerceConnection=new class implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
    public array $reads=[];
    public function driver():string{return 'pdo_sqlsrv';}
    public function inTransaction():bool{return false;}
    public function fetchOne(string $sql,array $params=[]):?array{$this->reads[]=$sql;return null;}
    public function fetchAll(string $sql,array $params=[]):array{$this->reads[]=$sql;return [];}
    public function execute(string $sql,array $params=[]):int{throw new LogicException('No write is authorized by this fixture.');}
    public function transaction(callable $operation){throw new LogicException('No transaction is authorized by this fixture.');}
};

// The configuration the draft is activated in.
$directory=sys_get_temp_dir().'/profile-page-'.bin2hex(random_bytes(8));
mkdir($directory,0700);
register_shutdown_function(static function()use($directory):void{
    $remove=static function(string $path)use(&$remove):void{
        foreach(scandir($path)?:[] as $entry){
            if($entry==='.'||$entry==='..')continue;
            $child=$path.'/'.$entry;
            if(is_dir($child)){$remove($child);continue;}
            @unlink($child);
        }
        @rmdir($path);
    };
    $remove($directory);
});
$configuration=new Repository($directory);
$configuration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]);

if($mode==='draft'||$mode==='guild'){
    // The identifiers of the authority in force. The draft publishes them, so
    // a read that addresses a guessed column cannot find a row by accident.
    $draftMap=[
        '_TBL_MI_'=>'Draft_Logins','_CLMN_USERNM_'=>'DraftLogin','_CLMN_PASSWD_'=>'DraftPassword','_CLMN_MEMBID_'=>'DraftMemberId',
        '_CLMN_BLOCCODE_'=>'DraftBlocked','_CLMN_SNONUMBER_'=>'DraftPersonalId',
        '_TBL_MS_'=>'Draft_Status','_CLMN_CONNSTAT_'=>'DraftConnectStat','_CLMN_MS_MEMBID_'=>'DraftStatusAccount',
        '_TBL_CHR_'=>'Draft_Heroes','_CLMN_CHR_NAME_'=>'DraftHero','_CLMN_CHR_ACCID_'=>'DraftOwner','_CLMN_CHR_CLASS_'=>'DraftClass',
        '_CLMN_CHR_LVL_'=>'DraftLevel','_CLMN_CHR_STAT_STR_'=>'DraftStrength','_CLMN_CHR_STAT_AGI_'=>'DraftAgility',
        '_CLMN_CHR_STAT_VIT_'=>'DraftVitality','_CLMN_CHR_STAT_ENE_'=>'DraftEnergy','_CLMN_CHR_STAT_CMD_'=>'DraftLeadership',
        '_CLMN_CHR_PK_KILLS_'=>'DraftKillCount','_CLMN_CHR_MAP_'=>'DraftMap','_CLMN_CHR_MAP_X_'=>'DraftMapX',
        '_CLMN_CHR_MAP_Y_'=>'DraftMapY','_CLMN_CHR_ZEN_'=>'DraftMoney','_CLMN_CHR_INV_'=>'DraftInventory',
        '_CLMN_CHR_RSTS_'=>'DraftResets','_CLMN_CHR_GRSTS_'=>'DraftGrandResets',
        '_TBL_GUILD_'=>'Draft_Guilds','_CLMN_GUILD_NAME_'=>'DraftGuildName','_CLMN_GUILD_LOGO_'=>'DraftGuildMark',
        '_CLMN_GUILD_SCORE_'=>'DraftGuildScore','_CLMN_GUILD_MASTER_'=>'DraftGuildMaster','_CLMN_GUILD_NOTICE_'=>'DraftGuildNotice',
        '_CLMN_GUILD_UNION_'=>'DraftGuildUnion','_TBL_GUILDMEMB_'=>'Draft_GuildMembers',
        '_CLMN_GUILDMEMB_CHAR_'=>'DraftMemberCharacter','_CLMN_GUILDMEMB_NAME_'=>'DraftMemberGuild',
        '_CLMN_GUILDMEMB_STATUS_'=>'DraftMemberStatus',
    ];
    $groups=[
        '_TBL_MI_'=>['Me_MuOnline',['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_','_CLMN_BLOCCODE_','_CLMN_SNONUMBER_']],
        '_TBL_MS_'=>['Me_MuOnline',['_CLMN_CONNSTAT_','_CLMN_MS_MEMBID_']],
        '_TBL_CHR_'=>['MuOnline',['_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_CHR_CLASS_','_CLMN_CHR_LVL_','_CLMN_CHR_STAT_STR_',
            '_CLMN_CHR_STAT_AGI_','_CLMN_CHR_STAT_VIT_','_CLMN_CHR_STAT_ENE_','_CLMN_CHR_STAT_CMD_','_CLMN_CHR_PK_KILLS_',
            '_CLMN_CHR_MAP_','_CLMN_CHR_MAP_X_','_CLMN_CHR_MAP_Y_','_CLMN_CHR_ZEN_','_CLMN_CHR_INV_','_CLMN_CHR_RSTS_','_CLMN_CHR_GRSTS_']],
        '_TBL_GUILD_'=>['MuOnline',['_CLMN_GUILD_NAME_','_CLMN_GUILD_LOGO_','_CLMN_GUILD_SCORE_','_CLMN_GUILD_MASTER_','_CLMN_GUILD_NOTICE_','_CLMN_GUILD_UNION_']],
        '_TBL_GUILDMEMB_'=>['MuOnline',['_CLMN_GUILDMEMB_CHAR_','_CLMN_GUILDMEMB_NAME_','_CLMN_GUILDMEMB_STATUS_']],
    ];
    $capabilities=['resets'=>true,'master_progression'=>false,'guild_unions'=>true,'leadership'=>true];
    $contract=['version'=>1,'target'=>\WebEngine\Backend\Game\AutoDraftRuntime::target(['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]),
        'mappings'=>[],'catalog'=>[],'adapter'=>['name'=>'Reviewed standalone contract','commerce_family'=>'unconfigured','capabilities'=>$capabilities],
        'content'=>[],'capabilities'=>$capabilities,'limits'=>['character_slots'=>5],'gens_rank_mode'=>'ordinal'];
    foreach($groups as $table=>[$connection,$columns]){
        $catalog=[];
        foreach($columns as $constant){
            $contract['mappings'][$constant]=$draftMap[$constant];
            $catalog[$constant]=['label'=>$constant];
        }
        $contract['mappings'][$table]=$draftMap[$table];
        $contract['catalog'][$table]=['label'=>$table,'connection'=>$connection,'table'=>['key'=>$table],'columns'=>$catalog];
    }
    $contract['commerce']=\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($contract,\WebEngine\Backend\Database\Universal\Commerce\Presets::defaults('muemu'),['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false],false);
    $configuration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false,
        'game_autodraft'=>['draft'=>$contract,'active'=>$contract]]);
    // The activated draft publishes the identifiers the reader resolves.
    (new \WebEngine\Backend\Game\AutoDraftRuntime($configuration))->load();
    $publishedMap=$draftMap;
} else {
    CommerceCoreDraftAuthority::activate($configuration);
    $publishedMap=[];
}

$runtime=new ItemCommerceRuntime(
    $configuration,
    static function()use($commerceConnection){return $commerceConnection;},
    $root,
    'dbo',
    null,
    [],
    static function($api):void{}
);

// The deployment the reader and the armory read the character from.
$characterRow=[];
$guildRow=[];
$guildMemberRow=[];
if($mode==='draft'||$mode==='guild'){
    $characterRow=[
        'DraftHero'=>'Hero','DraftOwner'=>'owner','DraftClass'=>16,'DraftLevel'=>420,'DraftStrength'=>100,'DraftAgility'=>80,
        'DraftVitality'=>90,'DraftEnergy'=>70,'DraftLeadership'=>40,'DraftKillCount'=>123,'DraftMap'=>1,'DraftMapX'=>125,
        'DraftMapY'=>125,'DraftMoney'=>5000,'DraftInventory'=>'0x'.$inventoryHex,'DraftResets'=>7,'DraftGrandResets'=>2,
    ];
    $guildRow=[
        'DraftGuildName'=>'Raiders','DraftGuildMark'=>'0x'.strtoupper(bin2hex('emblem')),'DraftGuildScore'=>4321,
        'DraftGuildMaster'=>'Hero','DraftGuildNotice'=>'Welcome, raiders.','DraftGuildUnion'=>'Allies',
    ];
    $guildMemberRow=['DraftMemberCharacter'=>'Hero','DraftMemberGuild'=>'Raiders','DraftMemberStatus'=>0];
}
$gameConnection=new class($characterRow,$inventoryHex,$publishedMap,$guildRow,$guildMemberRow) extends \dB {
    public array $reads=[];
    public function __construct(private array $characterRow,private string $inventoryHex,private array $publishedMap,private array $guildRow,private array $guildMemberRow){$this->dead=false;$this->ok=true;}
    private function answer(string $sql):?array{
        $norm=preg_replace('/\s+/',' ',trim($sql));
        if(stripos($norm,'AS inventory_hex')!==false)return ['inventory_hex'=>$this->inventoryHex];
        if(stripos($norm,'AS guild_name')!==false)return null;
        if(stripos($norm,'Draft_Status')!==false||stripos($norm,'MEMB_STAT')!==false)return null;
        if(stripos($norm,'Draft_GuildMembers')!==false)return $this->guildMemberRow;
        if(stripos($norm,'Draft_Guilds')!==false)return $this->guildRow;
        if(stripos($norm,'TOP 2 * FROM')!==false)return $this->characterRow;
        return null;
    }
    public function query_fetch($sql,$params=[]){$this->reads[]=$sql;$row=$this->answer($sql);return $row===null?null:[$row];}
    public function query_fetch_single($sql,$params=[]){$this->reads[]=$sql;return $this->answer($sql);}
    public function fetchAllOrFail($sql,array $params=array()){$this->reads[]=$sql;$row=$this->answer($sql);return $row===null?[]:[$row];}
    public function fetchOneOrFail($sql,array $params=array()){$this->reads[]=$sql;$row=$this->answer($sql);if($row===null)throw new RuntimeException('No row.');return $row;}
    public function fetchAll($sql,array $params=array()){$this->reads[]=$sql;$row=$this->answer($sql);return $row===null?[]:[$row];}
    public function fetchOne($sql,array $params=array()){$this->reads[]=$sql;return $this->answer($sql);}
    public function query($sql,$params=[]){throw new LogicException('No write is authorized by this fixture.');}
    public function prepare($sql){throw new LogicException('No write is authorized by this fixture.');}
    public function exec($sql){throw new LogicException('No write is authorized by this fixture.');}
};

if($mode==='draft'||$mode==='guild'){
    // The real reader, its cache and the legacy classes it uses.
    $cacheDirectory=$directory.'/cache';
    mkdir($cacheDirectory,0700);
    mkdir($cacheDirectory.'/profiles',0700);
    mkdir($cacheDirectory.'/profiles/players',0700);
    mkdir($cacheDirectory.'/profiles/guilds',0700);
    define('__PATH_CACHE__',$cacheDirectory.'/');
    require $root.'/includes/classes/class.validator.php';
    require $root.'/includes/classes/class.common.php';
    require $root.'/includes/classes/class.character.php';
    require $root.'/includes/classes/class.profiles.php';
    class Connection{public static function Database($logical){return $GLOBALS['profileGameConnection'];}}
    $GLOBALS['profileGameConnection']=$gameConnection;
    $GLOBALS['profileCache']=$cacheDirectory.'/';
} else {
    // The synthetic reader: the page and the armory are proved without a
    // database, and the real reader is proved against a draft in its own
    // fixture.
    final class weProfiles
    {
        public function setType(string $type):void{}
        public function setRequest(string $request):void{}
        public function data():array{return $GLOBALS['profileData'];}
    }
    $GLOBALS['profileData']=[0=>'Hero',1=>'Hero',2=>16,3=>420,4=>7,5=>100,6=>80,7=>90,8=>70,9=>40,10=>123,11=>2,12=>0,13=>1,16=>1];
    $GLOBALS['profileGameConnection']=$gameConnection;
}

$GLOBALS['profileRuntime']=$runtime;
if(!function_exists('backend')){
    function backend(){
        return new class{
            public function root(){return dirname(__DIR__,2).'/';}
            public function services(){
                return new class{
                    public function get(string $id):object{
                        if($id==='commerce.core')return $GLOBALS['profileRuntime'];
                        if($id==='public.profiles')return new class{public function maximumStats():int{return 32767;}public function discord(string $account){return null;}public function guild(string $name,int $members=0):array{return ['Admission'=>'open','Capacity'=>80,'Members'=>$members];}};
                        if($id==='rankings.reader')return new class{public function findPositions(string $name,bool $includeAll=false):array{return [['slug'=>'level','title'=>'Level','position'=>3]];}public function rankingVisible(string $slug):bool{return false;}};
                        throw new RuntimeException('Synthetic unavailable service: '.$id);
                    }
                    public function has(string $id):bool{try{$this->get($id);return true;}catch(Throwable $error){return false;}}
                };
            }
            public function connections(){return new class{public function get(string $name){return $GLOBALS['profileGameConnection'];}};}
            public function config(){return new class{public function xml(string $name,bool $fallback=false){return $GLOBALS['profileModuleConfig'];}};}
        };
    }
}

$_SESSION=['username'=>'FixturePlayer','language_display'=>'en'];
$_GET=['req'=>'Hero'];
$_POST=[];
$_SERVER['REQUEST_METHOD']='GET';
$GLOBALS['profileMessages']=[];

if($mode==='guild'){
    // The guild profile page publishes the guild the draft row holds.
    if(!defined('__PATH_CLASSES__'))define('__PATH_CLASSES__',$root.'/includes/classes/');
    if(!defined('__PATH_API__'))define('__PATH_API__',__BASE_URL__.'api/');
    function loadConfig(string $name){return [];}
    function loadCache(string $name){return [];}
    function getCountryFlag(string $country):string{return '';}
    require $root.'/includes/classes/class.guildslanguage.php';
    $_GET=['req'=>'Raiders'];
    ob_start();
    require $root.'/modules/profile/guild.php';
    $guildMarkup=(string)ob_get_clean();
    profileCheck($guildMarkup!=='','The guild profile page renders.');
    profileCheck(strpos($guildMarkup,'Raiders')!==false,'The guild profile page publishes the guild it was asked for.');
    profileCheck(strpos($guildMarkup,'4,321')!==false,'The guild profile page publishes the score it read.');
    profileCheck(strpos($guildMarkup,'Welcome, raiders.')!==false,'The guild profile page publishes the notice it read.');
    profileCheck(strpos($guildMarkup,'Hero')!==false,'The guild profile page publishes the master it read.');
    $guildReads=implode("\n",$gameConnection->reads);
    profileCheck(stripos($guildReads,'[Draft_Guilds]')!==false,'The guild profile read the guild table the activated draft names.');
    profileCheck(stripos($guildReads,'[Draft_GuildMembers]')!==false,'The guild profile read the member table the activated draft names.');
    profileCheck(count($GLOBALS['profileMessages'])===0,'The guild profile page reported no failure.');
    echo 'PASS: '.$checks.' player profile and inventory checks. Synthetic deployment; the inventory comes from the SDK runtime the draft configures.'.PHP_EOL;
    exit;
}

ob_start();
require $root.'/modules/profile/player.php';
$markup=(string)ob_get_clean();

profileCheck($markup!=='','The player profile page renders.');
profileCheck(stripos($markup,'character-profile-armory')!==false,'The player profile page renders the armory.');
profileCheck(strpos($markup,'Hero')!==false,'The player profile page publishes the character it was asked for.');
profileCheck(strpos($markup,'Level')!==false,'The player profile page publishes the character statistics.');
profileCheck(strpos($markup,'420')!==false,'The player profile page publishes the level it read.');

// The equipment comes from the character inventory, decoded by the SDK
// runtime, so the profile shows the item the container holds.
profileCheck(stripos($markup,'Item (12,0)')!==false||stripos($markup,'12,0')!==false||stripos($markup,'Wings of Elf')!==false,
    'The profile publishes the equipment item it read from the character inventory.');
profileCheck(strpos($markup,'>15<')!==false||stripos($markup,'+15')!==false,
    'The profile publishes the equipment level it read from the character inventory.');

// The inventory was read from the character container, not guessed.
$reads=implode("\n",$gameConnection->reads);
$inventoryColumn=$mode==='draft'?'DraftInventory':'Inventory';
profileCheck(stripos($reads,'AS inventory_hex')!==false,'The profile read the character inventory from the deployment.');
profileCheck(stripos($reads,'['.$inventoryColumn.']')!==false,'The profile read the inventory column the SDK names.');
profileCheck(count($GLOBALS['profileMessages'])===0,'The player profile page reported no failure.');

// The commerce runtime the profile used is the SDK runtime the draft configures.
$layout=$runtime->api()->inventory()->layout('inventory');
profileCheck($layout['item_bytes']===16&&$layout['slots']===108,
    'The profile decoded the inventory with the cell layout the activated draft carries.');
profileCheck($runtime->codec() instanceof \WebEngine\Backend\Omniversal\Items\ItemCodecInterface,
    'The profile decoded the inventory with the SDK codec.');

if($mode==='draft'){
    // The reader read the character through the identifiers the draft publishes.
    profileCheck(stripos($reads,'[Draft_Heroes]')!==false,'The profile read the character table the activated draft names.');
    profileCheck(stripos($reads,'[DraftHero]')!==false,'The profile read the character column the activated draft names.');
    profileCheck(stripos($reads,'[DraftInventory]')!==false||stripos($reads,'[Inventory]')!==false,
        'The profile read the inventory column the activated draft names.');
    profileCheck(strpos($markup,'16')!==false&&strpos($markup,'420')!==false,
        'The profile published the character the draft row holds.');
}

echo 'PASS: '.$checks.' player profile and inventory checks. Synthetic deployment; the inventory comes from the SDK runtime the draft configures.'.PHP_EOL;
