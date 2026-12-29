<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/classes/class.vipshop.php';
define('ZendaWeb_VIPSHOP_ORDERS', 'orders');
define('__PATH_LOGS__', sys_get_temp_dir().DIRECTORY_SEPARATOR);
function backend() { return new class { public function config() { return new class { public function legacy() { return ['SQL_DB_NAME'=>'Fixture']; } }; } }; }
$checks = 0;
function teCheck($condition, $label) { global $checks; if(!$condition) throw new Exception('FAIL: '.$label); $checks++; echo 'PASS: '.$label.PHP_EOL; }
function teReject($fn, $label) { try { $fn(); } catch(Throwable $e) { teCheck(true, $label); return; } throw new Exception('FAIL (not rejected): '.$label); }
class TebexTestTransaction {
	public $owner, $snapshot, $active = false;
	function beginTransaction() { $this->snapshot = array($this->owner->row, $this->owner->balance); return $this->active = true; }
	function commit() { $this->active = false; return true; }
	function inTransaction() { return $this->active; }
	function rollBack() { list($this->owner->row, $this->owner->balance) = $this->snapshot; $this->active = false; }
}
class TebexTestDatabase {
	public $db, $row, $balance = 0, $failUpdate = false, $duplicate = false;
	function __construct($row) { $this->row = $row; $this->db = new TebexTestTransaction(); $this->db->owner = $this; }
	function fetchOneOrFail($sql, $params = array()) {
		if(strpos($sql, '@@TRANCOUNT') !== false) return array('transaction_count'=>$this->db->active ? 1 : 0, 'transaction_state'=>$this->db->active ? 1 : 0);
		if(strpos($sql, 'order_token <>') !== false) return $this->duplicate ? array('order_id'=>2) : null;
		if(strpos($sql, 'FROM orders') !== false) return ($params[0] ?? null) === $this->row['order_token'] ? $this->row : null;
		throw new LogicException('Unexpected fixture database read.');
	}
	function query_fetch_single($sql, $params) { return $this->fetchOneOrFail($sql, $params); }
	function query($sql, $params) {
		if($this->failUpdate) return false;
		if(strpos($sql, "SET status = 'paid'") === false || ($params[1] ?? null) !== $this->row['order_token']) throw new LogicException('Unexpected fixture database write.');
		$this->row['status']='paid'; $this->row['delivered']=1; $this->row['gateway_txn_id']=$params[0];
		$this->row['paid_at']=$this->row['paid_at']??'2026-10-08 12:00:00';
		return true;
	}
}
class TebexTestShop extends VIPShop {
	public $fake, $allowVip = true;
	function __construct($row) { $this->fake = new TebexTestDatabase($row); parent::__construct($this->fake, array()); }
	function deliverCoins($user, $type, $amount, string $source = 'vipshop') { $this->fake->balance += $amount; }
	function deliverVip($user, $level, $days, bool $allowDowngrade = false) { $this->fake->balance += $days; }
	function canBuyVipLevel($user, $level) { return $this->allowVip; }
}
$cfg = array('gateways'=>array('tebex'=>true), 'tebex_public_token'=>'store', 'tebex_webhook_secret'=>'secret',
	'vips'=>array(array('code'=>'gold','level'=>3)), 'coins'=>array(array('code'=>'coins','amount'=>1000)),
	'vip_durations'=>array(7,30), 'coins_max_multiplier'=>100,
	'tebex_packages'=>array('gold'=>array(30=>'123'), 'coins'=>array(10=>'456')));
