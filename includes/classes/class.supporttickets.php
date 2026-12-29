<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 *
 * SupportTickets
 * Full support ticket system: users open tickets, reply on them and read
 * them from the usercp; admins can read all tickets, reply, change status
 * (open/closed) and delete tickets.
 *
 * @version 1.0.0
 * @author WebEngine
 */

class SupportTickets {

	private $_config = array();
	private $_dbWeb;

	function __construct($database = null, $configuration = null) {
		// web tables (ticket data) live in the WEBENGINE schema
		try {
			$this->_dbWeb = $database ?? Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
		} catch (Throwable $e) {
			$this->_dbWeb = $database ?? Connection::Database('Me_MuOnline');
		}
		$cfg = $configuration ?? loadConfig('supporttickets');
		if(!is_array($cfg)) throw new Exception('SupportTickets configuration could not be loaded (includes/config/supporttickets.json).');
		$this->_config = $cfg;
	}

	# ============================================================
	# CONFIG HELPERS
	# ============================================================

	public function isActive() {
		return (bool)($this->_config['active'] ?? false);
	}

	public function moduleTitle() {
		return $this->_config['module_title'] ?? 'Support Tickets';
	}

	public function categories() {
		$cats = is_array($this->_config['categories'] ?? null) ? $this->_config['categories'] : array();
		$list = array();
		foreach($cats as $c) {
			$c = trim((string)$c);
			if(check_value($c)) $list[] = $c;
		}
		return count($list) ? $list : array('General');
	}

	public function maxOpenTickets() {
		$m = (int)($this->_config['max_open_tickets'] ?? 5);
		return ($m > 0) ? $m : 5;
	}

	public function replyMinLength() {
		$m = (int)($this->_config['reply_min_length'] ?? 1);
		return ($m > 0) ? $m : 1;
	}

	public function replyMaxLength() {
		$m = (int)($this->_config['reply_max_length'] ?? 4000);
		return ($m > 0) ? $m : 4000;
	}

	public function validCategory($category) {
		return in_array($category, $this->categories(), true);
	}

	/**
	 * whether an account has AdminCP access (admin mask helper)
	 */
	public function isAdminAccount($username) {
		if(!check_value($username)) return false;
		if(!function_exists('canAccessAdminCP')) return false;
		return (bool)canAccessAdminCP($username);
	}

	/**
	 * public display name: admin accounts are masked as "Administrator"
	 * so players never see the admin's real account name.
	 */
	public function displayName($username) {
		return $this->isAdminAccount($username) ? 'Administrator' : (string)$username;
	}

