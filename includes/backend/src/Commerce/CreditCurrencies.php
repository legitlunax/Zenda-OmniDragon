<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Game\Schema;

/**
 * Currency definitions and wallet changes from Credits Configurations.
 * Qualified tables keep every wallet write on the caller's transaction connection.
 *
 * This is the legacy configurable-currency wallet, and it owns one thing:
 * the coins this installation configured in `ZendaWeb_CREDITS_CONFIG`. Each
 * row says which table holds the balance, which column holds it, whose
 * balance it is and what the coin is called. A currency is named by that
 * row's id, in a `credit:<id>` reference.
 *
 * Commerce Core owns the vocabulary around it: which currencies exist, the
 * code a player sees, the owner, the ceiling and the store default. A
 * Commerce Core currency that is bound to a legacy configuration asks this
 * wallet where the money lives and then reads and writes it through Commerce
 * Core's own provider, so a bound coin has one physical wallet and one
 * transaction discipline. The features that still name a currency as
 * `credit:<id>` - the VIP store, gift codes, the lottery, community rewards,
 * the Discord link, the character market, Castle Siege and the Xsolla
 * service - move money through this wallet directly.
 *
 * The boundary is written down in
 * `dev/docs/COMMERCE-CURRENCY-OWNERSHIP-2026-10-22.md`. Whether the two
 * wallets are converged is an operator decision; nothing here changes the
 * behaviour of either one.
 */
final class CreditCurrencies
{
    private $db;
    private array $settings;
    private string $origin;
    private ?array $configs=null;
    private array $metadata=[];
    private $usageConfiguration;

