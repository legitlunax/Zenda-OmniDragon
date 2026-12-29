<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Mapped native reads over sanitized schema facts and synthetic identities only. */
$root=dirname(__DIR__,2);
$profiles=['xteam','igcn','igcn-s21','mudevs-s21','spk','custom'];
if(count($argv)===1){
    $jobs=[];
    foreach($profiles as $profile)foreach([false,true] as $customMappings){
        $command=[PHP_BINARY,__FILE__,'--profile',$profile];if($customMappings)$command[]='--custom';
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not start isolated Castle Siege fixture.');
        fclose($pipes[0]);
        $jobs[]=['process'=>$process,'pipes'=>$pipes,'label'=>$profile.($customMappings?' custom':'')];
    }
    $workers=0;
    foreach($jobs as $job){
        $output=stream_get_contents($job['pipes'][1]);$errors=stream_get_contents($job['pipes'][2]);
        fclose($job['pipes'][1]);fclose($job['pipes'][2]);
        if(proc_close($job['process'])!==0)throw new RuntimeException('Castle Siege fixture failed: '.$job['label']."\n".$output.$errors);
        echo $output;++$workers;
    }
    echo 'PASS: '.$workers." isolated Castle Siege profile workers. No installed bootstrap, SQL, accounts or configuration.\n";exit;
}
if(($argv[1]??'')!=='--profile'||!in_array($argv[2]??'',$profiles,true)||(isset($argv[3])&&$argv[3]!=='--custom')||count($argv)>4)throw new InvalidArgumentException('Invalid fixture arguments.');
$profile=$argv[2];$customMappings=($argv[3]??'')==='--custom';$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);};
$reject=static function(callable $operation,string $label)use($check):void{try{$operation();}catch(DomainException $error){$check(true,$label);return;}throw new RuntimeException('FAIL: accepted '.$label);};
require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\CastleSiege\SqlRepository;
use WebEngine\Backend\Commerce\CreditCurrencies;

// Same committed-override mechanism used by ServerModes::load, without config or connections.
if($customMappings){
    $source=file_get_contents($root.'/includes/config/'.$profile.'.tables.php');
    preg_match_all("/webengine_define_game_mapping\('(_(?:TBL|CLMN)_[A-Z0-9_]+)',\s*'([A-Za-z_][A-Za-z0-9_]*)'\)/",$source,$matches,PREG_SET_ORDER);
    foreach($matches as $match)define($match[1],(strpos($match[1],'_TBL_')===0?'Custom_':'C_').$match[2]);
}
$config=[];$webengine=[];$lang=[];$display=[];$customDisplay=[];
require $root.'/includes/config/'.$profile.'.tables.php';
foreach(['_CLMN_MCD_MAPSRVGRP_','_CLMN_MCD_START_','_CLMN_MCD_END_','_CLMN_MCD_ENDED_','_CLMN_MCD_LIST_SET_',
    '_CLMN_MCRS_MAPSRVGRP_','_CLMN_MCRS_MARKS_','_CLMN_MCRS_GIVEUP_'] as $mapping)$check(defined($mapping),'Editable native siege mapping '.$mapping);

