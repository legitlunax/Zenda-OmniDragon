<?php
if(!defined('access')||access!=='api'){http_response_code(404);exit;}
if(\WebEngine\Backend\Support\RequestContext::current()===null)\WebEngine\Backend\Support\RequestContext::start('discord','callback');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
if(!isLoggedIn()) {
    unset($_SESSION[\WebEngine\Backend\Discord\LinkFlow::SESSION_KEY]);
    header('Location: '.__BASE_URL__.'login/',true,303);exit;
}
try {
    if(empty(backend()->config()->json('voteshop')['active']))throw new DomainException('Community Rewards is unavailable.');
    backend()->services()->get('rate_limiter')->consume('discord-callback:'.(int)$_SESSION['userid'],20,600);
    $result=backend()->services()->get('discord.flow')->complete((int)$_SESSION['userid'],$_SESSION['username'],$_GET);
    $amount=(int)($result['awarded']??0);
    $currency=(string)($result['awarded_currency_name']??$result['currency_name']??'Points');
    $_SESSION['discord_link_notice']=['type'=>'success','message'=>'Discord linked permanently.'.($amount>0?' '.$amount.' '.$currency.' added to your Community Rewards balance.':'')];
    try { backend()->logger()->audit('discord.link',$_SESSION['username'],'discord',['awarded'=>$amount]); } catch(Throwable $ignored) { }
} catch(DomainException $error) {
    $_SESSION['discord_link_notice']=['type'=>'error','message'=>$error->getMessage()];
} catch(Throwable $error) {
    try { backend()->logger()->error(\WebEngine\Backend\Support\RequestContext::current()->id(),$error,['module'=>'discord','operation'=>'callback','error_id'=>'DISCORD_LINK_FAILED']); } catch(Throwable $ignored) { }
    $_SESSION['discord_link_notice']=['type'=>'error','message'=>'Discord linking could not complete. Please try again.'];
}
header('Location: '.__BASE_URL__.'usercp/voteshop/?tab=discord',true,303);exit;
