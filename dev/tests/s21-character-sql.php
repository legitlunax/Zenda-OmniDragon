<?php
/** Disposable SQL Server fixtures for the shipped S21 adapters. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);$profile=$argv[1]??'mudevs-s21';
if(!in_array($profile,['mudevs-s21','igcn-s21'],true))throw new RuntimeException('Choose an S21 fixture.');
require $root.'/includes/backend/autoload.php';require $root.'/includes/classes/class.database.php';require $root.'/includes/classes/class.characterpanel.php';require $root.'/includes/config/'.$profile.'.tables.php';
define('WEBENGINE_DATABASE_ERRORLOG',sys_get_temp_dir().DIRECTORY_SEPARATOR.'s21-character-db.log');
$checks=0;function s21check(bool $pass,string $label):void{global $checks;if(!$pass)throw new RuntimeException('FAIL: '.$label);++$checks;}
function s21denied(callable $call,string $label):void{try{$call();}catch(DomainException $error){s21check(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
$web=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true);
$server=new dB($web['SQL_DB_HOST'],$web['SQL_DB_PORT'],$web['SQL_DB_NAME'],$web['SQL_DB_USER'],$web['SQL_DB_PASS'],$web['SQL_PDO_DRIVER']);if($server->dead)throw new RuntimeException('SQL connection failed.');
$database='S21CharacterTest_'.bin2hex(random_bytes(5));$created=false;$fixture=null;
$id=static function($value){return CharacterPanel::id($value);};
try{
    $server->db->exec('CREATE DATABASE '.$id($database));$created=true;
    $fixture=new dB($web['SQL_DB_HOST'],$web['SQL_DB_PORT'],$database,$web['SQL_DB_USER'],$web['SQL_DB_PASS'],$web['SQL_PDO_DRIVER']);if($fixture->dead)throw new RuntimeException('SQL fixture connection failed.');$pdo=$fixture->db;$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $charColumns=[_CLMN_CHR_NAME_=>'varchar(10)',_CLMN_CHR_ACCID_=>'varchar(10)',_CLMN_CHR_CLASS_=>'int',_CLMN_CHR_LVL_=>'int',_CLMN_CHR_RSTS_=>'int',_CLMN_CHR_GRSTS_=>'int',_CLMN_CHR_LVLUP_POINT_=>'int',_CLMN_CHR_STAT_STR_=>'int',_CLMN_CHR_STAT_AGI_=>'int',_CLMN_CHR_STAT_VIT_=>'int',_CLMN_CHR_STAT_ENE_=>'int',_CLMN_CHR_STAT_CMD_=>'int',_CLMN_CHR_ZEN_=>'int',_CLMN_CHR_PK_LEVEL_=>'int',_CLMN_CHR_PK_KILLS_=>'int',_CLMN_CHR_PK_TIME_=>'int',_CLMN_CHR_MAP_=>'int',_CLMN_CHR_MAP_X_=>'int',_CLMN_CHR_MAP_Y_=>'int','Experience'=>'bigint',_CLMN_CHR_INV_=>'varbinary(5975)',_CLMN_CHR_MAGIC_L_=>'varbinary(246)',_CLMN_CHR_QUEST_=>'varbinary(50)'];
    $masterColumns=[_CLMN_ML_NAME_=>'varchar(10)',_CLMN_ML_LVL_=>'int',_CLMN_ML_EXP_=>'bigint',_CLMN_ML_POINT_=>'int'];
    if(defined('_CLMN_ML_NEXP_'))$masterColumns[_CLMN_ML_NEXP_]='bigint';if(defined('_CLMN_ML_I4SP_'))$masterColumns[_CLMN_ML_I4SP_]='int';if(defined('_CLMN_ML_SKILL_'))$masterColumns[_CLMN_ML_SKILL_]='varbinary(180)';
    if(defined('_CLMN_CHR_CHARIDX_'))$charColumns[_CLMN_CHR_CHARIDX_]='bigint';if(defined('_CLMN_ML_CHARIDX_'))$masterColumns[_CLMN_ML_CHARIDX_]='bigint';
    if(_TBL_MASTERLVL_===_TBL_CHR_)$charColumns+=$masterColumns;
    $create=static function(string $table,array $columns)use($pdo,$id){$fields=[];foreach($columns as $column=>$type)$fields[]=$id($column).' '.$type.' NULL';$pdo->exec('CREATE TABLE dbo.'.$id($table).' ('.implode(',',$fields).')');};
    $create(_TBL_CHR_,$charColumns);if(_TBL_MASTERLVL_!==_TBL_CHR_)$create(_TBL_MASTERLVL_,$masterColumns);
    $create(_TBL_MS_,[_CLMN_MS_MEMBID_=>'varchar(10)',_CLMN_CONNSTAT_=>'int']);
    $acCols = [_CLMN_AC_ID_=>'varchar(10)', _CLMN_GAMEIDC_=>'varchar(10)'];
    for($i = 1; $i <= 10; ++$i) $acCols['GameID'.$i] = 'varchar(10)';
    $create(_TBL_AC_, $acCols);
    $create(_TBL_GUILD_,[_CLMN_GUILD_MASTER_=>'varchar(10)']);$create(_TBL_GUILDMEMB_,[_CLMN_GUILDMEMB_CHAR_=>'varchar(10)']);
    $create(_TBL_MI_,[_CLMN_USERNM_=>'varchar(10)',_CLMN_MEMBID_=>'int']);
    $pdo->exec('CREATE TABLE ZendaWeb_CHARACTER_ACTIONS(RequestID varchar(48) PRIMARY KEY,AccountID varchar(10),CharacterName varchar(10),Action varchar(20),NewName varchar(10),CreatedAt datetime)');
    $insert=static function(string $table,array $values)use($pdo,$id){$stmt=$pdo->prepare('INSERT INTO dbo.'.$id($table).' ('.implode(',',array_map($id,array_keys($values))).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')');if(!$stmt->execute(array_values($values)))throw new RuntimeException('Fixture seed failed.');};
    $char=[_CLMN_CHR_NAME_=>'Hero',_CLMN_CHR_ACCID_=>'Player',_CLMN_CHR_CLASS_=>0,_CLMN_CHR_LVL_=>400,_CLMN_CHR_RSTS_=>10,_CLMN_CHR_GRSTS_=>0,_CLMN_CHR_LVLUP_POINT_=>20,_CLMN_CHR_STAT_STR_=>18,_CLMN_CHR_STAT_AGI_=>18,_CLMN_CHR_STAT_VIT_=>15,_CLMN_CHR_STAT_ENE_=>30,_CLMN_CHR_STAT_CMD_=>0,_CLMN_CHR_ZEN_=>10000000,_CLMN_CHR_PK_LEVEL_=>3,_CLMN_CHR_PK_KILLS_=>0,_CLMN_CHR_PK_TIME_=>0,_CLMN_CHR_MAP_=>0,_CLMN_CHR_MAP_X_=>125,_CLMN_CHR_MAP_Y_=>125,'Experience'=>123];
    $master=[_CLMN_ML_NAME_=>'Hero',_CLMN_ML_LVL_=>600,_CLMN_ML_EXP_=>1234,_CLMN_ML_POINT_=>1];if(defined('_CLMN_ML_NEXP_'))$master[_CLMN_ML_NEXP_]=2000;if(defined('_CLMN_ML_I4SP_'))$master[_CLMN_ML_I4SP_]=2;
    if(defined('_CLMN_CHR_CHARIDX_'))$char[_CLMN_CHR_CHARIDX_]='9223372036854770000';if(defined('_CLMN_ML_CHARIDX_'))$master[_CLMN_ML_CHARIDX_]='9223372036854770000';
    if(_TBL_MASTERLVL_===_TBL_CHR_)$char+=$master;$insert(_TBL_CHR_,$char);if(_TBL_MASTERLVL_!==_TBL_CHR_)$insert(_TBL_MASTERLVL_,$master);
    $insert(_TBL_MS_,[_CLMN_MS_MEMBID_=>'Player',_CLMN_CONNSTAT_=>0]);$insert(_TBL_AC_,[_CLMN_AC_ID_=>'Player','GameID10'=>'Hero',_CLMN_GAMEIDC_=>'Hero']);$insert(_TBL_GUILD_,[_CLMN_GUILD_MASTER_=>'Hero']);$insert(_TBL_GUILDMEMB_,[_CLMN_GUILDMEMB_CHAR_=>'Hero']);$insert(_TBL_MI_,[_CLMN_USERNM_=>'Player',_CLMN_MEMBID_=>1]);
    if(defined('_TBL_ENHANCE_')){$create(_TBL_ENHANCE_,[_CLMN_ENH_NAME_=>'varchar(10)',_CLMN_ENH_CHARIDX_=>'bigint',_CLMN_ENH_POINT_=>'int',_CLMN_ENH_SKILL_=>'varbinary(480)',_CLMN_ENH_PASSIVE_=>'varbinary(160)']);$insert(_TBL_ENHANCE_,[_CLMN_ENH_NAME_=>'Hero',_CLMN_ENH_CHARIDX_=>'9223372036854770000',_CLMN_ENH_POINT_=>77]);}
    $cfg=json_decode(file_get_contents($root.'/includes/config/characterpanel.json'),true);foreach($cfg['actions'] as &$action){$action['active']=true;$action['credit_cost']=0;$action['reward_credits']=0;$action['zen_cost']=0;}unset($action);$cfg['classchange']['allowed_classes']=[0,16];$cfg['rename_references']=[];
    $service=new CharacterPanel($fixture,$cfg,$custom['character_class'],['SQL_USE_2_DB'=>false]);$rid=static function(){return bin2hex(random_bytes(24));};
    $rows=$service->characters('Player');s21check($rows[0]['Name']==='Hero'&&(int)$rows[0]['ResetCount']===10,'S21 character query returns stable aliases');
    $service->execute('Player',1,'Hero','addstats',['Strength'=>'5'],$rid());s21check((int)$pdo->query('SELECT '.$id(_CLMN_CHR_STAT_STR_).' FROM '.$id(_TBL_CHR_))->fetchColumn()===23,'S21 stat allocations use correct columns');
    $request=$rid();$service->execute('Player',1,'Hero','reset',[],$request);s21denied(static function()use($service,$request){$service->execute('Player',1,'Hero','reset',[],$request);},'S21 operation replay is rejected');s21check((int)$pdo->query('SELECT '.$id(_CLMN_CHR_RSTS_).' FROM '.$id(_TBL_CHR_))->fetchColumn()===11,'S21 reset increments the actual reset column');
    $pdo->exec('UPDATE '.$id(_TBL_CHR_).' SET '.$id(_CLMN_CHR_LVL_).'=400');
    if(!defined('_TBL_ENHANCE_')){
        $service->execute('Player',1,'Hero','clearskilltree',[],$rid());$row=$pdo->query('SELECT * FROM '.$id(_TBL_MASTERLVL_))->fetch(PDO::FETCH_ASSOC);s21check((int)$row[_CLMN_ML_POINT_]===400&&(int)$row[_CLMN_ML_I4SP_]===200&&(int)$row[_CLMN_ML_EXP_]===1234,'IGCN same-table skill reset preserves master experience and divides third/fourth points');
        $editor=new WebEngine\Backend\Admin\PlayerEditor($pdo,[],[],[],$custom['character_class']);$cleanup=new ReflectionMethod($editor,'clearClassMasterProgress');$cleanup->setAccessible(true);$cleanup->invoke($editor,'Hero');s21check((int)$pdo->query('SELECT COUNT(*) FROM '.$id(_TBL_CHR_))->fetchColumn()===1,'IGCN administrator cleanup keeps Character row');s21check((int)$pdo->query('SELECT '.$id(_CLMN_ML_LVL_).' FROM '.$id(_TBL_CHR_))->fetchColumn()===0,'IGCN administrator cleanup clears mapped progression');
    }else{
        s21denied(static function()use($service,$rid){$service->execute('Player',1,'Hero','clearskilltree',[],$rid());},'MUDevs skill clearing waits for verified third/fourth point allocation');
        s21denied(static function()use($service,$rid){$service->execute('Player',1,'Hero','classchange',['new_class'=>'16'],$rid());},'MUDevs unverified equipment layout blocks class changes');
        $editor=new WebEngine\Backend\Admin\PlayerEditor($pdo,[],[],[],$custom['character_class']);$state=$editor->group('master','Player','Hero');s21check((int)$state['row'][_CLMN_ML_LVL_]===600,'MUDevs administrator master data uses CharacterIndex');
        s21check((int)$pdo->query('SELECT '.$id(_CLMN_ENH_POINT_).' FROM '.$id(_TBL_ENHANCE_))->fetchColumn()===77,'Ordinary MUDevs operations preserve fourth-tree points');
    }
    $service->execute('Player',1,'Hero','rename',['new_name'=>'Knight_1'],$rid());s21check($pdo->query('SELECT GameID10 FROM '.$id(_TBL_AC_))->fetchColumn()==='Knight_1','S21 rename updates actual account slots');s21check($pdo->query('SELECT '.$id(_CLMN_ML_NAME_).' FROM '.$id(_TBL_MASTERLVL_))->fetchColumn()==='Knight_1','S21 rename updates mapped master name');
    if(defined('_TBL_ENHANCE_'))s21check($pdo->query('SELECT '.$id(_CLMN_ENH_NAME_).' FROM '.$id(_TBL_ENHANCE_))->fetchColumn()==='Knight_1'&&$pdo->query('SELECT '.$id(_CLMN_ENH_CHARIDX_).' FROM '.$id(_TBL_ENHANCE_))->fetchColumn()==='9223372036854770000','MUDevs rename preserves enhancement-tree CharacterIndex');
    echo 'PASS: '.$checks.' '.$profile.' disposable SQL Server character checks.'.PHP_EOL;
}finally{
    if($created){if($fixture&&$fixture->db->inTransaction())$fixture->db->rollBack();$server->db->exec('ALTER DATABASE '.$id($database).' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');$server->db->exec('DROP DATABASE '.$id($database));echo 'Disposable database removed.'.PHP_EOL;}
}
