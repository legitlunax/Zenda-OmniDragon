<?php
/**
 * Extracted from WebEngine CMS Account workflows.
 * https://webenginecms.org/
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2021 Lautaro Angelico, All Rights Reserved
 * Licensed under the MIT license: http://opensource.org/licenses/MIT
 */
// Preserve scalar coercion of the extracted legacy workflows (including integer date/password values).
declare(strict_types=0);
namespace WebEngine\Backend\Account;

/** Coordinates existing account workflows; persistence and mail are injected, responses stay in adapters. */
final class Workflows
{
    private WorkflowRepository $repository;
    private WorkflowMailer $mailer;
    private $configurationReader;
    private $websiteConfigurationReader;
    private $translator;
    private $ipReader;
    private $baseUrlReader;
    private $passwordVerificationLink;
    private $recoveryCode;
    private $_debug;
    private string $_defaultAccountSerial;

    public function __construct(WorkflowRepository $repository, WorkflowMailer $mailer,
        callable $configurationReader, callable $websiteConfigurationReader, callable $translator,
        callable $ipReader, callable $baseUrlReader, $debug = false, string $defaultAccountSerial = '1111111111111',
        ?callable $passwordVerificationLink = null, ?callable $recoveryCode = null)
    {
        $this->repository = $repository; $this->mailer = $mailer;
        $this->configurationReader = $configurationReader;
        $this->websiteConfigurationReader = $websiteConfigurationReader;
        $this->translator = $translator; $this->ipReader = $ipReader; $this->baseUrlReader = $baseUrlReader;
        $this->_debug = $debug; $this->_defaultAccountSerial = $defaultAccountSerial;
        $this->passwordVerificationLink = $passwordVerificationLink; $this->recoveryCode = $recoveryCode;
    }
    private function moduleConfiguration($module) { return ($this->configurationReader)($module); }
    private function websiteConfiguration($key) { return ($this->websiteConfigurationReader)($key); }
    private function text($key) { return ($this->translator)($key); }

	/**
	 * The address column of the member table.
	 *
	 * The address decides where a credential is delivered and it is part of
	 * the key that verifies an address change, so it is not a display value:
	 * an activated draft owns it and refuses one it did not review, and a
	 * legacy installation keeps its profile identifier. A workflow that
	 * cannot address its mail stops before it changes anything.
	 */
	private function accountEmailColumn(): string
	{
		return \WebEngine\Backend\Game\Schema::reviewed('_CLMN_EMAIL_', 'mail_addr');
	}

	public function registerAccount($username, $password, $cpassword, $email) {
		
		if(!\check_value($username)) throw new \Exception($this->text('error_4'));
		if(!\check_value($password)) throw new \Exception($this->text('error_4'));
		if(!\check_value($cpassword)) throw new \Exception($this->text('error_4'));
		if(!\check_value($email)) throw new \Exception($this->text('error_4'));

		// Filters
		if(!\Validator::UsernameLength($username)) throw new \Exception($this->text('error_5'));
		if(!\Validator::AlphaNumeric($username)) throw new \Exception($this->text('error_6'));
		if(!\Validator::PasswordLength($password)) throw new \Exception($this->text('error_7'));
		if($password != $cpassword) throw new \Exception($this->text('error_8'));
		if(!\Validator::Email($email)) throw new \Exception($this->text('error_9'));
		
		# load registration configs
		$regCfg = $this->moduleConfiguration('register');
		
		# check if username / email exists
		if($this->repository->userExists($username)) throw new \Exception($this->text('error_10'));
		#if($this->repository->emailExists($email)) throw new \Exception($this->text('error_11'));
		
		# WebEngine Email Verification System (EVS)
		if($regCfg['verify_email']) {
			# check if username / email exists
			if($this->checkUsernameEVS($username)) throw new \Exception($this->text('error_10'));
			if($this->checkEmailEVS($email)) throw new \Exception($this->text('error_11'));
			
			# generate verification key
			$verificationKey = $this->createRegistrationVerification($username,$password,$email);
			if(!\check_value($verificationKey)) throw new \Exception($this->text('error_23'));
			
			# send verification email
			$this->sendRegistrationVerificationEmail($username,$email,$verificationKey);
			return array('message'=>'success_18', 'verification'=>true);
		}
		
		# insert data
		$data = array(
			'username' => $username,
			'password' => $password,
			'name' => $username,
			'serial' => $this->_defaultAccountSerial,
			'email' => $email
		);
		
		# register account using the same credential format and duplicate protection as verified signups
		$this->insertAccountCredentials($data);
		
		# old season support
		if($this->websiteConfiguration('season_1_support')) {
			$this->repository->insertSeasonOneAccount($username);
		}
		
		# send welcome email
		if($regCfg['send_welcome_email']) {
			$this->sendWelcomeEmail($username, $email);
		}
		
		return array('message'=>'success_1', 'verification'=>false, 'configuration'=>$regCfg);
	}
	
