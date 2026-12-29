<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Persistence boundary for the legacy registration and account-setting workflows. */
interface WorkflowRepository
{
    /** @return bool|null Existing common validators and missing/failed-read semantics apply. */
    public function emailExists($email);
    /** @return bool|null */
    public function userExists($username);
    /** @return bool|null Invalid input returns null; failed or ambiguous credentials return false. */
    public function validateUser($username, $password);
    /** @return mixed Existing mapped ID or null. */
    public function retrieveUserIDbyEmail($email);
    /** @return array|null Internal mapped account row, never view data. */
    public function accountInformation($id);
    /** @return bool|null */
    public function accountOnline($username);
    /** @return bool|null */
    public function changePassword($id, $username, $password);
    /** @return bool|null */
    public function updateEmail($id, $newEmail);
    /** @return bool|null */
    public function addPasswordChangeRequest($id, $password, $code);
    /** @return bool|null Retains the legacy expiry check and expired-request cleanup. */
    public function hasActivePasswordChangeRequest($id);
    /** @return bool|null */
    public function removePasswordChangeRequest($id);

    /** @return array|null Raw legacy query result; timeout/code policy belongs to the workflow. */
    public function passwordChangeRequest($id);
    /** @return array|null */
    public function registrationVerification($username, $key);
    /**
     * Stores the pending single-use recovery request for an account.
     * The token is a secret: it is delivered to the account address and must
     * never be derivable from public data.
     * @return bool|null
     */
    public function addRecoveryRequest($id, $token, $date);
    /** @return array|null The pending recovery request for the account, or null. */
    public function recoveryRequest($id);
    /** @return bool|null Removes the pending request so its token cannot be replayed. */
    public function removeRecoveryRequest($id);
    /** @return array|null */
    public function registrationRequestByUsername($username);
    /** @return array|null */
    public function registrationRequestByEmail($email);
    /** @return bool Raw legacy write result; values are already prepared by the workflow. */
    public function createRegistrationRequest($username, $encodedPassword, $email, $date, $ip, $key);
    /** @return bool */
    public function deleteRegistrationRequest($username);
    /**
     * Owns only the existing locked absence-check/credential-insert transaction.
     * @throws CredentialCreationException For a duplicate identity or a false insert result.
     * Other database/transaction exceptions propagate unchanged.
     */
    public function createCredentials(array $data): void;
    /** @return bool Suppressed legacy compatibility write; callers ignore its result. */
    public function insertSeasonOneAccount($username);
}
