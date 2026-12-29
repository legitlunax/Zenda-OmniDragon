<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Synthetic native state, website ledger and account identities only. No configuration, bootstrap, SQL or game access. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\CastleSiege\Repository;
use WebEngine\Backend\CastleSiege\RewardGateway;
use WebEngine\Backend\CastleSiege\Rules;
use WebEngine\Backend\CastleSiege\Settings;
use WebEngine\Backend\CastleSiege\Service;

$checks=0;
function siegeCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function siegeReject(callable $work,string $label):void
{try{$work();}catch(DomainException $error){siegeCheck(true,$label);return;}throw new RuntimeException('FAIL: accepted '.$label);}
function siegeConfig(array $changes=[]):array
{
    return Settings::load(array_replace(Settings::defaults(),[
        'active'=>true,'rewards_enabled'=>true,'timezone'=>'UTC','min_level'=>200,'min_members'=>2,
        'member_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>25]],
        'master_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>100]],
    ],$changes));
}
function siegeSource():array
{
    $owner=['guild_id'=>10,'guild_name'=>'Defender','master_name'=>'MasterOne','mark'=>str_repeat('1',64),'union_id'=>0,'member_count'=>3,'side'=>1,'is_primary'=>true,'score'=>7];
    $attacker=['guild_id'=>20,'guild_name'=>'Attacker','master_name'=>'MasterTwo','mark'=>str_repeat('2',64),'union_id'=>0,'member_count'=>2,'side'=>2,'is_primary'=>true,'score'=>9];
    $ally=['guild_id'=>30,'guild_name'=>'Allied','master_name'=>'MasterTri','mark'=>str_repeat('3',64),'union_id'=>20,'member_count'=>1,'side'=>2,'is_primary'=>false,'score'=>2];
    return ['group'=>0,'cycle_start'=>'2026-10-05','cycle_end'=>'2026-10-12','ended'=>false,'list_set'=>true,'occupied'=>true,'owner'=>$owner,
        'owner_alliance'=>[],'registrations'=>[$attacker],'participants'=>[$owner,$attacker,$ally],
        'roster'=>[
            ['guild_id'=>10,'guild_name'=>'Defender','user_id'=>1,'username'=>'AccountOne','character'=>'MasterOne','master'=>true],
            ['guild_id'=>10,'guild_name'=>'Defender','user_id'=>1,'username'=>'AccountOne','character'=>'AltOne','master'=>false],
            ['guild_id'=>10,'guild_name'=>'Defender','user_id'=>2,'username'=>'AccountTwo','character'=>'MemberTwo','master'=>false],
            ['guild_id'=>20,'guild_name'=>'Attacker','user_id'=>3,'username'=>'AccountTri','character'=>'MasterTwo','master'=>true],
            ['guild_id'=>20,'guild_name'=>'Attacker','user_id'=>4,'username'=>'AccountFor','character'=>'MemberFor','master'=>false],
            ['guild_id'=>30,'guild_name'=>'Allied','user_id'=>5,'username'=>'AccountFiv','character'=>'MasterTri','master'=>true],
        ],'tax'=>['store'=>3,'chaos'=>3,'hunt'=>300000,'treasury'=>'1000000']];
}
final class SiegeMemory implements Repository
{
    public array $source,$cycles=[],$wins=[],$entries=[],$audit=[],$balances=[],$guilds=[];
    public bool $native=true,$ledger=true,$active=false,$failAudit=false,$failClaim=false,$failCommit=false,$rosterUnavailable=false;
    public int $commits=0,$rollbacks=0,$time=0;
    public ?\Closure $afterDelivery=null;
    public ?\Closure $afterSnapshot=null,$afterCycleLock=null;
    public function __construct()
    {
        $this->source=siegeSource();$this->time=strtotime('2026-10-11 15:59:00 UTC');
        foreach($this->source['roster'] as $member)foreach($this->source['participants'] as $guild)if($guild['guild_id']===$member['guild_id'])
            $this->guilds[$member['username'].'/'.$member['character']]=$guild+['level'=>400];
    }
    private function write():void{if(!$this->active)throw new LogicException('Fixture write or lock outside owner transaction.');}
    public function transaction(callable $operation)
    {
        if($this->active)throw new LogicException('Concurrent/nested owner transaction.');
        $before=serialize([$this->cycles,$this->wins,$this->entries,$this->audit,$this->balances]);$this->active=true;
        try{$result=$operation();if($this->failCommit)throw new RuntimeException('Injected commit failure.');++$this->commits;return $result;}
        catch(Throwable $error){[$this->cycles,$this->wins,$this->entries,$this->audit,$this->balances]=unserialize($before);++$this->rollbacks;throw $error;}
        finally{$this->active=false;}
    }
    public function support():array{return ['native_ready'=>$this->native,'ledger_ready'=>$this->ledger,'diagnostics'=>[]];}
    public function snapshot(int $group,bool $includeRoster=false):array
    {if(!$this->native||$group!==$this->source['group'])throw new DomainException('Unavailable native source.');if($includeRoster&&$this->rosterUnavailable)throw new \WebEngine\Backend\CastleSiege\RosterUnavailable('Synthetic roster unavailable.');$row=$this->source;if(!$includeRoster)$row['roster']=[];if($this->afterSnapshot!==null)($this->afterSnapshot)($includeRoster);return $row;}
    public function guildForCharacter(string $username,string $character,bool $lock=false):?array
    {if($lock)$this->write();return $this->guilds[$username.'/'.$character]??null;}
    public function cycle(string $key,bool $lock=false):?array{if($lock){$this->write();if($this->afterCycleLock!==null)($this->afterCycleLock)();}return $this->cycles[$key]??null;}
    public function saveCycle(array $cycle):array{$this->write();$key=$cycle['key'];$cycle['id']=$this->cycles[$key]['id']??count($this->cycles)+1;$this->cycles[$key]=$cycle;return $cycle;}
    public function createAwards(int $cycleId,array $awards):void
    {
        $this->write();foreach($awards as $row){foreach($this->wins as $existing)if($existing['cycle_id']===$cycleId&&$existing['user_id']===$row['user_id'])throw new RuntimeException('Duplicate account award.');
            // Match actual SQL award columns; the parent join supplies cycle_key.
            $persisted=array_intersect_key($row,array_flip(['user_id','username','role','rewards','event_label','guild_name','status','expires_at']));
            $id=count($this->wins)+1;$this->wins[$id]=$persisted+['id'=>$id,'cycle_id'=>$cycleId,'claimed_at'=>null];}
    }
    private function joinedAward(array $row):array
    {foreach($this->cycles as $key=>$cycle)if($cycle['id']===$row['cycle_id'])return $row+['cycle_key'=>$key];throw new RuntimeException('Orphan award.');}
    public function awardsFor(int $userId):array
    {return array_map([$this,'joinedAward'],array_values(array_filter($this->wins,static function($row)use($userId){return $row['user_id']===$userId;})));}
    public function award(int $id,bool $lock=false):?array{if($lock)$this->write();return isset($this->wins[$id])?$this->joinedAward($this->wins[$id]):null;}
    public function markClaimed(int $id,int $userId,int $time):void
    {
        $this->write();if($this->failClaim)throw new RuntimeException('Injected claim write failure.');
        if(!isset($this->wins[$id])||$this->wins[$id]['user_id']!==$userId||$this->wins[$id]['status']!=='available'||$this->wins[$id]['claimed_at']!==null)throw new RuntimeException('Duplicate or foreign claim write.');
        $this->wins[$id]['status']='claimed';$this->wins[$id]['claimed_at']=$time;
    }
    public function history(int $limit=50,int $offset=0,?int $group=null,bool $verifiedOnly=false):array
    {return array_slice(array_reverse(array_values(array_filter($this->cycles,static function($row)use($group,$verifiedOnly){return ($group===null||$row['group']===$group)&&(!$verifiedOnly||$row['state']==='verified');}))),$offset,$limit);}
    public function historyCount(int $group,bool $verifiedOnly=true):int{return count($this->history(PHP_INT_MAX,0,$group,$verifiedOnly));}
    public function statistics(int $group):array
    {$result=[];foreach($this->history(PHP_INT_MAX,0,$group,true) as $cycle){$id=$cycle['winner']['guild_id'];if(!isset($result[$id]))$result[$id]=['guild_id'=>$id,'guild_name'=>$cycle['winner']['guild_name'],'wins'=>0];++$result[$id]['wins'];}usort($result,static function($a,$b){return $b['wins']<=>$a['wins'];});return array_values($result);}
    public function registrations(int $group,int $limit=100,int $offset=0):array{return array_slice(array_reverse(array_values(array_filter($this->entries,static function($row)use($group){return $row['group']===$group;}))),$offset,$limit);}
    public function registrationsCount(int $group):int{return count($this->registrations($group,PHP_INT_MAX));}
    public function registrationForCycle(string $key,int $guildId,bool $lock=false):?array
    {if($lock)$this->write();foreach($this->entries as $row)if($row['cycle_key']===$key&&$row['guild_id']===$guildId)return $row;return null;}
    public function createRegistration(array $row):array
    {
        $this->write();foreach($this->entries as $old)if($old['cycle_key']===$row['cycle_key']&&$old['guild_id']===$row['guild_id'])throw new RuntimeException('Duplicate guild registration.');
        $row['id']=count($this->entries)+1;$this->entries[$row['id']]=$row;return $row;
    }
    public function registration(int $id,bool $lock=false):?array{if($lock)$this->write();return $this->entries[$id]??null;}
    public function saveRegistration(array $row):void{$this->write();if(!isset($this->entries[$row['id']]))throw new RuntimeException('Unknown registration.');$this->entries[$row['id']]=$row;}
    public function audit(string $actor,string $action,array $context):void{$this->write();if($this->failAudit)throw new RuntimeException('Injected audit failure.');$this->audit[]=['actor'=>$actor,'action'=>$action,'context'=>$context];}
    public function logs(int $limit=100,int $offset=0):array{return array_slice(array_reverse($this->audit),$offset,$limit);}
    public function logsCount():int{return count($this->audit);}
}
final class SiegeFakeRewards implements RewardGateway
{
    private SiegeMemory $memory;
    public array $players=[];
    public bool $fail=false,$mappingChanged=false;
    public int $deliveries=0;
    public function __construct(SiegeMemory $memory)
    {
        $this->memory=$memory;
        foreach($memory->source['roster'] as $row)$this->players[$row['username']]=['username'=>$row['username'],'user_id'=>$row['user_id'],'blocked'=>false];
    }
    public function choices():array
    {$choices=[];for($id=1;$id<=12;++$id)$choices['credit:'.$id]=$id===1?'Tokens':'Currency '.$id;return $choices;}
    public function vipChoices():array{return [1=>'Bronze',2=>'Gold'];}
    public function normalize(array $rewards):array
    {
        $result=[];$seen=[];$choices=$this->choices();foreach($rewards as $reward){$reference=$reward['reference']??null;
            if(($reward['type']??null)!=='currency'||!is_string($reference)||!isset($choices[$reference])||isset($seen[$reference]))throw new DomainException('Invalid configured reward.');
            $seen[$reference]=true;$result[]=['type'=>'currency','reference'=>$reference,'amount'=>Rules::integer($reward['amount']??null,'reward',1,2000000000),'title'=>$choices[$reference],'destination'=>['verified'=>true]];}return $result;
    }
    public function player(string $account,bool $lock=false):array{if($lock&&!$this->memory->active)throw new LogicException('Account lock without claim owner.');if(!isset($this->players[$account]))throw new DomainException('Unknown account.');return $this->players[$account];}
    public function characters(string $account):array{return [['Name'=>'OwnedHero']];}
    public function deliver(string $account,array $rewards,?string $character):void
    {
        if(!$this->memory->active)throw new LogicException('Reward grant without claim owner.');if($this->mappingChanged)throw new DomainException('Saved reward mapping changed.');
        foreach($rewards as $reward)$this->memory->balances[$account]=($this->memory->balances[$account]??0)+(int)$reward['amount'];
        ++$this->deliveries;if($this->memory->afterDelivery!==null)($this->memory->afterDelivery)();
        if($this->fail)throw new RuntimeException('Injected delivery failure.');
    }
}

