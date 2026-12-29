<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Native layouts and SQL text/nullability variants. Memory only; no installed bootstrap. */
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
$mode=$argv[1]??'spk';
if(!in_array($mode,['xteam','igcn','custom','spk','igcn-s21','mudevs-s21'],true))throw new RuntimeException('Unknown fixture adapter.');
if(isset($argv[2])&&$argv[2]!=='aliases')throw new RuntimeException('Unknown fixture variant.');
$aliases=($argv[2]??'')==='aliases';
if($aliases)for($slot=1;$slot<=5;$slot++){
    define('_CLMN_AC_GAMEID_'.$slot.'_','SlotName'.$slot);
    if($mode==='mudevs-s21')define('_CLMN_AC_CHARIDX_'.$slot.'_','NativeSlotIndex'.$slot);
}
require $root.'/includes/config/'.$mode.'.tables.php';
require $root.'/dev/fixtures/service-database.php';

use WebEngine\Backend\Character\Market;
use WebEngine\Backend\Commerce\CreditCurrencies;

function mpSlot(int $slot,bool $mixedCase=false):string{return defined('_CLMN_AC_GAMEID_'.$slot.'_')?(string)constant('_CLMN_AC_GAMEID_'.$slot.'_'):($mixedCase?'gameid':'GameID').$slot;}
function mpIndex(int $slot):string{return defined('_CLMN_AC_CHARIDX_'.$slot.'_')?(string)constant('_CLMN_AC_CHARIDX_'.$slot.'_'):'CharacterIndex_'.$slot;}