	public function changePasswordProcess($userid, $username, $password, $new_password, $confirm_new_password) {
		if(!\check_value($userid)) throw new \Exception($this->text('error_4'));
		if(!\check_value($username)) throw new \Exception($this->text('error_4'));
		if(!\check_value($password)) throw new \Exception($this->text('error_4'));
		if(!\check_value($new_password)) throw new \Exception($this->text('error_4'));
		if(!\check_value($confirm_new_password)) throw new \Exception($this->text('error_4'));
		if(!\Validator::PasswordLength($new_password)) throw new \Exception($this->text('error_7'));
		if($new_password != $confirm_new_password) throw new \Exception($this->text('error_8'));
		
		# check user credentials
		if(!$this->repository->validateUser($username, $password)) throw new \Exception($this->text('error_13'));
		
		# check online status
		if($this->repository->accountOnline($username)) throw new \Exception($this->text('error_14'));
		
		# the address of the account decides where the new credential goes
		$emailColumn = $this->accountEmailColumn();
		
		# change password
		if(!$this->repository->changePassword($userid, $username, $new_password)) throw new \Exception($this->text('error_23'));
		
		# send email with new password
		$accountData = $this->repository->accountInformation($userid);
		try {
			$this->mailer->send('CHANGE_PASSWORD', array('{USERNAME}'=>$username, '{NEW_PASSWORD}'=>$new_password),
				static function () use ($accountData, $emailColumn) { return $accountData[$emailColumn] ?? ''; });
		} catch (\Exception $ex) {}
		
		# success message
		return 'success_2';
	}
	
	public function changePasswordProcess_verifyEmail($userid, $username, $password, $new_password, $confirm_new_password, $ip_address) {
		if(!\check_value($userid)) throw new \Exception($this->text('error_4'));
		if(!\check_value($username)) throw new \Exception($this->text('error_4'));
		if(!\check_value($password)) throw new \Exception($this->text('error_4'));
		if(!\check_value($new_password)) throw new \Exception($this->text('error_4'));
		if(!\check_value($confirm_new_password)) throw new \Exception($this->text('error_4'));
		if(!\Validator::PasswordLength($new_password)) throw new \Exception($this->text('error_7'));
		if($new_password != $confirm_new_password) throw new \Exception($this->text('error_8'));
		
		# load changepw configs
		$mypassCfg = $this->moduleConfiguration('usercp.mypassword');
		
		# check user credentials
		if(!$this->repository->validateUser($username, $password)) throw new \Exception($this->text('error_13'));
		
		# check online status
		if($this->repository->accountOnline($username)) throw new \Exception($this->text('error_14'));
		
		# check if user has an active password change request
		if($this->repository->hasActivePasswordChangeRequest($userid)) throw new \Exception($this->text('error_19'));
		
		# load account data
		$accountData = $this->repository->accountInformation($userid);
		if(!is_array($accountData)) throw new \Exception($this->text('error_21'));
		
		# the address of the account decides where the verification goes
		$emailColumn = $this->accountEmailColumn();
		
		# request data
		$auth_code = mt_rand(111111,999999);
		$link = $this->generatePasswordChangeVerificationURL($userid, $auth_code);
		
		# add request to database
		$addRequest = $this->repository->addPasswordChangeRequest($userid, $new_password, $auth_code);
		if(!$addRequest) throw new \Exception($this->text('error_21'));
		
		# send verification email
		try {
			$this->mailer->send('CHANGE_PASSWORD_EMAIL_VERIFICATION', array('{USERNAME}'=>$username,
				'{DATE}'=>static function () { return date("m/d/Y @ h:i a"); }, '{IP_ADDRESS}'=>$ip_address, '{LINK}'=>$link,
				'{EXPIRATION_TIME}'=>static function () use ($mypassCfg) { return $mypassCfg['change_password_request_timeout']; }),
				static function () use ($accountData, $emailColumn) { return $accountData[$emailColumn] ?? ''; });
			
			return 'success_3';
		} catch (\Exception $ex) {
			if($this->_debug) {
				throw new \Exception($ex->getMessage());
			} else {
				throw new \Exception($this->text('error_20'));
			}
		}
		
	}
	
