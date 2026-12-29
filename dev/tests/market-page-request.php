<?php
declare(strict_types=1);
/**
 * The Item Market page hands the contract the request as it arrived.
 *
 * The contract owns the request vocabulary, and the HTTP adapter hands it the
 * request body alone. The page used to add a rule of its own: it read the
 * vault from the address and wrote it into the request, so the same request
 * meant one thing to the page and another to the adapter, and the dialog that
 * names the main warehouse could deliver somewhere else.
 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';

/** Records what the page handed the contract, and answers it. */
final class MarketPageApplication
{
    public function limits():array{return ['slot_min'=>0,'slot_max'=>239,'min_price'=>25,'max_price'=>5000000,'min_duration_days'=>2,'max_duration_days'=>14,'default_duration_days'=>5,'fee_percent'=>7,'allowed_currencies'=>['WCOIN']];}
    public function purchase(array $input,string $account,string $actorIp):array
    {
        $GLOBALS['marketRequest']=$input;
        return ['status'=>'SOLD','listing_id'=>7,'vault_number'=>0,'delivered_slot'=>3];
    }
    public function listItem(array $input,string $account,string $actorIp):array{$GLOBALS['marketRequest']=$input;return ['vault_number'=>0];}
    public function cancelListing(array $input,string $account,string $actorIp,?string $actorId=null):array{$GLOBALS['marketRequest']=$input;return [];}
    public function reclaimListing(array $input,string $account,string $actorIp):array{$GLOBALS['marketRequest']=$input;return [];}
}
final class MarketPageCore
{
    // The page does not ask the core for the contract: it reads the
    // container entry, so a deployment can replace the contract. This core
    // deliberately offers no accessor for it.
    public function tooltip():object{return new stdClass();}
}

$scenarios=['body-vault','form-vault','address-vault','listing-vault'];
$scenario=$argv[1]??'';
if($scenario===''){
    foreach($scenarios as $case){
        $process=proc_open([PHP_BINARY,__FILE__,$case],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not launch the market page fixture.');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException('Market page fixture failed: '.$case."\n".$output.$errors);
    }
    echo 'PASS: '.count($scenarios).' market page request vocabulary scenarios. In-memory services only; no installed bootstrap, SQL or HTTP.'.PHP_EOL;
    exit(0);
}
if(!in_array($scenario,$scenarios,true))throw new RuntimeException('Unknown fixture case.');
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');

$GLOBALS['marketCore']=new MarketPageCore();
$GLOBALS['marketRequest']=null;
function backend(){return new class{
    public function omniversalSdk(){return $this;}
    public function itemCommerce(){return $this;}
    public function tooltip(){return $GLOBALS['marketCore']->tooltip();}
    public function marketApplication(){return new MarketPageApplication();}

    public function services(){return $this;}
    public function get($name){
        if($name==='commerce.core')return $GLOBALS['marketCore'];
        if($name==='commerce.market-application')return new MarketPageApplication();
        throw new RuntimeException('Unexpected service '.$name);
    }
};}
function isLoggedIn(){return true;}
function csrf_validate(){return true;}
function message($type,$text){}
function redirect($one,$two){throw new RuntimeException('Unexpected redirect');}

$_SESSION=['username'=>'Tester'];
$_SERVER['REQUEST_METHOD']='POST';
switch($scenario){
    case 'body-vault':
        // The request names the vault, and the address names another one.
        $_GET=['vault'=>'2'];$_POST=['market_action'=>'buy','listing_id'=>'5','vault'=>'5'];
        break;
    case 'form-vault':
        // The form states the vault in the contract's own field name.
        $_GET=[];$_POST=['market_action'=>'buy','listing_id'=>'5','vault_number'=>'2'];
        break;
    case 'address-vault':
        // The address names a vault the request does not.
        $_GET=['vault'=>'3'];$_POST=['market_action'=>'buy','listing_id'=>'5'];
        break;
    case 'listing-vault':
        $_GET=['vault'=>'3'];$_POST=['market_action'=>'list','slot'=>'4','price'=>'100','vault_number'=>'2'];
        break;
}

register_shutdown_function(static function()use($scenario):void{
    $input=$GLOBALS['marketRequest'];
    if(!is_array($input)){fwrite(STDERR,'FAIL: market page '.$scenario.' :: the contract was never called'.PHP_EOL);exit(1);}
    $ok=true;
    if($scenario==='body-vault'){
        // The request's own vault reaches the contract, and the address does
        // not overwrite it.
        $ok=($input['vault']??'')==='5'&&!array_key_exists('vault_number',$input);
    }elseif($scenario==='form-vault'){
        $ok=($input['vault_number']??'')==='2';
    }elseif($scenario==='address-vault'){
        // The page adds nothing the request did not name, so the contract's
        // own rule decides the vault.
        $ok=!array_key_exists('vault_number',$input)&&!array_key_exists('vault',$input);
    }else{
        $ok=($input['vault_number']??'')==='2';
    }
    if(!$ok){
        fwrite(STDERR,'FAIL: market page '.$scenario.' :: request='.json_encode($input).PHP_EOL);
        exit(1);
    }
    echo 'PASS: market page '.$scenario.' (synthetic page module).'.PHP_EOL;
});

require $root.'/modules/usercp/itemmarket.php';
