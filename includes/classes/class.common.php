<?php
require_once __DIR__.'/../backend/autoload.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class common {
	# PHP 8.2 no longer allows undeclared properties; these were created dynamically.
	public $muonline;
	public $memuonline;
	public $zendaweb;
	
	protected $_md5Enabled;
	protected $_passwordCodec;
	protected $_serverFiles = 'igcn';
	protected $_debug = false;
	
	protected $_blockedIpCache = 'blocked_ip.cache';
	
	function __construct() {
		
		// Databases are opened on first use. A request that reads one of them
		// no longer pays for the login of the others.
		unset($this->muonline, $this->memuonline, $this->zendaweb);
		
		// configs
		$this->_serverFiles = config('server_files',true);
		$this->_md5Enabled = config('SQL_ENABLE_MD5',true);
		$this->_passwordCodec = \WebEngine\Backend\Game\PasswordCodec::fromConfig(array(
			'SQL_ENABLE_MD5' => $this->_md5Enabled,
			'SQL_PASSWORD_ENCRYPTION' => config('SQL_PASSWORD_ENCRYPTION',true),
			'SQL_SHA256_SALT' => config('SQL_SHA256_SALT',true) ?? ''
		));
		$this->_debug = config('error_reporting',true);
	}
	
	/**
	 * Deferred database handles keep the previous fail-fast behavior: the
	 * connection is still opened by the same call, and an unreachable database
	 * still raises the same error, only when the handle is first used.
	 */
	public function __get($name) {
		switch($name) {
			case 'muonline':
				return $this->muonline = Connection::Database('MuOnline');
			case 'memuonline':
				return $this->memuonline = Connection::Database('Me_MuOnline');
			case 'zendaweb':
				$use3 = config('SQL_USE_3_DB', true) || config('SQL_USE_WEB_DB', true);
				if(!$use3) return $this->zendaweb = $this->memuonline;
				$handle = Connection::Database('ZendaWeb');
				return $this->zendaweb = $handle ?? $this->memuonline;
		}
		throw new OutOfRangeException('Undefined property: '.$name);
	}
	
	public function __isset($name) {
		return in_array($name, array('muonline','memuonline','zendaweb'), true);
	}

	/**
	 * The identifier of one mapping constant, from the authority in force.
	 *
	 * The member table is one authority over the account, so its identifiers
	 * are resolved here: an activated draft owns them and refuses one it did
	 * not review, and a legacy installation keeps its profile identifiers.
	 */
	protected function _reviewed(string $constant, string $fallback): string {
		return \WebEngine\Backend\Game\Schema::reviewed($constant, $fallback);
	}

	public function emailExists($email) {
		if(!Validator::Email($email)) return;
		// The email column belongs to the authority in force. A deployment
		// that does not have one cannot answer whether an account owns an
		// address, so the question is refused instead of answered with a
		// guess that could let two accounts share an address.
		$table = $this->_reviewed('_TBL_MI_', 'MEMB_INFO');
		$emailColumn = $this->_reviewed('_CLMN_EMAIL_', 'mail_addr');
		$result = $this->memuonline->query_fetch_single("SELECT * FROM ".$table." WHERE ".$emailColumn." = ?", array($email));
		if(is_array($result)) return true;
		return;
	}

    /** Query ownership is shared with native login; retain legacy validation and lazy connection policy. */
    private function credentialQueries(): \WebEngine\Backend\Account\CredentialQueries
    {
        return new \WebEngine\Backend\Account\CredentialQueries(
            function () { return $this->memuonline; }, $this->_passwordCodec,
            function (string $key, string $fallback): string { return $this->_reviewed($key, $fallback); });
    }
    public function userExists($username) {
        if(!Validator::UsernameLength($username)) return;
        if(!Validator::AlphaNumeric($username)) return;
        return $this->credentialQueries()->userExists($username);
    }
    public function validateUser($username,$password) {
        if(!Validator::UsernameLength($username)) return;
        if(!Validator::AlphaNumeric($username)) return;
        if(!Validator::PasswordLength($password)) return;
        return $this->credentialQueries()->validateUser($username,$password,
            \WebEngine\Backend\Game\Features::supports('case_sensitive_password',false),
            \WebEngine\Backend\Game\KayitoAccountIdentity::enabled());
    }
    public function retrieveUserID($username) {
        if(!Validator::UsernameLength($username)) return;
        if(!Validator::AlphaNumeric($username)) return;
        return $this->credentialQueries()->retrieveUserID($username, \WebEngine\Backend\Game\KayitoAccountIdentity::enabled());
    }

	public function retrieveUserIDbyEmail($email) {
		if(!$this->emailExists($email)) return;
		$websiteIdentity=\WebEngine\Backend\Game\KayitoAccountIdentity::enabled();
		$table = $this->_reviewed('_TBL_MI_', 'MEMB_INFO');
		$usernameColumn = $this->_reviewed('_CLMN_USERNM_', 'memb___id');
		$memberIdColumn = $this->_reviewed('_CLMN_MEMBID_', 'memb_guid');
		$emailColumn = $this->_reviewed('_CLMN_EMAIL_', 'mail_addr');
		$result = $this->memuonline->query_fetch_single("SELECT ".$memberIdColumn.($websiteIdentity ? ", ".$usernameColumn : "")." FROM ".$table." WHERE ".$emailColumn." = ?", array($email));
		if(is_array($result)) {
			if(!isset($result[$memberIdColumn]) && $websiteIdentity) return \WebEngine\Backend\Game\KayitoAccountIdentity::ensure($this->memuonline,(string)$result[$usernameColumn]);
			return $result[$memberIdColumn];
		}
		return;
	}

    public function accountInformation($id) {
        if(!Validator::Number($id)) return;
        return $this->credentialQueries()->accountInformation($id);
    }

	public function accountMembStat($username) {
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		// The status row belongs to the authority in force: an activated draft
		// owns the table and the column that links a row to an account, and a
		// legacy installation keeps its profile identifiers.
		$table = \WebEngine\Backend\Game\Schema::reviewedId('_TBL_MS_', 'MEMB_STAT');
		$account = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_MS_MEMBID_', 'memb___id');
		$result = $this->memuonline->query_fetch_single("SELECT * FROM ".$table." WHERE ".$account." = ?", array($username));
		if(is_array($result)) return $result;
		return;
	}

	public function accountOnline($username) {
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		// The offline proof of an account must be answerable. If the
		// authority in force does not review the column that links a status
		// row to an account, the account cannot be proven offline, so the
		// proof stops with a refusal instead of reporting an offline
		// account that was never observed.
		$table = \WebEngine\Backend\Game\Schema::reviewedId('_TBL_MS_', 'MEMB_STAT');
		$connectStat = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_CONNSTAT_', 'ConnectStat');
		$account = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_MS_MEMBID_', 'memb___id');
		$result = $this->memuonline->query_fetch_single("SELECT ".$connectStat." FROM ".$table." WHERE ".$account." = ? AND ".$connectStat." = ?", array($username, 1));
		if(is_array($result)) return true;
		return;
	}

	public function changePassword($id,$username,$new_password) {
		if(!Validator::UnsignedNumber($id)) return;
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		if(!Validator::PasswordLength($new_password)) return;
		
		$table = $this->_reviewed('_TBL_MI_', 'MEMB_INFO');
		$usernameColumn = $this->_reviewed('_CLMN_USERNM_', 'memb___id');
		$memberIdColumn = $this->_reviewed('_CLMN_MEMBID_', 'memb_guid');
		$passwordColumn = $this->_reviewed('_CLMN_PASSWD_', 'memb__pwd');
		$accounts = $this->memuonline->query_fetch("SELECT TOP 2 ".$memberIdColumn.", ".$usernameColumn." FROM ".$table." WHERE ".$usernameColumn." = ?", array($username));
		if(!is_array($accounts) || count($accounts) !== 1 || (string)($accounts[0][$memberIdColumn] ?? '') !== (string)$id) return;
		$canonicalUsername = (string)$accounts[0][$usernameColumn];
		$encoded = $this->_passwordCodec->sqlValue((string)$new_password, $canonicalUsername);
		$data = array_merge($encoded['params'], array($id, $canonicalUsername));
		$nativeBytes = \WebEngine\Backend\Game\Features::supports('case_sensitive_password',false);
		$passwordValue = $nativeBytes && $encoded['sql']==='?' ? 'CAST(? AS varchar(8000))' : $encoded['sql'];
		$query = "UPDATE ".$table." SET ".$passwordColumn." = ".$passwordValue." WHERE ".$memberIdColumn." = ".($nativeBytes?'CAST(CAST(? AS varchar(20)) AS int)':'?')." AND ".$usernameColumn." = ".($nativeBytes?'CAST(? AS varchar(10))':'?');

		$result = $this->memuonline->query($query, $data);
		if($result) return true;
		return;
	}

	public function addPasswordChangeRequest($userid,$new_password,$auth_code) {
		if(!check_value($userid)) return;
		if(!check_value($new_password)) return;
		if(!check_value($auth_code)) return;
		if(!Validator::PasswordLength($new_password)) return;
		
		$data = array(
			$userid,
			Encode($new_password),
			$auth_code,
			time()
		);
		
		$query = "INSERT INTO ".ZendaWeb_PASSCHANGE_REQUEST." (user_id,new_password,auth_code,request_date) VALUES (?, ?, ?, ?)";
		$result = $this->memuonline->query($query, $data);
		if($result) return true;
		return;
	}

	public function hasActivePasswordChangeRequest($userid) {
		if(!check_value($userid)) return;
		
		$result = $this->zendaweb->query_fetch_single("SELECT * FROM ".ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($userid));
		if(!is_array($result)) return;
		
		$configs = loadConfigurations('usercp.mypassword');
		if(!is_array($configs)) return;
		
		$request_timeout = $configs['change_password_request_timeout'] * 3600;
		$request_date = $result['request_date'] + $request_timeout;
		if(time() < $request_date) return true;
		
		$this->removePasswordChangeRequest($userid);
		return;
	}

	public function removePasswordChangeRequest($userid) {
		$result = $this->zendaweb->query("DELETE FROM ".ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($userid));
		if($result) return true;
		return;
	}

	public function generatePasswordChangeVerificationURL($user_id,$auth_code) {
		$build_url = __BASE_URL__;
		$build_url .= 'verifyemail/';
		$build_url .= '?op='; // operation
		$build_url .= Encode_id(1);
		$build_url .= '&uid=';
		$build_url .= Encode_id($user_id);
		$build_url .= '&ac=';
		$build_url .= Encode_id($auth_code);
		return $build_url;
	}

	public function blockAccount($userid) {
		if(!check_value($userid)) return;
		if(!Validator::UnsignedNumber($userid)) return;
		// The block code belongs to the authority in force. A deployment that
		// does not have one cannot block an account, so the request is
		// refused instead of leaving the account unblocked and reported as
		// blocked.
		$table = $this->_reviewed('_TBL_MI_', 'MEMB_INFO');
		$blockColumn = $this->_reviewed('_CLMN_BLOCCODE_', 'bloc_code');
		$memberIdColumn = $this->_reviewed('_CLMN_MEMBID_', 'memb_guid');
		$result = $this->memuonline->query("UPDATE ".$table." SET ".$blockColumn." = ? WHERE ".$memberIdColumn." = ?", array(1, $userid));
		if($result) return true;
		return;
	}

	public function paypal_transaction($transaction_id,$user_id,$payment_amount,$paypal_email,$order_id) {
		if(!check_value($transaction_id)) return;
		if(!check_value($user_id)) return;
		if(!check_value($payment_amount)) return;
		if(!check_value($paypal_email)) return;
		if(!check_value($order_id)) return;
		if(!Validator::UnsignedNumber($user_id)) return;
		
		$data = array(
			$transaction_id,
			$user_id,
			$payment_amount,
			$paypal_email,
			time(),
			1,
			$order_id
		);
		
		$query = "INSERT INTO ".ZendaWeb_PAYPAL_TRANSACTIONS." (transaction_id, user_id, payment_amount, paypal_email, transaction_date, transaction_status, order_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
		$result = $this->zendaweb->query($query, $data);
		if($result) return true;
		return;
	}

	public function paypal_transaction_reversed_updatestatus($order_id) {
		if(check_value($order_id)) return;
		$result = $this->zendaweb->query("UPDATE ".ZendaWeb_PAYPAL_TRANSACTIONS." SET transaction_status = ? WHERE order_id = ?", array(0, $order_id));
		if($result) return true;
		return;
	}

	public function retrieveAccountIPs($username) {
		if(!check_value($username)) return;
		if(!$this->userExists($username)) return;
		// The login log is an optional table. A deployment that does not have
		// one has no addresses to report, which is an empty answer and not a
		// failure.
		$logTable = \WebEngine\Backend\Game\Schema::reviewedOptional('_TBL_LOGEX_');
		$addressColumn = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_LOGEX_IP_');
		$accountColumn = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_LOGEX_ACCID_');
		if($logTable === null || $addressColumn === null || $accountColumn === null) return;
		switch($this->_serverFiles) {
			case 'MUE':
				$result = $this->muonline->query_fetch("SELECT ".$addressColumn." FROM ".$logTable." WHERE ".$accountColumn." = ? GROUP BY ".$addressColumn."", array($username));
				if(is_array($result)) return $result;
				return;
			default:
				return;
		}
	}

	public function generateAccountRecoveryCode($userid,$username) {
		if(!check_value($userid)) return;
		if(!check_value($username)) return;
		return md5($userid . $username . date("m-d-Y"));
	}
	
	public function isIpBlocked($ip) {
		if(!Validator::Ip($ip)) return true;
		$result = $this->zendaweb->query_fetch_single("SELECT * FROM ".ZendaWeb_BLOCKED_IP." WHERE block_ip = ?", array($ip));
		if(!is_array($result)) return;
		return true;
	}

	public function blockIpAddress($ip,$user) {
		if(!check_value($user)) return;
		if(!Validator::Ip($ip)) return;
		if($this->isIpBlocked($ip)) return;
		$result = $this->zendaweb->query("INSERT INTO ".ZendaWeb_BLOCKED_IP." (block_ip,block_by,block_date) VALUES (?,?,?)", array($ip,$user,time()));
		if(!$result) return;
		
		$this->_updateBlockedIpCache();
		return true;
	}

	public function retrieveBlockedIPs() {
		return $this->zendaweb->query_fetch("SELECT * FROM ".ZendaWeb_BLOCKED_IP." ORDER BY id DESC");
	}

	public function unblockIpAddress($id) {
		if(!check_value($id)) return;
		$result = $this->zendaweb->query("DELETE FROM ".ZendaWeb_BLOCKED_IP." WHERE id = ?", array($id));
		if(!$result) return;
		
		$this->_updateBlockedIpCache();
		return true;
	}
	
	protected function _updateBlockedIpCache() {
		$blockedIps = $this->retrieveBlockedIPs();
		if(!is_array($blockedIps)) {
			updateCacheFile($this->_blockedIpCache, "");
			return;
		}
		foreach($blockedIps as $row) {
			$ipList[] = $row['block_ip'];
		}
		if(!is_array($ipList)) return;
		$cacheData = encodeCache($ipList);
		updateCacheFile($this->_blockedIpCache, $cacheData);
	}
	
	public function updateEmail($userid, $newemail) {
		if(!Validator::UnsignedNumber($userid)) return;
		if(!Validator::Email($newemail)) return;
		// The email column belongs to the authority in force. A deployment
		// that does not have one cannot store an address, so the change is
		// refused instead of being reported as done.
		$table = $this->_reviewed('_TBL_MI_', 'MEMB_INFO');
		$emailColumn = $this->_reviewed('_CLMN_EMAIL_', 'mail_addr');
		$memberIdColumn = $this->_reviewed('_CLMN_MEMBID_', 'memb_guid');
		$result = $this->memuonline->query("UPDATE ".$table." SET ".$emailColumn." = ? WHERE ".$memberIdColumn." = ?", array($newemail, $userid));
		if($result) return true;
		return;
	}
}
