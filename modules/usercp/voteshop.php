<?php
/**
 * Community Rewards controller.
 *
 * Voting, points, redemptions, social sharing and the Discord link are one
 * screen, so they are one gateway call. Rules stay in the services; this module
 * only submits actions and hands plain data to the active template.
 */
if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('voteshop');return;}
$requestedVoteTab=$_GET['tab']??'voting';
$voteTab=is_string($requestedVoteTab)&&in_array($requestedVoteTab,['voting','sharing','exchanging','discord'],true)?$requestedVoteTab:'voting';
try {
    $api=backend()->services()->get('commerce.api');
    $rewards=$api->rewards();
    if(!$rewards->isActive())throw new Exception('Community Rewards is currently unavailable, please try again later.');
    if(isset($_SESSION['discord_link_notice'])) {
        $notice=$_SESSION['discord_link_notice'];unset($_SESSION['discord_link_notice']);$voteTab='discord';
        if(is_array($notice)&&is_string($notice['message']??null))message(($notice['type']??'')==='success'?'success':'error',htmlspecialchars($notice['message'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
    }
    if(isset($_POST['submit_discord_link'])) {
        $voteTab='discord';
        try {
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!csrf_validate())throw new DomainException('Invalid request token. Reload this page and try again.');
            if(($_POST['confirm_permanent']??null)!=='1')throw new DomainException('Confirm that the Discord link is permanent and visible on your character profiles.');
            backend()->services()->get('rate_limiter')->consume('discord-start:'.(int)$_SESSION['userid'],10,600);
            $authorization=backend()->services()->get('discord.flow')->begin((int)$_SESSION['userid'],$_SESSION['username']);
            header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('Location: '.$authorization,true,303);exit;
        } catch(Throwable $error) {
            if($error instanceof DomainException)message('error',htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
            else {message('error','Discord linking is temporarily unavailable. Please try again.');try{backend()->logger()->error(bin2hex(random_bytes(8)),$error);}catch(Throwable $ignored){}}
        }
    }
    if(isset($_POST['submit_social'])){
        $voteTab='sharing';
        try{
            if(!csrf_validate())throw new Exception('Invalid request token, please try again.');
            $campaign=is_string($_POST['campaign']??null)?$_POST['campaign']:'';
            $platform=is_string($_POST['platform']??null)?$_POST['platform']:'';
            $socialResult=$rewards->share((int)$_SESSION['userid'],(string)$_SESSION['username'],$campaign,$platform,($_POST['shared']??null)==='1');
            $_SESSION['social_share_reward']=$socialResult['awarded'];
            header('Location: '.__BASE_URL__.'usercp/voteshop/?tab=sharing#commerce-social-shares',true,303);exit;
        }catch(Exception $ex){message('error',$ex->getMessage());}
    }
    if(check_value($_POST['submit_vote']??null)){
        $voteTab='voting';
        try {
            if(!csrf_validate())throw new Exception('Invalid request token, please try again.');
            $siteId=(int)($_POST['vote_site']??0);
            $rewards->registerVote((int)$_SESSION['userid'],(string)$_SESSION['username'],$siteId,isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:null);
            $site=$rewards->findVoteSite($siteId);
            if(is_array($site)&&check_value($site['url']))redirect(3,$site['url']);
            redirect(1,'usercp/voteshop/?tab=voting');
        }catch(Exception $ex){message('error',$ex->getMessage());}
    }
    if(check_value($_POST['submit_redeem']??null)){
        $voteTab='exchanging';
        try {
            if(!csrf_validate())throw new Exception('Invalid request token, please try again.');
            $rewards->redeem((int)$_SESSION['userid'],(string)$_SESSION['username'],(string)($_POST['product']??''),$_POST['vip_days']??null,(int)($_POST['quantity']??1));
            message('success','Reward redeemed! It has been credited to your account.');redirect(2,'usercp/voteshop/?tab=exchanging',2);
        }catch(Exception $ex){message('error',$ex->getMessage());}
    }
    // Money and currency labels are gateway answers, not template lookups.
    $commercePrice=static function($price,$currency=null)use($rewards){return $rewards->formatPrice($price,$currency);};
    $commerceCurrencyTitle=static function($reference)use($rewards){return $rewards->currencyTitle($reference);};
    $commerceVipDiscount=static function($days)use($rewards){return $rewards->vipDiscountPercent($days);};
    $commerceCoinsDiscount=static function($multiplier)use($rewards){return $rewards->coinsDiscountPercent($multiplier);};
    $shopSymbol=$rewards->currencySymbol();
    $shopCurrency=$rewards->shopCurrency();
    require __PATH_TEMPLATE_ROOT__.'inc/commerce/helpers.php';
    $view=$rewards->state((int)$_SESSION['userid'],(string)$_SESSION['username'],(string)($_SESSION['language_display']??'en'));
    $shopMode='vote';$shopTitle=$view['title'];
    $pointsName=$view['points_name'];$pointsBalance=$view['points'];$pointsReference=$view['points_reference']??'';
    $myVipStatus=$view['vip'];$myBalances=$view['balances'];
    $myCurrencyLabels=$rewards->currencyLabels();$myCurrencyCodes=$rewards->currencyCodes();
    $voteSites=$view['sites'];
    $catalogGroups=$view['groups'];
    $vips=$catalogGroups['vip']??[];$coins=$catalogGroups['coins']??[];
    $durationsList=$view['durations'];$maxMult=$view['coin_max_multiplier'];$defaultDays=$view['default_days'];
    $votesLog=$view['votes'];$redemptions=$view['redemptions'];
    $shopClient=['mode'=>'vote','balance'=>(int)$pointsBalance,'pointsName'=>$pointsName,'copy'=>$commerceCopy];
    $socialView=is_array($view['social']??null)?$view['social']:['enabled'=>false,'posts'=>[],'history'=>[],'unavailable'=>true];
    $socialAwarded=$_SESSION['social_share_reward']??0;unset($_SESSION['social_share_reward']);
    if($socialAwarded===true)$socialAwarded=\WebEngine\Backend\SocialSharing\Campaigns::DEFAULT_REWARD_POINTS;
    if(!is_int($socialAwarded)||$socialAwarded<1)$socialAwarded=0;
    $discordView=is_array($view['discord']??null)?$view['discord']:['enabled'=>false,'configured'=>false,'linked'=>false,'reward_points'=>50,'unavailable'=>true];
    require __PATH_TEMPLATE_ROOT__.'inc/commerce/vote.php';
}catch(Exception $ex){message('error',$ex->getMessage());}