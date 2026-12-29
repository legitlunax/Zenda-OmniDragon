<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Game\Schema;

/** Schema-aware, offline-only player edits on the game connection and account database. */
class PlayerEditor implements PlayerEditorInterface
{
    private $pdo; private array $web,$shop,$layout,$classes,$adapter,$metadata=[];
    private ?\WebEngine\Backend\Commerce\CreditCurrencies $wallet;
    public function __construct($pdo,array $web,array $shop,array $layout,array $classes,?\WebEngine\Backend\Commerce\CreditCurrencies $wallet=null,array $adapter=[])
    { $this->pdo=$pdo;$this->web=$web;$this->shop=array_replace($shop,\WebEngine\Backend\Commerce\VipConfiguration::resolve($shop));$this->layout=$layout;$this->classes=$classes;$this->wallet=$wallet;$this->adapter=$adapter; }
    private function wallet(): \WebEngine\Backend\Commerce\CreditCurrencies
    {
        if($this->wallet===null)$this->wallet=new \WebEngine\Backend\Commerce\CreditCurrencies(\dB::fromPdo($this->pdo),$this->web);
        return $this->wallet;
    }
    private function currencyFields(int $id): array
    {
        $currency=$this->currency($id);$definition=$this->wallet()->inspect($id);
        return ['balance'=>['column'=>$currency['config_credits_col'],'label'=>$currency['config_title'],'type'=>'number','min'=>0,'max'=>(string)$definition['maximum'],'length'=>0,'nullable'=>false]];
    }
    public static function id(string $value): string
    { if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value))throw new \DomainException('Invalid database identifier.');return '['.$value.']'; }
    /**
     * A required identifier of the authority in force.
     *
     * The authority in force owns the identifier. An activated draft that
     * does not review it refuses, because an edit must never name a column
     * the authority never reviewed, and the offline proof must never join on
     * a guessed key. A legacy installation keeps its profile identifier.
     */
    private static function mapping(string $key,string $fallback): string { return Schema::reviewed($key,$fallback); }
    /**
     * An optional identifier of the authority in force.
     *
     * A column the authority in force does not have is absent: the editor
     * leaves it out instead of naming a guessed column. A legacy
     * installation keeps its historical fallback, because its profile still
     * decides its identifiers there.
     */
    private static function detail(string $key,string $fallback=''): ?string { return Schema::reviewedOptional($key,$fallback); }
    /** A deployment constant of the website tables. Not a game mapping. */
    private static function constant(string $name,string $fallback): string { return defined($name)?(string)constant($name):$fallback; }
    private function table(string $name,bool $account=false): string
    {
        [$schema,$tableName]=\WebEngine\Backend\Commerce\VipConfiguration::tableParts($name);
        $prefix = '';
        $use3 = !empty($this->web['SQL_USE_3_DB']) || !empty($this->web['SQL_USE_WEB_DB']);
        $db3 = (string)($this->web['SQL_DB_3_NAME'] ?? $this->web['SQL_DB_WEB_NAME'] ?? '');
        if (preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $tableName) && $use3 && $db3 !== '') {
            $prefix = self::id($db3).'.';
        } elseif ($account && !empty($this->web['SQL_USE_2_DB'])) {
            $prefix = self::id((string)$this->web['SQL_DB_2_NAME']).'.';
        }
        return $prefix.($schema==='dbo'?'dbo':self::id($schema)).'.'.self::id($tableName);
    }
    private function query(string $sql,array $args=[])
    { $stmt=$this->pdo->prepare($sql);if(!$stmt||!$stmt->execute($args))throw new \RuntimeException('Database operation failed. No changes were saved.');return $stmt; }
    private function rows(string $sql,array $args=[]): array { $stmt=$this->query($sql,$args);try{return $stmt->fetchAll(\PDO::FETCH_ASSOC);}finally{$stmt->closeCursor();} }
    private function one(string $sql,array $args=[]): ?array { return $this->rows($sql,$args)[0]??null; }
    private function write(string $sql,array $args=[]): void { $stmt=$this->query($sql,$args);$stmt->closeCursor(); }
    public function columns(string $table,bool $account=false): array
    {
        [$schema,$tableName]=\WebEngine\Backend\Commerce\VipConfiguration::tableParts($table);
        $key=($account?'account:':'game:').$tableName;
        if(!isset($this->metadata[$key])){
            $prefix = '';
            $use3 = !empty($this->web['SQL_USE_3_DB']) || !empty($this->web['SQL_USE_WEB_DB']);
            $db3 = (string)($this->web['SQL_DB_3_NAME'] ?? $this->web['SQL_DB_WEB_NAME'] ?? '');
            if (preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $tableName) && $use3 && $db3 !== '') {
                $prefix = self::id($db3).'.';
            } elseif ($account && !empty($this->web['SQL_USE_2_DB'])) {
                $prefix = self::id((string)$this->web['SQL_DB_2_NAME']).'.';
            }
            $rows=$this->rows('SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE FROM '.$prefix.'INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?',[$schema,$tableName]);
            $normalized = [];
            foreach ($rows as $r) {
                $colName = (string)($r['COLUMN_NAME'] ?? $r['column_name'] ?? '');
                if ($colName !== '') {
                    $dataType = strtolower((string)($r['DATA_TYPE'] ?? $r['data_type'] ?? ''));
                    $maxLen = $r['CHARACTER_MAXIMUM_LENGTH'] ?? $r['character_maximum_length'] ?? null;
                    $nullable = (string)($r['IS_NULLABLE'] ?? $r['is_nullable'] ?? 'NO');
                    $colData = [
                        'COLUMN_NAME' => $colName,
                        'DATA_TYPE' => $dataType,
                        'CHARACTER_MAXIMUM_LENGTH' => $maxLen,
                        'IS_NULLABLE' => $nullable,
                    ];
                    $normalized[$colName] = $colData;
                    $normalized[strtolower($colName)] = $colData;
                }
            }
            $this->metadata[$key] = $normalized;
        }return $this->metadata[$key];
    }
    private function definition(string $group): array
    {
        if(preg_match('/^credits_([1-9][0-9]*)$/D',$group,$match)){
            $currency=$this->currency((int)$match[1]);
            return [$currency['config_table'],$currency['config_user_col'],$currency['config_database']!=='MuOnline',['balance'=>[$currency['config_credits_col'],$currency['config_title'],'number']]];
        }
        $account=self::mapping('_TBL_MI_','MEMB_INFO');$character=self::mapping('_TBL_CHR_','Character');
        // The master progression table is a separate container the authority
        // in force may not have. Its section is then empty instead of
        // naming a guessed table, and the character sections are unaffected.
        $masterTable=self::detail('_TBL_MASTERLVL_','MasterSkillTree');
        $masterKey=self::detail('_CLMN_ML_CHARIDX_')??self::detail('_CLMN_ML_NAME_','Name');
        $definitions=[
            'account'=>[$account,self::mapping('_CLMN_USERNM_','memb___id'),true,[
                'email'=>[self::detail('_CLMN_EMAIL_','mail_addr'),'Email address','email'],
                'display_name'=>[self::detail('_CLMN_MEMBNAME_','memb_name'),'Account display name','text'],
                'serial'=>[self::detail('_CLMN_SNONUMBER_','sno__numb'),'Account serial / recovery identifier','text']]],
            'access'=>[$account,self::mapping('_CLMN_USERNM_','memb___id'),true,[
                'blocked'=>[self::detail('_CLMN_BLOCCODE_','bloc_code'),'Account access','block'],
                'account_control'=>[self::detail('_CLMN_CTLCODE_','ctl1_code'),'Account control code','number']]],
            'vip'=>[$this->shop['vip_table'],$this->shop['vip_id_col'],$this->shop['vip_database']==='Me_MuOnline',[
                'vip_level'=>[(string)($this->shop['vip_level_col']??'AccountLevel'),'VIP rank','vip'],
                'vip_expiry'=>[(string)($this->shop['vip_expire_col']??'AccountExpireDate'),'VIP expiration (database time)','date']]],
            'coins'=>[(string)($this->shop['cashshop_table']??'CashShopData'),(string)($this->shop['cashshop_id_col']??'AccountID'),false,[]],
            'progression'=>[$character,self::mapping('_CLMN_CHR_NAME_','Name'),false,[
                'level'=>[self::detail('_CLMN_CHR_LVL_','cLevel'),'Level','number',1],
                'experience'=>['Experience','Experience','number'], 'next_experience'=>['NextExperience','Next level experience','number'],
                'resets'=>[self::detail('_CLMN_CHR_RSTS_','ResetCount'),'Resets','number'],
                'grand_resets'=>[self::detail('_CLMN_CHR_GRSTS_','MasterResetCount'),'Grand resets','number'],
                'zen'=>[self::detail('_CLMN_CHR_ZEN_','Money'),'Zen','number']]],
            'stats'=>[$character,self::mapping('_CLMN_CHR_NAME_','Name'),false,[
                'points'=>[self::detail('_CLMN_CHR_LVLUP_POINT_','LevelUpPoint'),'Available stat points','number'],
                'strength'=>[self::detail('_CLMN_CHR_STAT_STR_','Strength'),'Strength','number'],
                'agility'=>[self::detail('_CLMN_CHR_STAT_AGI_','Dexterity'),'Agility','number'],
                'vitality'=>[self::detail('_CLMN_CHR_STAT_VIT_','Vitality'),'Vitality','number'],
                'energy'=>[self::detail('_CLMN_CHR_STAT_ENE_','Energy'),'Energy','number'],
                'command'=>[self::detail('_CLMN_CHR_STAT_CMD_','Leadership'),'Command','number']]],
            'location'=>[$character,self::mapping('_CLMN_CHR_NAME_','Name'),false,[
                'map'=>[self::detail('_CLMN_CHR_MAP_','MapNumber'),'Map','number'],
                'x'=>[self::detail('_CLMN_CHR_MAP_X_','MapPosX'),'Position X','number'],
                'y'=>[self::detail('_CLMN_CHR_MAP_Y_','MapPosY'),'Position Y','number']]],
            'control'=>[$character,self::mapping('_CLMN_CHR_NAME_','Name'),false,[
                'pk_level'=>[self::detail('_CLMN_CHR_PK_LEVEL_','PkLevel'),'PK level','number'],
                'pk_count'=>[self::detail('_CLMN_CHR_PK_KILLS_','PkCount'),'PK kills','number'],
                'pk_time'=>[self::detail('_CLMN_CHR_PK_TIME_','PkTime'),'PK time','number'],
                'control_code'=>['CtlCode','Character access / GM status','control']]],
            'master'=>[$masterTable,$masterKey,false,[
                'master_level'=>[self::detail('_CLMN_ML_LVL_','MasterLevel'),'Master level','number'],
                'master_experience'=>[self::detail('_CLMN_ML_EXP_','MasterExperience'),'Master experience','number'],
                'master_next'=>[self::detail('_CLMN_ML_NEXP_','MasterNextExperience'),'Next master level experience','number'],
                'master_points'=>[self::detail('_CLMN_ML_POINT_','MasterPoint'),'Available master points','number'],
                'fourth_points'=>[self::detail('_CLMN_ML_I4SP_','i4thSkillPoint'),'Available fourth-class skill points','number']]],
            'identity'=>[$character,self::mapping('_CLMN_CHR_NAME_','Name'),false,[
                'class'=>[self::detail('_CLMN_CHR_CLASS_','Class'),'Race / class and evolution','class']]],
        ];
        foreach(['wcoinc'=>'WCoin C','wcoinp'=>'WCoin P','goblinpoint'=>'Goblin points','ruud'=>'Ruud'] as $key=>$label){$column=$this->shop['cashshop_coin_col_'.$key]??['wcoinc'=>'WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud'][$key];$definitions['coins'][3][$key]=[$column,$label,'number'];}
        if(!isset($definitions[$group]))throw new \DomainException('Unknown player editor section.');return $definitions[$group];
    }
    public function fields(string $group): array
    {
        if($group==='master'&&!\WebEngine\Backend\Game\Features::supports('master_progression'))return [];
        if(preg_match('/^credits_([1-9][0-9]*)$/D',$group,$match))return $this->currencyFields((int)$match[1]);
        [$table,$key,$account,$fields]=$this->definition($group);if($table===null)return [];$columns=$this->columns($table,$account);$result=[];
        if(!isset($columns[$key]))return [];
        foreach($fields as $name=>$field)if(isset($columns[$field[0]])){
            $meta=$columns[$field[0]];$max=['tinyint'=>'255','smallint'=>'32767','int'=>'2147483647','bigint'=>'9223372036854775807','bit'=>'1'][$meta['DATA_TYPE']]??'2147483647';
            if(in_array($name,['x','y'],true))$max=(string)min(255,(int)$max);
            $result[$name]=['column'=>$field[0],'label'=>$field[1],'type'=>$field[2],'min'=>$field[3]??0,'max'=>$max,'length'=>(int)($meta['CHARACTER_MAXIMUM_LENGTH']??100),'nullable'=>($meta['IS_NULLABLE']??'NO')==='YES'];
        }return $result;
    }
    public function classes(): array { $classes=[];foreach($this->classes as $id=>$data)$classes[(int)$id]=\WebEngine\Backend\Game\CharacterClasses::name((int)$id,$this->classes);return $classes; }
    /**
     * The classes an administration class change can apply.
     *
     * A change of race is refused for a class whose skill and master
     * progression the authority cannot verify, and for a deployment whose
     * enhancement layout was never reviewed. The workspace offers only the
     * classes it will accept, so an operator never picks a class that is
     * refused after the fact.
     *
     * @return array<int,string>
     */
    public function classChangeOptions(): array
    {
        if(defined('_TBL_ENHANCE_'))return [];
        $options=[];
        foreach($this->classes() as $id=>$name){
            $id=(int)$id;
            if(\WebEngine\Backend\Game\CharacterClasses::isPlaceholder((string)$name))continue;
            $definition=$this->classes[$id]??[];
            if(!empty($definition['fifth_class'])||(int)($definition['advancement']??0)>=5||($id&15)>=8)continue;
            $options[$id]=(string)$name;
        }
        return $options;
    }
    public function classChangeRequiresEmptyInventory(): bool { return \WebEngine\Backend\Game\InventoryFormats::isKayito($this->adapter); }
    public function vipRanks(): array { $ranks=[0=>'Normal account'];foreach($this->shop['vips']??[] as $tier)$ranks[(int)$tier['level']]=(string)($tier['name']??('VIP '.$tier['level']));if(count($ranks)===1)$ranks+=[1=>'Bronze VIP',2=>'Silver VIP',3=>'Gold VIP'];return $ranks; }
    public function account(string $name,bool $lock=false): array
    {
        $name = trim($name);
        if(!preg_match('/^[A-Za-z0-9_]{1,10}$/D',$name))throw new \DomainException('Invalid account username.');
        $table=self::mapping('_TBL_MI_','MEMB_INFO');$columns=$this->columns($table,true);$wanted=[];
        foreach(['_CLMN_MEMBID_'=>'memb_guid','_CLMN_USERNM_'=>'memb___id','_CLMN_EMAIL_'=>'mail_addr','_CLMN_MEMBNAME_'=>'memb_name','_CLMN_BLOCCODE_'=>'bloc_code'] as $key=>$fallback){$column=self::detail($key,$fallback);if($column!==null&&(isset($columns[$column])||isset($columns[strtolower($column)])))$wanted[]=self::id($column);}
        if(!$wanted)throw new \DomainException('Account table is unavailable.');
        $row=$this->one('SELECT '.implode(',',$wanted).' FROM '.$this->table($table,true).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::id(self::mapping('_CLMN_USERNM_','memb___id')).'=?',[$name]);
        if(!$row)throw new \DomainException('Account not found.');return $row;
    }
    public function group(string $group,string $account,string $name='',bool $lock=false): array
    {
        if(preg_match('/^credits_([1-9][0-9]*)$/D',$group,$match)){
            $snapshot=$this->wallet()->balanceSnapshot((int)$match[1],$account,$name!==''?$name:null,$lock);
            $currency=$snapshot['config'];$fields=$this->currencyFields((int)$match[1]);
            $row=$snapshot['exists']?[$currency['config_credits_col']=>$snapshot['balance'],$currency['config_user_col']=>$snapshot['identifier']]:null;
            return ['fields'=>$fields,'row'=>$row,'balance'=>$snapshot['balance'],'identifier'=>$snapshot['identifier'],'version'=>self::version(['config'=>$currency,'fields'=>$fields,'row'=>$row])];
        }
        [$table,$key,$accountDb]=$this->definition($group);$fields=$this->fields($group);$row=null;
        $character=in_array($group,['identity','progression','stats','location','control','master'],true);
        if($fields&&(!$character||$name!=='')){
            $select=array_map(fn($field)=>self::id($field['column']),$fields);$select[]=self::id($key);
            $identifier=$character?$name:$account;
            if($group==='master')$identifier=$this->masterIdentifier($name);
            if($group==='vip')$identifier=$this->vipIdentifier($account);
            $row=$this->one('SELECT '.implode(',',array_unique($select)).' FROM '.$this->table($table,$accountDb).($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE '.self::id($key).'=?',[$identifier]);
        }
        return ['fields'=>$fields,'row'=>$row,'version'=>self::version($row)];
    }
    public static function version(?array $row): string { return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR)); }
    private function vipIdentifier(string $account) {
        if($this->shop['vip_user_id']==='username')return $account;
        $row=$this->account($account);$column=\WebEngine\Backend\Commerce\VipConfiguration::accountColumn($this->shop);
        if(!isset($row[$column]))throw new \DomainException('VIP account identifier is unavailable.');
        return $row[$column];
    }
    public function characters(string $account): array
    {
        // The class and the level are details of the roster. A deployment
        // whose authority in force does not have them lists the characters
        // without them instead of reading a guessed column.
        $fields=[self::id(self::mapping('_CLMN_CHR_NAME_','Name')).' AS Name'];
        $class=self::detail('_CLMN_CHR_CLASS_','Class');if($class!==null)$fields[]=self::id($class).' AS Class';
        $level=self::detail('_CLMN_CHR_LVL_','cLevel');if($level!==null)$fields[]=self::id($level).' AS Level';
        $resets=self::detail('_CLMN_CHR_RSTS_','ResetCount');if($resets!==null)$fields[]=self::id($resets).' AS Resets';
        return $this->rows('SELECT '.implode(',',$fields).' FROM '.$this->table(self::mapping('_TBL_CHR_','Character')).' WHERE '.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).'=? ORDER BY Name',[trim($account)]);
    }
    public function characterOwner(string $name): string
    {
        $name = trim($name);
        if(!preg_match('/^[A-Za-z0-9_]{1,10}$/D',$name))throw new \DomainException('Invalid character name.');
        $row=$this->one('SELECT '.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).' AS account FROM '.$this->table(self::mapping('_TBL_CHR_','Character')).' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?',[$name]);
        if(!$row)throw new \DomainException('Character not found.');return trim((string)($row['account'] ?? $row['ACCOUNT'] ?? array_values($row)[0] ?? ''));
    }
    public function currencies(): array
    {
        return array_values($this->wallet()->catalog(false));
    }
    private function currency(int $id): array
    { return $this->wallet()->resolve($id); }
    public function connection(string $account): ?array
    {
        $table = self::mapping('_TBL_MS_', 'MEMB_STAT');
        $keyCol = self::mapping('_CLMN_MS_MEMBID_', 'memb___id');
        $statCol = self::mapping('_CLMN_CONNSTAT_', 'ConnectStat');
        // A legacy deployment may keep another account or status column. An
        // activated draft owns the identifiers and is never replaced.
        $legacy = !PublishedAuthority::isDraft();
        $isAccountDb = true;
        $accCols = $this->columns($table, true);
        if (!empty($accCols)) {
            if ($legacy && !isset($accCols[$keyCol])) {
                foreach (['memb___id', 'AccountID', 'account'] as $cand) {
                    if (isset($accCols[$cand])) { $keyCol = $cand; break; }
                }
            }
            if ($legacy && !isset($accCols[$statCol])) {
                foreach (['ConnectStat', 'Online', 'Status'] as $cand) {
                    if (isset($accCols[$cand])) { $statCol = $cand; break; }
                }
            }
        } elseif (!empty($this->web['SQL_USE_2_DB'])) {
            $gameCols = $this->columns($table, false);
            if (!empty($gameCols) && (isset($gameCols[$keyCol]) || isset($gameCols['memb___id']))) {
                $isAccountDb = false;
                if ($legacy && !isset($gameCols[$keyCol])) {
                    foreach (['memb___id', 'AccountID', 'account'] as $cand) {
                        if (isset($gameCols[$cand])) { $keyCol = $cand; break; }
                    }
                }
                if ($legacy && !isset($gameCols[$statCol])) {
                    foreach (['ConnectStat', 'Online', 'Status'] as $cand) {
                        if (isset($gameCols[$cand])) { $statCol = $cand; break; }
                    }
                }
            }
        }
        $row = $this->one('SELECT ' . self::id($statCol) . ' AS online FROM ' . $this->table($table, $isAccountDb) . ' WHERE ' . self::id($keyCol) . '=?', [$account]);
        if (!$row || !isset($row['online']) || $row['online'] === null) {
            return ['online' => 0];
        }
        return ['online' => (int)$row['online']];
    }
    public function password(string $account,string $password): void
    {
        if(strlen($password)<(int)($this->web['password_min_len']??4)||strlen($password)>(int)($this->web['password_max_len']??10)||preg_match('/[\x00-\x1f\x7f]/',$password))throw new \DomainException('Password does not meet the configured limits.');
        $codec=\WebEngine\Backend\Game\PasswordCodec::fromConfig($this->web);
        $this->account($account);$table=self::mapping('_TBL_MI_','MEMB_INFO');$column=self::mapping('_CLMN_PASSWD_','memb__pwd');
        if(!isset($this->columns($table,true)[$column]))throw new \DomainException('The password column is unavailable.');
        if(!$this->pdo->beginTransaction())throw new \RuntimeException('Could not start password edit.');
        try{
            $this->offline($account,'');
            $nameColumn=self::mapping('_CLMN_USERNM_','memb___id');$idColumn=self::mapping('_CLMN_MEMBID_','memb_guid');
            $identities=$this->rows('SELECT TOP 2 '.self::id($idColumn).','.self::id($nameColumn).' FROM '.$this->table($table,true).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($nameColumn).'=?',[$account]);
            if(count($identities)!==1||!isset($identities[0][$idColumn],$identities[0][$nameColumn]))throw new \DomainException('The account identity is ambiguous. No password was changed.');
            $encoded=$codec->sqlValue($password,(string)$identities[0][$nameColumn]);$args=$encoded['params'];$expression=$encoded['sql'];
            if($codec->mode()==='wzmd5'){
                $prefix=!empty($this->web['SQL_USE_2_DB'])?self::id((string)$this->web['SQL_DB_2_NAME']).'.':'';
                $expression=$prefix.$expression;
            }
            $args[]=$identities[0][$idColumn];
            $this->write('UPDATE '.$this->table($table,true).' SET '.self::id($column).'='.$expression.' WHERE '.self::id($idColumn).'=?',$args);
            if(!$this->pdo->commit())throw new \RuntimeException('Password confirmation failed.');
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    private function offline(string $account,string $name): void
    {
        $table = self::mapping('_TBL_MS_', 'MEMB_STAT');
        $keyCol = self::mapping('_CLMN_MS_MEMBID_', 'memb___id');
        $statCol = self::mapping('_CLMN_CONNSTAT_', 'ConnectStat');
        // A legacy deployment may keep another account or status column. An
        // activated draft owns the identifiers and is never replaced.
        $legacy = !PublishedAuthority::isDraft();
        $isAccountDb = true;
        $accCols = $this->columns($table, true);
        if (!empty($accCols)) {
            if ($legacy && !isset($accCols[$keyCol])) {
                foreach (['memb___id', 'AccountID', 'account'] as $cand) {
                    if (isset($accCols[$cand])) { $keyCol = $cand; break; }
                }
            }
            if ($legacy && !isset($accCols[$statCol])) {
                foreach (['ConnectStat', 'Online', 'Status'] as $cand) {
                    if (isset($accCols[$cand])) { $statCol = $cand; break; }
                }
            }
        } elseif (!empty($this->web['SQL_USE_2_DB'])) {
            $gameCols = $this->columns($table, false);
            if (!empty($gameCols) && (isset($gameCols[$keyCol]) || isset($gameCols['memb___id']))) {
                $isAccountDb = false;
            }
        }
        $row = $this->one('SELECT ' . self::id($statCol) . ' AS online FROM ' . $this->table($table, $isAccountDb) . ' WITH (UPDLOCK,HOLDLOCK) WHERE ' . self::id($keyCol) . '=?', [$account]);
        if ($row && isset($row['online']) && $row['online'] !== null && (int)$row['online'] !== 0) {
            throw new \DomainException('The account must be confirmed offline before editing.');
        }
        $charTable = self::mapping('_TBL_CHR_', 'Character');
        $charNameCol = self::mapping('_CLMN_CHR_NAME_', 'Name');
        $charAccCol = self::mapping('_CLMN_CHR_ACCID_', 'AccountID');
        $candidates = ['CustomAttackOffline', 'CustomStoreOffline', 'CustomAttack', 'CustomStore', 'RestoreOffline', 'OffLevel', 'OffTrade', 'IGC_OffTrade', 'XTR_JewelStore'];
        foreach ($candidates as $tbl) {
            $cols = $this->columns($tbl, false);
            if (!$cols) continue;
            $actKeyCol = null;
            $isAccountKey = false;
            foreach (['AccountID', 'Account', 'memb___id'] as $k) {
                if (isset($cols[$k])) { $actKeyCol = $k; $isAccountKey = true; break; }
            }
            if (!$actKeyCol) {
                foreach (['Name', 'CharacterName', 'CharName'] as $k) {
                    if (isset($cols[$k])) { $actKeyCol = $k; $isAccountKey = false; break; }
                }
            }
            if (!$actKeyCol) continue;
            $activeCol = null;
            foreach (['Active', 'Status', 'OffPvP', 'AutoSave', 'State'] as $a) {
                if (isset($cols[$a])) { $activeCol = $a; break; }
            }
            if ($activeCol === null && !preg_match('/(?:offline|offtrade|offlevel)/i', $tbl)) {
                continue;
            }
            $activeClause = $activeCol !== null ? ' AND ' . self::id($activeCol) . ' <> 0 AND ' . self::id($activeCol) . ' IS NOT NULL' : '';
            if ($isAccountKey) {
                $sql = 'SELECT TOP 1 ' . self::id($actKeyCol) . ' FROM ' . $this->table($tbl) . ' WITH (UPDLOCK,HOLDLOCK) WHERE ' . self::id($actKeyCol) . '=?' . $activeClause;
                if ($this->one($sql, [$account])) {
                    throw new \DomainException('Disable offline attack and offline stores on this account first.');
                }
            } else {
                $selectCol = ($actKeyCol === 'Name') ? 'o.Name' : ('o.' . self::id($actKeyCol));
                $oActiveClause = $activeCol !== null ? ' AND o.' . self::id($activeCol) . ' <> 0 AND o.' . self::id($activeCol) . ' IS NOT NULL' : '';
                $sql = 'SELECT TOP 1 ' . $selectCol . ' FROM ' . $this->table($tbl) . ' o WITH (UPDLOCK,HOLDLOCK) JOIN ' . $this->table($charTable) . ' c ON c.' . self::id($charNameCol) . '=' . $selectCol . ' WHERE c.' . self::id($charAccCol) . '=?' . $oActiveClause;
                if ($this->one($sql, [$account])) {
                    throw new \DomainException('Disable offline attack and offline stores on this account first.');
                }
            }
        }
        if ($name !== '' && strcasecmp($this->characterOwner($name), $account) !== 0) {
            throw new \DomainException('The character does not belong to this account.');
        }
    }
    public static function number($value,string $max='2147483647',int $min=0): string
    {
        if(!is_string($value)&&!is_int($value))throw new \DomainException('Enter an integer value.');$value=(string)$value;
        if(!preg_match('/^[0-9]{1,20}$/D',$value))throw new \DomainException('Enter a non-negative integer.');$value=ltrim($value,'0');if($value==='')$value='0';
        if(strlen($value)>strlen($max)||(strlen($value)===strlen($max)&&strcmp($value,$max)>0)||(int)$value<$min)throw new \DomainException('Value exceeds the allowed range ('.$min.'–'.$max.').');return $value;
    }
    public function save(string $account,string $name,string $group,array $input,string $version): string
    {
        $this->account($account);
        if(!$this->pdo->beginTransaction())throw new \RuntimeException('Could not start the edit transaction.');
        try {
            $this->offline($account,$name);$state=$this->group($group,$account,$name,true);
            if(!$state['fields']||(!$state['row']&&!in_array($group,['coins','master','vip'],true)))throw new \DomainException('This section has no editable record on this server.');
            if($group==='master'){
                $identity=$this->group('identity',$account,$name,true);
                $classColumn=self::detail('_CLMN_CHR_CLASS_','Class');
                $this->requireKnownMasterMutation($classColumn===null?0:(int)($identity['row'][$classColumn]??0));
            }
            if($version!==''&&!hash_equals($state['version'],$version))throw new \DomainException('This record changed since you opened it. Reload before saving.');
            [$table,$key,$accountDb]=$this->definition($group);$values=[];$newName=$name;
            foreach($state['fields'] as $field=>$definition){
                $value=$input[$field]??null;$type=$definition['type'];
                if($value===null&&isset($state['row'][$definition['column']])&&$state['row'][$definition['column']]!==null){
                    $value=(string)$state['row'][$definition['column']];
                }
                if($value===null){
                    if(in_array($type,['number','class','vip','control','block'],true)){
                        $value=(string)($definition['min']??0);
                    }elseif($type==='date'){
                        $value=$definition['nullable']?null:'1970-01-01 00:00:00';
                    }else{
                        $value='';
                    }
                }
                if(in_array($type,['number','class','vip','control','block'],true)){
                    $value=self::number($value,$definition['max'],$definition['min']);
                    if($type==='class'&&!isset($this->classes()[(int)$value]))throw new \DomainException('Choose a class supported by this game profile.');
                    if($type==='vip'&&!isset($this->vipRanks()[(int)$value])&&(int)$value!==(int)$state['row'][$definition['column']])throw new \DomainException('Choose a configured VIP rank.');
                    if($type==='control'&&!in_array((int)$value,[0,1,8,32],true)&&(int)$value!==(int)$state['row'][$definition['column']])throw new \DomainException('Select a supported control code.');
                    if($type==='block'&&!in_array((int)$value,[0,1],true))throw new \DomainException('Choose Active or Blocked.');
                }elseif($type==='date'){
                    if($group==='vip'&&($input['vip_level']??null)==='0'){$values[$definition['column']]='1900-01-01 00:00:00';continue;}
                    if(!is_string($value))throw new \DomainException('Enter a valid expiration date.');
                    if($value===''&&$definition['nullable'])$value=null;
                    else{$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);if(!$date||$date->format('Y-m-d\TH:i')!==$value)throw new \DomainException('Enter a valid expiration date and time.');$value=$date->format('Y-m-d H:i:s');}
                }else{
                    if(!is_string($value)||preg_match('/[\x00-\x1f\x7f]/',$value)||mb_strlen($value,'UTF-8')>max(1,$definition['length']))throw new \DomainException('Invalid '.$definition['label'].'.');
                    if($type==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new \DomainException('Enter a valid email address.');
                    if($type==='email'&&$this->one('SELECT TOP 1 '.self::id($key).' FROM '.$this->table($table,$accountDb).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($definition['column']).'=? AND '.self::id($key).'<>?',[$value,$account]))throw new \DomainException('This email address is used by another account.');
                }
                $values[$definition['column']]=$value;
            }
            if($group==='identity'){
                $newName=is_string($input['new_name']??null)?$input['new_name']:$name;
                if($newName!==$name&&!preg_match('/^[A-Za-z0-9_]{4,10}$/D',$newName))throw new \DomainException('Use 4–10 letters, numbers or underscores for the new character name.');
                $classColumn=self::detail('_CLMN_CHR_CLASS_','Class');
                if($classColumn!==null&&isset($values[$classColumn])&&(int)$values[$classColumn]!==(int)($state['row'][$classColumn]??0)){
                    if(defined('_TBL_ENHANCE_'))throw new \DomainException('Class changes require a verified equipment and enhancement-tree layout for this server.');
                    $this->requireKnownMasterMutation((int)$values[$classColumn]);
                    $this->requireKnownMasterMutation((int)$state['row'][$classColumn]);
                    $this->checkEquipment($name);
                    if(((int)$values[$classColumn]&240)!==((int)$state['row'][$classColumn]&240)){
                        if(($input['reset_class_progress']??null)!=='1')throw new \DomainException('Confirm clearing class skills, quests and master progression when changing race.');
                        foreach([self::detail('_CLMN_CHR_MAGIC_L_','MagicList'),self::detail('_CLMN_CHR_QUEST_','Quest')] as $column)if($column!==null&&isset($this->columns($table)[$column]))$values[$column]=null;
                        $this->clearClassMasterProgress($name);
                    }
                }
                if($newName!==$name)$this->rename($name,$newName,$account);
            }
            if($group==='vip'&&(int)($input['vip_level']??0)>0&&empty($values[(string)($this->shop['vip_expire_col']??'AccountExpireDate')]))throw new \DomainException('A VIP rank requires an expiration date.');
            $blockColumn=self::detail('_CLMN_BLOCCODE_','bloc_code');
            if($group==='access'&&$blockColumn!==null&&isset($values[$blockColumn])){
                $banTable=self::constant('ZendaWeb_BANS','ZendaWeb_BANS');
                if(isset($this->columns($banTable,true)['account_id']))$this->write('DELETE FROM '.$this->table($banTable,true).' WHERE account_id=?',[$account]);
            }
            $assign=[];foreach($values as $column=>$value)$assign[]=self::id($column).'=?';$args=array_values($values);$args[]=in_array($group,['identity','progression','stats','location','control','master'],true)?$newName:$account;
            if(strpos($group,'credits_')===0)$args[count($args)-1]=$state['identifier'];
            if($group==='vip')$args[count($args)-1]=$this->vipIdentifier($account);
            if($group==='master')$args[count($args)-1]=$this->masterIdentifier($name);
            if($group==='master'&&$state['row']===null&&defined('_CLMN_ML_CHARIDX_')){
                $masterName=self::detail('_CLMN_ML_NAME_','Name');
                if(!isset($this->columns($table)[$masterName]))throw new \DomainException('The master character-name mapping is unavailable.');
                $values[$masterName]=$name;$args=array_values($values);$args[]=$this->masterIdentifier($name);
            }
            if($state['row']===null){$columns=array_map([self::class,'id'],array_keys($values));$columns[]=self::id($key);$this->write('INSERT INTO '.$this->table($table,$accountDb).' ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($args),'?')).')',$args);}
            else $this->write('UPDATE '.$this->table($table,$accountDb).' SET '.implode(',',$assign).' WHERE '.self::id($key).'=?',$args);
            if(!$this->pdo->commit())throw new \RuntimeException('Could not commit the edit.');return $newName;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    private function requireKnownMasterMutation(int $class): void
    {
        $definition=$this->classes[$class]??[];
        if(!empty($definition['fifth_class'])||(int)($definition['advancement']??0)>=5||($class&15)>=8)
            throw new \DomainException('Fifth-class skill and class changes require a verified server adapter.');
    }
    private function clearClassMasterProgress(string $name): void
    {
        if(!\WebEngine\Backend\Game\Features::supports('master_progression'))return;
        $master=self::detail('_TBL_MASTERLVL_','MasterSkillTree');$masterName=self::detail('_CLMN_ML_CHARIDX_')??self::detail('_CLMN_ML_NAME_','Name');
        // A container the authority in force does not have is not cleared.
        if($master===null||$masterName===null)return;
        $columns=$this->columns($master);$identifier=$this->masterIdentifier($name);
        if(!isset($columns[$masterName]))return;
        if(strcasecmp($master,self::mapping('_TBL_CHR_','Character'))!==0){
            $this->write('DELETE FROM '.$this->table($master).' WHERE '.self::id($masterName).'=?',[$identifier]);return;
        }
        $fields=[];
        foreach([['_CLMN_ML_LVL_','MasterLevel',0],['_CLMN_ML_EXP_','MasterExperience',0],['_CLMN_ML_NEXP_','MasterNextExperience',0],['_CLMN_ML_POINT_','MasterPoint',0]] as $entry){
            $column=self::detail($entry[0],$entry[1]);if($column!==null)$fields[$column]=$entry[2];
        }
        if(defined('_CLMN_ML_I4SP_')){$column=self::detail('_CLMN_ML_I4SP_','i4thSkillPoint');if($column!==null)$fields[$column]=0;}
        if(defined('_CLMN_ML_SKILL_')){$column=self::detail('_CLMN_ML_SKILL_','MasterSkill');if($column!==null)$fields[$column]=null;}
        $sets=[];$args=[];
        foreach($fields as $column=>$value)if(isset($columns[$column])){$sets[]=self::id($column).'=?';$args[]=$value;}
        if(!$sets)throw new \DomainException('Master progression cannot be safely cleared for this server.');
        $args[]=$identifier;$this->write('UPDATE '.$this->table($master).' SET '.implode(',',$sets).' WHERE '.self::id($masterName).'=?',$args);
    }
    private function masterIdentifier(string $name)
    {
        if(!defined('_CLMN_ML_CHARIDX_'))return $name;
        if(!defined('_CLMN_CHR_CHARIDX_'))throw new \DomainException('The master character-index mapping is incomplete.');
        $rows=$this->rows('SELECT TOP 2 '.self::id(self::mapping('_CLMN_CHR_CHARIDX_','CharacterIndex')).' AS character_index FROM '.$this->table(self::mapping('_TBL_CHR_','Character')).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?',[$name]);
        if(count($rows)!==1||!isset($rows[0]['character_index'])||!preg_match('/^[0-9]{1,19}$/D',(string)$rows[0]['character_index']))throw new \DomainException('The master character index is unavailable or ambiguous.');
        return $rows[0]['character_index'];
    }
    private function checkEquipment(string $name): void
    {
        $table=self::mapping('_TBL_CHR_','Character');$column=self::detail('_CLMN_CHR_INV_','Inventory');
        // The equipment layout is a fact of a race change, so it is refused
        // when the authority in force does not have the inventory column.
        if($column===null||!isset($this->columns($table)[$column]))throw new \DomainException('Equipment layout could not be verified for a race change.');
        if(\WebEngine\Backend\Game\InventoryFormats::isKayito($this->adapter)){
            $row=$this->one('SELECT CONVERT(varchar(8000),'.self::id($column).',2) AS worn FROM '.$this->table($table).' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?',[$name]);
            if(!$row||!is_string($row['worn']??null)||!\WebEngine\Backend\Game\InventoryFormats::emptyHex($row['worn'],$this->adapter))throw new \DomainException('Empty the complete inventory before changing race or class.');
            return;
        }
        $layout=$this->layout['classchange']??[];$bytes=(int)($layout['item_bytes']??16)*(int)($layout['equipment_slots']??12);
        $row=$this->one('SELECT CONVERT(varchar(8000),SUBSTRING('.self::id($column).',1,'.$bytes.'),2) AS worn FROM '.$this->table($table).' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?',[$name]);
        if(!$row||!is_string($row['worn'])||strlen($row['worn'])!==$bytes*2||strspn(strtoupper($row['worn']),'F')!==$bytes*2)throw new \DomainException('Remove all equipped items before changing race or class.');
        foreach(['NewSlots','InventoryVisual'] as $extra)if(isset($this->columns($table)[$extra])){
            $row=$this->one('SELECT CONVERT(varchar(8000),'.self::id($extra).',2) AS worn FROM '.$this->table($table).' WHERE '.self::id(self::mapping('_CLMN_CHR_NAME_','Name')).'=?',[$name]);
            if($row&&$row['worn']!==null&&strspn(strtoupper((string)$row['worn']),'F')!==strlen((string)$row['worn']))throw new \DomainException('Remove extra and visual equipment before changing class.');
        }
    }
    private function rename(string $old,string $new,string $account): void
    {
        $table=self::mapping('_TBL_CHR_','Character');$column=self::mapping('_CLMN_CHR_NAME_','Name');
        if($this->one('SELECT '.self::id($column).' FROM '.$this->table($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($column).' COLLATE Latin1_General_CI_AS=?',[$new]))throw new \DomainException('The new character name is already used.');
        $refs=array_merge($this->layout['rename_references']??[],$this->adapter['rename_references']??[]);
        if(\WebEngine\Backend\Game\Features::supports('master_progression'))$refs[]=[self::detail('_TBL_MASTERLVL_','MasterSkillTree'),self::detail('_CLMN_ML_NAME_','Name')];
        if(defined('_TBL_ENHANCE_')&&defined('_CLMN_ENH_NAME_'))$refs[]=[self::detail('_TBL_ENHANCE_','EnhanceSkillTree'),self::detail('_CLMN_ENH_NAME_','Name')];
        $refs[]=[self::detail('_TBL_GUILDMEMB_','GuildMember'),self::detail('_CLMN_GUILDMEMB_CHAR_','Name')];
        $refs[]=[self::detail('_TBL_GUILD_','Guild'),self::detail('_CLMN_GUILD_MASTER_','G_Master')];
        $refs[]=['ZendaWeb_GUILD_SETTINGS','MasterName'];$refs[]=['ZendaWeb_GUILD_REQUESTS','MasterName'];
        foreach($this->currencies() as $currency)if($currency['config_user_col_id']==='character')$refs[]=[$currency['config_table'],$currency['config_user_col'],$currency['config_database']!=='MuOnline'];
        for($i=1;$i<=10;$i++)$refs[]=[self::detail('_TBL_AC_','AccountCharacter'),self::detail('_CLMN_AC_GAMEID_'.$i.'_','GameID'.$i)];$refs[]=[self::detail('_TBL_AC_','AccountCharacter'),self::detail('_CLMN_GAMEIDC_','GameIDC')];
        // Discover actual character foreign keys, including extension tables.
        // The cascade alias is quoted: CASCADE is a reserved word, and an
        // unquoted alias stops the whole statement from preparing.
        foreach($this->rows('SELECT OBJECT_NAME(fkc.parent_object_id) AS table_name,COL_NAME(fkc.parent_object_id,fkc.parent_column_id) AS column_name,fk.update_referential_action AS [cascade] FROM sys.foreign_key_columns fkc JOIN sys.foreign_keys fk ON fk.object_id=fkc.constraint_object_id WHERE OBJECT_NAME(fkc.referenced_object_id)=? AND COL_NAME(fkc.referenced_object_id,fkc.referenced_column_id)=?',[$table,$column]) as $ref){
            if((int)$ref['cascade']!==1)throw new \DomainException('A related table requires a database migration before character renaming is supported.');$refs[]=[$ref['table_name'],$ref['column_name']];
        }
        $available=[];foreach($refs as $ref){[$refTable,$refColumn]=$ref;if($refTable===null||$refColumn===null)continue;$accountDb=(bool)($ref[2]??false);if(isset($this->columns($refTable,$accountDb)[$refColumn])){
            if($this->one('SELECT TOP 1 '.self::id($refColumn).' FROM '.$this->table($refTable,$accountDb).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($refColumn).'=?',[$new]))throw new \DomainException('This name is reserved by existing character records.');$available[(int)$accountDb.':'.$refTable.':'.$refColumn]=[$refTable,$refColumn,$accountDb];
        }
        }
        $this->write('UPDATE '.$this->table($table).' SET '.self::id($column).'=? WHERE '.self::id($column).'=? AND '.self::id(self::mapping('_CLMN_CHR_ACCID_','AccountID')).'=?',[$new,$old,$account]);
        foreach($available as [$refTable,$refColumn,$accountDb])$this->write('UPDATE '.$this->table($refTable,$accountDb).' SET '.self::id($refColumn).'=? WHERE '.self::id($refColumn).'=?',[$new,$old]);
    }
}