$config=siegeConfig();$source=siegeSource();$schedule=Rules::schedule($config,$source,0);$start=$schedule['start_ts'];$end=$schedule['end_ts'];
siegeCheck($start===strtotime('2026-10-11 16:00:00 UTC')&&$end===$start+3600,'Native cycle anchors weekly website schedule');
siegeCheck($schedule['registration_start_ts']===strtotime('2026-10-05 00:00:00 UTC')&&$schedule['registration_end_ts']===strtotime('2026-10-07 00:00:00 UTC'),'Registration ending minute is inclusive until next minute');
siegeCheck(Rules::cycleKey($source)!==Rules::cycleKey(array_replace($source,['group'=>1])),'Server groups cannot share cycle identity');
siegeCheck(Rules::cycleKey($source)!==Rules::cycleKey(array_replace($source,['cycle_start'=>'2026-10-12','cycle_end'=>'2026-10-19'])),'Different native cycles cannot share identity');
$ended=$source;$ended['ended']=true;
$firstEnded=Rules::advance(null,$ended,$config,$end+100);
siegeCheck($firstEnded['state']==='unverified'&&Rules::awards($firstEnded)===[],'First already-ended observation cannot backfill winners');
$prepared=Rules::advance(null,$source,$config,$start-60);
siegeCheck($prepared['state']==='prepared'&&$prepared['roster_seen']===$start-60,'Prebattle native participants and stable accounts are captured');
$frozen=Rules::advance($prepared,$source,$config,$start);
siegeCheck($frozen['state']==='frozen','Recent prebattle roster freezes on actual battle boundary');
$lateJoin=$source;$lateJoin['roster'][]=['guild_id'=>10,'guild_name'=>'Defender','user_id'=>99,'username'=>'LateJoin','character'=>'LateJoin','master'=>false];
$unchanged=Rules::advance($frozen,$lateJoin,$config,$start+30);
siegeCheck($unchanged['roster']===$frozen['roster'],'Late membership changes cannot create winner eligibility');
$ended['participants']=[];$ended['roster']=[];
$candidate=Rules::advance($frozen,$ended,$config,$end);
siegeCheck($candidate['state']==='ending'&&Rules::awards($candidate)===[],'First ended observation waits for stable native result');
siegeCheck(Rules::advance($candidate,$ended,$config,$end+59)['state']==='ending','Result stability requires the entire sixty seconds');
$verified=Rules::advance($candidate,$ended,$config,$end+60);
siegeCheck($verified['state']==='verified'&&$verified['winner']['guild_id']===10,'Unchanged defending owner is a valid verified winner after native 0-to-1 transition');
$awards=Rules::awards($verified);
siegeCheck(count($awards)===2,'Winner account with several characters receives one award');
$accountOne=array_values(array_filter($awards,static function($row){return $row['user_id']===1;}))[0];
siegeCheck($accountOne['role']==='master'&&$accountOne['rewards'][0]['amount']===100,'Guild Master reward takes precedence over member alt');
$reversed=$verified;$reversed['roster']=array_reverse($verified['roster']);
siegeCheck(array_values(array_filter(Rules::awards($reversed),static function($row){return $row['user_id']===1;}))[0]['role']==='master','Master precedence is independent of roster ordering');
siegeCheck(!array_filter($awards,static function($row){return $row['user_id']===99||$row['user_id']>=3;}),'Late joiners, opponents and allied guilds cannot claim owner guild rewards');
$renamed=$verified;foreach($renamed['roster'] as &$member)$member['character']='Renamed';unset($member);
siegeCheck(array_column(Rules::awards($renamed),'user_id')===array_column($awards,'user_id'),'Character names never determine award uniqueness');
siegeCheck(Rules::awards(array_replace($verified,['rewards_enabled'=>false]))===[],'Rewards switch suppresses award creation');

