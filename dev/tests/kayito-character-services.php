<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Sparse native catalog and memory-only transactions. Never boots the installed CMS. */
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/kayito97k.tables.php';
$webengine=[];require $root.'/includes/config/compatibility.php';
$adapter=$webengine['file_compatibility']['kayito97k'];
require $root.'/includes/classes/class.characterpanel.php';
require $root.'/includes/classes/class.character.php';
require $root.'/dev/fixtures/service-database.php';

use WebEngine\Backend\Character\Market;
use WebEngine\Backend\Character\ServiceRepository;
use WebEngine\Backend\Commerce\CreditCurrencies;

final class KayitoCharacterStatement
{
    private KayitoCharacterDatabase $owner;private string $sql;private array $rows=[];
    public function __construct(KayitoCharacterDatabase $owner,string $sql){$this->owner=$owner;$this->sql=$sql;}
    public function execute(array $arguments):bool{$this->rows=$this->owner->run($this->sql,$arguments);return true;}
    public function fetchAll($unused):array{return $this->rows;}
    public function closeCursor():void{}
}
final class KayitoCharacterDatabase
{
    public $db;public array $tables=[],$schema=[],$queries=[],$writes=[],$ledger=[];
    public bool $active=false,$failWrite=false,$silentLedger=false,$missingLedger=false;
    public int $rollbacks=0;private array $before=[];
    public function __construct(array $classes)
    {
        $this->db=$this;
        $metadata=json_decode(file_get_contents(dirname(__DIR__).'/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($metadata['columns'] as $column)$this->schema[$column['table_name']][$column['column_name']]=$column;
        $values=['Name'=>'Hero','AccountID'=>'Player','Class'=>0,'cLevel'=>400,'ResetCount'=>3,'GrandResetCount'=>0,'LevelUpPoint'=>10,
            'Strength'=>$classes[0]['base_stats']['str'],'Dexterity'=>$classes[0]['base_stats']['agi'],'Vitality'=>$classes[0]['base_stats']['vit'],'Energy'=>$classes[0]['base_stats']['ene'],
            'Money'=>1000000000,'PkLevel'=>6,'PkCount'=>9,'PkTime'=>50,'MapNumber'=>1,'MapPosX'=>1,'MapPosY'=>1,'Experience'=>123,
            'Inventory'=>str_repeat(chr(255),760),'MagicList'=>'synthetic-skills','Quest'=>'synthetic-quest','CtlCode'=>0];
        $this->tables['Character']=[array_replace(array_fill_keys(array_keys($this->schema['Character']),null),$values)];
        $this->tables['MEMB_STAT']=[['memb___id'=>'Player','ConnectStat'=>0]];
        $this->tables['AccountCharacter']=[['Id'=>'Player','GameID1'=>'Hero','GameID2'=>null,'GameID3'=>null,'GameID4'=>null,'GameID5'=>null,'GameIDC'=>'Hero']];
        $this->tables['Guild']=[['G_Master'=>'Hero']];$this->tables['GuildMember']=[['Name'=>'Hero']];
        foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare'] as $table)$this->tables[$table]=[['Name'=>'Hero']];
    }
    public function prepare(string $sql):KayitoCharacterStatement{return new KayitoCharacterStatement($this,$sql);}
    public function beginTransaction():bool{if($this->active)throw new RuntimeException('Nested synthetic transaction.');$this->before=[$this->tables,$this->ledger];$this->active=true;return true;}
    public function inTransaction():bool{return $this->active;}
    public function commit():bool{$this->active=false;return true;}
    public function rollBack():bool{[$this->tables,$this->ledger]=$this->before;$this->active=false;++$this->rollbacks;return true;}
    public function fetchAllOrFail(string $sql,array $args=[]):array{return $this->run($sql,$args);}
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->run($sql,$args)[0]??null;}
    public function executeOrFail(string $sql,array $args=[]):void{$this->run($sql,$args);}
    private function column(string $table,string $column):void
    {if(!isset($this->schema[$table][$column]))throw new RuntimeException('SQL references absent native column: '.$table.'.'.$column);}
    private function mutation(string $sql,array $args):void
    {if(!$this->active)throw new RuntimeException('Mutation outside owning transaction.');if($this->failWrite)throw new RuntimeException('Injected persistence failure.');$this->writes[]=[$sql,$args];}
    public function run(string $sql,array $args):array
    {
        $this->queries[]=[$sql,$args];
        if(strpos($sql,'@@TRANCOUNT')!==false)return [['transaction_count'=>$this->active?1:0,'transaction_state'=>$this->active?1:0]];
        if(strpos($sql,'OBJECT_ID(')!==false)return [['object_id'=>1]];
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){
            $columns=$this->schema[$args[0]]??[];
            if(strpos($sql,'SELECT 1 AS found')===0)return isset($columns[$args[1]])?[['found'=>1]]:[];
            $result=[];foreach($columns as $name=>$meta)$result[]=['COLUMN_NAME'=>$name,'DATA_TYPE'=>$meta['sql_type'],'IS_NULLABLE'=>$meta['is_nullable']?'YES':'NO'];return $result;
        }
        if(strpos($sql,'sys.foreign_key_columns')!==false)return [];
        if(strpos($sql,'ZendaWeb_CHARACTER_ACTIONS')!==false){
            if($this->missingLedger)throw new RuntimeException('Synthetic missing ledger.');
            if(strpos($sql,'INSERT INTO')===0){$this->mutation($sql,$args);if(!$this->silentLedger)$this->ledger[$args[0]]=true;return [];}
            return isset($this->ledger[$args[0]])?[['RequestID'=>$args[0]]]:[];
        }
        if(strpos($sql,'ROW_NUMBER()')!==false){
            preg_match_all('/c\.\[([^\]]+)\]/',$sql,$fields);foreach($fields[1] as $column)$this->column('Character',$column);
            if(strpos($sql,'0 AS [Leadership]')===false)throw new RuntimeException('Sparse market did not expose the stable zero Command alias.');
            return [['id'=>1,'character_name'=>'Hero','Leadership'=>0,'MasterResetCount'=>0,'ResetCount'=>3]];
        }
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?(?:\[dbo\]|dbo)\.\[([^\]]+)\]/',$sql,$match))throw new RuntimeException('Unhandled synthetic SQL.');
        $table=$match[1];if(!isset($this->schema[$table]))throw new RuntimeException('SQL references absent native table: '.$table);
        $rows=$this->tables[$table]??[];
        if(strpos($sql,'SELECT')===0){
            if(strpos($sql,'CONVERT(varchar(max),')!==false){
                $this->column($table,'Inventory');$this->column($table,'Name');
                $rows=array_values(array_filter($rows,static function(array $row)use($args):bool{return $row['Name']===$args[0];}));
                $blob=$rows[0]['Inventory']??null;return [['worn'=>$blob===null?null:bin2hex($blob),'size'=>$blob===null?null:strlen($blob)]];
            }
            if(preg_match('/WHERE \[([^\]]+)\](?: COLLATE [A-Za-z0-9_]+)?=(?:CAST\()?\?/',$sql,$where)){
                $this->column($table,$where[1]);$rows=array_values(array_filter($rows,static function(array $row)use($where,$args):bool{return strcasecmp((string)($row[$where[1]]??''),(string)$args[0])===0;}));
            }
            if(preg_match('/AND \[([^\]]+)\]=\?/',$sql,$where)){
                $this->column($table,$where[1]);$rows=array_values(array_filter($rows,static function(array $row)use($where,$args):bool{return (string)($row[$where[1]]??'')===(string)$args[1];}));
            }
            if(preg_match('/^SELECT (?:TOP [0-9]+ )?\*/',$sql))return $rows;
            preg_match('/^SELECT (?:TOP [0-9]+ )?(.+?) FROM /s',$sql,$projection);$fields=[];
            foreach(explode(',',$projection[1]) as $field){
                if(preg_match('/^0 AS \[([^\]]+)\]$/D',$field,$part))$fields[]=[null,$part[1]];
                elseif(preg_match('/^\[([^\]]+)\](?: AS (?:\[([^\]]+)\]|([A-Za-z_]+)))?$/D',$field,$part)){$this->column($table,$part[1]);$fields[]=[$part[1],!empty($part[2])?$part[2]:(!empty($part[3])?$part[3]:$part[1])];}
                else throw new RuntimeException('Unhandled native projection: '.$field);
            }
            $result=[];foreach($rows as $row){$entry=[];foreach($fields as [$column,$alias])$entry[$alias]=$column===null?0:($row[$column]??null);$result[]=$entry;}return $result;
        }
        $this->mutation($sql,$args);
        if(!preg_match('/SET (.+?) WHERE \[([^\]]+)\]=(?:CAST\()?\?/s',$sql,$update))throw new RuntimeException('Unhandled synthetic update.');
        $this->column($table,$update[2]);$sets=explode(',',$update[1]);$identity=$args[substr_count($update[1],'?')];
        foreach($sets as $set){preg_match('/^\[([^\]]+)\]=/',$set,$column);$this->column($table,$column[1]);}
        foreach($this->tables[$table] as &$row)if((string)($row[$update[2]]??'')===(string)$identity){$index=0;foreach($sets as $set){preg_match('/^\[([^\]]+)\]=/',$set,$column);$row[$column[1]]=strpos($set,'?')!==false?$args[$index++]:null;}}unset($row);return [];
    }
}
/** Website facade identity and ledgers are synthetic; native Character stays sparse. */
final class KayitoMarketDatabase
{
    public $db;public array $data,$queries;private ServiceDatabaseFixture $memory;private array $native=[];
    public function __construct(array $classes)
    {
        $this->memory=(new ReflectionClass(ServiceDatabaseFixture::class))->newInstanceWithoutConstructor();
        $this->memory->db=$this->memory;$this->db=$this;
        $this->data=&$this->memory->data;$this->queries=&$this->memory->queries;
        $metadata=json_decode(file_get_contents(dirname(__DIR__).'/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
        foreach($metadata['columns'] as $column){$this->native[$column['table_name']][$column['column_name']]=true;$this->memory->schema[$column['table_name']][$column['column_name']]=$column['sql_type'];}
        // memb_guid belongs to the website-owned MEMB_INFO facade, never the native snapshot.
        $this->memory->schema[_TBL_MI_][_CLMN_MEMBID_]='int';
        foreach(['Seller'=>1,'Buyer'=>2,'Other'=>3] as $account=>$id){
            $this->data[_TBL_MI_][]=[_CLMN_USERNM_=>$account,_CLMN_MEMBID_=>$id,_CLMN_EMAIL_=>strtolower($account).'@example.test',_CLMN_BLOCCODE_=>'0'];
            $this->data[_TBL_MS_][]=[_CLMN_MS_MEMBID_=>$account,_CLMN_CONNSTAT_=>0];
            $slots=[_CLMN_AC_ID_=>$account,_CLMN_GAMEIDC_=>$account==='Seller'?'Hero':null];
            for($slot=1;$slot<=5;++$slot)$slots['GameID'.$slot]=$account==='Seller'&&$slot===1?'Hero':null;
            $this->data[_TBL_AC_][]=$slots;
        }
        $native=new KayitoCharacterDatabase($classes);$character=$native->tables['Character'][0];$character['AccountID']='Seller';$character['ResetCount']=10;
        $this->data[_TBL_CHR_]=[$character];$this->data[_TBL_GUILDMEMB_]=[];
        $this->data['Wallet']=[['Owner'=>'Seller','Balance'=>100],['Owner'=>'Buyer','Balance'=>1000],['Owner'=>'Other','Balance'=>1000]];
        $this->memory->schema['Wallet']=['Owner'=>'varchar','Balance'=>'int'];
        $this->data['ZendaWeb_CREDITS_CONFIG']=[['config_id'=>1,'config_title'=>'Tokens','config_database'=>'MuOnline','config_table'=>'Wallet','config_credits_col'=>'Balance','config_user_col'=>'Owner','config_user_col_id'=>'username','config_checkonline'=>0]];
        $this->data['ZendaWeb_CHARACTER_MARKET_V2']=[];$this->data['ZendaWeb_CREDITS_LOGS']=[];
    }
    public function inTransaction():bool{return $this->memory->inTransaction();}
    public function beginTransaction():bool{return $this->memory->beginTransaction();}
    public function commit():bool{return $this->memory->commit();}
    public function rollBack():bool{return $this->memory->rollBack();}
    public function failAt(string $sql):void{$this->memory->failWrite=$sql;}
    private function validate(string $sql):void
    {
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false||strpos($sql,'sys.columns')!==false||strpos($sql,'OBJECT_ID(')!==false||strpos($sql,'@@TRANCOUNT')!==false||strpos($sql,'SET ANSI_NULLS')===0)return;
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?\[?dbo\]?\.\[([^\]]+)\]/',$sql,$table))throw new RuntimeException('Unhandled market validation SQL.');
        $table=$table[1];
        if(!isset($this->memory->schema[$table])&&!in_array($table,['ZendaWeb_CREDITS_CONFIG','ZendaWeb_CHARACTER_MARKET_V2','ZendaWeb_CREDITS_LOGS'],true))throw new RuntimeException('Market references absent table: '.$table);
        $fields=[];
        if(strpos($sql,'ROW_NUMBER()')!==false){preg_match_all('/c\.\[([^\]]+)\]/',$sql,$columns);$fields=$columns[1];$table=_TBL_CHR_;}
        elseif(preg_match('/^SELECT (?:TOP [0-9]+ )?(.+?) FROM /s',$sql,$projection)){
            preg_match_all('/(?:^|,)\s*(?:[a-z]+\.)?\[([^\]]+)\]/',$projection[1],$columns);$fields=$columns[1];
        }elseif(preg_match('/^UPDATE .+? SET (.+?) WHERE /s',$sql,$sets)){preg_match_all('/\[([^\]]+)\]/',$sets[1],$columns);$fields=$columns[1];}
        if(isset($this->native[$table]))foreach($fields as $column)if(!isset($this->memory->schema[$table][$column]))throw new RuntimeException('Market references absent column: '.$table.'.'.$column);
    }
    public function fetchAllOrFail(string $sql,array $args=[]):array
    {
        $this->validate($sql);$rows=$this->memory->fetchAllOrFail($sql,$args);
        if(strpos($sql,'0 AS [Leadership]')!==false)foreach($rows as &$row)$row['Leadership']=0;unset($row);
        return $rows;
    }
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->fetchAllOrFail($sql,$args)[0]??null;}
    public function executeOrFail(string $sql,array $args=[]):void{$this->validate($sql);$this->memory->executeOrFail($sql,$args);}
}
$checks=0;
function kayitoCharacterCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function kayitoCharacterReject(KayitoCharacterDatabase $db,callable $operation,string $label):void
{
    $before=[$db->tables,$db->ledger];try{$operation();}catch(DomainException $error){kayitoCharacterCheck([$db->tables,$db->ledger]===$before&&!$db->active,$label.' preserves all records');return;}throw new RuntimeException('FAIL: '.$label.' was accepted.');
}
$classes=$custom['character_class'];
$settings=['SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>'SyntheticKayito','server_files'=>'kayito97k'];
$cfg=['active'=>true,'classchange'=>['allowed_classes'=>[0,16,32,48],'equipment_slots'=>12,'item_bytes'=>10,'inventory_bytes'=>760],'rename_references'=>[],'actions'=>[]];
foreach(['addstats','resetstats','reset','grandreset','clearpk','unstick','rename','classchange','clearskilltree'] as $action)$cfg['actions'][$action]=['active'=>true,'zen_cost'=>0,'credit_cost'=>0,'reward_credits'=>0,'required_level'=>1,'required_master_level'=>1,'minimum_limit'=>1,'max_stats'=>32767,'maximum_resets'=>100,'required_resets'=>2,'points_reward'=>700,'multiply_points'=>true,'keep_stats'=>false,'clear_inventory'=>false,'revert_class'=>false,'map'=>0,'x'=>125,'y'=>125];
$request=static function():string{return bin2hex(random_bytes(24));};
$factory=static function(?array $config=null)use($classes,$cfg,$settings,$adapter):array{$db=new KayitoCharacterDatabase($classes);return [$db,new CharacterPanel($db,$config??$cfg,$classes,$settings,$adapter)];};
[$db,$panel]=$factory();$rows=$panel->characters('Player');
kayitoCharacterCheck(count($rows)===1&&$rows[0]['Leadership']===0&&$rows[0]['MasterResetCount']===0,'Sparse native character read keeps stable aliases');
kayitoCharacterCheck(!defined('_CLMN_CHR_STAT_CMD_')&&!defined('_TBL_MASTERLVL_'),'Adapter supplies no phantom Command or master mappings');
$panel->execute('Player',1,'Hero','addstats',['Strength'=>'5'],$request());
kayitoCharacterCheck($db->tables['Character'][0]['Strength']===$classes[0]['base_stats']['str']+5&&$db->tables['Character'][0]['LevelUpPoint']===5,'Four-stat allocation preserves points');
kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','addstats',['Leadership'=>'1'],$request());},'Absent Command allocation');
$panel->execute('Player',1,'Hero','resetstats',[],$request());
kayitoCharacterCheck($db->tables['Character'][0]['Strength']===$classes[0]['base_stats']['str']&&$db->tables['Character'][0]['LevelUpPoint']===10,'Four-stat refund uses current website base values');
$panel->execute('Player',1,'Hero','reset',[],$request());
kayitoCharacterCheck($db->tables['Character'][0]['ResetCount']===4&&$db->tables['Character'][0]['LevelUpPoint']===2800&&$db->tables['Character'][0]['Experience']===0,'Native reset counters and rewards');
$panel->execute('Player',1,'Hero','grandreset',[],$request());
kayitoCharacterCheck($db->tables['Character'][0]['GrandResetCount']===1&&$db->tables['Character'][0]['ResetCount']===2,'GrandResetCount mapping preserves policy');
$panel->execute('Player',1,'Hero','clearpk',[],$request());$panel->execute('Player',1,'Hero','unstick',[],$request());
kayitoCharacterCheck($db->tables['Character'][0]['PkLevel']===3&&$db->tables['Character'][0]['MapPosX']===125,'Native PK and location actions');
kayitoCharacterCheck(empty($panel->config()['actions']['clearskilltree']['active']),'No-master adapter disables master refunds');
kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','clearskilltree',[],$request());},'No native master progression');

foreach([null,'',str_repeat(chr(255),759),str_repeat(chr(255),761),chr(0).str_repeat(chr(255),759),str_repeat(chr(255),759).chr(0)] as $inventory){
    [$db,$panel]=$factory();$db->tables['Character'][0]['Inventory']=$inventory;
    kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());},'Complete empty 760-byte inventory contract');
}
foreach([16,32,48] as $target){
    [$db,$panel]=$factory();$db->tables['Character'][0]['Strength']+=20;
    $panel->execute('Player',1,'Hero','classchange',['new_class'=>(string)$target,'confirm_class_reset'=>'1'],$request());$character=$db->tables['Character'][0];
    kayitoCharacterCheck($character['Class']===$target&&$character['Strength']===$classes[$target]['base_stats']['str']&&$character['LevelUpPoint']===30,'Native class change '.$target.' preserves/refunds four stats');
    kayitoCharacterCheck($character['MagicList']===null&&$character['Quest']===null&&!array_key_exists('Leadership',$character),'Native class change clears skills/quests without Command writes');
}
[$db,$panel]=$factory();kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','classchange',['new_class'=>'64','confirm_class_reset'=>'1'],$request());},'Unavailable class family');
kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','classchange',['new_class'=>'16'],$request());},'Missing class-change confirmation');
$fee=$cfg;$fee['actions']['classchange']['zen_cost']=125000000;[$db,$panel]=$factory($fee);
$panel->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());
kayitoCharacterCheck($db->tables['Character'][0]['Money']===875000000,'Configured class-change fee');
$db->tables['Character'][0]['Money']=10;kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','classchange',['new_class'=>'0','confirm_class_reset'=>'1'],$request());},'Insufficient configured Zen fee');

