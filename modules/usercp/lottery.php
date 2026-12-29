<?php
/** Private POST adapter for the Commerce Core lottery gateway. Account ownership, deadlines and idempotency live behind it. */
if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('lottery');return;}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    try{
        if(!csrf_validate())throw new DomainException('Invalid request token. Reload the page and try again.');
        $lottery=backend()->services()->get('commerce.api')->lottery();$action=$_POST['lottery_action']??null;
        $id=\WebEngine\Backend\Lottery\Rules::integer($_POST['lottery_id']??null,'Lottery or reward ID',1,2147483647);
        if($action==='join'){$lottery->join($id,(string)$_SESSION['username'],(int)$_SESSION['userid']);$text='You joined the lottery. Good luck!';}
        elseif($action==='claim'){
            $character=$_POST['character']??'';if(!is_string($character))throw new DomainException('Select a character.');
            $result=$lottery->claim($id,(string)$_SESSION['username'],(int)$_SESSION['userid'],$character!==''?$character:null);
            $text=$result['claimed']?'Your lottery rewards have been credited.':'These rewards have already been claimed.';
        }else throw new DomainException('Select a valid lottery action.');
        $_SESSION['lottery_flash']=['success',$text];
    }catch(\WebEngine\Backend\Commerce\Api\CommerceCoreException $error){
        // A refusal the service wrote for the player keeps its sentence; an
        // outage is reported and answered with the page's own sentence.
        $sentence=$error->playerMessage();
        if($sentence===null){
            \WebEngine\Backend\Support\ErrorHandler::report($error,'lottery','player-action','LOTTERY_PLAYER_ACTION_FAILED');
            $sentence='Lottery action failed. Your rewards were not claimed. Try again or contact support.';
        }
        $_SESSION['lottery_flash']=['error',$sentence];
    }catch(Throwable $error){
        if(!($error instanceof DomainException))\WebEngine\Backend\Support\ErrorHandler::report($error,'lottery','player-action','LOTTERY_PLAYER_ACTION_FAILED');
        $_SESSION['lottery_flash']=['error',$error instanceof DomainException?$error->getMessage():'Lottery action failed. Your rewards were not claimed. Try again or contact support.'];
    }
}
header('Location: '.__BASE_URL__.'lottery/',true,303);exit;