foreach(['missing-roster','stale-roster','postbattle-roster','unknown-owner','alliance-owner','not-occupied'] as $case){
    $testSource=siegeSource();$testCycle=null;
    if($case==='missing-roster')$testSource['roster']=[];
    $at=$case==='stale-roster'?$start-181:($case==='postbattle-roster'?$start+1:$start-60);
    $testCycle=Rules::advance(null,$testSource,$config,$at);
    $testCycle=Rules::advance($testCycle,$testSource,$config,$start+2);
    $testSource['ended']=true;
    if($case==='unknown-owner')$testSource['owner']['guild_id']=999;
    if($case==='alliance-owner')$testSource['owner']=$testSource['participants'][2];
    if($case==='not-occupied')$testSource['occupied']=false;
    $testCycle=Rules::advance($testCycle,$testSource,$config,$end+1);$testCycle=Rules::advance($testCycle,$testSource,$config,$end+100);
    siegeCheck(Rules::awards($testCycle)===[],$case.' cannot authorize awards');
    siegeCheck(($testCycle['state']==='verified')===in_array($case,['missing-roster','stale-roster'],true),$case.' history uses independent selected-participant evidence');
}
$early=$source;$early['ended']=true;
$earlyCycle=Rules::advance($frozen,$early,$config,$start+5);$earlyCycle=Rules::advance($earlyCycle,$early,$config,$start+65);
siegeCheck($earlyCycle['state']!=='verified','Early native ended flag cannot bypass the saved battle ending boundary');
$changed=$ended;$changed['owner']=$source['participants'][1];
siegeCheck(!empty(Rules::advance($verified,$changed,$config,$end+61)['result_review_required']),'Changed final owner blocks claims without erasing recorded history');
$changed=$ended;$changed['ended']=false;
siegeCheck(!empty(Rules::advance($verified,$changed,$config,$end+61)['result_review_required']),'Native ended reversal blocks claims without erasing recorded history');
$changed=$ended;$changed['occupied']=false;
siegeCheck(!empty(Rules::advance($verified,$changed,$config,$end+61)['result_review_required']),'Occupancy reversal blocks claims without erasing recorded history');
$changed=$ended;$changed['owner']['guild_name']='NewName';
siegeCheck(Rules::advance($verified,$changed,$config,$end+61)['state']==='verified','Stable native guild identity preserves verification through a guild rename');
$changedConfig=array_replace($config,['battle_time'=>'15:59']);
$rescheduled=Rules::advance($prepared,$source,$changedConfig,$start-30);
siegeCheck($rescheduled['state']==='unverified'&&$rescheduled['schedule']['start_ts']===$start-60,'Earlier battle schedule cannot authorize a roster captured at or after its new start');
$pending=Rules::advance($candidate,array_replace($source,['ended'=>false]),$config,$end+1);
siegeCheck($pending['state']==='conflict','Observed result cannot return to native battle phase unnoticed');
foreach([
    ['active'=>'invalid'],['map_group'=>-1],['timezone'=>'Fake/Timezone'],['battle_time'=>'25:61'],['battle_duration_minutes'=>0],
    ['rewards_enabled'=>true,'member_rewards'=>[]],['rewards_enabled'=>true,'master_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>25]]]
] as $i=>$input)siegeReject(static function()use($input){siegeConfig($input);},'Invalid module configuration '.$i);
siegeReject(static function()use($config,$source){Rules::schedule(array_replace($config,['registration_end_day'=>0,'registration_end_time'=>'17:00']),$source,0);},'Registration overlaps battle');
$fortnight=$source;$fortnight['cycle_end']='2026-10-19';
$fortnightSchedule=Rules::schedule(siegeConfig(['battle_cycle_week'=>1]),$fortnight,0);
siegeCheck($fortnightSchedule['start_ts']===strtotime('2026-10-18 16:00:00 UTC'),'Explicit cycle week supports actual fourteen-day emulator periods');
siegeReject(static function()use($config,$source){Rules::schedule(array_replace($config,['battle_cycle_week'=>1]),$source,0);},'Configured battle cannot escape the real native cycle');

// Application-service cases follow below; the gateway delivery rules are checked separately.
function siegeService(SiegeMemory $memory,SiegeFakeRewards $gateway,array $config=[],?callable $writer=null):Service
{return new Service($memory,$gateway,$config?:siegeConfig(),$writer,static function()use($memory):int{return $memory->time;});}
function siegeVerifiedService(array $settings=[]):array
{
    $memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway,$settings);
    $schedule=Rules::schedule(siegeConfig(),$memory->source,$memory->time);
    $memory->time=$schedule['start_ts']-60;$service->synchronize();$memory->time=$schedule['start_ts'];$service->synchronize();
    $memory->time=$schedule['end_ts'];$memory->source['ended']=true;$service->synchronize();
    $memory->time+=60;$service->synchronize();return [$memory,$gateway,$service];
}
function siegeServiceReject(SiegeMemory $memory,callable $work,string $label):void
{
    $before=serialize([$memory->cycles,$memory->wins,$memory->entries,$memory->audit,$memory->balances]);
    try{$work();}catch(Throwable $error){
        siegeCheck(!$memory->active&&serialize([$memory->cycles,$memory->wins,$memory->entries,$memory->audit,$memory->balances])===$before&&strpos($error->getMessage(),'Unhandled')===false,$label.' preserves ledger and grants');return;
    }
    throw new RuntimeException('FAIL: accepted '.$label);
}

