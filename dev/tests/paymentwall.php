<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.vipshop.php';
define('ZendaWeb_VIPSHOP_ORDERS','fixture_orders');
define('__BASE_URL__','https://fixture.invalid/');
$fixture=__DIR__.'/runtime-paymentwall-'.bin2hex(random_bytes(6));mkdir($fixture);define('__PATH_LOGS__',$fixture.'/');
function check_value($value){return $value!==null&&$value!=='';}
function canAccessAdminCP($username){return $username==='Admin';}
class Validator{public static function UnsignedNumber($value){return is_numeric($value)&&$value>0;}}
class PaymentwallFixtureKernel{public function config(){return new class{public function legacy(){return ['SQL_DB_NAME'=>'Fixture'];}};}}
function backend(){return new PaymentwallFixtureKernel();}
class PaymentwallTransaction{
    private $db,$snapshot;public $active=false;
    public function __construct($db){$this->db=$db;}
    public function beginTransaction(){$this->snapshot=[$this->db->row,$this->db->balance];return $this->active=true;}
    public function commit(){$this->active=false;return true;}
    public function inTransaction(){return $this->active;}
    public function rollBack(){[$this->db->row,$this->db->balance]=$this->snapshot;$this->active=false;}
}
class PaymentwallDatabase{
    public $row,$db,$balance=0,$fail=false,$duplicate=false;
    public function __construct($row){$this->row=$row;$this->db=new PaymentwallTransaction($this);}
    public function fetchOneOrFail($sql,$params=[]){
        if(strpos($sql,'@@TRANCOUNT')!==false)return ['transaction_count'=>$this->db->active?1:0,'transaction_state'=>1];
        if(strpos($sql,'order_token <>')!==false)return $this->duplicate?['order_id'=>99]:null;
        return ($params[0]??null)===$this->row['order_token']?$this->row:null;
    }
    public function query($sql,$params){
        if($this->fail)return false;
        if(strpos($sql,'INSERT INTO')===0){
            $this->row=['order_token'=>$params['token'],'user_id'=>$params['userid'],'username'=>$params['username'],'product_name'=>$params['name'],'product_type'=>$params['type'],'gateway'=>$params['gateway'],'price'=>$params['price'],'currency'=>$params['currency'],'status'=>'pending','delivered'=>0];return true;
        }
        if(strpos($sql,"status = 'paid'")!==false){$this->row['status']='paid';$this->row['delivered']=1;$this->row['gateway_txn_id']=$params[0];$this->row['paid_at']='2026-10-08 12:00:00';}
        elseif(strpos($sql,"status = 'refund_review'")!==false)$this->row['status']='refund_review';
        elseif(strpos($sql,"status = 'refunded'")!==false){$this->row['status']='refunded';if(strpos($sql,'delivered = 0')!==false)$this->row['delivered']=0;if(strpos($sql,'gateway_txn_id = ?')!==false)$this->row['gateway_txn_id']=$params[0];}
        else throw new RuntimeException('Unexpected fixture write.');
        return true;
    }
}
class PaymentwallShop extends VIPShop{
    public $fake,$allowVip=true,$deliveryFailure=false;
    public function __construct($row,$cfg){$this->fake=new PaymentwallDatabase($row);parent::__construct($this->fake,$cfg);}
    public function canBuyVipLevel($username,$target){return $this->allowVip;}
    public function deliverCoins($username,$type,$amount,string $source='vipshop'){if($this->deliveryFailure)throw new RuntimeException('Fixture delivery failure.');$this->fake->balance+=$amount;}
    public function deliverVip($username,$level,$days,bool $downgrade=false){if($this->deliveryFailure)throw new RuntimeException('Fixture delivery failure.');$this->fake->balance+=$days;}
}
$checks=0;
function pwCheck($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function pwReject(callable $operation,$message){try{$operation();}catch(Throwable $error){pwCheck(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function pwSign($event,$cfg){unset($event['sig']);$event['sig']=VIPShopPaymentwall::signature($event,$cfg['paymentwall_secret_key']);return $event;}
$cfg=['active'=>true,'currency'=>'USD','site_base_url'=>'https://fixture.invalid/','gateways'=>['paymentwall'=>true,'paypal'=>false,'mercadopago'=>false,'test'=>false],
    'paypal_client_id'=>'','paypal_client_secret'=>'','paypal_email'=>'','mercadopago_access_token'=>'',
    'paymentwall_project_key'=>'public','paymentwall_secret_key'=>'private','paymentwall_widget'=>'p1_1','paymentwall_test_mode'=>false,
    'vip_durations'=>[7,30],'vips'=>[['code'=>'gold','name'=>'VIP Gold','active'=>true,'level'=>3,'days'=>30,'price'=>6]],'coins'=>[]];
$row=['order_token'=>str_repeat('a',64),'user_id'=>1,'username'=>'Player','product_name'=>'Coin pack','product_type'=>'coins','credits_type'=>'credit:1','credits_amount'=>100,
    'vip_level'=>3,'vip_days'=>30,'price'=>'6.00','currency'=>'USD','gateway'=>'paymentwall','status'=>'pending','delivered'=>0,'gateway_txn_id'=>null,'paid_at'=>null];
$event=pwSign(['uid'=>'Player','goodsid'=>$row['order_token'],'type'=>'0','ref'=>'b1234','sign_version'=>'3','slength'=>'','speriod'=>'','pw_amount'=>'6.00','pw_currency'=>'USD'],$cfg);
try{
    $reference=['uid'=>'userid','goodsid'=>'no1234','slength'=>'','speriod'=>'','type'=>'0','ref'=>'b1491808025','sign_version'=>'3'];
    pwCheck(VIPShopPaymentwall::signature($reference,'SECRET_KEY')==='fd1d78ea3efe5e93470b85943845fc0ae48f883fde88d6c1146895bb5de2a65c','Signature matches the documented v3 example.');
    pwCheck(VIPShopPaymentwall::ready($cfg),'Configured provider is ready.');$disabled=$cfg;$disabled['gateways']['paymentwall']=false;
    pwCheck(VIPShopPaymentwall::receiptEmail(' player@example.invalid  ')==='player@example.invalid','Database padding is removed before email validation.');
    pwReject(function()use($cfg){VIPShopPaymentwall::receiptEmail('');},'Payment-only receipt field rejects an empty submission.');
    pwReject(function()use($cfg){VIPShopPaymentwall::receiptEmail('invalid');},'Malformed payment email is rejected.');
    $sandboxEmail=$cfg;$sandboxEmail['paymentwall_test_mode']=true;
    pwCheck(VIPShopPaymentwall::receiptEmail('buyer@example.invalid')==='buyer@example.invalid','Players can choose a receipt email independently of their account.');
    pwReject(function()use($sandboxEmail){VIPShopPaymentwall::receiptEmail('');},'Placeholder addresses are never created for missing payment emails.');
    pwCheck(!VIPShopPaymentwall::ready($disabled),'Disabled provider is unavailable.');
    $example=$cfg;$example['site_base_url']='https://www.example.com/';
    $example['paymentwall_return_url']='https://example.com/usercp/vipshop/';
    $example['paymentwall_cancel_url']='https://example.com/usercp/vipshop/';
    $example['paymentwall_webhook_url']='https://example.com/api/payments/paymentwall-webhook.php';
    $exampleShop=new PaymentwallShop($row,$example);
    pwCheck($exampleShop->siteBaseUrl()==='https://fixture.invalid/','Example Site Base URL falls back to the detected site.');
    pwCheck($exampleShop->paymentwallWebhookUrl()==='https://fixture.invalid/api/payments/paymentwall-webhook.php','Example pingback URL falls back to this site.');
    $exampleCheckout=$exampleShop->paymentwallCheckout($row['order_token'],1,['email'=>'player@example.invalid']);
    parse_str(parse_url($exampleCheckout,PHP_URL_QUERY),$exampleParams);
    pwCheck($exampleParams['success_url']==='https://fixture.invalid/usercp/vipshop/?pw=return'&&$exampleParams['failure_url']==='https://fixture.invalid/usercp/vipshop/?pw=cancel','Example return URLs cannot redirect buyers away from this site.');
    $custom=$cfg;$custom['paymentwall_return_url']='https://fixture.invalid/thanks';$custom['paymentwall_cancel_url']='https://fixture.invalid/cancel';$custom['paymentwall_webhook_url']='https://fixture.invalid/custom-pingback';
    $customShop=new PaymentwallShop($row,$custom);
    parse_str(parse_url($customShop->paymentwallCheckout($row['order_token'],1,['email'=>'player@example.invalid']),PHP_URL_QUERY),$customParams);
    pwCheck($customParams['success_url']==='https://fixture.invalid/thanks'&&$customParams['failure_url']==='https://fixture.invalid/cancel'&&$customShop->paymentwallWebhookUrl()==='https://fixture.invalid/custom-pingback','Configured Paymentwall return and pingback URLs are used.');
    $otherGateways=$cfg;$otherGateways['site_base_url']='https://example.com/';
    $otherGateways['paypal_return_url']='https://example.com/api/vipshop/paypal.php?paypalreturn=1';
    $otherGateways['paypal_webhook_url']='https://example.com/api/vipshop/paypal.php';
    $otherGateways['mercadopago_webhook_url']='https://example.com/api/vipshop/mercadopago.php';
    $otherShop=new PaymentwallShop($row,$otherGateways);
    pwCheck($otherShop->paypalReturnUrl()==='https://fixture.invalid/api/vipshop/paypal.php?paypalreturn=1'&&$otherShop->mercadopagoWebhookUrl()==='https://fixture.invalid/api/vipshop/mercadopago.php','Old PayPal and MercadoPago example callbacks resolve to the detected site.');
    $otherGateways['mercadopago_cancel_url']='https://fixture.invalid/retry/{order_token}';
    $otherShop=new PaymentwallShop($row,$otherGateways);
    pwCheck($otherShop->mercadopagoReturnUrl('failure',$row['order_token'])==='https://fixture.invalid/retry/'.$row['order_token'],'Configured MercadoPago failure URL receives the order token.');
    $invalid=$cfg;$invalid['paymentwall_return_url']='javascript:alert(1)';
    pwReject(function()use($invalid,$row){VIPShopPaymentwall::checkout($invalid,$row,$invalid['site_base_url'],['email'=>'player@example.invalid']);},'Unsafe return URL is rejected.');
    $url=VIPShopPaymentwall::checkout($cfg,$row,$cfg['site_base_url'],['email'=>'player@example.invalid','registered_at'=>1600000000]);parse_str(parse_url($url,PHP_URL_QUERY),$params);
    pwCheck(strpos($url,'https://api.paymentwall.com/api/subscription?')===0,'Checkout uses the fixed Paymentwall host.');
    pwCheck($params['ag_external_id']===$row['order_token']&&$params['uid']==='Player'&&$params['amount']==='6.00'&&$params['ag_type']==='fixed','Signed checkout binds order, recipient, price and one-time purchase.');
    // PHP normalizes bracketed keys; compare the signature with the actual wire parameters.
    $wire=[];foreach(explode('&',parse_url($url,PHP_URL_QUERY)) as $pair){[$k,$v]=explode('=',$pair,2);$wire[rawurldecode($k)]=rawurldecode($v);}
    pwCheck(hash_equals($wire['sign'],VIPShopPaymentwall::signature($wire,'private')),'Checkout signs every profile, price and return parameter.');
    pwCheck($wire['email']==='player@example.invalid'&&$wire['history[registration_date]']==='1600000000','Account receipt and available registration date are included.');
    pwCheck(VIPShopPaymentwall::verify($event,$cfg),'Valid SHA-256 pingback is accepted.');
    pwCheck(VIPShopPaymentwall::parseQuery(http_build_query($event))===$event,'Wire pingback values survive strict parsing.');
    foreach(['uid'=>'Other','goodsid'=>str_repeat('b',64),'pw_amount'=>'1.00','pw_currency'=>'EUR','ref'=>'different','type'=>'2','sign_version'=>'2'] as $key=>$value){$bad=$event;$bad[$key]=$value;pwCheck(!VIPShopPaymentwall::verify($bad,$cfg),'Unsigned modification fails: '.$key);}
    foreach(['uid=x&uid=y','uid[]=x','uid.x=y','uid=x%00','sig=x&'.str_repeat('a',16385)] as $raw)pwReject(function()use($raw){VIPShopPaymentwall::parseQuery($raw);},'Malformed or ambiguous query is rejected.');
    foreach(['uid'=>'Other','goodsid'=>str_repeat('b',64),'pw_amount'=>'1.00','pw_currency'=>'EUR','speriod'=>'month','slength'=>'1','type'=>'12','ref'=>str_repeat('x',101),'is_test'=>'1'] as $key=>$value){$bad=$event;$bad[$key]=$value;$bad=pwSign($bad,$cfg);pwReject(function()use($bad,$row,$cfg){VIPShopPaymentwall::validate($bad,$row,$cfg);},'Signed mismatch is rejected: '.$key);}
    $shop=new PaymentwallShop($row,$cfg);$shop->paymentwallPingback($event);
    pwCheck($shop->fake->balance===100&&$shop->fake->row['status']==='paid','Confirmed payment delivers actual stored coins.');
    $shop->paymentwallPingback($event);pwCheck($shop->fake->balance===100,'Duplicate payment never delivers twice.');
    $negative=pwSign(array_replace($event,['type'=>'2']),$cfg);$shop->paymentwallPingback($negative);
    pwCheck($shop->fake->balance===0&&$shop->fake->row['status']==='refunded','Full currency refund reverses the delivered reward.');
    $shop->paymentwallPingback($negative);pwCheck($shop->fake->balance===0,'Duplicate reversal never subtracts twice.');
    pwReject(function()use($shop,$event){$shop->paymentwallPingback($event);},'Refunded orders cannot be redelivered by an old positive pingback.');
    $early=new PaymentwallShop($row,$cfg);$early->paymentwallPingback($negative);pwCheck($early->fake->row['status']==='refunded'&&$early->fake->balance===0,'Reversal before payment is retained without delivering goods.');
    pwReject(function()use($early,$event){$early->paymentwallPingback($event);},'Out-of-order positive cannot reinstate a reversed purchase.');
    $vipRow=$row;$vipRow['product_type']='vip';$vip=new PaymentwallShop($vipRow,$cfg);$vip->paymentwallPingback($event);$vip->paymentwallPingback($negative);
    pwCheck($vip->fake->balance===30&&$vip->fake->row['status']==='refund_review','VIP refund retains current benefits for staff review.');
    $partial=new PaymentwallShop($row,$cfg);$partial->paymentwallPingback($event);$partial->paymentwallPingback(pwSign(array_replace($event,['type'=>'220']),$cfg));
    pwCheck($partial->fake->balance===100&&$partial->fake->row['status']==='refund_review','Partial refund enters review without subtracting the full reward.');
    $pending=new PaymentwallShop($row,$cfg);$pending->paymentwallPingback(pwSign(array_replace($event,['type'=>'200']),$cfg));
    pwCheck($pending->fake->balance===0&&$pending->fake->row['status']==='pending','Risk review does not deliver.');
    $pending->paymentwallPingback(pwSign(array_replace($event,['type'=>'201']),$cfg));pwCheck($pending->fake->balance===100,'Approved risk review delivers once.');
    $fail=new PaymentwallShop($row,$cfg);$fail->fake->fail=true;pwReject(function()use($fail,$event){$fail->paymentwallPingback($event);},'Failed paid-state write is retriable.');
    pwCheck($fail->fake->balance===0&&$fail->fake->row['status']==='pending','Database failure rolls back rewards and order state.');
    $fail->fake->fail=false;$fail->paymentwallPingback($event);pwCheck($fail->fake->balance===100,'Retry after failed delivery succeeds.');
    $duplicate=new PaymentwallShop($row,$cfg);$duplicate->fake->duplicate=true;pwReject(function()use($duplicate,$event){$duplicate->paymentwallPingback($event);},'A transaction used by another order cannot deliver.');
    $other=pwSign(array_replace($event,['ref'=>'b999']),$cfg);pwReject(function()use($fail,$other){$fail->paymentwallPingback($other);},'Different transaction cannot replace a paid order.');
    $testReference=pwSign(array_replace($event,['ref'=>'t1234567890']),$cfg);pwReject(function()use($row,$cfg,$testReference){(new PaymentwallShop($row,$cfg))->paymentwallPingback($testReference);},'Sandbox transaction reference cannot deliver in live mode without a test flag.');
    pwReject(function()use($row,$cfg){(new PaymentwallShop($row,$cfg))->completeVerifiedOrder($row['order_token'],'b1234','paymentwall');},'Direct fulfillment requires signed Paymentwall evidence.');
    $outstanding=new PaymentwallShop($row,$disabled);$outstanding->paymentwallPingback($event);pwCheck($outstanding->fake->balance===100,'Disabling new checkout retains fulfillment for outstanding signed payments.');
    $sandbox=$cfg;$sandbox['paymentwall_test_mode']=true;$_SESSION=['username'=>'Player'];$shop=new PaymentwallShop($row,$sandbox);
    pwCheck(!isset($shop->availableGateways()['paymentwall']),'Test checkout is hidden from ordinary players.');
    $_SESSION=['username'=>'Admin'];pwCheck(isset($shop->availableGateways()['paymentwall']),'Test checkout is available to administrators.');
    $adminRow=$row;$adminRow['username']='Admin';$test=pwSign(array_replace($event,['uid'=>'Admin','is_test'=>'1','ref'=>'t1234']),$sandbox);
    $admin=new PaymentwallShop($adminRow,$sandbox);$admin->paymentwallPingback($test);pwCheck($admin->fake->balance===100,'Explicit administrator test payment can deliver.');
    $tool=pwSign(array_replace($test,['ref'=>'b1493096790']),$sandbox);
    $toolShop=new PaymentwallShop($adminRow,$sandbox);$toolShop->paymentwallPingback($tool);$toolShop->paymentwallPingback($tool);
    pwCheck($toolShop->fake->balance===100&&$toolShop->fake->row['gateway_txn_id']==='t:b1493096790','The Test Pingback Tool accepts ordinary references and stays in the sandbox namespace.');
    $toolShop->paymentwallPingback(pwSign(array_replace($tool,['type'=>'2']),$sandbox));
    pwCheck($toolShop->fake->balance===0&&$toolShop->fake->row['status']==='refunded','Test Pingback Tool reversals use the same normalized reference.');
    pwReject(function()use($adminRow,$cfg,$tool){(new PaymentwallShop($adminRow,$cfg))->paymentwallPingback($tool);},'Test Pingback Tool cannot credit a live order.');
    pwReject(function()use($row,$sandbox,$tool){$tool=pwSign(array_replace($tool,['uid'=>'Player']),$sandbox);(new PaymentwallShop($row,$sandbox))->paymentwallPingback($tool);},'Test Pingback Tool cannot credit non-administrator accounts.');
    $longTool=pwSign(array_replace($tool,['ref'=>str_repeat('b',100)]),$sandbox);
    $longShop=new PaymentwallShop($adminRow,$sandbox);$longShop->paymentwallPingback($longTool);$longShop->paymentwallPingback($longTool);
    pwCheck(strlen($longShop->fake->row['gateway_txn_id'])<=100&&$longShop->fake->balance===100,'Sandbox references fit the existing SQL transaction column and remain idempotent.');
    $url=VIPShopPaymentwall::checkout($sandbox,$adminRow,$cfg['site_base_url'],['email'=>'buyer@example.invalid']);parse_str(parse_url($url,PHP_URL_QUERY),$testParams);
    pwCheck($testParams['test_mode']==='1'&&$testParams['ps']==='test','Sandbox checkout explicitly selects the test payment method.');
    $create=new PaymentwallShop($row,$cfg);$_SERVER['REMOTE_ADDR']='127.0.0.1';$token=$create->createOrder(1,'Player','gold','paymentwall',1,7);
    pwCheck(strlen($token)===64&&$create->fake->row['gateway']==='paymentwall'&&$create->fake->row['price']===1.4,'Real order creation accepts Paymentwall and retains calculated duration pricing.');
}finally{if(is_file($fixture.'/vipshop.log'))unlink($fixture.'/vipshop.log');rmdir($fixture);}
echo "PASS: $checks Paymentwall checkout, pingback authentication, atomic delivery and refund checks. No live charges or database writes.\n";
