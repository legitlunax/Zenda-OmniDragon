<?php
if(!defined('access')||access!=='admincp')exit;
require_once dirname(__DIR__).'/inc/module-config.php';
use WebEngine\Backend\Lottery\Rules;
use WebEngine\Backend\Security\AdminPolicy;
$lotteryAdmin=backend()->services()->get('account.lottery');
$lotteryPage=1;$lotteryHistoryPage=1;$lotteryEdit=null;$lotteryHistory=null;$lotteryCatalog=['rows'=>[],'total'=>0];$lotteryError=null;$lotteryEditorLocked=false;
try{
    if(!$lotteryAdmin->installed())throw new DomainException('Lottery tables are not installed. Run php dev/sql/install-lottery.php --apply from the website root.');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        if(!csrf_validate())throw new DomainException('Invalid request token. Reload this page and try again.');
        admincp_require_post();
        if(!AdminPolicy::allows((array)config('admins',true),(string)$_SESSION['username'],'lottery','POST'))throw new DomainException('Your role cannot manage lotteries.');
        $action=$_POST['lottery_action']??null;$staff=(string)$_SESSION['username'];$destination=admincp_base('lottery');
        if($action==='save'){
            $id=($_POST['id']??'')===''?null:Rules::integer($_POST['id'],'Lottery ID',1,2147483647);
            $input=$_POST;$input['prizes']=[];
            foreach((array)($_POST['prizes']??[]) as $prize){
                if(!is_array($prize))throw new DomainException('Invalid prize input.');$rewards=[];
                foreach((array)($prize['rewards']??[]) as $reward){
                    if(!is_array($reward))throw new DomainException('Invalid reward input.');$kind=$reward['kind']??null;
                    if($kind==='vip')$rewards[]=['type'=>'vip','level'=>$reward['level']??null,'days'=>$reward['days']??null];
                    else $rewards[]=['type'=>'currency','reference'=>$kind,'amount'=>$reward['amount']??null];
                }
                $input['prizes'][]=['label'=>$prize['label']??'','winners'=>$prize['winners']??null,'rewards'=>$rewards];
            }
            $saved=$lotteryAdmin->save($id,$staff,$input);$notice='Lottery saved.';$destination.='&edit='.$saved;
        }elseif($action==='status'){
            $id=Rules::integer($_POST['id']??null,'Lottery ID',1,2147483647);$enabled=Rules::integer($_POST['enabled']??null,'Status',0,1);
            $lotteryAdmin->setEnabled($id,$staff,(bool)$enabled);$notice='Lottery availability updated.';
        }elseif($action==='end'){
            if(($_POST['admin_confirm']??null)!=='1')throw new DomainException('Confirm this action before submitting.');
            admincp_require_post(true);$id=Rules::integer($_POST['id']??null,'Lottery ID',1,2147483647);
            $count=$lotteryAdmin->end($id,$staff);$notice='Lottery ended. '.$count.' winners selected.';$destination.='&history='.$id;
        }elseif($action==='delete'){
            if(($_POST['admin_confirm']??null)!=='1')throw new DomainException('Confirm this action before submitting.');
            admincp_require_post(true);$id=Rules::integer($_POST['id']??null,'Lottery ID',1,2147483647);
            $lotteryAdmin->delete($id,$staff);$notice='Lottery removed. History and existing winners are retained.';
        }elseif($action==='message'){
            $id=Rules::integer($_POST['id']??null,'Lottery ID',1,2147483647);$award=Rules::integer($_POST['award_id']??null,'Award ID',1,2147483647);
            $account=$_POST['account_id']??null;if(!is_string($account))throw new DomainException('Invalid winner.');
            $lotteryAdmin->setWinnerMessage($id,$award,$account,$staff,Rules::text($_POST['message']??'','Message',2000));$notice='Personal winner message saved.';$destination.='&history='.$id;
        }elseif($action==='module_status'){
            $active=Rules::integer($_POST['active']??null,'Module status',0,1);backend()->config()->save('lottery',['active'=>(bool)$active]);$notice='Participation availability saved. Existing prizes remain claimable.';
        }else throw new DomainException('Select a valid lottery action.');
        $_SESSION['lottery_admin_flash']=$notice;header('Location: '.$destination,true,303);exit;
    }
    $lotteryPage=Rules::integer($_GET['lottery_page']??1,'Page',1,100000);$lotteryHistoryPage=Rules::integer($_GET['history_page']??1,'History page',1,100000);
    $lotteryCatalog=$lotteryAdmin->catalog($lotteryPage);
    if(isset($_GET['edit'])){$lotteryEdit=$lotteryAdmin->find(Rules::integer($_GET['edit'],'Lottery ID',1,2147483647));if(!$lotteryEdit)throw new DomainException('Lottery not found.');}
    if($lotteryEdit)$lotteryEditorLocked=(bool)$lotteryAdmin->history((int)$lotteryEdit['id'])['entries'];
    if(isset($_GET['history'])){
        $id=Rules::integer($_GET['history'],'Lottery ID',1,2147483647);$lotteryHistoryLottery=$lotteryAdmin->find($id);if(!$lotteryHistoryLottery)throw new DomainException('Lottery not found.');
        $lotteryHistory=$lotteryAdmin->history($id,$lotteryHistoryPage);
    }
    $lotteryCurrencies=$lotteryAdmin->choices();$lotteryVips=$lotteryAdmin->vipChoices();
}catch(Throwable $error){
    if(!($error instanceof DomainException))\WebEngine\Backend\Support\ErrorHandler::report($error,'lottery','admin-action','LOTTERY_ADMIN_FAILED');
    $lotteryError=$error instanceof DomainException?$error->getMessage():'Lottery management is temporarily unavailable.';
}
require dirname(__DIR__).'/inc/lottery.php';