[$memory,$gateway,$service]=siegeVerifiedService();
siegeCheck(count($memory->wins)===2&&$memory->balances===[],'Synchronizing a real winner creates claims without automatically granting coins');
$count=count($memory->wins);$service->synchronize();
siegeCheck(count($memory->wins)===$count,'Repeated native synchronization cannot duplicate winner rewards');
$view=$service->guildView(1,'AccountOne','MasterOne');
siegeCheck(count($view['awards'])===1&&$view['awards'][0]['claimable']===true&&!isset($view['awards'][0]['user_id'],$view['awards'][0]['username']),'Guild panel exposes only owned claim presentation');
$award=$memory->awardsFor(1)[0];$service->claim(1,'AccountOne',$award['id'],null);
siegeCheck($memory->balances['AccountOne']===100&&$memory->wins[$award['id']]['status']==='claimed'&&$gateway->deliveries===1,'Stable account claims only its distinct Guild Master reward');
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],'AltOne');},'Duplicate claim after selecting another character');
$view=$service->publicView();
siegeCheck(count($view['history']['rows'])===1&&$view['statistics'][0]['wins']===1,'Verified result appears in public history and guild statistics');
siegeCheck(count($view['attackers'])===2&&count($view['defenders'])===1&&count($view['participants'])===3,'Public participants come from native attack and defense sides');
siegeCheck($view['next_battle']['forecast']===true&&$view['next_battle']['start_ts']>$memory->time,'Following-week countdown is explicitly a forecast');

foreach(['foreign-award','session-id','canonical-name','blocked','expired','unverified','map-group','saved-policy-disabled','not-in-roster','role-tamper','reward-tamper','expiry-tamper','label-tamper','missing-evidence','mapping-changed','delivery-failure','claim-write-failure','audit-failure','commit-failure'] as $case){
    [$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];$account=1;$username='AccountOne';
    switch($case){
        case 'foreign-award':$account=2;$username='AccountTwo';break;
        case 'session-id':$account=99;break;
        case 'canonical-name':$gateway->players['AccountOne']['username']='Another';break;
        case 'blocked':$gateway->players['AccountOne']['blocked']=true;break;
        case 'expired':$memory->time=$memory->cycles[$award['cycle_key']]['expires_at']+1;break;
        case 'unverified':$memory->cycles[$award['cycle_key']]['state']='conflict';break;
        case 'map-group':$memory->cycles[$award['cycle_key']]['group']=1;break;
        case 'saved-policy-disabled':$memory->cycles[$award['cycle_key']]['rewards_enabled']=false;break;
        case 'not-in-roster':$memory->cycles[$award['cycle_key']]['roster']=array_filter($memory->cycles[$award['cycle_key']]['roster'],static function($member){return $member['user_id']!==1;});break;
        case 'role-tamper':$memory->wins[$award['id']]['role']='member';break;
        case 'reward-tamper':$memory->wins[$award['id']]['rewards'][0]['amount']=99999;break;
        case 'expiry-tamper':++$memory->wins[$award['id']]['expires_at'];break;
        case 'label-tamper':$memory->wins[$award['id']]['event_label']='Another event';break;
        case 'missing-evidence':unset($memory->cycles[$award['cycle_key']]['result_digest']);break;
        case 'mapping-changed':$gateway->mappingChanged=true;break;
        case 'delivery-failure':$gateway->fail=true;break;
        case 'claim-write-failure':$memory->failClaim=true;break;
        case 'audit-failure':$memory->failAudit=true;break;
        case 'commit-failure':$memory->failCommit=true;break;
    }
    siegeServiceReject($memory,static function()use($service,$award,$account,$username){$service->claim($account,$username,$award['id'],null);},$case);
}
foreach([['active'=>false],['rewards_enabled'=>false]] as $gate){
    [$memory,$gateway]=siegeVerifiedService();$service=siegeService($memory,$gateway,siegeConfig($gate));$award=$memory->awardsFor(1)[0];
    siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'Disabled claim gate '.array_keys($gate)[0]);
}
[$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];
$gateway->players['NewAccount']=$gateway->players['AccountOne'];$gateway->players['NewAccount']['username']='NewAccount';unset($gateway->players['AccountOne']);
$service->claim(1,'NewAccount',$award['id'],'NewHero');
siegeCheck($memory->balances['NewAccount']===100&&$memory->wins[$award['id']]['user_id']===1,'Renamed login/characters retain one immutable account award');
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'NewAccount',$award['id'],'AnotherAlt');},'Renamed account duplicate claim');
[$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];$concurrentRejected=false;
$memory->afterDelivery=static function()use($service,$award,&$concurrentRejected){try{$service->claim(1,'AccountOne',$award['id'],null);}catch(LogicException $error){$concurrentRejected=true;}};
$service->claim(1,'AccountOne',$award['id'],null);
siegeCheck($concurrentRejected&&$gateway->deliveries===1&&$memory->balances['AccountOne']===100,'In-flight duplicate cannot bypass the fixture owner transaction');
[$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];
$memory->source['cycle_start']='2026-10-12';$memory->source['cycle_end']='2026-10-19';$memory->source['ended']=false;
$service->claim(1,'AccountOne',$award['id'],null);
siegeCheck($memory->balances['AccountOne']===100,'Subsequent native cycle does not revoke a verified historical award');
foreach(['native','ledger'] as $support){
    $memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$memory->$support=false;$service=siegeService($memory,$gateway);
    siegeServiceReject($memory,static function()use($service){$service->synchronize();},'Missing '.$support.' compatibility');
}
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$memory->source['ended']=true;$service=siegeService($memory,$gateway);$service->synchronize();
siegeCheck($memory->wins===[]&&$service->publicView()['history']['rows']===[],'Installed module cannot fabricate historical rewards from current ownership');

