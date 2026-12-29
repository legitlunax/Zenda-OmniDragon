<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Game\Schema;

/** Explicit native projections only; no emulator procedures or native writes. */
final class SqlRepository implements Repository
{
    private $db;
    private CreditCurrencies $wallet;
    private array $tables=[];
    private array $native=[];
    private ?array $supported=null;
    private const JSON_LIMIT=2097152;
    private const WEBSITE=[
        'cycles'=>'ZendaWeb_CASTLE_SIEGE_CYCLES', 'awards'=>'ZendaWeb_CASTLE_SIEGE_AWARDS',
        'registrations'=>'ZendaWeb_CASTLE_SIEGE_REGISTRATIONS', 'audit'=>'ZendaWeb_CASTLE_SIEGE_AUDIT',
    ];

    public function __construct($db,CreditCurrencies $wallet,array $tables=[])
    {
        $this->db=$db;$this->wallet=$wallet;
        foreach(self::WEBSITE as $key=>$table){
            // This connection-local seam is for isolated SQL fixtures, never request input.
            if(isset($tables[$key])){
                if(!is_string($tables[$key])||!preg_match('/^#[A-Za-z][A-Za-z0-9_]{0,100}$/D',$tables[$key]))throw new \InvalidArgumentException('Invalid temporary Castle Siege table.');
                $this->tables[$key]=$tables[$key];
            }else $this->tables[$key]=$wallet->qualifiedTable('ZendaWeb',$table);
        }
        $definitions=[
            'castle'=>['_TBL_MUCASTLE_DATA_','MuCastle_DATA','MuOnline',[
                'group'=>['_CLMN_MCD_MAPSRVGRP_','MAP_SVR_GROUP'],'start'=>['_CLMN_MCD_START_','SIEGE_START_DATE'],
                'end'=>['_CLMN_MCD_END_','SIEGE_END_DATE'],'ended'=>['_CLMN_MCD_ENDED_','SIEGE_ENDED'],
                'list_set'=>['_CLMN_MCD_LIST_SET_','SIEGE_GUILDLIST_SETTED'],'occupied'=>['_CLMN_MCD_OCCUPY_','CASTLE_OCCUPY'],
                'owner'=>['_CLMN_MCD_GUILD_OWNER_','OWNER_GUILD'],'treasury'=>['_CLMN_MCD_MONEY_','MONEY'],
                'chaos'=>['_CLMN_MCD_TRC_','TAX_RATE_CHAOS'],'store'=>['_CLMN_MCD_TRS_','TAX_RATE_STORE'],'hunt'=>['_CLMN_MCD_THZ_','TAX_HUNT_ZONE'],
            ]],
            'guild'=>['_TBL_GUILD_','Guild','MuOnline',[
                'id'=>['_CLMN_GUILD_NUMBER_','Number'],'name'=>['_CLMN_GUILD_NAME_','G_Name'],
                'master'=>['_CLMN_GUILD_MASTER_','G_Master'],'mark'=>['_CLMN_GUILD_LOGO_','G_Mark'],'union'=>['_CLMN_GUILD_UNION_','G_Union'],
            ]],
            'members'=>['_TBL_GUILDMEMB_','GuildMember','MuOnline',[
                'character'=>['_CLMN_GUILDMEMB_CHAR_','Name'],'guild'=>['_CLMN_GUILDMEMB_NAME_','G_Name'],
            ]],
            'characters'=>['_TBL_CHR_','Character','MuOnline',[
                'name'=>['_CLMN_CHR_NAME_','Name'],'account'=>['_CLMN_CHR_ACCID_','AccountID'],
                'level'=>['_CLMN_CHR_LVL_','cLevel'],
            ]],
            'accounts'=>['_TBL_MI_','MEMB_INFO','Me_MuOnline',[
                'id'=>['_CLMN_MEMBID_','memb_guid'],'username'=>['_CLMN_USERNM_','memb___id'],
            ]],
            'registered'=>['_TBL_MUCASTLE_RS_','MuCastle_REG_SIEGE','MuOnline',[
                'group'=>['_CLMN_MCRS_MAPSRVGRP_','MAP_SVR_GROUP'],'guild'=>['_CLMN_MCRS_GUILD_','REG_SIEGE_GUILD'],
                'marks'=>['_CLMN_MCRS_MARKS_','REG_MARKS'],'giveup'=>['_CLMN_MCRS_GIVEUP_','IS_GIVEUP'],'sequence'=>['_CLMN_MCRS_SEQNUM_','SEQ_NUM'],
            ]],
            'participants'=>['_TBL_MUCASTLE_SGL_','MuCastle_SIEGE_GUILDLIST','MuOnline',[
                'group'=>['_CLMN_MCSGL_MAPSRVGRP_','MAP_SVR_GROUP'],'guild'=>['_CLMN_MCSGL_GNAME_','GUILD_NAME'],
                'side'=>['_CLMN_MCSGL_GID_','GUILD_ID'],'primary'=>['_CLMN_MCSGL_GINV_','GUILD_INVOLVED'],'score'=>['_CLMN_MCSGL_GSCORE_','GUILD_SCORE'],
            ]],
        ];
        foreach($definitions as $key=>$definition){
            [$constant,$fallback,$connection,$columns]=$definition;
            $table=self::mapped($constant,$fallback);$fields=[];$missing=[];
            if($table===null)$missing[]=$constant;
            foreach($columns as $field=>$mapping){
                $value=self::mapped($mapping[0],$mapping[1]);
                if($value===null)$missing[]=$mapping[0];
                else $fields[$field]=$value;
            }
            // Missing native mappings disable native readiness, not the independent website ledger.
            $this->native[$key]=['table'=>$table===null?null:$wallet->qualifiedTable($connection,$table),'columns'=>$fields,'missing'=>$missing];
        }
    }
    private static function identifier(string $value):string
    {
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value))throw new \DomainException('Invalid Castle Siege mapping.');
        return '['.$value.']';
    }
    private static function mapped(string $constant,string $fallback):?string
    { $value=Schema::reviewedOptional($constant,$fallback);if($value!==null)self::identifier($value);return $value; }
    private function table(string $group):string{return $this->native[$group]['table'];}
    private function column(string $group,string $field,string $alias=''):string
    {return ($alias!==''?$alias.'.':'').self::identifier($this->native[$group]['columns'][$field]);}
    private function owningTransaction():void
    {
        if(!$this->db->db->inTransaction())throw new \LogicException('Castle Siege writes and locks require the owning transaction.');
        $this->wallet->assertTransactionActive();
    }
    public function transaction(callable $operation)
    {return $this->db->transaction(function()use($operation){$result=$operation();$this->wallet->assertTransactionActive();return $result;});}
    private function changed(string $sql,array $bindings):void
    {
        $this->owningTransaction();
        if((int)$this->db->executeTypedOrFail($sql,$bindings)!==1)throw new \RuntimeException('Castle Siege change did not affect exactly one record.');
    }
    private static function json(array $value):string
    {
        // ASCII Unicode escapes preserve text through the installed legacy ODBC driver.
        $json=json_encode($value,JSON_THROW_ON_ERROR);
        if(strlen($json)>self::JSON_LIMIT)throw new \DomainException('Castle Siege evidence exceeds the storage limit.');
        return $json;
    }
    private static function decode($value):array
    {
        if(!is_string($value)||strlen($value)>self::JSON_LIMIT)throw new \RuntimeException('Castle Siege evidence is invalid.');
        $result=json_decode($value,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($result))throw new \RuntimeException('Castle Siege evidence is invalid.');return $result;
    }
    private static function string(string $value,int $max):string
    {
        if($value===''||strlen($value)>$max||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \DomainException('Invalid Castle Siege record.');return $value;
    }
    private static function id($value):int
    {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if($id===false)throw new \DomainException('Invalid Castle Siege identity.');return $id;
    }
    private static function group(int $group):void
    {if($group<0||$group>32767)throw new \DomainException('Invalid Castle Siege server group.');}
    private static function date($value):string
    {
        if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)||!checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4)))throw new \DomainException('Invalid Castle Siege cycle date.');return $value;
    }
    private static function flag($value):bool
    {
        // Drivers may expose SQL bit fields as booleans, integers or strings.
        // A mismapped or corrupt native flag must never become positive evidence.
        if(!in_array($value,[false,true,0,1,'0','1'],true))throw new \DomainException('Native Castle Siege flags are invalid.');
        return $value===true||$value===1||$value==='1';
    }
    public function support():array
    {
        if($this->supported!==null)return $this->supported;
        $nativeReady=true;$ledgerReady=true;$diagnostics=[];
        foreach($this->native as $group=>$mapping){
            if($mapping['missing']){
                $nativeReady=false;
                foreach($mapping['missing'] as $constant)$diagnostics[]='native.'.$group.'.mapping.'.$constant;
                continue;
            }
            foreach($mapping['columns'] as $column){
                $row=$this->db->fetchOneTypedOrFail('SELECT COL_LENGTH(CAST(? AS varchar(512)),CAST(? AS varchar(128))) AS column_length',[$mapping['table'],$column]);
                if(!isset($row['column_length'])){$nativeReady=false;$diagnostics[]='native.'.$group.'.'.$column;}
            }
        }
        $columns=[
            'cycles'=>['id','cycle_key','map_group','cycle_start','cycle_end','state','payload','winner_guild_id','winner_guild_name','verified_at'],
            'awards'=>['id','cycle_id','user_id','username','role','rewards','event_label','guild_name','status','expires_at','claimed_at'],
            'registrations'=>['id','cycle_key','guild_id','user_id','map_group','status','payload'],
            'audit'=>['id','actor','action','context','created_at'],
        ];
        foreach($columns as $key=>$fields){
            $name=$this->tables[$key][0]==='#'?'tempdb..'.$this->tables[$key]:$this->tables[$key];
            foreach($fields as $field){
                $row=$this->db->fetchOneTypedOrFail('SELECT COL_LENGTH(CAST(? AS varchar(512)),CAST(? AS varchar(128))) AS column_length',[$name,$field]);
                if(!isset($row['column_length'])){$ledgerReady=false;$diagnostics[]='website.'.$key.'.'.$field;}
            }
        }
        // Column presence alone cannot establish the duplicate-claim protection contract.
        $unique=[
            'cycles'=>[['id'],['cycle_key'],['map_group','cycle_start','cycle_end']],
            'awards'=>[['id'],['cycle_id','user_id']],
            'registrations'=>[['id'],['cycle_key','guild_id']],
            'audit'=>[['id']],
        ];
        foreach($unique as $key=>$required){
            $temporary=$this->tables[$key][0]==='#';$name=$temporary?'tempdb..'.$this->tables[$key]:$this->tables[$key];$prefix=$temporary?'tempdb.sys.':(preg_match('/^\[([^\]]+)\]\./',$this->tables[$key],$m)?'['.$m[1].'].sys.':'sys.');
            $rows=$this->db->fetchAllTypedOrFail('SELECT i.index_id,c.name AS column_name,ic.key_ordinal FROM '.$prefix.'indexes i JOIN '.$prefix.'index_columns ic ON ic.object_id=i.object_id AND ic.index_id=i.index_id JOIN '.$prefix.'columns c ON c.object_id=ic.object_id AND c.column_id=ic.column_id WHERE i.object_id=OBJECT_ID(CAST(? AS varchar(512))) AND i.is_unique=1 AND i.is_disabled=0 AND i.has_filter=0 AND ic.key_ordinal>0 ORDER BY i.index_id,ic.key_ordinal',[$name]);
            $indexes=[];foreach($rows as $row)$indexes[(int)$row['index_id']][]=(string)$row['column_name'];
            foreach($required as $fields)if(!in_array($fields,$indexes,true)){$ledgerReady=false;$diagnostics[]='website.'.$key.'.unique_'.implode('_',$fields);}
        }
        return $this->supported=['native_ready'=>$nativeReady,'ledger_ready'=>$ledgerReady,'diagnostics'=>$diagnostics];
    }
    private function castle(int $group):array
    {
        $columns=[];
        foreach(['group','ended','list_set','occupied','owner','treasury','chaos','store','hunt'] as $field)$columns[]=$this->column('castle',$field).' AS ['.$field.']';
        foreach(['start','end'] as $field)$columns[]='CONVERT(varchar(10),'.$this->column('castle',$field).',23) AS cycle_'.$field;
        $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 2 '.implode(',',$columns).' FROM '.$this->table('castle').' WHERE '.$this->column('castle','group').'=?',[$group]);
        if(count($rows)!==1)throw new \DomainException('Native Castle Siege state is missing or ambiguous for this server group.');
        $row=$rows[0];$row['group']=(int)$row['group'];
        foreach(['ended','list_set','occupied'] as $key)$row[$key]=self::flag($row[$key]);
        $row['cycle_start']=self::date($row['cycle_start']);$row['cycle_end']=self::date($row['cycle_end']);
        if($row['cycle_end']<=$row['cycle_start'])throw new \DomainException('Native Castle Siege cycle is invalid.');
        $row['owner']=trim((string)$row['owner']);return $row;
    }
    private function guildProjection(string $alias='g'):string
    {
        return implode(',',[
            $this->column('guild','id',$alias).' AS guild_id',$this->column('guild','name',$alias).' AS guild_name',
            $this->column('guild','master',$alias).' AS master_name','CONVERT(varchar(64),'.$this->column('guild','mark',$alias).',2) AS mark',
            $this->column('guild','union',$alias).' AS union_id',
            '(SELECT COUNT(*) FROM '.$this->table('members').' mc WHERE '.$this->column('members','guild','mc').'='.$this->column('guild','name',$alias).') AS member_count',
        ]);
    }
    private static function guild(array $row):array
    {
        $row['guild_id']=self::id($row['guild_id']??null);
        $row['guild_name']=self::string(trim((string)($row['guild_name']??'')),8);
        $row['master_name']=self::string(trim((string)($row['master_name']??'')),10);
        $row['mark']=trim((string)($row['mark']??''));
        if($row['mark']!==''&&!preg_match('/^[a-fA-F0-9]{64}$/D',$row['mark']))throw new \DomainException('Native guild emblem is invalid.');
        $row['member_count']=(int)($row['member_count']??0);$row['union_id']=(int)($row['union_id']??0);return $row;
    }
    public function snapshot(int $group,bool $includeRoster=false):array
    {
        self::group($group);if(!$this->support()['native_ready'])throw new \DomainException('The native Castle Siege schema is incompatible.');
        $raw=$this->castle($group);$owner=null;$alliance=[];
        if($raw['occupied']&&$raw['owner']!==''){
            $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 2 '.$this->guildProjection().' FROM '.$this->table('guild').' g WHERE '.$this->column('guild','name','g').'=?',[$raw['owner']]);
            if(count($rows)!==1)throw new \DomainException('Native Castle Siege owner guild is missing or ambiguous.');$owner=self::guild($rows[0]);
            $leader=$owner['union_id']>0?$owner['union_id']:$owner['guild_id'];
            $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 129 '.$this->guildProjection().' FROM '.$this->table('guild').' g WHERE '.$this->column('guild','id','g').'<>? AND ('.$this->column('guild','id','g').'=? OR '.$this->column('guild','union','g').' IN (?,?)) ORDER BY '.$this->column('guild','id','g'),[$owner['guild_id'],$leader,$leader,$owner['guild_id']]);
            if(count($rows)>128)throw new \DomainException('Native Castle Siege alliance exceeds the safety limit.');$alliance=array_map([self::class,'guild'],$rows);
        }
        $registered=$this->db->fetchAllTypedOrFail('SELECT TOP 257 '.$this->guildProjection().','.$this->column('registered','guild','r').' AS registered_name,'.$this->column('registered','marks','r').' AS marks,'.$this->column('registered','giveup','r').' AS give_up,'.$this->column('registered','sequence','r').' AS [sequence] FROM '.$this->table('registered').' r LEFT JOIN '.$this->table('guild').' g ON '.$this->column('guild','name','g').'='.$this->column('registered','guild','r').' WHERE '.$this->column('registered','group','r').'=? ORDER BY '.$this->column('registered','sequence','r'),[$group]);
        if(count($registered)>256)throw new \DomainException('Native Castle Siege registrations exceed the safety limit.');
        $registrations=[];foreach($registered as $row){
            // Stale native registrations remain visible, but cannot become eligible participants.
            if($row['guild_id']===null)$guild=['guild_id'=>null,'guild_name'=>trim((string)$row['registered_name']),'master_name'=>'','mark'=>'','member_count'=>0,'union_id'=>0];else $guild=self::guild($row);
            $registrations[]=array_replace($guild,['marks'=>Rules::integer($row['marks'],'Marks of Lord',0,2147483647),'give_up'=>self::flag($row['give_up']),'sequence'=>(int)$row['sequence']]);
        }
        $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 129 '.$this->guildProjection().','.$this->column('participants','side','p').' AS side,'.$this->column('participants','primary','p').' AS is_primary,'.$this->column('participants','score','p').' AS score FROM '.$this->table('participants').' p LEFT JOIN '.$this->table('guild').' g ON '.$this->column('guild','name','g').'='.$this->column('participants','guild','p').' WHERE '.$this->column('participants','group','p').'=? ORDER BY '.$this->column('participants','side','p').','.$this->column('participants','guild','p'),[$group]);
        if(count($rows)>128)throw new \DomainException('Native Castle Siege participants exceed the safety limit.');
        $participants=[];$guildIds=[];foreach($rows as $row){$row=self::guild($row);
            if(isset($guildIds[$row['guild_id']]))throw new \DomainException('Native Castle Siege participants are ambiguous.');$guildIds[$row['guild_id']]=true;
            $row['side']=(int)$row['side'];$row['is_primary']=self::flag($row['is_primary']);$row['score']=(int)$row['score'];
            if($row['side']<1||$row['side']>4)throw new \DomainException('Native Castle Siege participant side is invalid.');$participants[]=$row;
        }
        $roster=[];
        if($includeRoster&&$participants){
            try {
            $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 8193 '.$this->column('accounts','id','a').' AS user_id,'.$this->column('accounts','username','a').' AS username,'.$this->column('members','character','m').' AS character,'.$this->column('guild','id','g').' AS guild_id,'.$this->column('guild','name','g').' AS guild_name,CASE WHEN '.$this->column('members','character','m').'='.$this->column('guild','master','g').' THEN 1 ELSE 0 END AS master FROM '.$this->table('participants').' p JOIN '.$this->table('guild').' g ON '.$this->column('guild','name','g').'='.$this->column('participants','guild','p').' JOIN '.$this->table('members').' m ON '.$this->column('members','guild','m').'='.$this->column('guild','name','g').' LEFT JOIN '.$this->table('characters').' c ON '.$this->column('characters','name','c').'='.$this->column('members','character','m').' LEFT JOIN '.$this->table('accounts').' a ON '.$this->column('accounts','username','a').' COLLATE DATABASE_DEFAULT='.$this->column('characters','account','c').' COLLATE DATABASE_DEFAULT WHERE '.$this->column('participants','group','p').'=? ORDER BY '.$this->column('guild','id','g').','.$this->column('members','character','m'),[$group]);
            if(count($rows)>8192)throw new \DomainException('Native Castle Siege roster exceeds the safety limit.');
            $characters=[];$counts=[];$masters=[];
            foreach($rows as $row){$row['user_id']=self::id($row['user_id']??null);$row['guild_id']=self::id($row['guild_id']);
                $row['username']=self::string(trim((string)$row['username']),10);$row['character']=self::string(trim((string)$row['character']),10);$row['guild_name']=self::string(trim((string)$row['guild_name']),8);$row['master']=(bool)(int)$row['master'];
                $characterKey=strtolower($row['character']);
                if(isset($characters[$characterKey])||!isset($guildIds[$row['guild_id']]))throw new \DomainException('Native Castle Siege roster ownership is ambiguous or changed while reading.');
                $characters[$characterKey]=true;$counts[$row['guild_id']]=($counts[$row['guild_id']]??0)+1;
                if($row['master'])$masters[$row['guild_id']]=($masters[$row['guild_id']]??0)+1;$roster[]=$row;
            }
            foreach($participants as $participant)if(($counts[$participant['guild_id']]??0)!==$participant['member_count']||($masters[$participant['guild_id']]??0)!==1)throw new \DomainException('Native Castle Siege roster is incomplete or changed while reading.');
            } catch(\DomainException $error) {
                throw new RosterUnavailable('The native account roster could not be verified. Website rewards require a complete pre-battle roster.',0,$error);
            }
        }
        $after=$this->castle($group);
        foreach(['group','cycle_start','cycle_end','ended','list_set','occupied','owner'] as $field)if($raw[$field]!==$after[$field])throw new \DomainException('Native Castle Siege state changed while reading. Retry synchronization.');
        return ['group'=>$group,'cycle_start'=>$raw['cycle_start'],'cycle_end'=>$raw['cycle_end'],'ended'=>$raw['ended'],'list_set'=>$raw['list_set'],'occupied'=>$raw['occupied'],'owner'=>$owner,'owner_alliance'=>$alliance,'registrations'=>$registrations,'participants'=>$participants,'roster'=>$roster,'tax'=>['store'=>(int)$raw['store'],'chaos'=>(int)$raw['chaos'],'hunt'=>(int)$raw['hunt'],'treasury'=>(string)$raw['treasury']]];
    }
    public function guildForCharacter(string $username,string $character,bool $lock=false):?array
    {
        self::string($username,10);self::string($character,10);if($lock)$this->owningTransaction();
        if(!$this->support()['native_ready'])throw new \DomainException('The native Castle Siege schema is incompatible.');
        $hint=$lock?' WITH (UPDLOCK,HOLDLOCK)':'';
        $rows=$this->db->fetchAllTypedOrFail('SELECT TOP 2 '.$this->guildProjection().','.$this->column('characters','name','c').' AS character,'.$this->column('characters','level','c').' AS level FROM '.$this->table('characters').' c'.$hint.' JOIN '.$this->table('members').' m'.$hint.' ON '.$this->column('members','character','m').'='.$this->column('characters','name','c').' JOIN '.$this->table('guild').' g'.$hint.' ON '.$this->column('guild','name','g').'='.$this->column('members','guild','m').' WHERE '.$this->column('characters','name','c').'=CAST(? AS varchar(10)) AND '.$this->column('characters','account','c').'=CAST(? AS varchar(10))',[$character,$username]);
        if(count($rows)>1)throw new \DomainException('Native character guild ownership is ambiguous.');if(!$rows)return null;
        $row=self::guild($rows[0]);$row['character']=trim((string)$row['character']);$row['level']=(int)$row['level'];return $row;
    }
    private static function cycleRow(array $row):array
    {
        $payload=self::decode($row['payload']);$payload['id']=self::id($row['id']);
        if(($payload['winner']['guild_id']??null)!==($row['winner_guild_id']===null?null:(int)$row['winner_guild_id'])||
            ($payload['winner']['guild_name']??null)!==$row['winner_guild_name']||($payload['verified_at']??null)!==($row['verified_at']===null?null:(int)$row['verified_at']))throw new \RuntimeException('Castle Siege indexed winner does not match its evidence.');
        if(($payload['key']??'')!==$row['cycle_key']||(int)($payload['group']??-1)!==(int)$row['map_group']||($payload['state']??'')!==$row['state']||($payload['start']??$payload['cycle_start']??null)!==$row['cycle_start']||($payload['end']??$payload['cycle_end']??null)!==$row['cycle_end'])throw new \RuntimeException('Castle Siege cycle evidence does not match its identity.');return $payload;
    }
    public function cycle(string $key,bool $lock=false):?array
    {
        self::string($key,128);if($lock)$this->owningTransaction();
        $row=$this->db->fetchOneTypedOrFail('SELECT * FROM '.$this->tables['cycles'].($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE cycle_key=?',[$key]);return $row?self::cycleRow($row):null;
    }
    public function saveCycle(array $cycle):array
    {
        $this->owningTransaction();$key=self::string((string)($cycle['key']??''),128);$group=(int)($cycle['group']??-1);self::group($group);
        $start=self::date($cycle['start']??$cycle['cycle_start']??null);$end=self::date($cycle['end']??$cycle['cycle_end']??null);if($end<=$start)throw new \DomainException('Invalid Castle Siege cycle.');
        $state=self::string((string)($cycle['state']??''),24);unset($cycle['id']);$payload=self::json($cycle);$old=$this->cycle($key,true);
        $winnerId=null;$winnerName=null;$verifiedAt=null;
        if(isset($cycle['winner'])){$winnerId=self::id($cycle['winner']['guild_id']??null);$winnerName=self::string((string)($cycle['winner']['guild_name']??''),8);}
        if(isset($cycle['verified_at'])){$verifiedAt=filter_var($cycle['verified_at'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX]]);if($verifiedAt===false)throw new \DomainException('Invalid Castle Siege result time.');}
        if($state==='verified'&&($winnerId===null||$verifiedAt===null))throw new \DomainException('Verified Castle Siege result evidence is incomplete.');
        if($old){
            if((int)$old['group']!==$group||($old['start']??$old['cycle_start']??null)!==$start||($old['end']??$old['cycle_end']??null)!==$end)throw new \DomainException('Castle Siege cycle identity cannot change.');
            $this->changed('UPDATE '.$this->tables['cycles'].' SET state=?,payload=?,winner_guild_id=?,winner_guild_name=?,verified_at=? WHERE id=? AND cycle_key=?',[$state,$payload,$winnerId,$winnerName,$verifiedAt,$old['id'],$key]);
        }else $this->changed('INSERT INTO '.$this->tables['cycles'].' (cycle_key,map_group,cycle_start,cycle_end,state,payload,winner_guild_id,winner_guild_name,verified_at) VALUES (?,?,?,?,?,?,?,?,?)',[$key,$group,$start,$end,$state,$payload,$winnerId,$winnerName,$verifiedAt]);
        $saved=$this->cycle($key);if(!$saved||self::json(array_diff_key($saved,['id'=>true]))!==$payload)throw new \RuntimeException('Castle Siege cycle did not persist.');return $saved;
    }
    private static function awardRow(array $row):array
    {
        foreach(['id','cycle_id','user_id'] as $field)$row[$field]=self::id($row[$field]);$row['rewards']=self::decode($row['rewards']);$row['claimed_at']=$row['claimed_at']===null?null:(int)$row['claimed_at'];
        $row['expires_at']=$row['expires_at']===null?null:(int)$row['expires_at'];
        $row['event_label']=json_decode((string)$row['event_label'],true,64,JSON_THROW_ON_ERROR);if(!is_string($row['event_label']))throw new \RuntimeException('Castle Siege award label is invalid.');return $row;
    }
    public function createAwards(int $cycleId,array $awards):void
    {
        $this->owningTransaction();self::id($cycleId);if(count($awards)>8192)throw new \DomainException('Too many Castle Siege awards.');
        foreach($awards as $award){
            $userId=self::id($award['user_id']??null);$role=(string)($award['role']??'');$status=(string)($award['status']??'available');
            if(!in_array($role,['master','member'],true)||$status!=='available')throw new \DomainException('Invalid Castle Siege award role or state.');
            $username=self::string((string)($award['username']??''),10);$guild=self::string((string)($award['guild_name']??''),8);$label=(string)($award['event_label']??'Castle Siege');if(strlen($label)>200)throw new \DomainException('Castle Siege award label is too long.');
            $expires=filter_var($award['expires_at']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>PHP_INT_MAX]]);if($expires===false)throw new \DomainException('Invalid Castle Siege award expiration.');
            $rewards=self::json($award['rewards']);$label=json_encode($label,JSON_THROW_ON_ERROR);
            $this->changed('INSERT INTO '.$this->tables['awards'].' (cycle_id,user_id,username,role,rewards,event_label,guild_name,status,expires_at,claimed_at) VALUES (?,?,?,?,?,?,?,?,?,NULL)',[$cycleId,$userId,$username,$role,$rewards,$label,$guild,$status,$expires]);
            $saved=$this->db->fetchOneTypedOrFail('SELECT user_id,rewards,role,status,expires_at FROM '.$this->tables['awards'].' WHERE cycle_id=? AND user_id=?',[$cycleId,$userId]);
            if(!$saved||(int)$saved['user_id']!==$userId||$saved['rewards']!==$rewards||$saved['role']!==$role||$saved['status']!==$status||(int)$saved['expires_at']!==$expires)throw new \RuntimeException('Castle Siege award did not persist.');
        }
    }
    public function awardsFor(int $userId):array
    {self::id($userId);return array_map([self::class,'awardRow'],$this->db->fetchAllTypedOrFail('SELECT a.*,c.cycle_key FROM '.$this->tables['awards'].' a JOIN '.$this->tables['cycles'].' c ON c.id=a.cycle_id WHERE a.user_id=? ORDER BY a.id DESC',[$userId]));}
    public function award(int $id,bool $lock=false):?array
    {
        self::id($id);if($lock)$this->owningTransaction();$row=$this->db->fetchOneTypedOrFail('SELECT a.*,c.cycle_key FROM '.$this->tables['awards'].' a'.($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' JOIN '.$this->tables['cycles'].' c ON c.id=a.cycle_id WHERE a.id=?',[$id]);return $row?self::awardRow($row):null;
    }
    public function markClaimed(int $id,int $userId,int $time):void
    {
        self::id($id);self::id($userId);if($time<1)throw new \DomainException('Invalid Castle Siege claim time.');
        $this->changed('UPDATE '.$this->tables['awards']." SET status='claimed',claimed_at=? WHERE id=? AND user_id=? AND status='available' AND claimed_at IS NULL",[$time,$id,$userId]);
        $saved=$this->award($id);if(!$saved||$saved['user_id']!==$userId||$saved['status']!=='claimed'||$saved['claimed_at']!==$time)throw new \RuntimeException('Castle Siege claim did not persist.');
    }
    public function history(int $limit=50,int $offset=0,?int $group=null,bool $verifiedOnly=false):array
    {
        $limit=max(1,min(200,$limit));if($offset<0||$offset>2147483400)throw new \DomainException('Invalid Castle Siege history page.');
        $where=[];$bindings=[];if($group!==null){self::group($group);$where[]='map_group=?';$bindings[]=$group;}if($verifiedOnly)$where[]="state='verified'";
        $filter=$where?' WHERE '.implode(' AND ',$where):'';$bindings[]=$offset;$bindings[]=$offset+$limit;
        $rows=$this->db->fetchAllTypedOrFail('SELECT * FROM (SELECT c.*,ROW_NUMBER() OVER(ORDER BY id DESC) AS history_row FROM '.$this->tables['cycles'].' c'.$filter.') h WHERE history_row>? AND history_row<=? ORDER BY history_row',$bindings);
        return array_map([self::class,'cycleRow'],$rows);
    }
    public function historyCount(int $group,bool $verifiedOnly=true):int
    {
        self::group($group);$row=$this->db->fetchOneTypedOrFail('SELECT COUNT_BIG(*) AS result_count FROM '.$this->tables['cycles'].' WHERE map_group=?'.($verifiedOnly?" AND state='verified'":''),[$group]);
        if(!$row||!isset($row['result_count'])||!is_numeric($row['result_count']))throw new \RuntimeException('Castle Siege history count is unavailable.');return (int)$row['result_count'];
    }
    public function statistics(int $group):array
    {
        self::group($group);
        $rows=$this->db->fetchAllTypedOrFail(';WITH verified_winners AS (SELECT winner_guild_id,winner_guild_name,COUNT_BIG(*) OVER(PARTITION BY winner_guild_id) AS wins,ROW_NUMBER() OVER(PARTITION BY winner_guild_id ORDER BY verified_at DESC,id DESC) AS winner_row FROM '.$this->tables['cycles']." WHERE map_group=? AND state='verified' AND winner_guild_id IS NOT NULL) SELECT winner_guild_id AS guild_id,winner_guild_name AS guild_name,wins FROM verified_winners WHERE winner_row=1 ORDER BY wins DESC,winner_guild_id",[$group]);
        foreach($rows as &$row){$row['guild_id']=self::id($row['guild_id']);$row['guild_name']=self::string((string)$row['guild_name'],8);$row['wins']=(int)$row['wins'];}unset($row);return $rows;
    }
    private static function registrationRow(array $row):array
    {
        $payload=self::decode($row['payload']);
        foreach(['id','guild_id','user_id'] as $field)$payload[$field]=self::id($row[$field]);
        $payload['cycle_key']=$row['cycle_key'];$payload['group']=(int)$row['map_group'];$payload['status']=$row['status'];return $payload;
    }
    public function registrations(int $group,int $limit=100,int $offset=0):array
    {
        self::group($group);$limit=max(1,min(200,$limit));self::offset($offset);
        $rows=$this->db->fetchAllTypedOrFail('SELECT * FROM (SELECT r.*,ROW_NUMBER() OVER(ORDER BY id DESC) AS registration_row FROM '.$this->tables['registrations'].' r WHERE map_group=?) p WHERE registration_row>? AND registration_row<=? ORDER BY registration_row',[$group,$offset,$offset+$limit]);
        return array_map([self::class,'registrationRow'],$rows);
    }
    public function registrationsCount(int $group):int
    {
        self::group($group);$row=$this->db->fetchOneTypedOrFail('SELECT COUNT_BIG(*) AS result_count FROM '.$this->tables['registrations'].' WHERE map_group=?',[$group]);
        return self::count($row);
    }
    public function registrationForCycle(string $key,int $guildId,bool $lock=false):?array
    {
        self::string($key,128);self::id($guildId);if($lock)$this->owningTransaction();
        $row=$this->db->fetchOneTypedOrFail('SELECT * FROM '.$this->tables['registrations'].($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE cycle_key=? AND guild_id=?',[$key,$guildId]);
        return $row?self::registrationRow($row):null;
    }
    private static function registrationData(array $row):array
    {
        $row['cycle_key']=self::string((string)($row['cycle_key']??''),128);$row['guild_id']=self::id($row['guild_id']??null);$row['user_id']=self::id($row['user_id']??null);$row['group']=(int)($row['group']??-1);self::group($row['group']);
        if(!in_array($row['status']??null,['pending','approved','rejected','cancelled'],true))throw new \DomainException('Invalid Castle Siege registration state.');return $row;
    }
    public function createRegistration(array $row):array
    {
        $row=self::registrationData($row);unset($row['id']);
        $this->changed('INSERT INTO '.$this->tables['registrations'].' (cycle_key,guild_id,user_id,map_group,status,payload) VALUES (?,?,?,?,?,?)',[$row['cycle_key'],$row['guild_id'],$row['user_id'],$row['group'],$row['status'],self::json($row)]);
        $saved=$this->db->fetchOneTypedOrFail('SELECT * FROM '.$this->tables['registrations'].' WHERE cycle_key=? AND guild_id=?',[$row['cycle_key'],$row['guild_id']]);
        if(!$saved)throw new \RuntimeException('Castle Siege registration did not persist.');return self::registrationRow($saved);
    }
    public function registration(int $id,bool $lock=false):?array
    {
        self::id($id);if($lock)$this->owningTransaction();$row=$this->db->fetchOneTypedOrFail('SELECT * FROM '.$this->tables['registrations'].($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE id=?',[$id]);return $row?self::registrationRow($row):null;
    }
    public function saveRegistration(array $row):void
    {
        $row=self::registrationData($row);$id=self::id($row['id']??null);$old=$this->registration($id,true);
        if(!$old)throw new \DomainException('Castle Siege registration is unavailable.');foreach(['cycle_key','guild_id','user_id','group'] as $field)if($old[$field]!==$row[$field])throw new \DomainException('Castle Siege registration identity cannot change.');
        unset($row['id']);$this->changed('UPDATE '.$this->tables['registrations'].' SET status=?,payload=? WHERE id=?',[$row['status'],self::json($row),$id]);
        $saved=$this->registration($id);if(!$saved||self::json(array_diff_key($saved,['id'=>true]))!==self::json($row))throw new \RuntimeException('Castle Siege registration did not persist.');
    }
    public function audit(string $actor,string $action,array $context):void
    {
        self::string($actor,64);self::string($action,48);$encoded=self::json($context);if(strlen($encoded)>16384)throw new \DomainException('Castle Siege audit context exceeds the storage limit.');
        $this->changed('INSERT INTO '.$this->tables['audit'].' (actor,action,context,created_at) VALUES (?,?,?,?)',[$actor,$action,$encoded,time()]);
    }
    private static function offset(int $offset):void
    {if($offset<0||$offset>2147483400)throw new \DomainException('Invalid Castle Siege list page.');}
    private static function count(?array $row):int
    {
        $count=filter_var($row['result_count']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>PHP_INT_MAX]]);
        if($count===false)throw new \RuntimeException('Castle Siege record count is unavailable.');return $count;
    }
    public function logs(int $limit=100,int $offset=0):array
    {
        $limit=max(1,min(200,$limit));self::offset($offset);
        $rows=$this->db->fetchAllTypedOrFail('SELECT * FROM (SELECT a.*,ROW_NUMBER() OVER(ORDER BY id DESC) AS audit_row FROM '.$this->tables['audit'].' a) p WHERE audit_row>? AND audit_row<=? ORDER BY audit_row',[$offset,$offset+$limit]);
        foreach($rows as &$row){$row['id']=(int)$row['id'];$row['created_at']=(int)$row['created_at'];$row['context']=self::decode($row['context']);}unset($row);return $rows;
    }
    public function logsCount():int
    {return self::count($this->db->fetchOneTypedOrFail('SELECT COUNT_BIG(*) AS result_count FROM '.$this->tables['audit']));}
}
