<?php
/** Legacy read compatibility and S21 mutation gates; no database or configuration writes. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/includes/classes/class.character.php';
foreach(['_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'HeroName','_CLMN_CHR_ACCID_'=>'Owner','_CLMN_CHR_ZEN_'=>'Gold',
    '_CLMN_CHR_CHARIDX_'=>'HeroIndex','_TBL_MASTERLVL_'=>'HeroMaster','_CLMN_ML_NAME_'=>'HeroName','_CLMN_ML_CHARIDX_'=>'HeroIndex'] as $name=>$value)define($name,$value);
function check_value($value){return $value!==null&&$value!==false&&$value!=='';}
class Validator{public static function UsernameLength($value){return is_string($value)&&strlen($value)>=1&&strlen($value)<=10;}public static function AlphaNumeric($value){return is_string($value)&&preg_match('/^[A-Za-z0-9]+$/D',$value);}public static function UnsignedNumber($value){return is_scalar($value)&&preg_match('/^[0-9]+$/D',(string)$value);}}
class LegacyCharacterModes{public bool $allowed=false;public array $checks=[];public function supports($key){if($key==='master_progression')return true;$this->checks[]=$key;return $this->allowed;}}
class LegacyCharacterBackend{public $modes;public function serverModes(){return $this->modes;}}
$backend=new LegacyCharacterBackend();$backend->modes=new LegacyCharacterModes();function backend(){return $GLOBALS['backend'];}
class LegacyCharacterDatabase{
    public array $characters=[['HeroName'=>'Hero','Owner'=>'Player','HeroIndex'=>'9223372036854770000','Gold'=>100]];
    public array $master=[['HeroName'=>'Hero','HeroIndex'=>'10','Level'=>99],['HeroName'=>'FormerName','HeroIndex'=>'9223372036854770000','Level'=>600]];
    public array $queries=[],$writes=[];
    public function query_fetch($sql,$args){$this->queries[]=[$sql,$args];if(strpos($sql,'[Heroes]')!==false)return array_values(array_filter($this->characters,static function($row)use($args){return $row['HeroName']===$args[0];}));if(strpos($sql,'[HeroMaster]')!==false){if(strpos($sql,'[HeroIndex]')===false)throw new RuntimeException('Master lookup bypassed the stable index.');return array_values(array_filter($this->master,static function($row)use($args){return $row['HeroIndex']===$args[0];}));}throw new RuntimeException('Unhandled query.');}
    public function query($sql,$args){$this->writes[]=[$sql,$args];return true;}
}
$reflection=new ReflectionClass(Character::class);$character=$reflection->newInstanceWithoutConstructor();$db=new LegacyCharacterDatabase();$character->muonline=$db;
$checks=0;function legacyCharCheck(bool $pass,string $label):void{global $checks;if(!$pass)throw new RuntimeException('FAIL: '.$label);++$checks;}
legacyCharCheck($character->CharacterData('Hero')['Owner']==='Player','Mapped character data remains readable');
legacyCharCheck($character->CharacterExists('Hero')===true&&$character->CharacterBelongsToAccount('Hero','Player')===true,'Exists and ownership reads remain available on S21');
legacyCharCheck(!$character->CharacterBelongsToAccount('Hero','Other'),'Ownership checks deny another account');
legacyCharCheck($character->getMasterLevelInfo('Hero')['Level']===600,'Master read follows the bigint CharacterIndex and ignores orphaned same-name rows');
$masterQuery=end($db->queries);legacyCharCheck(strpos($masterQuery[0],'WHERE [HeroIndex] = ?')!==false&&$masterQuery[1]===['9223372036854770000'],'Master index is a bound parameter with full bigint precision');
$db->characters[]=['HeroName'=>'Hero','Owner'=>'Other','HeroIndex'=>'11','Gold'=>100];
legacyCharCheck($character->CharacterData('Hero')===null&&!$character->CharacterExists('Hero')&&!$character->CharacterBelongsToAccount('Hero','Player'),'Ambiguous character names fail all legacy identity reads');
$before=count($db->queries);legacyCharCheck($character->getMasterLevelInfo('Hero')===null&&count($db->queries)===$before+1,'Ambiguous names stop before a master lookup');array_pop($db->characters);
$db->master[]=$db->master[1];legacyCharCheck($character->getMasterLevelInfo('Hero')===null,'Ambiguous master identities fail closed');array_pop($db->master);
$before=count($db->queries);
foreach(['CharacterReset','CharacterResetStats','CharacterClearPK','CharacterUnstick','CharacterClearSkillTree','CharacterAddStats','DeductZEN'] as $method){
    try{$method==='DeductZEN'?$character->$method('Hero',1):$character->$method();throw new RuntimeException('Mutation gate failed: '.$method);}catch(DomainException $expected){legacyCharCheck(true,'S21 gate denies '.$method);}
}
foreach(['_moveCharacter','_resetMagicList'] as $method){$call=$reflection->getMethod($method);$call->setAccessible(true);try{$call->invoke($character,'Hero');throw new RuntimeException('Protected mutation gate failed.');}catch(DomainException $expected){legacyCharCheck(true,'S21 gate denies protected '.$method);}}
legacyCharCheck(count($db->queries)===$before&&$db->writes===[],'Unsupported mutations perform no SQL reads or writes');
legacyCharCheck(array_unique($backend->modes->checks)===['legacy_character_mutations'],'All mutation gates use the registered capability');
$backend->modes->allowed=true;legacyCharCheck($character->DeductZEN('Hero',1)===true&&count($db->writes)===1,'Legacy adapters retain their existing mutation behavior');
$pdo=new PDO('sqlite::memory:');$pdo->exec('CREATE TABLE [Heroes] ([HeroName] TEXT PRIMARY KEY, [Gold] INTEGER)');$pdo->exec("INSERT INTO [Heroes] VALUES ('Hero', 500)");
$character->muonline=$pdo;
$txMethod=$reflection->getMethod('_executeTransactionalMutation');$txMethod->setAccessible(true);
try{
    $txMethod->invoke($character, static function() use ($pdo) {
        $pdo->exec("UPDATE [Heroes] SET [Gold] = 100 WHERE [HeroName] = 'Hero'");
        throw new RuntimeException('Simulated credit subtraction failure');
    });
    throw new RuntimeException('Expected rollback exception.');
}catch(RuntimeException $expected){
    legacyCharCheck((int)$pdo->query("SELECT [Gold] FROM [Heroes] WHERE [HeroName] = 'Hero'")->fetchColumn()===500,'Atomic transaction wrapper rolls back character updates when a subsequent step fails');
}
echo 'PASS: '.$checks.' legacy character read and S21 mutation-gate checks. No live writes.'.PHP_EOL;
