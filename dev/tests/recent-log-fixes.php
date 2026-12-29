<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Real wallet reader, synthetic database only. No installed configuration or SQL.
require_once dirname(__DIR__, 2).'/includes/classes/class.credits.php';
$checks=0;
function logFixCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function lang($key){return $key;}
class LogFixtureCredits extends CreditSystem {
    public function showConfigs($single=false) { return ['config_database'=>'MuOnline','config_table'=>'FixtureWallet','config_credits_col'=>'Coins','config_user_col'=>'AccountID']; }
}
class LogFixtureDatabase {
    public $ok=true,$error=null,$row=null,$reads=[];
    public function query_fetch_single($sql,$args){$this->reads[]=[$sql,$args];return $this->row;}
    public function query($sql,$args=[]){throw new RuntimeException('Wallet reads must not write or create account rows.');}
}
$database=new LogFixtureDatabase();
$reader=(new ReflectionClass(LogFixtureCredits::class))->newInstanceWithoutConstructor();
$reader->muonline=$reader->memuonline=$database;
foreach(['_configId'=>1,'_identifier'=>'Fixture'] as $key=>$value){$property=new ReflectionProperty(CreditSystem::class,$key);$property->setAccessible(true);$property->setValue($reader,$value);}
$previous=set_error_handler(static function($severity,$message){throw new RuntimeException('Unexpected PHP warning in synthetic reader.');});
try{
    foreach([null,false] as $empty){$database->row=$empty;logFixCheck($reader->getCredits()===0,'A successful empty wallet read returns zero.');}
    foreach([0,42] as $balance){$database->row=['Coins'=>$balance];logFixCheck($reader->getCredits()===$balance,'Existing wallet balances are unchanged.');}
    foreach([[false,null],[false,'Database failure'],[true,'Fetch failure']] as $failure){
        [$database->ok,$database->error]=$failure;$database->row=null;
        try{$reader->getCredits();throw new RuntimeException('Database failure must remain an error.');}
        catch(Exception $error){logFixCheck($error->getMessage()==='error_89','Connection, execution and fetch failures are not converted into empty wallets.');}
    }
    logFixCheck(count($database->reads)===7,'Each balance access executes exactly one read.');
    foreach($database->reads as $read)logFixCheck($read===['SELECT Coins FROM FixtureWallet WHERE AccountID = :identifier',['identifier'=>'Fixture']],'Configured destination and bound account identity are preserved.');
}finally{restore_error_handler();}
echo "PASS: $checks wallet error/empty-row checks. Fake database only.\n";
