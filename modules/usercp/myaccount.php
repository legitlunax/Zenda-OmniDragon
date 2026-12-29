<?php
/** Account dashboard controller; all presentation belongs to the active template. */
if(!isLoggedIn()){redirect(1,'login');return;}
if(!mconfig('active'))throw new Exception(lang('error_47',true));
$display=[];
foreach(['show_vip','show_vip_expiry','show_credits','show_online_status','show_account_status','show_last_connection'] as $option)$display[$option]=mconfig($option);
$repository=backend()->config();
$features=['password'=>!empty($repository->xml('usercp.mypassword')['active']),'email'=>!empty($repository->xml('usercp.myemail')['active'])];
foreach(['shop'=>'vipshop','vote'=>'voteshop','support'=>'supporttickets','characters'=>'characterpanel'] as $key=>$config)$features[$key]=!empty($repository->json($config,[])['active']);
require __PATH_TEMPLATE_ROOT__.'inc/account/page-header.php';
echo '<div class="ma-workspace'.(!$features['characters']?' ma-workspace-account-only':'').'">';
if($features['characters']){
    (static function(){require __PATH_TEMPLATE_ROOT__.'inc/account/characters.php';})();
}
$features['giftcode']=!empty($repository->json('giftcode',[])['active']);
$giftCharacters=[];
if($features['giftcode']){
    try{$giftCharacters=backend()->services()->get('commerce.api')->giftCodes()->characters((string)$_SESSION['username']);}catch(Throwable $error){/* Account rewards remain redeemable without a character picker. */}
    if(empty($_SESSION['gift_request_id']))$_SESSION['gift_request_id']=bin2hex(random_bytes(24));
}
try{
    $dashboard=backend()->services()->get('account.dashboard')->read((int)$_SESSION['userid'],(string)$_SESSION['username'],$display,$features,(string)($_SERVER['REMOTE_ADDR']??''));
    require __PATH_TEMPLATE_ROOT__.'inc/account/helpers.php';
    require __PATH_TEMPLATE_ROOT__.'inc/account/dashboard.php';
}catch(Throwable $error){
    if(!($error instanceof DomainException))error_log('Account dashboard: account overview unavailable.');
    message('error',lang('error_12',true));
}
echo '</div></section>';
