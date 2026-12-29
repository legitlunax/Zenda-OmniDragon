<?php
/** Standalone lottery page; eligibility, claims and draws remain gateway-owned. */
if(!defined('access') or !access) die();
if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('lottery');return;}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    require __DIR__.'/usercp/lottery.php';
    return;
}
$lotteryView=['lotteries'=>[],'awards'=>[],'visible'=>false,'now'=>time()];
$lotteryCharacters=[];
$lotteryUnavailable=false;
try{
    $lotteryService=backend()->services()->get('commerce.api')->lottery();
    $lotteryView=array_replace($lotteryView,$lotteryService->view((string)$_SESSION['username'],(int)$_SESSION['userid']));
    foreach($lotteryView['awards'] as $lotteryAward)foreach($lotteryAward['rewards'] as $lotteryReward){
        if(($lotteryReward['owner_type']??null)==='character'&&$lotteryAward['claimed_at']===null&&empty($lotteryAward['expired'])){
            $lotteryCharacters=$lotteryService->characters((string)$_SESSION['username']);
            break 2;
        }
    }
}catch(Throwable $error){
    \WebEngine\Backend\Support\ErrorHandler::report($error,'lottery','player-view','LOTTERY_VIEW_UNAVAILABLE');
    $lotteryUnavailable=true;
}
require __PATH_TEMPLATE_ROOT__.'inc/lottery.php';