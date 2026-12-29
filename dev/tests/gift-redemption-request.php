<?php
declare(strict_types=1);
/** Actual My Account POST adapter with in-memory services; no HTTP/SQL/bootstrap. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/xteam.tables.php';require $root.'/dev/fixtures/service-database.php';
// The redemption page reaches Commerce Core through the gateway, and the
// gateway is what keeps a rule the player can act on recognisable.
require $root.'/dev/tests/Support/CommerceCoreSyntheticApi.php';
$scenarios=['online','vip-online','vip-smalldatetime','vip-offline','currency-offline','character-required','zen-online','csrf','request','write-failure'];
$scenario=$argv[1]??'';
if($scenario===''){
    // The page answers with a redirect and ends the request, so every case
    // needs its own process. Without a case named, the fixture runs them all.
    foreach($scenarios as $case){
        $process=proc_open([PHP_BINARY,__FILE__,$case],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not launch the gift redemption fixture.');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException('Gift redemption fixture failed: '.$case."\n".$output.$errors);
    }
    echo 'PASS: '.count($scenarios).' gift redemption scenarios through the Commerce Core gateway. In-memory services only; no installed bootstrap, SQL or HTTP.'.PHP_EOL;
    exit(0);
}
if(!in_array($scenario,$scenarios,true))throw new RuntimeException('Unknown fixture case.');
define('__BASE_URL__','https://fixture.invalid/');
$db=new ServiceDatabaseFixture();
$wallet=new WebEngine\Backend\Commerce\CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts']);
$giftClock=$scenario==='vip-smalldatetime'?static function():DateTimeImmutable{return new DateTimeImmutable('2030-12-31 23:59:45');}:null;
$gift=new WebEngine\Backend\Account\GiftCodes($db,$wallet,['active'=>true,'vip_require_offline'=>!in_array($scenario,['vip-online','vip-smalldatetime'],true)],['vip_database'=>'MuOnline','vip_table'=>'Vip','vip_id_col'=>'Account','vip_level_col'=>'Tier','vip_expire_col'=>'Until','vip_user_id'=>'username'],$giftClock);
if($scenario==='currency-offline')$db->data['ZendaWeb_CREDITS_CONFIG'][0]['config_checkonline']=1;
$rewards=[['type'=>'currency','reference'=>'credit:1','amount'=>25]];
if(strpos($scenario,'vip-')===0)$rewards=[['type'=>'vip','level'=>2,'days'=>7]];
if($scenario==='vip-smalldatetime'){
    $db->schema['Vip']['Until']='smalldatetime';
    $rewards[]=['type'=>'currency','reference'=>'credit:1','amount'=>25];
}
if(in_array($scenario,['character-required','zen-online'],true))$rewards=[['type'=>'zen','amount'=>100]];
$code=$gift->create('Seller',['title'=>'Request gift','max_uses'=>2],$rewards);
$GLOBALS['giftApi']=commerceCoreSyntheticApi(['gift_codes'=>new \ZendaMod\CommerceCore\Api\GiftCodeGateway(static function()use($gift):object{return $gift;})]);
if($scenario==='write-failure')$db->failWrite=' SET used_count=';
$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;
$request=bin2hex(random_bytes(24));
$_SESSION=['username'=>'Seller','gift_request_id'=>$request];
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['request_id'=>$scenario==='request'?str_repeat('0',48):$request,'gift_code'=>strtolower($code),'return_to'=>'myaccount','character'=>$scenario==='zen-online'?'Hero':''];
function backend(){return new class{public function services(){return $this;}public function get($name){
    if($name==='account.gift_codes')return $GLOBALS['gift'];
    if($name==='commerce.api')return $GLOBALS['giftApi'];
    throw new RuntimeException('Unexpected service');
}};}
function isLoggedIn(){return true;}
function csrf_validate(){return $GLOBALS['scenario']!=='csrf';}
$before=$db->data;
register_shutdown_function(static function()use($db,$before,$scenario,$code):void{
    $success=in_array($scenario,['online','vip-online','vip-smalldatetime'],true);
    $flash=$_SESSION['gift_flash']??[];
    $ok=($flash[0]??null)===($success?'success':($scenario==='character-required'?'warning':'error'))&&!$db->active;
    if($success){
        $ok=$ok&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1&&$db->data['ZendaWeb_GIFT_CODES_V2'][0]['used_count']===1&&!isset($_SESSION['gift_request_id']);
        if($scenario==='online')$ok=$ok&&$db->data['Wallet'][0]['Balance']===125;
        else $ok=$ok&&$db->data['Vip'][0]['Tier']===2;
    }else $ok=$ok&&$db->data===$before;
    if($scenario==='character-required')$ok=$ok&&($_SESSION['gift_retry_code']??null)===$code;
    if($scenario==='vip-smalldatetime')$ok=$ok&&$db->data['Vip'][0]['Until']==='2031-01-08 00:00:00'&&$db->data['Wallet'][0]['Balance']===125;
    if($scenario==='write-failure')$ok=$ok&&strpos($flash[1]??'','Reference: ')!==false&&strpos($flash[1],'Injected')===false;
    if(in_array($scenario,['csrf','request'],true))$ok=$ok&&isset($_SESSION['gift_request_id']);
    if(!$ok){fwrite(STDERR,'FAIL: gift request '.$scenario.PHP_EOL);exit(1);}
    echo 'PASS: My Account gift request '.$scenario.' (synthetic POST adapter).'.PHP_EOL;
});
require $root.'/modules/usercp/giftcode.php';
