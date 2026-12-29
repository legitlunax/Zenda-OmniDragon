<?php
/** Actual registered catalogs, memory-only PDO and synthetic settings. No installed bootstrap. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$mode=$argv[1]??'spk';$renamed=in_array('--renamed',$argv,true);$slotCollision=in_array('--duplicate-slot',$argv,true)?'duplicate':(in_array('--selection-slot',$argv,true)?'selection':null);
if(!in_array($mode,['igcn','xteam','custom','spk','igcn-s21','mudevs-s21'],true))throw new RuntimeException('Unknown fixture profile.');
$fixtureMappings=[];
function webengine_define_game_mapping(string $key,string $value):void{
    global $renamed,$fixtureMappings,$slotCollision;
    if($renamed){
        if(strpos($key,'_TBL_')===0)$value='Fixture'.$value;
        elseif(preg_match('/^_CLMN_AC_GAMEID_([1-9][0-9]{0,2})_$/D',$key,$match))$value='Slot_'.$match[1];
        else $value='Mapped_'.$value;
    }
    if($key==='_CLMN_AC_GAMEID_2_'&&$slotCollision!==null)$value=$slotCollision==='duplicate'?profileMap('_CLMN_AC_GAMEID_1_','GameID1'):profileMap('_CLMN_GAMEIDC_',$renamed?'Mapped_GameIDC':'GameIDC');
    if(!defined($key)){define($key,$value);$fixtureMappings[$key]=$value;}
}
require $root.'/includes/config/'.$mode.'.tables.php';
$webengine=[];require $root.'/includes/config/compatibility.php';$adapter=$webengine['file_compatibility'][$mode];
require $root.'/includes/classes/class.characterpanel.php';
function profileMap(string $key,string $fallback):string{return defined($key)?(string)constant($key):$fallback;}
function profileCharacterColumns():array{
    return ['Name'=>['_CLMN_CHR_NAME_','Name'],'AccountID'=>['_CLMN_CHR_ACCID_','AccountID'],'Class'=>['_CLMN_CHR_CLASS_','Class'],
        'cLevel'=>['_CLMN_CHR_LVL_','cLevel'],'ResetCount'=>['_CLMN_CHR_RSTS_','ResetCount'],'MasterResetCount'=>['_CLMN_CHR_GRSTS_','MasterResetCount'],
        'LevelUpPoint'=>['_CLMN_CHR_LVLUP_POINT_','LevelUpPoint'],'Strength'=>['_CLMN_CHR_STAT_STR_','Strength'],'Dexterity'=>['_CLMN_CHR_STAT_AGI_','Dexterity'],
        'Vitality'=>['_CLMN_CHR_STAT_VIT_','Vitality'],'Energy'=>['_CLMN_CHR_STAT_ENE_','Energy'],'Leadership'=>['_CLMN_CHR_STAT_CMD_','Leadership'],
        'Money'=>['_CLMN_CHR_ZEN_','Money'],'PkLevel'=>['_CLMN_CHR_PK_LEVEL_','PkLevel'],'PkCount'=>['_CLMN_CHR_PK_KILLS_','PkCount'],
        'PkTime'=>['_CLMN_CHR_PK_TIME_','PkTime'],'MapNumber'=>['_CLMN_CHR_MAP_','MapNumber'],'MapPosX'=>['_CLMN_CHR_MAP_X_','MapPosX'],
        'MapPosY'=>['_CLMN_CHR_MAP_Y_','MapPosY'],'Experience'=>['_CLMN_CHR_EXP_','Experience'],'Inventory'=>['_CLMN_CHR_INV_','Inventory'],
        'MagicList'=>['_CLMN_CHR_MAGIC_L_','MagicList'],'Quest'=>['_CLMN_CHR_QUEST_','Quest'],'CtlCode'=>['_CLMN_CHR_BLOCK_','CtlCode']];
}
final class ProfileServiceStatement{
    private ProfileServicePdo $pdo;private string $sql;private array $result=[];
    public function __construct(ProfileServicePdo $pdo,string $sql){$this->pdo=$pdo;$this->sql=$sql;}
    public function execute(array $arguments):bool{$this->result=$this->pdo->run($this->sql,$arguments);return true;}
    public function fetchAll($unused):array{return $this->result;}
    public function closeCursor():void{}
}
final class ProfileServicePdo{
    public array $tables=[],$metadata=[],$queries=[],$writes=[],$ledger=[];public bool $active=false,$failWrite=false,$silentLedger=false,$missingLedger=false;public int $rollbacks=0;private array $before=[];
    public function __construct(array $classes){
        $baseline=$classes[0]['base_stats'];$values=['Name'=>'Hero','AccountID'=>'Player','Class'=>0,'cLevel'=>400,'ResetCount'=>3,'MasterResetCount'=>0,'LevelUpPoint'=>10,
            'Strength'=>$baseline['str'],'Dexterity'=>$baseline['agi'],'Vitality'=>$baseline['vit'],'Energy'=>$baseline['ene'],'Leadership'=>$baseline['cmd'],
            'Money'=>1000000000,'PkLevel'=>6,'PkCount'=>9,'PkTime'=>50,'MapNumber'=>1,'MapPosX'=>1,'MapPosY'=>1,'Experience'=>123,
            'Inventory'=>str_repeat(chr(255),3776),'MagicList'=>'synthetic-skills','Quest'=>'synthetic-quest','CtlCode'=>0];
        $character=[];foreach(profileCharacterColumns() as $alias=>$mapping)$character[profileMap($mapping[0],$mapping[1])]=$values[$alias];
        if(defined('_CLMN_CHR_CHARIDX_'))$character[constant('_CLMN_CHR_CHARIDX_')]='9223372036854770000';
        $this->tables[profileMap('_TBL_CHR_','Character')]=[$character];
        $this->tables[profileMap('_TBL_MS_','MEMB_STAT')]=[[profileMap('_CLMN_MS_MEMBID_','memb___id')=>'Player',profileMap('_CLMN_CONNSTAT_','ConnectStat')=>0]];
        $slots=[profileMap('_CLMN_AC_ID_','Id')=>'Player',profileMap('_CLMN_GAMEIDC_','GameIDC')=>'Hero'];
        foreach(get_defined_constants() as $key=>$column)if(preg_match('/^_CLMN_AC_GAMEID_([1-9][0-9]{0,2})_$/D',$key,$match))$slots[$column]=(int)$match[1]===1?'Hero':null;
        if(count($slots)===2)$slots['GameID1']='Hero';$slots['GameID20']=null;
        $this->tables[profileMap('_TBL_AC_','AccountCharacter')]=[$slots];
        $this->tables[profileMap('_TBL_GUILD_','Guild')]=[[profileMap('_CLMN_GUILD_MASTER_','G_Master')=>'Hero']];
        $this->tables[profileMap('_TBL_GUILDMEMB_','GuildMember')]=[[profileMap('_CLMN_GUILDMEMB_CHAR_','Name')=>'Hero']];
        $master=[profileMap('_CLMN_ML_NAME_','Name')=>'Hero',profileMap('_CLMN_ML_LVL_','MasterLevel')=>600,profileMap('_CLMN_ML_EXP_','MasterExperience')=>1234,profileMap('_CLMN_ML_POINT_','MasterPoint')=>1];
        foreach(['_CLMN_ML_NEXP_'=>2000,'_CLMN_ML_I4SP_'=>2,'_CLMN_ML_SKILL_'=>'master-skills','_CLMN_ML_CHARIDX_'=>'9223372036854770000'] as $key=>$value)if(defined($key))$master[constant($key)]=$value;
        if(profileMap('_TBL_MASTERLVL_','MasterSkillTree')===profileMap('_TBL_CHR_','Character'))$this->tables[profileMap('_TBL_CHR_','Character')][0]+=$master;
        else $this->tables[profileMap('_TBL_MASTERLVL_','MasterSkillTree')]=[$master];
        if(defined('_TBL_ENHANCE_'))$this->tables[constant('_TBL_ENHANCE_')]=[[profileMap('_CLMN_ENH_NAME_','Name')=>'Hero',profileMap('_CLMN_ENH_CHARIDX_','CharacterIndex')=>'9223372036854770000']];
        foreach($this->tables as $table=>$rows)$this->metadata[$table]=array_keys($rows[0]);
    }
    public function value(string $alias){$mapping=profileCharacterColumns()[$alias];return $this->tables[profileMap('_TBL_CHR_','Character')][0][profileMap($mapping[0],$mapping[1])];}
    public function set(string $alias,$value):void{$mapping=profileCharacterColumns()[$alias];$this->tables[profileMap('_TBL_CHR_','Character')][0][profileMap($mapping[0],$mapping[1])]=$value;}
    public function prepare(string $sql):ProfileServiceStatement{return new ProfileServiceStatement($this,$sql);}
    public function beginTransaction():bool{if($this->active)throw new RuntimeException('Nested fixture transaction.');$this->before=[$this->tables,$this->ledger];$this->active=true;return true;}
    public function inTransaction():bool{return $this->active;}
    public function commit():bool{$this->active=false;return true;}
    public function rollBack():bool{[$this->tables,$this->ledger]=$this->before;$this->active=false;++$this->rollbacks;return true;}
    public function run(string $sql,array $args):array{
        $this->queries[]=[$sql,$args];
        if($this->missingLedger&&strpos($sql,'ZendaWeb_CHARACTER_ACTIONS')!==false)throw new RuntimeException('Synthetic missing action ledger.');
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){$columns=$this->metadata[$args[0]]??[];if(strpos($sql,'SELECT 1 AS found')===0)return in_array($args[1],$columns,true)?[['found'=>1]]:[];return array_map(static function($column){return ['COLUMN_NAME'=>$column];},$columns);}
        if(strpos($sql,'sys.foreign_key_columns')!==false)return [];
        if(strpos($sql,'ZendaWeb_CHARACTER_ACTIONS')!==false){if(strpos($sql,'INSERT INTO')===0){$this->mutation();if(!$this->silentLedger)$this->ledger[$args[0]]=true;return [];}return isset($this->ledger[$args[0]])?[['RequestID'=>$args[0]]]:[];}
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/',$sql,$tableMatch))throw new RuntimeException('Unhandled fixture SQL.');
        $table=$tableMatch[1];$rows=$this->tables[$table]??[];
        if(strpos($sql,'SELECT')===0){
            if(strpos($sql,'CONVERT(varchar(max),')!==false){preg_match('/CONVERT\(varchar\(max\),(?:SUBSTRING\()?\[([^\]]+)\]/',$sql,$field);$blob=$rows[0][$field[1]]??null;$size=$blob===null?null:strlen($blob);$worn=$blob;if(preg_match('/SUBSTRING\([^,]+,1,([0-9]+)\)/',$sql,$length)&&$blob!==null)$worn=substr($blob,0,(int)$length[1]);return [['worn'=>$worn===null?null:bin2hex($worn),'data'=>$worn===null?null:bin2hex($worn),'size'=>$size]];}
            if(preg_match('/WHERE \[([^\]]+)\](?: COLLATE [A-Za-z0-9_]+)?=(?:CAST\()?\?/',$sql,$where))$rows=array_values(array_filter($rows,static function($row)use($where,$args){return strcasecmp((string)($row[$where[1]]??''),(string)$args[0])===0;}));
            if(preg_match('/AND \[([^\]]+)\]=\?/',$sql,$owner))$rows=array_values(array_filter($rows,static function($row)use($owner,$args){return (string)($row[$owner[1]]??'')===(string)$args[1];}));
            if(preg_match('/^SELECT (?:TOP [0-9]+ )?\*/',$sql))return $rows;
            preg_match('/^SELECT (?:TOP [0-9]+ )?(.+?) FROM /s',$sql,$projection);$results=[];
            foreach($rows as $row){$selected=[];foreach(explode(',',$projection[1]) as $field){if(preg_match('/\[([^\]]+)\](?: AS (?:\[([^\]]+)\]|([A-Za-z_]+)))?/',$field,$match)){$alias=!empty($match[2])?$match[2]:(!empty($match[3])?$match[3]:$match[1]);$selected[$alias]=$row[$match[1]]??null;}elseif(preg_match('/^([A-Za-z_][A-Za-z0-9_]*)$/D',trim($field),$match))$selected[$match[1]]=$row[$match[1]]??null;}$results[]=$selected;}return $results;
        }
        $this->mutation();$this->writes[]=[$sql,$args];
        if(strpos($sql,'DELETE')===0){$this->tables[$table]=[];return [];}
        if(!preg_match('/SET (.+?) WHERE \[([^\]]+)\]=(?:CAST\()?\?/s',$sql,$update))throw new RuntimeException('Unhandled fixture update.');
        $identity=$args[substr_count($update[1],'?')];$sets=explode(',',$update[1]);
        foreach($this->tables[$table] as &$row)if((string)($row[$update[2]]??'')===(string)$identity){$i=0;foreach($sets as $set){preg_match('/\[([^\]]+)\]/',$set,$column);$row[$column[1]]=strpos($set,'?')!==false?$args[$i++]:null;}}unset($row);return [];
    }
    private function mutation():void{if(!$this->active)throw new RuntimeException('Mutation without fixture transaction.');if($this->failWrite)throw new RuntimeException('Injected fixture failure.');}
}
$checks=0;
function profileCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function profileReject(ProfileServicePdo $pdo,callable $operation,string $label):void{$before=[$pdo->tables,$pdo->ledger];try{$operation();}catch(DomainException $error){profileCheck([$pdo->tables,$pdo->ledger]===$before&&!$pdo->active,$label.' preserves all records');return;}throw new RuntimeException('FAIL: '.$label.' was accepted.');}
$cfg=['active'=>true,'classchange'=>['allowed_classes'=>[0,16],'equipment_slots'=>12,'item_bytes'=>16,'inventory_bytes'=>3776],'rename_references'=>[['AccountCharacter','GameID1']],'actions'=>[]];
foreach(['addstats','resetstats','reset','grandreset','clearpk','unstick','rename','classchange','clearskilltree'] as $action)$cfg['actions'][$action]=['active'=>true,'zen_cost'=>0,'credit_cost'=>0,'reward_credits'=>0,'required_level'=>1,'required_master_level'=>1,'minimum_limit'=>1,'max_stats'=>32767,'maximum_resets'=>100,'required_resets'=>2,'points_reward'=>700,'multiply_points'=>true,'keep_stats'=>false,'clear_inventory'=>false,'revert_class'=>false,'map'=>0,'x'=>125,'y'=>125];
$classes=$custom['character_class'];$settings=['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAuth','server_files'=>($renamed?'named-':'').$mode];
$request=static function():string{return bin2hex(random_bytes(24));};
$factory=static function(?array $configuration=null)use($classes,$cfg,$settings,$adapter):array{$pdo=new ProfileServicePdo($classes);return [$pdo,new CharacterPanel((object)['db'=>$pdo],$configuration??$cfg,$classes,$settings,$adapter)];};
if($slotCollision!==null){[$pdo,$service]=$factory();profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());},'Declared '.$slotCollision.' slot mapping');echo 'PASS: '.$checks.' '.$mode.' '.$slotCollision.' slot guard. Memory only.'.PHP_EOL;exit;}
if(in_array('--fee-only',$argv,true)){$feeConfiguration=$cfg;$feeConfiguration['actions']['classchange']['zen_cost']=125000000;[$pdo,$service]=$factory($feeConfiguration);$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());profileCheck($pdo->value('Money')===875000000&&$pdo->value('Strength')===$classes[16]['base_stats']['str']&&$pdo->value('LevelUpPoint')===10,'Configured nonzero class-change fee and current base stats are retained');$pdo->set('Money',10);profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','classchange',['new_class'=>'0','confirm_class_reset'=>'1'],$request());},'Insufficient configured class-change Zen fee');echo 'PASS: '.$checks.' '.$mode.($renamed?' renamed-profile':'').' character fee checks. Memory only.'.PHP_EOL;exit;}
[$pdo,$service]=$factory();$rows=$service->characters('Player');profileCheck(count($rows)===1&&$rows[0]['Name']==='Hero'&&$rows[0]['ResetCount']===3,'Actual catalog reads expose stable character aliases');
$service->execute('Player',1,'Hero','addstats',['Strength'=>'5'],$request());profileCheck($pdo->value('Strength')===$classes[0]['base_stats']['str']+5&&$pdo->value('LevelUpPoint')===5,'Mapped stat allocation preserves point arithmetic');
profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','addstats',['Leadership'=>'1'],$request());},'Command allocation to unsupported class');
profileReject($pdo,static function()use($service,$request){$service->execute('Other',2,'Hero','unstick',[],$request());},'Foreign ownership');
$pdo->tables[profileMap('_TBL_MS_','MEMB_STAT')][0][profileMap('_CLMN_CONNSTAT_','ConnectStat')]=1;profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','unstick',[],$request());},'Online account');$pdo->tables[profileMap('_TBL_MS_','MEMB_STAT')][0][profileMap('_CLMN_CONNSTAT_','ConnectStat')]=0;
$pdo->set('CtlCode',1);profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','unstick',[],$request());},'Reserved market character');$pdo->set('CtlCode',0);
$pdo->tables['CustomStoreOffline']=[['Name'=>'Hero']];$pdo->metadata['CustomStoreOffline']=['Name'];profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','unstick',[],$request());},'Offline store');unset($pdo->tables['CustomStoreOffline'],$pdo->metadata['CustomStoreOffline']);
$service->execute('Player',1,'Hero','resetstats',[],$request());profileCheck($pdo->value('Strength')===$classes[0]['base_stats']['str']&&$pdo->value('LevelUpPoint')===10,'Stat reset uses current website base policy');
$service->execute('Player',1,'Hero','reset',[],$request());profileCheck($pdo->value('ResetCount')===4&&$pdo->value('cLevel')===1&&$pdo->value('LevelUpPoint')===2800&&$pdo->value('Experience')===0,'Reset preserves existing rewards and counters');
$service->execute('Player',1,'Hero','grandreset',[],$request());profileCheck($pdo->value('MasterResetCount')===1&&$pdo->value('ResetCount')===2&&$pdo->value('LevelUpPoint')===700,'Grand reset preserves existing counter and point policy');
$service->execute('Player',1,'Hero','clearpk',[],$request());profileCheck($pdo->value('PkLevel')===3&&$pdo->value('PkCount')===0&&$pdo->value('PkTime')===0,'PK clearing writes mapped fields');
$service->execute('Player',1,'Hero','unstick',[],$request());profileCheck($pdo->value('MapNumber')===0&&$pdo->value('MapPosX')===125&&$pdo->value('MapPosY')===125,'Unstick writes configured mapped destination');
[$pdo,$service]=$factory();$masterTable=profileMap('_TBL_MASTERLVL_','MasterSkillTree');
if($mode==='mudevs-s21'){profileCheck(empty($service->config()['actions']['clearskilltree']['active']),'MUDevs master refunds remain disabled');profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','clearskilltree',[],$request());},'Unsupported master allocation policy');}
else{$service->execute('Player',1,'Hero','clearskilltree',[],$request());$master=$pdo->tables[$masterTable][0];$enhancement=defined('_CLMN_ML_I4SP_')?200:0;profileCheck($master[profileMap('_CLMN_ML_POINT_','MasterPoint')]===600-$enhancement&&$master[profileMap('_CLMN_ML_EXP_','MasterExperience')]===1234,'Master refund retains experience and existing allocation policy');}
[$pdo,$service]=$factory();$pdo->set('Class',15);profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','clearskilltree',[],$request());},'Unknown fifth-class skills');
[$pdo,$service]=$factory();$full=in_array($mode,['spk','igcn-s21','mudevs-s21'],true);profileCheck($service->classChangeNeedsEmptyInventory()===$full,'Adapter determines entire-inventory requirement including named profiles');
profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16'], $request());},'Missing progression-reset confirmation');
$pdo->set('Inventory',chr(0).str_repeat(chr(255),3775));profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());},'Occupied equipment');
if($full){$pdo->set('Inventory',str_repeat(chr(255),3775).chr(0));profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());},'Occupied final bag slot');}
if($mode==='spk')foreach([3775,3777,0] as $length){$pdo->set('Inventory',str_repeat(chr(255),$length));profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());},'Unverified SPK binary width '.$length);}
$pdo->set('Inventory',str_repeat(chr(255),3776));$pdo->set('Strength',$classes[0]['base_stats']['str']+20);$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());
profileCheck($pdo->value('Class')===16&&$pdo->value('Strength')===$classes[16]['base_stats']['str']&&$pdo->value('LevelUpPoint')===30,'Class change uses authorized current base stats and recovers allocated points');
profileCheck($pdo->value('MagicList')===null&&$pdo->value('Quest')===null&&count($pdo->tables[profileMap('_TBL_CHR_','Character')])===1,'Class change clears old skills and quests while retaining character');
if($masterTable===profileMap('_TBL_CHR_','Character'))profileCheck($pdo->tables[$masterTable][0][profileMap('_CLMN_ML_LVL_','MasterLevel')]===0,'Same-table master cleanup retains owning character row');else profileCheck($pdo->tables[$masterTable]===[],'Separate master cleanup removes old-class progression');
if(defined('_TBL_ENHANCE_'))profileCheck($pdo->tables[constant('_TBL_ENHANCE_')]===[],'Native enhancement progression clears by stable identifier');
[$pdo,$service]=$factory();$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());$slots=$pdo->tables[profileMap('_TBL_AC_','AccountCharacter')][0];$first=profileMap('_CLMN_AC_GAMEID_1_','GameID1');
profileCheck($pdo->value('Name')==='Knight_1'&&$slots[$first]==='Knight_1'&&$slots[profileMap('_CLMN_GAMEIDC_','GameIDC')]==='Knight_1','Rename follows declared slot aliases and mapped selection');
profileCheck($pdo->tables[profileMap('_TBL_GUILD_','Guild')][0][profileMap('_CLMN_GUILD_MASTER_','G_Master')]==='Knight_1','Rename follows mapped guild master reference');
[$pdo,$service]=$factory();$slotTable=profileMap('_TBL_AC_','AccountCharacter');$pdo->tables[$slotTable][0][$first]=null;$pdo->tables[$slotTable][0]['GameID20']='Hero';$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());profileCheck($pdo->tables[$slotTable][0]['GameID20']==='Knight_1'&&$pdo->tables[$slotTable][0][$first]===null,'Rename preserves additional native metadata slots beyond registered defaults');
[$pdo,$service]=$factory();$slotTable=profileMap('_TBL_AC_','AccountCharacter');$selected=profileMap('_CLMN_GAMEIDC_','GameIDC');$pdo->metadata[$slotTable]=array_values(array_diff($pdo->metadata[$slotTable],[$selected]));profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());},'Missing selected-character mapping');
if(defined('_CLMN_AC_GAMEID_1_')){[$pdo,$service]=$factory();$pdo->metadata[$slotTable]=array_values(array_diff($pdo->metadata[$slotTable],[$first]));profileReject($pdo,static function()use($service,$request){$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$request());},'Missing declared character slot');}
foreach(['failure','silent-ledger'] as $scenario){[$pdo,$service]=$factory();$before=[$pdo->tables,$pdo->ledger];$pdo->failWrite=$scenario==='failure';$pdo->silentLedger=$scenario==='silent-ledger';try{$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());throw new LogicException('Expected fixture failure.');}catch(RuntimeException $error){profileCheck([$pdo->tables,$pdo->ledger]===$before&&!$pdo->active&&$pdo->rollbacks===1,'Class-change '.$scenario.' rolls back progression and ledger');}}
[$pdo,$service]=$factory();$id=$request();$service->execute('Player',1,'Hero','unstick',[],$id);profileReject($pdo,static function()use($service,$id){$service->execute('Player',1,'Hero','unstick',[],$id);},'Successful-request replay');
if($mode==='spk'){$schema=json_decode(file_get_contents($root.'/dev/fixtures/spk-live-schema.json'),true);$widths=[];foreach($schema['columns'] as $column)if($column['table_name']==='Character')$widths[$column['column_name']]=$column['max_length'];profileCheck(($widths['Inventory']??null)===3776&&($widths['MagicList']??null)===180&&($widths['Quest']??null)===50,'Sanitized live SPK metadata retains verified binary widths');}
[$pdo,$service]=$factory();$pdo->missingLedger=true;$before=[$pdo->tables,$pdo->ledger];$setupRejected=false;
try{$service->execute('Player',1,'Hero','unstick',[],$request());}catch(DomainException $error){$setupRejected=strpos($error->getMessage(),'Complete Character Services setup')!==false;}
profileCheck($setupRejected&&!$pdo->active&&$pdo->writes===[]&&[$pdo->tables,$pdo->ledger]===$before,'Missing action ledger returns setup guidance before any mutation or transaction');
echo 'PASS: '.$checks.' '.$mode.($renamed?' renamed-profile':'').' character service checks. Memory only.'.PHP_EOL;
