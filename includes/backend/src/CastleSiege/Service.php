<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Native reads, verified website history and transactional, account-bound reward claims. */
final class Service
{
    private Repository $repository;
    private RewardGateway $rewards;
    private array $settings;
    private $writer;
    private $clock;
    private $reporter;
    private $availability;
    private array $warnings=[];
    public function __construct(Repository $repository,RewardGateway $rewards,array $config,?callable $writer=null,?callable $clock=null,?callable $reporter=null,?callable $availability=null)
    {
        $this->repository=$repository;$this->rewards=$rewards;$this->settings=Settings::load($config);$this->writer=$writer;$this->clock=$clock??static function():int{return time();};$this->reporter=$reporter;$this->availability=$availability;
    }
    private function now():int{return (int)($this->clock)();}
    private function active():bool{return $this->settings['active']&&($this->availability===null||(bool)($this->availability)());}
    private function enabled(bool $ledger=false):void
    {
        if(!$this->active())throw new \DomainException('Castle Siege is disabled.');
        $support=$this->repository->support();
        if(empty($support['native_ready']))throw new \DomainException('The native Castle Siege integration is unavailable.');
        if($ledger&&empty($support['ledger_ready']))throw new \DomainException('The Castle Siege website tables must be installed before this action.');
    }
    private function identity(int $id,string $username,bool $lock=false):array
    {
        $player=$this->rewards->player($username,$lock);
        if($player['user_id']!==$id||strcasecmp($player['username'],$username)!==0||!empty($player['blocked']))throw new \DomainException('This account cannot perform this Castle Siege action.');return $player;
    }
    private function source(bool $roster=false):array{return $this->repository->snapshot($this->settings['map_group'],$roster);}
    public function synchronize(string $actor='system'):array
    {
        $this->enabled(true);
        return $this->repository->transaction(function()use($actor):array{
            $key=Rules::cycleKey($this->source());$before=$this->repository->cycle($key,true);
            // A competing observer may have waited on this cycle lock. Re-read native evidence after acquiring it.
            $captureRoster=$before===null||in_array($before['state'],['observing','prepared'],true);
            try{$source=$this->source($captureRoster);}
            catch(RosterUnavailable $error){$source=$this->source();$source['roster_error']=$error->getMessage();}
            if(Rules::cycleKey($source)!==$key)throw new \DomainException('The native Castle Siege cycle changed during synchronization. Try again.');
            $now=$this->now();
            $policy=$this->settings;
            // Freeze actual configured destinations with the event; later config edits cannot redirect an award.
            if($before===null||(!$source['ended']&&in_array($before['state'],['observing','prepared'],true)&&$now<$before['schedule']['start_ts'])){
                foreach(['member_rewards','master_rewards'] as $rewardKey)$policy[$rewardKey]=$policy['rewards_enabled']?$this->rewards->normalize($policy[$rewardKey]):[];
                $policy=Settings::validate($policy);}
            $cycle=Rules::advance($before,$source,$policy,$now);$cycle=$this->repository->saveCycle($cycle);
            if($cycle['state']==='verified'&&($before['state']??null)!=='verified'){
                if($this->settings['rewards_enabled'])$this->repository->createAwards($cycle['id'],Rules::awards($cycle));
                $this->repository->audit($actor,'result_verified',['cycle_key'=>$key,'guild_id'=>$cycle['winner']['guild_id']]);
            }elseif(($before['state']??null)!==$cycle['state'])$this->repository->audit($actor,'cycle_state',['cycle_key'=>$key,'state'=>$cycle['state']]);
            if(!empty($cycle['result_review_required'])&&empty($before['result_review_required']))$this->repository->audit($actor,'result_review_required',['cycle_key'=>$key]);
            return ['state'=>$cycle['state'],'cycle_key'=>$key,'verified'=>$cycle['state']==='verified'];
        });
    }
    private static function publicCycle(array $cycle):array
    {
        return ['id'=>$cycle['id'],'event_label'=>$cycle['event_label']??($cycle['start'].' / '.$cycle['end']),'guild_name'=>$cycle['winner']['guild_name']??'',
            'master_name'=>$cycle['winner']['master_name']??'','mark'=>$cycle['winner']['mark']??'','verified_at'=>$cycle['verified_at']??null,'state'=>$cycle['state'],'reason'=>$cycle['reason']??'',
            'reward_roster_verified'=>$cycle['reward_roster_verified']??null,'result_review_required'=>!empty($cycle['result_review_required']),'result_type'=>$cycle['result_type']??'battle'];
    }
    private static function pagination(int $total,int $page):array
    {
        $pages=max(1,(int)ceil($total/50));$page=max(1,min($pages,42949669,$page));
        return ['total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function publicView(int $page=1):array
    {
        $now=$this->now();$support=$this->repository->support();
        $view=['enabled'=>$this->active(),'ready'=>false,'ledgers_ready'=>!empty($support['ledger_ready']),'owner'=>null,'alliance'=>[],'state'=>['name'=>'unavailable','verified'=>false,'observed_at'=>$now],
            'next_battle'=>null,'registration'=>['open'=>false,'min_level'=>$this->settings['min_level'],'min_members'=>$this->settings['min_members']],
            'now'=>$now,'schedule'=>[],'attackers'=>[],'defenders'=>[],'participants'=>[],'registered_guilds'=>[],'history'=>['rows'=>[],'total'=>0,'page'=>1,'pages'=>1],
            'statistics'=>[],'rewards'=>['enabled'=>$this->settings['rewards_enabled'],'member'=>$this->settings['member_rewards'],'master'=>$this->settings['master_rewards']],
            'benefits'=>$this->settings['benefits'],'rules'=>$this->settings['rules'],'message'=>$this->settings['message'],'timezone'=>$this->settings['timezone'],'tax'=>[]];
        if(!$view['enabled']||empty($support['native_ready']))return $view;
        $source=$this->source();$calendarConfirmed=true;$view['can_synchronize']=true;
        try{$schedule=Rules::schedule($this->settings,$source,$now);}
        catch(\DomainException $error){$schedule=Rules::schedule($this->settings,[],$now);$calendarConfirmed=false;$view['can_synchronize']=false;}
        if($now>=(new \DateTimeImmutable($source['cycle_end'].' 00:00:00',new \DateTimeZone($this->settings['timezone'])))->getTimestamp()){$calendarConfirmed=false;$schedule=Rules::schedule($this->settings,[],$now);}
        $view['ready']=true;
        $view['owner']=$source['occupied']?$source['owner']:null;$view['alliance']=$source['owner_alliance']??[];
        if($view['owner']!==null)$view['owner']['alliance']=$view['alliance'];
        $view['participants']=$source['participants'];$view['registered_guilds']=$source['registrations'];$view['tax']=$source['tax']??[];
        foreach($source['participants'] as $participant)$view[$participant['side']===1?'defenders':'attackers'][]=$participant;
        $view['state']=['name'=>!$calendarConfirmed?'schedule_unconfirmed':($source['ended']?'ended':($now>=$schedule['start_ts']&&$now<$schedule['end_ts']?'battle_window':($schedule['registration_open']?'registration':'preparation'))),'verified'=>false,'observed_at'=>$now];
        $view['registration']+=['start_ts'=>$schedule['registration_start_ts'],'end_ts'=>$schedule['registration_end_ts']];$view['registration']['open']=$calendarConfirmed&&$schedule['registration_open']&&!$source['list_set']&&!$source['ended'];
        foreach($schedule['phases'] as $phase)if($calendarConfirmed&&!$source['ended']&&$now>=$phase['start_ts']&&$now<$phase['end_ts'])$view['state']['name']=$phase['name'];
        $view['schedule']=array_merge([['title'=>'Registration','start_ts'=>$schedule['registration_start_ts'],'end_ts'=>$schedule['registration_end_ts']]],$schedule['phases'],[['title'=>'Battle','start_ts'=>$schedule['start_ts'],'end_ts'=>$schedule['end_ts']]]);
        $nextStart=$schedule['start_ts'];$nextEnd=$schedule['end_ts'];
        if($now>=$nextEnd){$zone=new \DateTimeZone($this->settings['timezone']);$period=(int)(new \DateTimeImmutable($source['cycle_start'],$zone))->diff(new \DateTimeImmutable($source['cycle_end'],$zone))->format('%a');$repeat=$calendarConfirmed&&$period>=7&&$period%7===0?$period:7;
            while($nextEnd<=$now){$nextStart=(new \DateTimeImmutable('@'.$nextStart))->setTimezone($zone)->modify('+'.$repeat.' days')->getTimestamp();$nextEnd=$nextStart+$this->settings['battle_duration_minutes']*60;}}
        $view['next_battle']=['start_ts'=>$nextStart,'end_ts'=>$nextEnd,'forecast'=>!$calendarConfirmed||$nextStart!==$schedule['start_ts']];
        if($view['ledgers_ready']){
            $current=$this->repository->cycle(Rules::cycleKey($source));$view['state']['verified']=$current!==null&&$current['state']==='verified'&&empty($current['result_review_required'])&&($current['result_digest']??null)===Rules::resultDigest($source);
            $total=$this->repository->historyCount($this->settings['map_group']);$pages=max(1,(int)ceil($total/50));$page=max(1,min($pages,42949669,$page));
            $view['history']=['rows'=>array_map([self::class,'publicCycle'],$this->repository->history(50,($page-1)*50,$this->settings['map_group'],true)),
                'total'=>$total,'page'=>$page,'pages'=>$pages];
            $view['statistics']=$this->repository->statistics($this->settings['map_group']);
        }
        return $view;
    }
    public function guildView(int $accountId,string $username,?string $character):array
    {
        $support=$this->repository->support();$view=['enabled'=>$this->active(),'ready'=>!empty($support['ledger_ready'])&&!empty($support['native_ready']),'timezone'=>$this->settings['timezone'],
            'registration'=>['enabled'=>$this->settings['website_requests_enabled'],'can_register'=>false,'status'=>null,'reason'=>''],'awards'=>[],'message'=>$this->settings['message'],'rewards_enabled'=>$this->settings['rewards_enabled']];
        if(!$view['enabled']||!$view['ready'])return $view;$this->identity($accountId,$username);
        foreach($this->repository->awardsFor($accountId) as $award){$cycle=$this->repository->cycle($award['cycle_key']);if(!$cycle||$cycle['group']!==$this->settings['map_group'])continue;
            $award['claimable']=$this->settings['rewards_enabled']&&$cycle['state']==='verified'&&empty($cycle['result_review_required'])&&$award['status']==='available'&&$this->now()<=$award['expires_at'];
            unset($award['username'],$award['user_id'],$award['cycle_key']);$view['awards'][]=$award;}
        if(!$this->settings['website_requests_enabled']||$character===null||$character==='')return $view;
        try{$source=$this->source();$guild=$this->repository->guildForCharacter($username,$character);
            if($guild!==null){$view['registration']['guild_name']=$guild['guild_name'];$registration=$this->repository->registrationForCycle(Rules::cycleKey($source),$guild['guild_id']);
                if($registration!==null)$view['registration']['status']=$registration['status'];}
            $this->registrationCandidate($accountId,$username,$character,$source,false);
            $view['registration']['can_register']=$view['registration']['status']===null;
        }catch(\DomainException $error){$view['registration']['reason']=$error->getMessage();}
        return $view;
    }
    public function claim(int $accountId,string $username,int $awardId,?string $character):void
    {
        $this->enabled(true);if(!$this->settings['rewards_enabled'])throw new \DomainException('Castle Siege rewards are disabled.');
        $this->repository->transaction(function()use($accountId,$username,$awardId,$character):void{
            $reference=$this->repository->award($awardId);
            if(!$reference||$reference['user_id']!==$accountId)throw new \DomainException('This Castle Siege reward does not belong to your account.');
            // Synchronization and claims acquire the cycle lock before award/account locks.
            $cycle=$this->repository->cycle($reference['cycle_key'],true);$this->identity($accountId,$username,true);$award=$this->repository->award($awardId,true);
            if(!$award||$award['user_id']!==$accountId||$award['cycle_key']!==$reference['cycle_key'])throw new \DomainException('This Castle Siege reward does not belong to your account.');
            $now=$this->now();
            if(!$cycle||$cycle['state']!=='verified'||!empty($cycle['result_review_required'])||$cycle['group']!==$this->settings['map_group']||empty($cycle['rewards_enabled']))throw new \DomainException('The Castle Siege winner is not verified for this reward.');
            $expected=null;
            if(!isset($cycle['winner']['guild_id'],$cycle['result_digest'])||!is_array($cycle['roster']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$cycle['result_digest']))throw new \DomainException('The verified Castle Siege evidence is incomplete.');
            foreach(Rules::awards($cycle) as $candidate)if($candidate['user_id']===$accountId){$expected=$candidate;break;}
            if($expected===null)throw new \DomainException('This account is not in the verified winning roster.');
            foreach(['role','rewards','expires_at','guild_name','event_label'] as $field)if(($award[$field]??null)!==$expected[$field])throw new \DomainException('The Castle Siege reward does not match its verified snapshot.');
            if($award['status']!=='available')throw new \DomainException('This Castle Siege reward has already been claimed or is unavailable.');
            if($now>$award['expires_at'])throw new \DomainException('The Castle Siege claim period has expired.');
            $source=$this->source();
            if(Rules::cycleKey($source)===$award['cycle_key']&&($source['ended']!==true||$cycle['result_digest']!==Rules::resultDigest($source)))throw new \DomainException('The native Castle Siege result changed and needs review.');
            $this->rewards->deliver($username,$award['rewards'],$character);
            $claimedAt=$this->now();if($claimedAt>$award['expires_at'])throw new \DomainException('The Castle Siege claim period has expired.');
            $this->repository->markClaimed($awardId,$accountId,$claimedAt);
            $this->repository->audit($username,'reward_claimed',['award_id'=>$awardId,'cycle_key'=>$award['cycle_key']]);
        });
    }
    private function registrationCandidate(int $id,string $username,string $character,array $source,bool $lock):array
    {
        if(!$this->settings['website_requests_enabled'])throw new \DomainException('Website registration requests are disabled. Register with the Guardsman NPC in the game.');
        $this->identity($id,$username,$lock);$schedule=Rules::schedule($this->settings,$source,$this->now());
        if(!$schedule['registration_open']||$source['list_set']||$source['ended'])throw new \DomainException('Castle Siege registration is closed.');
        $guild=$this->repository->guildForCharacter($username,$character,$lock);
        if(!$guild||$guild['master_name']!==$character)throw new \DomainException('Only the guild master can submit this request.');
        if($guild['level']<$this->settings['min_level']||$guild['member_count']<$this->settings['min_members'])throw new \DomainException('The guild does not meet the configured participation requirements.');
        if(($source['owner']['guild_id']??null)===$guild['guild_id'])throw new \DomainException('The castle owner already participates as defender.');
        foreach($source['registrations'] as $registered)if(($registered['guild_id']??null)===$guild['guild_id'])throw new \DomainException('This guild is already registered in the game.');
        return $guild;
    }
    public function requestRegistration(int $accountId,string $username,string $character):void
    {
        $this->enabled(true);$this->repository->transaction(function()use($accountId,$username,$character):void{
            $source=$this->source();$guild=$this->registrationCandidate($accountId,$username,$character,$source,true);$key=Rules::cycleKey($source);
            if($this->repository->registrationForCycle($key,$guild['guild_id'],true)!==null)throw new \DomainException('This guild already sent a request for this cycle.');
            $this->repository->createRegistration(['cycle_key'=>$key,'group'=>$source['group'],'guild_id'=>$guild['guild_id'],'guild_name'=>$guild['guild_name'],
                'user_id'=>$accountId,'username'=>$username,'character'=>$character,'status'=>'pending','created_at'=>$this->now()]);
            $this->repository->audit($username,'registration_requested',['cycle_key'=>$key,'guild_id'=>$guild['guild_id']]);
        });
    }
    public function adminView(int $registrationPage=1,int $historyPage=1,int $auditPage=1):array
    {
        $support=$this->repository->support();$view=['settings'=>$this->settings,'support'=>$support,'participants'=>[],'registrations'=>[],'history'=>[],'audit'=>[],
            'observation'=>['status'=>'not_observed','last_seen'=>null],
            'choices'=>['currency'=>$this->rewards->choices(),'vip'=>$this->rewards->vipChoices()]];
        if(!empty($support['native_ready']))try{$source=$this->source();$view['participants']=$source['participants'];$view['native_registrations']=$source['registrations'];$view['native_calendar']=['start'=>$source['cycle_start'],'end'=>$source['cycle_end']];
            if(!empty($support['ledger_ready'])){
                $cycle=$this->repository->cycle(Rules::cycleKey($source));$lastSeen=$cycle['last_seen']??null;
                $view['observation']=['status'=>$lastSeen===null?'not_observed':($this->now()-(int)$lastSeen>Rules::ROSTER_WINDOW_SECONDS?'stale':'current'),'last_seen'=>$lastSeen,
                    'roster_error'=>$cycle['roster_error']??'','result_review_required'=>!empty($cycle['result_review_required'])];
            }
            try{Rules::schedule($this->settings,$source,$this->now());}catch(\DomainException $error){$view['support']['diagnostics'][]=$error->getMessage();}
            if($this->now()>=(new \DateTimeImmutable($source['cycle_end'].' 00:00:00',new \DateTimeZone($this->settings['timezone'])))->getTimestamp())$view['support']['diagnostics'][]='The native cycle is in the past. Verify the GameServer connection and calendar before enabling rewards.';}
        catch(\DomainException $error){$view['support']['diagnostics'][]=$error->getMessage();}
        if(!empty($support['ledger_ready'])){
            $view['registration_pagination']=self::pagination($this->repository->registrationsCount($this->settings['map_group']),$registrationPage);
            $view['history_pagination']=self::pagination($this->repository->historyCount($this->settings['map_group'],false),$historyPage);
            $view['audit_pagination']=self::pagination($this->repository->logsCount(),$auditPage);
            $view['registrations']=$this->repository->registrations($this->settings['map_group'],50,($view['registration_pagination']['page']-1)*50);
            $view['history']=array_map([self::class,'publicCycle'],$this->repository->history(50,($view['history_pagination']['page']-1)*50,$this->settings['map_group']));
            $view['audit']=array_map(static function(array $row):array{$row['details']=$row['context']??[];return $row;},$this->repository->logs(50,($view['audit_pagination']['page']-1)*50));
        }
        $view['support']['diagnostics']=array_merge($view['support']['diagnostics']??[],$this->warnings);
        return $view;
    }
    public function configure(array $input,string $actor):void
    {
        if($this->writer===null)throw new \LogicException('Castle Siege configuration writer is unavailable.');
        $settings=Settings::input($input,$this->settings);
        foreach(['member_rewards','master_rewards'] as $key)$settings[$key]=$this->rewards->normalize($settings[$key]);
        $settings=Settings::validate($settings);Rules::schedule($settings,[], $this->now());
        ($this->writer)($settings);$this->settings=$settings;
        try{if(!empty($this->repository->support()['ledger_ready']))$this->repository->transaction(function()use($actor):void{$this->repository->audit($actor,'settings_changed',[]);});}
        catch(\Throwable $error){$this->warnings[]='Settings were saved; the administrative audit could not be recorded.';if($this->reporter!==null)try{($this->reporter)($error);}catch(\Throwable $ignored){/* A reporting failure cannot turn a saved configuration into an unsaved result. */}}
    }
    public function warnings():array{return $this->warnings;}
    public function reviewRegistration(int $id,string $status,string $note,string $actor):void
    {
        $this->enabled(true);if(!in_array($status,['approved','rejected'],true)||strlen($note)>1000||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$note))throw new \DomainException('Invalid registration decision.');
        $this->repository->transaction(function()use($id,$status,$note,$actor):void{
            $row=$this->repository->registration($id,true);if(!$row||$row['status']!=='pending')throw new \DomainException('This registration request is unavailable or already reviewed.');
            if($row['group']!==$this->settings['map_group'])throw new \DomainException('This request belongs to another Castle Siege server group.');
            if($status==='approved'){$source=$this->source();if($row['cycle_key']!==Rules::cycleKey($source))throw new \DomainException('This request belongs to an earlier Castle Siege cycle.');
                $this->registrationCandidate($row['user_id'],$row['username'],$row['character'],$source,true);}
            $row['status']=$status;$row['admin_note']=trim($note);$row['reviewed_at']=$this->now();$row['reviewed_by']=$actor;$this->repository->saveRegistration($row);
            $this->repository->audit($actor,'registration_reviewed',['registration_id'=>$id,'status'=>$status]);
        });
    }
}
