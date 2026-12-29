<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Reviewed offline fixture: memory only, no installed configuration, HTTP or SQL. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Lottery\Repository;
use WebEngine\Backend\Lottery\RewardGateway;
use WebEngine\Backend\Lottery\Rules;
use WebEngine\Backend\Lottery\Service;
use WebEngine\Backend\Security\AdminPolicy;
final class LotteryMemory implements Repository
{
    public array $rows=[],$participants=[],$wins=[],$logs=[],$balances=[],$vip=[];
    public int $time=1800000000;
    public bool $present=true,$active=false,$failAudit=false;
    public function installed():bool{return $this->present;}
    public function transaction(callable $operation){
        if($this->active)throw new LogicException('Nested transaction.');$before=serialize([$this->rows,$this->participants,$this->wins,$this->logs,$this->balances,$this->vip]);$this->active=true;
        try{return $operation();}catch(Throwable $error){[$this->rows,$this->participants,$this->wins,$this->logs,$this->balances,$this->vip]=unserialize($before);throw $error;}finally{$this->active=false;}
    }
    public function now():int{return $this->time;}
    public function find(int $id,bool $lock=false):?array{if($lock&&!$this->active)throw new LogicException('Lock outside transaction.');return $this->rows[$id]??null;}
    public function save(?int $id,array $data):int{$id=$id??count($this->rows)+1;$this->rows[$id]=$data+['id'=>$id];return $id;}
    public function available():array{return array_values(array_filter($this->rows,static function($r){return $r['state']==='open'&&$r['enabled']&&$r['deleted_at']===null;}));}
    public function due(int $limit):array{return array_slice(array_keys(array_filter($this->rows,function($r){return $r['state']==='open'&&$r['deleted_at']===null&&$r['end_mode']==='automatic'&&$r['ends_at']<=$this->time;})),0,$limit);}
    public function entries(int $id):array{return $this->participants[$id]??[];}
    public function participation(int $id,string $account):array{return ['total'=>count($this->entries($id)),'joined'=>(bool)array_filter($this->entries($id),static function($e)use($account){return strcasecmp($e['account_id'],$account)===0;})];}
    public function enter(int $id,string $account,?string $character):void{if($this->participation($id,$account)['joined'])throw new RuntimeException('Duplicate entry.');$this->participants[$id][]=['account_id'=>$account,'character_name'=>$character,'joined_at'=>$this->time];}
    public function awards(string $account):array{$rows=[];foreach($this->wins as $row)if(strcasecmp($row['account_id'],$account)===0)$rows[]=$row+['lottery_title'=>$this->rows[$row['lottery_id']]['title']];return $rows;}
    public function award(int $id,string $account,bool $lock=false):?array{if($lock&&!$this->active)throw new LogicException('Lock outside transaction.');$row=$this->wins[$id]??null;return $row&&strcasecmp($row['account_id'],$account)===0?$row:null;}
    public function addAward(array $data):void{foreach($this->wins as $win)if($win['lottery_id']===$data['lottery_id']&&($win['account_id']===$data['account_id']||$win['place']===$data['place']))throw new RuntimeException('Duplicate winner.');$id=count($this->wins)+1;$this->wins[$id]=$data+['id'=>$id,'claimed_at'=>null,'character_name'=>null];}
    public function claim(int $id,?string $character,int $now):void{$this->wins[$id]['claimed_at']=$now;$this->wins[$id]['character_name']=$character;}
    public function audit(int $id,string $actor,string $event,array $details=[]):void{if($this->failAudit)throw new RuntimeException('Injected audit failure.');$this->logs[]=['id'=>count($this->logs)+1,'lottery_id'=>$id,'actor'=>$actor,'event'=>$event,'details'=>json_encode($details),'created_at'=>$this->time];}
    public function catalog(int $page):array{$rows=[];foreach($this->rows as $id=>$row)$rows[]=$row+['participant_count'=>count($this->entries($id))];return ['rows'=>$rows,'total'=>count($this->rows)];}
    public function history(int $id,int $page):array{return ['entries'=>$this->entries($id),'awards'=>array_values(array_filter($this->wins,static function($r)use($id){return $r['lottery_id']===$id;})),'audit'=>array_values(array_filter($this->logs,static function($r)use($id){return $r['lottery_id']===$id;}))];}
    public function message(int $id,string $message):void{$this->wins[$id]['admin_message']=$message;}
}
final class LotteryRewards implements RewardGateway
{
    private LotteryMemory $store;
    public array $players=[];
    public bool $failDelivery=false;
    public function __construct(LotteryMemory $store){$this->store=$store;for($i=1;$i<=4;++$i)$this->players['Player'.$i]=['user_id'=>$i,'blocked'=>0,'vip_level'=>0,'characters'=>[['name'=>'Hero'.$i,'level'=>400,'resets'=>10,'grand_resets'=>1,'blocked'=>0]]];}
    public function choices():array{return ['credit:1'=>'WCoinC','credit:2'=>'Hunt Points'];}
    public function vipChoices():array{return [1=>'Bronze',2=>'Gold'];}
    public function normalize(array $rewards):array{if(!$rewards)throw new DomainException('Empty prize.');foreach($rewards as &$r){if(($r['type']??'')==='currency'){$r['amount']=Rules::integer($r['amount']??null,'Amount',1,2000000000);if(!isset($this->choices()[$r['reference']]))throw new DomainException('Unknown currency.');$r['title']=$this->choices()[$r['reference']];}elseif(($r['type']??'')==='vip'){$r['days']=Rules::integer($r['days'],'Days',1,3650);$r['title']='Bronze';}else throw new DomainException('Invalid reward.');}return $rewards;}
    public function player(string $account,bool $lock=false):array{if($lock&&!$this->store->active)throw new LogicException('Account lock outside transaction.');if(!isset($this->players[$account]))throw new DomainException('Unknown account.');return $this->players[$account];}
    public function characters(string $account):array{return [['Name'=>'Hero1']];}
    public function deliver(string $account,array $rewards,?string $character):void{if(!$this->store->active)throw new LogicException('Delivery outside transaction.');foreach($rewards as $reward){if($reward['type']==='currency')$this->store->balances[$account][$reward['reference']]=($this->store->balances[$account][$reward['reference']]??0)+$reward['amount'];else $this->store->vip[$account]=$reward;}if($this->failDelivery)throw new RuntimeException('Injected failure after credit.');}
}
function lotteryInput(array $change=[]):array{return array_replace(['title'=>'Weekly lottery','description'=>'For eligible players','admin_message'=>'Congratulations {account}, {prize}!','vip_levels'=>[],'min_level'=>100,'min_resets'=>1,'min_grand_resets'=>0,'max_participants'=>4,'end_mode'=>'manual','claim_hours'=>24,'prizes'=>[
 ['label'=>'First','winners'=>1,'rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>100],['type'=>'vip','level'=>1,'days'=>7]]],
 ['label'=>'Second','winners'=>2,'rewards'=>[['type'=>'currency','reference'=>'credit:2','amount'=>30]]]
]],$change);}
$checks=0;
function lotteryCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function lotteryReject(callable $operation,string $label):void{try{$operation();}catch(DomainException $e){lotteryCheck(true,$label);return;}throw new RuntimeException('Accepted: '.$label);}
function lotteryRollback(LotteryMemory $db,callable $operation,string $label):void{$before=serialize([$db->rows,$db->participants,$db->wins,$db->logs,$db->balances,$db->vip]);try{$operation();}catch(RuntimeException $e){lotteryCheck(serialize([$db->rows,$db->participants,$db->wins,$db->logs,$db->balances,$db->vip])===$before&&!$db->active,$label);return;}throw new RuntimeException('Missing failure: '.$label);}
if(defined('LOTTERY_FIXTURE_ONLY'))return;
$db=new LotteryMemory();$rewards=new LotteryRewards($db);$service=new Service($db,$rewards);
foreach(['max_participants'=>-1,'claim_hours'=>87601,'duration'=>0,'end_mode'=>'invalid','title'=>'','vip_levels'=>[255],'prizes'=>[],'min_resets'=>[]] as $key=>$bad){$input=lotteryInput([$key=>$bad]);if($key==='duration')$input['end_mode']='automatic';lotteryReject(static function()use($service,$input){$service->save(null,'Admin',$input);},'Reject malformed '.$key);}
$id=$service->save(null,'Admin',lotteryInput());lotteryCheck($id===1&&count($db->logs)===1,'Create persists prize groups and audit');
lotteryCheck($service->playerView('Player1',1)['visible'],'Eligible draw is visible');
lotteryReject(static function()use($service){$service->join(1,'Player1',4);},'Reject mismatched session identity');
$service->join($id,'Player1',1);lotteryCheck($db->participants[$id][0]['character_name']==='Hero1','Join records qualifying owned character');
lotteryReject(static function()use($service,$id){$service->join($id,'Player1',1);},'Duplicate entry');
lotteryCheck($service->playerView('Player1',1)['lotteries'][0]['joined'],'Participation status is prepared');
$service->save($id,'Admin',lotteryInput(['title'=>'Updated','prizes'=>[],'max_participants'=>1]));lotteryCheck($db->rows[$id]['title']==='Updated'&&$db->rows[$id]['max_participants']===4&&count($db->rows[$id]['prizes'])===2,'Editing joined lottery preserves prizes and eligibility');
$service->setEnabled($id,'Admin',false);lotteryReject(static function()use($service,$id){$service->join($id,'Player2',2);},'Disabled lottery');$service->setEnabled($id,'Admin',true);
$service->join($id,'Player2',2);$service->join($id,'Player3',3);$service->join($id,'Player4',4);
$db->failAudit=true;lotteryRollback($db,static function()use($service,$id){$service->end($id,'Admin');},'Draw rollback removes partial winners');$db->failAudit=false;
lotteryCheck($service->end($id,'Admin')===3&&count(array_unique(array_column($db->wins,'account_id')))===3,'Multiple prize groups select distinct winners');
lotteryCheck($service->end($id,'Admin')===0&&count($db->wins)===3,'Repeated ending cannot redraw winners');
$winner=$db->wins[1]['account_id'];$winnerId=(int)substr($winner,-1);$foreign=$winner==='Player1'?'Player2':'Player1';
lotteryReject(static function()use($service,$foreign){$service->claim(1,$foreign,(int)substr($foreign,-1));},'Foreign reward claim');
$rewards->failDelivery=true;lotteryRollback($db,static function()use($service,$winner,$winnerId){$service->claim(1,$winner,$winnerId);},'Currency and VIP rollback after delivery failure');$rewards->failDelivery=false;
$db->failAudit=true;lotteryRollback($db,static function()use($service,$winner,$winnerId){$service->claim(1,$winner,$winnerId);},'Claim and reward rollback after audit failure');$db->failAudit=false;
$service->setWinnerMessage($id,1,$winner,'Admin','Special message for {account}');lotteryCheck($db->wins[1]['admin_message']==='Special message for {account}','Individual administrator winner message');
$disabled=new Service($db,$rewards,false);lotteryCheck($disabled->playerView($winner,$winnerId)['visible'],'Disabling participation preserves pending rewards');
$service->delete($id,'Admin');lotteryCheck($disabled->claim(1,$winner,$winnerId)&&$db->balances[$winner]['credit:1']===100,'Removed lottery preserves claimable prize');
lotteryCheck(!$disabled->claim(1,$winner,$winnerId)&&$db->balances[$winner]['credit:1']===100,'Repeated claim returns safely without duplicate credit');
lotteryCheck(!$disabled->playerView($winner,$winnerId)['visible'],'Entire section hides without available draws or pending prizes');
$expired=$db->wins[2];$db->time=$expired['expires_at'];$name=$expired['account_id'];lotteryReject(static function()use($service,$name){$service->claim(2,$name,(int)substr($name,-1));},'Expiry is exclusive at deadline');
$db=new LotteryMemory();$rewards=new LotteryRewards($db);$service=new Service($db,$rewards);
$id=$service->save(null,'Admin',lotteryInput(['vip_levels'=>[2],'min_level'=>400,'min_resets'=>10]));
lotteryCheck(!$service->playerView('Player1',1)['visible'],'Normal accounts cannot see VIP restricted draws');$rewards->players['Player1']['vip_level']=1;lotteryCheck(!$service->playerView('Player1',1)['visible'],'Exact VIP tier restriction');
$rewards->players['Player1']['vip_level']=2;$rewards->players['Player1']['characters']=[['name'=>'A','level'=>400,'resets'=>0,'grand_resets'=>0,'blocked'=>0],['name'=>'B','level'=>1,'resets'=>10,'grand_resets'=>0,'blocked'=>0]];
lotteryReject(static function()use($service,$id){$service->join($id,'Player1',1);},'Different characters cannot combine requirements');$rewards->players['Player1']['characters'][0]['resets']=10;$service->join($id,'Player1',1);
$rewards->players['Player1']['blocked']=1;lotteryCheck(!$service->playerView('Player1',1)['visible'],'Blocked player draw eligibility');
$id2=$service->save(null,'Admin',lotteryInput(['end_mode'=>'automatic','duration'=>1,'duration_unit'=>'hours']));$service->setEnabled($id2,'Admin',false);$db->time+=3600;
lotteryReject(static function()use($service,$id2){$service->join($id2,'Player2',2);},'Automatic deadline prevents joins');lotteryCheck($service->endDue()===1&&$db->rows[$id2]['state']==='ended','Disabled automatic lottery still ends; empty draw is valid');
$manual=$service->save(null,'Admin',lotteryInput());lotteryCheck($service->end($manual,'system',true)===0&&$db->rows[$manual]['state']==='open','Automatic worker cannot end manual lottery');
$capped=$service->save(null,'Admin',lotteryInput(['max_participants'=>1,'prizes'=>[['label'=>'Prize','winners'=>1,'rewards'=>[['type'=>'currency','reference'=>'credit:1','amount'=>1]]]]]));$service->join($capped,'Player2',2);
lotteryReject(static function()use($service,$capped){$service->join($capped,'Player3',3);},'Participant cap');
lotteryCheck(count($service->history($id)['entries'])===1&&$service->catalog()['total']===4,'Administrator history and catalog');
lotteryCheck(AdminPolicy::allows(['Owner'=>100,'Admin'=>50,'Mod'=>1],'Admin','lottery','POST')&&!AdminPolicy::allows(['Owner'=>100,'Mod'=>1],'Mod','lottery','POST'),'Administrator role guard');
$db->present=false;lotteryCheck($service->playerView('Player2',2)===['lotteries'=>[],'awards'=>[]],'Uninstalled module does not expose section');
echo "PASS: $checks lottery policy, transaction and security checks (memory only).\n";
