<?php
/** Staff support inbox. Ticket operations use the same service as UserCP. */
require_once __DIR__.'/../inc/actions.php';
require_once __DIR__.'/../inc/configuration.php';

$supportAdmins=(array)config('admins',true);
$supportUsername=(string)($_SESSION['username']??'');
$supportCanConfigure=\WebEngine\Backend\Security\AdminPolicy::isOwner($supportAdmins,$supportUsername)
    ||\WebEngine\Backend\Security\AdminPolicy::level($supportAdmins,$supportUsername)>=50;

function supportticketsSaveChanges(): void
{
    global $supportCanConfigure;
    admincp_require_post();
    if(!$supportCanConfigure)throw new DomainException('Administrator access is required to configure support.');
    $cfg=loadConfig('supporttickets');
    if(!is_array($cfg))$cfg=[];
    $cfg['active']=admincfg_bool($_POST['setting_active']??null,'Support status');
    $cfg['module_title']=admincfg_text($_POST['setting_title']??null,'Support title',80);
    $cfg['max_open_tickets']=admincfg_integer($_POST['setting_max_open']??null,'Maximum open tickets',1,100);
    $cfg['reply_min_length']=admincfg_integer($_POST['setting_min_len']??null,'Minimum reply length',1,4000);
    $cfg['reply_max_length']=admincfg_integer($_POST['setting_max_len']??null,'Maximum reply length',$cfg['reply_min_length'],4000);
    $catsRaw=admincfg_text($_POST['setting_categories']??null,'Support categories',4000);
    $cats=[];
    foreach(preg_split('/[\r\n]+/',$catsRaw) as $line){
        $line=trim($line);
        if($line!==''&&!in_array($line,$cats,true))$cats[]=admincfg_text($line,'Category',64);
    }
    if($cats)$cfg['categories']=$cats;
    if(count($cfg['categories']??[])>50)throw new DomainException('Configure up to 50 support categories.');
    backend()->config()->save('supporttickets',$cfg);
    message('success','Support Tickets settings saved.');
}

if(check_value($_POST['submit_changes']??null)){
    try{supportticketsSaveChanges();}
    catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
}

try{$support=backend()->services()->get('legacy.support');}
catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));return;}

try{
    $ticketId=admincfg_integer($_GET['ticket']??'0','Ticket ID',0,2100000000);
    $adminAction=is_string($_GET['action']??null)?$_GET['action']:'list';
    if(!in_array($adminAction,['list','view'],true))$adminAction='list';
    $filter=is_string($_GET['status']??null)&&in_array($_GET['status'],['open','closed'],true)?$_GET['status']:null;
    $doAction=is_string($_GET['do']??null)?$_GET['do']:'';
    $ticketUrl=admincp_base('supporttickets').'&action=view&ticket='.$ticketId;
    if($doAction==='reply'&&check_value($_POST['submit_admin_reply']??null)){
        try{
            admincp_require_post();
            $support->addReply($ticketId,null,$supportUsername,$_POST['reply']??'',true);
            message('success','Reply sent to the user.');
            redirect(2,'admincp/?module=supporttickets&action=view&ticket='.$ticketId,1);
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
        $adminAction='view';
    }
    if($doAction==='setstatus'&&check_value($_POST['submit_status']??null)){
        try{
            admincp_require_post();
            $status=admincfg_choice($_GET['status']??null,'ticket status',['closed','open']);
            $support->setStatus($ticketId,$status);
            message('success','Ticket status updated.');
            redirect(2,'admincp/?module=supporttickets&action=view&ticket='.$ticketId,1);
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
        $adminAction='view';
    }
    if($doAction==='delete'&&check_value($_POST['submit_delete']??null)){
        try{
            admincp_require_post(true);
            $support->deleteTicket($ticketId);
            message('success','Ticket deleted.');
            redirect(2,'admincp/?module=supporttickets',1);
            return;
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
        $adminAction='view';
    }

    $cfg=loadConfig('supporttickets');
    if(!is_array($cfg))throw new RuntimeException('Support ticket settings are unavailable.');
    $ticket=null;$replies=[];$counts=$support->adminCounts();$tickets=[];
    if($adminAction==='view'&&$ticketId>0){
        $ticket=$support->getTicketById($ticketId);
        if(!is_array($ticket))throw new DomainException('Ticket not found.');
        $replies=$support->getTicketReplies($ticketId);
        if(!is_array($replies))$replies=[];
    }else{
        $adminAction='list';
        $tickets=$support->getAllTickets($filter,500);
        if(!is_array($tickets))$tickets=[];
    }
    require __DIR__.'/../inc/support-tickets-view.php';
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
