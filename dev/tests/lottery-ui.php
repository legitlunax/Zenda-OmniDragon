<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Production controllers/templates with synthetic services only; optional static browser artifacts. */
define('LOTTERY_FIXTURE_ONLY',true);require __DIR__.'/lottery.php';
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
date_default_timezone_set('America/Buenos_Aires');
use WebEngine\Backend\Lottery\Service;
set_error_handler(static function($severity,$message,$file,$line){if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function csrf_validate(){return ($_POST['csrf_token']??null)==='fixture-token';}
function admincp_base($module=''){return __PATH_ADMINCP_HOME__.'?module='.$module;}
function config($key,$return=false){return $key==='admins'?['Owner'=>100,'Admin'=>50,'Mod'=>1]:null;}
function message($type,$text){echo '<p class="alert alert-'.$type.'">'.$text.'</p>';}
function isLoggedIn(){return !empty($_SESSION['username']);}
function redirect($type,$path){$GLOBALS['lotteryRedirect']=$path;}
function backend(){return new class{
    public function services(){return $this;}
    public function get($id){
        if($id==='commerce.api')return new class{
            public function lottery(){return new class{
                public function view($account,$userId){return $GLOBALS['lotteryPageOverride']??$GLOBALS['uiService']->playerView($account,$userId);}
                public function characters($account){return [['Name'=>'Hero'.$GLOBALS['winnerId']]];}
            };}
        };
        if($id!=='account.lottery')throw new LogicException('Unexpected fixture dependency.');return $GLOBALS['uiService'];
    }
    public function config(){return $this;}
    public function json($id,$default=[]){return $id==='lottery'?['active'=>true]:$default;}
    public function save(){throw new LogicException('Unexpected installed configuration write.');}
};}
$db=new LotteryMemory();$rewards=new LotteryRewards($db);$uiService=new Service($db,$rewards);
$id=$uiService->save(null,'Owner',lotteryInput(['title'=>'Golden weekly draw','description'=>'For level 100+ adventurers.','end_mode'=>'automatic','duration'=>1,'duration_unit'=>'days']));
$uiService->join($id,'Player1',1);$uiService->join($id,'Player2',2);$uiService->join($id,'Player3',3);$uiService->end($id,'Owner');
$winner=$db->wins[1]['account_id'];$winnerId=(int)substr($winner,-1);$uiService->setWinnerMessage($id,1,$winner,'Owner','Congratulations {account}! <script>alert("x")</script> You won {prize}.');
$db->wins[1]['rewards'][]=['type'=>'currency','reference'=>'credit:3','title'=>'Character Points','amount'=>40,'owner_type'=>'character'];
$open=$uiService->save(null,'Owner',lotteryInput(['title'=>'Weekend adventure draw','description'=>'Win coins and a VIP membership.','end_mode'=>'automatic','duration'=>2,'duration_unit'=>'days']));
$uiService->join($open,$winner,$winnerId);
function lotteryUiPlayer(string $locale,array $viewOverride=[]):string{
    global $uiService,$winner,$winnerId,$root;
    $_SESSION=['username'=>$winner,'userid'=>$winnerId,'language_display'=>$locale];$dashboard=['username'=>$winner];$lotteryView=array_replace($uiService->playerView($winner,$winnerId),$viewOverride);$lotteryCharacters=[['Name'=>'Hero'.$winnerId]];
    ob_start();require $root.'/templates/default/inc/account/lottery.php';return ob_get_clean();
}
function lotteryUiAdmin(array $query=[],array $post=[],string $staff='Admin'):string{
    global $root;$_SESSION=['username'=>$staff];$_GET=$query;$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    ob_start();require $root.'/admincp/modules/lottery.php';return ob_get_clean();
}
function lotteryUiDom(string $html):DOMXPath{$document=new DOMDocument();$old=libxml_use_internal_errors(true);$document->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($document);}
$checks=0;
foreach(['en'=>'Lotteries','es'=>'Sorteos','pt'=>'Sorteios'] as $locale=>$label){
    $html=lotteryUiPlayer($locale);$dom=lotteryUiDom($html);
    lotteryCheck($dom->query('//section[@id="lottery"]')->length===1&&strpos($html,$label)!==false,'Localized MyAccount section '.$locale);
    lotteryCheck($dom->query('//form//input[@name="csrf_token"]')->length>=1,'Native protected claim form '.$locale);
    lotteryCheck($dom->query('//select[@name="character"]')->length===1,'Character currency receives owned picker '.$locale);
    lotteryCheck($dom->query('//span[@data-lottery-until]')->length===2,'Draw and claim clocks '.$locale);
    lotteryCheck($dom->query('//script[not(@src)]')->length===0&&strpos($html,'&lt;script&gt;')!==false,'Administrator message is escaped '.$locale);
    lotteryCheck(strpos($html,'Congratulations '.$winner)!==false,'Administrator message personalizes account '.$locale);
    if($locale==='es')lotteryCheck(strpos($html,'Elegí un sorteo y reservá tu lugar.')!==false,'New Spanish guidance preserves accents');
    if($locale==='pt')lotteryCheck(strpos($html,'Seus prêmios estão esperando.')!==false,'New Portuguese guidance preserves accents');
}
$showcase=$uiService->playerView($winner,$winnerId);
$manualDraw=$showcase['lotteries'][0];$manualDraw['id']=9001;$manualDraw['title']='VIP community draw';$manualDraw['joined']=false;$manualDraw['end_mode']='manual';$manualDraw['ends_at']=null;$manualDraw['max_participants']=100;$manualDraw['participant_count']=61;$manualDraw['vip_levels']=[2];$showcase['lotteries'][]=$manualDraw;
$claimedAward=$showcase['awards'][0];$claimedAward['id']=9002;$claimedAward['lottery_title']='Last month’s celebration';$claimedAward['claimed_at']=$showcase['now']-86400;$showcase['awards'][]=$claimedAward;
$expiredAward=$showcase['awards'][0];$expiredAward['id']=9003;$expiredAward['lottery_title']='Summer adventure';$expiredAward['expired']=true;$expiredAward['expires_at']=$showcase['now']-3600;$showcase['awards'][]=$expiredAward;
$playerMarkup=lotteryUiPlayer('en',$showcase);$playerDom=lotteryUiDom($playerMarkup);
lotteryCheck(strpos($playerMarkup,'lottery-ready-title')<strpos($playerMarkup,'lottery-available-title'),'Ready rewards precede available draws');
lotteryCheck($playerDom->query('//details[@class="lottery-history" and not(@open)]//article')->length===2,'Claimed and expired awards live in collapsed native history');
lotteryCheck($playerDom->query('//details[@class="lottery-history"]//form')->length===0,'Past rewards have no claim controls');
lotteryCheck($playerDom->query('//section[contains(@class,"lottery-ready")]//input[@name="lottery_action" and @value="claim"]')->length===1,'Only pending award exposes its claim');
lotteryCheck($playerDom->query('//section[contains(@class,"lottery-available")]//input[@name="lottery_action" and @value="join"]/../input[@name="csrf_token"]')->length===1,'Unjoined manual draw retains protected native entry form');
lotteryCheck($playerDom->query('//meter[@min="0" and @max="100" and @value="61"]')->length===1,'Capped draw shows actual participant capacity');
lotteryCheck($playerDom->query('//span[@data-lottery-until and @data-lottery-ended="Expired"]')->length===1,'Claim timer uses reward expiration label');
$pendingOnly=lotteryUiDom(lotteryUiPlayer('en',['lotteries'=>[]]));
lotteryCheck($pendingOnly->query('//section[contains(@class,"lottery-ready")]')->length===1&&$pendingOnly->query('//section[contains(@class,"lottery-available")]')->length===0,'Pending-only account keeps claim section without empty draw grid');
$drawsOnly=lotteryUiDom(lotteryUiPlayer('en',['awards'=>[]]));
lotteryCheck($drawsOnly->query('//section[contains(@class,"lottery-ready")]')->length===0&&$drawsOnly->query('//details[@class="lottery-history"]')->length===0,'Draw-only account has no empty rewards or history sections');
$adminMarkup=lotteryUiAdmin();$admin=lotteryUiDom($adminMarkup);
lotteryCheck($admin->query('//form[@data-lottery-editor]')->length===1,'Actual AdminCP controller renders editor');
lotteryCheck($admin->query('//input[@name="min_level"]')->length===1&&$admin->query('//input[@name="max_participants"]')->length===1,'Eligibility and limits controls');
lotteryCheck($admin->query('//input[@name="vip_levels[]"]')->length===2,'Exact VIP restriction controls');
lotteryCheck($admin->query('//template[@id="lottery-prize-template"]')->length===1&&$admin->query('//template[@id="lottery-reward-template"]')->length===1,'Multiple prize/reward templates');
$locked=lotteryUiDom(lotteryUiAdmin(['edit'=>$open]));lotteryCheck($locked->query('//form[@data-lottery-editor]//fieldset[@disabled]')->length===1,'Structural editor locks after participation');
$historyMarkup=lotteryUiAdmin(['history'=>$id]);$history=lotteryUiDom($historyMarkup);
lotteryCheck($history->query('//textarea[@name="message"]')->length===3,'Per-winner message forms');
lotteryCheck(strpos($historyMarkup,'Participants')!==false&&strpos($historyMarkup,'Winners and claims')!==false&&strpos($historyMarkup,'Audit log')!==false,'Administrator history sections');
$before=serialize([$db->rows,$db->logs]);$denied=lotteryUiAdmin([],['lottery_action'=>'delete','id'=>$open,'admin_confirm'=>'1','csrf_token'=>'wrong']);lotteryCheck(strpos($denied,'Invalid request token')!==false&&$before===serialize([$db->rows,$db->logs]),'Actual controller rejects CSRF before writes');
$denied=lotteryUiAdmin([],['lottery_action'=>'delete','id'=>$open,'admin_confirm'=>'1','csrf_token'=>'fixture-token'],'Mod');lotteryCheck(strpos($denied,'Your role cannot manage')!==false&&$before===serialize([$db->rows,$db->logs]),'Actual controller rejects moderator mutation');
$denied=lotteryUiAdmin([],['lottery_action'=>'delete','id'=>$open,'csrf_token'=>'fixture-token']);lotteryCheck(strpos($denied,'Confirm this action')!==false&&$before===serialize([$db->rows,$db->logs]),'Actual controller requires deletion confirmation');
$_SESSION=[];$lotteryView=['visible'=>false];ob_start();require $root.'/templates/default/inc/account/lottery.php';$hidden=ob_get_clean();lotteryCheck($hidden==='','No lottery markup without available draws/pending rewards');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');
$_SERVER['REQUEST_METHOD']='GET';
$_SESSION=['username'=>$winner,'userid'=>$winnerId,'language_display'=>'en'];
ob_start();require $root.'/modules/lottery.php';$standalone=ob_get_clean();$standaloneDom=lotteryUiDom($standalone);
lotteryCheck($standaloneDom->query('//h1[@id="lottery-title"]')->length===1,'Standalone controller renders a page heading');
lotteryCheck($standaloneDom->query('//form//input[@name="lottery_action" and @value="claim"]')->length===1,'Standalone controller retains pending reward claim');
lotteryCheck($standaloneDom->query('//form[@action="https://fixture.invalid/lottery/"]')->length>=1,'Standalone claims submit to the new page route');
lotteryCheck(strpos($standalone,'Congratulations '.$winner)!==false,'Standalone page personalizes reward messages without dashboard service');
$GLOBALS['lotteryPageOverride']=['lotteries'=>[],'awards'=>[],'visible'=>false,'now'=>time()];
ob_start();require $root.'/modules/lottery.php';$emptyPage=ob_get_clean();
lotteryCheck(strpos($emptyPage,'There are no lotteries available')!==false&&strpos($emptyPage,'lottery-title')!==false,'Empty standalone page remains useful');
unset($GLOBALS['lotteryPageOverride']);
$_SESSION=[];ob_start();require $root.'/modules/lottery.php';$guestPage=ob_get_clean();
lotteryCheck(strpos($guestPage,'data-visitor-module="lottery"')!==false&&strpos($guestPage,'lottery_action')===false,'Standalone guests see visitor mode without private lottery actions');
lotteryCheck(strpos(file_get_contents($root.'/modules/usercp/myaccount.php'),'lottery')===false&&strpos(file_get_contents($root.'/templates/default/inc/account/dashboard.php'),"'/lottery.php'")===false,'My Account no longer loads or renders lottery');
lotteryCheck(strpos(file_get_contents($root.'/modules/usercp/lottery.php'),"__BASE_URL__.'lottery/'")!==false,'Legacy POST adapter returns to standalone page');
echo "PASS: $checks lottery controller, localization and rendering checks (synthetic services).\n";
if(in_array('--browser-fixtures',$argv,true)){
    $artifact=$root.'/dev/artifacts/lottery-preview';if(!is_dir($artifact))mkdir($artifact,0700,true);
    foreach(['css','webfonts'] as $assetFolder){
        $targetFolder=$artifact.'/fontawesome/'.$assetFolder;if(!is_dir($targetFolder))mkdir($targetFolder,0700,true);
        foreach(glob($root.'/templates/default/css/vendor/fontawesome/'.$assetFolder.'/*') as $asset)if(is_file($asset))copy($asset,$targetFolder.'/'.basename($asset));
    }
    $shell=static function($body,$css,$js=''){
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Lottery synthetic preview</title><link rel="stylesheet" href="'.$css.'"><link rel="stylesheet" href="fontawesome/css/all.min.css"><style>body{margin:0;padding:24px;font-family:Arial,sans-serif}main{max-width:1120px;margin:auto}body.player{background:#08182b;color:#d8eaff}body.admin{background:#eef3f8;color:#263c51}input,select,textarea{max-width:100%}button{cursor:pointer}</style></head><body class="'.($css==='player.css'?'player':'admin').'"><main>'.$body.'</main><script>document.addEventListener("submit",function(event){event.preventDefault()});document.querySelectorAll("a").forEach(function(a){a.addEventListener("click",function(e){e.preventDefault()})});</script>'.$js.'</body></html>';
    };
    $playerMarkup=preg_replace('~https://fixture\.invalid/templates/default/js/lottery\.js[^" ]*~','player.js',$playerMarkup);
    file_put_contents($artifact.'/myaccount.html',$shell($playerMarkup,'player.css'));
    file_put_contents($artifact.'/admin.html',$shell($adminMarkup,'admin.css','<script src="admin.js"></script>'));
    file_put_contents($artifact.'/history.html',$shell($historyMarkup,'admin.css'));
    file_put_contents($artifact.'/player.css',file_get_contents($root.'/templates/default/css/vendor/bootstrap-3.4.1.css').file_get_contents($root.'/templates/default/css/components/usercp-myaccount.css').file_get_contents($root.'/templates/default/css/lottery.css'));
    file_put_contents($artifact.'/admin.css',file_get_contents($root.'/admincp/assets/libs/bootstrap/dist/css/bootstrap.min.css').file_get_contents($root.'/admincp/css/components/admin-configuration.css').file_get_contents($root.'/admincp/css/components/admin-lottery.css'));
    copy($root.'/templates/default/js/lottery.js',$artifact.'/player.js');copy($root.'/admincp/js/lottery.js',$artifact.'/admin.js');
    echo "Synthetic browser artifacts: dev/artifacts/lottery-preview (all submits/navigation prevented).\n";
}
restore_error_handler();
