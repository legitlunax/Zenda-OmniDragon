<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Explicit memory-only codec/geometry. Never infer production formats from these fixtures.
\WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive(new \WebEngine\Backend\Database\Universal\CapabilityRegistry([
    'item_format'=>['codec'=>'muemu-16','item_bytes'=>16,'layout_id'=>null],
    'storage_readiness'=>['inventory'=>['offset'=>12,'width'=>8,'height'=>8,'column_bytes'=>1216]],
]));
/** In-memory database for the actual gift and marketplace services. No connections. */
final class ServiceDatabaseFixture
{
    public $db;
    public array $data=[],$schema=[],$queries=[],$columnDefaults=[];
    public bool $active=false,$failCommit=false,$lostTransaction=false,$legacyOdbcParameters=false;
    public ?string $failWrite=null,$ignoreWrite=null;
    public int $commits=0,$rollbacks=0;
    private array $snapshot=[];
    public function __construct()
    {
        $this->db=$this;
        $this->data[_TBL_MI_]=[];$this->data[_TBL_MS_]=[];
        foreach(['Seller'=>1,'Buyer'=>2,'Other'=>3] as $name=>$id){
            $this->data[_TBL_MI_][]=[_CLMN_USERNM_=>$name,_CLMN_MEMBID_=>$id,_CLMN_EMAIL_=>strtolower($name).'@example.test',_CLMN_BLOCCODE_=>0];
            $this->data[_TBL_MS_][]=[_CLMN_MS_MEMBID_=>$name,_CLMN_CONNSTAT_=>0];
        }
        $character=[_CLMN_CHR_NAME_=>'Hero',_CLMN_CHR_ACCID_=>'Seller',_CLMN_CHR_CLASS_=>0,_CLMN_CHR_LVL_=>400,_CLMN_CHR_RSTS_=>10,_CLMN_CHR_GRSTS_=>1,_CLMN_CHR_ZEN_=>500,'CtlCode'=>0,'Inventory'=>'SYNTHETIC-ITEM-BYTES','MagicList'=>'SYNTHETIC-SKILLS','Quest'=>'SYNTHETIC-QUESTS'];
        $character['Inventory']=str_repeat(chr(255),1216);
        if(defined('_CLMN_CHR_CHARIDX_'))$character[_CLMN_CHR_CHARIDX_]='9223372036854770000';
        $character+=[_CLMN_CHR_STAT_STR_=>1234,_CLMN_CHR_STAT_AGI_=>2345,_CLMN_CHR_STAT_VIT_=>3456,_CLMN_CHR_STAT_ENE_=>4567,_CLMN_CHR_STAT_CMD_=>5678];
        $this->data[_TBL_CHR_]=[$character];
        $this->data[_TBL_AC_]=[
          [_CLMN_AC_ID_=>'Seller','GameID1'=>null,'GameID20'=>'Hero',_CLMN_GAMEIDC_=>'Hero'],
          [_CLMN_AC_ID_=>'Buyer','GameID1'=>'OtherHero','GameID20'=>null,_CLMN_GAMEIDC_=>'OtherHero'],
          [_CLMN_AC_ID_=>'Other','GameID1'=>null,'GameID20'=>null,_CLMN_GAMEIDC_=>null]
        ];
        if(defined('_CLMN_CHR_CHARIDX_'))foreach($this->data[_TBL_AC_] as $i=>&$row){$row['CharacterIndex_1']=$i===1?'42':-1;$row['CharacterIndex_20']=$i===0?$character[_CLMN_CHR_CHARIDX_]:-1;$row['AccountIndex']='922337203685400000'.($i+1);}unset($row);
        // Include every registered native slot while retaining the legacy slot-20 cases.
        foreach($this->data[_TBL_AC_] as $i=>&$row)for($slot=1;$slot<=32;$slot++){
            $key='_CLMN_AC_GAMEID_'.$slot.'_';if(!defined($key))continue;$column=(string)constant($key);
            if(!array_key_exists($column,$row))$row[$column]=$i===1?'Reserved'.$slot:null;
            if(defined('_CLMN_CHR_CHARIDX_')){
                $indexKey='_CLMN_AC_CHARIDX_'.$slot.'_';$indexColumn=defined($indexKey)?(string)constant($indexKey):'CharacterIndex_'.$slot;
                if(!array_key_exists($indexColumn,$row))$row[$indexColumn]=$i===1?'99':-1;
            }
        }unset($row);
        $this->data['Wallet']=[['Owner'=>'Seller','Balance'=>100],['Owner'=>'Buyer','Balance'=>1000],['Owner'=>'Other','Balance'=>1000],['Owner'=>'Hero','Balance'=>50]];
        $this->data['ZendaWeb_CREDITS_CONFIG']=[];
        foreach(['username','character'] as $i=>$type)$this->data['ZendaWeb_CREDITS_CONFIG'][]=['config_id'=>$i+1,'config_title'=>$i===0?'Tokens':'Character Points','config_database'=>'MuOnline','config_table'=>'Wallet','config_credits_col'=>'Balance','config_user_col'=>'Owner','config_user_col_id'=>$type,'config_checkonline'=>0];
        foreach(['ZendaWeb_CREDITS_LOGS','ZendaWeb_GIFT_CODES_V2','ZendaWeb_GIFT_REDEMPTIONS_V2','ZendaWeb_CHARACTER_MARKET_V2',_TBL_GUILDMEMB_,'Vip'] as $table)$this->data[$table]=[];
        foreach($this->data as $table=>$rows)foreach(array_keys($rows[0]??[]) as $column)$this->schema[$table][$column]=is_int($rows[0][$column])?'int':'varchar';
        if(defined('_CLMN_CHR_CHARIDX_'))foreach(array_keys($this->schema[_TBL_AC_]) as $column)if(strpos($column,'CharacterIndex_')===0)$this->columnDefaults[_TBL_AC_][$column]='((-1))';
        $this->schema['Wallet']['Balance']='int';$this->schema[_TBL_GUILDMEMB_][_CLMN_GUILDMEMB_CHAR_]='varchar';
        $this->schema['Vip']=['Account'=>'varchar','Tier'=>'int','Until'=>'datetime'];
        // Independent master storage may carry an optional native account owner.
        if(defined('_CLMN_ML_ACCID_')&&_TBL_MASTERLVL_!==_TBL_CHR_){
            $this->data[_TBL_MASTERLVL_]=[];
            $this->schema[_TBL_MASTERLVL_]=[_CLMN_ML_NAME_=>'varchar',_CLMN_ML_ACCID_=>'varchar'];
            if(defined('_CLMN_ML_CHARIDX_'))$this->schema[_TBL_MASTERLVL_][_CLMN_ML_CHARIDX_]='bigint';
        }
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{$this->snapshot=unserialize(serialize($this->data));$this->active=true;return true;}
    public function commit():bool{if($this->failCommit)return false;++$this->commits;$this->active=false;return true;}
    public function rollBack():bool{$this->data=$this->snapshot;$this->active=false;++$this->rollbacks;return true;}
    public function fetchOneOrFail(string $sql,array $args=[]):?array{return $this->fetchAllOrFail($sql,$args)[0]??null;}
    public function fetchAllOrFail(string $sql,array $args=[]):array
    {
        $this->queries[]=[$sql,$args,$this->active];
        if(strpos($sql,'@@TRANCOUNT')!==false)return [['transaction_count'=>$this->active&&!$this->lostTransaction?1:0,'transaction_state'=>$this->lostTransaction?0:1]];
        if(strpos($sql,'OBJECT_ID(')!==false){preg_match('/\[([^\]]+)\]$/',$args[0],$m);return [['object_id'=>array_key_exists($m[1],$this->data)?1:null]];}
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){$result=[];foreach($this->schema[$args[0]]??[] as $name=>$type)$result[]=['COLUMN_NAME'=>$name,'DATA_TYPE'=>$type,'IS_NULLABLE'=>'YES','COLUMN_DEFAULT'=>$this->columnDefaults[$args[0]][$name]??null];return $result;}
        if(strpos($sql,'sys.columns')!==false){$result=[];foreach($this->schema[$args[1]]??[] as $name=>$type)$result[]=['name'=>$name,'type'=>$type,'precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>1,'default_id'=>1];return $result;}
        if(strpos($sql,'SELECT TOP 1 o.[Name]')===0){preg_match('/\.\[([^\]]+)\] o /',$sql,$m);return $this->data[$m[1]]??[];}
        if(strpos($sql,'ROW_NUMBER()')!==false){
            if($this->legacyOdbcParameters&&(strpos($sql,'m.state=CAST(? AS varchar(12))')===false||strpos($sql,'LIKE CAST(? AS varchar(21))')===false||count($args)!==2))throw new RuntimeException('Legacy ODBC text parameters cannot be compared directly in the market subquery.');
            if(!preg_match('/WHERE row_number>([0-9]+) AND row_number<=([0-9]+)/',$sql,$bounds))throw new RuntimeException('Fixture pagination bounds unavailable.');
            $prefix=str_replace('!_','_',substr($args[1],0,-1));$result=[];
            preg_match_all('/c\.\[([^\]]+)\] AS \[([^\]]+)\]/',$sql,$projection,PREG_SET_ORDER);
            foreach($this->data['ZendaWeb_CHARACTER_MARKET_V2'] as $listing)if($listing['state']===$args[0]&&strncasecmp($listing['character_name'],$prefix,strlen($prefix))===0)foreach($this->data[_TBL_CHR_] as $c)if($c[_CLMN_CHR_NAME_]===$listing['character_name']&&$c[_CLMN_CHR_ACCID_]===$listing['seller']){
                $row=$listing;foreach($projection as $field)$row[$field[2]]=$c[$field[1]]??null;$result[]=$row;
            }
            usort($result,static function(array $a,array $b):int{return $b['id']<=>$a['id'];});
            return array_slice($result,(int)$bounds[1],(int)$bounds[2]-(int)$bounds[1]);
        }
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?\[?dbo\]?\.\[([^\]]+)\]/',$sql,$m))throw new RuntimeException('Unhandled fixture query: '.$sql);
        $table=$m[1];$rows=unserialize(serialize($this->data[$table]??[]));
        if(strpos($sql,'JOIN')!==false&&$table==='ZendaWeb_GIFT_REDEMPTIONS_V2'){
            $result=[];foreach($rows as $row)if($row['account_id']===$args[0])foreach($this->data['ZendaWeb_GIFT_CODES_V2'] as $code)if($code['id']===$row['code_id'])$result[]=array_merge($row,['title'=>$code['title']]);return $result;
        }
        if(strpos($sql,'WHERE (code_id=')!==false)$rows=array_filter($rows,static function($r)use($args){return ($r['code_id']==$args[0]&&$r['account_id']===$args[1])||$r['request_id']===$args[2];});
        elseif(strpos($sql,'WHERE (character_name=')!==false)$rows=array_filter($rows,static function($r)use($args){return ($r['character_name']===$args[0]&&$r['state']===$args[1])||$r['request_id']===$args[2];});
        elseif(strpos($sql,'WHERE rewards LIKE')!==false)$rows=array_filter($rows,static function($r)use($args){return strpos($r['rewards'],trim($args[0],'%'))!==false;});
        else{
            $where=strpos($sql,' WHERE ');if($where!==false){preg_match_all('/(?:WHERE|AND) (?:[a-z]+\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?=\?/i',substr($sql,$where),$conditions);foreach($conditions[1] as $i=>$column)$rows=array_filter($rows,static function($r)use($column,$args,$i){return (string)($r[$column]??'')===(string)$args[$i];});}
        }
        if(preg_match('/AND \[([^\]]+)\]=CAST\(\? AS varchar\(19\)\)/',$sql,$expiryMatch)){
            $column=$expiryMatch[1];$expected=$this->storedValue($table,$column,$args[1]);
            $rows=array_filter($rows,static function($row)use($column,$expected){return ($row[$column]??null)===$expected;});
        }
        $rows=array_values($rows);
        if(strpos($sql,' AS inventory_hex ')!==false){return array_map(static function($row){return ['inventory_hex'=>strtoupper(bin2hex($row[defined('_CLMN_CHR_INV_')?constant('_CLMN_CHR_INV_'):'Inventory']))];},$rows);}
        if(strpos($sql,' AS available ')!==false){foreach($rows as &$row)$row['available']=(!$row['starts_at']||$row['starts_at']<=gmdate('Y-m-d H:i:s'))&&(!$row['expires_at']||$row['expires_at']>gmdate('Y-m-d H:i:s'))?1:0;unset($row);}
        if(preg_match('/^SELECT (?:TOP \d+ )?(.*?) FROM /s',$sql,$select)&&strpos($select[1],'*')===false){
            $result=[];foreach($rows as $row){$projection=[];foreach(explode(',',$select[1]) as $field){if(preg_match('/^\s*(?:[a-z]+\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?(?: AS \[?([A-Za-z_][A-Za-z0-9_]*)\]?)?\s*$/i',$field,$p))$projection[$p[2]??$p[1]]=$row[$p[1]]??null;else throw new RuntimeException('Unhandled projection: '.$field);}$result[]=$projection;}return $result;
        }
        return $rows;
    }
    public function executeOrFail(string $sql,array $args=[]):void
    {
        $this->queries[]=[$sql,$args,$this->active];if(!$this->active&&strpos($sql,' SET enabled=')===false)throw new LogicException('Write outside operation transaction.');
        if($this->failWrite!==null&&strpos($sql,$this->failWrite)!==false)throw new RuntimeException('Injected persistence failure.');
        if($this->ignoreWrite!==null&&strpos($sql,$this->ignoreWrite)!==false)return;
        if(strpos($sql,'SET ANSI_NULLS ON;')===0)return;
        if(!preg_match('/(?:UPDATE|INTO|FROM) (?:\[[^\]]+\]\.)?\[?dbo\]?\.\[([^\]]+)\]/',$sql,$m))throw new RuntimeException('Unhandled fixture write: '.$sql);$table=$m[1];
        if(strpos($sql,'DELETE FROM ')===0){
            if(!in_array($table,['ZendaWeb_GIFT_CODES_V2','ZendaWeb_GIFT_REDEMPTIONS_V2'],true)||!preg_match('/ WHERE (id|code_id)=\?$/',$sql,$condition))throw new RuntimeException('Unhandled fixture deletion.');
            $this->data[$table]=array_values(array_filter($this->data[$table],static function($row)use($condition,$args){return (string)$row[$condition[1]]!==(string)$args[0];}));return;
        }
        if(strpos($sql,'INSERT')===0){
            preg_match('/\(([^)]+)\) VALUES/',$sql,$insert);$fields=array_map(static function($x){return trim($x,' []');},explode(',',$insert[1]));$row=array_combine($fields,$args);
            if($table==='ZendaWeb_GIFT_CODES_V2')$row+=['id'=>count($this->data[$table])+1,'used_count'=>0,'enabled'=>1,'created_at'=>gmdate('Y-m-d H:i:s')];
            if($table==='ZendaWeb_CHARACTER_MARKET_V2')$row+=['id'=>count($this->data[$table])+1,'state'=>'listed','buyer'=>null,'created_at'=>gmdate('Y-m-d H:i:s'),'completed_at'=>null];
            if($table==='ZendaWeb_GIFT_REDEMPTIONS_V2')$row+=['redeemed_at'=>gmdate('Y-m-d H:i:s')];
            foreach($row as $column=>$value)$row[$column]=$this->storedValue($table,$column,$value);
            $this->data[$table][]=$row;return;
        }
        preg_match('/SET (.*?) WHERE (.*)$/',$sql,$update);$sets=preg_split('/,(?![^()]*\))/',$update[1]);$setCount=substr_count($update[1],'?');$where=$update[2];preg_match_all('/\[?([A-Za-z_][A-Za-z0-9_]*)\]?=\?/',$where,$conditions);
        foreach($this->data[$table] as &$row){$match=true;foreach($conditions[1] as $i=>$column)if((string)($row[$column]??'')!==(string)$args[$setCount+$i])$match=false;if(!$match)continue;
            $i=0;foreach($sets as $set){preg_match('/^\s*\[?([A-Za-z_][A-Za-z0-9_]*)\]?=(.*)$/',$set,$field);$column=$field[1];$value=$field[2];
                if(strpos($value,'SYSUTCDATETIME')!==false)$row[$column]=gmdate('Y-m-d H:i:s');
                elseif($value==='used_count+1')++$row[$column];
                elseif(strpos($value,'+?')!==false)$row[$column]=($row[$column]??0)+$args[$i++];
                elseif($value==='?')$row[$column]=$this->storedValue($table,$column,$args[$i++]);else throw new RuntimeException('Unhandled fixture assignment: '.$set);
            }
        }unset($row);
    }
    /** SQL Server smalldatetime stores minutes, rounding seconds >= 30 upward. */
    private function storedValue(string $table,string $column,$value)
    {
        if(($this->schema[$table][$column]??null)!=='smalldatetime'||$value===null)return $value;
        $date=new DateTimeImmutable((string)$value);
        if((int)$date->format('s')>=30)$date=$date->modify('+1 minute');
        return $date->format('Y-m-d H:i:00');
    }
}