teCheck(VIPShopTebex::ready($cfg), 'Configured gateway is available');
$disabled=$cfg; $disabled['gateways']['tebex']=false;
teCheck(!VIPShopTebex::ready($disabled), 'Disabled gateway is hidden');
teCheck(VIPShopTebex::packageFor($cfg,'gold',30)==='123', 'VIP duration selects its package');
teCheck(VIPShopTebex::packageFor($cfg,'coins',10)==='456', 'Coin multiplier selects its package');
teReject(function()use($cfg){VIPShopTebex::packageFor($cfg,'coins',2);}, 'Unmapped quantity rejected');
$rows=array(array('code'=>'gold','variant'=>'30','package'=>'123'),array('code'=>'coins','variant'=>'10','package'=>'456'));
teCheck(VIPShopTebex::parseMappings($cfg,$rows)===$cfg['tebex_packages'],'Admin mappings validate');
$bad=$rows; $bad[1]['package']='123';
teReject(function()use($cfg,$bad){VIPShopTebex::parseMappings($cfg,$bad);}, 'Same package cannot map to different rewards');
$bad=$rows; $bad[0]['variant']='365';
teReject(function()use($cfg,$bad){VIPShopTebex::parseMappings($cfg,$bad);}, 'Unoffered duration rejected');
$raw='{"id":"validation-test","type":"validation.webhook","subject":{}}';
$signature=hash_hmac('sha256',hash('sha256',$raw),'secret');
teCheck(VIPShopTebex::verifySignature($raw,$signature,'secret'), 'Official double-hash signature accepted');
teCheck(!VIPShopTebex::verifySignature($raw,'','secret'), 'Missing signature rejected');
teCheck(!VIPShopTebex::verifySignature($raw.' ',$signature,'secret'), 'Modified raw body rejected');
teCheck(!VIPShopTebex::verifySignature($raw,$signature,'wrong'), 'Wrong signing secret rejected');
$token=str_repeat('a',64); $key=str_repeat('b',64);
$row=array('order_token'=>$token,'user_id'=>1,'username'=>'MuPlayer','product_type'=>'coins','product_name'=>'Coins','credits_type'=>'wcoinc','credits_amount'=>10000,'vip_level'=>3,'vip_days'=>30,'gateway'=>'tebex','status'=>'pending','delivered'=>0,'gateway_txn_id'=>null,
	'tebex_binding'=>json_encode(array('package_id'=>'456','key'=>$key,'identity_mode'=>'username')));
$event=array('id'=>'event-id','type'=>'payment.completed','subject'=>array('transaction_id'=>'tbx-test-123','status'=>array('id'=>1),'payment_sequence'=>'oneoff',
	'custom'=>array('vipshop_order'=>$token,'vipshop_key'=>$key,'vipshop_account'=>'MuPlayer'),
	'products'=>array(array('id'=>456,'quantity'=>1,'username'=>array('username'=>'MuPlayer')))));
teCheck(VIPShopTebex::validatePayment($event,$row)==='tbx-test-123','Correct signed payment binds exact account and package');
foreach(array('package','quantity','username','key','account','token','pending','subscription','extra','transaction') as $case) {
	$bad=$event;
	switch($case) {
		case 'package': $bad['subject']['products'][0]['id']=999; break;
		case 'quantity': $bad['subject']['products'][0]['quantity']=2; break;
		case 'username': $bad['subject']['products'][0]['username']['username']='Other'; break;
		case 'key': $bad['subject']['custom']['vipshop_key']='wrong'; break;
		case 'account': $bad['subject']['custom']['vipshop_account']='Other'; break;
		case 'token': $bad['subject']['custom']['vipshop_order']=str_repeat('c',64); break;
		case 'pending': $bad['subject']['status']['id']=19; break;
		case 'subscription': $bad['subject']['payment_sequence']='recurring'; break;
		case 'extra': $bad['subject']['products'][]=$bad['subject']['products'][0]; break;
		case 'transaction': $bad['subject']['transaction_id']=''; break;
	}
	teReject(function()use($bad,$row){VIPShopTebex::validatePayment($bad,$row);}, 'Reject mismatch: '.$case);
}
$calls=array();
$http=function($method,$path,$body)use(&$calls){
	$calls[]=array($method,$path,$body);
	if($method==='GET') return array('id'=>456,'type'=>'single');
	if(substr($path,-8)==='/baskets') return array('ident'=>'basket-123','username'=>'MuPlayer');
	return array('packages'=>array(array('id'=>456,'in_basket'=>array('quantity'=>1))), 'links'=>array('checkout'=>'https://checkout.tebex.io/checkout/basket-123'));
};
$checkout=VIPShopTebex::checkout($cfg,$row,'https://mu.example/','127.0.0.1',$http);
teCheck($checkout['url']==='https://checkout.tebex.io/checkout/basket-123', 'Direct provider checkout URL returned');
teCheck($calls[1][2]['username']==='MuPlayer' && $calls[1][2]['custom']['vipshop_account']==='MuPlayer', 'Session account is automatically sent as username and binding');
teCheck($calls[2][1]==='/baskets/basket-123/packages' && $calls[2][2]['package_id']==='456' && $calls[2][2]['quantity']===1, 'Exact pre-created package added once');
teCheck($calls[1][2]['ip_address']==='127.0.0.1', 'Buyer IP is passed to Tebex');
teCheck(!VIPShopTebex::validCheckoutUrl('https://checkout.tebex.io.evil.test/') && !VIPShopTebex::validCheckoutUrl('javascript:alert(1)'), 'Untrusted redirects rejected');
teCheck(VIPShopTebex::validCheckoutUrl('https://pay.tebex.io/basket/example'), 'Current Tebex payment host accepted');
teCheck(!VIPShopTebex::validCheckoutUrl('https://pay.tebex.io.evil.test/') && !VIPShopTebex::validCheckoutUrl('https://pay.tebex.io@evil.test/') && !VIPShopTebex::validCheckoutUrl('http://pay.tebex.io/'), 'Payment host spoofing and insecure redirects rejected');
teReject(function()use($cfg,$row){VIPShopTebex::checkout($cfg,$row,'https://mu.example/','127.0.0.1',function(){return array('id'=>456,'type'=>'subscription');});}, 'Recurring package rejected before checkout');
$shop=new TebexTestShop($row);
$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);
teCheck($shop->fake->balance===10000 && $shop->fake->row['delivered']===1,'Verified payment credits saved coin reward');
$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);
teCheck($shop->fake->balance===10000,'Duplicate webhook does not grant twice');
$bad=$event; $bad['subject']['transaction_id']='tbx-second';
teReject(function()use($shop,$token,$bad){$shop->completeVerifiedOrder($token,'tbx-second','tebex',$bad);},'Second payment for already paid order requires review');
$shop=new TebexTestShop($row); $shop->fake->failUpdate=true;
teReject(function()use($shop,$token,$event){$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);},'Database failure rolls back delivery');
teCheck($shop->fake->balance===0 && $shop->fake->row['delivered']===0,'No partial delivery after rollback');
$shop->fake->failUpdate=false; $shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);
teCheck($shop->fake->balance===10000,'Retry after failure delivers once');
$shop=new TebexTestShop($row); $shop->fake->duplicate=true;
teReject(function()use($shop,$token,$event){$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);},'Transaction already assigned to another order rejected');
$vip=$row; $vip['product_type']='vip'; $shop=new TebexTestShop($vip);
$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);
teCheck($shop->fake->balance===30,'VIP order delivers saved days');
$shop=new TebexTestShop($vip); $shop->allowVip=false;
teReject(function()use($shop,$token,$event){$shop->completeVerifiedOrder($token,'tbx-test-123','tebex',$event);},'VIP downgrade rejected');
teReject(function()use($token,$row){(new TebexTestShop($row))->completeVerifiedOrder($token,'tbx-test-123','tebex');},'Tebex delivery requires verified event context');
echo $checks.' checks passed.'.PHP_EOL;