// Independent metadata snapshots: no production rows, procedures, passwords or SQL connection.
$schema=[];
if(in_array($profile,['mudevs-s21','igcn-s21'],true)){
    $facts=json_decode(file_get_contents($root.'/dev/fixtures/mudevs-s21-schema.json'),true,64,JSON_THROW_ON_ERROR);
    foreach($facts['tables'] as $table=>$definition)foreach($definition['columns'] as $column)$schema[$table][$column['name']]=4;
}else{
    $facts=json_decode(file_get_contents($root.'/dev/fixtures/'.($profile==='spk'?'spk-live-schema.json':'spk-schema.json')),true,64,JSON_THROW_ON_ERROR);
    foreach($facts['columns'] as $column)$schema[$column['table_name']][$column['column_name']]=(int)$column['max_length'];
}
if($customMappings){
    $renamed=[];foreach($schema as $table=>$columns)foreach($columns as $column=>$length)$renamed['Custom_'.$table]['C_'.$column]=$length;$schema=$renamed;
}
$nativeTables=[
    'castle'=>constant('_TBL_MUCASTLE_DATA_'),'guild'=>constant('_TBL_GUILD_'),'members'=>constant('_TBL_GUILDMEMB_'),
    'characters'=>constant('_TBL_CHR_'),'accounts'=>constant('_TBL_MI_'),'registered'=>constant('_TBL_MUCASTLE_RS_'),'participants'=>constant('_TBL_MUCASTLE_SGL_'),
];
$qualified=[];foreach($nativeTables as $key=>$name)$qualified[$key]='['.($key==='accounts'?'FixtureAccounts':'FixtureGame').'].[dbo].['.$name.']';
$qualifiedSchema=[];foreach($schema as $table=>$columns)$qualifiedSchema['['.($table===$nativeTables['accounts']?'FixtureAccounts':'FixtureGame').'].[dbo].['.$table.']']=$columns;
foreach([
    'CYCLES'=>['id','cycle_key','map_group','cycle_start','cycle_end','state','payload','winner_guild_id','winner_guild_name','verified_at'],
    'AWARDS'=>['id','cycle_id','user_id','username','role','rewards','event_label','guild_name','status','expires_at','claimed_at'],
    'REGISTRATIONS'=>['id','cycle_key','guild_id','user_id','map_group','status','payload'],
    'AUDIT'=>['id','actor','action','context','created_at'],
] as $suffix=>$columns)$qualifiedSchema['[FixtureAccounts].[dbo].[ZendaWeb_CASTLE_SIEGE_'.$suffix.']']=array_fill_keys($columns,4);

