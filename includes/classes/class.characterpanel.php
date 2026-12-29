<?php
require_once dirname(__DIR__).'/backend/src/Game/CharacterLimits.php';
/** Unified, offline-only character operations. All writes share one SQL transaction. */
class CharacterPanel {
    private $db, $pdo, $cfg, $classes, $web, $adapter;
    public function __construct($db=null, $cfg=null, $classes=null, $web=null, $adapter=null) {
        $this->db=$db ?: Connection::Database('MuOnline'); $this->pdo=$this->db->db;
        $this->cfg=$cfg ?? loadConfig('characterpanel');
        $this->classes=$classes ?? custom('character_class');
        $this->web=$web ?? webengineConfigs();
        $this->adapter=$adapter??array();
        if(!is_array($this->cfg)) throw new RuntimeException('Character module is not configured.');
        // Expose the same reviewed capabilities to the form and direct service callers.
        if($web===null && function_exists('backend') && method_exists(backend(),'serverModes')) {
            $modes=backend()->serverModes();
            $this->adapter=$modes->adapter();
            if(!$modes->supports('master_skill_reset')) $this->cfg['actions']['clearskilltree']['active']=false;
        }
        if(($this->adapter['capabilities']['master_skill_reset']??true)===false)$this->cfg['actions']['clearskilltree']['active']=false;
        if(($this->adapter['capabilities']['character_class_change']??true)===false)$this->cfg['actions']['classchange']['active']=false;
    }
    public function config() { return $this->cfg; }
    private function supports($capability) {
        if (function_exists('backend') && method_exists(backend(), 'universalDb')) {
            try {
                $caps = backend()->universalDb()->capabilities();
                if ($caps->hasFlag($capability) || $caps->hasOperation($capability)) {
                    return $caps->supports($capability);
                }
            } catch (\Throwable $e) {
                // fallback to adapter
            }
        }
        return ($this->adapter['capabilities'][$capability]??true)===true;
    }
    public function creditNames() {
        $names=array();
        foreach($this->rows('SELECT config_id,config_title FROM '.$this->webTable('ZendaWeb_CREDITS_CONFIG').' ORDER BY config_id') as $config) $names[(int)$config['config_id']]=$config['config_title'];
        return $names;
    }
    public static function id($s) {
        if(!is_string($s) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$s)) throw new RuntimeException('Invalid database identifier.');
        return '['.$s.']';
    }
    private function query($sql,$args=array()) {
        $q=$this->pdo->prepare($sql);
        if(!$q) {
            $error=$this->pdo->errorInfo();
            throw new RuntimeException('Database prepare failed'.(!empty($error[2])?': '.$error[2]:'.'));
        }
        if(!$q->execute($args)) {
            $error=$q->errorInfo();
            throw new RuntimeException('Database operation failed'.(!empty($error[2])?': '.$error[2]:'.'));
        }
        return $q;
    }
    private function rows($sql,$args=array()) { $q=$this->query($sql,$args); $r=$q->fetchAll(PDO::FETCH_ASSOC); $q->closeCursor(); return $r; }
    private function one($sql,$args=array()) { $r=$this->rows($sql,$args); return $r[0]??null; }
    private function write($sql,$args=array()) { $q=$this->query($sql,$args); $q->closeCursor(); }
    private function has($table,$column) {
        return (bool)$this->one('SELECT 1 AS found FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=\'dbo\' AND TABLE_NAME=? AND COLUMN_NAME=?',array($table,$column));
    }
    private function accountTable($table) {
        $prefix=!empty($this->web['SQL_USE_2_DB']) ? self::id($this->web['SQL_DB_2_NAME']).'.dbo.' : 'dbo.';
        return $prefix.self::id($table);
    }
    private function webTable($table) {
        $use3 = !empty($this->web['SQL_USE_3_DB']) || !empty($this->web['SQL_USE_WEB_DB']);
        $db3 = (string)($this->web['SQL_DB_3_NAME'] ?? $this->web['SQL_DB_WEB_NAME'] ?? '');
        if ($use3 && $db3 !== '') {
            return self::id($db3).'.dbo.'.self::id($table);
        }
        return $this->accountTable($table);
    }
    private static function mapped($constant,$fallback) {
        $value=defined($constant)?constant($constant):$fallback;
        self::id($value); return $value;
    }
    private function characterTable() { return 'dbo.'.self::id(self::mapped('_TBL_CHR_','Character')); }
    /** Stable aliases keep templates and existing action inputs independent of the adapter. */
    private function characterColumns() {
        return array(
            'Name'=>self::mapped('_CLMN_CHR_NAME_','Name'),'AccountID'=>self::mapped('_CLMN_CHR_ACCID_','AccountID'),
            'Class'=>self::mapped('_CLMN_CHR_CLASS_','Class'),'cLevel'=>self::mapped('_CLMN_CHR_LVL_','cLevel'),
            'ResetCount'=>self::mapped('_CLMN_CHR_RSTS_','ResetCount'),'MasterResetCount'=>self::mapped('_CLMN_CHR_GRSTS_','MasterResetCount'),
            'LevelUpPoint'=>self::mapped('_CLMN_CHR_LVLUP_POINT_','LevelUpPoint'),
            'Strength'=>self::mapped('_CLMN_CHR_STAT_STR_','Strength'),'Dexterity'=>self::mapped('_CLMN_CHR_STAT_AGI_','Dexterity'),
            'Vitality'=>self::mapped('_CLMN_CHR_STAT_VIT_','Vitality'),'Energy'=>self::mapped('_CLMN_CHR_STAT_ENE_','Energy'),
            'Leadership'=>self::mapped('_CLMN_CHR_STAT_CMD_','Leadership'),'Money'=>self::mapped('_CLMN_CHR_ZEN_','Money'),
            'PkLevel'=>self::mapped('_CLMN_CHR_PK_LEVEL_','PkLevel'),'PkCount'=>self::mapped('_CLMN_CHR_PK_KILLS_','PkCount'),
            'PkTime'=>self::mapped('_CLMN_CHR_PK_TIME_','PkTime'),'MapNumber'=>self::mapped('_CLMN_CHR_MAP_','MapNumber'),
            'MapPosX'=>self::mapped('_CLMN_CHR_MAP_X_','MapPosX'),'MapPosY'=>self::mapped('_CLMN_CHR_MAP_Y_','MapPosY'),
            'Experience'=>self::mapped('_CLMN_CHR_EXP_','Experience'),'Inventory'=>self::mapped('_CLMN_CHR_INV_','Inventory'),
            'MagicList'=>self::mapped('_CLMN_CHR_MAGIC_L_','MagicList'),'Quest'=>self::mapped('_CLMN_CHR_QUEST_','Quest'),
            'CtlCode'=>self::mapped('_CLMN_CHR_BLOCK_','CtlCode')
        );
    }
    private function characterSelect() {
        $columns=$this->characterColumns(); $fields=array();
        $charTable=self::mapped('_TBL_CHR_','Character');
        foreach(array('Name','AccountID','Class','cLevel','ResetCount','MasterResetCount','LevelUpPoint','Strength','Dexterity','Vitality','Energy','Leadership','Money','PkLevel','CtlCode') as $alias) {
            if($alias==='Leadership'&&!$this->supports('leadership')) {
                $fields[]='0 AS '.self::id($alias);
            } elseif($alias==='CtlCode'&&!$this->has($charTable,$columns[$alias])) {
                $fields[]='0 AS '.self::id($alias);
            } else {
                $fields[]=self::id($columns[$alias]).' AS '.self::id($alias);
            }
        }
        if(defined('_CLMN_CHR_CHARIDX_')) $fields[]=self::id(self::mapped('_CLMN_CHR_CHARIDX_','CharacterIndex')).' AS CharacterIndex';
        return implode(',',$fields);
    }
    private function characterColumn($alias) { return self::id($this->characterColumns()[$alias]); }
    private function fifthClass($class) {
        $data=$this->classes[$class]??array();
        return !empty($data['fifth_class']) || (int)($data['advancement']??0)>=5 || (((int)$class&15)>=8);
    }
    private function requireKnownMasterMutation($class) {
        if($this->fifthClass($class)) throw new DomainException('Fifth-class skill and class changes require a verified server adapter.');
    }
    private $characterCache = [];
    public function characters($account) {
        if(isset($this->characterCache[$account])) {
            return $this->characterCache[$account];
        }
        return $this->characterCache[$account] = $this->rows('SELECT '.$this->characterSelect().' FROM '.$this->characterTable().' WHERE '.$this->characterColumn('AccountID').'=? ORDER BY '.$this->characterColumn('Name'),array($account));
    }
    public static function name($value) {
        if(!is_string($value) || !preg_match('/^[A-Za-z0-9_]{4,10}$/D',$value)) throw new DomainException('Use 4–10 letters, numbers or underscores for the new name.');
        return $value;
    }
    public static function number($value,$max=2000000000) {
        if(!is_scalar($value) || !preg_match('/^[0-9]+$/D',(string)$value) || (float)$value>$max) throw new DomainException('Enter a valid non-negative number.');
        return (int)$value;
    }
    public static function emptyEquipment($hex,$bytes,$nullable=false) {
        if($hex===null) return $nullable;
        return is_string($hex) && strlen($hex)===$bytes*2 && strspn(strtoupper($hex),'F')===strlen($hex);
    }
    public function allowedClasses() {
        $r=array(); foreach($this->cfg['classchange']['allowed_classes'] as $id) if((int)$id%16===0 && isset($this->classes[$id])) $r[(int)$id]=$this->className((int)$id);
        return $r;
    }
    /**
     * The published name of a class code.
     *
     * The class vocabulary owns the name; a deployment without the backend
     * runtime keeps the name of its own reviewed content.
     */
    private function className(int $id): string {
        if(class_exists('\WebEngine\Backend\Game\CharacterClasses')) return \WebEngine\Backend\Game\CharacterClasses::name($id,$this->classes);
        return (string)($this->classes[$id][0] ?? $id);
    }
    public function classChangeNeedsEmptyInventory() {
        return ($this->adapter['class_change_inventory']??null)==='full' || (int)($this->adapter['season']??0)>=210 || defined('_TBL_ENHANCE_') || stripos((string)($this->web['server_files']??''),'s21')!==false;
    }
    private function ready() {
        try {
            $statement=$this->query('SELECT TOP 0 RequestID,AccountID,CharacterName,Action,NewName,CreatedAt FROM '.$this->webTable('ZendaWeb_CHARACTER_ACTIONS').' WHERE RequestID=?',array(''));
            $statement->closeCursor();
        } catch(Throwable $error) {
            throw new DomainException('Character services are not installed for this database. Complete Character Services setup before using this action.');
        }
    }
    public function execute($account,$userid,$name,$action,array $input,$requestId) {
        if(empty($this->cfg['active']) || empty($this->cfg['actions'][$action]['active'])) throw new DomainException('This action is currently disabled.');
        if(!is_string($name) || strlen($name)>10 || $name==='') throw new DomainException('Select a character.');
        if(!is_string($requestId) || !preg_match('/^[a-f0-9]{48}$/D',$requestId)) throw new DomainException('Invalid request. Reload the page.');
        $s=$this->cfg['actions'][$action];
        $this->ready();
        $this->pdo->beginTransaction();
        try {
            // Serialize requests and prevent replay even across concurrent browser tabs.
            $status=$this->one('SELECT '.self::id(self::mapped('_CLMN_CONNSTAT_','ConnectStat')).' AS ConnectStat FROM '.$this->accountTable(self::mapped('_TBL_MS_','MEMB_STAT')).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::mapped('_CLMN_MS_MEMBID_','memb___id')).'=?',array($account));
            if(!$status || $status['ConnectStat']===null || (int)$status['ConnectStat']!==0) throw new DomainException('Disconnect your account from the game first.');
            if($this->one('SELECT RequestID FROM '.$this->webTable('ZendaWeb_CHARACTER_ACTIONS').' WITH (UPDLOCK,HOLDLOCK) WHERE RequestID=?',array($requestId))) throw new DomainException('This request was already processed. Reload the character.');
            $matches=$this->rows('SELECT TOP 2 '.$this->characterSelect().' FROM '.$this->characterTable().' WITH (UPDLOCK,HOLDLOCK) WHERE '.$this->characterColumn('Name').'=? AND '.$this->characterColumn('AccountID').'=?',array($name,$account));
            if(count($matches)!==1) throw new DomainException('Character does not belong to your account or its name is ambiguous.');
            $c=$matches[0];
            if(isset($c['CtlCode'])&&(int)$c['CtlCode']!==0)throw new DomainException('Withdraw the market listing or resolve the character block before using character services.');
            foreach(array('CustomAttackOffline','CustomStoreOffline') as $table) if($this->has($table,'Name') && $this->one('SELECT TOP 1 Name FROM dbo.'.self::id($table).' WHERE Name=?',array($name))) throw new DomainException('Disable offline attack and offline store before changing your character.');
            $zen=(int)($s['zen_cost']??0);
            if((int)$c['Money']<$zen) throw new DomainException('Not enough Zen.');
            $changes=array('Money'=>(int)$c['Money']-$zen); $newName=$name; $writeName=$name;
            if($action==='addstats') {
                if((int)$c['cLevel']<(int)$s['required_level']) throw new DomainException('Required character level not reached.');
                $total=0;
                foreach(array('Strength','Dexterity','Vitality','Energy','Leadership')as $stat) {
                    $n=self::number($input[$stat]??'0',\WebEngine\Backend\Game\CharacterLimits::ALLOCATION_MAXIMUM); $total+=$n;
                    if($stat==='Leadership'&&!$this->supports('leadership')) {
                        if($n>0) throw new DomainException('This server does not use Command.');
                        continue;
                    }
                    if($stat==='Leadership' && $n>0 && ((int)$c['Class']&240)!==64) throw new DomainException('This class does not use Command.');
                    if($n+(int)$c[$stat]>(int)$s['max_stats']) throw new DomainException('The maximum stat limit would be exceeded.');
                    $changes[$stat]=(int)$c[$stat]+$n;
                }
                if($total<max(1,(int)$s['minimum_limit']) || $total>(int)$c['LevelUpPoint']) throw new DomainException('Not enough available points or below the minimum allocation.');
                $changes['LevelUpPoint']=(int)$c['LevelUpPoint']-$total;
            } elseif($action==='resetstats') {
                $base=$this->baseStats((int)$c['Class']);
                $points=(int)$c['LevelUpPoint'];
                foreach($base as $stat=>$minimum) $points+=max(0,(int)$c[$stat]-(int)$minimum);
                $changes=array_merge($changes,$base,array('LevelUpPoint'=>self::number($points)));
            } elseif($action==='reset' || $action==='grandreset') {
                if((int)$c['cLevel']<(int)$s['required_level']) throw new DomainException('Required character level not reached.');
                $grand=$action==='grandreset'; $counter=$grand?'MasterResetCount':'ResetCount'; $next=(int)$c[$counter]+1;
                if(!empty($s['maximum_resets']) && $next>(int)$s['maximum_resets']) throw new DomainException('Maximum resets reached.');
                if($grand && (int)$c['ResetCount']<(int)$s['required_resets']) throw new DomainException('Not enough resets for a Grand Reset.');
                $changes[$counter]=$next; $changes['cLevel']=1; $changes['Experience']=0;
                if($grand) $changes['ResetCount']=(int)$c['ResetCount']-(int)$s['required_resets'];
                $points=(int)$s['points_reward']*(!empty($s['multiply_points'])?$next:1);
                if(!$grand && !empty($s['keep_stats'])) $points+=(int)$c['LevelUpPoint'];
                $changes['LevelUpPoint']=self::number($points);
                if(empty($s['keep_stats'])) $changes=array_merge($changes,$this->baseStats((int)$c['Class']));
                if(!empty($s['revert_class'])) { $this->requireKnownMasterMutation((int)$c['Class']); $changes['Class']=$this->classes[(int)$c['Class']]['class_group']??((int)$c['Class']&240); $changes['Quest']=null; }
                if(!empty($s['clear_inventory'])) $changes['Inventory']=null;
            } elseif($action==='clearskilltree') {
                if((int)$c['cLevel']<(int)$s['required_level']) throw new DomainException('Required character level not reached.');
                $this->requireKnownMasterMutation((int)$c['Class']);
                $this->clearMasterSkills($name,(int)$c['cLevel'],(int)$s['required_master_level']);
                $changes['MagicList']=null;
            } elseif($action==='clearpk') {
                if((int)$c['PkLevel']<=3) throw new DomainException('This character does not need PK clearing.');
                $changes+=array('PkLevel'=>3,'PkCount'=>0,'PkTime'=>0);
            } elseif($action==='unstick') {
                $changes+=array('MapNumber'=>(int)$s['map'],'MapPosX'=>(int)$s['x'],'MapPosY'=>(int)$s['y']);
            } elseif($action==='rename') {
                $newName=self::name($input['new_name']??null);
                if(strcasecmp($newName,$name)===0) throw new DomainException('Choose a different character name.');
                if($this->one('SELECT '.$this->characterColumn('Name').' FROM '.$this->characterTable().' WITH (UPDLOCK,HOLDLOCK) WHERE '.$this->characterColumn('Name').' COLLATE Latin1_General_CI_AS=CAST(? AS varchar(10))',array($newName))) throw new DomainException('That character name is already used.');
                $this->renameReferences($name,$newName,$account);
                // renameReferences changes the parent first so MuEmu can cascade its foreign keys.
                $writeName=$newName;
            } elseif($action==='classchange') {
                $target=self::number($input['new_class']??'',255);
                if(!array_key_exists($target,$this->allowedClasses()) || $target===((int)$c['Class']&240)) throw new DomainException('Choose a different available class.');
                if(!in_array($input['confirm_class_reset']??null,array('1',1),true)) throw new DomainException('Confirm the class change and progression reset.');
                $layout=$this->cfg['classchange'];
                $bytes=(int)$layout['item_bytes']*(int)$layout['equipment_slots'];
                // Use the adapter's reviewed full-inventory contract when item widths differ.
                $full=$this->classChangeNeedsEmptyInventory();
                $binary=$full?$this->characterColumn('Inventory'):'SUBSTRING('.$this->characterColumn('Inventory').',1,'.(int)$bytes.')';
                $inv=$this->one('SELECT CONVERT(varchar(max),'.$binary.',2) AS worn,DATALENGTH('.$this->characterColumn('Inventory').') AS size FROM '.$this->characterTable().' WHERE '.$this->characterColumn('Name').'=CAST(? AS varchar(10))',array($name));
                // A registered binary width is a storage contract, not an item decoder.
                // Do not accept a truncated or enlarged native blob just because it is FF.
                if($full && isset($this->adapter['inventory_bytes']) && (!$inv || (int)$inv['size']!==(int)$this->adapter['inventory_bytes'])) throw new DomainException('The inventory layout is not supported by this server profile.');
                if(!$inv || ($full?((int)$inv['size']<$bytes || !self::emptyEquipment($inv['worn'],(int)$inv['size'])):((int)$inv['size']!==(int)$layout['inventory_bytes'] || !self::emptyEquipment($inv['worn'],$bytes)))) throw new DomainException($full?'Empty your inventory and remove all equipped items before changing class.':'Remove all equipped items, weapons, armour, wings, pets and accessories first.');
                foreach(array('NewSlots','InventoryVisual')as $column) if($this->has(self::mapped('_TBL_CHR_','Character'),$column)) {
                    $extra=$this->one('SELECT CONVERT(varchar(max),'.self::id($column).',2) AS data,DATALENGTH('.self::id($column).') AS size FROM '.$this->characterTable().' WHERE '.$this->characterColumn('Name').'=CAST(? AS varchar(10))',array($name));
                    if(!$extra || !self::emptyEquipment($extra['data'],(int)$extra['size'],true)) throw new DomainException('Remove equipment from the extra and visual slots too.');
                }
                $oldBase=$this->baseStats((int)$c['Class']); $newBase=$this->baseStats($target); $points=(int)$c['LevelUpPoint'];
                foreach($oldBase as $stat=>$base) $points+=max(0,(int)$c[$stat]-$base);
                $changes=array_merge($changes,$newBase,array('Class'=>$target,'LevelUpPoint'=>self::number($points),'MagicList'=>null,'Quest'=>null));
                // Old-class master progression cannot be used by the new base class.
                $this->clearEnhancementProgress($name);
                $this->clearFifthClassPoints($name);
                $this->clearClassMasterProgress($name);
            } else throw new DomainException('Invalid character action.');
            $this->credits((int)($s['credit_config']??0),-(int)($s['credit_cost']??0),$account,$userid,$name);
            $this->credits((int)($s['reward_config']??0),(int)($s['reward_credits']??0),$account,$userid,$name);
            $columns=$this->characterColumns();
            $sets=array(); $args=array(); foreach($changes as $col=>$val) { if(!isset($columns[$col])) throw new RuntimeException('Unsupported character field.'); $sets[]=self::id($columns[$col]).'=?'; $args[]=$val; }
            $args[]=$writeName; $args[]=$account;
            $identity='';
            if(defined('_CLMN_CHR_CHARIDX_')){
                if(!isset($c['CharacterIndex'])||!preg_match('/^[0-9]{1,19}$/D',(string)$c['CharacterIndex'])) throw new DomainException('The character index is unavailable.');
                $identity=' AND '.self::id(self::mapped('_CLMN_CHR_CHARIDX_','CharacterIndex')).'=?';$args[]=$c['CharacterIndex'];
            }
            $this->write('UPDATE '.$this->characterTable().' SET '.implode(',',$sets).' WHERE '.$this->characterColumn('Name').'=? AND '.$this->characterColumn('AccountID').'=?'.$identity,$args);
            $this->write('INSERT INTO '.$this->webTable('ZendaWeb_CHARACTER_ACTIONS').' (RequestID,AccountID,CharacterName,Action,NewName,CreatedAt) VALUES (?,?,?,?,?,GETDATE())',array($requestId,$account,$name,$action,$newName));
            $verify=$this->one('SELECT RequestID FROM '.$this->webTable('ZendaWeb_CHARACTER_ACTIONS').' WHERE RequestID=?',array($requestId));
            if(!$verify) throw new RuntimeException('Character transaction was rolled back.');
            if(!$this->pdo->commit()) throw new RuntimeException('Could not save character.');
            unset($this->characterCache[$account]);
            return $newName;
        } catch(Throwable $e) { if($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
    private function clearMasterSkills($name,$level,$requiredMasterLevel) {
        if(!$this->supports('master_progression')) throw new DomainException('This server does not use master skill progression.');
        if(defined('_TBL_ENHANCE_')) throw new DomainException('Master skill clearing requires a verified point-allocation policy for this server.');
        $table=self::mapped('_TBL_MASTERLVL_','MasterSkillTree');
        [$nameColumn,$identifier]=$this->masterIdentifier($name);
        $levelColumn=self::mapped('_CLMN_ML_LVL_','MasterLevel');
        $pointColumn=self::mapped('_CLMN_ML_POINT_','MasterPoint');
        if(!$this->has($table,$pointColumn)||!$this->has($table,$levelColumn))throw new DomainException('Master skill data is unavailable for this server.');
        $matches=$this->rows('SELECT TOP 2 * FROM dbo.'.self::id($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($nameColumn).'=?',array($identifier));
        if(count($matches)!==1)throw new DomainException('Master skill data is unavailable or ambiguous for this character.');
        $master=$matches[0];
        $masterLevel=(int)$master[$levelColumn];
        if($masterLevel<$requiredMasterLevel)throw new DomainException('Required master level not reached.');
        $enhancementColumn=defined('_CLMN_ML_I4SP_')?self::mapped('_CLMN_ML_I4SP_','i4thSkillPoint'):null;
        $enhancement=$enhancementColumn!==null&&array_key_exists($enhancementColumn,$master)?max(0,$level+$masterLevel-800):0;
        $sets=[self::id($pointColumn).'=?'];$args=[max(0,$masterLevel-$enhancement)];
        if($enhancementColumn!==null&&array_key_exists($enhancementColumn,$master)){$sets[]=self::id($enhancementColumn).'=?';$args[]=$enhancement;}
        $skillColumn=self::mapped('_CLMN_ML_SKILL_','MasterSkill');
        if(array_key_exists($skillColumn,$master))$sets[]=self::id($skillColumn).'=NULL';
        $args[]=$identifier;
        $this->write('UPDATE dbo.'.self::id($table).' SET '.implode(',',$sets).' WHERE '.self::id($nameColumn).'=?',$args);
    }
    private function clearClassMasterProgress($name) {
        if(!$this->supports('master_progression')) return;
        $table=self::mapped('_TBL_MASTERLVL_','MasterSkillTree'); [$key,$identifier]=$this->masterIdentifier($name);
        if(!$this->has($table,$key)) return;
        if(strcasecmp($table,self::mapped('_TBL_CHR_','Character'))!==0) {
            $this->write('DELETE FROM dbo.'.self::id($table).' WHERE '.self::id($key).'=?',array($identifier)); return;
        }
        // IGCN stores master progression on Character. Deleting that row would delete the character.
        $fields=array(
            self::mapped('_CLMN_ML_LVL_','MasterLevel')=>0,self::mapped('_CLMN_ML_EXP_','MasterExperience')=>0,
            self::mapped('_CLMN_ML_NEXP_','MasterNextExperience')=>0,self::mapped('_CLMN_ML_POINT_','MasterPoint')=>0
        );
        if(defined('_CLMN_ML_I4SP_')) $fields[self::mapped('_CLMN_ML_I4SP_','i4thSkillPoint')]=0;
        foreach(array('i5thSkillPoint','i5thSkillPointAdd') as $column) if($this->has($table,$column)) $fields[$column]=0;
        if(defined('_CLMN_ML_SKILL_')) $fields[self::mapped('_CLMN_ML_SKILL_','MasterSkill')]=null;
        $sets=array(); $args=array();
        foreach($fields as $column=>$value) if($this->has($table,$column)) { $sets[]=self::id($column).'=?'; $args[]=$value; }
        if(!$sets) throw new DomainException('Master progression cannot be safely cleared for this server.');
        $args[]=$identifier; $this->write('UPDATE dbo.'.self::id($table).' SET '.implode(',',$sets).' WHERE '.self::id($key).'=?',$args);
    }
    private function clearEnhancementProgress($name) {
        if(!defined('_TBL_ENHANCE_')) return;
        $table=self::mapped('_TBL_ENHANCE_','EnhanceSkillTree');
        $key=self::mapped('_CLMN_ENH_NAME_','Name'); $identifier=$name;
        if(defined('_CLMN_ENH_CHARIDX_')) {
            list($unused,$identifier)=$this->masterIdentifier($name);
            $key=self::mapped('_CLMN_ENH_CHARIDX_','CharacterIndex');
        }
        if(!$this->has($table,$key)) throw new DomainException('Enhancement progression mapping is unavailable.');
        // A base class has no enhancement tree; the DataServer recreates its row.
        $this->write('DELETE FROM dbo.'.self::id($table).' WHERE '.self::id($key).'=?',array($identifier));
    }
    private function clearFifthClassPoints($name) {
        if(!$this->supports('master_progression')) return;
        $table=self::mapped('_TBL_CHR_','Character');$sets=array();$args=array();
        foreach(array('i5thSkillPoint','i5thSkillPointAdd') as $column)if($this->has($table,$column)){$sets[]=self::id($column).'=?';$args[]=0;}
        if(!$sets)return;
        $args[]=$name;$this->write('UPDATE '.$this->characterTable().' SET '.implode(',',$sets).' WHERE '.$this->characterColumn('Name').'=?',$args);
    }
    private function masterIdentifier($name) {
        if(!defined('_CLMN_ML_CHARIDX_')) return array(self::mapped('_CLMN_ML_NAME_','Name'),$name);
        if(!defined('_CLMN_CHR_CHARIDX_')) throw new DomainException('The master character-index mapping is incomplete.');
        $rows=$this->rows('SELECT TOP 2 '.self::id(self::mapped('_CLMN_CHR_CHARIDX_','CharacterIndex')).' AS CharacterIndex FROM '.$this->characterTable().' WITH (UPDLOCK,HOLDLOCK) WHERE '.$this->characterColumn('Name').'=?',array($name));
        if(count($rows)!==1||!isset($rows[0]['CharacterIndex'])||!preg_match('/^[0-9]{1,19}$/D',(string)$rows[0]['CharacterIndex'])) throw new DomainException('The master character index is unavailable or ambiguous.');
        return array(self::mapped('_CLMN_ML_CHARIDX_','CharacterIndex'),$rows[0]['CharacterIndex']);
    }
    private function baseStats($class) {
        $b=$this->classes[$class]['base_stats']??null;
        if(!$b) throw new DomainException('Character class is not configured.');
        $stats=array('Strength'=>(int)$b['str'],'Dexterity'=>(int)$b['agi'],'Vitality'=>(int)$b['vit'],'Energy'=>(int)$b['ene']);
        if($this->supports('leadership')) $stats['Leadership']=(int)$b['cmd'];
        return $stats;
    }
    private function credits($configId,$amount,$account,$userid,$name) {
        if(!$amount) return;
        $c=$this->one('SELECT * FROM '.$this->accountTable('ZendaWeb_CREDITS_CONFIG').' WHERE config_id=?',array($configId));
        if(!$c) throw new DomainException('The credit cost/reward configuration is missing. Contact an administrator.');
        $who=array('username'=>$account,'userid'=>$userid,'character'=>$name);
        if(!isset($who[$c['config_user_col_id']])) throw new DomainException('Unsupported credit identifier.');
        $table=($c['config_database']==='MuOnline'?'dbo.':$this->accountTablePrefix()).self::id($c['config_table']);
        $col=self::id($c['config_credits_col']); $id=self::id($c['config_user_col']); $value=$who[$c['config_user_col_id']];
        $row=$this->one('SELECT '.$col.' AS balance FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$id.'=?',array($value));
        if(!$row) throw new DomainException('Credit balance record is missing. Contact an administrator.');
        $next=(int)$row['balance']+$amount;
        if($next<0 || $next>2000000000) throw new DomainException('Insufficient credits or credit balance limit reached.');
        $this->write('UPDATE '.$table.' SET '.$col.'=? WHERE '.$id.'=?',array($next,$value));
    }
    private function accountTablePrefix() { return !empty($this->web['SQL_USE_2_DB'])?self::id($this->web['SQL_DB_2_NAME']).'.dbo.':'dbo.'; }
    /** Native extra slots remain discoverable; declared aliases must resolve exactly. */
    private function renameSlotColumns($table) {
        $columns=array(); $slots=array();
        foreach($this->rows("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dbo' AND TABLE_NAME=?",array($table)) as $row) {
            $column=$row['COLUMN_NAME']??null;
            if(!is_string($column)) continue;
            $columns[$column]=true;
            if(preg_match('/^GameID([1-9][0-9]{0,2})$/D',$column,$match)) $slots[(int)$match[1]]=$column;
        }
        foreach(get_defined_constants() as $constant=>$column) if(preg_match('/^_CLMN_AC_GAMEID_([1-9][0-9]{0,2})_$/D',$constant,$match)) {
            self::id($column);
            if(!isset($columns[$column])) throw new DomainException('Character slot mapping is unavailable for this server.');
            $slots[(int)$match[1]]=$column;
        }
        $selected=self::mapped('_CLMN_GAMEIDC_','GameIDC');
        if(!$slots || !isset($columns[$selected]) || in_array($selected,$slots,true) || count(array_unique($slots))!==count($slots)) throw new DomainException('Character slot mapping is incomplete or ambiguous for this server.');
        ksort($slots,SORT_NUMERIC);
        return array($slots,$selected);
    }
    private function renameReferences($old,$new,$account) {
        if(defined('_CLMN_CHR_CHARIDX_')){
            $existing=$this->rows('SELECT TOP 2 '.$this->characterColumn('Name').' FROM '.$this->characterTable().' WITH (UPDLOCK,HOLDLOCK) WHERE '.$this->characterColumn('Name').'=?',array($old));
            if(count($existing)!==1)throw new DomainException('A character with an ambiguous name cannot be renamed.');
        }
        $refs=array_merge($this->cfg['rename_references'],$this->adapter['rename_references']??array());
        $accountTable=self::mapped('_TBL_AC_','AccountCharacter');
        list($slots,$selected)=$this->renameSlotColumns($accountTable);
        foreach($slots as $column) $refs[]=array($accountTable,$column);
        $refs[]=array($accountTable,$selected);
        $refs[]=array(self::mapped('_TBL_GUILD_','Guild'),self::mapped('_CLMN_GUILD_MASTER_','G_Master'));
        $refs[]=array(self::mapped('_TBL_GUILDMEMB_','GuildMember'),self::mapped('_CLMN_GUILDMEMB_CHAR_','Name'));
        if($this->supports('master_progression')) $refs[]=array(self::mapped('_TBL_MASTERLVL_','MasterSkillTree'),self::mapped('_CLMN_ML_NAME_','Name'));
        if(defined('_TBL_ENHANCE_')&&defined('_CLMN_ENH_NAME_')) $refs[]=array(self::mapped('_TBL_ENHANCE_','EnhanceSkillTree'),self::mapped('_CLMN_ENH_NAME_','Name'));
        $legacy=array(
            'Guild'=>array(self::mapped('_TBL_GUILD_','Guild'),'G_Master'=>self::mapped('_CLMN_GUILD_MASTER_','G_Master')),
            'GuildMember'=>array(self::mapped('_TBL_GUILDMEMB_','GuildMember'),'Name'=>self::mapped('_CLMN_GUILDMEMB_CHAR_','Name')),
            'MasterSkillTree'=>array(self::mapped('_TBL_MASTERLVL_','MasterSkillTree'),'Name'=>self::mapped('_CLMN_ML_NAME_','Name')),
            'Gens_Rank'=>array(self::mapped('_TBL_GENS_','Gens_Rank'),'Name'=>self::mapped('_CLMN_GENS_NAME_','Name')),
            'AccountCharacter'=>array($accountTable,'GameIDC'=>$selected)
        );
        foreach($slots as $number=>$column) $legacy['AccountCharacter']['GameID'.$number]=$column;
        $available=array();
        foreach($refs as $ref) {
            list($table,$col)=$ref;
            if(isset($legacy[$table])) { $map=$legacy[$table]; $table=$map[0]; $col=$map[$col]??$col; }
            if(strcasecmp($table,self::mapped('_TBL_CHR_','Character'))===0 && strcasecmp($col,self::mapped('_CLMN_CHR_NAME_','Name'))===0) continue;
            if(!$this->has($table,$col)) continue;
            $t='dbo.'.self::id($table); $c=self::id($col);
            // Do not attach orphaned records from a formerly-used name to this character.
            if($this->one('SELECT TOP 1 '.$c.' FROM '.$t.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$c.'=CAST(? AS varchar(10))',array($new))) throw new DomainException('That name is reserved by existing character records.');
            $available[$table.':'.$col]=array($table,$col,$t,$c);
        }
        // Louis MuEmu protects quest rows with ON UPDATE CASCADE. Renaming the
        // parent first lets SQL Server update those children without violating the FK.
        $this->write('UPDATE '.$this->characterTable().' SET '.$this->characterColumn('Name').'=CAST(? AS varchar(10)) WHERE '.$this->characterColumn('Name').'=CAST(? AS varchar(10)) AND '.$this->characterColumn('AccountID').'=?',array($new,$old,$account));
        foreach($available as $ref) {
            list($table,$col,$t,$c)=$ref;
            if($this->isCascadeReference($table,$col)) continue;
            $this->write('UPDATE '.$t.' SET '.$c.'=CAST(? AS varchar(10)) WHERE '.$c.'=CAST(? AS varchar(10))',array($new,$old));
        }
    }
    private function isCascadeReference($table,$column) {
        return (bool)$this->one("SELECT TOP 1 1 AS found
            FROM sys.foreign_key_columns fkc
            INNER JOIN sys.foreign_keys fk ON fk.object_id=fkc.constraint_object_id
            WHERE OBJECT_NAME(fkc.parent_object_id)=?
              AND COL_NAME(fkc.parent_object_id,fkc.parent_column_id)=?
              AND OBJECT_NAME(fkc.referenced_object_id)=?
              AND COL_NAME(fkc.referenced_object_id,fkc.referenced_column_id)=?
              AND fk.update_referential_action=1",array($table,$column,self::mapped('_TBL_CHR_','Character'),self::mapped('_CLMN_CHR_NAME_','Name')));
    }
}
