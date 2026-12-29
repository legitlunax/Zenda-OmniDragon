<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Verified principal resolution only; channel adapters own throttling, CSRF and responses. */
final class LoginCredentials
{
    private LoginRepository $accounts;
    public function __construct(LoginRepository $accounts) { $this->accounts = $accounts; }
    public function verify($username, $password): ?array
    {
        if (!is_scalar($username) || !is_scalar($password)) throw new LoginException('error_4');
        // Legacy account auto-login also supplies numeric scalar credentials.
        $username = (string)$username; $password = (string)$password;
        if ($username === '' || $password === '') throw new LoginException('error_4');
        if (!$this->accounts->userExists($username)) throw new LoginException('error_2');
        if (!$this->accounts->validateUser($username, $password)) return null;
        $id = $this->accounts->retrieveUserID($username);
        if ((!is_int($id) && !is_string($id)) || (string)$id === '') throw new LoginException('error_12');
        $row = $this->accounts->accountInformation($id);
        $column = $this->accounts->usernameColumn();
        if (!is_array($row) || !is_string($row[$column] ?? null) || $row[$column] === '') throw new LoginException('error_12');
        // Only canonical identity crosses this boundary; private account columns and credentials do not.
        return ['id'=>$id, 'username'=>$row[$column]];
    }
}
