<?php
require_once __DIR__.'/../backend/autoload.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.3
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2021 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class Account extends common {
	
	private $_defaultAccountSerial = '1111111111111';
	private $_countryChangeCooldown = 1296000;
	
	protected $_account;
	protected $_country;
	
	public function setAccount($account) {
		$this->_account = $account;
	}
	
	public function setCountry($country) {
		$this->_country = $country;
	}
	
	/** Compatibility response adapter; workflow coordination has no messages or redirects. */
	public function registerAccount($username, $password, $cpassword, $email) {
		$outcome = $this->workflowService()->registerAccount($username, $password, $cpassword, $email);
		message('success', lang($outcome['message'], true));
		if($outcome['verification']) return;
		if($outcome['configuration']['automatic_login']) {
			try {
				$userLogin = new login();
				$userLogin->validateLogin($username, $password);
			} catch(Exception $ex) {
				redirect(1, 'login/');
			}
		} else {
			redirect(2, 'login/', 5);
		}
	}
	public function changePasswordProcess($userid, $username, $password, $new_password, $confirm_new_password) {
		$outcome = $this->workflowService()->changePasswordProcess($userid, $username, $password, $new_password, $confirm_new_password);
		message('success', lang($outcome, true));
	}
	public function changePasswordProcess_verifyEmail($userid, $username, $password, $new_password, $confirm_new_password, $ip_address) {
		$outcome = $this->workflowService()->changePasswordProcess_verifyEmail($userid, $username, $password, $new_password, $confirm_new_password, $ip_address);
		$this->workflowSuccess($outcome, 'error_20');
	}
	public function changePasswordVerificationProcess($user_id, $auth_code) {
		$outcome = $this->workflowService()->changePasswordVerificationProcess($user_id, $auth_code);
		message('success', lang($outcome, true));
	}
	public function passwordRecoveryProcess($user_email, $ip_address) {
		$outcome = $this->workflowService()->passwordRecoveryProcess($user_email, $ip_address);
		$this->workflowSuccess($outcome, 'error_23');
	}
	/** Validates a recovery link. It has no response of its own: the page renders the new password form. */
	public function passwordRecoveryVerificationProcess($ui, $ue, $key) {
		return $this->workflowService()->passwordRecoveryVerificationProcess($ui, $ue, $key);
	}
	public function passwordRecoveryCompleteProcess($ui, $ue, $key, $new_password, $confirm_new_password) {
		$outcome = $this->workflowService()->passwordRecoveryCompleteProcess($ui, $ue, $key, $new_password, $confirm_new_password);
		$this->workflowSuccess($outcome, 'error_23');
	}
	public function changeEmailAddress($accountId, $newEmail, $ipAddress) {
		$this->workflowService()->changeEmailAddress($accountId, $newEmail, $ipAddress);
	}
	public function changeEmailVerificationProcess($encodedId, $newEmail, $encryptedKey) {
		$this->workflowService()->changeEmailVerificationProcess($encodedId, $newEmail, $encryptedKey);
	}
	public function verifyRegistrationProcess($username, $key) {
		$outcome = $this->workflowService()->verifyRegistrationProcess($username, $key);
		message('success', lang($outcome, true));
		redirect(2, 'login/', 5);
	}
	private function workflowService() {
		$factory = function_exists('backend')
			? backend()->services()->get('account.workflows')
			: new \WebEngine\Backend\Account\WorkflowFactory();
		return $factory->forAccount($this, $this->memuonline, $this->_passwordCodec, $this->_debug, $this->_defaultAccountSerial);
	}
	/** These three legacy mail catches also covered success translation/rendering. */
	private function workflowSuccess($outcome, $errorKey) {
		try {
			message('success', lang($outcome, true));
		} catch(Exception $ex) {
			if($this->_debug) throw new Exception($ex->getMessage());
			throw new Exception(lang($errorKey, true));
		}
	}
	
	public function getAccountCountry() {
		if(!check_value($this->_account)) return;
		$result = $this->zendaweb->query_fetch_single("SELECT * FROM ".ZendaWeb_ACCOUNT_COUNTRY." WHERE account = ?", array($this->_account));
		if(!is_array($result)) return;
		return $result;
	}
	
	public function updateAccountCountry() {
		if(!check_value($this->_account)) return;
		if(!check_value($this->_country)) return;
		
		$data = $this->getAccountCountry();
		if(!is_array($data)) return;
		if(time() < strtotime($data['lastchange'])+$this->_countryChangeCooldown) return;
		
		$result = $this->zendaweb->query("UPDATE ".ZendaWeb_ACCOUNT_COUNTRY." SET country = ? WHERE account = ?", array($this->_country, $this->_account));
		if(!$result) return;
		return true;
	}
	
	public function insertAccountCountry() {
		if(!check_value($this->_account)) return;
		if(!check_value($this->_country)) return;
		$result = $this->zendaweb->query("INSERT INTO ".ZendaWeb_ACCOUNT_COUNTRY." (account, country) VALUES (?, ?)", array($this->_account, $this->_country));
		if(!$result) return;
		return true;
	}
	
	public function getServerList() {
		// The server name is an optional column of the status table. A
		// deployment that does not have one has no server list, which is an
		// empty list and not a failure.
		$server = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_MS_GS_');
		if($server === null) return;
		$table = \WebEngine\Backend\Game\Schema::reviewedId('_TBL_MS_', 'MEMB_STAT');
		$result = $this->memuonline->query_fetch("SELECT DISTINCT([".$server."]) FROM ".$table."");
		if(!is_array($result)) return;
		foreach($result as $row) {
			$servers[] = $row[$server];
		}
		return $servers;
	}
	
	public function getOnlineAccountCount($server=null) {
		$table = \WebEngine\Backend\Game\Schema::reviewedId('_TBL_MS_', 'MEMB_STAT');
		$connectStat = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_CONNSTAT_', 'ConnectStat');
		if(check_value($server)) {
			// A count for one server needs the column that names the server.
			$serverColumn = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_MS_GS_', 'ServerName');
			$result = $this->memuonline->query_fetch_single("SELECT COUNT(*) as online FROM ".$table." WHERE ".$connectStat." = 1 AND ".$serverColumn." = ?", array($server));
			if(!is_array($result)) return 0;
			return $result['online'];
		}
		$result = $this->memuonline->query_fetch_single("SELECT COUNT(*) as online FROM ".$table." WHERE ".$connectStat." = 1");
		if(!is_array($result)) return 0;
		return $result['online'];
	}
	
	public function getOnlineAccountList($server=null) {
		$table = \WebEngine\Backend\Game\Schema::reviewedId('_TBL_MS_', 'MEMB_STAT');
		$connectStat = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_CONNSTAT_', 'ConnectStat');
		$account = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_MS_MEMBID_', 'memb___id');
		// The server name and the address of an online account are optional
		// columns of the status table, so the list reports the accounts it
		// can prove and leaves the rest out.
		$serverName = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_MS_GS_');
		$address = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_MS_IP_');
		$columns = array($account);
		if($serverName !== null) $columns[] = '['.$serverName.']';
		if($address !== null) $columns[] = '['.$address.']';
		$projection = implode(', ', $columns);
		if(check_value($server)) {
			// A list for one server needs the column that names the server.
			$serverColumn = \WebEngine\Backend\Game\Schema::reviewedId('_CLMN_MS_GS_', 'ServerName');
			$result = $this->memuonline->query_fetch("SELECT ".$projection." FROM ".$table." WHERE ".$connectStat." = 1 AND ".$serverColumn." = ?", array($server));
			if(!is_array($result)) return;
			return $result;
		}
		$result = $this->memuonline->query_fetch("SELECT ".$projection." FROM ".$table." WHERE ".$connectStat." = 1");
		if(!is_array($result)) return;
		return $result;
	}
	
	
}
