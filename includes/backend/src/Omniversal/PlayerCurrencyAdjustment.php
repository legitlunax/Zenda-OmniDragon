<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Game\Schema;

/** Configured currency adjustments and their logs share one SQL Server transaction. */
final class PlayerCurrencyAdjustment implements PlayerCurrencyAdjustmentInterface
{
    private $pdo;
    private string $accountPrefix='';
    private string $webPrefix='';
    private array $metadata=[];

    public function __construct($gamePdo,array $web)
    {
        $this->pdo=$gamePdo;
        if(!empty($web['SQL_USE_2_DB']))$this->accountPrefix=self::id((string)($web['SQL_DB_2_NAME']??'')).'.';
        $use3 = !empty($web['SQL_USE_3_DB']) || !empty($web['SQL_USE_WEB_DB']);
        $db3 = (string)($web['SQL_DB_3_NAME'] ?? $web['SQL_DB_WEB_NAME'] ?? '');
        $this->webPrefix = ($use3 && $db3 !== '') ? self::id($db3).'.' : $this->accountPrefix;
    }
    /**
     * One identifier of the authority in force.
     *
     * The authority in force owns the identifier. An activated draft that
     * does not review it refuses, because a balance write must never name a
     * column the authority never reviewed, and the offline proof must never
     * join on a guessed key. A legacy installation keeps the profile
     * identifier it always had.
     */
    private static function mapping(string $name,string $fallback):string{return Schema::reviewed($name,$fallback);}
    /** A deployment constant of the website tables. Not a game mapping. */
    private static function constant(string $name,string $fallback):string{return defined($name)?(string)constant($name):$fallback;}
    private static function id(string $name):string
    {if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$name))throw new \DomainException('Invalid currency database identifier.');return '['.$name.']';}
    private function table(string $name,bool $account=false):string
    {
        $prefix = preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $name) ? $this->webPrefix : ($account ? $this->accountPrefix : '');
        return $prefix.'dbo.'.self::id($name);
    }
    private function statement(string $sql,array $parameters=[])
    {
        $statement=$this->pdo->prepare($sql);
        if(!$statement||!$statement->execute($parameters))throw new \RuntimeException('The currency database operation failed.');
        return $statement;
    }
    private function rows(string $sql,array $parameters=[]):array
    {$statement=$this->statement($sql,$parameters);try{return $statement->fetchAll(\PDO::FETCH_ASSOC);}finally{$statement->closeCursor();}}
    private function write(string $sql,array $parameters=[]):void
    {$statement=$this->statement($sql,$parameters);$statement->closeCursor();}
    private function columns(string $table,bool $account=false):array
    {
        self::id($table);$key=($account?'account:':'game:').$table;
        if(!isset($this->metadata[$key])){
            $prefix = preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $table) ? $this->webPrefix : ($account ? $this->accountPrefix : '');
            $rows=$this->rows('SELECT c.name AS COLUMN_NAME,t.name AS DATA_TYPE,c.precision AS NUMERIC_PRECISION,c.scale AS NUMERIC_SCALE,c.max_length AS MAX_LENGTH,c.is_computed AS IS_COMPUTED,c.is_identity AS IS_IDENTITY FROM '.$prefix.'sys.columns c JOIN '.$prefix.'sys.tables o ON o.object_id=c.object_id JOIN '.$prefix.'sys.schemas s ON s.schema_id=o.schema_id JOIN '.$prefix.'sys.types t ON t.user_type_id=c.user_type_id WHERE s.name=? AND o.name=?',['dbo',$table]);
            $this->metadata[$key]=array_column($rows,null,'COLUMN_NAME');
        }
        return $this->metadata[$key];
    }
    private function requireColumns(string $table,array $columns,bool $account=false):array
    {
        $metadata=$this->columns($table,$account);
        foreach($columns as $column)if(!isset($metadata[$column]))throw new \DomainException('A required currency database column is unavailable.');
        return $metadata;
    }
    private static function maximum(array $column):string
    {
        if(!empty($column['IS_COMPUTED'])||!empty($column['IS_IDENTITY']))throw new \DomainException('The configured balance column cannot be edited.');
        $type=strtolower((string)($column['DATA_TYPE']??''));
        $maxima=['bit'=>'1','tinyint'=>'255','smallint'=>'32767','int'=>'2147483647','bigint'=>'9223372036854775807'];
        if(isset($maxima[$type]))return $maxima[$type];
        if(in_array($type,['decimal','numeric'],true)&&isset($column['NUMERIC_SCALE'],$column['NUMERIC_PRECISION'])&&(int)$column['NUMERIC_SCALE']===0&&(int)$column['NUMERIC_PRECISION']>=1&&(int)$column['NUMERIC_PRECISION']<=38)return str_repeat('9',(int)$column['NUMERIC_PRECISION']);
        throw new \DomainException('The currency balance requires a supported whole-number database column.');
    }
    private function configuration(int $id,bool $lock):array
    {
        if($id<1)throw new \DomainException('Select an existing currency configuration.');
        $table=self::constant('ZendaWeb_CREDITS_CONFIG','ZendaWeb_CREDITS_CONFIG');
        $this->requireColumns($table,['config_id','config_title','config_database','config_table','config_credits_col','config_user_col','config_user_col_id','config_checkonline'],true);
        $rows=$this->rows('SELECT [config_id],[config_title],[config_database],[config_table],[config_credits_col],[config_user_col],[config_user_col_id],[config_checkonline] FROM '.$this->table($table,true).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE [config_id]=?',[$id]);
        if(count($rows)!==1)throw new \DomainException('Currency configuration not found.');$config=$rows[0];
        if(!in_array($config['config_database']??null,['MuOnline','Me_MuOnline'],true)||!in_array($config['config_user_col_id']??null,['username','userid','email','character'],true)||!in_array($config['config_checkonline']??null,[0,1,'0','1'],true))throw new \DomainException('Unsupported currency configuration.');
        foreach(['config_table','config_credits_col','config_user_col'] as $key)if(!is_string($config[$key]??null))throw new \DomainException('Invalid currency configuration.');else self::id($config[$key]);
        if($config['config_credits_col']===$config['config_user_col'])throw new \DomainException('The balance and identifier columns must be different.');
        $config['account_database']=$config['config_database']==='Me_MuOnline';
        $metadata=$this->requireColumns($config['config_table'],[$config['config_credits_col'],$config['config_user_col']],$config['account_database']);
        $config['maximum']=self::maximum($metadata[$config['config_credits_col']]);
        return $config;
    }
    /** Metadata-only validation for read-only diagnostics. No transaction or player writes. */
    public function inspectConfiguration(int $id):array
    {
        $config=$this->configuration($id,false);$logs=$this->logMetadata();
        self::logText($config['config_title']??null,$logs,'log_config');self::logText('subtract',$logs,'log_transaction');self::logText('players/balances:Staff',$logs,'log_module');
        self::validateLogNumber(time(),$logs,'log_date');
        return ['id'=>$id,'identifier_type'=>$config['config_user_col_id'],'maximum'=>$config['maximum'],'check_online'=>(int)$config['config_checkonline']];
    }
    private function logMetadata():array
    {
        $metadata=$this->requireColumns(self::constant('ZendaWeb_CREDITS_LOGS','ZendaWeb_CREDITS_LOGS'),['log_config','log_identifier','log_credits','log_transaction','log_date','log_inadmincp','log_module','log_ip'],true);
        foreach(['log_config','log_identifier','log_transaction','log_module','log_ip'] as $column)self::logText('',$metadata,$column);
        foreach(['log_credits','log_date','log_inadmincp'] as $column)self::validateLogNumber(1,$metadata,$column);
        return $metadata;
    }
    private static function name(string $name):string
    {if(!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D',$name))throw new \DomainException('Use an existing account or character name of 1 to 10 letters, numbers or underscores.');return $name;}
    private function account(string $type,string $identifier):string
    {
        $accountTable=self::mapping('_TBL_MI_','MEMB_INFO');$username=self::mapping('_CLMN_USERNM_','memb___id');
        $key=$username;
        if($type==='userid'){
            if(!preg_match('/\A[1-9][0-9]{0,9}\z/D',$identifier)||filter_var($identifier,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]])===false)throw new \DomainException('Enter a valid numeric user ID.');
            $key=self::mapping('_CLMN_MEMBID_','memb_guid');
        }elseif($type==='email'){
            if(strlen($identifier)>320||filter_var($identifier,FILTER_VALIDATE_EMAIL)===false)throw new \DomainException('Enter a valid email address.');
            $key=self::mapping('_CLMN_EMAIL_','mail_addr');
        }elseif($type==='character'){
            self::name($identifier);$table=self::mapping('_TBL_CHR_','Character');$name=self::mapping('_CLMN_CHR_NAME_','Name');$owner=self::mapping('_CLMN_CHR_ACCID_','AccountID');
            $this->requireColumns($table,[$name,$owner]);
            $characters=$this->rows('SELECT '.self::id($owner).' AS account FROM '.$this->table($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($name).'=?',[$identifier]);
            if(count($characters)!==1||!is_string($characters[0]['account']??null))throw new \DomainException('Character not found or ambiguous.');$identifier=self::name($characters[0]['account']);
        }else self::name($identifier);
        $this->requireColumns($accountTable,[$username,$key],true);
        $accounts=$this->rows('SELECT '.self::id($username).' AS account FROM '.$this->table($accountTable,true).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($key).'=?',[$identifier]);
        if(count($accounts)!==1||!is_string($accounts[0]['account']??null))throw new \DomainException('Account not found or the identifier matches multiple accounts.');
        return self::name($accounts[0]['account']);
    }
    private function offline(string $account):void
    {
        $table=self::mapping('_TBL_MS_','MEMB_STAT');$name=self::mapping('_CLMN_MS_MEMBID_','memb___id');$status=self::mapping('_CLMN_CONNSTAT_','ConnectStat');
        $this->requireColumns($table,[$name,$status],true);
        $rows=$this->rows('SELECT '.self::id($status).' AS online FROM '.$this->table($table,true).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($name).'=?',[$account]);
        if(count($rows)!==1||!in_array($rows[0]['online']??null,[0,'0'],true))throw new \DomainException('The account must be confirmed offline before adjusting this currency.');
        foreach(['CustomAttackOffline','CustomStoreOffline'] as $activity){
            $columns=$this->columns($activity);if(!$columns)continue;
            if(!isset($columns['Name']))throw new \DomainException('Offline activity could not be verified.');
            $character=self::mapping('_TBL_CHR_','Character');$characterName=self::mapping('_CLMN_CHR_NAME_','Name');$owner=self::mapping('_CLMN_CHR_ACCID_','AccountID');
            $this->requireColumns($character,[$characterName,$owner]);
            $rows=$this->rows('SELECT TOP 1 o.[Name] FROM '.$this->table($activity).' o WITH (UPDLOCK,HOLDLOCK) JOIN '.$this->table($character).' c WITH (UPDLOCK,HOLDLOCK) ON c.'.self::id($characterName).'=o.[Name] WHERE c.'.self::id($owner).'=?',[$account]);
            if($rows)throw new \DomainException('Disable offline attack and offline stores on this account first.');
        }
    }
    private static function digits($value):string
    {
        if(!is_int($value)&&!is_string($value))throw new \DomainException('The existing currency balance is not a whole number.');
        $value=(string)$value;
        if(!preg_match('/\A[0-9]{1,38}\z/D',$value))throw new \DomainException('The existing currency balance is not a non-negative whole number.');
        $value=ltrim($value,'0');return $value===''?'0':$value;
    }
    private static function compare(string $left,string $right):int
    {return strlen($left)===strlen($right)?strcmp($left,$right):(strlen($left)<strlen($right)?-1:1);}
    private static function arithmetic(string $balance,string $amount,bool $add):string
    {
        $width=max(strlen($balance),strlen($amount));$balance=str_pad($balance,$width,'0',STR_PAD_LEFT);$amount=str_pad($amount,$width,'0',STR_PAD_LEFT);$carry=0;$result='';
        for($index=$width-1;$index>=0;--$index){
            $digit=(int)$balance[$index]+($add?(int)$amount[$index]:-(int)$amount[$index])+$carry;
            if($add){$carry=$digit>=10?1:0;$digit%=10;}else{$carry=$digit<0?-1:0;if($digit<0)$digit+=10;}
            $result=$digit.$result;
        }
        if($add&&$carry)$result='1'.$result;return self::digits($result);
    }
    private static function logText($value,array $metadata,string $column):string
    {
        if(!is_string($value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \DomainException('Invalid currency transaction log value.');
        $type=strtolower((string)($metadata[$column]['DATA_TYPE']??''));
        if(!in_array($type,['varchar','nvarchar','char','nchar','text','ntext'],true))throw new \DomainException('Unsupported currency transaction log column.');
        $max=(int)($metadata[$column]['MAX_LENGTH']??0);if(in_array($type,['nvarchar','nchar'],true)&&$max>0)$max=(int)($max/2);
        $length=in_array($type,['nvarchar','nchar','ntext'],true)?mb_strlen($value,'UTF-8'):strlen($value);
        if($max!==-1&&!in_array($type,['text','ntext'],true)&&($max<1||$length>$max))throw new \DomainException('The currency transaction log value exceeds its column limit.');
        return $value;
    }
    private static function validateLogNumber(int $value,array $metadata,string $column):void
    {
        $type=strtolower((string)($metadata[$column]['DATA_TYPE']??''));
        if(in_array($type,['varchar','nvarchar','char','nchar','text','ntext'],true)){self::logText((string)$value,$metadata,$column);return;}
        if($value<0||self::compare((string)$value,self::maximum($metadata[$column]))>0)throw new \DomainException('The transaction exceeds its log column limit.');
    }
    public function adjust(int $configId,string $identifier,int $amount,string $operation,string $staff):void
    {
        if($amount<1||$amount>2147483647||!in_array($operation,['add','subtract'],true)||$staff===''||strlen($staff)>100||preg_match('/[\x00-\x1f\x7f]/',$staff))throw new \DomainException('Invalid currency adjustment.');
        if($this->pdo->inTransaction())throw new \LogicException('A currency adjustment cannot run inside another transaction.');
        if(!$this->pdo->beginTransaction())throw new \RuntimeException('Could not start the currency transaction.');
        try{
            $config=$this->configuration($configId,true);$account=$this->account($config['config_user_col_id'],$identifier);
            if((int)$config['config_checkonline']===1)$this->offline($account);
            $rows=$this->rows('SELECT '.self::id($config['config_credits_col']).' AS balance FROM '.$this->table($config['config_table'],$config['account_database']).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($config['config_user_col']).'=?',[$identifier]);
            if(count($rows)!==1)throw new \DomainException('The currency balance record is missing or the identifier is ambiguous.');
            $balance=self::digits($rows[0]['balance']??null);$delta=(string)$amount;
            if(self::compare($balance,$config['maximum'])>0)throw new \DomainException('The existing currency balance exceeds its column limit.');
            if($operation==='subtract'&&self::compare($balance,$delta)<0)throw new \DomainException('Insufficient currency balance.');
            $newBalance=self::arithmetic($balance,$delta,$operation==='add');
            if(self::compare($newBalance,$config['maximum'])>0)throw new \DomainException('The adjustment exceeds the currency column limit.');
            $logs=$this->logMetadata();$ip=is_string($_SERVER['REMOTE_ADDR']??null)&&filter_var($_SERVER['REMOTE_ADDR'],FILTER_VALIDATE_IP)?$_SERVER['REMOTE_ADDR']:'0.0.0.0';
            $logValues=[self::logText($config['config_title']??null,$logs,'log_config'),self::logText($identifier,$logs,'log_identifier'),$amount,self::logText($operation,$logs,'log_transaction'),time(),1,self::logText('players/balances:'.$staff,$logs,'log_module'),self::logText($ip,$logs,'log_ip')];
            foreach(['log_credits'=>$amount,'log_date'=>$logValues[4],'log_inadmincp'=>1] as $column=>$value)self::validateLogNumber($value,$logs,$column);
            $this->write('UPDATE '.$this->table($config['config_table'],$config['account_database']).' SET '.self::id($config['config_credits_col']).'=? WHERE '.self::id($config['config_user_col']).'=?',[$newBalance,$identifier]);
            $this->write('INSERT INTO '.$this->table(self::constant('ZendaWeb_CREDITS_LOGS','ZendaWeb_CREDITS_LOGS'),true).' ([log_config],[log_identifier],[log_credits],[log_transaction],[log_date],[log_inadmincp],[log_module],[log_ip]) VALUES (?,?,?,?,?,?,?,?)',$logValues);
            if(!$this->pdo->commit())throw new \RuntimeException('Could not commit the currency transaction.');
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
