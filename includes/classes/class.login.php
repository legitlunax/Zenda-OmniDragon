<?php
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

class login {
	# PHP 8.2 no longer allows undeclared properties; these were created dynamically.
	public $common;
	public $me;
	
	private $_config;
	
	function __construct() {
		global $_SESSION;
		
		$this->common = new common();
		try {
			$this->me = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
		} catch (Throwable $e) {
			$this->me = Connection::Database('Me_MuOnline');
		}
		
		$loginConfigs = loadConfigurations('login');
		if(!is_array($loginConfigs)) throw new Exception(lang('error_98'));
		$this->_config = $loginConfigs;
	}
	
	public function validateLogin($username, $password) {
		
		if(!check_value($username)) throw new Exception(lang('error_4',true));
		if(!check_value($password)) throw new Exception(lang('error_4',true));
		if(!$this->canLogin($_SERVER['REMOTE_ADDR'])) throw new Exception(lang('error_3',true));
        $credentials = new \WebEngine\Backend\Account\LoginCredentials(new \WebEngine\Backend\Account\LegacyLoginRepository($this->common));
        try {
            $principal = $credentials->verify($username, $password);
        } catch (\WebEngine\Backend\Account\LoginException $error) {
            throw new Exception(lang($error->getMessage(), true));
        }
        if ($principal !== null) {
            $this->removeFailedLogins($_SERVER['REMOTE_ADDR']);
            \WebEngine\Backend\Security\Session::authenticate($principal['id'], $principal['username'], (bool)canAccessAdminCP($principal['username']));

			# redirect to usercp
			redirect(1,'usercp/');
			
		} else {
			# failed login
			$this->addFailedLogin($username,$_SERVER['REMOTE_ADDR']);
			message('error', lang('error_1',true));
			message('warning', langf('login_txt_5', array($this->checkFailedLogins($_SERVER['REMOTE_ADDR']), mconfig('max_login_attempts'), mconfig('max_login_attempts'))));
		}
	}
	
    private function loginAttempts(): \WebEngine\Backend\Account\SqlLoginAttempts {
        return new \WebEngine\Backend\Account\SqlLoginAttempts($this->me, ZendaWeb_FLA,
            (int)$this->_config['max_login_attempts'], (int)$this->_config['failed_login_timeout']);
    }

    public function canLogin($ipaddress) {
        if(!Validator::Ip($ipaddress)) return;
        return $this->loginAttempts()->allowed($ipaddress);
    }

    public function checkFailedLogins($ipaddress) {
        if(!Validator::Ip($ipaddress)) return;
        return $this->loginAttempts()->count($ipaddress);
    }

    public function addFailedLogin($username, $ipaddress) {
        if(!Validator::UsernameLength($username)) return;
        if(!Validator::AlphaNumeric($username)) return;
        if(!Validator::Ip($ipaddress)) return;
        if(!$this->common->userExists($username)) return;
        $this->loginAttempts()->recordFailure($username, $ipaddress);
    }

    public function removeFailedLogins($ipaddress) {
        if(!Validator::Ip($ipaddress)) return;
        $this->loginAttempts()->clear($ipaddress);
    }

	public function logout() {
		\WebEngine\Backend\Security\Session::destroy();
		redirect();
	}

}
