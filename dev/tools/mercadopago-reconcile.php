<?php
declare(strict_types=1);
// Default is read-only. --apply records verified evidence for paid, delivered orders only.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/bootstrap.php';
require_once dirname(__DIR__,2).'/includes/config/webengine.tables.php';
require_once dirname(__DIR__,2).'/includes/classes/class.mercadopagowebhook.php';
if(!isset($argv[1])||!ctype_digit($argv[1])||(int)$argv[1]<1)throw new InvalidArgumentException('Use a positive local order ID.');
$apply=in_array('--apply',$argv,true);
$table=ZendaWeb_VIPSHOP_ORDERS;
if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$table))throw new RuntimeException('Invalid orders table.');
$order=backend()->connections()->get('MuOnline')->query_fetch_single('SELECT order_token,gateway,price,currency,gateway_txn_id,delivered FROM ['.$table.'] WHERE order_id=?',[(int)$argv[1]]);
if(!is_array($order)||$order['gateway']!=='mercadopago')throw new RuntimeException('MercadoPago order not found.');
$cfg=backend()->config()->json('vipshop');
$client=new WebEngine\Backend\Payments\MercadoPago\Client((string)($cfg['mercadopago_access_token']??''));
$get=static function($method,$url)use($client){if($method!=='GET')throw new RuntimeException('Diagnostic only permits GET.');return $client->request($method,$url);};
[$http,$search]=$get('GET','https://api.mercadopago.com/v1/payments/search?'.http_build_query(['external_reference'=>$order['order_token'],'limit'=>20]));
if($http!==200||!is_array($search)){echo json_encode(['order_id'=>(int)$argv[1],'provider_http'=>$http,'lookup_succeeded'=>false],JSON_PRETTY_PRINT).PHP_EOL;exit(1);}
if((int)($search['paging']['total']??0)>20)throw new RuntimeException('Too many related payments; manual review required.');
$shop=new class($order){
    private array $order;
    public bool $verified=false;
    public ?string $transaction=null;
    public function __construct(array $order){$this->order=$order;}
    public function getOrderByToken($token){return $token===$this->order['order_token']?$this->order:null;}
    public function completeVerifiedOrder($token,$txn,$gateway){if($token!==$this->order['order_token']||$gateway!=='mercadopago')throw new RuntimeException('Unexpected completion.');$this->verified=true;$this->transaction=(string)$txn;return true;}
    public function refundOrder($token){/* Read-only: never change local delivery or refund state. */}
};
$results=[];$verified=[];
foreach(($search['results']??[]) as $payment){
    if(($payment['external_reference']??null)!==$order['order_token'])continue;
    $shop->verified=false;$shop->transaction=null;$events=[];
    $handler=new MercadoPagoWebhook($shop,$get,static function($event,$detail)use(&$events){$events[]=$event;});
    [$status,$result]=$handler->handle(['type'=>'payment','data'=>['id'=>(string)$payment['id']]]);
    $results[]=['provider_status'=>$payment['status']??null,'currency'=>$payment['currency_id']??null,'verified_against_local_order'=>$shop->verified,'handler_http'=>$status,'handler_result'=>$result,'events'=>$events];
    if($status!==200&&$apply)throw new RuntimeException('Provider validation failed; no local data was changed.');
    if($shop->verified)$verified[]=$shop->transaction;
}
if($apply){
    if(count($verified)!==1)throw new RuntimeException('Exactly one verified payment is required; no local data was changed.');
    WebEngine\Backend\Payments\Runtime::boot(false);
    backend()->services()->get('payments.shop')->completeVerifiedOrder($order['order_token'],$verified[0],'mercadopago',null,true);
    // The public snapshot contains no financial details and is safe to regenerate.
    $cache=dirname(__DIR__,2).'/includes/cache/hall-of-honor.cache';
    if(is_file($cache))unlink($cache);
}
echo json_encode(['order_id'=>(int)$argv[1],'provider_http'=>$http,'lookup_succeeded'=>true,'verification_recorded'=>$apply,'payments'=>$results],JSON_PRETTY_PRINT).PHP_EOL;
