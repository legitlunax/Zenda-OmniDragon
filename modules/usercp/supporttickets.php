<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 *
 * SupportTickets - usercp module
 * Users create tickets, read them and reply in the same thread.
 * Admins (AdminCP accounts) additionally get the full administration panel
 * right here: all tickets, reply, status change and delete, with their
 * account name masked as "Administrator".
 *
 * @version 1.0.0
 * @author WebEngine
 */

if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('supporttickets');return;}

$supportRedirect = function($path, $notice) {
	$_SESSION['supporttickets_flash'] = $notice;
	header('Location: '.__BASE_URL__.$path, true, 303);
	exit;
};
echo '<div id="supporttickets-panel" tabindex="-1" data-base="'.htmlspecialchars(__BASE_URL__.'usercp/supporttickets', ENT_QUOTES, 'UTF-8').'">';
if(isset($_SESSION['supporttickets_flash'])) {
	message('success', htmlspecialchars($_SESSION['supporttickets_flash'], ENT_QUOTES, 'UTF-8'));
	unset($_SESSION['supporttickets_flash']);
}

try {
	$support = function_exists('backend') ? backend()->services()->get('legacy.support') : new SupportTickets();

	if(!$support->isActive()) throw new Exception('The support ticket system is currently unavailable, please try again later.');

	# ---------------- identity + actions ----------------
	$isAdminMode = $support->isAdminAccount($_SESSION['username']);
	$action = check_value($_GET['action'] ?? null) ? $_GET['action'] : 'list';
	if(!in_array($action, array('list', 'view', 'new', 'manage'), true)) $action = 'list';
	$ticketId = (int)($_GET['ticket'] ?? $_POST['ticket'] ?? 0);
	$filter = check_value($_GET['status'] ?? null) && in_array($_GET['status'], array('open', 'closed'), true) ? $_GET['status'] : null;

	# create ticket (users)
	if(check_value($_POST['submit_ticket'] ?? null)) {
		try {
			if(!csrf_validate()) throw new Exception('Invalid request token, please try again.');
			$support->createTicket(
				$_SESSION['userid'],
				$_SESSION['username'],
				$_POST['category'] ?? '',
				$_POST['subject'] ?? '',
				$_POST['message'] ?? ''
			);
			$supportRedirect('usercp/supporttickets', 'Your support ticket has been created. You will receive an answer here.');
		} catch(Exception $ex) {
			message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			$action = 'new';
		}
	}

	# user reply (only own tickets)
	if(check_value($_POST['submit_reply'] ?? null)) {
		try {
			if(!csrf_validate()) throw new Exception('Invalid request token, please try again.');
			$support->addReply($ticketId, $_SESSION['userid'], $_SESSION['username'], $_POST['reply'] ?? '', false);
			$supportRedirect('usercp/supporttickets/action/view/ticket/'.$ticketId.'/', 'Your reply has been sent.');
		} catch(Exception $ex) {
			message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			$action = 'view';
		}
	}

	# ---------------- admin actions (usercp administration) ----------------
	if($isAdminMode) {
		# admin reply (name masked to Administrator in addReply)
		if(check_value($_POST['submit_admin_reply'] ?? null)) {
			try {
				if(!csrf_validate()) throw new Exception('Invalid request token, please try again.');
				$support->addReply($ticketId, null, $_SESSION['username'], $_POST['reply'] ?? '', true);
				$supportRedirect('usercp/supporttickets/action/manage/ticket/'.$ticketId.'/', 'Reply sent to the user.');
			} catch(Exception $ex) {
				message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
				$action = 'manage';
			}
		}

		# status change (open / closed)
		if(check_value($_POST['submit_admin_status'] ?? null) && check_value($_POST['admin_status'] ?? null)) {
			try {
				if(!csrf_validate()) throw new Exception('Invalid request token, please try again.');
				$support->setStatus($ticketId, ($_POST['admin_status'] === 'closed' ? 'closed' : 'open'));
				$supportRedirect('usercp/supporttickets/action/manage/ticket/'.$ticketId.'/', 'Ticket status updated.');
			} catch(Exception $ex) {
				message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
				$action = 'manage';
			}
		}

		# delete ticket
		if(check_value($_POST['submit_admin_delete'] ?? null)) {
			try {
				if(!csrf_validate()) throw new Exception('Invalid request token, please try again.');
				$support->deleteTicket($ticketId);
				$supportRedirect('usercp/supporttickets?m=admin', 'Ticket deleted.');
			} catch(Exception $ex) {
				message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			}
		}
	}

    // Keep account ownership and data access in the controller; templates own presentation.
    if($action==='manage'&&!$isAdminMode)$action='list';
    $stInbox=$isAdminMode&&($_GET['m']??null)==='admin'?'team':'mine';
    $tickets=[];$allTickets=[];$ticket=null;$replies=[];$counts=[];
    $openCount=$support->userOpenTickets($_SESSION['userid']);
    $maxOpen=$support->maxOpenTickets();
    $myFilter=is_string($_GET['my_status']??null)&&in_array($_GET['my_status'],['open','closed'],true)?$_GET['my_status']:null;
    if($action==='list'){
        if($stInbox==='team'){
            $counts=$support->adminCounts();$allTickets=$support->getAllTickets($filter,500);if(!is_array($allTickets))$allTickets=[];
        }else{
            $tickets=$support->getUserTickets($_SESSION['userid']??0,50,$_SESSION['username']??null);if(!is_array($tickets))$tickets=[];
        }
    }elseif($action==='view'||$action==='manage'){
        $ticket=$action==='manage'?$support->getTicketById($ticketId):$support->getTicketById($ticketId,$_SESSION['userid']??0,$_SESSION['username']??null);
        if(!is_array($ticket))throw new Exception('Ticket not found.');
        $replies=$support->getTicketReplies($ticketId);if(!is_array($replies))$replies=[];
    }
    require __PATH_TEMPLATE_ROOT__.'inc/supporttickets/page.php';
} catch(Exception $ex) {
    message('error', htmlspecialchars($ex->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
}
echo '</div>';