function siegeRegistrationService():array
{
    $memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$memory->source['list_set']=false;$memory->source['registrations']=[];
    $memory->time=strtotime('2026-10-05 12:00:00 UTC');return [$memory,$gateway,siegeService($memory,$gateway)];
}
[$memory,$gateway,$service]=siegeRegistrationService();$sourceBefore=serialize($memory->source);
siegeCheck($service->guildView(3,'AccountTri','MasterTwo')['registration']['can_register']===true,'Eligible selected owned Guild Master can request website review');
$service->requestRegistration(3,'AccountTri','MasterTwo');
siegeCheck(count($memory->entries)===1&&$memory->entries[1]['status']==='pending','Registration saves a protected website request');
$service->reviewRegistration(1,'approved','Eligibility checked','TestStaff');
siegeCheck($memory->entries[1]['status']==='approved'&&serialize($memory->source)===$sourceBefore,'Website approval never changes native participants or game state');
siegeServiceReject($memory,static function()use($service){$service->reviewRegistration(1,'approved','Again','TestStaff');},'Repeated registration decision');
siegeCheck($memory->wins===[],'Reviewed website registration cannot fabricate a winner');
foreach(['foreign-character','not-master','low-level','few-members','period-closed','native-list-set','native-ended','defender','native-registered','wrong-session'] as $case){
    [$memory,$gateway,$service]=siegeRegistrationService();$id=3;$account='AccountTri';$character='MasterTwo';
    switch($case){
        case 'foreign-character':$character='MasterOne';break;
        case 'not-master':$character='MemberFor';$account='AccountFor';$id=4;break;
        case 'low-level':$memory->guilds['AccountTri/MasterTwo']['level']=199;break;
        case 'few-members':$memory->guilds['AccountTri/MasterTwo']['member_count']=1;break;
        case 'period-closed':$memory->time=strtotime('2026-10-08 12:00:00 UTC');break;
        case 'native-list-set':$memory->source['list_set']=true;break;
        case 'native-ended':$memory->source['ended']=true;break;
        case 'defender':$id=1;$account='AccountOne';$character='MasterOne';break;
        case 'native-registered':$memory->source['registrations']=[$memory->source['participants'][1]];break;
        case 'wrong-session':$id=4;break;
    }
    siegeServiceReject($memory,static function()use($service,$id,$account,$character){$service->requestRegistration($id,$account,$character);},'Registration '.$case);
}
[$memory,$gateway,$service]=siegeRegistrationService();$service->requestRegistration(3,'AccountTri','MasterTwo');
siegeServiceReject($memory,static function()use($service){$service->requestRegistration(3,'AccountTri','MasterTwo');},'Duplicate same-cycle guild registration');
foreach(['cycle-changed','requirements-changed','guild-master-changed'] as $case){
    [$memory,$gateway,$service]=siegeRegistrationService();$service->requestRegistration(3,'AccountTri','MasterTwo');
    if($case==='cycle-changed'){$memory->source['cycle_start']='2026-10-12';$memory->source['cycle_end']='2026-10-19';}
    elseif($case==='requirements-changed')$memory->guilds['AccountTri/MasterTwo']['member_count']=1;
    else$memory->guilds['AccountTri/MasterTwo']['master_name']='NewMaster';
    siegeServiceReject($memory,static function()use($service){$service->reviewRegistration(1,'approved','Review','TestStaff');},'Review '.$case);
}
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$saved=null;
$writer=static function(array $settings)use(&$saved){$saved=$settings;};$service=siegeService($memory,$gateway,[],$writer);
$service->configure(['message'=>'Updated event rules'],'TestStaff');
siegeCheck($saved['message']==='Updated event rules'&&$service->adminView()['settings']['message']==='Updated event rules','Config writer supplies immediately saved AdminCP state');
$memory->failAudit=true;$reported=false;
$service=new Service($memory,$gateway,siegeConfig(),$writer,static function()use($memory):int{return $memory->time;},static function()use(&$reported){$reported=true;throw new RuntimeException('Injected diagnostic failure.');});
$service->configure(['message'=>'Saved despite unavailable audit'],'TestStaff');
siegeCheck($reported&&$saved['message']==='Saved despite unavailable audit'&&count($service->adminView()['support']['diagnostics'])===1,'Audit and diagnostic failures do not misreport a persisted setting as unsaved');
$memory->failAudit=false;
$before=$saved;
siegeReject(static function()use($service){$service->configure(['member_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>'100']]],'TestStaff');},'Normalized identical member and master contracts rejected');
siegeCheck($saved===$before,'Invalid reward edit leaves stored configuration intact');
$service=siegeService($memory,$gateway,[],static function(){throw new RuntimeException('Injected configuration write failure.');});
try{$service->configure(['message'=>'Unsaved'],'TestStaff');throw new RuntimeException('Failed configuration save accepted.');}
catch(RuntimeException $error){siegeCheck($service->adminView()['settings']['message']==='','Failed configuration writer does not replace in-memory settings');}
[$memory,$gateway]=siegeVerifiedService();$service=siegeService($memory,$gateway,siegeConfig([
    'member_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>500]],'master_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>700]]
]));$award=$memory->awardsFor(1)[0];$service->claim(1,'AccountOne',$award['id'],null);
siegeCheck($memory->balances['AccountOne']===100,'Later configuration edits cannot increase or redirect an existing reward snapshot');
foreach(['owner','ended','occupied'] as $field){
    [$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];
    $memory->source[$field]=$field==='owner'?$memory->source['participants'][1]:false;
    siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'Unsynchronized native '.$field.' drift');
}
[$memory,$gateway,$service]=siegeVerifiedService();$original=reset($memory->cycles);
for($i=1;$i<=251;++$i){$copy=$original;$copy['key']=hash('sha256','synthetic-cycle-'.$i);$copy['id']=$i+1;$memory->cycles[$copy['key']]=$copy;}
$foreign=$original;$foreign['key']=hash('sha256','other-group');$foreign['id']=1000;$foreign['group']=1;$memory->cycles[$foreign['key']]=$foreign;
$page=$service->publicView(6);
siegeCheck($page['history']['total']===252&&$page['history']['pages']===6&&$page['history']['page']===6&&count($page['history']['rows'])===2,'History paginates all verified events within the selected native group');
siegeCheck($page['statistics'][0]['wins']===252,'Lifetime statistics include records beyond the old two-hundred-cycle cutoff');
siegeCheck($service->publicView(999)['history']['page']===6&&$service->publicView(-10)['history']['page']===1,'History pages clamp safely to existing verified results');
$disabled=new Service($memory,$gateway,siegeConfig(),null,null,null,static function():bool{return false;});
siegeCheck(!$disabled->publicView()['enabled']&&!$disabled->guildView(1,'AccountOne',null)['enabled'],'Backend module switch disables public and guild presentation');
siegeServiceReject($memory,static function()use($disabled){$disabled->synchronize();},'Backend module disable also guards synchronization');
$memory->source['group']=1;
siegeCheck(count($service->adminView()['support']['diagnostics'])===1,'A missing configured map group leaves AdminCP settings available for correction');
[$memory,$gateway,$service]=siegeVerifiedService();$memory->source['cycle_start']='2018-05-06';$memory->source['cycle_end']='2018-05-07';
$staleView=$service->publicView();
siegeCheck($staleView['ready']&&$staleView['owner']['guild_id']===10&&$staleView['state']['name']==='schedule_unconfirmed'&&!$staleView['registration']['open']&&$staleView['next_battle']['forecast'],'Archived or incompatible native calendars preserve real owner display while labeling the forecast and closing registration');
siegeServiceReject($memory,static function()use($service){$service->synchronize();},'Invalid native calendar cannot manufacture awards');
[$memory,$gateway,$service]=siegeVerifiedService();
require $root.'/includes/classes/class.castlesiege.php';
$legacySiege=new CastleSiege($service,siegeConfig());$legacyView=$legacySiege->siegeData();
siegeCheck($legacyView['castle_data']['OWNER_GUILD']==='Defender'&&$legacyView['castle']['G_Master']==='MasterOne','Compatibility cache retains native owner and legacy banner keys');
siegeCheck($legacyView['castle_owner_alliance'][0]['G_Name']==='Defender'&&$legacyView['registered_guilds'][0]['G_Name']==='Attacker','Compatibility guild projections preserve the existing API/cache contracts');
$members=[];$masters=[];for($id=1;$id<=12;++$id){
    $members[]=['type'=>'currency','reference'=>'credit:'.$id,'amount'=>1];$masters[]=['type'=>'currency','reference'=>'credit:'.$id,'amount'=>2];
}
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$savedLarge=null;
$service=siegeService($memory,$gateway,[],static function(array $settings)use(&$savedLarge){$savedLarge=$settings;});
$service->configure(['member_rewards_json'=>json_encode($members,JSON_THROW_ON_ERROR),'master_rewards_json'=>json_encode($masters,JSON_THROW_ON_ERROR)],'TestStaff');
siegeCheck(count($savedLarge['member_rewards'])===12&&count($savedLarge['master_rewards'])===12&&$service->adminView()['settings']===$savedLarge,'Both role lists accept and save more than ten validated configured rewards');
[$memory,$gateway,$service]=siegeVerifiedService($savedLarge);$award=$memory->awardsFor(1)[0];
siegeCheck(count($award['rewards'])===12&&$award['role']==='master','Verified result snapshots every row in a large Guild Master reward contract');
$service->claim(1,'AccountOne',$award['id'],null);
siegeCheck($memory->balances['AccountOne']===24&&$memory->wins[$award['id']]['status']==='claimed'&&$gateway->deliveries===1,'Large saved reward group claims completely once');
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'Duplicate large reward group claim');
siegeReject(static function(){Settings::input(['member_rewards_json'=>str_repeat(' ',16385)],siegeConfig());},'Reward JSON byte bound remains enforced without a row-count cap');
siegeReject(static function(){siegeConfig(['member_rewards'=>'invalid']);},'Removing reward count cap preserves list structure validation');

