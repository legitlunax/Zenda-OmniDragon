<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicit integrated-driver check. Every write is to this connection's #temporary tables. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/classes/class.database.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Lottery\SqlRepository;
use WebEngine\Backend\Lottery\ConfiguredRewards;
use WebEngine\Backend\Lottery\Service;
$checks=0;
function lottoSqlCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function lottoSqlReject(callable $work,string $label):void{try{$work();}catch(DomainException $error){lottoSqlCheck(true,$label);return;}throw new RuntimeException('Accepted: '.$label);}
function check_value($value){return $value!==null&&$value!=='';}
$configuration=new Repository($root.'/includes/config');$settings=$configuration->legacy();
function backend(){return new class{public function config(){return $this;}public function legacy(){return $GLOBALS['settings'];}};}
$connection=(new ConnectionProvider($configuration))->get('MuOnline');
$tempDir=$root.'/dev/tests/runtime-lottery-sql-'.bin2hex(random_bytes(6));mkdir($tempDir,0700);
define('__PATH_CONFIGS__',$tempDir.'/');define('WEBENGINE_DATABASE_ERRORLOG',$tempDir.'/database.log');
$vip=['vip_database'=>'MuOnline','vip_table'=>'VipTest','vip_id_col'=>'AccountID','vip_level_col'=>'Rank','vip_expire_col'=>'Until','vip_user_id'=>'username'];
$shop=$vip+['vips'=>[['level'=>1,'name'=>'Bronze','price'=>10,'days'=>30],['level'=>2,'name'=>'Gold','price'=>20,'days'=>30]]];
final class LotterySqlSandbox
{
    public $db;
    private $connection;
    private array $map,$names;
    public bool $failAudit=false;
    public function __construct($connection,array $settings){
        $this->connection=$connection;$this->db=$connection->db;$this->map=[];
        $this->names=['MEMB_INFO'=>'#LottoAccounts','MEMB_STAT'=>'#LottoStatus','Character'=>'#LottoCharacters','VipTest'=>'#LottoVip','TestCash'=>'#LottoCash','TestCharacters'=>'#LottoCharPoints','TestEmail'=>'#LottoEmail','TestId'=>'#LottoId','ZendaWeb_CREDITS_CONFIG'=>'#LottoCredits','ZendaWeb_CREDITS_LOGS'=>'#LottoCreditLogs'];
        $wallet=new CreditCurrencies($connection,$settings);
        foreach($this->names as $table=>$temporary)foreach(['MuOnline','Me_MuOnline','ZendaWeb'] as $logical)$this->map[$wallet->qualifiedTable($logical,$table)]=$temporary;
    }
    private function rewrite(string $sql,array $args):array
    {
        if(stripos($sql,'FROM INFORMATION_SCHEMA.COLUMNS')!==false)return ['',[]];
        if(strpos($sql,'SELECT c.name AS [name]')===0){
            $target=$this->names[$args[1]??'']??null;if($target===null)throw new RuntimeException('Unknown temporary metadata target.');
            return ["SELECT c.name AS [name],t.name AS [type],c.precision AS [precision],c.scale AS [scale],c.is_computed AS computed,c.is_identity AS identity_col,c.is_nullable AS nullable,c.default_object_id AS default_id FROM tempdb.sys.columns c JOIN tempdb.sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=OBJECT_ID('tempdb..".$target."')",[]];
        }
        $sql=strtr($sql,$this->map);
        foreach($args as &$arg)if(is_string($arg)&&isset($this->map[$arg]))$arg='tempdb..'.$this->map[$arg];unset($arg);
        if(preg_match('/\[[^\]]+\]\.\[dbo\]/i',$sql))throw new RuntimeException('Unmapped installed database target.');
        preg_match_all('/\b(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|DROP\s+TABLE|CREATE\s+TABLE)\s+([^\s(;]+)/i',$sql,$targets);
        foreach($targets[1] as $target)if(!preg_match('/^#Lotto[A-Za-z]+$/D',$target))throw new RuntimeException('Write outside temporary tables.');
        if($this->failAudit&&strpos($sql,'INSERT INTO #LottoAudit')!==false)throw new RuntimeException('Injected claim audit failure.');
        return [$sql,$args];
    }
    public function fetchAllOrFail(string $sql,array $args=[]):array{
        [$sql,$args]=$this->rewrite($sql,$args);
        if(strpos($sql,'FROM tempdb.sys.columns')!==false){
            $statement=$this->db->prepare($sql);
            if(!$statement||!$statement->execute($args)){
                $info=$statement?$statement->errorInfo():$this->db->errorInfo();$detail='';
                if(preg_match('/(?:Incorrect syntax near|Invalid column name|Invalid object name)[^\r\n.]*/',(string)($info[2]??''),$match))$detail=$match[0];
                throw new RuntimeException('Temporary metadata SQL failure: '.($info[0]??'unknown').' '.(int)($info[1]??0).' '.$detail);
            }
            try{return $statement->fetchAll(PDO::FETCH_ASSOC);}finally{$statement->closeCursor();}
        }
        return $sql===''?[]:$this->connection->fetchAllOrFail($sql,$args);
    }
    public function fetchOneOrFail(string $sql,array $args=[]):?array{
        [$sql,$args]=$this->rewrite($sql,$args);$row=$this->connection->fetchOneOrFail($sql,$args);
        if(isset($row['prizes'])){json_decode($row['prizes'],true);if(json_last_error()!==JSON_ERROR_NONE){preg_match('/[\x00-\x1f]/',$row['prizes'],$bad,PREG_OFFSET_CAPTURE);throw new RuntimeException('Temporary JSON fetch: bytes='.strlen($row['prizes']).', first control offset='.($bad[0][1]??-1).', byte='.ord($bad[0][0]??' ').', tail='.bin2hex(substr($row['prizes'],-12)));}}
        return $row;
    }
    public function executeOrFail(string $sql,array $args=[]):void{[$sql,$args]=$this->rewrite($sql,$args);$this->connection->executeOrFail($sql,$args);}
    public function query(string $sql,array $args=[]){[$sql,$args]=$this->rewrite($sql,$args);return $this->connection->query($sql,$args);}
    public function transaction(callable $work){return $this->connection->transaction($work);}
}
$tables=['lotteries'=>'#LottoDraws','entries'=>'#LottoEntries','awards'=>'#LottoAwards','audit'=>'#LottoAudit'];
$migration=file_get_contents($root.'/dev/sql/14 - WEBENGINE LOTTERY.sql');
foreach(['ZendaWeb_LOTTERIES'=>'#LottoDraws','ZendaWeb_LOTTERY_ENTRIES'=>'#LottoEntries','ZendaWeb_LOTTERY_AWARDS'=>'#LottoAwards','ZendaWeb_LOTTERY_AUDIT'=>'#LottoAudit'] as $name=>$temporary){
    $migration=str_replace("'dbo.$name'","'tempdb..$temporary'",$migration);$migration=str_replace('dbo.'.$name,$temporary,$migration);
}
if(preg_match('/\bdbo\s*\.|\b(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|MERGE|TRUNCATE|DROP\s+TABLE)\b/i',$migration))throw new RuntimeException('Unsafe temporary migration.');
$created=[];
try{
    foreach([
        '#LottoAccounts'=>'(memb_guid int PRIMARY KEY,memb___id varchar(10) UNIQUE,mail_addr varchar(100),bloc_code int NOT NULL)',
        '#LottoStatus'=>'(memb___id varchar(10) PRIMARY KEY,ConnectStat int NOT NULL)',
        '#LottoCharacters'=>'(Name varchar(10) PRIMARY KEY,AccountID varchar(10),cLevel int,ResetCount int,MasterResetCount int,CtlCode int)',
        '#LottoVip'=>"(AccountID varchar(10) PRIMARY KEY,Rank int NOT NULL DEFAULT 0,Until datetime NOT NULL DEFAULT '19000101')",
        '#LottoCash'=>'(AccountID varchar(10) PRIMARY KEY,WCoinC int NOT NULL DEFAULT 0,WCoinP int NOT NULL DEFAULT 0,GoblinPoint int NOT NULL DEFAULT 0,HuntPoints int NOT NULL DEFAULT 0)',
        '#LottoCharPoints'=>'(Name varchar(10) PRIMARY KEY,Points int NOT NULL DEFAULT 0)',
        '#LottoEmail'=>'(Email varchar(100) PRIMARY KEY,Points int NOT NULL DEFAULT 0)',
        '#LottoId'=>'(UserID int PRIMARY KEY,Points int NOT NULL DEFAULT 0)',
        '#LottoCredits'=>'(config_id int PRIMARY KEY,config_title varchar(80),config_database varchar(20),config_table varchar(80),config_user_col varchar(80),config_user_col_id varchar(20),config_credits_col varchar(80),config_checkonline int)',
        '#LottoCreditLogs'=>'(log_config varchar(80),log_identifier varchar(320),log_credits int,log_transaction varchar(20),log_date bigint,log_inadmincp int,log_module varchar(50),log_ip varchar(50))'
    ] as $table=>$ddl){if($connection->db->exec('CREATE TABLE '.$table.' '.$ddl)===false)throw new RuntimeException('Temporary schema creation failed.');$created[]=$table;}
    if($connection->db->exec($migration)===false)throw new RuntimeException('Temporary lottery migration failed.');$created=array_merge($created,array_values($tables));
    if($connection->db->exec($migration)===false)throw new RuntimeException('Temporary migration repeat failed.');
    lottoSqlCheck(true,'Actual lottery migration is repeatable on temporary tables');
    $sandbox=new LotterySqlSandbox($connection,$settings);$wallet=new CreditCurrencies($sandbox,$settings);$repository=new SqlRepository($sandbox,$wallet,$tables);$gateway=new ConfiguredRewards($sandbox,$wallet,$vip,$shop);$service=new Service($repository,$gateway);
    for($i=1;$i<=3;++$i){$sandbox->executeOrFail('INSERT INTO #LottoAccounts VALUES (?,?,?,?)',[$i,'Lotto'.$i,'lotto'.$i.'@example.invalid',0]);$sandbox->executeOrFail('INSERT INTO #LottoStatus VALUES (?,?)',['Lotto'.$i,0]);$sandbox->executeOrFail('INSERT INTO #LottoCharacters VALUES (?,?,?,?,?,?)',['Hero'.$i,'Lotto'.$i,400,10,1,0]);}
    foreach(['WCoinC','WCoinP','GoblinPoint','HuntPoints'] as $i=>$column)$sandbox->executeOrFail('INSERT INTO #LottoCredits VALUES (?,?,?,?,?,?,?,?)',[$i+1,$column,'MuOnline','TestCash','AccountID','username',$column,0]);
    foreach([[5,'Character Points','MuOnline','TestCharacters','Name','character'],[6,'Email Points','Me_MuOnline','TestEmail','Email','email'],[7,'ID Points','Me_MuOnline','TestId','UserID','userid']] as $row)$sandbox->executeOrFail('INSERT INTO #LottoCredits VALUES (?,?,?,?,?,?,?,?)',array_merge($row,['Points',0]));
    lottoSqlCheck($service->installed()&&count($service->choices())===7,'SQL repository and configured account/character currencies resolve');
    $rewards=[];for($i=1;$i<=7;++$i)$rewards[]=['type'=>'currency','reference'=>'credit:'.$i,'amount'=>$i*10];$rewards[]=['type'=>'vip','level'=>1,'days'=>7];
    $input=['title'=>'Sorteo español · João 🎁','description'=>str_repeat('Descripción ç. ',80),'admin_message'=>'Hello {account}','min_level'=>100,'min_resets'=>1,'min_grand_resets'=>0,'max_participants'=>3,'end_mode'=>'manual','claim_hours'=>24,'prizes'=>[['label'=>'Prêmio combinado','winners'=>3,'rewards'=>$rewards]]];
    $id=$service->save(null,'TestStaff',$input);lottoSqlCheck($id>0,'Creation works through the actual PDO driver with a unique correlation key');
    lottoSqlCheck($service->find($id)['title']===$input['title']&&$service->find($id)['description']===trim($input['description']),'Unicode title and long description persist without corruption');
    for($i=1;$i<=3;++$i)$service->join($id,'Lotto'.$i,$i);
    lottoSqlCheck($service->catalog()['total']===1&&$service->catalog()['rows'][0]['participant_count']===3,'SQL administrator catalog prepares counts and decoded text');
    $view=$service->playerView('Lotto1',1);lottoSqlCheck($view['visible']&&$view['lotteries'][0]['joined'],'SQL MyAccount view prepares participation status');
    lottoSqlReject(static function()use($service,$id){$service->join($id,'Lotto1',1);},'Duplicate participation is rejected');
    // Database uniqueness remains effective even if an application caller bypasses the service.
    $before=count($repository->entries($id));try{$sandbox->executeOrFail('INSERT INTO #LottoEntries VALUES (?,?,?,?)',[$id,'Lotto1',null,time()]);throw new LogicException('Duplicate SQL insert accepted.');}catch(RuntimeException $error){}
    lottoSqlCheck(count($repository->entries($id))===$before,'SQL unique participant constraint');
    lottoSqlCheck($service->end($id,'TestStaff')===3&&$service->end($id,'TestStaff')===0,'Distinct winner draw and repeated ending');
    $awards=$repository->awards('Lotto1');$award=(int)$awards[0]['id'];
    lottoSqlReject(static function()use($service,$award){$service->claim($award,'Lotto2',2,'Hero2');},'Claim ownership is enforced');
    lottoSqlReject(static function()use($service,$award){$service->claim($award,'Lotto1',1,'Hero2');},'Reward character must be owned');
    lottoSqlCheck(!$sandbox->fetchOneOrFail('SELECT * FROM #LottoCash WHERE AccountID=?',['Lotto1']),'Foreign-character claim leaves wallet untouched');
    $sandbox->failAudit=true;
    try{$service->claim($award,'Lotto1',1,'Hero1');throw new LogicException('Audit fault ignored.');}catch(RuntimeException $error){}
    $sandbox->failAudit=false;
    foreach(['#LottoCash','#LottoVip','#LottoCharPoints','#LottoEmail','#LottoId','#LottoCreditLogs'] as $table)lottoSqlCheck((int)$sandbox->fetchOneOrFail('SELECT COUNT(*) AS total FROM '.$table)['total']===0,'Rollback clears '.$table);
    lottoSqlCheck($repository->award($award,'Lotto1')['claimed_at']===null,'Claim marker rolls back with all rewards');
    lottoSqlCheck($service->claim($award,'Lotto1',1,'Hero1'),'Combined prize delivered');
    $cash=$sandbox->fetchOneOrFail('SELECT * FROM #LottoCash WHERE AccountID=?',['Lotto1']);foreach(['WCoinC'=>10,'WCoinP'=>20,'GoblinPoint'=>30,'HuntPoints'=>40] as $column=>$amount)lottoSqlCheck((int)$cash[$column]===$amount,'Configured '.$column.' credited correctly');
    foreach(['#LottoCharPoints'=>50,'#LottoEmail'=>60,'#LottoId'=>70] as $table=>$amount)lottoSqlCheck((int)$sandbox->fetchOneOrFail('SELECT Points FROM '.$table)['Points']===$amount,'Configured owner mapping '.$table);
    $membership=$sandbox->fetchOneOrFail('SELECT Rank,Until FROM #LottoVip WHERE AccountID=?',['Lotto1']);lottoSqlCheck((int)$membership['Rank']===1&&strtotime($membership['Until'])>=time()+7*86400-5,'Existing VIP store delivers tier and duration');
    lottoSqlCheck(!$service->claim($award,'Lotto1',1,'Hero1')&&(int)$sandbox->fetchOneOrFail('SELECT COUNT(*) AS total FROM #LottoCreditLogs')['total']===7,'Repeated claim does not deliver rewards or duplicate wallet logs');
    $other=$repository->awards('Lotto2')[0];$sandbox->executeOrFail('UPDATE #LottoStatus SET ConnectStat=1 WHERE memb___id=?',['Lotto2']);lottoSqlReject(static function()use($service,$other){$service->claim((int)$other['id'],'Lotto2',2,'Hero2');},'Online account cannot claim');$sandbox->executeOrFail('UPDATE #LottoStatus SET ConnectStat=0 WHERE memb___id=?',['Lotto2']);
    $sandbox->executeOrFail('UPDATE #LottoAwards SET expires_at=? WHERE id=?',[$repository->now(),$other['id']]);lottoSqlReject(static function()use($service,$other){$service->claim((int)$other['id'],'Lotto2',2,'Hero2');},'Database-time expired award cannot claim');
    $last=$repository->awards('Lotto3')[0];$sandbox->executeOrFail('UPDATE #LottoCredits SET config_credits_col=? WHERE config_id=?',['WCoinP',1]);lottoSqlReject(static function()use($service,$last){$service->claim((int)$last['id'],'Lotto3',3,'Hero3');},'Saved currency destination resists remapping');
    $service->setWinnerMessage($id,(int)$last['id'],'Lotto3','TestStaff','Private winner message');lottoSqlCheck($repository->award((int)$last['id'],'Lotto3')['admin_message']==='Private winner message','Personal administrator message persists');
    $service->delete($id,'TestStaff');lottoSqlCheck(count($service->history($id)['awards'])===3&&$service->find($id)['deleted_at']!==null,'Soft deletion preserves SQL winners and audit');
    $auto=$input;$auto['end_mode']='automatic';$auto['duration']=1;$auto['duration_unit']='hours';$autoId=$service->save(null,'TestStaff',$auto);$sandbox->executeOrFail('UPDATE #LottoDraws SET ends_at=? WHERE id=?',[$repository->now(),$autoId]);lottoSqlCheck($service->endDue()===1&&$service->find($autoId)['state']==='ended','Automatic ending uses database UTC clock');
    echo "PASS: $checks integrated SQL lottery checks. Only connection-local temporary tables were written.\n";
}finally{
    foreach(array_reverse($created) as $table){if(!preg_match('/^#Lotto[A-Za-z]+$/D',$table))throw new RuntimeException('Unsafe cleanup target.');$connection->db->exec('DROP TABLE '.$table);}
    foreach(['database.log','vip.json','vip.json.lock'] as $name)if(is_file($tempDir.'/'.$name))unlink($tempDir.'/'.$name);rmdir($tempDir);
}