	public function changePasswordVerificationProcess($user_id, $auth_code) {
		if(!\check_value($user_id)) throw new \Exception($this->text('error_24'));
		if(!\check_value($auth_code)) throw new \Exception($this->text('error_24'));
		
		$userid = \Decode_id($user_id);
		$authcode = \Decode_id($auth_code);
		
		if(!\Validator::UnsignedNumber($userid)) throw new \Exception($this->text('error_25'));
		if(!\Validator::UnsignedNumber($authcode)) throw new \Exception($this->text('error_25'));
		
		$result = $this->repository->passwordChangeRequest($userid);
		if(!is_array($result)) throw new \Exception($this->text('error_25'));
		# a pending recovery request is not a password change request and must
		# never be completed through this path
		if($this->isRecoveryToken((string)($result['auth_code'] ?? ''))) throw new \Exception($this->text('error_25'));
		
		# load changepw configs
		$mypassCfg = $this->moduleConfiguration('usercp.mypassword');
		$request_timeout = $mypassCfg['change_password_request_timeout'] * 3600;
		$request_date = $result['request_date'] + $request_timeout;
		
		# check request data
		if($request_date < time()) throw new \Exception($this->text('error_26'));
		if($result['auth_code'] != $authcode) throw new \Exception($this->text('error_27'));
		
		# account data
		$accountData = $this->repository->accountInformation($userid);
		$username = $accountData[_CLMN_USERNM_];
		$new_password = \Decode($result['new_password']);
		
		# check online status
		if($this->repository->accountOnline($username)) throw new \Exception($this->text('error_14'));
		
		# the address of the account decides where the new credential goes
		$emailColumn = $this->accountEmailColumn();
		
		# update password
		if(!$this->repository->changePassword($userid, $username, $new_password)) throw new \Exception($this->text('error_29'));
		
		# send email
		try {
			$this->mailer->send('CHANGE_PASSWORD', array('{USERNAME}'=>$username, '{NEW_PASSWORD}'=>$new_password),
				static function () use ($accountData, $emailColumn) { return $accountData[$emailColumn] ?? ''; });
		} catch (\Exception $ex) {
			if($this->_debug) {
				throw new \Exception($ex->getMessage());
			}
		}
		
		# clear password change request
		$this->repository->removePasswordChangeRequest($userid);
		
		# success message
		return 'success_5';
		
	}
	
    private function recoveryFlow(): RecoveryFlow
    {
        return new RecoveryFlow(new LegacyRecoveryRepository($this->repository), $this->mailer,
            function ($id,$token) { return $this->generateAccountRecoveryLink($id,$token); },
            static function ($email): bool { return \Validator::Email($email); },
            static function ($password): bool { return \Validator::PasswordLength($password); },
            function (): int {
                $config=$this->moduleConfiguration('forgotpassword');
                $hours=is_array($config) && isset($config['recovery_request_timeout']) ? (int)$config['recovery_request_timeout'] : 12;
                return ($hours>0 ? $hours : 12)*3600;
            },
            function ($id,$username,$email,$key): bool {
                $config=$this->moduleConfiguration('forgotpassword');
                if (!is_array($config) || empty($config['legacy_recovery_code']) || !\check_value($email)) return false;
                if (!$this->repository->emailExists(\Decode($email))) return false;
                $expected=$this->generateAccountRecoveryCode($id,$username);
                return is_string($expected) && hash_equals($expected,(string)$key);
            });
    }
    private function recoveryFailure(RecoveryException $error): void
    {
        if ($this->_debug && $error->getPrevious() !== null) throw new \Exception($error->getPrevious()->getMessage());
        throw new \Exception($this->text($error->getMessage()));
    }
    public function passwordRecoveryProcess($user_email,$ip_address) {
        try { return $this->recoveryFlow()->request($user_email,$ip_address); }
        catch (RecoveryException $error) { $this->recoveryFailure($error); }
    }
    public function passwordRecoveryVerificationProcess($ui,$ue,$key) {
        try { return $this->recoveryFlow()->verify(\Decode($ui),$key,$ue); }
        catch (RecoveryException $error) { $this->recoveryFailure($error); }
    }
    public function passwordRecoveryCompleteProcess($ui,$ue,$key,$new_password,$confirm_new_password) {
        try { return $this->recoveryFlow()->complete(\Decode($ui),$key,$new_password,$confirm_new_password,$ue); }
        catch (RecoveryException $error) { $this->recoveryFailure($error); }
    }
    private function isRecoveryToken($token): bool { return RecoveryFlow::isToken($token); }

