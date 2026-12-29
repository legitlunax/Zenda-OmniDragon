<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Reviewed offline check: actual reward/wallet/store code over synthetic in-memory records only. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/xteam.tables.php';require $root.'/dev/fixtures/service-database.php';
use WebEngine\Backend\CastleSiege\ConfiguredRewards;
use WebEngine\Backend\Commerce\CreditCurrencies;

$checks=0;$fixtureSettings=['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts'];
function check_value($value){return $value!==null&&$value!=='';}
function backend(){return new class{public function config(){return $this;}public function legacy(){return $GLOBALS['fixtureSettings'];}};}
function siegeRewardCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function siegeRewardReject(callable $work,string $label):void
{try{$work();}catch(DomainException $error){siegeRewardCheck(true,$label);return;}throw new RuntimeException('FAIL: accepted '.$label);}
final class SiegeRewardsMemory
{
    public $db;
    public ServiceDatabaseFixture $memory;
    public function __construct(){$this->memory=new ServiceDatabaseFixture();$this->db=$this->memory;}
    public function transaction(callable $work)
    {
        if($this->memory->active)throw new LogicException('Nested fixture transaction.');$this->memory->beginTransaction();
        try{$result=$work();if(!$this->memory->commit())throw new RuntimeException('Commit failed.');return $result;}
        catch(Throwable $error){if($this->memory->active)$this->memory->rollBack();throw $error;}
    }
    private function bindings(string $sql,array $args):array
    {
        if(!array_is_list_compatible($args)){
            $values=[];$sql=preg_replace_callback('/:([a-z_]+)/',static function($match)use($args,&$values){$values[]=$args[$match[1]];return '?';},$sql);$args=$values;
        }
        return [preg_replace('/\s*=\s*/','=',$sql),$args];
    }
    public function fetchAllOrFail(string $sql,array $args=[]):array
    {
        [$sql,$args]=$this->bindings($sql,$args);
        if(preg_match('/ AND \[Until\] BETWEEN CAST\(\? AS varchar\(19\)\) AND CAST\(\? AS varchar\(19\)\)$/',$sql)){
            $lower=$args[1];$upper=$args[2];$owner=$args[0];
            $convert=function(string $date):string{
                if($this->memory->schema['Vip']['Until']!=='smalldatetime')return $date;
                $value=new DateTimeImmutable($date);if((int)$value->format('s')>=30)$value=$value->modify('+1 minute');return $value->format('Y-m-d H:i:00');
            };
            $lower=$convert($lower);$upper=$convert($upper);$rows=[];
            foreach($this->memory->data['Vip'] as $row)if((string)$row['Account']===(string)$owner&&$row['Until']>=$lower&&$row['Until']<=$upper)$rows[]=['level'=>$row['Tier']];
            $this->memory->queries[]=[$sql,$args,$this->memory->active];return $rows;
        }
        return $this->memory->fetchAllOrFail($sql,$args);
    }
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->fetchAllOrFail($sql,$args)[0]??null;}
    public function executeOrFail(string $sql,array $args=[]):void{[$sql,$args]=$this->bindings($sql,$args);$this->memory->executeOrFail($sql,$args);}
    public function query(string $sql,array $args=[]):bool
    {
        if(strpos($sql,'INSERT INTO ')===0&&strpos($sql,"1900-01-01 00:00:00")!==false){
            $sql=preg_replace("/VALUES \(\?,0,'1900-01-01 00:00:00'\)/",'VALUES (?,?,?)',$sql);$args=[$args[0],0,'1900-01-01 00:00:00'];
        }
        $this->executeOrFail($sql,$args);return true;
    }
}
function array_is_list_compatible(array $values):bool{return !$values||array_keys($values)===range(0,count($values)-1);}
function siegeRewards(SiegeRewardsMemory $db,array $vip=[]):ConfiguredRewards
{
    $mapping=array_replace(['vip_database'=>'MuOnline','vip_table'=>'Vip','vip_id_col'=>'Account','vip_level_col'=>'Tier','vip_expire_col'=>'Until','vip_user_id'=>'username'],$vip);
    $shop=$mapping+['vips'=>[['level'=>1,'name'=>'Bronze','price'=>30,'days'=>30,'active'=>true,'order'=>1],['level'=>2,'name'=>'Gold','price'=>60,'days'=>30,'active'=>true,'order'=>2]]];
    return new ConfiguredRewards($db,new CreditCurrencies($db,$GLOBALS['fixtureSettings']),$mapping,$shop);
}
function siegeWallet(SiegeRewardsMemory $db,string $owner):int
{foreach($db->memory->data['Wallet'] as $row)if($row['Owner']===$owner)return (int)$row['Balance'];throw new RuntimeException('Synthetic wallet missing.');}
function siegeDeliveryReject(SiegeRewardsMemory $db,callable $work,string $label):void
{
    $before=serialize($db->memory->data);
    try{$db->transaction($work);}catch(Throwable $error){
        siegeRewardCheck(!$db->memory->active&&serialize($db->memory->data)===$before&&strpos($error->getMessage(),'Unhandled')===false,$label.' rolls back all grants');return;
    }
    throw new RuntimeException('FAIL: accepted '.$label);
}

