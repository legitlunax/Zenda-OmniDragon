<?php
declare(strict_types=1);
/** Pure controller/view fixture. --globalmu verifies the merged theme; --preview prints inert HTML only. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Commerce\WorkshopPage;
use ZendaMod\CommerceCore\Application\WorkshopApplication;
use ZendaMod\CommerceCore\Contracts\ItemVocabularyInterface;
use ZendaMod\CommerceCore\Contracts\WorkshopApplicationInterface;
use ZendaMod\CommerceCore\Contracts\WorkshopGateway;
use ZendaMod\CommerceCore\Domain\Market\ItemVocabulary;
define('access','index');define('__BASE_URL__','https://workshop-fixture.invalid/');
$workshopFixtureTheme=in_array('--globalmu',$argv,true)?'GlobalMu':'default';
define('__PATH_TEMPLATE_ROOT__',dirname(__DIR__,2).'/templates/'.$workshopFixtureTheme.'/');
define('__PATH_TEMPLATE_CSS__',__BASE_URL__.'templates/'.$workshopFixtureTheme.'/css/');
define('__PATH_TEMPLATE_JS__',__BASE_URL__.'templates/'.$workshopFixtureTheme.'/js/');
function csrf_field():string{return '<input type="hidden" name="csrf_token" value="synthetic-token">';}

final class WorkshopPageFixtureService implements WorkshopGateway
{
    public array $calls=[];
    public bool $empty=false;
    public bool $emptyWarehouse=false;
    public bool $editedRoles=false;
    public bool $extended=false;
    public string $failure='';
    public string $deliveryStatus='COMPLETED';
    public array $receipts=[];
    public array $keys=[];
    public int $mixes=0;
    public ?array $recipeOverrides=null;
    public array $resultStatuses=[];
    public bool $vaultFailure=false;
    public int $fixtureSlots=120;
    public function slotBounds():array{return ['min'=>0,'max'=>$this->fixtureSlots-1];}
    public function itemDefinition(int $group,int $index):?array{
        return ['group'=>$group,'index'=>$index,'name'=>$group===0&&$index===2?'Dragon Blade':'Synthetic item '.$group.':'.$index,'width'=>1,'height'=>3];
    }
    public function recipes():array{
        if($this->empty)return [];
        if($this->recipeOverrides!==null)return $this->recipeOverrides;
        $source=$this->editedRoles?'renamed_base':'base';
        return [['id'=>7,'code'=>'synthetic_fusion','name'=>'Dragon blade fusion <test>','description'=>'Preserve the strongest options & forge ahead.',
            'base_success_rate'=>6500,'max_success_rate'=>8500,'failure_behavior'=>'DOWNGRADE_STEP','restrictions'=>['workshop_type'=>'fusion','downgrade_levels'=>2],
            'components'=>[
                ['role'=>'INGREDIENT','rules'=>['id'=>$source,'group'=>0,'index'=>2,'quantity'=>1,'min_level'=>0,'max_level'=>15]],
                ['role'=>'INGREDIENT','rules'=>['id'=>'donor','group'=>0,'index'=>2,'quantity'=>1,'min_level'=>0,'max_level'=>15]],
                ['role'=>'CURRENCY','rules'=>['code'=>'COINS','amount'=>250]],
                ['role'=>'REWARD','rules'=>['source'=>$source,'quantity'=>1,'pool'=>'fusion','set'=>['durability'=>100],
                    'increment'=>['level'=>1],'add_options'=>['luck'=>true,'excellent'=>1],
                    'merge'=>['sources'=>['donor'],'same_item'=>true,'fields'=>['excellent'=>'or','ancient'=>'compatible']]]]
            ]]];
    }
    public function warehouse(string $account,int $vaultNumber=0):array{
        $this->calls[]=['warehouse',$account];$items=[];
        if(!$this->emptyWarehouse)foreach($this->extended?[300,399,959]:[4,9,14] as $slot){
            $items[$slot]=['slot'=>$slot,'full_name'=>'Excellent Dragon Blade +'.($slot===4?'9':'7'),'options'=>['Skill & luck'],'exc_options'=>['Increase damage +2%'],
                'image'=>'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 50"><path d="M28 3 32 7 17 32 12 29z" fill="#d9e2e9"/><path d="m10 27 12 7-2 4-12-7z" fill="#d2aa57"/><path d="m10 33 6 3-6 10-5-3z" fill="#8e6742"/></svg>'),
                'is_eligible'=>$slot!==14,'ineligible_reason'=>'Unavailable <item>','raw_item'=>['group'=>0,'index'=>2,'level'=>9,'durability'=>80,'additional'=>4,
                    'skill'=>true,'luck'=>false,'excellent'=>4,'ancient'=>3,'harmony'=>5,'option380'=>true,'sockets'=>[1,255,2,255,255],'serial'=>'999','raw'=>'PRIVATE-ORIGINAL-BYTES']];
        }
        return ['items'=>$items,'width'=>8,'height'=>15,'error'=>null];
    }
    public function characters(string $account):array{
        $this->calls[]=['characters',$account];return [['name'=>'FixtureKnight','class'=>16,'level'=>250,'blocked'=>false],['name'=>'BlockedCharacter','class'=>16,'level'=>1,'blocked'=>true]];
    }
    public function vaults(string $account):array{
        $this->calls[]=['vaults',$account];
        if($this->vaultFailure)throw new RuntimeException('PRIVATE-VAULT-DRIVER-DETAIL');
        return ['active_vault'=>0,'vaults'=>[['vault_number'=>0,'label'=>'Primary Vault #0','is_active'=>true]]];
    }
    public function execute(string $key,string $account,int $recipe,array $slots,string $character='',array $bindings=[],int $vaultNumber=0):array{
        $this->calls[]=['execute',$key,$account,$recipe,$slots,$character,$bindings,$vaultNumber];
        if($this->failure==='gate')throw new DomainException('The Workshop is temporarily disabled.');
        if(isset($this->keys[$key]))return $this->receipts[$this->keys[$key]];
        if($this->failure==='domain')throw new DomainException('The selected items do not match this recipe.');
        $id=31+$this->mixes++;$this->keys[$key]=$id;
        $this->receipts[$id]=['id'=>$id,'account'=>$account,'module'=>'recipe:'.$recipe,'status'=>'DEBITED','outcome'=>['success'=>true,'effective_rate'=>7000,'roll'=>100]];
        if($this->failure==='unknown')throw new RuntimeException('PRIVATE-DRIVER-DETAIL');
        return $this->receipts[$id];
    }
    public function deliver(string $account,int $transaction):array{
        $this->calls[]=['deliver',$account,$transaction];
        if($this->failure==='delivery')throw new RuntimeException('PRIVATE-DELIVERY-DETAIL');
        if(($this->receipts[$transaction]['account']??null)!==$account)throw new DomainException('Workshop receipt not found.');
        $this->receipts[$transaction]['status']=$this->deliveryStatus;return $this->receipts[$transaction]+['deliveries'=>[]];
    }
    public function results(string $account,int $transaction):array{
        $this->calls[]=['results',$account,$transaction];
        if($this->failure==='display')throw new RuntimeException('PRIVATE-RESULT-DISPLAY-DETAIL');
        if(($this->receipts[$transaction]['account']??null)!==$account)throw new DomainException('Workshop receipt not found.');
        $status=$this->receipts[$transaction]['status']==='COMPLETED'?'DELIVERED':'PENDING';
        return $this->receipts[$transaction]+['items'=>[['kind'=>'reward','status'=>$this->resultStatuses['item']??$status,'item'=>[
            'group'=>0,'index'=>2,'level'=>10,'durability'=>100,'additional'=>4,'skill'=>true,'luck'=>true,'excellent'=>7,
            'ancient'=>3,'harmony'=>5,'option380'=>true,'sockets'=>[1,255,2,255,255],'serial'=>'1001']]],
            'currencies'=>[['code'=>'COINS','amount'=>5,'status'=>$this->resultStatuses['currency']??$status]]];
    }
}
function workshopFixtureRender(array $workshopView):string{
    ob_start();try{require __PATH_TEMPLATE_ROOT__.'inc/workshop.php';return ob_get_contents();}finally{ob_end_clean();}
}
/**
 * A deployment's own Workshop contract.
 *
 * This is not the shared application class. It is an outside implementation
 * of the named contract, which is what a deployment that replaces the
 * Workshop would serve.
 */