	public function changeEmailAddress($accountId, $newEmail, $ipAddress) {
		if(!\check_value($accountId)) throw new \Exception($this->text('error_21'));
		if(!\check_value($newEmail)) throw new \Exception($this->text('error_21'));
		if(!\check_value($ipAddress)) throw new \Exception($this->text('error_21'));
		if(!\Validator::Ip($ipAddress)) throw new \Exception($this->text('error_21'));
		if(!\Validator::Email($newEmail)) throw new \Exception($this->text('error_21'));
		
		# check if email already in use
		if($this->repository->emailExists($newEmail)) throw new \Exception($this->text('error_11'));
		
		# account info
		$accountInfo = $this->repository->accountInformation($accountId);
		if(!is_array($accountInfo)) throw new \Exception($this->text('error_21'));
		
		$myemailCfg = $this->moduleConfiguration('usercp.myemail');
		if($myemailCfg['require_verification']) {
			# the address of the account decides where the verification goes
			$emailColumn = $this->accountEmailColumn();
			# requires verification
			$userName = $accountInfo[_CLMN_USERNM_];
			$userEmail = $accountInfo[$emailColumn] ?? '';
			$requestDate = strtotime(date("m/d/Y 23:59"));
			$key = md5(md5($userName).md5($userEmail).md5($requestDate).md5($newEmail));
			$verificationLink = ($this->baseUrlReader)().'verifyemail/?op='.\Encode_id(3).'&uid='.\Encode_id($accountId).'&email='.$newEmail.'&key='.$key;
			
			# send verification email
			$sendEmail = $this->changeEmailVerificationMail($userName, $userEmail, $newEmail, $verificationLink, $ipAddress);
			if(!$sendEmail) throw new \Exception($this->text('error_21'));
		} else {
			# no verification required
			if(!$this->repository->updateEmail($accountId, $newEmail)) throw new \Exception($this->text('error_21'));
		}
	}
	
	public function changeEmailVerificationProcess($encodedId, $newEmail, $encryptedKey) {
		$userId = \Decode_id($encodedId);
		if(!\Validator::UnsignedNumber($userId)) throw new \Exception($this->text('error_21'));
		if(!\Validator::Email($newEmail)) throw new \Exception($this->text('error_21'));
		
		# check if email already in use
		if($this->repository->emailExists($newEmail)) throw new \Exception($this->text('error_11'));
		
		# account info
		$accountInfo = $this->repository->accountInformation($userId);
		if(!is_array($accountInfo)) throw new \Exception($this->text('error_21'));
		
		# check key
		$emailColumn = $this->accountEmailColumn();
		$requestDate = strtotime(date("m/d/Y 23:59"));
		$key = md5(md5($accountInfo[_CLMN_USERNM_]).md5($accountInfo[$emailColumn] ?? '').md5($requestDate).md5($newEmail));
		if($key != $encryptedKey) throw new \Exception($this->text('error_21'));
		
		# change email
		if(!$this->repository->updateEmail($userId, $newEmail)) throw new \Exception($this->text('error_21'));
	}
	
	public function verifyRegistrationProcess($username, $key) {
		$verifyKey = $this->repository->registrationVerification($username,$key);
		if(!is_array($verifyKey)) throw new \Exception($this->text('error_25'));
		
		# load registration configs
		$regCfg = $this->moduleConfiguration('register');
		
		# insert data
		$data = array(
			'username' => $verifyKey['registration_account'],
			'password' => \Decode($verifyKey['registration_password']),
			'name' => $verifyKey['registration_account'],
			'serial' => $this->_defaultAccountSerial,
			'email' => $verifyKey['registration_email']
		);
		
		# create account; an existing username cannot be overwritten by a repeated verification
		$this->insertAccountCredentials($data);
		
		# delete verification request
		$this->deleteRegistrationVerification($username);
		
		# old season support
		if($this->websiteConfiguration('season_1_support')) {
			$this->repository->insertSeasonOneAccount($verifyKey['registration_account']);
		}
		
		# send welcome email
		if($regCfg['send_welcome_email']) {
			$this->sendWelcomeEmail($verifyKey['registration_account'],$verifyKey['registration_email']);
		}
		
		# success message
		return 'success_1';
		
	}

