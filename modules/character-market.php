<?php
/** Standalone market controller. All mutations remain in Character\Market. */
if(!defined('access'))exit;
$esc=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$locale=$_SESSION['language_display']??'en';
$phrases=\WebEngine\Backend\Localization\Catalog::runtime()->group('characterpanel',$locale);
$tr=static function($value)use($phrases){return $phrases[$value]??$value;};
$account=isLoggedIn()?(string)$_SESSION['username']:'';
$marketUrl=__BASE_URL__.'character-market/';
$current=null;$characters=[];$marketTab='browse';
try{
    $requestedTab=$_GET['tab']??'browse';
    if(!is_string($requestedTab)||!in_array($requestedTab,['browse','sell','history','guide'],true))throw new DomainException('Select a valid market tab.');
    $marketTab=$requestedTab;
    $market=backend()->services()->get('character.market');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        if($account==='')throw new DomainException('Sign in before using the character market.');
        try{
            $request=$_POST['request_id']??null;
            if(!csrf_validate()||!is_string($request)||!hash_equals($_SESSION['character_request_id']??'',$request))throw new DomainException('Invalid request. Reload the page.');
            unset($_SESSION['character_request_id']);
            $action=$_POST['market_action']??'';
            switch($action){
                case 'list':
                    $name=$_POST['character']??null;if(!is_string($name))throw new DomainException('Select a character.');
                    $market->listCharacter($account,$name,$_POST['price']??null,$request);$result='Character listed for sale.';break;
                case 'cancel':$market->cancel($account,$_POST['listing_id']??null);$result='Listing cancelled. Your character is available again.';break;
                case 'buy':$market->buy($account,$_POST['listing_id']??null,($_POST['confirm_purchase']??'')==='1');$result='Character purchased successfully.';break;
                default:throw new DomainException('Invalid market action.');
            }
            $_SESSION['character_flash']=['success',$result];
        }catch(Throwable $error){
        // The failure is read through the shared rule, so a deployment that is
        // not configured shows the player nothing about itself.
        $failure=WebEngine\Backend\Commerce\Api\CommerceFailure::classify($error);
        $sentence=WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
        if($sentence===null){
        WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious()??$failure,'commerce.market','page','CHARACTER_MARKET_PAGE_FAILED');
        $sentence='The character market is temporarily unavailable. Check the market migration and inventory configuration.';
        }
        $_SESSION['character_flash']=['error',$sentence];
    }
        $returnTab=($_POST['market_action']??'')==='buy'?'history':'sell';
        header('Location: '.$marketUrl.'?tab='.$returnTab,true,303);exit;
    }
    if(empty($_SESSION['character_request_id']))$_SESSION['character_request_id']=bin2hex(random_bytes(24));
    $core=omniversalSdk()->itemCommerce();
    $armory=new \WebEngine\Backend\Character\Armory($core->tooltip(),null,$core->api()->items());
    $maximum=backend()->services()->get('public.profiles')->maximumStats();
    if(isset($_GET['inspect'])){
        $listing=$market->inspection($_GET['inspect']);
        $metadata=json_decode((string)($listing['snapshot_metadata']??''),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($metadata))throw new DomainException('Snapshot metadata is unavailable.');
        $view=$armory->decode($listing['inventory_snapshot'],$metadata);
        require __PATH_TEMPLATE_ROOT__.'inc/armory-inspection.php';return;
    }
    $query=$_GET['q']??'';if(!is_string($query))throw new DomainException('Enter a character name.');
    $page=filter_var($_GET['market_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);
    if($page===false)throw new DomainException('Invalid market page.');
    $filters=[];foreach(['class','min_resets','max_resets','currency','sort'] as $key){$filters[$key]=$_GET[$key]??'';if(!is_string($filters[$key]))throw new DomainException('Invalid market filter.');}
    if($filters['sort']==='')$filters['sort']='newest';
    $marketClasses=backend()->services()->get('legacy.character_panel')->allowedClasses();
    if($filters['class']!==''&&!array_key_exists($filters['class'],$marketClasses))$filters['class']='';
    if($filters['min_resets']!==''&&$filters['max_resets']!==''&&(int)$filters['min_resets']>(int)$filters['max_resets'])throw new DomainException('Minimum resets must not exceed maximum resets.');
    $marketBrowse=$market->browse($account,$query,$page,$filters);
    $marketConfig=$market->config();$marketCurrency=$market->currency();$telemetry=$market->telemetry();
    $owned=$account!==''?$market->owned($account):[];$purchases=$account!==''?$market->purchases($account):[];
    $marketActiveListings=array_values(array_filter($owned,static function($row){return $row['state']==='listed';}));
    $marketPastSales=array_values(array_filter($owned,static function($row){return $row['state']!=='listed';}));
    if($account!=='')$characters=backend()->services()->get('legacy.character_panel')->characters($account);
    $selected=$_GET['char']??'';foreach($characters as $character)if($current===null||$character['Name']===$selected)$current=$character;
    $myListing=$current?$market->selected($account,$current['Name']):null;
    $marketForm=static function(string $action,?int $id=null,string $tab='browse')use($esc,$current){
        echo csrf_field().'<input type="hidden" name="market_action" value="'.$esc($action).'"><input type="hidden" name="request_id" value="'.$esc($_SESSION['character_request_id']).'"><input type="hidden" name="character" value="'.$esc($current['Name']??'').'">';
        if($id!==null)echo '<input type="hidden" name="listing_id" value="'.$id.'">';
    };
    require __PATH_TEMPLATE_ROOT__.'inc/character-exchange.php';
}catch(Throwable $error){
    // The failure is read through the shared rule, so a deployment that is
    // not configured shows the player nothing about itself.
    $failure=WebEngine\Backend\Commerce\Api\CommerceFailure::classify($error);
    $sentence=WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
    if($sentence===null){
        WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious()??$failure,'commerce.market','page','CHARACTER_MARKET_PAGE_FAILED');
        $sentence='The character market is temporarily unavailable. Check the market migration and inventory configuration.';
    }
    message('error',$esc($sentence));
}
