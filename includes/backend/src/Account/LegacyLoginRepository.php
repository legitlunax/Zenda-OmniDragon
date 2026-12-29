<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Delegates to the existing common/password-codec implementation and its established connection. */
final class LegacyLoginRepository implements LoginRepository
{
    private $accounts;
    public function __construct($accounts) { $this->accounts = $accounts; }
    public function usernameColumn(): string { return \WebEngine\Backend\Game\Schema::reviewed('_CLMN_USERNM_', 'memb___id'); }
    public function userExists($username) { return $this->accounts->userExists($username); }
    public function validateUser($username, $password) { return $this->accounts->validateUser($username, $password); }
    public function retrieveUserID($username) { return $this->accounts->retrieveUserID($username); }
    public function accountInformation($id) { return $this->accounts->accountInformation($id); }
}