	private function sendRegistrationVerificationEmail($username, $account_email, $key) {
		$verificationLink = ($this->baseUrlReader)().'verifyemail/?op='.\Encode_id(2).'&user='.\Encode($username).'&key='.$key;
		try {
			$this->mailer->send('WELCOME_EMAIL_VERIFICATION', array('{USERNAME}'=>$username, '{LINK}'=>$verificationLink), $account_email);
		} catch (\Exception $ex) {
			if($this->_debug) {
				throw new \Exception($ex->getMessage());
			}
		}
	}
	
	private function sendWelcomeEmail($username,$address) {
		try {
			$this->mailer->send('WELCOME_EMAIL', array('{USERNAME}'=>$username), $address);
		} catch (\Exception $ex) {
			if($this->_debug) {
				throw new \Exception($ex->getMessage());
			}
		}
	}
	
	private function createRegistrationVerification($username,$password,$email) {
		if(!\check_value($username)) return;
		if(!\check_value($password)) return;
		if(!\check_value($email)) return;
		$key = uniqid();
		$result = $this->repository->createRegistrationRequest($username, \Encode($password), $email,
			time(), ($this->ipReader)(), $key);
		if(!$result) return;
		return $key;
	}
	
	private function deleteRegistrationVerification($username) {
		if(!\check_value($username)) return;
		$delete = $this->repository->deleteRegistrationRequest($username);
		if($delete) return true;
		return;
	}

	private function checkUsernameEVS($username) {
		if(!\check_value($username)) return;
		$result = $this->repository->registrationRequestByUsername($username);
		
		$configs = $this->moduleConfiguration('register');
		if(!is_array($configs)) return;
		
		$timelimit = $result['registration_date']+$configs['verification_timelimit']*60*60;
		if($timelimit > time()) return true;
		
		$this->deleteRegistrationVerification($username);
		return false;
	}

	private function checkEmailEVS($email) {
		if(!\check_value($email)) return;
		$result = $this->repository->registrationRequestByEmail($email);
		
		$configs = $this->moduleConfiguration('register');
		if(!is_array($configs)) return;
		
		$timelimit = $result['registration_date']+$configs['verification_timelimit']*60*60;
		if($timelimit > time()) return true;
		
		$this->deleteRegistrationVerification($result['registration_account']);
		return false;
	}
	
	private function changeEmailVerificationMail($userName, $emailAddress, $newEmail, $verificationLink, $ipAddress) {
		try {
			$this->mailer->send('CHANGE_EMAIL_VERIFICATION', array('{USERNAME}'=>$userName, '{IP_ADDRESS}'=>$ipAddress, '{NEW_EMAIL}'=>$newEmail, '{LINK}'=>$verificationLink), $emailAddress);
			
			return true;
		} catch (\Exception $ex) {
			if($this->_debug) {
				throw new \Exception($ex->getMessage());
			}
			return;
		}
	}
	
	private function generateAccountRecoveryLink($userid,$recovery_token) {
		if(!\check_value($userid)) return;
		if(!\check_value($recovery_token)) return;

		$build_url = ($this->baseUrlReader)();
		$build_url .= 'forgotpassword/';
		$build_url .= '?ui=';
		$build_url .= \Encode($userid);
		$build_url .= '&key=';
		$build_url .= $recovery_token;
		return $build_url;
	}
	
	private function insertAccountCredentials(array $data): void {
		try { $this->repository->createCredentials($data); }
		catch(CredentialCreationException $error) {
			if($error->reason() === CredentialCreationException::DUPLICATE_ACCOUNT) throw new \Exception($this->text('error_10'));
			if($error->reason() === CredentialCreationException::INSERT_FAILED) throw new \Exception($this->text('error_22'));
			throw $error;
		}
	}
	private function generatePasswordChangeVerificationURL($user_id,$auth_code) {
		if($this->passwordVerificationLink !== null) return ($this->passwordVerificationLink)($user_id, $auth_code);
		$build_url = ($this->baseUrlReader)();
		$build_url .= 'verifyemail/';
		$build_url .= '?op=';
		$build_url .= \Encode_id(1);
		$build_url .= '&uid=';
		$build_url .= \Encode_id($user_id);
		$build_url .= '&ac=';
		$build_url .= \Encode_id($auth_code);
		return $build_url;
	}
	private function generateAccountRecoveryCode($userid,$username) {
		if($this->recoveryCode !== null) return ($this->recoveryCode)($userid, $username);
		if(!\check_value($userid)) return;
		if(!\check_value($username)) return;
		return md5($userid . $username . date("m-d-Y"));
	}

}
