<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Application\MarketApplication;
use ZendaMod\CommerceCore\Application\WebshopApplication;
use ZendaMod\CommerceCore\Application\IdempotencyKey;
use ZendaMod\CommerceCore\Application\VaultSummary;
use ZendaMod\CommerceCore\Application\WorkshopApplication;
use ZendaMod\CommerceCore\Api\ApiGuard;
use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\CommerceFailure;
use ZendaMod\CommerceCore\Contracts\WorkshopGateway;
use ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use ZendaMod\CommerceCore\Contracts\ItemCodecInterface;
use ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Contracts\StorageContainerInterface;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Market\MarketService;
use ZendaMod\CommerceCore\Domain\AccountOfflineRequiredException;
use ZendaMod\CommerceCore\Domain\Market\ItemVocabulary;
use ZendaMod\CommerceCore\Contracts\ItemVocabularyInterface;
use ZendaMod\CommerceCore\Contracts\MarketApplicationInterface;
use ZendaMod\CommerceCore\Contracts\WebshopApplicationInterface;
use ZendaMod\CommerceCore\Contracts\WorkshopApplicationInterface;

require_once dirname(__DIR__) . '/Support/DraftAuthority.php';

/**
 * The shared application contracts and the consumers that use them.
 *
 * The page and the HTTP adapter have to mean the same thing by the same
 * request, so the contract owns the request vocabulary, the deployment bounds
 * and the offline guard. This suite proves the contract owns them, and that
 * the consumers no longer repeat them.
 */
