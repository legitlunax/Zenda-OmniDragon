<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\CastleSiege\SqlRepository;
final class SiegeProbePdo { public bool $inside=false;public function inTransaction():bool{return $this->inside;} }
final class SiegeProbeDb {
 public SiegeProbePdo $db;public array $queries=[];public int $writes=0;public bool $drift=false;public int $reads=0;public int $flag=0;public int $affected=1;public bool $missingUnique=false;public array $cycles=[];public array $awardRow=[];
 public array $registrationRows=[];public array $auditRows=[];public array $winnerRows=[];
 public function __construct(){$this->db=new SiegeProbePdo();}
 public function transaction(callable $operation){if($this->db->inside)throw new LogicException('nested');$this->db->inside=true;try{return $operation();}finally{$this->db->inside=false;}}
 public function fetchOneOrFail($sql,$params=[]){$this->queries[]=[$sql,$params];if(strpos($sql,'COL_LENGTH')!==false)return ['column_length'=>4];if(strpos($sql,'@@TRANCOUNT')!==false)return ['transaction_count'=>$this->db->inside?1:0,'transaction_state'=>$this->db->inside?1:0];if(strpos($sql,'FROM [FixtureMu].[dbo].[ZendaWeb_CASTLE_SIEGE_CYCLES]')!==false)return $this->cycles[$params[0]]??null;if(strpos($sql,'FROM [FixtureMu].[dbo].[ZendaWeb_CASTLE_SIEGE_AWARDS]')!==false)return $this->awardRow;throw new RuntimeException('Unexpected synthetic read.');}
 private function guild():array{return ['guild_id'=>7,'guild_name'=>'Guard','master_name'=>'MasterOne','mark'=>str_repeat('1',64),'union_id'=>0,'member_count'=>2];}
 public function fetchAllOrFail($sql,$params=[]):array{$this->queries[]=[$sql,$params];if(strpos($sql,'indexes i JOIN')!==false){if($this->missingUnique)return [];$sets=[['id']];if(strpos($params[0],'_CYCLES')!==false){$sets[]=['cycle_key'];$sets[]=['map_group','cycle_start','cycle_end'];}elseif(strpos($params[0],'_AWARDS')!==false)$sets[]=['cycle_id','user_id'];elseif(strpos($params[0],'_REGISTRATIONS')!==false)$sets[]=['cycle_key','guild_id'];$out=[];foreach($sets as $ix=>$cols)foreach($cols as $ord=>$col)$out[]=['index_id'=>$ix+1,'column_name'=>$col,'key_ordinal'=>$ord+1];return $out;}if(strpos($sql,'FROM [FixtureMu].[dbo].[MuCastle_DATA]')!==false){++$this->reads;return [['group'=>0,'cycle_start'=>'2026-10-05','cycle_end'=>'2026-10-12','ended'=>$this->drift&&$this->reads>1?1:$this->flag,'list_set'=>1,'occupied'=>1,'owner'=>'Guard','treasury'=>'1.0000','store'=>3,'chaos'=>2,'hunt'=>5]];}if(strpos($sql,' AS user_id,')!==false)return [['user_id'=>19,'username'=>'fixture1','character'=>'MasterOne','guild_id'=>7,'guild_name'=>'Guard','master'=>1],['user_id'=>20,'username'=>'fixture2','character'=>'MemberOne','guild_id'=>7,'guild_name'=>'Guard','master'=>0]];if(strpos($sql,'FROM [FixtureMu].[dbo].[MuCastle_REG_SIEGE]')!==false)return [];if(strpos($sql,'FROM [FixtureMu].[dbo].[MuCastle_SIEGE_GUILDLIST]')!==false)return [array_replace($this->guild(),['side'=>1,'is_primary'=>1,'score'=>0])];if(strpos($sql,'FROM [FixtureMu].[dbo].[Character]')!==false)return [array_replace($this->guild(),['character'=>'MasterOne','level'=>200])];if(strpos($sql,'FROM [FixtureMu].[dbo].[Guild]')!==false)return strpos($sql,'<>?')!==false?[]:[$this->guild()];throw new RuntimeException('Unexpected synthetic read.');}
 public function fetchAllTypedOrFail($sql,$params=[]):array{
  if(strpos($sql,'registration_row')!==false){$this->queries[]=[$sql,$params];$rows=array_values(array_filter($this->registrationRows,static function($row)use($params){return $row['map_group']===$params[0];}));usort($rows,static function($a,$b){return $b['id']<=>$a['id'];});return array_slice($rows,$params[1],$params[2]-$params[1]);}
  if(strpos($sql,'audit_row')!==false){$this->queries[]=[$sql,$params];$rows=$this->auditRows;usort($rows,static function($a,$b){return $b['id']<=>$a['id'];});return array_slice($rows,$params[0],$params[1]-$params[0]);}
  if(strpos($sql,'verified_winners')!==false){
   $this->queries[]=[$sql,$params];$rows=array_values(array_filter($this->winnerRows,static function($row)use($params){return $row['map_group']===$params[0]&&$row['state']==='verified';}));
   usort($rows,static function($a,$b){return [$b['verified_at'],$b['id']]<=>[$a['verified_at'],$a['id']];});$result=[];
   foreach($rows as $row){$id=$row['winner_guild_id'];if(!isset($result[$id]))$result[$id]=['guild_id'=>$id,'guild_name'=>$row['winner_guild_name'],'wins'=>0];++$result[$id]['wins'];}
   return array_values($result);
  }
  return $this->fetchAllOrFail($sql,$params);
 }
 public function fetchOneTypedOrFail($sql,$params=[]){
  if(strpos($sql,'[ZendaWeb_CASTLE_SIEGE_REGISTRATIONS]')!==false){
   $this->queries[]=[$sql,$params];
   if(strpos($sql,'COUNT_BIG(*)')!==false)return ['result_count'=>count(array_filter($this->registrationRows,static function($row)use($params){return $row['map_group']===$params[0];}))];
   foreach($this->registrationRows as $row)if($row['cycle_key']===$params[0]&&$row['guild_id']===$params[1])return $row;
   return null;
  }
  if(strpos($sql,'[ZendaWeb_CASTLE_SIEGE_AUDIT]')!==false&&strpos($sql,'COUNT_BIG(*)')!==false){$this->queries[]=[$sql,$params];return ['result_count'=>count($this->auditRows)];}
  return $this->fetchOneOrFail($sql,$params);
 }
 public function executeTypedOrFail($sql,$params=[]):int{return $this->executeOrFail($sql,$params);}
 public function executeOrFail($sql,$params=[]):int{++$this->writes;$this->queries[]=[$sql,$params];if($this->affected!==1)return $this->affected;if(strpos($sql,'INSERT INTO [FixtureMu].[dbo].[ZendaWeb_CASTLE_SIEGE_CYCLES]')===0){$this->cycles[$params[0]]=['id'=>1,'cycle_key'=>$params[0],'map_group'=>$params[1],'cycle_start'=>$params[2],'cycle_end'=>$params[3],'state'=>$params[4],'payload'=>$params[5],'winner_guild_id'=>$params[6],'winner_guild_name'=>$params[7],'verified_at'=>$params[8]];}if(strpos($sql,"SET status='claimed'")!==false){$this->awardRow['status']='claimed';$this->awardRow['claimed_at']=$params[0];}return 1;}
}
$checks=0;$assert=static function(bool $ok)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('Synthetic assertion failed '.$checks);};
$throws=static function(callable $operation,string $class)use($assert):void{try{$operation();$assert(false);}catch(Throwable $error){$assert($error instanceof $class);}};
$db=new SiegeProbeDb();$wallet=new CreditCurrencies($db,['SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>'FixtureMu']);$repo=new SqlRepository($db,$wallet);$assert($db->writes===0);
$support=$repo->support();$assert($support['native_ready']&&$support['ledger_ready']);$source=$repo->snapshot(0,true);$assert($source['owner']['guild_id']===7&&$source['participants'][0]['side']===1);$assert($source['roster'][0]['user_id']===19&&$source['roster'][1]['user_id']===20);$assert($source['roster'][0]['master']&&!$source['roster'][1]['master']);$assert($db->writes===0);
foreach($db->queries as [$sql,$params]){if(strpos($sql,'[MuCastle_DATA]')!==false){$assert(strpos($sql,'AS [group]')!==false);$assert($params===[0]);}if(strpos($sql,' AS user_id,')!==false)$assert(strpos($sql,'COLLATE DATABASE_DEFAULT')!==false&&strpos($sql,'[memb_guid]')!==false);}
$guild=$repo->guildForCharacter('fixture1','MasterOne');$assert($guild['level']===200&&$guild['master_name']==='MasterOne');$assert(end($db->queries)[1]===['MasterOne','fixture1']);
$throws(static function()use($repo){$repo->cycle('test',true);},LogicException::class);$throws(static function()use($repo){$repo->audit('system','test',[]);},LogicException::class);$throws(static function()use($repo){$repo->snapshot(-1);},DomainException::class);
$db->drift=true;$db->reads=0;$throws(static function()use($repo){$repo->snapshot(0,true);},DomainException::class);$db->drift=false;$db->flag=2;$throws(static function()use($repo){$repo->snapshot(0);},DomainException::class);$db->flag=0;
$cycle=['key'=>str_repeat('a',64),'group'=>0,'start'=>'2026-10-05','end'=>'2026-10-12','state'=>'frozen','roster'=>$source['roster']];$saved=$repo->transaction(static function()use($repo,$cycle){return $repo->saveCycle($cycle);});$assert($saved['id']===1&&$saved['roster']===$source['roster']);
$throws(static function()use($repo){$repo->transaction(static function()use($repo){$repo->transaction(static function(){});});},LogicException::class);
$db->affected=0;$throws(static function()use($repo){$repo->transaction(static function()use($repo){$repo->markClaimed(1,19,1000);});},RuntimeException::class);$db->affected=1;
$db->awardRow=['id'=>1,'cycle_id'=>1,'cycle_key'=>str_repeat('a',64),'user_id'=>19,'username'=>'fixture1','role'=>'master','rewards'=>'[]','event_label'=>'"Castle Siege"','guild_name'=>'Guard','status'=>'available','expires_at'=>2000,'claimed_at'=>null];
$repo->transaction(static function()use($repo){$repo->markClaimed(1,19,1000);});$assert($db->awardRow['status']==='claimed'&&$db->awardRow['claimed_at']===1000);$hydrated=$repo->award(1);$assert($hydrated['expires_at']===2000&&$hydrated['cycle_key']===str_repeat('a',64));
$missing=new SiegeProbeDb();$missing->missingUnique=true;$missingRepo=new SqlRepository($missing,new CreditCurrencies($missing,['SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>'FixtureMu']));$assert($missingRepo->support()['native_ready']&&!$missingRepo->support()['ledger_ready']);
$key=str_repeat('b',64);
for($i=1;$i<=151;$i++){
 $request=['cycle_key'=>$i===1?$key:'old-cycle-'.$i,'group'=>0,'guild_id'=>$i===1?7:$i+20,'user_id'=>19,'guild_name'=>'Guard','status'=>'pending'];
 $db->registrationRows[]=['id'=>$i,'cycle_key'=>$request['cycle_key'],'map_group'=>0,'guild_id'=>$request['guild_id'],'user_id'=>19,'status'=>'pending','payload'=>json_encode($request)];
 $db->auditRows[]=['id'=>$i,'actor'=>'fixture1','action'=>'test','context'=>json_encode(['record'=>$i]),'created_at'=>1000+$i];
}
$other=$db->registrationRows[0];$other['id']=999;$other['map_group']=1;$db->registrationRows[]=$other;
$exact=$repo->registrationForCycle($key,7);$assert($exact['id']===1&&$exact['guild_id']===7);$exactSql=end($db->queries);$assert($exactSql[1]===[$key,7]&&strpos($exactSql[0],'WHERE cycle_key=? AND guild_id=?')!==false);
$assert($repo->registrationForCycle($key,8)===null);
$throws(static function()use($repo,$key){$repo->registrationForCycle($key,7,true);},LogicException::class);
$locked=$repo->transaction(static function()use($repo,$key){return $repo->registrationForCycle($key,7,true);});$lockedSql=null;foreach(array_reverse($db->queries) as $query)if(strpos($query[0],'WHERE cycle_key=? AND guild_id=?')!==false){$lockedSql=$query;break;}$assert($locked['id']===1&&strpos($lockedSql[0],'WITH (UPDLOCK,HOLDLOCK)')!==false);
$page=$repo->registrations(0,50,100);$assert(count($page)===50&&$page[0]['id']===51&&$page[49]['id']===2);$pageSql=end($db->queries);$assert($pageSql[1]===[0,100,150]&&strpos($pageSql[0],'ROW_NUMBER() OVER(ORDER BY id DESC)')!==false);
$assert($repo->registrationsCount(0)===151&&$repo->registrationsCount(1)===1);$assert($repo->registrations(0,50,151)===[]);
$throws(static function()use($repo){$repo->registrations(0,50,-1);},DomainException::class);$throws(static function()use($repo){$repo->registrations(0,50,2147483401);},DomainException::class);
$logs=$repo->logs(50,100);$assert(count($logs)===50&&$logs[0]['id']===51&&$logs[49]['context']['record']===2);$logSql=end($db->queries);$assert($logSql[1]===[100,150]&&strpos($logSql[0],'ROW_NUMBER() OVER(ORDER BY id DESC)')!==false);
$assert($repo->logsCount()===151);$assert($repo->logs(50,151)===[]);$throws(static function()use($repo){$repo->logs(50,-1);},DomainException::class);$throws(static function()use($repo){$repo->logs(50,2147483401);},DomainException::class);
$db->winnerRows=[['id'=>1,'map_group'=>0,'state'=>'verified','winner_guild_id'=>7,'winner_guild_name'=>'ZZZ','verified_at'=>1000],
 ['id'=>2,'map_group'=>0,'state'=>'verified','winner_guild_id'=>7,'winner_guild_name'=>'AAA','verified_at'=>2000],
 ['id'=>3,'map_group'=>0,'state'=>'verified','winner_guild_id'=>7,'winner_guild_name'=>'New','verified_at'=>2000],
 ['id'=>4,'map_group'=>0,'state'=>'conflict','winner_guild_id'=>7,'winner_guild_name'=>'Invalid','verified_at'=>3000],
 ['id'=>5,'map_group'=>1,'state'=>'verified','winner_guild_id'=>7,'winner_guild_name'=>'Other','verified_at'=>4000]];
$stats=$repo->statistics(0);$assert($stats===[['guild_id'=>7,'guild_name'=>'New','wins'=>3]]);$statsSql=end($db->queries);$assert($statsSql[1]===[0]&&strpos($statsSql[0],'PARTITION BY winner_guild_id ORDER BY verified_at DESC,id DESC')!==false);$assert(strpos($statsSql[0],'COUNT_BIG(*) OVER(PARTITION BY winner_guild_id)')!==false&&strpos($statsSql[0],'MAX(winner_guild_name)')===false);
$sql=file_get_contents(__DIR__.'/../sql/15 - WEBENGINE CASTLE SIEGE.sql');$assert(substr_count($sql,'CREATE TABLE dbo.ZendaWeb_CASTLE_SIEGE_')===4);$assert(strpos($sql,'UNIQUE(cycle_id,user_id)')!==false&&strpos($sql,'UNIQUE(cycle_key,guild_id)')!==false);$assert(!preg_match('/\b(?:UPDATE|ALTER|INSERT|DELETE)\s+(?:dbo\.)?MuCastle_/i',$sql));
echo 'Castle Siege isolated repository probe passed: '.$checks." checks. No SQL connection.\n";