[$db,$panel]=$factory();$panel->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());
kayitoCharacterCheck($db->tables['Character'][0]['Name']==='Knight_1'&&$db->tables['AccountCharacter'][0]['GameID1']==='Knight_1'&&$db->tables['AccountCharacter'][0]['GameIDC']==='Knight_1','Rename updates native parent and slots');
foreach(['Guild'=>'G_Master','GuildMember'=>'Name','OptionData'=>'Name','ResetInfo'=>'Name','RankingBloodCastle'=>'Name','RankingDevilSquare'=>'Name'] as $table=>$column)kayitoCharacterCheck($db->tables[$table][0][$column]==='Knight_1','Rename follows native '.$table.' reference');
[$db,$panel]=$factory();$db->tables['OptionData'][]=['Name'=>'Knight_1'];kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());},'Orphaned native options reserve name');
[$db,$panel]=$factory();$id=$request();$panel->execute('Player',1,'Hero','unstick',[],$id);kayitoCharacterReject($db,static function()use($panel,$id):void{$panel->execute('Player',1,'Hero','unstick',[],$id);},'Request replay');
foreach(['foreign','online','market','limit'] as $scenario){
    [$db,$panel]=$factory();$owner=$scenario==='foreign'?'Other':'Player';
    if($scenario==='online')$db->tables['MEMB_STAT'][0]['ConnectStat']=1;
    if($scenario==='market')$db->tables['Character'][0]['CtlCode']=1;
    if($scenario==='limit')$db->tables['Character'][0]['Strength']=32767;
    kayitoCharacterReject($db,static function()use($panel,$request,$owner,$scenario):void{$panel->execute($owner,1,'Hero',$scenario==='limit'?'addstats':'unstick',$scenario==='limit'?['Strength'=>'1']:[],$request());},'Native '.$scenario.' guard');
}
foreach(['failure','silent-ledger'] as $scenario){
    [$db,$panel]=$factory();$before=[$db->tables,$db->ledger];$db->failWrite=$scenario==='failure';$db->silentLedger=$scenario==='silent-ledger';
    try{$panel->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());throw new LogicException('Expected persistence failure.');}
    catch(RuntimeException $error){kayitoCharacterCheck([$db->tables,$db->ledger]===$before&&!$db->active&&$db->rollbacks===1,'Native '.$scenario.' rolls back the whole action');}
}
[$db,$panel]=$factory();$db->missingLedger=true;$before=[$db->tables,$db->ledger];
kayitoCharacterReject($db,static function()use($panel,$request):void{$panel->execute('Player',1,'Hero','unstick',[],$request());},'Missing website ledger');
kayitoCharacterCheck($db->writes===[]&&$db->rollbacks===0,'Missing setup rejected before transaction');

