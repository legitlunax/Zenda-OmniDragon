<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require_once $root.'/includes/backend/autoload.php';require_once $root.'/includes/config/xteam.tables.php';require_once $root.'/includes/config/webengine.tables.php';
use WebEngine\Backend\Admin\PlayerCurrencyAdjustment;
$checks=0;
function currencyCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
class CurrencyPdoFixture
{
    public array $data=[],$schema=[],$queries=[],$writes=[];
    public bool $active=false,$failLog=false,$failUpdate=false,$failCommit=false,$offlineAttack=false,$offlineStore=false;
    public int $begins=0,$commits=0,$rollbacks=0;public $beforeBalanceLock=null;private array $snapshot=[];
    public function __construct(){
        $this->data=['MEMB_INFO'=>[['memb___id'=>'Under_scr','memb_guid'=>7,'mail_addr'=>'player@example.test']], 'MEMB_STAT'=>[['memb___id'=>'Under_scr','ConnectStat'=>0]], 'Character'=>[['Name'=>'H_','AccountID'=>'Under_scr']], 'Currency'=>[['UserKey'=>'Under_scr','Balance'=>'100'],['UserKey'=>'7','Balance'=>'100'],['UserKey'=>'player@example.test','Balance'=>'100'],['UserKey'=>'H_','Balance'=>'100']], 'ZendaWeb_CREDITS_LOGS'=>[], 'ZendaWeb_CREDITS_CONFIG'=>[]];
        foreach(['username','userid','email','character'] as $index=>$type)$this->data['ZendaWeb_CREDITS_CONFIG'][]=['config_id'=>$index+1,'config_title'=>'Points','config_database'=>'MuOnline','config_table'=>'Currency','config_credits_col'=>'Balance','config_user_col'=>'UserKey','config_user_col_id'=>$type,'config_checkonline'=>1];
        foreach($this->data as $table=>$rows)if($rows)foreach($rows[0] as $column=>$value)$this->column($table,$column,is_int($value)?'int':'varchar');
        $this->column('Currency','Balance','int');
        foreach(['CustomAttackOffline','CustomStoreOffline'] as $table)$this->column($table,'Name','varchar');
        foreach(['log_config','log_identifier','log_transaction','log_date','log_module','log_ip'] as $column)$this->column('ZendaWeb_CREDITS_LOGS',$column,'varchar');
        $this->column('ZendaWeb_CREDITS_LOGS','log_credits','int');$this->column('ZendaWeb_CREDITS_LOGS','log_inadmincp','tinyint');
    }
    public function column($table,$column,$type,$precision=10,$scale=0){$this->schema[$table][$column]=['COLUMN_NAME'=>$column,'DATA_TYPE'=>$type,'NUMERIC_PRECISION'=>$precision,'NUMERIC_SCALE'=>$scale,'MAX_LENGTH'=>50,'IS_COMPUTED'=>0,'IS_IDENTITY'=>0];}
    public function prepare($sql){return new CurrencyStatementFixture($this,$sql);}
    public function inTransaction(){return $this->active;}
    public function beginTransaction(){++$this->begins;$this->active=true;$this->snapshot=$this->data;return true;}
    public function commit(){if($this->failCommit)return false;++$this->commits;$this->active=false;return true;}
    public function rollBack(){++$this->rollbacks;$this->data=$this->snapshot;$this->active=false;return true;}
    public function execute(string $sql,array $args):array{
        $this->queries[]=[$sql,$args,$this->active];
        if(strpos($sql,'sys.columns')!==false)return array_values($this->schema[$args[1]]??[]);
        if(strpos($sql,'SELECT TOP 1 o.[Name]')===0)return (strpos($sql,'CustomAttackOffline')!==false?$this->offlineAttack:$this->offlineStore)?[['Name'=>'H_']]:[];
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/',$sql,$match))throw new RuntimeException('Unhandled fixture SQL: '.$sql);
        $table=$match[1];$rows=$this->data[$table]??[];
        if(strpos($sql,'SELECT ')===0){
            if(strpos($sql,' AS balance ')!==false&&$this->beforeBalanceLock!==null){$hook=$this->beforeBalanceLock;$this->beforeBalanceLock=null;$hook($this);$rows=$this->data[$table];}
            if(preg_match('/WHERE \[([^\]]+)\]=\?/',$sql,$where))$rows=array_values(array_filter($rows,fn($row)=>(string)($row[$where[1]]??'')===(string)$args[0]));
            if(preg_match('/SELECT \[([^\]]+)\] AS (account|balance|online) FROM/',$sql,$projection))return array_map(fn($row)=>[$projection[2]=>$row[$projection[1]]??null],$rows);
            return $rows;
        }
        if(!$this->active)throw new RuntimeException('Write outside transaction.');
        if(strpos($sql,'UPDATE ')===0){
            if($this->failUpdate)throw new RuntimeException('Injected balance failure.');
            preg_match('/SET \[([^\]]+)\]=\? WHERE \[([^\]]+)\]=\?/',$sql,$update);
            foreach($this->data[$table] as &$row)if((string)$row[$update[2]]===(string)$args[1])$row[$update[1]]=$args[0];unset($row);
        }elseif(strpos($sql,'INSERT ')===0){
            if($this->failLog)throw new RuntimeException('Injected log failure.');
            preg_match('/\(([^)]+)\) VALUES/',$sql,$insert);$row=[];foreach(explode(',',$insert[1]) as $index=>$column)$row[trim($column,'[] ')]=$args[$index];$this->data[$table][]=$row;
        }else throw new RuntimeException('Unhandled fixture write.');
        $this->writes[]=[$sql,$args];return [];
    }
}
class CurrencyStatementFixture
{
    private CurrencyPdoFixture $pdo;private string $sql;private array $rows=[];
    public function __construct($pdo,$sql){$this->pdo=$pdo;$this->sql=$sql;}
    public function execute($args){$this->rows=$this->pdo->execute($this->sql,$args);return true;}
    public function fetchAll($mode){return $this->rows;}
    public function closeCursor(){}
}
function currencySdk(CurrencyPdoFixture $pdo,array $web=[]): \WebEngine\Backend\Omniversal\OmniversalSdk
{
    $unused=static function(){throw new LogicException('Unrelated currency SDK gateway resolved.');};
    $factory=static function()use($pdo,$web){return new \WebEngine\Backend\Omniversal\PlayerCurrencyAdjustment($pdo,$web);};
    return new \WebEngine\Backend\Omniversal\OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
}
function currencyAdjust(CurrencyPdoFixture $pdo,int $id=1,string $identifier='Under_scr',int $amount=25,string $operation='add',array $web=[]):void{currencySdk($pdo,$web)->playerCurrencyAdjustment()->adjust($id,$identifier,$amount,$operation,'Staff');}
function currencyReject(CurrencyPdoFixture $pdo,callable $action,string $label):void{
    $before=$pdo->data;
    try{$action();throw new LogicException('Unexpected success: '.$label);}catch(DomainException $expected){}catch(RuntimeException $expected){if(strpos($expected->getMessage(),'Unhandled')!==false)throw $expected;}
    currencyCheck($pdo->data===$before&&!$pdo->active,$label.' leaves balances and logs unchanged.');
}
foreach([1=>'Under_scr',2=>'7',3=>'player@example.test',4=>'H_'] as $id=>$identifier){
    $pdo=new CurrencyPdoFixture();currencyAdjust($pdo,$id,$identifier);
    currencyCheck($pdo->data['Currency'][$id-1]['Balance']==='125'&&count($pdo->data['ZendaWeb_CREDITS_LOGS'])===1,'The '.$id.' identifier type resolves an existing account and adjusts once.');
    currencyCheck($pdo->begins===1&&$pdo->commits===1&&$pdo->rollbacks===0,'Balance and history commit in one transaction.');
    currencyCheck($pdo->data['ZendaWeb_CREDITS_LOGS'][0]['log_identifier']===$identifier&&$pdo->data['ZendaWeb_CREDITS_LOGS'][0]['log_module']==='players/balances:Staff','History retains the currency identifier and acting staff.');
}
$pdo=new CurrencyPdoFixture();currencyAdjust($pdo,1,'Under_scr',25,'subtract');currencyCheck($pdo->data['Currency'][0]['Balance']==='75','Subtract changes the current balance.');
foreach(['A','ab','Under_scr'] as $account){$pdo=new CurrencyPdoFixture();$pdo->data['MEMB_INFO'][0]['memb___id']=$account;$pdo->data['MEMB_STAT'][0]['memb___id']=$account;$pdo->data['Currency'][0]['UserKey']=$account;currencyAdjust($pdo,1,$account);currencyCheck($pdo->data['Currency'][0]['Balance']==='125','Existing short or underscore account '.$account.' remains adjustable.');}
$pdo=new CurrencyPdoFixture();$pdo->beforeBalanceLock=function($database){$database->data['Currency'][0]['Balance']='105';};currencyAdjust($pdo);
currencyCheck($pdo->data['Currency'][0]['Balance']==='130','The adjustment uses the latest balance when acquiring its lock.');
$locks=array_filter($pdo->queries,fn($query)=>strpos($query[0],' AS balance ')!==false);
currencyCheck(count($locks)===1&&strpos(reset($locks)[0],'WITH (UPDLOCK,HOLDLOCK)')!==false&&reset($locks)[2]===true,'The balance is read under an update and serializable lock within the transaction.');
$pdo=new CurrencyPdoFixture();currencyAdjust($pdo);currencyAdjust($pdo);currencyCheck($pdo->data['Currency'][0]['Balance']==='150'&&count($pdo->data['ZendaWeb_CREDITS_LOGS'])===2,'Consecutive adjustments preserve both increments and logs.');
foreach([['tinyint','255'],['smallint','32767'],['int','2147483647'],['bigint','9223372036854775807'],['decimal','99999999999999999999999999999999999999']] as [$type,$maximum]){
    $pdo=new CurrencyPdoFixture();$pdo->column('Currency','Balance',$type,$type==='decimal'?38:10);$pdo->data['Currency'][0]['Balance']=$maximum;
    currencyReject($pdo,fn()=>currencyAdjust($pdo,1,'Under_scr',1),'Overflow of '.$type);
    currencyAdjust($pdo,1,'Under_scr',1,'subtract');currencyCheck($pdo->data['Currency'][0]['Balance']!==$maximum,'Exact string arithmetic can subtract at the '.$type.' limit.');
}
$pdo=new CurrencyPdoFixture();$pdo->column('Currency','Balance','decimal',5);$pdo->data['Currency'][0]['Balance']='99974';currencyAdjust($pdo);currencyCheck($pdo->data['Currency'][0]['Balance']==='99999','Decimal precision bounds accept the exact maximum.');
foreach([null,1,'1',false,'unknown'] as $status){$pdo=new CurrencyPdoFixture();$pdo->data['MEMB_STAT'][0]['ConnectStat']=$status;currencyReject($pdo,fn()=>currencyAdjust($pdo),'Unconfirmed offline status');}
$pdo=new CurrencyPdoFixture();$pdo->data['MEMB_STAT']=[];currencyReject($pdo,fn()=>currencyAdjust($pdo),'Missing connection status');
foreach(['offlineAttack','offlineStore'] as $activity){$pdo=new CurrencyPdoFixture();$pdo->$activity=true;currencyReject($pdo,fn()=>currencyAdjust($pdo),'Active '.$activity);}
$pdo=new CurrencyPdoFixture();unset($pdo->schema['CustomStoreOffline']['Name']);$pdo->column('CustomStoreOffline','Other','int');currencyReject($pdo,fn()=>currencyAdjust($pdo),'Unverifiable offline activity schema');
$pdo=new CurrencyPdoFixture();$pdo->data['ZendaWeb_CREDITS_CONFIG'][0]['config_checkonline']=0;$pdo->data['MEMB_STAT'][0]['ConnectStat']=1;currencyAdjust($pdo);currencyCheck($pdo->data['Currency'][0]['Balance']==='125','A configuration may explicitly allow online adjustments.');
foreach(['config_database'=>'OtherServer','config_table'=>'Currency;DROP','config_credits_col'=>'Balance]','config_user_col'=>'UserKey.Name','config_user_col_id'=>'unknown','config_checkonline'=>null] as $field=>$value){$pdo=new CurrencyPdoFixture();$pdo->data['ZendaWeb_CREDITS_CONFIG'][0][$field]=$value;currencyReject($pdo,fn()=>currencyAdjust($pdo),'Unsafe configuration '.$field);}
foreach(['float','money','varchar'] as $type){$pdo=new CurrencyPdoFixture();$pdo->column('Currency','Balance',$type);currencyReject($pdo,fn()=>currencyAdjust($pdo),'Unsupported balance type '.$type);}
$pdo=new CurrencyPdoFixture();$pdo->column('Currency','Balance','decimal',10,2);currencyReject($pdo,fn()=>currencyAdjust($pdo),'Fractional balance schema');
foreach(['IS_COMPUTED','IS_IDENTITY'] as $property){$pdo=new CurrencyPdoFixture();$pdo->schema['Currency']['Balance'][$property]=1;currencyReject($pdo,fn()=>currencyAdjust($pdo),'Generated balance column');}
foreach(['MEMB_INFO','Currency'] as $table){$pdo=new CurrencyPdoFixture();$pdo->data[$table]=[];currencyReject($pdo,fn()=>currencyAdjust($pdo),'Missing '.$table.' row');}
$pdo=new CurrencyPdoFixture();$pdo->data['Currency'][]=$pdo->data['Currency'][0];currencyReject($pdo,fn()=>currencyAdjust($pdo),'Ambiguous currency identifier');
$pdo=new CurrencyPdoFixture();currencyReject($pdo,fn()=>currencyAdjust($pdo,1,'Under_scr',101,'subtract'),'Overdraft');
foreach(['failLog','failUpdate','failCommit'] as $failure){$pdo=new CurrencyPdoFixture();$pdo->$failure=true;currencyReject($pdo,fn()=>currencyAdjust($pdo),'Injected '.$failure);currencyCheck($pdo->rollbacks===1,'Failed '.$failure.' rolls the transaction back.');}
foreach(['varchar','int','bigint'] as $dateType){$pdo=new CurrencyPdoFixture();$pdo->column('ZendaWeb_CREDITS_LOGS','log_date',$dateType);$pdo->column('ZendaWeb_CREDITS_LOGS','log_inadmincp','bit');$service=new PlayerCurrencyAdjustment($pdo,[]);$service->inspectConfiguration(1);currencyCheck($pdo->begins===0&&$pdo->writes===[],'Read-only inspection validates '.$dateType.' timestamp logs without transactions.');$service->adjust(1,'Under_scr',25,'add','Staff');currencyCheck(count($pdo->data['ZendaWeb_CREDITS_LOGS'])===1,'The '.$dateType.' timestamp and bit AdminCP log schema works.');}
$pdo=new CurrencyPdoFixture();$pdo->column('ZendaWeb_CREDITS_LOGS','log_date','datetime');currencyReject($pdo,fn()=>(new PlayerCurrencyAdjustment($pdo,[]))->inspectConfiguration(1),'Read-only inspection catches unsupported timestamp storage');
$pdo=new CurrencyPdoFixture();$pdo->data['ZendaWeb_CREDITS_CONFIG'][0]['config_database']='Me_MuOnline';currencyAdjust($pdo,1,'Under_scr',25,'add',['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'Accounts']);
$updates=array_values(array_filter($pdo->queries,fn($query)=>strpos($query[0],'UPDATE ')===0||strpos($query[0],'INSERT ')===0));
currencyCheck(count($updates)===2&&strpos($updates[0][0],'[Accounts].dbo.[Currency]')!==false&&strpos($updates[1][0],'[Accounts].dbo.[ZendaWeb_CREDITS_LOGS]')!==false,'Two-database balance and history use the same PDO transaction with qualified account tables.');
foreach([0,-1,2147483648] as $amount){$pdo=new CurrencyPdoFixture();currencyReject($pdo,fn()=>currencyAdjust($pdo,1,'Under_scr',$amount),'Invalid adjustment amount');}
$pdo=new CurrencyPdoFixture();currencyReject($pdo,fn()=>currencyAdjust($pdo,1,'Under_scr',25,'transfer'),'Invalid adjustment operation');
$pdo=new CurrencyPdoFixture();$service=currencySdk($pdo)->playerCurrencyAdjustment();
$inspection=$service->inspectConfiguration(1);
currencyCheck($inspection===['id'=>1,'identifier_type'=>'username','maximum'=>'2147483647','check_online'=>1]&&$pdo->begins===0&&$pdo->writes===[],'SDK metadata inspection does not start transactions or mutate balances.');
$pdo->beginTransaction();$begins=$pdo->begins;$before=$pdo->data;
try{$service->adjust(1,'Under_scr',25,'add','Staff');throw new RuntimeException('Expected nested refusal.');}
catch(LogicException $error){currencyCheck($pdo->active&&$pdo->begins===$begins&&$pdo->data===$before&&$pdo->writes===[],'SDK rejects an unrelated transaction without rolling back its owner.');}
$pdo->rollBack();
foreach(['MEMB_INFO','Character'] as $table){
    $pdo=new CurrencyPdoFixture();$pdo->data[$table][]=$pdo->data[$table][0];$id=$table==='Character'?4:3;$identifier=$id===4?'H_':'player@example.test';
    currencyReject($pdo,fn()=>currencyAdjust($pdo,$id,$identifier),'SDK refuses ambiguous '.$table.' target');
}
$pdo=new CurrencyPdoFixture();$pdo->data['Character'][0]['AccountID']='Missing';
currencyReject($pdo,fn()=>currencyAdjust($pdo,4,'H_'),'SDK refuses a character with a missing owner');
$pdo=new CurrencyPdoFixture();$pdo->data['ZendaWeb_CREDITS_CONFIG'][0]['config_database']='Me_MuOnline';
currencyAdjust($pdo,1,'Under_scr',25,'add',['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'Accounts','SQL_USE_3_DB'=>true,'SQL_DB_3_NAME'=>'Website']);
$sql=implode("\n",array_column($pdo->queries,0));
currencyCheck(strpos($sql,'[Website].dbo.[ZendaWeb_CREDITS_CONFIG]')!==false&&strpos($sql,'[Accounts].dbo.[Currency]')!==false&&strpos($sql,'[Website].dbo.[ZendaWeb_CREDITS_LOGS]')!==false&&$pdo->commits===1,'Three-database configuration, account balance and website history use one SDK-owned game transaction.');
if(in_array('--live',$argv??[],true)||in_array('--live-read-only',$argv??[],true)){
    require_once $root.'/includes/backend/bootstrap.php';$database=backend()->connections()->get('MuOnline')->db;
    $service=new PlayerCurrencyAdjustment($database,backend()->config()->legacy());$prefix=!empty(backend()->config()->legacy()['SQL_USE_2_DB'])?'['.backend()->config()->legacy()['SQL_DB_2_NAME'].'].':'';
    $statement=$database->query('SELECT [config_id] FROM '.$prefix.'dbo.['.ZendaWeb_CREDITS_CONFIG.'] ORDER BY [config_id]');$ids=$statement->fetchAll(PDO::FETCH_COLUMN);$statement->closeCursor();
    foreach($ids as $id){$inspection=$service->inspectConfiguration((int)$id);currencyCheck($inspection['id']===(int)$id,'Live currency configuration and log schema validated.');echo 'Read-only currency '.$inspection['id'].': '.$inspection['identifier_type'].', maximum '.$inspection['maximum'].', online check '.$inspection['check_online'].".\n";}
}
echo "PASS: $checks atomic player currency checks. No live player adjustments or writes.\n";