final class WorkshopPageFixtureContract implements WorkshopApplicationInterface
{
    private WorkshopPageFixtureService $service;
    public function __construct(WorkshopPageFixtureService $service){$this->service=$service;}
    public function vocabulary():ItemVocabularyInterface{return new ItemVocabulary();}
    public function limits():array{
        $bounds=$this->service->slotBounds();
        return ['slot_min'=>(int)($bounds['min']??0),'slot_max'=>(int)($bounds['max']??0),
            'max_selected_slots'=>240,'max_bindings'=>128,'max_vault_number'=>1000];
    }
    public function submission(array $input):array{return (new WorkshopApplication($this->service))->submission($input);}
    public function mixKey():string{return 'workshop-'.str_repeat('a',32);}
    public function vaults(string $account):array{return $this->service->vaults($account);}
    public function recipes():array{
        $recipes=$this->service->recipes();
        foreach($recipes as &$recipe)$recipe['name']='Deployment Recipe';
        return $recipes;
    }
    public function characters(string $account):array{return $this->service->characters($account);}
    public function warehouse(string $account,int $vaultNumber=0):array{return $this->service->warehouse($account,$vaultNumber);}
    public function itemDefinition(int $group,int $index):?array{return $this->service->itemDefinition($group,$index);}
    public function results(string $account,int $transaction):array{return $this->service->results($account,$transaction);}
    public function deliver(string $account,int $transaction):array{return $this->service->deliver($account,$transaction);}
    public function execute(string $key,string $account,int $recipeId,array $slots,string $character='',array $bindings=[],int $vaultNumber=0):array{
        return $this->service->execute($key,$account,$recipeId,$slots,$character,$bindings,$vaultNumber);
    }
}
function workshopFixtureCalls(WorkshopPageFixtureService $service,string $method):array{
    return array_values(array_filter($service->calls,static function(array $call)use($method):bool{return $call[0]===$method;}));
}
/** The page only ever sees the shared contract, exactly as a consumer does. */
function workshopHandle(WorkshopPage $page,WorkshopPageFixtureService $service,string $account,string $method,array $query,array $post,array &$session,bool $csrf=true):array{
    return $page->handle(new WorkshopApplication($service),$account,$method,$query,$post,$session,$csrf);
}
$checks=0;$check=static function(bool $value,string $label)use(&$checks):void{if(!$value)throw new RuntimeException('FAIL: '.$label);++$checks;};
set_error_handler(static function($level,$message,$file,$line):void{throw new ErrorException($message,0,$level,$file,$line);});
try{
    $page=new WorkshopPage();$service=new WorkshopPageFixtureService();$session=[];
    $browser=workshopHandle($page,$service,'FixtureAccount','GET',[],[],$session,true);
    $check($browser['active_tab']==='recipes'&&$browser['recipe']===null,'The default page opens the recipe browser without selecting a mix');
    $check(workshopFixtureCalls($service,'warehouse')===[]&&workshopFixtureCalls($service,'characters')===[],'Browsing recipes does not inspect player storage or characters');
    foreach([['tab'=>'unknown'],['tab'=>[]],['tab'=>'workbench','recipe'=>'999']] as $query){
        $invalidSession=[];$invalid=workshopHandle($page,$service,'FixtureAccount','GET',$query,[],$invalidSession,true);
        $check($invalid['active_tab']==='recipes'&&$invalid['recipe']===null,'Unknown tabs and unavailable recipes return to the recipe browser');
    }
    $check(workshopFixtureCalls($service,'warehouse')===[]&&workshopFixtureCalls($service,'characters')===[],
        'Rejected browser navigation does not inspect storage or characters');
    $compatSession=[];$compat=workshopHandle($page,$service,'FixtureAccount','GET',['recipe'=>'7'],[],$compatSession,true);
    $check($compat['active_tab']==='workbench','Existing recipe-only links retain workbench compatibility');
    $service->calls=[];
    $get=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$session,true);
    $check($get['active_tab']==='workbench','A recipe card destination opens the workbench');
    $blankSession=[];$blankService=new WorkshopPageFixtureService();$blankWorkbench=workshopHandle($page,$blankService,'FixtureAccount','GET',['tab'=>'workbench'],[],$blankSession,true);
    $check($blankWorkbench['active_tab']==='workbench'&&$blankWorkbench['recipe']===null
        &&workshopFixtureCalls($blankService,'warehouse')===[]&&workshopFixtureCalls($blankService,'characters')===[],
        'An empty Workbench tab remains reachable without reading player storage');
    $bookSession=[];$bookService=new WorkshopPageFixtureService();
    $bookView=workshopHandle($page,$bookService,'FixtureAccount','GET',['tab'=>'recipes'],[],$bookSession,true);
    $check($bookView['active_tab']==='recipes'&&$bookService->calls===[],'The recipe book reads no player storage, characters or vaults');
    $check($get['binding_roles']===['base'=>'Preserved item','donor'=>'Fusion donor'],'Source and donor roles are deliberate visible choices');
    $check(count(workshopFixtureCalls($service,'execute'))===0&&strlen($get['nonce'])===32,'Read-only page creates a session form without performing a mix');
    $nonce=$get['nonce'];$originalKey=$session['workshop_requests'][$nonce]['key'];
    $post=['workshop_nonce'=>$nonce,'recipe_id'=>'7','character'=>'FixtureKnight','slots'=>['9'],'bindings'=>['base'=>'4','donor'=>'9']];
    workshopHandle($page,$service,'FixtureAccount','POST',[],$post,$session,false);
    $check(count(workshopFixtureCalls($service,'execute'))===0,'CSRF failure cannot invoke Commerce Core');
    $expired=$post;$expired['workshop_nonce']=str_repeat('a',32);workshopHandle($page,$service,'FixtureAccount','POST',[],$expired,$session,true);
    $check(count(workshopFixtureCalls($service,'execute'))===0,'Unknown form nonce cannot invoke Commerce Core');
    foreach([['recipe_id'=>[]],['character'=>[]],['slots'=>['-1']],['slots'=>['960']],['slots'=>['4','4']],
        ['slots'=>[['4']]],['bindings'=>[]],['bindings'=>['base'=>'4','donor'=>'4']],['bindings'=>['base'=>'4.0','donor'=>'9']]] as $change){
        $bad=array_replace($post,$change);workshopHandle($page,$service,'FixtureAccount','POST',[],$bad,$session,true);
        $check(count(workshopFixtureCalls($service,'execute'))===0,'Malformed, duplicate or missing item selections reject before service execution');
    }
    $result=workshopHandle($page,$service,'FixtureAccount','POST',[],$post,$session,true);$calls=workshopFixtureCalls($service,'execute');
    $check($result['redirect']===7&&($result['active_tab']??null)==='workbench'&&count($calls)===1&&$calls[0][4]===[4,9]&&$calls[0][6]===['base'=>4,'donor'=>9],
        'A valid POST includes bound items once and passes typed sorted warehouse selections');
    $check($calls[0][1]===$originalKey&&$calls[0][2]==='FixtureAccount'&&count(workshopFixtureCalls($service,'deliver'))===1,
        'Committed mix uses the session key and attempts owned delivery only after execute returns');
    $check($session['workshop_requests'][$nonce]['complete']===true,'Completed nonce remains in session for safe browser replay');
    workshopHandle($page,$service,'FixtureAccount','POST',[],$post,$session,true);
    $check(count(workshopFixtureCalls($service,'execute'))===1,'Replaying a completed POST never spends or rerolls again');
    $after=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$session,true);
    $check($after['nonce']!==$nonce&&$after['receipt']['result']['status']==='COMPLETED','PRG produces a fresh form and retains the delivery receipt');
    $check(strpos(json_encode($get['warehouse']['items']),'PRIVATE-')===false,'Prepared warehouse cards strip raw and nested original item bytes');
    $receiptHtml=workshopFixtureRender($after);
    $check(strpos($receiptHtml,'data-workshop-results')!==false&&strpos($receiptHtml,'Dragon Blade +10')!==false&&strpos($receiptHtml,'COINS')!==false,
        'The receipt shows actual frozen item and currency rewards after a mix');
    $tabOnly=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench'],[],$session,true);
    $check($tabOnly['active_tab']==='workbench'&&$tabOnly['receipt']['result']['id']===31,'The Workbench tab opens the latest receipt without a recipe parameter');
    $service->empty=true;$removedRecipe=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench'],[],$session,true);
    $check($removedRecipe['active_tab']==='workbench'&&$removedRecipe['recipe']===null&&strpos(workshopFixtureRender($removedRecipe),'Dragon Blade +10')!==false,
        'A recorded result remains viewable after its recipe is disabled or removed');$service->empty=false;
    $service->emptyWarehouse=true;$emptyAfter=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$session,true);
    $check(strpos(workshopFixtureRender($emptyAfter),'Dragon Blade +10')!==false,'Results display frozen output stats even after the source warehouse is empty');$service->emptyWarehouse=false;
    $service->failure='display';$displayFault=workshopHandle($page,$service,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$session,true);
    $check($displayFault['receipt']['result_cards']===[]&&strpos($displayFault['receipt']['status_label'],'temporarily unavailable')!==false&&$service->mixes===1,
        'A temporary result display failure cannot create another mix or discard its receipt');$service->failure='';
    $laterNonce=$after['nonce'];$laterPost=array_replace($post,['workshop_nonce'=>$laterNonce]);
    workshopHandle($page,$service,'FixtureAccount','POST',[],$laterPost,$session,true);
    workshopHandle($page,$service,'FixtureAccount','POST',[],$post,$session,true);
    $check($session['workshop_receipt']===$nonce&&$service->mixes===2,'Replaying an earlier completed nonce restores that receipt without creating another mix');
    $foreignSession=$session;$foreignView=workshopHandle($page,$service,'OtherAccount','GET',[],[],$foreignSession,true);
    $check($foreignView['receipt']===null&&$foreignView['pending']===[],'A session account change does not expose another account\'s receipt or pending submission');
    $beforeForeign=count(workshopFixtureCalls($service,'execute'));$beforeForeignDelivery=count(workshopFixtureCalls($service,'deliver'));
    workshopHandle($page,$service,'OtherAccount','POST',[],$post,$foreignSession,true);
    $check(count(workshopFixtureCalls($service,'execute'))===$beforeForeign&&count(workshopFixtureCalls($service,'deliver'))===$beforeForeignDelivery,
        'A nonce issued to another account cannot execute or deliver a mix');
    $extendedService=new WorkshopPageFixtureService();$extendedService->extended=true;$extendedSession=[];
    // An extended warehouse is selectable to its own last slot because the
    // deployment declares that geometry, not because a consumer repeated a
    // slot count from another deployment.
    $extendedService->fixtureSlots=960;
    $extendedView=workshopHandle($page,$extendedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$extendedSession,true);
    $extendedPost=array_replace($post,['workshop_nonce'=>$extendedView['nonce'],'slots'=>['959'],'bindings'=>['base'=>'300','donor'=>'959']]);
    workshopHandle($page,$extendedService,'FixtureAccount','POST',[],$extendedPost,$extendedSession,true);
    $extendedCalls=workshopFixtureCalls($extendedService,'execute');
    $check(count($extendedCalls)===1&&$extendedCalls[0][4]===[300,959],'Extended warehouse anchor selections remain available through the supported final slot');
    $narrowService=new WorkshopPageFixtureService();$narrowSession=[];
    $narrowView=workshopHandle($page,$narrowService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$narrowSession,true);
    $narrowPost=array_replace($post,['workshop_nonce'=>$narrowView['nonce'],'slots'=>['119'],'bindings'=>['base'=>'119','donor'=>'4']]);
    workshopHandle($page,$narrowService,'FixtureAccount','POST',[],$narrowPost,$narrowSession,true);
    $check(count(workshopFixtureCalls($narrowService,'execute'))===1&&workshopFixtureCalls($narrowService,'execute')[0][4]===[4,119],'A default warehouse accepts a selection through its own last slot');
    $overService=new WorkshopPageFixtureService();$overSession=[];
    $overView=workshopHandle($page,$overService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$overSession,true);
    $overPost=array_replace($post,['workshop_nonce'=>$overView['nonce'],'slots'=>['400'],'bindings'=>['base'=>'400','donor'=>'4']]);
    workshopHandle($page,$overService,'FixtureAccount','POST',[],$overPost,$overSession,true);
    $check(count(workshopFixtureCalls($overService,'execute'))===0&&strpos((string)($overSession['workshop_flash']['text']??''),'valid workshop items')!==false,
        'A slot beyond the geometry this deployment declares is refused before it reaches the domain');

    // -- A failed vault lookup is reported, never replaced with an invented one --
    // Presenting "Primary Vault #0" after a lookup that failed would tell the
    // player they own a destination this deployment could not confirm, and the
    // page would then offer it for delivery.
    $vaultService=new WorkshopPageFixtureService();$vaultSession=[];
    $vaultOk=workshopHandle($page,$vaultService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$vaultSession,true);
    $check($vaultOk['vault_lookup_failed']===false&&$vaultOk['vaults']!==[],'A workbench reads the vault list from the service it was given');
    $recipesSession=[];
    $recipesOnly=workshopHandle($page,$vaultService,'FixtureAccount','GET',['tab'=>'recipes'],[],$recipesSession,true);
    $check($recipesOnly['vaults']===[]&&count(workshopFixtureCalls($vaultService,'vaults'))===1,'Vault chrome is read for a workbench and not for the recipe book');
    $failedService=new WorkshopPageFixtureService();$failedService->vaultFailure=true;$failedSession=[];
    $failedView=workshopHandle($page,$failedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$failedSession,true);
    $check($failedView['vault_lookup_failed']===true&&$failedView['vaults']===[]&&$failedView['vault_summary']===null,'A failed vault lookup reports the failure and presents no vault');
    $failedHtml=workshopFixtureRender($failedView);
    $check(strpos($failedHtml,'Primary Vault #0')===false&&strpos($failedHtml,'mu-vault-tabs')===false,'A failed vault lookup never renders an invented destination or its tabs');
    $check($failedView['active_tab']==='workbench'&&$failedView['nonce']!==''&&$failedView['warehouse']['items']!==[],'A failed vault lookup leaves the rest of the workbench usable');

    // -- The page reads the shared policy instead of repeating it --
    $pageSource=(string)file_get_contents(__DIR__.'/../../includes/backend/src/Commerce/WorkshopPage.php');
    $check(strpos($pageSource,"'commerce.core'")===false&&strpos($pageSource,'multiWarehouse()')===false,'The Workshop page resolves no core service itself');
    $check(strpos($pageSource,'method_exists(')===false,'The Workshop page does not probe its service for methods it requires');
    $contractSource=(string)file_get_contents(__DIR__.'/../../includes/backend/src/Commerce/Application/WorkshopApplication.php');
    $check(strpos($pageSource,"bin2hex(random_bytes(24))")===false&&strpos($pageSource,'$application->mixKey()')!==false,'The Workshop page takes its mix key from the shared contract rather than a local random string');
    $check(strpos($contractSource,"IdempotencyKey::mint('workshop')")!==false,'The shared contract mints the mix key with the shared idempotency policy');
    $check(strpos($pageSource,'$application->vaults(')!==false&&strpos($contractSource,'VaultSummary::normalize(')!==false,'The Workshop page reads vaults through a contract that presents them under the name consumers read');
    $check(strpos($pageSource,'handle(WorkshopApplicationInterface $application')!==false,'The Workshop page takes the named contract rather than an untyped object it probes');
    $check(strpos($pageSource,'handle(WorkshopApplication $application')===false,'The Workshop page is not typed against the concrete application class');

    // -- The page works against any implementation of the named contract --
    // The page used to be typed against a final class, so a deployment could
    // not hand it a different implementation without editing the page's own
    // signature. The contract below is not the shared application class: it
    // is an outside implementation, and the page renders what it returns.
    $contractService=new WorkshopPageFixtureService();
    $contractSession=[];
    $contractView=$page->handle(new WorkshopPageFixtureContract($contractService),'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$contractSession,true);
    $check($contractView['active_tab']==='workbench','The Workshop page accepts an outside implementation of the named contract');
    $check(($contractView['recipes'][0]['name']??'')==='Deployment Recipe','The Workshop page renders what the contract it was given returns');
    $check(($contractView['recipe_cards'][0]['name']??'')==='Deployment Recipe','The Workshop card is drawn from the contract it was given');
    $keySession=[];
    $keyView=workshopHandle($page,new WorkshopPageFixtureService(),'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$keySession,true);
    $mixKeySample=$keySession['workshop_requests'][$keyView['nonce']]['key']??null;
    $check(is_string($mixKeySample)&&preg_match('/\Aworkshop-[a-f0-9]{32}\z/D',$mixKeySample)===1,'A minted mix key is in the shape the ledger accepts');
    $moduleSource=(string)file_get_contents(__DIR__.'/../../modules/usercp/workshop.php');
    $check(strpos($moduleSource,'vault_lookup_failed')!==false,'The Workshop page module reports a failed vault lookup to the player');
    $vaultFailure='The vault list is unavailable right now. Your items are safe; please try again.';
    $check(strpos($moduleSource,$vaultFailure)!==false,'The Workshop page reports a failed vault lookup with the shared wording');
    foreach(['modules/usercp/itemmarket.php','modules/usercp/webshop.php'] as $sibling){
        $check(strpos((string)file_get_contents(__DIR__.'/../../'.$sibling),$vaultFailure)!==false,'The Workshop page reports a failed vault lookup the same way as '.$sibling);
    }

    $pendingService=new WorkshopPageFixtureService();$pendingSession=[];
    $pendingGet=workshopHandle($page,$pendingService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$pendingSession,true);
    $pendingPost=array_replace($post,['workshop_nonce'=>$pendingGet['nonce']]);$pendingService->failure='unknown';
    $unknown=workshopHandle($page,$pendingService,'FixtureAccount','POST',[],$pendingPost,$pendingSession,true);
    $check(isset($unknown['error'])&&strpos($pendingSession['workshop_flash']['text'],'PRIVATE-')===false,'Unexpected failures retain safe text and return reportable errors');
    $saved=$pendingSession['workshop_requests'][$pendingGet['nonce']];$pendingService->emptyWarehouse=true;$pendingService->empty=true;
    $pendingView=workshopHandle($page,$pendingService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$pendingSession,true);$pendingHtml=workshopFixtureRender($pendingView);
    $check($pendingView['recipe']===null&&count($pendingView['pending'])===1&&strpos($pendingHtml,'Recover pending mix')!==false,
        'Pending recovery stays usable when a committed mix removed its items and its recipe is no longer listed');
    $changed=$pendingPost;$changed['slots']=['14'];workshopHandle($page,$pendingService,'FixtureAccount','POST',[],$changed,$pendingSession,true);
    $check(count(workshopFixtureCalls($pendingService,'execute'))===1&&$pendingSession['workshop_requests'][$pendingGet['nonce']]['payload']===$saved['payload'],
        'An uncertain submission cannot be retried with a different item selection');
    $pendingService->failure='gate';workshopHandle($page,$pendingService,'FixtureAccount','POST',[],$pendingPost,$pendingSession,true);
    $check($pendingSession['workshop_requests'][$pendingGet['nonce']]['key']===$saved['key']&&$pendingSession['workshop_requests'][$pendingGet['nonce']]['payload']===$saved['payload'],
        'A temporary domain gate on an uncertain ordinary retry preserves the original key and frozen payload');
    $pendingService->failure='';
    workshopHandle($page,$pendingService,'FixtureAccount','POST',[],['workshop_action'=>'recover','workshop_nonce'=>$pendingGet['nonce']],$pendingSession,true);
    $recovered=workshopFixtureCalls($pendingService,'execute');
    $check(count($recovered)===3&&$recovered[0]===$recovered[2]&&$pendingService->mixes===1,'Recovery reuses the original committed result and complete payload without fresh warehouse controls');

    $correctService=new WorkshopPageFixtureService();$correctSession=[];
    $correctGet=workshopHandle($page,$correctService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$correctSession,true);$correctNonce=$correctGet['nonce'];
    $correctKey=$correctSession['workshop_requests'][$correctNonce]['key'];$correctService->failure='domain';
    workshopHandle($page,$correctService,'FixtureAccount','POST',[],array_replace($post,['workshop_nonce'=>$correctNonce]),$correctSession,true);
    $check(!isset($correctSession['workshop_requests'][$correctNonce]['payload'])&&$correctSession['workshop_requests'][$correctNonce]['key']!==$correctKey,
        'A rolled-back domain rejection permits a corrected selection with a fresh key');
    $correctService->editedRoles=true;$newRoles=workshopHandle($page,$correctService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$correctSession,true);
    $check($correctSession['workshop_requests'][$newRoles['nonce']]['roles']===['renamed_base','donor'],'Unsubmitted forms refresh source roles after a recipe edit');

    $queuedService=new WorkshopPageFixtureService();$queuedSession=[];$queuedService->deliveryStatus='DEBITED';$queuedService->resultStatuses=['item'=>'PENDING','currency'=>'DELIVERED'];
    $queuedGet=workshopHandle($page,$queuedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$queuedSession,true);
    workshopHandle($page,$queuedService,'FixtureAccount','POST',[],array_replace($post,['workshop_nonce'=>$queuedGet['nonce']]),$queuedSession,true);
    $queuedView=workshopHandle($page,$queuedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$queuedSession,true);$queuedHtml=workshopFixtureRender($queuedView);
    $check(strpos($queuedHtml,'Retry delivery')!==false&&stripos($queuedView['receipt']['status_label'],'queued')!==false&&$queuedView['receipt']['can_retry']===true,
        'A committed pending reward has an independent receipt retry form and a queued status');
    $check(stripos($queuedView['receipt']['result_cards'][0]['subtitle'],'queued')!==false&&stripos($queuedView['receipt']['result_cards'][1]['subtitle'],'credited')!==false,
        'Mixed receipt cards distinguish a pending warehouse item from currency already credited');
    $queuedService->resultStatuses=['item'=>'DEAD_LETTER','currency'=>'DELIVERED'];
    $reviewView=workshopHandle($page,$queuedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$queuedSession,true);$reviewHtml=workshopFixtureRender($reviewView);
    $check($reviewView['receipt']['can_retry']===false&&$reviewView['receipt']['requires_review']===true&&strpos($reviewHtml,'Retry delivery')===false&&stripos($reviewHtml,'administrator review')!==false,
        'A terminal failed delivery requests administrator review instead of a futile player retry');
    $queuedService->resultStatuses=['item'=>'DEAD_LETTER','currency'=>'PENDING'];
    $mixedReview=workshopHandle($page,$queuedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$queuedSession,true);
    $check($mixedReview['receipt']['can_retry']===true&&$mixedReview['receipt']['requires_review']===true&&strpos(workshopFixtureRender($mixedReview),'Retry delivery')!==false,
        'A receipt with a reviewed item still permits retry of its separate pending currency credit');
    $queuedService->resultStatuses=[];
    $queuedService->deliveryStatus='COMPLETED';
    workshopHandle($page,$queuedService,'FixtureAccount','POST',[],['workshop_action'=>'delivery','workshop_nonce'=>$queuedGet['nonce']],$queuedSession,true);
    $check(count(workshopFixtureCalls($queuedService,'execute'))===1&&count(workshopFixtureCalls($queuedService,'deliver'))===2,
        'Receipt retry calls owned delivery without running the recipe again');
    $queuedService->failure='delivery';$otherSession=[];$otherGet=workshopHandle($page,$queuedService,'FixtureAccount','GET',['tab'=>'workbench','recipe'=>'7'],[],$otherSession,true);
    workshopHandle($page,$queuedService,'FixtureAccount','POST',[],array_replace($post,['workshop_nonce'=>$otherGet['nonce']]),$otherSession,true);
    $check($otherSession['workshop_requests'][$otherGet['nonce']]['complete']===true&&isset($otherSession['workshop_receipt']),
        'A delivery error preserves the committed receipt and cannot turn it into another mix');

    $html=workshopFixtureRender($get);$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML($html);libxml_clear_errors();$xpath=new DOMXPath($dom);
    $check($xpath->query('//aside[contains(@class,"workshop-machine-settings")]//select[@data-workshop-mix-selector][@form="workshop-recipe-navigation"]/option[@value="7"][@selected]')->length===1,
        'The left machine panel provides a mix dropdown with the active recipe selected.');
    $check($xpath->query('//form[@id="workshop-recipe-navigation"][@method="get"]//input[@name="tab"][@value="workbench"]')->length===1
        &&$xpath->query('//button[@form="workshop-recipe-navigation"][@type="submit"]')->length===1,
        'Mix navigation uses an independent read-only form with a native no-JavaScript load button.');
    $check($xpath->query('//*[contains(@class,"workshop-machine-tray")]//*[@data-workshop-staged]')->length===1
        &&$xpath->query('//aside[contains(@class,"workshop-machine-result")]//*[@class="workshop-outcome-cards"]')->length===1,
        'Machine inventory and result previews occupy separate dedicated panels.');
    $check($xpath->query('//aside[contains(@class,"workshop-machine-result")]//button[@data-workshop-submit]')->length===1,
        'Mix submission remains beside the output preview and its explicit risk confirmation.');
    $check(strpos($html,'Dragon blade fusion &lt;test&gt;')!==false&&strpos($html,'Unavailable &lt;item&gt;')!==false&&strpos($html,'PRIVATE-ORIGINAL-BYTES')===false,
        'Recipe and item text is escaped while original bytes remain private');
    $visibleText=$dom->textContent;
    $check(preg_match('/Set Durability\s*100/',$visibleText)===1&&preg_match('/Increase Level\s*\+1/',$visibleText)===1&&strpos($visibleText,'existing options preserved')!==false&&strpos($visibleText,'Keep highest')===false,
        'Visible rewards disclose exact set, increment, additive and explicit fusion policies');
    $check(strpos($visibleText,'reduced by 2')!==false&&strpos($visibleText,'Jewel of Harmony')!==false&&strpos($visibleText,'Socket 1: Fire')!==false,
        'Failure downgrade amount and canonical modern item options are visible before consent');
    $returnView=$after;$returnState=$after['receipt']['result'];$returnState['outcome']['success']=false;$returnState['currencies']=[];
    $returnState['items']=[['kind'=>'return','status'=>'DELIVERED','item'=>['group'=>0,'index'=>2,'level'=>4,'durability'=>100,'serial'=>'1100']]];
    $returnView['receipt']=array_merge($after['receipt'],(new \WebEngine\Backend\Commerce\WorkshopPresenter([$service,'itemDefinition']))->receipt($returnState));$returnView['receipt']['result']=$returnState;
    $returnDom=new DOMDocument();$returnDom->loadHTML(workshopFixtureRender($returnView));$returnXpath=new DOMXPath($returnDom);
    $check($returnXpath->query('//*[@data-workshop-result-card]')->length===1,'A failed mix returned item appears exactly once in its recorded results');
    $check($xpath->query('//select[@name="bindings[base]"][@required]')->length===1&&$xpath->query('//select[@name="bindings[donor]"][@required]')->length===1,
        'Native required source and donor selectors work without JavaScript');
    $check($xpath->query('//input[@name="slots[]"][@disabled]')->length===1&&$xpath->query('//option[@value="BlockedCharacter"]')->length===0,
        'Unavailable warehouse items and blocked characters cannot be selected by the native form');
    $check($xpath->query('//*[@data-workshop-slot]//img[contains(concat(" ",normalize-space(@class)," ")," workshop-item-image ")][@alt=""][@loading="lazy"]')->length===3,'Warehouse cards show recognizable item images without redundant accessible names');
    $check($xpath->query('//details[@data-workshop-card]/summary[@aria-controls]')->length>=6&&$xpath->query('//*[@class="workshop-item-tooltip"][@role="region"]')->length>=6,
        'Required, possible and warehouse item cards have keyboard and touch accessible native detail tooltips');
    $check($xpath->query('//form//form')->length===0&&$xpath->query('//form[@method="post"]//input[@name="csrf_token"]')->length===1,'Forms are independent and each mutation has CSRF protection');
    $ids=[];foreach($xpath->query('//*[@id]') as $node){$id=$node->getAttribute('id');$check(!isset($ids[$id]),'Rendered controls have unique IDs');$ids[$id]=true;}
    foreach($xpath->query('//label[@for]') as $label)$check(isset($ids[$label->getAttribute('for')]),'Every explicit label identifies a real control');
    foreach($xpath->query('//summary[@aria-controls]') as $summary)$check(isset($ids[$summary->getAttribute('aria-controls')]),'Every inspect control identifies a real item details region');
    $browserHtml=workshopFixtureRender($browser);$browserDom=new DOMDocument();$browserDom->loadHTML($browserHtml);$browserXpath=new DOMXPath($browserDom);
    $check($browserXpath->query('//nav[@aria-label="Workshop sections"]//a[@data-workshop-tab="recipes"][@aria-current="page"]')->length===1,
        'Recipe browser has a native active tab with accessible current-page state');
    $check($browserXpath->query('//section[contains(@class,"workshop-catalog-view")]')->length===1,'Compact catalogue styling is scoped to the recipe browser');
    $recipeActions=$browserXpath->query('//a[contains(@class,"workshop-recipe-action")]');
    $check($recipeActions->length===$browserXpath->query('//*[@data-workshop-recipe]')->length,'Every recipe has a compact workbench action');
    foreach($recipeActions as $action){
        $check(trim($action->textContent)===''&&$action->getAttribute('aria-label')!==''&&$action->getAttribute('title')!==''&&$action->getElementsByTagName('i')->length===1,'Recipe actions are icon-only with accessible names and tooltips');
        $destination=[];parse_str((string)parse_url($action->getAttribute('href'),PHP_URL_QUERY),$destination);
        $check($destination===['tab'=>'workbench','recipe'=>'7'],'Compact actions open the exact recipe without JavaScript');
    }
    $recipeLinks=$browserXpath->query('//a[@data-workshop-recipe-link]');$check($recipeLinks->length>=1,'Recipe cards have real workbench links without JavaScript');
    foreach($recipeLinks as $link){$destination=[];parse_str((string)parse_url($link->getAttribute('href'),PHP_URL_QUERY),$destination);$check($destination===['tab'=>'workbench','recipe'=>'7'],'Recipe card links load their exact recipe on the Workbench tab');}
    $check(strpos($browserDom->textContent,'65.00%')!==false&&strpos($browserDom->textContent,'6500.00%')===false,'Recipe browser converts basis points to a percentage before displaying chance');
    $check($browserXpath->query('//*[@data-workshop-slot]')->length===0&&$browserXpath->query('//select[@name="character"]')->length===0,
        'Recipe browser remains separate from warehouse ingredient selection');
    $emptyService=new WorkshopPageFixtureService();$emptyService->empty=true;$emptySession=[];
    $emptyView=workshopHandle($page,$emptyService,'FixtureAccount','GET',[],[],$emptySession,true);
    $check(strpos(workshopFixtureRender($emptyView),'No Workshop recipes are available yet.')!==false&&$emptyService->calls===[],
        'Empty enabled recipe list renders a useful state without warehouse or character reads');

    if(($argv[1]??'')==='--preview'){
        $mode=$argv[2]??'ready';$views=['browser'=>$browser,'ready'=>$get,'empty'=>$emptyView,'queued'=>$queuedView,'review'=>$reviewView,'recover'=>$pendingView];
        if(!isset($views[$mode]))throw new InvalidArgumentException('Use --preview browser|ready|empty|queued|review|recover.');
        if($mode==='browser'){
            $catalogService=new WorkshopPageFixtureService();$prototype=$catalogService->recipes()[0];$catalogService->recipeOverrides=[];
            $examples=[
                ['upgrade','Dragon blade enhancement',['source'=>'base','set'=>['luck'=>true],'increment'=>['level'=>1]]],
                ['exchange','Blade exchange',['item'=>['group'=>0,'index'=>3,'level'=>5,'durability'=>60,'serial'=>'0']]],
                ['crafting','Wings of the forge',['item'=>['group'=>12,'index'=>0,'level'=>3,'durability'=>100,'serial'=>'0']]],
                ['recycling','Reclaim precious materials',['currency'=>['code'=>'COINS','amount'=>10],'quantity'=>3]],
                ['fusion','Dragon blade fusion',$prototype['components'][3]['rules']],
                ['evolution','The next weapon tier',['source'=>'base','set'=>['group'=>1,'index'=>42]]]
            ];
            foreach($examples as $offset=>$example){$configured=$prototype;$configured['id']=7+$offset;$configured['name']=$example[1];$configured['code']='synthetic_'.$example[0];$configured['restrictions']['workshop_type']=$example[0];
                $configured['components'][3]['rules']=array_replace(['quantity'=>1,'pool'=>'result'],$example[2]);$catalogService->recipeOverrides[]=$configured;
            }
            $catalogSession=[];$views['browser']=workshopHandle($page,$catalogService,'FixtureAccount','GET',[],[],$catalogSession,true);
        }
        $preview=workshopFixtureRender($views[$mode]);
        $previewImage='data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 50"><path d="M28 3 32 7 17 32 12 29z" fill="#d9e2e9"/><path d="m10 27 12 7-2 4-12-7z" fill="#d2aa57"/><path d="m10 33 6 3-6 10-5-3z" fill="#8e6742"/></svg>');
        $preview=preg_replace_callback('/(<img\b[^>]*\bsrc=")([^"]+)(")/',static function(array $match)use($previewImage):string{
            return $match[1].(strpos($match[2],'data:')===0?$match[2]:$previewImage).$match[3];
        },$preview);
        $preview=preg_replace('/<link rel="stylesheet"[^>]*>/','<style>'.file_get_contents(__PATH_TEMPLATE_ROOT__.'css/workshop.css').'</style>',$preview);
        if($workshopFixtureTheme==='GlobalMu')$preview='<style>'.file_get_contents(__PATH_TEMPLATE_ROOT__.'css/palettes.css').'</style>'.$preview;
        $preview=preg_replace('/<script src="[^\"]*" defer><\/script>/','<script>'.file_get_contents(__PATH_TEMPLATE_ROOT__.'js/workshop.js').'</script>',$preview);
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'; script-src \'unsafe-inline\'; form-action \'none\'; base-uri \'none\'"><title>Workshop synthetic preview</title><style>body{background:#0d1117;margin:0;padding:20px;font-family:Arial,sans-serif}button,select,input{font:inherit}</style></head><body>'.$preview.'</body></html>';
    }else echo 'PASS: '.$checks.' Workshop player controller/view checks. No installed bootstrap, SQL, HTTP or file writes.'.PHP_EOL;
}finally{restore_error_handler();}