/** Enforces text padding and NOT NULL slots while retaining the reviewed owning fixture. */
final class MarketProfileDatabaseFixture
{
    public $db;
    public array $data,$schema,$columnDefaults;
    public bool $nullable=true,$padded=false;
    public ?string $failWrite=null,$ignoreWrite=null;
    private ServiceDatabaseFixture $memory;
    public function __construct(int $slots,bool $nullable=true,bool $padded=false,bool $mixedCase=false)
    {
        $this->memory=new ServiceDatabaseFixture();$this->db=$this;
        $this->data=&$this->memory->data;$this->schema=&$this->memory->schema;
        $this->columnDefaults=&$this->memory->columnDefaults;
        $this->failWrite=&$this->memory->failWrite;$this->ignoreWrite=&$this->memory->ignoreWrite;
        $this->nullable=$nullable;$this->padded=$padded;
        if(_TBL_MASTERLVL_!==_TBL_CHR_){
            $this->data[_TBL_MASTERLVL_]=[];
            $this->schema[_TBL_MASTERLVL_]=[_CLMN_ML_NAME_=>'varchar','AccountID'=>'varchar',_CLMN_ML_LVL_=>'int',_CLMN_ML_POINT_=>'int',_CLMN_ML_EXP_=>'bigint',_CLMN_ML_SKILL_=>'varbinary'];
            if(defined('_CLMN_ML_CHARIDX_'))$this->schema[_TBL_MASTERLVL_][_CLMN_ML_CHARIDX_]='bigint';
        }
        foreach(array_keys($this->schema[_TBL_AC_]) as $column)if(preg_match('/^(?:GameID[0-9]+|CharacterIndex_[0-9]+|SlotName[0-9]+|NativeSlotIndex[0-9]+)$/D',$column))unset($this->schema[_TBL_AC_][$column]);
        foreach($this->data[_TBL_AC_] as $i=>&$row){
            foreach(array_keys($row) as $column)if(preg_match('/^(?:GameID[0-9]+|CharacterIndex_[0-9]+|SlotName[0-9]+|NativeSlotIndex[0-9]+)$/D',$column))unset($row[$column]);
            for($slot=1;$slot<=$slots;$slot++){
                $column=mpSlot($slot,$mixedCase);
                $name=$i===0&&$slot===$slots?'Hero':($i===1&&$slot===1?'OtherHero':'');
                $row[$column]=$name!==''?($padded?str_pad($name,10):$name):($nullable?null:'');
                $this->schema[_TBL_AC_][$column]=$padded?'char':'varchar';
                if(defined('_CLMN_CHR_CHARIDX_')){
                    $row[mpIndex($slot)]=$i===0&&$slot===$slots?$this->data[_TBL_CHR_][0][_CLMN_CHR_CHARIDX_]:($i===1&&$slot===1?'42':-1);
                    $this->schema[_TBL_AC_][mpIndex($slot)]='bigint';
                    $this->columnDefaults[_TBL_AC_][mpIndex($slot)]='((-1))';
                }
            }
            if($padded)$row[_CLMN_GAMEIDC_]=str_pad((string)$row[_CLMN_GAMEIDC_],10);
        }unset($row);
        if($padded)$this->schema[_TBL_AC_][_CLMN_GAMEIDC_]='char';
    }
    public function inTransaction():bool{return $this->memory->inTransaction();}
    public function beginTransaction():bool{return $this->memory->beginTransaction();}
    public function commit():bool{return $this->memory->commit();}
    public function rollBack():bool{return $this->memory->rollBack();}
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->fetchAllOrFail($sql,$args)[0]??null;}
    public function fetchAllOrFail(string $sql,array $args=[]):array
    {
        $rows=$this->memory->fetchAllOrFail($sql,$args);
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false&&$args[0]===_TBL_AC_)
            foreach($rows as &$row)if($this->nameSlot($row['COLUMN_NAME']))$row['IS_NULLABLE']=$this->nullable?'YES':'NO';
        unset($row);return $rows;
    }
    private function nameSlot(string $column):bool
    {
        if(preg_match('/^GameID(?:[0-9]+|C)$/Di',$column)||$column===_CLMN_GAMEIDC_)return true;
        for($slot=1;$slot<=32;$slot++)if(defined('_CLMN_AC_GAMEID_'.$slot.'_')&&$column===(string)constant('_CLMN_AC_GAMEID_'.$slot.'_'))return true;
        return false;
    }
    public function executeOrFail(string $sql,array $args=[]):void
    {
        if(strpos($sql,'UPDATE ')===0&&strpos($sql,'['._TBL_AC_.'] SET ')!==false){
            if(!preg_match('/ SET (.*?) WHERE /',$sql,$match))throw new RuntimeException('Fixture slot update is unavailable.');
            foreach(explode(',',$match[1]) as $i=>$set){
                if(!preg_match('/^\[([^\]]+)\]=\?$/',$set,$column))throw new RuntimeException('Fixture slot assignment is unavailable.');
                if(!$this->nullable&&$this->nameSlot($column[1])&&$args[$i]===null)throw new RuntimeException('SQL NOT NULL slot rejected NULL.');
                if($this->padded&&$args[$i]!==null&&($this->schema[_TBL_AC_][$column[1]]??'')==='char')$args[$i]=str_pad((string)$args[$i],10);
            }
        }
        $this->memory->executeOrFail($sql,$args);
    }
}
$checks=0;
function mpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;}
function mpMarket(MarketProfileDatabaseFixture $db):Market
{
    return new Market($db,new CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts']),['active'=>1,'credit_config'=>'credit:1','comission'=>1,'comission_porc'=>5,'precio_min'=>100]);
}
function mpReject(MarketProfileDatabaseFixture $db,callable $operation,string $label):void
{
    $before=serialize($db->data);
    try{$operation();}catch(Throwable $expected){
        mpCheck(($expected instanceof DomainException||($expected instanceof RuntimeException&&strpos($expected->getMessage(),'Unhandled')!==0))&&serialize($db->data)===$before&&!$db->inTransaction(),$label.' leaves ownership, wallets, slots and ledger unchanged');return;
    }
    throw new RuntimeException('FAIL: '.$label.' was accepted.');
}
$nativeSlots=5;for($slot=1;$slot<=32;$slot++)if(defined('_CLMN_AC_GAMEID_'.$slot.'_'))$nativeSlots=max($nativeSlots,$slot);
foreach(array_unique([$nativeSlots,10,20]) as $slots){
    $db=new MarketProfileDatabaseFixture($slots);$market=mpMarket($db);
    $id=$market->listCharacter('Seller','Hero',101,bin2hex(random_bytes(24)));$market->buy('Buyer',$id,true);
    mpCheck($db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]==='Buyer'&&$db->data[_TBL_CHR_][0]['CtlCode']===0,'Mapped ownership transfer across '.$slots.' slots.');
    mpCheck($db->data[_TBL_AC_][0][mpSlot($slots)]===null&&$db->data[_TBL_AC_][1][mpSlot(2)]==='Hero','Mapped seller slot '.$slots.' and first available buyer slot transfer.');
    mpCheck($db->data['Wallet'][0]['Balance']===196&&$db->data['Wallet'][1]['Balance']===899,'Saved 5 percent commission retains integer rounding across '.$slots.' slots.');
    if(defined('_CLMN_CHR_CHARIDX_'))mpCheck($db->data[_TBL_AC_][0][mpIndex($slots)]===-1&&$db->data[_TBL_AC_][1][mpIndex(2)]==='9223372036854770000','Native bigint indices transfer with their slots and clear to the mapped negative-one default.');
}
foreach([[true,true,false],[false,false,false],[false,true,false]] as $variant){
    [$nullable,$padded,$mixedCase]=$variant;$db=new MarketProfileDatabaseFixture($nativeSlots,$nullable,$padded,$mixedCase);$market=mpMarket($db);
    $id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));$market->buy('Buyer',$id,true);
    mpCheck(trim((string)$db->data[_TBL_AC_][0][mpSlot($nativeSlots,$mixedCase)])===''&&trim((string)$db->data[_TBL_AC_][1][mpSlot(2,$mixedCase)])==='Hero','Nullable '.(int)$nullable.', padded '.(int)$padded.', mixed-case '.(int)$mixedCase.' slot transfer.');
    mpCheck(trim((string)$db->data[_TBL_AC_][0][_CLMN_GAMEIDC_])===''&&trim((string)$db->data[_TBL_AC_][1][_CLMN_GAMEIDC_])==='OtherHero','Selected-character clearing respects slot storage and preserves buyer selection.');
    if(!$nullable)mpCheck($db->data[_TBL_AC_][0][mpSlot($nativeSlots,$mixedCase)]!==null&&$db->data[_TBL_AC_][0][_CLMN_GAMEIDC_]!==null,'NOT NULL names and selected-character columns clear to empty text.');
}
$db=new MarketProfileDatabaseFixture(20);$actual='gAmEiD20';
foreach($db->data[_TBL_AC_] as &$row){$row[$actual]=$row['GameID20'];unset($row['GameID20']);}unset($row);
$db->schema[_TBL_AC_][$actual]=$db->schema[_TBL_AC_]['GameID20'];unset($db->schema[_TBL_AC_]['GameID20']);
$market=mpMarket($db);$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));$market->buy('Buyer',$id,true);
mpCheck($db->data[_TBL_AC_][0][$actual]===null&&$db->data[_TBL_AC_][1][mpSlot(2)]==='Hero','Metadata discovers mixed-case extended slots beyond registered defaults.');
foreach(['full','duplicate-name','duplicate-number','numeric-slot','guild-metadata','missing-selection','account-blocked','missing-status'] as $scenario){
    $db=new MarketProfileDatabaseFixture($nativeSlots);$market=mpMarket($db);
    if($scenario==='duplicate-name')$db->data[_TBL_AC_][0][mpSlot(1)]='Hero';
    if($scenario==='duplicate-number'){$db->schema[_TBL_AC_]['GameID5']='varchar';$db->schema[_TBL_AC_]['GAMEID5']='varchar';$db->data[_TBL_AC_][0]['GAMEID5']='Hero';}
    if($scenario==='numeric-slot')$db->schema[_TBL_AC_][mpSlot(5)]='int';
    if($scenario==='guild-metadata')$db->schema[_TBL_GUILDMEMB_]=[];
    if($scenario==='missing-selection')unset($db->schema[_TBL_AC_][_CLMN_GAMEIDC_]);
    if(in_array($scenario,['duplicate-name','duplicate-number','numeric-slot','guild-metadata','missing-selection'],true)){
        mpReject($db,static function()use($market):void{$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));},$scenario);continue;
    }
    $id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));
    if($scenario==='full')for($slot=2;$slot<=$nativeSlots;$slot++){$db->data[_TBL_AC_][1][mpSlot($slot)]='Occupied';if(defined('_CLMN_CHR_CHARIDX_'))$db->data[_TBL_AC_][1][mpIndex($slot)]='99';}
    if($scenario==='account-blocked')$db->data[_TBL_MI_][1][_CLMN_BLOCCODE_]=1;
    if($scenario==='missing-status')$db->data[_TBL_MS_]=[];
    mpReject($db,static function()use($market,$id):void{$market->buy('Buyer',$id,true);},$scenario);
}
$db=new MarketProfileDatabaseFixture($nativeSlots);$actual=strtolower(_CLMN_GAMEIDC_);
foreach($db->data[_TBL_AC_] as &$row){$row[$actual]=$row[_CLMN_GAMEIDC_];unset($row[_CLMN_GAMEIDC_]);}unset($row);
$db->schema[_TBL_AC_][$actual]=$db->schema[_TBL_AC_][_CLMN_GAMEIDC_];unset($db->schema[_TBL_AC_][_CLMN_GAMEIDC_]);
$market=mpMarket($db);$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));$market->buy('Buyer',$id,true);
mpCheck($db->data[_TBL_AC_][0][$actual]===null&&$db->data[_TBL_AC_][1][$actual]==='OtherHero','Selected-character metadata preserves case-insensitive mapping and buyer selection.');
if($aliases){
    $db=new MarketProfileDatabaseFixture($nativeSlots);unset($db->schema[_TBL_AC_][mpSlot(1)]);$market=mpMarket($db);
    mpReject($db,static function()use($market):void{$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));},'Missing configured slot alias');
}
if(defined('_CLMN_CHR_CHARIDX_')){
    foreach(['zero-default','legacy-no-default'] as $scenario){
        $db=new MarketProfileDatabaseFixture($nativeSlots);
        foreach($db->data[_TBL_AC_] as &$row)for($slot=1;$slot<=$nativeSlots;$slot++)if($row[mpIndex($slot)]===-1)$row[mpIndex($slot)]=0;unset($row);
        for($slot=1;$slot<=$nativeSlots;$slot++){
            if($scenario==='zero-default')$db->columnDefaults[_TBL_AC_][mpIndex($slot)]='((0))';
            else unset($db->columnDefaults[_TBL_AC_][mpIndex($slot)]);
        }
        $market=mpMarket($db);$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));$market->buy('Buyer',$id,true);
        mpCheck($db->data[_TBL_AC_][0][mpIndex($nativeSlots)]===0&&$db->data[_TBL_AC_][1][mpIndex(2)]==='9223372036854770000','Indexed '.$scenario.' variant retains its empty-slot convention.');
    }
    $db=new MarketProfileDatabaseFixture($nativeSlots);
    for($slot=2;$slot<=$nativeSlots;$slot++)$db->data[_TBL_AC_][1][mpIndex($slot)]='-2';
    $market=mpMarket($db);$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));
    mpReject($db,static function()use($market,$id):void{$market->buy('Buyer',$id,true);},'Unknown negative native indices are occupied');
}
if(_TBL_MASTERLVL_!==_TBL_CHR_)foreach(['owned','unassigned','absent','conflict','duplicate','silent-master','failed-master','missing-owner-column'] as $scenario){
    $db=new MarketProfileDatabaseFixture($nativeSlots);
    $owner=defined('_CLMN_ML_ACCID_')?(string)constant('_CLMN_ML_ACCID_'):'AccountID';
    $row=[_CLMN_ML_NAME_=>'Hero',$owner=>$scenario==='unassigned'?null:($scenario==='conflict'?'Other':'Seller'),_CLMN_ML_LVL_=>500,_CLMN_ML_POINT_=>47,_CLMN_ML_EXP_=>'9223372036854000000',_CLMN_ML_SKILL_=>str_repeat("\xA5",360)];
    if(defined('_CLMN_ML_CHARIDX_'))$row[_CLMN_ML_CHARIDX_]=$db->data[_TBL_CHR_][0][_CLMN_CHR_CHARIDX_];
    if($scenario!=='absent')$db->data[_TBL_MASTERLVL_]=$scenario==='duplicate'?[$row,$row]:[$row];
    $market=mpMarket($db);$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));
    if($scenario==='silent-master')$db->ignoreWrite='['._TBL_MASTERLVL_.'] SET';
    if($scenario==='failed-master')$db->failWrite='['._TBL_MASTERLVL_.'] SET';
    if($scenario==='missing-owner-column'){
        if(!defined('_CLMN_ML_ACCID_'))continue;
        unset($db->schema[_TBL_MASTERLVL_][$owner]);$market=mpMarket($db);
    }
    if(in_array($scenario,['owned','unassigned','absent'],true)){
        $market->buy('Buyer',$id,true);
        if($scenario==='absent')mpCheck(!$db->data[_TBL_MASTERLVL_],'Sale does not create absent master progression.');
        else{
            $saved=$db->data[_TBL_MASTERLVL_][0];mpCheck($saved[$owner]==='Buyer','Existing '.$scenario.' master sidecar follows character owner.');
            unset($saved[$owner],$row[$owner]);mpCheck($saved===$row,'Master level, points, bigint experience, skill bytes and identity remain unchanged.');
        }
    }else mpReject($db,static function()use($market,$id):void{$market->buy('Buyer',$id,true);},'Master '.$scenario);
}
echo 'PASS: '.$checks.' '.$mode.($aliases?' aliases':'').' native character-market profile checks. In-memory connections only.'.PHP_EOL;