	/**
	 * author of the LAST reply to a ticket:
	 *   null  -> no replies yet
	 *   1     -> last reply was made by the administrator
	 *   0     -> last reply was made by the user
	 */
	public function lastRepliedBy($ticketId) {
		if(!Validator::UnsignedNumber($ticketId)) return null;
		$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 is_admin FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." WHERE ticket_id = :id ORDER BY id DESC", array('id' => (int)$ticketId));
		return is_array($row) ? (int)$row['is_admin'] : null;
	}

	# ============================================================
	# TICKETS (user side)
	# ============================================================

	/**
	 * Normalize account identity for ticket storage: falls back to deterministic integer
	 * when numeric GUID is absent on classic databases (e.g. Kayito97k).
	 */
	public static function normalizeUserId($userid, $username = null) {
		if($userid !== null && Validator::UnsignedNumber($userid) && (int)$userid > 0) {
			return (int)$userid;
		}
		$hasUser = function_exists('check_value') ? check_value($username) : (is_string($username) && trim($username) !== '');
		if($hasUser) {
			return (int)((abs(crc32((string)$username)) % 2000000000) + 1);
		}
		return 0;
	}

	/**
	 * number of open tickets a user currently has
	 */
	public function userOpenTickets($userid, $username = null) {
		$uid = self::normalizeUserId($userid, $username);
		if($uid <= 0 && !check_value($username)) return 0;
		if(check_value($username)) {
			$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 COUNT(*) AS total FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE (user_id = ? OR username = ?) AND status = 'open'", array($uid, (string)$username));
		} else {
			$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 COUNT(*) AS total FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE user_id = ? AND status = 'open'", array($uid));
		}
		return is_array($row) ? (int)$row['total'] : 0;
	}

	/**
	 * creates a support ticket. returns the new ticket id.
	 */
	public function createTicket($userid, $username, $category, $subject, $message) {
		if(!$this->isActive()) throw new Exception('The support ticket system is currently unavailable.');
		if(!check_value($username)) throw new Exception('Invalid account.');
		$uid = self::normalizeUserId($userid, $username);
		if($uid <= 0) throw new Exception('Invalid account.');

		$category = (string)$category;
		if(!$this->validCategory($category)) throw new Exception('Please select a valid category.');

		$subject = trim((string)$subject);
		$message = trim((string)$message);
		if(!check_value($subject)) throw new Exception('Please write a subject.');
		if(mb_strlen($subject) > 200) $subject = mb_substr($subject, 0, 200);
		if(!check_value($message)) throw new Exception('Please write your message.');
		if(mb_strlen($message) < $this->replyMinLength()) throw new Exception('The message is too short.');
		if(mb_strlen($message) > $this->replyMaxLength()) throw new Exception('The message is too long (max '.$this->replyMaxLength().' characters).');

		// limit concurrent open tickets per user
		if($this->userOpenTickets($uid, $username) >= $this->maxOpenTickets()) {
			throw new Exception('You already have the maximum of '.$this->maxOpenTickets().' open tickets. Please wait for an answer or close one of them.');
		}

		$data = array(
			'u' => $uid,
			'un' => $username,
			'cat' => $category,
			'subj' => $subject,
			'msg' => $message,
		);
		$insert = $this->_dbWeb->query(
			"INSERT INTO ".ZendaWeb_SUPPORT_TICKETS." (user_id, username, category, subject, message, status) VALUES (:u, :un, :cat, :subj, :msg, 'open')",
			$data
		);
		// ODBC cursor glitch safety: reconnect once and retry
		if(!$insert) {
			$this->reconnectWeb();
			$insert = $this->_dbWeb->query(
				"INSERT INTO ".ZendaWeb_SUPPORT_TICKETS." (user_id, username, category, subject, message, status) VALUES (:u, :un, :cat, :subj, :msg, 'open')",
				$data
			);
		}
		if(!$insert) {
			$this->_log('ticket_insert_failed', $username.' -> '.$this->_dbWeb->error);
			throw new Exception('The ticket could not be created, please try again.');
		}

		$row = $this->_dbWeb->query_fetch_single(
			"SELECT TOP 1 id FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE user_id = :u ORDER BY id DESC",
			array('u' => $uid)
		);
		$ticketId = is_array($row) ? (int)$row['id'] : 0;
		$this->_log('ticket_created', 'user '.$username.' #'.$ticketId.' '.$subject);
		return $ticketId;
	}

	/**
	 * ticket row scoped to its owner (or null)
	 */
	public function getTicketById($ticketId, $userid = null, $username = null) {
		if(!Validator::UnsignedNumber($ticketId)) return null;
		if($userid !== null || $username !== null) {
			$uid = self::normalizeUserId($userid, $username);
			if(check_value($username)) {
				$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 * FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE id = :id AND (user_id = :u OR username = :un)", array('id' => (int)$ticketId, 'u' => $uid, 'un' => (string)$username));
			} else {
				$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 * FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE id = :id AND user_id = :u", array('id' => (int)$ticketId, 'u' => $uid));
			}
		} else {
			$row = $this->_dbWeb->query_fetch_single("SELECT TOP 1 * FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE id = :id", array('id' => (int)$ticketId));
		}
		return is_array($row) ? $row : null;
	}

	/**
	 * tickets list for a user (latest first)
	 */
	public function getUserTickets($userid, $limit = 50, $username = null) {
		$uid = self::normalizeUserId($userid, $username);
		if($uid <= 0 && !check_value($username)) return array();
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 50;
		if(check_value($username)) {
			$result = $this->_dbWeb->query_fetch(
				"SELECT TOP ".$limit." t.*, "
				. "(SELECT TOP 1 r.is_admin FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." r WHERE r.ticket_id = t.id ORDER BY r.id DESC) AS last_reply_is_admin "
				. "FROM ".ZendaWeb_SUPPORT_TICKETS." t WHERE (t.user_id = :u OR t.username = :un) ORDER BY t.id DESC",
				array('u' => $uid, 'un' => (string)$username)
			);
		} else {
			$result = $this->_dbWeb->query_fetch(
				"SELECT TOP ".$limit." t.*, "
				. "(SELECT TOP 1 r.is_admin FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." r WHERE r.ticket_id = t.id ORDER BY r.id DESC) AS last_reply_is_admin "
				. "FROM ".ZendaWeb_SUPPORT_TICKETS." t WHERE t.user_id = :u ORDER BY t.id DESC",
				array('u' => $uid)
			);
		}
		return is_array($result) ? $result : array();
	}

	/**
	 * replies of a ticket (chronological, for the threaded view)
	 */
	public function getTicketReplies($ticketId) {
		if(!Validator::UnsignedNumber($ticketId)) return array();
		$result = $this->_dbWeb->query_fetch("SELECT * FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." WHERE ticket_id = :id ORDER BY id ASC", array('id' => (int)$ticketId));
		return is_array($result) ? $result : array();
	}

	/**
	 * adds a reply to a ticket (player or admin).
	 * players can only reply to their own tickets; open tickets only.
	 */
	public function addReply($ticketId, $userid, $username, $message, $isAdmin = false) {
		if(!$this->isActive()) throw new Exception('The support ticket system is currently unavailable.');

		$ticket = ($userid !== null && !$isAdmin) ? $this->getTicketById($ticketId, $userid) : $this->getTicketById($ticketId);
		if(!is_array($ticket)) throw new Exception('Ticket not found.');

		if($ticket['status'] !== 'open') throw new Exception('This ticket is closed. You cannot reply to closed tickets.');

		$message = trim((string)$message);
		if(!check_value($message)) throw new Exception('Please write your reply.');
		if(mb_strlen($message) < $this->replyMinLength()) throw new Exception('The reply is too short.');
		if(mb_strlen($message) > $this->replyMaxLength()) throw new Exception('The reply is too long (max '.$this->replyMaxLength().' characters).');

		// NOTE: admin replies store 0 in user_id (the pdo_odbc driver throws
		// HY010 when a literal PHP null is passed to execute()) and a masked
		// "Administrator" username so players never see the admin account
		// name. The is_admin flag is what distinguishes admin replies.
		$replyData = array(
			(int)$ticketId,
			($isAdmin ? 0 : (int)$userid),
			($isAdmin ? 'Administrator' : mb_substr((string)$username, 0, 10)),
			($isAdmin ? 1 : 0),
			$message,
		);
		$insert = $this->_dbWeb->query(
			"INSERT INTO ".ZendaWeb_SUPPORT_TICKET_REPLIES." (ticket_id, user_id, username, is_admin, message) VALUES (?, ?, ?, ?, ?)",
			$replyData
		);
		// ODBC cursor glitch safety: reconnect once and retry
		if(!$insert) {
			$this->reconnectWeb();
			$insert = $this->_dbWeb->query(
				"INSERT INTO ".ZendaWeb_SUPPORT_TICKET_REPLIES." (ticket_id, user_id, username, is_admin, message) VALUES (?, ?, ?, ?, ?)",
				$replyData
			);
		}
		if(!$insert) {
			$this->_log('reply_insert_failed', '#'.$ticketId.' -> '.$this->_dbWeb->error);
			throw new Exception('The reply could not be saved, please try again.');
		}

		// bump ticket activity
		$this->_dbWeb->query(
			"UPDATE ".ZendaWeb_SUPPORT_TICKETS." SET updated_at = GETDATE() WHERE id = ?",
			array((int)$ticketId)
		);
		$this->_log('reply_added', '#'.$ticketId.' by '.($isAdmin ? '[Admin] ' : '').$username);
		return true;
	}

	# ============================================================
	# ADMIN
	# ============================================================

	/**
	 * all tickets with reply counts and last activity (admin panel)
	 */
	public function getAllTickets($status = null, $limit = 300) {
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 300;
		$statusFilter = '';
		$params = array();
		if(check_value($status) && in_array($status, array('open', 'closed'), true)) {
			// strictly whitelisted status: safe to inline as a literal
			// (also avoids pdo_odbc placeholder quirks with this subquery shape)
			$statusFilter = " WHERE t.status = '".$status."'";
		}
		$result = $this->_dbWeb->query_fetch(
			"SELECT TOP ".$limit." t.*, "
			. "(SELECT COUNT(*) FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." r WHERE r.ticket_id = t.id) AS reply_count, "
			. "(SELECT TOP 1 r2.is_admin FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." r2 WHERE r2.ticket_id = t.id ORDER BY r2.id DESC) AS last_reply_is_admin "
			. "FROM ".ZendaWeb_SUPPORT_TICKETS." t".$statusFilter." ORDER BY t.updated_at DESC",
			$params
		);
		return is_array($result) ? $result : array();
	}

	/**
	 * counts per status (admin overview)
	 */
	public function adminCounts() {
		$row = $this->_dbWeb->query_fetch_single("SELECT SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_count, SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_count, COUNT(*) AS total FROM ".ZendaWeb_SUPPORT_TICKETS);
		return is_array($row) ? $row : array('open_count' => 0, 'closed_count' => 0, 'total' => 0);
	}

	/**
	 * changes ticket status ('open' or 'closed')
	 */
	public function setStatus($ticketId, $status) {
		if(!in_array($status, array('open', 'closed'), true)) throw new Exception('Invalid status.');
		$ticket = $this->getTicketById($ticketId);
		if(!is_array($ticket)) throw new Exception('Ticket not found.');

		$upd = $this->_dbWeb->query(
			"UPDATE ".ZendaWeb_SUPPORT_TICKETS." SET status = :st, updated_at = GETDATE() WHERE id = :id",
			array('id' => (int)$ticketId, 'st' => $status)
		);
		if(!$upd) throw new Exception('Could not update the ticket status.');
		$this->_log('status_change', '#'.$ticketId.' -> '.$status);
		return true;
	}

	/**
	 * deletes a ticket and its replies
	 */
	public function deleteTicket($ticketId) {
		$ticket = $this->getTicketById($ticketId);
		if(!is_array($ticket)) throw new Exception('Ticket not found.');

		$this->_dbWeb->query("DELETE FROM ".ZendaWeb_SUPPORT_TICKET_REPLIES." WHERE ticket_id = :id", array('id' => (int)$ticketId));
		$del = $this->_dbWeb->query("DELETE FROM ".ZendaWeb_SUPPORT_TICKETS." WHERE id = :id", array('id' => (int)$ticketId));
		if(!$del) throw new Exception('Could not delete the ticket.');
		$this->_log('ticket_deleted', '#'.$ticketId.' by '.$ticket['username']);
		return true;
	}

	# ============================================================
	# PRIVATE
	# ============================================================

	/**
	 * replaces the web DB connection with a fresh one.
	 * works around transient pdo_odbc cursor-state glitches (HY010).
	 */
	public function reconnectWeb() {
		try {
			$this->_dbWeb = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
		} catch (Throwable $e) {
			$this->_dbWeb = Connection::Database('Me_MuOnline');
		}
	}

	private function _log($type, $message) {
		$line = '['.date('Y-m-d H:i:s').'] ['.strtoupper($type).'] '.$message."\n";
		@file_put_contents(__PATH_LOGS__.'supporttickets.log', $line, FILE_APPEND);
	}
}
