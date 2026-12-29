<?php
/** Isolated adapter fixtures; no live accounts, configuration or database connections. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);$mode=$argv[1]??'same';$indexed=in_array($mode,['indexed','s21-indexed'],true);$same=in_array($mode,['same','s21-same'],true);$season21=strpos($mode,'s21-')===0;
require $root.'/includes/backend/autoload.php';require $root.'/includes/classes/class.characterpanel.php';
$map=[
    '_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'HeroName','_CLMN_CHR_ACCID_'=>'OwnerName','_CLMN_CHR_CLASS_'=>'RaceCode',
    '_CLMN_CHR_LVL_'=>'HeroLevel','_CLMN_CHR_RSTS_'=>'Rebirths','_CLMN_CHR_GRSTS_'=>'GrandRebirths','_CLMN_CHR_LVLUP_POINT_'=>'FreeStats',
    '_CLMN_CHR_STAT_STR_'=>'Power','_CLMN_CHR_STAT_AGI_'=>'Speed','_CLMN_CHR_STAT_VIT_'=>'Health','_CLMN_CHR_STAT_ENE_'=>'Mana','_CLMN_CHR_STAT_CMD_'=>'Command',
    '_CLMN_CHR_ZEN_'=>'Gold','_CLMN_CHR_PK_LEVEL_'=>'PkRank','_CLMN_CHR_PK_KILLS_'=>'Kills','_CLMN_CHR_PK_TIME_'=>'PkTimer',
    '_CLMN_CHR_MAP_'=>'MapId','_CLMN_CHR_MAP_X_'=>'PosX','_CLMN_CHR_MAP_Y_'=>'PosY','_CLMN_CHR_EXP_'=>'HeroExperience',
    '_CLMN_CHR_INV_'=>'ItemData','_CLMN_CHR_MAGIC_L_'=>'Skills','_CLMN_CHR_QUEST_'=>'Quests',
    '_TBL_MS_'=>'Sessions','_CLMN_MS_MEMBID_'=>'SessionOwner','_CLMN_CONNSTAT_'=>'Online',
    '_TBL_AC_'=>'CharacterSlots','_CLMN_GAMEIDC_'=>'CurrentHero','_TBL_GUILD_'=>'Clans','_CLMN_GUILD_MASTER_'=>'Leader',
    '_TBL_GUILDMEMB_'=>'ClanMembers','_CLMN_GUILDMEMB_CHAR_'=>'HeroName',
    '_TBL_MASTERLVL_'=>$same?'Heroes':'HeroMaster','_CLMN_ML_NAME_'=>'HeroName','_CLMN_ML_LVL_'=>'MasterLevel',
    '_CLMN_ML_EXP_'=>'MasterExp','_CLMN_ML_NEXP_'=>'MasterNext','_CLMN_ML_POINT_'=>'MasterPoints','_CLMN_ML_I4SP_'=>'FourthPoints',
    '_CLMN_ML_SKILL_'=>'MasterSkills','_TBL_MI_'=>'Accounts','_CLMN_USERNM_'=>'Username','_CLMN_MEMBID_'=>'MemberId'
];if($indexed)$map+=['_CLMN_CHR_CHARIDX_'=>'HeroIndex','_CLMN_ML_CHARIDX_'=>'HeroIndex'];
if($mode==='s21-indexed')$map+=['_TBL_ENHANCE_'=>'HeroEnhancement','_CLMN_ENH_NAME_'=>'HeroName','_CLMN_ENH_CHARIDX_'=>'HeroIndex'];
foreach($map as $key=>$value)define($key,$value);
$checks=0;
function adapterCheck(bool $pass,string $label):void{global $checks;if(!$pass)throw new RuntimeException('FAIL: '.$label);++$checks;}
function adapterDenied(callable $call,string $label):void{try{$call();}catch(DomainException $error){adapterCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
final class AdapterStatement{
    private $pdo;private string $sql;private array $rows=[];
    public function __construct($pdo,string $sql){$this->pdo=$pdo;$this->sql=$sql;}
    public function execute(array $args):bool{$this->rows=$this->pdo->run($this->sql,$args);return true;}
    public function fetchAll($unused):array{return $this->rows;}
    public function closeCursor():void{}
}
final class AdapterPdo{
    public array $tables,$queries=[],$writes=[],$processed=[];public bool $active=false,$failWrite=false,$occupiedInventory=false;public int $rollbacks=0;private array $before=[];
    public function __construct(){
        $this->tables=[
            'Heroes'=>[['HeroName'=>'Hero','OwnerName'=>'Player','RaceCode'=>0,'HeroLevel'=>400,'Rebirths'=>3,'GrandRebirths'=>0,'FreeStats'=>10,
                'Power'=>18,'Speed'=>18,'Health'=>15,'Mana'=>30,'Command'=>0,'Gold'=>10000000,'PkRank'=>3,'Kills'=>0,'PkTimer'=>0,
                'MapId'=>0,'PosX'=>125,'PosY'=>125,'HeroExperience'=>123,'ItemData'=>'empty','Skills'=>'learned','Quests'=>'quest']],
            'Sessions'=>[['SessionOwner'=>'Player','Online'=>0]],'CharacterSlots'=>[['Id'=>'Player','GameID20'=>'Hero','CurrentHero'=>'Hero']],
            'Clans'=>[['Leader'=>'Hero']],'ClanMembers'=>[['HeroName'=>'Hero']],'Accounts'=>[['Username'=>'Player','MemberId'=>1]]
        ];
        $master=['HeroName'=>'Hero','MasterLevel'=>600,'MasterExp'=>1234,'MasterNext'=>2000,'MasterPoints'=>1,'FourthPoints'=>2,'MasterSkills'=>'learned'];
        if(defined('_CLMN_CHR_CHARIDX_')){$this->tables['Heroes'][0]['HeroIndex']='9223372036854770000';$master['HeroIndex']='9223372036854770000';}
        if(_TBL_MASTERLVL_==='Heroes')$this->tables['Heroes'][0]+=$master;else $this->tables[_TBL_MASTERLVL_]=[$master];
        if(defined('_TBL_ENHANCE_'))$this->tables[_TBL_ENHANCE_]=[['HeroName'=>'Hero','HeroIndex'=>'9223372036854770000','EnhancePoint'=>100,'EnhanceSkill'=>'learned','EnhanceSkillPassive'=>'passive']];
        $this->tables['Heroes'][0]['i5thSkillPoint']=50;
    }
    public function prepare(string $sql):AdapterStatement{return new AdapterStatement($this,$sql);}
    public function beginTransaction():bool{$this->active=true;$this->before=[$this->tables,$this->processed];return true;}
    public function inTransaction():bool{return $this->active;}
    public function commit():bool{$this->active=false;return true;}
    public function rollBack():bool{[$this->tables,$this->processed]=$this->before;$this->active=false;++$this->rollbacks;return true;}
    public function run(string $sql,array $args):array{
        $this->queries[]=[$sql,$args];
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){
            $admin=strpos($sql,'TABLE_SCHEMA=?')!==false;$table=$args[$admin?1:0];$columns=array_keys($this->tables[$table][0]??[]);
            if(strpos($sql,'SELECT 1 AS found')===0)return in_array($args[1],$columns,true)?[['found'=>1]]:[];
            return array_map(static function($column){return ['COLUMN_NAME'=>$column,'DATA_TYPE'=>'int','CHARACTER_MAXIMUM_LENGTH'=>100,'IS_NULLABLE'=>'YES'];},$columns);
        }
        if(strpos($sql,'sys.foreign_key_columns')!==false)return [];
        if(strpos($sql,'ZendaWeb_CHARACTER_ACTIONS')!==false){
            if(strpos($sql,'INSERT INTO')===0){if($this->failWrite)throw new RuntimeException('Injected SQL failure');$this->processed[$args[0]]=true;return [];}
            return isset($this->processed[$args[0]])?[['RequestID'=>$args[0]]]:[];
        }
        if(strpos($sql,'CONVERT(varchar(max),SUBSTRING')!==false)return [['worn'=>str_repeat('F',384),'size'=>3776]];
        if(strpos($sql,'CONVERT(varchar(max),[ItemData]')!==false)return [['worn'=>str_repeat('F',3776*2-2).($this->occupiedInventory?'00':'FF'),'size'=>3776]];
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/',$sql,$match))throw new RuntimeException('Unhandled SQL: '.$sql);
        $table=$match[1];$rows=$this->tables[$table]??[];
        if(strpos($sql,'SELECT')===0){
            if(strpos($sql,'COLLATE')!==false||strpos($sql,'CAST(? AS varchar(10))')!==false)return [];
            if(preg_match('/WHERE \[([^\]]+)\]=\?/',$sql,$where))$rows=array_values(array_filter($rows,static function($r)use($where,$args){return (string)($r[$where[1]]??'')===(string)$args[0];}));
            if(preg_match('/AND \[([^\]]+)\]=\?/',$sql,$owner))$rows=array_values(array_filter($rows,static function($r)use($owner,$args){return (string)($r[$owner[1]]??'')===(string)$args[1];}));
            if(preg_match('/^SELECT (?:TOP [0-9]+ )?\*/',$sql))return $rows;
            preg_match('/SELECT (?:TOP [0-9]+ )?(.+?) FROM /',$sql,$selection);$result=[];
            foreach($rows as $row){$selected=[];foreach(explode(',',$selection[1]) as $field){if(preg_match('/\[([^\]]+)\](?: AS (?:\[([^\]]+)\]|([A-Za-z_]+)))?/',$field,$m)){$alias=!empty($m[2])?$m[2]:(!empty($m[3])?$m[3]:$m[1]);$selected[$alias]=$row[$m[1]]??null;}}$result[]=$selected;}return $result;
        }
        if($this->failWrite)throw new RuntimeException('Injected SQL failure');$this->writes[]=[$sql,$args];
        if(strpos($sql,'DELETE')===0){$this->tables[$table]=[];return [];}
        preg_match('/SET (.+?) WHERE \[([^\]]+)\]=(?:CAST\()?\?/',$sql,$update);$sets=explode(',',$update[1]);$key=$update[2];$identity=$args[substr_count($update[1],'?')];
        foreach($this->tables[$table] as &$row)if((string)($row[$key]??'')===(string)$identity){$i=0;foreach($sets as $set){preg_match('/\[([^\]]+)\]/',$set,$field);$row[$field[1]]=strpos($set,'?')!==false?$args[$i++]:null;}}unset($row);return [];
    }
}
$cfg=json_decode(file_get_contents($root.'/includes/config/characterpanel.json'),true);
foreach($cfg['actions'] as &$action){$action['active']=true;$action['credit_cost']=0;$action['reward_credits']=0;$action['zen_cost']=0;}unset($action);
$cfg['classchange']['allowed_classes']=[0,16];$cfg['rename_references']=[];
$classes=[0=>['Wizard','DW','', 'base_stats'=>['str'=>18,'agi'=>18,'vit'=>15,'ene'=>30,'cmd'=>0],'class_group'=>0],16=>['Knight','DK','', 'base_stats'=>['str'=>28,'agi'=>20,'vit'=>25,'ene'=>10,'cmd'=>0],'class_group'=>16],15=>['Fifth wizard','V','', 'fifth_class'=>true,'base_stats'=>['str'=>18,'agi'=>18,'vit'=>15,'ene'=>30,'cmd'=>0],'class_group'=>0]];
$pdo=new AdapterPdo();$service=new CharacterPanel((object)['db'=>$pdo],$cfg,$classes,['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AuthDB'],['season'=>$season21?210:6,'capabilities'=>['master_skill_reset'=>!defined('_TBL_ENHANCE_')]]);$rid=static function(){return bin2hex(random_bytes(24));};
$rows=$service->characters('Player');adapterCheck($rows[0]['Name']==='Hero'&&$rows[0]['ResetCount']===3,'Mapped reads expose stable UserCP aliases');
$service->execute('Player',1,'Hero','addstats',['Strength'=>'5'],$rid());adapterCheck($pdo->tables['Heroes'][0]['Power']===23&&$pdo->tables['Heroes'][0]['FreeStats']===5,'Stat action writes mapped fields');
adapterCheck((bool)array_filter($pdo->queries,static function($q){return strpos($q[0],'[AuthDB].dbo.[Sessions]')!==false&&strpos($q[0],'[SessionOwner]')!==false;}),'Offline checks use the mapped split account database');
adapterDenied(static function()use($service,$rid){$service->execute('Other',2,'Hero','addstats',['Strength'=>'1'],$rid());},'Mapped account ownership is enforced');
if(!defined('_TBL_ENHANCE_')){
$service->execute('Player',1,'Hero','clearskilltree',[],$rid());$master=$pdo->tables[_TBL_MASTERLVL_][0];
adapterCheck($master['MasterPoints']===400&&$master['FourthPoints']===200&&$master['MasterLevel']===600&&$master['MasterExp']===1234,'Third and fourth skill points return while master level and experience are retained');
adapterCheck($master['MasterSkills']===null&&$pdo->tables['Heroes'][0]['Skills']===null,'Mapped skill blobs are cleared');
if($indexed)adapterCheck((bool)array_filter($pdo->writes,static function($q){return strpos($q[0],'UPDATE dbo.[HeroMaster]')===0&&strpos($q[0],'WHERE [HeroIndex]=?')!==false&&end($q[1])==='9223372036854770000';}),'Master mutations use the stable bigint character index');
}else adapterCheck(empty($service->config()['actions']['clearskilltree']['active']),'Native enhancement-tree point refunds stay disabled');
$pdo->tables['Heroes'][0]['RaceCode']=15;$pdo->tables['Heroes'][0]['HeroLevel']=400;$before=$pdo->tables;
adapterDenied(static function()use($service,$rid){$service->execute('Player',1,'Hero','clearskilltree',[],$rid());},'Unknown fifth-class skills are not cleared or guessed');adapterCheck($pdo->tables===$before,'Fifth-class rejection leaves all rows unchanged');
$service->execute('Player',1,'Hero','reset',[],$rid());adapterCheck($pdo->tables['Heroes'][0]['RaceCode']===15&&$pdo->tables['Heroes'][0]['Rebirths']===4,'Ordinary fifth-class reset remains available without clearing class progression');
$pdo->tables['Heroes'][0]['RaceCode']=0;$before=$pdo->tables;$pdo->failWrite=true;
try{$service->execute('Player',1,'Hero','addstats',['Strength'=>'1'],$rid());throw new LogicException('Failure expected');}catch(RuntimeException $expected){}$pdo->failWrite=false;
adapterCheck($pdo->tables===$before&&$pdo->rollbacks>0,'SQL failure rolls back mapped operations');
$ambiguous=$pdo->tables['Heroes'][0];$pdo->tables['Heroes'][]=$ambiguous;
adapterDenied(static function()use($service,$rid){$service->execute('Player',1,'Hero','unstick',[],$rid());},'Duplicate character names fail closed before mutations');array_pop($pdo->tables['Heroes']);
adapterDenied(static function()use($service,$rid){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16'],$rid());},'Class change requires explicit progression-reset confirmation');
if($season21){
    $pdo->occupiedInventory=true;$before=$pdo->tables;
    adapterDenied(static function()use($service,$rid){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$rid());},'Season 21 detects occupied bag slots beyond equipped bytes');adapterCheck($pdo->tables===$before,'Equipment rejection preserves progression');$pdo->occupiedInventory=false;$pdo->tables['Heroes'][0]['RaceCode']=15;
}
$service->execute('Player',1,'Hero','classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$rid());adapterCheck(count($pdo->tables['Heroes'])===1&&$pdo->tables['Heroes'][0]['RaceCode']===16,'Changing race keeps the character row, including fifth-class sources');
if(defined('_TBL_ENHANCE_'))adapterCheck($pdo->tables[_TBL_ENHANCE_]===[],'Native index-keyed enhancement skills, passive skills and points are removed');
adapterCheck($pdo->tables['Heroes'][0]['i5thSkillPoint']===0,'Fifth-class points on Character clear even when master progression is stored separately');
if(_TBL_MASTERLVL_==='Heroes')adapterCheck($pdo->tables['Heroes'][0]['MasterLevel']===0&&$pdo->tables['Heroes'][0]['MasterExp']===0&&$pdo->tables['Heroes'][0]['FourthPoints']===0,'Same-table master cleanup updates progression only');
else adapterCheck($pdo->tables['HeroMaster']===[],'Separate master row is safely removed');
$service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$rid());
adapterCheck($pdo->tables['Heroes'][0]['HeroName']==='Knight_1'&&$pdo->tables['CharacterSlots'][0]['GameID20']==='Knight_1','Mapped renaming follows actual slots beyond ten');
adapterCheck($pdo->tables['Clans'][0]['Leader']==='Knight_1'&&$pdo->tables['ClanMembers'][0]['HeroName']==='Knight_1','Mapped guild references follow renaming');
// Exercise the administrator's actual cleanup path against the same table model.
$adminPdo=new AdapterPdo();$editor=new WebEngine\Backend\Admin\PlayerEditor($adminPdo,[],[],[],$classes);
$cleanup=new ReflectionMethod($editor,'clearClassMasterProgress');$cleanup->setAccessible(true);$cleanup->invoke($editor,'Hero');
adapterCheck(count($adminPdo->tables['Heroes'])===1,'Administrator master cleanup never removes the character');
if(_TBL_MASTERLVL_==='Heroes')adapterCheck($adminPdo->tables['Heroes'][0]['MasterLevel']===0&&$adminPdo->tables['Heroes'][0]['MasterExp']===0,'Administrator same-table cleanup clears mapped progression');
else adapterCheck($adminPdo->tables['HeroMaster']===[],'Administrator separate-table cleanup retains legacy behavior');
echo 'PASS: '.$checks.' '.$mode.' adapter transaction and progression checks. No live writes.'.PHP_EOL;
