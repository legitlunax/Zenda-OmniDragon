<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// The Zen exchange no longer owns a connection: the test proves the migrated
// service delegates every backend call to the Commerce Core gateway.
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Commerce\BuyZen;
use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\CurrencyGatewayInterface;
$checks=0;
function zenCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

/** A gateway double that records what the service asked for. */
class ZenGatewayDouble implements CurrencyGatewayInterface
{
    public array $requests=[];
    public array $characters=['Hero'];
    public string $failure='';
    public bool $replayed=false;
    public function catalog():array{return ['ZEN'=>['code'=>'ZEN','name'=>'Zen','owner'=>'account','maximum'=>2000000000,'default'=>true,'is_native'=>true]];}
    public function balance(string $code,string $account,?string $character=null):int{return 100;}
    public function balances(string $account,?string $character=null):array{return ['ZEN'=>100];}
    public function zen(string $account):int{return 100;}
    public function charZen(string $account,string $character):int{return 50;}
    public function coins(string $account,?string $character=null):array{return [];}
    public function characters(string $account):array{return array_map(static fn(string $n):array=>['name'=>$n,'level'=>10,'class'=>0,'zen'=>50,'blocked'=>false],$this->characters);}
    public function deduct(string $code,string $account,int $amount,string $reason,?string $character=null):int{return 0;}
    public function credit(string $code,string $account,int $amount,string $reason,?string $character=null):int{return 0;}
    public function adjust(string $code,string $account,int $delta,string $reason,?string $character=null):int{return 0;}
    public function transfer(string $code,string $fromAccount,string $toAccount,int $amount,string $reason,?string $fromCharacter=null,?string $toCharacter=null):array{return [];}
    public function codeForCreditConfig(int $configId):string
    {
        if($this->failure==='unbound')throw new CommerceCoreException(CommerceCoreException::REJECTED,'Bind this currency in Commerce Core before using it.');
        return 'POINTS';
    }
    public function codeForCreditReference(string $reference):?string{return null;}
    public function exchange(array $request):array
    {
        $this->requests[]=$request;
        if($this->failure==='reject')throw new CommerceCoreException(CommerceCoreException::REJECTED,'Insufficient commerce balance or currency limit exceeded.');
        if($this->failure==='unavailable')throw new CommerceCoreException(CommerceCoreException::UNAVAILABLE,'The commerce service is unavailable.');
        if($this->failure==='raw')throw new RuntimeException('SQLSTATE[HY000] driver text with a table name');
        return ['code'=>$request['code'],'amount'=>$request['amount'],'received'=>$request['amount']*$request['ratio'],'target'=>$request['target'],'character'=>$request['character'],'transaction'=>1,'status'=>'DEBITED','replayed'=>$this->replayed,'balance'=>200];
    }
}
function zenService(CurrencyGatewayInterface $currencies,array $settings=[]):BuyZen
{
    return new BuyZen($currencies,array_replace(['active'=>true,'max_zen'=>1000,'increment_rate'=>100,'exchange_ratio'=>10,'credit_config'=>1],$settings));
}
$request=str_repeat('a',48);

// 1. A successful exchange describes the request and never touches a backend itself.
$gateway=new ZenGatewayDouble();
$service=zenService($gateway);
zenCheck($service->purchase('Fixture','Hero','10',$request)===100,'Successful exchange preserves the configured ratio');
zenCheck(count($gateway->requests)===1,'The service performs exactly one gateway call');
$sent=$gateway->requests[0];
zenCheck($sent['code']==='POINTS'&&$sent['account']==='Fixture'&&$sent['amount']===10,'The gateway receives the debit currency, the account and the amount');
zenCheck($sent['target']==='CHAR_ZEN'&&$sent['character']==='Hero','The gateway receives the target currency and the character');
zenCheck($sent['ratio']===10&&$sent['limit']===1000,'The gateway receives the exchange ratio and the balance limit');
zenCheck($sent['idempotency_key']===$request,'The gateway receives the replay key of the request');

// 2. A replay is refused and never applied twice.
$gateway->replayed=true;
$replayRejected=false;
try{zenService($gateway)->purchase('Fixture','Hero','10',$request);}catch(DomainException $error){$replayRejected=strpos($error->getMessage(),'already processed')!==false;}
zenCheck($replayRejected,'A replayed exchange is refused by the service');

