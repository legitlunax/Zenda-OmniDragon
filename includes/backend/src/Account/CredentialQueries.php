<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Game\Schema;
use WebEngine\Backend\Game\KayitoAccountIdentity;

/** Single account-credential query implementation; adapters own input and comparison policy. */
final class CredentialQueries
{
    private $database;
    private $connection = null;
    private ?PasswordCodec $codec;
    private $mapping;
    private bool $quoteIdentifiers;
    public function __construct($database, ?PasswordCodec $codec = null, $mapping = null, bool $quoteIdentifiers = false)
    {
        if ($mapping !== null && !is_array($mapping) && !is_callable($mapping)) throw new \InvalidArgumentException('Invalid credential mapping source.');
        $this->database=$database; $this->codec=$codec; $this->mapping=$mapping; $this->quoteIdentifiers=$quoteIdentifiers;
    }
    private function database()
    {
        if ($this->connection === null) {
            $connection=is_callable($this->database) ? ($this->database)() : $this->database;
            if (!is_object($connection)) throw new \RuntimeException('Credential database is unavailable.');
            $this->connection=$connection;
        }
        return $this->connection;
    }
    public function identifier(string $key, string $fallback): string
    {
        if (is_array($this->mapping)) {
            $value=$this->mapping[$key] ?? null;
            if ($value === null) throw new \DomainException('The credential contract does not review the mapping: '.$key);
        } elseif (is_callable($this->mapping)) $value=($this->mapping)($key,$fallback);
        else $value=Schema::reviewed($key,$fallback);
        if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value)) throw new \DomainException('Invalid credential database identifier.');
        return $value;
    }
    private function sql(string $identifier): string { return $this->quoteIdentifiers ? '['.$identifier.']' : $identifier; }
    public function userExists($username): ?bool
    {
        $table=$this->identifier('_TBL_MI_','MEMB_INFO'); $name=$this->identifier('_CLMN_USERNM_','memb___id');
        $row=$this->database()->query_fetch_single('SELECT * FROM '.$this->sql($table).' WHERE '.$this->sql($name).' = ?',[$username]);
        return is_array($row) ? true : null;
    }
    public function validateUser($username, $password, bool $nativeBytes=false, bool $websiteIdentity=false, ?bool $comparisonOverride=null): bool
    {
        $table=$this->identifier('_TBL_MI_','MEMB_INFO'); $name=$this->identifier('_CLMN_USERNM_','memb___id');
        $id=$this->identifier('_CLMN_MEMBID_','memb_guid'); $passwordColumn=$this->identifier('_CLMN_PASSWD_','memb__pwd');
        if ($this->codec === null) throw new \LogicException('Credential verification requires a password codec.');
        $db=$this->database();
        $accounts=$db->query_fetch('SELECT TOP 2 '.$this->sql($id).', '.$this->sql($name).' FROM '.$this->sql($table).' WHERE '.$this->sql($name).' = ?',[$username]);
        if (!is_array($accounts) || count($accounts)!==1) return false;
        $account=$accounts[0];
        if (!isset($account[$name])) return false;
        $comparison=$this->codec->sqlComparison($this->sql($passwordColumn),(string)$password,(string)$account[$name],$comparisonOverride);
        if (!isset($account[$id]) && $websiteIdentity) {
            $row=$db->query_fetch_single('SELECT '.$this->sql($name).' FROM '.$this->sql($table).' WHERE '.$this->sql($name).' = '.($nativeBytes?'CAST(? AS varchar(10))':'?').' AND '.$comparison['sql'],array_merge([$account[$name]],$comparison['params']));
            if (!is_array($row)) return false;
            KayitoAccountIdentity::ensure($db,(string)$account[$name]);
            return true;
        }
        if (!isset($account[$id])) return false;
        $row=$db->query_fetch_single('SELECT '.$this->sql($id).' FROM '.$this->sql($table).' WHERE '.$this->sql($id).' = '.($nativeBytes?'CAST(CAST(? AS varchar(20)) AS int)':'?').' AND '.$comparison['sql'],array_merge([$account[$id]],$comparison['params']));
        return is_array($row);
    }
    public function retrieveUserID($username, bool $websiteIdentity=false)
    {
        $table=$this->identifier('_TBL_MI_','MEMB_INFO'); $name=$this->identifier('_CLMN_USERNM_','memb___id');
        $id=$this->identifier('_CLMN_MEMBID_','memb_guid'); $db=$this->database();
        $row=$db->query_fetch_single('SELECT '.$this->sql($id).' FROM '.$this->sql($table).' WHERE '.$this->sql($name).' = ?',[$username]);
        if (!is_array($row)) return null;
        if (!isset($row[$id]) && $websiteIdentity) return KayitoAccountIdentity::ensure($db,(string)$username);
        return $row[$id];
    }
    public function accountInformation($id): ?array
    {
        $table=$this->identifier('_TBL_MI_','MEMB_INFO'); $key=$this->identifier('_CLMN_MEMBID_','memb_guid');
        $row=$this->database()->query_fetch_single('SELECT * FROM '.$this->sql($table).' WHERE '.$this->sql($key).' = ?',[$id]);
        return is_array($row) ? $row : null;
    }
}
