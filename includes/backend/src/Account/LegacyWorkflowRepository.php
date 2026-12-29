<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Game\Schema;

/** Uses the Account instance's existing common helpers, connection and password codec. */
final class LegacyWorkflowRepository implements WorkflowRepository
{
    private $accounts;
    private $database;
    private $webDatabase;
    private PasswordCodec $passwordCodec;

    public function __construct($accounts, $database, PasswordCodec $passwordCodec, $webDatabase = null)
    {
        $this->accounts = $accounts;
        $this->database = $database;
        $this->webDatabase = $webDatabase ?? (isset($accounts->zendaweb) ? $accounts->zendaweb : $database);
        $this->passwordCodec = $passwordCodec;
    }

    public function emailExists($email) { return $this->accounts->emailExists($email); }
    public function userExists($username) { return $this->accounts->userExists($username); }
    public function validateUser($username, $password) { return $this->accounts->validateUser($username, $password); }
    public function retrieveUserIDbyEmail($email) { return $this->accounts->retrieveUserIDbyEmail($email); }
    public function accountInformation($id) { return $this->accounts->accountInformation($id); }
    public function accountOnline($username) { return $this->accounts->accountOnline($username); }
    public function changePassword($id, $username, $password) { return $this->accounts->changePassword($id, $username, $password); }
    public function updateEmail($id, $newEmail) { return $this->accounts->updateEmail($id, $newEmail); }
    public function addPasswordChangeRequest($id, $password, $code) { return $this->accounts->addPasswordChangeRequest($id, $password, $code); }
    public function hasActivePasswordChangeRequest($id) { return $this->accounts->hasActivePasswordChangeRequest($id); }
    public function removePasswordChangeRequest($id) { return $this->accounts->removePasswordChangeRequest($id); }

    public function passwordChangeRequest($id)
    {
        return $this->webDatabase->query_fetch_single("SELECT * FROM ".\ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($id));
    }

    /**
     * The pending recovery request shares the reviewed pending-credential
     * request table, so an existing installation needs no new table and no
     * upgrade step to accept a one-time recovery link.
     *
     * The token is stored as the request code and no password is stored: the
     * member chooses the new password when the link is used, so a recovered
     * account never has a pending credential lying in the website database.
     */
    public function addRecoveryRequest($id, $token, $date)
    {
        // One pending credential operation per account. A newer recovery
        // replaces the previous request so the delivered link is always the
        // deliverable one.
        $this->webDatabase->query("DELETE FROM ".\ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($id));
        return $this->webDatabase->query("INSERT INTO ".\ZendaWeb_PASSCHANGE_REQUEST." (user_id,new_password,auth_code,request_date) VALUES (?, ?, ?, ?)", array($id, '', $token, $date));
    }

    public function recoveryRequest($id)
    {
        return $this->webDatabase->query_fetch_single("SELECT * FROM ".\ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($id));
    }

    public function removeRecoveryRequest($id)
    {
        return $this->webDatabase->query("DELETE FROM ".\ZendaWeb_PASSCHANGE_REQUEST." WHERE user_id = ?", array($id));
    }

    public function registrationVerification($username, $key)
    {
        return $this->webDatabase->query_fetch_single("SELECT * FROM ".\ZendaWeb_REGISTER_ACCOUNT." WHERE registration_account = ? AND registration_key = ?", array($username, $key));
    }

    public function registrationRequestByUsername($username)
    {
        return $this->webDatabase->query_fetch_single("SELECT * FROM ".\ZendaWeb_REGISTER_ACCOUNT." WHERE registration_account = ?", array($username));
    }

    public function registrationRequestByEmail($email)
    {
        return $this->webDatabase->query_fetch_single("SELECT * FROM ".\ZendaWeb_REGISTER_ACCOUNT." WHERE registration_email = ?", array($email));
    }

    public function createRegistrationRequest($username, $encodedPassword, $email, $date, $ip, $key)
    {
        $query = "INSERT INTO ".\ZendaWeb_REGISTER_ACCOUNT." (registration_account,registration_password,registration_email,registration_date,registration_ip,registration_key) VALUES (?,?,?,?,?,?)";
        return $this->webDatabase->query($query, array($username, $encodedPassword, $email, $date, $ip, $key));
    }

