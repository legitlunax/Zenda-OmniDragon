<?php
declare(strict_types=1);
/**
 * The webshop and item market pages answer a failure through the shared policy.
 *
 * A page used to decide for itself what a failure meant. The checkout catch
 * kept an unexpected failure away from the player and the page catch showed
 * its message, so a driver message could reach a browser. These scenarios
 * drive the real page modules and read what the player is actually told.
 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';

/** A marker that must never reach a player. */
const FIXTURE_DRIVER_DETAIL='SQLSTATE[08001] driver detail that must not reach a player';
/** The sentence a service refusal keeps. */
const FIXTURE_REFUSAL='Select a valid item from your warehouse.';

final class FixtureCommerceApplication
{
    private string $mode;
    public function __construct(string $mode){$this->mode=$mode;}
    private function fail(): array
    {
        if($this->mode==='refusal')throw new \DomainException(FIXTURE_REFUSAL);
        throw new \RuntimeException(FIXTURE_DRIVER_DETAIL);
    }
    public function isOnline(string $account):bool{return false;}
    public function limits():array{return ['slot_min'=>0,'min_price'=>25,'max_price'=>5000000,'min_duration_days'=>2,'max_duration_days'=>14,'default_duration_days'=>5,'fee_percent'=>7,'allowed_currencies'=>['WCOIN']];}
    public function tooltip():object{return new \stdClass();}
    public function viewModel(string $account):array{return $this->fail();}
    public function browse(array $input):array{return $this->fail();}
    public function vaultSummary(string $account):array{return ['vaults'=>[],'selected'=>0];}
    public function storageGrid(string $account,array $input=[]):array{return $this->fail();}
    public function sellerListings(string $account,?string $status=null):array{return [];}
    public function purchaseHistory(string $account):array{return [];}
    public function orders(string $account,int $limit=50):array{return [];}
    public function packages(array $input=[]):array{return [];}
    public function customPreview(array $input):array{return $this->fail();}
    public function checkout(array $input,string $account,string $actorIp):array{return $this->fail();}
    public function listItem(array $input,string $account,string $actorIp):array{return $this->fail();}
    public function purchase(array $input,string $account,string $actorIp):array{return $this->fail();}
    public function cancelListing(array $input,string $account,string $actorIp,?string $actorId=null):array{return $this->fail();}
    public function reclaimListing(array $input,string $account,string $actorIp):array{return $this->fail();}
}

final class FixtureCommerceCore
{
    private string $mode;
    public function __construct(string $mode){$this->mode=$mode;}
    // The page does not ask the core for the contract: it reads the
    // container entry, so a deployment can replace the contract. This core
    // deliberately offers no accessor for it.
    public function tooltip():object{return new \stdClass();}
}

$scenarios=['webshop-refusal','webshop-outage','webshop-page-outage','market-refusal','market-outage','market-page-outage'];
$scenario=$argv[1]??'';
if($scenario===''){
    // A page answers a POST with a redirect and ends the request, so every
    // case needs its own process.
    foreach($scenarios as $case){
        $process=proc_open([PHP_BINARY,__FILE__,$case],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not launch the commerce page fixture.');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException('Commerce page fixture failed: '.$case."\n".$output.$errors);
    }
    echo 'PASS: '.count($scenarios).' commerce page failure scenarios through the shared policy. In-memory services only; no installed bootstrap, SQL or HTTP.'.PHP_EOL;
    exit(0);
}
if(!in_array($scenario,$scenarios,true))throw new RuntimeException('Unknown fixture case.');
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');

$mode=strpos($scenario,'refusal')!==false?'refusal':'outage';
$isWebshop=strpos($scenario,'webshop')===0;
$isPost=substr($scenario,-6)!=='-outage'||strpos($scenario,'page-outage')===false;
// A page scenario renders the page; the others answer a POST.
$isPage=strpos($scenario,'-page-')!==false;
$GLOBALS['fixtureCore']=new FixtureCommerceCore($mode);
$GLOBALS['fixtureApplication']=new FixtureCommerceApplication($mode);
$GLOBALS['fixtureMessages']=[];

function backend(){return new class{
    public function omniversalSdk(){return $this;}
    public function itemCommerce(){return $this;}
    public function tooltip(){return $GLOBALS['fixtureCore']->tooltip();}
    public function marketApplication(){return $GLOBALS['fixtureApplication'];}
    public function webshopApplication(){return $GLOBALS['fixtureApplication'];}

    public function services(){return $this;}
    public function get($name){
        if($name==='commerce.core')return $GLOBALS['fixtureCore'];
        if($name==='commerce.market-application'||$name==='commerce.webshop-application')return $GLOBALS['fixtureApplication'];
        throw new RuntimeException('Unexpected service '.$name);
    }
};}
function isLoggedIn(){return true;}
function csrf_validate(){return true;}
function message($type,$text){$GLOBALS['fixtureMessages'][]=['type'=>$type,'text'=>$text];}
function redirect($one,$two){throw new RuntimeException('Unexpected redirect');}

$_SESSION=['username'=>'Tester'];
if($isPage){
    $_SERVER['REQUEST_METHOD']='GET';$_GET=[];$_POST=[];
}else{
    $_SERVER['REQUEST_METHOD']='POST';
    $_GET=[];
    $_POST=$isWebshop?['webshop_action'=>'buy_single','return_tab'=>'catalog']:['market_action'=>'buy','return_tab'=>'browse'];
}

register_shutdown_function(static function()use($scenario,$mode,$isPage,$isWebshop):void{
    $flash=$isWebshop?($_SESSION['webshop_flash']??[]):($_SESSION['market_flash']??[]);
    $messages=$GLOBALS['fixtureMessages']??[];
    $told=$isPage
        ?implode(' ',array_column($messages,'text'))
        :(string)($flash[1]??'');
    $type=$isPage?(string)($messages[0]['type']??''):(string)($flash[0]??'');
    $ok=$type==='error'&&$told!==''&&strpos($told,FIXTURE_DRIVER_DETAIL)===false;
    if($mode==='refusal'){
        // A refusal keeps the sentence the service wrote and asks for no
        // support reference: the player can act on it.
        $ok=$ok&&strpos($told,FIXTURE_REFUSAL)!==false&&strpos($told,'Reference: ')===false;
    }elseif($isPage){
        // A page that cannot render answers with its own safe sentence, the
        // way the gift page does, and keeps no part of the failure.
        $ok=$ok&&strpos($told,'temporarily unavailable')!==false&&strpos($told,'Reference: ')===false;
    }else{
        // An outage keeps no sentence of its own and answers with a reference.
        $ok=$ok&&strpos($told,'Reference: ')!==false;
    }
    if(!$ok){
        fwrite(STDERR,'FAIL: commerce page '.$scenario.' :: type='.$type.' told=['.$told.']'.PHP_EOL);
        exit(1);
    }
    echo 'PASS: commerce page '.$scenario.' (synthetic page module).'.PHP_EOL;
});

require $root.'/modules/usercp/'.($isWebshop?'webshop.php':'itemmarket.php');