final class SiegeProfilePdo{public bool $inside=false;public function inTransaction():bool{return $this->inside;}}
final class SiegeProfileDb
{
    public SiegeProfilePdo $db;
    public array $schema,$tables,$queries=[];
    public bool $ledger=true,$unique=true,$drift=false,$duplicate=false,$unowned=false;
    public $primary=1,$ended=0,$occupied=1,$listSet=1,$giveUp=0;
    public int $castleReads=0,$group=3;
    public function __construct(array $schema,array $tables){$this->schema=$schema;$this->tables=$tables;$this->db=new SiegeProfilePdo();}
    public function transaction(callable $operation){$this->db->inside=true;try{return $operation();}finally{$this->db->inside=false;}}
    public function fetchOneOrFail(string $sql,array $bindings=[]):array
    {if($sql==='SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state')return ['transaction_count'=>$this->db->inside?1:0,'transaction_state'=>$this->db->inside?1:0];throw new RuntimeException('Unexpected synthetic wallet query.');}
    public function fetchOneTypedOrFail(string $sql,array $bindings=[]):array
    {
        $this->queries[]=[$sql,$bindings];
        if(strpos($sql,'COL_LENGTH(')!==false){
            $website=strpos($bindings[0],'[ZendaWeb_CASTLE_SIEGE_')!==false;
            return ['column_length'=>$website&&!$this->ledger?null:($this->schema[$bindings[0]][$bindings[1]]??null)];
        }
        throw new RuntimeException('Unexpected synthetic single read.');
    }
    private function validate(string $sql):void
    {
        $aliases=[];
        preg_match_all('/\b(?:FROM|JOIN)\s+(\[[^\]]+\]\.\[dbo\]\.\[[^\]]+\])(?:\s+([a-z]+)\b)?/i',$sql,$tables,PREG_SET_ORDER);
        foreach($tables as $table){
            if(!isset($this->schema[$table[1]]))throw new RuntimeException('Query used an unmapped synthetic table.');
            if(isset($table[2])&&!in_array(strtoupper($table[2]),['WHERE','ORDER','WITH'],true))$aliases[$table[2]]=$table[1];
        }
        preg_match_all('/\b([a-z]+)\.\[([A-Za-z_][A-Za-z0-9_]*)\]/',$sql,$columns,PREG_SET_ORDER);
        foreach($columns as $column)if(!isset($aliases[$column[1]],$this->schema[$aliases[$column[1]]][$column[2]]))throw new RuntimeException('Query used an unmapped synthetic column.');
        if(strpos($sql,'COLLATE DATABASE_DEFAULT')!==false&&strpos($sql,$this->tables['accounts'])===false)throw new RuntimeException('Roster lost the account database.');
    }
    private function guild():array{return ['guild_id'=>71,'guild_name'=>'Guard','master_name'=>'MasterOne','mark'=>str_repeat('1',64),'union_id'=>0,'member_count'=>2];}
    public function fetchAllTypedOrFail(string $sql,array $bindings=[]):array
    {
        $this->queries[]=[$sql,$bindings];
        if(strpos($sql,'indexes i JOIN')!==false){
            if(!$this->unique)return [];
            $sets=[['id']];if(strpos($bindings[0],'_CYCLES]')!==false)$sets=array_merge($sets,[['cycle_key'],['map_group','cycle_start','cycle_end']]);
            elseif(strpos($bindings[0],'_AWARDS]')!==false)$sets[]=['cycle_id','user_id'];elseif(strpos($bindings[0],'_REGISTRATIONS]')!==false)$sets[]=['cycle_key','guild_id'];
            $rows=[];foreach($sets as $id=>$columns)foreach($columns as $order=>$column)$rows[]=['index_id'=>$id+1,'column_name'=>$column,'key_ordinal'=>$order+1];return $rows;
        }
        $this->validate($sql);
        if(strpos($sql,'FROM '.$this->tables['castle'])!==false){
            if($bindings!==[$this->group])throw new RuntimeException('Castle query lost its server group.');++$this->castleReads;
            return [['group'=>$this->group,'cycle_start'=>'2026-10-05','cycle_end'=>'2026-10-19','ended'=>$this->drift&&$this->castleReads>1?1:$this->ended,
                'list_set'=>$this->listSet,'occupied'=>$this->occupied,'owner'=>'Guard','treasury'=>'1000.0000','store'=>3,'chaos'=>2,'hunt'=>5]];
        }
        if(strpos($sql,' AS user_id,')!==false){
            if($bindings!==[$this->group])throw new RuntimeException('Roster query lost its server group.');
            return [['user_id'=>$this->unowned?null:91,'username'=>'FixtureOne','character'=>'MasterOne','guild_id'=>71,'guild_name'=>'Guard','master'=>1],
                ['user_id'=>92,'username'=>'FixtureTwo','character'=>'MemberOne','guild_id'=>71,'guild_name'=>'Guard','master'=>0]];
        }
        if(strpos($sql,'FROM '.$this->tables['registered'])!==false){
            if($bindings!==[$this->group])throw new RuntimeException('Registration query lost its server group.');
            return [array_replace($this->guild(),['registered_name'=>'Guard','marks'=>123,'give_up'=>$this->giveUp,'sequence'=>1])];
        }
        if(strpos($sql,'FROM '.$this->tables['participants'])!==false){
            if($bindings!==[$this->group])throw new RuntimeException('Participant query lost its server group.');
            $row=array_replace($this->guild(),['side'=>1,'is_primary'=>$this->primary,'score'=>100]);return $this->duplicate?[$row,$row]:[$row];
        }
        if(strpos($sql,'FROM '.$this->tables['characters'])!==false){
            if($bindings!==['MasterOne','FixtureOne'])throw new RuntimeException('Guild query lost account and character ownership.');
            return [array_replace($this->guild(),['character'=>'MasterOne','level'=>400])];
        }
        if(strpos($sql,'FROM '.$this->tables['guild'])!==false)return strpos($sql,'<>?')!==false?[]:[$this->guild()];
        throw new RuntimeException('Unexpected synthetic mapped read.');
    }
    public function executeTypedOrFail(string $sql,array $bindings=[]):int{throw new RuntimeException('Read fixture attempted a mutation.');}
}
$settings=['SQL_USE_2_DB'=>true,'SQL_DB_NAME'=>'FixtureGame','SQL_DB_2_NAME'=>'FixtureAccounts'];
$create=static function(?callable $setup=null)use($qualifiedSchema,$qualified,$settings):array{
    $db=new SiegeProfileDb($qualifiedSchema,$qualified);if($setup!==null)$setup($db);
    return [$db,new SqlRepository($db,new CreditCurrencies($db,$settings))];
};
[$db,$repo]=$create();$check($db->queries===[],'Construction never queries or installs a schema');
$check($repo->support()['native_ready']&&$repo->support()['ledger_ready'],'Mapped native and website schemas are independently ready');
$snapshot=$repo->snapshot(3,true);
$check($snapshot['group']===3&&$snapshot['owner']['guild_id']===71,'Requested group uses persistent guild Number, never siege side');
$check($snapshot['participants'][0]['side']===1&&$snapshot['participants'][0]['is_primary'],'Native defender and primary flag are preserved');
$check($snapshot['registrations'][0]['marks']===123&&$snapshot['registrations'][0]['sequence']===1,'Native registration mappings are used');
$check($snapshot['tax']['treasury']==='1000.0000','Native SQL money treasury is preserved without integer truncation');
$check($snapshot['roster'][0]['user_id']===91&&$snapshot['roster'][1]['user_id']===92&&$snapshot['roster'][0]['master'],'Split account ownership produces a complete master/member roster');
$guild=$repo->guildForCharacter('FixtureOne','MasterOne');$check($guild['guild_id']===71&&$guild['level']===400,'Character guild selection binds both owned names');
$repo->transaction(static function()use($repo):void{$repo->guildForCharacter('FixtureOne','MasterOne',true);});
$locked=array_filter($db->queries,static function(array $query):bool{return strpos($query[0],'WITH (UPDLOCK,HOLDLOCK)')!==false;});$check(count($locked)===1,'Owned registration lookup locks only in the caller transaction');
foreach([false,true,0,1,'0','1'] as $flag){[$bitDb,$bitRepo]=$create();$bitDb->primary=$flag;$bitDb->ended=$flag;$bitDb->listSet=$flag;$bitDb->occupied=$flag;$bitDb->giveUp=$flag;$source=$bitRepo->snapshot(3);$check($source['ended']===($flag===true||$flag===1||$flag==='1')&&$source['registrations'][0]['give_up']===$source['ended'],'SQL bit values are stable across driver representations');}
foreach([2,null,'true','01'] as $flag){[$badDb,$badRepo]=$create();$badDb->primary=$flag;$reject(static function()use($badRepo):void{$badRepo->snapshot(3,true);},'Invalid primary flag cannot establish winning eligibility');}
[$absentDb,$absentRepo]=$create(static function(SiegeProfileDb $probe)use($qualified):void{unset($probe->schema[$qualified['castle']][constant('_CLMN_MCD_ENDED_')]);});
$check(!$absentRepo->support()['native_ready']&&$absentRepo->support()['ledger_ready'],'Missing native evidence does not pretend to support a profile');
$reject(static function()use($absentRepo):void{$absentRepo->snapshot(3,true);},'Unavailable native schema rejects observation');
[$ledgerDb,$ledgerRepo]=$create(static function(SiegeProfileDb $probe):void{$probe->ledger=false;});
$check($ledgerRepo->support()['native_ready']&&!$ledgerRepo->support()['ledger_ready'],'Website ledger requires explicit installation independently');
$check($ledgerRepo->snapshot(3)['owner']['guild_id']===71,'Read-only ownership remains available before installation');
[$indexDb,$indexRepo]=$create(static function(SiegeProfileDb $probe):void{$probe->unique=false;});$check(!$indexRepo->support()['ledger_ready'],'Missing unique claim indexes cannot authorize rewards');
foreach(['drift','duplicate','unowned'] as $failure){[$failureDb,$failureRepo]=$create(static function(SiegeProfileDb $probe)use($failure):void{$probe->$failure=true;});$reject(static function()use($failureRepo):void{$failureRepo->snapshot(3,true);},'Reject '.$failure.' native ownership evidence');}
foreach([2,null,'true','01'] as $flag){[$badDb,$badRepo]=$create();$badDb->giveUp=$flag;$reject(static function()use($badRepo):void{$badRepo->snapshot(3);},'Invalid native withdrawal flag cannot mislead registration status');}
[$unownedDb,$unownedRepo]=$create(static function(SiegeProfileDb $probe):void{$probe->unowned=true;});
try{$unownedRepo->snapshot(3,true);throw new RuntimeException('Accepted unowned roster.');}catch(\WebEngine\Backend\CastleSiege\RosterUnavailable $error){$check($error->getPrevious() instanceof DomainException,'Roster validation has a distinct typed failure for result-only fallback');}
$check($unownedRepo->snapshot(3)['owner']['guild_id']===71,'Independent native owner read remains available without an account roster');
echo 'PASS: '.$checks.' '.$profile.($customMappings?' custom mappings':' defaults')." Castle Siege read contracts.\n";