$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);
$service=siegeService($memory,$gateway,siegeConfig(['master_rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>'25']]]));
siegeServiceReject($memory,static function()use($service){$service->synchronize();},'Manual reward configuration must remain distinct after normalization before snapshotting');
[$memory,$gateway,$service]=siegeRegistrationService();$service->requestRegistration(3,'AccountTri','MasterTwo');$first=$memory->entries[1];
for($index=2;$index<=121;++$index)$memory->entries[$index]=array_replace($first,['id'=>$index,'guild_id'=>100+$index,'cycle_key'=>hash('sha256','earlier-request-'.$index)]);
$foreign=array_replace($first,['id'=>122,'group'=>1,'guild_id'=>999]);$memory->entries[122]=$foreign;
$requestView=$service->guildView(3,'AccountTri','MasterTwo');
siegeCheck($requestView['registration']['status']==='pending'&&!$requestView['registration']['can_register'],'Exact current guild request remains visible beyond one hundred newer website requests');
siegeServiceReject($memory,static function()use($service){$service->requestRegistration(3,'AccountTri','MasterTwo');},'Oldest current guild request still blocks a duplicate through the locked unique-key lookup');
$memory->time=strtotime('2026-10-08 12:00:00 UTC');$requestView=$service->guildView(3,'AccountTri','MasterTwo');
siegeCheck($requestView['registration']['status']==='pending'&&!$requestView['registration']['can_register'],'Saved website request status remains visible after the registration period closes');
$memory->audit=array_fill(0,153,['actor'=>'TestStaff','action'=>'synthetic_history','context'=>['fixture'=>true]]);
for($index=1;$index<=123;++$index){$copy=$original;$copy['id']=$index;$copy['key']=hash('sha256','admin-history-'.$index);$memory->cycles[$copy['key']]=$copy;}
$adminPage=$service->adminView(3,3,4);
siegeCheck($adminPage['registration_pagination']===['total'=>121,'page'=>3,'pages'=>3]&&count($adminPage['registrations'])===21&&end($adminPage['registrations'])['id']===1,'Admin registration pages include all older requests and exclude other server groups');
siegeCheck($adminPage['history_pagination']===['total'=>123,'page'=>3,'pages'=>3]&&count($adminPage['history'])===23,'Admin result pages include complete selected-group history');
siegeCheck($adminPage['audit_pagination']===['total'=>153,'page'=>4,'pages'=>4]&&count($adminPage['audit'])===3,'Admin audit pages expose records beyond the old latest-one-hundred window');
$clamped=$service->adminView(999,-1,999);
siegeCheck($clamped['registration_pagination']['page']===3&&$clamped['history_pagination']['page']===1&&$clamped['audit_pagination']['page']===4,'Admin page requests safely clamp to existing records');
$memory->source['cycle_start']='2026-10-12';$memory->source['cycle_end']='2026-10-19';
siegeServiceReject($memory,static function()use($service){$service->reviewRegistration(1,'approved','Old request','TestStaff');},'Old website request cannot be approved for a new native cycle');
$nativeBefore=serialize($memory->source);$service->reviewRegistration(1,'rejected','Earlier cycle closed','TestStaff');
siegeCheck($memory->entries[1]['status']==='rejected'&&serialize($memory->source)===$nativeBefore,'Administrators can close stale pending requests without modifying native game state');

$disabledPolicy=siegeConfig(['rewards_enabled'=>false,'member_rewards'=>[['type'=>'currency','reference'=>'deleted:1','amount'=>25]],'master_rewards'=>[['type'=>'vip','level'=>99,'days'=>7]]]);
[$memory,$gateway,$service]=siegeVerifiedService($disabledPolicy);$cycle=reset($memory->cycles);
siegeCheck($cycle['state']==='verified'&&$cycle['member_rewards']===[]&&$cycle['master_rewards']===[]&&$memory->wins===[],'Disabled stale reward destinations cannot block native owner/history verification or create awards');
siegeCheck($service->adminView()['settings']['member_rewards']===$disabledPolicy['member_rewards'],'Disabled synchronization does not erase configured rewards from AdminCP settings');
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway);$service->synchronize();$memory->source['ended']=true;$memory->time=$end+1;
$service=siegeService($memory,$gateway,siegeConfig(['rewards_enabled'=>false]));$service->synchronize();$memory->time+=60;$service->synchronize();
siegeCheck(reset($memory->cycles)['state']==='verified'&&$memory->wins===[],'Disabling rewards during battle also blocks new award creation at verification');
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$memory->time=$start-60;
$memory->afterSnapshot=static function(bool $roster)use($memory,$start):void{if($roster)$memory->time=$start+1;};
$service=siegeService($memory,$gateway);$service->synchronize();$cycle=reset($memory->cycles);
siegeCheck($cycle['state']!=='prepared'&&$cycle['roster']===[],'A roster query finishing after battle starts cannot be mislabeled as pre-battle evidence');
[$memory,$gateway,$service]=siegeVerifiedService();$memory->source['ended']=false;
$memory->afterCycleLock=static function()use($memory):void{$memory->source['ended']=true;};$service->synchronize();
siegeCheck(reset($memory->cycles)['state']==='verified','Observer re-reads native state after cycle lock waits, avoiding a false result conflict from stale source');
[$memory,$gateway,$service]=siegeVerifiedService();
$memory->afterCycleLock=static function()use($memory):void{$memory->source['cycle_start']='2026-10-12';$memory->source['cycle_end']='2026-10-19';};
siegeServiceReject($memory,static function()use($service){$service->synchronize();},'A native cycle changing while acquiring a lock rejects the mixed-cycle capture');
[$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];
$memory->afterCycleLock=static function()use($memory,$award):void{$memory->time=$award['expires_at']+1;};
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'Claim eligibility time is refreshed after transactional lock waits');
siegeCheck($gateway->deliveries===0,'A claim expiring during lock waits never begins delivery');
[$memory,$gateway,$service]=siegeVerifiedService();$award=$memory->awardsFor(1)[0];
$memory->afterDelivery=static function()use($memory,$award):void{$memory->time=$award['expires_at']+1;};
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'A reward expiring during delivery rolls back the entire claim');
siegeCheck(!isset($memory->balances['AccountOne'])&&$memory->wins[$award['id']]['status']==='available','Deadline rollback preserves balances and the unclaimed award marker');
$zonedSettings=siegeConfig(['timezone'=>'Pacific/Auckland']);$zonedNow=(new DateTimeImmutable('2026-10-12 07:00:00',new DateTimeZone('Pacific/Auckland')))->getTimestamp();
$zonedSchedule=Rules::schedule($zonedSettings,[],$zonedNow);
siegeCheck($zonedSchedule['registration_start_ts']===(new DateTimeImmutable('2026-10-12 00:00:00',new DateTimeZone('Pacific/Auckland')))->getTimestamp(),'Forecast week anchoring follows the configured event date rather than the UTC date near midnight');
$memory=new SiegeMemory();$memory->time=$zonedNow;$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway,$zonedSettings);
siegeCheck(in_array('The native cycle is in the past. Verify the GameServer connection and calendar before enabling rewards.',$service->adminView()['support']['diagnostics'],true),'Admin detects an expired native cycle in its event timezone even before the UTC date changes');