$db=new SiegeRewardsMemory();$gateway=siegeRewards($db);
siegeRewardCheck($gateway->choices()===['credit:1'=>'Tokens','credit:2'=>'Character Points'],'Configured account and character currencies');
siegeRewardCheck($gateway->vipChoices()===[1=>'Bronze',2=>'Gold'],'Configured VIP tier labels');
siegeRewardCheck($gateway->normalize([])===[],'An empty role reward list remains disabled');
$member=$gateway->normalize([['type'=>'currency','reference'=>'credit:1','amount'=>'25']]);
$master=$gateway->normalize([['type'=>'currency','reference'=>'credit:1','amount'=>100],['type'=>'vip','level'=>2,'days'=>7]]);
siegeRewardCheck($member[0]['amount']===25&&$master[0]['amount']===100&&count($master)===2,'Distinct member and master contracts');
siegeRewardCheck($member[0]['destination']['config_user_col_id']==='username'&&$master[1]['mapping']['vip_expire_col']==='Until','Immutable currency and VIP mapping snapshots');
siegeRewardCheck($gateway->player('Seller')['user_id']===1&&$gateway->player('Seller')['blocked']===false,'Stable native account ID rather than character name');
siegeRewardCheck($gateway->characters('Seller')[0]['Name']==='Hero','Recipient choices reuse owned native characters');
foreach([
    [['type'=>'currency','reference'=>'credit:1','amount'=>0]],
    [['type'=>'currency','reference'=>'credit:1','amount'=>true]],
    [['type'=>'currency','reference'=>'credit:1','amount'=>1.0]],
    [['type'=>'currency','reference'=>'credit:99','amount'=>10]],
    [['type'=>'currency','reference'=>'credit:1','amount'=>10],['type'=>'currency','reference'=>'credit:1','amount'=>20]],
    [['type'=>'vip','level'=>99,'days'=>1]],
    [['type'=>'vip','level'=>1,'days'=>0]],
    [['type'=>'vip','level'=>true,'days'=>1]],
    [['type'=>'vip','level'=>1,'days'=>1],['type'=>'vip','level'=>2,'days'=>2]],
    [['type'=>'item','code'=>'unverified-emulator-item']],
    array_fill(0,11,['type'=>'currency','reference'=>'credit:1','amount'=>1])
] as $i=>$input)siegeRewardReject(static function()use($gateway,$input){$gateway->normalize($input);},'Invalid reward group '.$i);
try{$gateway->deliver('Seller',$member,null);throw new RuntimeException('Delivery without owner transaction accepted.');}
catch(LogicException $error){siegeRewardCheck(true,'Grant requires the owning claim transaction');}
$db->transaction(static function()use($gateway,$master){$player=$gateway->player('Seller',true);if($player['user_id']!==1)throw new RuntimeException('Identity changed.');$gateway->deliver('Seller',$master,null);});
siegeRewardCheck(siegeWallet($db,'Seller')===200&&$db->memory->data['Vip'][0]['Tier']===2,'Actual wallet and VIP store deliver together');
siegeRewardCheck($db->memory->data['ZendaWeb_CREDITS_LOGS'][0]['log_module']==='castle_siege','Currency audit uses Castle Siege source');
siegeRewardCheck($db->memory->commits===1&&$db->memory->rollbacks===0,'Reward adapter does not commit its owner transaction early');
$before=$db->memory->data['Vip'][0]['Until'];
$db->transaction(static function()use($gateway,$master){$gateway->deliver('Seller',[$master[1]],null);});
siegeRewardCheck(strtotime($db->memory->data['Vip'][0]['Until'])-strtotime($before)===7*86400,'Store same-tier VIP stacking preserved');

