<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.vipshop.php';
use WebEngine\Backend\Payments\Stripe\Gateway;
use WebEngine\Backend\Payments\Stripe\Service;
define('ZendaWeb_VIPSHOP_ORDERS','fixture_orders');
define('__PATH_LOGS__',sys_get_temp_dir().DIRECTORY_SEPARATOR);
function check_value($value){return $value!==null&&$value!=='';}
function canAccessAdminCP($username){return $username==='Admin';}
function backend(){return new class {public function root(){return dirname(__DIR__,2);} public function config(){return new class {public function legacy(){return ['SQL_DB_NAME'=>'Fixture'];}};}};}
$checks=0;
function stripeCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function stripeReject(callable $work,string $label):void{try{$work();}catch(Throwable $error){stripeCheck(true,$label);return;}throw new RuntimeException('FAIL expected rejection: '.$label);}
class StripeTransaction {
    private $db;private $snapshot;public bool $active=false;public bool $failCommit=false;
    public function __construct($db){$this->db=$db;}
    public function beginTransaction(){if($this->active)throw new RuntimeException('Nested transaction');$this->snapshot=[$this->db->row,$this->db->goods];return $this->active=true;}
    public function inTransaction(){return $this->active;}
    public function commit(){if($this->failCommit)return false;$this->active=false;return true;}
    public function rollBack(){[$this->db->row,$this->db->goods]=$this->snapshot;$this->active=false;return true;}
}
class StripeDatabase {
    public array $row;public StripeTransaction $db;public int $goods=0;public bool $duplicate=false;public bool $failWrite=false;
    public function __construct(array $row){$this->row=$row;$this->db=new StripeTransaction($this);}
    public function fetchOneOrFail($sql,$params=[]){
        if(strpos($sql,'@@TRANCOUNT')!==false)return ['transaction_count'=>$this->db->active?1:0,'transaction_state'=>1];
        if(strpos($sql,'order_token <>')!==false)return $this->duplicate?['order_id'=>2]:null;
        if(($params[0]??null)!==$this->row['order_token'])return null;
        if(isset($params[1])&&(int)$params[1]!==$this->row['user_id'])return null;
        return $this->row;
    }
    public function query($sql,$params=[]){
        if($this->failWrite)return false;
        if(strpos($sql,"status = 'paid'")!==false){$this->row['status']='paid';$this->row['delivered']=1;$this->row['paid_at']='2026-10-25';$this->row['gateway_txn_id']=$params[0];}
        elseif(strpos($sql,"status = 'refund_review'")!==false)$this->row['status']='refund_review';
        elseif(strpos($sql,'SET gateway_txn_id = ?')!==false)$this->row['gateway_txn_id']=$params[0];
        else throw new RuntimeException('Unexpected fixture write');
        return true;
    }
}
class StripeShop extends VIPShop {
    public StripeDatabase $fake;public bool $deliveryFailure=false;public bool $allowVip=true;
    public function __construct(array $row,array $cfg){$this->fake=new StripeDatabase($row);parent::__construct($this->fake,$cfg);}
    public function isActive(){return true;}
    public function canBuyVipLevel($username,$level){return $this->allowVip;}
    public function deliverVip($username,$level,$days,bool $allowDowngrade=false){if($this->deliveryFailure)throw new RuntimeException('Delivery failed');$this->fake->goods+=$days;}
    public function deliverCoins($username,$type,$amount,string $source='vipshop'){if($this->deliveryFailure)throw new RuntimeException('Delivery failed');$this->fake->goods+=$amount;}
    public function creditReference($type):string{return $type;}
}
class Validator {public static function UnsignedNumber($value){return is_numeric($value)&&$value>0;}}
$cfg=['stripe_test_mode'=>true,'stripe_secret_key'=>'sk_test_fixture','stripe_webhook_secret'=>'whsec_fixture','gateways'=>['stripe'=>true],
    'paypal_client_id'=>'','paypal_client_secret'=>'','paypal_email'=>'','mercadopago_access_token'=>'','site_base_url'=>'https://fixture.invalid/'];
$token=str_repeat('a',64);
$row=['order_token'=>$token,'user_id'=>1,'username'=>'Admin','product_name'=>'VIP Gold','product_type'=>'vip','vip_level'=>3,'vip_days'=>30,
    'credits_type'=>'credit:1','credits_amount'=>100,'price'=>'10.00','currency'=>'USD','gateway'=>'stripe','gateway_txn_id'=>null,'status'=>'pending','delivered'=>0,'paid_at'=>null];
