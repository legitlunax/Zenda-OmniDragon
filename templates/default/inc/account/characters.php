<?php
if(!defined('access'))exit;
if(!isLoggedIn()){redirect(1,'login');return;}
$classesPath = defined('__PATH_CLASSES__') ? __PATH_CLASSES__ : dirname(__DIR__, 4).'/includes/classes/';
require_once $classesPath.'class.characterpanel.php';
$locale=$_SESSION['language_display']??(function_exists('config')?config('language_default',true):'en');

$phrases=\WebEngine\Backend\Localization\Catalog::runtime()->group('characterpanel',$locale);
$tr=function($s)use($phrases){return $phrases[$s]??$s;};
$esc=function($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');};
$labels=array('addstats'=>'Add Stats','resetstats'=>'Reset Stats','reset'=>'Reset','grandreset'=>'Grand Reset','clearpk'=>'Clear PK','unstick'=>'Unstick Character','rename'=>'Change Name','classchange'=>'Change Class','clearskilltree'=>'Clear Master Skill Tree');
$icons=array('addstats'=>'fa-chart-simple','resetstats'=>'fa-sliders','reset'=>'fa-rotate','grandreset'=>'fa-crown','clearpk'=>'fa-shield-heart','unstick'=>'fa-location-arrow','rename'=>'fa-signature','classchange'=>'fa-wand-sparkles','clearskilltree'=>'fa-sitemap');
$serviceText=\WebEngine\Backend\Localization\Catalog::runtime()->group('character-services',$locale);

try {
    $service=backend()->services()->get('legacy.character_panel'); $cfg=$service->config(); $creditNames=$service->creditNames();
    if(access==='index'&&($_GET['service']??'')==='market'){header('Location: '.__BASE_URL__.'character-market/',true,302);exit;}
    $marketRepository=method_exists(backend(),'config')?backend()->config():null;
    $marketEnabled=access==='admincp'&&is_object($marketRepository)&&!empty($marketRepository->xml('marketchar',true)['active']);
    if($marketEnabled){$labels['market']='Character Market';$icons['market']='fa-store';$serviceText['market']=$tr('Browse characters for sale or manage your own listings.');$cfg['actions']['market']=['active'=>true];}
    if(empty($cfg['active'])) throw new DomainException('This action is currently disabled.');
    $activeServices=array_filter($labels,function($label,$action)use($cfg){return !empty($cfg['actions'][$action]['active']);},ARRAY_FILTER_USE_BOTH);
    $defaultService=isset($activeServices['reset'])?'reset':(array_key_first($activeServices)??'');
    $requestedService=$_GET['service']??($_SESSION['character_service_selected']??'');
    $selectedService=is_string($requestedService)&&isset($activeServices[$requestedService])?$requestedService:$defaultService;
    $_SESSION['character_service_selected']=$selectedService;
    $requestedMarketTab=$_GET['market_tab']??'browse';
    $marketTab=is_string($requestedMarketTab)&&in_array($requestedMarketTab,['browse','sell','history'],true)?$requestedMarketTab:'browse';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST' && (isset($_POST['character_action'])||isset($_POST['market_action']))) {
        try {
            if(!csrf_validate() || !is_string($_POST['request_id']??null) || !hash_equals($_SESSION['character_request_id']??'',$_POST['request_id'])) throw new DomainException('Invalid request. Reload the page.');
            unset($_SESSION['character_request_id']);
            if(isset($_POST['market_action'])){
                if(!$marketEnabled)throw new DomainException('The character market is disabled.');
                $market=backend()->services()->get('character.market');$name=$_POST['character']??'';
                if(!is_string($name))throw new DomainException('Select a character.');
                switch($_POST['market_action']){
                    case 'list':$market->listCharacter((string)$_SESSION['username'],$name,$_POST['price']??null,$_POST['request_id']);$result='Character listed for sale.';break;
                    case 'cancel':$market->cancel((string)$_SESSION['username'],$_POST['listing_id']??null);$result='Listing cancelled. Your character is available again.';break;
                    case 'buy':$_SESSION['character_selected']=$market->buy((string)$_SESSION['username'],$_POST['listing_id']??null,($_POST['confirm_purchase']??'')==='1');$result='Character purchased successfully.';break;
                    default:throw new DomainException('Invalid market action.');
                }
                $_SESSION['character_flash']=['success',$result];
            }else{
                $_SESSION['character_selected']=$service->execute($_SESSION['username'],$_SESSION['userid'],$_POST['character']??'',$_POST['character_action'],$_POST,$_POST['request_id']);
                $_SESSION['character_flash']=array('success','Character updated successfully.');
            }
        } catch(Throwable $e) {
            if(!($e instanceof DomainException)) error_log('Character panel: operation unavailable.');
            $_SESSION['character_flash']=array('error',$e instanceof DomainException?$e->getMessage():'Could not update character. Contact support.');
        }
        $postedService=isset($_POST['market_action'])?'market':$_POST['character_action'];
        if(is_string($postedService)&&isset($activeServices[$postedService])) $_SESSION['character_service_selected']=$postedService;
        $redirectQuery=['service'=>$_SESSION['character_service_selected']];
        if(isset($_POST['market_action'])){
            $returnTab=$_POST['market_tab']??($_POST['market_action']==='buy'?'browse':'sell');
            $redirectQuery['market_tab']=is_string($returnTab)&&in_array($returnTab,['browse','sell','history'],true)?$returnTab:'browse';
        }
        header('Location: '.__BASE_URL__.'usercp/myaccount/?'.http_build_query($redirectQuery),true,303); exit;
    }
    $characters=$service->characters($_SESSION['username']);
    $selected=is_string($_GET['char']??null)?$_GET['char']:($_SESSION['character_selected']??'');
    $current=null; foreach($characters as $c) if($c['Name']===$selected) $current=$c;
    if(!$current && $characters) $current=$characters[0];
    if($current) $_SESSION['character_selected']=$current['Name'];
    if(empty($_SESSION['character_request_id'])) $_SESSION['character_request_id']=bin2hex(random_bytes(24));
    if(!$current&&$marketEnabled){$activeServices=['market'=>$labels['market']];$selectedService='market';$_SESSION['character_service_selected']='market';}
    echo '<section id="character-panel" class="character-panel" data-selected-service="'.$esc($selectedService).'">';
    echo '<p>'.$esc($tr('Select a character. Disconnect from the game before making changes.')).'</p>';
    if(isset($_SESSION['character_flash'])) { list($type,$text)=$_SESSION['character_flash']; unset($_SESSION['character_flash']); message($type,$esc($tr($text))); }
    if(!$current&&!$marketEnabled) { echo '<p>'.$esc($tr('No characters found.')).'</p></section>'; return; }
    if($current){
    $pickerCharacters=$characters;$pickerSelected=$current['Name'];$pickerAction=__BASE_URL__.'usercp/myaccount/';
    $pickerContext='character';$pickerQuery=array('service'=>$selectedService);$pickerLabel=$tr('Character');
    if($selectedService==='market')$pickerQuery['market_tab']=$marketTab;
    require __PATH_TEMPLATE_ROOT__.'inc/character-picker.php';
    $currentAvatar=getPlayerClassAvatar($current['Class'],false); $currentClass=\WebEngine\Backend\Game\CharacterClasses::name((int)$current['Class'],is_array(custom('character_class'))?custom('character_class'):[]);
    // The selected character opens its public profile, the same destination the
    // character market reaches from this very panel.
    $currentName=(string)$current['Name'];
    $currentNameHtml=$esc($currentName);
    if(function_exists('config')&&config('player_profiles',true))
        $currentNameHtml='<a class="cp-current-profile" href="'.$esc(__BASE_URL__.'profile/player/req/'.urlencode($currentName).'/').'" target="_blank" rel="noopener">'.$currentNameHtml.'<i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>';
    echo '<div class="character-summary"><div class="cp-current"><img src="'.$esc($currentAvatar).'" alt=""><div><small>'.$esc($tr('Selected character')).'</small><strong>'.$currentNameHtml.'</strong><span>'.$esc($currentClass).'</span></div></div><div class="cp-current-stats">';
    $summaryStats=array('cLevel'=>array('Level','fa-arrow-up'),'ResetCount'=>array('Resets','fa-rotate'),'MasterResetCount'=>array('Grand Resets','fa-crown'),'LevelUpPoint'=>array('Points','fa-plus'),'Money'=>array('Zen','fa-coins'),'Strength'=>array('Strength','fa-hand-fist'),'Dexterity'=>array('Agility','fa-bolt'),'Vitality'=>array('Vitality','fa-heart'),'Energy'=>array('Energy','fa-wand-sparkles'));
    if(((int)$current['Class']&240)===64)$summaryStats['Leadership']=array('Command','fa-flag');
    foreach($summaryStats as $key=>$meta) echo '<span><i class="fa-solid '.$meta[1].'"></i><small>'.$esc($tr($meta[0])).'</small><b>'.number_format((int)$current[$key]).'</b></span>';
    echo '</div></div>';
    }
    $marketView=null;$marketError=null;
    if($marketEnabled&&$selectedService==='market'){
        try{
            $market=backend()->services()->get('character.market');
            $query=$_GET['q']??'';if(!is_string($query))throw new DomainException('Enter a character name.');
            $page=filter_var($_GET['market_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);if($page===false)throw new DomainException('Invalid market page.');
            $marketView=['browse'=>$market->browse((string)$_SESSION['username'],$query,$page),'owned'=>$market->owned((string)$_SESSION['username']),'purchases'=>$market->purchases((string)$_SESSION['username']),'selected'=>$current?$market->selected((string)$_SESSION['username'],$current['Name']):null,'currency'=>$market->currency(),'config'=>$market->config()];
        }catch(Throwable $error){$marketError=$error instanceof DomainException?$error->getMessage():'The character market is temporarily unavailable.';}
    }
    require __PATH_TEMPLATE_ROOT__.'inc/character-services.php';
    echo '</section>';
} catch(Throwable $e) { message('error',$esc($tr($e instanceof DomainException?$e->getMessage():'Could not load characters. Contact support.'))); }