// 3. An invalid request never reaches the gateway.
foreach([0,-1,'1e1','10.5',[],11] as $bad){
    $gateway=new ZenGatewayDouble();$rejected=false;
    try{zenService($gateway)->purchase('Fixture','Hero',$bad,$request);}catch(DomainException $error){$rejected=true;}
    zenCheck($rejected&&$gateway->requests===[],'An invalid amount is refused before the gateway is called');
}
$gateway=new ZenGatewayDouble();$rejected=false;
try{zenService($gateway)->purchase('Fixture','Hero','10',str_repeat('z',48));}catch(DomainException $error){$rejected=true;}
zenCheck($rejected&&$gateway->requests===[],'An invalid replay key is refused before the gateway is called');
$gateway=new ZenGatewayDouble();$rejected=false;
try{zenService($gateway)->purchase('Fixture','Bad Name','10',$request);}catch(DomainException $error){$rejected=true;}
zenCheck($rejected&&$gateway->requests===[],'An invalid character is refused before the gateway is called');
$gateway=new ZenGatewayDouble();$rejected=false;
try{zenService($gateway,['active'=>false])->purchase('Fixture','Hero','10',$request);}catch(DomainException $error){$rejected=true;}
zenCheck($rejected&&$gateway->requests===[],'A disabled exchange never reaches the gateway');

// 4. The gateway error boundary is preserved for the person who acts on it.
$gateway=new ZenGatewayDouble();$gateway->failure='reject';$message='';
try{zenService($gateway)->purchase('Fixture','Hero','10',$request);}catch(DomainException $error){$message=$error->getMessage();}
zenCheck(strpos($message,'Insufficient')!==false,'A business rule keeps its message');
$gateway=new ZenGatewayDouble();$gateway->failure='unbound';$message='';
try{zenService($gateway)->purchase('Fixture','Hero','10',$request);}catch(DomainException $error){$message=$error->getMessage();}
zenCheck(strpos($message,'Bind this currency')!==false,'An unbound currency explains what the administrator must do');

// 5. An unexpected failure never leaks a driver message.
$gateway=new ZenGatewayDouble();$gateway->failure='raw';$leaked=false;$safe='';
try{zenService($gateway)->purchase('Fixture','Hero','10',$request);}catch(RuntimeException $error){$safe=$error->getMessage();$leaked=strpos($safe,'SQLSTATE')!==false||strpos($safe,'driver')!==false;}
zenCheck(!$leaked&&strpos($safe,'unavailable')!==false,'An unexpected failure is reduced to a safe message');

// 6. The real controller asks the gateway for the character list and shows the result.
function isLoggedIn(){return true;}
function mconfig($key){return true;}
function lang($key,$return=true){return $key;}
function Decode($value){return $value;}
function csrf_field(){return '<input name="csrf_token" value="fixture-csrf" type="hidden">';}
function csrf_validate(){return ($_POST['csrf_token']??'')==='fixture-csrf';}
function message($type,$text){$GLOBALS['zenMessages'][]=[$type,$text];}
function backend(){return new class{
    public function services(){return $this;}
    public function get($name){
        if($name==='commerce.buyzen')return $GLOBALS['controllerZen'];
        if($name==='commerce.api')return new class{public function currencies(){return $GLOBALS['controllerGateway'];}};
        throw new RuntimeException('Unexpected service '.$name);
    }
    public function config(){return $this;}
    public function xml($name){if($name!=='usercp.buyzen')throw new RuntimeException('Unexpected configuration');return ['active'=>true,'max_zen'=>1000,'increment_rate'=>100,'exchange_ratio'=>10,'credit_config'=>1];}
};}
function zenController(array $post=[]):string{
    $_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$GLOBALS['zenMessages']=[];
    ob_start();include dirname(__DIR__,2).'/modules/usercp/buyzen.php';return ob_get_clean();
}
$controllerGateway=new ZenGatewayDouble();
$controllerZen=zenService($controllerGateway);
$_SESSION=['username'=>'Fixture'];
$form=zenController();
zenCheck(strpos($form,'csrf_token')!==false&&strpos($form,'name="request_id"')!==false,'Actual form carries CSRF and replay tokens');
zenCheck(strpos($form,'>Hero<')!==false,'The character list comes from the gateway');
$token=$_SESSION['buyzen_request_id'];
zenController(['csrf_token'=>'fixture-csrf','request_id'=>$token,'character'=>'Hero','credits'=>'10','submit'=>'submit']);
zenCheck(($zenMessages[0][0]??null)==='success','The controller reports the exchange the gateway performed');
zenCheck(count($controllerGateway->requests)===1&&$controllerGateway->requests[0]['target']==='CHAR_ZEN','The controller exchange reached the gateway as one request');
$controllerGateway->replayed=true;
zenController(['csrf_token'=>'fixture-csrf','request_id'=>$token,'character'=>'Hero','credits'=>'10','submit'=>'submit']);
zenCheck(($zenMessages[0][0]??null)==='error','The controller reports a refused exchange as an error');
echo 'PASS: '.$checks.' Zen exchange gateway delegation, replay, validation and error boundary checks.'.PHP_EOL;