return static function(callable $check,callable $throws):void {
    $db=new class implements SqlConnectionInterface {
        public array $queries=[];
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return false;}
        public function fetchAll(string $sql,array $params=[]):array{return [];}
        public function fetchOne(string $sql,array $params=[]):?array{return null;}
        public function execute(string $sql,array $params=[]):int{return 0;}
        public function transaction(callable $operation){return $operation($this);}
    };
    $codec=new class implements ItemCodecInterface {
        public function byteSize():int{return 16;}
        public function encode(array $properties):string{return str_repeat("\x00",16);}
        public function decode(string $binary):?array{return ['group'=>0,'index'=>0,'level'=>0,'durability'=>255,'serial'=>'1','skill'=>false,'luck'=>false,'additional'=>0,'excellent'=>0,'ancient'=>0];}
    };
    $catalog=new ItemCatalogService(new class {
        public function active():?array{return ['id'=>1,'tag'=>'test'];}
        public function item(int $group,int $index):?array{return ['name'=>'Kris','width'=>1,'height'=>2,'slot'=>0,'group'=>$group,'index'=>$index];}
        public function exists(int $group,int $index):bool{return true;}
        public function list():array{return [];}
        public function versions():array{return [];}
    });
    $currencies=new class implements CurrencyProviderInterface {
        public function balance(string $code,string $account,?string $character=null,bool $forUpdate=false):int{return 1000;}
        public function adjust(string $code,string $account,int $amount,?string $character=null):int{return 1000;}
        public function definitions():array{return ['WCOIN'=>['active'=>true,'maximum'=>2000000000]];}
    };
    $accounts=new class implements AccountRepositoryInterface {
        public function find(string $id,bool $forUpdate=false):?array{return ['memb___id'=>$id,'bloc_code'=>0];}
        public function assertUsable(string $id,bool $forUpdate=false):array{return ['memb___id'=>$id,'bloc_code'=>0];}
    };
    $online=new class implements OnlineStatusVerifierInterface {
        public bool $connected=false;
        public function isAccountOnline(string $id,bool $lock=false):bool{return $this->connected;}
        public function assertOffline(string $id,bool $lock=true):void{if($this->connected)throw new \DomainException('The account must be confirmed offline past the disconnect grace period.');}
    };
    // A deployment with a 240-slot warehouse. A consumer that repeats another
    // deployment's slot count would offer slots this deployment does not have.
    $container=new class implements StorageContainerInterface {
        public function read(string $account,?string $character=null,int $number=0,bool $lock=false):array{return [];}
        public function compareAndSwap(string $account,string $expected,string $replacement,?string $character=null,int $number=0):void{}
        public function layout():array{return ['item_bytes'=>16,'slots'=>240,'width'=>8,'height'=>30,'offset'=>0];}
    };
    $adapter=new class($db,$currencies,$accounts,$online,$container) implements DatabaseAdapterInterface {
        private $db;private $currencies;private $accounts;private $online;private $container;
        public function __construct($db,$currencies,$accounts,$online,$container){$this->db=$db;$this->currencies=$currencies;$this->accounts=$accounts;$this->online=$online;$this->container=$container;}
        public function profile():string{return 'muemu';}
        public function connection():SqlConnectionInterface{return $this->db;}
        public function accounts():AccountRepositoryInterface{return $this->accounts;}
        public function characters():ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface{throw new \LogicException('The market application does not read characters directly.');}
        public function storage(string $kind):StorageContainerInterface{return $this->container;}
        public function currencies():CurrencyProviderInterface{return $this->currencies;}
        public function online():OnlineStatusVerifierInterface{return $this->online;}
        public function serials():ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface{throw new \LogicException('The market application does not allocate serials.');}
        public function capabilities():array{return ['max_item_level'=>15,'max_item_index'=>511,'serial_bytes'=>4];}
        public function mapping():array{return [];}
        public function diagnostics():array{return ['ok'=>true,'read_only'=>false];}
        public function assertWritable():void{}
    };
    $market=new MarketService($adapter,$codec,$catalog,null,null,'dbo',[
        'enabled'=>true,'check_schema'=>false,'fee_percent'=>7,'min_price'=>25,'max_price'=>5000000,
        'min_duration_days'=>2,'max_duration_days'=>14,'default_duration_days'=>5,
        'allowed_currencies'=>['WCOIN'],'pin_enabled'=>true,
    ]);
    $application=new MarketApplication($market,$catalog);

    // -- The bounds come from the deployment, not from a repeated literal ---
    $limits=$application->limits();
    $check($limits['slot_max']===239,'The slot range comes from the deployment warehouse, not from a fixed count');
    $check($limits['slot_min']===0,'The slot range starts at the first slot');
    $check($limits['min_price']===25&&$limits['max_price']===5000000,'The price bounds come from the market configuration');
    $check($limits['min_duration_days']===2&&$limits['max_duration_days']===14&&$limits['default_duration_days']===5,'The listing duration bounds come from the market configuration');
    $check($limits['fee_percent']===7&&$limits['allowed_currencies']===['WCOIN'],'The market configuration is reported unchanged');

    // -- The request vocabulary is the same for every consumer ---
    $request=$application->browseRequest(['market_page'=>'3','group'=>'7','currency'=>'wcoin','level_min'=>'4','name'=>'Kris','exc_opts'=>['a','b'],'exc_match'=>'any','limit'=>'500']);
    $check($request['page']===3,'The market page number is read from the shared vocabulary');
    $check($request['limit']===100,'The market page size is bounded');
    $check($request['filters']['group']===7&&$request['filters']['level_min']===4,'The numeric market filters are normalised');
    $check($request['filters']['currency']==='WCOIN','The market currency filter is normalised');
    $check($request['filters']['name']==='Kris'&&$request['filters']['exc_opts']===['a','b']&&$request['filters']['exc_match']==='any','The market text and option filters are normalised');
    $check(!array_key_exists('sort',$request['filters'])||is_string($request['filters']['sort']),'An absent market filter stays absent instead of excluding everything');
    $check($application->browseRequest(['group'=>'-4'])['filters']===[],'A negative market filter is dropped');
    $check($application->browseRequest(['exc_match'=>'maybe'])['filters']===[],'An unknown market match mode is dropped');

    // -- The offline guard has one message for every action ---
    $online->connected=true;
    $throws(static function()use($application){$application->assertOffline('Tester','listing items');},'A connected account is refused before a market mutation',DomainException::class);
    try{$application->assertOffline('Tester','listing items');}catch(DomainException $error){
        $check($error->getMessage()==='You must disconnect from the game server before listing items.','The offline refusal names the action the account refused');
    }
    $online->connected=false;
    $check($application->isOnline('Tester')===false,'The market reports the connection state from one source');

    // -- The idempotency contract ---
    $check($application->idempotencyKey(['idempotency_key'=>'web-mkt-fixed-key'],'market')==='web-mkt-fixed-key','A supplied idempotency key identifies the same intent again');
    $generated=$application->idempotencyKey([],'market');
    $check(preg_match('/\Amarket-[a-f0-9]{32}\z/D',$generated)===1,'A request without an idempotency key gets one');
    $check($application->idempotencyKey([],'market')!==$generated,'Two first attempts get different idempotency keys');
    $check($application->idempotencyKey(['idempotency_key'=>'short'],'market')!=='short','An unusable idempotency key is replaced');

    // -- One key policy, shared by the contracts and by the checkout forms --
    // The two application contracts used to hold their own copy of the rule.
    // A page that renders a key into a form has to mint it the same way, or a
    // key it renders can be one the ledger refuses.
    $check(preg_match('/\Amarket-[a-f0-9]{32}\z/D',IdempotencyKey::mint('market'))===1,'The key policy mints a key in the shape the ledger accepts');
    $check(IdempotencyKey::mint('market')!==IdempotencyKey::mint('market'),'Two intents never share a minted key');
    $check(IdempotencyKey::normalize('  market-fixed-key  ')==='market-fixed-key','A supplied key is trimmed before it is used');
    $check(IdempotencyKey::isValid(str_repeat('a',64))&&!IdempotencyKey::isValid(str_repeat('a',65)),'The key length boundary is the one the ledger enforces');
    foreach(['short','','has space',"trailing\nkey123456",'a/b\c',null,123,[],true,new stdClass()] as $unusable){
        $check(IdempotencyKey::normalize($unusable)===null,'An unusable key is refused instead of being reused: '.gettype($unusable));
    }
    $check(IdempotencyKey::fromInput(['idempotency_key'=>'market-fixed-key'],'market')==='market-fixed-key','The key policy keeps a supplied usable key');
    $check(preg_match('/\Amarket-[a-f0-9]{32}\z/D',IdempotencyKey::fromInput(['idempotency_key'=>'no'],'market'))===1,'The key policy replaces an unusable supplied key');
    foreach(['','Web Shop!','..::..',str_repeat('p',200)] as $prefix){
        $check(IdempotencyKey::isValid(IdempotencyKey::mint($prefix)),'A prefix cannot produce a key the ledger refuses: '.var_export($prefix,true));
    }
    $check(strpos(IdempotencyKey::mint(''),'cc-')===0,'An unusable prefix still yields a usable key');
    // The webshop writes its transaction ledger key as 'ws:' plus the first 60
    // characters. A longer key would collide with another one after that cut,
    // so two intents could share a ledger row.
    $check(strlen(IdempotencyKey::mint(str_repeat('p',200)))<=60,'A minted key stays inside the webshop ledger key so two keys cannot collide after it is cut');

    // -- The consumers read the contract instead of repeating the policy ---
    $root=dirname(__DIR__,3);
    $consumers=[
        'modules/usercp/itemmarket.php',
        'modules/usercp/webshop.php',
        'includes/backend/src/Modules/CommerceModule.php',
    ];
    foreach($consumers as $consumer){
        $source=file_get_contents($root.'/'.$consumer);
        $check(is_string($source)&&$source!=='','The consumer source is readable: '.$consumer);
        $check(strpos((string)$source,'->connection()')===false&&stripos((string)$source,'fetchAll(')===false&&stripos((string)$source,'hex2bin(')===false,'The consumer does not handle the database or native blobs itself: '.$consumer);
        $check(strpos((string)$source,'max_range\' => 120')===false,'The consumer does not repeat the marketplace slot count: '.$consumer);
    }
    $page=file_get_contents($root.'/modules/usercp/itemmarket.php');
    $check(strpos((string)$page,"omniversalSdk()->itemCommerce()->marketApplication()")!==false,'The market page reads the shared market contract');
    $check(strpos((string)$page,'->market()->')===false,'The market page does not resolve the market domain service itself');
    $check(strpos((string)$page,'->multiWarehouse()->')===false,'The market page does not resolve the warehouse service itself');
    $adapterSource=file_get_contents($root.'/includes/backend/src/Modules/CommerceModule.php');
    $check(strpos((string)$adapterSource,"omniversalSdk()->itemCommerce()->marketApplication()")!==false,'The market adapter reads the shared market contract');
    $check(strpos((string)$adapterSource,'->market()->')===false,'The market adapter does not resolve the market domain service itself');
    $check(strpos((string)$adapterSource,'formatItemDetails')===false,'The market adapter does not assemble the listing presentation itself');
    $webshopPage=file_get_contents($root.'/modules/usercp/webshop.php');
    $check(strpos((string)$webshopPage,"omniversalSdk()->itemCommerce()->webshopApplication()")!==false,'The webshop page reads the shared webshop contract');
    foreach(['->webshop()->','->webshopCatalog()->','->itemPackages()->','->multiWarehouse()->'] as $service){
        $check(strpos((string)$webshopPage,$service)===false,'The webshop page does not resolve a core service itself: '.$service);
    }
    foreach(['->webshop()->','->webshopCatalog()->','->itemPackages()->'] as $service){
        $check(strpos((string)$adapterSource,$service)===false,'The webshop adapter does not resolve a core service itself: '.$service);
    }

    // -- The ledger accepts what the key policy mints --
    // A policy that drifted from the ledger would mint keys the domain refuses
    // at the moment of purchase, which is the one moment that must not fail.
    foreach(['includes/backend/src/Commerce/Domain/Market/MarketService.php','includes/backend/src/Commerce/Domain/Economy/TransactionCoordinator.php'] as $ledger){
        $ledgerSource=(string)file_get_contents($root.'/'.$ledger);
        $check(strpos($ledgerSource,IdempotencyKey::PATTERN)!==false,'The ledger accepts the shape the key policy mints: '.$ledger);
    }

    // -- One vault vocabulary, so a page can tell its vaults apart --
    // The vault service names a vault `vault_id`. A consumer reading
    // `vault_number` finds nothing and sees Vault #0 for every vault, so every
    // tab links to vault 0 and every checkout offers to deliver to vault 0.
    $serviceShaped=['active_vault_id'=>2,'model'=>'extended','vaults'=>[
        ['vault_id'=>0,'label'=>'Primary Warehouse (Vault #0)','is_primary'=>true,'is_active'=>false],
        ['vault_id'=>1,'label'=>'Extended Warehouse (Vault #1)','is_primary'=>false,'is_active'=>false],
        ['vault_id'=>2,'label'=>'Extended Warehouse (Vault #2)','is_primary'=>false,'is_active'=>true],
    ]];
    $normalized=VaultSummary::normalize($serviceShaped);
    $check(VaultSummary::numbers($normalized)===[0,1,2],'Every vault a service reports keeps its own number once normalised');
    $check(count(array_unique(VaultSummary::numbers($normalized)))===3,'Two vaults never collapse into the same number');
    $check($normalized['active_vault']===2,'A summary reports the vault the service marked active under one name');
    $check($normalized['vaults'][1]['vault_id']===1&&$normalized['vaults'][1]['label']==='Extended Warehouse (Vault #1)','Normalising adds a name and removes nothing else');
    $check($normalized['model']==='extended','Normalising leaves the rest of the summary intact');
    $alreadyShaped=['active_vault'=>1,'vaults'=>[['vault_number'=>7,'vault_id'=>0,'label'=>'Seven']]];
    $check(VaultSummary::numbers($alreadyShaped)===[7],'A summary that already speaks vault_number is not overwritten by the vault_id');
    $check(VaultSummary::normalize([])['vaults']===[]&&VaultSummary::numbers([])===[],'An empty summary stays empty instead of inventing a vault');
    $check(VaultSummary::normalize(['vaults'=>'not-a-list'])['vaults']===[],'A malformed vault list is presented as no vaults');
    $check(VaultSummary::numbers(['vaults'=>[null,'x',['vault_id'=>4]]])===[4],'An unusable vault entry is dropped instead of read as Vault #0');

    // -- The consumers read the shared vocabulary instead of guessing a key --
    $marketSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/Application/MarketApplication.php');
    $webshopSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/Application/WebshopApplication.php');
    foreach(['MarketApplication'=>$marketSource,'WebshopApplication'=>$webshopSource] as $name=>$source){
        $check(strpos($source,'VaultSummary::normalize(')!==false,$name.' presents vaults under the name consumers read');
        $check(preg_match('/function vaultSummary[^}]*\{\s*return \$this->multi[A-Za-z]*->?listVaults\(/s',$source)===0,$name.' does not hand the raw service shape to a page');
    }
    $workshopContract=(string)file_get_contents($root.'/includes/backend/src/Commerce/Application/WorkshopApplication.php');
    $workshopPage=(string)file_get_contents($root.'/includes/backend/src/Commerce/WorkshopPage.php');
    $check(strpos($workshopContract,'VaultSummary::normalize(')!==false&&strpos($workshopPage,'$application->vaults(')!==false,'The Workshop contract presents vaults under the name consumers read, and the page reads them through it');

    // -- One vault vocabulary on the request side as well --
    // The response side of the vault vocabulary had an owner and the request
    // side did not, so every call site grew its own rule and the rules
    // disagreed. The HTTP warehouse route read only `vault`, so a request
    // that named a vault the way every form in the platform names it was
    // answered as if it had named none at all.
    $check(VaultSummary::requestedNumber(['vault_number'=>'3'])===3,'A request that names a vault under the canonical name is read');
    $check(VaultSummary::requestedNumber(['vault'=>'3'])===3,'A request that names a vault under the older alias is read');
    $check(VaultSummary::requestedNumber(['vault_number'=>'3','vault'=>'7'])===3,'A request that carries both spellings is read under the canonical one');
    $check(VaultSummary::requestedNumber([])===null,'A request that names no vault names none');
    $check(VaultSummary::requestedNumber(['vault_number'=>''])===null,'An empty vault field names no vault');
    $check(VaultSummary::requestedNumber(['vault_number'=>'auto'])===null,'A request that asks for the automatic vault names none');
    $check(VaultSummary::requestedNumber(['vault_number'=>'abc'])===null,'A vault field that is not a number names no vault');
    $check(VaultSummary::requestedNumber(['vault_number'=>'-4'])===0,'A negative vault number is not a vault number');
    $check(VaultSummary::requestedNumber(['vault_number'=>null,'vault'=>'5'])===5,'A null vault field is the same as no vault field');
    $check(VaultSummary::requested([])===[null,false],'A request with no vault field reports none');
    $check(VaultSummary::requested(['vault_number'=>null])===[null,false],'A null vault field reports none');
    $check(VaultSummary::requested(['vault'=>5])===[5,true],'The older alias is read when the canonical name is absent');
    $check(VaultSummary::requested(['vault_number'=>'2','vault'=>'7'])===['2',true],'The canonical name wins when a request carries both');

    // The market and the webshop read the vault the way they always did.
    // Their rules are private, so the rules themselves are read here: a
    // consumer that answered a request differently before the vocabulary
    // had an owner would deliver a different vault to the same request.
    $marketRule=(new ReflectionMethod(MarketApplication::class,'vaultNumber'));
    $marketRule->setAccessible(true);
    foreach([
        [['vault_number'=>'3'],3],
        [['vault'=>'3'],3],
        [['vault_number'=>'3','vault'=>'7'],3],
        [[],0],
        [['vault_number'=>'abc'],0],
        [['vault_number'=>''],0],
        [['vault_number'=>'auto'],0],
        [['vault_number'=>'-2'],0],
    ] as $case){
        $check($marketRule->invoke($application,$case[0])===$case[1],'The market reads the vault it always read: '.json_encode($case[0]));
    }
    $webshopInstance=(new ReflectionClass(WebshopApplication::class))->newInstanceWithoutConstructor();
    $webshopOptional=(new ReflectionMethod(WebshopApplication::class,'optionalVault'));
    $webshopOptional->setAccessible(true);
    $webshopCheckout=(new ReflectionMethod(WebshopApplication::class,'vaultNumber'));
    $webshopCheckout->setAccessible(true);
    foreach([
        [['vault_number'=>'3'],3],
        [['vault'=>'3'],3],
        [['vault_number'=>'3','vault'=>'7'],3],
        [[],null],
        [['vault_number'=>'abc'],null],
        [['vault_number'=>''],null],
        [['vault_number'=>'auto'],null],
        [['vault_number'=>'0'],0],
        [['vault_number'=>'-2'],0],
    ] as $case){
        $check($webshopOptional->invoke($webshopInstance,$case[0])===$case[1],'The webshop reads the vault it always read: '.json_encode($case[0]));
    }
    foreach([
        [['vault_number'=>'3'],3],
        [['vault'=>'3'],3],
        [['vault_number'=>'3','vault'=>'7'],3],
        [[],'auto'],
        [['vault_number'=>'abc'],'auto'],
        [['vault_number'=>''],'auto'],
        [['vault_number'=>'auto'],'auto'],
        [['vault_number'=>'0'],0],
        [['vault_number'=>'-2'],0],
    ] as $case){
        $check($webshopCheckout->invoke($webshopInstance,$case[0])===$case[1],'The webshop checkout reads the vault it always read: '.json_encode($case[0]));
    }

    // The consumers ask the one owner instead of repeating the rule.
    $check(strpos($marketSource,'VaultSummary::requestedNumber(')!==false,'The market reads the vault through the one owner of the vocabulary');
    $check(strpos($webshopSource,'VaultSummary::requestedNumber(')!==false,'The webshop reads the vault through the one owner of the vocabulary');
    $check(strpos($adapterSource,'VaultSummary::requestedNumber(')!==false,'The HTTP adapter reads the vault through the one owner of the vocabulary');
    $check(strpos($workshopPage,'VaultSummary::requestedNumber(')!==false,'The Workshop page reads the vault through the one owner of the vocabulary');
    foreach(['modules/usercp/itemmarket.php','modules/usercp/webshop.php'] as $vaultPage){
        $vaultSource=(string)file_get_contents($root.'/'.$vaultPage);
        $check(strpos($vaultSource,'VaultSummary::requestedNumber(')!==false,'The page reads the vault through the one owner of the vocabulary: '.$vaultPage);
        $check(preg_match('/\$_GET\[.vault.\]\s*&&\s*is_numeric/',$vaultSource)===0,'The page does not repeat the rule for reading a vault: '.$vaultPage);
    }
    // The warehouse page shows the main warehouse and nothing else, so it asks
    // the one owner for that one warehouse instead of reading a vault out of
    // the request: the extended warehouse is never presented here.
    $warehousePageSource=(string)file_get_contents($root.'/modules/usercp/warehouse.php');
    $check(strpos($warehousePageSource,'VaultSummary::mainWarehouseOnly(')!==false,'The warehouse page asks the one owner for the main warehouse alone');
    $check(strpos($warehousePageSource,'VaultSummary::requestedNumber(')===false,'The warehouse page does not read a vault out of the request');
    $check(preg_match('/\$_GET\[.vault.\]\s*&&\s*is_numeric/',$warehousePageSource)===0,'The warehouse page does not repeat the rule for reading a vault');

    // -- The Workshop contract owns the vocabulary, the bounds and the key --
    $workshopGateway=new class implements WorkshopGateway {
        public int $slots=120;
        public array $executed=[];
        public function recipes():array{return [];}
        public function characters(string $account):array{return [];}
        public function warehouse(string $account,int $vaultNumber=0):array{return ['items'=>[],'width'=>8,'height'=>15];}
        public function vaults(string $account):array{return ['active_vault_id'=>1,'vaults'=>[['vault_id'=>0],['vault_id'=>1]]];}
        public function itemDefinition(int $group,int $index):?array{return null;}
        public function results(string $account,int $transaction):array{return [];}
        public function deliver(string $account,int $transaction):array{return [];}
        public function execute(string $key,string $account,int $recipeId,array $slots,string $character='',array $bindings=[],int $vaultNumber=0):array{$this->executed[]=[$key,$account,$recipeId,$slots,$character,$bindings,$vaultNumber];return ['id'=>1,'outcome'=>['success'=>true]];}
        public function slotBounds():array{return ['min'=>0,'max'=>$this->slots-1];}
    };
    $workshop=new WorkshopApplication($workshopGateway);
    $limits=$workshop->limits();
    $check($limits['slot_min']===0&&$limits['slot_max']===119,'The Workshop slot range comes from the geometry the deployment declares');
    $workshopGateway->slots=960;
    $check($workshop->limits()['slot_max']===959,'A deployment with a larger warehouse offers the slots it really has');
    $check($limits['max_selected_slots']===240&&$limits['max_bindings']===128&&$limits['max_vault_number']===1000,'The Workshop request-size guards are owned by the contract, not repeated per consumer');

    $submission=$workshop->submission(['recipe_id'=>'7','character'=>'Knight','slots'=>['4','9'],'bindings'=>['base'=>'4','donor'=>'9']]);
    $check($submission['recipe_id']===7&&$submission['character']==='Knight'&&$submission['slots']===[4,9]&&$submission['bindings']===['base'=>4,'donor'=>9],'The Workshop contract reads the same request vocabulary a page posts');
    foreach([
        [['recipe_id'=>7,'slots'=>['960'],'bindings'=>[]],'beyond the declared geometry'],
        [['recipe_id'=>7,'slots'=>['4','4'],'bindings'=>[]],'the same warehouse item twice'],
        [['recipe_id'=>7,'slots'=>['4'],'bindings'=>['base'=>'4','base2'=>'4']],'the same item for two roles'],
        [['recipe_id'=>0,'slots'=>['4'],'bindings'=>[]],'an unusable recipe'],
        [['recipe_id'=>7,'slots'=>[],'bindings'=>[]],'no ingredients at all'],
        [['recipe_id'=>7,'character'=>str_repeat('x',33),'slots'=>['4'],'bindings'=>[]],'an unusable character'],
    ] as $invalid){
        $throws(static function()use($workshop,$invalid){$workshop->submission($invalid[0]);},'The Workshop contract refuses '.$invalid[1],DomainException::class);
    }
    $check(!isset($workshop->submission(['recipe_id'=>7,'slots'=>['4'],'bindings'=>[]])['vault_number']),'A mix without a vault does not invent one');
    $check($workshop->submission(['recipe_id'=>7,'slots'=>['4'],'bindings'=>[],'vault_number'=>'2'])['vault_number']===2,'A mix names the vault it was rendered for');
    $check($workshop->submission(['recipe_id'=>7,'slots'=>['4'],'bindings'=>[],'vault'=>'3'])['vault_number']===3,
        'A mix that names its vault the way the in-game links do is still made in that vault');
    $check(!isset($workshop->submission(['recipe_id'=>7,'slots'=>['4'],'bindings'=>[],'vault'=>'0'])['vault_number']),
        'A mix that names the primary vault under the older alias is not a mix in another vault');
    $throws(static function()use($workshop){$workshop->submission(['recipe_id'=>7,'slots'=>['4'],'bindings'=>[],'vault'=>'abc']);},
        'A mix that names a malformed vault is refused, instead of being made in the primary one',DomainException::class);
    $check(preg_match('/\Aworkshop-[a-f0-9]{32}\z/D',$workshop->mixKey())===1&&$workshop->mixKey()!==$workshop->mixKey(),'The Workshop contract mints a ledger-accepted key and never repeats one');
    $check(VaultSummary::numbers($workshop->vaults('Tester'))===[0,1],'The Workshop contract hands a page distinguishable vaults');
    $workshop->execute($workshop->mixKey(),'Tester',7,[4],'Knight',[],3);
    $check(count($workshopGateway->executed)===1&&$workshopGateway->executed[0][6]===3,'The Workshop contract passes the mix through to the domain with its vault intact');

    // -- Every checkout form posts the key of the intent it buys --
    $marketTemplate=(string)file_get_contents($root.'/templates/default/inc/item-market.php');
    $webshopTemplate=(string)file_get_contents($root.'/templates/default/inc/webshop.php');
    $check(substr_count($marketTemplate,'name="idempotency_key"')===1,'The market buy form posts an idempotency key');
    $check(substr_count($webshopTemplate,'name="idempotency_key"')===3,'Every webshop checkout form posts an idempotency key');
    $check(strpos($marketTemplate,'$marketApplication->newIdempotencyKey()')!==false,'The market form takes its key from the shared contract');
    $check(substr_count($webshopTemplate,'$webshopApplication->newIdempotencyKey()')===3,'Every webshop form takes its key from the shared contract');
    $check(strpos($marketTemplate.$webshopTemplate,'random_bytes')===false&&strpos($marketTemplate.$webshopTemplate,'uniqid')===false,'A page does not mint a key with a local random string instead of the shared policy');

    // -- The page hands the contract the request as it arrived --
    // The contract owns the request vocabulary and the HTTP adapter hands it
    // the request body alone. The page used to add a rule of its own: it
    // read the vault from the address and wrote it into the request. The
    // same request then meant one thing to the page and another to the
    // adapter, and the address could redirect a purchase to a vault the
    // player never chose.
    $marketRequestSource=(string)$page;
    $assignmentAt=strpos($marketRequestSource,'$marketInput =');
    $marketRequestStatement=$assignmentAt===false?'':substr($marketRequestSource,$assignmentAt,(strpos($marketRequestSource,';',$assignmentAt)-$assignmentAt+1));
    $check($marketRequestStatement!==''&&strpos($marketRequestStatement,'$_POST')!==false,'The market page hands the contract the request body as it arrived');
    $check(strpos($marketRequestStatement,'$_GET')===false,'The market page does not merge the address into the request it hands the contract');

    // -- The buy form states where the purchase is delivered --
    // The dialog names the main warehouse. A form that leaves the page to
    // infer the destination can deliver somewhere the player never chose, so
    // the form carries the vault it means.
    $buyFormAt=strpos((string)$marketTemplate,'value="buy"');
    $buyForm=$buyFormAt===false?'':substr((string)$marketTemplate,$buyFormAt,3000);
    $check($buyForm!==''&&preg_match('/name="vault_number"\s+value="0"/',$buyForm)===1,'The market buy form delivers to the main warehouse it names');
    $check(strpos($buyForm,'Main Warehouse')!==false,'The market buy form names the destination it posts');

    // -- A form that carries several intents cannot keep one key --
    // The buy modal, the custom maker and the single-item modal are reused for
    // many listings and many option sets. A key minted once per render would
    // make the second purchase replay the first receipt, so each of these
    // fields is identified and rotated when the player settles on an intent.
    preg_match_all('/name="idempotency_key"\s+id="([A-Za-z0-9_]+)"/',$marketTemplate,$marketKeyIds);
    preg_match_all('/name="idempotency_key"\s+id="([A-Za-z0-9_]+)"/',$webshopTemplate,$webshopKeyIds);
    $check($marketKeyIds[1]===['muBuyIdempotencyKey'],'The market buy form has one rotating key field');
    $check($webshopKeyIds[1]===['wsCustomIdempotencyKey','wsModalIdempotencyKey'],'Only the two reused webshop forms carry a rotating key field; the bundle form describes one intent at render');
    $marketScript=(string)file_get_contents($root.'/templates/default/js/item-market.js');
    foreach($marketKeyIds[1] as $id){
        $check(strpos($marketScript,'getElementById(\''.$id.'\')')!==false,'The market page script binds the rotating key field: '.$id);
    }
    foreach($webshopKeyIds[1] as $id){
        $check(strpos($webshopTemplate,'getElementById(\''.$id.'\')')!==false,'The webshop page script binds the rotating key field: '.$id);
    }
    // Rotating on every open would make a retry a second purchase, because the
    // player reopens the same listing after a lost response. Only a real
    // change of intent mints a key.
    $check(preg_match('/modalListingId\.value !== id\)\s*\{\s*rotateIdempotencyKey\(modalIdempotencyKey/',$marketScript)===1,'The market page mints a key when the player opens a different listing and keeps it when they reopen the same one');
    $check(preg_match('/var openedItemId = String\(currentConfigItem\.id\);\s*if \(modalItemId && modalItemId\.value !== openedItemId\) \{\s*rotateIdempotencyKey\(modalIdempotencyKey/',$webshopTemplate)===1,'The single-item modal mints a key when the player opens a different item and keeps it when they reopen the same one');
    $check(substr_count($webshopTemplate,'rotateIdempotencyKey(modalIdempotencyKey')===3,'The single-item modal mints a key when the item is opened and when its options change');
    $check(substr_count($webshopTemplate,'rotateIdempotencyKey(customIdempotencyKey')===2,'The custom maker mints a key whenever the item being built changes');
    foreach(['item-market.js'=>$marketScript,'webshop.php'=>$webshopTemplate] as $name=>$script){
        $check(strpos((string)$script,'window.crypto.getRandomValues')!==false,'A page keys an intent with browser randomness: '.$name);
        $check(strpos((string)$script,"return '';")!==false,'A page with no randomness falls back to a server-minted key rather than reusing a spent one: '.$name);
        $check(strpos((string)$script,"input.value = (key === input.value) ? '' : key;")!==false,'A page never posts a key it already spent, even when its source of randomness repeats: '.$name);
    }

    // -- A failed vault lookup is reported, not turned into a vault --
    // The vault summary always carries its list, so a missing one means the
    // lookup failed. Presenting a synthetic destination then tells the player
    // they own a vault this deployment could not confirm.
    $webshopModule=(string)file_get_contents($root.'/modules/usercp/webshop.php');
    $marketModule=(string)file_get_contents($root.'/modules/usercp/itemmarket.php');
    $vaultFailure='The vault list is unavailable right now. Your items are safe; please try again.';
    $check(strpos($webshopModule,$vaultFailure)!==false,'The webshop page tells the player that the vault list is unavailable');
    $check(strpos($marketModule,$vaultFailure)!==false,'The webshop and market pages report a failed vault lookup the same way');
    $check(strpos($webshopModule,'$vaultLookupFailed = true;')!==false,'The webshop page distinguishes a failed vault lookup from a page with no player');
    $check(strpos($webshopModule,'$vaultLookupFailed = true;')>strpos($webshopModule,'catch (\Throwable $ignoreVaultEx)'),'The webshop failure flag is set by the lookup that failed');
    $check(strpos($webshopTemplate,'$vaultLookupFailed ? []')!==false,'The webshop page presents no vault when the lookup failed');
    $check(strpos($webshopTemplate,"\$vaultSummary['vaults'] ?? (")!==false,'The webshop vault list still falls back for a visitor who is not signed in');

    // -- One failure policy for every consumer ---
    // The page, the HTTP module and the gateway each used to decide what a
    // failure meant. The HTTP module decided the status by looking for words
    // in the message, and the pages decided again whether the message was
    // safe to show, which they did not agree on: the checkout catch kept an
    // unexpected failure away from the player and the page catch did not.
    $refusal=CommerceFailure::classify(new DomainException('Enter a valid price between 25 and 5,000,000.'));
    $check($refusal->errorCode()===CommerceCoreException::REJECTED,'A service refusal is a rejected request');
    $check($refusal->getMessage()==='Enter a valid price between 25 and 5,000,000.','A refusal keeps the sentence the service wrote');
    $check(CommerceFailure::playerMessage($refusal)===$refusal->getMessage(),'A refusal is a sentence the player may be shown');

    $rule=CommerceFailure::classify(new AccountOfflineRequiredException('Please be offline.'));
    $check($rule->ruleId()===AccountOfflineRequiredException::RULE,'A rule the player has to act on keeps its identifier');
    $check($rule->ruleId()==='commerce.offline_required','The offline rule has one stable identifier');

    $outage=CommerceFailure::classify(new RuntimeException('SQLSTATE[08001] SQL Server .host,1433 could not be reached.'));
    $check($outage->errorCode()===CommerceCoreException::UNAVAILABLE,'A failure nobody can act on is an outage');
    $check(CommerceFailure::playerMessage($outage)===null,'An outage has no sentence the player may be shown');
    $check(strpos($outage->getMessage(),'SQL Server')===false,'An outage keeps no part of the original message');
    $check($outage->getPrevious() instanceof RuntimeException,'An outage still carries the failure that caused it');

    $invalid=CommerceFailure::classify(new InvalidArgumentException('column name must be 2 characters'));
    $check($invalid->errorCode()===CommerceCoreException::REJECTED,'An unusable request is a rejected request');
    $check(strpos($invalid->getMessage(),'column name')===false,'An unusable request is reduced to a safe sentence');

    $already=CommerceFailure::classify($refusal);
    $check($already===$refusal,'A failure that is already a commerce failure is returned unchanged');

    // -- The status follows the rule, never the wording ---
    $failureSource=(string)file_get_contents($root.'/includes/commerce-core/Api/CommerceFailure.php');
    $check(preg_match('/\bmatch\s*\(/',$failureSource)===0,'The shared failure handler does not require PHP 8 match syntax on PHP 7.4 deployments');
    foreach([
        CommerceCoreException::CONFLICT=>409,
        CommerceCoreException::NOT_FOUND=>404,
        CommerceCoreException::UNAVAILABLE=>503,
        CommerceCoreException::REJECTED=>422,
    ] as $code=>$status){
        $check(CommerceFailure::status(new CommerceCoreException($code,'Safe test message'))===$status,'The shared failure handler maps '.$code.' to HTTP '.$status);
    }
    $check(CommerceFailure::status(CommerceFailure::classify(new AccountOfflineRequiredException('Please be offline.')))===409,'The offline rule is a conflict even when its sentence names no state');
    $check(CommerceFailure::status(CommerceFailure::classify(new DomainException('This item is on sale online now.')))===422,'A refusal that merely mentions the game server is not a conflict');
    $check(CommerceFailure::status(CommerceFailure::classify(new DomainException('You must disconnect from the game server before buying items.')))===422,'A refusal that names the state but carries no rule is a rejected request');
    $check(CommerceFailure::status(CommerceFailure::classify(new RuntimeException('connection reset')))===503,'A service that cannot answer is not a rejected request');

    // -- The gateway and the page answer the same failure the same way ---
    $guarded=new class { use ApiGuard; public function run(callable $operation){ return $this->guard($operation); } };
    $throughGateway=null;
    try{$guarded->run(static function(){ throw new AccountOfflineRequiredException('You must disconnect from the game server before buying items.'); });}
    catch(CommerceCoreException $error){$throughGateway=$error;}
    $check($throughGateway instanceof CommerceCoreException,'The gateway boundary turns a rule into a commerce failure');
    $check($throughGateway->errorCode()===CommerceFailure::classify(new AccountOfflineRequiredException('x'))->errorCode(),'The gateway boundary and the page boundary agree on the failure');
    $check($throughGateway->ruleId()===AccountOfflineRequiredException::RULE,'The gateway boundary carries the rule identifier');
    $guardedOutage=null;
    try{$guarded->run(static function(){ throw new RuntimeException('SQLSTATE[08001] host unreachable'); });}
    catch(CommerceCoreException $error){$guardedOutage=$error;}
    $check($guardedOutage->errorCode()===CommerceCoreException::UNAVAILABLE,'The gateway boundary reduces an unexpected failure to an outage');

    // -- The market offline refusal carries the rule ---
    $online->connected=true;
    $throws(static function()use($application){$application->assertOffline('Tester','listing items');},'A connected account is refused before a market mutation',AccountOfflineRequiredException::class);
    $online->connected=false;

    // -- The consumers read the shared policy instead of repeating it ---
    $httpModule=(string)file_get_contents($root.'/includes/backend/src/Modules/CommerceModule.php');
    $check(strpos($httpModule,'stripos($message')===false,'The HTTP module no longer decides a status by looking for words in a message');
    $check(substr_count($httpModule,'self::fail(')>=20,'Every HTTP route answers a failure through the one shared handler');
    foreach([$webshopModule,$marketModule] as $index=>$page){
        $name=$index===0?'webshop':'market';
        $check(strpos($page,'instanceof \DomainException ?')===false,'The '.$name.' page no longer decides what a failure means by its class');
        $check(strpos($page,'CommerceFailure::classify(')!==false,'The '.$name.' page reads the shared failure policy');
        $check(strpos($page,'CommerceFailure::playerMessage(')!==false,'The '.$name.' page asks the shared policy for a sentence it may show');
    }

    // -- The item vocabulary has one owner ---
    // The names of the MU item groups and the excellent options used to be
    // static tables on the market service, so a page, a template and an HTTP
    // route either named that service or built one to read a label.
    $check(!method_exists(MarketService::class,'categories'),'The market service no longer holds the item group names');
    $check(!method_exists(MarketService::class,'excellentOptionDefinitions'),'The market service no longer holds the excellent option definitions');

    $vocabulary=new class implements ItemVocabularyInterface {
        public function groups():array{return [0=>'Deployment Blades',1=>'Deployment Axes'];}
        public function excellentOptions():array{return ['weapons'=>['label'=>'Deployment weapons','groups'=>[0],'options'=>[]]];}
        public function excellentOptionMap():array{return [];}
    };
    $named=new MarketApplication($market,$catalog,$vocabulary);
    $check($named->categories()===$vocabulary->groups(),'The market contract presents the vocabulary it was given');
    $check($named->categories()[0]==='Deployment Blades','A deployment vocabulary reaches the consumer that shows item groups');
    $check($named->excellentOptions()===$vocabulary->excellentOptions(),'The market contract presents the option definitions it was given');
    $formatted=$named->formatItemDetails(['group'=>0,'index'=>2,'level'=>1,'serial'=>'1','excellent'=>0]);
    $check(($formatted['category_name']??'')==='Deployment Blades','An item summary names its group from the vocabulary the contract was given');

    $standard=new ItemVocabulary();
    $check(count($standard->groups())===16,'The standard vocabulary names the sixteen MU item groups');
    $check(($standard->groups()[0]??'')==='Swords','The standard vocabulary names the first MU item group');
    $check(isset($standard->excellentOptions()['weapons']['options'][1]['id'])&&$standard->excellentOptions()['weapons']['options'][1]['id']==='wpn_edr','The standard vocabulary carries the excellent option definitions');
    $check($standard->excellentOptionMap()['wpn_edr']['bit']===1,'The option map is derived from the same definitions');

    // -- The consumers read the vocabulary instead of naming its owner ---
    $webshopModule=(string)file_get_contents($root.'/modules/usercp/webshop.php');
    $marketPage=(string)file_get_contents($root.'/modules/usercp/itemmarket.php');
    $webshopTemplate=(string)file_get_contents($root.'/templates/default/inc/webshop.php');
    $marketTemplate=(string)file_get_contents($root.'/templates/default/inc/item-market.php');
    $httpSource=(string)file_get_contents($root.'/includes/backend/src/Modules/CommerceModule.php');
    $presenterSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/WorkshopPresenter.php');
    foreach([
        'the market page'=>$marketPage,
        'the webshop page'=>$webshopModule,
        'the webshop template'=>$webshopTemplate,
        'the market template'=>$marketTemplate,
        'the HTTP adapter'=>$httpSource,
        'the workshop presenter'=>$presenterSource,
    ] as $label=>$source){
        $check(strpos($source,'MarketService::categories')===false&&strpos($source,'MarketService::excellentOptionDefinitions')===false,
            'The '.$label.' does not read the item vocabulary from the market service');
    }
    $check(strpos($marketPage,'$marketApplication->categories()')!==false,'The market page reads the item groups from the contract it was given');
    $check(strpos($marketPage,'$marketApplication->excellentOptions()')!==false,'The market page reads the option definitions from the contract it was given');
    $check(strpos($webshopModule,'$webshopApplication->itemGroups()')!==false,'The webshop page reads the item groups from the contract it was given');
    $check(strpos($webshopTemplate,'$itemGroups')!==false,'The webshop template reads the item groups the page gave it');
    $check(strpos($marketTemplate,'$excDefinitions ?? []')!==false,'The market template does not reach into the domain for the option definitions');
    $check(strpos($httpSource,"services()->get('commerce.vocabulary')")!==false,'The HTTP adapter serves the vocabulary the container provides');

    // -- The application contracts are replaceable --
    // The market and webshop contracts were final classes reached through the
    // core, so a deployment could not replace one of them without replacing
    // the whole core: the market, the webshop, the workshop and the admin
    // tools together. They are named contracts now and the container serves
    // them, so a deployment replaces one of them and the page and the HTTP
    // route read the replacement together.
    $check(is_subclass_of(MarketApplication::class,MarketApplicationInterface::class),'The market application satisfies the named market contract');
    $check(is_subclass_of(WebshopApplication::class,WebshopApplicationInterface::class),'The webshop application satisfies the named webshop contract');
    $bootstrap=(string)file_get_contents($root.'/includes/backend/src/Commerce/ItemCommerceRuntime.php');
    // A contract that named only part of the surface would let a replacement
    // be missing an operation the original had.
    $declared=static function(string $contract):array{
        $names=array_map(static function(\ReflectionMethod $method):string{return $method->getName();},(new \ReflectionClass($contract))->getMethods());
        sort($names);
        return $names;
    };
    $offered=static function(string $class):array{
        $names=array_map(static function(\ReflectionMethod $method):string{return $method->getName();},(new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC));
        $names=array_values(array_filter($names,static function(string $name):bool{return $name!=='__construct';}));
        sort($names);
        return $names;
    };
    $check(strpos($bootstrap,"services()->set('commerce.market-application'")!==false,'The container serves the market contract on its own');
    $check(strpos($bootstrap,"services()->set('commerce.webshop-application'")!==false,'The container serves the webshop contract on its own');
    $check(strpos($bootstrap,'function marketApplication(): Contracts\MarketApplicationInterface')!==false,'The core hands out the market contract under its named type');
    $check(strpos($bootstrap,'function webshopApplication(): Contracts\WebshopApplicationInterface')!==false,'The core hands out the webshop contract under its named type');
    $check(strpos($bootstrap,"services()->get('commerce.vocabulary')")!==false,'The core is built with the vocabulary the container serves');
    $check(strpos((string)$page,"services()->get('commerce.core')")===false,'The market page does not ask the core for the contract');
    $check(strpos((string)$webshopPage,"services()->get('commerce.core')")===false,'The webshop page does not ask the core for the contract');
    $check(strpos((string)$adapterSource,"services()->get('commerce.core')")===false,'The market adapter does not ask the core for the contract');
    $check(strpos((string)$adapterSource,"services()->get('commerce.core')")===false,'The webshop adapter does not ask the core for the contract');
    // The Workshop had a typed page but no named contract, so it was the
    // last of the three to be a final class a deployment could not replace.
    $check(is_subclass_of(WorkshopApplication::class,WorkshopApplicationInterface::class),'The Workshop application satisfies the named Workshop contract');
    $check(strpos($bootstrap,"services()->set('commerce.workshop-application'")!==false,'The container serves the Workshop contract on its own');
    $check(strpos($bootstrap,'function workshopApplication(): Contracts\WorkshopApplicationInterface')!==false,'The core hands out the Workshop contract under its named type');
    $check($declared(WorkshopApplicationInterface::class)===$offered(WorkshopApplication::class),'The Workshop contract names every operation the Workshop application offers, so a replacement cannot be missing one');
    $workshopModule=(string)file_get_contents($root.'/modules/usercp/workshop.php');
    $workshopPageSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/WorkshopPage.php');
    $check(strpos($workshopModule,"omniversalSdk()->itemCommerce()->workshopApplication()")!==false,'The Workshop page module reads the Workshop contract from the container');
    $check(strpos($workshopModule,"services()->get('commerce.core')")===false,'The Workshop page module does not ask the core for the contract');
    $check(strpos($workshopPageSource,'WorkshopApplicationInterface $application')!==false,'The Workshop page is typed against the named contract');
    $check(strpos($workshopPageSource,'WorkshopApplication $application')===false,'The Workshop page is not typed against the concrete application class');
    $check(strpos($workshopPageSource,'Application\WorkshopApplication')===false,'The Workshop page does not name the concrete application class');
    // One vocabulary, not two. The container served the vocabulary and the
    // core built its own, so a deployment that replaced the entry had its
    // names used by the routes and not by the application contracts.
    $deploymentVocabulary=new class implements ItemVocabularyInterface {
        public function groups():array{return [0=>'Deployment Blades'];}
        public function excellentOptions():array{return [];}
        public function excellentOptionMap():array{return [];}
    };
    $core=new \ZendaMod\CommerceCore\Bootstrap(
        new \WebEngine\Backend\Config\Repository($root.'/includes/config'),
        static function():SqlConnectionInterface{throw new \LogicException('Holding the vocabulary must not need a connection.');},
        $root,
        'dbo',
        $deploymentVocabulary
    );
    $check($core->vocabulary()===$deploymentVocabulary,'The core holds the vocabulary the container serves, so a deployment that replaces it replaces the names every consumer reads');

    // -- The core hands out one gateway --
    // The core built a new gateway on every call, so the gateway the
    // container served and the one the core held could be two objects, and
    // only the one the container served had the feature gateways bound to
    // it. The two registrations of commerce.api disagreed about which.
    $gatewayDb=new class implements SqlConnectionInterface {
        public function driver():string{return 'pdo_sqlsrv';}
        public function inTransaction():bool{return false;}
        public function fetchAll(string $sql,array $params=[]):array{return [];}
        public function fetchOne(string $sql,array $params=[]):?array{return null;}
        public function execute(string $sql,array $params=[]):int{return 0;}
        public function transaction(callable $operation){return $operation($this);}
    };
    $gatewayDirectory=sys_get_temp_dir().'/commerce-application-contract-'.bin2hex(random_bytes(8));
    mkdir($gatewayDirectory,0700);
    try {
        $gatewayConfiguration=new \WebEngine\Backend\Config\Repository($gatewayDirectory);
        $gatewayConfiguration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]);
        // Commerce never works by itself: the universal draft is the only
        // authority that sets up and configures it.
        CommerceCoreDraftAuthority::activate($gatewayConfiguration);
        $gatewayCore=new \ZendaMod\CommerceCore\Bootstrap(
            $gatewayConfiguration,
            static function()use($gatewayDb):SqlConnectionInterface{return $gatewayDb;},
            $root
        );
        $gateway=$gatewayCore->api();
        $check($gateway instanceof \ZendaMod\CommerceCore\Api\CommerceCoreAPI,'The core builds a Commerce Core gateway');
        $check($gateway===$gatewayCore->api(),'The core hands out one gateway, so the container and the core cannot serve two');
    } finally {
        foreach(glob($gatewayDirectory.'/*') ?: [] as $file) if(is_file($file))unlink($file);
        rmdir($gatewayDirectory);
    }

    // -- The administration panel resolves the gateway one way --
    $adminWorkspace=(string)file_get_contents($root.'/includes/backend/src/Commerce/Admin/Workspace.php');
    $featureWorkspace=(string)file_get_contents($root.'/includes/backend/src/Commerce/Admin/FeatureWorkspace.php');
    $check(strpos($adminWorkspace,'new $class($this->core, $this->apiProvider))->dispatch(')!==false,'The administration panel hands its gateway resolver to the feature section on writes as well as on reads');
    $check(strpos($featureWorkspace,'cannot be used by the administration panel')!==false,'A gateway the deployment cannot use is reported instead of being replaced by the global one');
    $check($declared(MarketApplicationInterface::class)===$offered(MarketApplication::class),'The market contract names every operation the market application offers, so a replacement cannot be missing one');
    $check($declared(WebshopApplicationInterface::class)===$offered(WebshopApplication::class),'The webshop contract names every operation the webshop application offers, so a replacement cannot be missing one');
    foreach([
        'the market page'=>$marketPage,
        'the webshop page'=>$webshopModule,
        'the HTTP adapter'=>$httpSource,
    ] as $label=>$source){
        $check(strpos($source,'Application\MarketApplication')===false&&strpos($source,'Application\WebshopApplication')===false,
            'The '.$label.' depends on the contract and does not name a concrete application class');
    }
};