// Optional real SQL smoke test: temporary table lives only on this connection.
// No account or production order rows are created or changed.
if(in_array('--sql', $argv, true)) {
	require_once dirname(__DIR__, 2).'/includes/classes/class.database.php';
	$c=json_decode(file_get_contents(dirname(__DIR__, 2).'/includes/config/webengine.json'),true);
	$db=new dB($c['SQL_DB_HOST'],$c['SQL_DB_PORT'],$c['SQL_DB_NAME'],$c['SQL_DB_USER'],$c['SQL_DB_PASS'],$c['SQL_PDO_DRIVER']);
	if($db->dead) throw new Exception('Cannot connect for SQL smoke test.');
	$pdo=$db->db; $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
	$q=$pdo->query("SELECT COUNT(*) FROM sys.columns WHERE object_id=OBJECT_ID('dbo.ZendaWeb_VIPSHOP_ORDERS') AND name IN ('tebex_binding','tebex_basket','tebex_checkout_url')");
	teCheck((int)$q->fetchColumn()===3,'Actual SQL database has all Tebex migration columns'); $q->closeCursor();
	$pdo->exec('CREATE TABLE #TebexSmoke (token varchar(64) PRIMARY KEY, binding varchar(1000), basket varchar(100), checkout varchar(1000))');
	$insert=$pdo->prepare('INSERT INTO #TebexSmoke (token,binding) VALUES (?,?)');
	$insert->execute(array($token,$row['tebex_binding'])); $insert->closeCursor();
	$pdo->beginTransaction();
	$q=$pdo->prepare('SELECT * FROM #TebexSmoke WITH (UPDLOCK, HOLDLOCK) WHERE token=?'); $q->execute(array($token)); $saved=$q->fetch(PDO::FETCH_ASSOC); $q->closeCursor();
	teCheck(json_decode($saved['binding'],true)['package_id']==='456','ODBC preserves immutable package binding under order lock');
	$q=$pdo->prepare('UPDATE #TebexSmoke SET basket=?,checkout=? WHERE token=?'); $q->execute(array('basket-123',$checkout['url'],$token)); $q->closeCursor();
	$pdo->rollBack();
	$q=$pdo->query('SELECT checkout FROM #TebexSmoke'); teCheck($q->fetchColumn()===null,'ODBC transaction rolls back checkout mutation'); $q->closeCursor();
	$pdo->exec('DROP TABLE #TebexSmoke');
	echo $checks.' checks passed including SQL smoke tests.'.PHP_EOL;
}
