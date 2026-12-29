<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/classes/class.vipshop.php';
require_once dirname(__DIR__, 2).'/includes/classes/class.mercadopagowebhook.php';
define('ZendaWeb_VIPSHOP_ORDERS', 'orders');
function backend() { return new class { public function config() { return new class { public function legacy() { return ['SQL_DB_NAME'=>'Fixture']; } }; } }; }

class TestTransaction {
	public $owner, $snapshot, $active = false;
	function beginTransaction() { $this->snapshot = array($this->owner->row, $this->owner->balance); return $this->active = true; }
	function commit() { $this->active = false; return true; }
	function inTransaction() { return $this->active; }
	function rollBack() { list($this->owner->row, $this->owner->balance) = $this->snapshot; $this->active = false; }
}
class TestDatabase {
	public $db, $row, $balance = 0, $failUpdate = false, $duplicate = false;
	function __construct($row) { $this->row = $row; $this->db = new TestTransaction(); $this->db->owner = $this; }
	function fetchOneOrFail($sql, $params = array()) {
		if(strpos($sql, '@@TRANCOUNT') !== false) return array('transaction_count'=>$this->db->active ? 1 : 0, 'transaction_state'=>$this->db->active ? 1 : 0);
		if(strpos($sql, 'order_token <>') !== false) return $this->duplicate ? array('order_id' => 2) : null;
		if(strpos($sql, 'FROM orders') !== false) return ($params[0] ?? null) === $this->row['order_token'] ? $this->row : null;
		throw new LogicException('Unexpected fixture database read.');
	}
	function query_fetch_single($sql, $params) { return $this->fetchOneOrFail($sql, $params); }
	function query($sql, $params) {
		if($this->failUpdate) return false;
		if(strpos($sql, "SET status = 'paid'") === false || ($params[1] ?? null) !== $this->row['order_token']) throw new LogicException('Unexpected fixture database write.');
		$this->row['status'] = 'paid'; $this->row['delivered'] = 1; $this->row['gateway_txn_id'] = $params[0];
		$this->row['paid_at'] = $this->row['paid_at'] ?? '2026-10-02 12:00:00';
		return true;
	}
}
class TestShop extends VIPShop {
	public $fake, $deliveryFailure = false, $allowVip = true;
	function __construct($row) {
		$this->fake = new TestDatabase($row);
		parent::__construct($this->fake, array());
	}
	function getOrderByToken($token) { return $token === $this->fake->row['order_token'] ? $this->fake->row : null; }
	function deliverCoins($user, $type, $amount, string $source = 'vipshop') { if($this->deliveryFailure) throw new Exception('Simulated delivery failure'); $this->fake->balance += $amount; }
	function deliverVip($user, $level, $days, bool $allowDowngrade = false) { if($this->deliveryFailure) throw new Exception('Simulated delivery failure'); $this->fake->balance += $days; }
	function canBuyVipLevel($user, $level) { return $this->allowVip; }
}
// The production logger needs a writable directory; keep test logs outside the website.
define('__PATH_LOGS__', sys_get_temp_dir().DIRECTORY_SEPARATOR);
$token = str_repeat('a', 64);
$row = array('order_token'=>$token, 'username'=>'test', 'product_type'=>'coins', 'product_name'=>'Coins', 'credits_type'=>'wcoinc', 'credits_amount'=>900, 'vip_level'=>3, 'vip_days'=>30, 'price'=>3, 'currency'=>'USD', 'gateway'=>'mercadopago', 'status'=>'pending', 'delivered'=>0, 'gateway_txn_id'=>null);
$payment = array('id'=>181570491590, 'external_reference'=>$token, 'collector_id'=>136993866, 'status'=>'approved', 'transaction_amount'=>4566, 'currency_id'=>'ARS', 'transaction_amount_refunded'=>0, 'order'=>array('id'=>'44847734521'));
$merchant = array('id'=>44847734521, 'external_reference'=>$token, 'collector'=>array('id'=>136993866), 'preference_id'=>'136993866-test', 'total_amount'=>4566, 'paid_amount'=>4566, 'payments'=>array(array('id'=>181570491590, 'status'=>'approved', 'transaction_amount'=>4566)));
$preference = array('external_reference'=>$token, 'collector_id'=>136993866, 'items'=>array(array('currency_id'=>'USD', 'unit_price'=>3, 'quantity'=>1)));
$event = json_decode('{"action":"payment.created","api_version":"v1","data":{"id":"181570491590"},"date_created":"2026-09-30T09:11:59Z","id":39483368047414130,"live_mode":true,"type":"payment","user_id":"136993866"}', true, 512, JSON_BIGINT_AS_STRING);
$tests = 0;
function expect($condition, $label) { global $tests; if(!$condition) throw new Exception('FAIL: '.$label); $tests++; echo 'PASS: '.$label.PHP_EOL; }
function handler($shop, $payment, $merchant, $preference, $apiFailure=false) {
	return new MercadoPagoWebhook($shop, function($method, $url) use ($payment, $merchant, $preference, $apiFailure) {
		if($apiFailure) return array(500, null);
		if(strpos($url, '/v1/payments/') !== false) return array(200, $payment);
		if(strpos($url, '/merchant_orders/') !== false) return array(200, $merchant);
		return array(200, $preference);
	}, function($event, $detail) {});
}
$shop = new TestShop($row); $h = handler($shop, $payment, $merchant, $preference);
expect($h->handle($event) === array(200,'ok') && $shop->fake->balance === 900 && $shop->fake->row['status'] === 'paid', 'Exact user payload: verified USD to ARS conversion delivers coins');
expect($h->handle($event) === array(200,'ok') && $shop->fake->balance === 900, 'Duplicate notification does not credit twice');
$historical=$row; $historical['status']='paid'; $historical['delivered']=1; $historical['paid_at']=null;
$historyShop=new TestShop($historical);
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event) === array(200,'ok') && $historyShop->fake->row['gateway_txn_id']===(string)$payment['id'] && !empty($historyShop->fake->row['paid_at']) && $historyShop->fake->balance===0, 'Verified historical paid purchase saves missing evidence without delivering again');
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event) === array(200,'ok') && $historyShop->fake->balance===0, 'Historical verification retries never resend rewards');
$vipHistory=$historical; $vipHistory['product_type']='vip'; $historyShop=new TestShop($vipHistory); $historyShop->allowVip=false;
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event) === array(200,'ok') && $historyShop->fake->balance===0, 'Historical VIP verification records payment without adding days or rechecking current VIP');
$historyShop=new TestShop($historical); $historyShop->fake->failUpdate=true;
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->row['gateway_txn_id']===null && $historyShop->fake->balance===0, 'Evidence write failure rolls back historical verification');
$historyShop=new TestShop($historical); $historyShop->fake->duplicate=true;
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->row['gateway_txn_id']===null, 'Historical verification cannot reuse a transaction assigned to another order');
$historyShop=new TestShop($historical); $historyShop->fake->row['gateway_txn_id']='another-payment';
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->row['gateway_txn_id']==='another-payment', 'Historical verification cannot overwrite an existing transaction');
$historyShop=new TestShop($historical); $historyShop->fake->row['status']='refunded';
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->row['status']==='refunded', 'Historical verification cannot reinstate a refunded purchase');
$historyShop=new TestShop($historical); $historyShop->fake->row['delivered']=0;
expect(handler($historyShop,$payment,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->balance===0, 'Inconsistent paid but undelivered history requires manual review');
$historyShop=new TestShop($historical); $underpaid=$payment; $underpaid['currency_id']='USD'; $underpaid['transaction_amount']=1;
expect(handler($historyShop,$underpaid,$merchant,$preference)->handle($event)[0]===503 && $historyShop->fake->row['gateway_txn_id']===null, 'Historical evidence still requires provider amount validation');
$historyShop=new TestShop($row);
try{$historyShop->completeVerifiedOrder($token,(string)$payment['id'],'mercadopago',null,true);throw new Exception('Evidence-only mode delivered an unpaid purchase');}catch(Exception $error){expect($error->getMessage()==='Evidence-only reconciliation requires an already paid, delivered purchase.' && $historyShop->fake->balance===0,'Evidence-only reconciliation refuses pending orders without delivery');}
$historyShop=new TestShop($historical);
$historyShop->completeVerifiedOrder($token,(string)$payment['id'],'mercadopago',null,true);
expect($historyShop->fake->balance===0 && $historyShop->fake->row['gateway_txn_id']===(string)$payment['id'],'Evidence-only mode records confirmed historical payment without adding rewards');
$vipRow = $row; $vipRow['product_type']='vip';
$vip = new TestShop($vipRow);
expect(handler($vip,$payment,$merchant,$preference)->handle($event) === array(200,'ok') && $vip->fake->balance === 30, 'VIP purchase delivers saved duration');
$vip = new TestShop($vipRow); $vip->allowVip=false;
expect(handler($vip,$payment,$merchant,$preference)->handle($event)[0] === 503 && $vip->fake->balance === 0, 'VIP downgrade blocked');
$shop = new TestShop($row); $shop->fake->failUpdate=true;
expect(handler($shop,$payment,$merchant,$preference)->handle($event)[0] === 503 && $shop->fake->balance === 0 && $shop->fake->row['delivered'] === 0, 'Paid-status failure rolls back credited coins');
$shop->fake->failUpdate=false;
expect(handler($shop,$payment,$merchant,$preference)->handle($event)[0] === 200 && $shop->fake->balance === 900, 'Retry after rollback delivers once');
$shop = new TestShop($row); $shop->deliveryFailure=true;
expect(handler($shop,$payment,$merchant,$preference)->handle($event) === array(503,'retry') && $shop->fake->row['status'] === 'pending', 'Delivery failure requests retry and preserves order');
$shop = new TestShop($row);
expect(handler($shop,$payment,$merchant,$preference,true)->handle($event)[0] === 503 && $shop->fake->balance === 0, 'API outage requests retry');
$bad = $preference; $bad['items'][0]['unit_price']=1;
expect(handler($shop,$payment,$merchant,$bad)->handle($event)[0] === 503 && $shop->fake->balance === 0, 'Different original checkout price blocked');
$bad = $merchant; $bad['external_reference']=str_repeat('b',64);
expect(handler($shop,$payment,$bad,$preference)->handle($event)[0] === 503, 'Different merchant order reference blocked');
$same = $payment; $same['currency_id']='USD'; $same['transaction_amount']=3;
expect(handler($shop,$same,$merchant,$preference)->handle($event)[0] === 200 && $shop->fake->balance === 900, 'Same currency approved payment delivers');
$shop = new TestShop($row); $same['transaction_amount']=1;
expect(handler($shop,$same,$merchant,$preference)->handle($event)[0] === 503 && $shop->fake->balance === 0, 'Same currency underpayment blocked');
$pending=$payment; $pending['status']='pending';
expect(handler($shop,$pending,$merchant,$preference)->handle($event)[0] === 200 && $shop->fake->balance === 0, 'Pending payment does not deliver');
$other=$payment; $other['external_reference']=str_repeat('b',64);
expect(handler($shop,$other,$merchant,$preference)->handle($event) === array(200,'unrelated_payment'), 'Unrelated payments ignored');
$shop->fake->duplicate=true;
expect(handler($shop,$payment,$merchant,$preference)->handle($event)[0] === 503 && $shop->fake->balance === 0, 'Payment assigned to another purchase blocked');
$shop = new TestShop($row); $shop->fake->row['status']='processing';
expect(handler($shop,$payment,$merchant,$preference)->handle($event)[0] === 503 && $shop->fake->balance === 0, 'Concurrent in-progress delivery blocked');
expect($h->handle(null) === array(400,'invalid_json'), 'Invalid JSON rejected');
$orderShop = new TestShop($row);
$remote=array('id'=>'ORD123', 'external_reference'=>$token, 'currency_id'=>'USD', 'status'=>'processed', 'status_detail'=>'accredited', 'total_amount'=>'3.00', 'total_paid_amount'=>'3.00', 'transactions'=>array('payments'=>array(array('id'=>'PAY123','status'=>'processed','status_detail'=>'accredited','paid_amount'=>'3.00'))));
$orderHandler = new MercadoPagoWebhook($orderShop, function() use ($remote) { return array(200,$remote); }, function() {});
expect($orderHandler->handle(array('type'=>'order','action'=>'order.processed','data'=>array('id'=>'ORD123'))) === array(200,'ok') && $orderShop->fake->balance === 900, 'Orders API processed event reads nested accredited transactions');
echo $tests.' checks passed.'.PHP_EOL;
