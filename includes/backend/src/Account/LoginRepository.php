<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Existing game-account credential boundary; never creates an account or another password store. */
interface LoginRepository
{
    /** Canonical username key in the internal account row. */
    public function usernameColumn(): string;
    public function userExists($username);
    public function validateUser($username, $password);
    public function retrieveUserID($username);
    public function accountInformation($id);
}