foreach(['online','missing-status','blocked','blocked-character','foreign-character','ambiguous-account','currency-remap','vip-remap','higher-vip','silent-vip-expiry','credit-failure','audit-failure','lost-transaction'] as $scenario){
    $db=new SiegeRewardsMemory();$gateway=siegeRewards($db);$snapshot=$gateway->normalize([['type'=>'currency','reference'=>'credit:1','amount'=>25],['type'=>'vip','level'=>2,'days'=>7]]);$character=null;
    switch($scenario){
        case 'online':$db->memory->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;break;
        case 'missing-status':$db->memory->data[_TBL_MS_]=[];break;
        case 'blocked':$db->memory->data[_TBL_MI_][0][_CLMN_BLOCCODE_]=1;break;
        case 'blocked-character':$db->memory->data[_TBL_CHR_][0]['CtlCode']=1;$character='Hero';break;
        case 'foreign-character':$db->memory->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]='Buyer';$character='Hero';break;
        case 'ambiguous-account':$db->memory->data[_TBL_MI_][]=$db->memory->data[_TBL_MI_][0];break;
        case 'currency-remap':$db->memory->data['ZendaWeb_CREDITS_CONFIG'][0]['config_credits_col']='OtherBalance';break;
        case 'vip-remap':$snapshot[1]['mapping']['vip_expire_col']='OtherUntil';break;
        case 'higher-vip':$db->memory->data['Vip'][]=['Account'=>'Seller','Tier'=>3,'Until'=>date('Y-m-d H:i:s',time()+86400)];break;
        case 'silent-vip-expiry':$db->memory->ignoreWrite=' SET [Tier]';break;
        case 'credit-failure':$db->memory->failWrite=' SET [Balance]';break;
        case 'audit-failure':$db->memory->failWrite='[ZendaWeb_CREDITS_LOGS]';break;
        case 'lost-transaction':$db->memory->lostTransaction=true;break;
    }
    siegeDeliveryReject($db,static function()use($gateway,$snapshot,$character){$gateway->deliver('Seller',$snapshot,$character);},$scenario);
}
$db=new SiegeRewardsMemory();$gateway=siegeRewards($db);$snapshot=$gateway->normalize([['type'=>'currency','reference'=>'credit:2','amount'=>10]]);
siegeDeliveryReject($db,static function()use($gateway,$snapshot){$gateway->deliver('Seller',$snapshot,null);},'Character currency missing recipient');
$db->transaction(static function()use($gateway,$snapshot){$gateway->deliver('Seller',$snapshot,'Hero');});
siegeRewardCheck(siegeWallet($db,'Hero')===60,'Configured character currency uses an owned eligible recipient');
foreach(['15','45'] as $seconds){
    $db=new SiegeRewardsMemory();$db->memory->schema['Vip']['Until']='smalldatetime';
    // Renewal has a deterministic future base ending at the rounding boundary.
    $expiry=date('Y-m-d H:i:',time()+3*86400).$seconds;
    $db->memory->data['Vip'][]=['Account'=>'Seller','Tier'=>2,'Until'=>$expiry];$gateway=siegeRewards($db);
    $snapshot=$gateway->normalize([['type'=>'vip','level'=>2,'days'=>1]]);
    $db->transaction(static function()use($gateway,$snapshot){$gateway->deliver('Seller',$snapshot,null);});
    $expected=(new DateTimeImmutable($expiry))->modify('+1 day');if($seconds==='45')$expected=$expected->modify('+1 minute');
    siegeRewardCheck($db->memory->data['Vip'][0]['Until']===$expected->format('Y-m-d H:i:00'),'Destination-typed VIP rounding '.$seconds);
}
$db=new SiegeRewardsMemory();$gateway=siegeRewards($db);$oldExpiry=date('Y-m-d H:i:s',time()+10*86400);
$db->memory->data['Vip'][]=['Account'=>'Seller','Tier'=>1,'Until'=>$oldExpiry];$snapshot=$gateway->normalize([['type'=>'vip','level'=>2,'days'=>7]]);
$start=time();$db->transaction(static function()use($gateway,$snapshot){$gateway->deliver('Seller',$snapshot,null);});
$delivered=strtotime($db->memory->data['Vip'][0]['Until']);
siegeRewardCheck($db->memory->data['Vip'][0]['Tier']===2&&$delivered>=$start+11*86400&&$delivered<=$start+12*86400+2,'Store upgrade price conversion preserved');

