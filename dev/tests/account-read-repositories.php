<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
define('access', 'fixture');
define('__BASE_URL__', 'https://fixture.invalid/');
define('__PATH_TEMPLATE_IMG__', __BASE_URL__.'templates/default/img/');
require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/xteam.tables.php';

use WebEngine\Backend\Account\Dashboard;
use WebEngine\Backend\Account\LegacyAccountReadRepository;
use WebEngine\Backend\Account\LegacyCreditReadRepository;
use WebEngine\Backend\Account\CallableConnectionHistoryReadRepository;
use WebEngine\Backend\Account\SqlConnectionHistoryReadRepository;

$checks = 0;
function readCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
final class ReadAccountsFixture {
    public $row, $calls = [];
    public function __construct() {
        $this->row = [_CLMN_MEMBID_=>42, _CLMN_USERNM_=>'Owner', _CLMN_EMAIL_=>'owner@example.invalid',
            _CLMN_BLOCCODE_=>0, _CLMN_PASSWD_=>'private-fixture-password', 'reg_date'=>'2026-01-01'];
    }
    public function accountInformation($id) { $this->calls[]=['account',$id]; return $this->row; }
    public function accountOnline($name) { $this->calls[]=['online',$name]; return null; }
    public function accountMembStat($name) { $this->calls[]=['connection',$name]; return null; }
}
final class ReadCreditsFixture {
    public $configs, $id, $calls=[];
    public function __construct($configs) { $this->configs=$configs; }
    public function showConfigs() { $this->calls[]=['configs']; return $this->configs; }
    public function setConfigId($id) { $this->id=$id; $this->calls[]=['config',$id]; }
    public function setIdentifier($identifier) { $this->calls[]=['identifier',$identifier]; }
    public function getCredits() {
        $this->calls[]=['balance',$this->id];
        if ($this->id===4) throw new RuntimeException('Synthetic missing balance');
        $values=[1=>0,2=>'12.5',3=>null,8=>1,9=>2];
        return array_key_exists($this->id,$values)?$values[$this->id]:0;
    }
}
final class ReadShopFixture {
    public function currentVipStatus($username) { return ['level'=>0,'expire'=>0,'active'=>false]; }
    public function getUserOrders($id,$limit) {
        $base=['price'=>2,'currency'=>'USD','gateway'=>'test','created_at'=>'2026-01-01','product_name'=>'Fixture package'];
        return [
            $base+['order_id'=>1,'status'=>'pending','delivered'=>0,'order_token'=>str_repeat('a',64)],
            $base+['order_id'=>2,'status'=>'paid','delivered'=>0,'order_token'=>str_repeat('b',64)],
            $base+['order_id'=>3,'status'=>'pending','delivered'=>1,'order_token'=>str_repeat('c',64)],
            $base+['order_id'=>4,'status'=>'pending','delivered'=>0,'order_token'=>'invalid']
        ];
    }
}
final class ReadQueryFixture {
    public $result=null, $fail=false, $calls=[];
    public function query_fetch($sql,$parameters) {
        $this->calls[]=[$sql,$parameters];
        if ($this->fail) throw new RuntimeException('Synthetic query failure');
        return $this->result;
    }
}

$query=new ReadQueryFixture(); $connectionCalls=0;
$sqlHistory=new SqlConnectionHistoryReadRepository(function()use($query,&$connectionCalls){++$connectionCalls;return $query;});
readCheck($sqlHistory->recent('Owner')===null&&$connectionCalls===0,'Unsupported history must not obtain a connection');
foreach(['_TBL_CH_'=>'FixtureHistory','_CLMN_CH_DATE_'=>'When','_CLMN_CH_SRVNM_'=>'Server','_CLMN_CH_IP_'=>'IP',
    '_CLMN_CH_STATE_'=>'State','_CLMN_CH_ACCID_'=>'Account','_CLMN_CH_ID_'=>'ID'] as $key=>$value)define($key,$value);
foreach([null,false,[],[['When'=>'2026-01-01','Server'=>'Fixture','IP'=>'192.0.2.1','State'=>'1']]] as $result){
    $query->result=$result;
    readCheck($sqlHistory->recent("Owner'?")===$result,'History preserves absent, failed, empty and populated legacy results');
}
readCheck($query->calls[0]===['SELECT TOP 10 When, Server, IP, State FROM FixtureHistory WHERE Account = ? ORDER BY ID DESC',["Owner'?"]],
    'History keeps the bounded query, mapped columns, deterministic order and bound username');