$open=['id'=>'cs_test_fixture','object'=>'checkout.session','mode'=>'payment','livemode'=>false,'amount_total'=>1000,'currency'=>'usd',
    'client_reference_id'=>$token,'metadata'=>['webengine_order'=>$token],'status'=>'open','payment_status'=>'unpaid','payment_intent'=>null,'url'=>'https://checkout.stripe.com/c/pay/cs_test_fixture'];
$paid=$open;$paid['status']='complete';$paid['payment_status']='paid';$paid['payment_intent']='pi_fixture';
$event=['id'=>'evt_fixture','type'=>'checkout.session.completed','livemode'=>false,'data'=>['object'=>$paid]];
$calls=[];
$client=new Gateway($cfg,static function($method,$url,$headers,$body)use(&$calls,$open){$calls[]=[$method,$url,$headers,$body];return [200,json_encode($open)];});
$_SESSION=['username'=>'Admin'];
stripeCheck(Gateway::ready($cfg),'Matching enabled test credentials are ready');
$bad=$cfg;$bad['stripe_secret_key']='sk_live_fixture';stripeCheck(!Gateway::ready($bad),'Wrong environment key is rejected');
$bad=$cfg;$bad['gateways']['stripe']=false;stripeCheck(!Gateway::ready($bad),'Disabled gateway is hidden');
foreach(['USD'=>1001,'EUR'=>1001,'CLP'=>10] as $currency=>$expected)stripeCheck(Gateway::minor($currency==='CLP'?'10.00':'10.01',$currency)===$expected,'Exact minor units '.$currency);
foreach([['10.01','CLP'],['1.001','USD'],['-1','USD'],['1e2','USD'],['NaN','USD'],['0','USD'],['1','JPY'],[[],'USD']] as $args)stripeReject(static function()use($args){Gateway::minor(...$args);},'Malformed or unsupported money rejected');
$body=json_encode($event);$now=1792966047;$sign=static function($raw,$time)use($cfg){return 't='.$time.',v1='.hash_hmac('sha256',$time.'.'.$raw,$cfg['stripe_webhook_secret']);};
stripeCheck(Gateway::event($body,$sign($body,$now),$cfg['stripe_webhook_secret'],true,$now)===$event,'Valid signature accepts exact raw body');
stripeCheck(Gateway::event($body,$sign($body,$now).',v1='.str_repeat('0',64),$cfg['stripe_webhook_secret'],true,$now)===$event,'Multiple v1 signatures support rotation');
foreach([[$body.' ',$sign($body,$now),true,$now],[$body,$sign($body,$now-301),true,$now],[$body,$sign($body,$now+301),true,$now],[$body,$sign($body,$now),false,$now],[$body,'v1='.str_repeat('0',64),true,$now],[$body,$sign($body,$now).',t='.$now,true,$now]] as $args)stripeReject(static function()use($args,$cfg){Gateway::event($args[0],$args[1],$cfg['stripe_webhook_secret'],$args[2],$args[3]);},'Tampering, expired/future signatures and mode mismatch rejected');
stripeReject(static function()use($sign,$cfg,$now){Gateway::event('{',$sign('{',$now),$cfg['stripe_webhook_secret'],true,$now);},'Authenticated malformed JSON rejected');
stripeCheck(Gateway::validateSession($paid,$row,true)==='test:cs_test_fixture','Paid session matches immutable order');
$tooLong=$paid;$tooLong['id']='cs_test_'.str_repeat('x',100);stripeReject(static function()use($tooLong){Gateway::binding($tooLong);},'Oversized transaction references cannot be truncated by legacy schema');
foreach(['amount_total'=>999,'currency'=>'eur','client_reference_id'=>str_repeat('b',64),'livemode'=>true,'mode'=>'subscription','payment_status'=>'unpaid','status'=>'open','payment_intent'=>''] as $field=>$value){$bad=$paid;$bad[$field]=$value;stripeReject(static function()use($bad,$row){Gateway::validateSession($bad,$row,true);},'Session mismatch rejected: '.$field);}
foreach(['http://checkout.stripe.com/pay','https://checkout.stripe.com.evil.invalid/pay','https://user@checkout.stripe.com/pay','https://checkout.stripe.com:443/pay'] as $url)stripeReject(static function()use($url){Gateway::checkoutUrl($url);},'Unsafe redirect rejected');
stripeReject(static function()use($client){$client->request('GET','https://evil.invalid');},'Credentials cannot leave fixed Stripe host');
stripeReject(static function()use($client){$client->request('GET','/v1/checkout/sessions/cs_test_x?evil=1');},'Arbitrary API paths rejected');
$shop=new StripeShop($row,$cfg);
stripeCheck(isset($shop->availableGateways()['stripe']),'Admin can use test checkout');
$_SESSION=['username'=>'Player'];stripeCheck(!isset($shop->availableGateways()['stripe']),'Player cannot use test checkout');
$_SESSION=['username'=>'Admin'];
stripeReject(static function()use($shop,$token,$client){$shop->stripeCheckout($token,2,$client);},'Wrong account cannot open checkout');
stripeCheck($shop->stripeCheckout($token,1,$client)===$open['url'],'Checkout binds session before redirect');
stripeCheck($shop->fake->row['gateway_txn_id']==='test:cs_test_fixture','Session binding stored');
stripeCheck(!$shop->switchOrderGateway($token,'paypal',1),'Bound Stripe orders cannot switch provider');
parse_str($calls[0][3],$payload);
stripeCheck($payload['line_items'][0]['price_data']['unit_amount']==='1000'&&$payload['line_items'][0]['quantity']==='1','Stripe receives saved discounted total exactly once');
stripeCheck($payload['metadata']['webengine_order']===$token&&$payload['payment_intent_data']['metadata']['webengine_order']===$token,'Session and payment intent carry immutable order reference');
stripeCheck($payload['adaptive_pricing']['enabled']==='false','Automatic currency conversion cannot change validated price');
stripeCheck(in_array('Idempotency-Key: vipstore-stripe-test-'.$token,$calls[0][2],true),'Stable per-order request key');
$shop->stripeCheckout($token,1,$client);stripeCheck($calls[1][0]==='GET','Retry retrieves the bound session without making another payment');
stripeCheck($shop->stripeEvent($event,$client)==='delivered'&&$shop->fake->goods===30,'Verified payment grants purchased VIP duration');
stripeCheck($shop->stripeEvent($event,$client)==='delivered'&&$shop->fake->goods===30,'Repeated event cannot double-credit VIP days');
$base=$row;$base['gateway_txn_id']='test:cs_test_fixture';
$coins=$base;$coins['product_type']='coins';$coinShop=new StripeShop($coins,$cfg);$coinShop->stripeEvent($event,$client);stripeCheck($coinShop->fake->goods===100,'Currency packs share atomic fulfillment');
foreach(['delivery','write','commit','duplicate','downgrade'] as $failure){
    $broken=new StripeShop($base,$cfg);
    if($failure==='delivery')$broken->deliveryFailure=true;
    if($failure==='write')$broken->fake->failWrite=true;
    if($failure==='commit')$broken->fake->db->failCommit=true;
    if($failure==='duplicate')$broken->fake->duplicate=true;
    if($failure==='downgrade')$broken->allowVip=false;
    stripeReject(static function()use($broken,$event,$client){$broken->stripeEvent($event,$client);},'Failed fulfillment propagates for retry: '.$failure);
    stripeCheck($broken->fake->goods===0&&$broken->fake->row['status']==='pending'&&!$broken->fake->db->active,'Failed transaction rolls back: '.$failure);
    $broken->deliveryFailure=false;$broken->fake->failWrite=false;$broken->fake->db->failCommit=false;$broken->fake->duplicate=false;$broken->allowVip=true;
    $broken->stripeEvent($event,$client);stripeCheck($broken->fake->goods===30,'Retry recovers once: '.$failure);
}
$unbound=new StripeShop($row,$cfg);stripeReject(static function()use($unbound,$event,$client){$unbound->stripeEvent($event,$client);},'Early callback retries until checkout binding is committed');
$pending=$event;$pending['data']['object']['payment_status']='unpaid';$pendingShop=new StripeShop($base,$cfg);stripeCheck($pendingShop->stripeEvent($pending,$client)==='pending'&&$pendingShop->fake->goods===0,'Unpaid completion cannot grant goods');
$pending['type']='checkout.session.async_payment_succeeded';$pending['data']['object']=$paid;stripeCheck($pendingShop->stripeEvent($pending,$client)==='delivered','Delayed success can fulfill');
$foreign=$event;unset($foreign['data']['object']['metadata']['webengine_order']);stripeCheck($shop->stripeEvent($foreign,$client)==='ignored','Other applications ignored');
foreach(['checkout.session.expired','checkout.session.async_payment_failed'] as $type){$negative=$event;$negative['type']=$type;stripeCheck($shop->stripeEvent($negative,$client)==='unpaid'&&$shop->fake->goods===30,'Late negative event cannot undo fulfillment');}
$reversalClient=new Gateway($cfg,static function($method,$url)use($paid,$token){return [200,json_encode(strpos($url,'payment_intents')!==false?['id'=>'pi_fixture','livemode'=>false,'metadata'=>['webengine_order'=>$token]]:$paid)];});
foreach(['charge.refunded','charge.dispute.created'] as $type){
    $reviewShop=new StripeShop($base,$cfg);$reversal=$event;$reversal['type']=$type;$reversal['data']['object']=['payment_intent'=>'pi_fixture','amount_refunded'=>500];
    stripeCheck($reviewShop->stripeEvent($reversal,$reversalClient)==='review'&&$reviewShop->fake->row['status']==='refund_review','Reversal before success blocks future delivery: '.$type);
    stripeCheck($reviewShop->stripeEvent($event,$client)==='review'&&$reviewShop->fake->goods===0,'Late positive event cannot reinstate reversed purchase');
    stripeCheck($reviewShop->stripeEvent($reversal,$reversalClient)==='review','Duplicate reversal is safe');
}
$review=$event;$review['type']='charge.refunded';$review['data']['object']=['payment_intent'=>'pi_fixture','amount_refunded'=>1000];
$shop->stripeEvent($review,$reversalClient);stripeCheck($shop->fake->row['status']==='refund_review'&&$shop->fake->goods===30,'Refund retains existing VIP for staff review');
$disabled=$cfg;$disabled['gateways']['stripe']=false;
$disabledClient=new Gateway($disabled,static function($method,$url)use($paid,$token){return [200,json_encode(strpos($url,'payment_intents')!==false?['id'=>'pi_fixture','livemode'=>false,'metadata'=>['webengine_order'=>$token]]:$paid)];});
$disabledShop=new StripeShop($base,$disabled);
stripeCheck($disabledShop->stripeEvent($review,$disabledClient)==='review','Disabling new checkouts does not strand outstanding reversals');
stripeReject(static function()use($disabledClient,$row){$disabledClient->create($row,'https://fixture.invalid/');},'Disabled gateway cannot create new sessions');
$bindingFailure=new StripeShop($row,$cfg);$bindingFailure->fake->failWrite=true;
stripeReject(static function()use($bindingFailure,$token,$client){$bindingFailure->stripeCheckout($token,1,$client);},'Checkout never exposes a URL when local binding write fails');
stripeCheck($bindingFailure->fake->row['gateway_txn_id']===null&&!$bindingFailure->fake->db->active,'Binding failure rolls back');
$expired=$open;$expired['status']='expired';$expired['url']=null;
$expiredClient=new Gateway($cfg,static function()use($expired){return [200,json_encode($expired)];});
stripeReject(static function()use($expiredClient,$token,$base,$cfg){(new StripeShop($base,$cfg))->stripeCheckout($token,1,$expiredClient);},'Expired bound checkout cannot be replaced');
$badResponse=new Gateway($cfg,static function(){return [401,'{"error":{"message":"PRIVATE-STRIPE-DETAIL"}}'];});
try{$badResponse->request('GET','/v1/payment_intents/pi_fixture');throw new LogicException('Expected transport rejection');}
catch(RuntimeException $error){stripeCheck(strpos($error->getMessage(),'PRIVATE-STRIPE-DETAIL')===false,'Provider diagnostics are not exposed to customers');}
stripeReject(static function()use($shop,$token,$client){$shop->stripeCheckout($token,1,$client);},'Reviewed purchase cannot create new checkout');
$root=dirname(__DIR__,2);
$webhook=file_get_contents($root.'/includes/payments/stripe/webhook.php');
stripeCheck(strpos($webhook,'Gateway::event')<strpos($webhook,'Runtime::boot(false)'),'Signature is checked before callback database runtime boot');
$checkout=file_get_contents($root.'/includes/payments/stripe/checkout.php');
stripeCheck(strpos($checkout,"if(\$method==='POST')")<strpos($checkout,'stripeCheckout(')&&strpos($checkout,'csrf_validate()')<strpos($checkout,'stripeCheckout('),'Checkout creation requires POST and CSRF');
stripeCheck(strpos(file_get_contents($root.'/includes/backend/src/Payments/Endpoint.php'),"'stripe' => \$webhook")!==false,'Canonical provider dispatch includes Stripe');
foreach(['api/payments/stripe.php','api/payments/stripe-webhook.php','api/vipshop/stripe.php','api/vipshop/stripe-webhook.php'] as $file)stripeCheck(is_file($root.'/'.$file),'Public adapter exists: '.$file);
echo "PASS: $checks Stripe protocol, checkout, atomic fulfillment, rollback, retry and reversal checks. Synthetic fixtures only; no HTTP, charges or game writes.\n";