function siegeManyCurrencies(SiegeRewardsMemory $db):array
{
    $rewards=[];
    for($id=3;$id<=14;++$id){
        $column='Reward'.$id;$db->memory->schema['Wallet'][$column]='int';
        foreach($db->memory->data['Wallet'] as &$row)$row[$column]=0;unset($row);
        $db->memory->data['ZendaWeb_CREDITS_CONFIG'][]=['config_id'=>$id,'config_title'=>'Reward currency '.$id,
            'config_database'=>'MuOnline','config_table'=>'Wallet','config_credits_col'=>$column,'config_user_col'=>'Owner',
            'config_user_col_id'=>'username','config_checkonline'=>0];
        $rewards[]=['type'=>'currency','reference'=>'credit:'.$id,'amount'=>$id];
    }
    return $rewards;
}
$db=new SiegeRewardsMemory();$many=siegeManyCurrencies($db);$gateway=siegeRewards($db);$normalized=$gateway->normalize($many);
siegeRewardCheck(count($normalized)===12&&$normalized[11]['reference']==='credit:14'&&$normalized[11]['destination']['config_credits_col']==='Reward14','More than ten distinct configured currencies retain checked destination snapshots');
$normalized=$gateway->normalize(array_merge($many,[['type'=>'vip','level'=>2,'days'=>7]]));
$db->transaction(static function()use($gateway,$normalized){$gateway->deliver('Seller',$normalized,null);});
$all=true;foreach($many as $reward)if($db->memory->data['Wallet'][0]['Reward'.$reward['amount']]!==$reward['amount'])$all=false;
siegeRewardCheck(count($normalized)===13&&$all&&$db->memory->data['Vip'][0]['Tier']===2,'A thirteen-row saved reward delivers every configured currency and VIP on one owner transaction');
siegeRewardCheck(count($db->memory->data['ZendaWeb_CREDITS_LOGS'])===12&&count(array_filter($db->memory->data['ZendaWeb_CREDITS_LOGS'],static function($row){return $row['log_module']==='castle_siege';}))===12,'Every currency in a large reward group has its Castle Siege audit');
$db=new SiegeRewardsMemory();$many=siegeManyCurrencies($db);$gateway=siegeRewards($db);$normalized=$gateway->normalize($many);$db->memory->failWrite=' SET [Reward14]';
siegeDeliveryReject($db,static function()use($gateway,$normalized){$gateway->deliver('Seller',$normalized,null);},'Late failure after eleven currency grants');
siegeRewardReject(static function()use($gateway,$many){$gateway->normalize(array_merge($many,[$many[0]]));},'Duplicate currency remains invalid in a group larger than ten');

$db=new SiegeRewardsMemory();$gateway=siegeRewards($db,['vip_table'=>'invalid;table']);
siegeRewardCheck($db->memory->queries===[]&&$gateway->vipChoices()===[1=>'Bronze',2=>'Gold']&&$gateway->normalize([])===[],'Malformed optional VIP mapping does not resolve during construction, tier choices or empty rewards');
$currency=$gateway->normalize([['type'=>'currency','reference'=>'credit:1','amount'=>25]]);
siegeRewardCheck($gateway->player('Seller')['user_id']===1&&$gateway->characters('Seller')[0]['Name']==='Hero'&&$currency[0]['destination']['config_credits_col']==='Balance','Native identity and currency-only normalization remain usable with malformed VIP settings');
$db->transaction(static function()use($gateway,$currency){$gateway->deliver('Seller',$currency,null);});
siegeRewardCheck(siegeWallet($db,'Seller')===125&&$db->memory->data['Vip']===[]&&count($db->memory->data['ZendaWeb_CREDITS_LOGS'])===1,'Currency-only delivery ignores an unrelated malformed VIP destination');
siegeRewardReject(static function()use($gateway){$gateway->normalize([['type'=>'vip','level'=>2,'days'=>1]]);},'Selecting a VIP reward resolves and rejects malformed VIP settings');
$valid=siegeRewards($db);$vip=$valid->normalize([['type'=>'vip','level'=>2,'days'=>1]]);
siegeDeliveryReject($db,static function()use($gateway,$vip){$gateway->deliver('Seller',$vip,null);},'Claiming a saved VIP with malformed current mapping');
siegeDeliveryReject($db,static function()use($gateway,$currency,$vip){$gateway->deliver('Seller',array_merge($currency,$vip),null);},'Mixed currency and VIP rollback when optional VIP configuration is unavailable');
$db=new SiegeRewardsMemory();$wallet=new CreditCurrencies($db,$fixtureSettings);
$legacy=['vip_database'=>'MuOnline','vip_table'=>'Vip','vip_id_col'=>'Account','vip_level_col'=>'Tier','vip_expire_col'=>'Until','vip_user_id'=>'username'];
$shop=$legacy+['vips'=>[['level'=>2,'name'=>'Gold','price'=>60,'days'=>30,'active'=>true,'order'=>2]]];
$gateway=new ConfiguredRewards($db,$wallet,[],$shop);$snapshot=$gateway->normalize([['type'=>'vip','level'=>2,'days'=>1]]);
siegeRewardCheck($snapshot[0]['mapping']===$legacy,'Lazy VIP resolution preserves legacy shop mappings when raw VIP settings are absent');
$db->transaction(static function()use($gateway,$snapshot){$gateway->deliver('Seller',$snapshot,null);});
siegeRewardCheck($db->memory->data['Vip'][0]['Tier']===2,'Legacy constructor inputs still deliver through the existing VIP store');
echo 'PASS: '.$checks." Castle Siege configured reward checks; no installed configuration, SQL, players or grants used.\n";