$query->fail=true;
try{$sqlHistory->recent('Owner');readCheck(false,'Query failures must propagate');}
catch(RuntimeException $error){readCheck($error->getMessage()==='Synthetic query failure','Thrown history failures propagate without being converted to empty data');}
$query->fail=false;

$base=['config_display'=>1,'config_user_col_id'=>'username'];
$configs=[
    $base+['config_id'=>1,'config_title'=>'Shared name'], $base+['config_id'=>2,'config_title'=>'Shared name'],
    $base+['config_id'=>3,'config_title'=>'Nullable'], $base+['config_id'=>4,'config_title'=>'Missing'],
    ['config_id'=>5,'config_title'=>'Hidden','config_display'=>'0','config_user_col_id'=>'username'],
    ['config_id'=>6,'config_title'=>'Character','config_display'=>1,'config_user_col_id'=>'character'],
    $base+['config_id'=>1,'config_title'=>'Repeated reference'],
    ['config_id'=>8,'config_title'=>'Email','config_display'=>1,'config_user_col_id'=>'email'],
    ['config_id'=>9,'config_title'=>'ID','config_display'=>1,'config_user_col_id'=>'userid']
];
$accounts=new ReadAccountsFixture(); $shop=new ReadShopFixture();
$shopCalls=0; $voteCalls=0; $historyCalls=0; $history=null; $historyFails=false; $legacyCredits=[]; $repositoryCredits=[];
$shopFactory=function()use($shop,&$shopCalls){++$shopCalls;return $shop;};
$legacyCreditFactory=function()use(&$configs,&$legacyCredits){$reader=new ReadCreditsFixture($configs);$legacyCredits[]=$reader;return $reader;};
$creditRepositoryFactory=function()use(&$configs,&$repositoryCredits){$reader=new ReadCreditsFixture($configs);$repositoryCredits[]=$reader;return new LegacyCreditReadRepository($reader);};
$historyCallback=function($username)use(&$history,&$historyCalls,&$historyFails){++$historyCalls;if($historyFails)throw new RuntimeException('Synthetic history failure');return $history;};
$legacy=new Dashboard($accounts,$shopFactory,$legacyCreditFactory,function()use(&$voteCalls){++$voteCalls;},$historyCallback);
$repository=Dashboard::fromRepositories(new LegacyAccountReadRepository($accounts),$shopFactory,$creditRepositoryFactory,new CallableConnectionHistoryReadRepository($historyCallback));
$display=array_fill_keys(['show_credits','show_vip','show_vip_expiry','show_last_connection','show_online_status','show_account_status'],1);
$features=array_fill_keys(['shop','vote','password','email','characters'],true);
$before=$legacy->read(42,'owner',$display,$features,'192.0.2.10');
$after=$repository->read(42,'owner',$display,$features,'192.0.2.10');
readCheck($before===$after,'Legacy and repository construction yield identical dashboard data');
readCheck($voteCalls===0&&$after['vote']===null,'Compatibility vote factory stays inert');
readCheck($after['online']===false&&$after['connection']===null,'Legacy false/null account conversions are preserved');
readCheck(array_column($after['wallet'],'key')===['credit:1','credit:2','credit:3','credit:4','credit:8','credit:9'],
    'Hidden and character currencies are omitted; repeated references are suppressed without losing equal titles');
readCheck($after['wallet'][0]['value']===0.0&&$after['wallet'][1]['value']===12.5,'Zero and fractional legacy balances are retained');
readCheck($after['wallet'][2]['value']===null&&$after['wallet'][3]['value']===null&&$after['unavailable']===['credit_balance'],
    'SQL NULL and thrown balance failures retain different diagnostic behavior without losing other balances');
readCheck($legacyCredits[0]->calls===$repositoryCredits[0]->calls,'Legacy credit selection, validation and read order remain identical');
$stringCredit=new ReadCreditsFixture([]);
(new LegacyCreditReadRepository($stringCredit))->balance('01','Owner');
readCheck($stringCredit->calls[0]===['config','01'],'Compatibility credit adapters preserve string configuration identifiers');
readCheck(in_array(['identifier','owner@example.invalid'],$repositoryCredits[0]->calls,true)&&in_array(['identifier',42],$repositoryCredits[0]->calls,true),
    'Email and numeric account identifiers retain their configured types');
