<?php
declare(strict_types=1);
namespace WebEngine\Backend\Lottery;

/** Coordination only: SQL owns locks/history, the existing wallet owns currency semantics. */
final class Service
{
    private Repository $repository;
    private RewardGateway $rewards;
    private bool $enabled;
    public function __construct(Repository $repository,RewardGateway $rewards,bool $enabled=true)
    {$this->repository=$repository;$this->rewards=$rewards;$this->enabled=$enabled;}
    public function installed():bool{return $this->repository->installed();}
    public function choices():array{return $this->rewards->choices();}
    public function vipChoices():array{return $this->rewards->vipChoices();}
    public function characters(string $account):array{return $this->rewards->characters($account);}
    private function ready():void{if(!$this->installed())throw new \DomainException('The lottery database is not installed.');}
    public function save(?int $id,string $staff,array $input):int
    {
        $this->ready();
        return $this->repository->transaction(function()use($id,$staff,$input):int{
            $existing=$id!==null?$this->repository->find($id,true):null;
            if($id!==null&&(!$existing||$existing['state']!=='open'||$existing['deleted_at']!==null))throw new \DomainException('Only an open lottery can be edited.');
            $now=$this->repository->now();
            if($existing&&$existing['ends_at']!==null&&$existing['ends_at']<=$now)throw new \DomainException('This lottery has reached its deadline. End it before continuing.');
            // Once entrants exist, only presentation/message can change; prize contracts stay immutable.
            if($existing&&$this->repository->participation($id,$staff)['total']){
                $data=$existing;
                foreach(['title'=>80,'description'=>2000,'admin_message'=>2000] as $key=>$max)$data[$key]=Rules::text($input[$key]??'',$key,$max,$key==='title');
            }else{
                $data=Rules::input($input,$this->rewards,$now);
                if($existing){$data['ends_at']=$data['duration_seconds']?$existing['created_at']+$data['duration_seconds']:null;
                    if($data['ends_at']!==null&&$data['ends_at']<=$now)throw new \DomainException('The duration would end this lottery in the past.');}
                $data+=['state'=>'open','enabled'=>$existing['enabled']??1,'created_at'=>$existing['created_at']??$now,'created_by'=>$existing['created_by']??$staff,'deleted_at'=>null,'ended_at'=>null];
            }
            $saved=$this->repository->save($id,$data);$this->repository->audit($saved,$staff,$id===null?'created':'edited');return $saved;
        });
    }
    public function setEnabled(int $id,string $staff,bool $enabled):void
    {
        $this->ready();$this->repository->transaction(function()use($id,$staff,$enabled){
            $row=$this->repository->find($id,true);
            if(!$row||$row['state']!=='open'||$row['deleted_at']!==null)throw new \DomainException('Select an open lottery.');
            $row['enabled']=$enabled?1:0;$this->repository->save($id,$row);$this->repository->audit($id,$staff,$enabled?'enabled':'disabled');
        });
    }
    public function delete(int $id,string $staff):void
    {
        $this->ready();$this->repository->transaction(function()use($id,$staff){
            $row=$this->repository->find($id,true);if(!$row||$row['deleted_at']!==null)throw new \DomainException('Lottery not found.');
            $row['deleted_at']=$this->repository->now();if($row['state']==='open')$row['state']='deleted';
            $this->repository->save($id,$row);$this->repository->audit($id,$staff,'deleted');
        });
    }
    public function join(int $id,string $account,int $userId):void
    {
        if(!$this->enabled)throw new \DomainException('Lottery participation is disabled.');$this->ready();
        $this->repository->transaction(function()use($id,$account,$userId){
            $row=$this->repository->find($id,true);$now=$this->repository->now();
            if(!$row||$row['state']!=='open'||!$row['enabled']||$row['deleted_at']!==null||($row['ends_at']!==null&&$row['ends_at']<=$now))throw new \DomainException('This lottery is no longer accepting participants.');
            $participation=$this->repository->participation($id,$account);
            if($participation['joined'])throw new \DomainException('You already joined this lottery.');
            if(($row['max_participants']&&$participation['total']>=$row['max_participants'])||$participation['total']>=100000)throw new \DomainException('This lottery has reached its participant limit.');
            $player=$this->rewards->player($account,true);
            if((int)$player['user_id']!==$userId)throw new \DomainException('Account identity could not be verified.');
            $character=Rules::qualifyingCharacter($row,$player);if($character===null)throw new \DomainException('Your account does not meet this lottery’s requirements.');
            $this->repository->enter($id,$account,$character?:null);$this->repository->audit($id,$account,'joined');
        });
    }
    public function end(int $id,string $actor,bool $automatic=false):int
    {
        $this->ready();
        return $this->repository->transaction(function()use($id,$actor,$automatic):int{
            $row=$this->repository->find($id,true);if(!$row)throw new \DomainException('Lottery not found.');
            if($row['state']==='ended')return 0;
            if($row['state']!=='open'||$row['deleted_at']!==null)throw new \DomainException('This lottery cannot be drawn.');
            $now=$this->repository->now();
            if($automatic&&($row['end_mode']!=='automatic'||$row['ends_at']===null||$row['ends_at']>$now))return 0;
            $entries=$this->repository->entries($id);$winners=0;
            // Partial Fisher–Yates with random_int gives each participant equal odds, without replacement.
            foreach($row['prizes'] as $prize){
                for($slot=0;$slot<$prize['winners']&&$winners<count($entries);++$slot){
                    $pick=random_int($winners,count($entries)-1);$entry=$entries[$pick];$entries[$pick]=$entries[$winners];$entries[$winners]=$entry;++$winners;
                    $this->repository->addAward(['lottery_id'=>$id,'account_id'=>$entry['account_id'],'place'=>$winners,'prize_label'=>$prize['label'],
                        'rewards'=>$prize['rewards'],'admin_message'=>$row['admin_message'],'created_at'=>$now,
                        'expires_at'=>$row['claim_seconds']?$now+$row['claim_seconds']:null]);
                }
            }
            $row['state']='ended';$row['ended_at']=$now;$row['enabled']=0;$this->repository->save($id,$row);
            $this->repository->audit($id,$actor,$automatic?'ended_automatic':'ended_manual',['participants'=>count($entries),'winners'=>$winners]);return $winners;
        });
    }
    public function endDue(int $limit=20):int
    {
        if(!$this->installed())return 0;$count=0;$failure=null;
        foreach($this->repository->due(max(1,min(100,$limit))) as $id){
            try{$this->end((int)$id,'system',true);++$count;}catch(\Throwable $error){
                \WebEngine\Backend\Support\ErrorHandler::report($error,'lottery','automatic-draw','LOTTERY_AUTOMATIC_DRAW_FAILED');$failure=$failure??$error;
            }
        }
        if($failure!==null)throw $failure;return $count;
    }
    public function claim(int $awardId,string $account,int $userId,?string $character=null):bool
    {
        $this->ready();$initial=$this->repository->award($awardId,$account);
        if(!$initial)throw new \DomainException('This reward does not belong to your account.');
        return $this->repository->transaction(function()use($awardId,$account,$userId,$character,$initial):bool{
            // Identical lock order to joins/draws; deletion never revokes an existing winner.
            $this->repository->find((int)$initial['lottery_id'],true);$award=$this->repository->award($awardId,$account,true);
            if(!$award)throw new \DomainException('Reward not found.');if($award['claimed_at']!==null)return false;
            if($award['expires_at']!==null&&$award['expires_at']<=$this->repository->now())throw new \DomainException('This reward has expired.');
            $player=$this->rewards->player($account,true);
            if((int)$player['user_id']!==$userId||!empty($player['blocked']))throw new \DomainException('This account cannot claim rewards.');
            $this->rewards->deliver($account,$award['rewards'],$character);
            $this->repository->claim($awardId,$character,$this->repository->now());
            $this->repository->audit((int)$award['lottery_id'],$account,'claimed',['award_id'=>$awardId]);return true;
        });
    }
    public function playerView(string $account,int $userId):array
    {
        if(!$this->installed())return ['lotteries'=>[],'awards'=>[]];
        try{$this->endDue();}catch(\Throwable $error){/* Existing rewards remain readable while a due draw retries. */}
        $now=$this->repository->now();$available=[];$awards=$this->repository->awards($account);
        $player=($this->enabled||$awards)?$this->rewards->player($account):null;
        if($player&&(int)$player['user_id']!==$userId)throw new \DomainException('Account identity could not be verified.');
        foreach($this->enabled?$this->repository->available():[] as $row){
            if($row['ends_at']!==null&&$row['ends_at']<=$now)continue;
            $participation=$this->repository->participation((int)$row['id'],$account);$joined=$participation['joined'];
            if(Rules::qualifyingCharacter($row,$player)===null)continue;
            $row['joined']=$joined;$row['participant_count']=$participation['total'];
            $row['full']=($row['max_participants']&&$participation['total']>=$row['max_participants'])||$participation['total']>=100000;
            if($row['full']&&!$joined)continue;$available[]=$row;
        }
        $pending=false;foreach($awards as &$award){$award['expired']=$award['claimed_at']===null&&$award['expires_at']!==null&&$award['expires_at']<=$now;
            if($award['claimed_at']===null&&!$award['expired'])$pending=true;}unset($award);
        return ['lotteries'=>$available,'awards'=>$awards,'visible'=>(bool)$available||$pending,'now'=>$now];
    }
    public function catalog(int $page=1):array{$this->ready();try{$this->endDue();}catch(\Throwable $error){/* Keep administration available for repair. */}return $this->repository->catalog(max(1,$page));}
    public function find(int $id):?array{$this->ready();return $this->repository->find($id);}
    public function history(int $id,int $page=1):array{$this->ready();return $this->repository->history($id,max(1,$page));}
    public function setWinnerMessage(int $lotteryId,int $awardId,string $account,string $staff,string $message):void
    {
        $this->ready();$message=Rules::text($message,'Winner message',2000);
        $this->repository->transaction(function()use($lotteryId,$awardId,$account,$staff,$message){
            $this->repository->find($lotteryId,true);$award=$this->repository->award($awardId,$account,true);
            if(!$award||(int)$award['lottery_id']!==$lotteryId)throw new \DomainException('Winner not found in this lottery.');
            $this->repository->message($awardId,$message);$this->repository->audit($lotteryId,$staff,'winner_message',['award_id'=>$awardId]);
        });
    }
}