    public function __construct($database=null,?array $settings=null,string $origin='MuOnline',?callable $usageConfiguration=null)
    {
        // ZendaWeb is accepted because the community earning sources keep their
        // wallets on the web connection, and qualifiedTable() already treats it as a
        // currency database. The constructor used to reject a legitimate owner.
        if(!in_array($origin,['MuOnline','Me_MuOnline','ZendaWeb'],true))throw new \InvalidArgumentException('Invalid currency connection.');
        $this->db=$database??\Connection::Database($origin);
        $this->settings=$settings??\backend()->config()->legacy();
        $this->origin=$origin;
        // Transitional callers retain their configuration source; SDK composition supplies its own.
        $this->usageConfiguration=$usageConfiguration??static function(string $name):array{return \backend()->config()->json($name,[]);};
    }
    public static function reference(int $id):string
    {
        if($id<1||$id>2147483647)throw new \DomainException('Select a configured currency.');
        return 'credit:'.$id;
    }
    private static function configId($reference):int
    {
        if(is_int($reference))return self::configId(self::reference($reference));
        if(!is_string($reference)||!preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D',$reference,$match))throw new \DomainException('Select a currency from Credits Configurations.');
        $id=filter_var($match[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if($id===false)throw new \DomainException('Invalid currency configuration.');
        return $id;
    }
    private static function identifier(string $name):string
    {
        if(preg_match('/\A\[[A-Za-z_][A-Za-z0-9_]{0,127}\]\z/D',$name))$name=substr($name,1,-1);
        if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$name))throw new \DomainException('Invalid currency database identifier.');
        return '['.$name.']';
    }
    private static function tableParts(string $table):array
    {
        $parts=explode('.',$table);
        if(count($parts)===1)array_unshift($parts,'dbo');
        if(count($parts)!==2)throw new \DomainException('Invalid currency table.');
        foreach($parts as &$part){
            if(!preg_match('/\A(?:[A-Za-z_][A-Za-z0-9_]{0,127}|\[[A-Za-z_][A-Za-z0-9_]{0,127}\])\z/D',$part))throw new \DomainException('Invalid currency table.');
            $part=trim($part,'[]');self::identifier($part);
        }unset($part);
        return $parts;
    }
    public function qualifiedTable(string $logicalDatabase,string $table):string
    {
        if(!in_array($logicalDatabase,['MuOnline','Me_MuOnline','ZendaWeb'],true))throw new \DomainException('Invalid currency database.');
        if($logicalDatabase==='ZendaWeb') {
            $use3 = !empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB']);
            $db3 = (string)($this->settings['SQL_DB_3_NAME'] ?? $this->settings['SQL_DB_WEB_NAME'] ?? '');
            $database = $use3 && $db3 !== '' ? $db3 : (!empty($this->settings['SQL_USE_2_DB']) ? (string)($this->settings['SQL_DB_2_NAME'] ?? '') : (string)($this->settings['SQL_DB_NAME'] ?? ''));
        } else {
            $key=$logicalDatabase==='Me_MuOnline'&&!empty($this->settings['SQL_USE_2_DB'])?'SQL_DB_2_NAME':'SQL_DB_NAME';
            $database=(string)($this->settings[$key]??'');
        }
        // Database names come from installation settings, and are quoted as identifiers.
        if($database===''||strlen($database)>128||preg_match('/[\x00-\x1f\x7f]/',$database))throw new \DomainException('Currency database settings are unavailable.');
        [$schema,$name]=self::tableParts($table);
        return '['.str_replace(']',']]',$database).'].'.self::identifier($schema).'.'.self::identifier($name);
    }
    private static function constant(string $name,string $fallback):string{return defined($name)?(string)constant($name):$fallback;}
    /** Native identifiers belong to the active contract; website ledger names stay deployment-owned. */
    private static function gameMapping(string $name,string $fallback):string
    { return Schema::reviewed($name,$fallback); }
    private function configTable():string
    {
        $logical = (!empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB'])) ? 'ZendaWeb' : 'Me_MuOnline';
        return $this->qualifiedTable($logical,self::constant('ZendaWeb_CREDITS_CONFIG','ZendaWeb_CREDITS_CONFIG'));
    }
    private function validate(array $row):array
    {
        self::reference((int)($row['config_id']??0));
        if(!in_array($row['config_database']??null,['MuOnline','Me_MuOnline','ZendaWeb'],true)||!in_array($row['config_user_col_id']??null,['username','userid','email','character'],true)||!in_array($row['config_checkonline']??null,[0,1,'0','1'],true))throw new \DomainException('Unsupported currency configuration.');
        self::tableParts((string)($row['config_table']??''));
        foreach(['config_credits_col','config_user_col'] as $key){
            self::identifier((string)($row[$key]??''));$row[$key]=trim($row[$key],'[]');
        }
        if(strcasecmp($row['config_credits_col'],$row['config_user_col'])===0)throw new \DomainException('Currency balance and owner columns must differ.');
        return $row;
    }
    public function catalog(bool $accountOnly=true):array
    {
        if($this->configs===null){
            $configs=[];
            foreach($this->db->fetchAllOrFail('SELECT * FROM '.$this->configTable().' ORDER BY config_id ASC') as $row){
                $row=$this->validate($row);$configs[(int)$row['config_id']]=$row;
            }
            $this->configs=$configs;
        }
        return $accountOnly?array_filter($this->configs,static function(array $row):bool{return $row['config_user_col_id']!=='character';}):$this->configs;
    }
    public function choices(bool $accountOnly=true):array
    {
        $choices=[];
        foreach($this->catalog($accountOnly) as $id=>$row)$choices[self::reference($id)]=(string)$row['config_title'];
        return $choices;
    }
    public function resolve($reference):array
    {
        $id=self::configId($reference);$rows=$this->catalog(false);
        if(!isset($rows[$id]))throw new \DomainException('This currency configuration is no longer available.');
        return $rows[$id];
    }
    /**
     * The reference of the configured currency that carries this name.
     *
     * A configuration saved before the references existed names its currency
     * by the title the administrator typed or by the column it lives in, so
     * the name is the name the website still answers to. The name is matched
     * without regard to its case, and a name that belongs to no configuration
     * has no reference.
     */
    public function referenceForName(string $name):?string
    {
        $name=strtolower(trim($name));
        if($name==='')return null;
        $found=null;
        foreach($this->catalog(false) as $id=>$row){
            $title=strtolower(trim((string)($row['config_title']??'')));
            $column=strtolower(trim((string)($row['config_credits_col']??'')));
            if($title!==$name&&$column!==$name)continue;
            if($found!==null)throw new \DomainException('Two configured currencies carry the same name.');
            $found=self::reference((int)$id);
        }
        return $found;
    }
    /** Reward snapshots are checked against the current locked definition, never the request cache. */
    public function assertSavedDestination($reference,array $destination):void
    {
        if(!$this->db->db->inTransaction())throw new \LogicException('Currency destination checks require the caller transaction.');
        $id=self::configId($reference);
        $rows=$this->db->fetchAllOrFail('SELECT * FROM '.$this->configTable().' WITH (UPDLOCK,HOLDLOCK) WHERE config_id=?',[$id]);
        if(count($rows)!==1)throw new \DomainException('The saved reward currency is no longer configured.');
        $current=$this->validate($rows[0]);
        foreach(['config_database','config_table','config_credits_col','config_user_col','config_user_col_id'] as $key)
            if(!array_key_exists($key,$destination)||$current[$key]!==$destination[$key])throw new \DomainException('The reward currency mapping has changed. Contact the administrator.');
    }
    /** Compatibility uses the old physical mapping, never the currency's title. */
    public function legacyReference(string $type,array $shopConfig):string
    {
        $defaults=['wcoinc'=>'WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud'];
        if(!isset($defaults[$type]))throw new \DomainException('Invalid currency reference.');
        $table=self::tableParts((string)($shopConfig['cashshop_table']??'CashShopData'));
        $owner=(string)($shopConfig['cashshop_id_col']??'AccountID');
        $column=(string)($shopConfig['cashshop_coin_col_'.$type]??$defaults[$type]);
        $matches=[];
        foreach($this->catalog() as $id=>$row){
            if($row['config_database']==='MuOnline'&&$row['config_user_col_id']==='username'&&strcasecmp(implode('.',self::tableParts($row['config_table'])),implode('.',$table))===0&&strcasecmp($row['config_user_col'],$owner)===0&&strcasecmp($row['config_credits_col'],$column)===0)$matches[]=self::reference($id);
        }
        if(count($matches)!==1)throw new \DomainException('The legacy currency requires one matching definition in Credits Configurations.');
        return $matches[0];
    }
    private function account(string $username,bool $lock=false):array
    {
        if(!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D',$username))throw new \DomainException('Invalid account.');
        $table=$this->qualifiedTable('Me_MuOnline',self::gameMapping('_TBL_MI_','MEMB_INFO'));
        $name=self::identifier(self::gameMapping('_CLMN_USERNM_','memb___id'));
        $id=self::identifier(self::gameMapping('_CLMN_MEMBID_','memb_guid'));
        $email=self::identifier(self::gameMapping('_CLMN_EMAIL_','mail_addr'));
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.$name.' AS username,'.$id.' AS user_id,'.$email.' AS email FROM '.$table.($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.$name.'=?',[$username]);
        if(count($rows)!==1)throw new \DomainException('Account not found or ambiguous.');
        return $rows[0];
    }
    public function lockAccount(string $username):array
    {
        if(!$this->db->db->inTransaction())throw new \LogicException('Account locking requires the caller transaction.');
        return $this->account($username,true);
    }
    /** Some legacy ODBC drivers retain PDO transaction state after a trigger rollback. */
    public function assertTransactionActive():void
    {
        $state=$this->db->fetchOneOrFail('SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state');
        if((int)($state['transaction_count']??0)<1||(int)($state['transaction_state']??0)!==1)throw new \RuntimeException('The currency transaction was rolled back or cannot be committed.');
    }
    public function usernameForId(int $id):string
    {
        if($id<1)throw new \DomainException('Invalid account.');
        $table=$this->qualifiedTable('Me_MuOnline',self::gameMapping('_TBL_MI_','MEMB_INFO'));
        $name=self::identifier(self::gameMapping('_CLMN_USERNM_','memb___id'));$key=self::identifier(self::gameMapping('_CLMN_MEMBID_','memb_guid'));
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.$name.' AS username FROM '.$table.' WHERE '.$key.'=?',[$id]);
        if(count($rows)!==1||!is_string($rows[0]['username']??null))throw new \DomainException('Account not found or ambiguous.');
        return $rows[0]['username'];
    }
    private function recipient(array $config,array $account,?string $character,bool $lock)
    {
        switch($config['config_user_col_id']){
            case 'username':return $account['username'];
            case 'userid':
                $id=filter_var($account['user_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
                if($id===false)throw new \DomainException('The currency account ID is unavailable.');
                return $id;
            case 'email':
                $email=$account['email'];
                if(!is_string($email)||filter_var($email,FILTER_VALIDATE_EMAIL)===false)throw new \DomainException('The currency account email is unavailable.');
                $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier(self::gameMapping('_CLMN_USERNM_','memb___id')).' FROM '.$this->qualifiedTable('Me_MuOnline',self::gameMapping('_TBL_MI_','MEMB_INFO')).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::identifier(self::gameMapping('_CLMN_EMAIL_','mail_addr')).'=?',[$email]);
                if(count($rows)!==1)throw new \DomainException('The configured currency email belongs to multiple accounts.');
                return $email;
            case 'character':
                if($character===null||!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D',$character))throw new \DomainException('Select a character for this currency.');
                $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier(self::gameMapping('_CLMN_CHR_NAME_','Name')).' AS name FROM '.$this->qualifiedTable('MuOnline',self::gameMapping('_TBL_CHR_','Character')).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::identifier(self::gameMapping('_CLMN_CHR_NAME_','Name')).'=? AND '.self::identifier(self::gameMapping('_CLMN_CHR_ACCID_','AccountID')).'=?',[$character,$account['username']]);
                if(count($rows)!==1)throw new \DomainException('This character does not belong to the account.');
                return $rows[0]['name'];
        }
        throw new \DomainException('Unsupported currency owner.');
    }
    private static function whole($value):int
    {
        if($value===null||$value==='')return 0;
        $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>PHP_INT_MAX]]);
        if($number===false)throw new \DomainException('The currency balance is not a supported non-negative whole number.');
        return $number;
    }
    /**
     * Currencies the backend discovered on the loaded database.
     *
     * Native values (Character Zen, Warehouse Zen) and custom shop coins alike
     * come from schema discovery, so callers never have to name a currency code.
     * Codes are upper-cased to match the VARCHAR currency columns that store them.
     *
     * @return array<string, array{code:string,label:string,scope:string}>
     */
    public static function discovered(): array
    {
        $registryClass = 'WebEngine\\Backend\\Database\\Universal\\CapabilityRegistry';
        if (!class_exists($registryClass, false)) {
            return [];
        }
        $registry = $registryClass::active();
        if ($registry === null) {
            return [];
        }
        $discovered = [];
        foreach ($registry->currencies() as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $code = strtoupper(trim((string)($entry['code'] ?? '')));
            if ($code === '') {
                continue;
            }
            $discovered[$code] = [
                'code' => $code,
                'label' => (string)($entry['label'] ?? $code),
                'scope' => (string)($entry['scope'] ?? ''),
            ];
        }
        return $discovered;
    }

