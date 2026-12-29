<?php
/** Offline CLI checks for the actual Xsolla provider classes. No network or game database access. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && !(PHP_SAPI === 'cli-server' && defined('XSOLLA_FIXTURE_ONLY') && XSOLLA_FIXTURE_ONLY === true)) { http_response_code(404); exit; }

require_once dirname(__DIR__, 2).'/includes/classes/class.vipshop.php';

use WebEngine\Backend\Payments\Xsolla\Client;
use WebEngine\Backend\Payments\Xsolla\CheckoutException;
use WebEngine\Backend\Payments\Xsolla\Protocol;
use WebEngine\Backend\Payments\Xsolla\Service;
use WebEngine\Backend\Payments\Xsolla\Settings;
use WebEngine\Backend\Payments\Xsolla\WebhookException;

define('ZendaWeb_VIPSHOP_ORDERS', 'fixture_orders');
define('ZendaWeb_XSOLLA_ORDERS', 'fixture_xsolla_orders');
define('ZendaWeb_XSOLLA_EVENTS', 'fixture_xsolla_events');

if (!function_exists('canAccessAdminCP')) {
    function canAccessAdminCP($username) { return $username === 'FixturePlayer'; }
}

final class XsollaFixtureDatabase
{
    public $db;
    public array $orders = [];
    public array $bindings = [];
    public array $events = [];
    public array $rewards = [];
    public bool $active = false;
    public ?string $failure = null;
    public string $failureSql = '';
    public int $reads = 0;
    public int $writes = 0;
    public $afterUnlinkedLookup = null;
    public bool $tamperOnReprice = false;

    public function __construct() { $this->db = $this; }
    public function inTransaction(): bool { return $this->active; }
    public function transaction(callable $callback)
    {
        if ($this->active) throw new RuntimeException('Fixture does not permit nested transactions.');
        $snapshot = [$this->orders, $this->bindings, $this->events, $this->rewards];
        $this->active = true;
        try {
            $result = $callback();
            $this->inject('commit', '');
            $this->active = false;
            return $result;
        } catch (Throwable $error) {
            [$this->orders, $this->bindings, $this->events, $this->rewards] = $snapshot;
            $this->active = false;
            throw $error;
        }
    }
    public function inject(string $kind, string $sql): void
    {
        if ($this->failure === $kind && ($this->failureSql === '' || strpos($sql, $this->failureSql) !== false)) {
            $this->failure = null;
            throw new RuntimeException('Injected fixture '.$kind.' failure.');
        }
    }
    public function fetchOneOrFail(string $sql, array $params = []): ?array
    {
        ++$this->reads;
        $this->inject('read', $sql);
        if (strpos($sql, '@@TRANCOUNT') !== false) {
            if ($this->failure === 'transaction_state') { $this->failure = null; return ['transaction_count'=>0, 'transaction_state'=>0]; }
            return ['transaction_count'=>$this->active ? 1 : 0, 'transaction_state'=>$this->active ? 1 : 0];
        }
        if (strpos($sql, '[fixture_orders]') !== false) return $this->orders[$params[0]] ?? null;
        if (strpos($sql, '[fixture_xsolla_events]') !== false) {
            $event=$this->events[$params[0]]??null;
            if(!$event)return null;
            if(isset($params[1])&&($event['event_type']!==$params[1]||$event['transaction_id']!==$params[2]))return null;
            return ['event_id'=>1]+$event;
        }
        if (strpos($sql, '[fixture_xsolla_orders]') !== false) {
            if (strpos($sql, 'WHERE order_token=?') !== false) return $this->bindings[$params[0]] ?? null;
            if (strpos($sql, 'WHERE project_id=? AND sandbox=? AND ') !== false) {
                $column = strpos($sql, 'provider_order_id=?') !== false ? 'provider_order_id' : 'transaction_id';
                foreach ($this->bindings as $binding) {
                    if ((string)$binding['project_id'] === (string)$params[0] && (int)$binding['sandbox'] === (int)$params[1] && (string)$binding[$column] === (string)$params[2]) return ['order_token'=>$binding['order_token']];
                }
                if($this->afterUnlinkedLookup!==null) { $callback=$this->afterUnlinkedLookup;$this->afterUnlinkedLookup=null;$callback(); }
                return null;
            }
        }
        throw new LogicException('Unmodeled fixture SELECT: '.$sql);
    }
    public function fetchAllOrFail(string $sql, array $params = []): array
    {
        $this->inject('read', $sql);
        if (strpos($sql, 'INNER JOIN') !== false) {
            $rows = [];
            foreach ($this->orders as $token=>$order) if (isset($this->bindings[$token])) $rows[] = array_merge($order, $this->bindings[$token]);
            return $rows;
        }
        if (strpos($sql, '[fixture_xsolla_events]') !== false) return array_values($this->events);
        throw new LogicException('Unmodeled fixture list query.');
    }
    private function unique(string $column, $value, string $token, array $binding): void
    {
        if ($value === null) return;
        foreach ($this->bindings as $otherToken=>$other) {
            if ($token !== $otherToken && (string)$other['project_id'] === (string)$binding['project_id'] && (int)$other['sandbox'] === (int)$binding['sandbox'] && $other[$column] === $value) throw new RuntimeException('Fixture database uniqueness violation.');
        }
    }
    public function query(string $sql, array $params = []): bool
    {
        ++$this->writes;
        $this->inject('write', $sql);
        if (!$this->active) throw new LogicException('A provider write escaped its transaction.');
        if ($this->failure === 'silent_write' && strpos($sql, $this->failureSql) !== false) { $this->failure = null; return true; }
        if ($this->failure === 'false_write' && strpos($sql, $this->failureSql) !== false) { $this->failure = null; return false; }
        if (strpos($sql, 'INSERT INTO [dbo].[fixture_xsolla_orders]') === 0) {
            [$token,$project,$sandbox,$model,$sku,$hash] = $params;
            if (isset($this->bindings[$token])) throw new RuntimeException('Duplicate binding.');
            $this->bindings[$token] = ['order_token'=>$token,'project_id'=>$project,'sandbox'=>$sandbox,'webhook_model'=>$model,'sku'=>$sku,'reward_hash'=>$hash,
                'provider_order_id'=>null,'transaction_id'=>null,'checkout_state'=>'new','payment_seen'=>0,'items_seen'=>0,'fulfilled'=>0,'canceled'=>0,'review_reason'=>null,'last_request_id'=>null];
            return true;
        }
        if (strpos($sql, 'INSERT INTO [dbo].[fixture_xsolla_events]') === 0) {
            [$hash,$type,$token,$transaction,$request,$outcome] = $params;
            if (isset($this->events[$hash])) throw new RuntimeException('Duplicate event hash.');
            $this->events[$hash] = ['body_hash'=>$hash,'event_type'=>$type,'order_token'=>$token,'transaction_id'=>$transaction,'request_id'=>$request,'outcome'=>$outcome];
            return true;
        }
        if (strpos($sql, 'UPDATE [dbo].[fixture_xsolla_events]') === 0) {
            $hash=$params[count($params)-1];$event=$this->events[$hash]??null;
            if(!$event)throw new LogicException('Missing fixture evidence.');
            if(strpos($sql,'AND order_token IS NULL')===false||$event['order_token']===null) {
                $event['order_token']=$params[0];$event['outcome']=count($params)===2?'linked_evidence':$params[1];$this->events[$hash]=$event;
            }
            return true;
        }
        $token = $params[count($params)-1];
        if (strpos($sql, 'UPDATE [dbo].[fixture_xsolla_orders]') === 0) {
            if (!isset($this->bindings[$token])) throw new LogicException('Missing fixture binding update.');
            $binding = $this->bindings[$token];
            if (strpos($sql, 'SET provider_order_id=?') !== false) {
                $this->unique('provider_order_id', $params[0], $token, $binding);
                $binding['provider_order_id']=$params[0]; $binding['checkout_state']='ready'; $binding['last_request_id']=$params[1];
            } elseif (strpos($sql, "SET checkout_state='creating'") !== false) {
                $binding['checkout_state']='creating'; $binding['last_request_id']=$params[0];
            } elseif (strpos($sql, "SET checkout_state='uncertain'") !== false) {
                if ($binding['checkout_state']==='creating') { $binding['checkout_state']='uncertain'; $binding['review_reason']='checkout_unconfirmed'; $binding['last_request_id']=$params[0]; }
            } elseif (strpos($sql, 'SET transaction_id=?') !== false) {
                $this->unique('transaction_id', $params[0], $token, $binding);
                foreach (['transaction_id','payment_seen','items_seen','canceled','review_reason','last_request_id'] as $i=>$column) $binding[$column]=$params[$i];
            } elseif (strpos($sql, 'SET fulfilled=1') !== false) {
                $binding['fulfilled']=1;
            } elseif (strpos($sql, 'SET reward_hash=?') !== false) {
                $binding['reward_hash']=$params[0];
            } else { throw new LogicException('Unmodeled fixture binding write: '.$sql); }
            $this->bindings[$token]=$binding;
            return true;
        }
        if (strpos($sql, 'UPDATE [dbo].[fixture_orders]') === 0) {
            if (!isset($this->orders[$token])) throw new LogicException('Missing fixture order update.');
            if (strpos($sql, 'SET price=?') !== false) { $this->orders[$token]['price']=$params[0];$this->orders[$token]['currency']=$params[1];if($this->tamperOnReprice){$this->tamperOnReprice=false;$this->orders[$token]['credits_amount']=999999;} }
            elseif (strpos($sql, 'SET status=?') !== false) { $this->orders[$token]['status']=$params[0]; $this->orders[$token]['gateway_txn_id']=$params[1];if(strpos($sql,'delivered=1')!==false)$this->orders[$token]['delivered']=1; }
            elseif (strpos($sql, "SET status='sandbox_paid'") !== false) { $this->orders[$token]['status']='sandbox_paid'; $this->orders[$token]['gateway_txn_id']=$params[0]; }
            elseif (strpos($sql, "SET status='paid',delivered=1") !== false) { $this->orders[$token]['status']='paid'; $this->orders[$token]['delivered']=1; $this->orders[$token]['gateway_txn_id']=$params[0]; }
            elseif (strpos($sql, "SET status='failed'") !== false) $this->orders[$token]['status']='failed';
            else throw new LogicException('Unmodeled fixture order write: '.$sql);
            return true;
        }
        throw new LogicException('Unmodeled fixture mutation: '.$sql);
    }
}

final class XsollaFixtureShop extends VIPShop
{
    private XsollaFixtureDatabase $fixture;
    public bool $failReward = false;
    public bool $available = true;
    public function __construct(XsollaFixtureDatabase $fixture) { $this->fixture=$fixture; }
    public function isActive() { return $this->available; }
    public function deliverCoins($username, $creditType, $amount, string $source = 'vipshop') {
        if (!$this->fixture->active) throw new LogicException('Coin grant escaped the payment transaction.');
        $this->fixture->rewards[]=['type'=>'coins','username'=>$username,'reference'=>$creditType,'amount'=>$amount,'source'=>$source];
        if ($this->failReward) { $this->failReward=false; throw new RuntimeException('Injected coin grant failure after mutation.'); }
    }
    public function deliverVip($username, $level, $days, bool $allowDowngrade = false) {
        if (!$this->fixture->active) throw new LogicException('VIP grant escaped the payment transaction.');
        $this->fixture->rewards[]=['type'=>'vip','username'=>$username,'level'=>$level,'days'=>$days,'allow_downgrade'=>$allowDowngrade];
        if ($this->failReward) { $this->failReward=false; throw new RuntimeException('Injected VIP grant failure after mutation.'); }
    }
}

final class XsollaFixtureTransport
{
    public array $calls=[];
    public int $providerOrder=9001;
    public ?string $failure=null;
    public ?array $preflightOverride=null;
    public ?int $orderStatus=null;
    public ?array $catalogOverride=null;
    public string $checkoutToken='fixture_token_0123456789abcdef';
    public ?array $postResponse=null;
    public function __invoke(string $method,string $url,array $headers,?string $body):array
    {
        $this->calls[]=['method'=>$method,'url'=>$url,'headers'=>$headers,'body'=>$body];
        if ($this->failure==='throw') throw new RuntimeException('Injected transport timeout.');
        if ($method==='POST') {
            if($this->postResponse!==null)return $this->postResponse;
            if ($this->failure==='post') return [503,'{"message":"upstream unavailable"}'];
            if ($this->failure==='bad_json') return [201,'{'];
            if ($this->failure==='bad_token') return [201,'{"token":"short","order_id":9001}'];
            return [201,json_encode(['token'=>$this->checkoutToken,'order_id'=>$this->providerOrder])];
        }
        if ($method==='GET') {
            if ($this->failure==='get') return [503,'{}'];
            $checkout=json_decode($this->calls[0]['body'],true);
            $sku=$checkout['purchase']['items'][0]['sku'];
            if(strpos($url,'/items/sku/')!==false) {
                $item=['sku'=>$sku,'type'=>'virtual_good','is_free'=>false,'can_be_bought'=>true,'promotions'=>[],
                    'price'=>['amount'=>'10.00','currency'=>'USD']];
                if($this->catalogOverride!==null)$item=array_replace_recursive($item,$this->catalogOverride);
                return [200,json_encode($item)];
            }
            if($this->orderStatus!==null)return [$this->orderStatus,'{}'];
            $data=['order_id'=>$this->providerOrder,'status'=>'new','content'=>['is_free'=>false,'price'=>['amount'=>'10.00','currency'=>'USD'],
                'items'=>[['sku'=>$sku,'quantity'=>1,'is_free'=>false,'price'=>['amount'=>'10.00','currency'=>'USD']]]]];
            if ($this->preflightOverride !== null) $data=array_replace_recursive($data,$this->preflightOverride);
            return [200,json_encode($data)];
        }
        throw new LogicException('Unexpected mocked HTTP method.');
    }
}

function xsAssert(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); }
function xsReject(callable $operation,?string $code=null):Throwable {
    try { $operation(); } catch (Throwable $error) {
        if ($code!==null) xsAssert($error instanceof WebhookException && $error->xsollaCode()===$code, 'Expected '.$code.', got '.get_class($error).': '.$error->getMessage());
        return $error;
    }
    throw new RuntimeException('Expected operation to reject.');
}
function xsConfig(string $model='combined',bool $sandbox=false):array {
    return ['enabled'=>true,'sandbox'=>$sandbox,'production_enabled'=>true,'sandbox_verified'=>true,'security_review_passed'=>true,
        'project_id'=>18404,'merchant_id'=>2340,'api_key'=>'offline_fixture_api_key','webhook_secret'=>'offline_fixture_webhook_secret','webhook_model'=>$model,'country'=>'US','return_url'=>'https://fixture.invalid/vipshop/',
        'packages'=>['coins:1'=>['sku'=>'webengine_wcoin_1000','amount'=>'10.00','currency'=>'USD'],'vip:30'=>['sku'=>'webengine_vip_30','amount'=>'10.00','currency'=>'USD']]];
}
function xsFixture(string $model='combined',bool $sandbox=false,string $type='coins',bool $checkout=true):array {
    $db=new XsollaFixtureDatabase(); $shop=new XsollaFixtureShop($db); $settings=new Settings(xsConfig($model,$sandbox)); $transport=new XsollaFixtureTransport();
    $client=new Client($settings,$transport);
    $service=new Service($db,$shop,$settings,$client,static function(int $id):string { if ($id!==42) throw new DomainException('No fixture account.'); return 'FixturePlayer'; });
    $order=['order_token'=>str_repeat('a',64),'order_id'=>1,'user_id'=>42,'username'=>'FixturePlayer','product_code'=>$type,'product_type'=>$type,
        'credits_type'=>$type==='coins'?'credit:1':null,'credits_amount'=>$type==='coins'?1000:null,'vip_level'=>$type==='vip'?2:null,'vip_days'=>$type==='vip'?30:null,
        'price'=>'10.00','currency'=>'USD','gateway'=>'xsolla','status'=>'pending','delivered'=>0,'gateway_txn_id'=>null];
    $db->orders[$order['order_token']]=$order;
    $db->transaction(static function()use($service,$order,$type):void { $service->bind($order['order_token'],$type==='vip'?30:1); });
    if ($checkout) $service->checkout($order['order_token'],42,'fixture-checkout-request');
    return ['db'=>$db,'shop'=>$shop,'settings'=>$settings,'transport'=>$transport,'client'=>$client,'service'=>$service,'order'=>$order,'token'=>$order['order_token']];
}
function xsEvent(array $fixture,string $name='combined-order-paid.json'):array {
    $event=json_decode((string)file_get_contents(__DIR__.'/fixtures/xsolla/'.$name),true,32,JSON_THROW_ON_ERROR);
    $token=$fixture['token']; $sandbox=$fixture['settings']->sandbox();
    if (isset($event['user'])) {
        if (isset($event['user']['external_id'])) $event['user']['external_id']='42';
        if (isset($event['user']['id'])) $event['user']['id']='42';
    }
    if (isset($event['order'])) { $event['order']['id']=9001; $event['order']['invoice_id']='7001'; $event['order']['mode']=$sandbox?'sandbox':'default'; }
    if (isset($event['items'][0])) $event['items'][0]['sku']=$fixture['db']->bindings[$token]['sku'];
    if (isset($event['billing'])) {
        $event['billing']['transaction']['id']=7001; $event['billing']['transaction']['external_id']=$token;
        if ($sandbox) $event['billing']['transaction']['dry_run']=1; else unset($event['billing']['transaction']['dry_run']);
    }
    if (isset($event['transaction'])) {
        $event['transaction']['id']=7001; $event['transaction']['external_id']=$token;
        if ($sandbox) $event['transaction']['dry_run']=1; else unset($event['transaction']['dry_run']);
    }
    if (isset($event['purchase']['order'])) { $event['purchase']['order']['id']=9001; $event['purchase']['order']['lineitems'][0]['sku']=$fixture['db']->bindings[$token]['sku']; }
    if (isset($event['custom_parameters'])) $event['custom_parameters']=['webengine_order'=>$token];
    return $event;
}
function xsRaw(array $event,bool $pretty=false):string { return json_encode($event,JSON_THROW_ON_ERROR|($pretty?JSON_PRETTY_PRINT:0)); }
function xsSend(array $fixture,array $event,bool $pretty=false):string {
    $raw=xsRaw($event,$pretty);
    return $fixture['service']->handleRaw($raw,'Signature '.sha1($raw.$fixture['settings']->secret()),'fixture-webhook-request');
}
function xsNoGrant(array $fixture):void { xsAssert(count($fixture['db']->rewards)===0 && (int)$fixture['db']->orders[$fixture['token']]['delivered']===0,'Unexpected reward or delivered flag.'); }

// Test adapters may load the reusable offline fixture in a dedicated CLI server.
// An HTTP request cannot set this constant; production SAPIs remain forbidden.
if (defined('XSOLLA_FIXTURE_ONLY') && XSOLLA_FIXTURE_ONLY === true) return;

$tests=[];
$tests['default disabled and sandbox-safe']=static function():void {
    $settings=new Settings(); xsAssert(!$settings->ready() && $settings->sandbox(),'Default configuration exposed live payments.');
    foreach (['enabled','production_enabled','sandbox_verified','security_review_passed'] as $gate) { $config=xsConfig(); $config[$gate]=false; xsAssert(!(new Settings($config))->ready(),'Live gate ignored: '.$gate); }
    $config=xsConfig();$config['sandbox']='true';xsReject(static function()use($config):void{(new Settings($config))->validate();});
};
$tests['external configuration rejects public and relative paths']=static function():void {
    $old=getenv('XSOLLA_CONFIG_FILE');$file=tempnam(__DIR__,'xsolla-public-fixture-');
    try {
        file_put_contents($file,json_encode(xsConfig()));putenv('XSOLLA_CONFIG_FILE='.$file);
        xsReject(static function():void{Settings::load(dirname(__DIR__,2));});
        putenv('XSOLLA_CONFIG_FILE=dev/tests/fixtures/xsolla/checkout-created.json');xsReject(static function():void{Settings::load(dirname(__DIR__,2));});
    } finally { if (is_file($file)) unlink($file);putenv($old===false?'XSOLLA_CONFIG_FILE':'XSOLLA_CONFIG_FILE='.$old); }
};
$tests['bind needs active transaction and server package mapping']=static function():void {
    $f=xsFixture('combined',false,'coins',false);xsReject(static function()use($f):void{$f['service']->bind($f['token'],1);});
    $order=$f['order'];$order['price']='1.00';xsAssert($f['settings']->binding($order,1)['sku']==='webengine_wcoin_1000','Estimated local price blocked provider-controlled pricing.');
    xsReject(static function()use($f):void{$f['settings']->binding($f['order'],999);});
};
$tests['checkout sends only server package and project Basic auth']=static function():void {
    $f=xsFixture();$calls=$f['transport']->calls;xsAssert(count($calls)===2,'Missing POST and preflight.');
    $body=json_decode($calls[0]['body'],true);xsAssert($body['sandbox']===false && $body['user']['id']['value']==='42','Untrusted identity/environment.');
    xsAssert($body['purchase']['items']===[['sku'=>'webengine_wcoin_1000','quantity'=>1]] && !isset($body['purchase']['price']),'Checkout purchase was client controlled.');
    xsAssert(!array_key_exists('external_id',$body['settings']) && $body['custom_parameters']['webengine_order']===$f['token'],'Checkout did not retain the supported local order association.');
    xsAssert(in_array('Authorization: Basic '.base64_encode('18404:offline_fixture_api_key'),$calls[0]['headers'],true),'Basic auth used wrong account ID.');
    xsAssert($calls[1]['method']==='GET' && strpos($calls[1]['url'],'/order/9001')!==false && in_array('Authorization: Bearer fixture_token_0123456789abcdef',$calls[1]['headers'],true),'Preflight did not use checkout token.');
    xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='ready','Checkout was not bound.');xsNoGrant($f);
    xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'second');});xsAssert(count($f['transport']->calls)===2,'Duplicate checkout contacted Xsolla.');
};
$tests['checkout ownership rejects before network']=static function():void { $f=xsFixture('combined',false,'coins',false);xsReject(static function()use($f):void{$f['service']->checkout($f['token'],43,'wrong-owner');});xsAssert(!$f['transport']->calls,'Ownership failure contacted Xsolla.'); };
$tests['combined payment without optional external ID keeps signed order ownership']=static function():void {
    $f=xsFixture();$event=xsEvent($f);unset($event['billing']['transaction']['external_id']);
    $request=json_decode($f['transport']->calls[0]['body'],true);
    $event['custom_parameters']=$request['custom_parameters'];
    xsSend($f,$event);xsSend($f,$event);
    xsAssert(count($f['db']->rewards)===1 && (int)$f['db']->orders[$f['token']]['delivered']===1,'Custom-only association lost fulfillment or granted twice.');
};
$tests['separate financial custom reference joins without optional external ID or order']=static function():void {
    foreach([false,true] as $itemFirst) {
        $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');$items=xsEvent($f,'separate-order-paid.json');
        unset($payment['transaction']['external_id'],$payment['purchase']['order']);
        $request=json_decode($f['transport']->calls[0]['body'],true);$payment['custom_parameters']=$request['custom_parameters'];$items['custom_parameters']=$request['custom_parameters'];
        xsSend($f,$itemFirst?$items:$payment);xsNoGrant($f);
        xsSend($f,$itemFirst?$payment:$items);xsSend($f,$payment);xsSend($f,$items);
        xsAssert(count($f['db']->rewards)===1 && (int)$f['db']->orders[$f['token']]['delivered']===1,'Custom-only separate association lost joining or duplicate protection.');
    }
};
$tests['token rejection retains only numeric diagnostics and prevents retry']=static function():void {
    $f=xsFixture('combined',true,'coins',false);
    $f['transport']->postResponse=[422,'{"errorCode":2000,"transactionId":"c9e1a123456789abcdef0123456789abcd","errorMessage":"offline_fixture_api_key offline_fixture_webhook_secret","token":"secret_token"}'];
    $error=xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'rejected-token');});
    xsAssert($error instanceof CheckoutException && $error->diagnosticId()==='XSOLLA_TOKEN_HTTP_422_CODE_2000','Token rejection lost safe status/code.');
    xsAssert($error->providerRequestId()==='c9e1a123456789abcdef0123456789abcd','Provider request trace was lost.');
    xsAssert($error->getMessage()==='Xsolla checkout request was not confirmed.','Provider message entered exception.');
    xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='uncertain'&&count($f['transport']->calls)===1,'Rejected token was exposed or reattempted.');
    xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'retry-rejected');});
    xsAssert(count($f['transport']->calls)===1,'Rejected checkout retried automatically.');xsNoGrant($f);
};
$tests['diagnostic parser rejects arbitrary provider fields']=static function():void {
    foreach(['{"errorCode":"secret_code","errorMessage":"secret"}','{"errorCode":false}','{"errorCode":2000.5}','{"errorCode":-1}','{"errorCode":"12345678901"}','{'] as $body) {
        xsAssert(CheckoutException::rejected('order',503,$body)->diagnosticId()==='XSOLLA_ORDER_HTTP_503','Unsafe provider code entered diagnostic.');
    }
    xsAssert(CheckoutException::rejected('catalog',0,false)->diagnosticId()==='XSOLLA_CATALOG_HTTP_0','Transport failure diagnostic changed.');
};
$tests['provider trace accepts only bounded hexadecimal IDs']=static function():void {
    foreach(['c9e1a123456789abcdef0123456789abcd','C9E1A123-4567-89AB-CDEF-0123456789AB'] as $trace) {
        $error=CheckoutException::rejected('token',422,json_encode(['transactionId'=>$trace]));
        xsAssert($error->providerRequestId()===$trace,'Valid provider request trace was lost.');
    }
    foreach([null,false,2000,[],"c9e1a123456789abcdef0123456789abcd\n",'offline_fixture_api_key','https://example.com/',str_repeat('a',65),'c9e1a...'] as $trace) {
        $error=CheckoutException::rejected('token',422,json_encode(['transactionId'=>$trace]));
        xsAssert($error->providerRequestId()===null,'Unsafe provider request trace was retained.');
    }
    xsAssert(CheckoutException::rejected('token',422,'{')->providerRequestId()===null,'Malformed response retained provider trace.');
    xsAssert(CheckoutException::rejected('token',422,str_repeat('a',65537))->providerRequestId()===null,'Oversized response retained provider trace.');
};
$tests['native Apache Authorization works without server variables']=static function():void {
    $raw='{';$secret='offline_header_secret';$signature='Signature '.sha1($raw.$secret);
    foreach(['Authorization','authorization','AUTHORIZATION'] as $name) {
        $authorization=Protocol::authorization([],[$name=>$signature]);
        Protocol::authenticate($raw,$authorization,$secret);
        xsAssert($authorization===$signature,'Native header case lost signature.');
    }
    xsAssert(Protocol::authorization(['REDIRECT_HTTP_AUTHORIZATION'=>$signature])===$signature,'Redirected Authorization changed.');
    xsAssert(Protocol::authorization(['HTTP_AUTHORIZATION'=>$signature])===$signature,'Server Authorization changed.');
};
$tests['ambiguous or invalid Authorization cannot choose a valid fallback']=static function():void {
    $signature='Signature '.sha1('{offline_header_secret');
    foreach([
        [['HTTP_AUTHORIZATION'=>'invalid'],['Authorization'=>$signature]],
        [[],['Authorization'=>$signature,'authorization'=>'invalid']],
        [[],['Authorization'=>[$signature]]],
        [[],[]]
    ] as $input) {
        xsReject(static function()use($input):void { Protocol::authenticate('{',Protocol::authorization($input[0],$input[1]),'offline_header_secret'); },'INVALID_SIGNATURE');
    }
};
foreach([401,404] as $status) {
    $tests['opaque token order '.$status.' verifies fixed catalog offer']=static function()use($status):void {
        $f=xsFixture('combined',true,'coins',false);$f['transport']->orderStatus=$status;
        $url=$f['service']->checkout($f['token'],42,'opaque-token');
        xsAssert(strpos($url,'https://sandbox-secure.xsolla.com/paystation4/?token=')===0,'Verified server token did not open sandbox checkout.');
        $calls=$f['transport']->calls;xsAssert(count($calls)===3&&strpos($calls[2]['url'],'/items/sku/webengine_wcoin_1000?country=US')!==false,'Catalog SKU/country were not verified.');
        xsAssert($calls[2]['headers']===['Accept: application/json'],'Catalog fallback exposed a credential or payment token.');
        xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='ready','Verified opaque token was left uncertain.');xsNoGrant($f);
    };
}
foreach([['sku'=>'wrong'],['type'=>'bundle'],['is_free'=>true],['can_be_bought'=>false],['price'=>['amount'=>'0.00']],['price'=>['currency'=>'INVALID']],['promotions'=>[['bonus'=>[['sku'=>'extra','quantity'=>1]]]]]] as $i=>$override) {
    $tests['opaque token catalog mismatch '.$i.' fails closed']=static function()use($override):void {
        $f=xsFixture('combined',true,'coins',false);$f['transport']->orderStatus=401;$f['transport']->catalogOverride=$override;
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'catalog-mismatch');});
        xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='uncertain','Catalog mismatch exposed checkout.');xsNoGrant($f);
    };
}
foreach([401,404] as $status) {
    $tests['production order '.$status.' still requires order proof']=static function()use($status):void {
        $f=xsFixture('combined',false,'coins',false);$f['transport']->orderStatus=$status;
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'production-order');});
        xsAssert(count($f['transport']->calls)===2&&$f['db']->bindings[$f['token']]['checkout_state']==='uncertain','Production bypassed final-order verification.');xsNoGrant($f);
    };
    $tests['JWT order '.$status.' does not use catalog fallback']=static function()use($status):void {
        $f=xsFixture('combined',true,'coins',false);$f['transport']->orderStatus=$status;$f['transport']->checkoutToken='fixture_header.fixture_payload.fixture_signature';
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'jwt-order');});
        xsAssert(count($f['transport']->calls)===2,'Failed user token was accepted through fallback.');xsNoGrant($f);
    };
}
foreach([403,429,500,503] as $status) {
    $tests['order '.$status.' does not fall back']=static function()use($status):void {
        $f=xsFixture('combined',false,'coins',false);$f['transport']->orderStatus=$status;
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'order-unavailable');});
        xsAssert(count($f['transport']->calls)===2,'Unavailable order was accepted through catalog fallback.');xsNoGrant($f);
    };
}
$tests['silent checkout reservation prevents all provider requests']=static function():void {
    $f=xsFixture('combined',false,'coins',false);$f['db']->failure='silent_write';$f['db']->failureSql="SET checkout_state='creating'";
    xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'silent-reservation');});
    xsAssert(count($f['transport']->calls)===0 && $f['db']->bindings[$f['token']]['checkout_state']==='new','Unpersisted reservation contacted Xsolla.');xsNoGrant($f);
};
foreach (['post','get','throw','bad_json','bad_token'] as $failure) {
    $tests['checkout '.$failure.' is uncertain and cannot retry']=static function()use($failure):void {
        $f=xsFixture('combined',false,'coins',false);$f['transport']->failure=$failure;
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'ambiguous');});
        xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='uncertain','API failure did not retain uncertainty.');$calls=count($f['transport']->calls);
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'retry');});xsAssert(count($f['transport']->calls)===$calls,'Ambiguous API call was repeated.');xsNoGrant($f);
    };
}
foreach([true,false] as $sandbox) {
    $tests['zero-padded API amount verifies exact order '.($sandbox?'sandbox':'production')]=static function()use($sandbox):void {
        $f=xsFixture('combined',$sandbox,'coins',false);$f['transport']->preflightOverride=['content'=>['price'=>['amount'=>'10.0000']]];
        $url=$f['service']->checkout($f['token'],42,'zero-padded-amount');
        xsAssert(strpos($url,$sandbox?'https://sandbox-secure.xsolla.com/':'https://secure.xsolla.com/')===0,'Equivalent API decimal amount was rejected.');
        xsAssert(count($f['transport']->calls)===2 && $f['db']->bindings[$f['token']]['checkout_state']==='ready','Exact order proof was bypassed.');xsNoGrant($f);
    };
}
$tests['zero-padded API catalog amount retains sandbox-only fallback']=static function():void {
    $f=xsFixture('combined',true,'coins',false);$f['transport']->orderStatus=401;$f['transport']->catalogOverride=['price'=>['amount'=>'10.0000']];
    $f['service']->checkout($f['token'],42,'zero-padded-catalog');
    xsAssert(count($f['transport']->calls)===3 && $f['db']->bindings[$f['token']]['checkout_state']==='ready','Equivalent catalog decimal failed validation.');xsNoGrant($f);
};
foreach (['10.0001','0.0000','1e1','10.0010'] as $amount) {
    $tests['API price '.$amount.' cannot be rounded into a match']=static function()use($amount):void {
        $f=xsFixture('combined',false,'coins',false);$f['transport']->preflightOverride=['content'=>['price'=>['amount'=>$amount]]];
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'invalid-api-amount');});
        xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='uncertain','Invalid/changed API price exposed a checkout token.');xsNoGrant($f);
    };
}
foreach ([['content'=>['price'=>['amount'=>'0.00']]],['content'=>['price'=>['currency'=>'INVALID']]],['content'=>['is_free'=>true]],['content'=>['items'=>[['quantity'=>2]]]],['content'=>['items'=>[['sku'=>'wrong']]]],['status'=>'paid']] as $i=>$override) {
    $tests['preflight mismatch '.$i.' rejects token exposure']=static function()use($override):void {
        $f=xsFixture('combined',false,'coins',false);$f['transport']->preflightOverride=$override;
        xsReject(static function()use($f):void{$f['service']->checkout($f['token'],42,'mismatch');});xsAssert($f['db']->bindings[$f['token']]['checkout_state']==='uncertain','Mismatch opened checkout.');xsNoGrant($f);
    };
}
foreach (['coins','vip'] as $reward) {
    $tests['live '.$reward.' success and both duplicate forms grant once']=static function()use($reward):void {
        $f=xsFixture('combined',false,$reward);$event=xsEvent($f);xsAssert(xsSend($f,$event)==='fulfilled','Payment did not fulfill.');
        xsAssert(xsSend($f,$event)==='duplicate','Identical duplicate was not recognized.');xsAssert(xsSend($f,$event,true)==='already_fulfilled','Reformatted duplicate regranted.');
        xsAssert(count($f['db']->rewards)===1 && $f['db']->rewards[0]['type']===$reward && $f['db']->orders[$f['token']]['status']==='paid','Reward/ledger mismatch.');
        if ($reward==='vip') xsAssert($f['db']->rewards[0]['days']===30 && $f['db']->rewards[0]['level']===2,'VIP snapshot was ignored.');
        else xsAssert($f['db']->rewards[0]['amount']===1000 && $f['db']->rewards[0]['reference']==='credit:1','Coin snapshot was ignored.');
    };
}
foreach ([['separate-payment.json','separate-order-paid.json'],['separate-order-paid.json','separate-payment.json']] as $i=>$sequence) {
    $tests['separate model evidence order '.$i]=static function()use($sequence):void {
        $f=xsFixture('separate');xsAssert(xsSend($f,xsEvent($f,$sequence[0]))==='awaiting_evidence','Early evidence granted.');xsNoGrant($f);
        xsAssert(xsSend($f,xsEvent($f,$sequence[1]))==='fulfilled','Joined evidence did not fulfill.');xsSend($f,xsEvent($f,$sequence[0]),true);xsAssert(count($f['db']->rewards)===1,'Separate callback double credited.');
    };
}
foreach ([['payment','items'],['items','payment']] as $i=>$sequence) {
    $tests['separate optional payment order sequence '.$i.' grants only joined evidence']=static function()use($sequence):void {
        $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order']);
        $events=['payment'=>$payment,'items'=>xsEvent($f,'separate-order-paid.json')];
        xsAssert(xsSend($f,$events[$sequence[0]])==='awaiting_evidence','Single separate callback granted rewards.');xsNoGrant($f);
        xsAssert(xsSend($f,$events[$sequence[1]])==='fulfilled','Separate callbacks without optional financial order did not join.');
        xsSend($f,$payment,true);xsSend($f,$events['items'],true);
        xsAssert(count($f['db']->rewards)===1,'Separate optional-order duplicates regranted.');
    };
}
$tests['separate payment without optional order preserves transaction association']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order']);
    xsAssert(xsSend($f,$payment)==='awaiting_evidence','Payment without items was not held.');xsNoGrant($f);
    $items=xsEvent($f,'separate-order-paid.json');$items['order']['invoice_id']='7002';
    xsReject(static function()use($f,$items):void{xsSend($f,$items);},'INCORRECT_INVOICE');xsNoGrant($f);
    xsAssert((int)$f['db']->bindings[$f['token']]['items_seen']===0,'Mismatched invoice supplied item evidence.');
};
foreach ([
    'owner'=>static function(array &$e):void{$e['user']['id']='43';},
    'project'=>static function(array &$e):void{$e['settings']['project_id']=999;},
    'amount'=>static function(array &$e):void{$e['purchase']['total']['amount']=0;},
    'currency'=>static function(array &$e):void{$e['purchase']['total']['currency']='INVALID';},
    'local reference'=>static function(array &$e):void{$e['transaction']['external_id']=str_repeat('b',64);unset($e['custom_parameters']);},
    'mode'=>static function(array &$e):void{$e['transaction']['dry_run']=1;}
] as $label=>$mutate) {
    $tests['separate payment without optional order rejects '.$label]=static function()use($mutate):void {
        $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order']);$mutate($payment);
        xsReject(static function()use($f,$payment):void{xsSend($f,$payment);});xsNoGrant($f);
        xsAssert(!$f['db']->events && (int)$f['db']->bindings[$f['token']]['payment_seen']===0,'Mismatched financial callback supplied evidence.');
    };
}
foreach ([null,[],['id'=>9001],['id'=>9001,'lineitems'=>[['sku'=>'wrong','quantity'=>1,'price'=>['amount'=>10,'currency'=>'USD']]]]] as $i=>$optional) {
    $tests['separate supplied order remains strict '.$i]=static function()use($optional):void {
        $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');$payment['purchase']['order']=$optional;
        xsReject(static function()use($f,$payment):void{xsSend($f,$payment);});xsNoGrant($f);
        xsAssert(!$f['db']->events,'Malformed supplied order was ignored.');
    };
}
$tests['separate payment without references waits for authoritative item evidence']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);
    xsAssert(xsSend($f,$payment)==='awaiting_order','Unlinked payment blocked sequential item delivery.');xsNoGrant($f);
    xsAssert(xsSend($f,xsEvent($f,'separate-order-paid.json'))==='fulfilled','Signed orphan financial evidence did not join its bound order.');
    xsSend($f,$payment,true);xsSend($f,xsEvent($f,'separate-order-paid.json'),true);xsAssert(count($f['db']->rewards)===1,'Orphan replay regranted rewards.');
};
$tests['sandbox grants coins and VIP exactly once with a distinct status']=static function():void {
    foreach (['coins','vip'] as $reward) { $f=xsFixture('combined',true,$reward);$event=xsEvent($f);xsAssert(xsSend($f,$event)==='sandbox_fulfilled','Sandbox did not fulfill.');xsSend($f,$event,true);xsAssert(count($f['db']->rewards)===1&&(int)$f['db']->orders[$f['token']]['delivered']===1&&(int)$f['db']->bindings[$f['token']]['fulfilled']===1,'Sandbox did not deliver exactly once.');xsAssert($f['db']->orders[$f['token']]['status']==='sandbox_paid'&&strpos($f['db']->orders[$f['token']]['gateway_txn_id'],'sandbox:')===0,'Sandbox status or transaction prefix missing.'); }
};
$tests['invalid signature is rejected before database access']=static function():void {
    $f=xsFixture();$reads=$f['db']->reads;$writes=$f['db']->writes;
    xsReject(static function()use($f):void{$f['service']->handleRaw(xsRaw(xsEvent($f)),'Signature '.str_repeat('0',40),'invalid');},'INVALID_SIGNATURE');
    xsAssert($f['db']->reads===$reads && $f['db']->writes===$writes,'Bad signature reached persistence.');
    $raw=xsRaw(xsEvent($f));xsReject(static function()use($f,$raw):void{$f['service']->handleRaw($raw.' ','Signature '.sha1($raw.$f['settings']->secret()),'body-changed');},'INVALID_SIGNATURE');xsNoGrant($f);
};
$mutations=[
    'account'=>static function(array &$e):void{$e['user']['external_id']='43';},
    'project'=>static function(array &$e):void{$e['billing']['settings']['project_id']=999;},
    'merchant'=>static function(array &$e):void{$e['billing']['settings']['merchant_id']=999;},
    'mode'=>static function(array &$e):void{$e['order']['mode']='sandbox';$e['billing']['transaction']['dry_run']=1;},
    'sku'=>static function(array &$e):void{$e['items'][0]['sku']='other';},
    'amount'=>static function(array &$e):void{$e['order']['amount']='0.00';$e['billing']['purchase']['total']['amount']=0;},
    'extra_item'=>static function(array &$e):void{$e['items'][]=$e['items'][0];},
    'quantity'=>static function(array &$e):void{$e['items'][0]['quantity']=2;},
    'currency'=>static function(array &$e):void{$e['order']['currency']='INVALID';$e['billing']['purchase']['total']['currency']='INVALID';},
    'transaction'=>static function(array &$e):void{$e['order']['invoice_id']='7002';},
    'order'=>static function(array &$e):void{$e['order']['id']=9002;},
    'local_reference'=>static function(array &$e):void{$e['billing']['transaction']['external_id']=str_repeat('b',64);},
    'custom_reference'=>static function(array &$e):void{$e['custom_parameters']['webengine_order']=str_repeat('b',64);},
    'missing_billing'=>static function(array &$e):void{unset($e['billing']);},
    'free_order'=>static function(array &$e):void{$e['order']['currency_type']='unknown';},
    'unexpected_platform'=>static function(array &$e):void{$e['order']['platform']='playstation_network';}
];
foreach ($mutations as $label=>$mutation) $tests['signed '.$label.' mismatch rejects without rewards']=static function()use($mutation):void {
    $f=xsFixture();$event=xsEvent($f);$mutation($event);xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);xsAssert(!$f['db']->events,'Rejected mismatch was acknowledged as success.');
};
$tests['immutable reward snapshot prevents tampered grants']=static function():void { $f=xsFixture();$f['db']->orders[$f['token']]['credits_amount']=999999;xsReject(static function()use($f):void{xsSend($f,xsEvent($f));},'INCORRECT_INVOICE');xsNoGrant($f); };
$tests['transaction reassignment after fulfillment rejects']=static function():void { $f=xsFixture();$event=xsEvent($f);xsSend($f,$event);$event['order']['invoice_id']='7002';$event['billing']['transaction']['id']=7002;xsReject(static function()use($f,$event):void{xsSend($f,$event);},'INCORRECT_INVOICE');xsAssert(count($f['db']->rewards)===1,'Transaction mismatch recredited.'); };
$tests['unique transaction across orders rejects atomically']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$second=$f['order'];$second['order_token']=str_repeat('b',64);$second['order_id']=2;$f['db']->orders[$second['order_token']]=$second;
    $f['db']->transaction(static function()use($f,$second):void{$f['service']->bind($second['order_token'],1);});$f['transport']->providerOrder=9002;$f['service']->checkout($second['order_token'],42,'second-order');
    $g=$f;$g['token']=$second['order_token'];$g['order']=$second;$event=xsEvent($g);$event['order']['id']=9002;
    xsReject(static function()use($g,$event):void{xsSend($g,$event);});xsAssert(count($f['db']->rewards)===1 && $f['db']->bindings[$g['token']]['transaction_id']===null,'Uniqueness failure was not rolled back.');
};
$tests['refund before payment is terminal with late success']=static function():void {
    $f=xsFixture();$refund=xsEvent($f,'combined-order-canceled-refund.json');xsAssert(xsSend($f,$refund)==='canceled','Early cancellation not retained.');
    xsAssert(xsSend($f,xsEvent($f))==='cancellation_retained','Late paid event reopened canceled order.');xsSend($f,$refund,true);xsNoGrant($f);
};
$tests['refund after fulfillment retains reward for review']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$refund=xsEvent($f,'combined-order-canceled-refund.json');xsAssert(xsSend($f,$refund)==='refund_review','Refund review missing.');xsSend($f,$refund);xsSend($f,$refund,true);
    xsAssert(count($f['db']->rewards)===1 && $f['db']->orders[$f['token']]['status']==='refund_review' && (int)$f['db']->orders[$f['token']]['delivered']===1,'Refund changed retained reward.');
};
$tests['partial refund amount reviews once and prevents late grant']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$event=xsEvent($f,'partial-refund.json');xsAssert(xsSend($f,$event)==='refund_review','Partial refund not reviewed.');xsSend($f,$event,true);xsAssert(count($f['db']->rewards)===1 && $f['db']->bindings[$f['token']]['review_reason']==='partial_refund','Partial refund debited reward.');
    $g=xsFixture();xsSend($g,xsEvent($g,'partial-refund.json'));xsSend($g,xsEvent($g));xsNoGrant($g);
    $h=xsFixture();$bad=xsEvent($h,'partial-refund.json');$bad['purchase']['total']['amount']=0;xsReject(static function()use($h,$bad):void{xsSend($h,$bad);},'INCORRECT_AMOUNT');xsNoGrant($h);
};
$tests['chargeback acknowledged while retaining credited reward']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$event=xsEvent($f,'combined-order-canceled-chargeback.json');xsAssert(xsSend($f,$event)==='chargeback_ignored','Chargeback policy ignored.');xsSend($f,$event,true);
    xsAssert(count($f['db']->rewards)===1 && $f['db']->orders[$f['token']]['status']==='paid' && $f['db']->bindings[$f['token']]['review_reason']==='chargeback_ignored','Chargeback debited or invalidated reward.');
};
$tests['separate cancellation and financial refund do not double debit']=static function():void {
    $f=xsFixture('separate');xsSend($f,xsEvent($f,'separate-payment.json'));xsSend($f,xsEvent($f,'separate-order-paid.json'));xsSend($f,xsEvent($f,'refund.json'));xsSend($f,xsEvent($f,'separate-order-canceled.json'));
    xsAssert(count($f['db']->rewards)===1 && $f['db']->bindings[$f['token']]['canceled']===1,'Two reversal events changed retained grant.');
};
foreach ([['refund.json','separate-order-canceled.json'],['separate-order-canceled.json','refund.json']] as $i=>$sequence) {
    $tests['separate chargeback cancellation order '.$i.' retains paid state']=static function()use($sequence):void {
        $f=xsFixture('separate');xsSend($f,xsEvent($f,'separate-payment.json'));xsSend($f,xsEvent($f,'separate-order-paid.json'));
        foreach ($sequence as $name) {
            $event=xsEvent($f,$name);
            if ($name==='refund.json') $event['refund_details']=['code'=>2,'reason'=>'Chargeback'];
            xsSend($f,$event);
        }
        xsAssert($f['db']->orders[$f['token']]['status']==='paid' && $f['db']->bindings[$f['token']]['review_reason']==='chargeback_ignored','Separate cancellation overwrote chargeback policy.');
        foreach ($sequence as $name) {
            $event=xsEvent($f,$name);
            if ($name==='refund.json') $event['refund_details']=['code'=>2,'reason'=>'Chargeback'];
            xsSend($f,$event,true);
        }
        xsSend($f,xsEvent($f,'separate-payment.json'),true);
        xsAssert(count($f['db']->rewards)===1 && $f['db']->orders[$f['token']]['status']==='paid','Chargeback replay changed credited reward.');
    };
}
$tests['declined payment is recorded and later valid payment can succeed']=static function():void {
    $f=xsFixture();xsAssert(xsSend($f,xsEvent($f,'ps-declined.json'))==='declined','Decline missing.');xsNoGrant($f);xsAssert($f['db']->orders[$f['token']]['status']==='failed','Decline status missing.');
    xsAssert(xsSend($f,xsEvent($f))==='fulfilled','A valid later paid attempt was suppressed.');
    $g=xsFixture();$event=xsEvent($g,'ps-declined.json');unset($event['transaction']['external_id']);xsAssert(xsSend($g,$event)==='unmatched_decline','Unmatched decline was guessed.');xsNoGrant($g);
};
$tests['dispute recorded without debit or duplicate recredit']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$event=xsEvent($f,'dispute.json');xsAssert(xsSend($f,$event)==='dispute_ignored','Dispute missing.');$event['action']='updating';$event['dispute']['status']='won';xsSend($f,$event);
    xsAssert(count($f['db']->rewards)===1 && $f['db']->orders[$f['token']]['status']==='paid','Dispute changed rewards.');
};
$tests['user validation allows minimal settings and rejects unknown account']=static function():void {
    $f=xsFixture();xsAssert(xsSend($f,xsEvent($f,'user-validation-without-settings.json'))==='user_validated','Optional settings were required.');
    $unknown=xsEvent($f,'user-validation.json');$unknown['user']['id']='43';xsReject(static function()use($f,$unknown):void{xsSend($f,$unknown);},'INVALID_USER');
    $wrong=xsEvent($f,'user-validation.json');$wrong['settings']['project_id']=999;xsReject(static function()use($f,$wrong):void{xsSend($f,$wrong);},'INVALID_PARAMETER');xsNoGrant($f);
    $merchant=xsEvent($f,'user-validation.json');$merchant['settings']['merchant_id']=999;xsReject(static function()use($f,$merchant):void{xsSend($f,$merchant);},'INVALID_PARAMETER');
};
$tests['user validation rejects malformed account IDs with INVALID_USER']=static function():void {
    $f=xsFixture();$reads=$f['db']->reads;$writes=$f['db']->writes;
    foreach (['FixturePlayer','test_xsolla_fixture_0001','','0','042','-1','1e3','2147483648','123456789012345678901',1.5,true,null,[],['value'=>'42']] as $id) {
        $event=xsEvent($f,'user-validation.json');$event['user']['id']=$id;
        xsReject(static function()use($f,$event):void{xsSend($f,$event);},'INVALID_USER');
    }
    $event=xsEvent($f,'user-validation.json');unset($event['user']['id']);
    xsReject(static function()use($f,$event):void{xsSend($f,$event);},'INVALID_USER');
    xsAssert($f['db']->reads===$reads && $f['db']->writes===$writes && !$f['db']->events,'Invalid account validation reached order persistence.');xsNoGrant($f);
};
foreach (['read','write','false_write','commit','transaction_state','silent_write'] as $failure) {
    $tests['database '.$failure.' rollback and callback retry']=static function()use($failure):void {
        $f=xsFixture();$f['db']->failure=$failure;$f['db']->failureSql=in_array($failure,['write','false_write'],true)?'INSERT INTO [dbo].[fixture_xsolla_events]':($failure==='silent_write'?'SET fulfilled=1':'');
        $event=xsEvent($f);xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);
        xsAssert(!$f['db']->active && !$f['db']->events && $f['db']->bindings[$f['token']]['transaction_id']===null,'Failed callback left durable partial effects.');
        xsAssert(xsSend($f,$event)==='fulfilled' && count($f['db']->rewards)===1,'Callback retry did not recover once.');
    };
}
foreach (['coins','vip'] as $reward) $tests[$reward.' reward mutation failure rolls back']=static function()use($reward):void {
    $f=xsFixture('combined',false,$reward);$f['shop']->failReward=true;$event=xsEvent($f);xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);xsAssert(!$f['db']->events,'Failed reward was acknowledged.');xsAssert(xsSend($f,$event)==='fulfilled' && count($f['db']->rewards)===1,'Reward retry double credited.');
};
$tests['silent separate financial evidence rejects after item evidence']=static function():void {
    $f=xsFixture('separate');xsSend($f,xsEvent($f,'separate-order-paid.json'));
    $f['db']->failure='silent_write';$f['db']->failureSql='SET transaction_id=?';$event=xsEvent($f,'separate-payment.json');
    xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);
    xsAssert((int)$f['db']->bindings[$f['token']]['payment_seen']===0 && (int)$f['db']->bindings[$f['token']]['items_seen']===1 && count($f['db']->events)===1,'Financial persistence failure changed earlier evidence.');
    xsAssert(xsSend($f,$event)==='fulfilled' && count($f['db']->rewards)===1,'Retried financial evidence failed to grant once.');
};
$tests['silent audit insertion rejects grant and permits retry']=static function():void {
    $f=xsFixture();$f['db']->failure='silent_write';$f['db']->failureSql='INSERT INTO [dbo].[fixture_xsolla_events]';$event=xsEvent($f);
    xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);
    xsAssert(!$f['db']->events && $f['db']->bindings[$f['token']]['transaction_id']===null,'Missing audit was acknowledged or left partial state.');
    xsAssert(xsSend($f,$event)==='fulfilled' && count($f['db']->rewards)===1,'Audit persistence retry recredited.');
};
$tests['inspect reports status and request IDs without credentials']=static function():void {
    $f=xsFixture();xsSend($f,xsEvent($f));$view=$f['service']->inspect();xsAssert(count($view['orders'])===1 && count($view['events'])===1,'Admin evidence missing.');
    $json=json_encode($view);xsAssert(strpos($json,'fixture-webhook-request')!==false && strpos($json,$f['settings']->secret())===false && strpos($json,$f['settings']->apiKey())===false,'Admin view leaked credentials or lost request IDs.');
};
$tests['malformed payload and exact money validation reject']=static function():void {
    foreach (['{','[]','{}'] as $raw) xsReject(static function()use($raw):void{Protocol::json($raw);},'INVALID_PARAMETER');
    foreach (['-1','1.001','1e2',null,true] as $amount) xsReject(static function()use($amount):void{Protocol::money($amount);},'INCORRECT_AMOUNT');
    xsAssert(Protocol::money('0010.0')==='10.00' && Protocol::money(10)==='10.00','Exact amount normalization changed.');
    foreach (['0','00','07001','-1','1e3',1.5,true,null] as $id) xsReject(static function()use($id):void{Protocol::id($id);},'INCORRECT_INVOICE');
    xsAssert(Protocol::id('7001')==='7001','Canonical transaction ID changed.');
};

foreach([false,true] as $sandbox) {
    $tests['provider preflight price and currency replace estimates '.($sandbox?'sandbox':'live')]=static function()use($sandbox):void {
        $f=xsFixture('combined',$sandbox,'coins',false);$f['transport']->preflightOverride=['content'=>['price'=>['amount'=>'9.9900','currency'=>'EUR']]];
        $f['service']->checkout($f['token'],42,'changed-price');$saved=$f['db']->orders[$f['token']];
        xsAssert($saved['price']==='9.99'&&$saved['currency']==='EUR'&&$saved['credits_amount']===1000,'Provider estimate update changed rewards or lost price.');
        xsAssert(hash_equals(Settings::rewardHash($saved),$f['db']->bindings[$f['token']]['reward_hash']),'Updated price lost its binding.');xsNoGrant($f);
    };
    foreach(['combined','separate'] as $model)foreach(['coins','vip'] as $reward) {
        $tests['signed price changes preserve '.$model.' '.$reward.' '.($sandbox?'sandbox':'live')]=static function()use($model,$reward,$sandbox):void {
            $f=xsFixture($model,$sandbox,$reward);$item=xsEvent($f,$model==='combined'?'combined-order-paid.json':'separate-order-paid.json');
            $item['order']['amount']='12.2500';$item['order']['currency']='BRL';
            if($model==='combined') {$item['billing']['purchase']['total']=['amount'=>'16.8937','currency'=>'EUR'];$item['billing']['payment_details']['payment']=['amount'=>20,'currency'=>'USD'];}
            else {$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order']);$payment['purchase']['total']=['amount'=>'16.8937','currency'=>'EUR'];xsSend($f,$payment);xsNoGrant($f);}
            xsAssert(xsSend($f,$item)===($sandbox?'sandbox_fulfilled':'fulfilled'),'Changed signed order price was rejected.');
            $saved=$f['db']->orders[$f['token']];xsAssert($saved['price']==='12.25'&&$saved['currency']==='BRL'&&count($f['db']->rewards)===1,'Final item price or delivery missing.');
            if($reward==='coins')xsAssert($f['db']->rewards[0]['amount']===1000,'Price was used to calculate coins.');
            else xsAssert($f['db']->rewards[0]['days']===30&&$f['db']->rewards[0]['level']===2,'Price was used to calculate VIP.');
            $item['order']['amount']='1.00';$item['order']['currency']='USD';xsSend($f,$item);
            xsAssert(count($f['db']->rewards)===1&&$f['db']->orders[$f['token']]['price']==='12.25'&&$f['db']->orders[$f['token']]['currency']==='BRL','Replay changed the fulfilled financial record.');
        };
    }
}
$tests['sandbox opaque catalog fallback accepts changed positive price']=static function():void {
    $f=xsFixture('combined',true,'coins',false);$f['transport']->orderStatus=401;$f['transport']->catalogOverride=['price'=>['amount'=>'8.9900','currency'=>'EUR']];
    $f['service']->checkout($f['token'],42,'changed-catalog');xsAssert($f['db']->orders[$f['token']]['price']==='8.99'&&$f['db']->orders[$f['token']]['currency']==='EUR','Catalog still required estimated prices.');xsNoGrant($f);
};
foreach(['combined','separate'] as $model) {
    $tests[$model.' all optional payment permission combinations']=static function()use($model):void {
        $optional=['country_wht'=>['amount'=>0.7,'currency'=>'USD'],'user_acquisition_fee'=>['amount'=>0.2,'currency'=>'USD'],'payment_account'=>['token'=>'private-fixture-marker'],'cards'=>['three_d_secure'=>['result'=>'private-fixture-marker']],'card_number'=>['card_bin'=>'123456','card_suffix'=>'9999'],'card_brand'=>'private-fixture-marker'];
        for($mask=0;$mask<64;++$mask) {
            $f=xsFixture($model,true);$event=xsEvent($f,$model==='combined'?'combined-order-paid.json':'separate-payment.json');
            unset($event['custom_parameters']);
            if($model==='combined') {$event['user']=['external_id'=>'42'];unset($event['billing']['transaction']['external_id']);$financial=&$event['billing'];}
            else {$event['user']=['id'=>'42'];unset($event['transaction']['external_id'],$event['purchase']['order']);$financial=&$event;}
            $bit=0;foreach($optional as $key=>$value){if($mask&(1<<$bit))$financial['payment_details'][$key]=$value;++$bit;}
            $financial['purchase']['total']=['amount'=>'13.7825','currency'=>'EUR'];unset($financial);
            $first=xsSend($f,$event);
            if($model==='separate'){xsAssert($first==='awaiting_order','Optional permissions blocked unlinked payment.');xsNoGrant($f);$item=xsEvent($f,'separate-order-paid.json');unset($item['custom_parameters']);xsAssert(xsSend($f,$item)==='sandbox_fulfilled','Minimal permission evidence did not join.');}
            else xsAssert($first==='sandbox_fulfilled','Optional permissions blocked combined payment.');
            xsSend($f,$event,true);xsAssert(count($f['db']->rewards)===1,'Permission replay granted twice.');
            xsAssert(strpos(json_encode($f['db']->events),'private-fixture-marker')===false,'Optional sensitive data entered the durable ledger.');
        }
    };
}
$tests['minimal user validation accepts custom parameters on or off without rewards']=static function():void {
    foreach([false,true] as $custom) {$f=xsFixture('combined',true);$event=['notification_type'=>'user_validation','user'=>['id'=>'42','country'=>'AR']];if($custom)$event['custom_parameters']=['webengine_order'=>$f['token'],'ignored'=>'private-fixture-marker'];xsAssert(xsSend($f,$event)==='user_validated','Minimal validation was rejected.');xsNoGrant($f);xsAssert(!$f['db']->events,'Validation recorded payment evidence.');}
};
$tests['separate optional order resolves without custom or external reference']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['custom_parameters'],$payment['transaction']['external_id']);$payment['purchase']['total']=['amount'=>18,'currency'=>'EUR'];$payment['purchase']['order']['lineitems'][0]['price']=['amount'=>'8.25','currency'=>'BRL'];
    xsAssert(xsSend($f,$payment)==='awaiting_evidence','Optional provider order failed correlation.');xsNoGrant($f);$item=xsEvent($f,'separate-order-paid.json');$item['order']['amount']='8.25';$item['order']['currency']='BRL';xsAssert(xsSend($f,$item)==='fulfilled','Different cart and billing prices did not join.');
};
foreach(['project','merchant','environment','user','amount','currency'] as $field) {
    $tests['unlinked financial rejects invalid '.$field]=static function()use($field):void {
        $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);
        if($field==='project')$payment['settings']['project_id']=999;if($field==='merchant')$payment['settings']['merchant_id']=999;if($field==='environment')$payment['transaction']['dry_run']=1;if($field==='user')$payment['user']['id']='43';if($field==='amount')$payment['purchase']['total']['amount']=0;if($field==='currency')$payment['purchase']['total']['currency']=[];
        xsReject(static function()use($f,$payment):void{xsSend($f,$payment);});xsNoGrant($f);xsAssert(!$f['db']->events,'Invalid orphan created durable evidence.');
    };
}
$tests['unlinked proof never picks the latest order or another invoice']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);$payment['transaction']['id']=7002;
    xsSend($f,$payment);xsAssert($f['db']->bindings[$f['token']]['transaction_id']===null,'Orphan was guessed onto an account order.');
    xsSend($f,xsEvent($f,'separate-order-paid.json'));xsNoGrant($f);xsAssert((int)$f['db']->bindings[$f['token']]['payment_seen']===0,'Other transaction supplied financial evidence.');
};
$tests['unlinked proof for another valid account cannot supply payment evidence']=static function():void {
    $f=xsFixture('separate');$f['service']=new Service($f['db'],$f['shop'],$f['settings'],$f['client'],static function(int $id):string{if($id===42)return 'FixturePlayer';if($id===43)return 'OtherFixturePlayer';throw new DomainException('Unknown fixture account.');});
    $payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);$payment['user']['id']='43';xsSend($f,$payment);
    xsSend($f,xsEvent($f,'separate-order-paid.json'));xsNoGrant($f);xsAssert((int)$f['db']->bindings[$f['token']]['payment_seen']===0,'Other account evidence granted a reward.');
};
foreach(['refund.json','partial-refund.json'] as $name)foreach([false,true] as $chargeback) {
    $tests['unlinked '.$name.' cancellation '.($chargeback?'chargeback':'review').' blocks late fulfillment']=static function()use($name,$chargeback):void {
        $f=xsFixture('separate',true);$cancel=xsEvent($f,$name);unset($cancel['custom_parameters'],$cancel['transaction']['external_id']);if($chargeback&&$name==='refund.json')$cancel['refund_details']=['code'=>2];else unset($cancel['refund_details']);
        xsAssert(xsSend($f,$cancel)==='awaiting_order','Unknown financial cancellation blocked sequential callbacks.');
        $payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);xsSend($f,$payment);
        xsSend($f,xsEvent($f,'separate-order-paid.json'));xsSend($f,$payment,true);xsNoGrant($f);xsAssert((int)$f['db']->bindings[$f['token']]['canceled']===1,'Pending cancellation was lost.');
        if($name==='partial-refund.json')xsAssert($f['db']->bindings[$f['token']]['review_reason']==='partial_refund','Partial refund classification lost.');
    };
}
$tests['sandbox chargeback retains sandbox status and one reward']=static function():void {
    $f=xsFixture('combined',true);xsSend($f,xsEvent($f));xsSend($f,xsEvent($f,'combined-order-canceled-chargeback.json'));xsAssert($f['db']->orders[$f['token']]['status']==='sandbox_paid'&&count($f['db']->rewards)===1,'Sandbox chargeback changed payment category or reward.');
};
foreach(['coins','vip'] as $reward)$tests['sandbox '.$reward.' mutation rolls back and retries once']=static function()use($reward):void {
    $f=xsFixture('combined',true,$reward);$f['shop']->failReward=true;$event=xsEvent($f);$event['order']['amount']='8.25';xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);xsAssert($f['db']->orders[$f['token']]['price']==='10.00'&&!$f['db']->events,'Sandbox failure persisted partial pricing/evidence.');xsAssert(xsSend($f,$event)==='sandbox_fulfilled'&&count($f['db']->rewards)===1,'Sandbox retry did not recover once.');
};
foreach(['SET price=?','SET reward_hash=?'] as $sql)$tests['silent provider price write '.$sql.' rolls back']=static function()use($sql):void {
    $f=xsFixture();$f['db']->failure='silent_write';$f['db']->failureSql=$sql;$event=xsEvent($f);$event['order']['amount']='8.25';xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);xsAssert($f['db']->orders[$f['token']]['price']==='10.00'&&hash_equals(Settings::rewardHash($f['db']->orders[$f['token']]),$f['db']->bindings[$f['token']]['reward_hash']),'Silent financial persistence corrupted snapshot.');xsAssert(xsSend($f,$event)==='fulfilled','Price failure retry failed.');
};
$tests['repricing cannot bless a reward changed during persistence']=static function():void {
    $f=xsFixture();$f['db']->tamperOnReprice=true;$event=xsEvent($f);$event['order']['amount']='8.25';xsReject(static function()use($f,$event):void{xsSend($f,$event);});xsNoGrant($f);xsAssert($f['db']->orders[$f['token']]['credits_amount']===1000&&$f['db']->orders[$f['token']]['price']==='10.00','Reward mutation during repricing was committed.');
};
$tests['financial and item race joins after an initially unlinked lookup']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);
    $f['db']->afterUnlinkedLookup=static function()use($f):void { xsSend($f,xsEvent($f,'separate-order-paid.json')); };
    xsAssert(xsSend($f,$payment)==='fulfilled'&&count($f['db']->rewards)===1,'Racing evidence was acknowledged but stranded.');xsSend($f,$payment);xsAssert(count($f['db']->rewards)===1,'Racing replay regranted.');
};
$tests['silent adoption of a staged receipt rolls back and permits retry']=static function():void {
    $f=xsFixture('separate');$payment=xsEvent($f,'separate-payment.json');unset($payment['purchase']['order'],$payment['transaction']['external_id'],$payment['custom_parameters']);xsSend($f,$payment);
    xsSend($f,xsEvent($f,'separate-order-paid.json')); // Fulfilled from the staged proof; adoption still must persist.
    $f['db']->failure='silent_write';$f['db']->failureSql='SET order_token=?,outcome=?';xsReject(static function()use($f,$payment):void{xsSend($f,$payment);});
    xsAssert(count($f['db']->rewards)===1,'Receipt adoption failure regranted.');xsAssert(xsSend($f,$payment)==='already_fulfilled','Receipt adoption retry did not recover.');
};

$passed=0;$failures=[];
foreach ($tests as $label=>$test) {
    try { $test();++$passed; }
    catch (Throwable $error) { $failures[]=$label.': '.$error->getMessage(); }
}
foreach ($failures as $failure) fwrite(STDERR,'FAIL: '.$failure.PHP_EOL);
echo ($failures?'FAIL':'PASS').': '.$passed.'/'.count($tests).' offline Xsolla checks. Mock HTTP and transactional fixtures only.'.PHP_EOL;
exit($failures?1:0);
