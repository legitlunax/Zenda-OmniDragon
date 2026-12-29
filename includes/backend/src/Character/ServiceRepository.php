<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

use WebEngine\Backend\Commerce\CreditCurrencies;

/** Mapped character persistence on the operation's original MuOnline connection. */
final class ServiceRepository
{
    private $db;
    private CreditCurrencies $currencies;
    private array $columns=[];
    private array $adapter;
    public function __construct($db,CreditCurrencies $currencies,?array $adapter=null)
    {
        $this->db=$db;$this->currencies=$currencies;
        if($adapter===null&&function_exists('backend')){
            $kernel=\backend();
            if(method_exists($kernel,'serverModes'))$adapter=$kernel->serverModes()->adapter();
        }
        $this->adapter=$adapter??[];
    }
    public function supports(string $capability):bool{return ($this->adapter['capabilities'][$capability]??true)===true;}
    public static function mapping(string $key,string $fallback):string{return defined($key)?(string)constant($key):$fallback;}
    public static function id(string $name):string
    {
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$name))throw new \DomainException('Invalid service database mapping.');
        return '['.$name.']';
    }
    public static function mappedId(string $key,string $fallback):string
    {
        return self::id(self::mapping($key,$fallback));
    }
    public function table(string $name,bool $account=false):string
    {
        if(strpos($name,'ZendaWeb_')===0||strpos($name,'WEBENGINE_')===0){
            return $this->currencies->qualifiedTable('ZendaWeb',$name);
        }
        return $this->currencies->qualifiedTable($account?'Me_MuOnline':'MuOnline',$name);
    }
    public function columns(string $table):array
    {
        if(!isset($this->columns[$table])){
            $result=[];
            foreach($this->db->fetchAllOrFail("SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dbo' AND TABLE_NAME=?",[$table]) as $row)$result[$row['COLUMN_NAME']]=$row;
            $this->columns[$table]=$result;
        }
        return $this->columns[$table];
    }
    public function availableAccount(string $account):void
    {
        $this->currencies->lockAccount($account);
        $blocked=$this->db->fetchOneOrFail('SELECT '.self::id(self::mapping('_CLMN_BLOCCODE_','bloc_code')).' AS blocked FROM '.$this->table(self::mapping('_TBL_MI_','MEMB_INFO'),true).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::mapping('_CLMN_USERNM_','memb___id')).'=?',[$account]);
        if(!$blocked||!in_array($blocked['blocked'],[0,'0'],true))throw new \DomainException('This account is blocked. Contact support.');
    }
    public function offline(string $account):void
    {
        $this->availableAccount($account);
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::id(self::mapping('_CLMN_CONNSTAT_','ConnectStat')).' AS online FROM '.$this->table(self::mapping('_TBL_MS_','MEMB_STAT'),true).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::mapping('_CLMN_MS_MEMBID_','memb___id')).'=?',[$account]);
        if(count($rows)!==1||!in_array($rows[0]['online'],[0,'0'],true))throw new \DomainException('Disconnect your account from the game first.');
        foreach(['CustomAttackOffline','CustomStoreOffline'] as $table){
            if(!$this->columns($table))continue;
            if(!isset($this->columns($table)['Name']))throw new \DomainException('Offline activity cannot be verified.');
            $row=$this->db->fetchOneOrFail('SELECT TOP 1 o.[Name] FROM '.$this->table($table).' o WITH (UPDLOCK,HOLDLOCK) JOIN '.$this->table(self::mapping('_TBL_CHR_','Character')).' c WITH (UPDLOCK,HOLDLOCK) ON c.'.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=o.[Name] WHERE c.'.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).'=?',[$account]);
            if($row)throw new \DomainException('Disable offline attack and offline stores first.');
        }
    }
    public function character(string $name,?string $owner=null,bool $lock=true):array
    {
        if($name===''||strlen($name)>10)throw new \DomainException('Select a character.');
        $sql='SELECT TOP 2 * FROM '.$this->table(self::mapping('_TBL_CHR_','Character')).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?';$args=[$name];
        if($owner!==null){$sql.=' AND '.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).'=?';$args[]=$owner;}
        $rows=$this->db->fetchAllOrFail($sql,$args);
        if(count($rows)!==1)throw new \DomainException('Character not found, ambiguous, or not owned by your account.');
        return $rows[0];
    }
    private array $characterCache = [];
    public function characters(string $account):array
    {
        if(isset($this->characterCache[$account])) {
            return $this->characterCache[$account];
        }
        $chrTable = $this->table(self::mapping('_TBL_CHR_','Character'));
        $accCol = self::mappedId('_CLMN_CHR_ACCID_','AccountID');
        $nameCol = self::mappedId('_CLMN_CHR_NAME_','Name');
        $fields=[];
        foreach(['Name'=>['_CLMN_CHR_NAME_','Name'],'Class'=>['_CLMN_CHR_CLASS_','Class'],'cLevel'=>['_CLMN_CHR_LVL_','cLevel'],'ResetCount'=>['_CLMN_CHR_RSTS_','ResetCount'],'MasterResetCount'=>['_CLMN_CHR_GRSTS_','MasterResetCount']] as $alias=>$mapping)$fields[]=self::mappedId($mapping[0],$mapping[1]).' AS '.self::id($alias);
        try {
            return $this->characterCache[$account] = $this->db->fetchAllOrFail('SELECT '.implode(',',$fields).' FROM '.$chrTable.' WHERE '.$accCol.'=? ORDER BY '.$nameCol,[$account]);
        } catch (\Throwable $e) {
            try {
                $fallbackFields = [
                    $nameCol.' AS [Name]',
                    self::mappedId('_CLMN_CHR_CLASS_','Class').' AS [Class]',
                    self::mappedId('_CLMN_CHR_LVL_','cLevel').' AS [cLevel]',
                    self::mappedId('_CLMN_CHR_RSTS_','ResetCount').' AS [ResetCount]',
                    '0 AS [MasterResetCount]',
                ];
                return $this->characterCache[$account] = $this->db->fetchAllOrFail('SELECT '.implode(',',$fallbackFields).' FROM '.$chrTable.' WHERE '.$accCol.'=? ORDER BY '.$nameCol,[$account]);
            } catch (\Throwable $e2) {
                $fallbackFields = [
                    $nameCol.' AS [Name]',
                    self::mappedId('_CLMN_CHR_CLASS_','Class').' AS [Class]',
                    self::mappedId('_CLMN_CHR_LVL_','cLevel').' AS [cLevel]',
                    '0 AS [ResetCount]',
                    '0 AS [MasterResetCount]',
                ];
                return $this->characterCache[$account] = $this->db->fetchAllOrFail('SELECT '.implode(',',$fallbackFields).' FROM '.$chrTable.' WHERE '.$accCol.'=? ORDER BY '.$nameCol,[$account]);
            }
        }
    }
    public function updateCharacter(string $name,string $owner,array $values):void
    {
        unset($this->characterCache[$owner]);
        $sets=[];$args=[];foreach($values as $column=>$value){$sets[]=self::id($column).'=?';$args[]=$value;}
        $args[]=$name;$args[]=$owner;
        $this->db->executeOrFail('UPDATE '.$this->table(self::mapping('_TBL_CHR_','Character')).' SET '.implode(',',$sets).' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=? AND '.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).'=?',$args);
    }
    /** Separate master records may also retain the account that owns the character. */
    public function transferMasterOwner(string $name,string $seller,string $buyer,?string $index):void
    {
        if(!$this->db->db->inTransaction())throw new \LogicException('Master ownership transfer requires the character transaction.');
        if(!$this->supports('master_progression'))return;
        $table=self::mapping('_TBL_MASTERLVL_','MasterSkillTree');
        if(strcasecmp($table,self::mapping('_TBL_CHR_','Character'))===0)return;
        $columns=$this->columns($table);$owner=self::mapping('_CLMN_ML_ACCID_','AccountID');
        if(!defined('_CLMN_ML_ACCID_')&&!isset($columns[$owner]))return;
        if(!isset($columns[$owner]))throw new \DomainException('Master progression ownership cannot be verified.');
        $key=self::mapping('_CLMN_ML_NAME_','Name');$identity=$name;
        if(defined('_CLMN_ML_CHARIDX_')){
            $key=self::mapping('_CLMN_ML_CHARIDX_','CharacterIndex');$identity=$index;
            if($identity===null)throw new \DomainException('Master progression character identity cannot be verified.');
        }
        if(!isset($columns[$key])||$key===$owner)throw new \DomainException('Master progression identity is not mapped.');
        $query='SELECT TOP 2 * FROM '.$this->table($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($key).'=?';
        $rows=$this->db->fetchAllOrFail($query,[$identity]);
        if(count($rows)>1)throw new \DomainException('Master progression ownership is ambiguous.');
        if(!$rows)return; // A character without master progression needs no new row.
        $current=trim((string)($rows[0][$owner]??''));
        if($current!==''&&strcasecmp($current,$seller)!==0)throw new \DomainException('Master progression belongs to another account.');
        $this->db->executeOrFail('UPDATE '.$this->table($table).' SET '.self::id($owner).'=? WHERE '.self::id($key).'=?',[$buyer,$identity]);
        $saved=$this->db->fetchAllOrFail($query,[$identity]);
        if(count($saved)!==1||trim((string)($saved[0][$owner]??''))!==$buyer)throw new \RuntimeException('Master progression ownership was not transferred.');
        unset($this->characterCache[$seller], $this->characterCache[$buyer]);
    }
    public function transaction(callable $operation)
    {
        if($this->db->db->inTransaction())throw new \LogicException('Character service requires its own transaction.');
        if(!$this->db->db->beginTransaction())throw new \RuntimeException('Could not start service transaction.');
        try{$result=$operation();$this->currencies->assertTransactionActive();if(!$this->db->db->commit())throw new \RuntimeException('Could not save the operation.');return $result;}
        catch(\Throwable $error){if($this->db->db->inTransaction())$this->db->db->rollBack();throw $error;}
    }
}
