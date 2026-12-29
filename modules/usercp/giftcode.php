<?php
/** Authenticated gift-code adapter. Redemption and reward delivery happen behind the Commerce Core gateway. */
if(!isLoggedIn()){redirect(1,'login');return;}
$giftEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$giftService=backend()->services()->get('commerce.api')->giftCodes();
$giftUnavailable=false;
$giftUnavailableText='';
try{
    if(!$giftService->enabled())throw new DomainException('Gift code redemption is disabled.');
}catch(Throwable $error){
    // A feature that is switched off is a state of the deployment, not a
    // failure the player has to read as a crash. The page stays open and
    // says that redemption is unavailable, the way the lottery page reports
    // an unavailable draw.
    $giftUnavailableText=$error instanceof DomainException?$error->getMessage():'Gift code redemption is temporarily unavailable.';
    message('warning',$giftEscape($giftUnavailableText));
    $giftUnavailable=true;
}
if(!$giftUnavailable&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    unset($_SESSION['gift_retry_code']);
    try{
        if(!csrf_validate()||!is_string($_POST['request_id']??null)||!hash_equals($_SESSION['gift_request_id']??'',$_POST['request_id']))throw new DomainException('Invalid request. Reload the page.');
        unset($_SESSION['gift_request_id']);
        $character=$_POST['character']??'';if(!is_string($character))throw new DomainException('Select a character.');
        $title=$giftService->redeem((string)$_SESSION['username'],$_POST['gift_code']??null,$character?:null,$_POST['request_id']);
        $_SESSION['gift_flash']=['success','Gift redeemed: '.$title];
    }catch(\WebEngine\Backend\Commerce\Api\CommerceCoreException $error){
        if($error->ruleId()==='gift.character_required'){
            // The player only has to choose a character, so the code they typed
            // is kept and the answer is a request, not a failure.
            $_SESSION['gift_retry_code']=$giftService->normalize($_POST['gift_code']);
            $_SESSION['gift_flash']=['warning',$error->getMessage()];
        }elseif($error->playerMessage()!==null){
            // A refusal the service wrote for the player, such as a code that
            // was already redeemed.
            $_SESSION['gift_flash']=['error',$error->playerMessage()];
        }else{
            $reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'giftcode','redeem','GIFT_REDEMPTION_FAILED');
            $_SESSION['gift_flash']=['error','Could not redeem the gift. Contact support. Reference: '.$reference];
        }
    }catch(\WebEngine\Backend\Account\GiftCharacterRequiredException $error){
        // A service reached without the gateway still answers the same way.
        $_SESSION['gift_retry_code']=$giftService->normalize($_POST['gift_code']);
        $_SESSION['gift_flash']=['warning',$error->getMessage()];
    }catch(Throwable $error){
        if($error instanceof DomainException)$_SESSION['gift_flash']=['error',$error->getMessage()];
        else{
            $reference=\WebEngine\Backend\Support\ErrorHandler::report($error,'giftcode','redeem','GIFT_REDEMPTION_FAILED');
            $_SESSION['gift_flash']=['error','Could not redeem the gift. Contact support. Reference: '.$reference];
        }
    }
    $destination=($_POST['return_to']??'')==='myaccount'?'myaccount':'giftcode';
    header('Location: '.__BASE_URL__.'usercp/'.$destination.'/#gift-code',true,303);exit;
}
$giftCharacters=[];$giftHistory=[];
try{$giftOverview=$giftService->overview((string)$_SESSION['username']);$giftCharacters=$giftOverview['characters'];$giftHistory=$giftOverview['history'];}
catch(Throwable $error){message('warning',$giftEscape($error instanceof DomainException?$error->getMessage():'Gift information is temporarily unavailable.'));}
if(empty($_SESSION['gift_request_id']))$_SESSION['gift_request_id']=bin2hex(random_bytes(24));
$giftReturnTo='giftcode';
require __PATH_TEMPLATE_ROOT__.'inc/account/helpers.php';
require __PATH_TEMPLATE_ROOT__.'inc/account/gift-code.php';
if($giftHistory){
    echo '<section class="ma-panel gift-history"><h3>'.$giftEscape($giftText['history']).'</h3><div class="ma-table-scroll"><table class="ma-table"><thead><tr><th>'.$giftEscape($giftText['gift']).'</th><th>'.$giftEscape($giftText['character']).'</th><th>'.$giftEscape($giftText['date']).'</th></tr></thead><tbody>';
    foreach($giftHistory as $entry)echo '<tr><td>'.$giftEscape($entry['title']).'</td><td>'.$giftEscape($entry['character_name']??$giftText['account']).'</td><td>'.$giftEscape($entry['redeemed_at']).' UTC</td></tr>';
    echo '</tbody></table></div></section>';
}