// Result history and payout evidence are separate, including emulators ending uncontested battles early.
$uncontested=siegeSource();$uncontested['participants']=[$uncontested['owner']];
$uncontested['roster']=array_values(array_filter($uncontested['roster'],static function(array $row):bool{return $row['guild_id']===10;}));
$cycle=Rules::advance(null,$uncontested,$config,$start-60);$uncontested['ended']=true;
$candidate=Rules::advance($cycle,$uncontested,$config,$start+1);
siegeCheck($candidate['state']==='ending','Uncontested native finish starts the normal stability check before scheduled end');
siegeCheck(Rules::advance($candidate,$uncontested,$config,$start+60)['state']==='ending','Early uncontested result still needs sixty full seconds of stable native evidence');
$result=Rules::advance($candidate,$uncontested,$config,$start+61);
siegeCheck($result['state']==='verified'&&$result['result_type']==='uncontested'&&count(Rules::awards($result))===2,'Observed uncontested defender victory is recorded with the same account reward policy');
siegeCheck(Rules::advance($cycle,$uncontested,$config,$start-1)['state']==='unverified','Uncontested end before battle start cannot manufacture a result');
$selectedReset=Rules::advance($prepared,array_replace($source,['list_set'=>false]),$config,$start-30);
siegeCheck($selectedReset['state']==='observing'&&$selectedReset['participants']===[]&&$selectedReset['roster']===[],'Revoked native participant selection clears earlier pre-battle evidence');
$badRoster=Rules::advance($prepared,array_replace($source,['roster'=>[]]),$config,$start-10);
siegeCheck($badRoster['roster']===[]&&$badRoster['roster_seen']===null,'A newer invalid roster cannot silently reuse an earlier account snapshot');