    public function balance($reference,string $username,?string $character=null):int
    {
        return $this->balanceSnapshot($reference,$username,$character)['balance'];
    }
    /**
     * The balance of one configured currency for an explicit owner value.
     *
     * The configured balance column and the configured owner column decide the
     * read, and the owner value is the one the caller already holds: the
     * account name, the account ID or the account email, exactly as the
     * configuration names it. A wallet that does not exist yet has no balance
     * and is reported as zero, and an owner that matches more than one wallet
     * is refused instead of being read as one of them.
     */
    public function balanceForOwner($reference,$owner):int
    {
        if(!is_int($owner)&&!is_string($owner))throw new \DomainException('The currency owner is unavailable.');
        $config=$this->resolve($reference);
        $table=$this->qualifiedTable($config['config_database'],$config['config_table']);
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier($config['config_credits_col']).' AS balance FROM '.$table.' WHERE '.self::identifier($config['config_user_col']).'=?',[$owner]);
        if(count($rows)>1)throw new \DomainException('The currency balance owner is ambiguous.');
        return $rows?self::whole($rows[0]['balance']):0;
    }
    /** Shared owner resolution and balance state for administration, on the caller's connection. */
    public function balanceSnapshot($reference,string $username,?string $character=null,bool $lock=false):array
    {
        if($lock&&!$this->db->db->inTransaction())throw new \LogicException('Currency balance locking requires the caller transaction.');
        if($lock){
            $id=self::configId($reference);
            $definitions=$this->db->fetchAllOrFail('SELECT * FROM '.$this->configTable().' WITH (HOLDLOCK) WHERE config_id=?',[$id]);
            if(count($definitions)!==1)throw new \DomainException('Currency configuration is unavailable.');
            $config=$this->validate($definitions[0]);
            if($this->configs!==null)$this->configs[$id]=$config;
        }else $config=$this->resolve($reference);
        $account=$this->account($username,$lock);$owner=$this->recipient($config,$account,$character,$lock);
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier($config['config_credits_col']).' AS balance FROM '.$this->qualifiedTable($config['config_database'],$config['config_table']).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::identifier($config['config_user_col']).'=?',[$owner]);
        if(count($rows)>1)throw new \DomainException('The currency balance owner is ambiguous.');
        return ['config'=>$config,'identifier'=>$owner,'exists'=>count($rows)===1,'balance'=>$rows?self::whole($rows[0]['balance']):0];
    }
    /** Legacy AdminCP/API callers supply the owner identifier instead of an account name. */
    public function adjustIdentifier($reference,$identifier,int $delta,string $source='credits-system'):int
    {
        $config=$this->resolve($reference);$character=null;
        if($config['config_user_col_id']==='username')$username=(string)$identifier;
        elseif($config['config_user_col_id']==='userid'){
            $id=filter_var($identifier,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if($id===false)throw new \DomainException('Invalid currency account ID.');
            $username=$this->usernameForId($id);
        }elseif($config['config_user_col_id']==='email'){
            if(!is_string($identifier)||filter_var($identifier,FILTER_VALIDATE_EMAIL)===false)throw new \DomainException('Invalid currency account email.');
            $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier(self::gameMapping('_CLMN_USERNM_','memb___id')).' AS username FROM '.$this->qualifiedTable('Me_MuOnline',self::gameMapping('_TBL_MI_','MEMB_INFO')).' WHERE '.self::identifier(self::gameMapping('_CLMN_EMAIL_','mail_addr')).'=?',[$identifier]);
            if(count($rows)!==1)throw new \DomainException('The currency account email is missing or ambiguous.');
            $username=$rows[0]['username'];
        }else{
            if(!is_string($identifier)||!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D',$identifier))throw new \DomainException('Invalid currency character.');
            $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier(self::gameMapping('_CLMN_CHR_ACCID_','AccountID')).' AS username FROM '.$this->qualifiedTable('MuOnline',self::gameMapping('_TBL_CHR_','Character')).' WHERE '.self::identifier(self::gameMapping('_CLMN_CHR_NAME_','Name')).'=?',[$identifier]);
            if(count($rows)!==1)throw new \DomainException('The currency character is missing or ambiguous.');
            $username=$rows[0]['username'];$character=$identifier;
        }
        return $this->adjust($reference,(string)$username,$delta,$source,$character);
    }
    private function columns(array $config):array
    {
        $key=$config['config_database'].':'.$config['config_table'];
        if(!isset($this->metadata[$key])){
            [$schema,$name]=self::tableParts($config['config_table']);
            $prefix=substr($this->qualifiedTable($config['config_database'],'dbo.placeholder'),0,-strlen('[dbo].[placeholder]'));
            $rows=$this->db->fetchAllOrFail('SELECT c.name AS [name],t.name AS [type],c.precision AS [precision],c.scale AS [scale],c.is_computed AS computed,c.is_identity AS identity_col,c.is_nullable AS nullable,c.default_object_id AS default_id FROM '.$prefix.'sys.columns c JOIN '.$prefix.'sys.tables o ON o.object_id=c.object_id JOIN '.$prefix.'sys.schemas s ON s.schema_id=o.schema_id JOIN '.$prefix.'sys.types t ON t.user_type_id=c.user_type_id WHERE s.name=? AND o.name=?',[$schema,$name]);
            $this->metadata[$key]=array_column($rows,null,'name');
        }
        return $this->metadata[$key];
    }
    private function maximum(array $column):int
    {
        if(!empty($column['computed'])||!empty($column['identity_col']))throw new \DomainException('This currency balance column cannot be changed.');
        $type=strtolower($column['type']??'');$maximum=['tinyint'=>255,'smallint'=>32767,'int'=>2147483647,'bigint'=>PHP_INT_MAX];
        if(isset($maximum[$type]))return $maximum[$type];
        if(in_array($type,['decimal','numeric'],true)&&(int)$column['scale']===0&&(int)$column['precision']>0)return (int)$column['precision']>=19?PHP_INT_MAX:(int)str_repeat('9',(int)$column['precision']);
        throw new \DomainException('Configured currencies require a whole-number balance column.');
    }
    /** Read-only destination metadata; does not read or change player balances. */
    public function inspect($reference):array
    {
        return $this->inspectConfig($this->resolve($reference));
    }
    private function inspectConfig(array $config):array
    {
        $columns=$this->columns($config);
        if(!isset($columns[$config['config_credits_col']],$columns[$config['config_user_col']]))throw new \DomainException('The configured currency columns are unavailable.');
        return ['reference'=>self::reference((int)$config['config_id']),'title'=>$config['config_title'],'owner_type'=>$config['config_user_col_id'],'maximum'=>$this->maximum($columns[$config['config_credits_col']]),'offline_required'=>(bool)$config['config_checkonline']];
    }
    private function offline(string $username):void
    {
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.self::identifier(self::gameMapping('_CLMN_CONNSTAT_','ConnectStat')).' AS online FROM '.$this->qualifiedTable('Me_MuOnline',self::gameMapping('_TBL_MS_','MEMB_STAT')).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::identifier(self::gameMapping('_CLMN_MS_MEMBID_','memb___id')).'=?',[$username]);
        if(count($rows)!==1||!in_array($rows[0]['online'],[0,'0'],true))throw new \DomainException('Disconnect from the game before changing this currency.');
        foreach(['CustomAttackOffline','CustomStoreOffline'] as $activity){
            if(!$this->exists('MuOnline',$activity))continue;
            $columns=$this->columns(['config_database'=>'MuOnline','config_table'=>$activity]);
            if(!isset($columns['Name']))throw new \DomainException('Offline game activity could not be verified.');
            $character=self::gameMapping('_TBL_CHR_','Character');$name=self::identifier(self::gameMapping('_CLMN_CHR_NAME_','Name'));$owner=self::identifier(self::gameMapping('_CLMN_CHR_ACCID_','AccountID'));
            $active=$this->db->fetchOneOrFail('SELECT TOP 1 o.[Name] FROM '.$this->qualifiedTable('MuOnline',$activity).' o WITH (UPDLOCK,HOLDLOCK) JOIN '.$this->qualifiedTable('MuOnline',$character).' c WITH (UPDLOCK,HOLDLOCK) ON c.'.$name.'=o.[Name] WHERE c.'.$owner.'=?',[$username]);
            if($active!==null)throw new \DomainException('Disable offline attack and offline stores before changing this currency.');
        }
    }
    private function createBalance(array $config,array $account,$owner,array $columns):void
    {
        $fields=[$config['config_user_col'],$config['config_credits_col']];$values=[$owner,0];
        [, $name]=self::tableParts($config['config_table']);
        if(strcasecmp($name,self::constant('ZendaWeb_VOTESHOP_POINTS','ZendaWeb_VOTESHOP_POINTS'))===0&&isset($columns['username'])&&!in_array('username',$fields,true)){$fields[]='username';$values[]=$account['username'];}
        foreach($columns as $column=>$definition){
            if(!in_array($column,$fields,true)&&empty($definition['nullable'])&&empty($definition['computed'])&&empty($definition['identity_col'])&&empty($definition['default_id']))throw new \DomainException('This currency balance must first be created by the game server.');
        }
        $this->db->executeOrFail('INSERT INTO '.$this->qualifiedTable($config['config_database'],$config['config_table']).' ('.implode(',',array_map([self::class,'identifier'],$fields)).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).')',$values);
    }
    /** Caller-owned transactions are neither committed nor rolled back here. */
    public function adjust($reference,string $username,int $delta,string $source='commerce',?string $character=null):int
    {
        if($delta===0)return $this->balance($reference,$username,$character);
        if($delta < -2147483647||$delta>2147483647)throw new \DomainException('The currency amount exceeds the supported transaction limit.');
        if($source===''||strlen($source)>50||preg_match('/[\x00-\x1f\x7f]/',$source))throw new \InvalidArgumentException('Invalid currency transaction source.');
        $id=self::configId($reference);$pdo=$this->db->db;$owns=!$pdo->inTransaction();
        if($owns&&!$pdo->beginTransaction())throw new \RuntimeException('Could not start the currency transaction.');
        try {
            $account=$this->account($username,true);
            $rows=$this->db->fetchAllOrFail('SELECT * FROM '.$this->configTable().' WITH (HOLDLOCK) WHERE config_id=?',[$id]);
            if(count($rows)!==1)throw new \DomainException('Currency configuration is unavailable.');
            $config=$this->validate($rows[0]);
            if((int)$config['config_checkonline']===1)$this->offline($account['username']);
            $owner=$this->recipient($config,$account,$character,true);$columns=$this->columns($config);
            if(!isset($columns[$config['config_credits_col']],$columns[$config['config_user_col']]))throw new \DomainException('The configured currency columns are unavailable.');
            $maximum=$this->maximum($columns[$config['config_credits_col']]);
            $table=$this->qualifiedTable($config['config_database'],$config['config_table']);$balanceColumn=self::identifier($config['config_credits_col']);$ownerColumn=self::identifier($config['config_user_col']);
            $select='SELECT TOP 2 '.$balanceColumn.' AS balance FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$ownerColumn.'=?';
            $balances=$this->db->fetchAllOrFail($select,[$owner]);
            if(count($balances)>1)throw new \DomainException('The currency balance owner is ambiguous.');
            if(!$balances){
                if($delta<0)throw new \DomainException('Insufficient currency balance.');
                $this->createBalance($config,$account,$owner,$columns);$current=0;
            }else $current=self::whole($balances[0]['balance']);
            if($current>$maximum||($delta>0&&$current>$maximum-$delta))throw new \DomainException('The currency balance would exceed its column limit.');
            if($delta<0&&$current<-$delta)throw new \DomainException('Insufficient currency balance.');
            $next=$current+$delta;
            $timestamp=isset($columns['updated_at'])&&empty($columns['updated_at']['computed'])&&in_array(strtolower($columns['updated_at']['type']),['datetime','datetime2','smalldatetime','datetimeoffset'],true)?', [updated_at]=GETDATE()':'';
            $this->db->executeOrFail('UPDATE '.$table.' SET '.$balanceColumn.'=COALESCE('.$balanceColumn.',0)+?'.$timestamp.' WHERE '.$ownerColumn.'=?',[$delta,$owner]);
            $confirmed=$this->db->fetchAllOrFail($select,[$owner]);
            if(count($confirmed)!==1||self::whole($confirmed[0]['balance'])!==$next)throw new \RuntimeException('The currency update was not persisted.');
            $ip=is_string($_SERVER['REMOTE_ADDR']??null)&&filter_var($_SERVER['REMOTE_ADDR'],FILTER_VALIDATE_IP)?$_SERVER['REMOTE_ADDR']:'0.0.0.0';
            $this->db->executeOrFail('INSERT INTO '.$this->qualifiedTable('ZendaWeb',self::constant('ZendaWeb_CREDITS_LOGS','ZendaWeb_CREDITS_LOGS')).' (log_config,log_identifier,log_credits,log_transaction,log_date,log_inadmincp,log_module,log_ip) VALUES (?,?,?,?,?,?,?,?)',[$config['config_title'],(string)$owner,abs($delta),$delta>0?'add':'subtract',time(),defined('access')&&constant('access')==='admincp'?1:0,$source,$ip]);
            $this->assertTransactionActive();
            if($owns&&!$pdo->commit())throw new \RuntimeException('Could not commit the currency update.');
            return $next;
        }catch(\Throwable $error){
            if($owns&&$pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }
    private function exists(string $logical,string $table):bool
    {
        $row=$this->db->fetchOneOrFail('SELECT OBJECT_ID(?,?) AS object_id',[$this->qualifiedTable($logical,$table),'U']);
        return !empty($row['object_id']);
    }
    /** References protect purchased destinations and configured reward balances. */
    public function usage($reference):array
    {
        $config=$this->resolve($reference);$reference=self::reference((int)$config['config_id']);$used=[];
        $shop=($this->usageConfiguration)('vipshop');
        $community=($this->usageConfiguration)('voteshop');
        if(!is_array($shop)||!is_array($community))throw new \RuntimeException('Currency usage configuration is unavailable.');
        $matches=function($value)use($reference,$shop):bool{
            if($value===$reference)return true;
            if(!is_string($value)||strpos($value,'credit:')===0)return false;
            try{return $this->legacyReference($value,$shop)===$reference;}catch(\DomainException $ignored){return false;}
        };
        foreach($shop['coins']??[] as $pack)if(is_array($pack)&&$matches($pack['credit_type']??null)){$used[]='VIP Store packages';break;}
        if(($community['points_credit_config']??'')===$reference)$used[]='Community Rewards earning and spending';
        foreach($community['coin_rewards']??[] as $reward)if(is_array($reward)&&$matches($reward['credit_type']??null)){$used[]='Community Rewards packages';break;}
        $legacy=[];
        foreach(['wcoinc','wcoinp','goblinpoint','ruud'] as $type)if($matches($type))$legacy[]=$type;
        $references=array_merge([$reference],$legacy);$placeholders=implode(',',array_fill(0,count($references),'?'));
        foreach([
            ['ZendaWeb',self::constant('ZendaWeb_VIPSHOP_ORDERS','ZendaWeb_VIPSHOP_ORDERS'),'Saved store purchases'],
            ['ZendaWeb',self::constant('ZendaWeb_VOTESHOP_REDEMPTIONS','ZendaWeb_VOTESHOP_REDEMPTIONS'),'Saved reward deliveries']
        ] as [$database,$table,$label]){
            if(!$this->exists($database,$table))continue;
            if($this->db->fetchOneOrFail('SELECT TOP 1 credits_type FROM '.$this->qualifiedTable($database,$table).' WHERE credits_type IN ('.$placeholders.')',$references)!==null)$used[]=$label;
        }
        foreach(['ZendaWeb_VOTESHOP_VOTE_LOG','ZendaWeb_VOTESHOP_REDEMPTIONS','ZendaWeb_SOCIAL_SHARES','ZendaWeb_DISCORD_LINKS'] as $name){
            $table=self::constant($name,$name);
            if(!$this->exists('ZendaWeb',$table))continue;
            $columns=$this->columns(['config_database'=>'ZendaWeb','config_table'=>$table]);
            if(isset($columns['credit_reference'])&&$this->db->fetchOneOrFail('SELECT TOP 1 credit_reference FROM '.$this->qualifiedTable('ZendaWeb',$table).' WHERE credit_reference=?',[$reference])!==null){
                $used[]='Saved community earning and spending history';break;
            }
        }
        if($this->exists('MuOnline','ZendaWeb_CHARACTER_MARKET_V2')&&$this->db->fetchOneOrFail('SELECT TOP 1 credit_reference FROM '.$this->qualifiedTable('MuOnline','ZendaWeb_CHARACTER_MARKET_V2').' WHERE credit_reference=?',[$reference])!==null)$used[]='Saved character market listings';
        if($this->exists('MuOnline','ZendaWeb_GIFT_CODES_V2')&&$this->db->fetchOneOrFail('SELECT TOP 1 id FROM '.$this->qualifiedTable('MuOnline','ZendaWeb_GIFT_CODES_V2').' WHERE rewards LIKE ?', ['%"reference":"'.$reference.'"%'])!==null)$used[]='Saved gift code rewards';
        foreach(['ZendaWeb_LOTTERIES'=>'prizes','ZendaWeb_LOTTERY_AWARDS'=>'rewards'] as $table=>$column){
            if($this->exists('MuOnline',$table)&&$this->db->fetchOneOrFail('SELECT TOP 1 id FROM '.$this->qualifiedTable('MuOnline',$table).' WHERE '.$column.' LIKE ?',['%"reference":"'.$reference.'"%'])!==null){$used[]='Saved lottery prizes and claims';break;}
        }
        return $used;
    }
    public function assertDefinitionChangeAllowed(int $id,?array $replacement=null):void
    {
        $rows=$this->db->fetchAllOrFail('SELECT * FROM '.$this->configTable().' WITH (UPDLOCK,HOLDLOCK) WHERE config_id=?',[$id]);
        if(count($rows)!==1)throw new \DomainException('Currency configuration not found.');
        $existing=$this->validate($rows[0]);
        if($replacement!==null){
            $changed=false;
            foreach(['config_database','config_table','config_credits_col','config_user_col','config_user_col_id'] as $key){
                $before=$key==='config_table'?implode('.',self::tableParts($existing[$key])):(string)$existing[$key];
                $after=$key==='config_table'?implode('.',self::tableParts((string)($replacement[$key]??''))):(string)($replacement[$key]??'');
                if(strcasecmp($before,$after)!==0)$changed=true;
            }
            if(!$changed)return;
        }
        $usage=$this->usage(self::reference($id));
        if($usage)throw new \DomainException('This currency mapping is used by '.implode(', ',$usage).'. Keep its destination for saved purchases and rewards; create a new currency configuration for a different balance.');
    }
}