[$db]=$factory();$wallet=new CreditCurrencies($db,$settings);$records=new ServiceRepository($db,$wallet,$adapter);
$characters=$records->characters('Player');kayitoCharacterCheck($characters[0]['MasterResetCount']===0,'Market/gift picker maps native grand resets');
$db->beginTransaction();$count=count($db->queries);$records->transferMasterOwner('Hero','Player','Buyer',null);
kayitoCharacterCheck(count($db->queries)===$count,'Explicit no-master transfer queries no sidecar');$db->rollBack();
$market=new Market($db,$wallet,['active'=>true],$adapter);$browse=$market->browse('Player');
kayitoCharacterCheck($browse['rows'][0]['Leadership']===0,'Native market browse does not project absent Command column');
$legacy=(new ReflectionClass(Character::class))->newInstanceWithoutConstructor();
kayitoCharacterCheck($legacy->getMasterLevelInfo('Hero')===null,'Legacy master read returns no native progression');
$marketFactory=static function()use($classes,$settings,$adapter):array{
    $db=new KayitoMarketDatabase($classes);$wallet=new CreditCurrencies($db,$settings);
    return [$db,new Market($db,$wallet,['active'=>true,'credit_config'=>'credit:1','precio_min'=>1,'precio_level'=>1,'precio_reset'=>1,'precio_mreset'=>0,'comission'=>1,'comission_porc'=>10],$adapter)];
};
[$db,$market]=$marketFactory();$listing=$market->listCharacter('Seller','Hero',100,$request());
kayitoCharacterCheck($db->data['Character'][0]['CtlCode']===1&&$market->browse('Buyer')['rows'][0]['Leadership']===0,'Native listing blocks character and exposes zero Command');
kayitoCharacterCheck($market->buy('Buyer',$listing,true)==='Hero','Native market sale completes through website facade');
kayitoCharacterCheck($db->data['Character'][0]['AccountID']==='Buyer'&&$db->data['Character'][0]['CtlCode']===0,'Native character owner and block transfer');
kayitoCharacterCheck($db->data['AccountCharacter'][0]['GameID1']===null&&$db->data['AccountCharacter'][0]['GameIDC']===null&&$db->data['AccountCharacter'][1]['GameID1']==='Hero','Native five-slot sale and selected-character cleanup');
kayitoCharacterCheck($db->data['Wallet'][0]['Balance']===190&&$db->data['Wallet'][1]['Balance']===900,'Market price and configured commission preserve balances');
kayitoCharacterCheck($db->data['Character'][0]['Inventory']===str_repeat(chr(255),760)&&$db->data['Character'][0]['MagicList']==='synthetic-skills','Market transfer preserves native item and skill blobs');
$before=$db->data;try{$market->buy('Other',$listing,true);throw new LogicException('Expected duplicate-sale rejection.');}catch(DomainException $error){kayitoCharacterCheck($db->data===$before&&!$db->inTransaction(),'Completed market purchase cannot replay');}
[$db,$market]=$marketFactory();$listing=$market->listCharacter('Seller','Hero',100,$request());$market->cancel('Seller',$listing);
kayitoCharacterCheck($db->data['Character'][0]['CtlCode']===0&&$db->data['ZendaWeb_CHARACTER_MARKET_V2'][0]['state']==='cancelled','Market cancellation restores native block');
[$db,$market]=$marketFactory();$listing=$market->listCharacter('Seller','Hero',100,$request());$before=$db->data;$db->failAt('UPDATE [SyntheticKayito].[dbo].[Character]');
try{$market->buy('Buyer',$listing,true);throw new LogicException('Expected market persistence failure.');}catch(RuntimeException $error){kayitoCharacterCheck($db->data===$before&&!$db->inTransaction(),'Native sale rollback retains wallets, slots, character and listing');}
echo 'PASS: '.$checks.' Kayito sparse character/market checks. Memory only; no installed SQL.'.PHP_EOL;