$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway);$memory->rosterUnavailable=true;
siegeCheck($service->adminView()['observation']['status']==='not_observed','Admin distinguishes an unobserved current native cycle');
$service->synchronize();$preparedWithoutRoster=reset($memory->cycles);
siegeCheck($preparedWithoutRoster['state']==='prepared'&&$preparedWithoutRoster['roster']===[]&&isset($preparedWithoutRoster['roster_error']),'Only a typed roster failure falls back to independent native result reads');
siegeCheck($service->adminView()['observation']['status']==='current'&&$service->adminView()['observation']['roster_error']!=='','Admin reports recent observation and missing roster evidence');
$memory->time+=181;siegeCheck($service->adminView()['observation']['status']==='stale','Admin detects observation gaps longer than the prize snapshot window');
$service->synchronize();$memory->time=$end;$memory->source['ended']=true;$service->synchronize();$memory->time+=60;$service->synchronize();
$cycle=reset($memory->cycles);
siegeCheck($cycle['state']==='verified'&&$cycle['reward_roster_verified']===false&&$memory->wins===[],'An observed native winner survives an unavailable account roster without creating prizes');
siegeCheck($service->publicView()['history']['total']===1&&$service->publicView()['statistics'][0]['wins']===1,'Result-only observations contribute to winner history and lifetime statistics');
$service->synchronize();siegeCheck($memory->wins===[],'Later observations cannot backfill missing roster awards');
$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway);
$memory->afterSnapshot=static function(bool $roster):void{if($roster)throw new DomainException('Synthetic native state changed.');};
siegeServiceReject($memory,static function()use($service){$service->synchronize();},'Non-roster native errors cannot fall back and certify a mixed observation');

[$memory,$gateway,$service]=siegeVerifiedService();$original=reset($memory->cycles);$award=$memory->awardsFor(1)[0];
$rosterReads=0;$memory->afterSnapshot=static function(bool $roster)use(&$rosterReads):void{if($roster)++$rosterReads;};
$memory->source['occupied']=false;$memory->source['owner']=null;$service->synchronize();$reviewed=reset($memory->cycles);
siegeCheck($reviewed['state']==='verified'&&$reviewed['winner']===$original['winner']&&$reviewed['verified_at']===$original['verified_at']&&!empty($reviewed['result_review_required']),'Cleared native ownership preserves the immutable recorded victory and marks prize review');
siegeCheck($service->publicView()['history']['total']===1&&$service->publicView()['statistics'][0]['wins']===1,'Ownership cleanup cannot remove a recorded win from history or statistics');
siegeCheck(!$service->guildView(1,'AccountOne',null)['awards'][0]['claimable'],'A changed result hides the pending claim button');
$memory->source['occupied']=true;$memory->source['owner']=$memory->source['participants'][0];$service->synchronize();
siegeServiceReject($memory,static function()use($service,$award){$service->claim(1,'AccountOne',$award['id'],null);},'Native evidence returning later does not silently release a prize flagged for review');
siegeCheck(count(array_filter($memory->audit,static function(array $row):bool{return $row['action']==='result_review_required';}))===1,'A changed verified result creates one administrative review event');
siegeCheck($rosterReads===0,'Frozen and verified cycles do not query thousands of account roster rows again');

$phases=[
    'signs'=>['start_day'=>3,'start_week'=>0,'start_time'=>'00:00','end_day'=>4,'end_week'=>0,'end_time'=>'00:00'],
    'qualification'=>['start_day'=>5,'start_week'=>0,'start_time'=>'12:00','end_day'=>5,'end_week'=>0,'end_time'=>'13:00'],
    'preparation'=>['start_day'=>6,'start_week'=>0,'start_time'=>'00:00','end_day'=>0,'end_week'=>0,'end_time'=>'16:00'],
];
$phaseConfig=siegeConfig(['phase_schedule'=>array_reverse($phases,true)]);$phaseSchedule=Rules::schedule($phaseConfig,$source,$start);
siegeCheck(array_column($phaseSchedule['phases'],'name')===['signs','qualification','preparation'],'Configured phases use event order independently of submitted key order');
siegeCheck($phaseSchedule['phases'][0]['start_ts']===$schedule['registration_end_ts']&&$phaseSchedule['phases'][2]['end_ts']===$start,'Explicit phase boundaries can meet registration and battle without overlap');
siegeCheck(Rules::schedule($config,$source,$start)['phases']===[],'Existing calendars retain their two timed stages without invented phase dates');
foreach(['signs','qualification','preparation'] as $index=>$phaseName){
    $memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);$service=siegeService($memory,$gateway,$phaseConfig);$memory->time=$phaseSchedule['phases'][$index]['start_ts'];
    $view=$service->publicView();siegeCheck($view['state']['name']===$phaseName&&count($view['schedule'])===5,'Configured phase appears in public state and full calendar: '.$phaseName);
}
foreach([
    ['unknown'=>[]],['signs'=>'invalid'],['signs'=>['start_day'=>3]],
    ['signs'=>array_replace($phases['signs'],['end_time'=>'25:00'])],
    ['signs'=>array_replace($phases['signs'],['start_day'=>9])],
] as $invalid)siegeReject(static function()use($invalid){siegeConfig(['phase_schedule'=>$invalid]);},'Invalid typed phase configuration');
foreach([
    ['signs'=>array_replace($phases['signs'],['start_day'=>2])],
    ['signs'=>array_replace($phases['signs'],['end_week'=>1])],
    ['signs'=>$phases['signs'],'qualification'=>array_replace($phases['qualification'],['start_day'=>3])],
] as $invalid)siegeReject(static function()use($invalid,$source,$start){Rules::schedule(siegeConfig(['phase_schedule'=>$invalid]),$source,$start);},'Phase overlap or cycle overflow');
siegeCheck(siegeConfig(['phase_schedule'=>['signs'=>['enabled'=>'0']]])['phase_schedule']===[],'Unconfigured phase controls do not require or invent timestamps');
[$memory,$gateway,$service]=siegeRegistrationService();$service=siegeService($memory,$gateway,siegeConfig(['website_requests_enabled'=>false]));
$view=$service->guildView(3,'AccountTri','MasterTwo');siegeCheck(!$view['registration']['enabled']&&!$view['registration']['can_register'],'Optional website application switch suppresses the workflow');
siegeServiceReject($memory,static function()use($service){$service->requestRegistration(3,'AccountTri','MasterTwo');},'Disabled optional applications reject direct forged requests');
siegeCheck(Settings::load([])['website_requests_enabled']===true,'Existing installations retain their website application setting until changed');
$savedCalendar=null;$memory=new SiegeMemory();$gateway=new SiegeFakeRewards($memory);
$service=siegeService($memory,$gateway,[],static function(array $settings)use(&$savedCalendar):void{$savedCalendar=$settings;});
$service->configure(['phase_schedule'=>$phases,'website_requests_enabled'=>'0'],'TestStaff');
siegeCheck($savedCalendar['phase_schedule']===$phases&&!$savedCalendar['website_requests_enabled']&&$service->adminView()['settings']===$savedCalendar,'Phase calendar and optional application switch persist through the existing configuration writer');

echo 'PASS: '.$checks." Castle Siege verification/claim/registration checks; synthetic state only, no SQL/game/player writes.\n";
