<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;
use WebEngine\Backend\Game\PasswordCodec;

/** Explicit native composition: no common, Validator, config(), profiles or ambient feature defaults. */
final class SqlLoginRepository implements LoginRepository
{
    private CredentialQueries $queries;
    private array $limits;
    private bool $nativeBytes;
    private bool $websiteIdentity;
    public function __construct($database, PasswordCodec $codec, array $mapping, array $behavior, array $limits=[])
    {
        $this->queries=new CredentialQueries($database,$codec,$mapping,true);
        $defaults=['username_min_len'=>1,'username_max_len'=>10,'password_min_len'=>1,'password_max_len'=>10];
        if (array_diff_key($limits,$defaults) || array_diff_key($behavior,['case_sensitive_password'=>false,'website_account_identity'=>false])) throw new \InvalidArgumentException('Unsupported credential policy.');
        $this->limits=array_replace($defaults,$limits);
        foreach ($this->limits as $limit) if (!is_int($limit) || $limit<1 || $limit>1024) throw new \InvalidArgumentException('Invalid credential length policy.');
        foreach (['username','password'] as $type) if ($this->limits[$type.'_min_len']>$this->limits[$type.'_max_len']) throw new \InvalidArgumentException('Invalid credential length range.');
        foreach ($behavior as $flag) if (!is_bool($flag)) throw new \InvalidArgumentException('Credential behavior flags must be boolean.');
        if (!array_key_exists('case_sensitive_password',$behavior) || !array_key_exists('website_account_identity',$behavior)) throw new \InvalidArgumentException('Explicit credential comparison and website identity policy are required.');
        $this->nativeBytes=$behavior['case_sensitive_password'];
        $this->websiteIdentity=$behavior['website_account_identity'];
        if ($codec->comparisonCaseSensitive() !== null && $codec->comparisonCaseSensitive() !== $this->nativeBytes) throw new \DomainException('Credential comparison policy contradicts the selected password codec.');
        // Validate all required native identifiers before a connection can be requested.
        foreach (['_TBL_MI_','_CLMN_USERNM_','_CLMN_MEMBID_','_CLMN_PASSWD_'] as $key) $this->queries->identifier($key,'');
    }
    private function username($username): bool
    {
        return is_scalar($username) && preg_match('/^[A-Za-z0-9]+$/D',(string)$username)===1 && $this->length((string)$username,'username');
    }
    private function length(string $value,string $type): bool { return strlen($value)>=$this->limits[$type.'_min_len'] && strlen($value)<=$this->limits[$type.'_max_len']; }
    public function usernameColumn(): string { return $this->queries->identifier('_CLMN_USERNM_',''); }
    public function userExists($username) { return $this->username($username) ? $this->queries->userExists((string)$username) : null; }
    public function validateUser($username,$password)
    {
        if (!$this->username($username) || !is_scalar($password) || !$this->length((string)$password,'password')) return null;
        return $this->queries->validateUser((string)$username,(string)$password,$this->nativeBytes,$this->websiteIdentity,$this->nativeBytes);
    }
    public function retrieveUserID($username) { return $this->username($username) ? $this->queries->retrieveUserID((string)$username,$this->websiteIdentity) : null; }
    public function accountInformation($id)
    {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[0-9]+$/D',(string)$id)) return null;
        return $this->queries->accountInformation($id);
    }
}