readCheck($after['orders'][0]['resume']===str_repeat('a',64)&&array_column(array_slice($after['orders'],1),'resume')===[null,null,null],
    'Only a valid pending undelivered order offers checkout');
readCheck(strpos(json_encode($after),'private-fixture-password')===false,'Repository rows remain private to service projection');

$optionalCounts=[$shopCalls,count($repositoryCredits),$historyCalls];
$minimal=$repository->read(42,'Owner',[],[]);
readCheck($optionalCounts===[$shopCalls,count($repositoryCredits),$historyCalls]&&$minimal['wallet']===[],'Disabled sections do not invoke optional readers');
foreach([[42,'Another'],[99,'Owner']] as $identity){
    try{$repository->read($identity[0],$identity[1],$display,$features);readCheck(false,'Mismatched ownership must fail');}
    catch(DomainException $error){readCheck($optionalCounts===[$shopCalls,count($repositoryCredits),$historyCalls],'Ownership failure precedes private optional reads');}
}
$repository->read(42,'Owner',['show_credits'=>1],[]);
readCheck(count($repositoryCredits)===2&&$repositoryCredits[0]!==$repositoryCredits[1],'Credit selection state is fresh for each enabled overview read');
foreach([false,null,[]] as $empty){$configs=$empty;$emptyData=$repository->read(42,'Owner',['show_credits'=>1],[]);readCheck($emptyData['wallet']===[]&&$emptyData['unavailable']===[],'Legacy empty configuration results remain empty without a false outage');}
foreach([null,false,[]] as $empty){$history=$empty;$result=$repository->read(42,'Owner',['show_last_connection'=>1],[]);readCheck($result['history']===(is_array($empty)?[]:null)&&$result['unavailable']===[],'History null/false/empty results preserve rendering semantics');}
$history=[['When'=>'2026-01-01','Server'=>'Fixture','IP'=>'192.0.2.1','State'=>'1','private'=>'hidden']];
$result=$repository->read(42,'Owner',['show_last_connection'=>1],[]);
readCheck(count($result['history'])===1&&strpos(json_encode($result),'hidden')===false,'Connection history is projected without extra fields');
$historyFails=true;
$result=$repository->read(42,'Owner',['show_last_connection'=>1],[]);
readCheck($result['history']===null&&$result['unavailable']===['history'],'Thrown history failures retain the unavailable marker');

$normalizedHistory=new class implements \WebEngine\Backend\Account\NormalizedConnectionHistoryReadRepository {
    public function recent(string $username):?array {
        return [['date'=>'2026-01-01','server'=>'Universal Realm','ip'=>'192.0.2.10','state'=>'1','private'=>'hidden']];
    }
};
$normalizedDashboard=Dashboard::fromRepositories(new LegacyAccountReadRepository(new ReadAccountsFixture()),
    static function(){return new ReadShopFixture();},static function(){return new LegacyCreditReadRepository(new ReadCreditsFixture([]));},$normalizedHistory);
$normalizedResult=$normalizedDashboard->read(42,'Owner',['show_last_connection'=>1],[]);
readCheck($normalizedResult['history']===[['date'=>strtotime('2026-01-01'),'server'=>'Universal Realm','ip'=>'192.0.2.10','state'=>'1']],
    'Dashboard uses normalized SDK history keys rather than physical runtime column names and strips extra fields');

function readMarkup(array $dashboard): string {
    global $root;
    $_SESSION=['language_display'=>'en'];
    ob_start();require $root.'/templates/default/inc/account/helpers.php';require $root.'/templates/default/inc/account/dashboard.php';return ob_get_clean();
}
readCheck(readMarkup($before)===readMarkup($after),'Repository extraction preserves exact dashboard HTML');
$markup=readMarkup($after);
readCheck(strpos($markup,'ma-wallet')!==false&&strpos($markup,'>0</strong>')!==false,'An enabled zero balance retains the balances section');
readCheck(strpos(readMarkup($emptyData),'ma-wallet')===false&&strpos(readMarkup($minimal),'ma-wallet')===false,'Empty or disabled credits hide the full balances section');
echo "PASS: $checks account read repository contracts. Fake connections and synthetic accounts only.\n";