    public function deleteRegistrationRequest($username)
    {
        return $this->webDatabase->query("DELETE FROM ".\ZendaWeb_REGISTER_ACCOUNT." WHERE registration_account = ?", array($username));
    }

    public function createCredentials(array $data): void
    {
        $encoded = $this->passwordCodec->sqlValue((string)$data['password'], (string)$data['username']);
        $hasControl=$this->accountControlCode();
        // The credential row is written with the identifiers of the authority
        // in force. A column the authority did not review cannot be named
        // without a guess, so the write refuses before it opens a
        // transaction and before it writes anything.
        $table=Schema::reviewed('_TBL_MI_','MEMB_INFO');
        $username=Schema::reviewed('_CLMN_USERNM_','memb___id');
        $password=Schema::reviewed('_CLMN_PASSWD_','memb__pwd');
        $memberName=Schema::reviewed('_CLMN_MEMBNAME_','memb_name');
        $serial=Schema::reviewed('_CLMN_SNONUMBER_','sno__numb');
        $email=Schema::reviewed('_CLMN_EMAIL_','mail_addr');
        $block=Schema::reviewed('_CLMN_BLOCCODE_','bloc_code');
        $memberId=Schema::reviewed('_CLMN_MEMBID_','memb_guid');
        $control=$hasControl?Schema::reviewed('_CLMN_CTLCODE_','CtlCode'):null;
        $query = "INSERT INTO ".$table." (".$username.", ".$password.", ".$memberName.", ".$serial.", ".$email.", ".$block.($hasControl?", ".$control:"").") VALUES (?, ".$encoded['sql'].", ?, ?, ?, 0".($hasControl?", 0":"").")";
        $values = array_merge(array($data['username']), $encoded['params'], array($data['name'], $data['serial'], $data['email']));
        // Use the callback's owning connection, preserving vendor-table absence locking.
        $this->database->transaction(function($database) use ($data, $query, $values, $memberId, $table, $username) {
            $create = static function ($owner) use ($data, $query, $values, $memberId, $table, $username) {
                $existing = $owner->fetchOneOrFail("SELECT TOP 1 ".$memberId." FROM ".$table." WITH (UPDLOCK,HOLDLOCK) WHERE ".$username." = ?", array($data['username']));
                if (is_array($existing)) throw new CredentialCreationException(CredentialCreationException::DUPLICATE_ACCOUNT);
                if (!$owner->query($query, $values)) throw new CredentialCreationException(CredentialCreationException::INSERT_FAILED);
            };
            if ($database instanceof \dB) $database->withOperation('account.credentials.create', $create);
            else $create($database);
        });
    }

    /**
     * Whether the account record carries the control-code column.
     *
     * The column is one schema fact with two legacy sources: the published
     * capability and the mapped column. An activated draft owns that fact once,
     * through its own mapping, so the published capability can never add a
     * column the draft did not map. A legacy profile keeps its existing
     * precedence because it has no contract to arbitrate the two sources.
     */
    private function accountControlCode(): bool
    {
        $mapped = defined('_CLMN_CTLCODE_') && is_string(_CLMN_CTLCODE_) && _CLMN_CTLCODE_ !== '';
        if (!\WebEngine\Backend\Game\Features::draftAuthority()) {
            return \WebEngine\Backend\Game\Features::supports('account_control_code') || $mapped;
        }
        return $mapped;
    }

    public function insertSeasonOneAccount($username)
    {
        return @$this->database->query("INSERT INTO VI_CURR_INFO (ends_days, chek_code, used_time, memb___id, memb_name, memb_guid, sno__numb, Bill_Section, Bill_Value, Bill_Hour, Surplus_Point, Surplus_Minute, Increase_Days) VALUES ('2005', '1', '1234', ?, '', '1', '7', '6', '3', '6', '6', '2020-01-01 00:00:00', '0')", array($username));
    }
}
